@extends('affiliate-portal.layout')

@section('title', 'My applications')

@section('content')
    @php
        use App\Http\Controllers\MerchantApplication\PortalApplicationController as Portal;

        $affiliate = auth(\App\Providers\AffiliatePortalServiceProvider::GUARD)->user()->affiliate;
        $tiles = [
            '' => ['ALL APPLICATIONS', $stats['total'], ''],
            'documents' => ['WAITING ON DOCUMENTS', $stats['documents'], 'is-warm'],
            'signing' => ['WAITING TO SIGN', $stats['signing'], null],
            'submitted' => ['SUBMITTED', $stats['submitted'], ''],
        ];
    @endphp

    <div class="portal-head">
        <div>
            <div class="portal-eyebrow">Merchant applications</div>
            <h1>My applications</h1>
            <p class="portal-sub">Merchants who applied through your link. Once they sign, you can upload their documents for them.</p>
        </div>
        @include('affiliate-portal.partials.refresh-button')
        @if ($affiliate?->slug)
            <div class="portal-link-box">
                <div>
                    <small>YOUR APPLY LINK</small>
                    <strong id="applyLink">{{ $affiliate->link() }}</strong>
                </div>
                <button type="button" class="portal-btn" data-copy="{{ $affiliate->link() }}">Copy link</button>
            </div>
        @endif
    </div>

    <div class="portal-stats">
        @foreach ($tiles as $key => [$label, $total, $class])
            @if ($class === null)
                <div class="portal-stat"><span>{{ $label }}</span><strong>{{ $total }}</strong></div>
            @else
                <a href="{{ route('portal.applications.index', array_filter(['show' => $key])) }}" class="portal-stat {{ $class }}"
                    @if ($filter === $key) aria-current="page" @endif><span>{{ $label }}</span><strong>{{ $total }}</strong></a>
            @endif
        @endforeach
    </div>

    <div class="portal-card">
        @if ($applications->isEmpty())
            <div class="portal-empty">
                @if ($filter === 'documents')
                    Nothing is waiting on documents right now.
                @elseif ($filter === 'submitted')
                    No submitted applications yet.
                @else
                    No applications yet. Share your apply link with restaurant and bar owners; their applications show up here.
                @endif
            </div>
        @else
            <table class="portal-table">
                <thead>
                    <tr>
                        <th>MERCHANT</th>
                        <th>STATUS</th>
                        <th>REQUIRED DOCUMENTS</th>
                        <th>LAST ACTIVITY</th>
                        <th><span class="sr-only">Action</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($applications as $application)
                        @php
                            [$label, $badge] = Portal::STATUSES[$application->status] ?? [$application->status, 'waiting'];
                            if ($application->agreementFailed()) {
                                [$label, $badge] = ['Agreement not sent', 'action'];
                            }
                            $progress = collect($application->documentProgress());
                            $done = $progress->sum('uploaded');
                            $needed = $progress->sum('needed');
                            $open = $application->isSigned() && !$application->isComplete();
                        @endphp
                        <tr>
                            <td>
                                <div class="strong">{{ $application->business_name }}</div>
                                <div class="muted">{{ $application->ownerName() }} · {{ $application->locations }} {{ \Illuminate\Support\Str::plural('location', $application->locations) }}</div>
                            </td>
                            <td><span class="portal-badge portal-badge-{{ $badge }}">{{ $label }}</span>
                                @if (!$application->isSigned() && !$application->agreementFailed() && $application->agreement_sent_at)
                                    <div class="muted">Agreement sent {{ $application->agreement_sent_at->timezone(config('merchant-application.timezone'))->format('M j') }}</div>
                                @endif
                            </td>
                            <td>
                                @if ($application->isComplete())
                                    <span class="muted">{{ $application->files_count }} {{ \Illuminate\Support\Str::plural('document', $application->files_count) }} sent</span>
                                @elseif ($application->isSigned())
                                    <div class="portal-docs">
                                        <span class="bar" aria-hidden="true"><i style="width: {{ $needed ? round($done / $needed * 100) : 0 }}%"></i></span>
                                        {{ $done }} of {{ $needed }}
                                    </div>
                                @else
                                    <span class="muted">After signing</span>
                                @endif
                            </td>
                            <td class="muted">{{ $application->updated_at->diffForHumans() }}</td>
                            <td class="right">
                                @if ($open)
                                    <a href="{{ route('portal.applications.documents', $application) }}" class="portal-btn">Upload documents</a>
                                @elseif ($application->agreementFailed())
                                    <form method="POST" action="{{ route('portal.applications.resend-agreement', $application) }}">
                                        @csrf
                                        <button type="submit" class="portal-btn">Resend agreement</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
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
    </script>
@endpush
