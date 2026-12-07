{{-- New portal login only: email the affiliate a welcome link to choose their own password --}}
@if (!$portalAccount)
    <div class="field">
        <label class="check">
            <input type="hidden" name="portal_invite" value="0">
            <input type="checkbox" name="portal_invite" value="1" @checked(old('portal_invite', true))>
            Email a welcome link so the affiliate sets their own password
        </label>
        <span class="help">Sent to the email above; the link works for {{ \App\Support\AffiliatePortal\PortalInvite::HOURS }} hours. With this ticked the password is optional. Untick it and leave the username and password blank for no portal login.</span>
        @error('portal_invite')
            <span class="error-text">{{ $message }}</span>
        @enderror
    </div>
@endif
