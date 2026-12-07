@extends('affiliate-portal.auth.layout')

@section('title', 'Sign in')

@section('content')
    <div>
        <h1>Sign in to the Affiliate Portal</h1>
        <p>Use the email and password for your affiliate account.</p>
    </div>

    <form method="POST" action="{{ route('portal.login.attempt') }}" style="display: contents">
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

        <div class="portal-field">
            <div class="portal-field-row">
                <label for="password">Password</label>
                <a href="{{ route('portal.password.request') }}">Forgot password?</a>
            </div>
            @include('affiliate-portal.auth.password-input', ['id' => 'password', 'name' => 'password'])
        </div>

        <label class="portal-check"><input type="checkbox" name="remember" value="1" @checked(old('remember'))> Keep me signed in</label>

        <button type="submit" class="portal-submit">Sign in</button>
    </form>
@endsection
