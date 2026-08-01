@php
    $statusMeta = $statusMeta ?? ['label' => 'Status', 'classes' => ''];
    $generatedAt = $generated_at ?? now()->toDayDateTimeString();

    $serverName = $server['name'] ?? 'Server';
    $serverIdentifier = $server['identifier'] ?? ($server['id'] ?? '—');
    $uptimeLabel = $server['uptime_label'] ?? '—';

    $primaryIp = $primaryAllocationDisplay['display'] ?? ($metadata['panelUrl'] ?? '—');

    $cpuPercent = isset($usage['cpu']['percent']) ? number_format((float) $usage['cpu']['percent'], 2) . '%' : '—';
    $cpuLimitLabel = $usage['cpu']['limit_label'] ?? 'Unlimited';

    $memoryUsedBytes = $usage['memory']['used_bytes'] ?? null;
    $memoryLimitLabel = $usage['memory']['limit_label'] ?? 'Unlimited';
    $diskUsedBytes = $usage['disk']['used_bytes'] ?? null;
    $diskLimitLabel = $usage['disk']['limit_label'] ?? 'Unlimited';

    $memoryUsedLabel = $memoryUsedBytes !== null ? number_format($memoryUsedBytes / (1024 ** 3), 2) . ' GiB' : '—';
    $diskUsedLabel = $diskUsedBytes !== null ? number_format($diskUsedBytes / (1024 ** 3), 2) . ' GiB' : '—';

    $networkOut = $networkStats['tx_label'] ?? '—';
    $networkIn = $networkStats['rx_label'] ?? '—';

    $limitsRow = [
        'Memory' => $limits['memory']['label'] ?? 'Unknown',
        'Disk' => $limits['disk']['label'] ?? 'Unknown',
        'CPU' => $limits['cpu']['label'] ?? 'Unknown',
        'Backups' => $featureLimitsFormatted['Backups'] ?? '—',
        'Allocation' => $featureLimitsFormatted['Allocations'] ?? '—',
        'Database' => $featureLimitsFormatted['Databases'] ?? '—',
    ];
    
    // Add Splits to the display if available (requires ServerSplitter addon)
    if (isset($featureLimitsFormatted['Splits'])) {
        $limitsRow['Splits'] = $featureLimitsFormatted['Splits'];
    }

    $limitsLayout = [
        ['Memory', 'CPU', 'Disk'],
        isset($featureLimitsFormatted['Splits']) 
            ? ['Allocation', 'Database', 'Backups', 'Splits']
            : ['Allocation', 'Database', 'Backups'],
    ];

    $refreshInterval = $refreshInterval ?? 30;
    $serviceId = $server['service_id'] ?? null;
@endphp

<div
    id="pterodactyl-overview"
    class="bg-background"
   
    data-refresh-interval="{{ $refreshInterval }}"
    @if($serviceId)
        data-refresh-endpoint="{{ route('services.pterodactyl.metrics', ['service' => $serviceId]) }}"
        data-power-endpoint="{{ route('services.pterodactyl.power', ['service' => $serviceId]) }}"
    @endif
>
    <div class="space-y-8 p-8">
        <div class="flex flex-col gap-4 mt-2 border-b border-neutral pb-6">
            <div class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
                <div>
                    <h1 class="text-2xl font-semibold text-foreground">Server Overview</h1>
                    <p class="text-sm text-muted">Generated {{ $generatedAt }}</p>
                </div>
                <div class="flex justify-end md:w-auto w-full">
                    <span
                        class="inline-flex min-w-[120px] items-center justify-center gap-2 px-4 py-1.5 text-2xl font-semibold text-foreground"
                        data-status-badge
                        data-status-base-class="inline-flex min-w-[120px] items-center justify-center gap-2 px-4 py-1.5 text-2xl font-semibold"
                        data-status-classes='{"running":"text-success","starting":"text-warning","stopping":"text-warning","offline":"text-danger","default":"text-foreground"}'
                    >
                        <span data-status-label>{{ ucfirst(strtolower($statusMeta['label'] ?? 'Status')) }}</span>
                    </span>
                </div>
            </div>
        </div>

        @if(!empty($error))
            <div class="rounded-lg border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger">
                {{ $error }}
            </div>
        @endif

        @if(!empty($warnings))
            <div class="rounded-lg border border-warning/30 bg-warning/10 px-4 py-3 text-sm text-warning">
                <ul class="list-disc space-y-1 pl-4">
                    @foreach($warnings as $warn)
                        <li>{{ $warn }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="rounded-lg border border-neutral mt-2 bg-background-secondary p-6">
            <div class="flex flex-col gap-4 md:flex-row md:items-center">
                <div class="flex-1 space-y-3">
                    <div class="flex flex-wrap items-center gap-3">
                        <h2 class="text-2xl font-bold text-foreground">{{ $serverName }}</h2>
                    </div>
                    <div class="flex flex-wrap items-center gap-4 text-sm text-muted">
                        <span>ID {{ $serverIdentifier }}</span>
                        <span class="inline-flex items-center gap-2">
                            <span class="h-1 w-1 rounded-full bg-muted"></span>
                            <span>Uptime <span data-uptime>{{ $uptimeLabel }}</span></span>
                        </span>
                    </div>
                    <button
                        type="button"
                        class="group inline-flex items-center gap-2 text-base font-semibold text-primary hover:underline"
                        data-copy-target
                        data-copy-value="{{ $primaryIp }}"
                        title="Click to copy"
                    >
                        <span data-copy-label>{{ $primaryIp }}</span>
                        <span class="text-xs font-medium text-muted opacity-0 transition-opacity group-hover:opacity-100">(click to copy)</span>
                    </button>
                </div>
                <div class="flex items-center gap-2 flex-wrap md:ml-auto md:self-start">
                    <button
                        type="button"
                        class="inline-flex items-center justify-center rounded-md bg-success px-4 py-2 text-sm font-semibold text-inverted shadow-sm flex-1 md:flex-none"
                        data-power-signal="start"
                    >
                        Start
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center justify-center rounded-md px-4 py-2 text-sm font-semibold text-white shadow-sm flex-1 md:flex-none"
                        style="background-color:#dc2626;"
                        data-power-signal="stop"
                    >
                        Stop
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center justify-center rounded-md bg-warning px-4 py-2 text-sm font-semibold text-inverted shadow-sm flex-1 md:flex-none"
                        data-power-signal="restart"
                    >
                        Restart
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center justify-center rounded-md px-4 py-2 text-sm font-semibold text-white shadow-sm flex-1 md:flex-none"
                        style="background-color:#dc2626;"
                        data-power-signal="kill"
                    >
                        Kill
                    </button>
                </div>
            </div>
        </div>

        <div class="grid gap-3 mt-2 grid-cols-2 lg:grid-cols-4">
            <div class="rounded-lg border border-neutral bg-background-secondary px-4 py-4" data-metric-card="cpu">
                <p class="text-xs font-semibold uppercase tracking-wide text-muted">CPU</p>
                <p class="mt-1 text-lg font-semibold text-foreground"><span data-cpu-used>{{ $cpuPercent }}</span> / <span data-cpu-limit>{{ $cpuLimitLabel }}</span></p>
            </div>
            <div class="rounded-lg border border-neutral bg-background-secondary px-4 py-4" data-metric-card="memory" data-limit-bytes="{{ $usageBars['memory']['limit_bytes'] ?? 0 }}">
                <p class="text-xs font-semibold uppercase tracking-wide text-muted">RAM</p>
                <p class="mt-1 text-lg font-semibold text-foreground"><span data-memory-used>{{ $memoryUsedLabel }}</span> / <span data-memory-limit>{{ $memoryLimitLabel }}</span></p>
            </div>
            <div class="rounded-lg border border-neutral bg-background-secondary px-4 py-4" data-metric-card="disk" data-limit-bytes="{{ $usageBars['disk']['limit_bytes'] ?? 0 }}">
                <p class="text-xs font-semibold uppercase tracking-wide text-muted">DISK</p>
                <p class="mt-1 text-lg font-semibold text-foreground"><span data-disk-used>{{ $diskUsedLabel }}</span> / <span data-disk-limit>{{ $diskLimitLabel }}</span></p>
            </div>
            <div class="rounded-lg border border-neutral bg-background-secondary px-4 py-4">
                <p class="text-xs font-semibold uppercase tracking-wide text-muted">Network</p>
                <div class="mt-1 text-sm text-foreground">
                    <p>Out: <span data-network-out>{{ $networkOut }}</span></p>
                    <p>In:&nbsp;&nbsp;<span data-network-in>{{ $networkIn }}</span></p>
                </div>
            </div>
        </div>

        <div class="space-y-4 mt-2 rounded-lg border border-neutral bg-background-secondary p-6">
            <div class="flex items-center justify-between">
                <h3 class="text-base font-semibold text-foreground">Provisioning Limits</h3>
            </div>
            <div class="space-y-8">
                @foreach($limitsLayout as $row)
                    <div class="grid gap-6 {{ count($row) >= 4 ? 'md:grid-cols-4' : 'md:grid-cols-3' }}">
                        @foreach($row as $label)
                            <div class="text-center space-y-2">
                                <p class="text-xl font-semibold uppercase tracking-[0.08em] text-muted">{{ $label }}</p>
                                <p class="text-sm font-semibold text-foreground" data-limit-label="{{ strtolower($label) }}">{{ $limitsRow[$label] ?? '—' }}</p>
                            </div>
                        @endforeach
                    </div>
                @endforeach
            </div>
            <p class="text-base text-muted">
                For more controls and options, we recommend visiting our dedicated control panel.
            </p>
            <div>
                @if(!empty($panelServerUrl))
                    <a
                        href="{{ $panelServerUrl }}"
                        target="_blank"
                        class="inline-flex items-center rounded-md bg-primary px-4 py-2 text-sm font-semibold text-white hover:bg-primary/90"
                    >
                        Access Panel
                    </a>
                @else
                    <span class="inline-flex items-center rounded-md bg-primary/60 px-4 py-2 text-sm font-semibold text-white opacity-80">
                        Access Panel
                    </span>
                @endif
            </div>
        </div>
    </div>
    @once
        @include('pterodactyl-sso::overview.partials.scripts')
    @endonce
</div>
