@extends('survey.layout')
@section('title', 'Verify your email')
@section('body')
<main class="login-form">
    <p class="eyebrow">EARN Electrification Portal</p>
    <h1>Verify your email</h1>
    <p>Open the verification link sent to <strong>{{ auth()->user()->email }}</strong>. Use a browser signed in to this account.</p>
    @if(session('notice'))<p role="status">{{ session('notice') }}</p>@endif
    @if($errors->any())<ul class="form-error" role="alert">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>@endif
    <div class="capture-actions">
        <form method="post" action="{{ route('verification.send') }}">@csrf<button class="button primary">Resend verification email</button></form>
        <a class="button" href="{{ route('workspace') }}">Continue after verifying</a>
        <form method="post" action="{{ route('logout') }}">@csrf<button class="button">Sign out</button></form>
    </div>
    <p>If the address is wrong, contact the portal administrator.</p>
</main>
@endsection
