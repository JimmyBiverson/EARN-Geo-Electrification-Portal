// Raster terrain, MapLibre expressions and the map key share the same categories.
const powerKey = (() => {
    const volts = {400000:'#228eff', 220000:'#252525', 132000:'#cc29ac', 33000:'#28a440', 11000:'#93dc40', 0:'#ffffff'};
    const sites = {'substation':'#ff58ad', 'plant':'#55ff9d', 'transformer':'#ff922e',tower:'#f8fafc',pole:'#b6c7db'};
    const plans = {'Proposed':'#a594ff', 'Under Construction':'#45f3ec'};
    const agencies = {regulation: '#f2a536', 'off-grid': '#d2e749', donors: '#30bcd5'};
    const reports = {submitted:'#f29a3c',returned:'#e96453',validated:'#22a969',shared:'#35a1de'};
    const styles = new Map();
    const add = (id, label, color, shape = 'line') => styles.set(id,{label,color,shape});
    const tones={400000:'blue',220000:'black',132000:'magenta',33000:'green',11000:'lime'};
    for (const [v,color] of Object.entries(volts)) {
        const name = v==='0'?'Unknown voltage':Number(v)/1000+' kV';
        add('v'+v,name+(tones[v]?' · '+tones[v]:''),color);
    }
    add('other','Other known voltage','#ffd447');
    add('proposed2023','Proposed · 2023',plans.Proposed,'dash');
    add('building','Under construction · 2023',plans['Under Construction'],'dash');
    for (const [kind,color] of Object.entries(sites)) add(kind,kind.charAt(0).toUpperCase()+kind.slice(1),color,'point');
    add('site','Other power site','#fff','point');
    add('distribution','Distribution','#ffc54a');
    add('proposed','Utility proposal','#ffa843','dash');
    add('saved-lines','Portal proposal','#af6bff','dash');
    add('draft-line','Unsaved draft','#ffe44b','dash');
    add('area-outline','Pilot area','#adf2ff','dash');
    add('boundaries','District / city','#e0f8e9');
    add('local-boundaries','Local boundary','#84e4ff','dash');
    add('selected-district','Selected district','#0ca3df','area');
    add('units','District / city','#54b6af');
    add('atlas-roads','Reference road','#a5c2c2');
    add('esgwg-buffer','Planning buffer','#52e4ab','area');
    add('collection-path','Report path','#76efcc');
    add('nearest-grid','Nearest grid link','#fbffff','dash');
    add('measure-line','Measurement','#61ffe4');
    add('field-route','Field GPS route','#16efd5');
    add('fix-accuracy','GPS uncertainty','#ffb443','area');
    add('focus','Selected 3D point','#00ffff','point');
    add('gps','My location','#22edac','point');
    add('terrain-road','Terrain road','#dbdfdc88');
    add('lookup','Selected point','#ffa509','point');
    add('waypoint','Survey point P1, P2…','#006d68','square');
    add('vertex','Route vertex','#113f62','point');
    for (const [status,color] of Object.entries(reports)) add('report-'+status,'Report · '+status,color,'point');
    add('report-other','Other report status','#357fd2','point');
    add('draft-fix','GPS draft point','#007563','point');
    add('route-fix','Live GPS point','#00bdb0','point');
    add('area-fill','Pilot coverage','#1babc7','area');
    add('measure-area','Measured area','#61ffe4','area');
    add('measure-points','Measurement point','#015f52','point');
    const colour = id => styles.get(id).color;
    const voltage = v => Object.hasOwn(volts,v)?'v'+v:'other';
    const site = kind => Object.hasOwn(sites,kind)?kind:'site';
    const project = kind => kind==='Proposed'?'proposed2023':'building';
    const report = status => Object.hasOwn(reports,status)?'report-'+status:'report-other';
    const match = (property,values,fallback,numeric=false) => ['match',['get',property],
        ...Object.entries(values).flatMap(([value,color])=>[numeric?Number(value):value,color]),fallback];
    const voltagePaint = () => match('v',volts,colour('other'),true);
    const sitePaint = () => match('kind',sites,colour('site'));
    const reportPaint = () => match('status',reports,colour('report-other'));
    const planPaint = () => ['match',['get','kind'],'Proposed',colour('proposed2023'),colour('building')];

    function render(container, ids, caption) {
        const fragment=document.createDocumentFragment();
        const heading=document.createElement('strong');
        heading.textContent=caption;
        fragment.append(heading);
        for (const [id,symbol] of styles) {
            if (!ids.has(id)) continue;
            const item=document.createElement('span');
            item.dataset.symbol=id;
            const sample=document.createElement('i');
            sample.className='key-'+symbol.shape;
            sample.style.setProperty('--ink',symbol.color);
            sample.setAttribute('aria-hidden','true');
            item.append(sample,document.createTextNode(symbol.label));
            fragment.append(item);
        }
        if(ids.has('draft-line')||ids.has('saved-lines')||ids.has('distribution')||ids.has('proposed')){
            const note=document.createElement('strong');
            note.textContent='Portal and utility lines are coloured by layer.';
            fragment.append(note);
        }
        if(!ids.size)fragment.append('No active overlays here. Pan, zoom or enable a layer.');
        container.replaceChildren(fragment);
    }

    function bind(map) {
        const key=document.querySelector('[data-map-key]');
        if (!key) return;
        for (const id of ['distribution','proposed']) {
            const input=document.querySelector('[data-map-layer="'+id+'"]');
            if(input)styles.get(id).label=input.closest('label').textContent.trim();
        }
        for (const input of document.querySelectorAll('[data-agency-map]')) {
            const name=input.dataset.agencyMap;
            if(agencies[name])add('agency-'+name,input.closest('label').textContent.trim(),agencies[name],name==='donors'?'area':'point');
        }
        const panel=key.closest('details');

        if(!panel)return;
        let previous,frame;
        function update() {
            frame=null;
            if(!panel.open)return;
            // Only query visible vector layers. Serializing the full style here
            // would also copy large GeoJSON datasets on every map movement.
            const layers=[...styles.keys(),'atlas-lines','atlas-sites','esgwg-lines','esgwg-plans','queue-points'].filter(id=>
                map.getLayer(id) && map.getLayoutProperty(id,'visibility')!=='none');
            const ids=new Set();
            for (const feature of layers.length?map.queryRenderedFeatures({layers}):[]) {
                const id=feature.layer.id, props=feature.properties;
                if(id==='atlas-lines'||id==='esgwg-lines')ids.add(voltage(props.v));
                else if(id==='atlas-sites')ids.add(site(props.kind));
                else if(id==='esgwg-plans')ids.add(project(props.kind));
                else if(id==='queue-points')ids.add(report(props.status));
                else ids.add(id);
            }
            const bounds=map.getContainer().getBoundingClientRect();
            for (const el of map.getContainer().querySelectorAll('[data-map-symbol]')) {
                if(el.hidden)continue;
                const rect=el.getBoundingClientRect();
                if(rect.width && rect.left<bounds.right && rect.right>bounds.left && rect.top<bounds.bottom && rect.bottom>bounds.top) ids.add(el.dataset.mapSymbol);
            }
            const signature=[...ids].sort().join('|');
            if(signature!==previous) {
                previous=signature;
                render(key,ids,'Map key · In this view');
            }
        }
        function refresh(){if(panel.open && frame==null)frame=requestAnimationFrame(update);}
        panel.addEventListener('toggle',refresh);
        function afterChange(){
            if(!panel.open)return;
            map.once('render',refresh);
            refresh();
        }
        document.addEventListener('change',afterChange);
        window.addEventListener('field-layer-status',afterChange);
        map.on('idle',refresh);
        map.on('sourcedata',event=>{
            if(panel.open && event.isSourceLoaded)refresh();
        });
        const markers=new MutationObserver(records=>{
            if (!panel.open) return;
            if(records.some(r=>r.target.dataset?.mapSymbol || [...r.addedNodes,...r.removedNodes].some(n=>n.dataset?.mapSymbol)))refresh();
        });
        markers.observe(map.getContainer(),{attributes:true,attributeFilter:['hidden'],childList:true,subtree:true});
        map.on('moveend',refresh);
        map.on('resize',refresh);
        map.on('remove',()=>{
            document.removeEventListener('change',afterChange);
            window.removeEventListener('field-layer-status',afterChange);
            panel.removeEventListener('toggle',refresh);
            markers.disconnect();
            cancelAnimationFrame(frame);
        });
        refresh();
    }
    return {bind,render,colour,voltage,site,project,report,voltagePaint,sitePaint,planPaint,reportPaint,agencies};
})();

const atlasUrl = '/map-data/north/atlas.json';
const distributionUrl='/map-data/north/distribution.json';
const offlineCache = 'earn-north-20261218-v6';
async function readMapFile(url) {
    const cached = window.caches && await (await caches.open(offlineCache)).match(url);
    const response = cached || await fetch(url);
    if (!response.ok) throw Error(url);
    return response.json();
}

function setupEarth(map) {
    const button = document.querySelector('#earth-view');
    button.onclick = async () => {
        const {lat,lng} = map.getCenter();
        const range = Math.max(200, Math.round(42000000 / 2 ** (map.getZoom()-1)));
        const earth = 'https://earth.google.com/web/@'+lat+','+lng+',0a,'+range+'d,35y,0h,55t,0r';
        if (!navigator.onLine) {
            document.querySelector('#atlas-info').textContent='Earth needs a connection. Use the saved vector map.';
            document.querySelector('.map-layers').open=true;
            return;
        }
        if (!button.dataset.key) return window.open(earth,'_blank','noopener,noreferrer');
        const dialog=document.createElement('dialog');
        dialog.style.cssText='width:90vw;height:82vh;border:none;border-radius:14px;padding:12px';
        dialog.innerHTML='<form method="dialog"><button class="button">Return to survey</button> <a target="_blank" rel="noreferrer">Google Earth ↗</a></form><div style="height:calc(100% - 48px)">Loading Google 3D…</div>';
        dialog.querySelector('a').href=earth;
        const host=dialog.querySelector('div');
        document.body.append(dialog);
        dialog.onclose=()=>dialog.remove();
        dialog.showModal();
        try {
            if(!window.google?.maps?.importLibrary) await new Promise((resolve,reject)=>{
                const script=document.createElement('script');
                script.src='https://maps.googleapis.com/maps/api/js?v=weekly&key='+encodeURIComponent(button.dataset.key);
                script.onload=resolve;
                script.onerror=reject;
                document.head.append(script);
            });
            const {Map3DElement}=await google.maps.importLibrary('maps3d');
            const globe=new Map3DElement({center:{lat,lng,altitude:0},range,tilt:45,mode:'HYBRID'});
            globe.style.cssText='width:100%;height:100%';
            globe.addEventListener('gmp-error',()=>host.textContent='Google 3D unavailable. Use the Earth link above.');
            host.replaceChildren(globe);
        } catch { host.textContent='Google 3D unavailable. Use the Earth link above.'; }
    };
}

// Selection uses rendered geometry; the offline atlas never requests a private layer.
const powerDetails = (() => {
    const osm='© OpenStreetMap contributors · ODbL · regional extract · 16 Dec 2026';
    const missing='Not recorded';
    const lineIds=['atlas-lines','esgwg-lines','esgwg-plans','distribution','proposed','saved-lines','draft-line'];
    const plain=value=>typeof value==='string' && value.trim()?value.trim():null;
    function describe(layer,properties,position,reference) {
        const p=properties;
        const isSite=layer==='atlas-sites';
        const publicGrid=isSite||layer==='atlas-lines';
        const archive=layer==='esgwg-lines'||layer==='esgwg-plans';
        const proposal=layer==='saved-lines'||layer==='draft-line';
        const volts=Number(p.v??p.volts);
        const kv=archive?Number(p.kv):NaN;
        const voltage=Number.isFinite(volts)&&volts>0?
            (volts>=1000?volts/1000+' kV':volts+' V'):
            Number.isFinite(kv)&&kv>0?kv+' kV':missing;
        const title=isSite?String(p.kind||'Power site').replaceAll('_',' '):'Power line';
        const status=archive?p.kind+' · 2023 reference':proposal?(layer==='draft-line'?'Draft · not saved':'Proposed'):
            plain(p.status)||(layer==='proposed'?'Proposed':missing);
        const source=publicGrid?osm:archive?
            [reference?.source||'2023 distribution reference',reference?.license,reference?.url,reference?.changes].filter(Boolean).join(' · '):
            proposal? (layer==='draft-line'?'Portal route editor · draft':'Portal proposals'+(p.revision?' · revision '+p.revision:'')):
            plain(p.source)||'Portal network';
        const name=archive?null:plain(p.name)||plain(p.id);
        return {title:title.charAt(0).toUpperCase()+title.slice(1)+(name?' · '+name:''),voltage,status,position,
            district:p.district,source,category:plain(p.class)};
    }

    // Snap to the closest part of the tapped line, not its first vertex or the finger.
    function nearest(paths,project,target,radius){
        let result=null, best=radius*radius;
        for(const path of paths){
            let last;
            for(const coord of path){
                const screen=project(coord);
                if(!screen){last=null;continue;}
                const a=last?.screen||screen, start=last?.coord||coord;
                const dx=screen.x-a.x,dy=screen.y-a.y;
                const t=Math.max(0,Math.min(1,((target.x-a.x)*dx+(target.y-a.y)*dy)/(dx*dx+dy*dy||1)));
                const d=(target.x-a.x-t*dx)**2+(target.y-a.y-t*dy)**2;
                if(d<=best){
                    best=d;
                    result={distance:d,xy:[start[0]+t*(coord[0]-start[0]),start[1]+t*(coord[1]-start[1])]};
                }
                last={coord,screen};
            }
        }
        return result;
    }

    function show(host,records,districts,focus){
        host.querySelector('.electric-detail')?.remove();
        if(!records.length)return false;
        const box=document.createElement('section');
        box.className='electric-detail';
        for(const name of ['click','dblclick','wheel','pointerdown','mousedown','touchstart']) {
            box.addEventListener(name,e=>e.stopPropagation());
        }
        box.setAttribute('aria-label','Power asset details');
        box.setAttribute('aria-live','polite');
        const top=document.createElement('div');
        const heading=document.createElement('strong');
        const close=document.createElement('button');
        close.type='button';
        close.textContent='×';
        close.setAttribute('aria-label','Close power details');
        close.onclick=()=>box.remove();
        top.append(heading,close);
        const list=document.createElement('dl');
        const row=(label,value)=>{
            const dt=document.createElement('dt'),dd=document.createElement('dd');
            dt.textContent=label;
            dd.textContent=value;
            list.append(dt,dd);
        };
        const render=record=>{
            heading.textContent=record.title;
            list.replaceChildren();
            const [x,y]=record.position;
            const area=record.district||containing(districts||[],x,y)?.properties.name;
            const local=typeof arcGrid==='function'&&arcGrid(x,y);
            row('Voltage',record.voltage);
            if(record.category)row('Class',record.category);
            row('Status',record.status);
            row('Location',[area,'WGS84 · Lat '+y.toFixed(7)+' · Lon '+x.toFixed(7),
                local?'Arc 1960 / UTM 36N · E '+local[0].toFixed(2)+' · N '+local[1].toFixed(2)+' m':null].filter(Boolean).join('\n'));
            row('Source',record.source);
        };
        box.append(top);
        if(records.length>1){
            const switcher=document.createElement('select');
            switcher.setAttribute('aria-label','Nearby power features');
            records.forEach((r,i)=>switcher.add(new Option((i+1)+' · '+r.title+' · '+r.voltage+' · '+r.status,i)));
            switcher.onchange=()=>{
                const selected=records[switcher.selectedIndex];
                render(selected);
                focus?.(selected.position,box);
            };
            box.append(switcher);
        }
        box.append(list);
        render(records[0]);
        host.append(box);
        focus?.(records[0].position,box);
        return true;
    }
    function pick(map,event,focus) {
        const host=map.getContainer(), at=event.point;
        if (!at || !Number.isFinite(at.x) || !Number.isFinite(at.y))return false;
        const layers=['atlas-sites',...lineIds].filter(id=>map.getLayer(id)&&map.getLayoutProperty(id,'visibility')!=='none');
        const r=event.originalEvent?.pointerType==='touch'?16:10;
        const features=layers.length?map.queryRenderedFeatures([[at.x-r,at.y-r],[at.x+r,at.y+r]],{layers}):[];
        const hits=new Map();
        for(const f of features){
            const {type,coordinates}=f.geometry;
            const id=f.layer.id,p=f.properties;
            const point=type==='Point';
            const paths=point?[[coordinates]]:type==='MultiLineString'?coordinates:[coordinates];
            const original=map.powerRecords?.[id]?.[p.indexRef];
            const snap=nearest(original?[original]:paths,coord=>map.project(coord),at,r);
            if(!snap)continue;
            const key=id+':'+(p.indexRef??p.id??JSON.stringify(p));
            const score=snap.distance-(point?r*r+1:0);
            if((hits.get(key)?.score??Infinity)<=score)continue;
            hits.set(key,{score,item:describe(id,p,snap.xy,map.distributionSource)});
        }
        const found=Array.from(hits.values()).sort((a,b)=>a.score-b.score);
        return show(host,found.map(f=>f.item),map.powerUnits,focus);
    }
    return {pick,show,describe,nearest};
})();

async function setupAtlas(map,inspect,preparePowerView) {
    function focusPower(center,box){
        preparePowerView?.();
        const host=map.getContainer();
        // Keep the selected feature in the exposed part of the map.
        const left=box.offsetLeft+box.offsetWidth;
        const offset=host.clientWidth-left>=240 ? [left/2,0] : [0,(box.offsetTop-host.clientHeight)/2];
        map.easeTo({
            center, offset, zoom:Math.max(map.getZoom(),13.5),
            padding:{left:0,right:0,top:0,bottom:0},
            duration:window.matchMedia('(prefers-reduced-motion: reduce)').matches?0:580
        },{powerFocus:true});
    }
    map.inspectPower = event=>powerDetails.pick(map,event,focusPower);
    map.on('movestart',event=>{
        if(!event.powerFocus)map.getContainer().querySelector('.electric-detail')?.remove();
    });
    document.querySelectorAll('[data-map-layer],#grid-sites,#distribution-2023,#projects-2023,#show-proposals').forEach(input=>{
        input.addEventListener('change',()=>map.getContainer().querySelector('.electric-detail')?.remove());
    });
    readMapFile('/map-data/north/districts.json').then(data=>map.powerUnits=data.features).catch(()=>{});
    powerKey.bind(map);
    setupGlobe(map);
    const output=document.querySelector('#area-grid');
    if(output){
        Promise.all([readMapFile('/map-data/north/coverage.json'),readMapFile('/map-data/north/districts.json')])
        .then(([counts,areas])=>{
            function describeArea(){
                const {lng,lat}=map.getCenter();
                const area=containing(areas.features,lng,lat)?.properties.name;
                if(!area){output.textContent='';return;}
                const row=counts[area];
                if(!row){output.textContent=area+' · Coverage unavailable';return;}
                const scope=['[data-map-layer="grid-reference"]','#distribution-2023','#projects-2023'].map(selector=>document.querySelector(selector)?.checked);
                if(!scope.some(Boolean)){output.textContent='';return;}
                const parts=['Operational','Under Construction','Proposed','OSM'].filter(k=>{
                    if(k==='OSM')return scope[0]&&row[k];
                    if(k==='Operational')return scope[1];
                    return scope[2]&&row[k];
                }).map(k=>{
                    const values=Object.entries(row[k]??{}).map(([volts,n])=>n+' × '+(Number(volts)?Number(volts)/1000+' kV':'unknown voltage'));
                    return k+' '+(values.join(', ')||'0 recorded');
                });
                output.textContent=[area+' · district totals for enabled reference layers',...parts].join(' · ');
            }
            const inputs=document.querySelectorAll('[data-map-layer="grid-reference"],#distribution-2023,#projects-2023');
            inputs.forEach(input=>input.addEventListener('change',describeArea));
            map.on('remove',()=>inputs.forEach(input=>input.removeEventListener('change',describeArea)));
            map.on('moveend',describeArea);
            describeArea();
        }).catch(()=>{output.textContent='Refresh the offline pack for district counts.';});
    }
    const info=document.querySelector('#atlas-info');
    const grid=document.querySelector('[data-map-layer="grid-reference"]');
    const names=document.querySelector('#settlements');
    const save=document.querySelector('#prepare-atlas');
    const master=document.querySelector('#layer-master');
    const power=document.querySelector('#all-lines');
    const controls=()=>Array.from(document.querySelectorAll('[data-map-layer], [data-agency-map], #distribution-2023, #projects-2023, #show-proposals, #settlements, #grid-sites, #route-toggle'));
    const powerControls=()=>controls().filter(c=>['distribution','proposed','grid-reference'].includes(c.dataset.mapLayer)||['distribution-2023','projects-2023','show-proposals'].includes(c.id));
    const enabled=items=>items.filter(c=>!c.disabled);
    const full=items=>enabled(items).every(c=>c.checked);
    const updateButtons=()=>{
        if(master)master.textContent=full(controls())?'Hide all layers':'Show all layers';
        if(power)power.textContent=full(powerControls())?'Hide all power lines':'Show all power lines';
    };
    function toggle(items) {
        const next=!full(items);
        for(const c of enabled(items)){
            if(c.checked===next)continue;
            c.checked=next;
            c.dispatchEvent(new Event('change'));
        }
        updateButtons();
    }
    if(master)master.onclick=()=>toggle(controls());
    if(power)power.onclick=()=>toggle(powerControls());
    controls().forEach(c=>c.addEventListener('change',updateButtons));
    updateButtons();
    map.once('idle',updateButtons);
    window.addEventListener('field-layer-status',updateButtons);
    if(save) setupOfflineDownload(save,info);
    try {
        const {places,roads,lines,assets}=await readMapFile(atlasUrl);
        map.powerRecords={'atlas-lines':lines.map(row=>row[3]),'atlas-sites':assets.map(row=>[[row[0],row[1]]])};
        map.earnPlaces=places;
        const add=(id,features,paint,type='line',minzoom=0)=>{
            map.addSource(id,{type:'geojson',data:{type:'FeatureCollection',features},maxzoom:15});
            map.addLayer({id,type,source:id,paint,minzoom},map.getLayer('area-fill')?'area-fill':undefined);
        };
        const feature=(coordinates,properties={},type='LineString')=>({type:'Feature',properties,geometry:{coordinates,type}});
        add('atlas-roads',roads.map(([kind,path])=>feature(path,{kind})),{
            'line-width':['interpolate',['linear'],['zoom'],7,0.55,15,4],
            'line-color':powerKey.colour('atlas-roads'),'line-opacity':0.58
        });
        const roadVisibility=()=>map.setLayoutProperty('atlas-roads','visibility',!save||!navigator.onLine?'visible':'none');
        roadVisibility();
        window.addEventListener('online',roadVisibility);
        window.addEventListener('offline',roadVisibility);
        add('atlas-lines',lines.map(([v,kind,name,path],indexRef)=>feature(path,{v,kind,name,indexRef})),{
            'line-color':powerKey.voltagePaint(),
            'line-width':['interpolate',['linear'],['zoom'],6,1,12,2.8,17,5],
            'line-opacity':0.97
        });
        add('atlas-sites',assets.map(([x,y,kind,name,v],indexRef)=>feature([x,y],{kind,name,v,indexRef},'Point')),{
            'circle-color':powerKey.sitePaint(),
            'circle-radius':['match',['get','kind'],['plant','substation'],6,'transformer',4,2],
            'circle-stroke-color':'#132c36','circle-stroke-width':1
        },'circle',6);
        const detail=()=>{
            const z=map.getZoom();
            map.setFilter('atlas-sites',z>=15?null:['in',['get','kind'],['literal',z>=12?['plant','substation','transformer']:['plant','substation']]]);

        };
        map.on('zoomend',detail);
        detail();
        const sites=document.querySelector('#grid-sites')||grid;
        const visibility=()=>{
            map.setLayoutProperty('atlas-lines','visibility',grid.checked?'visible':'none');
            map.setLayoutProperty('atlas-sites','visibility',sites.checked?'visible':'none');
            detail();
        };
        grid.addEventListener('change',visibility);
        if(sites!==grid)sites.addEventListener('change',visibility);
        visibility();
        const popup=new maplibregl.Popup({closeButton:false,closeOnClick:false,offset:10});
        const describe=e=>{
            if(map.getContainer().querySelector('.electric-detail')){popup.remove();return;}
            const p=e.features[0].properties;
            popup.setLngLat(e.lngLat).setText([p.name,p.kind.replace('_',' '),p.v?p.v/1000+' kV':p.kv&&p.kv!=='None'?p.kv+' kV':'Voltage unavailable'].filter(Boolean).join(' · ')).addTo(map);
        };
        for(const id of ['atlas-lines','atlas-sites']){
            map.on('mousemove',id,describe);
            map.on('mouseleave',id,()=>popup.remove());

        }
        let markers=[];
        function labels(){
            markers.forEach(m=>m.remove());
            markers=[];
            if(!names.checked)return;
            const z=map.getZoom(), bounds=map.getBounds(), used=[];
            for(const [x,y,type,name] of places){
                if(!bounds.contains([x,y]))continue;
                if(z<({city:5,town:7,suburb:10,village:10,hamlet:12}[type]??13))continue;
                const point=map.project([x,y]);
                const width=Math.min(name.length*3.8+8,95);
                if(used.some(([a,b,w])=>Math.abs(a-point.x)<w+width&&Math.abs(b-point.y)<24))continue;
                used.push([point.x,point.y,width]);
                const label=document.createElement('button');
                label.type='button';
                label.textContent='• '+name;
                label.style.cssText='font:bold 13px system-ui;color:#fff;background:#092631ba;padding:2px 6px;border:0;border-radius:5px;white-space:nowrap;cursor:pointer';
                label.onclick=e=>{
                    e.stopPropagation();
                    const bounds=map.getContainer().getBoundingClientRect();
                    const point=e.detail?{x:e.clientX-bounds.left,y:e.clientY-bounds.top}:map.project([x,y]);
                    if(!map.inspectPower({point,originalEvent:e}))inspect(x,y);
                };
                markers.push(new maplibregl.Marker({element:label}).setLngLat([x,y]).addTo(map));
                if(markers.length===100)break;
            }
        }
        names.onchange=labels;
        map.on('moveend',labels);
        labels();
        const distribution=await readMapFile(distributionUrl);
        const historic=document.querySelector('#distribution-2023');
        const projects=document.querySelector('#projects-2023');
        const radius=document.querySelector('#planning-radius');
        const all=document.querySelector('#all-lines');
        map.distributionSource=distribution;
        const paths=distribution.lines.map(row=>row[3]);
        map.powerRecords['esgwg-lines']=paths;
        map.powerRecords['esgwg-plans']=paths;
        const rows=distribution.lines.map(([v,kind,kv,path],indexRef)=>feature(path,{v,kind,kv,indexRef}));
        const operational=rows.filter(f=>f.properties.kind==='Operational');
        map.earnNetwork=operational.map(f=>({path:f.geometry.coordinates,volts:f.properties.v}));
        map.earnCoverage=distribution.coverage;
        add('esgwg-lines',operational,{
            'line-color':powerKey.voltagePaint(),
            'line-width':['interpolate',['linear'],['zoom'],6,0.85,11,2,16,4]
        });
        add('esgwg-plans',rows.filter(f=>f.properties.kind!=='Operational'),{
            'line-color':powerKey.planPaint(),
            'line-width':2.5,'line-dasharray':[3,2]
        });
        function updatePlanning(){
            if(!radius)return;
            const metres=Number(radius.value)*1000;
            map.setLayoutProperty('esgwg-buffer','visibility',metres&&historic.checked?'visible':'none');
            if(!metres)return;
            const diameter=metres*2*512/(40075016.686*Math.cos(map.getCenter().lat*Math.PI/180));
            map.setPaintProperty('esgwg-buffer','line-width',['interpolate',['exponential',2],['zoom'],0,diameter,18,diameter*2**18]);
        }
        if(radius){
            map.addLayer({id:'esgwg-buffer',type:'line',source:'esgwg-lines',maxzoom:12,
                layout:{'line-cap':'round','line-join':'round',visibility:'none'},
                paint:{'line-color':'#52e4ab','line-opacity':0.2}},'esgwg-lines');
            radius.onchange=updatePlanning;
            map.on('moveend',updatePlanning);
        }
        for(const [id,control] of [['esgwg-lines',historic],['esgwg-plans',projects]]){
            control.onchange=()=>{
                map.setLayoutProperty(id,'visibility',control.checked?'visible':'none');
                updatePlanning();
            };
            control.onchange();
            map.on('mousemove',id,describe);
            map.on('mouseleave',id,()=>popup.remove());

        }
    } catch(error) {
        info.textContent='Some reference layers failed to load. Reconnect and refresh.';
        console.error(error);
    }
}

function containing(features, x, y) {
    return features.find(feature => {
        const [west, south, east, north] = feature.bbox;
        if (x < west || x > east || y < south || y > north) return false;
        const { type, coordinates } = feature.geometry;
        const polygons = type === 'Polygon' ? [coordinates] : coordinates;
        return polygons.some(polygon => {
            let inside = false;
            for (const ring of polygon) {
                let [previousX, previousY] = ring[ring.length - 1];
                for (const [nextX, nextY] of ring) {
                    if ((nextY > y) !== (previousY > y) &&
                        x < nextX + (previousX - nextX) * (y - nextY) / (previousY - nextY)) inside = !inside;
                    [previousX, previousY] = [nextX, nextY];
                }
            }
            return inside;
        });
    });
}


async function setupOfflineDownload(button,info) {
    const link=document.querySelector('#offline-link');
    if (!window.caches || !navigator.serviceWorker) {
        info.textContent='Offline storage needs HTTPS or localhost.';
        button.disabled=true;
        return;
    }
    const cache=await caches.open(offlineCache);
    link.hidden=!(await cache.match('/offline-map'));
    button.onclick=async()=>{
        button.disabled=true;
        info.textContent='Saving map files…';
        try {
            await navigator.serviceWorker.ready;
            const districts=await readMapFile('/map-data/north/districts.json');
            const manifest='/vendor/cesium/manifest.json';
            const files=['/grid.js','/map-data/north/electricity-register.csv','/map-data/north/coverage.json','/atlas.js','/globe.js','/map-data/north/elevation.bin','/maplibre/maplibre-gl.js','/maplibre/maplibre-gl.css',atlasUrl,distributionUrl,
                '/map-data/north/districts.json','/map-data/north/region.json',
                ...districts.features.map(f=>'/map-data/north/'+f.properties.file+'.json')];
            const shell=await fetch('/offline-map',{redirect:'error'});
            if(!shell.ok || !(await shell.clone().text()).includes('id="offline-atlas"'))throw Error();
            for(let i=0;i<files.length;i+=4){
                await cache.addAll(files.slice(i,i+4));
                info.textContent='Saving '+Math.min(i+4,files.length)+' / '+files.length;
            }
            await cache.put('/offline-map',shell);
            await caches.delete('earn-north-20261216-v1');
            await caches.delete('earn-north-20261216-v2');
            await caches.delete('earn-north-20261217-v3');
            await caches.delete('earn-north-20261217-v4');
            await caches.delete('earn-north-20261217-v5');
            link.hidden=false;
            info.textContent='Saved. Bookmark the offline map on this device. Saving optional 3D files…';
            try {
                const globeFiles=[manifest,...await readMapFile(manifest)];
                const saved = new Set((await cache.keys()).map(request=>request.url));
                const needed=globeFiles.filter(file=>!saved.has(new URL(file,location.origin).href));
                for(let i=0;i<needed.length;i+=8) await cache.addAll(needed.slice(i,i+8));
                info.textContent='Saved. Bookmark the offline map on this device. Offline 3D is ready.';
            } catch {
                info.textContent='Saved. The offline map is ready. Reconnect and save again to add 3D files.';
            }
        }catch{
            info.textContent='Save failed. Check sign-in, storage and connection.';
        }finally{button.disabled=false;}
    };
}

async function openSavedAtlas(){
    const status=document.querySelector('#atlas-info');
    const data=await readMapFile('/map-data/north/districts.json');
    const map=new maplibregl.Map({container:'offline-atlas',center:[32.8,2.9],zoom:7,style:{
        version:8,sources:{units:{type:'geojson',data}},layers:[
            {id:'base',type:'background',paint:{'background-color':'#0d2834'}},
            {id:'land',type:'fill',source:'units',paint:{'fill-color':'#16434a'}},
            {id:'units',type:'line',source:'units',paint:{'line-color':powerKey.colour('units'),'line-width':1.6}}
        ]}});
    map.addControl(new maplibregl.NavigationControl(),'bottom-right');
    map.fitBounds([[30.68,1.3],[35.09,4.3]],{padding:32,duration:0});
    const cursor=document.createElement('span');
    document.querySelector('footer').prepend(cursor);
    map.on('mousemove',({lngLat:p})=>cursor.textContent='WGS84 '+p.lat.toFixed(7)+', '+p.lng.toFixed(7)+' · Arc 1960 / 36N '+gridLabel(p.lng,p.lat));
    const pin=new maplibregl.Marker({color:'#22edac'});
    pin.getElement().dataset.mapSymbol='gps';
    let revision=0;
    async function inspect(x,y,fix=null){
        const id=++revision;
        pin.setLngLat([x,y]).addTo(map);
        const unit=containing(data.features,x,y);
        const point='WGS84 · Lat '+y.toFixed(7)+' · Lon '+x.toFixed(7)+
            (arcGrid(x,y)?' · Arc 1960 / UTM 36N '+gridLabel(x,y):' · Outside local grid coverage')+
            (fix?' · ±'+Math.ceil(fix.accuracy)+' m':'')+
            (Number.isFinite(fix?.altitude)?' · Altitude '+fix.altitude.toFixed(1)+' m':'');
        status.textContent=point;
        if(!unit)return;
        const r=await readMapFile('/map-data/north/'+unit.properties.file+'.json');
        if(id!==revision)return;
        const coverage=map.earnCoverage?.[unit.properties.name]===0?'No operational line recorded in this area in 2023':nearestReference(map,x,y);
        status.textContent=[point,coverage,unit.properties.name,...['county','subcounty','parish'].map(k=>containing(r[k],x,y)?.properties.name)].filter(Boolean).join(' › ');
    }
    map.on('click',e=>{if(!map.inspectPower?.(e))inspect(e.lngLat.lng,e.lngLat.lat);});
    map.on('load',async()=>{
        const select=document.querySelector('#unit');
        for(const f of [...data.features].sort((a,b)=>a.properties.name.localeCompare(b.properties.name))){
            select.add(new Option(f.properties.name,f.properties.file));
        }
        select.onchange=()=>{
            const f=data.features.find(f=>f.properties.file===select.value);
            map.fitBounds(f?.bbox??[30.68,1.3,35.09,4.3],{padding:32});
        };
        await setupAtlas(map,inspect);
        const borders=document.querySelector('[data-map-layer="boundaries"]');
        if(borders)borders.onchange=()=>map.setLayoutProperty('units','visibility',borders.checked?'visible':'none');
        const search=document.querySelector('#place');
        const options=document.querySelector('#places');
        search.oninput=()=>{
            options.replaceChildren(new Option('Select a location','',true,true));
            const query=search.value.toLowerCase().trim();
            if(query.length<2)return;
            for(const [x,y,,name] of map.earnPlaces??[]){
                if(name.toLowerCase().includes(query)) options.append(new Option(name+' · '+y+', '+x,x+','+y));
                if(options.length===26)break;
            }
        };
        search.oninput();
        options.onchange=()=>{
            if(!options.value)return;
            const [x,y]=options.value.split(',').map(Number);
            map.flyTo({center:[x,y],zoom:13});
            inspect(x,y);
        };
    });
    const gps = document.querySelector('#gps');
    gps.onclick = () => {
        if (!window.isSecureContext || !navigator.geolocation) {
            status.textContent = 'Location needs HTTPS and device location services.';
            return;
        }
        gps.disabled = true;
        ++revision;
        status.textContent = 'Finding your location…';
        navigator.geolocation.getCurrentPosition(({coords}) => {
            gps.disabled = false;
            map.flyTo({center:[coords.longitude,coords.latitude],zoom:15});
            inspect(coords.longitude,coords.latitude,coords).catch(() => {
                status.textContent += ' · District details unavailable offline';
            });
        }, error => {
            gps.disabled = false;
            status.textContent = error.code === 1 ? 'Allow location for this site in your browser.' : 'Position unavailable. Enable location and retry outside.';
        }, {enableHighAccuracy:true,timeout:15000,maximumAge:0});
    };
}
if(document.querySelector('#offline-atlas'))openSavedAtlas().catch(()=>document.querySelector('#atlas-info').textContent='Map unavailable. Save the pack from the workspace again.');

// Local WGS84 east/north scales for short distances without a server.
function closestReference(network,x,y){
    const angle=y*Math.PI/180, e2=0.0066943799901413165;
    const d=1-e2*Math.sin(angle)**2, k=6378137*Math.PI/180;
    const east=k*Math.cos(angle)/Math.sqrt(d), north=k*(1-e2)/Math.pow(d,1.5);
    let closest=Infinity,voltage;
    for(const {path,volts} of network){
        for(let i=1;i<path.length;i++){
            const a=(path[i-1][0]-x)*east,b=(path[i-1][1]-y)*north;
            const dx=(path[i][0]-path[i-1][0])*east,dy=(path[i][1]-path[i-1][1])*north;
            const t=Math.max(0,Math.min(1,-(a*dx+b*dy)/(dx*dx+dy*dy||1)));
            const squared=(a+t*dx)**2+(b+t*dy)**2;
            if(squared<closest){closest=squared;voltage=volts;}
        }
    }
    return Number.isFinite(closest)?{metres:Math.sqrt(closest),volts:voltage}:null;
}
function nearestReference(map,x,y){
    const line=closestReference(map.earnNetwork??[],x,y);
    if(!line)return '';
    const label=line.volts?line.volts/1000+' kV':'voltage unknown';
    return '2023 operational · '+label+' · ≈ '+Math.round(line.metres).toLocaleString()+' m';
}
