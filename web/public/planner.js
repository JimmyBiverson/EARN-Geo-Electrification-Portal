async function locateFilters(map,fields,locations,districts,ready,read,search,inspector){
    const status=document.querySelector('#area-result');
    map.searchPin?.remove();
    const values=Object.fromEntries(fields.map(f=>[f.name,f.value]));
    const query=search.value.trim().toLowerCase();
    await ready;
    const catalogue=(await read('districts')).features;
    const region=catalogue.find(f=>f.properties.name===values.district);
    const area=region?await read(region.properties.file):null;
    const inside=(f,p)=>!!containing([f],p[0],p[1]);
    let bounds=region, label=region?.properties.name;
    for(const level of ['county','subcounty','parish']){
        const name=values[level];
        if(!name||!area)continue;
        const choices=area[level].filter(f=>f.properties.name.toLowerCase()===name.toLowerCase());
        const next=choices.length===1?choices[0]:choices.find(f=>inside(bounds,[(f.bbox[0]+f.bbox[2])/2,(f.bbox[1]+f.bbox[3])/2]));
        if(next){bounds=next;label=name+' · '+level;}
    }
    const village=values.village;
    if(village||query){
        const {places}=await readMapFile(atlasUrl);
        const hits=places.filter(p=>p[3].trim().toLowerCase()===(village||query).toLowerCase()&&(!bounds||inside(bounds,p)));
        if(hits.length===1){
            const [lng,lat]=hits[0];
            map.flyTo({center:[lng,lat],zoom:14,duration:0});
            map.searchPin=new maplibregl.Marker({color:'#ffad22'}).setLngLat([lng,lat]).addTo(map);
            status.textContent=hits[0][3]+' · mapped place';return;
        }
        if(!bounds&&query){
            const match=catalogue.find(f=>f.properties.name.toLowerCase()===query);
            if(match){bounds=match;label=match.properties.name;}
        }
    }
    if(!bounds){
        const matches=locations.filter(row=>fields.every(f=>!f.value||row[f.name]===f.value));
        if(matches.length===1){map.jumpTo({center:matches[0].center,zoom:12});status.textContent='Pilot location · approximate';return;}
        status.textContent='Choose a district or a unique mapped place.';return;
    }
    const [w,s,e,n]=bounds.bbox;
    map.setFilter('selected-district',['==',['get','file'],region?.properties.file??bounds.properties.file]);
    const right=window.innerWidth>=1100&&!inspector.hidden?inspector.offsetWidth+30:36;
    map.fitBounds([[w,s],[e,n]],{padding:{top:72,bottom:58,left:36,right},maxZoom:16,duration:0});
    status.textContent=(village?'No unique mapped village point. Showing ':'Showing ')+label;
}

function setupLinePlanner(map){
    const get=id=>document.getElementById(id);
    const panel=get('line-planner');
    const show=get('show-proposals');
    if(!show)return;
    const list=get('plan-list'),name=get('plan-name'),volts=get('plan-volts'),text=get('plan-vertices'),mode=get('plan-mode'),status=get('plan-status'),draw=get('plan-draw'),save=get('plan-save');
    const url='/workspace/proposals';
    let items=[],points=[],pins=[],drawing=false,active=null,last='',format='geo';
    const geo=features=>({type:'FeatureCollection',features});
    const line=coordinates=>({type:'Feature',properties:{},geometry:{type:'LineString',coordinates}});
    for(const [id,color] of panel ? [['saved-lines',powerKey.colour('saved-lines')],['draft-line',powerKey.colour('draft-line')]] : [['saved-lines',powerKey.colour('saved-lines')]]){
        map.addSource(id,{type:'geojson',data:geo([])});
        map.addLayer({id,type:'line',source:id,paint:{'line-color':color,'line-dasharray':[3,1],'line-width':4}});
    }
    show.onchange=()=>{
        for(const id of ['saved-lines','draft-line']){
            if(map.getLayer(id))map.setLayoutProperty(id,'visibility',show.checked?'visible':'none');
        }
        pins.forEach(pin=>pin.getElement().hidden=!show.checked);
    };
    show.onchange();

    if(!panel){load().catch(()=>{show.disabled=true;show.title='Unable to load proposed routes';});return;}
    function render(focus=false){
        for(const pin of pins)pin.remove();
        pins=[];
        map.fieldLayers.draft=panel.open&&points.length>1?{
            ...line(points),properties:{name:name.value,volts:Number(volts.value)}
        }:null;
        map.getSource('draft-line').setData(geo(map.fieldLayers.draft?[map.fieldLayers.draft]:[]));
        if(panel.open)points.forEach((p,i)=>{
            const el=document.createElement('button');
            el.dataset.mapSymbol='vertex';el.className='plan-pin';el.type='button';el.textContent=i+1;
            const pin=new maplibregl.Marker({element:el,draggable:true}).setLngLat(p).addTo(map);
            pin.on('dragend',()=>{const pos=pin.getLngLat();points[i]=[pos.lng,pos.lat];render();});
            pin.getElement().hidden=!show.checked;
            pins.push(pin);
        });
        if(focus&&points.length)map.fitBounds(points.reduce((b,p)=>b.extend(p),new maplibregl.LngLatBounds()),{padding:72,maxZoom:16});
        last=points.map(([x,y])=>format==='geo'?y.toFixed(7)+', '+x.toFixed(7):arcGrid(x,y)?.map(v=>v.toFixed(2)).join(', ')).join('\n');
        text.value=last;
        status.textContent=points.length+' vertices · '+(active?'Revision '+active.revision:'New proposal');
    }
    function parse(){
        if(text.value===last)return true;
        const coords=[];
        for(const row of text.value.trim().split(/\n/)){
            if(!row.trim())continue;
            const parts=row.trim().split(/[\s,]+/);
            const [a,b]=parts.map(Number);
            const pt=format==='geo'?[b,a]:fromArc(a,b);
            if(parts.length!==2||!pt||!arcGrid(...pt)){status.textContent='Invalid coordinate pair on row '+(coords.length+1);return false;}
            coords.push(pt);
        }
        points=coords;return true;
    }
    function setDraw(on){
        drawing=on;
        draw.textContent=on?'Finish drawing':'Draw on map';
        map.getCanvas().style.cursor=on?'crosshair':'';
    }
    map.addProposedVertex=p=>{
        if(!panel.open||!drawing)return false;
        if(!arcGrid(p.lng,p.lat)){status.textContent='Outside the northern grid';return true;}
        if(parse()){points.push([p.lng,p.lat]);render();}
        return true;
    };
    const gps=get('plan-fix');
    if(gps)gps.onclick=()=>{
        if(!window.isSecureContext || !navigator.geolocation){
            status.textContent='GPS needs HTTPS or a loopback connection. Use manual pairs or draw on the map.';
            return;
        }
        const revision=text.value;
        const target=active;
        gps.disabled=true;
        status.textContent='Finding your location…';
        navigator.geolocation.getCurrentPosition(({coords})=>{
            gps.disabled=false;
            if(text.value!==revision || target!==active || !panel.open){
                status.textContent='Draft changed. Take a fresh GPS reading.';
                return;
            }
            const pair=[coords.longitude,coords.latitude];
            if(!arcGrid(...pair)){status.textContent='Outside the local grid.';return;}
            if(!parse())return;
            show.checked=true;
            show.dispatchEvent(new Event('change'));
            points.push(pair);
            render(true);
            status.textContent+=' · GPS ±'+coords.accuracy.toFixed(1)+' m';
        },()=>{gps.disabled=false;status.textContent='Location unavailable. Check permission or enter coordinates.';},
        {enableHighAccuracy:true,maximumAge:0,timeout:15000});
    };
    draw.onclick=()=>{if(parse()){setDraw(!drawing);render();}};
    get('plan-undo').onclick=()=>{if(parse()){points.pop();render();}};
    get('plan-apply').onclick=()=>{if(parse())render(true);};
    mode.onchange=()=>{if(!parse()){mode.value=format;return;} format=mode.value;render();};
    name.addEventListener('change',()=>render());
    volts.addEventListener('change',()=>render());
    panel.ontoggle=()=>{if(!panel.open)setDraw(false);if(parse())render();};
    get('close-inspector').addEventListener('click',()=>{panel.open=false;setDraw(false);});
    list.onchange=()=>{
        active=items.find(item=>item.id===list.value)??null;
        points=active?.vertices.map(p=>p.slice())??[];
        name.value=active?.name??'';volts.value=active?.volts??33000;
        setDraw(false);render(true);
    };
    async function load(){
        const response=await fetch(url,{headers:{Accept:'application/json'},cache:'no-store'});
        if(!response.ok)throw Error('Could not load proposals');
        items=await response.json();
        list?.replaceChildren(new Option('New proposed line',''),...items.map(item=>new Option(item.name+' · '+item.volts+' V · r'+item.revision,item.id)));
        map.fieldLayers.routes=items.map(item=>({
            ...line(item.vertices),
            properties:{name:item.name,volts:item.volts,id:item.id,revision:item.revision}
        }));
        if(!items.length)show.title='No saved routes match this view';
        map.getSource('saved-lines').setData(geo(map.fieldLayers.routes));
    }
    let pendingId;
    save.onclick=async()=>{
        if(!parse())return;
        if(!name.value.trim()||points.length<2){status.textContent='Enter a name and at least two points.';return;}
        save.disabled=true;
        try{
            pendingId??=crypto.randomUUID();
            const id=active?.id??pendingId;
            const res=await fetch(url+'/'+id,{method:'PUT',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},
                body:JSON.stringify({revision:active?.revision??0,name:name.value,volts:Number(volts.value),vertices:points})});
            const result=await res.json();
            if(!res.ok)throw Error(result.message||'Could not save proposal');
            pendingId=null;setDraw(false);
            await load();list.value=result.id;list.onchange();
            status.textContent='Saved · revision '+result.revision;
        }catch(error){status.textContent=error.message+' · Check connection before retrying.';}
        finally{save.disabled=false;}
    };
    load().catch(error=>status.textContent=error.message);
}
