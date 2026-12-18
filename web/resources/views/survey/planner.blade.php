<details id="line-planner" class="line-planner">
    <summary>Plan electricity lines</summary>
    <label><input type="checkbox" checked id="show-proposals"> Show saved proposals</label>
    <label>Line<select id="plan-list"><option value="">New proposed line</option></select></label>
    <label>Name<input id="plan-name" maxlength="120" placeholder="Route name"></label>
    <label>Voltage<select id="plan-volts">
        @foreach([33000,11000,415,240,66000,132000,220000,400000] as $v)
        <option value="{{ $v }}">{{ $v>=1000?($v/1000).' kV':$v.' V' }}</option>
        @endforeach
    </select></label>
    <label>Coordinates<select id="plan-mode"><option value="geo">WGS84 · Latitude, longitude</option><option value="utm">Arc 1960 / 36N · Easting, northing</option></select></label>
    <textarea id="plan-vertices" aria-label="Line vertices" rows="4" placeholder="One coordinate pair per line"></textarea>
    <div class="plan-actions"><button type="button" class="button" id="plan-apply">Plot coordinates</button><button type="button" id="plan-draw" class="button">Draw on map</button><button type="button" class="button" id="plan-undo">Undo point</button></div>
    <small>Click to add points. Drag numbered pins to adjust them. Use at least two points.</small>
    <button type="button" class="button primary" id="plan-save">Save proposal</button>
    <output id="plan-status" role="status"></output>
</details>