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
function pw_ok($p){ $sh = setting('admin_hash'); if ($sh !== '') return password_verify($p, $sh); if (ADMIN_HASH) return password_verify($p, ADMIN_HASH); return ADMIN_PASSWORD !== '' && hash_equals(ADMIN_PASSWORD, $p); }
if (!ADMIN_HASH && ADMIN_PASSWORD === '' && setting('admin_hash') === '') { http_response_code(503); exit('Set ADMIN_PASSWORD or ADMIN_HASH in forms/config.php first.'); }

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
    header('Location: admin.php?tab=settings'); exit;
  }
  if (isset($_POST['del'], $_POST['kind'])) {
    $tbl = ['apps' => 'applications', 'msgs' => 'messages', 'vols' => 'volunteers'][$_POST['kind']] ?? '';
    if ($tbl) {
      make_backup(true);
      db()->prepare("DELETE FROM $tbl WHERE id=?")->execute([(int)$_POST['del']]);
      $_SESSION['flash'] = 'Obrisano. (Pre brisanja je napravljena rezervna kopija baze.)';
    }
    $back = preg_replace('/[^a-z0-9=&_%-]/i', '', (string)($_POST['back'] ?? 'tab=' . $_POST['kind']));
    header('Location: admin.php?' . $back); exit;
  }
  if (isset($_POST['newpw'])) {
    $n1 = (string)$_POST['newpw']; $n2 = (string)($_POST['newpw2'] ?? '');
    if (!pw_ok((string)($_POST['oldpw'] ?? ''))) $_SESSION['flash'] = 'Trenutna lozinka nije tačna.';
    elseif (mb_strlen($n1) < 10) $_SESSION['flash'] = 'Nova lozinka mora imati bar 10 znakova.';
    elseif ($n1 !== $n2) $_SESSION['flash'] = 'Nove lozinke se ne poklapaju.';
    else { setting_set('admin_hash', password_hash($n1, PASSWORD_DEFAULT)); $_SESSION['flash'] = 'Lozinka je promenjena. Od sada važi nova lozinka.'; }
    header('Location: admin.php?tab=settings'); exit;
  }
  if (isset($_POST['publish'])) {
    $on = $_POST['publish'] === '1';
    setting_set('list_published', $on ? '1' : '0');
    if ($on) setting_set('list_published_at', date('c'));
    $_SESSION['flash'] = $on ? 'Lista izabranih je objavljena na strani Masterklas.' : 'Lista je sklonjena sa sajta.';
    header('Location: admin.php?tab=apps'); exit;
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
  $back = preg_replace('/[^a-z0-9=&_%-]/i', '', (string)($_POST['back'] ?? 'tab=apps'));
  header('Location: admin.php?' . $back . '#a' . (int)($_POST['id'] ?? 0)); exit;
}
if ($in && isset($_GET['backup'])) {
  $f = make_backup(true);
  if ($f && is_file($f)) {
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . basename($f) . '"');
    header('Content-Length: ' . filesize($f)); readfile($f); exit;
  }
  $_SESSION['flash'] = 'Kopija nije napravljena — proveri da li je forms/data upisiv.'; header('Location: admin.php?tab=settings'); exit;
}
if ($in) make_backup(false);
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
:root{--red:#D1431A;--line:#E4E4E4;--mut:#666}
*{box-sizing:border-box}
body{font:15px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif;margin:0;background:#F5F5F5;color:#0A0A0A}
a{color:#C2410C}h1{font-size:24px;margin:0}h2{font-size:19px;margin:0}
.app{display:grid;grid-template-columns:230px minmax(0,1fr) 300px;grid-template-areas:"side main right";min-height:100vh}
.side{grid-area:side;background:#0A0A0A;color:#F5F5F5;padding:22px 14px;position:sticky;top:0;height:100vh;overflow:auto;display:flex;flex-direction:column;gap:18px}
.side .brand{font-size:16px;font-weight:700;padding:0 10px}
.side nav,.side .flt{display:grid;gap:2px}
.side a{display:flex;justify-content:space-between;align-items:center;color:#CFCFCF;text-decoration:none;padding:9px 12px;border-radius:10px;font-weight:600;font-size:14.5px}
.side a:hover{background:#1E1E1E}.side a.on{background:#F5F5F5;color:#0A0A0A}
.side a .n{opacity:.6;font-weight:500}.side .warn{color:#FF8A65}
.side .lab{font-size:11.5px;text-transform:uppercase;letter-spacing:.06em;color:#8A8A8A;padding:0 12px;margin-bottom:4px}
.side .flt a{font-weight:500;font-size:14px}.side .flt a i{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:8px;background:#777}
.side .out{margin-top:auto;font-weight:500}
.main{grid-area:main;padding:24px 26px 60px;min-width:0}
.right{grid-area:right;padding:24px 22px 40px 0;display:flex;flex-direction:column;gap:14px;position:sticky;top:0;height:100vh;overflow:auto}
.right .card{padding:14px 16px}.right h3{margin:0 0 8px;font-size:14px}
.right form.srch{display:grid;gap:8px}.right input[type=search]{min-width:0;width:100%}
.chips,.bnav{display:none}
.dot-received{background:#9E9E9E!important}.dot-selected{background:#2E9D57!important}.dot-deposit{background:#E08A1E!important}.dot-waitlist{background:#5C6BC0!important}.dot-declined{background:#BDBDBD!important}
@media(max-width:1180px){.app{grid-template-columns:210px minmax(0,1fr);grid-template-areas:"side right" "side main"}.right{position:static;height:auto;padding:24px 26px 0;flex-direction:row;flex-wrap:wrap}.right>*{flex:1 1 240px}}
@media(max-width:760px){
 .app{display:flex;flex-direction:column}.side{display:none}.main{order:1;padding:14px 14px 10px}.right{order:2;position:static;height:auto;padding:4px 14px 96px;display:grid;gap:10px}
 .chips{display:flex;gap:6px;overflow-x:auto;margin:0 0 12px;padding-bottom:2px}
 .chips a{flex:none;font-size:13px;padding:6px 12px;border-radius:999px;background:#fff;border:1px solid var(--line);color:#111;text-decoration:none}.chips a.on{background:#0A0A0A;color:#fff;border-color:#0A0A0A}
 .bnav{display:flex;position:fixed;left:0;right:0;bottom:0;z-index:20;background:#0A0A0A;padding:6px 6px calc(6px + env(safe-area-inset-bottom))}
 .bnav a{flex:1;text-align:center;color:#BDBDBD;text-decoration:none;font-size:11.5px;font-weight:600;padding:6px 2px;border-radius:10px;line-height:1.25}
 .bnav a b{display:block;font-size:17px;color:#F5F5F5}.bnav a.on{background:#F5F5F5;color:#0A0A0A}.bnav a.on b{color:#0A0A0A}
 table.apps,table.apps tbody,table.apps tr,table.apps td{display:block;width:100%}
 table.apps{background:none;border:0}table.apps tr:first-child{display:none}
 table.apps tr{background:#fff;border:1px solid var(--line);border-radius:12px;margin:0 0 10px;overflow:hidden}
 table.apps td{border:0;padding:12px 14px 0}table.apps td:last-child{padding:12px 14px 14px;border-top:1px solid #F0F0F0;margin-top:10px}
 table.apps td.hide-s{display:block!important;padding-top:8px}
 .edit .row select,.edit .row input[type=text]{flex:1 1 100%;width:100%}.edit .row button{width:100%}
}
.head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin:0 0 16px}
.tools{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.card{background:#fff;border:1px solid var(--line);border-radius:12px}
.stats{display:none;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;margin:0 0 16px}
.stats a{display:block;background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 14px;text-decoration:none;color:inherit}
.stats a b{display:block;font-size:26px;line-height:1.1}.stats a span{font-size:13px;color:var(--mut)}
.stats a.on{border-color:#0A0A0A;box-shadow:inset 0 0 0 1px #0A0A0A}
.stats .s-selected b{color:#1E7A3C}.stats .s-deposit b{color:#B45309}.stats .s-waitlist b{color:#3949AB}.stats .s-declined b{color:#777}
table{width:100%;border-collapse:collapse;background:#fff;border:1px solid var(--line);border-radius:12px;overflow:hidden}
th,td{text-align:left;padding:11px 12px;border-bottom:1px solid #EDEDED;vertical-align:top}
th{background:#F0F0F0;font-weight:600;font-size:12.5px;color:#444}
tr:last-child td{border-bottom:0}
td small,.mut{color:var(--mut)}
code{font:600 13.5px ui-monospace,monospace}
.pill{display:inline-block;font-size:12px;font-weight:600;padding:2px 9px;border-radius:999px;background:#EEE;color:#333;white-space:nowrap}
.pill.s-selected{background:#E3F5E9;color:#1E7A3C}.pill.s-deposit{background:#FFF1DC;color:#9A4A06}.pill.s-waitlist{background:#E8ECFF;color:#3949AB}.pill.s-declined{background:#F0F0F0;color:#777}
tr.s-selected td:first-child{box-shadow:inset 4px 0 #2E9D57}tr.s-deposit td:first-child{box-shadow:inset 4px 0 #E08A1E}tr.s-waitlist td:first-child{box-shadow:inset 4px 0 #5C6BC0}tr.s-declined{opacity:.7}
details summary{cursor:pointer;color:#555;font-size:14px}
dl.kv{margin:8px 0 0;display:grid;grid-template-columns:auto 1fr;gap:3px 12px;font-size:13.5px}dl.kv dt{color:var(--mut)}dl.kv dd{margin:0}
select,input[type=text],input[type=search]{font:inherit;padding:7px 10px;border:1px solid #C8C8C8;border-radius:8px;background:#fff}
input[type=search]{min-width:240px}
.edit{display:grid;gap:6px}.edit .row{display:flex;gap:6px;flex-wrap:wrap}.edit .row select{flex:1 1 100%}.edit input[type=text]{flex:1;min-width:160px}
button{font:inherit;font-weight:600;padding:7px 16px;border:0;border-radius:999px;background:var(--red);color:#fff;cursor:pointer}
button.ghost,.btn2{background:#fff;color:#111;border:1px solid #C8C8C8;text-decoration:none;padding:7px 14px;border-radius:999px;font-weight:600;font-size:14px}
.ntf{font-size:13px;color:#555}
.del{display:inline;margin:0}button.x{background:none;color:#B3261E;padding:4px 0;font-weight:500;font-size:13px;margin-top:6px}button.x:hover{text-decoration:underline}
.pw{display:grid;gap:8px;max-width:360px}.pw input{font:inherit;padding:8px 10px;border:1px solid #C8C8C8;border-radius:8px}.pw button{justify-self:start}
.flash{background:#EAF7EE;border:1px solid #BFE3CB;border-radius:10px;padding:10px 14px;margin:0 0 16px}
.pub{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;padding:14px 16px;margin:0 0 16px}
.pub.on{border-color:#BFE3CB;background:#F3FBF5}.pub small{color:var(--mut)}
.empty{padding:28px;text-align:center;color:var(--mut)}
.set{padding:18px 20px;margin:0 0 16px}.set h2{margin-bottom:10px}
.chk{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 12px}.chk span{font-size:13px;padding:4px 10px;border-radius:999px;background:#E3F5E9;color:#1E7A3C}.chk span.no{background:#FDE7E4;color:#B3261E;font-weight:700}
pre{white-space:pre-wrap;font-size:12px;background:#FAFAFA;border:1px solid var(--line);border-radius:8px;padding:10px;max-height:420px;overflow:auto;margin:0}
.login{max-width:340px;margin:80px auto;background:#fff;border:1px solid var(--line);border-radius:14px;padding:26px}
.login input{width:100%;padding:10px;margin:10px 0 14px;font:inherit;border:1px solid #C8C8C8;border-radius:8px}
@media(max-width:760px){.hide-s{display:none}}
</style></head><body>
<?php if (!$in): ?>
<form class="login" method="post"><h1>Oboa Fest</h1><label>Lozinka<input type="password" name="password" autofocus required></label><button>Uđi</button></form>

<?php else:
  $S = statuses();
  $SHORT = ['received' => 'Nove / primljene', 'selected' => 'Izabrani', 'deposit' => 'Uplatili', 'waitlist' => 'Lista čekanja', 'declined' => 'Nisu izabrani'];
  $ORDER = array_values(array_unique(array_merge(array_intersect(array_keys($SHORT), array_keys($S)), array_keys($S))));
  $apps = db()->query('SELECT * FROM applications ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
  $vols = db()->query('SELECT * FROM volunteers ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
  $msgs = []; try { $msgs = db()->query('SELECT * FROM messages ORDER BY id DESC LIMIT 300')->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
  $counts = array_count_values(array_column($apps, 'status'));
  $tab = in_array($_GET['tab'] ?? '', ['apps','msgs','vols','settings'], true) ? $_GET['tab'] : 'apps';
  $dir = __DIR__ . '/data';
  $chk = [
    'PHP ' . PHP_VERSION => version_compare(PHP_VERSION, '7.4', '>='),
    'pdo_sqlite' => extension_loaded('pdo_sqlite'),
    'mbstring' => extension_loaded('mbstring'),
    'forms/data upisiv' => is_dir($dir) ? is_writable($dir) : is_writable(__DIR__),
    'slanje mejla' => function_exists('mail') || (defined('SMTP_HOST') && SMTP_HOST !== ''),
    'lozinka upisana' => ADMIN_PASSWORD !== '' || ADMIN_HASH !== '',
  ];
  $bad = in_array(false, $chk, true);
  $unsent = count(array_filter($msgs, fn($m) => !$m['sent']));
  $LAB = ['phone' => 'Telefon', 'country' => 'Zemlja / grad', 'dob' => 'Datum rođenja', 'level' => 'Nivo', 'role' => 'Učešće', 'school' => 'Škola / fakultet',
    'teacher' => 'Profesor', 'repertoire' => 'Repertoar', 'message' => 'Poruka', 'pianist' => 'Pijanista', 'need_pianist' => 'Treba pijanista', 'instrument' => 'Instrument',
    'lang' => 'Jezik', 'topic' => 'Tema', 'days' => 'Dani', 'help' => 'Pomoć', 'skills' => 'Može da pomogne', 'availability' => 'Dostupnost'];
  $T = fn($t, $label, $n = null, $warn = false) => '<a href="?tab=' . $t . '"' . ($tab === $t ? ' class="on"' : '') . '>' . $label
     . ($n !== null ? '<span class="n">' . $n . '</span>' : '') . ($warn ? ' <span class="warn">●</span>' : '') . '</a>';
?>
<?php
  $st = isset($S[$_GET['st'] ?? '']) ? $_GET['st'] : '';
  $q = trim((string)($_GET['q'] ?? ''));
  $qs = $q !== '' ? '&q=' . h(rawurlencode($q)) : '';
  $pub = setting('list_published') === '1';
  $nSel = ($counts['selected'] ?? 0) + ($counts['deposit'] ?? 0);
  $filters = '<a href="?tab=apps' . $qs . '"' . ($st === '' ? ' class="on"' : '') . '><span><i></i>Sve prijave</span><span class="n">' . count($apps) . '</span></a>';
  $chips = '<a href="?tab=apps' . $qs . '"' . ($st === '' ? ' class="on"' : '') . '>Sve ' . count($apps) . '</a>';
  foreach ($ORDER as $k) {
    $on = $st === $k ? ' class="on"' : '';
    $filters .= '<a href="?tab=apps&st=' . h($k) . $qs . '"' . $on . '><span><i class="dot-' . h($k) . '"></i>' . h($SHORT[$k] ?? $S[$k]['sr']) . '</span><span class="n">' . (int)($counts[$k] ?? 0) . '</span></a>';
    $chips .= '<a href="?tab=apps&st=' . h($k) . $qs . '"' . $on . '>' . h($SHORT[$k] ?? $S[$k]['sr']) . ' ' . (int)($counts[$k] ?? 0) . '</a>';
  }
  $B = fn($t, $icon, $label, $n = null) => '<a href="?tab=' . $t . '"' . ($tab === $t ? ' class="on"' : '') . '><b>' . $icon . '</b>' . $label . ($n ? ' ' . $n : '') . '</a>';
?>
<div class="app">
<aside class="side"><div class="brand">Oboa Fest · admin</div>
 <nav><?= $T('apps', 'Prijave', count($apps)) . $T('msgs', 'Poruke', count($msgs), $unsent > 0) . $T('vols', 'Volonteri', count($vols)) . $T('settings', 'Podešavanja', null, $bad) ?></nav>
 <?php if ($tab === 'apps') { ?><div><div class="lab">Status</div><div class="flt"><?= $filters ?></div></div><?php } ?>
 <a class="out" href="?logout">Odjava</a>
</aside>
<aside class="right">
 <?php if ($tab === 'apps') { ?>
 <div class="card"><h3>Pretraga</h3><form class="srch" method="get"><input type="hidden" name="tab" value="apps"><?php if ($st) echo '<input type="hidden" name="st" value="' . h($st) . '">'; ?>
  <input type="search" name="q" value="<?= h($q) ?>" placeholder="Ime, imejl, kod, zemlja…"><button class="ghost" type="submit">Traži</button></form></div>
 <div class="card pub<?= $pub ? ' on' : '' ?>" style="display:block"><h3>Lista izabranih na sajtu</h3>
  <p style="margin:0 0 10px"><b><?= $pub ? 'Objavljena' : 'Nije objavljena' ?></b> · <?= $nSel ?> polaznika<br><small>Ime i grad/zemlja polaznika sa statusom „Izabran/a“ ili „Uplata je primljena“, na strani Masterklas.</small></p>
  <form method="post"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="publish" value="<?= $pub ? '0' : '1' ?>">
   <button<?= $pub ? ' class="ghost"' : '' ?>><?= $pub ? 'Skloni listu' : 'Objavi listu' ?></button></form></div>
 <div class="card"><h3>Izvoz</h3><a class="btn2" href="?csv=applications">Preuzmi CSV (Excel)</a></div>
 <?php } elseif ($tab === 'vols') { ?>
 <div class="card"><h3>Izvoz</h3><a class="btn2" href="?csv=volunteers">Preuzmi CSV (Excel)</a></div>
 <?php } elseif ($tab === 'msgs') { ?>
 <div class="card"><h3>Poruke</h3><p class="mut" style="margin:0;font-size:14px">Na poruku odgovori klikom na imejl pošiljaoca. „Nije poslat“ znači da poruka nije stigla timu mejlom, ali je sačuvana ovde.</p></div>
 <?php } else { ?>
 <div class="card"><h3>Pomoć</h3><p class="mut" style="margin:0 0 10px;font-size:14px">Ako mejlovi ne stižu, pošalji probni mejl i pogledaj dnevnik.</p><a class="btn2" href="?logout">Odjava</a></div>
 <?php } ?>
</aside>
<main class="main">
 <?php if (!empty($_SESSION['flash'])) { echo '<p class="flash">' . h($_SESSION['flash']) . '</p>'; unset($_SESSION['flash']); } ?>

<?php if ($tab === 'apps'):
  $list = array_filter($apps, function ($a) use ($st, $q) {
    if ($st !== '' && $a['status'] !== $st) return false;
    if ($q === '') return true;
    return mb_stripos($a['name'] . ' ' . $a['email'] . ' ' . $a['code'] . ' ' . $a['data'], $q) !== false;
  });
  $back = 'tab=apps' . ($st ? '&st=' . $st : '') . ($q !== '' ? '&q=' . rawurlencode($q) : ''); ?>
 <div class="head"><h1>Prijave za masterklas</h1><span class="mut"><?= count($list) ?> od <?= count($apps) ?><?= $q !== '' ? ' · pretraga „' . h($q) . '“ <a href="?tab=apps' . ($st ? '&st=' . h($st) : '') . '">poništi</a>' : '' ?></span></div>
 <div class="chips"><?= $chips ?></div>
 <?php if (!$list): ?><div class="card empty"><?= $apps ? 'Nema prijava za ovaj filter.' : 'Još nema prijava.' ?></div><?php else: ?>
 <table class="apps"><tr><th>Polaznik</th><th class="hide-s">Detalji</th><th>Status i napomena <small>(napomenu vidi polaznik)</small></th></tr>
 <?php foreach ($list as $a): $d = json_decode($a['data'], true) ?: []; ?>
  <tr id="a<?= (int)$a['id'] ?>" class="s-<?= h($a['status']) ?>">
   <td><b><?= h($a['name']) ?></b> <span class="pill s-<?= h($a['status']) ?>"><?= h($SHORT[$a['status']] ?? ($S[$a['status']]['sr'] ?? $a['status'])) ?></span><br>
    <a href="mailto:<?= h($a['email']) ?>"><?= h($a['email']) ?></a><br>
    <small><code><?= h($a['code']) ?></code> · <?= h(fdate($a['created'], true)) ?><?= !empty($d['country']) ? ' · ' . h($d['country']) : '' ?></small></td>
   <td class="hide-s"><details><summary>Prikaži prijavu</summary><dl class="kv"><?php foreach ($d as $k => $v) if (!in_array($k, ['name','email','consent','website','_subject','form'], true) && $v !== '') echo '<dt>' . h($LAB[$k] ?? $k) . '</dt><dd>' . nl2br(h($k === 'dob' ? fdate($v) : $v)) . '</dd>'; ?></dl></details></td>
   <td><form class="edit" method="post"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><input type="hidden" name="back" value="<?= h($back) ?>">
    <div class="row"><select name="status"><?php foreach ($ORDER as $k) { $l = $S[$k]; echo '<option value="' . h($k) . '"' . ($k === $a['status'] ? ' selected' : '') . '>' . h($l['sr']) . '</option>'; } ?></select>
    <input type="text" name="note" value="<?= h($a['note']) ?>" placeholder="Napomena za polaznika" maxlength="500"> <button>Sačuvaj</button></div>
    <label class="ntf"><input type="checkbox" name="notify" value="1" checked> pošalji mejl polazniku</label></form><form class="del" method="post" onsubmit="return confirm('Obrisati trajno? Rezervna kopija se pravi automatski.')"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="kind" value="apps"><input type="hidden" name="del" value="<?= (int)$a['id'] ?>"><input type="hidden" name="back" value="<?= h($back) ?>"><button class="x" title="Obriši">Obriši</button></form></td></tr>
 <?php endforeach; ?>
 </table><?php endif; ?>

<?php elseif ($tab === 'msgs'):
  $FN = ['contact' => 'Poruka', 'newsletter' => 'Novosti']; ?>
 <div class="head"><h1>Poruke sa sajta</h1><span class="mut">Poslednjih <?= count($msgs) ?><?= $unsent ? ' · mejl timu nije poslat za ' . $unsent : '' ?></span></div>
 <?php if (!$msgs): ?><div class="card empty">Još nema poruka.</div><?php else: ?>
 <table><tr><th>Datum</th><th>Od</th><th>Poruka</th><th class="hide-s">Mejl timu</th></tr>
 <?php foreach ($msgs as $m): $d = json_decode($m['data'], true) ?: []; ?>
  <tr><td><small><?= h(fdate($m['created'], true)) ?></small><br><span class="pill"><?= h($FN[$m['form']] ?? $m['form']) ?></span></td>
   <td><b><?= h($m['name']) ?></b><br><a href="mailto:<?= h($m['email']) ?>?subject=<?= rawurlencode('Re: ' . ($d['topic'] ?? 'Oboa Fest')) ?>"><?= h($m['email']) ?></a></td>
   <td><?= !empty($d['topic']) ? '<b>' . h($d['topic']) . '</b><br>' : '' ?><?= nl2br(h($d['message'] ?? '')) ?></td>
   <td class="hide-s"><?= $m['sent'] ? '<span class="pill s-selected">poslat</span>' : '<span class="pill" style="background:#FDE7E4;color:#B3261E">nije poslat</span>' ?><form class="del" method="post" onsubmit="return confirm('Obrisati trajno? Rezervna kopija se pravi automatski.')"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="kind" value="msgs"><input type="hidden" name="del" value="<?= (int)$m['id'] ?>"><input type="hidden" name="back" value="<?= h('tab=msgs') ?>"><button class="x" title="Obriši">Obriši</button></form></td></tr>
 <?php endforeach; ?></table><?php endif; ?>

<?php elseif ($tab === 'vols'): ?>
 <div class="head"><h1>Volonteri</h1></div>
 <?php if (!$vols): ?><div class="card empty">Još nema volontera.</div><?php else: ?>
 <table><tr><th>Ime i imejl</th><th>Dani</th><th>Pomoć</th><th>Telefon / poruka</th></tr>
 <?php foreach ($vols as $v): $d = json_decode($v['data'], true) ?: []; ?>
  <tr><td><b><?= h($v['name']) ?></b><br><a href="mailto:<?= h($v['email']) ?>"><?= h($v['email']) ?></a><br><small><?= h(fdate($v['created'], true)) ?></small></td><td><?= h($d['days'] ?? '') ?></td><td><?= h($d['help'] ?? '') ?></td><td><?= h($d['phone'] ?? '') ?><br><?= nl2br(h($d['message'] ?? '')) ?><form class="del" method="post" onsubmit="return confirm('Obrisati trajno? Rezervna kopija se pravi automatski.')"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="kind" value="vols"><input type="hidden" name="del" value="<?= (int)$v['id'] ?>"><input type="hidden" name="back" value="<?= h('tab=vols') ?>"><button class="x" title="Obriši">Obriši</button></form></td></tr>
 <?php endforeach; ?></table><?php endif; ?>

<?php else:
  $sp = defined('SMTP_PASS') ? SMTP_PASS : '';
  $info = defined('SMTP_HOST') && SMTP_HOST !== ''
    ? 'SMTP: ' . SMTP_HOST . ':' . SMTP_PORT . ' · korisnik: ' . (SMTP_USER ?: '(prazno)') . ' · lozinka: ' . strlen($sp) . ' znakova'
      . ($sp !== trim($sp) ? ' · UPOZORENJE: razmak na početku/kraju' : '')
      . (preg_match('/[^\x21-\x7E]/', $sp) ? ' · sadrži razmak ili posebna/naša slova' : '')
      . ' · pošiljalac ($FROM): ' . $FROM . ($FROM !== SMTP_USER ? ' (nije isto kao korisnik!)' : '')
    : 'SMTP nije podešen (SMTP_HOST je prazan) — koristi se mail().';
  $lf = __DIR__ . '/data/error.log'; $log = is_file($lf) ? array_reverse(array_slice(file($lf), -40)) : []; ?>
 <div class="head"><h1>Podešavanja</h1></div>
 <div class="card set"><h2>Server</h2>
  <div class="chk"><?php foreach ($chk as $k => $v) echo '<span class="' . ($v ? 'ok' : 'no') . '">' . ($v ? '✓ ' : '✗ ') . h($k) . '</span>'; ?></div></div>
 <div class="card set"><h2>Slanje mejla</h2>
  <p class="mut" style="margin:0 0 12px"><?= h($info) ?></p>
  <?php if (!empty($_SESSION['smtpres'])) { echo '<p><b>' . h($_SESSION['smtpres']) . '</b></p>'; unset($_SESSION['smtpres']); } ?>
  <form method="post"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><button name="smtptest" value="1">Pošalji probni mejl</button></form></div>
<?php $bks = glob(__DIR__ . '/data/backups/oboafest-*.sqlite') ?: []; rsort($bks); ?>
 <div class="card set"><h2>Rezervne kopije</h2>
  <p class="mut" style="margin:0 0 10px">Kopija baze se pravi sama jednom dnevno kad otvoriš admin i pre svakog brisanja; čuva se poslednjih 30. Za kopiju i kad niko ne otvara admin, u cPanelu → Cron Jobs dodaj jednom dnevno:<br><code>php <?= h(__DIR__) ?>/backup.php</code></p>
  <p style="margin:0 0 10px"><?= $bks ? 'Poslednja: <b>' . h(fdate(date('c', filemtime($bks[0])), true)) . '</b> · ukupno ' . count($bks) : '<b>Još nema kopija.</b>' ?></p>
  <a class="btn2" href="?backup=1">Napravi i preuzmi kopiju sada</a></div>
 <div class="card set"><h2>Lozinka</h2>
  <form method="post" class="pw"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
   <input type="password" name="oldpw" placeholder="Trenutna lozinka" required autocomplete="current-password">
   <input type="password" name="newpw" placeholder="Nova lozinka (bar 10 znakova)" required minlength="10" autocomplete="new-password">
   <input type="password" name="newpw2" placeholder="Ponovi novu lozinku" required minlength="10" autocomplete="new-password">
   <button>Promeni lozinku</button></form>
  <p class="mut" style="margin:10px 0 0;font-size:13px">Nova lozinka se čuva šifrovano u bazi i važi umesto one iz config.php.</p></div>
 <div class="card set"><h2>Dnevnik <small class="mut">(najnovije gore, forms/data/error.log)</small></h2>
  <?= $log ? '<pre>' . h(implode('', $log)) . '</pre>' : '<p class="mut">Prazno.</p>' ?></div>
<?php endif; ?>
</main>
</div>
<nav class="bnav"><?= $B('apps', '✎', 'Prijave', count($apps)) . $B('msgs', '✉', 'Poruke', count($msgs) ?: null) . $B('vols', '♥', 'Volonteri', count($vols) ?: null) . $B('settings', '⚙', 'Podešav.') ?></nav>
<?php endif; ?></body></html>
