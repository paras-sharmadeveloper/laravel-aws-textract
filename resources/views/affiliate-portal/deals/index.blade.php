{{--
    My deals (design: AffiliatePortal.dc.html): stats, search, the 7-stage board, and the deal
    panel. The panel opens with ?deal={id}, so every card is a plain link and works without JS.
--}}
@extends('affiliate-portal.layout')

@section('title', $selected ? $selected->business_name . ' · My deals' : 'My deals')

@php
    use App\Models\AffiliatePortal\Deal;

    $tz = config('merchant-application.timezone');
    $rep = config('affiliate-portal.rep');
    $link = $account->affiliate?->link();
    $boardUrl = fn(array $extra = []) => route('portal.deals.index', array_filter(['q' => $term] + $extra));
    $stats = [
        ['ALL DEALS', $stats['total'], ''],
        ['IN PROGRESS', $stats['active'], ''],
        ['WON · FUNDED', $stats['funded'], 'is-gold'],
        ['DOES NOT QUALIFY', $stats['lost'], 'is-lost'],
        ['WAITING ON YOU', $stats['waiting'], 'is-warm'],
    ];
    $docRows = ['owner_id' => 'Owner ID', 'bank' => 'Bank statements (3 months)', 'processing' => 'Processing statements (3 months)', 'projections' => '1st Year Projections'];
@endphp

@section('content')
    <div class="portal-head">
        <div>
            <div class="portal-eyebrow">Welcome back, {{ $account->firstName() }}</div>
            <h1>My deals</h1>
        </div>
        @include('affiliate-portal.partials.refresh-button')
        @if ($link)
            <div class="portal-link-box">
                <div>
                    <small>YOUR SUBMIT LINK</small>
                    <strong>{{ preg_replace('#^https?://#', '', $link) }}</strong>
                </div>
                <button type="button" class="portal-btn" data-copy="{{ $link }}">Copy link</button>
            </div>
        @endif
    </div>

    <div class="portal-stats">
        @foreach ($stats as [$label, $value, $class])
            <div class="portal-stat {{ $class }}"><span>{{ $label }}</span><strong>{{ $value }}</strong></div>
        @endforeach
    </div>

    <form method="GET" action="{{ route('portal.deals.index') }}" class="deals-search" role="search">
        <label for="q" class="sr-only">Search deals</label>
        <input id="q" name="q" type="search" class="portal-input" value="{{ $term }}" placeholder="Search business or owner">
        <button type="submit" class="portal-btn">Search</button>
        @if ($term !== '')
            <a href="{{ route('portal.deals.index') }}" class="portal-btn portal-btn-ghost">Clear</a>
        @endif
        <span class="portal-muted">Click a deal to see documents and its timeline</span>
    </form>

    <div class="deals-board" aria-label="Deals by stage">
        @foreach ($columns as $column)
            <section class="deals-col" aria-labelledby="col-{{ $column['key'] }}">
                <header>
                    <h2 id="col-{{ $column['key'] }}"><span class="dot" style="background: {{ $column['color'] }}"></span>{{ $column['label'] }}</h2>
                    <span class="deals-count">{{ $column['deals']->count() }}</span>
                </header>
                {{-- Pipedrive stages per column: hidden from affiliates (config affiliate-portal-pipedrive.show_stage_map) --}}
                @if (config('affiliate-portal-pipedrive.show_stage_map'))
                @php
                    // The Pipedrive Merchants stages that land in this column
                    $names = config('affiliate-portal-pipedrive.stage_names');
                    $from = collect(config('affiliate-portal-pipedrive.stage_map'))
                        ->filter(fn($col, $id) => $col === $column['key'] || ($col === null && in_array($column['key'], ['referred', 'docs_in'], true)))
                        ->keys()->map(fn($id) => $names[$id] ?? "Stage {$id}");
                    $from = match ($column['key']) {
                        'referred' => $from->map(fn($n) => "{$n} (documents missing)"),
                        'docs_in' => $from->map(fn($n) => "{$n} (documents in)"),
                        'funded' => $from->push('any Won deal'),
                        'lost' => collect(['any Lost deal']),
                        default => $from,
                    };
                @endphp
                <p class="deals-col-map"><span>Pipedrive:</span> {{ $from->implode(', ') ?: '—' }}</p>
                @endif

                @forelse ($column['deals'] as $deal)
                    @php
                        $uploaded = $deal->requiredUploaded();
                        $total = $deal->requiredTotal();
                    @endphp
                    <a href="{{ $boardUrl(['deal' => $deal->id]) }}" class="deal-card" @if ($selected?->id === $deal->id) aria-current="true" @endif>
                        @if ($deal->isWaitingOnAffiliate())
                            <span class="deal-flag">WAITING ON YOU</span>
                        @endif
                        <span class="deal-biz">{{ $deal->business_name }}</span>
                        <span class="deal-owner">{{ $deal->ownerName() }}</span>
                        @if ($deal->stage === 'referred' || $deal->needsDocuments())
                            <span class="deal-docs">
                                <span><span>Documents</span><span>{{ $uploaded }} of {{ $total }}</span></span>
                                <span class="deal-bar" aria-hidden="true"><i style="width: {{ $total ? round($uploaded / $total * 100) : 0 }}%"></i></span>
                            </span>
                        @endif
                        <span class="deal-foot">
                            <span>Sent {{ $deal->created_at->timezone($tz)->format('M j') }}</span>
                            <span class="{{ $deal->isLate() ? 'is-late' : '' }}">{{ $deal->isFunded() ? 'Funded' : ($deal->isLost() ? 'Does not qualify · ' . ($deal->stage_changed_at ?? $deal->updated_at)->timezone($tz)->format('M j') : $deal->daysInStage() . ' ' . \Illuminate\Support\Str::plural('day', $deal->daysInStage()) . ' here') }}</span>
                        </span>
                    </a>
                @empty
                    <div class="deals-empty">{{ $term !== '' ? 'No matches' : 'No deals here yet' }}</div>
                @endforelse
            </section>
        @endforeach
    </div>

    @if ($stats[0][1] === 0)
        <p class="portal-muted">No deals yet. Share your submit link with restaurant and bar owners, or open
            <a href="{{ route('portal.applications.index') }}" class="portal-inline-link">My applications</a> for merchants who applied through your link.</p>
    @endif

    @if ($selected)
        @php
            $waiting = $selected->isWaitingOnAffiliate();
            $progress = $selected->documentProgress();
            $reached = $selected->events->groupBy('stage')->map(fn($events) => $events->last()->occurred_at);
            // The timeline shows the path to Funded; a lost deal stops where it was before it was lost
            $timeline = array_keys(array_diff_key(Deal::STAGES, ['lost' => true]));
            $current = $selected->isLost()
                ? (int) max(0, ...$selected->events->pluck('stage')->map(fn($s) => array_search($s, $timeline, true))->filter(fn($i) => $i !== false)->push(0)->all())
                : $selected->stageIndex();
        @endphp
        <a href="{{ $boardUrl() }}" class="deal-scrim" tabindex="-1" aria-hidden="true"></a>
        <aside class="deal-panel" id="dealPanel" role="dialog" aria-modal="true" aria-labelledby="dealTitle" tabindex="-1" data-close-url="{{ $boardUrl() }}">
            <div class="deal-panel-head">
                <div>
                    <span class="portal-eyebrow">{{ strtoupper($selected->stageLabel()) }}</span>
                    <h2 id="dealTitle">{{ $selected->business_name }}</h2>
                    <span class="deal-panel-sub">{{ $selected->ownerName() }} · {{ $selected->locations }} {{ \Illuminate\Support\Str::plural('location', (int) $selected->locations) }}</span>
                    <span class="deal-origin {{ $selected->origin()[1] }}">{{ $selected->origin()[0] }}</span>
                </div>
                <a href="{{ $boardUrl() }}" class="deal-close" aria-label="Close deal details">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"></path></svg>
                </a>
            </div>

            <div class="deal-next {{ $waiting ? 'is-waiting' : '' }}">
                <span>{{ $waiting ? 'WAITING ON YOU' : 'WHAT HAPPENS NEXT' }}</span>
                <p>{{ $selected->nextStep() }}</p>
            </div>

            @include('affiliate-portal.deals.agreement', ['deal' => $selected])

            @if ($selected->stage === 'referred' || $selected->needsDocuments())
                <div class="deal-box">
                    <div class="deal-box-head"><span>REQUIRED DOCUMENTS</span><strong>{{ $selected->requiredUploaded() }} of {{ $selected->requiredTotal() }} uploaded</strong></div>
                    @foreach ($progress as $category => $slot)
                        @php $done = $slot['have'] >= $slot['need']; @endphp
                        <div class="deal-doc">
                            <span><span class="dot {{ $done ? 'is-done' : ($slot['have'] ? 'is-part' : 'is-missing') }}"></span>{{ $docRows[$category] ?? $category }}</span>
                            <strong class="{{ $done ? 'is-done' : '' }}">{{ $slot['need'] === 1 ? ($done ? 'Received' : 'Missing') : $slot['have'] . ' of ' . $slot['need'] }}</strong>
                        </div>
                    @endforeach

                    <div class="deal-actions">
                        @if (view()->exists('affiliate-portal.deals.upload'))
                            <a href="{{ route('portal.deals.upload', $selected) }}" class="portal-btn">Upload missing docs</a>
                        @endif
                        @if ($selected->owner_email || $selected->owner_phone)
                            <form method="POST" action="{{ route('portal.deals.resend', $selected) }}">
                                @csrf
                                <button type="submit" class="portal-btn portal-btn-ghost">{{ $selected->owner_link_sent_at ? "Resend owner's link" : "Send owner a link" }}</button>
                            </form>
                        @endif
                    </div>
                    @if ($selected->owner_link_sent_at)
                        <span class="portal-muted">Owner's upload link last sent {{ $selected->owner_link_sent_at->timezone($tz)->format('M j') }}
                            · {{ $selected->owner_link_opened_at ? 'opened ' . $selected->owner_link_opened_at->timezone($tz)->format('M j') : 'not opened yet' }}</span>
                    @endif
                </div>
            @else
                <div class="deal-done">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7"></path></svg>
                    All required documents received
                </div>
            @endif

            <div>
                <div class="deal-label">TIMELINE</div>
                <ol class="deal-timeline">
                    @foreach ($timeline as $i => $stage)
                        @php $state = $i < $current || ($i === $current && $selected->isLost()) ? 'is-done' : ($i === $current ? 'is-now' : ''); @endphp
                        <li class="{{ $state }}" @if ($i === $current) aria-current="step" @endif>
                            <span class="deal-timeline-dot" aria-hidden="true"></span>
                            <span class="deal-timeline-label">{{ Deal::STAGES[$stage]['label'] }}</span>
                            <span class="deal-timeline-date">{{ $i <= $current && isset($reached[$stage]) ? $reached[$stage]->timezone($tz)->format('M j') : '' }}</span>
                        </li>
                    @endforeach
                </ol>
                @if ($selected->isLost())
                    <p class="deal-lost-note">Does not qualify since {{ ($selected->stage_changed_at ?? $selected->updated_at)->timezone($tz)->format('M j, Y') }}</p>
                @endif
            </div>

            <div class="deal-contact">
                <div class="deal-label">YOUR DPS CONTACT</div>
                <strong>{{ $rep['name'] }}</strong>
                <span>{{ $rep['phone'] }} · <a href="mailto:{{ $rep['email'] }}" class="portal-inline-link">{{ $rep['email'] }}</a></span>
            </div>
        </aside>
    @endif
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('[data-copy]').forEach(function(button) {
            button.addEventListener('click', function() {
                navigator.clipboard.writeText(button.dataset.copy).then(function() {
                    button.textContent = 'Copied';
                    setTimeout(function() { button.textContent = 'Copy link'; }, 1600);
                });
            });
        });

        (function() {
            const panel = document.getElementById('dealPanel');
            if (!panel) return;
            panel.focus();
            document.body.classList.add('has-panel');
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') {
                    window.location.href = panel.dataset.closeUrl;
                    return;
                }
                // Keep Tab inside the panel while it is open
                if (e.key !== 'Tab') return;
                const items = panel.querySelectorAll('a[href], button:not([disabled])');
                const first = items[0];
                const last = items[items.length - 1];
                if (e.shiftKey && (document.activeElement === first || document.activeElement === panel)) {
                    e.preventDefault();
                    last.focus();
                } else if (!e.shiftKey && document.activeElement === last) {
                    e.preventDefault();
                    first.focus();
                }
            });
        })();
    </script>
@endpush
