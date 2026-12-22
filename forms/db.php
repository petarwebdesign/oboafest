<?php
/* SQLite storage for applications and volunteers (file in forms/data/, not web-readable). */
function db(): PDO {
  static $pdo = null;
  if ($pdo) return $pdo;
  $dir = __DIR__ . '/data';
  if (!is_dir($dir)) mkdir($dir, 0750, true);
  $pdo = new PDO('sqlite:' . $dir . '/oboafest.sqlite');
  $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
  $pdo->exec('CREATE TABLE IF NOT EXISTS applications(
    id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE, email TEXT, name TEXT,
    status TEXT DEFAULT "received", note TEXT DEFAULT "", data TEXT, created TEXT, updated TEXT)');
  $pdo->exec('CREATE TABLE IF NOT EXISTS volunteers(
    id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT, name TEXT, data TEXT, created TEXT)');
  return $pdo;
}
function new_code(): string {
  $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';           // no 0/O, 1/I
  do {
    $c = ''; for ($i = 0; $i < 6; $i++) $c .= $abc[random_int(0, strlen($abc) - 1)];
    $q = db()->prepare('SELECT 1 FROM applications WHERE code=?'); $q->execute([$c]);
  } while ($q->fetchColumn());
  return $c;
}
