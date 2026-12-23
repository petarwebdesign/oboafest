<?php
/* Oboa Fest — daily backup of the database (prijave, poruke, volonteri, podešavanja).
   cPanel → Cron Jobs, once a day:
     php /home/petarweb/of.petarwebdesign.com/forms/backup.php
   Keeps the last 30 copies in forms/data/backups/. The admin page also makes one copy per day by itself. */
require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
if (PHP_SAPI !== 'cli' && !defined('OBOA_BACKUP_INCLUDE')) { http_response_code(403); exit; }
$f = make_backup(true);
if (PHP_SAPI === 'cli') echo ($f ? "Kopija: $f" : 'Kopija nije napravljena') . "\n";
