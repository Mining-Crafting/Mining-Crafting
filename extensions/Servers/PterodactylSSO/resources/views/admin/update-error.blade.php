<div class="my-8 overflow-hidden rounded-xl border border-neutral bg-background-secondary shadow-sm" style="margin: 2rem 0;">
    <div class="border-b border-neutral px-6 py-5" style="padding: 1.5rem 1.75rem 1.25rem 1.75rem;">
        <h2 class="text-xl font-semibold text-danger" style="margin: 0;">{{ $title }}</h2>
        <p class="mt-1 text-base text-muted" style="margin: 0.6rem 0 0 0;">Fix the issues below and try again.</p>
    </div>

    <div class="space-y-6 px-6 py-6" style="padding: 1.5rem 1.75rem 1.75rem 1.75rem; display: flex; flex-direction: column; gap: 1.25rem;">
        <div class="rounded-lg border border-danger/40 bg-danger/10 px-5 py-4" style="padding: 1rem 1.2rem;">
            <ul class="list-disc space-y-1 pl-5 text-sm text-danger">
                @foreach($messages as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>

        <div class="flex flex-col gap-3 sm:flex-row" style="display: flex; flex-wrap: wrap; gap: 0.9rem;">
            <button type="button" onclick="window.location.reload()" class="inline-flex items-center justify-center rounded-lg bg-muted px-6 py-3 text-sm font-semibold text-inverted transition hover:bg-muted/80 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-muted">
                Reload
            </button>
            <button type="button" onclick="history.back()" class="inline-flex items-center justify-center rounded-lg bg-danger px-6 py-3 text-sm font-semibold text-inverted transition hover:bg-danger/90 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-danger">
                Go Back
            </button>
        </div>
    </div>
</div>
