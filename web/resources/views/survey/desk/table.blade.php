<section class="card desk-table" id="reports">
    <header class="card-heading">
        <h2>{{ $queue ? 'Intake validation queue · '.implode(' / ',App\Models\SurveyReport::INTAKE_AGENCIES) : $title }}</h2>
        <a href="{{ route('central.page',$queue?'intake':$section) }}">{{ $total }} {{ Str::plural('record',$total) }} ↗</a>
    </header>
    @if($queue)
        <form action="{{ route('central.assign') }}" method="post" class="desk-assign" id="assign-intake">
            @csrf
            <button type="button" data-select-page class="button">Select page</button>
            <label class="visually-hidden" for="assign-agency">Choose intake agency</label>
            <select required name="agency" id="assign-agency">
                <option value="">Assign selected to…</option>
                @foreach(App\Models\SurveyReport::INTAKE_AGENCIES as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
            </select>
            <button class="button primary">Assign</button>
            <output id="assignment-total" aria-live="polite"></output>
        </form>
    @endif
    <div class="table-scroll">
        <table>
            <thead><tr>@if($queue)<th scope="col">Pick</th>@endif<th scope="col">Report ID</th><th scope="col">Agency</th><th scope="col">Location</th><th scope="col">Collected · EAT</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead>
            <tbody>
            @forelse($items as $r)
                @php
                    $location=$locations[$r->location_code]??[];
                    $place=implode(' / ',array_filter([$r->district,$location['county']??null,$location['subcounty']??null,$location['parish']??null,$location['village']??null]));
                    $fixAt=$r->points[0]['captured_at']??null;
                    $reviewLink=route('workspace',['report'=>$r->id]);
                @endphp
                <tr>
                    @if($queue)<td data-label="Select"><input type="checkbox" name="ids[]" form="assign-intake" value="{{ $r->id }}" aria-label="Select {{ $r->title }}"></td>@endif
                    <td data-label="Report ID"><strong>{{ $r->feature_id ?: Str::substr($r->id,0,8) }}</strong><small>{{ $r->title }}</small></td>
                    <td data-label="Agency"><span class="agency-chip">{{ App\Models\SurveyReport::INTAKE_AGENCIES[$r->intake_agency]??'Unassigned' }}</span></td>
                    <td data-label="Location">{{ $place }}</td>
                    <td data-label="Collected · EAT">{{ ($fixAt?Illuminate\Support\Carbon::parse($fixAt):$r->created_at)->timezone('Africa/Kampala')->format('d M Y, H:i') }} @unless($fixAt)<small>Submitted</small>@endunless</td>
                    <td data-label="Status"><span class="tag {{ $r->status }}">{{ $statuses[$r->status] }}</span></td>
                    <td data-label="Action"><a class="button" href="{{ $reviewLink }}{{ $queue?'#review-decision':'#survey-map' }}">{{ $queue?'Review':'Open' }}</a>
                        <details class="desk-more"><summary aria-label="Actions for {{ $r->title }}">⋮</summary>
                            <a href="{{ $reviewLink }}#survey-map">Locate on map</a>
                            <a href="{{ $reviewLink }}#history-title">History</a>
                            <button type="button" data-copy-id="{{ $r->id }}">Copy ID</button>
                        </details>
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ $queue ? 7 : 6 }}" class="empty">No matching reports. <a href="{{ route('central.page','reports') }}">View report register</a></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($section==='home')<a class="desk-more-link" href="{{ route('central.page','intake') }}">Open full queue →</a>@endif
</section>
