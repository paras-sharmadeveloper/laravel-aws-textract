{{-- Admin → Affiliates row: open this affiliate's portal as them (new tab, the admin page stays).
     No portal login yet: a popup asks to create one first (username = their email). --}}
@php $hasLogin = \App\Models\AffiliatePortal\PortalAccount::where('affiliate_id', $affiliate->id)->exists(); @endphp
<form method="POST" action="{{ route('admin.affiliates.impersonate', $affiliate) }}" target="_blank"
    @unless ($hasLogin)
        data-confirm-title="Create a portal login?"
        data-confirm="{{ $affiliate->name }} has no portal login yet. Create one with {{ $affiliate->email ?: 'their email' }} as the username and open their portal? No email is sent to them; they can set a password with Forgot password."
        data-confirm-button="Create and log in"
    @endunless>
    @csrf
    @unless ($hasLogin)
        <input type="hidden" name="create" value="1">
    @endunless
    <button type="submit" class="btn btn-sm" title="Open {{ $affiliate->name }}'s Affiliate Portal as them">Log in as</button>
</form>
