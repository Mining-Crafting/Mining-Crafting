<?php

namespace Paymenter\Extensions\Others\PteroAutoStock\Filament\Pages;

use Filament\Pages\Page;
use Filament\Tables\Table;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Concerns\InteractsWithTable;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;

use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Concerns\InteractsWithForms;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

use App\Models\Product;
use Paymenter\Extensions\Others\PteroAutoStock\PteroAutoStock;
use Paymenter\Extensions\Others\PteroAutoStock\Models\PteroAutoStockRun;
use BackedEnum;
use UnitEnum;

class PteroAutoStockDashboard extends Page implements HasTable, HasForms
{
    use InteractsWithTable;
    use InteractsWithForms;

    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-cpu-chip';
    protected static ?string $navigationLabel = 'Ptero Auto Stock';
    protected static ?string $title = 'Ptero Auto Stock';
    protected static UnitEnum|string|null $navigationGroup = 'Extensions';
    protected static ?int $navigationSort = 90;
    protected static ?string $slug = null;

    protected string $view = 'ptero-auto-stock::filament.pages.ptero-auto-stock-dashboard';

    public array $nodeCards = [];

    public array $excluded_product_ids = [];
    public int $schedule_minutes = 5;

    public function getHeading(): string
    {
        return 'Ptero Auto Stock';
    }

    public function mount(): void
    {
        $this->refreshStats();
        $this->fillSettingsForm();

        $this->form->fill([
            'excluded_product_ids' => $this->excluded_product_ids,
            'schedule_minutes'     => $this->schedule_minutes,
        ]);
    }

    protected function form(Schema $form): Schema
    {
        return $form->schema([
            Tabs::make('Settings')
                ->tabs([
                    Tab::make('Exclusions')->schema([
                        Select::make('excluded_product_ids')
                            ->label('Excluded products')
                            ->multiple()
                            ->options(Product::query()->orderBy('name')->pluck('name', 'id'))
                            ->helperText('Selected products will be skipped by the auto-stock scheduler.'),
                    ]),
                    Tab::make('System')->schema([
                        TextInput::make('schedule_minutes')
                            ->label('Auto-update interval (minutes)')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(1440)
                            ->default(1)
                            ->required()
                            ->helperText('Scheduler frequency (1–1440 minutes).'),
                    ]),
                ])
                ->persistTabInQueryString(),
        ]);
    }

    protected function fillSettingsForm(): void
    {
        $svc = app(PteroAutoStock::class);

        $ids = $svc->getExcludedProductIds();
        $this->excluded_product_ids = $ids;

        $this->schedule_minutes = $svc->getScheduleMinutes();
    }

    public function saveSettings(): void
    {
        $state = (array) ($this->form->getState() ?? []);
        
        $ids   = array_values(array_unique(array_filter(
            array_map('intval', (array) ($state['excluded_product_ids'] ?? [])),
            fn ($v) => $v > 0
        )));

        DB::table('settings')->updateOrInsert(
            [
                'settingable_type' => 'ptero-auto-stock',
                'settingable_id'   => 0,
                'key'              => 'excluded_product_ids',
            ],
            [
                'value'      => json_encode($ids),
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        $scheduleMinutes = max(1, min(1440, (int)($state['schedule_minutes'] ?? 5)));
        DB::table('settings')->updateOrInsert(
            [
                'settingable_type' => 'ptero-auto-stock',
                'settingable_id'   => 0,
                'key'              => 'schedule_minutes',
            ],
            [
                'value'      => (string)$scheduleMinutes,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        $this->excluded_product_ids = $ids;
        $this->schedule_minutes = $scheduleMinutes;

        $this->form->fill([
            'excluded_product_ids' => $this->excluded_product_ids,
            'schedule_minutes'     => $this->schedule_minutes,
        ]);

        Notification::make()
            ->title('Settings saved.')
            ->success()
            ->send();
    }

    /* =========================
     *   Dashboard logic
     * ========================= */

    public function refreshStats(): void
    {
        try {
            $products = DB::table('products')->select('id', 'name')->get();
            $settings = DB::table('settings')
                ->where('settingable_type', 'App\Models\Product')
                ->whereIn('key', ['node', 'memory', 'disk'])
                ->whereIn('settingable_id', $products->pluck('id'))
                ->get()
                ->groupBy('settingable_id');

            $productsByNode = [];
            foreach ($products as $p) {
                $ps = $settings[$p->id] ?? collect();
                $nodeId = $ps->firstWhere('key', 'node')->value ?? null;
                $ram = (int)($ps->firstWhere('key', 'memory')->value ?? 0);
                $disk = (int)($ps->firstWhere('key', 'disk')->value ?? 0);
                if ($nodeId && $ram > 0 && $disk > 0) {
                    $productsByNode[$nodeId][] = [
                        'id' => $p->id,
                        'name' => $p->name,
                        'ram' => $ram,
                        'disk' => $disk,
                    ];
                }
            }

            $service = app(PteroAutoStock::class);
            $client = $service->getPterodactylClientFromExtensions();

            $nodes = $client->request('/api/application/nodes');
            $nodesData = $nodes['data'] ?? [];

            $cards = [];
            foreach ($nodesData as $n) {
                $a = $n['attributes'];

                [$freeRam,  $totalRam,  $usedRam,  $memOverPct]  = $this->computeFreeFor($a, 'memory');
                [$freeDisk, $totalDisk, $usedDisk, $diskOverPct] = $this->computeFreeFor($a, 'disk');

                $slots = [];
                foreach ($productsByNode[$a['id']] ?? [] as $prod) {
                    $stockRam  = $prod['ram']  > 0 ? (int) floor(($freeRam  === PHP_INT_MAX ? PHP_INT_MAX : max(0, $freeRam))  / $prod['ram'])  : 0;
                    $stockDisk = $prod['disk'] > 0 ? (int) floor(($freeDisk === PHP_INT_MAX ? PHP_INT_MAX : max(0, $freeDisk)) / $prod['disk']) : 0;
                    $slots[] = [
                        'product_name' => $prod['name'],
                        'ram'          => $prod['ram'],
                        'disk'         => $prod['disk'],
                        'slots'        => max(0, min($stockRam, $stockDisk)),
                    ];
                }

                $cards[] = [
                    'id'            => $a['id'],
                    'name'          => $a['name'] ?? ('Node #'.$a['id']),
                    'location_id'   => $a['location_id'] ?? null,
                    'total_ram'     => $totalRam,
                    'free_ram'      => ($freeRam === PHP_INT_MAX ? $totalRam : $freeRam),
                    'used_ram_pct'  => ($totalRam === PHP_INT_MAX || $totalRam <= 0)
                        ? 0
                        : (int) floor(($usedRam / $totalRam) * 100),

                    'total_disk'    => $totalDisk,
                    'free_disk'     => ($freeDisk === PHP_INT_MAX ? $totalDisk : $freeDisk),
                    'used_disk_pct' => ($totalDisk === PHP_INT_MAX || $totalDisk <= 0)
                        ? 0
                        : (int) floor(($usedDisk / $totalDisk) * 100),

                    'memory_overallocate' => $memOverPct,
                    'disk_overallocate'   => $diskOverPct,
                    'slots'         => $slots,
                ];
            }

            $this->nodeCards = $cards;
        } catch (\Throwable $e) {
            Log::error('[PteroAutoStock] Dashboard refresh error: '.$e->getMessage());
            Notification::make()
                ->title('Failed to load data: '.$e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function runManual(): void
    {
        try {
            $service = app(PteroAutoStock::class);
            $res = $service->manualRun();
            $this->refreshStats();

            Notification::make()
                ->title($res['message'] ?? 'OK')
                ->{($res['ok'] ?? false) ? 'success' : 'danger'}()
                ->send();
        } catch (\Throwable $e) {
            Notification::make()
                ->title('Manual update failed: '.$e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => PteroAutoStockRun::query()->latest('id'))
            ->columns([
                TextColumn::make('id')->label('ID')->sortable()->searchable(),
                TextColumn::make('started_at')->label('Start')->dateTime('Y-m-d H:i:s')->sortable(),
                TextColumn::make('finished_at')->label('Finish')->dateTime('Y-m-d H:i:s')->sortable(),
                BadgeColumn::make('status')
                    ->label('Status')
                    ->formatStateUsing(fn (string $state) => strtoupper($state))
                    ->colors([
                        'success' => fn (string $state) => $state === 'success',
                        'danger'  => fn (string $state) => $state === 'error',
                    ]),
                BadgeColumn::make('called_manually')
                    ->label('Mode')
                    ->formatStateUsing(fn ($state) => $state ? 'manual' : 'auto')
                    ->color('gray'),
                TextColumn::make('app_env')->label('ENV')->toggleable()->toggledHiddenByDefault(false),
                TextColumn::make('summary')->label('Summary')->wrap()->limit(140),
            ])
            ->paginated([10, 25, 50])
            ->striped()
            ->persistSearchInSession()
            ->persistSortInSession()
            ->persistFiltersInSession();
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
}
