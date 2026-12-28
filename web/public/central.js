document.addEventListener('DOMContentLoaded',()=>{
    const boxes=Array.from(document.querySelectorAll('input[form="assign-intake"]'));
    const form=document.getElementById('assign-intake');
    if(form){
        const count=document.querySelector('#assignment-total');
        const toggle=form.querySelector('[data-select-page]');
        const update=()=>{
            const n=boxes.filter(b=>b.checked).length;
            count.textContent=n+' selected';
            form.querySelector('button:not([type=button])').disabled=!n;
            toggle.disabled=!boxes.length;
            toggle.textContent=n && n===boxes.length?'Clear selection':'Select page';
        };
        boxes.forEach(b=>b.addEventListener('change',update));
        toggle.onclick=()=>{
            const next=!boxes.every(b=>b.checked);
            boxes.forEach(b=>b.checked=next);
            update();
        };
        update();
    }
    for(const button of document.querySelectorAll('[data-copy-id]')){
        button.onclick=async()=>{
            try{
                await navigator.clipboard.writeText(button.dataset.copyId);
                button.textContent='Copied';
            }catch{prompt('Copy report ID',button.dataset.copyId);}
        };
    }
    const gps=document.querySelector('[data-check-gps]');
    if(gps)gps.onclick=()=>{
        const note=document.querySelector('[data-fix-status]');
        if(!window.isSecureContext || !navigator.geolocation){
            note.textContent='Open this site on HTTPS or localhost to enable location.';
            return;
        }
        gps.disabled=true;
        note.textContent='Waiting for permission and a fresh fix…';
        navigator.geolocation.getCurrentPosition(({coords})=>{
            gps.disabled=false;
            note.textContent='WGS84 · '+coords.latitude.toFixed(7)+', '+coords.longitude.toFixed(7)+' · ±'+coords.accuracy.toFixed(1)+' m';
        },error=>{
            gps.disabled=false;
            note.textContent=error.code===1?'Allow location in browser site settings.':'Location unavailable. Retry outside with GPS on.';
        },{enableHighAccuracy:true,timeout:15000,maximumAge:0});
    };
    for(const btn of document.querySelectorAll('[data-check-gps]')){
        btn.closest('section')?.setAttribute('aria-label','Browser position test');
    }
    const target=location.hash==='#review-decision'?document.querySelector('#review-decision'):null;
    if(target)requestAnimationFrame(()=>target.scrollIntoView({block:'start'}));
});
