<?php
/* Oboa Fest — short feedback survey for guest mentors.
   Not linked anywhere on the site and not indexed: it opens only with the secret key from admin
   (Podešavanja → Anketa za mentore), e.g. https://oboafest.com/mentor-feedback/?k=KEY
   Answers are saved in the messages table (form = "survey"), shown in admin → Poruke, and mailed to the team. */
require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/email_tpl.php';
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
function flog($m) { @file_put_contents(__DIR__ . '/data/error.log', date('d.m.Y. H:i:s') . ' ' . $m . "\n", FILE_APPEND | LOCK_EX); }
function s_h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

$key = setting('survey_key');
$k = (string) ($_GET['k'] ?? $_POST['k'] ?? '');
$ok = $key !== '' && hash_equals($key, $k);
$sr = ($_GET['l'] ?? $_POST['l'] ?? '') === 'sr';
$L = $sr ? [
  'title' => 'Utisci mentora', 'lead' => 'Hvala što ste bili sa nama. Upitnik traje oko tri minuta i pomaže nam da sledeći Oboa Fest bude još bolji.',
  'name' => 'Ime i prezime', 'email' => 'Imejl (nije obavezno)', 'year' => 'Izdanje', 'overall' => 'Kako biste ocenili Oboa Fest u celini?',
  'rate' => 'Ocenite (1 = slabo, 5 = odlično)', 'q' => ['org' => 'Organizacija i komunikacija pre festivala', 'level' => 'Nivo i pripremljenost polaznika', 'hall' => 'Sala i prostorije za vežbanje', 'travel' => 'Put i smeštaj', 'host' => 'Gostoprimstvo i atmosfera'],
  'best' => 'Šta vam se najviše dopalo?', 'improve' => 'Šta bi trebalo da poboljšamo?', 'back' => 'Da li biste ponovo došli ili preporučili Oboa Fest kolegi?', 'yes' => 'Da', 'maybe' => 'Možda', 'no' => 'Ne',
  'quote' => 'Nekoliko reči koje smemo da objavimo na sajtu (nije obavezno)', 'consent' => 'Slažem se da Oboa Fest objavi ovaj citat uz moje ime i ulogu.',
  'send' => 'Pošalji', 'thanks' => 'Hvala!', 'thanksT' => 'Vaši odgovori su stigli do tima festivala.', 'bad' => 'Ovaj link nije ispravan ili je istekao. Pišite nam na', 'err' => 'Upišite ime i dajte ukupnu ocenu.', 'busy' => 'Previše pokušaja. Probajte ponovo za nekoliko minuta.', 'lang' => 'English', 'privacy' => 'Odgovori se čuvaju samo za tim festivala. Citat se objavljuje samo uz vašu saglasnost.'
] : [
  'title' => 'Mentor feedback', 'lead' => 'Thank you for being with us. This takes about three minutes and helps us make the next Oboa Fest even better.',
  'name' => 'Your name', 'email' => 'Email (optional)', 'year' => 'Edition', 'overall' => 'Overall, how was Oboa Fest for you?',
  'rate' => 'Please rate (1 = poor, 5 = excellent)', 'q' => ['org' => 'Organisation and communication before the festival', 'level' => 'Level and preparation of the participants', 'hall' => 'Hall and practice rooms', 'travel' => 'Travel and accommodation', 'host' => 'Hospitality and atmosphere'],
  'best' => 'What did you like most?', 'improve' => 'What should we improve?', 'back' => 'Would you come back, or recommend Oboa Fest to a colleague?', 'yes' => 'Yes', 'maybe' => 'Maybe', 'no' => 'No',
  'quote' => 'A few words we may quote on our website (optional)', 'consent' => 'Oboa Fest may publish this quote with my name and role.',
  'send' => 'Send', 'thanks' => 'Thank you!', 'thanksT' => 'Your answers have reached the festival team.', 'bad' => 'This link is not valid or has expired. Please write to us at', 'err' => 'Please enter your name and give an overall rating.', 'busy' => 'Too many attempts. Please try again in a few minutes.', 'lang' => 'Srpski', 'privacy' => 'Answers are kept for the festival team only. A quote is published only with your consent.'
];
$years = range((int) date('Y') + 1, 2018);
$state = $ok ? 'form' : 'bad';
$err = '';
$v = ['name' => '', 'email' => '', 'year' => (string) ((int) date('n') >= 7 ? date('Y') : (int) date('Y') - 1), 'overall' => '', 'best' => '', 'improve' => '', 'back' => '', 'quote' => '', 'consent' => ''];
foreach ($L['q'] as $qk => $_) $v[$qk] = '';

if ($ok && $_SERVER['REQUEST_METHOD'] === 'POST') {
  foreach ($v as $f => $_) $v[$f] = trim(mb_substr((string) ($_POST[$f] ?? ''), 0, 3000));
  $v['consent'] = !empty($_POST['consent']) ? '1' : '';
  $rating = fn($x) => in_array($x, ['1', '2', '3', '4', '5'], true) ? $x : '';
  $v['overall'] = $rating($v['overall']); foreach ($L['q'] as $qk => $_) $v[$qk] = $rating($v[$qk]);
  if (!in_array($v['back'], ['yes', 'maybe', 'no'], true)) $v['back'] = '';
  if (!in_array((int) $v['year'], $years, true)) $v['year'] = '';
  if ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $v['email'] = '';
  if (($_POST['website'] ?? '') !== '') { $state = 'done'; }                       // honeypot: pretend success
  elseif (!rate_ok('survey', 5, 900)) { $err = $L['busy']; }
  elseif ($v['name'] === '' || $v['overall'] === '') { $err = $L['err']; }
  else {
    $EN = ['org' => 'Organizacija i komunikacija', 'level' => 'Nivo polaznika', 'hall' => 'Sala i prostorije', 'travel' => 'Put i smeštaj', 'host' => 'Gostoprimstvo i atmosfera'];
    $BK = ['yes' => 'Da', 'maybe' => 'Možda', 'no' => 'Ne', '' => '—'];
    $rows = ['Mentor' => $v['name'], 'Izdanje' => $v['year'] ?: '—', 'Ukupna ocena' => $v['overall'] . ' / 5'];
    foreach ($EN as $qk => $lab) $rows[$lab] = $v[$qk] !== '' ? $v[$qk] . ' / 5' : '—';
    $rows['Najviše mu/joj se dopalo'] = $v['best'] ?: '—';
    $rows['Da poboljšamo'] = $v['improve'] ?: '—';
    $rows['Ponovo bi došao/la'] = $BK[$v['back']];
    $rows['Citat za sajt'] = $v['quote'] !== '' ? $v['quote'] . ($v['consent'] ? ' (sme da se objavi uz ime)' : ' (NE sme da se objavi)') : '—';
    $txt = ''; foreach ($rows as $a => $b) $txt .= $a . ': ' . $b . "\n";
    $data = ['topic' => 'Utisci mentora: ' . $v['name'] . ($v['year'] ? ' (' . $v['year'] . ')' : ''), 'message' => trim($txt), 'answers' => $v, 'lang' => $sr ? 'sr' : 'en'];
    try {
      db()->prepare('INSERT INTO messages(form,email,name,data,created,sent) VALUES(?,?,?,?,?,0)')
        ->execute(['survey', $v['email'], $v['name'], json_encode($data, JSON_UNESCAPED_UNICODE), date('c')]);
      $id = (int) db()->lastInsertId();
      $state = 'done';
      $html = email_layout('Novi odgovor na anketu za mentore', email_h1('Utisci mentora') . email_rows($rows)
        . email_button(SITE_URL . 'forms/admin.php?tab=msgs', 'Otvori u adminu'), 'sr');
      if (send_mail($TO['contact'] ?? $TO['newsletter'], 'Utisci mentora: ' . $v['name'], $txt, $v['email'], $html))
        db()->prepare('UPDATE messages SET sent=1 WHERE id=?')->execute([$id]);
    } catch (Throwable $e) { flog('survey: ' . $e->getMessage()); $err = $L['busy']; $state = 'form'; }
  }
}
$self = '?k=' . rawurlencode($k) . ($sr ? '&l=sr' : '');
$other = '?k=' . rawurlencode($k) . ($sr ? '' : '&l=sr');
function stars($name, $val) {
  $o = '<span class="rt" role="radiogroup">';
  for ($i = 1; $i <= 5; $i++) $o .= '<label><input type="radio" name="' . $name . '" value="' . $i . '"' . ($val === (string) $i ? ' checked' : '') . '><span>' . $i . '</span></label>';
  return $o . '</span>';
}
?><!DOCTYPE html>
<html lang="<?= $sr ? 'sr' : 'en' ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title><?= s_h($L['title']) ?> — Oboa Fest</title>
<link rel="icon" href="/icons/icon-192.png">
<style>
@font-face{font-family:"DM Sans";font-weight:100 1000;font-display:swap;src:url(/fonts/dm-sans-latin-ext.woff2) format("woff2");unicode-range:U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+1E00-1E9F,U+2020,U+20A0-20AB,U+20AD-20C0,U+2C60-2C7F,U+A720-A7FF}
@font-face{font-family:"DM Sans";font-weight:100 1000;font-display:swap;src:url(/fonts/dm-sans-latin.woff2) format("woff2");unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+2000-206F,U+20AC,U+2122,U+2212}
:root{color-scheme:light dark;--bg:light-dark(#F5F5F5,#0A0A0A);--card:light-dark(#FFFFFF,#161616);--ink:light-dark(#0A0A0A,#F5F5F5);--mut:light-dark(#5E5E5E,#A0A0A0);--line:light-dark(#DADADA,#2C2C2C);--red:#FF6A3D;--redTxt:light-dark(#B33A0A,#FF8A63)}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.6 "DM Sans",system-ui,sans-serif}
main{max-width:680px;margin:0 auto;padding:clamp(28px,6vw,64px) 20px 80px}
.top{display:flex;justify-content:space-between;align-items:center;margin-bottom:36px}.top b{font-size:20px;letter-spacing:-.03em}.top a{color:var(--mut);font-size:14px}
h1{font-size:clamp(34px,6vw,52px);line-height:1.05;letter-spacing:-.04em;margin:0 0 14px}
.lead{color:var(--mut);font-size:18px;margin:0 0 34px;max-width:52ch}
form{display:grid;gap:26px}
fieldset{border:0;padding:0;margin:0;display:grid;gap:14px}
legend{font-weight:700;font-size:18px;letter-spacing:-.01em;margin-bottom:10px}
label.f{display:grid;gap:6px;font-weight:600;font-size:15px}
input[type=text],input[type=email],select,textarea{width:100%;font:16px "DM Sans",system-ui,sans-serif;color:var(--ink);background:var(--card);border:1px solid var(--line);border-radius:10px;padding:13px 14px;min-height:50px}
textarea{min-height:110px;resize:vertical}
input:focus-visible,select:focus-visible,textarea:focus-visible,button:focus-visible{outline:2px solid var(--red);outline-offset:2px}
.two{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:14px}
.qr{display:flex;justify-content:space-between;align-items:center;gap:16px;padding:12px 0;border-top:1px solid var(--line)}.qr:last-child{border-bottom:1px solid var(--line)}
.qr span.t{font-size:15.5px}
.rt{display:flex;gap:6px;flex:none}.rt label{position:relative}.rt input{position:absolute;opacity:0;inset:0;margin:0}
.rt span{display:grid;place-items:center;width:42px;height:42px;border-radius:50%;border:1px solid var(--line);background:var(--card);font-weight:600;cursor:pointer}
.rt input:checked+span{background:var(--red);border-color:var(--red);color:#0A0A0A}.rt input:focus-visible+span{outline:2px solid var(--red);outline-offset:2px}
.big .rt span{width:52px;height:52px;font-size:18px}
.ch{display:flex;gap:8px;flex-wrap:wrap}.ch label{position:relative}.ch input{position:absolute;opacity:0;inset:0}.ch span{display:inline-block;padding:11px 20px;border-radius:999px;border:1px solid var(--line);background:var(--card);cursor:pointer;font-weight:600}
.ch input:checked+span{background:var(--ink);color:var(--bg);border-color:var(--ink)}
.cb{display:flex;gap:10px;align-items:flex-start;font-size:15px}.cb input{width:20px;height:20px;margin-top:3px;accent-color:var(--red)}
button{font:700 16px "DM Sans",system-ui,sans-serif;background:var(--red);color:#0A0A0A;border:0;border-radius:999px;padding:16px 30px;cursor:pointer;justify-self:start}
.err{background:light-dark(#FDE7E4,#3A1512);color:light-dark(#B3261E,#FFB4A8);padding:12px 16px;border-radius:10px;margin:0}
.small{color:var(--mut);font-size:13.5px;margin:0}
.hp{position:absolute;left:-9999px}
@media(max-width:560px){.two{grid-template-columns:1fr}.qr{flex-direction:column;align-items:flex-start}}
</style></head><body><main>
<div class="top"><b>Oboa Fest</b><?php if ($state === 'form'): ?><a href="<?= s_h($other) ?>"><?= s_h($L['lang']) ?></a><?php endif; ?></div>
<?php if ($state === 'bad'): ?>
 <h1><?= s_h($L['title']) ?></h1><p class="lead"><?= s_h($L['bad']) ?> <a href="mailto:<?= s_h($TO['contact'] ?? 'info@oboafest.com') ?>"><?= s_h($TO['contact'] ?? 'info@oboafest.com') ?></a>.</p>
<?php elseif ($state === 'done'): ?>
 <h1><?= s_h($L['thanks']) ?></h1><p class="lead"><?= s_h($L['thanksT']) ?></p>
<?php else: ?>
 <h1><?= s_h($L['title']) ?></h1><p class="lead"><?= s_h($L['lead']) ?></p>
 <form method="post" action="<?= s_h($self) ?>" novalidate>
  <?php if ($err): ?><p class="err" role="alert"><?= s_h($err) ?></p><?php endif; ?>
  <input type="hidden" name="k" value="<?= s_h($k) ?>"><?php if ($sr): ?><input type="hidden" name="l" value="sr"><?php endif; ?>
  <div class="hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
  <div class="two"><label class="f"><?= s_h($L['name']) ?><input type="text" id="name" name="name" required maxlength="120" autocomplete="name" value="<?= s_h($v['name']) ?>"></label>
   <label class="f"><?= s_h($L['year']) ?><select id="year" name="year"><?php foreach ($years as $y): ?><option<?= (string) $y === $v['year'] ? ' selected' : '' ?>><?= $y ?></option><?php endforeach; ?></select></label></div>
  <label class="f"><?= s_h($L['email']) ?><input type="email" id="email" name="email" maxlength="160" autocomplete="email" value="<?= s_h($v['email']) ?>"></label>
  <fieldset class="big"><legend><?= s_h($L['overall']) ?></legend><?= stars('overall', $v['overall']) ?></fieldset>
  <fieldset><legend><?= s_h($L['rate']) ?></legend><div>
   <?php foreach ($L['q'] as $qk => $qt): ?><div class="qr"><span class="t"><?= s_h($qt) ?></span><?= stars($qk, $v[$qk]) ?></div><?php endforeach; ?></div></fieldset>
  <label class="f"><?= s_h($L['best']) ?><textarea id="best" name="best" maxlength="3000"><?= s_h($v['best']) ?></textarea></label>
  <label class="f"><?= s_h($L['improve']) ?><textarea id="improve" name="improve" maxlength="3000"><?= s_h($v['improve']) ?></textarea></label>
  <fieldset><legend><?= s_h($L['back']) ?></legend><div class="ch">
   <?php foreach (['yes', 'maybe', 'no'] as $b): ?><label><input type="radio" name="back" value="<?= $b ?>"<?= $v['back'] === $b ? ' checked' : '' ?>><span><?= s_h($L[$b]) ?></span></label><?php endforeach; ?></div></fieldset>
  <label class="f"><?= s_h($L['quote']) ?><textarea id="quote" name="quote" maxlength="600"><?= s_h($v['quote']) ?></textarea></label>
  <label class="cb"><input type="checkbox" id="consent" name="consent" value="1"<?= $v['consent'] ? ' checked' : '' ?>><span><?= s_h($L['consent']) ?></span></label>
  <button type="submit"><?= s_h($L['send']) ?></button>
  <p class="small"><?= s_h($L['privacy']) ?></p>
 </form>
<?php endif; ?>
</main></body></html>
