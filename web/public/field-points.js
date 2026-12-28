(() => {
    const list = document.querySelector('#capture-points');
    if (!list) return;
    const format = document.querySelector('#point-format');
    const add = document.querySelector('#add-point');
    const locate = document.querySelector('#field-locate');
    const message = document.querySelector('#gps-status');
    if(!window.isSecureContext){
        const note=document.createElement('small');
        note.className='gps-access';
        note.textContent='GPS is blocked on this HTTP address. Use HTTPS or run web/deploy/open-phone-field.ps1 on the computer with the phone connected. Manual entry still works.';
        locate.closest('.fix-tools')?.after(note);
    }
    const rows = () => Array.from(list.querySelectorAll('[data-point]'));
    const field = (row, key) => row.querySelector('[data-coordinate="'+key+'"]');
    const axis = (row, key) => row.querySelector('[data-axis="'+key+'"]');
    const gridMode = () => format.value === 'utm';
    let active = rows().at(-1);
    let pending = null;
    let staged = null;
    let generation = 0;
    let busy = false;
    function empty(row) {
        return !['longitude','latitude'].some(k => field(row,k).value) &&
            !['east','north'].some(k => axis(row,k).value);
    }
    function coordinates(row) {
        const x = field(row,'longitude'), y = field(row,'latitude');
        return x.value && y.value && x.validity.valid && y.validity.valid ? [x.valueAsNumber,y.valueAsNumber] : null;
    }
    function publish() {
        const points = rows().map((row,index) => ({number:index+1, xy:coordinates(row)})).filter(p=>p.xy);
        window.dispatchEvent(new CustomEvent('survey-points',{detail:points}));
    }
    function display(row) {
        const xy = coordinates(row);
        const projected = xy && arcGrid(...xy);
        const grid = gridMode() && (projected || empty(row));
        for (const label of row.querySelectorAll('[data-geo]')) {
            label.hidden = grid;
            const input = label.querySelector('input');
            input.type='number';
            input.required=!grid;
        }
        for (const label of row.querySelectorAll('[data-utm]')) {
            label.hidden = !grid;
            const input = label.querySelector('input');
            input.disabled = !grid;
            input.required = grid;
            input.setCustomValidity('');
        }
        axis(row,'east').value = projected ? projected[0].toFixed(2) : '';
        axis(row,'north').value = projected ? projected[1].toFixed(2) : '';
        if (gridMode() && !grid) message.textContent='Outside the local grid or incomplete. This point stays in WGS84.';
    }
    function indexRows() {
        const all = rows();
        add.disabled = busy || all.length >= 20;
        locate.disabled = busy;
        all.forEach((row,i) => {
            row.querySelector('legend').textContent = 'Point '+(i+1);
            row.querySelector('[data-remove]').disabled = busy || all.length === 1;
            row.querySelector('[data-gps]').disabled = busy;
            row.querySelectorAll('[data-coordinate]').forEach(input => {
                input.name='points['+i+']['+input.dataset.coordinate+']';
            });
        });
        publish();
    }
    function apply(row,fix) {
        const {latitude, longitude, accuracy} = fix.coords;
        field(row,'latitude').value=latitude.toFixed(8);
        field(row,'longitude').value=longitude.toFixed(8);
        field(row,'accuracy').value=Math.max(.01,accuracy).toFixed(2);
        field(row,'captured_at').value=new Date(fix.timestamp).toISOString();
        display(row);
        active=row;
        message.textContent=row.querySelector('legend').textContent+' saved in form · ±'+accuracy.toFixed(1)+' m. '+(accuracy>25?'Low precision. Check outdoors.':'');
        publish();
    }
    function append() {
        if (rows().length>=20) return null;
        const row=rows()[0].cloneNode(true);
        row.querySelectorAll('input').forEach(input=>{input.value='';input.defaultValue='';});
        list.append(row);
        active=row;
        row.dataset.requested="yes";
        display(row);
        indexRows();
        return row;
    }
    function receive(fix,row,replace=false) {
        if (!row?.isConnected || !Number.isFinite(fix.coords.accuracy) || fix.coords.accuracy<=0 || fix.coords.accuracy>100000) {
            message.textContent='Invalid reading. Please take a fresh position.';
            return;
        }
        if (!Number.isFinite(fix.timestamp) || Date.now()-fix.timestamp>30000 ||
            !Number.isFinite(fix.coords.longitude)||!Number.isFinite(fix.coords.latitude) ||
            Math.abs(fix.coords.longitude)>180||Math.abs(fix.coords.latitude)>90){
            message.textContent='Reading is stale or incomplete. Take another GPS reading.';
            return;
        }
        if(replace){apply(row,fix);return;}
        if (empty(row)) {
            apply(row,fix);
            if(!row.dataset.requested && rows().length<20){
                staged=row;
                add.textContent='Add point · confirm GPS';
            }
        }
        else if(rows().length<20) {
            pending=fix;
            message.textContent='Previous point kept. Tap Add point within 30 seconds to use this new reading.';
        } else message.textContent='20 points reached. Existing readings kept.';
    }
    function locatePoint(row,replace=false) {
        if (busy) return;
        if (!window.isSecureContext || !navigator.geolocation) {
            message.textContent='GPS requires HTTPS or localhost. For a connected phone run web/deploy/open-phone-field.ps1 on the computer. Manual entry is available.';
            return;
        }
        cancel();
        const request=++generation;
        pending=null;
        busy=true;
        indexRows();
        message.textContent='Finding a fresh position…';
        navigator.geolocation.getCurrentPosition(fix=>{
            if (generation!==request) return;
            busy=false;
            indexRows();
            receive(fix,row,replace);
            window.dispatchEvent(new CustomEvent('field-position',{detail:fix.coords}));
        },()=>{
            if(generation!==request)return;
            busy=false;
            indexRows();
            message.textContent='GPS unavailable. Check location permission and retry outside or type coordinates.';
        },{enableHighAccuracy:true,maximumAge:0,timeout:15000});
    }
    function cancel() {
        generation++;
        pending=null;
        staged=null;
        add.textContent='Add point';
        busy=false;
    }
    list.addEventListener('focusin',event=>{active=event.target.closest('[data-point]')||active;});
    list.addEventListener('input',event=>{
        const row=event.target.closest('[data-point]');
        if(!row)return;
        cancel();
        active=row;
        if(event.target.dataset.axis || ['latitude','longitude'].includes(event.target.dataset.coordinate)){
            field(row,'accuracy').value='';
            field(row,'captured_at').value='';
            if(event.target.dataset.axis){
                const e=axis(row,'east'), n=axis(row,'north');
                const xy=e.value&&n.value ? fromArc(e.valueAsNumber,n.valueAsNumber) : null;
                n.setCustomValidity(!xy && e.value && n.value?'Outside Arc 1960 UTM 36N coverage. Check E and N.':'');
                field(row,'longitude').value=xy?xy[0].toFixed(9):'';
                field(row,'latitude').value=xy?xy[1].toFixed(9):'';
            }
            message.textContent='Manual entry · GPS accuracy and fix time cleared.';
        }
        indexRows();
    });
    list.addEventListener('click',event=>{
        const row=event.target.closest('[data-point]');
        if(!row)return;
        if(event.target.closest('[data-remove]') && rows().length>1){
            cancel();
            row.remove();
            active=rows().at(-1);
            indexRows();
        }else if(event.target.closest('[data-gps]')){
            if(empty(row)||confirm('Replace this point with a fresh GPS reading?'))locatePoint(row,true);
        }
    });
    add.onclick=()=>{
        if(staged && !pending){
            staged=null;
            add.textContent='Add point';
            message.textContent='Point confirmed. Cross to your next site and use My location or Add point.';
            return;
        }
        staged=null;
        add.textContent='Add point';
        if(!pending && empty(active)){
            active.dataset.requested='yes';
            message.textContent='Point ready. Tap My location or enter coordinates.';
            active.querySelector('label:not([hidden]) input:not(:disabled)').focus();
            return;
        }
        const row=append();
        if(!row)return;
        if(pending && Date.now()-pending.timestamp<=30000)apply(row,pending);
        else message.textContent=pending?'That position expired. Capture a fresh GPS fix.':'New point ready. Tap My location or enter coordinates.';
        pending=null;
        row.querySelector('label:not([hidden]) input:not(:disabled)').focus();
    };
    list.closest('form').addEventListener('submit',event=>{
        if(!pending && !busy)return;
        event.preventDefault();
        event.stopImmediatePropagation();
        message.textContent=busy?'Please wait for your GPS fix.':'A new reading is waiting. Add point before sending or discard the reading.';
        if(!busy && !message.querySelector('button')){
            const clear=document.createElement('button');
            clear.type='button';
            clear.className='button';
            clear.textContent='Discard new reading';
            clear.onclick=()=>{cancel();message.textContent='Unconfirmed reading discarded.';};
            message.append(clear);
        }
    },true);
    format.onchange=()=>{
        if(rows().some(row=>!empty(row) && !coordinates(row))){
            format.value=gridMode()?'geo':'utm';
            message.textContent='Complete the current coordinate pair before switching formats.';
            return;
        }
        message.textContent='';
        rows().forEach(display);
        publish();
    };
    locate.onclick=()=>locatePoint(active);
    window.addEventListener('survey-location',e=>{
        cancel();
        indexRows();
        receive(e.detail,active);
        if(staged)message.textContent+=' Tap Add point to confirm this reading.';
        document.querySelector('#gps-status').scrollIntoView({block:'nearest'});
    });
    window.addEventListener('survey-map-ready',publish);
    list.closest('form').addEventListener('reset',()=>{
        cancel();
        queueMicrotask(()=>{
            rows().slice(1).forEach(row=>row.remove());
            active=rows()[0];
            delete active.dataset.requested;
            active.querySelectorAll('input').forEach(input=>input.value='');
            display(active);
            indexRows();
        });
    });
    const mapLink=document.querySelector('.fix-tools a[href="#survey-map"]');
    mapLink?.addEventListener('click',()=>{
        const xy=coordinates(active);
        if(xy)window.dispatchEvent(new CustomEvent('field-position',{detail:{longitude:xy[0],latitude:xy[1]}}));
    });
    rows().forEach(display);
    indexRows();
})();