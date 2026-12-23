<?php
/* Oboa Fest — form handler for cPanel hosting.
   In index.html set: const FORM_ENDPOINT = "forms/submit.php";  */
require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
require __DIR__ . '/mailer.php';

header('Content-Type: application/json; charset=utf-8');
function flog($m){ @file_put_contents(__DIR__ . '/data/error.log', date('c') . ' ' . $m . "\n", FILE_APPEND | LOCK_EX); }
if (!function_exists('mb_substr')) { function mb_substr($s, $a, $l = null) { return $l === null ? substr($s, $a) : substr($s, $a, $l); } }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('{"ok":false}'); }
if (!empty($_POST['website'])) { exit('{"ok":true}'); }           // honeypot
$form = $_POST['form'] ?? '';
if (!isset($TO[$form])) { http_response_code(400); exit('{"ok":false}'); }

$email = filter_var($_POST['email'] ?? '', FILTER_VALIDATE_EMAIL);
if (!$email) { http_response_code(422); exit('{"ok":false,"error":"email"}'); }

$skip = ['form','_subject','website'];
$fields = [];
foreach ($_POST as $k => $v) {
  if (in_array($k, $skip, true)) continue;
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
  }
} catch (Throwable $e) { $code = null; flog('db: ' . $e->getMessage()); }
$stored = $code !== null || $form === 'volunteer';

// Copy masterclass applications into the team app (server to server, so no CORS is needed).
// The browser also tries the same; the team app ignores the second copy (same email).
if ($code && $form === 'masterclass') {
  $timUrl = defined('TIM_APPLY_URL') ? TIM_APPLY_URL : 'https://tim.oboafest.com/apply.php';
  if ($timUrl !== '' && function_exists('curl_init')) {
    $age = '';
    if (!empty($fields['dob']) && ($b = date_create($fields['dob']))) $age = (string) $b->diff(new DateTime())->y;
    $note = array_filter(['Kod sa sajta: ' . $code,
      !empty($fields['role']) ? 'Učešće: ' . $fields['role'] : '', !empty($fields['level']) ? 'Nivo: ' . $fields['level'] : '',
      !empty($fields['school']) ? 'Škola: ' . $fields['school'] : '', !empty($fields['teacher']) ? 'Profesor: ' . $fields['teacher'] : '',
      !empty($fields['dob']) ? 'Datum rođenja: ' . $fields['dob'] : '', $fields['message'] ?? '']);
    $payload = json_encode(['name' => $name, 'email' => $email, 'phone' => $fields['phone'] ?? '', 'instrument' => 'oboa',
      'repertoire' => $fields['repertoire'] ?? '', 'age' => $age, 'country' => $fields['country'] ?? '',
      'message' => implode("\n", $note), 'consent' => '1', 'ts' => (int) (microtime(true) * 1000) - 60000, 'website' => ''], JSON_UNESCAPED_UNICODE);
    $c = curl_init($timUrl);
    curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 4, CURLOPT_CONNECTTIMEOUT => 3,
      CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'X-Forwarded-For: ' . ($_SERVER['REMOTE_ADDR'] ?? '')]]);
    $r = curl_exec($c); $hc = curl_getinfo($c, CURLINFO_HTTP_CODE); curl_close($c);
    $j = $r ? json_decode($r, true) : null;
    flog('team app: ' . (!empty($j['ok']) ? 'added' : 'not added (' . $hc . ') ' . mb_substr((string) ($j['error'] ?? $j['message'] ?? $r), 0, 160)) . ' (code ' . $code . ')');
  }
}

$lines = [];
if ($code) $lines[] = 'Code: ' . $code;
foreach ($fields as $k => $v) $lines[] = ucfirst(str_replace('_',' ',$k)) . ': ' . $v;
$subject = 'Oboa Fest — ' . $form . ' — ' . preg_replace('/[\r\n]+/', ' ', $name);
$ok = send_mail($TO[$form], $subject, implode("\n", $lines), $email);

// Confirmation to the applicant, with the code for checking the status.
if ($code) {
  $first = trim(explode(' ', $name)[0]);
  $msg = "Zdravo $first,\n\n"
       . "hvala na prijavi za masterklas Oboa Fest 10 (Beograd, 28. jun – 1. jul 2027).\n"
       . "Tvoja prijava je primljena. Kod prijave: $code\n\n"
       . "Status prijave možeš da proveriš na strani Masterklas, unosom ovog koda i imejla:\n" . SITE_URL . "?status=" . $code . "#masterclass\n\n"
       . "Za sva pitanja odgovori na ovaj mejl ili piši na " . $TO['masterclass'] . ".\n\n"
       . "Pozdrav,\nOboa Fest tim\n\n"
       . "---\n\n"
       . "Hello $first,\n\n"
       . "thank you for applying to the Oboa Fest 10 masterclass (Belgrade, 28 June – 1 July 2027).\n"
       . "Your application has been received. Application code: $code\n\n"
       . "You can check its status on the Masterclass page with this code and your email:\n" . SITE_URL . "?status=" . $code . "#masterclass\n\n"
       . "Questions? Reply to this email or write to " . $TO['masterclass'] . ".\n\n"
       . "Best regards,\nThe Oboa Fest team\n";
  $cok = send_mail($email, 'Oboa Fest — ' . $code, $msg, $TO['masterclass']);
  flog(($cok ? 'confirmation sent' : 'confirmation NOT sent') . ' to applicant (code ' . $code . ')');
}
if ($ok && $form === 'newsletter') {
  @file_put_contents(__DIR__ . '/data/newsletter.csv', date('c') . ',' . $email . "\n", FILE_APPEND | LOCK_EX);
}
flog(($ok ? 'notification sent' : 'notification NOT sent') . ' for form ' . $form . ($code ? ' (code ' . $code . ')' : ''));
$good = $ok || ($code !== null) || ($form === 'volunteer' && $stored);
http_response_code($good ? 200 : 500);
echo json_encode(['ok' => $good, 'code' => $code]);
