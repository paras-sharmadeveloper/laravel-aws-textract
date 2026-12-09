{{-- "Sync deals": brings this affiliate's deals, link leads and application signatures up to date (5 a minute) --}}
<form method="POST" action="{{ route('portal.fetch') }}" class="portal-refresh">
    @csrf
    <button type="submit" class="portal-btn portal-btn-ghost" title="Bring in your latest deals, leads and signatures">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 12a9 9 0 0 1-15.5 6.2M3 12A9 9 0 0 1 18.5 5.8"></path><path d="M18 2v4h-4M6 22v-4h4"></path>
        </svg>
        <span>Sync deals</span>
    </button>
</form>
