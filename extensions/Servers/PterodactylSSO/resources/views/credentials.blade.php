<div class="my-8 overflow-hidden rounded-xl border border-neutral bg-background-secondary shadow-sm" style="margin: 2rem 0;">
    <div class="border-b border-neutral px-7 py-6" style="padding: 1.5rem 1.75rem 1.25rem 1.75rem;">
        <h2 class="text-xl font-semibold text-foreground" style="margin: 0;">Server Credentials</h2>
        <p class="mt-2 text-base text-muted" style="margin: 0.6rem 0 0 0;">Everything you need to reach your Pterodactyl panel.</p>
    </div>

    <div class="space-y-7 px-7 py-7" style="padding: 1.5rem 1.75rem 1.75rem 1.75rem; display: flex; flex-direction: column; gap: 1.25rem;">
        <div class="grid grid-cols-1 gap-6 md:grid-cols-2" style="display: grid; gap: 1rem;">
            <div class="space-y-3" style="display: flex; flex-direction: column; gap: 0.6rem;">
                <label class="text-base font-semibold text-muted" style="margin: 0;">Server Name</label>
                <div class="flex overflow-hidden rounded-lg border border-neutral bg-background" style="display: flex; overflow: hidden;">
                    <input
                        type="text"
                        value="{{ $serverName }}"
                        data-copy-value="{{ $serverName }}"
                        readonly
                        class="h-12 w-full border-none bg-transparent px-4 text-base font-medium focus:outline-none"
                        style="height: 3rem; width: 100%; padding: 0 0.9rem;"
                    >
                    <button
                        type="button"
                        onclick="window.pterodactylSSO.copy(this.previousElementSibling.dataset.copyValue)"
                        aria-label="Copy server name"
                        class="h-12 border-l border-neutral px-5 text-sm font-semibold text-foreground transition hover:bg-neutral/20"
                        style="height: 3rem; padding: 0 1rem; min-width: 4.25rem;"
                    >
                        Copy
                    </button>
                </div>
            </div>

            <div class="space-y-3" style="display: flex; flex-direction: column; gap: 0.6rem;">
                <label class="text-base font-semibold text-muted" style="margin: 0;">Server ID</label>
                <div class="flex overflow-hidden rounded-lg border border-neutral bg-background" style="display: flex; overflow: hidden;">
                    <input
                        type="text"
                        value="{{ $serverIdentifier }}"
                        data-copy-value="{{ $serverIdentifier }}"
                        readonly
                        class="h-12 w-full border-none bg-transparent px-4 text-base font-medium focus:outline-none"
                        style="height: 3rem; width: 100%; padding: 0 0.9rem;"
                    >
                    <button
                        type="button"
                        onclick="window.pterodactylSSO.copy(this.previousElementSibling.dataset.copyValue)"
                        aria-label="Copy server identifier"
                        class="h-12 border-l border-neutral px-5 text-sm font-semibold text-foreground transition hover:bg-neutral/20"
                        style="height: 3rem; padding: 0 1rem; min-width: 4.25rem;"
                    >
                        Copy
                    </button>
                </div>
            </div>
        </div>

        <div class="space-y-3" style="display: flex; flex-direction: column; gap: 0.6rem;">
            <label class="text-base font-semibold text-muted" style="margin: 0;">Email</label>
            <div class="flex overflow-hidden rounded-lg border border-neutral bg-background" style="display: flex; overflow: hidden;">
                <input
                    type="text"
                    value="{{ $userEmail }}"
                    data-copy-value="{{ $userEmail }}"
                    readonly
                    class="h-12 w-full border-none bg-transparent px-4 text-base font-medium focus:outline-none"
                    style="height: 3rem; width: 100%; padding: 0 0.9rem;"
                >
                <button
                    type="button"
                    onclick="window.pterodactylSSO.copy(this.previousElementSibling.dataset.copyValue)"
                    aria-label="Copy email"
                    class="h-12 border-l border-neutral px-5 text-sm font-semibold text-foreground transition hover:bg-neutral/20"
                    style="height: 3rem; padding: 0 1rem; min-width: 4.25rem;"
                >
                    Copy
                </button>
            </div>
        </div>

        <div class="rounded-lg border border-neutral bg-background px-6 py-5" style="padding: 1.25rem 1.35rem;">
            <h3 class="text-lg font-semibold text-foreground" style="margin: 0;">Access Information</h3>
            <p class="mt-3 text-base text-muted" style="margin: 0.75rem 0 0 0;">
                Panel URL:
                <a href="{{ $panelUrl }}" target="_blank" class="break-all font-medium text-primary underline-offset-2 hover:underline">{{ $panelUrl }}</a>
            </p>
            <p class="mt-3 text-base leading-relaxed text-muted" style="margin: 0.75rem 0 0 0;">
                Panel passwords are no longer stored here. Use <strong>Auto Login</strong> for one-click access or generate a fresh password if required.
            </p>
        </div>
    </div>
</div>

@once
    <script>
        window.pterodactylSSO = window.pterodactylSSO || {
            copy(value) {
                if (!value) {
                    return;
                }

                if (!navigator.clipboard || !navigator.clipboard.writeText) {
                    return window.pterodactylSSO.fallbackCopy(value);
                }

                navigator.clipboard.writeText(value).then(() => {
                    window.pterodactylSSO.notify('Copied to clipboard');
                }).catch(() => window.pterodactylSSO.fallbackCopy(value));
            },
            fallbackCopy(value) {
                const area = document.createElement('textarea');
                area.value = value;
                area.style.position = 'fixed';
                area.style.left = '-9999px';
                document.body.appendChild(area);
                area.focus();
                area.select();
                try {
                    document.execCommand('copy');
                    window.pterodactylSSO.notify('Copied to clipboard');
                } catch (err) {
                    window.pterodactylSSO.notify('Copy failed, copy manually', true);
                }
                document.body.removeChild(area);
            },
            notify(message, isError = false) {
                if (window.Alpine && Alpine.store && Alpine.store('notifications')) {
                    Alpine.store('notifications').addNotification([{ message, type: isError ? 'error' : 'success' }]);
                    return;
                }
                if (isError) {
                    console.error(message);
                } else {
                    console.log(message);
                }
            }
        };
    </script>
@endonce
