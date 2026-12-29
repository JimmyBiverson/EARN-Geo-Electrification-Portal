// Local layout checks with seeded accounts only. The Android entry point
// continues to own SQLite, device GPS, background work and durable drafts.
import 'package:flutter/material.dart';
import 'package:geodatasystem/main.dart' as portal;
import 'package:geodatasystem/capture_screen.dart';
import 'package:geodatasystem/field_data.dart';
import 'package:geodatasystem/field_sync.dart';

void main() {
  if (const bool.fromEnvironment('dart.vm.product') ||
      !['localhost', '127.0.0.1'].contains(Uri.base.host)) {
    throw StateError('Use a loopback QA server.');
  }
  runApp(const MaterialApp(home: ChromeWorkspace()));
}

class ChromeWorkspace extends StatefulWidget {
  const ChromeWorkspace({super.key});
  @override
  State<ChromeWorkspace> createState() => _ChromeWorkspaceState();
}

class _ChromeWorkspaceState extends State<ChromeWorkspace> {
  FieldSession? current;
  List<Json> locations = [];
  Future<void> login(String email, String password) async {
    final api = FieldApi(Uri.base.origin);
    try {
      final data = await api.signIn(email, password);
      if (!mounted) return;
      setState(() {
        current = FieldSession(
          api.server,
          data['token'] as String,
          data['user'] as Json,
        );
        locations = (data['locations'] as List).cast<Json>();
      });
    } finally {
      api.client.close();
    }
  }

  Future<void> logout() async {
    final session = current!;
    final api = FieldApi(session.server);
    try {
      await api.request('DELETE', 'session', token: session.token);
      if (mounted) setState(() => current = null);
    } finally {
      api.client.close();
    }
  }

  Future<void> unavailable(Json _) async {
    throw UnsupportedError('Chrome review cannot store field data');
  }

  @override
  Widget build(BuildContext context) {
    final session = current;
    if (session == null) {
      return Scaffold(
        body: SafeArea(
          child: Center(
            child: SingleChildScrollView(
              child: portal.SignInForm(onSignIn: login),
            ),
          ),
        ),
      );
    }
    if (!session.capture) return portal.reviewDashboard(session, logout);
    return CaptureScreen(
      session: session,
      initialDraft: const {},
      locations: locations,
      reports: const [],
      syncing: false,
      syncState: SyncState.ready,
      saveDraft: unavailable,
      enqueue: unavailable,
      restoreRejected: (_) async => null,
      syncNow: () async {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Use Android for offline sync.')),
        );
      },
      signOut: logout,
    );
  }
}
