@extends('layouts.app')

@section('title', 'Sign in')

@section('content')
    <h1>Sign in</h1>
    <p>The service issues ADR and spec numbers. Sign in with your corporate Google account
        (<code>{{ '@'.config('getid.allowed_email_domain') }}</code>) to get an access token.</p>

    @error('google')
        <p class="error">{{ $message }}</p>
    @enderror

    <p>@include('partials.google-sign-in', ['label' => 'Sign in with Google'])</p>
@endsection
