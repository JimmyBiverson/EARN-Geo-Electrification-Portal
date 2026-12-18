@extends('survey.layout')

@section('title', 'Sign in')

@section('body')
    <main class="login">
        <div class="login-main">
            <div class="brand"><img src="/earn-logo.png" alt="EARN" width="50" height="46" style="border-radius:10px;background:white"><strong>Northern Uganda<br>Surveyor Management System</strong></div>
            <div class="login-form">
                <p class="eyebrow">Surveyor workspace</p>
                <h1>Sign in</h1>
                <p class="muted">Access field reports, validation queues and the network map.</p>
                <form method="post" action="{{ route('login.store') }}" class="stack">
                    @csrf
                    <label>Email address <input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus></label>
                    <label>Password <input type="password" name="password" autocomplete="current-password" required></label>
                    @error('email') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                    @error('password') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                    <button class="button primary" type="submit">Sign in</button>
                </form>
            </div>
        </div>
        <aside class="login-art">
            <img src="{{ asset('design-references/central-admin.png') }}" alt="Original Central Institutional Dashboard design with survey filters, map and intake queue" width="1672" height="941">
        </aside>
    </main>
@endsection
