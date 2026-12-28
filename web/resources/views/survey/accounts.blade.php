@extends('survey.layout')
@section('title', 'Manage users')
@section('body')
<header class="topbar">
    <a class="brand" href="{{ route('workspace') }}"><img src="/earn-logo.png" width="44" height="44" alt=""><strong>EARN Electrification Portal</strong></a>
    <div class="page-heading"><h1>Manage users</h1></div>
    <a class="button" href="{{ route('workspace') }}">Back to workspace</a>
</header>
<main style="max-width:64rem;margin:1rem auto;padding:0 1rem;display:grid;gap:1rem">
    @if(session('notice'))<p role="status">{{ session('notice') }}</p>@endif
    @if($errors->any())<ul class="form-error" role="alert">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>@endif
    <section class="card" style="padding:1rem">
        <form method="get" action="{{ route('accounts.index') }}" class="capture-actions">
            <label>Search users <input type="search" name="search" value="{{ $search }}" placeholder="Name or email"></label>
            <button class="button">Search</button>
            <a class="button" href="{{ route('accounts.index') }}">Add user</a>
            <a class="button" href="{{ route('settings.smtp') }}">SMTP settings</a>
        </form>
        <ul>
            @forelse($accounts as $member)
                <li><a href="{{ route('accounts.index', $member) }}">{{ $member->name }}</a>
                    <span>{{ $member->email }} · {{ $roles[$member->role]['role'] ?? $member->role }} · {{ $member->hasVerifiedEmail() ? 'Verified' : 'Awaiting verification' }}</span>
                </li>
            @empty
                <li>No accounts matched.</li>
            @endforelse
        </ul>
        {{ $accounts->links() }}
    </section>
    <section class="card" style="padding:1rem">
        <h2>{{ $account ? 'Edit user' : 'Add and invite user' }}</h2>
        @if($account)<p>Changing the email requires verification of the new address.</p>@endif
        <form class="stack" method="post" action="{{ $account ? route('accounts.update', $account) : route('accounts.store') }}">
            @csrf
            @if($account)@method('PATCH')@endif
            <label>Full name <input name="name" value="{{ old('name', $account->name ?? '') }}" required maxlength="120"></label>
            <label>Email address <input name="email" type="email" value="{{ old('email', $account->email ?? '') }}" required maxlength="254"></label>
            <label>Role
                <select name="role" required>
                    @foreach($roles as $id => $role)<option value="{{ $id }}" @selected(old('role', $account->role ?? 'community') === $id)>{{ $role['role'] }}</option>@endforeach
                </select>
            </label>
            <label>District or city (required for field and district accounts)
                <select name="district">
                    <option value="">No district assignment</option>
                    @foreach($districts as $district)<option @selected(old('district', $account->district ?? '') === $district)>{{ $district }}</option>@endforeach
                </select>
            </label>
            <button class="button primary">{{ $account ? 'Save account' : 'Create account and send invite' }}</button>
        </form>
        @if($account)
            <form method="post" action="{{ route('accounts.invite', $account) }}">@csrf<button class="button">Send password setup link</button></form>
        @endif
    </section>
</main>
@endsection
