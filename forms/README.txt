Oboa Fest — forms on the server (cPanel)

1. Upload the whole app, including this forms/ folder, to the site root.
2. In forms/config.php:
   - check the email addresses in $TO and $FROM (FROM must be an address on your domain);
   - set an admin password: put it in ADMIN_PASSWORD, or better, create a hash with
       php -r "echo password_hash('YOUR-PASSWORD', PASSWORD_DEFAULT);"
     and paste it into ADMIN_HASH (leave ADMIN_PASSWORD empty).
3. In index.html set:  const FORM_ENDPOINT = "forms/submit.php";
   Then the forms send directly, applicants get a code, and the
   "Check your application status" box appears on the Masterclass page.
4. Organisers' page: https://oboafest.com/forms/admin.php
   - change each applicant's status (received / payment received / selected / waiting list / not selected)
     and add a note; the applicant sees both when checking with email + code;
   - volunteers are listed below; both lists export to CSV.
5. Data is kept in forms/data/oboafest.sqlite (and newsletter.csv). The folder is blocked
   from the web by .htaccess. Make sure PHP can write to it (permissions 750 or 755).
   Delete applications after the festival according to the privacy notice.
6. Admin tabs: Prijave, Poruke (contact form), Novosti (newsletter), Volonteri, Posete (statistics), Podešavanja.
   - Backups: a copy of the database is made once a day when admin is opened and before every delete
     (last 30 kept, forms/data/backups). For a daily copy even when nobody opens admin, add a cron job:
       php /home/USER/PATH/forms/backup.php
   - Password can be changed in Podešavanja; the new one is stored hashed in the database.
7. Novosti: sign-ups land in the subscribers table with their language. The two emails ("applications open",
   "festival begins") are edited, previewed and test-sent in admin, then sent 20 at a time until everyone
   has it; nobody gets the same email twice. Every email has an unsubscribe link (forms/unsub.php).
8. Posete: forms/hit.php counts page views per day without cookies or IP addresses.
9. SITE_URL in config.php must end with "/" (links in emails are built from it).
