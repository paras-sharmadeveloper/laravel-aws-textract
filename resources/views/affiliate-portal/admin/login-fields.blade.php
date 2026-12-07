{{-- Affiliate portal login, set by the admin together with the affiliate's link --}}
@php
    $portalAccount = $affiliate ? \App\Models\AffiliatePortal\PortalAccount::where('affiliate_id', $affiliate->id)->first() : null;
@endphp
<div class="field">
    <label for="portal_username">Portal username <span class="muted">(optional)</span></label>
    <input id="portal_username" name="portal_username" class="input" autocomplete="off"
        value="{{ old('portal_username', $portalAccount?->username) }}" placeholder="Defaults to the link, e.g. johnsmith">
    <span class="help">
        @if ($portalAccount)
            The affiliate signs in at {{ preg_replace('#^https?://#', '', route('portal.login')) }} with this username or their contact email.
        @else
            Set a password to create their login for the Affiliate Portal ({{ preg_replace('#^https?://#', '', route('portal.login')) }}). Leave both blank for no login.
        @endif
    </span>
    @error('portal_username')
        <span class="error-text">{{ $message }}</span>
    @enderror
</div>
@include('affiliate-portal.admin.invite-field')
<div class="field">
    <label for="portal_password">{{ $portalAccount ? 'New portal password' : 'Portal password' }} <span class="muted">(optional)</span></label>
    <input id="portal_password" name="portal_password" type="password" class="input" autocomplete="new-password" minlength="8">
    <span class="help">{{ $portalAccount ? 'Leave blank to keep the current password.' : 'At least 8 characters. Share it with the affiliate securely.' }}</span>
    @error('portal_password')
        <span class="error-text">{{ $message }}</span>
    @enderror
</div>
