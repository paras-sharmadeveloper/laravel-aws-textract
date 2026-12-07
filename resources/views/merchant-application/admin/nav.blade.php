{{-- Admin sidebar link to merchant applications (included from admin/layout.blade.php) --}}
@can('leads.view')
    <a href="{{ route('admin.applications.index') }}" title="Applications"
        class="{{ request()->routeIs('admin.applications.*') ? 'active' : '' }}">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="4" y="3" width="16" height="18" rx="2"></rect>
            <path d="M8 8h8M8 12h8M8 16h5"></path>
        </svg><span class="label">Applications</span>
    </a>
@endcan
