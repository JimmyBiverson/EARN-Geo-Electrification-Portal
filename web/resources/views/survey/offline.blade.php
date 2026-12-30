<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>EARN Electrification Portal · Northern Uganda field map</title>
<link rel="stylesheet" href="/maplibre/maplibre-gl.css">
<script defer src="/maplibre/maplibre-gl.js"></script><script defer src="/globe.js?v={{ filemtime(public_path('globe.js')) }}"></script><script defer src="/grid.js"></script><script defer src="/atlas.js?v={{ filemtime(public_path('atlas.js')) }}"></script>
<style>
body{margin:0;font:14px system-ui;background:#092a33;color:white;display:flex;flex-direction:column;height:100dvh}
header,footer{padding:10px 15px;display:flex;gap:10px;align-items:center;flex-wrap:wrap}
#offline-atlas{flex:1}a{color:#8df5d5}select,input,button{padding:7px;border-radius:6px;border:none;max-width:210px}
.maplibregl-popup{color:#123}footer{font-size:12px}#atlas-info{font-weight:bold}

/* Draw symbols on a dark backing so white and pale routes stay visible. */
.power-key {
    background:#123443;color:#f4fcff;display:grid;gap:7px 10px;
    grid-template-columns:repeat(auto-fit,minmax(min(132px,100%),1fr));
    border-radius:9px;padding:11px 12px;font:500 12px/1.35 system-ui;
    margin-block:9px;max-width:100%;text-align:left;
}
.power-key strong{grid-column:1/-1;font-size:12px;color:#c5f9f2}
.power-key span{display:flex;align-items:center;gap:8px;overflow-wrap:anywhere;color:#fff}
.power-key i{display:inline-block;width:25px;flex:0 0 25px;background:#607581;border-radius:4px;height:16px;position:relative}
.power-key i:after{content:'';position:absolute;top:6px;left:2px;width:21px;border-top:4px solid var(--ink)}
.power-key .key-dash:after{border-top-style:dashed}
.power-key :is(.key-point,.key-area,.key-square):after{top:2px;left:6px;width:11px;height:11px;border-radius:50%;border:1px solid #132c36;background:var(--ink)}
.power-key .key-square:after{border-radius:3px;border-color:white}
.power-key .key-area:after{border-radius:2px;background:color-mix(in srgb,var(--ink) 25%,transparent);border:2px solid var(--ink);width:18px;height:9px;left:2px}
.terrain-key{font-size:13px;max-width:100%;cursor:pointer}
.terrain-key[open]{flex:1 0 100%}
.terrain-key .power-key{overflow-y:auto;max-height:22dvh}

header{max-height:42dvh;overflow-y:auto}
footer{max-height:22dvh;overflow-y:auto}
.offline-key[open]{flex:1 1 100%}
.offline-key summary{cursor:pointer}
</style></head><body>
<header><strong>EARN Electrification Portal · Northern Uganda</strong><select id="unit" aria-label="District or city"><option value="">All areas</option></select>
<input id="place" placeholder="Find a place" aria-label="Find a place"><select id="places" aria-label="Matching locations" size="2"></select>
<label><input type="checkbox" checked data-map-layer="boundaries">Boundaries</label><label><input type="checkbox" checked id="grid-sites">Power sites</label><button type="button" id="layer-master">Show all layers</button><button id="gps">My location</button><button type="button" class="button" id="globe-view">3D terrain</button><button type="button" class="button" id="all-lines">Show all power lines</button><label><input type="checkbox" checked data-map-layer="grid-reference">Electricity</label>
<label><input type="checkbox" id="distribution-2023" checked>Distribution 2023</label>
<label><input type="checkbox" id="projects-2023">Plans 2023</label>
<label><input type="checkbox" checked id="settlements">Places</label><a href="/workspace">Workspace</a><details class="offline-key"><summary>Map key</summary><div class="power-key" data-map-key></div></details></header>
<div id="offline-atlas"></div>
<footer><span id="area-grid"></span><span role="status" id="atlas-info">Tap for coordinates and administrative areas</span>

<a href="/map-data/north/electricity-register.csv" download>Reference line lengths by district (CSV)</a> <a href="https://energydata.info/dataset/distribution-lines-2023">GIZ / Uganda ESGWG · 2023 CC BY 4.0 · clipped and reprojected</a> <a href="https://www.openstreetmap.org/copyright">© OpenStreetMap contributors · ODbL</a>16 Dec 2026 · Reference only</footer></body></html>
