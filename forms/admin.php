<?php
/* Oboa Fest — organisers' page: masterclass applications (with status) and volunteers. */
require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
require __DIR__ . '/email_tpl.php';
require __DIR__ . '/news.php';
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
  $url = SITE_URL . 'masterclass/?status=' . $app['code'];
  $T = $L === 'sr' ? [
    'subj' => 'Masterklas Oboa Fest 10 — ' . $label, 'h1' => 'Novost o tvojoj prijavi', 'hi' => 'Zdravo ', 'intro' => 'status tvoje prijave za masterklas Oboa Fest 10 je promenjen:',
    'st' => 'Novi status', 'note' => 'Poruka organizatora', 'btn' => 'Pogledaj status prijave', 'q' => 'Imaš pitanje? Samo odgovori na ovaj mejl.', 'bye' => 'Pozdrav,<br><b>Oboa Fest tim</b>',
    'extra' => ['selected' => 'Čestitamo! Sve detalje za masterklas šaljemo ti mejlom pre festivala.', 'deposit' => 'Hvala, mesto ti je potvrđeno. Raspored časova stiže pre festivala.', 'waitlist' => 'Javićemo ti se odmah ako se oslobodi mesto.', 'declined' => 'Hvala ti na prijavi — nadamo se da se vidimo na koncertima festivala, ulaz je slobodan.']
  ] : [
    'subj' => 'Oboa Fest 10 masterclass — ' . $label, 'h1' => 'An update on your application', 'hi' => 'Hello ', 'intro' => 'the status of your application for the Oboa Fest 10 masterclass has changed:',
    'st' => 'New status', 'note' => 'Message from the organisers', 'btn' => 'View application status', 'q' => 'Any questions? Just reply to this email.', 'bye' => 'Best regards,<br><b>The Oboa Fest team</b>',
    'extra' => ['selected' => 'Congratulations! We will email you all the masterclass details before the festival.', 'deposit' => 'Thank you, your place is confirmed. The lesson schedule will follow before the festival.', 'waitlist' => 'We will let you know straight away if a place becomes free.', 'declined' => 'Thank you for applying — we hope to see you at the festival concerts, admission is free.']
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
/* Save a contact; an existing address keeps its data, gains the new groups and fills empty name/note. Groups are stored comma-separated. */
function contact_save(string $name, string $email, array $groups, string $note): void {
  $name = mb_substr(trim($name), 0, 80); $note = mb_substr(trim($note), 0, 200);
  $q = db()->prepare('SELECT id, name, grp, note FROM contacts WHERE email=?'); $q->execute([$email]); $c = $q->fetch(PDO::FETCH_ASSOC);
  $groups = array_map(fn($g) => mb_substr(str_replace(',', ' ', trim($g)), 0, 60), $groups);
  if (!$c) { db()->prepare('INSERT INTO contacts(name,email,grp,note,created) VALUES(?,?,?,?,?)')->execute([$name, $email, implode(', ', array_unique(array_filter($groups))), $note, date('c')]); return; }
  $g = array_unique(array_filter(array_merge(array_map('trim', explode(',', (string)$c['grp'])), $groups)));
  db()->prepare('UPDATE contacts SET name=?, grp=?, note=? WHERE id=?')->execute([$name !== '' ? $name : $c['name'], implode(', ', $g), $c['note'] !== '' ? $c['note'] : $note, $c['id']]);
}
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
    $tbl = ['apps' => 'applications', 'msgs' => 'messages', 'vols' => 'volunteers', 'subs' => 'subscribers', 'contacts' => 'contacts'][$_POST['kind']] ?? '';
    if ($tbl) {
      make_backup(true);
      db()->prepare("DELETE FROM $tbl WHERE " . ($tbl === 'subscribers' ? 'rowid' : 'id') . "=?")->execute([(int)$_POST['del']]);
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
  if (isset($_POST['newarrival'])) { setting_set('arrival_key', bin2hex(random_bytes(12))); $_SESSION['flash'] = 'Napravljen je novi link za upitnik pre dolaska; stari više ne radi.'; header('Location: admin.php?tab=settings'); exit; }
  if (isset($_POST['newsurvey'])) { setting_set('survey_key', bin2hex(random_bytes(12))); $_SESSION['flash'] = 'Napravljen je novi link za anketu; stari više ne radi.'; header('Location: admin.php?tab=settings'); exit; }
  if (isset($_FILES['csv']) && isset($_POST['importcsv'])) {
    // Google Contacts / Outlook CSV: name, all e-mail columns, labels → groups, organisation and phone → note.
    $f = $_FILES['csv']['tmp_name'] ?? ''; $n = 0; $skip = 0;
    if ($f && is_uploaded_file($f) && ($fh = fopen($f, 'r'))) {
      $head = fgetcsv($fh, 0, ',', '"', '\\') ?: [];
      $head = array_map(fn($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$h))), $head);
      $col = fn($names) => array_values(array_filter(array_keys($head), fn($i) => in_array($head[$i], $names, true)));
      $emailCols = array_values(array_filter(array_keys($head), fn($i) => preg_match('/^e-?mail( address| \d+ - value)?$/', $head[$i])));
      [$fi, $mi, $li, $ni, $gi, $oi] = [$col(['first name','given name'])[0] ?? null, $col(['middle name','additional name'])[0] ?? null, $col(['last name','family name'])[0] ?? null, $col(['name','display name','full name'])[0] ?? null, $col(['labels','group membership','categories'])[0] ?? null, $col(['organization name','organization 1 - name','company'])[0] ?? null];
      $phCols = array_values(array_filter(array_keys($head), fn($i) => preg_match('/^(phone \d+ - value|mobile phone|primary phone)$/', $head[$i])));
      $grpExtra = trim(mb_substr((string)($_POST['grp'] ?? ''), 0, 60));
      while (($r = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
        $v = fn($i) => $i === null ? '' : trim((string)($r[$i] ?? ''));
        $emails = [];
        foreach ($emailCols as $i) foreach (preg_split('/\s*:::\s*/', $v($i)) as $e) { $e = strtolower(preg_replace('/^[\s"“”\']+|[\s"“”\']+$/u', '', $e)); if (filter_var($e, FILTER_VALIDATE_EMAIL)) $emails[] = $e; }
        if (!$emails) { $skip++; continue; }
        $name = trim(preg_replace('/\s+/', ' ', implode(' ', array_filter([$v($fi), $v($mi), $v($li)]))));
        if ($name === '') $name = $v($ni);
        $name = trim(preg_replace('/^[\s"“”_]+|[\s"“”_]+$/u', '', $name));
        if (str_contains($name, '@') || !preg_match('/\p{L}/u', $name)) $name = '';
        $g = array_filter(array_map('trim', preg_split('/\s*:::\s*/', $v($gi))), fn($x) => $x !== '' && $x[0] !== '*');
        if ($grpExtra !== '') $g[] = $grpExtra;
        $note = implode(' · ', array_filter(array_merge([$v($oi)], array_map(fn($i) => $v($i) ? 'tel. ' . $v($i) : '', $phCols))));
        foreach (array_unique($emails) as $e) { contact_save($name, $e, array_values(array_unique($g)), $note); $n++; }
      }
      fclose($fh);
    }
    $_SESSION['flash'] = $n ? "Uvezeno kontakata: $n." . ($skip ? " Preskočeno $skip redova bez adrese." : '') : 'U fajlu nije pronađena nijedna adresa. Izvezi kontakte kao CSV (Google ili Outlook format).';
    header('Location: admin.php?tab=contacts'); exit;
  }
  if (isset($_POST['newgrp'])) {
    $g = mb_substr(str_replace(',', ' ', trim((string)$_POST['newgrp'])), 0, 60);
    $L = json_decode(setting('contact_groups', '[]'), true) ?: [];
    if ($g !== '' && !in_array(mb_strtolower($g), array_map('mb_strtolower', $L), true)) { $L[] = $g; setting_set('contact_groups', json_encode(array_values($L), JSON_UNESCAPED_UNICODE)); }
    $_SESSION['flash'] = $g === '' ? 'Upiši naziv grupe.' : "Grupa „{$g}“ je spremna. Dodaj joj kontakte.";
    header('Location: admin.php?tab=contacts'); exit;
  }
  if (isset($_POST['delgrp'])) {
    $g = trim((string)$_POST['delgrp']); $n = 0;
    $L = array_values(array_filter(json_decode(setting('contact_groups', '[]'), true) ?: [], fn($x) => mb_strtolower($x) !== mb_strtolower($g)));
    setting_set('contact_groups', json_encode($L, JSON_UNESCAPED_UNICODE));
    $u = db()->prepare('UPDATE contacts SET grp=? WHERE id=?');
    foreach (db()->query('SELECT id, grp FROM contacts') as $c) {
      $list = array_values(array_filter(array_map('trim', explode(',', (string)$c['grp']))));
      $new = array_values(array_filter($list, fn($x) => mb_strtolower($x) !== mb_strtolower($g)));
      if ($new !== $list) { $u->execute([implode(', ', $new), $c['id']]); $n++; }
    }
    $_SESSION['flash'] = "Grupa „{$g}“ je obrisana. Kontakti su ostali ($n ih je bilo u njoj).";
    header('Location: admin.php?tab=contacts'); exit;
  }
  if (isset($_POST['grpact'], $_POST['grpname'], $_POST['ids'])) {
    $g = mb_substr(str_replace(',', ' ', trim((string)$_POST['grpname'])), 0, 60); $add = $_POST['grpact'] === 'add'; $n = 0;
    if ($g !== '') {
      $q = db()->prepare('SELECT grp FROM contacts WHERE id=?'); $u = db()->prepare('UPDATE contacts SET grp=? WHERE id=?');
      foreach (array_filter(array_map('intval', explode(',', (string)$_POST['ids']))) as $id) {
        $q->execute([$id]); $cur = $q->fetchColumn(); if ($cur === false) continue;
        $list = array_values(array_filter(array_map('trim', explode(',', (string)$cur))));
        $new = $add ? array_values(array_unique(array_merge($list, [$g]))) : array_values(array_filter($list, fn($x) => mb_strtolower($x) !== mb_strtolower($g)));
        if ($new !== $list) { $u->execute([implode(', ', $new), $id]); $n++; }
      }
    }
    $_SESSION['flash'] = $g === '' ? 'Upiši naziv grupe.' : ($add ? "Dodato u grupu „{$g}“: $n." : "Sklonjeno iz grupe „{$g}“: $n.");
    header('Location: admin.php?tab=contacts'); exit;
  }
  if (isset($_POST['addcontacts'])) {
    // One line per person: "Name <email>", "Name, email", or just an email. Existing addresses get the new name/group.
    $grp = trim(mb_substr((string)($_POST['grp'] ?? ''), 0, 60)); $note = trim(mb_substr((string)($_POST['note'] ?? ''), 0, 200));
    $n = 0;
    foreach (preg_split('/\r?\n|;/', (string)$_POST['addcontacts']) as $line) {
      if (!preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $line, $m)) continue;
      $e = strtolower($m[0]); if (!filter_var($e, FILTER_VALIDATE_EMAIL)) continue;
      $nm = trim(str_replace([$m[0], '<', '>', '"'], '', $line), " \t,;-:");
      contact_save($nm, $e, $grp === '' ? [] : [$grp], $note); $n++;
    }
    $_SESSION['flash'] = $n ? "Sačuvano kontakata: $n." : 'Nije pronađena nijedna adresa.';
    header('Location: admin.php?tab=contacts'); exit;
  }
  if (isset($_POST['importapps'])) {
    $grp = 'Polaznici ' . date('Y'); $n = 0;
    foreach (db()->query("SELECT name, email FROM applications WHERE status IN ('selected','deposit')") as $r) { contact_save((string)$r['name'], strtolower($r['email']), [$grp], ''); $n++; }
    $_SESSION['flash'] = "Dodato iz prijava: $n (grupa „{$grp}“).";
    header('Location: admin.php?tab=contacts'); exit;
  }
  if (isset($_POST['addsubs'])) {
    // Paste from Excel, Gmail or a list: any text; every valid address in it is added.
    preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', (string)$_POST['addsubs'], $m);
    $l = ($_POST['l'] ?? 'sr') === 'en' ? 'en' : 'sr'; $new = 0; $back = 0; $old = 0;
    $get = db()->prepare('SELECT unsub FROM subscribers WHERE email=?');
    $ins = db()->prepare('INSERT INTO subscribers(email,lang,created,token,unsub) VALUES(?,?,?,?,"")');
    foreach (array_unique(array_map('strtolower', $m[0])) as $e) {
      if (!filter_var($e, FILTER_VALIDATE_EMAIL)) continue;
      $get->execute([$e]); $u = $get->fetchColumn();
      if ($u === false) { $ins->execute([$e, $l, date('c'), bin2hex(random_bytes(16))]); $new++; }
      elseif ($u !== '') $back++;      // unsubscribed earlier: not added again
      else $old++;
    }
    $_SESSION['flash'] = "Na listu za obaveštenja dodato $new novih adresa ($l)." . ($old ? " Već na listi: $old." : '') . ($back ? " Nije dodato $back — te adrese su se ranije odjavile." : '');
    header('Location: admin.php?tab=news'); exit;
  }
  if (isset($_POST['news'], $_POST['c']) && isset(news_defaults()[$_POST['c']])) {
    $c = $_POST['c']; $l = ($_POST['l'] ?? 'sr') === 'en' ? 'en' : 'sr';
    require_once __DIR__ . '/mailer.php';
    if (!function_exists('flog')) { function flog($m){ @file_put_contents(__DIR__ . '/data/error.log', date('d.m.Y. H:i:s') . ' ' . $m . "\n", FILE_APPEND | LOCK_EX); } }
    $act = $_POST['news'];
    if ($act === 'save') {
      $v = [];
      foreach (['subject' => 200, 'title' => 200, 'body' => 4000, 'button' => 80] as $k => $max) $v[$k] = mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max);
      if ($v['subject'] === '' || $v['body'] === '') $_SESSION['flash'] = 'Naslov mejla i tekst ne mogu biti prazni.';
      else { setting_set("news_{$c}_{$l}", json_encode($v, JSON_UNESCAPED_UNICODE)); $_SESSION['flash'] = 'Tekst je sačuvan (' . strtoupper($l) . ').'; }
    } elseif ($act === 'reset') {
      db()->prepare('DELETE FROM settings WHERE k=?')->execute(["news_{$c}_{$l}"]); $_SESSION['flash'] = 'Vraćen je početni tekst (' . strtoupper($l) . ').';
    } elseif ($act === 'test') {
      $to = filter_var(trim((string)($_POST['to'] ?? '')), FILTER_VALIDATE_EMAIL);
      if (!$to) $_SESSION['flash'] = 'Upiši ispravnu adresu za probu.';
      else { [$sub, $txt, $html] = news_build($c, $l, str_repeat('0', 32));
        $ok = send_mail($to, '[PROBA] ' . $sub, $txt, $TO['newsletter'], $html);
        $_SESSION['flash'] = $ok ? "Proba ($l) poslata na $to." : 'Proba nije poslata — pogledaj dnevnik u Podešavanjima.'; }
    } elseif ($act === 'send') {
      @set_time_limit(180);
      // Not yet received this email; addresses that failed before come last, so new ones are not held up.
      $q = db()->prepare("SELECT s.email, s.lang, s.token FROM subscribers s LEFT JOIN news_sent n ON n.campaign=? AND n.email=s.email
        WHERE s.unsub='' AND IFNULL(n.ok,0)=0 ORDER BY (n.email IS NOT NULL), s.created LIMIT 20");
      $q->execute([$c]); $n = 0; $bad = 0;
      $mark = db()->prepare('INSERT OR REPLACE INTO news_sent(campaign,email,at,ok) VALUES(?,?,?,?)');
      foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        [$sub, $txt, $html] = news_build($c, $r['lang'] === 'en' ? 'en' : 'sr', $r['token']);
        $ok = send_mail($r['email'], $sub, $txt, $TO['newsletter'], $html, news_headers($r['token']));
        $mark->execute([$c, $r['email'], date('c'), $ok ? 1 : 0]); $ok ? $n++ : $bad++;
        usleep(300000);
      }
      $q = db()->prepare("SELECT COUNT(*) FROM subscribers WHERE unsub='' AND email NOT IN (SELECT email FROM news_sent WHERE campaign=? AND ok=1)"); $q->execute([$c]); $left = (int)$q->fetchColumn();
      flog("newsletter $c: sent $n, failed $bad, left $left");
      $_SESSION['flash'] = "„" . news_defaults()[$c]['name'] . "“: poslato $n"
        . ($bad ? ", nije poslato $bad. Slanje je zaustavljeno — proveri Podešavanja → Slanje mejla, pa klikni ponovo „Pošalji svima“ (ide samo onima koji ga još nisu dobili)."
               : ($left ? ", ostalo još $left — nastavlja se samo…" : ' — gotovo, poslato je svima.'));
      header('Location: admin.php?tab=news' . ($left && !$bad ? '&go=' . $c : '')); exit;
    }
    header('Location: admin.php?tab=news&c=' . $c . '&l=' . $l); exit;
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
if ($in && isset($_GET['preview']) && isset(news_defaults()[$_GET['preview']])) {
  [$sub, , $html] = news_build($_GET['preview'], ($_GET['l'] ?? 'sr') === 'en' ? 'en' : 'sr', str_repeat('0', 32));
  header('Content-Type: text/html; charset=utf-8'); exit($html);
}
if ($in && ($_GET['csv'] ?? '') === 'subscribers') {
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="oboafest-novosti-' . date('d-m-Y') . '.csv"');
  $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF"); fputcsv($out, ['email', 'jezik', 'prijavljen', 'odjavljen']);
  foreach (db()->query('SELECT * FROM subscribers ORDER BY created') as $r) fputcsv($out, [$r['email'], $r['lang'], fdate($r['created'], true), $r['unsub'] ? fdate($r['unsub'], true) : '']);
  exit;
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
<meta name="robots" content="noindex"><title>Oboa Fest — admin</title><link rel="icon" href="../img/logo-round-256.webp?v=2" type="image/webp"><link rel="apple-touch-icon" href="../img/logo-round.png?v=2">
<style>
:root{--red:#D1431A;--line:#E4E4E4;--mut:#666}
*{box-sizing:border-box}
body{font:15px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif;margin:0;background:#F5F5F5;color:#0A0A0A}
a{color:#C2410C}h1{font-size:24px;margin:0}h2{font-size:19px;margin:0}
.app{display:grid;grid-template-columns:230px minmax(0,1fr) 300px;grid-template-areas:"side main right";min-height:100vh}
.side{grid-area:side;background:#0A0A0A;color:#F5F5F5;padding:22px 14px;position:sticky;top:0;height:100vh;overflow:auto;display:flex;flex-direction:column;gap:18px}
.side .brand{font-size:16px;font-weight:700;padding:0 10px;display:flex;align-items:center;gap:10px}.side .brand img{width:40px;height:40px;flex:none}.side .brand small{display:block;font-weight:500;font-size:12px;color:#8A8A8A}
.llogo{display:block;width:96px;height:96px;margin:0 auto 10px;border-radius:50%;box-shadow:0 0 0 1px #E4E4E4}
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
.glist{list-style:none;margin:0 0 10px;padding:0}.glist li{display:flex;justify-content:space-between;align-items:center;padding:6px 0;border-bottom:1px solid var(--line);font-size:14px}.glist form{margin:0}
.cg{min-width:180px}.gch{display:inline-flex;align-items:center;gap:2px;background:#F0F0F0;border-radius:999px;padding:2px 4px 2px 10px;margin:0 4px 4px 0;font-size:13px}.gch button{border:0;background:none;color:#888;font-size:15px;line-height:1;padding:0 4px;cursor:pointer}.gch button:hover{color:#B3261E}.gadd{font-size:13px;padding:3px 6px;border:1px dashed #BDBDBD;border-radius:999px;background:#fff;color:#555;max-width:120px}
.addc summary{cursor:pointer;font-weight:700;font-size:16px}.addc[open] summary{margin-bottom:4px}
.seg{display:inline-flex;gap:4px;padding:4px;background:#E9E9E9;border-radius:999px;margin:0 0 14px}.seg a{padding:7px 14px;border-radius:999px;color:#333;text-decoration:none;font-weight:600;font-size:14px}.seg a span{opacity:.55;font-weight:500;margin-left:2px}.seg a.on{background:#fff;color:#0A0A0A;box-shadow:0 1px 2px rgba(0,0,0,.12)}
.cnf{gap:6px}.cnf a{font-size:13.5px;padding:6px 12px;border-radius:999px;background:#fff;border:1px solid var(--line);color:#111;text-decoration:none}.cnf{margin-top:16px!important}.cnf a.on{background:#0A0A0A;color:#fff;border-color:#0A0A0A}
.kpi{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;margin:0 0 14px}
.kpi div{background:#fff;border:1px solid var(--line);border-radius:12px;padding:14px 16px}.kpi b{display:block;font-size:26px;line-height:1.1}.kpi span{font-size:13px;color:var(--mut)}
.days{display:flex;align-items:flex-end;gap:3px;height:150px;margin-top:10px}.days>div{flex:1;height:150px;position:relative;padding:0;border:0;background:none}
.days i,.days u{position:absolute;bottom:0;border-radius:3px 3px 0 0}.days i{left:0;right:0;background:#0A0A0A}.days u{left:25%;right:25%;background:var(--red);opacity:.85}
.dl{display:flex;justify-content:space-between;font-size:12px;color:var(--mut);margin-top:6px}
.grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:14px}.grid2 .card{margin:0}
.hb{display:grid;grid-template-columns:110px 1fr 44px;align-items:center;gap:10px;font-size:14px;padding:3px 0}.hb span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.hb i{display:block;height:10px;border-radius:5px;background:var(--red);min-width:3px}.hb b{text-align:right;font-weight:600}
.news details{border-top:1px solid var(--line);padding:10px 0}.news summary{cursor:pointer;font-weight:600}
.nf{display:grid;gap:10px;margin-top:12px}.nf label{display:grid;gap:4px;font-size:13.5px;font-weight:600}.nf input,.nf textarea{width:100%;font:inherit;font-weight:400}
.nf .row{display:flex;gap:8px;flex-wrap:wrap;align-items:center}.nf .row input{flex:1 1 200px;width:auto}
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
<form class="login" method="post"><img class="llogo" src="../img/logo-round-256.webp?v=2" alt="" width="96" height="96"><h1 style="text-align:center;margin-bottom:6px">Oboa Fest admin</h1><label>Lozinka<input type="password" name="password" autofocus required></label><button>Uđi</button></form>

<?php else:
  $S = statuses();
  $SHORT = ['received' => 'Nove / primljene', 'selected' => 'Izabrani', 'deposit' => 'Potvrđeni', 'waitlist' => 'Lista čekanja', 'declined' => 'Nisu izabrani'];
  $ORDER = array_values(array_unique(array_merge(array_intersect(array_keys($SHORT), array_keys($S)), array_keys($S))));
  $apps = db()->query('SELECT * FROM applications ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
  $vols = db()->query('SELECT * FROM volunteers ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
  $msgs = []; try { $msgs = db()->query('SELECT * FROM messages ORDER BY id DESC LIMIT 300')->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
  $counts = array_count_values(array_column($apps, 'status'));
  $tab = in_array($_GET['tab'] ?? '', ['apps','msgs','news','contacts','vols','stats','settings'], true) ? $_GET['tab'] : 'apps';
  $subs = []; try { subscribers_import(); $subs = db()->query('SELECT rowid AS rid, * FROM subscribers ORDER BY created DESC')->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
  $active = array_values(array_filter($subs, fn($r) => $r['unsub'] === ''));
  $cons = []; try { $cons = db()->query('SELECT * FROM contacts ORDER BY (name=""), name COLLATE NOCASE, email')->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
  $grps = []; foreach ($cons as $c) foreach (explode(',', (string)$c['grp']) as $g) if (($g = trim($g)) !== '') $grps[$g] = ($grps[$g] ?? 0) + 1;
  foreach (json_decode(setting('contact_groups', '[]'), true) ?: [] as $g) if (!isset($grps[$g])) $grps[$g] = 0;
  ksort($grps, SORT_NATURAL | SORT_FLAG_CASE);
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
    'lang' => 'Jezik', 'topic' => 'Tema', 'accompanist' => 'Potreban korepetitor', 'days' => 'Dani', 'help' => 'Pomoć', 'skills' => 'Može da pomogne', 'availability' => 'Dostupnost'];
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
<aside class="side"><div class="brand"><img src="../img/logo-round-256.webp?v=2" alt="" width="40" height="40"><span>Oboa Fest<small>admin</small></span></div>
 <nav><?= $T('apps', 'Prijave', count($apps)) . $T('msgs', 'Poruke', count($msgs), $unsent > 0) . '<a href="?tab=contacts"' . (in_array($tab, ['contacts', 'news'], true) ? ' class="on"' : '') . '>Mejlovi<span class="n">' . count($cons) . '</span></a>' . $T('vols', 'Volonteri', count($vols)) . $T('stats', 'Posete') . $T('settings', 'Podešavanja', null, $bad) ?></nav>
 <?php if ($tab === 'apps') { ?><div><div class="lab">Status</div><div class="flt"><?= $filters ?></div></div><?php } ?>
 <a class="out" href="?logout">Odjava</a>
</aside>
<aside class="right">
 <?php if ($tab === 'apps') { ?>
 <div class="card"><h3>Pretraga</h3><form class="srch" method="get"><input type="hidden" name="tab" value="apps"><?php if ($st) echo '<input type="hidden" name="st" value="' . h($st) . '">'; ?>
  <input type="search" name="q" value="<?= h($q) ?>" placeholder="Ime, imejl, kod, zemlja…"><button class="ghost" type="submit">Traži</button></form></div>
 <div class="card pub<?= $pub ? ' on' : '' ?>" style="display:block"><h3>Lista izabranih na sajtu</h3>
  <p style="margin:0 0 10px"><b><?= $pub ? 'Objavljena' : 'Nije objavljena' ?></b> · <?= $nSel ?> polaznika<br><small>Ime i grad/zemlja polaznika sa statusom „Izabran/a“ ili „Mesto je potvrđena“, na strani Masterklas.</small></p>
  <form method="post"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="publish" value="<?= $pub ? '0' : '1' ?>">
   <button<?= $pub ? ' class="ghost"' : '' ?>><?= $pub ? 'Skloni listu' : 'Objavi listu' ?></button></form></div>
 <div class="card"><h3>Izvoz</h3><a class="btn2" href="?csv=applications">Preuzmi CSV (Excel)</a></div>
 <?php } elseif ($tab === 'vols') { ?>
 <div class="card"><h3>Izvoz</h3><a class="btn2" href="?csv=volunteers">Preuzmi CSV (Excel)</a></div>
 <?php } elseif ($tab === 'news') { ?>
 <div class="card"><h3>Lista</h3><p style="margin:0 0 4px"><b><?= count($active) ?></b> prijavljenih</p><p class="mut" style="margin:0 0 12px;font-size:14px"><?= count($subs) - count($active) ?> odjavljenih · SR <?= count(array_filter($active, fn($r) => $r['lang'] === 'sr')) ?> · EN <?= count(array_filter($active, fn($r) => $r['lang'] !== 'sr')) ?></p><a class="btn2" href="?csv=subscribers">Preuzmi CSV (Excel)</a></div>
 <div class="card"><h3>Kako radi</h3><p class="mut" style="margin:0;font-size:14px">Svako dobija mejl na jeziku na kom se prijavio. Šalje se po 20 adresa odjednom, pa se samo nastavlja dok ne stigne do svih; niko ne dobija isti mejl dvaput. Pre slanja pošalji probu sebi. U svakom mejlu je link za odjavu.</p></div>
 <?php } elseif ($tab === 'contacts') { ?>
 <div class="card"><h3>Izabrano: <span id="cnN">0</span></h3>
  <div style="display:grid;gap:8px"><a class="btn2" id="cnGm" href="#" target="_blank" rel="noopener" style="text-align:center">Otvori u Gmailu</a><a class="btn2" id="cnMail" href="#" style="text-align:center">Otvori u mejl aplikaciji</a><button class="ghost" type="button" id="cnCopy">Kopiraj adrese</button></div>
  <p class="mut" style="margin:10px 0 0;font-size:13px">Adrese idu u <b>Bcc</b>, pa primaoci ne vide jedni druge. Mejl pišeš i šalješ ti. Za više od ~40 adresa koristi „Kopiraj adrese“ i nalepi ih u Bcc.</p></div>
 <div class="card"><h3>Grupe</h3>
  <?php if ($grps): ?><ul class="glist"><?php foreach ($grps as $g => $k): ?><li><span><?= h($g) ?> <small class="mut"><?= $k ?></small></span><form method="post" onsubmit="return confirm('Obrisati grupu „<?= h($g) ?>“? Kontakti ostaju, samo se skida ova grupa.')"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="delgrp" value="<?= h($g) ?>"><button class="x" aria-label="Obriši grupu <?= h($g) ?>">Obriši</button></form></li><?php endforeach; ?></ul><?php else: ?><p class="mut" style="margin:0 0 10px;font-size:13px">Još nema grupa.</p><?php endif; ?>
  <form method="post" style="display:flex;gap:6px"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input name="newgrp" placeholder="Nova grupa" required style="flex:1;min-width:0"><button class="ghost">Dodaj</button></form>
  <p class="mut" style="margin:10px 0 0;font-size:13px">Kontakt dodaješ u grupu u njegovom redu (+ grupa). Za više njih odjednom: štikliraj ih, pa izaberi grupu ispod.</p>
  <form method="post" id="cnGrp" style="margin-top:8px;display:grid;gap:6px"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="ids" id="cnGrpIds"><select name="grpname" required><option value="">Izaberi grupu…</option><?php foreach (array_keys($grps) as $g) echo '<option>' . h($g) . '</option>'; ?></select><button class="ghost" name="grpact" value="add">Dodaj štiklirane u grupu</button><button class="ghost" name="grpact" value="rm">Skloni štiklirane iz grupe</button></form></div>
 <div class="card"><h3>Lista za obaveštenja</h3><p class="mut" style="margin:0 0 10px;font-size:13px">Dodaj izabrane na listu koja dobija mejl kad se otvore prijave. Samo one koji su na to pristali.</p>
  <form method="post" id="cnNews"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="addsubs" id="cnNewsList">
   <div style="display:grid;gap:8px"><select name="l"><option value="sr">šalji im na srpskom</option><option value="en">šalji im na engleskom</option></select><button class="ghost" type="submit">Dodaj na listu</button></div></form></div>
 <?php } elseif ($tab === 'stats') { ?>
 <div class="card"><h3>O brojkama</h3><p class="mut" style="margin:0;font-size:14px">Bez kolačića i bez IP adresa. „Posetioci“ su procena: ista osoba na dva uređaja broji se dvaput. Botovi i Lighthouse se ne broje.</p></div>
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
  $FN = ['contact' => 'Poruka', 'newsletter' => 'Lista za obaveštenja', 'survey' => 'Anketa mentora', 'arrival' => 'Pre dolaska']; ?>
 <div class="head"><h1>Poruke sa sajta</h1><span class="mut">Poslednjih <?= count($msgs) ?><?= $unsent ? ' · mejl timu nije poslat za ' . $unsent : '' ?></span></div>
 <?php if (!$msgs): ?><div class="card empty">Još nema poruka.</div><?php else: ?>
 <table><tr><th>Datum</th><th>Od</th><th>Poruka</th><th class="hide-s">Mejl timu</th></tr>
 <?php foreach ($msgs as $m): $d = json_decode($m['data'], true) ?: []; ?>
  <tr><td><small><?= h(fdate($m['created'], true)) ?></small><br><span class="pill"><?= h($FN[$m['form']] ?? $m['form']) ?></span></td>
   <td><b><?= h($m['name']) ?></b><br><a href="mailto:<?= h($m['email']) ?>?subject=<?= rawurlencode('Re: ' . ($d['topic'] ?? 'Oboa Fest')) ?>"><?= h($m['email']) ?></a></td>
   <td><?= !empty($d['topic']) ? '<b>' . h($d['topic']) . '</b><br>' : '' ?><?= !empty($d['accompanist']) ? 'Korepetitor: <b>' . h($d['accompanist'] === 'Yes' ? 'Da' : ($d['accompanist'] === 'No' ? 'Ne' : $d['accompanist'])) . '</b><br>' : '' ?><?= nl2br(h($d['message'] ?? '')) ?></td>
   <td class="hide-s"><?= $m['sent'] ? '<span class="pill s-selected">poslat</span>' : '<span class="pill" style="background:#FDE7E4;color:#B3261E">nije poslat</span>' ?><form class="del" method="post" onsubmit="return confirm('Obrisati trajno? Rezervna kopija se pravi automatski.')"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="kind" value="msgs"><input type="hidden" name="del" value="<?= (int)$m['id'] ?>"><input type="hidden" name="back" value="<?= h('tab=msgs') ?>"><button class="x" title="Obriši">Obriši</button></form></td></tr>
 <?php endforeach; ?></table><?php endif; ?>

<?php elseif ($tab === 'news'):
  $sentC = []; foreach (db()->query('SELECT campaign, SUM(ok=1) n, MAX(at) last, SUM(ok=0) bad FROM news_sent GROUP BY campaign') as $r) $sentC[$r['campaign']] = $r;
  $go = isset(news_defaults()[$_GET['go'] ?? '']) ? $_GET['go'] : ''; ?>
 <div class="head"><h1>Mejlovi</h1></div>
 <div class="seg"><a href="?tab=contacts">Adresar <span><?= count($cons) ?></span></a><a href="?tab=news" class="on">Lista za obaveštenja <span><?= count($active) ?></span></a></div>
 <p class="mut" style="margin:-4px 0 16px">Ljudi koji su na sajtu ostavili adresu da saznaju kad se otvore prijave. Njima ide jedan od dva gotova mejla, jednim klikom.</p>
 <?php if ($go): ?><form method="post" id="goOn" class="card"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="news" value="send"><input type="hidden" name="c" value="<?= h($go) ?>"><b>Slanje se nastavlja…</b> <span class="mut">Ne zatvaraj stranicu.</span> <a href="?tab=news">Zaustavi</a></form>
 <script>setTimeout(()=>document.getElementById("goOn").submit(),1500)</script><?php endif; ?>
 <?php foreach (news_defaults() as $c => $def): $sc = $sentC[$c] ?? null; ?>
 <div class="card set news"><h2><?= h($def['name']) ?></h2>
  <p class="mut" style="margin:0 0 12px"><?= $sc ? 'Dobilo ga je ' . (int)$sc['n'] . ' adresa, poslednje slanje ' . h(fdate($sc['last'], true)) . ((int)$sc['bad'] ? ' · nije stiglo do ' . (int)$sc['bad'] : '') : 'Još nije slat.' ?></p>
  <?php foreach (['sr' => 'Srpski', 'en' => 'English'] as $l => $ln): $t = news_text($c, $l); $own = setting("news_{$c}_{$l}") !== ''; ?>
  <details<?= (($_GET['c'] ?? '') === $c && ($_GET['l'] ?? '') === $l) ? ' open' : '' ?>><summary><?= $ln ?><?= $own ? ' <small class="mut">(izmenjen)</small>' : '' ?> — <?= h($t['subject']) ?></summary>
   <form method="post" class="nf"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="c" value="<?= h($c) ?>"><input type="hidden" name="l" value="<?= $l ?>">
    <label>Naslov mejla (subject)<input name="subject" value="<?= h($t['subject']) ?>" maxlength="200"></label>
    <label>Naslov u mejlu<input name="title" value="<?= h($t['title']) ?>" maxlength="200"></label>
    <label>Tekst <small class="mut">(prazan red = novi pasus)</small><textarea name="body" rows="7"><?= h($t['body']) ?></textarea></label>
    <label>Dugme <small class="mut">(vodi na <?= h(SITE_URL . $def['url']) ?>)</small><input name="button" value="<?= h($t['button']) ?>" maxlength="80"></label>
    <div class="row"><button name="news" value="save">Sačuvaj</button><a class="btn2" href="?preview=<?= h($c) ?>&l=<?= $l ?>" target="_blank" rel="noopener">Pregled</a><?php if ($own): ?><button class="ghost" name="news" value="reset" onclick="return confirm('Vratiti početni tekst?')">Vrati početni</button><?php endif; ?></div>
    <div class="row"><input type="email" name="to" placeholder="Tvoja adresa za probu" value="<?= h($TO['newsletter']) ?>"><button class="ghost" name="news" value="test">Pošalji probu</button></div>
   </form></details>
  <?php endforeach; ?>
  <form method="post" style="margin-top:14px" onsubmit="return confirm('Poslati „<?= h($def['name']) ?>“ na <?= count($active) ?> adresa? Ko ga je već dobio, neće ga dobiti ponovo.')"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="news" value="send"><input type="hidden" name="c" value="<?= h($c) ?>">
   <button<?= $active ? '' : ' disabled' ?>>Pošalji svima (<?= count($active) ?>)</button></form>
 </div>
 <?php endforeach; ?>
 <div class="card set news"><h2>Dodaj adrese na listu</h2>
  <p class="mut" style="margin:0 0 10px">Nalepi adrese u bilo kom obliku — kolona iz Excela, spisak iz Gmaila („Ime &lt;adresa&gt;“), odvojene zarezom ili u redovima. Dodaj samo ljude koji su pristali da dobijaju vesti festivala (npr. raniji polaznici, saradnici). Ko se odjavio, ne dodaje se ponovo.</p>
  <form method="post" class="nf"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
   <textarea name="addsubs" rows="5" required placeholder="ana@primer.com&#10;Marko Marković &lt;marko@primer.rs&gt;"></textarea>
   <div class="row"><select name="l"><option value="sr">šalji im na srpskom</option><option value="en">šalji im na engleskom</option></select><button>Dodaj na listu</button></div></form></div>
 <div class="head" style="margin-top:28px"><h2 style="margin:0">Prijavljeni</h2></div>
 <?php if (!$subs): ?><div class="card empty">Još niko nije prijavljen.</div><?php else: ?>
 <table><tr><th>Imejl</th><th>Jezik</th><th>Prijavljen</th><th></th></tr>
 <?php foreach ($subs as $r): ?>
  <tr<?= $r['unsub'] ? ' style="opacity:.5"' : '' ?>><td><?= h($r['email']) ?><?= $r['unsub'] ? ' <small>(odjavljen ' . h(fdate($r['unsub'])) . ')</small>' : '' ?></td><td><?= h(strtoupper($r['lang'])) ?></td><td><?= h(fdate($r['created'])) ?></td>
  <td><form class="del" method="post" onsubmit="return confirm('Obrisati adresu sa liste?')"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="kind" value="subs"><input type="hidden" name="del" value="<?= (int)$r['rid'] ?>"><input type="hidden" name="back" value="tab=news"><button class="x">Obriši</button></form></td></tr>
 <?php endforeach; ?></table><?php endif; ?>

<?php elseif ($tab === 'contacts'): ?>
 <div class="head"><h1>Mejlovi</h1></div>
 <div class="seg"><a href="?tab=contacts" class="on">Adresar <span><?= count($cons) ?></span></a><a href="?tab=news">Lista za obaveštenja <span><?= count($active) ?></span></a></div>
 <p class="mut" style="margin:-4px 0 16px">Tvoj adresar. Štikliraj kome pišeš, pa desno otvori mejl u Gmailu — adrese idu u Bcc.</p>
 <details class="card set addc"<?= $cons ? '' : ' open' ?>><summary>+ Dodaj kontakte</summary>
  <h3 style="margin:14px 0 6px">Upiši ili nalepi</h3>
  <p class="mut" style="margin:0 0 10px">Jedna osoba u redu: „Ime Prezime &lt;adresa&gt;“, „Ime Prezime, adresa“ ili samo adresa. Može i nalepljena kolona iz Excela ili spisak iz Gmaila.</p>
  <form method="post" class="nf"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
   <textarea name="addcontacts" rows="4" required placeholder="Ana Anić &lt;ana@primer.com&gt;&#10;Marko Marković, marko@primer.rs"></textarea>
   <div class="row"><input name="grp" list="cnGrps" placeholder="Grupa (npr. Mentori, Mediji, Partneri)" style="flex:1"><input name="note" placeholder="Napomena (nije obavezno)" style="flex:1"><button>Sačuvaj</button></div>
   <datalist id="cnGrps"><?php foreach (array_keys($grps) as $g) echo '<option value="' . h($g) . '">'; ?></datalist></form>
  <h3 style="margin:22px 0 6px">Uvezi iz fajla</h3>
  <p class="mut" style="margin:0 0 10px">CSV izvezen iz Google kontakata (contacts.google.com → Izvezi → Google CSV) ili iz Outlooka. Oznake (labels) iz Google-a postaju grupe, a firma i telefon idu u napomenu. Adrese koje već postoje se ne dupliraju.</p>
  <form method="post" enctype="multipart/form-data" class="nf"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
   <div class="row"><input type="file" name="csv" accept=".csv,text/csv" required style="flex:1"><input name="grp" list="cnGrps" placeholder="Dodaj im i grupu (nije obavezno)" style="flex:1"><button name="importcsv" value="1">Uvezi</button></div></form>
  <h3 style="margin:22px 0 6px">Iz prijava</h3><form method="post"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><span class="mut" style="font-size:14px;margin-right:10px">Izabrani polaznici masterklasa, u grupu „Polaznici <?= date('Y') ?>“.</span><button class="ghost" name="importapps" value="1">Dodaj polaznike</button></form>
 </details>
 <?php if (!$cons): ?><div class="card empty">Još nema kontakata.</div><?php else: ?>
 <div class="chips cnf" style="display:flex;flex-wrap:wrap;margin:22px 0 10px"><a href="#" class="on" data-g="">Svi (<?= count($cons) ?>)</a><?php foreach ($grps as $g => $k) echo '<a href="#" data-g="' . h($g) . '">' . h($g) . ' (' . $k . ')</a>'; ?></div>
 <table id="cnT"><tr><th style="width:34px"><input type="checkbox" id="cnAll" aria-label="Izaberi sve prikazane"></th><th>Ime i imejl</th><th>Grupa</th><th>Napomena</th><th></th></tr>
 <?php foreach ($cons as $c): ?>
  <tr data-g="<?= h('|' . implode('|', array_map('trim', explode(',', (string)$c['grp']))) . '|') ?>"><td><input type="checkbox" class="cn" data-id="<?= (int)$c['id'] ?>" value="<?= h($c['email']) ?>" data-n="<?= h($c['name']) ?>" aria-label="<?= h($c['name'] ?: $c['email']) ?>"></td><td><?= $c['name'] !== '' ? '<b>' . h($c['name']) . '</b><br>' : '' ?><?= h($c['email']) ?></td><td class="cg"><?php $cg = array_values(array_filter(array_map('trim', explode(',', (string)$c['grp'])))); foreach ($cg as $g): ?><span class="gch"><?= h($g) ?><button type="button" class="grm" data-id="<?= (int)$c['id'] ?>" data-g="<?= h($g) ?>" aria-label="Skloni iz grupe <?= h($g) ?>">×</button></span><?php endforeach; ?><?php $free = array_diff(array_keys($grps), $cg); if ($free): ?><select class="gadd" data-id="<?= (int)$c['id'] ?>" aria-label="Dodaj u grupu"><option value="">+ grupa</option><?php foreach ($free as $g) echo '<option>' . h($g) . '</option>'; ?></select><?php endif; ?></td><td><small><?= h($c['note']) ?></small></td>
  <td><form class="del" method="post" onsubmit="return confirm('Obrisati kontakt?')"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="kind" value="contacts"><input type="hidden" name="back" value="tab=contacts"><input type="hidden" name="del" value="<?= (int)$c['id'] ?>"><button class="x" aria-label="Obriši">×</button></form></td></tr>
 <?php endforeach; ?></table><?php endif; ?>
 <form method="post" id="rowGrp" hidden><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="ids"><input type="hidden" name="grpname"><input type="hidden" name="grpact"></form>
 <script>
 (()=>{const T=document.getElementById("cnT");if(!T)return;let g="";
  const rg=(id,grp,act)=>{const f=document.getElementById("rowGrp");f.ids.value=id;f.grpname.value=grp;f.grpact.value=act;f.submit()};
  T.addEventListener("click",e=>{const b=e.target.closest(".grm");if(b)rg(b.dataset.id,b.dataset.g,"rm")});
  T.addEventListener("change",e=>{if(e.target.classList.contains("gadd")&&e.target.value)rg(e.target.dataset.id,e.target.value,"add")});
  const rows=()=>[...T.querySelectorAll("tr[data-g]")],vis=()=>rows().filter(r=>!r.hidden),sel=()=>[...T.querySelectorAll(".cn:checked")];
  const upd=()=>{const s=sel(),em=s.map(i=>i.value).join(","),N=document.getElementById("cnN");N.textContent=s.length;
   const gm=document.getElementById("cnGm"),ml=document.getElementById("cnMail");
   gm.href=s.length?"https://mail.google.com/mail/?view=cm&fs=1&bcc="+encodeURIComponent(em):"#";ml.href=s.length?"mailto:?bcc="+encodeURIComponent(em):"#";
   [gm,ml].forEach(a=>a.style.opacity=s.length?1:.45);const v=vis();document.getElementById("cnAll").checked=v.length>0&&v.every(r=>r.querySelector(".cn").checked)};
  T.addEventListener("change",e=>{if(e.target.classList.contains("gadd"))return;if(e.target.id==="cnAll")vis().forEach(r=>r.querySelector(".cn").checked=e.target.checked);upd()});
  document.querySelector(".cnf").addEventListener("click",e=>{const a=e.target.closest("a");if(!a)return;e.preventDefault();g=a.dataset.g;
   document.querySelectorAll(".cnf a").forEach(x=>x.classList.toggle("on",x===a));rows().forEach(r=>r.hidden=g!==""&&!r.dataset.g.includes("|"+g+"|"));upd()});
  document.getElementById("cnGrp").addEventListener("submit",e=>{const s=sel();if(!s.length){e.preventDefault();alert("Prvo štikliraj kontakte.");return}document.getElementById("cnGrpIds").value=s.map(i=>i.dataset.id).join(",")});
  document.getElementById("cnNews").addEventListener("submit",e=>{const s=sel();if(!s.length){e.preventDefault();alert("Prvo štikliraj kontakte.");return}document.getElementById("cnNewsList").value=s.map(i=>i.value).join("\n")});
  ["cnGm","cnMail"].forEach(id=>document.getElementById(id).addEventListener("click",e=>{if(!sel().length){e.preventDefault();alert("Prvo štikliraj kontakte.")}}));
  document.getElementById("cnCopy").addEventListener("click",async e=>{const s=sel();if(!s.length)return;const t=s.map(i=>i.dataset.n?`${i.dataset.n} <${i.value}>`:i.value).join(", ");
   try{await navigator.clipboard.writeText(t);e.target.textContent="Kopirano ("+s.length+")"}catch(_){prompt("Kopiraj adrese:",t)}setTimeout(()=>e.target.textContent="Kopiraj adrese",2000)});
  upd()})();
 </script>
<?php elseif ($tab === 'stats'):
  $from = date('Y-m-d', strtotime('-29 days')); $wk = date('Y-m-d', strtotime('-6 days')); $today = date('Y-m-d');
  $V = []; $A = [];
  try {
    $q = db()->prepare('SELECT day, SUM(n) n FROM st_views WHERE day>=? GROUP BY day'); $q->execute([$from]); foreach ($q as $r) $V[$r['day']] = (int)$r['n'];
    $q = db()->prepare("SELECT day, n FROM st_attr WHERE k='visitors' AND day>=?"); $q->execute([$from]); foreach ($q as $r) $A[$r['day']] = (int)$r['n'];
    $top = function ($sql) use ($from) { $q = db()->prepare($sql); $q->execute([$from]); return $q->fetchAll(PDO::FETCH_NUM); };
    $pages = $top('SELECT page, SUM(n) s FROM st_views WHERE day>=? GROUP BY page ORDER BY s DESC');
    $langs = $top("SELECT v, SUM(n) s FROM st_attr WHERE k='lang' AND day>=? GROUP BY v ORDER BY s DESC");
    $devs  = $top("SELECT v, SUM(n) s FROM st_attr WHERE k='dev' AND day>=? GROUP BY v ORDER BY s DESC");
    $refs  = $top("SELECT v, SUM(n) s FROM st_attr WHERE k='ref' AND day>=? GROUP BY v ORDER BY s DESC LIMIT 12");
    $apps_ = $top("SELECT SUM(n) FROM st_attr WHERE k='app' AND day>=?")[0][0] ?? 0;
  } catch (Throwable $e) { $pages = $langs = $devs = $refs = []; $apps_ = 0; }
  $sum = fn($arr, $since) => array_sum(array_filter($arr, fn($d) => $d >= $since, ARRAY_FILTER_USE_KEY));
  $PN = ['home' => 'Naslovna', 'about' => 'O festivalu', 'program' => 'Program', 'archive' => 'Arhiva', 'award' => 'Nagrada', 'mentors' => 'Mentori', 'gallery' => 'Galerija', 'privacy' => 'Privatnost', 'belgrade' => 'Beograd', 'press' => 'Mediji', 'presskit' => 'Press kit', 'reviews' => 'Utisci', 'masterclass' => 'Masterklas', 'donate' => 'Podrži', 'partners' => 'Partneri', 'contact' => 'Kontakt'];
  $LN = ['sr' => 'srpski', 'en' => 'engleski', 'fr' => 'francuski', 'es' => 'španski', 'ru' => 'ruski', 'zh' => 'kineski', 'de' => 'nemački', 'sv' => 'švedski'];
  $max = max(array_merge([1], array_values($V)));
  $bars = function ($rows, $names = []) { $m = max(array_merge([1], array_map(fn($r) => (int)$r[1], $rows))); $o = '';
    foreach ($rows as $r) $o .= '<div class="hb"><span>' . h($names[$r[0]] ?? $r[0]) . '</span><i style="width:' . round(100 * $r[1] / $m) . '%"></i><b>' . (int)$r[1] . '</b></div>';
    return $o ?: '<p class="mut">Još nema podataka.</p>'; }; ?>
 <div class="head"><h1>Posete</h1><span class="mut">poslednjih 30 dana</span></div>
 <div class="kpi"><div><b><?= (int)($V[$today] ?? 0) ?></b><span>pregleda danas</span></div><div><b><?= $sum($V, $wk) ?></b><span>pregleda, 7 dana</span></div><div><b><?= $sum($V, $from) ?></b><span>pregleda, 30 dana</span></div><div><b><?= $sum($A, $from) ?></b><span>posetilaca, 30 dana</span></div><div><b><?= (int)$apps_ ?></b><span>iz instalirane aplikacije</span></div></div>
 <div class="card set"><h2>Po danima <small class="mut">(crno: pregledi, crveno: posetioci)</small></h2><div class="days">
 <?php for ($i = 29; $i >= 0; $i--): $d = date('Y-m-d', strtotime("-$i days")); $v = $V[$d] ?? 0; $a = $A[$d] ?? 0; ?>
  <div title="<?= h(fdate($d)) ?>: <?= $v ?> pregleda, <?= $a ?> posetilaca"><i style="height:<?= round(100 * $v / $max) ?>%"></i><u style="height:<?= round(100 * $a / $max) ?>%"></u></div>
 <?php endfor; ?></div><div class="dl"><span><?= h(fdate($from)) ?></span><span>danas</span></div></div>
 <div class="grid2">
  <div class="card set"><h2>Strane</h2><?= $bars($pages, $PN) ?></div>
  <div class="card set"><h2>Odakle dolaze</h2><?= $bars($refs) ?><p class="mut" style="font-size:13px;margin:8px 0 0">Ostali dolaze direktno, iz aplikacije ili sa linka u mejlu.</p></div>
  <div class="card set"><h2>Jezik sajta</h2><?= $bars($langs, $LN) ?></div>
  <div class="card set"><h2>Uređaj</h2><?= $bars($devs, ['mob' => 'telefon / tablet', 'desk' => 'računar']) ?></div>
 </div>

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
 <?php if (setting('survey_key') === '') setting_set('survey_key', bin2hex(random_bytes(12))); $surl = SITE_URL . 'mentor-feedback/?k=' . setting('survey_key'); ?>
 <div class="card set"><h2>Anketa za mentore</h2>
  <p class="mut" style="margin:0 0 10px">Kratak upitnik za gostujuće mentore (engleski, sa prelazom na srpski). Nije u meniju ni na Google-u; otvara se samo preko ovog linka. Odgovori stižu u <a href="?tab=msgs">Poruke</a> i mejlom timu.</p>
  <p style="margin:0 0 12px;word-break:break-all"><a href="<?= h($surl) ?>" target="_blank" rel="noopener"><?= h($surl) ?></a></p>
  <form method="post" onsubmit="return confirm('Napraviti novi link? Stari link prestaje da radi.')"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><button class="ghost" name="newsurvey" value="1">Napravi novi link</button></form>
 </div>
 <?php if (setting('arrival_key') === '') setting_set('arrival_key', bin2hex(random_bytes(12))); $aurl = SITE_URL . 'mentor-info/?k=' . setting('arrival_key'); ?>
 <div class="card set"><h2>Upitnik pre dolaska</h2>
  <p class="mut" style="margin:0 0 10px">Za mentore pre puta u Beograd: dolazak i odlazak, smeštaj, ishrana i alergije, program resitala, biografija, kontakt za hitan slučaj. Nije u meniju ni na Google-u; otvara se samo preko ovog linka. Odgovori stižu u <a href="?tab=msgs">Poruke</a> i mejlom timu. Mentorima piše da se podaci brišu posle festivala — obriši ih u Porukama kad se festival završi.</p>
  <p style="margin:0 0 12px;word-break:break-all"><a href="<?= h($aurl) ?>" target="_blank" rel="noopener"><?= h($aurl) ?></a></p>
  <form method="post" onsubmit="return confirm('Napraviti novi link? Stari link prestaje da radi.')"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><button class="ghost" name="newarrival" value="1">Napravi novi link</button></form>
 </div>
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
<nav class="bnav"><?= $B('apps', '♪', 'Prijave', count($apps)) . $B('msgs', '✎', 'Poruke', count($msgs) ?: null) . '<a href="?tab=contacts"' . (in_array($tab, ['contacts', 'news'], true) ? ' class="on"' : '') . '><b>✉</b>Mejlovi</a>' . $B('vols', '♥', 'Volont.') . $B('stats', '▦', 'Posete') . $B('settings', '⚙', 'Podeš.') ?></nav>
<?php endif; ?></body></html>
