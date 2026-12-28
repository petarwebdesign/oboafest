<?php
/* Oboa Fest — "before you come to Belgrade" form for guest mentors:
   travel, accommodation, food preferences and allergies, recital programme, bio.
   Not linked on the site and not indexed: opens only with the key from admin
   (Podešavanja → Upitnik pre dolaska), e.g. https://oboafest.com/mentor-info/?k=KEY
   Answers go to the messages table (form = "arrival"), admin → Poruke, and by mail to the team.
   The page tells mentors the data is deleted after the festival: delete the rows in admin when it is over. */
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

$key = setting('arrival_key');
$k = (string) ($_GET['k'] ?? $_POST['k'] ?? '');
$ok = $key !== '' && hash_equals($key, $k);
$sr = ($_GET['l'] ?? $_POST['l'] ?? '') === 'sr';

$DIET = ['none' => ['No restrictions', 'Bez ograničenja'], 'vegetarian' => ['Vegetarian', 'Vegetarijanska'], 'vegan' => ['Vegan', 'Veganska'],
  'pescatarian' => ['Pescatarian (fish, no meat)', 'Riba, bez mesa'], 'nopork' => ['No pork', 'Bez svinjetine'], 'halal' => ['Halal', 'Halal'],
  'kosher' => ['Kosher', 'Košer'], 'glutenfree' => ['Gluten-free', 'Bez glutena'], 'lactosefree' => ['Lactose-free', 'Bez laktoze']];
$L = $sr ? [
  'title' => 'Pre dolaska u Beograd', 'lead' => 'Da bismo sve pripremili kako treba, molimo vas da popunite ovaj kratak upitnik. Sva polja osim imena i kontakta su opciona; ono što još ne znate, pošaljite kasnije mejlom.',
  'you' => 'Vi', 'name' => 'Ime i prezime', 'email' => 'Imejl', 'phone' => 'Telefon / WhatsApp',
  'travel' => 'Put', 'arr' => 'Dolazak', 'dep' => 'Odlazak', 'date' => 'Datum', 'time' => 'Vreme', 'flight' => 'Let ili voz (broj)', 'from' => 'Odakle dolazite', 'pickup' => 'Da li vam treba prevoz sa aerodroma?', 'yes' => 'Da', 'no' => 'Ne',
  'stay' => 'Smeštaj', 'room' => 'Soba', 'single' => 'Jednokrevetna', 'any' => 'Bilo koja je u redu', 'stayn' => 'Želje za smeštaj (npr. tiha soba, bez dima, dodatna noć)',
  'food' => 'Hrana', 'diet' => 'Ishrana (označite sve što važi)', 'allergy' => 'Alergije ili netolerancije na hranu', 'allergyH' => 'Napišite sve što kuhinja mora da izbegne, i koliko je ozbiljno.', 'dislike' => 'Šta ne volite da jedete (nije obavezno)',
  'fest' => 'Na festivalu', 'prog' => 'Program resitala (kompozitor – delo)', 'pianist' => 'Da li vam treba pijanista za probe?', 'needs' => 'Potrebe za vežbanje, instrument, piskovi ili oprema', 'bio' => 'Kratka biografija za program (do 120 reči)', 'photo' => 'Fotografiju visoke rezolucije pošaljite na',
  'safety' => 'Za svaki slučaj', 'emerg' => 'Kontakt u hitnom slučaju (ime i telefon)', 'med' => 'Nešto što bi trebalo da znamo da bismo vam pomogli u hitnom slučaju (nije obavezno)', 'other' => 'Još nešto?',
  'consent' => 'Slažem se da Oboa Fest čuva ove podatke radi organizacije moje posete i da ih obriše posle festivala.',
  'send' => 'Pošalji', 'thanks' => 'Hvala!', 'thanksT' => 'Podaci su stigli do tima festivala. Javićemo vam se sa detaljima puta i smeštaja.', 'bad' => 'Ovaj link nije ispravan ili je istekao. Pišite nam na', 'err' => 'Upišite ime, imejl i telefon i označite saglasnost na dnu.', 'busy' => 'Previše pokušaja. Probajte ponovo za nekoliko minuta.', 'lang' => 'English'
] : [
  'title' => 'Before you come to Belgrade', 'lead' => 'To prepare everything properly, please fill in this short form. Only your name and contact are required; anything you don’t know yet, you can send us later by email.',
  'you' => 'You', 'name' => 'Your name', 'email' => 'Email', 'phone' => 'Phone / WhatsApp',
  'travel' => 'Travel', 'arr' => 'Arrival', 'dep' => 'Departure', 'date' => 'Date', 'time' => 'Time', 'flight' => 'Flight or train (number)', 'from' => 'Travelling from', 'pickup' => 'Do you need an airport pick-up?', 'yes' => 'Yes', 'no' => 'No',
  'stay' => 'Accommodation', 'room' => 'Room', 'single' => 'Single room', 'any' => 'Any is fine', 'stayn' => 'Wishes for your stay (e.g. quiet room, non-smoking, extra night)',
  'food' => 'Food', 'diet' => 'Diet (tick all that apply)', 'allergy' => 'Food allergies or intolerances', 'allergyH' => 'Please list everything the kitchen must avoid, and how serious it is.', 'dislike' => 'Anything you prefer not to eat (optional)',
  'fest' => 'At the festival', 'prog' => 'Recital programme (composer – work)', 'pianist' => 'Do you need a pianist for rehearsals?', 'needs' => 'Practice, instrument, reed or equipment needs', 'bio' => 'Short bio for the programme booklet (up to 120 words)', 'photo' => 'Please send a high-resolution photo to',
  'safety' => 'Just in case', 'emerg' => 'Emergency contact (name and phone)', 'med' => 'Anything we should know to help you in an emergency (optional)', 'other' => 'Anything else?',
  'consent' => 'I agree that Oboa Fest keeps this information to organise my visit and deletes it after the festival.',
  'send' => 'Send', 'thanks' => 'Thank you!', 'thanksT' => 'Your details have reached the festival team. We will be in touch about your travel and stay.', 'bad' => 'This link is not valid or has expired. Please write to us at', 'err' => 'Please enter your name, email and phone, and tick the consent at the bottom.', 'busy' => 'Too many attempts. Please try again in a few minutes.', 'lang' => 'Srpski'
];
$F = ['name', 'email', 'phone', 'arr_date', 'arr_time', 'arr_flight', 'from', 'dep_date', 'dep_time', 'dep_flight', 'pickup', 'room', 'stay_notes', 'allergy', 'dislike', 'prog', 'pianist', 'needs', 'bio', 'emerg', 'med', 'other'];
$v = array_fill_keys($F, ''); $v['diet'] = []; $v['consent'] = '';
$state = $ok ? 'form' : 'bad'; $err = '';
$mail = $TO['contact'] ?? 'info@oboafest.com';

if ($ok && $_SERVER['REQUEST_METHOD'] === 'POST') {
  foreach ($F as $f) $v[$f] = trim(mb_substr((string) ($_POST[$f] ?? ''), 0, 3000));
  $v['diet'] = array_values(array_intersect(array_keys($DIET), (array) ($_POST['diet'] ?? [])));
  $v['consent'] = !empty($_POST['consent']) ? '1' : '';
  foreach (['pickup', 'pianist'] as $f) if (!in_array($v[$f], ['yes', 'no'], true)) $v[$f] = '';
  if (!in_array($v['room'], ['single', 'any'], true)) $v['room'] = '';
  foreach (['arr_date', 'dep_date'] as $f) if ($v[$f] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v[$f])) $v[$f] = '';
  foreach (['arr_time', 'dep_time'] as $f) if ($v[$f] !== '' && !preg_match('/^\d{2}:\d{2}$/', $v[$f])) $v[$f] = '';
  $emailOk = filter_var($v['email'], FILTER_VALIDATE_EMAIL);
  if (($_POST['website'] ?? '') !== '') { $state = 'done'; }
  elseif (!rate_ok('arrival', 5, 900)) { $err = $L['busy']; }
  elseif ($v['name'] === '' || !$emailOk || $v['phone'] === '' || !$v['consent']) { $err = $L['err']; }
  else {
    $YN = ['yes' => 'Da', 'no' => 'Ne', '' => '—'];
    $d = fn($x) => $x ? date('d.m.Y.', strtotime($x)) : '';
    $rows = [
      'Mentor' => $v['name'], 'Imejl' => $v['email'], 'Telefon / WhatsApp' => $v['phone'],
      'Dolazak' => trim($d($v['arr_date']) . ' ' . $v['arr_time'] . ($v['arr_flight'] ? ', ' . $v['arr_flight'] : '') . ($v['from'] ? ', iz: ' . $v['from'] : '')) ?: '—',
      'Odlazak' => trim($d($v['dep_date']) . ' ' . $v['dep_time'] . ($v['dep_flight'] ? ', ' . $v['dep_flight'] : '')) ?: '—',
      'Prevoz sa aerodroma' => $YN[$v['pickup']],
      'Soba' => ['single' => 'Jednokrevetna', 'any' => 'Bilo koja', '' => '—'][$v['room']], 'Želje za smeštaj' => $v['stay_notes'] ?: '—',
      'Ishrana' => $v['diet'] ? implode(', ', array_map(fn($x) => $DIET[$x][1], $v['diet'])) : '—',
      'ALERGIJE / netolerancije' => $v['allergy'] ?: 'nema navedenih', 'Ne voli da jede' => $v['dislike'] ?: '—',
      'Program resitala' => $v['prog'] ?: '—', 'Pijanista za probe' => $YN[$v['pianist']], 'Potrebe (vežbanje, oprema)' => $v['needs'] ?: '—',
      'Biografija' => $v['bio'] ?: '—', 'Kontakt u hitnom slučaju' => $v['emerg'] ?: '—', 'Za hitan slučaj' => $v['med'] ?: '—', 'Ostalo' => $v['other'] ?: '—',
    ];
    $txt = ''; foreach ($rows as $a => $b) $txt .= $a . ': ' . $b . "\n";
    $data = ['topic' => 'Pre dolaska: ' . $v['name'], 'message' => trim($txt), 'answers' => $v, 'lang' => $sr ? 'sr' : 'en'];
    try {
      db()->prepare('INSERT INTO messages(form,email,name,data,created,sent) VALUES(?,?,?,?,?,0)')
        ->execute(['arrival', $v['email'], $v['name'], json_encode($data, JSON_UNESCAPED_UNICODE), date('c')]);
      $id = (int) db()->lastInsertId();
      $state = 'done';
      $html = email_layout('Mentor je popunio upitnik pre dolaska', email_h1('Pre dolaska: ' . $v['name']) . email_rows($rows)
        . email_button(SITE_URL . 'forms/admin.php?tab=msgs', 'Otvori u adminu'), 'sr');
      if (send_mail($mail, 'Pre dolaska: ' . $v['name'], $txt, $v['email'], $html))
        db()->prepare('UPDATE messages SET sent=1 WHERE id=?')->execute([$id]);
    } catch (Throwable $e) { flog('arrival: ' . $e->getMessage()); $err = $L['busy']; $state = 'form'; }
  }
}
$self = '?k=' . rawurlencode($k) . ($sr ? '&l=sr' : '');
$other = '?k=' . rawurlencode($k) . ($sr ? '' : '&l=sr');
$yn = function ($name) use ($v, $L) { $o = '<div class="ch">'; foreach (['yes', 'no'] as $b) $o .= '<label><input type="radio" name="' . $name . '" value="' . $b . '"' . ($v[$name] === $b ? ' checked' : '') . '><span>' . s_h($L[$b]) . '</span></label>'; return $o . '</div>'; };
$in = fn($f, $label, $type = 'text', $extra = '') => '<label class="f">' . s_h($label) . '<input type="' . $type . '" id="' . $f . '" name="' . $f . '" value="' . s_h($v[$f]) . '"' . $extra . '></label>';
$ta = fn($f, $label, $hint = '', $max = 3000) => '<label class="f">' . s_h($label) . ($hint ? '<small>' . s_h($hint) . '</small>' : '') . '<textarea id="' . $f . '" name="' . $f . '" maxlength="' . $max . '">' . s_h($v[$f]) . '</textarea></label>';
?><!DOCTYPE html>
<html lang="<?= $sr ? 'sr' : 'en' ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title><?= s_h($L['title']) ?> — Oboa Fest</title>
<link rel="icon" href="/icons/icon-192.png">
<style>
@font-face{font-family:"DM Sans";font-weight:100 1000;font-display:swap;src:url(/fonts/dm-sans-latin-ext.woff2) format("woff2");unicode-range:U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+1E00-1E9F,U+2020,U+20A0-20AB,U+20AD-20C0,U+2C60-2C7F,U+A720-A7FF}
@font-face{font-family:"DM Sans";font-weight:100 1000;font-display:swap;src:url(/fonts/dm-sans-latin.woff2) format("woff2");unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+2000-206F,U+20AC,U+2122,U+2212}
:root{color-scheme:light dark;--bg:light-dark(#F5F5F5,#0A0A0A);--card:light-dark(#FFFFFF,#161616);--ink:light-dark(#0A0A0A,#F5F5F5);--mut:light-dark(#5E5E5E,#A0A0A0);--line:light-dark(#DADADA,#2C2C2C);--red:#FF6A3D}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.6 "DM Sans",system-ui,sans-serif}
main{max-width:720px;margin:0 auto;padding:clamp(28px,6vw,64px) 20px 80px}
.top{display:flex;justify-content:space-between;align-items:center;margin-bottom:36px}.top b{font-size:20px;letter-spacing:-.03em}.top a{color:var(--mut);font-size:14px}
h1{font-size:clamp(34px,6vw,52px);line-height:1.05;letter-spacing:-.04em;margin:0 0 14px}
.lead{color:var(--mut);font-size:18px;margin:0 0 34px;max-width:56ch}
form{display:grid;gap:34px}
fieldset{border:0;border-top:1px solid var(--line);padding:22px 0 0;margin:0;display:grid;gap:16px}
legend{font-weight:800;font-size:22px;letter-spacing:-.02em;padding:0 0 4px;float:left;width:100%}
fieldset>legend+*{clear:both}
.sub{font-weight:700;font-size:15px;margin:4px 0 -6px}
label.f{display:grid;gap:6px;font-weight:600;font-size:15px}label.f small{font-weight:400;color:var(--mut);margin-top:-4px}
input[type=text],input[type=email],input[type=tel],input[type=date],input[type=time],select,textarea{width:100%;font:16px "DM Sans",system-ui,sans-serif;color:var(--ink);background:var(--card);border:1px solid var(--line);border-radius:10px;padding:13px 14px;min-height:50px}
textarea{min-height:100px;resize:vertical}
input:focus-visible,select:focus-visible,textarea:focus-visible,button:focus-visible{outline:2px solid var(--red);outline-offset:2px}
.g2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.g3{display:grid;grid-template-columns:minmax(0,1.1fr) minmax(0,.8fr) minmax(0,1.3fr);gap:14px}
.q{display:grid;gap:8px;font-weight:600;font-size:15px}
.ch{display:flex;gap:8px;flex-wrap:wrap}.ch label{position:relative;font-weight:600}.ch input{position:absolute;opacity:0;inset:0;margin:0}.ch span{display:inline-block;padding:10px 18px;border-radius:999px;border:1px solid var(--line);background:var(--card);cursor:pointer;font-size:15px}
.ch input:checked+span{background:var(--ink);color:var(--bg);border-color:var(--ink)}.ch input:focus-visible+span{outline:2px solid var(--red);outline-offset:2px}
.cb{display:flex;gap:10px;align-items:flex-start;font-size:15px}.cb input{width:20px;height:20px;margin-top:3px;accent-color:var(--red);flex:none}
button{font:700 16px "DM Sans",system-ui,sans-serif;background:var(--red);color:#0A0A0A;border:0;border-radius:999px;padding:16px 30px;cursor:pointer;justify-self:start}
.err{background:light-dark(#FDE7E4,#3A1512);color:light-dark(#B3261E,#FFB4A8);padding:12px 16px;border-radius:10px;margin:0}
.note{color:var(--mut);font-size:14.5px;margin:0}.note a{color:var(--ink)}
.hp{position:absolute;left:-9999px}
@media(max-width:600px){.g2,.g3{grid-template-columns:1fr}}
</style></head><body><main>
<div class="top"><b>Oboa Fest</b><?php if ($state === 'form'): ?><a href="<?= s_h($other) ?>"><?= s_h($L['lang']) ?></a><?php endif; ?></div>
<?php if ($state === 'bad'): ?>
 <h1><?= s_h($L['title']) ?></h1><p class="lead"><?= s_h($L['bad']) ?> <a href="mailto:<?= s_h($mail) ?>"><?= s_h($mail) ?></a>.</p>
<?php elseif ($state === 'done'): ?>
 <h1><?= s_h($L['thanks']) ?></h1><p class="lead"><?= s_h($L['thanksT']) ?></p>
<?php else: ?>
 <h1><?= s_h($L['title']) ?></h1><p class="lead"><?= s_h($L['lead']) ?></p>
 <form method="post" action="<?= s_h($self) ?>" novalidate>
  <?php if ($err): ?><p class="err" role="alert"><?= s_h($err) ?></p><?php endif; ?>
  <input type="hidden" name="k" value="<?= s_h($k) ?>"><?php if ($sr): ?><input type="hidden" name="l" value="sr"><?php endif; ?>
  <div class="hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>

  <fieldset><legend><?= s_h($L['you']) ?></legend>
   <?= $in('name', $L['name'], 'text', ' required maxlength="120" autocomplete="name"') ?>
   <div class="g2"><?= $in('email', $L['email'], 'email', ' required maxlength="160" autocomplete="email"') ?><?= $in('phone', $L['phone'], 'tel', ' required maxlength="40" autocomplete="tel"') ?></div>
  </fieldset>

  <fieldset><legend><?= s_h($L['travel']) ?></legend>
   <p class="sub"><?= s_h($L['arr']) ?></p>
   <div class="g3"><?= $in('arr_date', $L['date'], 'date') ?><?= $in('arr_time', $L['time'], 'time') ?><?= $in('arr_flight', $L['flight'], 'text', ' maxlength="60"') ?></div>
   <?= $in('from', $L['from'], 'text', ' maxlength="120"') ?>
   <p class="sub"><?= s_h($L['dep']) ?></p>
   <div class="g3"><?= $in('dep_date', $L['date'], 'date') ?><?= $in('dep_time', $L['time'], 'time') ?><?= $in('dep_flight', $L['flight'], 'text', ' maxlength="60"') ?></div>
   <div class="q"><?= s_h($L['pickup']) ?><?= $yn('pickup') ?></div>
  </fieldset>

  <fieldset><legend><?= s_h($L['stay']) ?></legend>
   <div class="q"><?= s_h($L['room']) ?><div class="ch"><?php foreach (['single', 'any'] as $r): ?><label><input type="radio" name="room" value="<?= $r ?>"<?= $v['room'] === $r ? ' checked' : '' ?>><span><?= s_h($L[$r]) ?></span></label><?php endforeach; ?></div></div>
   <?= $ta('stay_notes', $L['stayn']) ?>
  </fieldset>

  <fieldset><legend><?= s_h($L['food']) ?></legend>
   <div class="q"><?= s_h($L['diet']) ?><div class="ch"><?php foreach ($DIET as $dk => $dl): ?><label><input type="checkbox" name="diet[]" value="<?= $dk ?>"<?= in_array($dk, $v['diet'], true) ? ' checked' : '' ?>><span><?= s_h($dl[$sr ? 1 : 0]) ?></span></label><?php endforeach; ?></div></div>
   <?= $ta('allergy', $L['allergy'], $L['allergyH']) ?>
   <?= $in('dislike', $L['dislike'], 'text', ' maxlength="300"') ?>
  </fieldset>

  <fieldset><legend><?= s_h($L['fest']) ?></legend>
   <?= $ta('prog', $L['prog']) ?>
   <div class="q"><?= s_h($L['pianist']) ?><?= $yn('pianist') ?></div>
   <?= $ta('needs', $L['needs']) ?>
   <?= $ta('bio', $L['bio'], '', 1500) ?>
   <p class="note"><?= s_h($L['photo']) ?> <a href="mailto:<?= s_h($mail) ?>"><?= s_h($mail) ?></a>.</p>
  </fieldset>

  <fieldset><legend><?= s_h($L['safety']) ?></legend>
   <?= $in('emerg', $L['emerg'], 'text', ' maxlength="200"') ?>
   <?= $ta('med', $L['med']) ?>
   <?= $ta('other', $L['other']) ?>
  </fieldset>

  <label class="cb"><input type="checkbox" id="consent" name="consent" value="1"<?= $v['consent'] ? ' checked' : '' ?> required><span><?= s_h($L['consent']) ?></span></label>
  <button type="submit"><?= s_h($L['send']) ?></button>
 </form>
<?php endif; ?>
</main></body></html>
