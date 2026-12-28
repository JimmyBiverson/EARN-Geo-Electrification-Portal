@extends('survey.layout')
@section('title',App\Http\Controllers\CentralDeskController::PAGES[$section])
@section('body')
@php
    $title=App\Http\Controllers\CentralDeskController::PAGES[$section];
    $statuses=App\Models\SurveyReport::STATUSES;
    $agencies=App\Models\SurveyReport::INTAKE_AGENCIES;
@endphp
@include('survey.desk.header')
<div class="shell desk">
@include('survey.desk.nav')
<main class="workspace admin-content">
    @if(session('notice')) <p class="notice" role="status">{{ session('notice') }}</p> @endif
    @if($errors->any())<p class="form-error" role="alert">{{ $errors->first() }}</p>@endif
    @if($section==='settings')
        <section class="card desk-options">
            <h2>Portal administration</h2>
            <div class="desk-actions">
                <a href="{{ route('accounts.index') }}">Users, invitations &amp; roles →</a>
                <a href="{{ route('settings.smtp') }}">Email delivery &amp; test message →</a>
                <a href="{{ route('central.page','database') }}">Agency registers &amp; GIS exports →</a>
                <a href="{{ route('workspace') }}#survey-map">Map layers &amp; offline storage →</a>
            </div>
        </section>
        <section class="card desk-options" id="roles">
            <h2>Access by mandate</h2>
            <div class="table-scroll"><table><thead><tr><th>Role</th><th>Accounts</th>
                @foreach(collect($permissions)->flatMap(fn($rules)=>array_keys($rules))->unique() as $key)<th>{{ Str::headline($key) }}</th>@endforeach
            </tr></thead><tbody>
                @foreach($permissions as $role=>$values)
                    <tr><th>{{ config('survey.workspaces.'.$role.'.role') }}</th><td>{{ $users[$role]??0 }}</td>
                        @foreach(collect($permissions)->flatMap(fn($rules)=>array_keys($rules))->unique() as $key)<td>{{ $values[$key]??'Restricted' }}</td>@endforeach
                    </tr>
                @endforeach
            </tbody></table></div>
        </section>
        <section class="card desk-options" id="help">
            <h2>Field support</h2>
            <p>Assign an intake agency before validation. Open a report to check its coordinates and evidence. Send it back with feedback if a new reading is needed. Handoff records the planning decision.</p>
            <p>Device queue counts cover the last 24 hours. A phone that has never connected cannot report its offline drafts.</p>
            <p>GPS requires trusted HTTPS or localhost and permission to use precise location.</p>
            <button class="button primary" type="button" data-check-gps>Test my location</button>
            <output aria-live="polite" data-fix-status>Readings stay on this device. No report is submitted.</output>
        </section>
    @else
        @if($section==='reports')
            @include('survey.desk.stats')
            <section class="card desk-options">
                <h2>Reports by status</h2>
                <div class="desk-chips">@foreach($statuses as $id=>$text)
                    <a href="{{ route('central.page',['section'=>'reports','status'=>$id]) }}">{{ $text }} · {{ $stats['byStatus'][$id]??0 }}</a>
                @endforeach</div>
            </section>
        @elseif($section==='analysis')
            <section class="card desk-options"><h2>Geographic analysis</h2>
                <a class="button primary" href="{{ route('workspace') }}#survey-map">Open interactive map</a>
                <a class="button" href="{{ route('workspace',['mode'=>'analysis']) }}#survey-map">Open full-height map</a>
                <a class="button" href="{{ url('/offline-map') }}">Offline reference map</a>
                <p>Open a report below to inspect its GPS readings, movement, terrain and nearby network. Use the layer menu to compare operational and proposed lines.</p>
            </section>
        @elseif($section==='database')
            <section class="card desk-options"><h2>Network and service layers</h2>
                <p>Validated submissions and planning outcomes. Utility records and pilot lines are separate from survey submissions.</p>
                @include('survey.desk.exports')
            </section>
        @elseif($section==='handoff')
            <section class="card desk-options"><h2>Planning decisions</h2>
                <div class="desk-chips">
                @foreach(['validated','shared','planned','referred','deferred'] as $code)
                    <a href="{{ request()->fullUrlWithQuery(['status'=>$code,'page'=>1]) }}">{{ $statuses[$code] }} · {{ $stats['byStatus'][$code]??0 }}</a>
                @endforeach
                </div>
                <p>Open an eligible record to plan a connection, refer it to a developer or defer it with a reason. Completed records retain their history.</p>
            </section>
        @else
            <section class="card desk-options">
                <h2>Review incoming submissions</h2>
                <p>Assign one or several records to an intake agency. Each report gets an individual review before its status changes.</p>
                <div class="desk-chips">
                    @foreach($agencies as $key=>$label)
                        <a href="{{ route('central.page',['section'=>'intake','agency'=>$key]) }}">{{ $label }}</a>
                    @endforeach
                    <a href="{{ route('central.page',['section'=>'intake','agency'=>'unassigned']) }}">Unassigned</a>
                </div>
            </section>
        @endif
        <form method="get" class="card desk-search">
            <label>Find report<input type="search" name="q" placeholder="ID, name or district" value="{{ request('q') }}" maxlength="120"></label>
            <label>District<select name="district"><option value="">All districts</option>
                @foreach($districts as $district)<option @selected(request('district')===$district)>{{ $district }}</option>@endforeach
            </select></label>
            <label>Agency<select name="agency"><option value="">All agencies</option>
                <option value="unassigned" @selected(request('agency')==='unassigned')>Unassigned</option>
                @foreach($agencies as $key=>$name)<option value="{{ $key }}" @selected(request('agency')===$key)>{{ $name }}</option>@endforeach
            </select></label>
            @unless($section==='intake')
                <label>Status<select name="status"><option value="">All applicable</option>
                    @foreach($statuses as $key=>$text)
                        @continue(in_array($section,['handoff','database']) && !in_array($key,['validated','shared','planned','referred','deferred']))
                        <option value="{{ $key }}" @selected(request('status')===$key)>{{ $text }}</option>
                    @endforeach
                </select></label>
            @endunless
            <button class="button primary">Apply filters</button><a class="button" href="{{ route('central.page',$section) }}">Reset</a>
        </form>
        @include('survey.desk.table',['items'=>$rows,'total'=>$rows->total(),'queue'=>$section==='intake'])
        <nav class="desk-pagination" aria-label="Result pages">
            @if($rows->previousPageUrl())<a class="button" href="{{ $rows->previousPageUrl() }}">Previous</a>@endif
            <span>Page {{ $rows->currentPage() }} of {{ $rows->lastPage() }}</span>
            @if($rows->nextPageUrl())<a class="button" href="{{ $rows->nextPageUrl() }}">Next</a>@endif
        </nav>
        @if($section==='reports')
            <section class="card desk-options"><h2>Export reports</h2>
                <form class="desk-search" method="get" action="{{ route('reports.export','csv') }}">
                    @foreach(['district','status'] as $filter)
                        <input type="hidden" name="{{ $filter }}" value="{{ request($filter) }}">
                    @endforeach
                    <button class="button primary">CSV · district and status filters</button>
                </form>
            </section>
        @endif
    @endif
</main></div>
@endsection