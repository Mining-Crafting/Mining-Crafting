@if(!empty($error))
    <div class="rounded-lg border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger">
        <div>
            <strong class="block text-danger">We hit a snag</strong>
            <span class="text-danger/90">{{ $error }}</span>
        </div>
    </div>
@endif

@if(!empty($warnings))
    <div class="rounded-lg border border-warning/20 bg-warning/10 px-4 py-3 text-sm text-warning">
        <div class="space-y-1">
            <strong class="block text-warning">Heads up</strong>
            @foreach($warnings as $warning)
                <p class="text-warning/90">{{ $warning }}</p>
            @endforeach
        </div>
    </div>
@endif
