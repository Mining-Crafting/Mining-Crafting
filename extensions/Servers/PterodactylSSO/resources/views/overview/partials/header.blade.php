<div class="flex flex-col gap-4 border-b border-neutral px-6 py-5 md:flex-row md:items-center md:justify-between">
    <div>
        <h2 class="text-xl font-semibold">Server Overview</h2>
        <p class="mt-1 text-base text-muted">
            Snapshot of {{ $server['name'] ?? 'your server' }} and live resource usage.
        </p>
        @if(!empty($generated_at))
            <p class="mt-1 text-sm text-muted">Generated {{ $generated_at }}</p>
        @endif
    </div>
    <span
        class="inline-flex w-fit items-center gap-2 rounded-full border px-3 py-1 text-xs font-medium {{ $statusMeta['classes'] ?? 'bg-muted/15 text-muted border-muted/30' }}"
        data-status-badge
        data-status-base-class="inline-flex w-fit items-center gap-2 rounded-full border px-3 py-1 text-xs font-medium"
        data-status-classes='{"running":"bg-success/15 text-success border-success/20","starting":"bg-primary/15 text-primary border-primary/20","stopping":"bg-danger/15 text-danger border-danger/20","offline":"bg-danger/15 text-danger border-danger/20","default":"bg-muted/15 text-muted border-muted/30"}'
    >
        <span class="h-2 w-2 rounded-full bg-current opacity-70"></span>
        <span data-status-label>{{ $statusMeta['label'] ?? 'Unknown' }}</span>
        @if(!empty($statusMeta['is_suspended']))
            <span class="ml-2 inline-flex items-center rounded-full bg-danger/20 px-2 py-0.5 text-[10px] uppercase tracking-wide text-danger">
                Suspended
            </span>
        @endif
    </span>
</div>
