import 'dart:convert';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:sqflite/sqflite.dart';

typedef Json = Map<String, dynamic>;

class FieldSession {
  const FieldSession(this.server, this.token, this.user);

  final String server;
  final String token;
  final Json user;
  String get owner => '$server#${user['id']}';
  bool get expired {
    final expiry = DateTime.tryParse(user['expires_at']?.toString() ?? '');
    return expiry != null && !expiry.isAfter(DateTime.now());
  }

  bool get capture =>
      const ['community', 'district'].contains(user['role'] ?? 'community');
  String get district => user['district'] as String? ?? '';

  static const _storage = FlutterSecureStorage();
  static const _key = 'active_field_session';

  static Future<FieldSession?> read() async {
    final value = await _storage.read(key: _key);
    if (value == null) return null;
    final data = jsonDecode(value) as Json;
    return FieldSession(
      data['server'] as String,
      data['token'] as String,
      data['user'] as Json,
    );
  }

  Future<void> write() => _storage.write(
    key: _key,
    value: jsonEncode({'server': server, 'token': token, 'user': user}),
  );

  static Future<void> clear() => _storage.delete(key: _key);
}

class GpsPoint {
  const GpsPoint(this.latitude, this.longitude, this.accuracy, this.capturedAt);

  final double latitude;
  final double longitude;
  final double? accuracy;
  final DateTime? capturedAt;

  factory GpsPoint.fromJson(Json data) => GpsPoint(
    (data['latitude'] as num).toDouble(),
    (data['longitude'] as num).toDouble(),
    (data['accuracy'] as num?)?.toDouble(),
    data['captured_at'] == null
        ? null
        : DateTime.parse(data['captured_at'] as String),
  );

  Json toJson() => {
    'latitude': latitude,
    'longitude': longitude,
    'accuracy': accuracy,
    'captured_at': capturedAt == null
        ? null
        : DateTime.fromMillisecondsSinceEpoch(
            capturedAt!.millisecondsSinceEpoch,
            isUtc: true,
          ).toIso8601String(),
  };
}

class FieldStore {
  FieldStore(this.database);

  final Database database;

  static Future<void> _createFixes(Database db) => db.execute(
    'CREATE TABLE fixes (id INTEGER PRIMARY KEY AUTOINCREMENT, owner TEXT NOT NULL, payload TEXT NOT NULL)',
  );
  Future<int> pendingFixCount(String owner) async =>
      Sqflite.firstIntValue(
        await database.rawQuery('SELECT COUNT(*) FROM fixes WHERE owner = ?', [
          owner,
        ]),
      ) ??
      0;

  Future<void> saveFix(String owner, Json fix) async {
    await database.insert('fixes', {
      'owner': owner,
      'payload': jsonEncode(fix),
    });
  }

  static Future<FieldStore> open({
    DatabaseFactory? factory,
    String? path,
  }) async {
    final driver = factory ?? databaseFactory;
    final databasePath =
        path ?? '${await driver.getDatabasesPath()}/field_surveys.sqlite';
    final database = await driver.openDatabase(
      databasePath,
      options: OpenDatabaseOptions(
        version: 3,
        onUpgrade: (db, old, next) async {
          if (old < 2) {
            await _createFixes(db);
          }
          if (old < 3) {
            await db.execute('ALTER TABLE catalogue ADD COLUMN version TEXT');
          }
        },
        singleInstance: false,
        onCreate: (db, _) async {
          await _createFixes(db);
          await db.execute(
            'CREATE TABLE catalogue (owner TEXT PRIMARY KEY, locations TEXT NOT NULL, version TEXT)',
          );
          await db.execute(
            'CREATE TABLE drafts (owner TEXT PRIMARY KEY, payload TEXT NOT NULL)',
          );
          await db.execute('''
          CREATE TABLE reports (
            owner TEXT NOT NULL, id TEXT NOT NULL, title TEXT NOT NULL,
            payload TEXT, status TEXT NOT NULL, feedback TEXT,
            error TEXT, changed_at TEXT NOT NULL,
            PRIMARY KEY (owner, id)
          )
        ''');
        },
      ),
    );
    return FieldStore(database);
  }

  Future<String?> catalogueVersion(String owner) async {
    final rows = await database.query(
      'catalogue',
      columns: ['version'],
      where: 'owner = ?',
      whereArgs: [owner],
    );
    return rows.isEmpty ? null : rows.first['version'] as String?;
  }

  Future<void> saveLocations(
    String owner,
    List<Json> locations, {
    String? version,
  }) async {
    await database.insert('catalogue', {
      'owner': owner,
      'locations': jsonEncode(locations),
      'version': version,
    }, conflictAlgorithm: ConflictAlgorithm.replace);
  }

  Future<List<Json>> locations(String owner) async {
    final rows = await database.query(
      'catalogue',
      where: 'owner = ?',
      whereArgs: [owner],
    );
    if (rows.isEmpty) return [];
    return (jsonDecode(rows.single['locations'] as String) as List)
        .cast<Json>();
  }

  Future<Json> draft(String owner) async {
    final rows = await database.query(
      'drafts',
      where: 'owner = ?',
      whereArgs: [owner],
    );
    return rows.isEmpty
        ? {}
        : jsonDecode(rows.single['payload'] as String) as Json;
  }

  Future<void> saveDraft(String owner, Json payload) async {
    await database.insert('drafts', {
      'owner': owner,
      'payload': jsonEncode(payload),
    }, conflictAlgorithm: ConflictAlgorithm.replace);
  }

  Future<void> enqueue(String owner, String id, Json payload) async {
    await database.transaction((transaction) async {
      await transaction.insert('reports', {
        'owner': owner,
        'id': id,
        'title': payload['title'],
        'payload': jsonEncode(payload),
        'status': 'pending',
        'changed_at': DateTime.now().toUtc().toIso8601String(),
      });
      await transaction.delete(
        'drafts',
        where: 'owner = ?',
        whereArgs: [owner],
      );
    });
  }

  Future<List<Json>> reports(String owner) async {
    final rows = await database.query(
      'reports',
      columns: ['id', 'title', 'status', 'error', 'feedback', 'changed_at'],
      where: 'owner = ?',
      whereArgs: [owner],
      orderBy: 'changed_at DESC',
    );
    return rows.map(Json.from).toList();
  }

  Future<List<Json>> pending(String owner) async {
    final rows = await database.query(
      'reports',
      columns: ['id', 'payload'],
      where: 'owner = ? AND status = ? AND error IS NULL',
      whereArgs: [owner, 'pending'],
      orderBy: 'changed_at, id',
    );
    return rows
        .map(
          (row) => {
            'id': row['id'],
            'payload': jsonDecode(row['payload'] as String) as Json,
          },
        )
        .toList();
  }

  Future<void> reject(String owner, String id, String error) async {
    await database.update(
      'reports',
      {'error': error},
      where: 'owner = ? AND id = ? AND status = ?',
      whereArgs: [owner, id, 'pending'],
    );
  }

  Future<Json?> restoreRejected(String owner, String id) {
    return database.transaction((transaction) async {
      final rows = await transaction.query(
        'reports',
        columns: ['payload'],
        where: 'owner = ? AND id = ? AND error IS NOT NULL',
        whereArgs: [owner, id],
      );
      if (rows.isEmpty) return null;
      final payload = rows.single['payload'] as String;
      await transaction.insert('drafts', {
        'owner': owner,
        'payload': payload,
      }, conflictAlgorithm: ConflictAlgorithm.replace);
      await transaction.delete(
        'reports',
        where: 'owner = ? AND id = ?',
        whereArgs: [owner, id],
      );
      return jsonDecode(payload) as Json;
    });
  }

  Future<void> acknowledge(String owner, Json receipt) async {
    await database.update(
      'reports',
      _receiptFields(receipt),
      where: 'owner = ? AND id = ? AND status = ?',
      whereArgs: [owner, receipt['id'], 'pending'],
    );
  }

  Future<void> updateReceipts(String owner, List<Json> receipts) async {
    await database.transaction((transaction) async {
      for (final receipt in receipts) {
        final fields = _receiptFields(receipt);
        final id = receipt['id'];
        await transaction.insert('reports', {
          'owner': owner,
          'id': id,
          ...fields,
        }, conflictAlgorithm: ConflictAlgorithm.ignore);
        await transaction.update(
          'reports',
          fields,
          where: 'owner = ? AND id = ? AND status != ? AND changed_at <= ?',
          whereArgs: [owner, id, 'pending', fields['changed_at']],
        );
      }
    });
  }

  Json _receiptFields(Json receipt) => {
    'title': receipt['title'],
    'payload': null,
    'status': receipt['status'],
    'feedback': [
      receipt['feedback'],
      receipt['status_reply'],
    ].whereType<String>().join('\n'),
    'error': null,
    'changed_at': DateTime.parse(
      receipt['updated_at'] as String,
    ).toUtc().toIso8601String(),
  };
}
