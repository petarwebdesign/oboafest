<?php
/* Public list of selected masterclass participants (name + city/country only).
   Shown on the site only after the organisers click "Objavi listu" in admin.php. */
require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=60');
if (setting('list_published') !== '1') { echo '{"published":false,"people":[]}'; exit; }
$rows = db()->query("SELECT name, data FROM applications WHERE status IN ('selected','deposit') ORDER BY name COLLATE NOCASE")->fetchAll(PDO::FETCH_ASSOC);
$people = [];
foreach ($rows as $r) {
  $d = json_decode($r['data'], true) ?: [];
  $people[] = ['name' => $r['name'], 'from' => (string) ($d['country'] ?? '')];
}
echo json_encode(['published' => true, 'updated' => fdate(setting('list_published_at')), 'people' => $people], JSON_UNESCAPED_UNICODE);
