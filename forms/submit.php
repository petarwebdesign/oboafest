<?php
/* Oboa Fest — form handler for cPanel hosting.
   In index.html set: const FORM_ENDPOINT = "forms/submit.php";  */
require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/email_tpl.php';

header('Content-Type: application/json; charset=utf-8');
function flog($m){ @file_put_contents(__DIR__ . '/data/error.log', date('d.m.Y. H:i:s') . ' ' . $m . "\n", FILE_APPEND | LOCK_EX); }
if (!function_exists('mb_substr')) { function mb_substr($s, $a, $l = null) { return $l === null ? substr($s, $a) : substr($s, $a, $l); } }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('{"ok":false}'); }
if (!empty($_POST['website'])) { exit('{"ok":true}'); }           // honeypot
$form = $_POST['form'] ?? '';
if (!isset($TO[$form])) { http_response_code(400); exit('{"ok":false}'); }
if (!rate_ok('submit', 8, 600)) { http_response_code(429); flog('rate limit: too many submissions from one address'); exit('{"ok":false,"error":"rate"}'); }

$email = filter_var($_POST['email'] ?? '', FILTER_VALIDATE_EMAIL);
if (!$email) { http_response_code(422); exit('{"ok":false,"error":"email"}'); }

$skip = ['form','_subject','website'];
$fields = [];
foreach ($_POST as $k => $v) {
  if (in_array($k, $skip, true) || !preg_match('/^[a-z_]{1,32}$/', (string) $k) || count($fields) >= 40) continue;
  $fields[$k] = trim(mb_substr(is_array($v) ? implode(', ', $v) : (string)$v, 0, 5000));
}
$name = $fields['name'] ?? $email;
$now  = date('c');
$code = null;

// Store applications and volunteers so organisers can manage them in admin.php.
try {
  if ($form === 'masterclass') {
    $code = new_code();
    db()->prepare('INSERT INTO applications(code,email,name,data,created,updated) VALUES(?,?,?,?,?,?)')
        ->execute([$code, $email, $name, json_encode($fields, JSON_UNESCAPED_UNICODE), $now, $now]);
  } elseif ($form === 'volunteer') {
    db()->prepare('INSERT INTO volunteers(email,name,data,created) VALUES(?,?,?,?)')
        ->execute([$email, $name, json_encode($fields, JSON_UNESCAPED_UNICODE), $now]);
    $stored = true;
  } else {
    db()->prepare('INSERT INTO messages(form,email,name,data,created) VALUES(?,?,?,?,?)')
        ->execute([$form, $email, $name, json_encode($fields, JSON_UNESCAPED_UNICODE), $now]);
    $msgId = (int) db()->lastInsertId();
    $stored = true;
  }
} catch (Throwable $e) { if ($form === 'masterclass') $code = null; flog('db: ' . $e->getMessage()); }
$stored = ($stored ?? false) || $code !== null;
if ($form === 'newsletter') { try { subscribe($email, $fields['lang'] ?? 'sr'); } catch (Throwable $e) { flog('subscribe: ' . $e->getMessage()); } }
if ($form === 'newsletter') @file_put_contents(__DIR__ . '/data/newsletter.csv', date('c') . ',' . $email . "\n", FILE_APPEND | LOCK_EX);

// Saved safely: answer the visitor right away; emails and the team-app copy continue in the background.
$early = false;
if ($stored) { respond_early(json_encode(['ok' => true, 'code' => $code])); $early = true; }

// Copy masterclass applications into the team app (server to server, so no CORS is needed).
// The browser also tries the same; the team app ignores the second copy (same email).
if ($code && $form === 'masterclass') {
  $timUrl = defined('TIM_APPLY_URL') ? TIM_APPLY_URL : 'https://tim.oboafest.com/apply.php';
  if ($timUrl !== '' && function_exists('curl_init')) {
    $age = '';
    if (!empty($fields['dob']) && ($b = date_create($fields['dob']))) $age = (string) $b->diff(new DateTime())->y;
    $note = array_filter(['Kod sa sajta: ' . $code,
      !empty($fields['role']) ? 'Učešće: ' . $fields['role'] : '', !empty($fields['level']) ? 'Nivo: ' . $fields['level'] : '',
      !empty($fields['teacher']) ? 'Profesor: ' . $fields['teacher'] : '',
      !empty($fields['dob']) ? 'Datum rođenja: ' . fdate($fields['dob']) : '', !empty($fields['accompanist']) ? 'Korepetitor: ' . $fields['accompanist'] : '', $fields['message'] ?? '']);
    $payload = json_encode(['name' => $name, 'email' => $email, 'phone' => $fields['phone'] ?? '', 'instrument' => 'oboa',
      'repertoire' => $fields['repertoire'] ?? '', 'age' => $age,
      'school' => trim(($fields['school'] ?? '') . (!empty($fields['teacher']) ? ', ' . $fields['teacher'] : ''), ', '), 'country' => $fields['country'] ?? '',
      'message' => implode("\n", $note), 'consent' => '1', 'ts' => (int) (microtime(true) * 1000) - 60000, 'website' => ''], JSON_UNESCAPED_UNICODE);
    $c = curl_init($timUrl);
    curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 4, CURLOPT_CONNECTTIMEOUT => 3,
      CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'X-Forwarded-For: ' . ($_SERVER['REMOTE_ADDR'] ?? '')]]);
    $r = curl_exec($c); $hc = curl_getinfo($c, CURLINFO_HTTP_CODE); curl_close($c);
    $j = $r ? json_decode($r, true) : null;
    flog('team app: ' . (!empty($j['ok']) ? 'added' : 'not added (' . $hc . ') ' . mb_substr((string) ($j['error'] ?? $j['message'] ?? $r), 0, 160)) . ' (code ' . $code . ')');
  }
}

$elang = (($_POST['lang'] ?? 'sr') === 'sr') ? 'sr' : 'en';
$LABELS = ['name' => 'Ime i prezime', 'email' => 'Imejl', 'phone' => 'Telefon', 'country' => 'Zemlja / grad', 'dob' => 'Datum rođenja',
  'level' => 'Nivo', 'role' => 'Učešće', 'school' => 'Škola / fakultet', 'teacher' => 'Profesor', 'repertoire' => 'Repertoar',
  'message' => 'Poruka', 'topic' => 'Tema', 'accompanist' => 'Potreban korepetitor', 'subject' => 'Naslov', 'skills' => 'Može da pomogne', 'availability' => 'Dostupnost'];
$FORMNAME = ['masterclass' => 'Nova prijava za masterklas', 'contact' => 'Nova poruka sa sajta', 'newsletter' => 'Nova prijava na novosti', 'volunteer' => 'Novi volonter'];
$skip = ['lang', 'consent', '_subject', 'website', 'form'];

// 1) Notification to the team
$lines = []; $rows = [];
if ($code) { $lines[] = 'Kod: ' . $code; $rows['Kod'] = $code; }
foreach ($fields as $k => $v) {
  if (in_array($k, $skip, true) || $v === '') continue;
  $lab = $LABELS[$k] ?? ucfirst(str_replace('_', ' ', $k));
  if ($k === 'dob') $v = fdate($v);
  $lines[] = $lab . ': ' . $v; $rows[$lab] = $v;
}
$subject = 'Oboa Fest — ' . ($FORMNAME[$form] ?? $form) . ' — ' . preg_replace('/[\r\n]+/', ' ', $name);
$adminUrl = SITE_URL . 'forms/admin.php';
$nhtml = email_layout(($FORMNAME[$form] ?? $form) . ': ' . $name,
  email_h1($FORMNAME[$form] ?? 'Nova poruka')
  . email_p('Stiglo je preko sajta ' . e_h(date('d.m.Y. \u H:i')) . '. Odgovori direktno na ovaj mejl da pišeš pošiljaocu.', true)
  . email_rows($rows)
  . ($code ? email_button($adminUrl, 'Otvori u adminu') : ''), 'sr');
$ok = send_mail($TO[$form], $subject, implode("\n", $lines), $email, $nhtml);

// 2) Confirmation to the applicant, with the code for checking the status
if ($code) {
  $first = trim(explode(' ', $name)[0]);
  $statusUrl = SITE_URL . 'masterclass/?status=' . $code;
  if ($elang === 'sr') {
    $subj2 = 'Prijava za masterklas je primljena — ' . $code;
    $txt = "Zdravo $first,\n\nhvala na prijavi za masterklas Oboa Fest 10 (Beograd, 28. jun – 1. jul 2027).\n"
         . "Tvoja prijava je primljena. Kod prijave: $code\n\nStatus prijave proveravaš ovde (kod je već upisan):\n$statusUrl\n\n"
         . "Za sva pitanja odgovori na ovaj mejl.\n\nPozdrav,\nOboa Fest tim\n";
    $html = email_layout("Kod prijave: $code — sačuvaj ga za proveru statusa.",
      email_h1('Prijava je primljena')
      . email_p('Zdravo ' . e_h($first) . ',')
      . email_p('hvala na prijavi za <b>masterklas Oboa Fest 10</b>, Beograd, 28. jun – 1. jul 2027. Javićemo ti se čim izaberemo polaznike.')
      . email_code('Kod prijave', $code)
      . email_p('Sa ovim kodom i svojim imejlom proveravaš status prijave na sajtu.')
      . email_button($statusUrl, 'Proveri status prijave')
      . email_p('Imaš pitanje? Samo odgovori na ovaj mejl.', true)
      . email_p('Pozdrav,<br><b>Oboa Fest tim</b>'), 'sr');
  } else {
    $subj2 = 'Your masterclass application has been received — ' . $code;
    $txt = "Hello $first,\n\nthank you for applying to the Oboa Fest 10 masterclass (Belgrade, 28 June – 1 July 2027).\n"
         . "Your application has been received. Application code: $code\n\nCheck your status here (the code is already filled in):\n$statusUrl\n\n"
         . "Questions? Just reply to this email.\n\nBest regards,\nThe Oboa Fest team\n";
    $html = email_layout("Application code: $code — keep it to check your status.",
      email_h1('Application received')
      . email_p('Hello ' . e_h($first) . ',')
      . email_p('thank you for applying to the <b>Oboa Fest 10 masterclass</b>, Belgrade, 28 June – 1 July 2027. We will be in touch as soon as participants are selected.')
      . email_code('Application code', $code)
      . email_p('Use this code and your email to check the status of your application on the website.')
      . email_button($statusUrl, 'Check application status')
      . email_p('Any questions? Just reply to this email.', true)
      . email_p('Best regards,<br><b>The Oboa Fest team</b>'), 'en');
  }
  $cok = send_mail($email, $subj2, $txt, $TO['masterclass'], $html);
  flog(($cok ? 'confirmation sent' : 'confirmation NOT sent') . ' to applicant (code ' . $code . ')');
}
if ($ok && !empty($msgId)) { try { db()->prepare('UPDATE messages SET sent=1 WHERE id=?')->execute([$msgId]); } catch (Throwable $e) {} }
flog(($ok ? 'notification sent' : 'notification NOT sent') . ' for form ' . $form . ($code ? ' (code ' . $code . ')' : ''));
if ($early) exit;
$good = $ok || ($code !== null) || $stored;
http_response_code($good ? 200 : 500);
echo json_encode(['ok' => $good, 'code' => $code]);
