{{-- Admin → Affiliates row: open this affiliate's portal as them (new tab, the admin page stays) --}}
<form method="POST" action="{{ route('admin.affiliates.impersonate', $affiliate) }}" target="_blank">
    @csrf
    <button type="submit" class="btn btn-sm" title="Open {{ $affiliate->name }}'s Affiliate Portal as them">Log in as</button>
</form>
