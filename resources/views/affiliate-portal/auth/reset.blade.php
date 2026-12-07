@extends('affiliate-portal.auth.layout')

@section('title', 'Set a new password')

@section('content')
    @if ($valid)
        <div>
            <h1>Set a new password</h1>
            <p>Use at least 8 characters.</p>
        </div>

        <form method="POST" action="{{ route('portal.password.update', $token) }}" style="display: contents">
            @csrf
            <div class="portal-field">
                <label for="password">New password</label>
                @include('affiliate-portal.auth.password-input', ['id' => 'password', 'name' => 'password', 'placeholder' => 'New password', 'autocomplete' => 'new-password'])
            </div>
            <div class="portal-field">
                <label for="password_confirmation">Confirm new password</label>
                @include('affiliate-portal.auth.password-input', ['id' => 'password_confirmation', 'name' => 'password_confirmation', 'placeholder' => 'Type it again', 'autocomplete' => 'new-password'])
            </div>

            <button type="submit" class="portal-submit">Save new password</button>
        </form>
    @else
        <div>
            <h1>This link has expired</h1>
            <p>Reset links work for 60 minutes and only once. Ask for a new one.</p>
        </div>
        <a href="{{ route('portal.password.request') }}" class="portal-submit" style="display: flex; align-items: center; justify-content: center">Get a new link</a>
    @endif

    <a href="{{ route('portal.login') }}" class="portal-text-link">← Back to sign in</a>
@endsection
