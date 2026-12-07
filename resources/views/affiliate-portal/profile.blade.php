{{--
    Profile (design: AffiliateProfile.dc.html): contact info, email change (confirmed by link),
    password, business info and notification settings, with a preview of how merchants see you.
    Each section is its own form, so it works without JavaScript. Form styles come from portal-submit.css.
--}}
@extends('affiliate-portal.layout', ['styles' => ['portal-submit', 'portal-profile']])

@section('title', 'Profile')

@php
    use App\Models\AffiliatePortal\PortalAccount;

    $affiliate = $account->affiliate;
    [$first, $last] = array_pad(explode(' ', trim((string) $affiliate->name), 2), 2, '');
    $digits = preg_replace('/\D/', '', (string) $affiliate->phone);
    $digits = strlen($digits) === 11 && $digits[0] === '1' ? substr($digits, 1) : $digits;
    $phone = strlen($digits) === 10 ? '(' . substr($digits, 0, 3) . ') ' . substr($digits, 3, 3) . '-' . substr($digits, 6) : (string) $affiliate->phone;
    $bare = fn($url) => preg_replace('#^https?://#', '', $url);
    $err = fn($field) => $errors->has($field) ? 'aria-invalid=true aria-describedby=' . $field . 'Error' : '';
    $emailOpen = $errors->has('email');
    $passwordOpen = $errors->hasAny(['current_password', 'password']);
@endphp

@section('content')
    <div class="portal-head">
        <div>
            <div class="portal-eyebrow">Account</div>
            <h1>Profile</h1>
        </div>
    </div>

    <div class="profile-layout">
        <div class="profile-main">
            {{-- Contact info --}}
            <section class="submit-section" aria-labelledby="contactTitle">
                <div class="submit-section-head">
                    <h2 id="contactTitle">Contact info</h2>
                    <p>Your name, phone and email show on your landing page and merchant application.</p>
                </div>
                <form method="POST" action="{{ route('portal.profile.contact') }}" class="profile-form" novalidate>
                    @csrf
                    @method('PUT')
                    <div class="submit-grid">
                        <div class="submit-field">
                            <label for="fn">First name <span class="req">*</span></label>
                            <input id="fn" name="first_name" type="text" class="portal-input" value="{{ old('first_name', $first) }}" maxlength="100" autocomplete="given-name" required {!! $err('first_name') !!}>
                            @error('first_name')<div class="portal-error" id="first_nameError">{{ $message }}</div>@enderror
                        </div>
                        <div class="submit-field">
                            <label for="ln">Last name <span class="req">*</span></label>
                            <input id="ln" name="last_name" type="text" class="portal-input" value="{{ old('last_name', $last) }}" maxlength="100" autocomplete="family-name" required {!! $err('last_name') !!}>
                            @error('last_name')<div class="portal-error" id="last_nameError">{{ $message }}</div>@enderror
                        </div>
                        <div class="submit-field">
                            <label for="ph">Phone number <span class="req">*</span></label>
                            <div class="phone-row">
                                <span aria-hidden="true">+1</span>
                                <input id="ph" name="phone" type="tel" inputmode="tel" class="portal-input" value="{{ old('phone', $phone) }}" maxlength="30" autocomplete="tel-national" required {!! $err('phone') !!}>
                            </div>
                            @error('phone')<div class="portal-error" id="phoneError">{{ $message }}</div>@enderror
                        </div>
                        <div class="submit-field">
                            <span class="profile-label" id="emLabel">Email <span class="req">*</span></span>
                            <div class="locked-row">
                                <input type="email" class="portal-input" value="{{ $affiliate->email }}" aria-labelledby="emLabel" readonly>
                                <a href="#emailChange" class="portal-btn" data-open="emailChange">Change</a>
                            </div>
                            <span class="portal-muted">We send a confirmation link to the new address.</span>
                        </div>
                    </div>
                    <div><button type="submit" class="portal-btn profile-save">Save contact info</button></div>
                </form>

                <details class="profile-drawer" id="emailChange" @if ($emailOpen || $account->pending_email) open @endif>
                    <summary>Change email</summary>
                    @if ($account->pending_email)
                        <p class="profile-note">Waiting for you to open the link we sent to <strong>{{ $account->pending_email }}</strong>. Your email stays {{ $affiliate->email }} until then.</p>
                    @endif
                    <form method="POST" action="{{ route('portal.profile.email') }}" class="profile-inline" novalidate>
                        @csrf
                        <div class="submit-field">
                            <label for="newEmail">New email</label>
                            <input id="newEmail" name="email" type="email" class="portal-input" value="{{ old('email') }}" maxlength="255" autocomplete="email" required {!! $err('email') !!}>
                            @error('email')<div class="portal-error" id="emailError">{{ $message }}</div>@enderror
                        </div>
                        <button type="submit" class="portal-btn">{{ $account->pending_email ? 'Send a new link' : 'Send confirmation link' }}</button>
                    </form>
                </details>
            </section>

            {{-- Password --}}
            <section class="submit-section" aria-labelledby="passwordTitle">
                <div class="submit-section-head">
                    <h2 id="passwordTitle">Password</h2>
                </div>
                <details class="profile-drawer is-bare" id="passwordChange" @if ($passwordOpen) open @endif>
                    <summary>
                        <span class="locked-row">
                            <span class="portal-input profile-dots" aria-hidden="true">••••••••••</span>
                            <span class="portal-btn">Change</span>
                        </span>
                        <span class="sr-only">Change password</span>
                    </summary>
                    <form method="POST" action="{{ route('portal.profile.password') }}" class="profile-form" novalidate>
                        @csrf
                        @method('PUT')
                        {{-- Lets password managers match the new password to this account --}}
                        <input type="text" value="{{ $account->username }}" autocomplete="username" hidden aria-hidden="true" tabindex="-1">
                        <div class="submit-grid">
                            <div class="submit-field profile-wide">
                                <label for="curPass">Current password</label>
                                <input id="curPass" name="current_password" type="password" class="portal-input" autocomplete="current-password" required {!! $err('current_password') !!}>
                                @error('current_password')<div class="portal-error" id="current_passwordError">{{ $message }}</div>@enderror
                            </div>
                            <div class="submit-field">
                                <label for="newPass">New password</label>
                                <input id="newPass" name="password" type="password" class="portal-input" minlength="8" maxlength="100" autocomplete="new-password" required {!! $err('password') !!}>
                                @error('password')<div class="portal-error" id="passwordError">{{ $message }}</div>@enderror
                                <span class="portal-muted">At least 8 characters.</span>
                            </div>
                            <div class="submit-field">
                                <label for="newPass2">Type it again</label>
                                <input id="newPass2" name="password_confirmation" type="password" class="portal-input" maxlength="100" autocomplete="new-password" required>
                            </div>
                        </div>
                        <div><button type="submit" class="portal-btn profile-save">Change password</button></div>
                    </form>
                </details>
            </section>

            {{-- Business --}}
            <section class="submit-section" aria-labelledby="businessTitle">
                <div class="submit-section-head">
                    <h2 id="businessTitle">Business</h2>
                    <p>Helps your DPS rep send you the right deals and resources.</p>
                </div>
                <form method="POST" action="{{ route('portal.profile.business') }}" class="profile-form" novalidate>
                    @csrf
                    @method('PUT')
                    <div class="submit-grid">
                        <div class="submit-field">
                            <label for="co">Company <span class="req">*</span></label>
                            <input id="co" name="company" type="text" class="portal-input" value="{{ old('company', $account->company) }}" placeholder="Company name" maxlength="255" autocomplete="organization" required {!! $err('company') !!}>
                            @error('company')<div class="portal-error" id="companyError">{{ $message }}</div>@enderror
                        </div>
                        <div class="submit-field">
                            <label for="cs">City and state <span class="req">*</span></label>
                            <input id="cs" name="city_state" type="text" class="portal-input" value="{{ old('city_state', $account->city_state) }}" placeholder="e.g. Brooklyn, NY" maxlength="255" required {!! $err('city_state') !!}>
                            @error('city_state')<div class="portal-error" id="city_stateError">{{ $message }}</div>@enderror
                        </div>
                        <div class="submit-field">
                            <label for="role">What do you do? <span class="req">*</span></label>
                            <select id="role" name="business_role" class="portal-input" required {!! $err('business_role') !!}>
                                <option value="">Choose one</option>
                                @foreach (PortalAccount::BUSINESS_ROLES as $role)
                                    <option value="{{ $role }}" @selected(old('business_role', $account->business_role) === $role)>{{ $role }}</option>
                                @endforeach
                            </select>
                            @error('business_role')<div class="portal-error" id="business_roleError">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    <fieldset class="profile-pills" @error('owner_count') aria-describedby="owner_countError" @enderror>
                        <legend>How many restaurant and bar owners do you work with? <span class="req">*</span></legend>
                        <div>
                            @foreach (PortalAccount::OWNER_COUNTS as $count)
                                <label><input type="radio" name="owner_count" value="{{ $count }}" @checked(old('owner_count', $account->owner_count) === $count)><span>{{ $count }}</span></label>
                            @endforeach
                        </div>
                        @error('owner_count')<div class="portal-error" id="owner_countError">{{ $message }}</div>@enderror
                    </fieldset>
                    <div><button type="submit" class="portal-btn profile-save">Save business info</button></div>
                </form>
            </section>

            {{-- Notifications --}}
            <section class="submit-section" aria-labelledby="notifyTitle">
                <h2 id="notifyTitle">Notifications</h2>
                <form method="POST" action="{{ route('portal.profile.notifications') }}" id="notifyForm">
                    @csrf
                    @method('PUT')
                    <label class="profile-switch">
                        <span><strong>Email updates</strong><span>Deal stage changes, missing documents and commissions.</span></span>
                        <input type="checkbox" role="switch" name="email_updates" value="1" @checked($account->email_updates)>
                        <i aria-hidden="true"></i>
                    </label>
                    <label class="profile-switch">
                        <span><strong>Text alerts</strong><span>Only when a deal is waiting on you. Texts start once text messaging is set up.</span></span>
                        <input type="checkbox" role="switch" name="text_alerts" value="1" @checked($account->text_alerts)>
                        <i aria-hidden="true"></i>
                    </label>
                    <span class="portal-muted" id="notifyStatus" role="status" aria-live="polite"></span>
                    <noscript><button type="submit" class="portal-btn profile-save">Save notification settings</button></noscript>
                </form>
            </section>
        </div>

        <aside class="profile-aside">
            <div class="profile-preview">
                <span class="profile-kicker">HOW MERCHANTS SEE YOU</span>
                <div class="profile-chip">
                    <span class="profile-initials" aria-hidden="true">{{ $affiliate->initials() }}</span>
                    <span>Referred by <strong>{{ $affiliate->name }}</strong></span>
                </div>
                <div class="profile-contact"><span>{{ $phone }}</span><span>{{ $affiliate->email }}</span></div>
                <p>Shown on your landing page and merchant application. Changes go live as soon as you save.</p>
            </div>

            <div class="profile-links">
                <span class="profile-kicker">YOUR LINKS</span>
                <div><span>Landing page</span><a href="{{ $affiliate->landingLink() }}" target="_blank" rel="noopener">{{ $bare($affiliate->landingLink()) }}</a></div>
                <div><span>Merchant application</span><a href="{{ $affiliate->link() }}" target="_blank" rel="noopener">{{ $bare($affiliate->link()) }}</a></div>
                <button type="button" class="portal-btn" data-copy="{{ $affiliate->link() }}">Copy application link</button>
            </div>
        </aside>
    </div>
@endsection

@push('scripts')
    <script>
        (function() {
            // "Change" next to the email opens the email form below it
            document.querySelectorAll('[data-open]').forEach(function(link) {
                link.addEventListener('click', function(e) {
                    e.preventDefault();
                    const drawer = document.getElementById(link.dataset.open);
                    drawer.open = true;
                    drawer.querySelector('input:not([type=hidden])').focus();
                });
            });

            document.querySelectorAll('[data-copy]').forEach(function(button) {
                button.addEventListener('click', function() {
                    navigator.clipboard.writeText(button.dataset.copy).then(function() {
                        button.textContent = 'Copied';
                        setTimeout(function() { button.textContent = 'Copy application link'; }, 1600);
                    });
                });
            });

            // Notification switches save as soon as they change
            const form = document.getElementById('notifyForm');
            const status = document.getElementById('notifyStatus');
            form.addEventListener('change', async function(e) {
                const box = e.target;
                status.textContent = 'Saving…';
                try {
                    const res = await fetch(form.action, {
                        method: 'PUT',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': form.querySelector('[name=_token]').value },
                        body: JSON.stringify({
                            email_updates: form.email_updates.checked,
                            text_alerts: form.text_alerts.checked,
                        }),
                    });
                    if (!res.ok) throw new Error(res.status);
                    status.textContent = 'Saved.';
                } catch (err) {
                    box.checked = !box.checked;
                    status.textContent = 'That did not save. Please try again.';
                }
            });
        })();
    </script>
@endpush
