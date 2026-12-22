# Oboa Fest — app (oboafest.com)

Installable bilingual PWA for Oboa Fest, the international oboe festival in Belgrade.
Static site (one `index.html`, `sw.js`, `img/`, `fonts/`, `lang/`) plus PHP forms in `forms/` (SQLite, no MySQL).

- Setup and deploy steps (Serbian): `UPUTSTVO.txt`
- Server-only, not in git: `forms/config.php` (copy from `forms/config.sample.php`), `forms/data/*.sqlite`
- After every change bump `VERSION` in `sw.js`.
- Deploy: cPanel → Git Version Control → Update from Remote → Deploy HEAD Commit (see `.cpanel.yml`).
