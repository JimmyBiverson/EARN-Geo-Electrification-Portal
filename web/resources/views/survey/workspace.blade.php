@extends('survey.layout')

@section('title', $workspace['title'])

@push('head')
    <link rel="stylesheet" href="/maplibre/maplibre-gl.css">
    <script defer src="/maplibre/maplibre-gl.js"></script>
    @if($user->role==='central-admin' && config('broadcasting.default')==='reverb')
        <script defer src="/vendor/pusher.min.js"></script>
    @endif
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script defer src="/grid.js"></script><script defer src="/field-points.js?v={{ filemtime(public_path('field-points.js')) }}"></script><script defer src="/atlas.js?v={{ filemtime(public_path('atlas.js')) }}"></script><script defer src="/globe.js?v={{ filemtime(public_path('globe.js')) }}"></script>
    <script defer src="/planner.js?v={{ filemtime(public_path('planner.js')) }}"></script>
    <script defer src="{{ asset('agency-map.js') }}?v={{ filemtime(public_path('agency-map.js')) }}"></script>
    <script defer src="{{ asset('survey.js') }}?v={{ filemtime(public_path('survey.js')) }}"></script>
@endpush

@section('body')
    @php
        $statuses = \App\Models\SurveyReport::STATUSES;
        $canCapture = in_array($user->role, ['community', 'district'], true);
        $canCorrect = $canCapture && $selected?->status === 'returned';
        $menus = [
            'central-admin' => ['Intake & Validation' => '#reports', 'Map & Analysis' => '#survey-map', 'Agency Handoff & History' => '#geodatabase'],
            'memd' => ['Intake & Planning Review' => '#reports', 'GIS Planning' => '#survey-map', 'Planning Outcomes' => '#geodatabase'],
            'era' => ['Regulatory Review' => '#reports', 'Network Reference' => '#survey-map', 'Review History' => '#geodatabase'],
            'uedcl' => ['Distribution Planning' => '#reports', 'Distribution Layers' => '#survey-map', 'Field Validation History' => '#geodatabase'],
            'uetcl' => ['Transmission Review' => '#reports', 'Infrastructure Map' => '#survey-map', 'Transmission Review History' => '#geodatabase'],
            'off-grid' => ['Opportunity Screening' => '#reports', 'Candidate Location Map' => '#survey-map', 'Screening Outcomes' => '#geodatabase'],
            'district' => ['Reported Locations' => '#reports', 'District Map' => '#survey-map', 'Outcomes & Community Feedback' => '#geodatabase', 'New Report' => '#capture'],
            'community' => ['Capture Report' => '#capture', 'My Field Reports' => '#reports', 'Location Map' => '#survey-map', 'Report Feedback' => '#geodatabase'],
        ];
    @endphp
    <header class="topbar">
        <a class="brand" href="{{ route('workspace') }}"><img src="/earn-logo.png" alt="EARN" width="50" height="46" style="border-radius:10px;background:white"><strong>EARN<br>Electrification Portal</strong></a>
        <div class="page-heading">
            <div><h1>{{ $workspace['title'] }}</h1><span class="role-label">{{ $workspace['role'] }}</span></div>
            <p>{{ $workspace['description'] }}</p>
        </div>
        <div class="account">
            <span>{{ $user->name }}<small>{{ $user->district ?? 'Central team' }}</small></span>
            @if($user->role === 'central-admin')
                <a class="button" href="{{ route('accounts.index') }}">Users</a>
            @endif
            <a class="button" href="?view=field#{{ $canCapture ? 'capture' : 'survey-map' }}">Open field view</a>
            @if(\Illuminate\Support\Facades\Storage::disk('local')->exists('releases/earn-electrification-portal.apk'))
                <a class="button" href="{{ route('app.android') }}">Download Android app</a>
            @endif
            <form method="post" action="{{ route('logout') }}">@csrf <button class="button quiet">Sign out</button></form>
        </div>
    </header>

    <div class="shell">
        <nav class="rail" aria-label="Workspace">
            <a class="current" href="{{ route('workspace') }}"><span aria-hidden="true">▦</span> Dashboard</a>
            @foreach($menus[$user->role] as $label => $destination)
                <a href="{{ $destination }}"><span aria-hidden="true">{{ ['#reports' => '▤', '#survey-map' => '⌖', '#geodatabase' => '◎', '#capture' => '＋'][$destination] }}</span> {{ $label }}</a>
            @endforeach
            <a class="art-link" href="{{ asset('design-references/'.$reference.'.png') }}" target="_blank" rel="noopener"><span aria-hidden="true">↗</span> Design reference</a>
        </nav>

        <main class="workspace {{ request('view') === 'field' ? 'field-view' : '' }}">
            @if(request('view') === 'field')
                <div class="fix-tools"><strong>Field view</strong><a href="#survey-map">Map</a>
                @if($canCapture)<a href="#capture">New report</a>@endif
                <a href="{{ route('workspace') }}">Full workspace</a></div>
            @endif
            @if(session('notice')) <p class="notice" role="status">{{ session('notice') }}</p> @endif
            @if($errors->any())
                <div class="form-error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif

            <div class="map-workspace">
                <section class="card filters" aria-labelledby="filters-title">
                    <header class="card-heading"><h2 id="filters-title">Filter survey data</h2><a href="{{ route('workspace') }}">Reset</a></header>
                    <form method="get" action="{{ route('workspace') }}" class="stack" id="location-filters">
                        @foreach($fields as $field)
                            <label>{{ $field === 'subcounty' ? 'Sub-county' : ucfirst($field) }}
                                <select name="{{ $field }}" data-filter>
                                    <option value="">All {{ ['county' => 'counties', 'subcounty' => 'sub-counties', 'parish' => 'parishes'][$field] ?? $field.'s' }}</option>
                                    @foreach(collect($locations)->pluck($field)->push($filters[$field] ?? '')->filter()->unique()->sort() as $area)
                                        <option value="{{ $area }}" @selected(($filters[$field] ?? '') === $area)>{{ $area }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endforeach
                        <label>EARN component
                            <select name="component">
                                <option value="">All components</option>
                                @foreach(['C1','C2','C3','C4'] as $component)
                                    <option @selected(($filters['component']??'')===$component)>{{ $component }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Status
                            <select name="status">
                                <option value="">All statuses</option>
                                @foreach($statuses as $key => $label)
                                    <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Intake agency
                            <select name="agency">
                                <option value="">All agencies</option>
                                <option value="unassigned" @selected(($filters['agency'] ?? '') === 'unassigned')>Unassigned</option>
                                @foreach($agencies as $key => $label)
                                    <option value="{{ $key }}" @selected(($filters['agency'] ?? '') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button class="button primary">Apply filters</button><output id="area-result" role="status"></output>
                    </form>
                    <p class="pilot-label">Northern Uganda reference<br><small><a href="https://data.mnwll.tech/data">Administrative boundaries and place names</a> · <a href="https://www.geoboundaries.org/api/current/gbOpen/UGA/ADM0/">Uganda outline</a></small></p>
                </section>

                <section class="map-panel" id="survey-map" aria-label="Survey map">
                    <div id="map" class="map-canvas">
                        <p id="map-fallback">The basemap needs an internet connection and WebGL. Open any report from the list below to see its coordinates.</p>
                    </div>
                    <output class="cursor-coords" id="cursor-coords" aria-live="off"></output><div class="map-top">
                        <div class="map-search">
                            <label class="visually-hidden" for="map-search">Search locations, reports or coordinates</label>
                            <input id="map-search" name="q" form="location-filters" type="search" maxlength="120" value="{{ $filters['q'] ?? '' }}" placeholder="Search place, report or coordinates">
                            <button class="button" type="submit" form="location-filters" aria-label="Search map">⌕</button>
                        </div>
                        <div class="map-modes" role="group" aria-label="Basemap">
                            <button class="button" data-mode="street" type="button" aria-pressed="false" disabled>Map</button>
                            <button class="button" data-mode="satellite" type="button" aria-pressed="true" disabled>Satellite</button>
                            <button class="button" data-mode="tilted" type="button" aria-pressed="false" disabled>Tilt</button>
                            <button type="button" class="button" id="earth-view" data-key="{{ config('survey.google_maps_key') }}">Earth ↗</button>
                            <button class="button" id="show-inspector" type="button" hidden>Inspector</button>
                        </div>
                    </div>
                    <button type="button" id="map-overview" class="map-overview" aria-label="Reset map to Northern Uganda" disabled>
                        <canvas width="132" height="104" aria-hidden="true"></canvas>
                        <span>Uganda</span><small>Northern Region</small>
                    </button>
                    <details class="map-layers">
                        <summary>Map layers</summary>
                        <small>Switch layers here, then open 3D to see the selected overlays. Site details appear as you zoom in.</small>
                        <button type="button" class="button" id="layer-master">Hide all layers</button>
                        <label><input type="checkbox" id="grid-sites" checked> Power sites · transformers at 12+</label><button type="button" class="button" id="globe-view">3D terrain</button><button type="button" class="button" id="all-lines">Show all power lines</button>
                        <label><input type="checkbox" data-map-layer="areas" checked disabled> Pilot areas</label>
                        <label><input type="checkbox" data-map-layer="boundaries" checked disabled> Administrative boundaries</label>
                        <label><input type="checkbox" data-map-layer="grid-reference" checked disabled> <i class="line-legend"></i> Public power lines</label>
                        <label><input type="checkbox" id="distribution-2023" checked> Distribution · 2023</label>
                        <label><input type="checkbox" id="projects-2023"> Proposed / building · 2023</label>
                        @if(in_array($user->role,['memd','uedcl','central-admin'],true))
                        <label>Planning radius
                            <select id="planning-radius" aria-label="Historical network planning radius"><option value="0">Off</option><option value="5">5 km</option><option value="8">8 km</option></select>
                        </label>
                        <small>Approximate buffer around 2023 operational lines</small>
                        @endif
                        <a href="/map-data/north/electricity-register.csv" download>Reference line lengths by district (CSV)</a> <a href="https://energydata.info/dataset/distribution-lines-2023">GIZ / Uganda ESGWG · 2023 · CC BY 4.0 · clipped and reprojected</a>
                        <small>400 kV blue · 220 black · 132 magenta · 33 green · 11 lime · other yellow · unknown white · proposed violet · construction cyan</small>
                        <label><input type="checkbox" id="settlements" checked> Place names</label>
                        <button class="button" type="button" id="prepare-atlas">Save offline map</button>
                        <small id="atlas-info" role="status"></small>
                        <a href="/offline-map" id="offline-link" hidden>Open saved map</a>
                        <small id="area-grid"></small>
                        <small id="grid-note">Zoom in to view local power lines.</small>
                        <label><input type="checkbox" data-map-layer="distribution" data-network @disabled(!$canViewNetwork || empty($layers['network']['features']))> <i class="line-legend"></i> {{ ! $canViewNetwork ? 'Restricted MV/LV' : (empty($layers['network']['features']) ? 'Utility network unavailable' : (config('survey.network_file') ? 'Imported MV/LV' : 'Demo distribution')) }}</label>
                        <label><input type="checkbox" id="show-proposals" checked> Portal proposed routes</label>
                        @foreach(\App\Http\Controllers\AgencyRecordController::LABELS as $layer => $label)
                            @if(config('agency.'.$user->role.'.'.$layer))
                                <label><input type="checkbox" data-agency-map="{{ $layer }}"> {{ $label }}</label>
                            @endif
                        @endforeach
                        @if(config('survey.donor_file') && in_array($user->role, \App\DonorCoverage::ROLES, true))
                            <label><input type="checkbox" data-agency-map="donors"> Donor project footprints</label>
                        @endif
                        <small id="agency-map-status" role="status"></small>
                        <label><input type="checkbox" data-map-layer="proposed" data-network @disabled(!$canViewNetwork || empty($layers['network']['features']))> <i class="line-legend proposed"></i> {{ ! $canViewNetwork ? 'Restricted proposed routes' : (config('survey.network_file') ? 'Utility proposals' : 'Demo proposed') }}</label>
                        <label><input type="checkbox" data-map-layer="reports" checked disabled> Survey reports</label>
                        @if($user->role === 'central-admin')
                            <label><input id="route-toggle" type="checkbox"> Field routes · 24 h</label>
                            <div id="route-controls" hidden data-key="{{ config('broadcasting.default')==='reverb' ? config('broadcasting.connections.reverb.key') : '' }}" data-port="{{ config('survey.socket_port') }}">
                                <small id="route-connection"></small>
                                <select aria-label="Survey route" id="route-list" style="max-width:100%"></select>
                                <button type="button" id="route-play">Replay</button>
                                <small id="route-status" aria-live="polite"></small>
                            </div>
                        @endif
                        <a href="https://www.openstreetmap.org/copyright">© OpenStreetMap contributors · ODbL</a>
                    </details>
                    <div class="map-tools">
                        <select id="coord-mode" aria-label="Coordinate format"><option value="geo">WGS84 · Lat, Lon</option><option value="utm">Arc 1960 · 36N · E, N</option></select>
                        <button class="button" type="button" id="locate-me" disabled aria-label="Use my current location">◎ My location</button>
                        <details>
                            <summary>Measure</summary>
                            <label class="visually-hidden" for="map-measure">Measurement type</label>
                            <select id="map-measure" disabled>
                                <option value="">Browse map</option>
                                <option value="distance">Distance</option>
                                <option value="area">Area and perimeter</option>
                            </select>
                            <button class="button" type="button" id="clear-measurement">Clear points</button>
                            <label><input type="checkbox" id="measurement-sound"> Calculation sound</label>
                        </details>
                        <span id="boundary-level"></span>
                        <output id="locate-status" role="status"></output>
                        <output id="measure-result" aria-live="off"></output>
                    </div>
                    <div id="map-ruler" class="map-ruler" aria-hidden="true" hidden>
                        <span></span><span></span><span></span><span></span>
                    </div>
                    <svg class="map-closeup-link" aria-hidden="true"><polygon id="closeup-connector"></polygon></svg>
                    <aside id="map-closeup" class="map-closeup" aria-label="Satellite close-up" hidden>
                        <header><strong><span class="preview-mode">Tilted</span> Satellite close-up</strong><button type="button" id="close-closeup" aria-label="Close satellite close-up">×</button></header>
                        <div id="closeup-map"></div>
                        <small>Imagery © Esri and contributors</small>
                    </aside>
                </section>

                <section class="card report-detail" aria-labelledby="detail-title">
                    <header class="card-heading"><h2 id="detail-title">Coordinate analysis</h2>
                        @if($selected)<span class="tag {{ $selected->status }}">{{ $statuses[$selected->status] }}</span>@endif
                        <button class="button inspector-close" id="close-inspector" type="button" aria-label="Hide coordinate inspector">×</button>
                    </header>
                    <div class="coord-reader"><small>CURSOR · WGS84</small><strong id="pointer-geo">Move over the map</strong><small>ARC 1960 / UTM 36N · EPSG:21096</small><strong id="pointer-grid"></strong></div>
                    @if(config('agency.'.$user->role.'.proposals') === 'edit')
                    @include('survey.planner')
                    @endif
                    <div id="map-selection" class="map-selection" aria-live="polite" hidden></div>
                    @if($selected)
                        <h3>{{ $selected->title }}</h3>
                        <p class="muted">{{ implode(' › ', array_intersect_key($locations[$selected->location_code], array_flip($fields))) }}</p>
                        <p class="report-id">{{ $selected->id }}</p>
                        @if($selected->notes)<p class="report-notes">{{ $selected->notes }}</p>@endif
                        @if($hasPhoto)
                            <a class="button report-photo" href="{{ route('reports.photo', $selected) }}" target="_blank" rel="noopener">View field photo</a>
                        @endif
                        <ol class="points">
                            @foreach($selected->points as $index => $point)
                                <li><strong>P{{ $index + 1 }}</strong><span>{{ number_format($point['latitude'], 7) }}, {{ number_format($point['longitude'], 7) }}<small data-report-grid="{{ $point['longitude'] }},{{ $point['latitude'] }}"></small><small>{{ $point['accuracy'] ? '±'.number_format($point['accuracy'], 1).' m reported accuracy' : 'Accuracy unavailable' }}</small>
                                    @if(!empty($point['captured_at'])) <small>{{ \Illuminate\Support\Carbon::parse($point['captured_at'])->timezone('Africa/Kampala')->format('d M Y H:i:s') }} EAT</small> @endif
                                </span></li>
                            @endforeach
                        </ol>
                        @if(count($selected->points) > 1)
                            <div class="measurement">
                                <label>Compare consecutive points
                                    <select id="compare-segment">
                                        @for($index = 1; $index < count($selected->points); $index++)
                                            <option value="{{ $index }}">P{{ $index }} → P{{ $index + 1 }}</option>
                                        @endfor
                                    </select>
                                </label>
                                <output id="measurement-result"></output>
                            </div>
                            <div class="playback-controls">
                                <button class="button" id="playback" type="button" disabled>Play collection sequence</button>
                                <select id="playback-speed" aria-label="Playback speed"><option value="1">1×</option><option value="2">2×</option></select>
                            </div>
                            <p id="playback-status" class="muted" aria-live="polite"></p>
                        @endif
                        @if($checks)
                            @include('survey.intake-checks')
                        @endif
                        @if($selected->user_category)
                            <div class="intake-checks">
                                <strong>Community report detail</strong>
                                <dl>
                                    <div><dt>Category</dt><dd>{{ $selected->user_category }}</dd></div>
                                    <div><dt>Estimated scale</dt><dd>{{ number_format($selected->estimated_scale) }} structures/users</dd></div>
                                    @if($selected->reporter_contact && in_array($user->role, ['central-admin','memd','uedcl'], true))
                                        <div><dt>Reporter contact</dt><dd>{{ $selected->reporter_contact }}</dd></div>
                                    @endif
                                    @if($selected->sensitivity_flag && (config('agency.'.$user->role.'.reports') === 'edit' || $selected->user_id === $user->id))
                                        <div><dt>Sensitivity</dt><dd>{{ $selected->sensitivity_flag }}</dd></div>
                                    @endif
                                </dl>
                            </div>
                        @endif
                        @if($actions)
                            <form method="post" action="{{ route('reports.review', $selected) }}" class="stack review">
                                @csrf @method('PATCH')
                                @if(isset($actions['duplicate']))
                                    <label>Original report for duplicate merge
                                        <select name="linked_record_id">
                                            <option value="">Select when merging</option>
                                            @foreach($reports as $other)
                                                @if(!$other->is($selected) && $other->district === $selected->district && !in_array($other->status,['returned','duplicate'],true))
                                                    <option value="{{ $other->id }}">{{ $other->title }} · {{ $other->feature_id }}</option>
                                                @endif
                                            @endforeach
                                        </select>
                                    </label>
                                @endif
                                <label>Feedback <textarea name="feedback" maxlength="2000" rows="2">{{ old('feedback') }}</textarea></label>
                                <label>Decision
                                    <select name="decision" required>
                                        @foreach($actions as $decision => $label)<option value="{{ $decision }}">{{ $label }}</option>@endforeach
                                    </select>
                                </label>
                                @if($user->role === 'central-admin' && $selected->status === 'submitted' && !$selected->intake_agency)
                                    <label>Intake agency
                                        <select name="intake_agency">
                                            <option value="">Unassigned</option>
                                            @foreach($agencies as $key => $label)<option value="{{ $key }}" @selected(old('intake_agency') === $key)>{{ $label }}</option>@endforeach
                                        </select>
                                    </label>
                                @endif
                                <button class="button primary">Save decision</button>
                            </form>
                        @endif
                        @if(in_array($user->role, ['central-admin','memd','uedcl'], true) && in_array($selected->status, ['validated','shared'], true))
                            <form method="post" action="{{ route('reports.outcome', $selected) }}" class="stack review">
                                @csrf @method('PATCH')
                                <label>Decision
                                    <select name="decision" required>
                                        <option value="planned">Planned (grid)</option>
                                        <option value="referred">Referred to off-grid developer</option>
                                        <option value="deferred">Deferred</option>
                                    </select>
                                </label>
                                <label>Developer (for referral)
                                    <input name="referred_developer" maxlength="160" value="{{ old('referred_developer', $selected->referred_developer) }}">
                                </label>
                                <label>EARN component
                                    <select name="earn_component" required>
                                        @foreach(['C1','C2','C3','C4'] as $component)
                                            <option value="{{ $component }}" @selected($selected->earn_component === $component)>{{ $component }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label>One-line reason
                                    <input name="feedback" maxlength="2000" required value="{{ old('feedback', $selected->outcome_reason) }}">
                                </label>
                                <button class="button primary">Record outcome</button>
                            </form>
                        @endif
                        @if($selected->status_reply)
                            <div class="intake-checks">
                                <strong>Automated status reply</strong>
                                <textarea readonly rows="6">{{ $selected->status_reply }}</textarea>
                            </div>
                        @endif
                    @else
                        <p class="empty" id="coordinate-hint">Click the map to look up a location or open a report to review its points.</p>
                    @endif
                </section>
            </div>

            <section class="stats" aria-label="Filtered report totals">
                <article class="card stat"><i class="dot shared"></i><div><p>Matching reports</p><strong data-count-up>{{ $reports->count() }}</strong></div></article>
                @foreach($statuses as $status => $label)
                    <article class="card stat"><i class="dot {{ $status }}"></i><div><p>{{ $label }}</p><strong data-count-up>{{ $reports->where('status', $status)->count() }}</strong></div></article>
                @endforeach
                <article class="card stat"><i class="dot validated"></i><div><p>Latest report district</p><strong class="stat-place">{{ $reports->first()?->district ?? '—' }}</strong></div></article>
            </section>

            @if($performance)
                <details class="card performance">
                    <summary>Review times and reporting activity</summary>
                    <p>Times run from submission to first review. Inactivity covers all reporter accounts.</p>
                    <div>
                    @foreach($performance as $heading=>$counts)
                        <section><h3>{{ $heading }}</h3>
                            @forelse($counts as $label=>$count)
                                <div><span>{{ $label ?: 'Unassigned' }}</span><strong>{{ $count }}</strong></div>
                            @empty
                                <p>No matching records</p>
                            @endforelse
                        </section>
                    @endforeach
                    </div>
                </details>
            @endif
            <div class="report-workspace">
                <section class="card" id="reports">
                    <header class="card-heading"><h2>{{ $workspace['queue'] }}</h2><span class="muted">{{ $reports->count() }} {{ Str::plural('report', $reports->count()) }}</span></header>
                    <div class="table-scroll">
                        <table>
                            <thead><tr><th scope="col">Report</th><th scope="col">Agency</th><th scope="col">Location</th><th scope="col">Status</th><th scope="col">Updated (EAT)</th><th scope="col">Action</th></tr></thead>
                            <tbody>
                                @forelse($reports->forPage($page, 100) as $index => $report)
                                    <tr @class(['selected-row' => $selected?->id === $report->id])>
                                        <th scope="row">{{ $report->title }}<small>{{ Str::substr($report->id, -8) }}</small></th>
                                        <td>{{ $agencies[$report->intake_agency] ?? 'Unassigned' }}</td>
                                        <td>{{ $locations[$report->location_code]['village'] }}<small>{{ $report->district }}</small></td>
                                        <td><span class="tag {{ $report->status }}">{{ $statuses[$report->status] }}</span></td>
                                        <td>{{ $report->updated_at->timezone('Africa/Kampala')->format('d M Y H:i') }}</td>
                                        <td><a class="button" href="{{ $mapReports[$index]['url'] }}" @if($selected?->id === $report->id) aria-current="true" @endif>Open<span class="visually-hidden"> {{ $report->title }}</span></a></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="empty">No reports match these filters.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if($pages > 1)
                        <nav class="card-heading" aria-label="Report pages">
                            @if($page > 1)<a class="button" href="{{ request()->fullUrlWithQuery(['page' => $page-1]) }}#reports">Previous</a>@endif
                            <span>Page {{ $page }} of {{ $pages }}</span>
                            @if($page < $pages)<a class="button" href="{{ request()->fullUrlWithQuery(['page' => $page+1]) }}#reports">Next</a>@endif
                        </nav>
                    @endif
                </section>

                <section class="card" id="geodatabase" aria-labelledby="history-title">
                    <header class="card-heading"><h2>Geodatabase</h2></header>
                    <div class="capture-actions">
                        @foreach(\App\Http\Controllers\AgencyRecordController::LABELS as $layer => $label)
                            @if(config('agency.'.$user->role.'.'.$layer))
                                <a class="button" href="{{ route('agency.index', $layer) }}">{{ $label }}</a>
                            @endif
                        @endforeach
                    </div>
                    <form action="{{ route('layers.export') }}" method="get" class="button-row">
                        <label>Map layer
                            <select name="layer" required>
                                @foreach(\App\Http\Controllers\LayerExportController::LAYERS as $key => $label)
                                    @continue(in_array($key, ['regulation','off-grid'], true) && !config('agency.'.$user->role.'.'.$key))
                                    @continue($key === 'donors' && (!config('survey.donor_file') || !in_array($user->role, \App\DonorCoverage::ROLES, true)))
                                    @continue($key === 'field-tracks' && $user->role !== 'central-admin')
                                    @continue($key === 'utility-network' && !in_array($user->role, ['central-admin','memd','uedcl'], true))
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Format
                            <select name="format">
                                @foreach(['geojson'=>'GeoJSON','csv'=>'CSV with geometry','kml'=>'KML','kmz'=>'KMZ','gpkg'=>'GeoPackage','shp'=>'Shapefile','gdb'=>'File geodatabase'] as $format => $label)
                                    <option value="{{ $format }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit" class="button">Download layer</button>
                    </form>
                    <div class="layer-summary"><span>{{ count($layers['areas']['features']) }} pilot areas</span><span>{{ count($layers['network']['features']) }} network lines</span></div>
                    @if(in_array($user->role, ['central-admin','memd','uedcl','era','uetcl','district','off-grid'], true))
                        <div class="capture-actions" style="padding: 8px 12px">
                            @foreach(['csv'=>'CSV','kml'=>'KML','kmz'=>'KMZ','geojson'=>'GeoJSON','gpkg'=>'GeoPackage','shp'=>'Shapefile','gdb'=>'File GDB'] as $format=>$label)
                                <a class="button" href="{{ route('reports.export', ['format'=>$format]+request()->only(['district','status','component'])) }}">{{ $label }}</a>
                            @endforeach
                        </div>
                    @endif
                    <header class="card-heading"><h2 id="history-title">Status and feedback</h2></header>
                    @if($selected)
                        <ol class="history">
                            @foreach(array_reverse($selected->history) as $event)
                                <li><i class="dot {{ $event['status'] }}"></i><div>
                                    <strong>{{ $statuses[$event['status']] }}</strong>
                                    <small>{{ config('survey.workspaces.'.$event['role'].'.role') }} · {{ \Illuminate\Support\Carbon::parse($event['at'])->timezone('Africa/Kampala')->format('d M Y H:i') }}</small>
                                    @if($event['feedback'])<p>{{ $event['feedback'] }}</p>@endif
                                </div></li>
                            @endforeach
                        </ol>
                    @else
                        <p class="empty">Open a report to view its history and messages.</p>
                    @endif
                </section>
            </div>

            @if($canCapture)
                @include('survey.capture', ['draft' => $canCorrect ? $selected : null])
            @endif
        </main>
    </div>

    <script>
        window.surveyWorkspace = {{ Illuminate\Support\Js::from([
            'locations' => array_values(array_filter($locations, fn ($row) => isset($row['center']))),
            'reports' => $mapReports,
            'selected' => $selected?->points ?? [],
            'layers' => $layers,
            'nearest' => $checks['nearest'] ?? null,
            'lookupUrl' => route('workspace.location'),
            'overviewUrl' => asset('map-data/uganda-overview.geojson'),
            'northUrl' => asset('map-data/north'),
        ]) }};
    </script>
@endsection
