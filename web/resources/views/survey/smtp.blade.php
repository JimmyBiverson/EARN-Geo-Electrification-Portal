@extends('survey.layout')
@section('title', 'SMTP settings')
@section('body')
@php
    $section='settings';
    $user=auth()->user();
    $title='SMTP settings';
@endphp
@include('survey.desk.header')
<div class="shell desk">
@include('survey.desk.nav')
<main class="workspace admin-content">
    <p class="eyebrow">EARN Electrification Portal</p>
    <h1>SMTP settings</h1>
    <p>These settings send verification emails, password setup links and status replies. Use the app password issued by your mail provider.</p>
    @if(session('notice'))<p role="status">{{ session('notice') }}</p>@endif
    @if($errors->any())<ul class="form-error" role="alert">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>@endif
    <form class="stack" method="post" action="{{ route('settings.smtp.save') }}">
        @csrf
        <label>SMTP host <input name="host" value="{{ old('host', $settings->host ?? '') }}" required placeholder="smtp.example.org"></label>
        <label>SMTP port <input name="port" type="number" min="1" max="65535" value="{{ old('port', $settings->port ?? 587) }}" required></label>
        <label>TLS mode
            <select name="scheme">
                <option value="smtp" @selected(old('scheme', $settings->scheme ?? 'smtp') === 'smtp')>STARTTLS</option>
                <option value="smtps" @selected(old('scheme', $settings->scheme ?? '') === 'smtps')>Implicit TLS</option>
            </select>
        </label>
        <label>SMTP username <input name="username" value="{{ old('username', $settings->username ?? '') }}" required autocomplete="off"></label>
        <label>App password <input name="smtp_password" type="password" autocomplete="new-password" @required(! $passwordStored)></label>
        @if($passwordStored)<small>An app password is stored. Leave blank to keep it.</small>@endif
        <label>From email address <input name="from_address" type="email" value="{{ old('from_address', $settings->from_address ?? '') }}" required></label>
        <label>Sender name <input name="from_name" value="{{ old('from_name', $settings->from_name ?? 'EARN Electrification Portal') }}" required maxlength="120"></label>
        <button class="button primary">Save SMTP settings</button>
    </form>
    @if($passwordStored)
        <form method="post" action="{{ route('settings.smtp.test') }}" class="capture-actions">
            @csrf
            <button class="button">Send test to my verified email</button>
        </form>
    @endif
    <p><a href="{{ route('accounts.index') }}">Back to Users</a></p>
</main>
</div>
@endsection
