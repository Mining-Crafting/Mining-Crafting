<div class="my-8 overflow-hidden rounded-xl border border-neutral bg-background-secondary shadow-sm" style="margin: 2rem 0;">
    <div class="border-b border-neutral px-7 py-6" style="padding: 1.5rem 1.75rem 1.25rem 1.75rem;">
        <h2 class="text-xl font-semibold text-foreground" style="margin: 0;">Generate New Password</h2>
        <p class="mt-2 text-base text-muted" style="margin: 0.6rem 0 0 0;">Confirm the action to rotate the panel password.</p>
    </div>

    <div class="space-y-7 px-7 py-7" style="padding: 1.5rem 1.75rem 1.75rem 1.75rem; display: flex; flex-direction: column; gap: 1.25rem;">
        <div class="rounded-lg border border-warning/40 bg-warning/10 px-6 py-5 text-base text-warning" style="padding: 1.1rem 1.25rem;">
            <p class="font-semibold">Regenerating the password immediately invalidates the old one.</p>
            <div class="mt-2 space-y-1" style="margin-top: 0.5rem;">
                <p>Existing sessions signed in with the old password may be disconnected.</p>
                <p>Share the new credentials securely once generation completes.</p>
            </div>
        </div>

        <form method="POST" action="{{ $confirmUrl }}" class="flex flex-wrap gap-4" style="display: flex; flex-wrap: wrap; gap: 0.9rem;">
            @csrf
            <button
                type="submit"
                class="inline-flex items-center justify-center rounded-lg bg-primary px-7 py-3 text-base font-semibold text-white transition hover:bg-primary/90 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                style="padding: 0.75rem 1.5rem;"
            >
                Generate Password
            </button>
            <a
                href="{{ $cancelUrl }}"
                class="inline-flex items-center justify-center rounded-lg border border-neutral bg-background px-7 py-3 text-base font-semibold text-foreground transition hover:bg-neutral/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neutral"
                style="padding: 0.75rem 1.5rem;"
            >
                Cancel
            </a>
        </form>
    </div>
</div>
