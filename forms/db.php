<?php
date_default_timezone_set('Europe/Belgrade');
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
  $pdo->exec('CREATE TABLE IF NOT EXISTS hits(bucket TEXT, ts INTEGER)');
  $pdo->exec('CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY, v TEXT)');
  $pdo->exec('CREATE TABLE IF NOT EXISTS volunteers(
    id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT, name TEXT, data TEXT, created TEXT)');
  $pdo->exec('CREATE TABLE IF NOT EXISTS messages(
    id INTEGER PRIMARY KEY AUTOINCREMENT, form TEXT, email TEXT, name TEXT, data TEXT, created TEXT, sent INTEGER DEFAULT 0)');
  $pdo->exec('CREATE TABLE IF NOT EXISTS subscribers(
    email TEXT PRIMARY KEY COLLATE NOCASE, lang TEXT DEFAULT "sr", created TEXT, token TEXT, unsub TEXT DEFAULT "")');
  $pdo->exec('CREATE TABLE IF NOT EXISTS contacts(id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT UNIQUE COLLATE NOCASE, grp TEXT, note TEXT, created TEXT)');
  $pdo->exec('CREATE TABLE IF NOT EXISTS news_sent(campaign TEXT, email TEXT COLLATE NOCASE, at TEXT, ok INTEGER, PRIMARY KEY(campaign, email))');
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

/** Dates for people: day.month.year (dd.mm.yyyy.), with time if asked. Stored values stay ISO. */
function fdate($v, bool $time = false): string {
  if ($v === null || $v === '') return '';
  $ts = is_numeric($v) ? (int) $v : strtotime((string) $v);
  if ($ts === false) return (string) $v;
  return date($time ? 'd.m.Y. H:i' : 'd.m.Y.', $ts);
}


/** Simple per-IP limit. Returns false when $max hits in $window seconds are already used. */
function rate_ok(string $what, int $max, int $window): bool {
  try {
    $b = $what . ':' . hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|oboa');   // no raw IPs stored
    $now = time();
    db()->prepare('DELETE FROM hits WHERE ts < ?')->execute([$now - 86400]);
    $q = db()->prepare('SELECT COUNT(*) FROM hits WHERE bucket=? AND ts>=?'); $q->execute([$b, $now - $window]);
    if ((int) $q->fetchColumn() >= $max) return false;
    db()->prepare('INSERT INTO hits(bucket,ts) VALUES(?,?)')->execute([$b, $now]);
  } catch (Throwable $e) { /* storage problem: never block real people */ }
  return true;
}

function setting(string $k, string $def = ''): string {
  try { $q = db()->prepare('SELECT v FROM settings WHERE k=?'); $q->execute([$k]); $v = $q->fetchColumn(); return $v === false ? $def : (string) $v; }
  catch (Throwable $e) { return $def; }
}
function setting_set(string $k, string $v): void {
  db()->prepare('INSERT OR REPLACE INTO settings(k,v) VALUES(?,?)')->execute([$k, $v]);
}

/* Status labels. 'deposit' now means the fee is paid (there is no separate deposit any more). */
function statuses(): array {
  $s = STATUSES;
  $s['deposit'] = ['en' => 'Place confirmed', 'sr' => 'Mesto je potvrđeno'];
  return $s;
}

/* Send the JSON answer to the browser now and keep working (emails, team app) in the background. */
function respond_early(string $json): void {
  ignore_user_abort(true);
  @set_time_limit(90);
  if (function_exists('apache_setenv')) @apache_setenv('no-gzip', '1');
  @ini_set('zlib.output_compression', '0');
  while (ob_get_level() > 0) @ob_end_clean();
  header('Content-Type: application/json; charset=utf-8');
  header('Content-Encoding: none');
  header('Connection: close');
  header('Content-Length: ' . strlen($json));
  echo $json;
  if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); return; }
  if (function_exists('litespeed_finish_request')) { litespeed_finish_request(); return; }
  @flush();
}

/* Copy of the database into forms/data/backups (one per day, the last 30 are kept). Returns the file path or ''. */
function make_backup(bool $force = false): string {
  $dir = __DIR__ . '/data/backups';
  if (!is_dir($dir)) @mkdir($dir, 0750, true);
  if (!is_dir($dir) || !is_writable($dir)) return '';
  $daily = $dir . '/oboafest-' . date('Y-m-d') . '.sqlite';
  if (!$force && is_file($daily)) return $daily;
  $file = $force ? $dir . '/oboafest-' . date('Y-m-d-His') . '.sqlite' : $daily;
  try {
    if (is_file($file)) @unlink($file);
    db()->exec('VACUUM INTO ' . db()->quote($file));
  } catch (Throwable $e) {
    if (!@copy(__DIR__ . '/data/oboafest.sqlite', $file)) return '';
  }
  $csv = __DIR__ . '/data/newsletter.csv';
  if (is_file($csv)) @copy($csv, $dir . '/newsletter-' . date('Y-m-d') . '.csv');
  foreach (['oboafest-*.sqlite', 'newsletter-*.csv'] as $pat) {
    $all = glob($dir . '/' . $pat) ?: []; sort($all);
    foreach (array_slice($all, 0, max(0, count($all) - 30)) as $old) @unlink($old);
  }
  return $file;
}

/* Newsletter subscribers. Signing up again after unsubscribing subscribes again (it is a new, explicit consent). */
function subscribe(string $email, string $lang = 'sr', string $created = ''): void {
  $lang = $lang === 'sr' ? 'sr' : 'en';
  db()->prepare('INSERT INTO subscribers(email,lang,created,token,unsub) VALUES(?,?,?,?,"")
    ON CONFLICT(email) DO UPDATE SET lang=excluded.lang, unsub=""')->execute([$email, $lang, $created ?: date('c'), bin2hex(random_bytes(16))]);
}
/* Brings in sign-ups saved before the subscribers table existed (messages table and newsletter.csv). Runs once. */
function subscribers_import(): void {
  if (setting('subs_imported') === '1') return;
  $ins = db()->prepare('INSERT OR IGNORE INTO subscribers(email,lang,created,token) VALUES(?,?,?,?)');
  foreach (db()->query("SELECT email, data, created FROM messages WHERE form='newsletter'") as $m) {
    $d = json_decode($m['data'], true) ?: [];
    $ins->execute([$m['email'], ($d['lang'] ?? 'sr') === 'sr' ? 'sr' : 'en', $m['created'], bin2hex(random_bytes(16))]);
  }
  $csv = __DIR__ . '/data/newsletter.csv';
  if (is_file($csv)) foreach (file($csv, FILE_IGNORE_NEW_LINES) as $l) {
    [$at, $em] = array_pad(explode(',', $l, 2), 2, '');
    if (filter_var($em, FILTER_VALIDATE_EMAIL)) $ins->execute([$em, 'sr', $at, bin2hex(random_bytes(16))]);
  }
  setting_set('subs_imported', '1');
}
