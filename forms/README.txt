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
