@extends('survey.layout')

@php
    $label = \App\Http\Controllers\AgencyRecordController::LABELS[$layer];
    $properties = $selected->properties ?? [];
    $statuses = $layer === 'regulation' ? ['draft', 'effective', 'superseded'] : ['proposed', 'operational', 'retired'];
@endphp
@section('title', $label)
@section('body')
    <header class="topbar">
        <a class="brand" href="{{ route('workspace') }}"><img src="/earn-logo.png" width="44" height="44" alt=""><strong>EARN Electrification Portal</strong></a>
        <div class="page-heading"><h1>{{ $label }}</h1></div>
        <a class="button" href="{{ route('workspace') }}">Back to workspace</a>
    </header>
    <main style="max-width:60rem;margin:1rem auto;padding:0 1rem;display:grid;gap:1rem">
        @if(session('notice'))
            <p role="status">{{ session('notice') }}</p>
        @endif
        <section class="card" style="padding:1rem">
            <h2>Records</h2>
            <form action="{{ route('agency.index', $layer) }}" method="get" class="stack">
                <label>Open a record
                    <select name="record">
                        <option value="">Select a record</option>
                        @foreach($records as $record)
                            <option value="{{ $record->id }}" @selected($selected?->id === $record->id)>{{ $record->properties['name'] }} · {{ $record->district }} · {{ $record->properties['status'] }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="capture-actions">
                    <button class="button" type="submit">Open</button>
                    @if(in_array(config('agency.'.auth()->user()->role.'.'.$layer), ['edit','edit-own'], true))
                        <a class="button" href="{{ route('agency.index', $layer) }}">New record</a>
                    @endif
                    <a class="button" href="{{ route('layers.export', ['layer' => $layer, 'format' => 'geojson']) }}">Export GeoJSON</a>
                </div>
            </form>
        </section>
        @if($canWrite)
            <section class="card" style="padding:1rem">
                <h2>{{ $selected ? 'Edit record' : 'Create record' }}</h2>
                @if($errors->any())
                    <ul role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                @endif
                <form class="stack" method="post" action="{{ route('agency.save', $layer) }}">
                    @csrf
                    <input type="hidden" name="id" value="{{ old('id', $selected->id ?? (string) \Illuminate\Support\Str::uuid()) }}">
                    <input type="hidden" name="revision" value="{{ old('revision', $selected->revision ?? 0) }}">
                    <label>Name <input name="name" required maxlength="120" value="{{ old('name', $properties['name'] ?? '') }}"></label>
                    <label>Source or decision reference <input name="reference" required maxlength="100" value="{{ old('reference', $properties['reference'] ?? '') }}"></label>
                    <label>Status <select name="status">@foreach($statuses as $status)<option @selected(old('status', $properties['status'] ?? '') === $status)>{{ $status }}</option>@endforeach</select></label>
                    @if($layer === 'regulation')
                        <label>Effective date <input name="effective_date" type="date" required value="{{ old('effective_date', $properties['effective_date'] ?? '') }}"></label>
                        <label>Tariff (UGX/kWh, if applicable) <input name="tariff_ugx_kwh" type="number" min="0" step="any" value="{{ old('tariff_ugx_kwh', $properties['tariff_ugx_kwh'] ?? '') }}"></label>
                    @else
                        <label>Installed capacity (kW) <input name="capacity_kw" type="number" min="0" step="any" value="{{ old('capacity_kw', $properties['capacity_kw'] ?? '') }}"></label>
                    @endif
                    <label>WGS84 latitude <input name="latitude" type="number" min="0" max="5" step="any" required value="{{ old('latitude', $selected->position[1] ?? '') }}"></label>
                    <label>WGS84 longitude <input name="longitude" type="number" min="30" max="36" step="any" required value="{{ old('longitude', $selected->position[0] ?? '') }}"></label>
                    <button type="submit" class="button primary">Save revision</button>
                </form>
            </section>
        @elseif($selected)
            <section class="card" style="padding:1rem">
                <h2>{{ $properties['name'] }}</h2>
                <p>{{ $selected->district }} · {{ $properties['status'] }} · {{ $properties['reference'] }}</p>
                <p>WGS84 {{ $selected->position[1] }}, {{ $selected->position[0] }}</p>
                @if($layer === 'regulation')
                    <p>Effective {{ $properties['effective_date'] }} @isset($properties['tariff_ugx_kwh']) · {{ $properties['tariff_ugx_kwh'] }} UGX/kWh @endisset</p>
                @elseif(isset($properties['capacity_kw']))
                    <p>Installed capacity {{ $properties['capacity_kw'] }} kW</p>
                @endif
            </section>
        @endif
        @if($history->isNotEmpty())
            <section class="card" style="padding:1rem">
                <h2>Revision history</h2>
                <ol>@foreach($history as $revision)<li>Revision {{ $revision->revision }} · {{ $revision->created_at }} UTC</li>@endforeach</ol>
            </section>
        @endif
    </main>
@endsection
