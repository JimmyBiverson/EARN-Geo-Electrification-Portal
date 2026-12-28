@extends('survey.layout')
@section('title', 'Set your password')
@section('body')
<main class="login-form">
    <p class="eyebrow">EARN Electrification Portal</p>
    <h1>Set your password</h1>
    @if(session('notice'))<p role="status">{{ session('notice') }}</p>@endif
    @if($errors->any())<ul class="form-error" role="alert">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>@endif
    <form class="stack" method="post" action="{{ route('password.update') }}">
        @csrf
        <input name="token" type="hidden" value="{{ $token }}">
        <label>Email address <input name="email" type="email" value="{{ old('email', $email) }}" required autocomplete="email"></label>
        <label>Password <input name="password" type="password" required minlength="12" maxlength="72" autocomplete="new-password"></label>
        <label>Confirm password <input name="password_confirmation" type="password" required minlength="12" maxlength="72" autocomplete="new-password"></label>
        <button class="button primary">Save password</button>
    </form>
    <p><a href="{{ route('login') }}">Back to sign in</a></p>
</main>
@endsection
