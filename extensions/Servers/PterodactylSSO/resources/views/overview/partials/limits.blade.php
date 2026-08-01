<div class="rounded-lg border border-neutral bg-background px-5 py-5">
    <h3 class="text-base font-semibold text-foreground">Provisioning Limits</h3>
    <dl class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach(['memory' => 'Memory', 'disk' => 'Disk', 'swap' => 'Swap', 'cpu' => 'CPU'] as $key => $label)
            <div>
                <dt class="text-xs uppercase tracking-wide text-muted">{{ $label }}</dt>
                <dd class="mt-1 text-sm font-medium text-foreground">{{ $limits[$key]['label'] ?? 'Unknown' }}</dd>
            </div>
        @endforeach
    </dl>
    @if(!empty($featureLimits))
        <div class="mt-4 grid gap-3 sm:grid-cols-3">
            @foreach($featureLimits as $label => $value)
                <div class="rounded border border-neutral/50 px-4 py-3">
                    <dt class="text-xs uppercase tracking-wide text-muted">{{ $label }}</dt>
                    <dd class="mt-1 text-sm font-semibold text-foreground">{{ $value ?? '—' }}</dd>
                </div>
            @endforeach
        </div>
    @endif
</div>
