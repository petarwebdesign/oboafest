<?php
/* Oboa Fest — visitor statistics without cookies.
   Counts page views per day, plus an approximate number of daily visitors: a hash of
   (IP + browser + a random daily salt) that cannot be turned back into an IP. The salt
   and the hashes are deleted after two days. No cookies, no IP addresses are stored. */
require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
header('Content-Type: text/plain'); header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
$ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
if ($ua === '' || preg_match('/bot|crawl|spider|slurp|lighthouse|headless|preview|facebookexternalhit|curl|wget|python|monitor/i', $ua)) { http_response_code(204); exit; }
$pages = ['home','about','program','archive','award','mentors','gallery','privacy','belgrade','press','presskit','reviews','masterclass','donate','partners','contact'];
$p = in_array($_POST['p'] ?? '', $pages, true) ? $_POST['p'] : 'home';
$l = preg_match('/^[a-z]{2}$/', $_POST['l'] ?? '') ? $_POST['l'] : '';
$r = strtolower(preg_replace('/[^a-z0-9.\-]/i', '', (string)($_POST['r'] ?? '')));
$r = preg_replace('/^(www\.|m\.|l\.|lm\.)/', '', $r);
$dev = preg_match('/Mobi|Android|iPhone|iPad/i', $ua) ? 'mob' : 'desk';
$app = !empty($_POST['a']) ? 1 : 0;
$day = date('Y-m-d');
try {
  $db = db();
  $db->exec('CREATE TABLE IF NOT EXISTS st_views(day TEXT, page TEXT, n INTEGER, PRIMARY KEY(day,page))');
  $db->exec('CREATE TABLE IF NOT EXISTS st_attr(day TEXT, k TEXT, v TEXT, n INTEGER, PRIMARY KEY(day,k,v))');
  $db->exec('CREATE TABLE IF NOT EXISTS st_seen(day TEXT, h TEXT, PRIMARY KEY(day,h))');
  $salt = setting('st_salt_' . $day);
  if ($salt === '') { $salt = bin2hex(random_bytes(16)); setting_set('st_salt_' . $day, $salt);
    $old = date('Y-m-d', strtotime('-2 days'));
    $db->prepare("DELETE FROM settings WHERE k LIKE 'st_salt_%' AND k < ?")->execute(['st_salt_' . $old]);
    $db->prepare('DELETE FROM st_seen WHERE day < ?')->execute([$old]); }
  $db->prepare('INSERT INTO st_views(day,page,n) VALUES(?,?,1) ON CONFLICT(day,page) DO UPDATE SET n=n+1')->execute([$day, $p]);
  $h = substr(hash('sha256', $salt . ($_SERVER['REMOTE_ADDR'] ?? '') . $ua), 0, 20);
  $ins = $db->prepare('INSERT OR IGNORE INTO st_seen(day,h) VALUES(?,?)'); $ins->execute([$day, $h]);
  $attr = $db->prepare('INSERT INTO st_attr(day,k,v,n) VALUES(?,?,?,1) ON CONFLICT(day,k,v) DO UPDATE SET n=n+1');
  if ($ins->rowCount() > 0) {                       // first view of this visitor today
    $attr->execute([$day, 'visitors', '', ]);
    $attr->execute([$day, 'dev', $dev]);
    if ($l) $attr->execute([$day, 'lang', $l]);
    if ($app) $attr->execute([$day, 'app', '1']);
  }
  if ($r && strpos($r, '.') !== false) $attr->execute([$day, 'ref', mb_substr($r, 0, 80)]);
} catch (Throwable $e) {}
http_response_code(204);
