{{-- /apply/{uuid} opened in a browser that did not start the application. Reveals nothing about it. --}}
@extends('merchant-application.layout', ['affiliate' => null])

@section('title', 'DPS Merchant Application')

@section('content')
    <div class="shell app-card ma-card ma-message">
        <div class="ma-step-head">
            <h3 class="ma-message-title">Open your application from your email</h3>
            <p class="ma-sub">For your security, an application only opens in the browser where it was started, or from
                the secure link we email to the owner.</p>
        </div>
        <form method="POST" action="{{ route('apply.email-link', $application) }}" class="ma-actions">
            @csrf
            <p>If it's waiting for documents, we can email the owner a new secure link.</p>
            <button type="submit" class="ma-btn-primary">Email me a secure link</button>
        </form>
        <a href="{{ url('/') }}" class="ma-text-link">Start a new application</a>
    </div>
@endsection
