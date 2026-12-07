{{--
    Commissions (design: Commissions.dc.html): totals, then the commission history with search,
    status filter and CSV export. Read-only; the filters are a plain GET form.
    [TODO] Payout terms line under "Commission history": the design only has a placeholder.
--}}
@extends('affiliate-portal.layout', ['styles' => ['portal-commissions']])

@section('title', 'Commissions')

@php
    use App\Models\AffiliatePortal\Commission;

    $tz = config('merchant-application.timezone');
    $money = fn($n) => '$' . number_format((float) $n, 0);
    // Pipedrive gives each deal's commission as a value; the rate stays empty unless DPS sets one
    $rate = fn($r) => $r === null ? '—' : rtrim(rtrim(number_format((float) $r, 2), '0'), '.') . '%';
    $plural = fn($n, $word) => $n . ' ' . \Illuminate\Support\Str::plural($word, $n);
    $q = (string) request('q', '');
    $status = (string) request('status', '');
    $totalFunded = Commission::forAffiliate($account->affiliate_id)->sum('funded_amount');
    $cards = [
        ['PAID', $money($summary['paid']), $summary['first_paid_at'] ? 'Since ' . $summary['first_paid_at']->format('M j, Y') : 'Nothing paid yet', 'is-green'],
        ['PENDING', $money($summary['pending']), 'From ' . $plural($summary['pending_count'], 'deal'), 'is-gold'],
        ['FUNDED DEALS', $summary['count'], $money($totalFunded) . ' total funded', ''],
        ['AVERAGE PER DEAL', $money($summary['avg']), 'Across ' . $plural($summary['count'], 'deal'), ''],
    ];
@endphp

@section('content')
    <div class="portal-head">
        <div>
            <div class="portal-eyebrow">Deals</div>
            <h1>Commissions</h1>
        </div>
    </div>

    <div class="comm-stats">
        @foreach ($cards as [$label, $value, $sub, $class])
            <div class="comm-stat {{ $class }}">
                <span>{{ $label }}</span>
                <strong>{{ $value }}</strong>
                <small>{{ $sub }}</small>
            </div>
        @endforeach
    </div>

    <div class="comm-head">
        <h2>Commission history</h2>
    </div>

    <div class="comm-table-card">
        <form method="GET" action="{{ route('portal.commissions') }}" class="comm-tools" role="search" id="commFilters">
            <div class="comm-search">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-4-4"></path></svg>
                <label for="cq" class="sr-only">Search merchants</label>
                <input id="cq" name="q" type="search" value="{{ $q }}" placeholder="Search merchants" maxlength="200">
            </div>
            <label for="cs" class="sr-only">Status</label>
            <select id="cs" name="status" class="comm-select">
                <option value="">All statuses · {{ $summary['count'] }}</option>
                @foreach (Commission::STATUSES as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <noscript><button type="submit" class="comm-btn">Filter</button></noscript>
            @if ($q !== '' || $status !== '')
                <a href="{{ route('portal.commissions') }}" class="comm-clear">Clear</a>
            @endif
            <span class="comm-grow"></span>
            @if ($summary['updated_at'])
                <span class="comm-updated">Updated {{ $summary['updated_at']->diffForHumans() }}</span>
            @endif
            <a href="{{ route('portal.commissions.export', array_filter(['q' => $q, 'status' => $status])) }}" class="comm-btn">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v12M7 11l5 5 5-5"></path><path d="M4 20h16"></path></svg>
                Export CSV
            </a>
        </form>

        <div class="comm-scroll">
            <table class="comm-table">
                <thead>
                    <tr>
                        <th scope="col" aria-sort="descending">Funding date <span aria-hidden="true">↓</span></th>
                        <th scope="col">Merchant</th>
                        <th scope="col">Type</th>
                        <th scope="col" class="num">Funded</th>
                        <th scope="col" class="num">Rate</th>
                        <th scope="col" class="num">Commission</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td>{{ $row->funded_at->format('M j, Y') }}</td>
                            <td class="biz">{{ $row->merchant_name }}</td>
                            <td class="muted">{{ $row->business_type ?: '—' }}</td>
                            <td class="num">{{ $money($row->funded_amount) }}</td>
                            <td class="num">{{ $rate($row->rate) }}</td>
                            <td class="num biz">{!! $row->amount === null ? '<span class="muted" title="DPS has not set the commission for this deal yet">Not set yet</span>' : e($money($row->amount)) !!}</td>
                            <td>
                                <span class="comm-badge is-{{ $row->status }}">{{ $row->statusLabel() }}</span>
                                @if ($row->status === 'paid' && $row->paid_at)
                                    <small class="comm-paid-on">{{ $row->paid_at->format('M j') }}</small>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="comm-empty">
                                @if ($q !== '' || $status !== '')
                                    No commissions match. <a href="{{ route('portal.commissions') }}" class="portal-inline-link">Clear the filters</a>
                                @else
                                    No commissions yet. They show here once a deal you referred is funded.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($rows->hasPages())
            <nav class="comm-pages" aria-label="Pages">
                <span>Showing {{ $rows->firstItem() }}–{{ $rows->lastItem() }} of {{ $rows->total() }}</span>
                <span>
                    @if ($rows->onFirstPage())
                        <span class="comm-btn is-off" aria-disabled="true">← Newer</span>
                    @else
                        <a href="{{ $rows->previousPageUrl() }}" class="comm-btn" rel="prev">← Newer</a>
                    @endif
                    @if ($rows->hasMorePages())
                        <a href="{{ $rows->nextPageUrl() }}" class="comm-btn" rel="next">Older →</a>
                    @else
                        <span class="comm-btn is-off" aria-disabled="true">Older →</span>
                    @endif
                </span>
            </nav>
        @endif
    </div>
@endsection

@push('scripts')
    <script>
        // Status filter applies as soon as it changes; search applies on Enter
        document.getElementById('cs').addEventListener('change', function() {
            this.form.submit();
        });
    </script>
@endpush
