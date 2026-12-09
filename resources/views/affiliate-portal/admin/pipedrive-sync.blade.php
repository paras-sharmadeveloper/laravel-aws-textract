{{--
    Admin → Pipedrive sync. "Fetch all leads" runs the full Pipedrive → portal sync in the queue;
    the result and the deals still missing from affiliate boards (with the reason) show below.
--}}
@extends('admin.layout')

@section('title', 'Pipedrive sync')

@php
    $state = $fetch['state'] ?? null;
    // A fetch that never finished (no queue worker) stops blocking the button after 15 minutes
    $busy = in_array($state, ['queued', 'running'], true)
        && \Illuminate\Support\Carbon::parse($fetch['started_at'] ?? now())->gt(now()->subMinutes(15));
    $stuck = in_array($state, ['queued', 'running'], true) && !$busy;
    $tz = config('merchant-application.timezone', 'America/New_York');
    $when = fn($iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->timezone($tz)->format('M j, Y g:i A') : '—';
    $report = $fetch['report'] ?? null;
    $counts = $fetch['counts'] ?? null;
    // Reasons an admin can fix, with what to do
    $fixes = [
        'No Affiliate set on the deal' => 'Set the Affiliate field on the deal in Pipedrive.',
        'Affiliate person has no email in Pipedrive' => "Add the affiliate's email to that person in Pipedrive.",
        'No portal affiliate with that email' => "Give the portal affiliate the same email as the Pipedrive person, or create the affiliate.",
        'Matched, card not made yet' => 'Click Fetch all leads.',
        'Card hidden (lost or deleted earlier)' => 'Reopen the deal in Pipedrive if it should show.',
    ];
@endphp

@if ($busy)
    @push('styles')
        <meta http-equiv="refresh" content="5">
    @endpush
@endif

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">AFFILIATE PORTAL</div>
            <h1>Pipedrive sync</h1>
        </div>
        <form method="POST" action="{{ route('admin.pipedrive-sync.fetch') }}">
            @csrf
            <button type="submit" class="btn btn-primary" @disabled($busy || !$configured)>{{ $busy ? 'Fetching…' : 'Fetch all leads' }}</button>
        </form>
    </div>

    <p class="muted" style="margin: -8px 0 20px">Brings every open and won deal of the Merchants pipeline onto the affiliate's
        My deals board (matched by the deal's Affiliate email), refreshes the cards already there and the commissions of won deals.
        The sync also runs by itself every 15 minutes and on every Pipedrive change.</p>

    @unless ($configured)
        <div class="alert alert-error" role="alert">Pipedrive sync is off. Set AFFILIATE_PORTAL_PIPEDRIVE_SYNC=true and the Pipedrive API key.</div>
    @endunless

    <div class="card">
        <h2>Last fetch</h2>
        @if (!$fetch)
            <div class="empty">Not fetched from here yet. Click Fetch all leads.</div>
        @else
            <div class="table-wrap">
                <table>
                    <tbody>
                        <tr>
                            <td class="muted" style="width: 220px">Status</td>
                            <td>
                                @if ($stuck)
                                    <span class="badge badge-failed">Did not finish</span> <span class="small">Check that the queue worker is running, then fetch again.</span>
                                @elseif ($busy)
                                    <span class="badge badge-pending">Running</span> <span class="muted small">This page refreshes by itself.</span>
                                @elseif ($state === 'failed')
                                    <span class="badge badge-failed">Failed</span> <span class="small">{{ $fetch['error'] ?? '' }}</span>
                                @else
                                    <span class="badge badge-completed">Done</span>
                                @endif
                            </td>
                        </tr>
                        <tr><td class="muted">Started</td><td>{{ $when($fetch['started_at'] ?? null) }}@if (!empty($fetch['requested_by'])) · by {{ $fetch['requested_by'] }}@endif</td></tr>
                        <tr><td class="muted">Finished</td><td>{{ $busy ? '—' : $when($fetch['finished_at'] ?? null) }}</td></tr>
                        @if ($counts)
                            <tr><td class="muted">Merchants deals read</td><td>{{ $counts['checked'] }} open and won</td></tr>
                            <tr><td class="muted">Other cards refreshed</td><td>{{ $counts['refreshed'] }}</td></tr>
                            <tr><td class="muted">Leads from affiliate links added</td><td>{{ $counts['links'] }}</td></tr>
                            <tr><td class="muted">Commissions synced</td><td>{{ $counts['commissions'] }}</td></tr>
                        @endif
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    @if ($report)
        <div class="card">
            <h2>Merchants deals on affiliate boards</h2>
            <p class="muted" style="margin: -8px 0 16px">{{ $report['checked'] }} open and won deals checked.</p>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Result</th><th>Deals</th><th>To fix</th></tr></thead>
                    <tbody>
                        @foreach ($report['summary'] as $reason => $total)
                            <tr>
                                <td><span class="badge badge-{{ $reason === \App\Services\AffiliatePortal\Pipedrive\Coverage::OK ? 'completed' : 'pending' }}">{{ $reason }}</span></td>
                                <td class="strong">{{ $total }}</td>
                                <td class="small muted">{{ $fixes[$reason] ?? '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if ($report['unmatched'])
            <div class="card">
                <h2>Pipedrive affiliates with no portal affiliate</h2>
                <p class="muted" style="margin: -8px 0 16px">The deal's Affiliate person has this email, but no portal affiliate does.</p>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Pipedrive affiliate — email</th><th>Deals</th></tr></thead>
                        <tbody>
                            @foreach ($report['unmatched'] as $who => $total)
                                <tr><td>{{ $who }}</td><td class="strong">{{ $total }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if ($report['missing'])
            <div class="card">
                <h2>Deals not on a board ({{ count($report['missing']) }})</h2>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Deal</th><th>Business</th><th>Status</th><th>Affiliate</th><th>Reason</th></tr></thead>
                        <tbody>
                            @foreach ($report['missing'] as $row)
                                <tr>
                                    <td><a href="https://app.pipedrive.com/deal/{{ $row['id'] }}" target="_blank" rel="noopener" style="text-decoration: underline">#{{ $row['id'] }}</a></td>
                                    <td>{{ $row['business'] ?: '—' }}</td>
                                    <td>{{ ucfirst($row['status']) }}</td>
                                    <td>{{ $row['affiliate'] }}</td>
                                    <td class="small">{{ $row['reason'] }}@if ($row['detail'] && $row['reason'] !== \App\Services\AffiliatePortal\Pipedrive\Coverage::OK): {{ $row['detail'] }}@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    @endif
@endsection
