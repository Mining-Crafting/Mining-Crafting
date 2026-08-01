<?php

namespace Paymenter\Extensions\Others\PteroAutoStock;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\Product;
use App\Helpers\ExtensionHelper;
use Paymenter\Extensions\Servers\Pterodactyl\Pterodactyl;
use Paymenter\Extensions\Servers\PteroCore\PteroCore;
use Paymenter\Extensions\Servers\PterodactylSSO\PterodactylSSO as PterodactylSSOClient;
use Paymenter\Extensions\Others\PteroAutoStock\Providers\PteroAutoStockServiceProvider;
use Paymenter\Extensions\Others\PteroAutoStock\Models\PteroAutoStockRun;
use Illuminate\Support\Facades\Artisan;

class PteroAutoStock
{
    public function boot(): void
    {
        app()->register(PteroAutoStockServiceProvider::class);

        $schedule = app(Schedule::class);

        $schedule
            ->call(function () {
                app(PteroAutoStock::class)->run(false, null);
            })
            ->name('ptero-auto-stock')
            ->cron('*/' . max(1, $this->getScheduleMinutes()) . ' * * * *')
            ->withoutOverlapping()
            ->onOneServer();
    }

    public function getConfig($values = []): array
    {
        return [];
    }

    public function enabled(): void {}
    public function disabled(): void {}
    public function updated(): void {}
    public function installed()
    {
        ExtensionHelper::runMigrations('extensions/Others/PteroAutoStock/database/migrations');
    }

    public function uninstalled()
    {
        ExtensionHelper::rollbackMigrations('extensions/Others/PteroAutoStock/database/migrations');
    }
    public function upgraded(?string $oldVersion = null): void {}

    public function getExcludedProductIds(): array
    {
        $raw = (string) DB::table('settings')
            ->where([
                'settingable_type' => 'ptero-auto-stock',
                'settingable_id'   => 0,
                'key'              => 'excluded_product_ids',
            ])
            ->value('value');

        $ids = json_decode($raw ?: '[]', true) ?: [];
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids), fn ($v) => $v > 0)));

        return $ids;
    }

    public function getScheduleMinutes(): int
    {
        $val = (int) DB::table('settings')
            ->where([
                'settingable_type' => 'ptero-auto-stock',
                'settingable_id'   => 0,
                'key'              => 'schedule_minutes',
            ])
            ->value('value');

        return $val > 0 ? max(1, min(1440, $val)) : 5;
    }

    public function manualRun(): array
    {
        $run = PteroAutoStockRun::create([
            'started_at'      => now(),
            'status'          => 'running',
            'called_manually' => 1,
            'app_env'         => config('app.env'),
            'summary'         => 'Manual trigger',
        ]);

        try {
            $this->run(true, $run);

            return ['ok' => true, 'message' => 'Manual update finished.'];
        } catch (\Throwable $e) {
            $run->update([
                'finished_at' => now(),
                'status'      => 'error',
                'summary'     => 'Manual run failed: ' . $e->getMessage(),
            ]);

            Log::error('[PteroAutoStock] manualRun error: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return ['ok' => false, 'message' => 'Error: ' . $e->getMessage()];
        }
    }

    public function run(bool $isManual = false, ?PteroAutoStockRun $runModel = null): void
    {
        if (!$isManual && $runModel === null) {
            $interval = $this->getScheduleMinutes();

            $lastAutoRun = PteroAutoStockRun::query()
                ->where('called_manually', 0)
                ->whereIn('status', ['success', 'running'])
                ->latest('id')
                ->first();

            if ($lastAutoRun && $lastAutoRun->started_at) {
                $nextAllowed = $lastAutoRun->started_at->addMinutes($interval);
                if ($nextAllowed->isFuture()) {
                    Log::debug("[PteroAutoStock] Auto run skipped: next allowed at {$nextAllowed->toIso8601String()}, interval={$interval} min");
                    return;
                }
            }
        }

        if ($runModel === null) {
            $runModel = PteroAutoStockRun::create([
                'started_at'      => now(),
                'status'          => 'running',
                'called_manually' => $isManual ? 1 : 0,
                'app_env'         => config('app.env'),
                'summary'         => $isManual ? 'Manual trigger' : 'Scheduled trigger',
            ]);
        }

        $updatedCount = 0;
        $skippedCount = 0;

        try {
            $excludedIds = $this->getExcludedProductIds();
            Log::debug('[PteroAutoStock] Excluded product IDs: ' . implode(', ', $excludedIds));
            $excludedSet = array_flip($excludedIds);

            $allProducts   = Product::query()->get(['id', 'name']);
            $productIds    = $allProducts->pluck('id');

            $rawSettings = DB::table('settings')
                ->where('settingable_type', 'App\Models\Product')
                ->whereIn('key', ['node', 'memory', 'disk', 'location_ids'])
                ->whereIn('settingable_id', $productIds)
                ->get()
                ->groupBy('settingable_id');

            $eligibleIds = [];
            foreach ($allProducts as $prod) {
                $ps   = $rawSettings[$prod->id] ?? collect();
                $ram  = (int) ($ps->firstWhere('key', 'memory')->value ?? 0);
                $disk = (int) ($ps->firstWhere('key', 'disk')->value ?? 0);
                $nodeId = $ps->firstWhere('key', 'node')->value ?? null;
                $locVal = $ps->firstWhere('key', 'location_ids')->value ?? null;

                $hasLoc = false;
                if ($locVal !== null) {
                    $ids = is_array($locVal) ? $locVal : json_decode($locVal, true);
                    $hasLoc = is_array($ids) && !empty($ids);
                }

                if ($ram > 0 && $disk > 0 && ($nodeId || $hasLoc)) {
                    $eligibleIds[] = $prod->id;
                }
            }
            Log::debug('[PteroAutoStock] Eligible product IDs: ' . implode(', ', $eligibleIds));

            $skippedCount = count(array_intersect($eligibleIds, $excludedIds));

            $products = Product::query()
                ->when(!empty($excludedIds), fn ($q) => $q->whereNotIn('id', $excludedIds))
                ->get();
            Log::debug('[PteroAutoStock] Products to process: ' . $products->pluck('id')->implode(', '));

            $settings = $rawSettings->only($products->pluck('id')->all());

            $productsByNode     = [];
            $productsByLocation = [];

            foreach ($products as $product) {
                $productSettings = $settings[$product->id] ?? collect();
                $nodeId = $productSettings->firstWhere('key', 'node')->value ?? null;
                $ram    = (int) ($productSettings->firstWhere('key', 'memory')->value ?? 0);
                $disk   = (int) ($productSettings->firstWhere('key', 'disk')->value ?? 0);
                $locationIds = $productSettings->firstWhere('key', 'location_ids')->value ?? null;

                if ($nodeId && $ram > 0 && $disk > 0) {
                    $productsByNode[$nodeId][] = [
                        'product' => $product,
                        'ram'     => $ram,
                        'disk'    => $disk,
                    ];
                } elseif ($locationIds && $ram > 0 && $disk > 0) {
                    $ids = is_array($locationIds) ? $locationIds : json_decode($locationIds, true);
                    if (is_array($ids)) {
                        foreach ($ids as $lid) {
                            $productsByLocation[$lid][] = [
                                'product' => $product,
                                'ram'     => $ram,
                                'disk'    => $disk,
                            ];
                        }
                    }
                }
            }

            $pterodactyl = $this->getPterodactylClientFromExtensions();

            $productStocks  = [];
            $nodeNames      = [];
            $locationNames  = [];

            try {
                $nodes = $pterodactyl->request('/api/application/nodes');
                foreach ($nodes['data'] as $n) {
                    $nodeNames[$n['attributes']['id']] = $n['attributes']['name'] ?? ('Node #' . $n['attributes']['id']);
                }

                $locations = $pterodactyl->request('/api/application/locations');
                foreach ($locations['data'] as $loc) {
                    $locationNames[$loc['attributes']['id']] = $loc['attributes']['short']
                        ?? ($loc['attributes']['long'] ?? ('Location #' . $loc['attributes']['id']));
                }
            } catch (\Exception $e) {
                Log::warning('[PteroAutoStock] Could not fetch node/location names: ' . $e->getMessage());
            }

            foreach ($productsByNode as $nodeId => $items) {
                try {
                    $node  = $pterodactyl->request('/api/application/nodes/' . $nodeId);
                    $attrs = $node['attributes'];
                    $nodeLabel = $nodeNames[$nodeId] ?? ('Node #' . $nodeId);

                    [$freeRam,  $totalRam,  $usedRam,  $memOverPct]  = $this->computeFreeFor($attrs, 'memory');
                    [$freeDisk, $totalDisk, $usedDisk, $diskOverPct] = $this->computeFreeFor($attrs, 'disk');

                    Log::debug(sprintf(
                        "[PteroAutoStock][%s] Memory=%s MiB, MemoryOverallocate=%d%%, TotalRAM=%s MiB, UsedRAM=%s MiB, FreeRAM=%s MiB",
                        $nodeLabel,
                        (string) ($attrs['memory'] ?? '0'),
                        $memOverPct,
                        $this->fmtInf($totalRam),
                        (string) $usedRam,
                        $this->fmtInf($freeRam)
                    ));
                    Log::debug(sprintf(
                        "[PteroAutoStock][%s] Disk=%s MiB, DiskOverallocate=%d%%, TotalDisk=%s MiB, UsedDisk=%s MiB, FreeDisk=%s MiB",
                        $nodeLabel,
                        (string) ($attrs['disk'] ?? '0'),
                        $diskOverPct,
                        $this->fmtInf($totalDisk),
                        (string) $usedDisk,
                        $this->fmtInf($freeDisk)
                    ));

                    foreach ($items as $item) {
                        $product = $item['product'];

                        $ramPerInstance  = (int) $item['ram'];
                        $diskPerInstance = (int) $item['disk'];

                        $stockRam  = $ramPerInstance  > 0 ? (int) floor(($freeRam === PHP_INT_MAX ? PHP_INT_MAX : max(0, $freeRam))  / $ramPerInstance)  : 0;
                        $stockDisk = $diskPerInstance > 0 ? (int) floor(($freeDisk === PHP_INT_MAX ? PHP_INT_MAX : max(0, $freeDisk)) / $diskPerInstance) : 0;
                        $stock     = max(0, min($stockRam, $stockDisk));

                        Log::debug("[PteroAutoStock][$nodeLabel] Product {$product->id} ({$product->name}): RAM/inst={$ramPerInstance}, DISK/inst={$diskPerInstance}, StockRAM={$stockRam}, StockDisk={$stockDisk}, Stock={$stock}");

                        $productStocks[$product->id][] = $stock;
                    }
                } catch (\Exception $e) {
                    Log::error('[PteroAutoStock] Error for node #' . $nodeId . ': ' . $e->getMessage());
                }
            }
            $locationsNodes = [];
            try {
                $locationsRaw = $pterodactyl->request('/api/application/locations');
                foreach ($locationsRaw['data'] as $loc) {
                    $locId = $loc['attributes']['id'];
                    $locationsNodes[$locId] = [];
                }
                $nodesRaw = $pterodactyl->request('/api/application/nodes');
                foreach ($nodesRaw['data'] as $n) {
                    $nodeId     = $n['attributes']['id'];
                    $locationId = $n['attributes']['location_id'];
                    if (isset($locationsNodes[$locationId])) {
                        $locationsNodes[$locationId][] = $nodeId;
                    }
                }
            } catch (\Exception $e) {
                Log::error("[PteroAutoStock] Error fetching locations/nodes: " . $e->getMessage());
            }

            Log::debug('[PteroAutoStock] Products by Location:');
            foreach ($productsByLocation as $locationId => $items) {
                $nodeIds = $locationsNodes[$locationId] ?? [];
                $locationLabel = $locationNames[$locationId] ?? ('Location #' . $locationId);

                $freeRamSum  = 0;
                $freeDiskSum = 0;
                $ramInf      = false;
                $diskInf     = false;

                foreach ($nodeIds as $nid) {
                    try {
                        $node  = $pterodactyl->request('/api/application/nodes/' . $nid);
                        $attrs = $node['attributes'];

                        [$freeRam,  $totalRam,  $usedRam,  $memOverPct]  = $this->computeFreeFor($attrs, 'memory');
                        [$freeDisk, $totalDisk, $usedDisk, $diskOverPct] = $this->computeFreeFor($attrs, 'disk');

                        if ($freeRam === PHP_INT_MAX) {
                            $ramInf = true;
                        } else {
                            $freeRamSum += max(0, $freeRam);
                        }
                        if ($freeDisk === PHP_INT_MAX) {
                            $diskInf = true;
                        } else {
                            $freeDiskSum += max(0, $freeDisk);
                        }

                        Log::debug(sprintf(
                            "[PteroAutoStock][%s] Node %d: MemBase=%s MiB, MemOver=%d%%, TotalRAM=%s MiB, UsedRAM=%s MiB, FreeRAM=%s MiB",
                            $locationLabel, $nid, (string) ($attrs['memory'] ?? '0'), $memOverPct,
                            $this->fmtInf($totalRam), (string) $usedRam, $this->fmtInf($freeRam)
                        ));
                        Log::debug(sprintf(
                            "[PteroAutoStock][%s] Node %d: DiskBase=%s MiB, DiskOver=%d%%, TotalDisk=%s MiB, UsedDisk=%s MiB, FreeDisk=%s MiB",
                            $locationLabel, $nid, (string) ($attrs['disk'] ?? '0'), $diskOverPct,
                            $this->fmtInf($totalDisk), (string) $usedDisk, $this->fmtInf($freeDisk)
                        ));
                    } catch (\Exception $e) {
                        Log::error("[PteroAutoStock] Error getting node {$nid} in location {$locationId}: " . $e->getMessage());
                    }
                }

                $freeRamTotal  = $ramInf  ? PHP_INT_MAX : $freeRamSum;
                $freeDiskTotal = $diskInf ? PHP_INT_MAX : $freeDiskSum;

                Log::debug("[PteroAutoStock][$locationLabel] Total Free RAM=" . $this->fmtInf($freeRamTotal) . " MiB, Total Free Disk=" . $this->fmtInf($freeDiskTotal) . " MiB");

                foreach ($items as $item) {
                    $product = $item['product'];

                    $ramPerInstance  = (int)$item['ram'];
                    $diskPerInstance = (int)$item['disk'];

                    $stockRam  = $ramPerInstance  > 0 ? (int) floor(($freeRamTotal  === PHP_INT_MAX ? PHP_INT_MAX : max(0, $freeRamTotal))  / $ramPerInstance)  : 0;
                    $stockDisk = $diskPerInstance > 0 ? (int) floor(($freeDiskTotal === PHP_INT_MAX ? PHP_INT_MAX : max(0, $freeDiskTotal)) / $diskPerInstance) : 0;
                    $stock     = max(0, min($stockRam, $stockDisk));

                    $productStocks[$product->id][] = $stock;
                }
            }

            foreach ($products as $product) {
                if (isset($productStocks[$product->id])) {
                    $parts = $productStocks[$product->id];
                    $finiteParts = array_filter($parts, fn($v) => $v !== PHP_INT_MAX);
                    $sum = empty($finiteParts) ? PHP_INT_MAX : array_sum($finiteParts);

                    $product->stock = ($sum === PHP_INT_MAX) ? PHP_INT_MAX : (int) $sum;
                    $product->save();

                    $updatedCount++;

                    DB::table('settings')->updateOrInsert(
                        [
                            'settingable_type' => 'App\Models\Product',
                            'settingable_id'   => $product->id,
                            'key'              => 'stock_update_type',
                        ],
                        ['value' => $isManual ? 'manual' : 'auto']
                    );
                }
            }

            if ($runModel) {
                $runModel->update([
                    'finished_at' => now(),
                    'status'      => 'success',
                    'summary'     => sprintf(
                        '%s run completed: updated=%d, skipped=%d',
                        $isManual ? 'Manual' : 'Auto',
                        $updatedCount,
                        $skippedCount
                    ),
                ]);
            }

            Log::info(sprintf(
                '[PteroAutoStock] %s stock update completed (updated=%d, skipped=%d).',
                $isManual ? 'Manual' : 'Auto',
                $updatedCount,
                $skippedCount
            ));

        } catch (\Throwable $e) {
            if ($runModel) {
                $runModel->update([
                    'finished_at' => now(),
                    'status'      => 'error',
                    'summary'     => sprintf(
                        '%s run failed: %s',
                        $isManual ? 'Manual' : 'Auto',
                        $e->getMessage()
                    ),
                ]);
            }

            Log::error('[PteroAutoStock] Fatal error in run(): ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            $this->trimRunsTable();
            throw $e;
        }

        $this->trimRunsTable();
    }

    protected function trimRunsTable(): void
    {
        $keepIds = PteroAutoStockRun::query()
            ->orderByDesc('id')
            ->limit(30)
            ->pluck('id')
            ->all();

        if (empty($keepIds)) {
            return;
        }

        PteroAutoStockRun::query()
            ->whereNotIn('id', $keepIds)
            ->delete();
    }

    protected function computeFreeFor(array $attrs, string $kind): array
    {
        $base = (int) ($attrs[$kind] ?? 0);

        $used = (int) ($attrs['allocated_resources'][$kind] ?? 0);

        $overPct = (int) ($attrs["{$kind}_overallocate"] ?? 0);

        if ($overPct === -1) {
            return [PHP_INT_MAX, PHP_INT_MAX, $used, -1];
        }

        $overPct = max(-100, $overPct);

        $total = (int) round($base * (1 + ($overPct / 100)));
        $free  = max(0, $total - $used);

        return [$free, $total, $used, $overPct];
    }

    protected function fmtInf(int $v): string
    {
        return $v === PHP_INT_MAX ? 'INF' : (string) $v;
    }

    public function getPterodactylClientFromExtensions()
    {
        $verbose = (bool) env('PTERO_AUTO_STOCK_VERBOSE', false);

        $hasPteroCore = DB::table('extensions')
            ->where(function ($q) {
                $q->where('name', 'PteroCore')
                ->orWhere('extension', 'PteroCore');
            })
            ->exists();

        if ($hasPteroCore) {
            if ($verbose) Log::debug('[PteroAutoStock] Client: Pterodactyl SSO');
            return new PteroCore();
        }

        $hasPteroSSO = DB::table('extensions')
            ->where(function ($q) {
                $q->where('name', 'PterodactylSSO')
                ->orWhere('extension', 'PterodactylSSO');
            })
            ->exists();

        if ($hasPteroSSO) {
            if ($verbose) Log::debug('[PteroAutoStock] Client: Better Pterodactyl');
            return new PterodactylSSOClient();
        }

        if ($verbose) Log::debug('[PteroAutoStock] Client: standard Pterodactyl API');
        return new Pterodactyl();
    }
}