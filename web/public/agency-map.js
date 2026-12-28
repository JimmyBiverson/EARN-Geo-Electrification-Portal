function setupAgencyMap(map) {
    const message = document.querySelector('#agency-map-status');
    const colors = {regulation: '#f2a536', 'off-grid': '#d2e749', donors: '#30bcd5'};
    for (const checkbox of document.querySelectorAll('[data-agency-map]')) {
        const key = checkbox.dataset.agencyMap;
        const id = 'agency-' + key;
        const layerIds = key === 'donors' ? [id, id + '-outline'] : [id];
        checkbox.addEventListener('change', async () => {
            if (map.getSource(id)) {
                for (const layer of layerIds) {
                    map.setLayoutProperty(layer, 'visibility', checkbox.checked ? 'visible' : 'none');
                }
                return;
            }
            if (!checkbox.checked) return;
            checkbox.disabled = true;
            try {
                const response = await fetch('/layers/export?' + new URLSearchParams({layer: key, format: 'geojson'}), {cache: 'no-store'});
                if (!response.ok) throw new Error('Layer request failed');
                const data = await response.json();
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
                    new maplibregl.Popup().setLngLat(event.lngLat).setText(text).addTo(map);
                });
                message.textContent = data.features.length ? '' : 'This layer has no published records to display.';
            } catch {
                checkbox.checked = false;
                message.textContent = 'Layer unavailable. Check your connection or ask the data administrator.';
            } finally {
                checkbox.disabled = false;
            }
        });
    }
}
