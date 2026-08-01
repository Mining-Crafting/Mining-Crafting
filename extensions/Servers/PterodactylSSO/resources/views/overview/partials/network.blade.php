<div class="rounded-lg border border-neutral bg-background px-5 py-5">
    <div class="flex items-center justify-between">
        <div>
            <h3 class="text-base font-semibold text-foreground">Transfer</h3>
            <p class="text-sm text-muted">Live totals since startup</p>
        </div>
        @if(!empty($networkStats['retrieved_at']))
            <span class="text-xs text-muted">Updated {{ $networkStats['retrieved_at'] }}</span>
        @endif
    </div>
    <dl class="mt-4 grid gap-4 sm:grid-cols-2">
        <div class="rounded border border-neutral/50 px-4 py-3">
            <dt class="text-xs uppercase tracking-wide text-muted">Inbound</dt>
            <dd class="mt-1 text-sm font-semibold text-foreground" data-network-rx>{{ $networkStats['rx_label'] ?? '—' }}</dd>
        </div>
        <div class="rounded border border-neutral/50 px-4 py-3">
            <dt class="text-xs uppercase tracking-wide text-muted">Outbound</dt>
            <dd class="mt-1 text-sm font-semibold text-foreground" data-network-tx>{{ $networkStats['tx_label'] ?? '—' }}</dd>
        </div>
    </dl>
</div>
