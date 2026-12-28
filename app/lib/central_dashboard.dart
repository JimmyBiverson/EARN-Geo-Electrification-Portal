import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import 'field_data.dart';
import 'field_sync.dart';
import 'welcome_video.dart';
import 'field_map.dart';

class CentralDashboard extends StatefulWidget {
  const CentralDashboard({
    super.key,
    required this.session,
    required this.logout,
  });
  final FieldSession session;
  final Future<void> Function() logout;
  @override
  State<CentralDashboard> createState() => _CentralDashboardState();
}

class _CentralDashboardState extends State<CentralDashboard> {
  static const menu = <String, (String, IconData)>{
    'home': ('Dashboard', Icons.dashboard_outlined),
    'intake': ('Intake & Validation', Icons.fact_check_outlined),
    'database': ('Geodatabase', Icons.layers_outlined),
    'analysis': ('Map & Analysis', Icons.map_outlined),
    'handoff': ('Agency Handoff', Icons.account_tree_outlined),
    'reports': ('Reports', Icons.bar_chart),
    'users': ('Users & Access', Icons.group_outlined),
    'settings': ('Settings', Icons.settings_outlined),
  };
  late final api = FieldApi(widget.session.server);
  String section = 'home', query = '', filter = '';
  final search = TextEditingController();
  int page = 1;
  bool busy = false;
  String? error;
  Json data = {};
  final chosen = <String>{};

  @override
  void initState() {
    super.initState();
    load();
  }

  @override
  void dispose() {
    api.client.close();
    search.dispose();
    super.dispose();
  }

  Future<void> load() async {
    if (busy) return;
    setState(() {
      busy = true;
      error = null;
      chosen.clear();
    });
    try {
      final uri = Uri(
        path: 'central',
        queryParameters: {
          'section': section == 'home' ? 'intake' : section,
          'page': '$page',
          if (query.isNotEmpty) 'q': query,
          if (filter.isNotEmpty) 'status': filter,
        },
      );
      final body = await api.request(
        'GET',
        uri.toString(),
        token: widget.session.token,
      );
      if (mounted) setState(() => data = body);
    } catch (e) {
      if (mounted) {
        setState(
          () => error = e is FieldApiException
              ? e.message
              : 'Server unavailable. Reconnect to view protected records.',
        );
      }
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  Future<void> navigate(String target) async {
    if (target == 'analysis') {
      await Navigator.push(
        context,
        MaterialPageRoute<void>(
          builder: (_) => FieldMap(session: widget.session, points: const []),
        ),
      );
      return;
    }
    if (busy) return;
    setState(() {
      section = target;
      query = '';
      filter = '';
      search.clear();
      page = 1;
      data = {};
    });
    await load();
  }

  Future<void> portal(String path) async {
    final url = Uri.parse(widget.session.server).resolve(path);
    try {
      if (await launchUrl(url, mode: LaunchMode.externalApplication)) return;
    } catch (_) {}
    if (mounted) {
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: SelectableText(url.toString())));
    }
  }

  Future<void> post(String path, Json body) async {
    if (busy) return;
    setState(() => busy = true);
    try {
      await api.request(
        path == 'central/assign' ? 'POST' : 'PATCH',
        path,
        token: widget.session.token,
        body: body,
      );
      if (!mounted) return;
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(const SnackBar(content: Text('Change recorded.')));
      busy = false;
      await load();
    } catch (e) {
      if (!mounted) return;
      setState(() => busy = false);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            e is FieldApiException
                ? e.message
                : 'Confirmation lost. Refresh before retrying.',
          ),
        ),
      );
    }
  }

  Future<void> assign() async {
    if (chosen.isEmpty) return;
    final agency = await showDialog<String>(
      context: context,
      builder: (d) => SimpleDialog(
        title: Text('Assign ${chosen.length} to'),
        children: [
          for (final entry in (data['agencies'] as Map).entries)
            SimpleDialogOption(
              onPressed: () => Navigator.pop(d, entry.key),
              child: Text(entry.value.toString()),
            ),
        ],
      ),
    );
    if (agency != null && mounted) {
      await post('central/assign', {'ids': chosen.toList(), 'agency': agency});
    }
  }

  Future<void> review(Json item) async {
    final points = (item['points'] as List).cast<Json>();
    final feedback = TextEditingController(),
        developer = TextEditingController(),
        linked = TextEditingController();
    final actions = item['actions'] as Map? ?? {};
    final outcomes = item['outcomes'] as Map? ?? {};
    final statuses = data['statuses'] as Map;
    String? decision, agency = item['intake_agency'] as String?, component;
    final input = await showDialog<Json>(
      context: context,
      builder: (d) => StatefulBuilder(
        builder: (d, refresh) {
          final result = outcomes.containsKey(decision);
          final valid =
              decision != null &&
              (decision == 'validated' || feedback.text.trim().isNotEmpty) &&
              (!result || component != null) &&
              (decision != 'duplicate' || linked.text.trim().isNotEmpty) &&
              (decision != 'referred' || developer.text.trim().isNotEmpty);
          return AlertDialog(
            title: Text(item['title'].toString()),
            scrollable: true,
            content: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [
                SelectableText(item['id'].toString()),
                Text(item['district'].toString()),
                Text(statuses[item['status']].toString()),
                if (item['notes'] != null) Text(item['notes'].toString()),
                for (final (index, point) in points.indexed)
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    title: Text(
                      'P${index + 1}  ${point["latitude"]}, ${point["longitude"]}',
                    ),
                    subtitle: Text(
                      point['accuracy'] == null
                          ? 'Accuracy unavailable'
                          : '±${point["accuracy"]} m',
                    ),
                  ),
                TextButton(
                  onPressed: () => Navigator.push(
                    d,
                    MaterialPageRoute<void>(
                      builder: (_) => FieldMap(
                        session: widget.session,
                        points: points.map(GpsPoint.fromJson).toList(),
                      ),
                    ),
                  ),
                  child: const Text('Inspect on map'),
                ),
                if (actions.isNotEmpty || outcomes.isNotEmpty) ...[
                  DropdownButtonFormField<String>(
                    isExpanded: true,
                    decoration: const InputDecoration(labelText: 'Decision'),
                    items: [
                      for (final e in {...actions, ...outcomes}.entries)
                        DropdownMenuItem(
                          value: e.key as String,
                          child: Text(e.value.toString()),
                        ),
                    ],
                    onChanged: (value) => refresh(() => decision = value),
                  ),
                  if (item['status'] == 'submitted' &&
                      item['intake_agency'] == null)
                    DropdownButtonFormField<String>(
                      decoration: const InputDecoration(
                        labelText: 'Intake agency',
                      ),
                      items: [
                        for (final e in (data['agencies'] as Map).entries)
                          DropdownMenuItem(
                            value: e.key as String,
                            child: Text(e.value.toString()),
                          ),
                      ],
                      onChanged: (v) => refresh(() => agency = v),
                    ),
                  if (result)
                    DropdownButtonFormField<String>(
                      decoration: const InputDecoration(
                        labelText: 'Project component',
                      ),
                      items: [
                        for (final id in const ['C1', 'C2', 'C3', 'C4'])
                          DropdownMenuItem(value: id, child: Text(id)),
                      ],
                      onChanged: (v) => refresh(() => component = v),
                    ),
                  if (decision == 'referred')
                    TextField(
                      controller: developer,
                      decoration: const InputDecoration(labelText: 'Developer'),
                      onChanged: (_) => refresh(() {}),
                    ),
                  if (decision == 'duplicate')
                    TextField(
                      controller: linked,
                      decoration: const InputDecoration(
                        labelText: 'Original report UUID',
                      ),
                      onChanged: (_) => refresh(() {}),
                    ),
                  TextField(
                    controller: feedback,
                    maxLines: 3,
                    maxLength: 2000,
                    decoration: const InputDecoration(labelText: 'Feedback'),
                    onChanged: (_) => refresh(() {}),
                  ),
                ],
                for (final e in (item['history'] as List? ?? []).reversed)
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    title: Text(statuses[e['status']].toString()),
                    subtitle: Text(
                      [e['at'], e['feedback']].whereType<String>().join(' · '),
                    ),
                  ),
              ],
            ),
            actions: [
              TextButton(
                onPressed: () => Navigator.pop(d),
                child: const Text('Close'),
              ),
              if (actions.isNotEmpty || outcomes.isNotEmpty)
                FilledButton(
                  onPressed: !valid
                      ? null
                      : () => Navigator.pop(d, <String, dynamic>{
                          'operation': result ? 'outcome' : 'review',
                          'decision': decision,
                          'feedback': feedback.text.trim(),
                          'intake_agency': ?agency,
                          if (result) 'earn_component': component,
                          if (decision == 'duplicate')
                            'linked_record_id': linked.text.trim(),
                          if (decision == 'referred')
                            'referred_developer': developer.text.trim(),
                        }),
                  child: const Text('Save decision'),
                ),
            ],
          );
        },
      ),
    );
    for (final c in [feedback, developer, linked]) {
      c.dispose();
    }
    if (input != null && mounted) {
      await post('central/reports/${item["id"]}', input);
    }
  }

  @override
  Widget build(BuildContext context) {
    final stats = data['stats'] as Map? ?? {};
    final items = (data['rows'] as List? ?? []).cast<Json>();
    final people = (data['members'] as List? ?? []).cast<Json>();
    final queued = section == 'home' || section == 'intake';
    final statsCards = [
      ('Incoming reports', 'incoming', 'reports', Icons.inbox_outlined),
      ('Intake queue', 'queue', 'intake', Icons.fact_check_outlined),
      ('Geodatabase', 'validated', 'database', Icons.layers_outlined),
      ('Pending syncs', 'pending', 'reports', Icons.sync),
      ('Recent coordinates', 'recent', 'analysis', Icons.gps_fixed),
      ('Agency handoff', 'ready', 'handoff', Icons.hub_outlined),
    ];
    final xy = stats['recent']?['position'];
    return Scaffold(
      backgroundColor: const Color(0xfff1f7fa),
      appBar: AppBar(
        title: Text(
          section == 'home' ? 'Central dashboard' : menu[section]!.$1,
        ),
        foregroundColor: Colors.white,
        backgroundColor: const Color(0xff0c3844),
        actions: [
          IconButton(
            onPressed: busy ? null : load,
            icon: const Icon(Icons.refresh),
            tooltip: 'Reload dashboard',
          ),
        ],
      ),
      drawer: Drawer(
        backgroundColor: const Color(0xff0b3541),
        child: SafeArea(
          child: ListView(
            children: [
              ListTile(
                leading: Image.asset('assets/earn-logo.png', width: 40),
                title: Text(
                  widget.session.user['name'].toString(),
                  style: const TextStyle(color: Colors.white),
                ),
                subtitle: const Text(
                  'Super Admin',
                  style: TextStyle(color: Colors.white70),
                ),
              ),
              for (final e in menu.entries)
                ListTile(
                  iconColor: Colors.white,
                  textColor: Colors.white,
                  selectedColor: Colors.white,
                  selectedTileColor: const Color(0xff00756e),
                  selected: section == e.key,
                  leading: Icon(e.value.$2),
                  title: Text(e.value.$1),
                  onTap: busy
                      ? null
                      : () {
                          Navigator.pop(context);
                          navigate(e.key);
                        },
                ),
              ListTile(
                leading: const Icon(Icons.logout, color: Colors.white),
                title: const Text(
                  'Sign out',
                  style: TextStyle(color: Colors.white),
                ),
                onTap: widget.logout,
              ),
            ],
          ),
        ),
      ),
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: load,
          child: ListView(
            padding: const EdgeInsets.all(14),
            children: [
              if (busy) const LinearProgressIndicator(),
              if (error != null)
                ListTile(
                  title: Text(error!),
                  trailing: TextButton(
                    onPressed: load,
                    child: const Text('Retry'),
                  ),
                ),
              if (section == 'home') ...[
                ElevatedButton.icon(
                  onPressed: () => navigate('analysis'),
                  icon: const Icon(Icons.map_outlined),
                  label: const Text('Northern Uganda · map and analysis'),
                ),
                const SizedBox(height: 10),
                LayoutBuilder(
                  builder: (context, box) => GridView.count(
                    crossAxisCount: box.maxWidth > 690 ? 3 : 2,
                    physics: const NeverScrollableScrollPhysics(),
                    shrinkWrap: true,
                    mainAxisExtent: 120,
                    children: [
                      for (final (name, key, tab, icon) in statsCards)
                        Card(
                          color: Colors.white,
                          child: InkWell(
                            onTap: busy ? null : () => navigate(tab),
                            child: Padding(
                              padding: const EdgeInsets.all(9),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Icon(
                                    icon,
                                    size: 21,
                                    color: const Color(0xff087769),
                                  ),
                                  Text(
                                    name,
                                    maxLines: 2,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(
                                      fontWeight: FontWeight.w600,
                                    ),
                                  ),
                                  Flexible(
                                    child: FittedBox(
                                      fit: BoxFit.scaleDown,
                                      child: Text(
                                        key == 'recent' && xy != null
                                            ? '${xy["latitude"]}, ${xy["longitude"]}'
                                            : stats[key]?.toString() ?? '—',
                                        style: const TextStyle(
                                          fontSize: 21,
                                          fontWeight: FontWeight.bold,
                                        ),
                                      ),
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          ),
                        ),
                    ],
                  ),
                ),
                if (stats['pending'] == null)
                  const Text('No device queue update in 24 h'),
              ],
              if (section != 'home' && section != 'settings')
                TextField(
                  controller: search,
                  decoration: InputDecoration(
                    labelText: section == 'users'
                        ? 'Find user by name'
                        : 'Report ID, title or district',
                    suffixIcon: IconButton(
                      icon: const Icon(Icons.search),
                      onPressed: busy
                          ? null
                          : () {
                              query = search.text.trim();
                              page = 1;
                              load();
                            },
                    ),
                  ),
                  onSubmitted: (q) {
                    if (!busy) {
                      query = q.trim();
                      page = 1;
                      load();
                    }
                  },
                ),
              if (section == 'home' || section == 'intake')
                ListTile(
                  title: const Text('Intake validation queue'),
                  subtitle: Text('${stats["queue"] ?? "—"} awaiting review'),
                  trailing: TextButton(
                    onPressed: chosen.isEmpty || busy ? null : assign,
                    child: Text('Assign (${chosen.length})'),
                  ),
                ),
              if (section == 'users' || section == 'settings') ...[
                ListTile(
                  leading: const Icon(Icons.manage_accounts_outlined),
                  title: const Text('Manage accounts and access'),
                  trailing: const Icon(Icons.open_in_browser),
                  onTap: () => portal('/admin/users'),
                ),
                ListTile(
                  leading: const Icon(Icons.settings),
                  title: const Text('Settings and email delivery'),
                  onTap: () => portal('/admin/settings'),
                ),
                const Text(
                  'Account changes require a signed-in browser session.',
                ),
                for (final person in people)
                  Card(
                    child: ListTile(
                      title: Text(person['name'].toString()),
                      subtitle: Text(
                        [
                          person['role'],
                          person['district'],
                        ].whereType<String>().join(' · '),
                      ),
                      onTap: () => portal('/admin/users/${person["id"]}'),
                    ),
                  ),
                for (final entry in (data['permissions'] as Map? ?? {}).entries)
                  ExpansionTile(
                    title: Text(entry.key.toString()),
                    children: [
                      for (final pair in (entry.value as Map).entries)
                        ListTile(
                          title: Text(pair.key.toString()),
                          trailing: Text(pair.value.toString()),
                        ),
                    ],
                  ),
                WelcomeSetting(owner: widget.session.owner),
              ] else ...[
                if (items.isEmpty && !busy && error == null)
                  const ListTile(title: Text('No matching reports')),
                for (final item in items)
                  Card(
                    child: ListTile(
                      leading: !queued
                          ? null
                          : Checkbox(
                              value: chosen.contains(item['id']),
                              onChanged: busy
                                  ? null
                                  : (pick) => setState(() {
                                      if (pick == true) {
                                        chosen.add(item['id'] as String);
                                      } else {
                                        chosen.remove(item['id']);
                                      }
                                    }),
                            ),
                      title: Text(item['title'].toString()),
                      subtitle: Text(
                        [
                          item['district'],
                          (data['agencies'] as Map?)?[item['intake_agency']] ??
                              'Unassigned',
                          (data['statuses'] as Map?)?[item['status']],
                        ].whereType<String>().join(' · '),
                      ),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: busy ? null : () => review(item),
                    ),
                  ),
                if (section == 'reports' || section == 'database')
                  TextButton(
                    onPressed: () => portal('/admin/$section'),
                    child: const Text('Open exports in browser'),
                  ),
              ],
              if (page > 1 || data['more'] == true)
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    TextButton(
                      onPressed: page <= 1 || busy
                          ? null
                          : () {
                              page--;
                              load();
                            },
                      child: const Text('Previous'),
                    ),
                    Text('Page $page'),
                    TextButton(
                      onPressed: busy || data['more'] != true
                          ? null
                          : () {
                              page++;
                              load();
                            },
                      child: const Text('Next'),
                    ),
                  ],
                ),
            ],
          ),
        ),
      ),
    );
  }
}
