{{-- Affiliate portal login, set by the admin together with the affiliate's link --}}
@php
    $portalAccount = $affiliate ? \App\Models\AffiliatePortal\PortalAccount::where('affiliate_id', $affiliate->id)->first() : null;
@endphp
{{-- The portal username is the affiliate's email; there is no separate username field --}}
<div class="field">
    <span class="help">
        @if ($portalAccount)
            The affiliate signs in at {{ preg_replace('#^https?://#', '', route('portal.login')) }} with the email above (now <strong>{{ $portalAccount->username }}</strong>). Changing the email changes their login.
        @else
            The affiliate signs in to the Affiliate Portal ({{ preg_replace('#^https?://#', '', route('portal.login')) }}) with the email above.
        @endif
    </span>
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
