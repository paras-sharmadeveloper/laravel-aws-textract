{{-- First sign-in: choose a password from the welcome email link --}}
@extends('affiliate-portal.auth.layout')

@section('title', 'Welcome to the portal')

@section('content')
    @if ($account)
        <div>
            <h1>Welcome, {{ $account->firstName() }}</h1>
            <p>Choose a password for the DPS Affiliate Portal. Use at least 8 characters.</p>
        </div>

        <form method="POST" action="{{ route('portal.welcome.store', $token) }}" style="display: contents">
            @csrf
            <input type="text" name="username" value="{{ $account->affiliate?->email ?: $account->username }}" autocomplete="username" hidden readonly>
            <div class="portal-field">
                <label for="password">Password</label>
                @include('affiliate-portal.auth.password-input', ['id' => 'password', 'name' => 'password', 'placeholder' => 'Choose a password', 'autocomplete' => 'new-password'])
            </div>
            <div class="portal-field">
                <label for="password_confirmation">Confirm password</label>
                @include('affiliate-portal.auth.password-input', ['id' => 'password_confirmation', 'name' => 'password_confirmation', 'placeholder' => 'Type it again', 'autocomplete' => 'new-password'])
            </div>

            <button type="submit" class="portal-submit">Set password</button>
        </form>
    @else
        <div>
            <h1>This link has expired</h1>
            <p>Welcome links work for {{ \App\Support\AffiliatePortal\PortalInvite::HOURS }} hours and only once. Use “Forgot password” to get a new link sent to your email.</p>
        </div>
        <a href="{{ route('portal.password.request') }}" class="portal-submit" style="display: flex; align-items: center; justify-content: center">Get a new link</a>
    @endif

    <a href="{{ route('portal.login') }}" class="portal-text-link">← Back to sign in</a>
@endsection
