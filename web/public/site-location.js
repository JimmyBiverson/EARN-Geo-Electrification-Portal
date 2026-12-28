// A site describes one asset. Only approved editors receive this form.
(() => {
    const button = document.getElementById('site-gps');
    if (!button) return;
    const form = button.form;
    const lat = form.elements.namedItem('latitude');
    const lon = form.elements.namedItem('longitude');
    const east = document.getElementById('site-east');
    const north = document.getElementById('site-north');
    const format = document.getElementById('site-format');
    const notice = document.getElementById('site-reading');
    let revision = 0;
    const coordinate = (v, digits) => v.toFixed(digits);
    function display() {
        const grid = format.value === 'utm';
        const pair = lat.value && lon.value ? arcGrid(lon.valueAsNumber,lat.valueAsNumber) : null;
        if (grid && !pair && (lat.value || lon.value)) {
            format.value='geo';
            notice.textContent='Complete the WGS84 pair within the local grid before switching.';
            return;
        }
        for (const label of form.querySelectorAll('[data-wgs]')) {
            label.hidden=grid;
            label.querySelector('input').required=!grid;
        }
        for (const label of form.querySelectorAll('[data-projected]')) {
            label.hidden=!grid;
            const input=label.querySelector('input');
            input.disabled=!grid;
            input.required=grid;
        }
        east.value=pair?coordinate(pair[0],2):'';
        north.value=pair?coordinate(pair[1],2):'';
        north.setCustomValidity('');
    }
    format.addEventListener('change',()=>{
        if(format.value==='geo' && (east.value || north.value) && (!lat.value || !lon.value)){
            format.value='utm';
            notice.textContent='Correct the grid pair or clear both fields to change formats.';
            return;
        }
        display();
    });
    for(const input of [lat,lon,east,north]){
        input.addEventListener('input',()=>{
            revision++;
            notice.textContent='Manual site coordinates';
            if(input!==east && input!==north)return;
            const point=east.value&&north.value?fromArc(east.valueAsNumber,north.valueAsNumber):null;
            lat.value=point?coordinate(point[1],9):'';
            lon.value=point?coordinate(point[0],9):'';
            north.setCustomValidity(!point && north.value && east.value?'Check the grid zone, easting and northing.':'');
        });
    }
    button.onclick=()=>{
        if(!window.isSecureContext || !navigator.geolocation){
            notice.textContent='Location needs HTTPS or localhost. Enter coordinates manually on this address.';
            return;
        }
        if([lat,lon,east,north].some(i=>i.value) && !confirm('Replace the existing site location with a fresh GPS reading?'))return;
        const request=++revision;
        button.disabled=true;
        notice.textContent='Finding a fresh reading…';
        navigator.geolocation.getCurrentPosition(({coords,timestamp})=>{
            button.disabled=false;
            if(request!==revision)return;
            if(!arcGrid(coords.longitude,coords.latitude)||!Number.isFinite(coords.accuracy)||coords.accuracy<=0||Date.now()-timestamp>30000){
                notice.textContent='Stale reading or outside the local grid. Check your position.';
                return;
            }
            lat.value=coordinate(coords.latitude,8);
            lon.value=coordinate(coords.longitude,8);
            display();
            notice.textContent='Device position · ±'+coords.accuracy.toFixed(1)+' m. Check the site before saving.';
        },()=>{
            button.disabled=false;
            if(request===revision)notice.textContent='Check GPS permissions, retry outdoors or type coordinates.';
        },{enableHighAccuracy:true,maximumAge:0,timeout:15000});
    };
    display();
})();
