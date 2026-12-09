{{-- New portal login only: email the affiliate a welcome link to choose their own password --}}
@if (!$portalAccount)
    <div class="field">
        <label for="portal_invite">Welcome email</label>
        {{-- Same height as the password box beside it, so both rows line up --}}
        <label class="check" style="min-height: 44px; font-weight: 400; font-size: 14px">
            <input type="hidden" name="portal_invite" value="0">
            <input type="checkbox" id="portal_invite" name="portal_invite" value="1" @checked(old('portal_invite', true))>
            Email a welcome link so the affiliate sets their own password
        </label>
        <span class="help">Sent to the email above; the link works for {{ \App\Support\AffiliatePortal\PortalInvite::HOURS }} hours. With this ticked the password is optional. Untick it and leave the password blank for no portal login.</span>
        @error('portal_invite')
            <span class="error-text">{{ $message }}</span>
        @enderror
    </div>
@endif
