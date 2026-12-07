{{-- The application is submitted: documents handed to the existing review pipeline. --}}
<div class="shell app-card ma-card ma-message">
    @include('merchant-application.partials.stepper', ['current' => 4])
    <div class="ma-done-icon" aria-hidden="true">
        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"
            stroke-linecap="round" stroke-linejoin="round">
            <path d="M5 12l5 5L20 7"></path>
        </svg>
    </div>
    <div class="ma-step-head">
        <h3 class="ma-message-title">Application submitted.</h3>
        <p class="ma-sub">Thank you, {{ $application->owner_first_name }}. We received the signed agreement and
            {{ $application->files->count() }} {{ Str::plural('document', $application->files->count()) }} for
            {{ $application->business_name }}.</p>
    </div>
    <ul class="ma-next">
        <li><strong>Today:</strong> our team reviews your application and reaches out the same day.</li>
        <li><strong>In 1–2 business days:</strong> you'll see your number.</li>
    </ul>
    @if ($application->affiliate)
        <p class="ma-sub">Questions? Contact {{ $application->affiliate->name }}@if ($application->affiliate->email) at
                <a href="mailto:{{ $application->affiliate->email }}" class="ma-text-link">{{ $application->affiliate->email }}</a>@endif.</p>
    @else
        <p class="ma-sub">Questions? Email <a href="mailto:info@dpspayments.com" class="ma-text-link">info@dpspayments.com</a>.</p>
    @endif
</div>
