{{-- Admin sidebar link to portal resources (included from admin/layout.blade.php) --}}
@can('affiliates.manage')
    <a href="{{ route('admin.resources.index') }}" title="Portal resources"
        class="{{ request()->routeIs('admin.resources.*') ? 'active' : '' }}">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M4 5a2 2 0 0 1 2-2h12v16H6a2 2 0 0 0-2 2z"></path>
            <path d="M4 21V5M8 7h6"></path>
        </svg><span class="label">Portal resources</span>
    </a>
    <a href="{{ route('admin.pipedrive-sync.index') }}" title="Pipedrive sync"
        class="{{ request()->routeIs('admin.pipedrive-sync.*') ? 'active' : '' }}">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 12a9 9 0 0 1-15.5 6.2M3 12A9 9 0 0 1 18.5 5.8"></path>
            <path d="M18 2v4h-4M6 22v-4h4"></path>
        </svg><span class="label">Pipedrive sync</span>
    </a>
@endcan
