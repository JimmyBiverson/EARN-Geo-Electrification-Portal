function setupAgencyMap(map) {
    const message = document.querySelector('#agency-map-status');
    const colors = {regulation: '#f2a536', 'off-grid': '#d2e749', donors: '#30bcd5'};
    for (const checkbox of document.querySelectorAll('[data-agency-map]')) {
        const key = checkbox.dataset.agencyMap;
        const id = 'agency-' + key;
        const layerIds = key === 'donors' ? [id, id + '-outline'] : [id];
        let popup;
        let revision=0;
        checkbox.addEventListener('change', async () => {
            const generation=++revision;
            if (map.getSource(id)) {
                for (const layer of layerIds) {
                    map.setLayoutProperty(layer, 'visibility', checkbox.checked ? 'visible' : 'none');
                }
                if(!checkbox.checked)popup?.remove();
                return;
            }
            if (!checkbox.checked) {
                checkbox.removeAttribute('aria-busy');
                return;
            }
            checkbox.setAttribute('aria-busy','true');
            try {
                const response = await fetch('/layers/export?' + new URLSearchParams({layer: key, format: 'geojson'}), {cache: 'no-store'});
                if (!response.ok) throw new Error('Layer request failed');
                const data = await response.json();
                if(generation!==revision || !checkbox.checked)return;
                if (!data.features.length) {
                    checkbox.checked = false;
                    checkbox.closest('label').append(' · no published records');
                    message.textContent='No published records available for this layer.';
                    checkbox.dataset.empty='true';
                    checkbox.dispatchEvent(new Event('input'));
                    return;
                }
                if(!checkbox.checked)return;
                map.fieldLayers[key]=data;
                const extent=new maplibregl.LngLatBounds();
                const view=map.getBounds();
                function extend(coordinates) {
                    if(!Array.isArray(coordinates))return;
                    if(Number.isFinite(coordinates[0]) && Number.isFinite(coordinates[1])){
                        extent.extend([coordinates[0],coordinates[1]]);
                    }else coordinates.forEach(extend);
                }
                data.features.forEach(f=>extend(f.geometry?.coordinates));
                if(!extent.isEmpty()){
                    const sw=extent.getSouthWest(),ne=extent.getNorthEast();
                    if(ne.lng<view.getWest() || sw.lng>view.getEast() ||
                       ne.lat<view.getSouth() || sw.lat>view.getNorth()){
                        map.fitBounds(extent,{padding:60,maxZoom:13});
                    }
                }
                map.addSource(id, {type: 'geojson', data});
                if (key === 'donors') {
                    map.addLayer({id, source: id, type: 'fill', paint: {'fill-color': colors[key], 'fill-opacity': 0.25}});
                    map.addLayer({id: id + '-outline', source: id, type: 'line', paint: {'line-color': colors[key], 'line-width': 2}});
                } else {
                    map.addLayer({id, source: id, type: 'circle', paint: {'circle-color': colors[key], 'circle-radius': 6, 'circle-stroke-width': 1, 'circle-stroke-color': '#16293a'}});
                }
                map.on('click', id, event => {
                    const details = event.features?.[0]?.properties;
                    if (!details) return;
                    const text = [details.name || details.project, details.status, details.reference || details.source, details.as_of]
                        .filter(Boolean).join(' · ');
                    popup?.remove();
                    popup=new maplibregl.Popup().setLngLat(event.lngLat).setText(text).addTo(map);
                });
                message.textContent = data.features.length ? data.features.length+' published records loaded.' : 'This layer has no published records to display.';
            } catch {
                if(generation!==revision)return;
                checkbox.checked = false;
                message.textContent = 'Layer unavailable. Check your connection or ask the data administrator.';
            } finally {
                if(generation===revision)checkbox.removeAttribute('aria-busy');
                checkbox.disabled = checkbox.dataset.empty==='true';
                window.dispatchEvent(new Event('field-layer-status'));
            }
        });
    }
}
