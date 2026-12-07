{{-- The emailed "finish later" link is wrong, expired or already used. --}}
@extends('merchant-application.layout', ['affiliate' => null])

@section('title', 'DPS Merchant Application: Link expired')

@section('content')
    <div class="shell app-card ma-card ma-message">
        <div class="ma-step-head">
            <h3 class="ma-message-title">This link has expired</h3>
            <p class="ma-sub">Upload links work for {{ config('merchant-application.upload_link_days') }} days and stop
                working once the documents are submitted.</p>
        </div>
        <p class="ma-sub">Need a new one? Reply to the email you received, or contact us at
            <a href="mailto:info@dpspayments.com" class="ma-text-link">info@dpspayments.com</a>.</p>
        <a href="{{ url('/') }}" class="ma-text-link">Start a new application</a>
    </div>
@endsection
