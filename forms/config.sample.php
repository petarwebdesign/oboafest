<?php
/* Oboa Fest — server settings. This file is not reachable from the web (see .htaccess). */

// Where each form is emailed.
$TO = [
  'masterclass' => 'oboafest@gmail.com',
  'contact'     => 'info@oboafest.com',
  'newsletter'  => 'info@oboafest.com',
  'volunteer'   => 'info@oboafest.com',
];
// Sender address — must be an address on this domain.
$FROM = 'no-reply@oboafest.com';

// Email: if the host disables PHP mail(), send through SMTP instead.
// cPanel → Email Accounts → (e.g. no-reply@…) → Connect Devices shows these values.
// Port 465 = SSL, 587 = STARTTLS. Leave SMTP_HOST empty to use mail().
const SMTP_HOST = '';
const SMTP_PORT = 465;
const SMTP_USER = '';
const SMTP_PASS = '';

// Admin page password (forms/admin.php). Set it once, then replace the plain
// text with a hash: run  php -r "echo password_hash('YOUR-PASSWORD', PASSWORD_DEFAULT);"
// and paste the result into ADMIN_HASH, leaving ADMIN_PASSWORD empty.
const ADMIN_PASSWORD = '';
const ADMIN_HASH     = '';

// Public address of the app, used in the applicant's confirmation email.
const SITE_URL = 'https://oboafest.com/';

// Application statuses, in order. Keys are stored; labels are shown to applicants.
const STATUSES = [
  'received' => ['en' => 'Application received',              'sr' => 'Prijava je primljena'],
  'deposit'  => ['en' => 'Deposit received — place reserved',  'sr' => 'Kapara je uplaćena — mesto je rezervisano'],
  'selected' => ['en' => 'Selected — see you in Belgrade!',    'sr' => 'Izabran/a si — vidimo se u Beogradu!'],
  'waitlist' => ['en' => 'On the waiting list',                'sr' => 'Na listi čekanja'],
  'declined' => ['en' => 'Not selected this year',             'sr' => 'Ove godine nisi izabran/a'],
];
