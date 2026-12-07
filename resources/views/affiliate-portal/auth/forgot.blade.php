@extends('affiliate-portal.auth.layout')

@section('title', 'Reset your password')

@section('content')
    <div>
        <h1>Reset your password</h1>
        <p>Enter your email or username. We'll email a link to set a new password.</p>
    </div>

    <form method="POST" action="{{ route('portal.password.email') }}" style="display: contents">
        @csrf
        <div class="portal-field">
            <label for="login">Email or username</label>
            <input id="login" name="login" type="text" class="portal-input" value="{{ old('login') }}" placeholder="you@example.com"
                autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus
                @error('login') aria-invalid="true" aria-describedby="loginError" @enderror>
            @error('login')
                <div class="portal-error" id="loginError">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="portal-submit">Email me a reset link</button>
    </form>

    <a href="{{ route('portal.login') }}" class="portal-text-link">← Back to sign in</a>
@endsection
