<header class="topbar desk-top">
    <a class="brand" href="{{ route('workspace') }}"><span class="crest" aria-hidden="true"></span><strong>Northern Uganda<br>Survey Management System</strong></a>
    <div class="page-heading">
        <div><h1>{{ $section==='home'?'Central Institutional Dashboard':$title }}</h1><span class="role-label">Super Admin</span></div>
        <p>Intake &amp; validation &nbsp; + &nbsp; Centralized network geodatabase</p>
    </div>
    <div class="account">
        <a class="desk-icon" href="{{ route('central.page','intake') }}" title="Intake notifications" aria-label="Intake notifications">
            <svg viewBox="0 0 24 24"><path d="M4 18h16l-2-4V9a6 6 0 0 0-12 0v5zM10 21h4"/></svg>
            @if(!empty($stats['queue']))<b>{{ $stats['queue'] }}</b>@endif
        </a>
        <a class="desk-icon" title="Help" href="{{ route('central.page','settings') }}#help" aria-label="Help">?</a>
        <details class="desk-account"><summary><i>{{ Str::upper(Str::substr($user->name,0,1)) }}</i>
            <span>{{ $user->name }}<small>Institutional admin</small></span></summary>
            <div>
                <a href="{{ route('accounts.index',$user) }}">My account</a>
                <a href="{{ route('workspace',['view'=>'field']) }}">Open field view</a>
                @if(Storage::disk('local')->exists('releases/earn-electrification-portal.apk'))<a href="{{ route('app.android') }}">Download Android app</a>@endif
                <a href="{{ asset('design-references/central-admin.png') }}" target="_blank" rel="noopener">Design reference</a>
                <form action="{{ route('logout') }}" method="post">@csrf<button type="submit">Sign out</button></form>
            </div>
        </details>
    </div>
</header>
