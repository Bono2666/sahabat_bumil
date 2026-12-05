import 'dart:async';
import 'package:path/path.dart';
import 'package:sahabat_bumil_v2/model/checklist_model.dart';
import 'package:sqflite/sqflite.dart';

class ChecklistDb {
  static final ChecklistDb _instance = new ChecklistDb.internal();

  factory ChecklistDb() => _instance;

  final String dbName = 'sahabat_bumil.db';
  final String tableName = 'checklist';
  final String columnId = 'cl_id';
  final String columnWeek = 'cl_week';
  final String columnTitle = 'cl_title';
  final String columnImage = 'cl_image';
  final String columnChecked = 'cl_checked';

  static Database? _db;

  ChecklistDb.internal();

  Future<Database> get db async {
    if (_db != null) {
      return _db!;
    }

    _db = await initDb();
    return _db!;
  }

  Future<Database> initDb() async {
    String dbPath = await getDatabasesPath();
    String path = join(dbPath, dbName);
    var db = await openDatabase(path, version: 1);
    await db.execute('create table IF NOT EXISTS $tableName('
        '$columnId varchar(3) primary key, '
        '$columnWeek integer, '
        '$columnTitle varchar(50), '
        '$columnImage varchar(255), '
        '$columnChecked integer)');
    return db;
  }

  /// Adds a checklist item; an item that is already stored is left as it is,
  /// so the user's ticks are kept.
  Future<int> insert(Checklist checklist) async {
    var dbClient = await db;
    var result = await dbClient.insert(tableName, checklist.set(),
        conflictAlgorithm: ConflictAlgorithm.ignore);
    return result;
  }

  /// Adds all missing items in one transaction (existing items keep their ticks).
  Future<void> insertMissing(List<Checklist> items) async {
    var dbClient = await db;
    var batch = dbClient.batch();
    for (var item in items) {
      batch.insert(tableName, item.set(), conflictAlgorithm: ConflictAlgorithm.ignore);
    }
    await batch.commit(noResult: true);
  }

  Future<List> list(int? week) async {
    var dbClient = await db;
    var result = await dbClient.rawQuery(
        'SELECT * FROM $tableName WHERE $columnWeek = $week'
    );
    return result.toList();
  }

  Future<int> update(Checklist checklist) async {
    var dbClient = await db;
    var result = await dbClient.update(
      tableName, checklist.set(), where: '$columnId = ?', whereArgs: [checklist.clId],
    );
    return result;
  }
}