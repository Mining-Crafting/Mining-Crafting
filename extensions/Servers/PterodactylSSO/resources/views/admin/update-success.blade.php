<div class="my-8 overflow-hidden rounded-xl border border-neutral bg-background-secondary shadow-sm" style="margin: 2rem 0;">
    <div class="border-b border-neutral px-6 py-5" style="padding: 1.5rem 1.75rem 1.25rem 1.75rem;">
        <h2 class="text-xl font-semibold text-success" style="margin: 0;">Properties Updated Successfully</h2>
        <p class="mt-1 text-base text-muted" style="margin: 0.6rem 0 0 0;">All server properties have been synchronised with the latest values.</p>
    </div>

    <div class="space-y-6 px-6 py-6" style="padding: 1.5rem 1.75rem 1.75rem 1.75rem; display: flex; flex-direction: column; gap: 1.25rem;">
        <div class="rounded-lg border border-success/40 bg-success/10 px-5 py-4" style="padding: 1rem 1.2rem;">
            <p class="text-base text-success" style="margin: 0;">Everything looks good. The stored metadata now matches Pterodactyl.</p>
        </div>

        <div class="rounded-lg border border-neutral bg-background px-5 py-4" style="padding: 1.1rem 1.25rem;">
            <h3 class="text-base font-semibold text-muted" style="margin: 0;">Updated values</h3>
            <dl class="mt-3 grid grid-cols-1 gap-3 text-sm text-muted md:grid-cols-2">
                <div><span class="font-medium text-foreground">Server ID:</span> {{ $serverId }}</div>
                <div><span class="font-medium text-foreground">Server Name:</span> {{ $serverName }}</div>
                <div><span class="font-medium text-foreground">Server Identifier:</span> {{ $serverIdentifier }}</div>
                <div><span class="font-medium text-foreground">User ID:</span> {{ $userId }}</div>
                <div class="md:col-span-2"><span class="font-medium text-foreground">User Email:</span> {{ $userEmail }}</div>
            </dl>
        </div>

        <div class="rounded-lg border border-secondary bg-secondary/10 px-5 py-4 text-sm text-secondary" style="padding: 1rem 1.2rem;">
            <h3 class="text-base font-semibold" style="margin: 0;">Next steps</h3>
            <ul class="mt-2 list-disc space-y-1 pl-5" style="margin: 0.65rem 0 0 0; padding-left: 1.25rem;">
                <li>Verify the panel shows the same identifiers.</li>
                <li>Trigger an SSO login to confirm credentials.</li>
                <li>Keep an eye on logs for the next few minutes.</li>
            </ul>
        </div>

        <div class="flex flex-col gap-3 sm:flex-row" style="display: flex; flex-wrap: wrap; gap: 0.9rem;">
            <button type="button" onclick="window.location.reload()" class="inline-flex items-center justify-center rounded-lg bg-success px-6 py-3 text-sm font-semibold text-inverted transition hover:bg-success/90 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-success">
                Refresh
            </button>
            <button type="button" onclick="history.back()" class="inline-flex items-center justify-center rounded-lg bg-muted px-6 py-3 text-sm font-semibold text-inverted transition hover:bg-muted/80 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-muted">
                Go Back
            </button>
        </div>
    </div>
</div>
