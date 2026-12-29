@php
    $tabs=$tabs ?? [
        'home'=>['Dashboard',route('workspace'),'M3 10 12 3l9 7v11h-6v-7H9v7H3Z'],
        'intake'=>['Intake & Validation',route('central.page','intake'),'M5 2h10l4 4v16H5z M14 2v6h5 M8 12h8M8 16h7'],
        'database'=>['Geodatabase',route('central.page','database'),'M2 7l10-5 10 5-10 5Z M2 12l10 5 10-5M2 17l10 5 10-5'],
        'analysis'=>['Map & Analysis',route('central.page','analysis'),'M2 6l7-3 6 3 7-3v15l-7 3-6-3-7 3Z M9 3v15M15 6v15'],
        'handoff'=>['Agency Handoff',route('central.page','handoff'),'M9 3h6v6H9z M2 16h6v6H2z M16 16h6v6h-6z M12 9v3H5v4m7-4h7v4'],
        'reports'=>['Reports',route('central.page','reports'),'M3 21v-8h4v8ZM10 21V7h4v14ZM17 21V3h4v18Z'],
        'users'=>['Users & Access',route('accounts.index'),'M10 3a4 4 0 1 0 .01 8A4 4 0 0 0 10 3M2 21v-2a8 6 0 0 1 16 0v2M17 4a4 4 0 0 1 0 7M19 14q4 1 3 7'],
        'settings'=>['Settings',route('central.page','settings'),'M3 6h6m4 0h8M3 12h12m4 0h2M3 18h3m4 0h11M9 4h4v4H9zM15 10h4v4h-4zM6 16h4v4H6z'],
    ];
@endphp
<nav class="rail desk-rail" aria-label="{{ ($personal ?? false) ? $workspace['role'] : 'Central administration' }}">
    @foreach($tabs as $key=>[$label,$href,$path])
        <a href="{{ $href }}" @if($section===$key)class="current" aria-current="page"@endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}"/></svg>
            <span>{{ $label }}</span>
        </a>
    @endforeach
</nav>
