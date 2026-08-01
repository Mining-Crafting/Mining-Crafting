<div class="grid gap-5 lg:grid-cols-3">
    <div class="rounded-lg border border-neutral bg-background px-5 py-5">
        <div>
            <div>
                <p class="text-xs uppercase tracking-wide text-muted">Server Identifier</p>
                <p class="text-sm font-semibold">{{ $server['identifier'] ?? 'Unknown' }}</p>
            </div>
        </div>
        <dl class="mt-5 space-y-2 text-sm text-muted">
            @if(!empty($server['product']))
                <div class="flex items-center justify-between">
                    <dt>Product</dt>
                    <dd class="font-medium text-foreground">{{ $server['product'] }}</dd>
                </div>
            @endif
            @if(!empty($server['created_at_human']))
                <div class="flex items-center justify-between">
                    <dt>Created</dt>
                    <dd class="font-medium text-foreground" data-created-at>{{ $server['created_at_human'] }}</dd>
                </div>
            @endif
            @if(!empty($server['uptime_label']))
                <div class="flex items-center justify-between">
                    <dt>Uptime</dt>
                    <dd class="font-medium text-foreground" data-uptime>{{ $server['uptime_label'] }}</dd>
                </div>
            @endif
        </dl>
    </div>

    <div class="rounded-lg border border-neutral bg-background px-5 py-5">
        <div>
            <div>
                <p class="text-xs uppercase tracking-wide text-muted">Location</p>
                <p class="text-sm font-semibold">{{ $node['name'] ?? 'Unknown Node' }}</p>
            </div>
        </div>
        <dl class="mt-5 space-y-2 text-sm text-muted">
            @if(!empty($primaryAllocation['display']))
                <div class="space-y-1">
                    <dt class="font-medium text-foreground">Primary Allocation</dt>
                    <dd class="flex items-center gap-2">
                        <span class="rounded border border-neutral px-3 py-1 font-medium text-foreground">{{ $primaryAllocation['display'] }}</span>
                        <button type="button" class="rounded border border-neutral px-2 py-1 text-xs text-muted hover:bg-neutral/20" onclick="window.pterodactylSSO.copy('{{ $primaryAllocation['display'] }}')">
                            Copy
                        </button>
                    </dd>
                </div>
            @endif
            @if(!empty($additionalAllocations))
                <div class="space-y-1">
                    <dt class="text-foreground">Additional Ports</dt>
                    <dd class="space-y-1">
                        @foreach($additionalAllocations as $additional)
                            <div class="flex items-center justify-between rounded border border-neutral px-3 py-1 text-xs font-medium text-muted">
                                <span>{{ $additional['display'] }}</span>
                                <button type="button" class="rounded border border-neutral px-2 py-0.5 text-[11px] text-muted hover:bg-neutral/20" onclick="window.pterodactylSSO.copy('{{ $additional['display'] }}')">
                                    Copy
                                </button>
                            </div>
                        @endforeach
                    </dd>
                </div>
            @endif
            @if(!empty($panelServerUrl))
                <div class="flex items-center justify-between">
                    <dt>Panel</dt>
                    <dd>
                        <a href="{{ $panelServerUrl }}" target="_blank" class="text-primary underline-offset-2 hover:underline">Open in Panel</a>
                    </dd>
                </div>
            @endif
        </dl>
    </div>

    <div class="rounded-lg border border-neutral bg-background px-5 py-5">
        <div>
            <div>
                <p class="text-xs uppercase tracking-wide text-muted">Software Stack</p>
                <p class="text-sm font-semibold">{{ $egg['name'] ?? 'Unknown Egg' }}</p>
            </div>
        </div>
        <dl class="mt-5 space-y-2 text-sm text-muted">
            @if(!empty($egg['author']))
                <div class="flex items-center justify-between">
                    <dt>Author</dt>
                    <dd class="font-medium text-foreground">{{ $egg['author'] }}</dd>
                </div>
            @endif
            @if(!empty($egg['nest']))
                <div class="flex items-center justify-between">
                    <dt>Nest</dt>
                    <dd class="font-medium text-foreground">{{ $egg['nest'] }}</dd>
                </div>
            @endif
        </dl>
    </div>
</div>
