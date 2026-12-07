@extends('admin.layout')

@section('title', 'Portal resources')

@php use App\Models\AffiliatePortal\PortalResource; @endphp

@push('styles')
    @include('partials.css', ['files' => ['portal-admin-resources']])
@endpush

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">AFFILIATE PORTAL</div>
            <h1>Portal resources</h1>
        </div>
    </div>

    <div class="card">
        <h2>Add a resource</h2>
        <p class="muted" style="margin: -8px 0 16px">Every affiliate sees published resources on the Resources screen of the portal.</p>
        <form method="POST" action="{{ route('admin.resources.store') }}" enctype="multipart/form-data">
            @csrf
            @include('affiliate-portal.admin.resources._form', ['resource' => null])
        </form>
    </div>

    <div class="card">
        <h2>All resources</h2>
        @if ($resources->isEmpty())
            <div class="empty">No resources yet. Add one above.</div>
        @else
            @foreach (PortalResource::SECTIONS as $key => $label)
                @continue(!$resources->has($key))
                <h3 style="margin: 18px 0 10px; font-size: 13px; letter-spacing: 2px; text-transform: uppercase" class="muted">{{ $label }}</h3>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr><th>Resource</th><th>Type</th><th>Order</th><th>Status</th><th></th></tr>
                        </thead>
                        <tbody>
                            @foreach ($resources[$key] as $resource)
                                <tr>
                                    <td>
                                        <div class="strong">{{ $resource->title }}</div>
                                        <div class="muted small">{{ $resource->description ?: '—' }}</div>
                                    </td>
                                    <td class="small">
                                        @if ($resource->type === 'file')
                                            <a href="{{ route('admin.resources.file', $resource) }}" style="text-decoration: underline">{{ $resource->extension() }} · {{ $resource->sizeLabel() }}</a>
                                        @elseif ($resource->type === 'link')
                                            Link
                                        @else
                                            Text
                                        @endif
                                    </td>
                                    <td>{{ $resource->sort_order }}</td>
                                    <td><span class="badge badge-{{ $resource->is_published ? 'active' : 'inactive' }}">{{ $resource->is_published ? 'Published' : 'Hidden' }}</span></td>
                                    <td>
                                        <div class="actions">
                                            <a href="{{ route('admin.resources.edit', $resource) }}" class="btn btn-sm">Edit</a>
                                            <form method="POST" action="{{ route('admin.resources.destroy', $resource) }}" data-confirm="Delete “{{ $resource->title }}”? Affiliates will no longer see it.">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endforeach
        @endif
    </div>
@endsection
