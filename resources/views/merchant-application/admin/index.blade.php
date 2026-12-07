@extends('admin.layout')

@section('title', 'Applications')

@section('content')
    @php
        use App\Models\MerchantApplication\Application;

        $inProgress = $counts->except('complete')->sum();
        $tabs = [
            '' => ['In progress', $inProgress],
            'step1_done' => ['Waiting to sign', $counts['step1_done'] ?? 0],
            'signed' => ['Signed, no documents', $counts['signed'] ?? 0],
            'documents_pending' => ['Link sent', $counts['documents_pending'] ?? 0],
            'complete' => ['Submitted', $counts['complete'] ?? 0],
        ];
        $tz = config('merchant-application.timezone');
    @endphp

    <div class="page-head">
        <div>
            <div class="eyebrow">MERCHANT APPLICATION</div>
            <h1>Applications</h1>
        </div>
    </div>

    <p class="muted" style="margin: -8px 0 20px">Applications started on the 3-step form. Once the documents are submitted,
        an application becomes a lead and continues under Leads.</p>

    <div class="stats">
        @foreach ($tabs as $status => [$label, $total])
            <a href="{{ route('admin.applications.index', array_filter(['status' => $status, 'affiliate' => request('affiliate'), 'q' => request('q')])) }}"
                class="stat {{ (string) request('status') === (string) $status ? 'active' : '' }}">
                <div class="stat-label">{{ $label }}</div>
                <div class="stat-value">{{ $total }}</div>
            </a>
        @endforeach
    </div>

    <div class="card">
        <form method="GET" class="toolbar">
            <input type="hidden" name="status" value="{{ request('status') }}">
            <input type="search" name="q" class="input" value="{{ request('q') }}" placeholder="Search business, owner, email or phone"
                aria-label="Search applications">
            <select name="affiliate" class="input" onchange="this.form.submit()" aria-label="Affiliate">
                <option value="">All affiliates</option>
                @foreach ($affiliates as $affiliate)
                    <option value="{{ $affiliate->id }}" @selected((string) request('affiliate') === (string) $affiliate->id)>{{ $affiliate->name }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn">Search</button>
            @if (request()->hasAny(['q', 'affiliate', 'status']))
                <a href="{{ route('admin.applications.index') }}" class="btn">Clear</a>
            @endif
        </form>

        @if ($applications->isEmpty())
            <div class="empty">
                @if (request()->hasAny(['q', 'affiliate']) || request('status'))
                    No applications match these filters.
                @else
                    No applications in progress. New ones appear here as soon as a merchant finishes Step 1.
                @endif
            </div>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Started</th>
                            <th>Merchant</th>
                            <th>Contact</th>
                            <th>Affiliate</th>
                            <th>Docs</th>
                            <th>Status</th>
                            <th>Last activity</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($applications as $application)
                            @php [$label, $badge] = $application->adminStatus(); @endphp
                            <tr class="link-row" data-href="{{ route('admin.applications.show', $application) }}">
                                <td class="nowrap">
                                    <div>{{ $application->created_at->timezone($tz)->format('M j, Y') }}</div>
                                    <div class="muted small">{{ $application->created_at->timezone($tz)->format('g:i A') }}</div>
                                </td>
                                <td>
                                    <a href="{{ route('admin.applications.show', $application) }}" class="strong">{{ $application->business_name }}</a>
                                    <div class="muted small">{{ $application->ownerName() }}</div>
                                </td>
                                <td>
                                    <div>{{ $application->owner_email }}</div>
                                    <div class="muted small">{{ \App\Support\Phone::display($application->owner_phone) }}</div>
                                </td>
                                <td>{{ $application->affiliate?->name ?? 'Direct' }}</td>
                                <td>{{ $application->files_count }}</td>
                                <td>
                                    <span class="badge badge-{{ $badge }}">{{ $label }}</span>
                                    @if ($application->ghl_error && !$application->isSigned())
                                        <div class="small" style="margin-top: 4px; color: var(--red)">Agreement not sent</div>
                                    @endif
                                </td>
                                <td class="nowrap">
                                    <div>{{ $application->updated_at->diffForHumans() }}</div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{ $applications->onEachSide(1)->links('admin._pager') }}
        @endif
    </div>
@endsection
