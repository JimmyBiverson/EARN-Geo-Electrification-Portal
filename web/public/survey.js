const workspace = window.surveyWorkspace;
const filterFields = [...document.querySelectorAll('[data-filter]')];
const initialLocations = workspace.locations;
const emptyFeatures = { type: 'FeatureCollection', features: [] };
const references = new Map();
const readReference = file => {
    if (!references.has(file)) {
        references.set(file, fetch(`${workspace.northUrl}/${file}.json`).then(response => {
            if (!response.ok) throw new Error('Reference data unavailable');
            return response.json();
        }).catch(error => {
            references.delete(file);
            throw error;
        }));
    }
    return references.get(file);
};
let districts = [];
let districtPlaces = [];
let filterRevision = 0;
const listDistricts = readReference('districts').then(data => {
    districts = data.features;
}).catch(() => {});

function refreshFilters(startIndex, values = {}) {
    let locations = [...initialLocations, ...districtPlaces];

    filterFields.forEach((select, index) => {
        const current = values[select.name] ?? select.value;
        if (index >= startIndex) {
            const allOption = select.options[0];
            const options = index === 0
                ? [...initialLocations.map(location => location.district), ...districts.map(feature => feature.properties.name)]
                : locations.flatMap(location => index === 4 ? location.villages ?? [location.village] : [location[select.name]]);
            const names = [...new Set([...options, current].filter(Boolean))].sort();
            select.replaceChildren(allOption, ...names.map(name => new Option(name, name)));
            select.value = names.includes(current) ? current : '';
        }
        if (select.value) {
            locations = locations.filter(location => location[select.name] === select.value);
        }
    });
}

async function updateDistrict(value, saved = {}) {
    const revision = ++filterRevision;
    await listDistricts;
    const feature = districts.find(area => area.properties.name === value);
    const record = feature ? await readReference(feature.properties.file).catch(() => null) : null;
    if (revision !== filterRevision || value !== filterFields[0].value) return;
    districtPlaces = record?.places ?? [];
    refreshFilters(0, saved);
}

filterFields.forEach((select, index) => select.addEventListener('change', () => {
    const reset = Object.fromEntries(filterFields.slice(index + 1).map(field => [field.name, '']));
    if (index === 0) {
        districtPlaces = [];
        updateDistrict(select.value);
    } else {
        filterRevision++;
    }
    refreshFilters(index + 1, reset);
}));
updateDistrict(filterFields[0].value);

const coordinates = point => [point.longitude, point.latitude];
const toRadians = degrees => degrees * Math.PI / 180;
const toDegrees = radians => radians * 180 / Math.PI;

function measure(start, end) {
    const firstLatitude = toRadians(start.latitude);
    const secondLatitude = toRadians(end.latitude);
    const latitudeChange = secondLatitude - firstLatitude;
    const longitudeChange = toRadians(end.longitude - start.longitude);
    const haversine = Math.sin(latitudeChange / 2) ** 2
        + Math.cos(firstLatitude) * Math.cos(secondLatitude) * Math.sin(longitudeChange / 2) ** 2;
    const distance = 6371008.8 * 2 * Math.asin(Math.sqrt(Math.min(1, haversine)));
    const bearing = (toDegrees(Math.atan2(
        Math.sin(longitudeChange) * Math.cos(secondLatitude),
        Math.cos(firstLatitude) * Math.sin(secondLatitude)
            - Math.sin(firstLatitude) * Math.cos(secondLatitude) * Math.cos(longitudeChange),
    )) + 360) % 360;

    return { distance, bearing };
}

const segment = document.querySelector('#compare-segment');
if (segment) {
    const result = document.querySelector('#measurement-result');
    const directions = ['N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW'];
    const renderMeasurement = () => {
        const endIndex = Number(segment.value);
        const first = workspace.selected[endIndex - 1];
        const second = workspace.selected[endIndex];
        const { distance, bearing } = measure(first, second);
        const distanceLabel = distance < 0.005 ? '<0.01 m' : `${distance.toFixed(2)} m`;
        const direction = `${directions[Math.round(bearing / 45) % 8]} (${Math.round(bearing) % 360}°)`;
        const reading = document.createElement('strong');
        reading.textContent = distance < 0.005 ? distanceLabel : `${distanceLabel} · ${direction}`;
        const accuracy = document.createElement('small');
        if (first.accuracy && second.accuracy) {
            accuracy.textContent = distance <= first.accuracy + second.accuracy
                ? 'The reported accuracy ranges overlap. Movement is uncertain.'
                : 'Based on the recorded positions and their reported GPS accuracy.';
        } else {
            accuracy.textContent = 'GPS accuracy is missing for one or both points.';
        }
        result.replaceChildren(reading, accuracy);
    };
    segment.addEventListener('change', renderMeasurement);
    renderMeasurement();
}

function drawOverview() {
    const canvas = document.querySelector('#map-overview canvas');
    const context = canvas.getContext('2d');
    if (!context) {
        return;
    }
    return Promise.all([fetch(workspace.overviewUrl).then(response => {
        if (!response.ok) {
            throw new Error('Outline unavailable');
        }
        return response.json();
    }), readReference('region')]).then(([data, region]) => {
        const position = ([x, y]) => [20 + (x - 29.5) * 18, 8 + (4.3 - y) * 17];
        for (const feature of [...data.features, ...region.features]) {
            const polygons = feature.geometry.type === 'MultiPolygon' ? feature.geometry.coordinates : [feature.geometry.coordinates];
            context.beginPath();
            for (const polygon of polygons) {
                for (const ring of polygon) {
                    const [first, ...rest] = ring;
                    context.moveTo(...position(first));
                    rest.forEach(point => context.lineTo(...position(point)));
                    context.closePath();
                }
            }
            context.fillStyle = feature === region.features[0] ? '#159638' : '#b7c8cb';
            context.fill('evenodd');
            context.strokeStyle = '#779397';
            context.stroke();
        }
    }).catch(() => {
        canvas.hidden = true;
    });
}

const workspacePanel = document.querySelector('main[data-section]');
const preference = document.querySelector('#workspace-settings');
const settingsKey = 'workspace-map-' + workspacePanel?.dataset.owner;
let initialMode = 'satellite';
const units = document.querySelector('#coord-mode');
if (workspacePanel) {
    try {
        const saved = JSON.parse(localStorage.getItem(settingsKey) || '{}');
        if (['street','satellite','tilted'].includes(saved.mode)) initialMode = saved.mode;
        if (saved.units === 'utm') units.value = 'utm';
    } catch { /* Browser storage may be disabled. */ }
}
if (preference) {
    preference.elements.basemap.value = initialMode;
    preference.elements.units.value = units.value;
    preference.onsubmit = event => {
        event.preventDefault();
        try {
            const settings = {mode: preference.elements.basemap.value, units: preference.elements.units.value};
            localStorage.setItem(settingsKey, JSON.stringify(settings));
            preference.querySelector('output').textContent = 'Saved for this browser.';
        } catch { preference.querySelector('output').textContent = 'Browser storage unavailable.'; }
    };
}

// Geolocation can return a usable fix while WebGL or map tiles are unavailable.
let locateOnMap;
function enableLocation() {
    const button = document.querySelector('#locate-me');
    const status = document.querySelector('#locate-status');
    if (!button || !status) return;
    button.disabled = false;
    button.addEventListener('click', () => {
        if (!window.isSecureContext) {
            status.textContent = 'GPS requires HTTPS or localhost. You can enter coordinates manually.';
            return;
        }
        if (!navigator.geolocation) {
            status.textContent = 'Location is unavailable in this browser. Check your device settings.';
            return;
        }
        button.disabled = true;
        status.textContent = 'Finding your location…';
        const failed = error => {
            button.disabled = false;
            status.textContent = ({
                1: 'Location blocked. Allow location for this site and enable device location.',
                2: 'Position unavailable. Turn on location and try outside.',
                3: 'Location timed out. Move to an open area and try again.',
            })[error.code] || 'Location unavailable. Try again or enter coordinates.';
        };
        try {
            navigator.geolocation.getCurrentPosition(({coords,timestamp}) => {
                button.disabled = false;
                const {latitude,longitude,accuracy,altitude} = coords;
                if (!Number.isFinite(latitude) || !Number.isFinite(longitude) ||
                    Math.abs(latitude)>90 || Math.abs(longitude)>180 || !Number.isFinite(accuracy)) {
                    failed({code:2});
                    return;
                }
                const grid = typeof arcGrid === 'function' ? arcGrid(longitude,latitude) : null;
                status.textContent = [
                    'My location · ±' + Math.ceil(accuracy) + ' m',
                    'WGS84 · Lat ' + latitude.toFixed(7) + ' · Lon ' + longitude.toFixed(7),
                    grid ? 'Arc 1960 / UTM 36N · E ' + grid[0].toFixed(2) + ' · N ' + grid[1].toFixed(2) + ' m' : 'Outside local grid coverage',
                    ...(Number.isFinite(altitude) ? ['Altitude · ' + altitude.toFixed(1) + ' m'] : []),
                ].join('\n');
                window.dispatchEvent(new CustomEvent('survey-location',{detail:{coords,timestamp}}));
                locateOnMap?.(longitude, latitude);
            }, failed, { enableHighAccuracy:true, timeout:12000, maximumAge:0 });
        } catch (error) { failed(error); }
    });
}

function setupMap() {
    if (!window.maplibregl) {
        return;
    }

    const fallback = document.querySelector('#map-fallback');
    const selected = workspace.selected;
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const modeButtons = [...document.querySelectorAll('[data-mode]')];
    const layerControls = [...document.querySelectorAll('[data-map-layer]')];
    const inspector = document.querySelector('.report-detail');
    const showInspector = document.querySelector('#show-inspector');
    const overview = document.querySelector('#map-overview');
    const preview = document.querySelector('#map-closeup');
    const measurement = document.querySelector('#map-measure');
    const measurementStatus = document.querySelector('#measure-result');
    const ruler = document.querySelector('#map-ruler');
    const format=document.querySelector('#coord-mode');
    const searchBox=document.querySelector('#map-search');
    const cursor=document.querySelector('#cursor-coords');
    let pointer;
    function showCoordinates(p){
        pointer=p;
        const geo='Lat '+p.lat.toFixed(7)+' · Lon '+p.lng.toFixed(7);
        const grid=gridLabel(p.lng,p.lat);
        document.querySelector('#pointer-grid').textContent=grid;
        document.querySelector('#pointer-geo').textContent=geo;
        cursor.textContent=format.value==='utm'?'36N · '+grid:geo;
    }
    format.onchange=()=>{
        searchBox.placeholder=format.value==='utm'?'Easting, Northing (m)':'Place or latitude, longitude';
        searchBox.setCustomValidity('');
        if(pointer)showCoordinates(pointer);
    };
    document.querySelectorAll('[data-report-grid]').forEach(el=>el.textContent='Arc 1960 / 36N · '+gridLabel(...el.dataset.reportGrid.split(',').map(Number)));
    const defaultCenter = [32.45, 2.94];
    const markers = [];
    let mode = initialMode;
    let lookupMarker;
    let lookupRequest;
    let previewMap;
    let previewMarker;
    let previewCenter;
    const previewPins = [];
    let labelMarkers = [];
    let boundaryRevision = 0;
    let measurementPoints = [];
    let audio;
    let lastPoint;
    let mapReady = false;
    let pendingPosition;
    locateOnMap = (longitude,latitude) => {
        if (mapReady) inspectPoint(longitude,latitude);
        else pendingPosition = [longitude,latitude];
    };
    let map;

    try {
        map = new maplibregl.Map({
            container: 'map',
            center: selected.length ? coordinates(selected[0]) : defaultCenter,
            zoom: selected.length ? 15.5 : 7.7,
            maxZoom: 20,
            style: {
                version: 8,
                sources: {
                    street: {
                        type: 'raster',
                        tiles: ['https://tile.openstreetmap.org/{z}/{x}/{y}.png'],
                        tileSize: 256,
                        maxzoom: 19,
                        attribution: '<a href="https://www.openstreetmap.org/copyright">© OpenStreetMap contributors</a>',
                    },
                    satellite: {
                        type: 'raster',
                        tiles: ['https://services.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}?blankTile=false'],
                        tileSize: 256,
                        maxzoom: 19,
                        attribution: 'Imagery © Esri, Vantor, Earthstar Geographics and the GIS User Community',
                    },
                    areas: { type: 'geojson', data: workspace.layers.areas },
                    network: { type: 'geojson', data: workspace.layers.network },
                    'northern-units': { type: 'geojson', data: emptyFeatures },
                    'local-units': { type: 'geojson', data: emptyFeatures },
                    'measurement': { type: 'geojson', data: emptyFeatures },
                },
                layers: [
                    { id: 'background', type: 'background', paint: { 'background-color': '#173e40' } },
                    { id: 'satellite', type: 'raster', source: 'satellite' },
                    { id: 'street', type: 'raster', source: 'street', layout: { visibility: 'none' } },
                    { id: 'selected-district', type: 'fill', source: 'northern-units',
                        filter: ['==', ['get', 'file'], ''], paint: { 'fill-color': powerKey.colour('selected-district'), 'fill-opacity': 0.18 } },
                    { id: 'boundaries', type: 'line', source: 'northern-units', paint: { 'line-color': powerKey.colour('boundaries'), 'line-width': 1.4 } },
                    { id: 'local-boundaries', type: 'line', source: 'local-units', paint: { 'line-color': powerKey.colour('local-boundaries'), 'line-width': 1.3, 'line-dasharray': [3, 2] } },
                    { id: 'measure-area', type: 'fill', source: 'measurement', paint: { 'fill-color': powerKey.colour('measure-area'), 'fill-opacity': 0.22 } },
                    { id: 'measure-line', type: 'line', source: 'measurement', paint: { 'line-color': powerKey.colour('measure-line'), 'line-width': 3 } },
                    { id: 'measure-points', type: 'circle', source: 'measurement', filter: ['==', ['geometry-type'], 'Point'],
                        paint: { 'circle-radius': 5, 'circle-color': powerKey.colour('measure-points'), 'circle-stroke-width': 2, 'circle-stroke-color': '#ffffff' } },
                    { id: 'area-fill', type: 'fill', source: 'areas', paint: { 'fill-color': powerKey.colour('area-fill'), 'fill-opacity': 0.13 } },
                    { id: 'area-outline', type: 'line', source: 'areas', paint: { 'line-color': powerKey.colour('area-outline'), 'line-width': 2, 'line-dasharray': [3, 2] } },
                    { id: 'distribution', type: 'line', source: 'network', filter: ['==', ['get', 'kind'], 'Distribution'],
                        paint: { 'line-color': powerKey.colour('distribution'), 'line-width': 3 } },
                    { id: 'proposed', type: 'line', source: 'network', filter: ['==', ['get', 'kind'], 'Proposed'],
                        paint: { 'line-color': powerKey.colour('proposed'), 'line-width': 3, 'line-dasharray': [2, 2] } },
                ],
            },
            cooperativeGestures: true,
        });
    } catch {
        return;
    }

    map.on('mousemove',e=>showCoordinates(e.lngLat));
    map.on('move',()=>showCoordinates(map.getCenter()));
    showCoordinates(map.getCenter());
    map.addControl(new maplibregl.NavigationControl({ showCompass: true }), 'bottom-right');
    const drawRuler = () => {
        const y = map.getCanvas().clientHeight - 32;
        const distance = map.unproject([12, y]).distanceTo(map.unproject([140, y]));
        if (!Number.isFinite(distance) || distance <= 0) return;
        const magnitude = 10 ** Math.floor(Math.log10(distance));
        const length = [10, 8, 4, 2, 1].find(value => value * magnitude <= distance) * magnitude;
        const divisor = length >= 1000 ? 1000 : 1;
        ruler.hidden = false;
        ruler.style.width = `${128 * length / distance}px`;
        [...ruler.children].forEach((tick, index) => {
            tick.textContent = `${length * [0, 0.25, 0.5, 1][index] / divisor}${index === 3 ? (divisor === 1000 ? ' km' : ' m') : ''}`;
        });
    };
    map.on('move', drawRuler);
    map.on('resize', drawRuler);

    const connector = document.querySelector('#closeup-connector');
    let lensStart = 0, lensFrame, imageryTimeout;
    function positionConnector() {
        if (preview.hidden || !previewCenter) return;
        const { x, y } = map.project(previewCenter);
        const left = preview.offsetLeft;
        const top = preview.offsetTop;
        const width = preview.offsetWidth;
        const height = preview.offsetHeight;
        // One clock and one moving origin for both the glass and its beam.
        // Keep the near edge outside the pin even when clicking under the inset.
        const elapsed = Math.min(1, (performance.now() - lensStart) / 620);
        const scale = .08 + .92 * (1 - Math.pow(1 - elapsed, 3));
        const dx = preview.dataset.side === 'right' ? Math.max(0, x + 32 - left) : 0;
        const dy = preview.dataset.side === 'bottom' ? Math.max(0, y + 32 - top) : 0;
        const u = x + scale * (left + dx - x);
        const v = y + scale * (top + dy - y);
        preview.style.transform = `translate3d(${u-left}px,${v-top}px,0) scale(${scale})`;
        const vertices = preview.dataset.side === 'right'
            ? `${u},${v + 12*scale} ${u},${v + (height-12)*scale}`
            : `${u + 12*scale},${v} ${u + (width-12)*scale},${v}`;
        connector.setAttribute('points', `${x},${y} ${vertices}`);
    }
    function animateLens() {
        positionConnector();
        if (!preview.hidden && performance.now() - lensStart < 620) {
            lensFrame = requestAnimationFrame(animateLens);
        } else positionConnector();
    }
    map.on('move', positionConnector);
    map.on('resize', positionConnector);

    function showCloseup(center, reportPoints = []) {

        lensStart = reducedMotion ? -1000 : performance.now();
        previewCenter = center;
        const track = reportPoints.length > 1
            ? { type: 'LineString', coordinates: reportPoints.map(coordinates) }
            : emptyFeatures;
        preview.hidden = false;
        preview.style.transformOrigin = "0 0";
        const width = map.getContainer().clientWidth;
        const height = map.getContainer().clientHeight;
        const right = window.innerWidth >= 1100 && !inspector.hidden ? inspector.offsetWidth : 0;
        const room = width - right;
        const wide = room >= 570;
        // Place once per selection. Reading layout and moving the inset on every
        // camera frame caused jumps when the target crossed the inset edge.
        preview.style.width = Math.min(wide ? room * .42 : room * .68, 320) + 'px';
        preview.style.left = Math.max(6, room - preview.offsetWidth - (wide ? 14 : 38)) + 'px';
        preview.style.right = 'auto';
        preview.style.bottom = wide ? Math.max(8, (height - preview.offsetHeight) / 2) + 'px' : '8px';
        const caption = preview.querySelector('small');
        const index = reportPoints.findIndex(p => +p.longitude === +center[0] && +p.latitude === +center[1]);
        const nearest = reportPoints[index + 1] || reportPoints[index - 1];
        const distance = index >= 0 && nearest ? measure(reportPoints[index], nearest).distance : null;
        caption.textContent = (index >= 0 ? 'P' + (index + 1) + ' · ' : '') +
            center[1].toFixed(6) + ', ' + center[0].toFixed(6) +
            (distance === null ? '' : ' · ' + distance.toFixed(1) + ' m to P' + (reportPoints.indexOf(nearest) + 1));
        preview.querySelector('strong').textContent = navigator.onLine ? 'Satellite close-up · Esri' : 'Offline · Selected point';
        preview.classList.toggle('has-imagery', !navigator.onLine);
        clearTimeout(imageryTimeout);
        imageryTimeout = setTimeout(() => {
            if (!preview.hidden && !preview.classList.contains('has-imagery')) {
                preview.querySelector('strong').textContent = 'Selected point · Imagery unavailable';
                preview.classList.add('has-imagery');
            }
        }, 6500);
        preview.dataset.side = wide ? 'right' : 'bottom';
        cancelAnimationFrame(lensFrame);
        animateLens();
        if (!previewMap) {
            // The coverage in rural areas can stop well below the provider's global maximum.
            const detail = map.getStyle().sources.satellite;
            const satellite = { ...detail, maxzoom: 19 };
            try {
                previewMap = new maplibregl.Map({
                    container: 'closeup-map', center, zoom: 17, pitch: 0, maxPitch: 60, interactive: false,
                    attributionControl: false, fadeDuration: 0,
                    style: {
                        version: 8,
                        sources: { satellite, track: { type: 'geojson', data: track } },
                        layers: [
                            { id: 'imagery', type: 'raster', source: 'satellite' },
                            { id: 'preview-track', type: 'line', source: 'track',
                                paint: { 'line-color': '#fff', 'line-width': 2, 'line-dasharray': [2, 2] } },
                        ],
                    },
                });
            } catch {
                preview.querySelector('strong').textContent = 'Selected point · Coordinates';
                return;
            }
            let fallback;
            previewMap.on('error', event => {
                if ((event.sourceId ?? event.tile?.source) !== 'satellite' || preview.hidden) return;
                const level = previewMap.getZoom();
                if (level > 15 && event.tile?.tileID?.canonical?.z === level) {
                    clearTimeout(fallback);
                    const target = previewCenter;
                    fallback = setTimeout(() => {
                        if (target === previewCenter && !preview.hidden && previewMap.getZoom() === level) {
                            previewMap.jumpTo({ zoom: level - 1 });
                        }
                    }, 120);
                } else if (level <= 15) {
                    preview.querySelector('strong').textContent = 'Selected point · Imagery unavailable';
                }
            });
            previewMap.on('sourcedata', event => {
                if (event.sourceId === 'satellite' && event.tile?.state === 'loaded') {
                    clearTimeout(imageryTimeout);
                    preview.querySelector('strong').textContent = 'Satellite close-up · Esri';
                    preview.classList.add('has-imagery');
                }
            });
            previewMarker = new maplibregl.Marker({ color: '#079854' }).setLngLat(center).addTo(previewMap);
        }
        const previewTrack = previewMap.getSource('track');
        if (previewTrack) previewTrack.setData(track);
        else previewMap.once('load', () => {
            if (previewCenter === center) previewMap.getSource('track').setData(track);
        });
        previewMarker.setLngLat(center);
        previewMarker.getElement().hidden = reportPoints.length > 0;
        // The track includes every vertex. Limit DOM labels to the local segment.
        const pins = new Set([index, index - 1, index + 1]);
        previewPins.splice(0).forEach(marker => marker.remove());
        for (const index of pins) {
            const point = reportPoints[index];
            if (!point) continue;
            const pin = document.createElement('span');
            pin.className = 'capture-marker';
            pin.textContent = `P${index + 1}`;
            previewPins.push(new maplibregl.Marker({ element: pin, offset: [0, index % 2 === 0 ? -12 : 12] })
                .setLngLat(coordinates(point)).addTo(previewMap));
        }
        previewMap.resize();
        // 256px raster tiles at camera zoom 17 request native level 18.
        previewMap.jumpTo({ center, zoom: 17 });
        positionConnector();
    }

    document.querySelector('#close-closeup').addEventListener('click', () => {
        cancelAnimationFrame(lensFrame);
        preview.hidden = true;
        document.querySelector('#closeup-connector').removeAttribute('points');
    });

    async function drawBoundaries() {
        const revision = ++boundaryRevision;
        await listDistricts;
        if (revision !== boundaryRevision) return;
        labelMarkers.forEach(marker => marker.remove());
        labelMarkers = [];
        const source = map.getSource('local-units');
        if (!document.querySelector('[data-map-layer="boundaries"]').checked) {
            source.setData(emptyFeatures);
            return;
        }
        const bounds = map.getBounds();
        const visible = ([w, s, e, n]) => w <= bounds.getEast() && e >= bounds.getWest()
            && s <= bounds.getNorth() && n >= bounds.getSouth();
        const zoom = map.getZoom();
        const level = zoom < 9.5 ? 'district' : zoom < 11 ? 'county' : zoom < 12.5 ? 'subcounty' : 'parish';
        const nearby = districts.filter(feature => visible(feature.bbox));
        let features = nearby;
        if (level !== 'district') {
            const records = await Promise.all(nearby.map(feature => readReference(feature.properties.file).catch(() => null)));
            if (revision !== boundaryRevision) return;
            features = records.flatMap(record => record?.[level] ?? []).filter(feature => visible(feature.bbox));
        }
        source.setData({ ...emptyFeatures, features: level === 'district' ? [] : features });
        document.querySelector('#boundary-level').textContent = level === 'subcounty' ? 'Sub-county boundaries' : `${level[0].toUpperCase()}${level.slice(1)} boundaries`;
        const occupied = new Set();
        for (const feature of [...features].sort((a, b) => Number(b.properties.kind === 'district') - Number(a.properties.kind === 'district'))) {
            const { bbox: [w, s, e, n], properties } = feature;
            const west = Math.max(w, bounds.getWest());
            const east = Math.min(e, bounds.getEast());
            const south = Math.max(s, bounds.getSouth());
            const north = Math.min(n, bounds.getNorth());
            const center = [[0.5, 0.5], [0.25, 0.5], [0.75, 0.5], [0.5, 0.25], [0.5, 0.75]]
                .map(([x, y]) => [west + x * (east - west), south + y * (north - south)])
                .find(([x, y]) => containing([feature], x, y));
            if (!center) continue;
            const { x, y } = map.project(center);
            if (x < 35 || x > map.getCanvas().clientWidth - 35 || y < 45 || y > map.getCanvas().clientHeight - 25) continue;
            const cell = `${Math.floor(x / 110)},${Math.floor(y / 30)}`;
            if (occupied.has(cell)) continue;
            occupied.add(cell);
            const label = document.createElement('span');
            label.className = 'admin-map-label';
            label.textContent = properties.name;
            label.hidden = !document.querySelector('#settlements').checked;
            labelMarkers.push(new maplibregl.Marker({ element: label }).setLngLat(center).addTo(map));
        }
    }

    function playCalculation() {
        if (!audio || !document.querySelector('#measurement-sound').checked) return;
        for (const [index, frequency] of [180, 260, 390, 560].entries()) {
            const start = audio.currentTime + index * 0.07;
            const oscillator = audio.createOscillator();
            const gain = audio.createGain();
            oscillator.type = 'triangle';
            oscillator.frequency.value = frequency;
            gain.gain.setValueAtTime(0.035, start);
            gain.gain.exponentialRampToValueAtTime(0.001, start + 0.09);
            oscillator.connect(gain).connect(audio.destination);
            oscillator.start(start);
            oscillator.stop(start + 0.1);
        }
    }

    let measurementRevision = 0;
    function updateMeasurement() {
        const points = measurementPoints;
        const areaMode = measurement.value === 'area';
        const ring = points.length > 2 && areaMode ? [...points, points[0]] : points;
        const revision = ++measurementRevision;
        const feature = (type, coordinates) => ({ type: 'Feature', properties: {}, geometry: { type, coordinates } });
        const features = points.map(point => feature('Point', point));
        if (ring.length > 1) features.push(feature('LineString', ring));
        if (ring.length > points.length) features.push(feature('Polygon', [ring]));
        map.getSource('measurement').setData({ ...emptyFeatures, features });
        if (ring.length < 2) {
            measurementStatus.textContent = measurement.value ? 'Click the map to add measurement points.' : '';
            return;
        }
        let length = 0;
        let surface = 0;
        for (let index = 1; index < ring.length; index++) {
            const [x1, y1] = ring[index - 1];
            const [x2, y2] = ring[index];
            length += measure({ longitude: x1, latitude: y1 }, { longitude: x2, latitude: y2 }).distance;
            const delta = ((x2 - x1 + 540) % 360) - 180;
            surface += toRadians(delta) * (Math.sin(toRadians(y1)) + Math.sin(toRadians(y2)));
        }
        const area = Math.abs(surface) * 6371008.8 ** 2 / 2;
        const unit = (value, suffix) => `${value.toLocaleString(undefined, { maximumFractionDigits: 1 })} ${suffix}`;
        const label = factor => ring.length > points.length
            ? `Area ${unit(area * factor, 'm²')} · Perimeter ${unit(length * factor, 'm')}`
            : `Distance ${unit(length * factor, 'm')}`;
        if (reducedMotion) {
            measurementStatus.textContent = label(1);
            playCalculation();
            return;
        }
        const start = performance.now();
        const frame = time => {
            if (revision !== measurementRevision) return;
            const factor = Math.min(1, (time - start) / 380);
            measurementStatus.textContent = label(factor);
            if (factor < 1) requestAnimationFrame(frame);
            else playCalculation();
        };
        requestAnimationFrame(frame);
    }

    function drawNetwork() {
        const note = document.querySelector('#grid-note');
        if (!note.dataset.error) note.textContent = 'OSM · 16 Dec 2026 · incomplete coverage';
    }

    let shadingRequested = false;
    function loadShading() {
        if (shadingRequested) return;
        shadingRequested = true;
        if(typeof terrainGrid==='function'){
            terrainGrid().then(({heights})=>{
                if(!map.getLayer('satellite'))return;
                const canvas=document.createElement('canvas');
                canvas.width=1024;
                canvas.height=768;
                const ctx=canvas.getContext('2d');
                const pixels=ctx.createImageData(canvas.width,canvas.height);
                for(let row=0;row<canvas.height;row++){
                    for(let col=0;col<canvas.width;col++){
                        const i=row*4096+col*2+2049;
                        const k=(row*1024+col)*4;
                        const height=heights[i];
                        const light=Math.max(.46,Math.min(1.4,1+(heights[i+1]-heights[i-1]+heights[i+2048]-heights[i-2048])*.004));
                        const ratio=Math.min(1,Math.max(0,(height-590)/1000));
                        pixels.data[k]=(42+127*ratio)*light;
                        pixels.data[k+1]=(85+57*ratio)*light;
                        pixels.data[k+2]=(64+16*ratio)*light;
                        pixels.data[k+3]=255;
                    }
                }
                ctx.putImageData(pixels,0,0);
                const y=r=>Math.atan(Math.sinh(Math.PI*(1-2*r/512)))*180/Math.PI;
                const x=c=>c*360/512-180;
                map.addSource('regional-shade',{type:'image',url:canvas.toDataURL(),coordinates:[[x(299),y(249)],[x(307),y(249)],[x(307),y(255)],[x(299),y(255)]]});
                map.addLayer({id:'regional-shade',type:'raster',source:'regional-shade',paint:{'raster-opacity':0.84}},'satellite');
            }).catch(()=>{shadingRequested=false;});
        }
    }

    const applyMode = (nextMode, animate = true) => {
        mode = nextMode;
        const tilted = mode === 'tilted';
        if (tilted || !navigator.onLine) loadShading();
        map.setLayoutProperty('street', 'visibility', navigator.onLine && mode === 'street' ? 'visible' : 'none');
        map.setLayoutProperty('satellite', 'visibility', !navigator.onLine || mode === 'street' ? 'none' : 'visible');
        modeButtons.forEach(button => button.setAttribute('aria-pressed', button.dataset.mode === mode));
        const camera = { pitch: tilted ? 55 : 0, bearing: tilted ? -13 : 0 };
        if (animate) {
            map.easeTo({ ...camera, duration: reducedMotion ? 0 : 450 });
        } else {
            map.jumpTo(camera);
        }
    };

    window.addEventListener('offline', () => applyMode(mode, false));
    window.addEventListener('online', () => applyMode(mode, false));
    const focusPoint = (point, zoom = 16.5) => {
        const right = window.matchMedia('(min-width: 1100px)').matches && !inspector.hidden ? inspector.offsetWidth : 0;
        map.easeTo({
            center: coordinates(point), zoom,
            offset: [(map.getContainer().clientWidth - right) >= 570 ? -(map.getContainer().clientWidth - right) * .16 : 0, 0],
            padding: { left: 0, right, top: 0, bottom: 0 },
            duration: reducedMotion ? 0 : 580,
        });
    };

    const toggleInspector = open => {
        inspector.hidden = !open;
        showInspector.hidden = open;
    };
    document.querySelector('#close-inspector').addEventListener('click', () => {
        toggleInspector(false);
        showInspector.focus();
    });
    showInspector.addEventListener('click', () => {
        toggleInspector(true);
        document.querySelector('#close-inspector').focus();
    });

    async function inspectPoint(longitude, latitude) {
        const revision = ++filterRevision;
        lookupRequest = revision;
        map.searchPin?.remove();
        const summary=document.querySelector('#area-result');
        summary.textContent='Checking selected point…';
        toggleInspector(true);
        const result = document.querySelector('#map-selection');
        result.hidden = false;
        const hint = document.querySelector('#coordinate-hint');
        if (hint) hint.hidden = true;
        const coordinateLabel = document.createElement('strong');
        lastPoint={latitude,longitude};
        coordinateLabel.textContent='Selected point · WGS84 Lat '+latitude.toFixed(7)+' · Lon '+longitude.toFixed(7)+' | Arc 1960 / 36N '+gridLabel(longitude,latitude);
        const message = document.createElement('small');
        message.textContent = 'Looking up administrative boundaries…';
        const copy = document.createElement('button');
        copy.className = 'button';
        copy.type = 'button';
        copy.textContent = 'Copy coordinates';
        copy.hidden = !navigator.clipboard;
        copy.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(format.value==='utm' && arcGrid(longitude,latitude)?arcGrid(longitude,latitude).map(v=>v.toFixed(2)).join(', '):`${latitude.toFixed(7)}, ${longitude.toFixed(7)}`);
                copy.textContent = 'Copied';
            } catch {
                copy.textContent = 'Copy unavailable';
            }
        });
        const distance=document.createElement('small');
        distance.textContent=nearestReference(map,longitude,latitude);
        if(navigator.onLine && longitude>=30&&longitude<=36&&latitude>=1&&latitude<=5){
            fetch('/workspace/nearest',{method:'POST',headers:{
                Accept:'application/json','Content-Type':'application/json',
                'X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content
            },body:JSON.stringify({longitude,latitude})})
            .then(response=>response.ok?response.json():null)
            .then(data=>{
                if(data?.line && lookupRequest===revision && !distance.textContent.startsWith('No operational')){
                    distance.textContent='PostGIS · 2023 line · '+data.line.id+' · '+Math.round(data.line.metres).toLocaleString()+' m';
                }
            }).catch(()=>{});
        }
        result.replaceChildren(coordinateLabel, message, distance, copy);

        lookupMarker?.remove();
        const pin = document.createElement('span');
        pin.className = 'map-marker lookup-pin';
        pin.dataset.mapSymbol='lookup';
        pin.style.backgroundColor=powerKey.colour('lookup');
        pin.addEventListener('click', event => {
            event.stopPropagation();
            focusPoint({ longitude, latitude }, Math.max(map.getZoom(), 13.5));
            showCloseup([longitude, latitude]);
        });
        lookupMarker = new maplibregl.Marker({ element: pin, anchor: 'bottom' }).setLngLat([longitude, latitude]).addTo(map);
        focusPoint({ longitude, latitude }, Math.max(map.getZoom(), 13.5));
        showCloseup([longitude, latitude]);

        try {
            await listDistricts;
            if (!districts.length) throw new Error('Boundary data unavailable');
            const feature = containing(districts, longitude, latitude);
            const record = feature ? await readReference(feature.properties.file) : null;
            if(feature && map.earnCoverage?.[feature.properties.name]===0) distance.textContent='No operational line recorded in this area in 2023';
            if (lookupRequest !== revision || filterRevision !== revision) return;
            map.setFilter('selected-district', ['==', ['get', 'file'], feature?.properties.file ?? '']);
            const values = { district: feature?.properties.name ?? '', county: '', subcounty: '', parish: '', village: '' };
            districtPlaces = record?.places ?? [];
            if (!record) {
                refreshFilters(0, values);
                summary.textContent = message.textContent = 'Outside the Northern Uganda boundary reference.';
                return;
            }
            for (const level of ['county', 'subcounty', 'parish']) {
                values[level] = containing(record[level], longitude, latitude)?.properties.name ?? '';
            }
            const matchingParish = record.places.filter(place => place.parish === values.parish && values.parish);
            if (matchingParish.length === 1) {
                values.county ||= matchingParish[0].county;
                values.subcounty ||= matchingParish[0].subcounty;
            }
            refreshFilters(0, values);
            summary.textContent='Selected point · '+Object.values(values).filter(Boolean).join(' › ');
            message.textContent = Object.values(values).filter(Boolean).join(' › ') +
                (values.parish ? ' · Choose the village from the available options.' : ' · No parish boundary matched this point.');
        } catch (error) {
            if (lookupRequest === revision && filterRevision === revision) summary.textContent = message.textContent = 'Location lookup unavailable. The coordinates are shown above.';
        }
    }

    map.on('error', event => {
        if (event.sourceId === 'grid-reference') {
            document.querySelector('#grid-note').textContent = 'The public grid layer is temporarily unavailable.';
        }
        if (event.sourceId === 'street' && mode === 'street') {
            fallback.textContent = 'The street basemap is temporarily unavailable.';
            fallback.hidden = false;
        }
    });

    document.querySelector('#location-filters').addEventListener('submit', event => {
        if (event.submitter?.getAttribute('aria-label') !== 'Search map' && document.activeElement.id !== 'map-search') return;
        const search = document.querySelector('#map-search');
        const pair = search.value.trim().match(/^([+-]?\d+(?:\.\d+)?)\s*,\s*([+-]?\d+(?:\.\d+)?)$/);
        if (!pair) {
            const query = search.value.trim().toLowerCase();
            const match = query && map.earnPlaces?.find(p => p[3].toLowerCase() === query);
            if (match) {
                event.preventDefault();
                inspectPoint(match[0], match[1]);
            }
            return;
        }
        event.preventDefault();
        let [, latitude, longitude] = pair.map(Number);
        if(format.value==='utm'){
            const location=fromArc(latitude,longitude);
            if(!location){
                search.setCustomValidity('Enter Arc 1960 / UTM 36N easting, northing in metres for northern Uganda.');
                search.reportValidity();return;
            }
            [longitude,latitude]=location;
        }
        if (Math.abs(latitude) > 90 || Math.abs(longitude) > 180) {
            search.setCustomValidity('Enter latitude from −90 to 90 and longitude from −180 to 180.');
            search.reportValidity();
            return;
        }
        if (mapReady) inspectPoint(longitude, latitude);
        else map.once('load', () => inspectPoint(longitude, latitude));
    });
    document.querySelector('#map-search').addEventListener('input', event => event.target.setCustomValidity(''));

    // Bind local layers and live routes as soon as the style is ready.
    // An unreachable remote imagery service must not delay GPS tracking.
    map.once('style.load', () => {
        mapReady = true;
        if (pendingPosition) requestAnimationFrame(() => {
            if (pendingPosition) inspectPoint(...pendingPosition);
            pendingPosition = null;
        });
        map.fieldLayers={...workspace.layers,reports:[],routes:[]};
        setupLinePlanner(map);
        setupAgencyMap(map);
        setupFieldRoutes(map);
        setupEarth(map);
        setupAtlas(map, inspectPoint, () => toggleInspector(false));
        fallback.hidden = true;
        drawRuler();
        map.on('moveend', drawNetwork);
        map.on('moveend', drawBoundaries);
        drawBoundaries();
        measurement.disabled = false;
        measurement.addEventListener('change', () => {
            measurementPoints = [];
            updateMeasurement();
        });
        document.querySelector('#clear-measurement').addEventListener('click', () => {
            measurementPoints = [];
            updateMeasurement();
        });
        document.querySelector('#measurement-sound').addEventListener('change', event => {
            if (event.target.checked && window.AudioContext) {
                audio ??= new AudioContext();
                audio.resume().catch(() => {});
            }
        });
        const fieldPins = [];
        window.addEventListener('survey-points', ({detail}) => {
            fieldPins.splice(0).forEach(pin=>pin.remove());
            for(const {number,xy} of detail) {
                const element=document.createElement('span');
                element.className='capture-marker draft-fix';
                element.dataset.mapSymbol='draft-fix';
                element.hidden=!document.querySelector('[data-map-layer="reports"]').checked;
                element.textContent='P'+number;
                fieldPins.push(new maplibregl.Marker({element}).setLngLat(xy).addTo(map));
            }
        });
        window.addEventListener('field-position', ({detail})=>inspectPoint(detail.longitude,detail.latitude));
        window.dispatchEvent(new Event('survey-map-ready'));

        readReference('districts').then(data => map.getSource('northern-units').setData(data)).catch(() => {});
        const showNorth = animate => readReference('region').then(data => {
            const [west, south, east, north] = data.features[0].bbox;
            map.fitBounds([[west, south], [east, north]], { padding: 35, duration: animate && !reducedMotion ? 700 : 0 });
        }).catch(() => map.easeTo({ center: defaultCenter, zoom: 7.7 }));
        modeButtons.forEach(button => {
            button.disabled = false;
            button.addEventListener('click', () => {
                fallback.hidden = true;
                applyMode(button.dataset.mode);
            });
        });
        overview.disabled = false;
        overview.addEventListener('click', () => {
            lookupMarker?.remove();
            preview.hidden = true;
            document.querySelector('#closeup-connector').removeAttribute('points');
            map.setFilter('selected-district', ['==', ['get', 'file'], '']);
            showNorth(true);
        });
        map.on('click', event => {
            if (event.originalEvent.target.closest('.maplibregl-marker,.maplibregl-popup')) return;
            if(map.addProposedVertex?.(event.lngLat))return;
            const { lng, lat } = event.lngLat.wrap();
            if (measurement.value) {
                measurementPoints.push([lng, lat]);
                updateMeasurement();
                return;
            }
            if(map.getLayer('queue-points') && map.queryRenderedFeatures(event.point,{layers:['queue-points']}).length)return;
            if(map.inspectPower?.(event)) return;
            inspectPoint(lng, lat);
        });
        const areaLabels = workspace.locations.map(location => {
            const label = document.createElement('span');
            label.className = 'map-area-label';
            new maplibregl.Marker({ element: label, anchor: 'top', offset: [0, 8] }).setLngLat(location.center).addTo(map);
            return { label, location };
        });
        const refreshLabels = () => {
            const field = map.getZoom() < 10.5 ? 'district' : 'village';
            const names = new Set();
            for (const { label, location } of areaLabels) {
                const name = location[field];
                label.textContent = name;
                label.hidden = !document.querySelector('#settlements').checked || names.has(name);
                names.add(name);
            }
        };
        document.querySelector('#settlements').addEventListener('change',refreshLabels);
        map.on('zoom', refreshLabels);
        refreshLabels();

        // Keep a single GPU layer for large queues instead of thousands of DOM markers.
        if(workspace.reports.length>250){
            for(const r of workspace.reports)if(!r.selected && r.points.length)map.fieldLayers.reports.push([...coordinates(r.points[0]),powerKey.report(r.status)]);
            const features=[];
            workspace.reports.forEach((report,index)=>{
                if(!report.selected && report.points.length) features.push({type:'Feature',properties:{index,status:report.status},
                    geometry:{type:'Point',coordinates:coordinates(report.points[0])}});
            });
            map.addSource('queue-points',{type:'geojson',data:{type:'FeatureCollection',features}});
            map.addLayer({id:'queue-points',type:'circle',source:'queue-points',paint:{
                'circle-radius':['interpolate',['linear'],['zoom'],6,3,14,8],
                'circle-color':powerKey.reportPaint(),
                'circle-stroke-color':'white','circle-stroke-width':1
            }});
            map.on('click','queue-points',event=>{
                if(measurement.value)return;
                const chosen = workspace.reports[event.features[0].properties.index];
                focusPoint(chosen.points[0]);
                showCloseup(coordinates(chosen.points[0]), chosen.points);
                const list=document.createElement('div');
                list.style.cssText='max-height:180px;overflow:auto';
                for(const f of event.features){
                    const item=workspace.reports[f.properties.index];
                    const a=document.createElement('a');
                    a.textContent=item.title;
                    a.href=item.url;
                    a.style.display='block';
                    list.append(a);
                }
                new maplibregl.Popup().setLngLat(event.lngLat).setDOMContent(list).addTo(map);
            });
        }else workspace.reports.filter(report => !report.selected).forEach(report => {
            const marker = document.createElement('a');
            marker.href = report.url;
            marker.className = `map-marker ${report.status}`;
            marker.dataset.mapSymbol=powerKey.report(report.status);
            marker.style.backgroundColor=powerKey.colour(marker.dataset.mapSymbol);
            marker.setAttribute('role', 'link');
            marker.setAttribute('aria-label', report.title);
            if(!report.points.length)return;
            map.fieldLayers.reports.push([...coordinates(report.points[0]),powerKey.report(report.status)]);
            markers.push(new maplibregl.Marker({ element: marker, anchor: 'bottom' })
                .setLngLat(coordinates(report.points[0]))
                .addTo(map));
            marker.addEventListener('click', event => {
                event.stopPropagation();
                if (event.ctrlKey || event.metaKey || event.shiftKey || measurement.value) return;
                event.preventDefault();
                const point = report.points[0];
                focusPoint(point);
                showCloseup(coordinates(point), report.points);
                const link = document.createElement('a');
                link.href = report.url;
                link.textContent = report.title + ' →';
                new maplibregl.Popup({offset: 28}).setLngLat(coordinates(point)).setDOMContent(link).addTo(map);
            });
        });

        layerControls.forEach(control => {
            if (control.hasAttribute('data-network')) {
                const kind = control.dataset.mapLayer === 'distribution' ? 'Distribution' : 'Proposed';
                control.disabled = !(workspace.layers.network?.features || []).some(f=>f.properties.kind===kind);
                if(control.disabled)control.closest('label').append(' · no visible records');
            } else {
                control.disabled = false;
                if(control.dataset.mapLayer==='reports' && !workspace.reports.length && !document.querySelector('#capture-points')){
                    control.closest('label').append(' · none in this view');
                }
            }
            const applyVisibility = () => {
                const group = control.dataset.mapLayer;
                const visible = control.checked ? 'visible' : 'none';
                if (group === 'areas') {
                    ['area-fill', 'area-outline'].forEach(id => map.setLayoutProperty(id, 'visibility', visible));
                    refreshLabels();
                } else if (group === 'reports') {
                    if(map.getLayer('queue-points'))map.setLayoutProperty('queue-points','visibility',visible);
                    fieldPins.forEach(pin=>pin.getElement().hidden=!control.checked);
                    markers.forEach(marker => { marker.getElement().hidden = !control.checked; });
                    if (map.getLayer('collection-path')) map.setLayoutProperty('collection-path', 'visibility', visible);
                } else {
                    if (map.getLayer(group)) map.setLayoutProperty(group, 'visibility', visible);
                    if (group === 'grid-reference') drawNetwork();
                    if (group === 'boundaries') {
                        map.setLayoutProperty('local-boundaries','visibility',visible);
                        map.setLayoutProperty('selected-district', 'visibility', visible);
                        drawBoundaries();
                    }
                }
                if(group==='reports' && !control.checked) {
                    preview.hidden=true;
                    document.querySelector('#closeup-connector')?.removeAttribute('points');
                }
                if (map.getLayer('nearest-grid')) {
                    const show = ['distribution', 'reports'].every(layer =>
                        document.querySelector(`[data-map-layer="${layer}"]`).checked);
                    map.setLayoutProperty('nearest-grid', 'visibility', show ? 'visible' : 'none');
                }
            };
            control.addEventListener('change', applyVisibility);
            applyVisibility();
        });

        const reportsControl=document.querySelector('[data-map-layer="reports"]');
        document.querySelector('#settlements').addEventListener('change',drawBoundaries);
        const syncReports=()=>reportsControl.dispatchEvent(new Event('change'));
        window.dispatchEvent(new Event('field-layer-status'));
        if (selected.length === 0) {
            if(!filterFields.some(f=>f.value)&&!searchBox.value.trim())showNorth(false);
            else locateFilters(map,filterFields,initialLocations,districts,listDistricts,readReference,searchBox,inspector).catch(()=>{document.querySelector('#area-result').textContent='Area lookup failed. Refresh the reference data.';});
            return;
        }

        applyMode(mode, false);
        if (workspace.nearest) {
            map.addSource('nearest-grid', {
                type: 'geojson',
                data: { type: 'LineString', coordinates: [coordinates(selected[0]), workspace.nearest.point] },
            });
            map.addLayer({ id: 'nearest-grid', source: 'nearest-grid', type: 'line',
                layout: { visibility: 'none' },
                paint: { 'line-color': powerKey.colour('nearest-grid'), 'line-width': 2, 'line-dasharray': [2, 2] } });
        }
        selected.forEach((point, index) => {
            const marker = document.createElement('button');
            marker.type = 'button';
            marker.className = 'capture-marker';
            marker.dataset.mapSymbol='waypoint';
            marker.textContent = `P${index + 1}`;
            marker.addEventListener('click', event => {
                event.stopPropagation();
                focusPoint(point, Math.max(map.getZoom(), 15));
                showCloseup(coordinates(point), selected);
            });
            map.fieldLayers.reports.push([...coordinates(point),'waypoint']);
            markers.push(new maplibregl.Marker({ element: marker }).setLngLat(coordinates(point)).addTo(map));
        });
        syncReports();
        if(!workspace.overview) {
            focusPoint(selected[0]);
            showCloseup(coordinates(selected[0]), selected);
        } else {
            showNorth(false);
        }

        if (selected.length < 2) {
            return;
        }

        map.addSource('collection-path', {
            type: 'geojson',
            data: { type: 'Feature', properties: {}, geometry: { type: 'LineString', coordinates: selected.map(coordinates) } },
        });
        map.addLayer({ id: 'collection-path', source: 'collection-path', type: 'line', paint: { 'line-color': powerKey.colour('collection-path'), 'line-width': 3 } });

        syncReports();
        const playButton = document.querySelector('#playback');
        const speed = document.querySelector('#playback-speed');
        const playbackStatus = document.querySelector('#playback-status');
        let playbackTimer;
        let playing = false;

        const stop = () => {
            clearTimeout(playbackTimer);
            playing = false;
            playButton.textContent = 'Play collection sequence';
        };
        const advance = index => {
            if(!reportsControl.checked){stop();return;}
            focusPoint(selected[index]);
            showCloseup(coordinates(selected[index]), selected);
            playbackStatus.textContent = `Point ${index + 1} of ${selected.length}`;
            playbackTimer = setTimeout(() => {
                if (index + 1 < selected.length) {
                    advance(index + 1);
                } else {
                    stop();
                    playbackStatus.textContent = 'Playback complete';
                }
            }, 1400 / Number(speed.value));
        };
        reportsControl.addEventListener('change',()=>{
            playButton.disabled=!reportsControl.checked;
            if(!reportsControl.checked)stop();
        });
        playButton.disabled = !reportsControl.checked;
        playButton.addEventListener('click', () => {
            if (playing) {
                stop();
                playbackStatus.textContent = 'Playback stopped';
                return;
            }
            playing = true;
            playButton.textContent = 'Stop playback';
            advance(0);
        });
    });
}

if (!['reports','settings','geodatabase'].includes(workspacePanel?.dataset.section)) {
    enableLocation();
    setupMap();
}
drawOverview();

if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    for (const counter of document.querySelectorAll('[data-count-up]')) {
        const value = Number(counter.textContent);
        if (value < 2) continue;
        const start = performance.now();
        const frame = time => {
            const progress = Math.min(1, (time - start) / 500);
            counter.textContent = Math.round(value * (1 - (1 - progress) ** 3)).toLocaleString();
            if (progress < 1) requestAnimationFrame(frame);
        };
        requestAnimationFrame(frame);
    }
}

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}

const captureForm = document.querySelector('#capture form');
if (captureForm) {
    const status = document.querySelector('#gps-status');
    const owner = captureForm.dataset.owner;
    const database = new Promise((resolve,reject)=>{
        const open=indexedDB.open('earn-capture',1);
        open.onupgradeneeded=()=>open.result.createObjectStore('outbox',{keyPath:'id'}).createIndex('owner','owner');
        open.onsuccess=()=>resolve(open.result);
        open.onerror=()=>reject(open.error);
    });
    async function transaction(callback) {
        const db=await database;
        return new Promise((resolve,reject)=>{
            const tx=db.transaction('outbox','readwrite');
            const result=callback(tx.objectStore('outbox'));
            tx.oncomplete=()=>resolve(result.result);
            tx.onabort=()=>reject(tx.error);
        });
    }
    let sending=false;
    async function syncQueue(){
        if(sending || !navigator.onLine)return;
        sending=true;
        try {
            const rows=await transaction(s=>s.index('owner').getAll(owner));
            for(const row of rows){
                if(!/^\/reports(?:\/[0-9a-f-]{36}\/resubmit)?$/.test(row.path))continue;
                const body=new FormData();
                for(const [key,value] of row.fields)body.append(key,value);
                body.set('_token',captureForm.elements.namedItem('_token').value);
                body.set('offline_id',row.id);
                const response=await fetch(row.path,{method:'POST',body,credentials:'same-origin',redirect:'error',headers:{Accept:'application/json'}});
                if(!response.ok || (await response.json()).received!==row.id)throw Error();
                await transaction(s=>s.delete(row.id));
                status.textContent='Offline report received.';
            }
        }catch{
            status.textContent='Could not confirm sync. Saved reports remain on this device. Check sign-in and connection.';
        }finally{sending=false;}
    }
    captureForm.addEventListener('submit',async event=>{
        if(navigator.onLine)return;
        event.preventDefault();
        try{
            const fields=[...new FormData(captureForm)].filter(([key])=>key!=='_token');
            const photo=fields.find(([key])=>key==='photo')?.[1];
            if(photo?.size>2097152){
                status.textContent='Choose a photo up to 2 MB.';
                return;
            }
            const row={id:crypto.randomUUID(),owner,fields,path:new URL(captureForm.action).pathname};
            await transaction(s=>s.add(row));
            status.textContent='Report saved on this device. Sync resumes when connected.';
            captureForm.reset();
            syncQueue();
        }catch{
            status.textContent='Could not save. Leave this page open and check available storage.';
        }
    });
    window.addEventListener('online',syncQueue);
    syncQueue();
}

function setupFieldRoutes(map) {
    const toggle = document.querySelector('#route-toggle');
    if (!toggle) return;
    const controls = document.querySelector('#route-controls');
    const list = document.querySelector('#route-list');
    const play = document.querySelector('#route-play');
    const status = document.querySelector('#route-status');
    const marker = new maplibregl.Marker({color:powerKey.colour('route-fix')});
    marker.getElement().dataset.mapSymbol='route-fix';
    const empty = {type:'FeatureCollection',features:[]};
    map.addSource('fix-accuracy',{type:'geojson',data:empty});
    map.addLayer({id:'fix-accuracy',type:'fill',source:'fix-accuracy',
        paint:{'fill-color':powerKey.colour('fix-accuracy'),'fill-opacity':0.22,'fill-outline-color':'#ffa820'}});
    map.addSource('field-route',{type:'geojson',data:empty});
    map.addLayer({id:'field-route',type:'line',source:'field-route',
        paint:{'line-color':powerKey.colour('field-route'),'line-width':4}});
    let trips = new Map(), timer, replay, request;
    function clear() {
        clearInterval(replay);
        replay = null;
        play.textContent = 'Replay';
        marker.remove();
        map.getSource('field-route').setData(empty);
        map.getSource('fix-accuracy').setData(empty);
    }
    function draw(focus) {
        clear();
        const points = trips.get(list.value) || [];
        play.disabled = points.length < 2;
        if (!points.length) {
            status.textContent = 'No recent routes';
            return;
        }
        const coords = points.map(p => [+p.longitude,+p.latitude]);
        if (coords.length > 1) map.getSource('field-route').setData({
            type:'Feature',properties:{},geometry:{type:'LineString',coordinates:coords}
        });
        if (focus) map.fitBounds(coords.reduce((b,c)=>b.extend(c),new maplibregl.LngLatBounds()),{padding:65,maxZoom:16});
        function show(i) {
            const [lng,lat] = coords[i], metres=Number(points[i].accuracy);
            const ring=[];
            for(let n=0;n<64;n++){
                const angle=n*Math.PI/32;
                ring.push([lng+metres*Math.cos(angle)/(111320*Math.max(.001,Math.cos(lat*Math.PI/180))),
                    lat+metres*Math.sin(angle)/110574]);
            }
            ring.push(ring[0]);
            map.getSource('fix-accuracy').setData({type:'Feature',properties:{},
                geometry:{type:'Polygon',coordinates:[ring]}});
            marker.setLngLat(coords[i]).addTo(map);
            const warning=metres>25?' · Low precision. Recheck outdoors before mapping equipment.':'';
            status.textContent = new Date(points[i].captured_at).toLocaleString() + ' · ±' + Math.ceil(metres) + ' m' + warning;
        }
        show(points.length-1);
        play.onclick = () => {
            if (replay) return draw(false);
            let i=0;
            play.textContent='Stop';
            show(i);
            replay=setInterval(()=>{
                show(++i);
                if(i===points.length-1) draw(false);
            },350);
        };
    }
    async function refresh(focus) {
        if (replay || request || document.hidden) return;
        const controller = new AbortController();
        request = controller;
        try {
            const response = await fetch('/workspace/tracks',{cache:'no-store',signal:controller.signal,headers:{Accept:'application/json'}});
            if (!response.ok) throw Error();
            const {points} = await response.json();
            if(controller.signal.aborted || replay) return;
            const previous = list.value;
            trips = new Map();
            for(const p of points) {
                if(!trips.has(p.trip)) trips.set(p.trip,[]);
                trips.get(p.trip).push(p);
            }
            list.replaceChildren();
            for(const [id,route] of trips) {
                route.reverse();
                list.add(new Option('Route '+id.slice(0,8)+' · '+route.length,id));
            }
            if(trips.has(previous)) list.value=previous;
            draw(focus || previous!==list.value);
        } catch {
            if(controller.signal.aborted) return;
            clear();
            trips.clear();
            list.replaceChildren();
            play.disabled=true;
            status.textContent='Routes unavailable';
        } finally {
            if(request===controller) request=null;
        }
    }
    let socket, wake;
    const connection=document.querySelector('#route-connection');
    function notify(){
        if(!toggle.checked)return;
        clearTimeout(wake);
        wake=setTimeout(()=>refresh(false),250);
    }
    function polling(){
        connection.textContent='Checking every 15 seconds';
        clearInterval(timer);
        if(toggle.checked)timer=setInterval(notify,15000);
    }
    function subscribe(){
        polling();
        if(!window.Pusher || !controls.dataset.key)return;
        const port=Number(controls.dataset.port);
        socket=new Pusher(controls.dataset.key,{
            cluster:'mt1',wsHost:location.hostname,wsPort:port,wssPort:port,
            forceTLS:location.protocol==='https:',enabledTransports:['ws','wss'],disableStats:true,
            channelAuthorization:{endpoint:'/broadcasting/auth',transport:'ajax',
                headers:{'X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content,Accept:'application/json'}}
        });
        const channel=socket.subscribe('private-field-tracks');
        channel.bind('fixes.changed',notify);
        channel.bind('pusher:subscription_succeeded',()=>{
            if(!toggle.checked)return;
            connection.textContent='Live · connected';
            clearInterval(timer);
            timer=setInterval(notify,60000);
            notify();
        });
        socket.connection.bind('state_change',({current})=>{if(current!=='connected')polling();});
        channel.bind('pusher:subscription_error',polling);
    }
    window.addEventListener('online',notify);
    document.addEventListener('visibilitychange',notify);
    list.onchange=()=>draw(true);
    toggle.onchange=()=>{
        clearInterval(timer);
        clearTimeout(wake);
        socket?.disconnect();
        socket=null;
        request?.abort();
        request=null;
        clear();
        controls.hidden=!toggle.checked;
        trips.clear();
        list.replaceChildren();
        play.disabled=true;
        play.onclick=null;
        status.textContent='';
        if(toggle.checked) {
            refresh(true);
            subscribe();
        }
    };
}
