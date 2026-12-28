@php
    $recent=$stats['recent'];
    $xy=$recent['position']??null;
    $kpis=[
        ['Incoming community reports',$stats['incoming'],'reports','+'.$stats['weekly'].' in 7 days','▤'],
        ['Intake validation queue',$stats['queue'],'intake','Awaiting review','✓'],
        ['Centralized network geodatabase',$stats['validated'],'database','Validated records','▱'],
        ['Pending syncs',$stats['pending']??'—','reports',$stats['devices']?'Last seen · '.$stats['devices'].' devices · 24 h':'No device update yet','↻'],
        ['Recent coordinates',$xy?number_format($xy['latitude'],6).'° N, '.number_format($xy['longitude'],6).'° E':'—','analysis',$recent['district']??'No submissions','⌖'],
        ['Workflow handoff to agencies',$stats['ready'],'handoff','Ready for decision','⇄'],
    ];
@endphp
<section class="desk-stats" aria-label="Central totals">
    @foreach($kpis as [$name,$count,$sectionKey,$note,$symbol])
        <a href="{{ $sectionKey==='analysis' && $recent ? route('workspace',['report'=>$recent['id']]) : route('central.page',$sectionKey) }}">
            <i aria-hidden="true">{{ $symbol }}</i>
            <span>{{ $name }}<strong>{{ is_int($count)?number_format($count):$count }}</strong><small>{{ $note }}</small></span>
        </a>
    @endforeach
</section>
