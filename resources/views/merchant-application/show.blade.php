{{-- /apply/{uuid}: the step the application is on (1 = changing details, 2 = sign, 3 = documents, done). --}}
@extends('merchant-application.layout')

@section('title', match ($step) {
    1 => 'DPS Merchant Application: Your business',
    2 => 'DPS Merchant Application: Review and Sign',
    3 => 'DPS Merchant Application: Documents',
    default => 'DPS Merchant Application: Submitted',
})

@section('content')
    @switch($step)
        @case(1)
            @include('merchant-application.partials.business-form', ['application' => $application])
        @break

        @case(2)
            @include('merchant-application.partials.sign')
        @break

        @case(3)
            @include('merchant-application.partials.documents')
        @break

        @default
            @include('merchant-application.partials.done')
    @endswitch
@endsection

@push('scripts')
    @if ($step === 1)
        @include('merchant-application.partials.script', ['file' => 'business'])
    @elseif ($step === 2)
        @include('merchant-application.partials.script', ['file' => 'sign'])
    @elseif ($step === 3)
        @include('merchant-application.partials.script', ['file' => 'documents'])
    @endif
@endpush
