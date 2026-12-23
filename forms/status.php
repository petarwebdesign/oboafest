<?php
/* Applicant status lookup: POST email + code → status label. */
require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('{"ok":false}'); }
usleep(400000);                                                    // slow down guessing
if (!rate_ok('status', 30, 600)) { http_response_code(429); exit('{"ok":false,"error":"rate"}'); }
$email = strtolower(trim($_POST['email'] ?? ''));
$code  = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $_POST['code'] ?? ''));
if (!$email || strlen($code) !== 6) { http_response_code(422); exit('{"ok":false}'); }
$q = db()->prepare('SELECT status, note, updated FROM applications WHERE code=? AND lower(email)=?');
$q->execute([$code, $email]);
$r = $q->fetch(PDO::FETCH_ASSOC);
if (!$r) { http_response_code(404); exit('{"ok":false,"error":"notfound"}'); }
$S = statuses(); $st = $S[$r['status']] ?? $S['received'];
echo json_encode(['ok' => true, 'status' => $r['status'], 'label' => $st, 'note' => $r['note'], 'updated' => $r['updated']], JSON_UNESCAPED_UNICODE);
