import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'field_data.dart';
import 'welcome_video.dart';

const navy = Color(0xff0a3542);
const sea = Color(0xff00766f);
const _prefs = FlutterSecureStorage();

String roleName(FieldSession session) => switch (session.user['role']) {
  'central-admin' => 'Super Admin',
  'district' => 'District focal person',
  'community' => 'Community reporter',
  'era' => 'Regulatory review',
  'memd' => 'Ministry planning',
  'uedcl' => 'Distribution planning',
  'uetcl' => 'Transmission review',
  'off-grid' => 'Off-grid development',
  _ => 'Survey workspace',
};

class WorkspaceHeader extends StatelessWidget {
  const WorkspaceHeader(this.session, {super.key, this.drawer = false});
  final bool drawer;
  final FieldSession session;
  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.all(18),
    decoration: const BoxDecoration(
      gradient: LinearGradient(colors: [navy, sea], end: Alignment.bottomRight),
    ),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Image.asset('assets/earn-logo.png', width: 42, height: 42),
            const SizedBox(width: 10),
            const Expanded(
              child: Text(
                'EARN Electrification Portal',
                style: TextStyle(
                  color: Colors.white,
                  fontWeight: FontWeight.bold,
                  fontSize: 17,
                ),
              ),
            ),
            if (drawer)
              IconButton(
                tooltip: 'Close menu',
                icon: const Icon(Icons.close, color: Colors.white),
                onPressed: () => Navigator.pop(context),
              ),
          ],
        ),
        const SizedBox(height: 16),
        Text(
          session.user['name']?.toString() ?? roleName(session),
          style: const TextStyle(
            color: Colors.white,
            fontSize: 18,
            fontWeight: FontWeight.w700,
          ),
        ),
        Text(
          [
            roleName(session),
            if (session.district.isNotEmpty) session.district,
          ].join(' · '),
          style: const TextStyle(color: Colors.white),
        ),
      ],
    ),
  );
}

Future<bool> gridDefault(String owner) async {
  try {
    return await _prefs.read(key: 'grid.v1.$owner') == 'true';
  } catch (_) {
    return false;
  }
}

class PersonalSettings extends StatefulWidget {
  const PersonalSettings(this.session, {super.key, this.onGrid});
  final FieldSession session;
  final ValueChanged<bool>? onGrid;
  @override
  State<PersonalSettings> createState() => _PersonalSettingsState();
}

class _PersonalSettingsState extends State<PersonalSettings> {
  bool? grid;
  @override
  void initState() {
    super.initState();
    gridDefault(widget.session.owner).then((v) {
      if (mounted) setState(() => grid = v);
    });
  }

  Future<void> change(bool value) async {
    final old = grid;
    setState(() => grid = null);
    try {
      await _prefs.write(
        key: 'grid.v1.${widget.session.owner}',
        value: value.toString(),
      );
      if (mounted) {
        setState(() => grid = value);
        widget.onGrid?.call(value);
      }
    } catch (_) {
      if (!mounted) return;
      setState(() => grid = old);
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Unable to save coordinate preference.')),
      );
    }
  }

  @override
  Widget build(BuildContext context) => Column(
    children: [
      SwitchListTile(
        title: const Text('Easting and northing'),
        subtitle: const Text('Arc 1960 · UTM 36N'),
        value: grid ?? false,
        onChanged: grid == null ? null : change,
      ),
      WelcomeSetting(owner: widget.session.owner),
    ],
  );
}

Future<void> openSettings(
  BuildContext context,
  FieldSession session, {
  ValueChanged<bool>? onGrid,
}) => Navigator.push(
  context,
  MaterialPageRoute<void>(
    builder: (_) => Scaffold(
      appBar: AppBar(
        title: const Text('Settings'),
        backgroundColor: navy,
        foregroundColor: Colors.white,
      ),
      body: SafeArea(
        child: ListView(
          children: [
            WorkspaceHeader(session),
            PersonalSettings(session, onGrid: onGrid),
          ],
        ),
      ),
    ),
  ),
);
