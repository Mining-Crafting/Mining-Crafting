<div class="rounded-lg border border-neutral bg-background px-5 py-5">
    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div>
            <h3 class="text-base font-semibold text-foreground">Console Access</h3>
            <p class="text-sm text-muted">Launch the panel console to run commands or review live output.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if(!empty($consoleLinks['panel']))
                <a href="{{ $consoleLinks['panel'] }}" target="_blank" class="inline-flex items-center rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-inverted hover:bg-primary/90">
                    Open Panel Console
                </a>
            @endif
            <button type="button" onclick="window.location.href='{{ $consoleLinks['auto_login'] ?? '?tab=auto_login' }}'" class="inline-flex items-center rounded-lg border border-neutral px-4 py-2 text-sm font-semibold text-foreground hover:bg-neutral/20">
                Auto Login
            </button>
        </div>
    </div>
    <p class="mt-4 text-sm leading-relaxed text-muted">
        Need historical output? Visit the panel console above or generate a new password from its dedicated tab.
    </p>
</div>
