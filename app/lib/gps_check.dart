import 'dart:async';
import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';

class FixWindow {
  final samples = <Position>[];
  int rejected = 0;
  bool add(Position p, DateTime now) {
    final age = now.difference(p.timestamp);
    if (p.isMocked ||
        age.isNegative ||
        age > const Duration(seconds: 15) ||
        !p.latitude.isFinite ||
        !p.longitude.isFinite ||
        p.latitude.abs() > 90 ||
        p.longitude.abs() > 180 ||
        !p.accuracy.isFinite ||
        p.accuracy <= 0 ||
        (samples.isNotEmpty && !p.timestamp.isAfter(samples.last.timestamp))) {
      rejected++;
      return false;
    }
    samples.add(p);
    return true;
  }

  double get median {
    final values = samples.map((p) => p.accuracy).toList()..sort();
    if (values.isEmpty) return 0;
    return (values[(values.length - 1) ~/ 2] + values[values.length ~/ 2]) / 2;
  }

  double get span {
    double max = 0;
    for (final p in samples) {
      for (final q in samples) {
        final d = Geolocator.distanceBetween(
          p.latitude,
          p.longitude,
          q.latitude,
          q.longitude,
        );
        if (d > max) max = d;
      }
    }
    return max;
  }
}

class GpsCheck extends StatefulWidget {
  const GpsCheck({super.key});
  @override
  State<GpsCheck> createState() => _GpsCheckState();
}

class _GpsCheckState extends State<GpsCheck> with WidgetsBindingObserver {
  StreamSubscription<Position>? stream;
  Timer? timeout;
  FixWindow window = FixWindow();
  String status = 'Ready';
  bool starting = false;
  int run = 0;
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state != AppLifecycleState.resumed && stream != null) {
      stop('Stopped when app left foreground');
    }
  }

  void stop(String message) {
    run++;
    timeout?.cancel();
    stream?.cancel();
    stream = null;
    starting = false;
    if (mounted) setState(() => status = message);
  }

  @override
  void dispose() {
    run++;
    WidgetsBinding.instance.removeObserver(this);
    timeout?.cancel();
    stream?.cancel();
    super.dispose();
  }

  Future<void> start() async {
    final id = ++run;
    setState(() {
      starting = true;
      window = FixWindow();
      status = 'Checking device location…';
    });
    try {
      var permission = await Geolocator.checkPermission();
      if (id != run) return;
      if (permission == LocationPermission.denied) {
        permission = await Geolocator.requestPermission();
      }
      if (id != run) return;
      if (![
        LocationPermission.whileInUse,
        LocationPermission.always,
      ].contains(permission)) {
        stop('Allow foreground location to run this test.');
        return;
      }
      final enabled = await Geolocator.isLocationServiceEnabled();
      if (id != run) return;
      if (!enabled ||
          WidgetsBinding.instance.lifecycleState != AppLifecycleState.resumed) {
        stop('Enable location and keep this screen open.');
        return;
      }
      final settings = AndroidSettings(
        accuracy: LocationAccuracy.best,
        distanceFilter: 0,
        intervalDuration: const Duration(seconds: 2),
      );
      stream = Geolocator.getPositionStream(locationSettings: settings).listen(
        (p) {
          if (id != run) return;
          setState(() => window.add(p, DateTime.now()));
          if (window.samples.length >= 10) stop('10 fresh samples received');
        },
        onError: (_) {
          if (id == run) stop('Location unavailable. Check permissions.');
        },
        onDone: () {
          if (id == run) stop('Location stream ended');
        },
      );
      timeout = Timer(const Duration(seconds: 90), () {
        if (id == run) stop('Timed out. Try again under open sky.');
      });
      setState(() {
        starting = false;
        status = 'Sampling · stay still';
      });
    } catch (_) {
      if (id == run) stop('Could not start location service.');
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Device GPS check')),
    body: SafeArea(
      child: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          const Text(
            'Stand still under open sky. This check requests 10 fresh device positions in up to 90 seconds. It works offline. Samples stay in memory on this screen and are never uploaded.',
          ),
          const SizedBox(height: 24),
          Text(status, style: Theme.of(context).textTheme.titleLarge),
          LinearProgressIndicator(value: window.samples.length / 10),
          Text(
            'Accepted ${window.samples.length}/10 · Rejected ${window.rejected}',
          ),
          if (window.samples.isNotEmpty) ...[
            ListTile(
              title: const Text('Median reported uncertainty'),
              subtitle: Text('±${window.median.toStringAsFixed(1)} m'),
            ),
            ListTile(
              title: const Text('Largest separation between fixes'),
              subtitle: Text('${window.span.toStringAsFixed(1)} m'),
            ),
          ],
          const Text(
            'Mock, duplicate and stale fixes are rejected. Repeat with data switched off. Use a surveyed control point to verify absolute accuracy.',
          ),
          FilledButton(
            onPressed: starting
                ? null
                : stream == null
                ? start
                : () => stop('Stopped'),
            child: Text(stream == null ? 'Start check' : 'Stop'),
          ),
        ],
      ),
    ),
  );
}
