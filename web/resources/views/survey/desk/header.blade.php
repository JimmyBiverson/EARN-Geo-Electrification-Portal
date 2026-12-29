@php($personal = $user->role !== 'central-admin')
<header class="topbar desk-top">
    <a class="brand" href="{{ route('workspace') }}"><span class="crest" aria-hidden="true"></span><strong>Northern Uganda<br>Survey Management System</strong></a>
    <div class="page-heading">
        <div><h1>{{ !$personal && $section==='home'?'Central Institutional Dashboard':$title }}</h1><span class="role-label">{{ $personal ? $workspace['role'] : 'Super Admin' }}</span></div>
        <p>@if($personal){{ $workspace['description'] }} @else Intake &amp; validation &nbsp; + &nbsp; Centralized network geodatabase @endif</p>
    </div>
    <div class="account">
        @if($personal)
            <a class="desk-icon" href="{{ $tabs['reports'][1] }}" aria-label="{{ $workspace['queue'] }}" title="{{ $workspace['queue'] }}">
                <svg viewBox="0 0 24 24"><path d="M4 18h16l-2-4V9a6 6 0 0 0-12 0v5zM10 21h4"/></svg>
                @if($reports->count())<b>{{ $reports->count() }}</b>@endif
            </a>
            <a class="desk-icon" href="{{ $tabs['settings'][1] }}" aria-label="My settings">⚙</a>
        @else
        <a class="desk-icon" href="{{ route('central.page','intake') }}" title="Intake notifications" aria-label="Intake notifications">
            <svg viewBox="0 0 24 24"><path d="M4 18h16l-2-4V9a6 6 0 0 0-12 0v5zM10 21h4"/></svg>
            @if(!empty($stats['queue']))<b>{{ $stats['queue'] }}</b>@endif
        </a>
        <a class="desk-icon" title="Help" href="{{ route('central.page','settings') }}#help" aria-label="Help">?</a>
        @endif
        <details class="desk-account"><summary><i>{{ Str::upper(Str::substr($user->name,0,1)) }}</i>
            <span>{{ $user->name }}<small>{{ $personal ? ($user->district ?: $workspace['role']) : 'Institutional admin' }}</small></span></summary>
            <div>
                @if($personal)
                    <a href="{{ $tabs['settings'][1] }}">My settings</a>
                @else
                    <a href="{{ route('accounts.index',$user) }}">My account</a>
                @endif
                <a href="{{ route('workspace',['view'=>'field']) }}">Open field view</a>
                @if(Storage::disk('local')->exists('releases/earn-electrification-portal.apk'))<a href="{{ route('app.android') }}">Download Android app</a>@endif
                <a href="{{ asset('design-references/'.($personal ? $reference : 'central-admin').'.png') }}" target="_blank" rel="noopener">Design reference</a>
                <form action="{{ route('logout') }}" method="post">@csrf<button type="submit">Sign out</button></form>
            </div>
        </details>
    </div>
</header>
