<section class="card desk-summary">
    <header class="card-heading"><h2>Centralized network geodatabase</h2><a href="{{ route('central.page','database') }}">Open ↗</a></header>
    <div class="desk-records"><div>Validated records<strong>{{ number_format($stats['validated']) }}</strong></div>
        <div>Incoming by agency
            <div class="desk-chips">
                @foreach(App\Models\SurveyReport::INTAKE_AGENCIES as $id=>$label)
                    <a href="{{ route('central.page',['section'=>'reports','agency'=>$id]) }}">{{ $label }} · {{ $stats['agencies'][$id]??0 }}</a>
                @endforeach
            </div>
        </div>
    </div>
    <footer>Access follows each agency’s mandate. <a href="{{ route('central.page','settings') }}#roles">View permissions</a></footer>
</section>
