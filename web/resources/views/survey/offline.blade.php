<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>EARN Electrification Portal · Northern Uganda field map</title>
<link rel="stylesheet" href="/maplibre/maplibre-gl.css">
<script defer src="/maplibre/maplibre-gl.js"></script><script defer src="/globe.js"></script><script defer src="/grid.js"></script><script defer src="/atlas.js"></script>
<style>
body{margin:0;font:14px system-ui;background:#092a33;color:white;display:flex;flex-direction:column;height:100dvh}
header,footer{padding:10px 15px;display:flex;gap:10px;align-items:center;flex-wrap:wrap}
#offline-atlas{flex:1}a{color:#8df5d5}select,input,button{padding:7px;border-radius:6px;border:none;max-width:210px}
.maplibregl-popup{color:#123}footer{font-size:12px}#atlas-info{font-weight:bold}
</style></head><body>
<header><strong>EARN Electrification Portal · Northern Uganda</strong><select id="unit" aria-label="District or city"><option value="">All areas</option></select>
<input id="place" placeholder="Find a place" aria-label="Find a place"><select id="places" aria-label="Matching locations" size="2"></select>
<label><input type="checkbox" checked data-map-layer="boundaries">Boundaries</label><label><input type="checkbox" checked id="grid-sites">Power sites</label><button type="button" id="layer-master">Show all layers</button><button id="gps">My location</button><button type="button" class="button" id="globe-view">3D terrain</button><button type="button" class="button" id="all-lines">Show all power lines</button><label><input type="checkbox" checked data-map-layer="grid-reference">Electricity</label>
<label><input type="checkbox" id="distribution-2023" checked>Distribution 2023</label>
<label><input type="checkbox" id="projects-2023">Plans 2023</label>
<label><input type="checkbox" checked id="settlements">Places</label><a href="/workspace">Workspace</a></header>
<div id="offline-atlas"></div>
<footer><span id="area-grid"></span><span role="status" id="atlas-info">Tap for coordinates and administrative areas</span>
<span>400 kV blue · 220 black · 132 magenta · 33 green · 11 lime · other yellow · unknown white · proposed violet · construction cyan</span>
<a href="/map-data/north/electricity-register.csv" download>Reference line lengths by district (CSV)</a> <a href="https://energydata.info/dataset/distribution-lines-2023">GIZ / Uganda ESGWG · 2023 CC BY 4.0 · clipped and reprojected</a> <a href="https://www.openstreetmap.org/copyright">© OpenStreetMap contributors · ODbL</a>16 Dec 2026 · Reference only</footer></body></html>
