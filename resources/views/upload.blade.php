{{-- Merchant application, Step 1 "Your business" (on / and /{affiliate-slug}). Steps 2 and 3 live at /apply/{uuid}. --}}
@extends('merchant-application.layout')

@section('content')
    @include('merchant-application.partials.business-form')
@endsection

@push('scripts')
    @include('merchant-application.partials.script', ['file' => 'business'])
@endpush
