<?php
/* Oboa Fest — unsubscribe from the newsletter.
   The link in the email opens a page with one button (so mail scanners that open links don't unsubscribe anyone);
   mail apps' own "Unsubscribe" button posts here directly (List-Unsubscribe-Post). */
require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
function u_h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

$t = preg_replace('/[^a-f0-9]/', '', (string) ($_GET['t'] ?? $_POST['t'] ?? ''));
$row = null;
if (strlen($t) === 32) { $q = db()->prepare('SELECT * FROM subscribers WHERE token=?'); $q->execute([$t]); $row = $q->fetch(PDO::FETCH_ASSOC) ?: null; }
$sr = ($row['lang'] ?? 'sr') === 'sr';
$done = false;
if ($row && $_SERVER['REQUEST_METHOD'] === 'POST') {
  if (($row['unsub'] ?? '') === '') db()->prepare('UPDATE subscribers SET unsub=? WHERE token=?')->execute([date('c'), $t]);
  $done = true;
  if (!isset($_POST['page'])) { http_response_code(200); exit('OK'); }   // one-click from the mail app
}
$already = $row && ($row['unsub'] ?? '') !== '' && !$done;
$L = $sr
  ? ['title' => 'Odjava sa novosti', 'ask' => 'Da li želiš da više ne dobijaš mejlove Oboa Festa na adresu', 'btn' => 'Odjavi me', 'ok' => 'Odjavljen/a si. Više ti nećemo slati novosti.', 'was' => 'Ova adresa je već odjavljena.', 'bad' => 'Link za odjavu nije ispravan. Piši nam na', 'home' => 'Na sajt Oboa Festa']
  : ['title' => 'Unsubscribe', 'ask' => 'Stop receiving Oboa Fest emails at', 'btn' => 'Unsubscribe', 'ok' => 'You are unsubscribed. We will not send you any more news.', 'was' => 'This address is already unsubscribed.', 'bad' => 'This unsubscribe link is not valid. Write to us at', 'home' => 'Go to the Oboa Fest website'];
?><!DOCTYPE html><html lang="<?= $sr ? 'sr' : 'en' ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= u_h($L['title']) ?> — Oboa Fest</title>
<style>body{margin:0;font:16px/1.6 -apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;background:#F4F4F4;color:#111}
main{max-width:460px;margin:12vh auto;padding:32px;background:#fff;border:1px solid #E6E6E6;border-radius:16px}
h1{font-size:24px;margin:0 0 12px}button{font:inherit;font-weight:700;background:#D1431A;color:#fff;border:0;border-radius:999px;padding:12px 24px;cursor:pointer}
a{color:#111}.m{color:#6B6B6B;font-size:14px;margin-top:24px}</style></head><body><main>
<h1><?= u_h($L['title']) ?></h1>
<?php if (!$row): ?>
 <p><?= u_h($L['bad']) ?> <a href="mailto:<?= u_h($TO['newsletter']) ?>"><?= u_h($TO['newsletter']) ?></a>.</p>
<?php elseif ($done): ?>
 <p><?= u_h($L['ok']) ?></p>
<?php elseif ($already): ?>
 <p><?= u_h($L['was']) ?></p>
<?php else: ?>
 <p><?= u_h($L['ask']) ?> <b><?= u_h($row['email']) ?></b>?</p>
 <form method="post"><input type="hidden" name="t" value="<?= u_h($t) ?>"><input type="hidden" name="page" value="1"><button><?= u_h($L['btn']) ?></button></form>
<?php endif; ?>
<p class="m"><a href="<?= u_h(SITE_URL) ?>"><?= u_h($L['home']) ?></a></p>
</main></body></html>
