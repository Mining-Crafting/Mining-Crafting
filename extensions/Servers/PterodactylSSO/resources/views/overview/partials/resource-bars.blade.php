@if(!empty($usageBars))
    <div class="grid gap-5 lg:grid-cols-3">
        @foreach($usageBars as $key => $bar)
            @php
                $labels = [
                    'cpu' => 'CPU Usage',
                    'memory' => 'Memory',
                    'disk' => 'Storage',
                ];
                $label = $labels[$key] ?? ucfirst($key);
            @endphp
            <div
                class="rounded-lg border border-neutral bg-background px-5 py-5"
                data-usage-card="{{ $key }}"
                @if($key === 'cpu')
                    data-limit-label="{{ $bar['limit_label'] ?? 'Unknown' }}"
                    data-limit="{{ $bar['limit_value'] ?? 0 }}"
                @else
                    data-limit-label="{{ $bar['limit_label'] ?? 'Unknown' }}"
                    data-limit-bytes="{{ $bar['limit_bytes'] ?? 0 }}"
                @endif
            >
                <div class="flex items-center justify-between text-sm">
                    <span class="font-semibold text-foreground">{{ $label }}</span>
                    <span class="text-muted" data-usage-label>{{ $bar['usage_label'] ?? '—' }} / {{ $bar['limit_label'] ?? 'Unknown' }}</span>
                </div>
                <div class="mt-3 h-2 rounded-full bg-neutral/30">
                    <div class="h-full rounded-full {{ $bar['bar_class'] ?? 'bg-primary' }} transition-all" data-usage-bar style="width: {{ $bar['percentage'] ?? 0 }}%;"></div>
                </div>
            </div>
        @endforeach
    </div>
@endif
