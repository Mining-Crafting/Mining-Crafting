<div class="pas-stack fi-page-header-main-ctn">
    {{-- Header --}}
    <x-filament::section class="pas-section">
        <div class="pas-inner">
            <div class="pas-head">
                <div>
                    <div class="pas-title">Ptero Auto Stock</div>
                    <div class="pas-desc">Live preview of Pterodactyl node resources • manual stock refresh & logs.</div>
                </div>
                <div class="pas-actions">
                    <x-filament::button wire:click.prevent="refreshStats" color="gray" icon="heroicon-o-arrow-path">Refresh</x-filament::button>
                    <x-filament::button wire:click.prevent="runManual" color="success" icon="heroicon-o-bolt">Manual Update</x-filament::button>
                </div>
            </div>
        </div>
    </x-filament::section>

    {{-- Settings (Tabs) --}}
    <x-filament::section class="pas-section">
        <x-slot name="heading">Settings</x-slot>
        <x-slot name="description">Configure exclusions and advanced options for the auto-stock scheduler.</x-slot>

        <div class="pas-inner pas-form">
            {{ $this->form }}

            <div class="pas-form-actions">
                <x-filament::button wire:click.prevent="saveSettings" color="primary" icon="heroicon-o-check">
                    Save settings
                </x-filament::button>
            </div>
        </div>
    </x-filament::section>

    {{-- Nodes --}}
    <x-filament::section class="pas-section">
        <x-slot name="heading">Nodes</x-slot>
        <x-slot name="description">RAM/DISK capacity and how many product instances can fit into a given node.</x-slot>

        <div class="pas-inner">
            @forelse ($this->nodeCards as $node)
                @php
                    $ramUsed = max(0, min(100, (int)($node['used_ram_pct'] ?? 0)));
                    $diskUsed = max(0, min(100, (int)($node['used_disk_pct'] ?? 0)));
                @endphp

                <div class="pas-node" wire:key="pas-node-{{ $node['id'] }}">
                    <div class="pas-node-top">
                        <div>
                            <div class="pas-node-id">Node #{{ $node['id'] }}</div>
                            <div class="pas-node-name">{{ $node['name'] }}</div>
                        </div>
                        <div class="pas-chip" title="Location ID">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M12 21s7-4.7 7-11a7 7 0 1 0-14 0c0 6.3 7 11 7 11z" stroke="currentColor" stroke-width="1.4"/>
                                <circle cx="12" cy="10" r="2.4" fill="currentColor"/>
                            </svg>
                            Loc {{ $node['location_id'] ?? '—' }}
                        </div>
                    </div>

                    <div class="pas-metric" role="group" aria-label="RAM">
                        <div class="pas-metric-head">
                            <span>RAM (MiB)</span>
                            <span>{{ number_format($node['free_ram']) }} / {{ number_format($node['total_ram']) }}</span>
                        </div>
                        <div class="pas-bar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $ramUsed }}">
                            <div class="pas-fill" style="width: {{ $ramUsed }}%"></div>
                        </div>
                    </div>

                    <div class="pas-metric" role="group" aria-label="DISK">
                        <div class="pas-metric-head">
                            <span>DISK (MiB)</span>
                            <span>{{ number_format($node['free_disk']) }} / {{ number_format($node['total_disk']) }}</span>
                        </div>
                        <div class="pas-bar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $diskUsed }}">
                            <div class="pas-fill teal" style="width: {{ $diskUsed }}%"></div>
                        </div>
                    </div>

                    <div class="pas-slots">
                        <div class="pas-slots-title">Fits (per product)</div>

                        @if (!empty($node['slots']))
                            <div class="pas-slots-list">
                                @foreach ($node['slots'] as $slot)
                                    <div class="pas-slot" wire:key="pas-slot-{{ $node['id'] }}-{{ md5(($slot['product_name'] ?? '') . ($slot['ram'] ?? '') . ($slot['disk'] ?? '')) }}">
                                        <div>
                                            <div class="pas-slot-name">{{ $slot['product_name'] }}</div>
                                            <div class="pas-slot-meta">{{ $slot['ram'] }} MiB RAM • {{ $slot['disk'] }} MiB Disk</div>
                                        </div>
                                        <div class="pas-badge" title="Number of possible instances">{{ (int) ($slot['slots'] ?? 0) }}</div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="pas-empty">
                                No products are directly assigned to this node.
                                <div style="margin-top:10px">
                                    <x-filament::button wire:click.prevent="refreshStats" size="sm" color="gray">Refresh</x-filament::button>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            @empty
                <div class="pas-empty">
                    No node data available.
                    <div style="margin-top:10px">
                        <x-filament::button wire:click.prevent="refreshStats" size="sm" color="gray">Refresh</x-filament::button>
                    </div>
                </div>
            @endforelse
        </div>
    </x-filament::section>

    {{-- LOGS (Filament Table) --}}
    <x-filament::section class="pas-section pas-table-scope">
        <x-slot name="heading">Recent stock updates</x-slot>
        <x-slot name="description">List of runs (auto / manual), status and summary.</x-slot>
        <div class="pas-inner">
            {{ $this->table }}
        </div>
    </x-filament::section>
</div>


<style wire:ignore>
    :root {
        --pas-card: #0f1626; --pas-card-2:#0c1322; --pas-text:#e6edf6; --pas-muted:#9aa7bd;
        --pas-border: rgba(126,144,180,.18); --pas-blue-1:#5b8cff; --pas-blue-2:#6fd6ff;
        --pas-teal-1:#15e0b9; --pas-teal-2:#00b3ff; --pas-radius:16px;
        --pas-shadow: 0 24px 60px rgba(0,15,40,.45), inset 0 1px 0 rgba(255,255,255,.04);
        --pas-shadow-soft: 0 12px 30px rgba(0,15,40,.35);
        --pas-grad-border: linear-gradient(180deg, rgba(91,140,255,.35), rgba(0,0,0,0) 70%);
        --pas-grad-card:
            radial-gradient(1200px 600px at 110% -10%, rgba(26,66,255,.10), transparent 50%),
            radial-gradient(900px 500px at -10% 110%, rgba(0,204,255,.10), transparent 50%),
            linear-gradient(180deg, rgba(255,255,255,.02), rgba(255,255,255,0));
    }
    :root:not(.dark){
        --pas-card:#fff; --pas-card-2:#f9fbff; --pas-text:#0e1525; --pas-muted:#5b6b82;
        --pas-border:rgba(12,23,44,.12);
        --pas-shadow:0 20px 50px rgba(10,30,70,.08), inset 0 1px 0 rgba(255,255,255,.6);
        --pas-shadow-soft:0 12px 30px rgba(10,30,70,.06);
        --pas-grad-card:
            radial-gradient(1200px 600px at 110% -10%, rgba(26,66,255,.06), transparent 55%),
            radial-gradient(900px 500px at -10% 110%, rgba(0,204,255,.06), transparent 55%),
            linear-gradient(180deg, rgba(10,30,70,.02), rgba(10,30,70,0));
    }
    .pas-stack{display:grid;gap:22px;}

    .pas-section{position:relative;border-radius:var(--pas-radius);padding:18px 18px 14px;
        background:var(--pas-card);color:var(--pas-text);box-shadow:var(--pas-shadow);overflow:hidden;isolation:isolate}
    .pas-section::before{content:"";position:absolute;inset:0;background:var(--pas-grad-card);pointer-events:none;z-index:0}
    .pas-section::after{content:"";position:absolute;inset:0;border-radius:inherit;padding:1px;
        background:var(--pas-grad-border);-webkit-mask:linear-gradient(#000 0 0) content-box,linear-gradient(#000 0 0);
        -webkit-mask-composite:xor;mask-composite:exclude;pointer-events:none;z-index:1}
    .pas-inner{position:relative;z-index:2}

    .pas-head{display:flex;align-items:center;justify-content:space-between;gap:16px}
    .pas-title{font-size:20px;font-weight:800;letter-spacing:.2px}
    .pas-desc{margin-top:6px;font-size:13px;color:var(--pas-muted)}
    .pas-actions{display:flex;flex-wrap:wrap;gap:10px}
    .pas-actions .fi-btn{border-radius:12px!important;box-shadow:var(--pas-shadow-soft)}

    .pas-form{display:grid;gap:16px}
    .pas-form .fi-fo{--fi-fo-fieldset-grid: minmax(0,1fr);}
    .pas-form .fi-fo-tabs{background:transparent}
    .pas-form .fi-fo-tabs .fi-tabs {background:transparent}
    .pas-form .fi-fo-tabs .fi-tabs-nav {border-radius:12px;border:1px solid var(--pas-border);background:linear-gradient(180deg,rgba(255,255,255,.02),rgba(255,255,255,0))}
    .pas-form .fi-fo-tabs .fi-tabs-item{border-radius:10px}
    .pas-form .fi-fo-tabs .fi-tabs-item.fi-ac-tab-active{background:linear-gradient(180deg,rgba(111,214,255,.14),rgba(111,214,255,0));box-shadow:inset 0 0 0 1px rgba(111,214,255,.22)}
    .pas-form .fi-fo-field-wrp{border-radius:12px;border:1px solid var(--pas-border);padding:12px;background:linear-gradient(180deg,rgba(255,255,255,.02),rgba(255,255,255,0))}
    .pas-form .fi-in-field-wrp{border-radius:10px}
    .pas-form .fi-input, .pas-form .fi-select{background-color:rgba(255,255,255,.04);border-radius:10px}
    .pas-form .fi-input:focus, .pas-form .fi-select:focus{box-shadow:0 0 0 3px rgba(111,214,255,.25)}
    .pas-form .fi-fo-helper-text{color:var(--pas-muted)}
    .pas-form-actions{display:flex;justify-content:flex-end;margin-top:6px}

    .pas-node{background:var(--pas-card-2);border:1px solid var(--pas-border);border-radius:14px;padding:14px;
        transition:transform .25s,box-shadow .25s,border-color .25s;box-shadow:0 6px 18px rgba(0,20,60,.15)}
    .pas-node:hover{transform:translateY(-2px);border-color:rgba(111,214,255,.25);box-shadow:0 16px 42px rgba(0,25,70,.22)}
    .pas-node-top{display:flex;align-items:flex-start;justify-content:space-between;gap:14px}
    .pas-node-id{font-size:11px;color:var(--pas-muted);letter-spacing:.04em}
    .pas-node-name{font-size:16px;font-weight:700}
    .pas-chip{display:inline-flex;align-items:center;gap:6px;padding:6px 10px;border-radius:999px;border:1px solid var(--pas-border);
        background:rgba(91,140,255,.10);color:#6fd6ff;font-size:12px;font-weight:600;box-shadow:inset 0 0 0 1px rgba(91,140,255,.18);backdrop-filter:blur(4px)}

    .pas-metric{margin-top:14px}
    .pas-metric-head{display:flex;justify-content:space-between;align-items:center;font-size:12px;color:var(--pas-muted)}
    .pas-bar{height:10px;margin-top:7px;border-radius:999px;overflow:hidden;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.06)}
    :root:not(.dark) .pas-bar{background:rgba(10,30,70,.06);border-color:rgba(10,30,70,.08)}
    .pas-fill{height:100%;background:linear-gradient(90deg,var(--pas-blue-1),var(--pas-blue-2));
        box-shadow:inset 0 0 0 1px rgba(255,255,255,.25);position:relative;overflow:hidden}
    .pas-fill.teal{background:linear-gradient(90deg,var(--pas-teal-1),var(--pas-teal-2))}
    .pas-fill::after{content:"";position:absolute;inset:0;background:repeating-linear-gradient(135deg,rgba(255,255,255,.12) 0 8px,rgba(255,255,255,0) 8px 16px);
        mix-blend-mode:overlay;animation:pasShine 2.6s linear infinite;opacity:.35}
    @keyframes pasShine{to{transform:translateX(24%)}}

    .pas-slots{margin-top:16px}
    .pas-slots-title{font-size:10px;text-transform:uppercase;letter-spacing:.14em;color:var(--pas-muted);margin-bottom:8px}
    .pas-slots-list{border:1px solid var(--pas-border);border-radius:12px;overflow:hidden}
    .pas-slot{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 12px;background:linear-gradient(180deg,rgba(255,255,255,.02),rgba(255,255,255,0))}
    .pas-slot + .pas-slot{border-top:1px solid var(--pas-border)}
    .pas-slot-name{font-size:13px;font-weight:700;max-width:54ch;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .pas-slot-meta{font-size:12px;color:var(--pas-muted);margin-top:2px}
    .pas-badge{display:inline-flex;align-items:center;justify-content:center;min-width:38px;padding:6px 10px;border-radius:999px;
        font-size:12px;font-weight:800;color:#0a1320;background:linear-gradient(180deg,#bff1ff,#80e7ff);
        box-shadow:0 6px 16px rgba(0,200,255,.25), inset 0 0 0 1px rgba(255,255,255,.6)}

    .pas-empty{text-align:center;color:var(--pas-muted);border:1px dashed var(--pas-border);border-radius:14px;padding:18px;
        background:linear-gradient(180deg,rgba(255,255,255,.03),rgba(255,255,255,0))}
    .pas-table-scope .fi-ta{--fi-color-bg:var(--pas-card);}
</style>
