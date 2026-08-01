<div class="my-8 overflow-hidden rounded-xl border border-neutral bg-background-secondary shadow-sm" style="margin: 2rem 0;">
    <div class="flex items-center justify-between border-b border-neutral px-6 py-5" style="padding: 1.5rem 1.75rem 1.25rem 1.75rem;">
        <div>
            <h2 class="text-xl font-semibold" style="margin: 0;">Edit Server Properties</h2>
            <p class="mt-1 text-base text-muted" style="margin: 0.6rem 0 0 0;">Keep the stored panel identifiers in sync with Pterodactyl.</p>
        </div>
        <span class="hidden rounded-full bg-secondary/20 px-3 py-1 text-xs font-medium text-secondary md:inline">Admin only</span>
    </div>

    <div class="space-y-6 px-6 py-6" style="padding: 1.5rem 1.75rem 1.75rem 1.75rem; display: flex; flex-direction: column; gap: 1.25rem;">
        <div class="rounded-lg border border-secondary bg-secondary/10 px-5 py-4 text-sm text-secondary" style="padding: 1rem 1.2rem;">
            <h3 class="text-base font-semibold" style="margin: 0;">Heads up</h3>
            <p class="mt-2" style="margin: 0.6rem 0 0 0;">Updating these values affects how the extension communicates with your panel. Double-check before saving.</p>
        </div>

        <form method="POST" action="{{ $updateAction }}" class="space-y-6" style="display: flex; flex-direction: column; gap: 1.25rem;">
            @csrf

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2" style="display: grid; gap: 1rem;">
                <div class="space-y-2" style="display: flex; flex-direction: column; gap: 0.5rem;">
                    <label class="text-base font-medium text-muted" for="admin-server-id" style="margin: 0;">Server ID</label>
                    <input
                        id="admin-server-id"
                        type="text"
                        name="server_id"
                        value="{{ $serverId }}"
                        placeholder="e.g. 123"
                        class="w-full rounded-lg border border-neutral bg-background px-4 py-2.5 text-sm transition focus:border-secondary focus:outline-none focus:ring-2 focus:ring-secondary"
                        style="height: 3rem; width: 100%; padding: 0 0.9rem;"
                    >
                    <p class="text-sm text-muted" style="margin: 0;">Numeric ID from Pterodactyl.</p>
                </div>

                <div class="space-y-2" style="display: flex; flex-direction: column; gap: 0.5rem;">
                    <label class="text-base font-medium text-muted" for="admin-server-identifier" style="margin: 0;">Server Identifier</label>
                    <input
                        id="admin-server-identifier"
                        type="text"
                        name="server_identifier"
                        value="{{ $serverIdentifier }}"
                        placeholder="e.g. abc123def"
                        class="w-full rounded-lg border border-neutral bg-background px-4 py-2.5 text-sm transition focus:border-secondary focus:outline-none focus:ring-2 focus:ring-secondary"
                        style="height: 3rem; width: 100%; padding: 0 0.9rem;"
                    >
                    <p class="text-sm text-muted" style="margin: 0;">Short alpha-numeric identifier from Pterodactyl.</p>
                </div>
            </div>

            <div class="space-y-2" style="display: flex; flex-direction: column; gap: 0.5rem;">
                <label class="text-base font-medium text-muted" for="admin-server-name" style="margin: 0;">Server Name</label>
                <input
                    id="admin-server-name"
                    type="text"
                    name="server_name"
                    value="{{ $serverName }}"
                    placeholder="Display name"
                    class="w-full rounded-lg border border-neutral bg-background px-4 py-2.5 text-sm transition focus:border-secondary focus:outline-none focus:ring-2 focus:ring-secondary"
                    style="height: 3rem; width: 100%; padding: 0 0.9rem;"
                >
            </div>

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2" style="display: grid; gap: 1rem;">
                <div class="space-y-2" style="display: flex; flex-direction: column; gap: 0.5rem;">
                    <label class="text-base font-medium text-muted" for="admin-user-id" style="margin: 0;">User ID</label>
                    <input
                        id="admin-user-id"
                        type="text"
                        name="user_id"
                        value="{{ $userId }}"
                        placeholder="Pterodactyl user ID"
                        class="w-full rounded-lg border border-neutral bg-background px-4 py-2.5 text-sm transition focus:border-secondary focus:outline-none focus:ring-2 focus:ring-secondary"
                        style="height: 3rem; width: 100%; padding: 0 0.9rem;"
                    >
                </div>

                <div class="space-y-2" style="display: flex; flex-direction: column; gap: 0.5rem;">
                    <label class="text-base font-medium text-muted" for="admin-user-email" style="margin: 0;">User Email</label>
                    <input
                        id="admin-user-email"
                        type="email"
                        name="user_email"
                        value="{{ $userEmail }}"
                        placeholder="user@example.com"
                        class="w-full rounded-lg border border-neutral bg-background px-4 py-2.5 text-sm transition focus:border-secondary focus:outline-none focus:ring-2 focus:ring-secondary"
                        style="height: 3rem; width: 100%; padding: 0 0.9rem;"
                    >
                </div>
            </div>

            <div class="flex flex-col gap-3 sm:flex-row" style="display: flex; flex-wrap: wrap; gap: 0.9rem;">
                <button type="submit" class="inline-flex items-center justify-center rounded-lg bg-primary px-6 py-3 text-sm font-semibold text-inverted transition hover:bg-primary/90 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                    Save Changes
                </button>
                <button type="button" onclick="history.back()" class="inline-flex items-center justify-center rounded-lg bg-muted px-6 py-3 text-sm font-semibold text-inverted transition hover:bg-muted/80 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-muted">
                    Cancel
                </button>
            </div>
        </form>
    </div>
</div>
