import 'welcome_video.dart';
import 'dart:async';
import 'dart:convert';
import 'dart:math' as math;
import 'dart:ui' as ui;

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:geolocator/geolocator.dart';
import 'package:image_picker/image_picker.dart';

import 'package:uuid/uuid.dart';
import 'grid.dart';
import 'field_data.dart';
import 'field_map.dart';
import 'field_sync.dart';

const fieldTeal = Color(0xff007369);
const _navy = Color(0xff0b3b49);
const _ink = Color(0xff0b2332);
const _ice = Color(0xffe6f3f7);
const _green = Color(0xffe6f6ed);
const _reference = 'assets/community-capture.png';
const _levels = ['district', 'county', 'subcounty', 'parish', 'village'];
const _levelNames = ['District', 'County', 'Subcounty', 'Parish', 'Village'];

class CaptureScreen extends StatefulWidget {
  const CaptureScreen({
    this.saveFix,
    this.pendingFixes = 0,
    required this.session,
    required this.initialDraft,
    required this.locations,
    required this.reports,
    required this.syncing,
    required this.syncState,
    required this.saveDraft,
    required this.enqueue,
    required this.restoreRejected,
    required this.syncNow,
    required this.signOut,
    super.key,
  });

  final Future<void> Function(Json)? saveFix;
  final int pendingFixes;
  final FieldSession session;
  final Json initialDraft;
  final List<Json> locations;
  final List<Json> reports;
  final bool syncing;
  final SyncState? syncState;
  final Future<void> Function(Json) saveDraft;
  final Future<void> Function(Json) enqueue;
  final Future<Json?> Function(String) restoreRejected;
  final Future<void> Function() syncNow;
  final Future<void> Function() signOut;

  @override
  State<CaptureScreen> createState() => _CaptureScreenState();
}

class _CaptureScreenState extends State<CaptureScreen> {
  StreamSubscription<Position>? _route;
  String? _lastTrip;
  late final AppLifecycleListener _lifecycle;
  bool _starting = false;
  void _stopRoute() {
    _route?.cancel();
    _route = null;
    if (mounted) setState(() {});
  }

  Future<void> _toggleRoute() async {
    if (_route != null) {
      _stopRoute();
      return;
    }
    if (_starting) return;
    _starting = true;
    try {
      final consent = await showDialog<bool>(
        context: context,
        builder: (context) => AlertDialog(
          title: const Text('Share survey route?'),
          content: const Text(
            'GPS points are saved offline and sent to central administrators when connected. Routes are visible for 24 hours. Keep this screen open and tap Stop to finish.',
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(context, false),
              child: const Text('Cancel'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(context, true),
              child: const Text('Start'),
            ),
          ],
        ),
      );
      if (consent != true || !mounted) return;
      final permission = await Geolocator.requestPermission();
      if (!mounted) return;
      if (![
        LocationPermission.always,
        LocationPermission.whileInUse,
      ].contains(permission)) {
        throw StateError('GPS denied');
      }
      final trip = const Uuid().v4();
      _lastTrip = trip;
      _route =
          Geolocator.getPositionStream(
            locationSettings: const LocationSettings(
              accuracy: LocationAccuracy.high,
              distanceFilter: 10,
            ),
          ).listen(
            (p) async {
              if (!mounted ||
                  _route == null ||
                  p.isMocked ||
                  !p.accuracy.isFinite ||
                  p.accuracy <= 0 ||
                  p.accuracy > 100000) {
                return;
              }
              try {
                await widget.saveFix!({
                  'trip': trip,
                  ...GpsPoint(
                    p.latitude,
                    p.longitude,
                    p.accuracy,
                    p.timestamp,
                  ).toJson(),
                });
              } catch (_) {
                _routeError();
              }
            },
            onError: (_) => _routeError(),
            onDone: _stopRoute,
          );
      setState(() {});
    } catch (_) {
      _routeError();
    } finally {
      _starting = false;
    }
  }

  void _routeError() {
    if (!mounted) return;
    _stopRoute();
    ScaffoldMessenger.of(context).showSnackBar(
      const SnackBar(
        content: Text(
          'Route stopped. Check GPS permissions and available storage.',
        ),
      ),
    );
  }

  final _scale = TextEditingController();
  String? _category;
  String _sensitivity = 'None';
  final _title = TextEditingController();
  final _notes = TextEditingController();
  final _form = GlobalKey<FormState>();
  final _picker = ImagePicker();
  final Map<String, String> _selection = {};
  List<GpsPoint> _points = [];
  Position? _deviceReading;
  Uint8List? _photo;
  String? _encodedPhoto;
  Future<void> _writes = Future.value();
  bool _obtainingGps = false;
  bool _pickingPhoto = false;
  bool _saving = false;
  int _active = 0;
  int _speed = 1;
  Timer? _playback;
  ui.Image? _art;

  @override
  void initState() {
    super.initState();
    _lifecycle = AppLifecycleListener(onPause: _stopRoute);
    _loadDraft(widget.initialDraft);
    unawaited(_loadArt());
    unawaited(_restoreCamera());
  }

  Future<void> _loadArt() async {
    final bytes = await rootBundle.load(_reference);
    final codec = await ui.instantiateImageCodec(bytes.buffer.asUint8List());
    final frame = await codec.getNextFrame();
    codec.dispose();
    if (!mounted) {
      frame.image.dispose();
      return;
    }
    setState(() => _art = frame.image);
  }

  void _loadDraft(Json data) {
    _category = data['user_category'] as String?;
    _sensitivity = data['sensitivity_flag'] as String? ?? 'None';
    _scale.text = data['estimated_scale']?.toString() ?? '';
    _title.text = data['title'] as String? ?? '';
    _notes.text = data['notes'] as String? ?? '';
    _points = ((data['points'] as List?) ?? [])
        .cast<Json>()
        .map(GpsPoint.fromJson)
        .toList();
    _active = _points.isEmpty ? 0 : _points.length - 1;
    _encodedPhoto = data['photo'] as String?;
    _photo = _encodedPhoto == null ? null : base64Decode(_encodedPhoto!);
    _selection.clear();
    final savedSelection = data['selection'] as Json?;
    if (savedSelection != null) {
      for (final level in _levels) {
        final value = savedSelection[level] as String?;
        if (value != null) _selection[level] = value;
      }
    }
    for (final location in widget.locations) {
      if (location['code'] != data['location_code']) continue;
      for (final level in _levels) {
        _selection[level] = location[level] as String;
      }
      break;
    }
  }

  String? get _locationCode {
    if (_selection.length != _levels.length) return null;
    for (final location in widget.locations) {
      if (_levels.every((level) => location[level] == _selection[level])) {
        return location['code'] as String;
      }
    }
    return null;
  }

  Json _payload() => {
    'title': _title.text.trim(),
    'user_category': _category,
    'estimated_scale': int.tryParse(_scale.text),
    'sensitivity_flag': _sensitivity,
    'notes': _notes.text.trim(),
    'location_code': _locationCode,
    'points': _points.map((point) => point.toJson()).toList(),
    'photo': _encodedPhoto,
  };

  void _persist() {
    final snapshot = _payload()..['selection'] = Map.of(_selection);
    _writes = _writes.then((_) => widget.saveDraft(snapshot)).catchError((
      Object error,
    ) {
      if (mounted) {
        _message(
          'Could not autosave this draft. Keep the app open and try Save Offline.',
        );
      }
    });
  }

  void _message(String text, {SnackBarAction? action}) {
    ScaffoldMessenger.of(
      context,
    ).showSnackBar(SnackBar(content: Text(text), action: action));
  }

  Future<void> _captureGps() async {
    if (_points.length >= 20) {
      _message('A report can contain up to 20 points.');
      return;
    }
    setState(() => _obtainingGps = true);
    try {
      if (!await Geolocator.isLocationServiceEnabled()) {
        if (mounted) {
          _message(
            'Turn on device location to capture a GPS point.',
            action: SnackBarAction(
              label: 'Settings',
              onPressed: Geolocator.openLocationSettings,
            ),
          );
        }
        return;
      }
      var permission = await Geolocator.checkPermission();
      if (permission == LocationPermission.denied) {
        permission = await Geolocator.requestPermission();
      }
      if (permission == LocationPermission.denied ||
          permission == LocationPermission.deniedForever) {
        if (mounted) {
          _message(
            'Allow location access to capture a GPS point.',
            action: SnackBarAction(
              label: 'Settings',
              onPressed: Geolocator.openAppSettings,
            ),
          );
        }
        return;
      }
      final position = await Geolocator.getCurrentPosition(
        locationSettings: AndroidSettings(
          accuracy: LocationAccuracy.best,
          forceLocationManager: false,
          timeLimit: const Duration(seconds: 40),
        ),
      );
      if (!mounted) return;
      if (position.isMocked ||
          position.accuracy > 100000 ||
          position.accuracy <= 0 ||
          !position.accuracy.isFinite) {
        _message('GPS quality could not be verified. Try again outside.');
        return;
      }
      _savePoint(
        GpsPoint(
          position.latitude,
          position.longitude,
          position.accuracy,
          position.timestamp,
        ),
        position,
      );
    } on TimeoutException {
      if (mounted) {
        _message(
          'No GPS fix yet. Move to a clear view of the sky and try again.',
        );
      }
    } catch (_) {
      if (mounted) {
        _message(
          'Could not get a GPS fix. Check device location and try again.',
        );
      }
    } finally {
      if (mounted) setState(() => _obtainingGps = false);
    }
  }

  Future<void> _restoreCamera() async {
    try {
      final response = await _picker.retrieveLostData();
      final files = response.files;
      if (mounted && files != null && files.isNotEmpty) {
        await _attach(files.first);
      }
    } catch (_) {
      if (mounted) {
        _message(
          'Could not recover the photo. Your report draft is still saved.',
        );
      }
    }
  }

  Future<void> _addPhoto() async {
    final source = await showModalBottomSheet<ImageSource>(
      context: context,
      builder: (context) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(
              leading: const Icon(Icons.photo_camera_outlined),
              title: const Text('Take photo'),
              onTap: () => Navigator.pop(context, ImageSource.camera),
            ),
            ListTile(
              leading: const Icon(Icons.photo_library_outlined),
              title: const Text('Choose from gallery'),
              onTap: () => Navigator.pop(context, ImageSource.gallery),
            ),
          ],
        ),
      ),
    );
    if (source == null || !mounted) return;
    setState(() => _pickingPhoto = true);
    try {
      final file = await _picker.pickImage(
        source: source,
        maxWidth: 1500,
        maxHeight: 1500,
        imageQuality: 75,
        requestFullMetadata: false,
      );
      if (file != null && mounted) await _attach(file);
    } catch (_) {
      if (mounted) _message('Could not add the photo.');
    } finally {
      if (mounted) setState(() => _pickingPhoto = false);
    }
  }

  Future<void> _attach(XFile file) async {
    if (await file.length() > 2097152) {
      if (mounted) _message('Choose a JPEG or PNG under 2 MB.');
      return;
    }
    final bytes = await file.readAsBytes();
    if (!mounted) return;
    final jpeg =
        bytes.length > 3 &&
        bytes[0] == 0xff &&
        bytes[1] == 0xd8 &&
        bytes[2] == 0xff;
    final png =
        bytes.length > 8 &&
        bytes[0] == 0x89 &&
        bytes[1] == 0x50 &&
        bytes[2] == 0x4e &&
        bytes[3] == 0x47;
    if (!jpeg && !png) {
      _message('Choose a JPEG or PNG photo.');
      return;
    }
    setState(() {
      _photo = bytes;
      _encodedPhoto = base64Encode(bytes);
    });
    _persist();
  }

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    if (_locationCode == null || _points.isEmpty) {
      _message(
        _locationCode == null
            ? 'Select a village for the report.'
            : 'Capture at least one GPS point.',
      );
      return;
    }
    if (_photo == null) {
      _message('Add one photo before saving the report.');
      return;
    }
    setState(() => _saving = true);
    try {
      await _writes;
      await widget.enqueue(_payload());
      if (!mounted) return;
      _playback?.cancel();
      setState(() {
        _playback = null;
        _loadDraft({});
      });
      _message('Report saved to this device. It will sync automatically.');
    } catch (_) {
      if (mounted) {
        _message('Report could not be saved. Your draft is still open.');
      }
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Future<void> _viewReports() async {
    final id = await showModalBottomSheet<String>(
      context: context,
      showDragHandle: true,
      isScrollControlled: true,
      builder: (context) => FractionallySizedBox(
        heightFactor: .75,
        child: SafeArea(
          child: Column(
            children: [
              const ListTile(
                title: Text('Saved reports'),
                subtitle: Text('Local queue and web review outcomes'),
              ),
              Expanded(
                child: widget.reports.isEmpty
                    ? const Center(child: Text('No saved reports yet.'))
                    : ListView(
                        children: widget.reports.map((report) {
                          final error = report['error'] as String?;
                          final label = error != null
                              ? 'Needs attention'
                              : switch (report['status']) {
                                  'pending' => 'Waiting to sync',
                                  'validated' => 'Validated',
                                  'returned' => 'Corrections requested',
                                  'shared' => 'Feedback shared',
                                  'planned' => 'Planned',
                                  'already_served' => 'Already served',
                                  'duplicate' => 'Duplicate',
                                  'deferred' => 'Deferred',
                                  'referred' => 'Referred',
                                  _ => 'Received by Laravel',
                                };
                          return ListTile(
                            leading: Icon(
                              error == null
                                  ? Icons.description_outlined
                                  : Icons.error_outline,
                            ),
                            title: Text(report['title'] as String),
                            subtitle: Text(
                              [
                                label,
                                ?error,
                                ?(report['feedback'] as String?),
                              ].join('\n'),
                            ),
                            trailing: error == null
                                ? null
                                : const Icon(Icons.edit_outlined),
                            onTap: error == null
                                ? null
                                : () => Navigator.pop(
                                    context,
                                    report['id'] as String,
                                  ),
                          );
                        }).toList(),
                      ),
              ),
            ],
          ),
        ),
      ),
    );
    if (id == null || !mounted) return;
    if (_title.text.isNotEmpty ||
        _notes.text.isNotEmpty ||
        _points.isNotEmpty ||
        _photo != null ||
        _selection.isNotEmpty) {
      final replace = await showDialog<bool>(
        context: context,
        builder: (context) => AlertDialog(
          title: const Text('Replace the open draft?'),
          content: const Text('The saved report will open for correction.'),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(context, false),
              child: const Text('Cancel'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(context, true),
              child: const Text('Replace draft'),
            ),
          ],
        ),
      );
      if (replace != true || !mounted) return;
    }
    await _writes;
    final draft = await widget.restoreRejected(id);
    if (mounted && draft != null) setState(() => _loadDraft(draft));
  }

  void _togglePlayback() {
    if (_playback != null) {
      _playback!.cancel();
      setState(() => _playback = null);
      return;
    }
    setState(() => _active = 0);
    _playback = Timer.periodic(Duration(milliseconds: 850 ~/ _speed), (timer) {
      setState(() {
        if (_active >= _points.length - 1) {
          timer.cancel();
          _playback = null;
        } else {
          _active++;
        }
      });
    });
  }

  int _tab = 0;
  bool _grid = false;
  Future<void> _navigate(int index) async {
    if (_tab != 0) return;
    setState(() => _tab = index);
    if (index == 0) {
      _scroll.animateTo(
        0,
        duration: const Duration(milliseconds: 300),
        curve: Curves.easeOutCubic,
      );
    } else if (index == 1) {
      await _openMap();
    } else if (index == 2) {
      await _viewReports();
    } else {
      await widget.syncNow();
    }
    if (mounted) setState(() => _tab = 0);
  }

  final _scroll = ScrollController();

  @override
  void dispose() {
    _route?.cancel();
    _scroll.dispose();
    _lifecycle.dispose();
    _scale.dispose();
    _title.dispose();
    _notes.dispose();
    _playback?.cancel();
    _art?.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final waiting = widget.reports
        .where((report) => report['status'] == 'pending')
        .length;
    final needsSignIn = widget.syncState == SyncState.signInRequired;
    final online = widget.syncState == SyncState.ready;
    final locked = _saving || _obtainingGps || _pickingPhoto;
    return Scaffold(
      appBar: AppBar(
        foregroundColor: Colors.white,
        backgroundColor: _navy,
        centerTitle: false,
        titleSpacing: 0,
        title: Row(
          children: [
            SizedBox(
              width: 30,
              height: 32,
              child: ClipOval(
                child: Image.asset('assets/earn-logo.png', fit: BoxFit.contain),
              ),
            ),
            const SizedBox(width: 7),
            const Expanded(
              child: Text(
                'EARN Electrification Portal',
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  fontSize: 14,
                  fontWeight: FontWeight.w700,
                  height: 1.2,
                ),
              ),
            ),
          ],
        ),
        actions: [
          if (widget.saveFix != null)
            IconButton(
              tooltip: _route == null
                  ? 'Share survey route'
                  : 'Stop sharing route',
              icon: Icon(
                _route == null ? Icons.route : Icons.stop_circle,
                color: _route == null ? null : Colors.red,
              ),
              onPressed: _toggleRoute,
            ),
          IconButton(
            onPressed: locked ? null : _viewReports,
            tooltip: 'Saved reports',
            icon: Badge(
              isLabelVisible: waiting > 0,
              label: Text('$waiting'),
              child: const Icon(Icons.notifications_outlined),
            ),
          ),
        ],
      ),
      drawerEdgeDragWidth: 32,
      drawer: Drawer(
        width: math.min(340.0, MediaQuery.sizeOf(context).width * .87),
        shape: const RoundedRectangleBorder(
          borderRadius: BorderRadius.horizontal(right: Radius.circular(26)),
        ),
        child: SafeArea(
          child: ListView(
            padding: EdgeInsets.zero,
            children: [
              Container(
                padding: const EdgeInsets.all(22),
                decoration: const BoxDecoration(
                  gradient: LinearGradient(
                    colors: [_navy, fieldTeal],
                    begin: Alignment.topLeft,
                    end: Alignment.bottomRight,
                  ),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        ClipRRect(
                          borderRadius: BorderRadius.circular(14),
                          child: Image.asset(
                            'assets/earn-logo.png',
                            width: 68,
                            height: 66,
                            fit: BoxFit.cover,
                          ),
                        ),
                        const Spacer(),
                        IconButton(
                          onPressed: () => Navigator.pop(context),
                          icon: const Icon(Icons.close, color: Colors.white),
                          tooltip: 'Close menu',
                        ),
                      ],
                    ),
                    const SizedBox(height: 16),
                    Text(
                      widget.session.user['name'] as String,
                      style: const TextStyle(
                        color: Colors.white,
                        fontWeight: FontWeight.bold,
                        fontSize: 19,
                      ),
                    ),
                    Text(
                      'EARN · ${widget.session.district}',
                      style: const TextStyle(color: Colors.white70),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 12),
              for (final item in [
                (0, Icons.edit_location_alt_outlined, 'Report capture'),
                (1, Icons.map_outlined, 'Northern Uganda offline map'),
                (2, Icons.inventory_2_outlined, 'Saved reports'),
                (3, Icons.sync, 'Sync now'),
              ])
                ListTile(
                  selected: item.$1 == _tab,
                  selectedTileColor: _ice,
                  leading: Icon(item.$2),
                  title: Text(item.$3),
                  onTap: locked
                      ? null
                      : () {
                          Navigator.pop(context);
                          unawaited(_navigate(item.$1));
                        },
                ),
              const Divider(),
              const ListTile(
                leading: Icon(Icons.settings_outlined),
                title: Text('Settings'),
              ),
              WelcomeSetting(owner: widget.session.owner),
              SwitchListTile(
                title: const Text('Easting and northing'),
                subtitle: const Text('Arc 1960 · UTM 36N'),
                value: _grid,
                onChanged: (v) => setState(() => _grid = v),
              ),
              ListTile(
                leading: const Icon(Icons.logout),
                title: const Text('Sign out'),
                onTap: locked
                    ? null
                    : () {
                        Navigator.pop(context);
                        unawaited(widget.signOut());
                      },
              ),
            ],
          ),
        ),
      ),
      bottomNavigationBar: NavigationBar(
        height: 70,
        selectedIndex: _tab,
        animationDuration: const Duration(milliseconds: 320),
        indicatorColor: const Color(0xffc6ede4),
        backgroundColor: Colors.white,
        onDestinationSelected: locked ? null : _navigate,
        destinations: [
          const NavigationDestination(
            icon: Icon(Icons.edit_location_alt_outlined),
            selectedIcon: Icon(Icons.edit_location_alt),
            label: 'Capture',
          ),
          const NavigationDestination(
            icon: Icon(Icons.map_outlined),
            selectedIcon: Icon(Icons.map),
            label: 'Map',
          ),
          const NavigationDestination(
            icon: Icon(Icons.inbox_outlined),
            selectedIcon: Icon(Icons.inbox),
            label: 'Reports',
          ),
          NavigationDestination(
            icon: AnimatedSwitcher(
              duration: const Duration(milliseconds: 240),
              child: widget.syncing
                  ? const SizedBox.square(
                      dimension: 20,
                      child: CircularProgressIndicator(strokeWidth: 2),
                    )
                  : Badge(
                      isLabelVisible: waiting + widget.pendingFixes > 0,
                      label: Text('${waiting + widget.pendingFixes}'),
                      child: const Icon(Icons.sync),
                    ),
            ),
            label: 'Sync',
          ),
        ],
      ),
      body: SafeArea(
        top: false,
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 780),
            child: Form(
              key: _form,
              child: ListView(
                controller: _scroll,
                padding: const EdgeInsets.fromLTRB(10, 12, 10, 0),
                children: [
                  Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Padding(
                        padding: EdgeInsets.only(right: 7),
                        child: Icon(
                          Icons.location_on,
                          color: Color(0xff009752),
                          size: 29,
                        ),
                      ),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'Community Report Capture',
                              style: Theme.of(context).textTheme.titleLarge
                                  ?.copyWith(
                                    color: _ink,
                                    fontWeight: FontWeight.w800,
                                    fontSize: 19,
                                  ),
                            ),
                            const Text(
                              'Field data collection in Northern Uganda',
                              style: TextStyle(fontSize: 11, color: _ink),
                            ),
                          ],
                        ),
                      ),
                      _pill(
                        needsSignIn
                            ? 'Sign in'
                            : online
                            ? 'Online'
                            : 'Offline',
                        icon: online ? Icons.wifi : Icons.wifi_off,
                        tint: online ? _green : const Color(0xffffe6c5),
                      ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  _panel(
                    color: _ice,
                    child: Row(
                      children: [
                        const Icon(
                          Icons.cloud_sync_outlined,
                          size: 19,
                          color: fieldTeal,
                        ),
                        const SizedBox(width: 6),
                        Expanded(
                          child: Text(
                            widget.pendingFixes == 0
                                ? 'Local sync status'
                                : 'GPS queued: ${widget.pendingFixes}',
                            style: const TextStyle(
                              fontSize: 11,
                              fontWeight: FontWeight.w800,
                            ),
                          ),
                        ),
                        _pill(
                          '${waiting + widget.pendingFixes} unsynced',
                          tint: _green,
                          icon: Icons.storage,
                        ),
                        IconButton(
                          tooltip: needsSignIn
                              ? 'Reconnect account'
                              : 'Sync when online',
                          onPressed: widget.syncing ? null : widget.syncNow,
                          visualDensity: VisualDensity.compact,
                          icon: widget.syncing
                              ? const SizedBox.square(
                                  dimension: 17,
                                  child: CircularProgressIndicator(
                                    strokeWidth: 2,
                                  ),
                                )
                              : Icon(
                                  needsSignIn ? Icons.login : Icons.sync,
                                  color: _navy,
                                  size: 21,
                                ),
                        ),
                      ],
                    ),
                  ),
                  if (needsSignIn)
                    TextButton(
                      onPressed: widget.syncNow,
                      child: const Text('Sign in again to sync saved reports'),
                    ),
                  if (widget.syncState == SyncState.retry)
                    const Padding(
                      padding: EdgeInsets.only(top: 6),
                      child: Text(
                        'The server is unavailable. Uploads will retry.',
                        style: TextStyle(fontSize: 11),
                      ),
                    ),
                  const SizedBox(height: 10),
                  LayoutBuilder(
                    builder: (context, constraints) {
                      final location = _location(locked);
                      final map = Column(
                        children: [_map(), const SizedBox(height: 6), _gps()],
                      );
                      if (constraints.maxWidth < 330) {
                        return Column(
                          children: [location, const SizedBox(height: 7), map],
                        );
                      }
                      return Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Expanded(flex: 39, child: location),
                          const SizedBox(width: 7),
                          Expanded(flex: 61, child: map),
                        ],
                      );
                    },
                  ),
                  const SizedBox(height: 10),
                  OutlinedButton.icon(
                    icon: const Icon(Icons.add_location_alt_outlined),
                    label: const Text('Add point · GPS or coordinates'),
                    onPressed: locked ? null : _enterPoint,
                  ),
                  Row(
                    children: [
                      Expanded(
                        child: FilledButton.icon(
                          onPressed: locked ? null : _captureGps,
                          icon: const Icon(Icons.my_location),
                          style: FilledButton.styleFrom(
                            backgroundColor: fieldTeal,
                            padding: const EdgeInsets.symmetric(vertical: 13),
                          ),
                          label: Text(
                            _obtainingGps ? 'Getting GPS…' : 'Capture point',
                          ),
                        ),
                      ),
                      const SizedBox(width: 7),
                      Expanded(
                        child: FilledButton.tonalIcon(
                          onPressed: locked ? null : _addPhoto,
                          icon: const Icon(Icons.photo_camera_outlined),
                          style: FilledButton.styleFrom(
                            backgroundColor: const Color(0xffdcf4ee),
                            padding: const EdgeInsets.symmetric(vertical: 13),
                          ),
                          label: Text(
                            _photo == null ? 'Add photo' : 'Replace photo',
                          ),
                        ),
                      ),
                      if (_photo != null)
                        IconButton(
                          tooltip: 'Preview photo',
                          onPressed: _viewPhoto,
                          icon: ClipRRect(
                            borderRadius: BorderRadius.circular(7),
                            child: Image.memory(
                              _photo!,
                              width: 34,
                              height: 36,
                              fit: BoxFit.cover,
                            ),
                          ),
                        ),
                    ],
                  ),
                  if (_points.isNotEmpty)
                    Align(
                      alignment: Alignment.centerRight,
                      child: TextButton.icon(
                        onPressed: locked
                            ? null
                            : () {
                                _playback?.cancel();
                                setState(() {
                                  _playback = null;
                                  _points.removeLast();
                                  _active = math.max(0, _points.length - 1);
                                });
                                _persist();
                              },
                        icon: const Icon(Icons.undo, size: 14),
                        label: const Text('Remove last point'),
                      ),
                    ),
                  const SizedBox(height: 7),
                  _measurement(),
                  const SizedBox(height: 8),
                  _timeline(),
                  const SizedBox(height: 9),
                  TextFormField(
                    controller: _title,
                    enabled: !locked,
                    onChanged: (_) => _persist(),
                    maxLength: 160,
                    decoration: const InputDecoration(
                      labelText: 'Report title',
                      counterText: '',
                    ),
                    validator: (value) => (value ?? '').trim().isEmpty
                        ? 'Enter a title for the report.'
                        : null,
                  ),
                  const SizedBox(height: 7),
                  DropdownButtonFormField<String>(
                    key: ValueKey('category-$_category'),
                    initialValue: _category,
                    isExpanded: true,
                    decoration: const InputDecoration(
                      labelText: 'Power user category',
                    ),
                    items: [
                      for (final name in [
                        'Household cluster',
                        'Trading centre',
                        'Public institution',
                        'Productive-use site',
                        'Water pumping station',
                      ])
                        DropdownMenuItem(value: name, child: Text(name)),
                    ],
                    validator: (v) => v == null ? 'Select the category' : null,
                    onChanged: locked
                        ? null
                        : (v) {
                            setState(() => _category = v);
                            _persist();
                          },
                  ),
                  const SizedBox(height: 7),
                  TextFormField(
                    controller: _scale,
                    enabled: !locked,
                    keyboardType: TextInputType.number,
                    inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                    decoration: const InputDecoration(
                      labelText: 'Estimated structures or users',
                    ),
                    validator: (v) {
                      final n = int.tryParse(v ?? '') ?? 0;
                      return n < 1 || n > 100000 ? 'Enter 1 to 100,000' : null;
                    },
                    onChanged: (_) => _persist(),
                  ),
                  const SizedBox(height: 7),
                  DropdownButtonFormField<String>(
                    key: ValueKey('sensitivity-$_sensitivity'),
                    initialValue: _sensitivity,
                    isExpanded: true,
                    decoration: const InputDecoration(labelText: 'Sensitivity'),
                    items: [
                      for (final name in [
                        'None',
                        'Land tenure or dispute',
                        'Refugee or host-community context',
                        'Gender-related note',
                      ])
                        DropdownMenuItem(
                          value: name,
                          child: Text(name, overflow: TextOverflow.ellipsis),
                        ),
                    ],
                    onChanged: locked
                        ? null
                        : (v) {
                            setState(() => _sensitivity = v ?? 'None');
                            _persist();
                          },
                  ),
                  const SizedBox(height: 7),
                  TextFormField(
                    controller: _notes,
                    enabled: !locked,
                    onChanged: (_) => _persist(),
                    maxLength: 2000,
                    decoration: const InputDecoration(
                      labelText: 'Field notes',
                      counterText: '',
                    ),
                    maxLines: 2,
                  ),
                  const SizedBox(height: 10),
                  FilledButton.icon(
                    onPressed: locked ? null : _save,
                    icon: const Icon(Icons.download_outlined),
                    style: FilledButton.styleFrom(
                      backgroundColor: fieldTeal,
                      padding: const EdgeInsets.symmetric(vertical: 14),
                      textStyle: const TextStyle(
                        fontSize: 17,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                    label: Text(_saving ? 'Saving…' : 'Save Offline'),
                  ),
                  const Padding(
                    padding: EdgeInsets.symmetric(vertical: 9),
                    child: Row(
                      children: [
                        Icon(Icons.sync, color: fieldTeal, size: 18),
                        SizedBox(width: 7),
                        Expanded(
                          child: Text(
                            'Saved reports sync when the survey server is reachable.',
                            style: TextStyle(fontSize: 11),
                          ),
                        ),
                      ],
                    ),
                  ),
                  SizedBox(
                    height: 32,
                    child: _artwork(const Rect.fromLTWH(55, 1571, 831, 48)),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }

  Future<void> _viewPhoto() async {
    await showDialog<void>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Field photo'),
        content: Image.memory(_photo!, fit: BoxFit.contain),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Close'),
          ),
          TextButton(
            onPressed: () {
              Navigator.pop(context);
              setState(() {
                _photo = null;
                _encodedPhoto = null;
              });
              _persist();
            },
            child: const Text('Remove photo'),
          ),
        ],
      ),
    );
  }

  Widget _artwork(Rect source) => _art == null
      ? const SizedBox.expand()
      : CustomPaint(
          painter: _Artwork(_art!, source),
          child: const SizedBox.expand(),
        );

  Widget _location(bool locked) {
    var available = widget.locations;
    final controls = <Widget>[];
    for (var index = 0; index < _levels.length; index++) {
      final level = _levels[index];
      final options =
          available
              .map((location) => location[level] as String)
              .toSet()
              .toList()
            ..sort();
      final selected = options.contains(_selection[level])
          ? _selection[level]
          : null;
      controls.add(
        Padding(
          padding: const EdgeInsets.only(bottom: 7),
          child: InputDecorator(
            decoration: InputDecoration(
              labelText: _levelNames[index],
              labelStyle: const TextStyle(
                fontSize: 13,
                fontWeight: FontWeight.w700,
              ),
              contentPadding: const EdgeInsets.symmetric(
                horizontal: 8,
                vertical: 1,
              ),
            ),
            child: DropdownButtonHideUnderline(
              child: DropdownButton<String>(
                value: selected,
                isExpanded: true,
                isDense: true,
                hint: const Text('Select', style: TextStyle(fontSize: 11)),
                items: options
                    .map(
                      (option) => DropdownMenuItem(
                        value: option,
                        child: Text(
                          option,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(fontSize: 11),
                        ),
                      ),
                    )
                    .toList(),
                onChanged: locked || options.isEmpty
                    ? null
                    : (value) {
                        setState(() {
                          for (final descendant in _levels.skip(index)) {
                            _selection.remove(descendant);
                          }
                          if (value != null) _selection[level] = value;
                        });
                        _persist();
                      },
              ),
            ),
          ),
        ),
      );
      available = selected == null
          ? []
          : available.where((location) => location[level] == selected).toList();
    }
    return _panel(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _section(Icons.layers_outlined, 'Location'),
          const Text('Administrative unit', style: TextStyle(fontSize: 10)),
          const SizedBox(height: 12),
          ...controls,
          if (widget.locations.isEmpty)
            const Text(
              'No assigned locations. Sync to update.',
              style: TextStyle(fontSize: 11),
            ),
        ],
      ),
    );
  }

  void _savePoint(GpsPoint point, Position? reading) {
    if (!mounted || _points.length >= 20) return;
    _playback?.cancel();
    setState(() {
      _points.add(point);
      _deviceReading = reading;
      _active = _points.length - 1;
      _playback = null;
    });
    _persist();
    _message('Point ${_points.length} added to draft');
  }

  Future<void> _enterPoint() async {
    if (_points.length >= 20) {
      _message('Maximum 20 points per report.');
      return;
    }
    final result = await showDialog<Object>(
      context: context,
      builder: (_) => PointEntry(number: _points.length + 1, projected: _grid),
    );
    if (!mounted) return;
    if (result is GpsPoint) {
      _savePoint(result, null);
    } else if (result == 'gps') {
      await _captureGps();
    } else if (result == 'map') {
      await _openMap();
    }
  }

  Future<void> _openMap() async {
    final reading = await Navigator.push<Position>(
      context,
      MaterialPageRoute<Position>(
        builder: (_) => FieldMap(
          session: widget.session,
          points: List.of(_points),
          allowCapture: _points.length < 20 && !_saving && !_obtainingGps,
        ),
      ),
    );
    if (!mounted || reading == null || _saving || _obtainingGps) return;
    _savePoint(
      GpsPoint(
        reading.latitude,
        reading.longitude,
        reading.accuracy,
        reading.timestamp,
      ),
      reading,
    );
  }

  Widget _map() => Semantics(
    label: 'Offline track preview with ${_points.length} captured points',
    child: Container(
      height: 184,
      decoration: BoxDecoration(
        color: const Color(0xff143f40),
        borderRadius: BorderRadius.circular(12),
      ),
      clipBehavior: Clip.antiAlias,
      child: Stack(
        fit: StackFit.expand,
        children: [
          CustomPaint(painter: _TrackPainter(List.of(_points), _active)),
          Positioned(
            right: 0,
            top: 0,
            child: IconButton(
              onPressed: _openMap,
              tooltip: 'Open offline map',
              color: Colors.white,
              icon: const Icon(Icons.open_in_full, size: 18),
            ),
          ),
          const Positioned(
            top: 8,
            left: 8,
            child: Text(
              'Offline track',
              style: TextStyle(
                color: Colors.white,
                fontWeight: FontWeight.w700,
                fontSize: 11,
              ),
            ),
          ),
          if (_points.isEmpty)
            const Center(
              child: Padding(
                padding: EdgeInsets.all(10),
                child: Text(
                  'Capture a point to start the track',
                  textAlign: TextAlign.center,
                  style: TextStyle(color: Colors.white70, fontSize: 12),
                ),
              ),
            ),
        ],
      ),
    ),
  );

  Widget _gps() {
    final point = _points.isEmpty ? null : _points[_active];
    return _panel(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          _section(
            Icons.gps_fixed,
            point == null
                ? 'Live GPS'
                : point.capturedAt == null
                ? 'Manual · P${_active + 1}'
                : 'Live GPS · P${_active + 1}',
          ),
          if (_lastTrip case final trip?)
            TextButton.icon(
              onPressed: () async {
                await Clipboard.setData(ClipboardData(text: trip));
                if (mounted) _message('Route ID copied.');
              },
              icon: const Icon(Icons.copy, size: 16),
              label: const Text('Copy latest route ID'),
            ),
          const SizedBox(height: 5),
          Wrap(
            runSpacing: 3,
            spacing: 12,
            children: [
              if (_grid)
                _reading(
                  'Arc 1960 / UTM 36N',
                  point == null
                      ? null
                      : arcText(point.longitude, point.latitude),
                )
              else ...[
                _reading('Lat', point?.latitude.toStringAsFixed(7)),
                _reading('Long', point?.longitude.toStringAsFixed(7)),
              ],
              if (_deviceReading case final reading?
                  when point?.capturedAt == reading.timestamp) ...[
                if (reading.altitude.isFinite && reading.altitudeAccuracy > 0)
                  _reading(
                    'Device altitude',
                    '${reading.altitude.toStringAsFixed(1)} m',
                  ),
                if (reading.speed.isFinite &&
                    reading.speed >= 0 &&
                    reading.speedAccuracy > 0)
                  _reading(
                    'Speed',
                    '${(reading.speed * 3.6).toStringAsFixed(1)} km/h',
                  ),
                if (reading.speed > 1 &&
                    reading.heading.isFinite &&
                    reading.headingAccuracy > 0)
                  _reading(
                    'Direction of travel',
                    '${reading.heading.toStringAsFixed(0)}°',
                  ),
              ],
              ActionChip(
                label: Text(_grid ? 'Show lat / lon' : 'Show E / N'),
                onPressed: () => setState(() => _grid = !_grid),
              ),
              _reading(
                'Accuracy',
                point?.accuracy == null
                    ? null
                    : '±${point!.accuracy!.toStringAsFixed(1)} m',
              ),
              _reading(
                'Time (EAT)',
                point?.capturedAt == null ? null : _clock(point!.capturedAt!),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _measurement() {
    final end = _points.length - 1;
    final from = end > 0 ? _points[end - 1] : null;
    final to = end > 0 ? _points[end] : null;
    final metres = from == null || to == null
        ? null
        : Geolocator.distanceBetween(
            from.latitude,
            from.longitude,
            to.latitude,
            to.longitude,
          );
    final bearing = from == null || to == null
        ? null
        : (Geolocator.bearingBetween(
                    from.latitude,
                    from.longitude,
                    to.latitude,
                    to.longitude,
                  ) +
                  360) %
              360;
    const directions = ['N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW'];
    final direction = bearing == null || metres == null || metres < .005
        ? '—'
        : '${directions[(bearing / 45).round() % 8]} · ${bearing.round() % 360}°';
    final overlap =
        from?.accuracy != null &&
        to?.accuracy != null &&
        metres! <= from!.accuracy! + to!.accuracy!;
    return _panel(
      color: _green,
      child: Column(
        children: [
          Row(
            children: [
              Expanded(
                child: _reading(
                  'Distance moved',
                  metres == null ? null : '${metres.toStringAsFixed(2)} m',
                  large: true,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: _reading('Direction moved', direction, large: true),
              ),
            ],
          ),
          if (metres != null)
            Align(
              alignment: Alignment.centerLeft,
              child: Padding(
                padding: const EdgeInsets.only(top: 3),
                child: Text(
                  'P$end → P${end + 1}${overlap ? ' · Movement uncertain within GPS accuracy' : ''}',
                  style: const TextStyle(fontSize: 10),
                ),
              ),
            ),
        ],
      ),
    );
  }

  Widget _timeline() => _panel(
    color: _ice,
    child: Column(
      children: [
        _section(Icons.layers_outlined, 'Collection timeline (playback)'),
        Row(
          children: [
            IconButton.filled(
              onPressed: _points.length < 2 ? null : _togglePlayback,
              tooltip: _playback == null
                  ? 'Play collection timeline'
                  : 'Stop playback',
              icon: Icon(_playback == null ? Icons.play_arrow : Icons.stop),
            ),
            const SizedBox(width: 6),
            DropdownButton<int>(
              value: _speed,
              isDense: true,
              items: const [
                DropdownMenuItem(value: 1, child: Text('1×')),
                DropdownMenuItem(value: 2, child: Text('2×')),
              ],
              onChanged: _playback == null
                  ? (value) => setState(() => _speed = value ?? 1)
                  : null,
            ),
            Expanded(
              child: Slider(
                value: _active.toDouble(),
                max: math.max(1, _points.length - 1).toDouble(),
                divisions: math.max(1, _points.length - 1),
                onChanged: _points.length < 2 || _playback != null
                    ? null
                    : (value) => setState(() => _active = value.round()),
              ),
            ),
            if (_points.isNotEmpty)
              Text('P${_active + 1}', style: const TextStyle(fontSize: 11)),
          ],
        ),
      ],
    ),
  );
}

Widget _panel({required Widget child, Color color = Colors.white}) => Container(
  padding: const EdgeInsets.all(8),
  decoration: BoxDecoration(
    color: color,
    border: Border.all(color: const Color(0xffd7e6eb)),
    borderRadius: BorderRadius.circular(12),
    boxShadow: const [
      BoxShadow(color: Color(0x14163c45), blurRadius: 4, offset: Offset(0, 2)),
    ],
  ),
  child: child,
);

Widget _section(IconData icon, String label) => Row(
  children: [
    Icon(icon, size: 17, color: fieldTeal),
    const SizedBox(width: 5),
    Expanded(
      child: Text(
        label,
        style: const TextStyle(
          fontSize: 12,
          fontWeight: FontWeight.w800,
          color: _ink,
        ),
      ),
    ),
  ],
);

Widget _pill(String text, {required Color tint, required IconData icon}) =>
    DecoratedBox(
      decoration: BoxDecoration(
        color: tint,
        borderRadius: BorderRadius.circular(14),
      ),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 5, horizontal: 7),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(icon, size: 13, color: fieldTeal),
            const SizedBox(width: 3),
            Text(
              text,
              style: const TextStyle(fontSize: 10, fontWeight: FontWeight.w700),
            ),
          ],
        ),
      ),
    );

Widget _reading(String label, String? value, {bool large = false}) => Column(
  crossAxisAlignment: CrossAxisAlignment.start,
  mainAxisSize: MainAxisSize.min,
  children: [
    Text(
      label,
      style: TextStyle(fontSize: large ? 12 : 9, fontWeight: FontWeight.w600),
    ),
    Text(
      value ?? '—',
      style: TextStyle(
        fontSize: large ? 18 : 11,
        fontWeight: FontWeight.w800,
        color: _navy,
      ),
    ),
  ],
);

String _clock(DateTime time) {
  final eastAfrica = time.toUtc().add(const Duration(hours: 3));
  return '${eastAfrica.hour.toString().padLeft(2, '0')}:${eastAfrica.minute.toString().padLeft(2, '0')}:${eastAfrica.second.toString().padLeft(2, '0')}';
}

class _Artwork extends CustomPainter {
  const _Artwork(this.image, this.source);
  final ui.Image image;
  final Rect source;

  @override
  void paint(Canvas canvas, Size size) => canvas.drawImageRect(
    image,
    source,
    Offset.zero & size,
    Paint()..filterQuality = FilterQuality.medium,
  );

  @override
  bool shouldRepaint(_Artwork oldDelegate) =>
      oldDelegate.image != image || oldDelegate.source != source;
}

class _TrackPainter extends CustomPainter {
  const _TrackPainter(this.points, this.active);

  final List<GpsPoint> points;
  final int active;

  @override
  void paint(Canvas canvas, Size size) {
    final grid = Paint()..color = const Color(0xff285759);
    for (var x = 0.0; x < size.width; x += 22) {
      canvas.drawLine(Offset(x, 0), Offset(x, size.height), grid);
    }
    for (var y = 0.0; y < size.height; y += 22) {
      canvas.drawLine(Offset(0, y), Offset(size.width, y), grid);
    }
    if (points.isEmpty) return;

    final origin = points.first;
    final lonScale = math.cos(origin.latitude * math.pi / 180);
    final projected = points.map((point) {
      final change = (point.longitude - origin.longitude + 540) % 360 - 180;
      return Offset(change * lonScale, -(point.latitude - origin.latitude));
    }).toList();
    final xs = projected.map((point) => point.dx);
    final ys = projected.map((point) => point.dy);
    final minX = xs.reduce(math.min);
    final maxX = xs.reduce(math.max);
    final minY = ys.reduce(math.min);
    final maxY = ys.reduce(math.max);
    final scale = math.min(
      (size.width - 48) / math.max(.000001, maxX - minX),
      (size.height - 54) / math.max(.000001, maxY - minY),
    );
    final centre = Offset((minX + maxX) / 2, (minY + maxY) / 2);
    final pixels = projected
        .map((point) => size.center(Offset.zero) + (point - centre) * scale)
        .toList();
    final line = Paint()
      ..color = const Color(0xff9bf1df)
      ..strokeWidth = 2;
    for (var index = 1; index < pixels.length; index++) {
      canvas.drawLine(pixels[index - 1], pixels[index], line);
    }
    for (var index = 0; index < pixels.length; index++) {
      if (index != active) _pin(canvas, pixels[index], index, false);
    }
    _pin(canvas, pixels[active], active, true);
  }

  void _pin(Canvas canvas, Offset offset, int index, bool selected) {
    canvas.drawCircle(offset, selected ? 11 : 8, Paint()..color = Colors.white);
    canvas.drawCircle(
      offset,
      selected ? 8 : 6,
      Paint()
        ..color = selected ? const Color(0xff008dff) : const Color(0xff06a665),
    );
    if (index > 0 && index < points.length - 1 && !selected) return;
    final text = TextPainter(
      text: TextSpan(
        text: 'P${index + 1}',
        style: const TextStyle(
          color: Colors.white,
          fontSize: 11,
          fontWeight: FontWeight.bold,
        ),
      ),
      textDirection: TextDirection.ltr,
    )..layout();
    text.paint(canvas, offset + Offset(-text.width / 2, 12));
  }

  @override
  bool shouldRepaint(_TrackPainter oldDelegate) =>
      oldDelegate.active != active || oldDelegate.points != points;
}

class PointEntry extends StatefulWidget {
  const PointEntry({super.key, required this.number, required this.projected});
  final int number;
  final bool projected;
  @override
  State<PointEntry> createState() => _PointEntryState();
}

class _PointEntryState extends State<PointEntry> {
  late bool grid = widget.projected;
  final first = TextEditingController();
  final second = TextEditingController();
  String? error;
  @override
  void dispose() {
    first.dispose();
    second.dispose();
    super.dispose();
  }

  (double, double)? readPair() {
    final a = double.tryParse(first.text.trim());
    final b = double.tryParse(second.text.trim());
    if (a == null || b == null || !a.isFinite || !b.isFinite) return null;
    if (grid) return fromArc(a, b);
    return a.abs() <= 90 && b.abs() <= 180 ? (b, a) : null;
  }

  void change(bool next) {
    if (grid == next) return;
    final point = readPair();
    final converted = point == null
        ? null
        : next
        ? arcGrid(point.$1, point.$2)
        : (point.$2, point.$1);
    if (converted == null &&
        (first.text.isNotEmpty || second.text.isNotEmpty)) {
      setState(
        () => error = 'Check both values. Local grid covers 30–36° E, 0–5° N.',
      );
      return;
    }
    setState(() {
      grid = next;
      error = null;
      first.text = converted?.$1.toStringAsFixed(next ? 2 : 9) ?? '';
      second.text = converted?.$2.toStringAsFixed(next ? 2 : 9) ?? '';
    });
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
    title: Text('Point ${widget.number}'),
    scrollable: true,
    content: Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        FilledButton.icon(
          onPressed: () => Navigator.pop(context, 'gps'),
          icon: const Icon(Icons.my_location),
          label: const Text('My location'),
        ),
        TextButton(
          onPressed: () => Navigator.pop(context, 'map'),
          child: const Text('Choose GPS on map'),
        ),
        const Divider(),
        SegmentedButton<bool>(
          segments: const [
            ButtonSegment(value: false, label: Text('Lat / Lon')),
            ButtonSegment(value: true, label: Text('E / N')),
          ],
          selected: {grid},
          showSelectedIcon: false,
          onSelectionChanged: (v) => change(v.first),
        ),
        Text(grid ? 'Arc 1960 · UTM 36N (m)' : 'WGS84 · decimal degrees'),
        for (final controller in [first, second])
          TextField(
            controller: controller,
            keyboardType: const TextInputType.numberWithOptions(
              decimal: true,
              signed: true,
            ),
            decoration: InputDecoration(
              labelText: controller == first
                  ? (grid ? 'Easting' : 'Latitude')
                  : (grid ? 'Northing' : 'Longitude'),
            ),
          ),
        if (error != null)
          Text(
            error!,
            style: TextStyle(color: Theme.of(context).colorScheme.error),
          ),
        const Text('Manual points have no GPS accuracy or fix time.'),
      ],
    ),
    actions: [
      TextButton(
        onPressed: () => Navigator.pop(context),
        child: const Text('Cancel'),
      ),
      FilledButton(
        onPressed: () {
          final pair = readPair();
          if (pair == null) {
            setState(
              () => error = grid
                  ? 'Check the easting and northing in zone 36N.'
                  : 'Enter a valid latitude and longitude.',
            );
            return;
          }
          Navigator.pop(context, GpsPoint(pair.$2, pair.$1, null, null));
        },
        child: const Text('Add point'),
      ),
    ],
  );
}
