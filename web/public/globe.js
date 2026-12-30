// Local Cesium renderer. No ion token, telemetry or third-party tiles needed for relief.
const cesiumRoot='/vendor/cesium/';
window.CESIUM_BASE_URL=cesiumRoot;
let cesiumBundle;
function loadCesium(){
    if(window.Cesium)return Promise.resolve(window.Cesium);
    return cesiumBundle??=new Promise((resolve,reject)=>{
        const css=document.createElement('link');
        css.rel='stylesheet';
        css.href=cesiumRoot+'Widgets/widgets.css';
        const script=document.createElement('script');
        script.src=cesiumRoot+'Cesium.js';
        script.onload=()=>resolve(window.Cesium);
        script.onerror=()=>{cesiumBundle=null;reject(Error('Cesium unavailable'));};
        document.head.append(css,script);
    });
}
async function terrainGrid(){
    const url='/map-data/north/elevation.bin';
    const response=await (window.caches&&caches.match(url))||await fetch(url);
    const heights=new Int16Array(await response.arrayBuffer());
    if(heights.length!==2048*1536)throw Error('Incomplete terrain grid');
    const project=(lng,lat)=>[(lng/360+.5)*131072-299*256-.5,
        (.5-Math.asinh(Math.tan(lat*Math.PI/180))/(2*Math.PI))*131072-249*256-.5];
    function sample(lng,lat){
        const [x,y]=project(lng,lat);
        if(!(x>=0&&x<2047&&y>=0&&y<1535))return 0;
        const i=Math.floor(y)*2048+Math.floor(x),u=x%1,v=y%1;
        return ((1-u)*heights[i]+u*heights[i+1])*(1-v)+((1-u)*heights[i+2048]+u*heights[i+2049])*v;
    }
    return {sample,project,heights};
}
function reliefImage(grid,atlas,distribution,units,mapData,used=new Set()){
    const canvas=document.createElement('canvas');
    canvas.width=2048;canvas.height=1536;
    const ctx=canvas.getContext('2d');
    const pixels=ctx.createImageData(2048,1536);
    const lat=y=>Math.atan(Math.sinh(Math.PI*(1-2*y/512)))*180/Math.PI;
    const north=lat(249),span=north-lat(255);
    const h=new Int16Array(grid.heights.length);
    for(let row=0;row<1536;row++){
        const y=Math.round(grid.project(32,north-(row+.5)*span/1536)[1]);
        h.set(grid.heights.subarray(y*2048,(y+1)*2048),row*2048);
    }
    for(let i=0;i<h.length;i++){
        const slope=((h[i+1]-h[i-1])+(h[i+2048]-h[i-2048]))||0;
        const light=Math.max(.44,Math.min(1.45,1+slope*.004));
        const t=Math.min(1,Math.max(0,(h[i]-600)/1450));
        const p=i*4;
        pixels.data[p]=(31+164*t)*light;
        pixels.data[p+1]=(91+74*t)*light;
        pixels.data[p+2]=(80+41*t)*light;
        pixels.data[p+3]=255;
    }
    ctx.putImageData(pixels,0,0);
    function path(points,id,width){
        if(!points?.length)return;
        used.add(id);
        const color=powerKey.colour(id);
        ctx.setLineDash(['building','proposed2023','area-outline','proposed','saved-lines'].includes(id)?[6,4]:[]);
        ctx.beginPath();
        for(const [x,y] of points)ctx.lineTo((x/360+.5)*131072-299*256,(north-y)*1536/span);
        ctx.strokeStyle=color;
        ctx.lineWidth=width;
        ctx.stroke();
    }
    for(const [,coords] of atlas.roads)path(coords,'terrain-road',.8);
    const enabled=selector=>{
        const control=document.querySelector(selector);
        return control?.checked && !control.disabled;
    };
    if(enabled('[data-map-layer=boundaries]'))for(const f of units.features){
        const g=f.geometry;
        for(const poly of g.type==='Polygon'?[g.coordinates]:g.coordinates){
            for(const ring of poly)path(ring,'boundaries',1.3);
        }
    }
    if(enabled('#distribution-2023')||enabled('#projects-2023')){
        for(const [v,status,,coords] of distribution.lines){
            const active=status==='Operational';
            if(enabled(active?'#distribution-2023':'#projects-2023'))path(coords,active?powerKey.voltage(v):powerKey.project(status),1.8);
        }
    }
    if(enabled('[data-map-layer=grid-reference]'))for(const [v,,,coords] of atlas.lines)path(coords,powerKey.voltage(v),2.1);
    if(enabled('[data-map-layer=areas]'))for(const f of mapData?.areas?.features||[]){
        const g=f.geometry;
        for(const ring of (g.type==='MultiPolygon'?g.coordinates.flat():g.type==='Polygon'?g.coordinates:[]))path(ring,'area-outline',2);
    }
    for(const f of mapData?.network?.features||[]){
        const group=f.properties.kind==='Distribution'?'distribution':'proposed';
        if(enabled('[data-map-layer='+group+']')) {
            const g=f.geometry;
            if(g?.type==='LineString')path(g.coordinates,group,2);
            if(g?.type==='MultiLineString')for(const line of g.coordinates)path(line,group,2);
        }
    }
    if(enabled('#show-proposals'))for(const f of mapData?.routes||[])path(f.geometry.coordinates,'saved-lines',3);
    for(const control of document.querySelectorAll('[data-agency-map]:checked')) {
        for(const f of mapData?.[control.dataset.agencyMap]?.features||[]){
            const g=f.geometry;
            if(g.type==='Point'){
                const [x,y]=g.coordinates;
                const id='agency-'+control.dataset.agencyMap;
                used.add(id);
                ctx.fillStyle=powerKey.colour(id);
                ctx.beginPath();
                ctx.arc((x/360+.5)*131072-299*256,(north-y)*1536/span,5,0,2*Math.PI);
                ctx.fill();
            }
            if(g.type==='Polygon'||g.type==='MultiPolygon'){
                for(const ring of g.type==='Polygon'?g.coordinates:g.coordinates.flat())path(ring,'agency-'+control.dataset.agencyMap,2);
            }
        }
    }
    if(enabled('#grid-sites')){
        ctx.setLineDash([]);
        ctx.strokeStyle='#132c36';
        ctx.lineWidth=1;
        for(const [x,y,kind] of atlas.assets){
            const symbol=powerKey.site(kind);
            used.add(symbol);
            ctx.fillStyle=powerKey.colour(symbol);
            ctx.beginPath();
            ctx.arc((x/360+.5)*131072-299*256,(north-y)*1536/span,['plant','substation'].includes(kind)?4:kind==='transformer'?3:2,0,2*Math.PI);
            ctx.fill();
            ctx.stroke();
        }
    }
    return canvas.toDataURL();
}
function localTerrain(C,grid){
    const tilingScheme=new C.GeographicTilingScheme();
    return new C.CustomHeightmapTerrainProvider({
        width:33,height:33,tilingScheme,
        callback(x,y,level){
            const r=tilingScheme.tileXYToRectangle(x,y,level);
            const out=new Float32Array(33*33);
            for(let j=0;j<=32;j++){
                for(let i=0;i<=32;i++){
                    out[j*33+i]=grid.sample(C.Math.toDegrees(r.west+r.width*i/32),C.Math.toDegrees(r.north-r.height*j/32));
                }
            }
            return out;
        }
    });
}
function setupGlobe(map){
    const button=document.querySelector('#globe-view');
    if(!button)return;
    button.onclick=async()=>{
        const box=document.createElement('dialog');
        box.style.cssText='width:95vw;height:90vh;border:0;padding:0;border-radius:12px;background:#092a33;color:white';
        box.innerHTML='<div style="display:flex;align-items:center;flex-wrap:wrap;gap:12px;padding:10px 14px;font:14px system-ui"><strong>Northern Uganda · 3D</strong><button type="button">Close</button><button type="button" disabled>Return to point</button><label><input type="checkbox" disabled> Satellite online</label><span role="status">Loading local terrain…</span></div><div style="flex:1;position:relative;min-height:0"></div><div style="padding:6px 12px;font:12px system-ui">AWS Terrain Tiles · Mapzen / SRTM · © OpenStreetMap contributors · Uganda ESGWG 2023 · Approximate terrain, for orientation only</div>';
        document.body.append(box);
        box.showModal();
        box.style.display='flex';
        box.style.flexDirection='column';
        box.firstElementChild.style.maxHeight='36vh';
        box.firstElementChild.style.overflowY='auto';
        const host=box.children[1],status=box.querySelector('[role=status]');
        const [close,reset]=box.querySelectorAll('button');
        const satellite=box.querySelector('input');
        let viewer,imagery;
        close.onclick=()=>box.close();
        const offline=()=>{satellite.checked=false;satellite.disabled=true;if(imagery)imagery.show=false;};
        const online=()=>{satellite.disabled=false;};
        box.onclose=()=>{
            window.removeEventListener('offline',offline);
            window.removeEventListener('online',online);
            if(viewer&&!viewer.isDestroyed())viewer.destroy();
            box.remove();
        };
        try{
            const [C,grid,atlas,distribution,units]=await Promise.all([loadCesium(),terrainGrid(),readMapFile(atlasUrl),readMapFile(distributionUrl),readMapFile('/map-data/north/districts.json')]);
            if(!box.open)return;
            viewer=new C.Viewer(host,{
                baseLayer:false,baseLayerPicker:false,geocoder:false,homeButton:false,sceneModePicker:false,
                navigationHelpButton:false,animation:false,timeline:false,fullscreenButton:false,infoBox:false,
                selectionIndicator:false,skyBox:false,skyAtmosphere:false,requestRenderMode:true,
                maximumRenderTimeChange:Infinity,terrainProvider:localTerrain(C,grid)
            });
            viewer.scene.globe.baseColor=C.Color.fromCssColorString('#153745');
            viewer.scene.globe.maximumScreenSpaceError=3;
            viewer.scene.screenSpaceCameraController.minimumZoomDistance=500;
            const lat=y=>Math.atan(Math.sinh(Math.PI*(1-2*y/512)))*180/Math.PI;
            const used=new Set(['focus']);
            const imageryProvider=await C.SingleTileImageryProvider.fromUrl(reliefImage(grid,atlas,distribution,units,map.fieldLayers,used),{
                rectangle:C.Rectangle.fromDegrees(299*360/512-180,lat(255),307*360/512-180,lat(249))
            });
            if(!box.open)return;
            viewer.imageryLayers.addImageryProvider(imageryProvider);
            const pos=map.getCenter();
            const x=pos.lng>=30.7&&pos.lng<=35.1?pos.lng:32.8;
            const y=pos.lat>=1.3&&pos.lat<=4.3?pos.lat:2.8;
            const point=C.Cartesian3.fromDegrees(x,y,grid.sample(x,y)+40);
            const focus=()=>{
                const range=Math.min(550000,Math.max(6500,52000000/2**map.getZoom()));
                viewer.camera.lookAt(point,new C.HeadingPitchRange(0,C.Math.toRadians(range>100000?-68:-38),range));
                viewer.camera.lookAtTransform(C.Matrix4.IDENTITY);
                viewer.scene.requestRender();
            };
            reset.disabled=false;
            reset.onclick=focus;
            focus();
            viewer.entities.add({position:point,point:{pixelSize:11,color:C.Color.CYAN,outlineColor:C.Color.WHITE,outlineWidth:2,disableDepthTestDistance:Infinity}});
            if(document.querySelector('[data-map-layer="reports"]')?.checked){
                for(const [x,y,symbol] of map.fieldLayers?.reports||[]){
                    used.add(symbol);
                    viewer.entities.add({position:C.Cartesian3.fromDegrees(x,y,grid.sample(x,y)+35),point:{pixelSize:9,color:C.Color.fromCssColorString(powerKey.colour(symbol)),disableDepthTestDistance:Infinity}});
                }
            }
            const key=document.createElement('details');
            key.className='terrain-key';
            const summary=document.createElement('summary');
            summary.textContent='Map key · 3D';
            const list=document.createElement('div');
            list.className='power-key';
            key.append(summary,list);
            box.firstElementChild.append(key);
            powerKey.render(list,used,'3D terrain · Enabled overlays');
            if(document.querySelector('#settlements')?.checked)for(const [lng,latitude,type,name] of atlas.places){
                if(!['city','town'].includes(type))continue;
                viewer.entities.add({position:C.Cartesian3.fromDegrees(lng,latitude,grid.sample(lng,latitude)+50),
                    label:{text:name,font:'bold 14px sans-serif',style:C.LabelStyle.FILL_AND_OUTLINE,outlineWidth:3,
                    distanceDisplayCondition:new C.DistanceDisplayCondition(0,type==='city'?1000000:125000)}});
            }
            status.textContent='Local relief · '+Math.round(grid.sample(x,y))+' m at centre';
            viewer.screenSpaceEventHandler.setInputAction(({endPosition})=>{
                const ray=viewer.camera.getPickRay(endPosition);
                const picked=ray&&viewer.scene.globe.pick(ray,viewer.scene);
                if(!picked)return;
                const position=C.Cartographic.fromCartesian(picked);
                const lon=C.Math.toDegrees(position.longitude),lat=C.Math.toDegrees(position.latitude);
                status.textContent='Lat '+lat.toFixed(7)+' · Lon '+lon.toFixed(7)+' · Arc 1960 / 36N '+gridLabel(lon,lat);
            },C.ScreenSpaceEventType.MOUSE_MOVE);
            satellite.disabled=!navigator.onLine;
            window.addEventListener('offline',offline);
            window.addEventListener('online',online);
            satellite.onchange=()=>{
                if(!imagery){
                    imagery=viewer.imageryLayers.addImageryProvider(new C.UrlTemplateImageryProvider({
                        url:'https://services.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
                        maximumLevel:18,credit:'Imagery © Esri and providers'
                    }));
                    imagery.alpha=.42;
                    imagery.imageryProvider.errorEvent.addEventListener(()=>{status.textContent='Imagery incomplete · local relief available';});
                }
                imagery.show=satellite.checked;
                viewer.scene.requestRender();
            };
        }catch(err){
            status.textContent='3D unavailable. Check WebGL and refresh the offline pack. The 2D map remains available.';
            console.error(err);
        }
    };
}