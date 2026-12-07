@extends('admin.layout')

@section('title', 'Edit resource')

@push('styles')
    @include('partials.css', ['files' => ['portal-admin-resources']])
@endpush

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow"><a href="{{ route('admin.resources.index') }}">PORTAL RESOURCES</a> · EDIT</div>
            <h1>{{ $resource->title }}</h1>
        </div>
    </div>

    <div class="card">
        <form method="POST" action="{{ route('admin.resources.update', $resource) }}" enctype="multipart/form-data">
            @csrf
            @method('PUT')
            @include('affiliate-portal.admin.resources._form', ['resource' => $resource])
        </form>
    </div>
@endsection
