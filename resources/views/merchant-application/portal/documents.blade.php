{{-- Affiliate uploads a merchant's documents (design: SubmitUpload.dc.html), reusing Step 3 --}}
@extends('affiliate-portal.layout', ['styles' => ['upload', 'merchant-application']])

@section('title', 'Upload documents · ' . $application->business_name)

@section('content')
    <div class="portal-head">
        <div>
            <div class="portal-eyebrow"><a href="{{ route('portal.applications.index') }}">My applications</a> · Upload documents</div>
            <h1>{{ $application->business_name }}</h1>
            <p class="portal-sub">{{ $application->ownerName() }} · {{ $application->address }}. Everything you upload is saved on the
                application as you go, and the owner sees it too.</p>
        </div>
    </div>

    <div class="ma">
        @include('merchant-application.partials.documents', ['portal' => true])
    </div>
@endsection

@push('scripts')
    @include('merchant-application.partials.script', ['file' => 'documents'])
@endpush
