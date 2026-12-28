<section id="capture" class="card capture">
    <header class="card-heading"><h2>{{ $draft ? 'Correct and resubmit report' : 'Capture a field report' }}</h2></header>
    <form enctype="multipart/form-data" data-owner="{{ $user->id }}" action="{{ $draft ? route('reports.resubmit', $draft) : route('reports.store') }}" method="post" class="stack">
        @csrf
        @if($draft) @method('PATCH') @endif
        <div class="capture-grid">
            <label>Report title <input name="title" value="{{ old('title', $draft?->title) }}" maxlength="160" required></label>
            <label>Location
                <select name="location_code" required>
                    <option value="">Select a village</option>
                    @foreach($locations as $code => $location)
                        <option value="{{ $code }}" @selected(old('location_code', $draft?->location_code) === $code)>{{ $location['village'] }} · {{ $location['parish'] }} · {{ $location['subcounty'] }} · {{ $location['district'] }}</option>
                    @endforeach
                </select>
            </label>
            <label>User category
                <select name="user_category" required>
                    <option value="">Select category</option>
                    @foreach(['Household cluster','Trading centre','Public institution','Productive-use site','Water pumping station'] as $category)
                        <option value="{{ $category }}" @selected(old('user_category', $draft?->user_category) === $category)>{{ $category }}</option>
                    @endforeach
                </select>
            </label>
            <label>Estimated scale
                <input name="estimated_scale" type="number" min="1" max="100000" required value="{{ old('estimated_scale', $draft?->estimated_scale) }}" placeholder="Structures or users">
            </label>
            <label>Contact (SMS, WhatsApp or email)
                <input name="reporter_contact" type="text" maxlength="254" value="{{ old('reporter_contact', $draft?->reporter_contact) }}">
            </label>
            <label>Sensitivity flag
                <select name="sensitivity_flag">
                    <option value="None" @selected(old('sensitivity_flag', $draft?->sensitivity_flag ?? 'None') === 'None')>None</option>
                    @foreach(['Land tenure or dispute','Refugee or host-community context','Gender-related note'] as $flag)
                        <option value="{{ $flag }}" @selected(old('sensitivity_flag', $draft?->sensitivity_flag) === $flag)>{{ $flag }}</option>
                    @endforeach
                </select>
            </label>
            <label>Geotagged photo
                <input name="photo" type="file" accept="image/jpeg,image/png" @if(!$draft) required @endif>
            </label>
        </div>
        <label>Field notes <textarea name="notes" rows="3" maxlength="2000">{{ old('notes', $draft?->notes) }}</textarea></label>
        <div class="fix-tools">
            <label>Coordinate format
                <select id="point-format">
                    <option value="geo">Latitude / longitude · WGS84</option>
                    <option value="utm">Easting / northing · Arc 1960 UTM 36N (m)</option>
                </select>
            </label>
            <button type="button" class="button" id="field-locate">◎ My location</button>
            <a href="#survey-map">View points on map</a>
        </div>
        <small>Use GPS or type a point. Move to the next site for a new reading. Grid entry covers 30–36° E and 0–5° N.</small>
        <div id="capture-points" class="stack">
            @foreach(old('points', $draft?->points ?? [[]]) as $index => $point)
                <fieldset class="capture-grid point-fields" data-point>
                    <legend>Point {{ $index + 1 }}</legend>
                    <label data-geo>Latitude <input data-coordinate="latitude" name="points[{{ $index }}][latitude]" type="number" min="-90" max="90" step="any" required value="{{ $point['latitude'] ?? '' }}"></label>
                    <label data-geo>Longitude <input data-coordinate="longitude" name="points[{{ $index }}][longitude]" type="number" min="-180" max="180" step="any" required value="{{ $point['longitude'] ?? '' }}"></label>
                    <label data-utm hidden>Easting (m)<input data-axis="east" inputmode="decimal" type="number" step="any" disabled></label>
                    <label data-utm hidden>Northing (m)<input data-axis="north" inputmode="decimal" type="number" step="any" disabled></label>
                    <label>GPS accuracy (m) <input data-coordinate="accuracy" name="points[{{ $index }}][accuracy]" type="number" min="0.01" max="100000" step="any" value="{{ $point['accuracy'] ?? '' }}"></label>
                    <input data-coordinate="captured_at" type="hidden" name="points[{{ $index }}][captured_at]" value="{{ $point['captured_at'] ?? '' }}">
                    <button class="button" data-gps type="button">Capture GPS</button>
                    <button class="button" data-remove type="button">Remove point</button>
                </fieldset>
            @endforeach
        </div>
        <p class="muted" id="gps-status" aria-live="polite"></p>
        <div class="capture-actions">
            <button class="button" type="button" id="add-point">Add point</button>
            <button class="button primary" @disabled(!$locations)>{{ $draft ? 'Resubmit for validation' : 'Send for validation' }}</button>
        </div>
    </form>
</section>
