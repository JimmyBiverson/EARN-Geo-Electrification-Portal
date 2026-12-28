import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:video_player/video_player.dart';

const _storage = FlutterSecureStorage();
String _key(String owner) => 'welcome.v1.$owner';

Future<bool> welcomeEnabled(String owner) async {
  try {
    return await _storage.read(key: _key(owner)) != 'false';
  } catch (_) {
    return true;
  }
}

class WelcomeSetting extends StatefulWidget {
  const WelcomeSetting({super.key, required this.owner});
  final String owner;
  @override
  State<WelcomeSetting> createState() => _WelcomeSettingState();
}

class _WelcomeSettingState extends State<WelcomeSetting> {
  bool? enabled;
  @override
  void initState() {
    super.initState();
    welcomeEnabled(widget.owner).then((value) {
      if (mounted) setState(() => enabled = value);
    });
  }

  Future<void> change(bool value) async {
    final old = enabled;
    setState(() => enabled = null);
    try {
      await _storage.write(key: _key(widget.owner), value: value.toString());
      if (mounted) setState(() => enabled = value);
    } catch (_) {
      if (!mounted) return;
      setState(() => enabled = old);
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Could not save video preference.')),
      );
    }
  }

  @override
  Widget build(BuildContext context) => SwitchListTile(
    title: const Text('Play welcome video after login'),
    value: enabled ?? true,
    onChanged: enabled == null ? null : change,
  );
}

class WelcomeVideo extends StatefulWidget {
  const WelcomeVideo({super.key, required this.onDone});
  final VoidCallback onDone;
  @override
  State<WelcomeVideo> createState() => _WelcomeVideoState();
}

class _WelcomeVideoState extends State<WelcomeVideo>
    with WidgetsBindingObserver {
  final player = VideoPlayerController.asset('assets/welcome.mp4');
  Timer? watchdog;
  bool done = false;
  bool active = true;
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    unawaited(start());
  }

  Future<void> start() async {
    try {
      await player.initialize().timeout(const Duration(seconds: 5));
      if (!mounted || done) return;
      player.addListener(check);
      setState(() {});
      if (active) await resume();
    } catch (_) {
      finish();
    }
  }

  Future<void> resume() async {
    watchdog?.cancel();
    watchdog = Timer(const Duration(seconds: 12), finish);
    try {
      await player.play();
    } catch (_) {
      finish();
    }
  }

  void check() {
    if (player.value.hasError || player.value.isCompleted) finish();
  }

  void finish() {
    if (done || !mounted) return;
    done = true;
    watchdog?.cancel();
    if (player.value.isPlaying) {
      unawaited(player.pause().catchError((Object _) {}));
    }
    widget.onDone();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    active = state == AppLifecycleState.resumed;
    if (done || !player.value.isInitialized) return;
    if (active) {
      unawaited(resume());
    } else {
      watchdog?.cancel();
      unawaited(player.pause().catchError((Object _) => finish()));
    }
  }

  @override
  void dispose() {
    done = true;
    watchdog?.cancel();
    WidgetsBinding.instance.removeObserver(this);
    player.removeListener(check);
    unawaited(player.dispose().catchError((Object _) {}));
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    backgroundColor: const Color(0xff002c50),
    body: Stack(
      fit: StackFit.expand,
      children: [
        AnimatedSwitcher(
          duration: const Duration(milliseconds: 250),
          child: player.value.isInitialized
              ? SizedBox.expand(
                  child: FittedBox(
                    fit: BoxFit.cover,
                    child: SizedBox.fromSize(
                      size: player.value.size,
                      child: VideoPlayer(player),
                    ),
                  ),
                )
              : Center(child: Image.asset('assets/earn-logo.png', width: 108)),
        ),
        SafeArea(
          child: Align(
            alignment: Alignment.topRight,
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: FilledButton.tonal(
                onPressed: finish,
                child: const Text('Skip'),
              ),
            ),
          ),
        ),
      ],
    ),
  );
}
