<details class="intake-checks" open>
    <summary>Pilot intake checks</summary>
    <p>{{ $checks['engine'] }}</p>
    <dl>
        <div>
            <dt>District boundary</dt>
            <dd>{{ $checks['inside_district'] ? 'Inside reported district' : 'Review district' }} · {{ $checks['reference_district'] ?? 'Outside reference coverage' }}</dd>
        </div>
        <div>
            <dt>Pilot location</dt>
            <dd>
                @if($checks['matches_location']) Matches the pilot area
                @elseif($checks['match']) Point falls in {{ $checks['match']['village'] }}
                @else Outside the available pilot areas
                @endif
            </dd>
        </div>
        <div>
            <dt>Reports within {{ $checks['radius'] }} m</dt>
            <dd>
                {{ count($checks['nearby']) }} {{ Str::plural('candidate', count($checks['nearby'])) }}
                @foreach(array_slice($checks['nearby'], 0, 3) as $candidate)
                    <small><a href="{{ route('workspace', ['report' => $candidate['id']]) }}">{{ $candidate['title'] }}</a> · {{ number_format($candidate['metres'], 1) }} m</small>
                @endforeach
            </dd>
        </div>
        <div>
            <dt>Nearest {{ config('survey.network_file') ? 'imported' : 'demo' }} distribution line</dt>
            <dd>
                @if($checks['nearest'])
                    {{ $checks['nearest']['id'] }} · {{ number_format($checks['nearest']['metres'], 1) }} m
                    @if($checks['nearest']['bearing'] !== null) · {{ round($checks['nearest']['bearing']) % 360 }}° @endif
                @else
                    Coverage unavailable
                @endif
            </dd>
        </div>
        @if($checks['historical'])
            <div><dt>ESGWG · nearest 2023 operational line</dt>
                <dd>{{ $checks['historical']['id'] }} · approximately {{ number_format($checks['historical']['metres']) }} m
                @if($checks['historical']['bearing'] !== null) · {{ round($checks['historical']['bearing']) % 360 }}° @endif
                <small>Historical coverage only. Confirm with the utility.</small></dd>
            </div>
        @endif
        <div>
            <dt>Donor footprint</dt>
            <dd>{{ $checks['donors'] === null ? 'No reviewed donor release configured' : ($checks['donors'] ? implode(' · ', $checks['donors']) : 'No match in the configured release') }}</dd>
        </div>
        <div><dt>Existing service</dt><dd>Requires utility confirmation</dd></div>
    </dl>
</details>
