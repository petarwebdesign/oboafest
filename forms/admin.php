<?php
/* Oboa Fest — organisers' page: masterclass applications (with status) and volunteers. */
require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
session_set_cookie_params(['lifetime' => 0, 'path' => dirname($_SERVER['SCRIPT_NAME']) . '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax']);
session_start();
header('X-Frame-Options: DENY');
header("Content-Security-Policy: frame-ancestors 'none'");
header('X-Robots-Tag: noindex');
// One-time cleanup: older mailer versions wrote the encoded SMTP login into the log.
$__lf = __DIR__ . '/data/error.log';
if (is_file($__lf)) { $__t = file_get_contents($__lf); $__c = preg_replace('/smtp: [A-Za-z0-9+\/]{6,}={0,2} (\d{3})/', 'smtp: AUTH $1', $__t); if ($__c !== $__t) file_put_contents($__lf, $__c, LOCK_EX); }
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function pw_ok($p){ if (ADMIN_HASH) return password_verify($p, ADMIN_HASH); return ADMIN_PASSWORD !== '' && hash_equals(ADMIN_PASSWORD, $p); }
if (!ADMIN_HASH && ADMIN_PASSWORD === '') { http_response_code(503); exit('Set ADMIN_PASSWORD or ADMIN_HASH in forms/config.php first.'); }

if (isset($_GET['logout'])) { session_destroy(); header('Location: admin.php'); exit; }
if (!empty($_POST['password'])) {
  usleep(600000);
  if (!rate_ok('login', 10, 900)) { http_response_code(429); exit('Previše pokušaja. Pokušaj ponovo za 15 minuta.'); }
  if (pw_ok($_POST['password'])) { session_regenerate_id(true); $_SESSION['ok'] = 1; $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
  header('Location: admin.php'); exit;
}
$in = !empty($_SESSION['ok']);
if ($in && $_SERVER['REQUEST_METHOD'] === 'POST' && hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
  if (isset($_POST['smtptest'])) {
    require_once __DIR__ . '/mailer.php';
    if (!function_exists('flog')) { function flog($m){ @file_put_contents(__DIR__ . '/data/error.log', date('d.m.Y. H:i:s') . ' ' . $m . "\n", FILE_APPEND | LOCK_EX); } }
    $to = (defined('SMTP_USER') && SMTP_USER !== '') ? SMTP_USER : $TO['masterclass'];
    $ok = send_mail($to, 'Oboa Fest — probni mejl', "Probni mejl sa sajta (admin).\nAko ovo čitaš, slanje radi.");
    $last = is_file(__DIR__ . '/data/error.log') ? trim((string) array_slice(file(__DIR__ . '/data/error.log'), -1)[0]) : '';
    $_SESSION['smtpres'] = $ok ? "Poslato na $to — proveri inbox (i spam)." : "Nije poslato. $last";
    header('Location: admin.php#smtp'); exit;
  }
  if (isset($_POST['id'], $_POST['status']) && isset(STATUSES[$_POST['status']])) {
    db()->prepare('UPDATE applications SET status=?, note=?, updated=? WHERE id=?')
        ->execute([$_POST['status'], mb_substr($_POST['note'] ?? '', 0, 500), date('c'), (int)$_POST['id']]);
  }
  header('Location: admin.php#a' . (int)($_POST['id'] ?? 0)); exit;
}
if ($in && isset($_GET['csv'])) {
  $t = $_GET['csv'] === 'volunteers' ? 'volunteers' : 'applications';
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="oboafest-' . $t . '-' . date('d-m-Y') . '.csv"');
  $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
  $rows = db()->query("SELECT * FROM $t ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
  $keys = [];
  foreach ($rows as $r) foreach (json_decode($r['data'], true) ?: [] as $k => $v) $keys[$k] = 1;
  $base = $t === 'applications' ? ['code','status','note','created'] : ['created'];
  fputcsv($out, array_merge($base, array_keys($keys)));
  $cell = fn($v) => preg_match('/^(=|@|\t|\r|[+\-](?![\d\s(]))/', (string) $v) ? "'" . $v : $v;   // Excel formula injection
  foreach ($rows as $r) { $d = json_decode($r['data'], true) ?: [];
    fputcsv($out, array_map($cell, array_merge(array_map(fn($b) => $b === 'created' ? fdate($r[$b], true) : $r[$b], $base),
      array_map(fn($k) => $k === 'dob' ? fdate($d[$k] ?? '') : ($d[$k] ?? ''), array_keys($keys))))); }
  exit;
}
?><!doctype html><html lang="sr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex"><title>Oboa Fest — admin</title>
<style>
body{font:15px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif;margin:0;background:#F5F5F5;color:#0A0A0A}
.w{max-width:1100px;margin:0 auto;padding:28px 20px 60px}h1{font-size:26px;margin:0 0 4px}h2{margin:36px 0 10px;font-size:20px}
.top{display:flex;justify-content:space-between;align-items:baseline;gap:12px;flex-wrap:wrap}a{color:#C2410C}
table{width:100%;border-collapse:collapse;background:#fff;border:1px solid #E2E2E2;border-radius:12px;overflow:hidden}
th,td{text-align:left;padding:10px 12px;border-bottom:1px solid #EDEDED;vertical-align:top}th{background:#EDEDED;font-weight:600;font-size:13px}
details summary{cursor:pointer;color:#555}code{font:600 14px ui-monospace,monospace}
select,input[type=text]{font:inherit;padding:6px 8px;border:1px solid #C8C8C8;border-radius:6px}
button{font:inherit;font-weight:600;padding:7px 14px;border:0;border-radius:999px;background:#D1431A;color:#fff;cursor:pointer}
.login{max-width:340px;margin:80px auto;background:#fff;border:1px solid #E2E2E2;border-radius:14px;padding:26px}
.login input{width:100%;box-sizing:border-box;padding:10px;margin:10px 0 14px;font:inherit;border:1px solid #C8C8C8;border-radius:8px}
.chk{margin:0 0 8px;font-size:13px;line-height:1.9}.chk span{display:inline-block;margin-right:10px}.chk .ok{color:#1E7A3C}.chk .no{color:#B3261E;font-weight:700}.elog{max-width:640px;margin:14px auto;font-size:12px;white-space:pre-wrap;background:#fff;border:1px solid #E2E2E2;border-radius:8px;padding:10px}
.s-deposit{background:#FFF4E5}.s-selected{background:#EAF7EE}.s-declined{background:#F7F7F7;color:#777}.s-waitlist{background:#F0F4FF}
.cnt{color:#666;font-size:14px}
</style></head><body>
<?php if (!$in): ?>
<form class="login" method="post"><h1>Oboa Fest</h1><label>Lozinka<input type="password" name="password" autofocus required></label><button>Uđi</button></form>

<?php else:
  $apps = db()->query('SELECT * FROM applications ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
  $vols = db()->query('SELECT * FROM volunteers ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
  $counts = array_count_values(array_column($apps, 'status')); ?>
<div class="w">
 <?php $lf = __DIR__ . '/data/error.log'; if (is_file($lf)) { $log = array_slice(file($lf), -8); echo '<details class="elog"><summary>Poslednje greške (forms/data/error.log)</summary><pre>' . h(implode('', $log)) . '</pre></details>'; } ?>
 <?php
  $sp = defined('SMTP_PASS') ? SMTP_PASS : '';
  $info = defined('SMTP_HOST') && SMTP_HOST !== ''
    ? 'SMTP: ' . SMTP_HOST . ':' . SMTP_PORT . ' · korisnik: ' . (SMTP_USER ?: '(prazno)') . ' · lozinka: ' . strlen($sp) . ' znakova'
      . ($sp !== trim($sp) ? ' · UPOZORENJE: razmak na početku/kraju' : '')
      . (preg_match('/[^\x21-\x7E]/', $sp) ? ' · sadrži razmak ili posebna/naša slova' : '')
      . ' · pošiljalac ($FROM): ' . $FROM . ($FROM !== SMTP_USER ? ' (nije isto kao korisnik!)' : '')
    : 'SMTP nije podešen (SMTP_HOST je prazan) — koristi se mail().';
?>
 <details class="elog" id="smtp"<?= !empty($_SESSION['smtpres']) ? ' open' : '' ?>><summary>Server i slanje mejla — provera</summary>
<?php $d = __DIR__ . '/data'; $chk = [
  'PHP ' . PHP_VERSION => version_compare(PHP_VERSION, '7.4', '>='),
  'pdo_sqlite' => extension_loaded('pdo_sqlite'),
  'mbstring' => extension_loaded('mbstring'),
  'forms/data upisiv' => is_dir($d) ? is_writable($d) : is_writable(__DIR__),
  'slanje mejla' => function_exists('mail') || (defined('SMTP_HOST') && SMTP_HOST !== ''),
  'lozinka upisana' => ADMIN_PASSWORD !== '' || ADMIN_HASH !== '',
]; ?>
<p class="chk"><?php foreach ($chk as $k => $v) echo '<span class="' . ($v ? 'ok' : 'no') . '">' . ($v ? '✓ ' : '✗ ') . h($k) . '</span> '; ?></p>

  <p><?= h($info) ?></p>
  <?php if (!empty($_SESSION['smtpres'])) { echo '<p><b>' . h($_SESSION['smtpres']) . '</b></p>'; unset($_SESSION['smtpres']); } ?>
  <form method="post"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><button name="smtptest" value="1">Pošalji probni mejl</button></form>
 </details>
 <div class="top"><h1>Prijave za masterklas</h1><span><a href="?csv=applications">CSV</a> · <a href="?logout">Odjava</a></span></div>
 <p class="cnt">Ukupno <?= count($apps) ?><?php foreach (STATUSES as $k => $l) if (!empty($counts[$k])) echo ' · ' . h($l['sr']) . ': ' . $counts[$k]; ?></p>
 <table><tr><th>Kod</th><th>Ime i imejl</th><th>Podaci</th><th>Status i napomena (vidi je polaznik)</th></tr>
 <?php foreach ($apps as $a): $d = json_decode($a['data'], true) ?: []; ?>
  <tr id="a<?= (int)$a['id'] ?>" class="s-<?= h($a['status']) ?>">
   <td><code><?= h($a['code']) ?></code><br><small><?= h(fdate($a['created'], true)) ?></small></td>
   <td><b><?= h($a['name']) ?></b><br><a href="mailto:<?= h($a['email']) ?>"><?= h($a['email']) ?></a></td>
   <td><details><summary>Prikaži</summary><?php foreach ($d as $k => $v) if (!in_array($k, ['name','email'])) echo '<div><b>' . h($k) . ':</b> ' . h($k === 'dob' ? fdate($v) : $v) . '</div>'; ?></details></td>
   <td><form method="post"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
    <select name="status"><?php foreach (STATUSES as $k => $l) echo '<option value="' . h($k) . '"' . ($k === $a['status'] ? ' selected' : '') . '>' . h($l['sr']) . '</option>'; ?></select>
    <input type="text" name="note" value="<?= h($a['note']) ?>" placeholder="Napomena" maxlength="500"> <button>Sačuvaj</button></form></td></tr>
 <?php endforeach; if (!$apps) echo '<tr><td colspan="4">Još nema prijava.</td></tr>'; ?>
 </table>
 <div class="top"><h2>Volonteri (<?= count($vols) ?>)</h2><a href="?csv=volunteers">CSV</a></div>
 <table><tr><th>Ime i imejl</th><th>Dani</th><th>Pomoć</th><th>Telefon / poruka</th></tr>
 <?php foreach ($vols as $v): $d = json_decode($v['data'], true) ?: []; ?>
  <tr><td><b><?= h($v['name']) ?></b><br><a href="mailto:<?= h($v['email']) ?>"><?= h($v['email']) ?></a></td><td><?= h($d['days'] ?? '') ?></td><td><?= h($d['help'] ?? '') ?></td><td><?= h($d['phone'] ?? '') ?><br><?= h($d['message'] ?? '') ?></td></tr>
 <?php endforeach; if (!$vols) echo '<tr><td colspan="4">Još nema volontera.</td></tr>'; ?>
 </table>
</div>
<?php endif; ?></body></html>
