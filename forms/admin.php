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
/** Email to the applicant about a new status, in the language they applied in. */
function status_mail(array $app, string $status, string $note): bool {
  global $TO;
  $d = json_decode($app['data'], true) ?: [];
  $L = (($d['lang'] ?? 'sr') === 'sr') ? 'sr' : 'en';
  $first = trim(explode(' ', $app['name'])[0]);
  $label = statuses()[$status][$L] ?? $status;
  $url = SITE_URL . '?status=' . $app['code'] . '#masterclass';
  $T = $L === 'sr' ? [
    'subj' => 'Masterklas Oboa Fest 10 — ' . $label, 'h1' => 'Novost o tvojoj prijavi', 'hi' => 'Zdravo ', 'intro' => 'status tvoje prijave za masterklas Oboa Fest 10 je promenjen:',
    'st' => 'Novi status', 'note' => 'Poruka organizatora', 'btn' => 'Pogledaj status prijave', 'q' => 'Imaš pitanje? Samo odgovori na ovaj mejl.', 'bye' => 'Pozdrav,<br><b>Oboa Fest tim</b>',
    'extra' => ['selected' => 'Čestitamo! Podaci za uplatu kotizacije su na strani Masterklas — uplata najkasnije dve nedelje pred početak ili u gotovini prvog dana.', 'deposit' => 'Hvala, uplata je evidentirana i mesto ti je potvrđeno. Raspored časova stiže pre festivala.', 'waitlist' => 'Javićemo ti se odmah ako se oslobodi mesto.', 'declined' => 'Hvala ti na prijavi — nadamo se da se vidimo na koncertima festivala, ulaz je slobodan.']
  ] : [
    'subj' => 'Oboa Fest 10 masterclass — ' . $label, 'h1' => 'An update on your application', 'hi' => 'Hello ', 'intro' => 'the status of your application for the Oboa Fest 10 masterclass has changed:',
    'st' => 'New status', 'note' => 'Message from the organisers', 'btn' => 'View application status', 'q' => 'Any questions? Just reply to this email.', 'bye' => 'Best regards,<br><b>The Oboa Fest team</b>',
    'extra' => ['selected' => 'Congratulations! Payment details for the fee are on the Masterclass page — pay no later than two weeks before the start, or in cash on the first day.', 'deposit' => 'Thank you, your payment is recorded and your place is confirmed. The lesson schedule will follow before the festival.', 'waitlist' => 'We will let you know straight away if a place becomes free.', 'declined' => 'Thank you for applying — we hope to see you at the festival concerts, admission is free.']
  ];
  $extra = $T['extra'][$status] ?? '';
  $txt = $T['hi'] . $first . ",\n\n" . $T['intro'] . "\n\n" . $label . "\n\n" . ($extra ? $extra . "\n\n" : '') . ($note !== '' ? $T['note'] . ":\n" . $note . "\n\n" : '')
       . $url . "\n\n" . strip_tags(str_replace('<br>', "\n", $T['bye'])) . "\n";
  $html = email_layout($label,
    email_h1($T['h1']) . email_p(e_h($T['hi'] . $first) . ',') . email_p(e_h($T['intro']))
    . email_status($T['st'], $label)
    . ($extra ? email_p(e_h($extra)) : '')
    . ($note !== '' ? email_rows([$T['note'] => $note]) : '')
    . email_button($url, $T['btn']) . email_p($T['q'], true) . email_p($T['bye']), $L);
  return send_mail($app['email'], $T['subj'], $txt, $TO['masterclass'], $html);
}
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
  if (isset($_POST['publish'])) {
    $on = $_POST['publish'] === '1';
    setting_set('list_published', $on ? '1' : '0');
    if ($on) setting_set('list_published_at', date('c'));
    $_SESSION['flash'] = $on ? 'Lista izabranih je objavljena na strani Masterklas.' : 'Lista je sklonjena sa sajta.';
    header('Location: admin.php'); exit;
  }
  if (isset($_POST['id'], $_POST['status']) && isset(STATUSES[$_POST['status']])) {
    $q = db()->prepare('SELECT * FROM applications WHERE id=?'); $q->execute([(int)$_POST['id']]); $old = $q->fetch(PDO::FETCH_ASSOC);
    $note = mb_substr(trim($_POST['note'] ?? ''), 0, 500);
    db()->prepare('UPDATE applications SET status=?, note=?, updated=? WHERE id=?')
        ->execute([$_POST['status'], $note, date('c'), (int)$_POST['id']]);
    // Tell the applicant by email when the status (or the note) changes.
    if ($old && !empty($_POST['notify']) && ($old['status'] !== $_POST['status'] || $old['note'] !== $note)) {
      require_once __DIR__ . '/mailer.php';
      require_once __DIR__ . '/email_tpl.php';
      if (!function_exists('flog')) { function flog($m){ @file_put_contents(__DIR__ . '/data/error.log', date('d.m.Y. H:i:s') . ' ' . $m . "\n", FILE_APPEND | LOCK_EX); } }
      $ok = status_mail($old, $_POST['status'], $note);
      flog(($ok ? 'status email sent' : 'status email NOT sent') . ' (code ' . $old['code'] . ', ' . $_POST['status'] . ')');
      $_SESSION['flash'] = $ok ? 'Mejl o promeni statusa poslat: ' . $old['name'] . ' (' . $old['email'] . ').' : 'Status je sačuvan, ali mejl nije poslat — pogledaj „Poslednje greške“.';
    } else {
      $_SESSION['flash'] = 'Sačuvano: ' . ($old['name'] ?? '') . '.';
    }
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
.msgs table{width:100%;border-collapse:collapse;font-size:13.5px;margin-top:10px}.msgs th,.msgs td{text-align:left;vertical-align:top;padding:8px 6px;border-top:1px solid #eee}
.pubbox{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;background:#fff;border:1px solid #E2E2E2;border-radius:12px;padding:14px 16px;margin:0 0 18px}.pubbox.on{border-color:#BFE3CB;background:#F3FBF5}.pubbox small{color:#666}button.ghost{background:#fff;color:#111;border:1px solid #C8C8C8}
.ntf{display:block;margin-top:6px;font-size:13px;color:#555}.flash{background:#EAF7EE;border:1px solid #BFE3CB;border-radius:10px;padding:10px 14px;margin:0 0 14px}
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
 <?php $msgs = []; try { $msgs = db()->query('SELECT * FROM messages ORDER BY id DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
   $FN = ['contact' => 'Poruka', 'newsletter' => 'Novosti']; ?>
 <details class="elog msgs"><summary>Poruke sa sajta (<?= count($msgs) ?>)</summary>
  <?php if (!$msgs): ?><p class="muted">Još nema poruka.</p><?php else: ?>
  <table><thead><tr><th>Datum</th><th>Vrsta</th><th>Od</th><th>Poruka</th><th>Mejl timu</th></tr></thead><tbody>
  <?php foreach ($msgs as $m): $d = json_decode($m['data'], true) ?: []; ?>
   <tr><td><?= h(fdate($m['created'], true)) ?></td><td><?= h($FN[$m['form']] ?? $m['form']) ?></td>
    <td><b><?= h($m['name']) ?></b><br><a href="mailto:<?= h($m['email']) ?>"><?= h($m['email']) ?></a></td>
    <td><?= !empty($d['topic']) ? '<b>' . h($d['topic']) . '</b><br>' : '' ?><?= nl2br(h($d['message'] ?? '')) ?></td>
    <td><?= $m['sent'] ? 'poslat' : '<span style="color:#B3261E">nije poslat</span>' ?></td></tr>
  <?php endforeach; ?></tbody></table><?php endif; ?>
 </details>
 <?php if (!empty($_SESSION['flash'])) { echo '<p class="flash">' . h($_SESSION['flash']) . '</p>'; unset($_SESSION['flash']); } ?>
 <?php $pub = setting('list_published') === '1';
   $nSel = (int) db()->query("SELECT COUNT(*) FROM applications WHERE status IN ('selected','deposit')")->fetchColumn(); ?>
 <div class="pubbox<?= $pub ? ' on' : '' ?>">
  <div><b>Lista izabranih na sajtu: <?= $pub ? 'objavljena' : 'nije objavljena' ?></b><br>
   <small>Na strani Masterklas prikazuje ime i grad/zemlju polaznika sa statusom „Izabran/a“ ili „Uplata je primljena“ (sada: <?= $nSel ?>). Imejlovi i ostali podaci se ne prikazuju.</small></div>
  <form method="post"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="publish" value="<?= $pub ? '0' : '1' ?>">
   <button<?= $pub ? ' class="ghost"' : '' ?>><?= $pub ? 'Skloni listu' : 'Objavi listu' ?></button></form>
 </div>
 <div class="top"><h1>Prijave za masterklas</h1><span><a href="?csv=applications">CSV</a> · <a href="?logout">Odjava</a></span></div>
 <p class="cnt">Ukupno <?= count($apps) ?><?php foreach (statuses() as $k => $l) if (!empty($counts[$k])) echo ' · ' . h($l['sr']) . ': ' . $counts[$k]; ?></p>
 <table><tr><th>Kod</th><th>Ime i imejl</th><th>Podaci</th><th>Status i napomena (vidi je polaznik)</th></tr>
 <?php foreach ($apps as $a): $d = json_decode($a['data'], true) ?: []; ?>
  <tr id="a<?= (int)$a['id'] ?>" class="s-<?= h($a['status']) ?>">
   <td><code><?= h($a['code']) ?></code><br><small><?= h(fdate($a['created'], true)) ?></small></td>
   <td><b><?= h($a['name']) ?></b><br><a href="mailto:<?= h($a['email']) ?>"><?= h($a['email']) ?></a></td>
   <td><details><summary>Prikaži</summary><?php foreach ($d as $k => $v) if (!in_array($k, ['name','email'])) echo '<div><b>' . h($k) . ':</b> ' . h($k === 'dob' ? fdate($v) : $v) . '</div>'; ?></details></td>
   <td><form method="post"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
    <select name="status"><?php foreach (statuses() as $k => $l) echo '<option value="' . h($k) . '"' . ($k === $a['status'] ? ' selected' : '') . '>' . h($l['sr']) . '</option>'; ?></select>
    <input type="text" name="note" value="<?= h($a['note']) ?>" placeholder="Napomena (vidi je polaznik)" maxlength="500"> <button>Sačuvaj</button>
    <label class="ntf"><input type="checkbox" name="notify" value="1" checked> pošalji mejl polazniku</label></form></td></tr>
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
