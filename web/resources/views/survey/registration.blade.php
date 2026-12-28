@extends('survey.layout')
@section('title', 'Field collector registration')
@section('body')
<main class="login-form">
    <p class="eyebrow">EARN Electrification Portal</p>
    <h1>Register as a field collector</h1>
    <p>Use an email you can open. Your verified account is scoped to its assigned area.</p>
    @if(session('notice'))<p role="status">{{ session('notice') }}</p>@endif
    @if($errors->any())<ul class="form-error" role="alert">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>@endif
    <form class="stack" method="post" action="{{ route('register.store') }}">
        @csrf
        <label>Full name <input name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="name"></label>
        <label>Email address <input name="email" type="email" value="{{ old('email') }}" required maxlength="254" autocomplete="email"></label>
        <label>Field district or city
            <select name="district" required>
                <option value="">Select your assigned area</option>
                @foreach($districts as $district)<option @selected(old('district') === $district)>{{ $district }}</option>@endforeach
            </select>
        </label>
        <label>Password <input name="password" type="password" required minlength="12" maxlength="72" autocomplete="new-password"></label>
        <label>Confirm password <input name="password_confirmation" type="password" required minlength="12" maxlength="72" autocomplete="new-password"></label>
        <button class="button primary">Create field account</button>
    </form>
    <p><a href="{{ route('login') }}">Back to sign in</a></p>
</main>
@endsection
