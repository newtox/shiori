import 'dart:async';

import 'package:mysql1/mysql1.dart';

const _maxIdle = 5;

const _checkAfter = Duration(seconds: 1);

const _checkTimeout = Duration(seconds: 2);

/// Keeps database connections open for reuse, because opening one takes much longer than a query.
/// There is no limit on connections in use: some commands need a second one while they hold the first,
/// so waiting for a free one could block forever.
class ConnectionPool {
  ConnectionPool(this._open);

  final Future<MySqlConnection> Function() _open;

  final List<(MySqlConnection, DateTime)> _idle = [];

  /// Returns an idle connection or opens a new one. Closing it gives it back to the pool.
  Future<MySqlConnection> acquire() async {
    while (_idle.isNotEmpty) {
      final (connection, since) = _idle.removeLast();
      if (DateTime.now().difference(since) < _checkAfter ||
          await _isAlive(connection)) {
        return _PooledConnection(this, connection);
      }
      unawaited(connection.close());
    }
    return _PooledConnection(this, await _open());
  }

  /// Checks a connection that was idle for a while, e.g. because the database was restarted since.
  Future<bool> _isAlive(MySqlConnection connection) async {
    try {
      await connection.query('SELECT 1;').timeout(_checkTimeout);
      return true;
    } catch (_) {
      return false;
    }
  }

  void _release(MySqlConnection connection, {required bool usable}) {
    if (usable && _idle.length < _maxIdle) {
      _idle.add((connection, DateTime.now()));
    } else {
      unawaited(connection.close());
    }
  }
}

/// A connection borrowed from the pool. It's only reused if every query got its answer. After a timeout,
/// for example, the late answer would otherwise be taken for the result of the next query.
class _PooledConnection implements MySqlConnection {
  _PooledConnection(this._pool, this._connection);

  final ConnectionPool _pool;

  final MySqlConnection _connection;

  int _running = 0;

  bool _broken = false;

  bool _released = false;

  Future<T> _run<T>(Future<T> Function() action) async {
    if (_released) throw StateError('The connection was already closed.');
    _running++;
    try {
      return await action();
    } on MySqlException {
      // The database answered with an error, e.g. a duplicate key. The connection itself is fine.
      rethrow;
    } catch (_) {
      _broken = true;
      rethrow;
    } finally {
      _running--;
    }
  }

  @override
  Future<Results> query(String sql, [List<Object?>? values]) =>
      _run(() => _connection.query(sql, values));

  @override
  Future<List<Results>> queryMulti(
          String sql, Iterable<List<Object?>> values) =>
      _run(() => _connection.queryMulti(sql, values));

  @override
  Future<T?> transaction<T>(Future<T> Function(TransactionContext) queryBlock,
          {Function(Object)? onError}) =>
      _run(() => _connection.transaction(queryBlock, onError: onError));

  @override
  Future<void> close() async {
    if (_released) return;
    _released = true;
    _pool._release(_connection, usable: !_broken && _running == 0);
  }
}
