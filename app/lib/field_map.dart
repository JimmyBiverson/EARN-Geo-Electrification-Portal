import 'workspace.dart';
import 'dart:async';
import 'dart:convert';
import 'package:geolocator/geolocator.dart';
import 'dart:math' as math;
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'field_data.dart';
import 'field_sync.dart';
import 'terrain.dart';
import 'grid.dart';

const north = Offset(32.88, -2.8);
Offset xy(List p) =>
    Offset((p[0] as num).toDouble(), -(p[1] as num).toDouble());

class _Atlas {
  final lines = <(Path, Rect, int, List<Offset>, String)>[];
  // Batch the regional overlay by colour, so panning and zooming do not
  // resample every distribution vertex. At field scale use visible lines only.
  final regional = <(int, String), Path>{};
  void prepareRegion() {
    if (regional.isNotEmpty) return;
    for (final (_, _, v, coords, status) in lines) {
      if (v == -1) continue;
      final key = (
        v,
        status == 'line' ||
                status == 'Proposed' ||
                status == 'Under Construction'
            ? status
            : '',
      );
      final path = regional.putIfAbsent(key, Path.new);
      Offset? last;
      for (final p in coords) {
        final q = TerrainView.world(p, relief.height(p) ?? 0);
        if (last == null) {
          path.moveTo(q.dx, q.dy);
        } else if ((last - q).distanceSquared < .000001 && p != coords.last) {
          continue;
        } else {
          path.lineTo(q.dx, q.dy);
        }
        last = q;
      }
    }
  }

  final Map coverage;
  final Relief relief;
  final districts = <String, Rect>{};
  final places = <(Offset, String, String)>[];
  final powerClasses = <(int, String)>{};
  final assets = <(Offset, String)>[];
  void line(List pts, int v, [String status = '']) {
    final coords = pts.map((p) => xy(p)).toList();
    final path = Path()..addPolygon(coords, false);
    lines.add((path, path.getBounds().inflate(.00001), v, coords, status));
  }

  _Atlas(Map data, Map units, this.coverage, this.relief) {
    for (final f in units['features']) {
      final g = f['geometry'];
      for (final poly
          in g['type'] == 'Polygon' ? [g['coordinates']] : g['coordinates']) {
        for (final ring in poly) {
          line(ring, -2);
        }
      }
      final b = f['bbox'];
      districts[f['properties']['name']] = Rect.fromLTRB(
        b[0] + .0,
        -b[3] + .0,
        b[2] + .0,
        -b[1] + .0,
      );
      places.add((
        Offset((b[0] + b[2]) / 2, -(b[1] + b[3]) / 2),
        'district',
        f['properties']['name'] as String,
      ));
    }
    for (final r in data['roads']) {
      line(r[1], -1);
    }
    for (final r in data['lines']) {
      powerClasses.add((r[0] as int, r[1] as String));
      line(r[3], r[0], r[1]);
    }
    for (final p in data['places']) {
      places.add((xy(p), p[2] as String, p[3] as String));
    }
    for (final a in data['assets']) {
      assets.add((xy(a), a[2] as String));
    }
  }
}

Future<_Atlas> _load() async {
  final data = await compute(
    jsonDecode,
    await rootBundle.loadString('assets/atlas.json'),
  );
  final distribution = await compute(
    jsonDecode,
    await rootBundle.loadString('assets/distribution.json'),
  );
  data['lines'].addAll(distribution['lines'] as List);
  return _Atlas(
    data,
    jsonDecode(await rootBundle.loadString('assets/districts.json')),
    jsonDecode(await rootBundle.loadString('assets/coverage.json')),
    await Relief.load(),
  );
}

// Read only geometry from the authenticated endpoint. A closed map never writes private layers to disk.
class PortalShape {
  const PortalShape(this.type, this.vertices);
  final String type;
  final List<Offset> vertices;
  static Iterable<PortalShape> parse(Map shape) sync* {
    final type = shape['type'], raw = shape['coordinates'];
    if (raw is! List) return;
    if (type == 'Polygon' ||
        type == 'MultiPolygon' ||
        type == 'MultiLineString' ||
        type == 'MultiPoint') {
      final child = switch (type) {
        'MultiPolygon' => 'Polygon',
        'MultiPoint' => 'Point',
        _ => 'LineString',
      };
      for (final part in raw) {
        yield* parse({'type': child, 'coordinates': part});
      }
      return;
    }
    if (type != 'LineString' && type != 'Point') return;
    final path = type == 'Point' ? [raw] : raw;
    if (path.isEmpty ||
        path.any(
          (v) => v is! List || v.length < 2 || v[0] is! num || v[1] is! num,
        )) {
      return;
    }
    final coords = path.map((v) => xy(v as List)).toList();
    if (coords.any((p) => !p.isFinite || p.dx.abs() > 180 || p.dy.abs() > 90)) {
      return;
    }
    yield PortalShape(type as String, coords);
  }
}

class FieldMap extends StatefulWidget {
  const FieldMap({
    super.key,
    required this.points,
    this.session,
    this.allowCapture = false,
  });
  final bool allowCapture;
  final FieldSession? session;
  final List<GpsPoint> points;
  @override
  State<FieldMap> createState() => _FieldMapState();
}

class _FieldMapState extends State<FieldMap>
    with SingleTickerProviderStateMixin {
  late final AnimationController camera = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 620),
  );
  final atlas = _load();
  Offset center = north, anchor = north;
  double zoom = 1, initial = 1;
  bool projected = false;
  bool _changedFormat = false;
  bool reference = true,
      boundaries = true,
      names = true,
      sites = true,
      reports = true;
  Map<String, List<PortalShape>> overlays = {};
  Set<String> visible = {};
  String? overlayStatus;
  FieldApi? _client;

  @override
  void initState() {
    super.initState();
    final session = widget.session;
    if (session != null) {
      unawaited(_fetchLayers());
      gridDefault(session.owner).then((value) {
        if (mounted && !_changedFormat) setState(() => projected = value);
      });
    }
  }

  Future<void> _fetchLayers() async {
    final auth = widget.session;
    if (auth == null || auth.expired || _client != null) return;
    overlayStatus = 'Loading authorized layers…';
    try {
      final api = FieldApi(auth.server);
      _client = api;
      final response = await api.request(
        'GET',
        'map-layers',
        token: auth.token,
      );
      if (!mounted) return;
      final data = response['layers'] as Map;
      final next = <String, List<PortalShape>>{};
      for (final entry in data.entries) {
        next[entry.key as String] = (entry.value as List)
            .cast<Map>()
            .expand(PortalShape.parse)
            .toList();
      }
      setState(() {
        overlays = next;
        visible = {
          'Pilot areas',
          'Visible survey reports',
        }.where((k) => next[k]?.isNotEmpty == true).toSet();
        overlayStatus = null;
      });
    } catch (_) {
      if (mounted) {
        setState(
          () => overlayStatus =
              'Portal layers unavailable. Offline references remain available. Reopen the map online.',
        );
      }
    } finally {
      _client?.client.close();
      _client = null;
    }
  }

  Widget _legend(_Atlas data) {
    final items = <String, (Color, IconData)>{};
    for (final (v, status) in data.powerClasses) {
      if (layerEnabled(v, status, reference, grid, plans, boundaries)) {
        items[lineMeaning(v, status)] = (
          layerColor(v, status),
          Icons.horizontal_rule,
        );
      }
    }
    if (boundaries) {
      items['District boundary'] = (layerColor(-2, ''), Icons.horizontal_rule);
    }
    items['Road'] = (layerColor(-1, ''), Icons.horizontal_rule);
    if (sites) {
      for (final kind in data.assets.map((a) => a.$2).toSet()) {
        items[kind[0].toUpperCase() + kind.substring(1)] = (
          siteColors[kind] ?? Colors.white,
          Icons.circle,
        );
      }
    }
    for (final name in visible) {
      final shapes = overlays[name];
      if (shapes == null || shapes.isEmpty) continue;
      items[name] = (
        overlayColor(name),
        shapes.first.type == 'Point' ? Icons.circle : Icons.horizontal_rule,
      );
    }
    if (reports && widget.points.isNotEmpty) {
      items['Survey point'] = (Colors.teal, Icons.circle);
    }
    if (_fix != null) items['My position'] = (Colors.blue, Icons.circle);
    return Container(
      width: double.infinity,
      margin: const EdgeInsets.all(14),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: const Color(0xff123443),
        borderRadius: BorderRadius.circular(12),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text(
            'Map key · Enabled layers',
            style: TextStyle(fontWeight: FontWeight.bold, color: Colors.white),
          ),
          const SizedBox(height: 8),
          Wrap(
            spacing: 14,
            runSpacing: 8,
            children: [
              for (final e in items.entries)
                Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Container(
                      width: 27,
                      height: 20,
                      color: const Color(0xff607581),
                      child: Icon(
                        e.value.$2,
                        color: e.value.$1,
                        size: e.value.$2 == Icons.circle ? 14 : 24,
                      ),
                    ),
                    const SizedBox(width: 6),
                    Flexible(
                      child: Text(
                        e.key,
                        style: const TextStyle(
                          color: Colors.white,
                          fontSize: 13,
                        ),
                      ),
                    ),
                  ],
                ),
            ],
          ),
          if (sites)
            const Text(
              'Zoom in for sites, then poles and towers.',
              style: TextStyle(color: Colors.white70),
            ),
        ],
      ),
    );
  }

  Future<void> _layers() async {
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (context) => StatefulBuilder(
        builder: (context, refresh) {
          void change(VoidCallback action) {
            setState(action);
            refresh(() {});
          }

          final networks = overlays.keys
              .where(
                (name) =>
                    name == 'Portal proposals' ||
                    name.startsWith('Demo ') ||
                    name.startsWith('Utility '),
              )
              .where((name) => overlays[name]!.isNotEmpty);
          final all =
              reference && grid && plans && visible.containsAll(networks);
          return SingleChildScrollView(
            child: SafeArea(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  ListTile(
                    title: const Text('Map layers'),
                    trailing: TextButton(
                      onPressed: () => change(() {
                        reference = grid = plans = !all;
                        visible = all
                            ? visible.difference(networks.toSet())
                            : visible.union(networks.toSet());
                      }),
                      child: Text(
                        all ? 'Hide all power lines' : 'Show all power lines',
                      ),
                    ),
                  ),
                  for (final (label, value, update)
                      in <(String, bool, ValueChanged<bool>)>[
                        (
                          'Administrative boundaries',
                          boundaries,
                          (x) => boundaries = x,
                        ),
                        ('Public power lines', reference, (x) => reference = x),
                        ('Distribution · 2023', grid, (x) => grid = x),
                        ('Proposed / building · 2023', plans, (x) => plans = x),
                        ('Power sites · zoom in', sites, (x) => sites = x),
                        ('Place names', names, (x) => names = x),
                        ('Survey points', reports, (x) => reports = x),
                        ('3D terrain', terrain, (x) => terrain = x),
                      ])
                    SwitchListTile(
                      title: Text(label),
                      value: value,
                      onChanged: (v) => change(() => update(v)),
                    ),
                  FutureBuilder<_Atlas>(
                    future: atlas,
                    builder: (context, snapshot) => snapshot.hasData
                        ? _legend(snapshot.requireData)
                        : const SizedBox.shrink(),
                  ),
                  if (widget.session != null) ...[
                    const Divider(),
                    const ListTile(title: Text('Portal layers · online')),
                    if (overlayStatus != null)
                      ListTile(subtitle: Text(overlayStatus!)),
                    for (final entry in overlays.entries)
                      SwitchListTile(
                        title: Text(entry.key),
                        subtitle: Text(
                          entry.value.isEmpty
                              ? 'No visible records'
                              : '${entry.value.length} map shapes',
                        ),
                        value: visible.contains(entry.key),
                        onChanged: entry.value.isEmpty
                            ? null
                            : (checked) => change(() {
                                visible = {...visible};
                                if (checked) {
                                  visible.add(entry.key);
                                } else {
                                  visible.remove(entry.key);
                                }
                              }),
                      ),
                  ],
                  TextButton(
                    onPressed: () => Navigator.pop(context),
                    child: const Text('Done'),
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }

  bool grid = true, terrain = false, plans = false;
  void chooseDistrict(_Atlas data, Size size, double base) {
    final names = data.districts.keys.toList()..sort();
    showModalBottomSheet<void>(
      context: context,
      builder: (context) => SafeArea(
        child: ListView(
          children: [
            const ListTile(
              title: Text('Electricity by district and city'),
              subtitle: Text(
                '2023 reference features crossing each area. Plans are separate. Zero means no mapped features.',
              ),
            ),
            for (final name in names)
              ListTile(
                title: Text(name),
                subtitle: Text(details(data.coverage[name] ?? {})),
                trailing: const Icon(Icons.chevron_right),
                onTap: () {
                  Navigator.pop(context);
                  final r = data.districts[name]!;
                  focus(
                    r.center,
                    (.82 *
                            math.min(
                              size.width / r.width,
                              size.height / r.height,
                            ) /
                            base)
                        .clamp(1.0, 2048.0),
                  );
                },
              ),
          ],
        ),
      ),
    );
  }

  String details(Map counts) {
    return [
      for (final key in [
        'Operational',
        'Under Construction',
        'Proposed',
        'OSM',
      ])
        if (counts[key] != null || key == 'Operational')
          '$key · ${counts[key] == null ? '0' : (counts[key] as Map).entries.map((e) => '${e.value} × ${e.key == '0' ? 'unknown' : '${(int.parse(e.key) / 1000).toStringAsFixed(1)} kV'}').join(', ')}',
    ].join('\n');
  }

  StreamSubscription<Position>? _gps;
  Position? _fix;
  bool _starting = false;
  void _stop() {
    _gps?.cancel();
    _gps = null;
    if (mounted) setState(() => _fix = null);
  }

  void _failed() {
    if (!mounted) return;
    _stop();
    ScaffoldMessenger.of(context).showSnackBar(
      const SnackBar(
        content: Text(
          'Current position unavailable. Check location permission and GPS.',
        ),
      ),
    );
  }

  Future<void> _follow() async {
    if (_gps != null) {
      _stop();
      return;
    }
    if (_starting) return;
    _starting = true;
    try {
      var permission = await Geolocator.checkPermission();
      if (permission == LocationPermission.denied) {
        permission = await Geolocator.requestPermission();
      }
      if (!mounted) return;
      if (![
        LocationPermission.always,
        LocationPermission.whileInUse,
      ].contains(permission)) {
        _failed();
        return;
      }
      _gps =
          Geolocator.getPositionStream(
            locationSettings: const LocationSettings(
              accuracy: LocationAccuracy.high,
              distanceFilter: 4,
            ),
          ).listen(
            (p) {
              if (!mounted ||
                  _gps == null ||
                  p.isMocked ||
                  !p.accuracy.isFinite ||
                  p.accuracy <= 0) {
                return;
              }
              if (p.accuracy > 100000) return;
              _fix = p;
              focus(Offset(p.longitude, -p.latitude), math.max(zoom, 100.0));
            },
            onError: (_) => _failed(),
            onDone: _stop,
          );
      setState(() {});
    } catch (_) {
      _failed();
    } finally {
      _starting = false;
    }
  }

  @override
  void dispose() {
    camera.dispose();
    _client?.client.close();
    _gps?.cancel();
    super.dispose();
  }

  void focus(Offset p, double z) {
    camera.stop();
    if (MediaQuery.disableAnimationsOf(context)) {
      setState(() {
        center = p;
        zoom = z;
      });
      return;
    }
    final start = center;
    final scale = zoom;
    void move() {
      final t = Curves.easeOutCubic.transform(camera.value);
      setState(() {
        center = Offset.lerp(start, p, t)!;
        zoom = scale * math.pow(z / scale, t);
      });
    }

    camera.addListener(move);
    camera
        .forward(from: 0)
        .whenCompleteOrCancel(() => camera.removeListener(move));
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    backgroundColor: const Color(0xff123944),
    appBar: AppBar(
      title: const Text('Northern Uganda'),
      actions: [
        IconButton(
          tooltip: _gps == null ? 'Follow my location' : 'Stop GPS follow',
          icon: Icon(
            _gps == null ? Icons.my_location : Icons.location_disabled,
          ),
          onPressed: _follow,
        ),
        IconButton(
          tooltip: 'Map layers',
          onPressed: _layers,
          icon: const Icon(Icons.layers_outlined),
        ),
        IconButton(
          tooltip: 'Reset',
          onPressed: () => focus(north, 1),
          icon: const Icon(Icons.public),
        ),
      ],
    ),
    body: SafeArea(
      child: Column(
        children: [
          Expanded(
            child: FutureBuilder<_Atlas>(
              future: atlas,
              builder: (context, snapshot) {
                if (snapshot.hasError) {
                  return const Center(
                    child: Text(
                      'Offline map could not open',
                      style: TextStyle(color: Colors.white),
                    ),
                  );
                }
                if (!snapshot.hasData) {
                  return const Center(child: CircularProgressIndicator());
                }
                final data = snapshot.data!;
                return LayoutBuilder(
                  builder: (context, c) {
                    final mid = c.biggest.center(Offset.zero);
                    final base = math.min(c.maxWidth / 4.7, c.maxHeight / 3.2);
                    Offset ground(Offset d) =>
                        terrain ? Offset(d.dx, d.dy / TerrainView.tilt) : d;
                    return Stack(
                      children: [
                        Positioned.fill(
                          child: GestureDetector(
                            onScaleStart: (d) {
                              camera.stop();
                              initial = zoom;
                              anchor =
                                  center +
                                  ground(d.localFocalPoint - mid) /
                                      (base * zoom);
                            },
                            onScaleUpdate: (d) {
                              final z = (initial * d.scale).clamp(1.0, 2048.0);
                              setState(() {
                                center =
                                    anchor -
                                    ground(d.localFocalPoint - mid) /
                                        (base * z);
                                zoom = z;
                              });
                            },
                            onTapUp: (d) => focus(
                              center +
                                  ground(d.localPosition - mid) / (base * zoom),
                              zoom,
                            ),
                            child: CustomPaint(
                              painter: _Painter(
                                data,
                                center,
                                base * zoom,
                                grid,
                                reports ? widget.points : const <GpsPoint>[],
                                _fix,
                                terrain,
                                plans,
                                reference,
                                boundaries,
                                names,
                                sites,
                                overlays,
                                visible,
                              ),
                            ),
                          ),
                        ),
                        Positioned(
                          left: 12,
                          right: 12,
                          top: 10,
                          child: Autocomplete<(Offset, String, String)>(
                            displayStringForOption: (p) => p.$3,
                            optionsBuilder: (v) => v.text.trim().length < 2
                                ? const []
                                : data.places
                                      .where(
                                        (p) => p.$3.toLowerCase().contains(
                                          v.text.trim().toLowerCase(),
                                        ),
                                      )
                                      .take(30),
                            onSelected: (p) =>
                                focus(p.$1, p.$2 == 'district' ? 4 : 80),
                            fieldViewBuilder:
                                (context, controller, node, submit) =>
                                    TextField(
                                      controller: controller,
                                      focusNode: node,
                                      onSubmitted: (_) => submit(),
                                      decoration: const InputDecoration(
                                        filled: true,
                                        fillColor: Colors.white,
                                        hintText: 'Find a district or place',
                                        prefixIcon: Icon(Icons.search),
                                      ),
                                    ),
                          ),
                        ),
                        Positioned(
                          left: 8,
                          bottom: 10,
                          child: Material(
                            borderRadius: BorderRadius.circular(12),
                            child: Column(
                              children: [
                                IconButton(
                                  tooltip: 'Electricity by district',
                                  icon: const Icon(Icons.list_alt),
                                  onPressed: () =>
                                      chooseDistrict(data, c.biggest, base),
                                ),
                                IconButton(
                                  tooltip: '2023 plans',
                                  isSelected: plans,
                                  icon: const Icon(Icons.construction),
                                  onPressed: () => setState(() {
                                    plans = !plans;
                                  }),
                                ),
                                TextButton(
                                  onPressed: () =>
                                      setState(() => terrain = !terrain),
                                  child: Text(terrain ? '2D' : '3D'),
                                ),
                              ],
                            ),
                          ),
                        ),
                        if (terrain || plans)
                          Positioned(
                            top: 74,
                            left: 12,
                            right: 12,
                            child: IgnorePointer(
                              child: ColoredBox(
                                color: const Color(0xdd10272e),
                                child: Text(
                                  [
                                    if (terrain)
                                      'AWS Terrain Tiles · ~305 m grid · relief enhanced · ${data.relief.height(center)?.round().toString() ?? '—'} m',
                                    if (plans && grid)
                                      '2023 · Violet proposed · Cyan under construction',
                                  ].join('\n'),
                                  style: const TextStyle(
                                    color: Colors.white,
                                    fontSize: 12,
                                  ),
                                  textAlign: TextAlign.center,
                                ),
                              ),
                            ),
                          ),
                        Positioned(
                          right: 8,
                          bottom: 10,
                          child: Material(
                            borderRadius: BorderRadius.circular(12),
                            child: Column(
                              children: [
                                if (widget.points.isNotEmpty)
                                  IconButton(
                                    tooltip: 'Last captured point',
                                    icon: const Icon(Icons.gps_fixed),
                                    onPressed: () => focus(
                                      Offset(
                                        widget.points.last.longitude,
                                        -widget.points.last.latitude,
                                      ),
                                      128,
                                    ),
                                  ),
                                for (final factor in [2.0, .5])
                                  IconButton(
                                    icon: Icon(
                                      factor > 1 ? Icons.add : Icons.remove,
                                    ),
                                    onPressed: () => focus(
                                      center,
                                      (zoom * factor).clamp(1.0, 2048.0),
                                    ),
                                  ),
                              ],
                            ),
                          ),
                        ),
                      ],
                    );
                  },
                );
              },
            ),
          ),
          if (widget.allowCapture)
            Wrap(
              alignment: WrapAlignment.center,
              children: [
                TextButton.icon(
                  onPressed: _gps == null && !_starting ? _follow : null,
                  icon: const Icon(Icons.my_location),
                  label: const Text('My location'),
                ),
                FilledButton.icon(
                  icon: const Icon(Icons.add_location_alt),
                  label: Text('Add point ${widget.points.length + 1}'),
                  onPressed: _fix == null
                      ? null
                      : () {
                          final p = _fix!;
                          if (DateTime.now()
                                      .difference(p.timestamp)
                                      .inSeconds
                                      .abs() >
                                  30 ||
                              p.accuracy > 100000) {
                            ScaffoldMessenger.of(context).showSnackBar(
                              const SnackBar(
                                content: Text(
                                  'Wait for a fresh position or restart GPS.',
                                ),
                              ),
                            );
                            return;
                          }
                          Navigator.pop(context, p);
                        },
                ),
              ],
            ),
          if (_gps != null)
            Text(
              _fix == null
                  ? 'Waiting for GPS…'
                  : '±${_fix!.accuracy.ceil()} m · ${projected ? arcText(_fix!.longitude, _fix!.latitude) : "${_fix!.latitude.toStringAsFixed(7)}, ${_fix!.longitude.toStringAsFixed(7)}"}',
              style: const TextStyle(color: Colors.cyanAccent),
            ),
          TextButton(
            onPressed: () => setState(() {
              _changedFormat = true;
              projected = !projected;
            }),
            child: Text(
              projected
                  ? 'Arc 1960 / UTM 36N · ${arcText(center.dx, -center.dy)}'
                  : 'WGS84 · Switch to easting / northing',
              style: const TextStyle(color: Colors.cyanAccent),
            ),
          ),
          Padding(
            padding: const EdgeInsets.all(6),
            child: Text(
              'Crosshair  ${(-center.dy).toStringAsFixed(6)}, ${center.dx.toStringAsFixed(6)}\nMap key in Layers\n© OpenStreetMap contributors · ODbL · 16 Dec 2026\nGIZ / Uganda ESGWG · 2023 reference · CC BY 4.0 · clipped and reprojected',
              textAlign: TextAlign.center,
              style: const TextStyle(color: Colors.white, fontSize: 12),
            ),
          ),
        ],
      ),
    ),
  );
}

const siteColors = <String, Color>{
  'substation': Color(0xffff58ad),
  'plant': Color(0xff55ff9d),
  'transformer': Color(0xffff922e),
  'tower': Color(0xfff8fafc),
  'pole': Color(0xffb6c7db),
};
Color overlayColor(String key) => key == 'Portal proposals'
    ? const Color(0xffaf6bff)
    : key == 'Pilot areas'
    ? const Color(0xffadf2ff)
    : key == 'Visible survey reports'
    ? Colors.tealAccent
    : key.startsWith('Demo ') || key.startsWith('Utility ')
    ? Colors.amber
    : Colors.pinkAccent;

bool layerEnabled(
  int v,
  String status,
  bool reference,
  bool grid,
  bool plans,
  bool boundaries,
) {
  if (v == -2) return boundaries;
  if (v < 0) return true;
  if (status == 'line') return reference;
  if (status == 'Proposed' || status == 'Under Construction') return plans;
  return grid;
}

String lineMeaning(int v, String status) {
  if (status == 'Proposed' || status == 'Under Construction') {
    return '$status · 2023';
  }
  if (v == 0) return 'Unknown voltage';
  if (v == -1) return 'Road';
  if (v == -2) return 'District boundary';
  final kv = v % 1000 == 0 ? (v ~/ 1000).toString() : (v / 1000).toString();
  return '$kv kV';
}

Color layerColor(int v, String status) {
  final proposed = status == 'Proposed',
      building = status == 'Under Construction';
  return proposed
      ? const Color(0xffa594ff)
      : building
      ? const Color(0xff45f3ec)
      : Color(
          v == -2
              ? 0xff6fc6c3
              : v == -1
              ? 0xff739199
              : v == 400000
              ? 0xff228eff
              : v == 220000
              ? 0xff252525
              : v == 132000
              ? 0xffcc29ac
              : v == 33000
              ? 0xff28a440
              : v == 11000
              ? 0xff93dc40
              : v > 0
              ? 0xffffd447
              : 0xffffffff,
        );
}

class _Painter extends CustomPainter {
  _Painter(
    this.data,
    this.center,
    this.scale,
    this.grid,
    this.points,
    this.fix,
    this.terrain,
    this.plans,
    this.reference,
    this.boundaries,
    this.names,
    this.sites,
    this.overlays,
    this.visible,
  );
  final Map<String, List<PortalShape>> overlays;
  final Set<String> visible;
  final Position? fix;
  final _Atlas data;
  final Offset center;
  final double scale;
  final bool grid, terrain, plans, reference, boundaries, names, sites;
  bool enabled(int v, String status) =>
      layerEnabled(v, status, reference, grid, plans, boundaries);

  final List<GpsPoint> points;
  @override
  void paint(Canvas canvas, Size size) {
    final mid = size.center(Offset.zero);
    final camera = terrain
        ? TerrainView(data.relief, center, scale, mid)
        : null;
    Offset screen(Offset p) => camera?.screen(p) ?? mid + (p - center) * scale;
    final view = Rect.fromCenter(
      center: center,
      width: size.width / scale,
      height: size.height / scale * (terrain ? 2.5 : 1),
    );
    canvas.clipRect(Offset.zero & size);
    final brush = Paint()..style = PaintingStyle.stroke;
    camera?.draw(canvas, size);
    canvas.save();
    if (!terrain) {
      canvas.translate(mid.dx, mid.dy);
      canvas.scale(scale);
      canvas.translate(-center.dx, -center.dy);
    }
    if (camera != null && scale <= 800) {
      data.prepareRegion();
      final origin = TerrainView.world(center, camera.datum);
      canvas.translate(mid.dx, mid.dy);
      canvas.scale(scale);
      canvas.translate(-origin.dx, -origin.dy);
      for (final entry in data.regional.entries) {
        final (v, status) = entry.key;
        if (!enabled(v, status)) continue;
        canvas.drawPath(
          entry.value,
          brush
            ..color = layerColor(v, status)
            ..strokeWidth = (v < 0 ? 1 : 2) / scale,
        );
      }
    } else {
      for (final (path, bounds, v, coords, status) in data.lines) {
        if (!enabled(v, status)) continue;
        if (v == -1 && terrain && scale < 400) continue;
        if (!view.overlaps(bounds)) continue;
        final color = layerColor(v, status);
        Path painted = path;
        if (terrain) {
          painted = Path();
          Offset? last;
          for (final coord in coords) {
            final projected = screen(coord);
            if (last == null) {
              painted.moveTo(projected.dx, projected.dy);
            } else if ((last - projected).distanceSquared < .8 &&
                coord != coords.last) {
              continue;
            } else {
              painted.lineTo(projected.dx, projected.dy);
            }
            last = projected;
          }
        }
        canvas.drawPath(
          painted,
          brush
            ..color = color
            ..strokeWidth = (v < 0 ? 1 : 2) / (terrain ? 1 : scale),
        );
      }
    }
    canvas.restore();
    brush.style = PaintingStyle.fill;
    if (sites && scale > 500) {
      for (final (pos, type) in data.assets) {
        if (!view.contains(pos)) continue;
        if (scale < 6000 && ['pole', 'tower'].contains(type)) continue;
        canvas.drawCircle(
          screen(pos),
          type == 'substation' ? 5 : 2.5,
          brush..color = siteColors[type] ?? Colors.white,
        );
      }
    }
    final used = <Rect>[];
    if (names) {
      for (final (point, type, name) in data.places) {
        if (!view.contains(point)) continue;
        if (scale < 600 && !['district', 'town', 'city'].contains(type)) {
          continue;
        }
        if (scale > 600 && type == 'district') continue;
        final pos = screen(point);
        if (used.any((r) => r.contains(pos))) continue;
        final label = TextPainter(
          text: TextSpan(
            text: name,
            style: const TextStyle(
              color: Colors.white,
              backgroundColor: Color(0xcc10272e),
              fontSize: 12,
              fontWeight: FontWeight.w600,
            ),
          ),
          textDirection: TextDirection.ltr,
        )..layout();
        final box = Rect.fromCenter(
          center: pos,
          width: label.width + 10,
          height: 22,
        );
        if (!used.any(box.overlaps)) {
          label.paint(canvas, pos - Offset(label.width / 2, label.height / 2));
          used.add(box);
        }
        label.dispose();
        if (used.length >= 60) break;
      }
    }
    for (final key in visible) {
      final color = overlayColor(key);
      for (final shape in overlays[key] ?? const <PortalShape>[]) {
        if (shape.type == 'Point') {
          final where = screen(shape.vertices.first);
          if (!(Offset.zero & size).contains(where)) continue;
          canvas.drawCircle(where, 6, brush..color = Colors.white);
          canvas.drawCircle(where, 4, brush..color = color);
        } else {
          final outline = Path()
            ..addPolygon(shape.vertices.map(screen).toList(), false);
          canvas.drawPath(
            outline,
            brush
              ..style = PaintingStyle.stroke
              ..color = color
              ..strokeWidth = 3,
          );
          brush.style = PaintingStyle.fill;
        }
      }
    }
    final location = fix;
    if (location != null) {
      final pos = screen(Offset(location.longitude, -location.latitude));
      canvas.drawCircle(
        pos,
        location.accuracy * scale / 111195,
        brush..color = const Color(0x5573dfff),
      );
      canvas.drawCircle(pos, 10, brush..color = Colors.white);
      canvas.drawCircle(pos, 8, brush..color = Colors.blue);
      if (location.speed > 0.5 &&
          location.heading.isFinite &&
          location.heading >= 0) {
        canvas.save();
        canvas.translate(pos.dx, pos.dy);
        canvas.rotate(location.heading * math.pi / 180);
        canvas.drawPath(
          Path()
            ..moveTo(0, -23)
            ..lineTo(-7, -12)
            ..lineTo(7, -12)
            ..close(),
          brush..color = Colors.lightBlueAccent,
        );
        canvas.restore();
      }
    }
    for (final point in points) {
      final pos = screen(Offset(point.longitude, -point.latitude));
      canvas.drawCircle(pos, 7, brush..color = Colors.white);
      canvas.drawCircle(pos, 5, brush..color = Colors.teal);
    }
    brush
      ..color = Colors.cyanAccent
      ..strokeWidth = 2;
    canvas.drawLine(
      mid - const Offset(10, 0),
      mid + const Offset(10, 0),
      brush,
    );
    canvas.drawLine(
      mid - const Offset(0, 10),
      mid + const Offset(0, 10),
      brush,
    );
  }

  @override
  bool shouldRepaint(_Painter old) =>
      old.reference != reference ||
      old.boundaries != boundaries ||
      old.names != names ||
      old.sites != sites ||
      old.overlays != overlays ||
      old.visible != visible ||
      old.terrain != terrain ||
      old.plans != plans ||
      old.points != points ||
      old.center != center ||
      old.scale != scale ||
      old.grid != grid ||
      old.fix != fix ||
      old.data != data;
}
