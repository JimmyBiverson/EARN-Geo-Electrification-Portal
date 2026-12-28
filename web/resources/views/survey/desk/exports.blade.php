                    <div class="capture-actions">
                        @foreach(\App\Http\Controllers\AgencyRecordController::LABELS as $layer => $label)
                            @if(config('agency.'.$user->role.'.'.$layer))
                                <a class="button" href="{{ route('agency.index', $layer) }}">{{ $label }}</a>
                            @endif
                        @endforeach
                    </div>
                    <form action="{{ route('layers.export') }}" method="get" class="button-row">
                        <label>Map layer
                            <select name="layer" required>
                                @foreach(\App\Http\Controllers\LayerExportController::LAYERS as $key => $label)
                                    @continue(in_array($key, ['regulation','off-grid'], true) && !config('agency.'.$user->role.'.'.$key))
                                    @continue($key === 'donors' && (!config('survey.donor_file') || !in_array($user->role, \App\DonorCoverage::ROLES, true)))
                                    @continue($key === 'field-tracks' && $user->role !== 'central-admin')
                                    @continue($key === 'utility-network' && !in_array($user->role, ['central-admin','memd','uedcl'], true))
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Format
                            <select name="format">
                                @foreach(['geojson'=>'GeoJSON','csv'=>'CSV with geometry','kml'=>'KML','kmz'=>'KMZ','gpkg'=>'GeoPackage','shp'=>'Shapefile','gdb'=>'File geodatabase'] as $format => $label)
                                    <option value="{{ $format }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit" class="button">Download layer</button>
                    </form>
                    <div class="layer-summary"><span>{{ count($layers['areas']['features']) }} pilot areas</span><span>{{ count($layers['network']['features']) }} network lines</span></div>
                    @if(in_array($user->role, ['central-admin','memd','uedcl','era','uetcl','district','off-grid'], true))
                        <div class="capture-actions" style="padding: 8px 12px">
                            @foreach(['csv'=>'CSV','kml'=>'KML','kmz'=>'KMZ','geojson'=>'GeoJSON','gpkg'=>'GeoPackage','shp'=>'Shapefile','gdb'=>'File GDB'] as $format=>$label)
                                <a class="button" href="{{ route('reports.export', ['format'=>$format]+request()->only(['district','status','component'])) }}">{{ $label }}</a>
                            @endforeach
                        </div>
                    @endif
