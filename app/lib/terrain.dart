import 'dart:typed_data' show Endian;
import 'dart:math' as math;
import 'dart:ui' as ui;
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

class Relief {
  Relief(this.bytes);
  final ByteData bytes;
  static Future<Relief> load() async {
    final data = await rootBundle.load('assets/elevation.bin');
    if (data.lengthInBytes != 2048 * 1536 * 2) {
      throw const FormatException('Terrain size');
    }
    return Relief(data);
  }

  int _h(int i) => bytes.getInt16(i * 2, Endian.little);
  double? height(Offset p) {
    final x = (p.dx / 360 + .5) * 131072 - 299 * 256 - .5;
    final a = -p.dy * math.pi / 180;
    if (a.abs() >= math.pi / 2) return null;
    final y =
        (.5 - math.log(math.tan(math.pi / 4 + a / 2)) / (2 * math.pi)) *
            131072 -
        249 * 256 -
        .5;
    if (x < 0 || y < 0 || x >= 2047 || y >= 1535) return null;
    final i = x.floor() + y.floor() * 2048;
    final u = x % 1, v = y % 1;
    return (_h(i) * (1 - u) + _h(i + 1) * u) * (1 - v) +
        (_h(i + 2048) * (1 - u) + _h(i + 2049) * u) * v;
  }
}

// Orthographic camera looking north. All vector overlays use the same
// elevation reference and vertical exaggeration as the terrain triangles.
class TerrainView {
  TerrainView(this.relief, this.center, this.scale, this.mid)
    : datum = relief.height(center) ?? 0;
  final Relief relief;
  final Offset center, mid;
  final double scale, datum;
  static const tilt = .66;
  static Offset world(Offset p, double h) =>
      Offset(p.dx, p.dy * tilt - h * 5 * .7513 / 111195);
  double get gain => (4000 / scale).clamp(1.0, 5.0);
  Offset project(Offset p, double h) =>
      mid +
      Offset(
        (p.dx - center.dx) * scale,
        ((p.dy - center.dy) * tilt - (h - datum) * gain * .7513 / 111195) *
            scale,
      );
  Offset screen(Offset p) => project(p, relief.height(p) ?? datum);
  void draw(Canvas canvas, Size size) {
    final n = scale > 6000 ? 32 : 64;
    final dx = size.width / scale / n,
        dy = size.height / scale / tilt * 1.6 / n;
    final positions = <Offset>[], colors = <Color>[], indices = <int>[];
    final heights = <double?>[];
    for (int j = 0; j <= n; j++) {
      for (int i = 0; i <= n; i++) {
        final p = center + Offset((i - n / 2) * dx, (j - n / 2) * dy);
        final h = relief.height(p);
        final k = positions.length;
        positions.add(project(p, h ?? datum));
        heights.add(h);
        final west = i > 0 ? heights[k - 1] : null;
        final north = j > 0 ? heights[k - n - 1] : null;
        final slope = h == null
            ? 0
            : ((h - (west ?? h)) / (dx * 111195) +
                  (h - (north ?? h)) / (dy * 111195));
        final light = (1 + slope * 1.7).clamp(.45, 1.48);
        final t = (((h ?? 0) - 620) / 1600).clamp(0.0, 1.0);
        colors.add(
          Color.fromARGB(
            255,
            ((34 + 136 * t) * light).round(),
            ((92 + 61 * t) * light).round(),
            ((82 + 20 * t) * light).round(),
          ),
        );
        if (i > 0 &&
            j > 0 &&
            h != null &&
            north != null &&
            west != null &&
            heights[k - n - 2] != null) {
          indices
            ..add(k - n - 2)
            ..add(k - n - 1)
            ..add(k - 1)
            ..add(k - 1)
            ..add(k - n - 1)
            ..add(k);
        }
      }
    }
    if (indices.isEmpty) return;
    final mesh = ui.Vertices(
      ui.VertexMode.triangles,
      positions,
      colors: colors,
      indices: indices,
    );
    canvas.drawVertices(mesh, BlendMode.srcOver, Paint()..color = Colors.white);
    mesh.dispose();
  }
}
