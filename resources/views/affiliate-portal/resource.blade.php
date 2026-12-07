{{-- A text resource from Admin → Portal resources. Plain text: blank lines start a new paragraph. --}}
@extends('affiliate-portal.layout', ['styles' => ['portal-resources']])

@section('title', $resource->title)

@section('content')
    <div class="portal-head">
        <div>
            <div class="portal-eyebrow"><a href="{{ route('portal.resources') }}">Resources</a> · {{ $resource->sectionLabel() }}</div>
            <h1>{{ $resource->title }}</h1>
            @if ($resource->description)
                <p class="portal-sub">{{ $resource->description }}</p>
            @endif
        </div>
    </div>

    <article class="res-article">
        @foreach (preg_split("/\R\s*\R/", trim((string) $resource->body)) as $paragraph)
            <p>{!! nl2br(e($paragraph)) !!}</p>
        @endforeach
    </article>

    <a href="{{ route('portal.resources') }}" class="portal-inline-link">← Back to resources</a>
@endsection
