#!/bin/sh
# Oboa Fest — automatic deploy from GitHub (run by cron every few minutes).
# Pulls origin/main and, only if something changed, copies the files to the site.
# Never touches forms/config.php or the applications database (forms/data/*.sqlite).
#
# Change DEPLOYPATH when moving to the main domain (/home/petarweb/public_html/).

# Run from a copy: "git reset" below rewrites this file while it runs.
if [ "$OBOA_DEPLOY_COPY" != 1 ]; then
  T="$HOME/.oboafest-deploy-run.sh"; cp "$0" "$T" && OBOA_DEPLOY_COPY=1 exec /bin/sh "$T" "$@"
fi

REPO=/home/petarweb/repositories/oboafest
DEPLOYPATH=/home/petarweb/of.petarwebdesign.com/

STAMP=/home/petarweb/repositories/oboafest-deployed
umask 022

cd "$REPO" || exit 1
git fetch -q origin main || exit 1
# Compare with the last commit this script deployed (not HEAD: "Update from Remote" in cPanel moves HEAD too).
[ "$(git rev-parse origin/main)" = "$(cat "$STAMP" 2>/dev/null)" ] && [ "$1" != "--force" ] && exit 0

git reset -q --hard origin/main || exit 1
mkdir -p "$DEPLOYPATH/forms/data"
echo "$(date '+%Y-%m-%d %H:%M') deploying $(git rev-parse --short HEAD) to $DEPLOYPATH"
if command -v rsync >/dev/null 2>&1; then
  rsync -a --exclude='.git' --exclude='.cpanel.yml' --exclude='.gitignore' --exclude='deploy.sh' \
    --exclude='forms/config.php' --exclude='forms/data/*.sqlite*' ./ "$DEPLOYPATH" || { echo "rsync failed"; exit 1; }
else
  # No rsync on this server: copy with tar (same exclusions).
  tar -cf - --exclude='forms/config.php' --exclude='forms/data/*.sqlite*' \
    $(ls -A | grep -v -x -e '.git' -e '.cpanel.yml' -e '.gitignore' -e 'deploy.sh') | (cd "$DEPLOYPATH" && tar --no-overwrite-dir -xf -) || { echo "copy failed"; exit 1; }
fi
# Web server must be able to read everything: folders 755, files 644.
chmod -R u+rwX,go+rX,go-w "$DEPLOYPATH" || echo "chmod failed"
chmod 755 "$DEPLOYPATH"
ls -ld "$DEPLOYPATH" "$DEPLOYPATH/.htaccess" "$DEPLOYPATH/forms"
[ -f "$DEPLOYPATH/forms/config.php" ] || cp "$DEPLOYPATH/forms/config.sample.php" "$DEPLOYPATH/forms/config.php"
git rev-parse HEAD > "$STAMP"
echo "$(date '+%Y-%m-%d %H:%M') deployed $(git rev-parse --short HEAD)" >> "$REPO/../oboafest-deploy.log"
