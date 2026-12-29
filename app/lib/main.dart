import 'package:url_launcher/url_launcher.dart';
import 'workspace.dart';
import 'central_dashboard.dart';
import 'welcome_video.dart';
import 'dart:async';
import 'gps_check.dart';

import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:uuid/uuid.dart';
import 'package:workmanager/workmanager.dart';

import 'capture_screen.dart';
import 'field_data.dart';
import 'field_sync.dart';
import 'field_map.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(const SurveyApp());
}

class SurveyApp extends StatelessWidget {
  const SurveyApp({super.key});

  @override
  Widget build(BuildContext context) => MaterialApp(
    title: 'EARN Electrification Portal',
    debugShowCheckedModeBanner: false,
    theme: ThemeData(
      colorScheme: ColorScheme.fromSeed(seedColor: fieldTeal),
      scaffoldBackgroundColor: const Color(0xfff4f9fa),
      inputDecorationTheme: const InputDecorationTheme(
        filled: true,
        fillColor: Colors.white,
        border: OutlineInputBorder(),
        isDense: true,
      ),
    ),
    home: !kIsWeb && defaultTargetPlatform == TargetPlatform.android
        ? const FieldHome()
        : const Scaffold(
            body: Center(
              child: Text('Install the Android app to capture field reports.'),
            ),
          ),
  );
}

class FieldHome extends StatefulWidget {
  const FieldHome({super.key});

  @override
  State<FieldHome> createState() => _FieldHomeState();
}

class _FieldHomeState extends State<FieldHome> with WidgetsBindingObserver {
  FieldStore? _store;
  FieldSession? _session;
  List<Json> _locations = [];
  List<Json> _reports = [];
  int _pendingFixes = 0;
  Json _initialDraft = {};
  SyncState? _syncState;
  bool _syncing = false;
  bool _foreground = true;
  bool _storageError = false;
  String? _configurationError;
  bool _backgroundReady = false;
  StreamSubscription<List<ConnectivityResult>>? _connection;
  Timer? _timer;
  Timer? _connectionDebounce;
  Timer? _fixSync;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    unawaited(_start());
  }

  Future<void> _start() async {
    final String server;
    try {
      server = FieldApi.configuredServer();
    } on FormatException catch (error) {
      if (mounted) setState(() => _configurationError = error.message);
      return;
    }
    try {
      final store = await FieldStore.open();
      var session = await FieldSession.read();
      if (session != null && (session.server != server || session.expired)) {
        // Leave the old account's unsynced rows scoped to its original server.
        session = null;
      }
      if (!mounted) {
        await store.database.close();
        return;
      }
      if (session != null) await _attachSession(store, session);
      if (!mounted) return;
      setState(() {
        _store = store;
        _storageError = false;
      });
      _connection = Connectivity().onConnectivityChanged.listen((_) {
        _connectionDebounce?.cancel();
        _connectionDebounce = Timer(
          const Duration(milliseconds: 700),
          () => unawaited(_sync()),
        );
      });
      _timer = Timer.periodic(const Duration(seconds: 25), (_) {
        if (_foreground) unawaited(_sync());
      });
      unawaited(_prepareBackgroundSync());
      unawaited(_sync());
    } catch (error) {
      if (mounted) setState(() => _storageError = true);
    }
  }

  bool _welcome = false;
  Future<void> _attachSession(
    FieldStore store,
    FieldSession session, {
    bool login = false,
  }) async {
    final show = login && await welcomeEnabled(session.owner);
    final locations = await store.locations(session.owner);
    final reports = await store.reports(session.owner);
    final draft = await store.draft(session.owner);
    final pendingFixes = await store.pendingFixCount(session.owner);
    if (!mounted) return;
    setState(() {
      _session = session;
      _welcome = show;
      _locations = locations;
      _reports = reports;
      _pendingFixes = pendingFixes;
      _initialDraft = draft;
      _syncState = null;
    });
  }

  Future<void> _prepareBackgroundSync() async {
    try {
      await Workmanager().initialize(fieldSyncDispatcher);
      await Workmanager().registerPeriodicTask(
        'periodic-field-sync',
        syncTask,
        frequency: const Duration(minutes: 15),
        constraints: Constraints(networkType: NetworkType.connected),
        existingWorkPolicy: ExistingPeriodicWorkPolicy.keep,
      );
      _backgroundReady = true;
      if (_pendingFixes > 0 ||
          _reports.any(
            (report) =>
                report['status'] == 'pending' && report['error'] == null,
          )) {
        await _scheduleSync();
      }
    } catch (_) {
      _backgroundReady = false;
    }
  }

  Future<void> _scheduleSync() async {
    if (!_backgroundReady) return;
    try {
      await Workmanager().registerOneOffTask(
        'pending-field-sync',
        syncTask,
        constraints: Constraints(networkType: NetworkType.connected),
        existingWorkPolicy: ExistingWorkPolicy.keep,
        backoffPolicy: BackoffPolicy.exponential,
        backoffPolicyDelay: const Duration(seconds: 30),
      );
    } catch (_) {
      // The foreground sync triggers still apply if Android declines the job.
    }
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    _foreground = state == AppLifecycleState.resumed;
    if (_foreground) unawaited(_sync());
  }

  Future<void> _sync({bool manual = false}) async {
    final session = _session;
    final store = _store;
    if (session == null ||
        store == null ||
        _syncing ||
        (!manual && _syncState == SyncState.signInRequired)) {
      return;
    }
    if (!session.capture) return;
    setState(() => _syncing = true);
    final api = FieldApi(session.server);
    try {
      final result = await FieldSync(store, api).run(session);
      final pendingFixes = await store.pendingFixCount(session.owner);
      final reports = await store.reports(session.owner);
      final locations = await store.locations(session.owner);
      if (mounted && identical(_session, session)) {
        setState(() {
          _pendingFixes = pendingFixes;
          _syncState = result;
          _reports = reports;
          _locations = locations;
        });
      }
    } catch (_) {
      if (mounted && identical(_session, session)) {
        setState(() => _syncState = SyncState.retry);
      }
    } finally {
      api.client.close();
      if (mounted) {
        setState(() => _syncing = false);
        if (_session != null && !identical(_session, session)) {
          unawaited(_sync());
        }
      }
    }
  }

  Future<void> _signIn(String email, String password) async {
    final server = FieldApi.configuredServer();
    final api = FieldApi(server);
    try {
      final data = await api.signIn(email, password);
      final session = FieldSession(server, data['token'] as String, {
        ...data['user'] as Json,
        'expires_at': data['expires_at'],
      });
      final store = _store!;
      await store.saveLocations(
        session.owner,
        (data['locations'] as List).cast<Json>(),
        version: data['catalogue_version'] as String?,
      );
      await session.write();
      await _attachSession(store, session, login: true);
      unawaited(_sync());
    } finally {
      api.client.close();
    }
  }

  Future<void> _reconnect() async {
    await showDialog<void>(
      context: context,
      builder: (context) => Dialog(
        child: SingleChildScrollView(
          child: SignInForm(
            onSignIn: (email, password) async {
              await _signIn(email, password);
              if (context.mounted) Navigator.pop(context);
            },
          ),
        ),
      ),
    );
  }

  Future<void> _signOut() async {
    final session = _session;
    if (session == null) return;
    await FieldSession.clear();
    if (!mounted) return;
    setState(() => _session = null);
    final api = FieldApi(session.server);
    try {
      await api.request('DELETE', 'session', token: session.token);
    } catch (_) {
      // Local sign-out works even when the device is offline.
    } finally {
      api.client.close();
    }
  }

  Future<void> _queue(FieldSession session, Json payload) async {
    final id = const Uuid().v4();
    await _store!.enqueue(session.owner, id, payload);
    if (mounted && identical(_session, session)) {
      setState(
        () => _reports = [
          {'id': id, 'title': payload['title'], 'status': 'pending'},
          ..._reports.where((report) => report['id'] != id),
        ],
      );
    }
    unawaited(_scheduleSync());
    unawaited(_sync());
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _timer?.cancel();
    _fixSync?.cancel();
    _connectionDebounce?.cancel();
    unawaited(_connection?.cancel());
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final store = _store;
    final session = _session;
    if (_configurationError case final message?) {
      return Scaffold(
        body: Center(
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Text(message, textAlign: TextAlign.center),
          ),
        ),
      );
    }
    if (_storageError) {
      return Scaffold(
        body: Center(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Text('Could not open local survey storage.'),
              TextButton(onPressed: _start, child: const Text('Try again')),
            ],
          ),
        ),
      );
    }
    if (store == null) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }
    if (session == null) {
      return Scaffold(
        body: SafeArea(
          child: Center(
            child: SingleChildScrollView(child: SignInForm(onSignIn: _signIn)),
          ),
        ),
      );
    }
    if (_welcome) {
      return WelcomeVideo(onDone: () => setState(() => _welcome = false));
    }
    if (!session.capture) {
      return reviewDashboard(session, _signOut);
    }
    return CaptureScreen(
      key: ValueKey(session.owner),
      session: session,
      pendingFixes: _pendingFixes,
      saveFix: (fix) async {
        await store.saveFix(session.owner, fix);
        if (mounted && identical(_session, session)) {
          setState(() => _pendingFixes++);
        }
        if (!mounted || _session != session || (_fixSync?.isActive ?? false)) {
          return;
        }
        _fixSync = Timer(const Duration(seconds: 2), () {
          if (mounted && _foreground && _session == session) {
            unawaited(_sync());
          }
        });
      },
      initialDraft: _initialDraft,
      locations: _locations,
      reports: _reports,
      syncing: _syncing,
      syncState: _syncState,
      saveDraft: (payload) => store.saveDraft(session.owner, payload),
      enqueue: (payload) => _queue(session, payload),
      restoreRejected: (id) async {
        final draft = await store.restoreRejected(session.owner, id);
        final reports = await store.reports(session.owner);
        if (mounted && identical(_session, session)) {
          setState(() => _reports = reports);
        }
        return draft;
      },
      syncNow: () => _syncState == SyncState.signInRequired
          ? _reconnect()
          : _sync(manual: true),
      signOut: _signOut,
    );
  }
}

class SignInForm extends StatefulWidget {
  const SignInForm({required this.onSignIn, super.key});

  final Future<void> Function(String email, String password) onSignIn;

  @override
  State<SignInForm> createState() => _SignInFormState();
}

class _SignInFormState extends State<SignInForm> {
  final _form = GlobalKey<FormState>();
  final _email = TextEditingController();
  final _password = TextEditingController();
  bool _busy = false;
  String? _error;

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await widget.onSignIn(_email.text.trim(), _password.text);
    } on FieldApiException catch (error) {
      if (mounted) setState(() => _error = error.message);
    } on FormatException catch (error) {
      if (mounted) setState(() => _error = error.message);
    } catch (_) {
      if (mounted) {
        setState(
          () => _error =
              'Could not reach the survey system. Connect to the internet and try again.',
        );
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => ConstrainedBox(
    constraints: const BoxConstraints(maxWidth: 420),
    child: Padding(
      padding: const EdgeInsets.all(24),
      child: Form(
        key: _form,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(Icons.location_on, color: fieldTeal, size: 48),
            const SizedBox(height: 16),
            Center(child: Image.asset('assets/earn-logo.png', height: 96)),
            const SizedBox(height: 14),
            Text(
              'EARN Electrification Portal',
              style: Theme.of(context).textTheme.headlineSmall,
            ),
            const SizedBox(height: 8),
            const Text(
              'Sign in online to download your district locations for offline capture.',
            ),
            const SizedBox(height: 20),
            TextFormField(
              controller: _email,
              keyboardType: TextInputType.emailAddress,
              decoration: const InputDecoration(labelText: 'Email address'),
              validator: (value) => (value ?? '').trim().isEmpty
                  ? 'Enter your email address.'
                  : null,
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _password,
              obscureText: true,
              decoration: const InputDecoration(labelText: 'Password'),
              validator: (value) =>
                  (value ?? '').isEmpty ? 'Enter your password.' : null,
            ),
            if (_error != null)
              Padding(
                padding: const EdgeInsets.only(top: 12),
                child: Text(
                  _error!,
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
              ),
            const SizedBox(height: 16),
            FilledButton(
              onPressed: _busy ? null : _submit,
              child: Text(_busy ? 'Signing in…' : 'Sign in'),
            ),
            TextButton.icon(
              onPressed: _busy
                  ? null
                  : () => Navigator.of(
                      context,
                    ).push(MaterialPageRoute(builder: (_) => const GpsCheck())),
              icon: const Icon(Icons.gps_fixed),
              label: const Text('Offline GPS check'),
            ),
          ],
        ),
      ),
    ),
  );
}

Widget reviewDashboard(FieldSession session, Future<void> Function() logout) {
  if (session.user['role'] == 'central-admin') {
    return CentralDashboard(session: session, logout: logout);
  }
  return AgencyDashboard(session: session, logout: logout);
}

class AgencyDashboard extends StatefulWidget {
  const AgencyDashboard({
    super.key,
    required this.session,
    required this.logout,
  });
  final FieldSession session;
  final Future<void> Function() logout;
  @override
  State<AgencyDashboard> createState() => _AgencyDashboardState();
}

class _AgencyDashboardState extends State<AgencyDashboard> {
  int current = 0;
  @override
  Widget build(BuildContext context) {
    final session = widget.session;
    // Laravel serializes an empty grouped collection as [].
    final summary = session.user['summary'];
    final counts = summary is Map ? summary : const <String, int>{};
    final (queue, network) = switch (session.user['role']) {
      'uedcl' => ('Distribution planning', 'Distribution layers'),
      'uetcl' => ('Transmission review', 'Transmission network'),
      'memd' => ('Intake and planning', 'Planning map'),
      'era' => ('Regulatory review', 'Network reference'),
      'off-grid' => ('Site screening', 'Candidate site map'),
      _ => ('Report summary', 'Survey map'),
    };
    final tabs = [
      ('Dashboard', Icons.dashboard_outlined),
      (network, Icons.map_outlined),
      (queue, Icons.fact_check_outlined),
      ('Settings', Icons.settings_outlined),
    ];
    void select(int index) {
      if (index == 1) {
        Navigator.push(
          context,
          MaterialPageRoute<void>(
            builder: (_) => FieldMap(session: session, points: const []),
          ),
        );
      } else {
        setState(() => current = index);
      }
    }

    return Scaffold(
      appBar: AppBar(
        title: Text(
          tabs[current].$1,
          maxLines: 2,
          style: const TextStyle(fontSize: 18),
        ),
        foregroundColor: Colors.white,
        backgroundColor: navy,
      ),
      drawer: Drawer(
        child: SafeArea(
          child: ListView(
            padding: EdgeInsets.zero,
            children: [
              WorkspaceHeader(session, drawer: true),
              for (final (index, tab) in tabs.indexed)
                ListTile(
                  leading: Icon(tab.$2),
                  title: Text(tab.$1),
                  selected: current == index,
                  selectedTileColor: const Color(0xffd7f6f0),
                  onTap: () {
                    Navigator.pop(context);
                    select(index);
                  },
                ),
              const Divider(),
              ListTile(
                leading: const Icon(Icons.logout),
                title: const Text('Sign out'),
                onTap: () {
                  Navigator.pop(context);
                  widget.logout();
                },
              ),
            ],
          ),
        ),
      ),
      bottomNavigationBar: NavigationBar(
        selectedIndex: current,
        onDestinationSelected: select,
        height: 68,
        indicatorColor: const Color(0xffc6ede4),
        destinations: [
          for (final (i, tab) in tabs.indexed)
            NavigationDestination(
              icon: Icon(tab.$2),
              label: ['Home', 'Map', 'Reports', 'Settings'][i],
            ),
        ],
      ),
      body: SafeArea(
        child: ListView(
          key: ValueKey(current),
          padding: const EdgeInsets.all(14),
          children: [
            WorkspaceHeader(session),
            if (current == 3)
              PersonalSettings(session)
            else ...[
              if (current == 0) ...[
                const SizedBox(height: 14),
                FilledButton.icon(
                  onPressed: () => select(1),
                  icon: const Icon(Icons.layers_outlined),
                  label: Text(network),
                ),
                const SizedBox(height: 14),
              ],
              ListTile(
                contentPadding: EdgeInsets.zero,
                title: Text(
                  queue,
                  style: const TextStyle(fontWeight: FontWeight.bold),
                ),
                subtitle: const Text('Visible reports at sign-in'),
              ),
              if (counts.isEmpty)
                const Card(child: ListTile(title: Text('No visible reports'))),
              for (final entry in counts.entries)
                Card(
                  child: ListTile(
                    leading: const Icon(Icons.article_outlined, color: sea),
                    title: Text(entry.key.toString().replaceAll('_', ' ')),
                    trailing: Text(
                      entry.value.toString(),
                      style: const TextStyle(
                        fontSize: 20,
                        fontWeight: FontWeight.bold,
                      ),
                    ),
                  ),
                ),
              if (current == 2)
                OutlinedButton.icon(
                  icon: const Icon(Icons.open_in_browser),
                  label: const Text('Open report workspace'),
                  onPressed: () async {
                    final url = Uri.parse(
                      session.server,
                    ).resolve('/workspace?section=reports');
                    try {
                      if (await launchUrl(
                        url,
                        mode: LaunchMode.externalApplication,
                      )) {
                        return;
                      }
                    } catch (_) {
                      // The device may have no browser installed.
                    }
                    if (!context.mounted) return;
                    ScaffoldMessenger.of(context).showSnackBar(
                      SnackBar(content: SelectableText(url.toString())),
                    );
                  },
                ),
            ],
          ],
        ),
      ),
    );
  }
}
