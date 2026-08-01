<div class="my-8 overflow-hidden rounded-xl border border-neutral bg-background-secondary shadow-sm" style="margin: 2rem 0;">
    <div class="border-b border-neutral px-7 py-6" style="padding: 1.5rem 1.75rem 1.25rem 1.75rem;">
        <h2 class="text-xl font-semibold text-foreground" style="margin: 0;">Current Password Revealed</h2>
        <p class="mt-2 text-base text-muted" style="margin: 0.6rem 0 0 0;">Visible for a limited time. Copy it before it hides again.</p>
    </div>

    <div class="space-y-7 px-7 py-7" style="padding: 1.5rem 1.75rem 1.75rem 1.75rem; display: flex; flex-direction: column; gap: 1.25rem;">
        <div class="rounded-lg border border-primary/30 bg-primary/10 px-5 py-4 text-base text-primary" style="padding: 1rem 1.2rem;">
            <p class="font-semibold">Temporary visibility</p>
            <p class="mt-1" style="margin: 0.4rem 0 0 0;">This password hides automatically in 15 seconds. Copy or rotate it now if needed.</p>
        </div>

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

        <div class="space-y-3" style="display: flex; flex-direction: column; gap: 0.6rem;">
            <label class="text-base font-semibold text-primary" style="margin: 0;">Password</label>
            <div class="flex overflow-hidden rounded-lg border border-primary/40 bg-background" style="display: flex; overflow: hidden;">
                <input
                    type="password"
                    id="revealedPasswordField"
                    value="{{ $password }}"
                    data-copy-value="{{ $password }}"
                    readonly
                    class="h-12 w-full border-none bg-transparent px-4 text-base font-semibold text-foreground focus:outline-none"
                    style="height: 3rem; width: 100%; padding: 0 0.9rem;"
                >
                <button
                    type="button"
                    data-show-label="Show"
                    data-hide-label="Hide"
                    onclick="window.pterodactylSSO.toggleVisibility('revealedPasswordField', this)"
                    aria-label="Toggle password visibility"
                    class="h-12 border-l border-primary/30 px-5 text-sm font-semibold text-primary transition hover:bg-primary/10"
                    style="height: 3rem; padding: 0 1rem;"
                >
                    Show
                </button>
                <button
                    type="button"
                    id="revealedPasswordCopyButton"
                    onclick="window.pterodactylSSO.copy(document.getElementById('revealedPasswordField').dataset.copyValue)"
                    aria-label="Copy password"
                    class="h-12 border-l border-primary/30 px-5 text-sm font-semibold text-primary transition hover:bg-primary/10"
                    style="height: 3rem; padding: 0 1rem;"
                >
                    Copy
                </button>
            </div>
            <p class="text-sm text-primary" style="margin: 0;">The field resets automatically when time expires or if you leave the tab.</p>
        </div>

        <div class="rounded-lg border border-neutral bg-background px-6 py-5" style="padding: 1.25rem 1.35rem;">
            <h3 class="text-lg font-semibold text-foreground" style="margin: 0;">Access Information</h3>
            <p class="mt-3 text-base text-muted" style="margin: 0.75rem 0 0 0;">
                Panel URL:
                <a href="{{ $panelUrl }}" target="_blank" class="break-all font-medium text-primary underline-offset-2 hover:underline">{{ $panelUrl }}</a>
            </p>
            <p class="mt-3 text-base text-muted" style="margin: 0.75rem 0 0 0;">Use Auto Login for faster access when available.</p>
        </div>
    </div>
</div>

@once
    <script>
        window.pterodactylSSO = window.pterodactylSSO || {};
        if (!window.pterodactylSSO.copy) {
            window.pterodactylSSO.copy = function (value) {
                if (!value) {
                    return;
                }

                if (!navigator.clipboard || !navigator.clipboard.writeText) {
                    return window.pterodactylSSO.fallbackCopy(value);
                }

                navigator.clipboard.writeText(value).then(() => {
                    window.pterodactylSSO.notify('Copied to clipboard');
                }).catch(() => window.pterodactylSSO.fallbackCopy(value));
            };
            window.pterodactylSSO.fallbackCopy = function (value) {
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
            };
            window.pterodactylSSO.notify = function (message, isError = false) {
                if (window.Alpine && Alpine.store && Alpine.store('notifications')) {
                    Alpine.store('notifications').addNotification([{ message, type: isError ? 'error' : 'success' }]);
                    return;
                }
                if (isError) {
                    console.error(message);
                } else {
                    console.log(message);
                }
            };
        }
        window.pterodactylSSO.toggleVisibility = function (fieldId, trigger) {
            const field = document.getElementById(fieldId);
            if (!field) {
                return;
            }

            const showLabel = trigger?.dataset?.showLabel || 'Show';
            const hideLabel = trigger?.dataset?.hideLabel || 'Hide';
            if (field.type === 'password') {
                field.type = 'text';
                if (trigger) {
                    trigger.textContent = hideLabel;
                }
            } else {
                field.type = 'password';
                if (trigger) {
                    trigger.textContent = showLabel;
                }
            }
        };
    </script>
@endonce

<script>
    setTimeout(() => {
        const field = document.getElementById('revealedPasswordField');
        const copyButton = document.getElementById('revealedPasswordCopyButton');
        if (field) {
            field.type = 'password';
            field.value = '***************';
            field.dataset.copyValue = '';
        }
        if (copyButton) {
            copyButton.disabled = true;
            copyButton.classList.add('opacity-60', 'cursor-not-allowed');
        }
    }, {{ $autoHideMilliseconds }});
</script>
