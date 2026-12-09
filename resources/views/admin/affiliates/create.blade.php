@extends('admin.layout')

@section('title', 'Create affiliate')

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow"><a href="{{ route('admin.affiliates.index') }}">AFFILIATES</a> · NEW</div>
            <h1>Create affiliate</h1>
        </div>
    </div>

    <div class="card">
        <form method="POST" action="{{ route('admin.affiliates.store') }}">
            @csrf
            @include('admin.affiliates._form', ['affiliate' => null])
        </form>
    </div>
@endsection
