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

$lines = [];
if ($code) $lines[] = 'Code: ' . $code;
foreach ($fields as $k => $v) $lines[] = ucfirst(str_replace('_',' ',$k)) . ': ' . $v;
$subject = 'Oboa Fest — ' . $form . ' — ' . preg_replace('/[\r\n]+/', ' ', $name);
$ok = send_mail($TO[$form], $subject, implode("\n", $lines), $email);

// Confirmation to the applicant, with the code for checking the status.
if ($code) {
  $msg = "Hvala na prijavi za masterklas Oboa Fest 10!\nThank you for applying to the Oboa Fest 10 masterclass!\n\n"
       . "Tvoj kod / Your code: $code\n\n"
       . "Status prijave možeš da proveriš ovde / Check your status here:\n" . SITE_URL . "#masterclass\n\n— Oboa Fest";
  send_mail($email, 'Oboa Fest — ' . $code, $msg, $TO['masterclass']);
}
if ($ok && $form === 'newsletter') {
  @file_put_contents(__DIR__ . '/data/newsletter.csv', date('c') . ',' . $email . "\n", FILE_APPEND | LOCK_EX);
}
flog(($ok ? 'email sent' : 'email not sent') . ' for form ' . $form . ($code ? ' (code ' . $code . ')' : ''));
$good = $ok || ($code !== null) || ($form === 'volunteer' && $stored);
http_response_code($good ? 200 : 500);
echo json_encode(['ok' => $good, 'code' => $code]);
