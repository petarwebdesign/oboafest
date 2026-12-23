#!/bin/sh
# Oboa Fest — automatic deploy from GitHub (run by cron every few minutes).
# Pulls origin/main and, only if something changed, copies the files to the site.
# Never touches forms/config.php or the applications database (forms/data/*.sqlite).
#
# Change DEPLOYPATH when moving to the main domain (/home/petarweb/public_html/).

REPO=/home/petarweb/repositories/oboafest
DEPLOYPATH=/home/petarweb/of.petarwebdesign.com/

cd "$REPO" || exit 1
git fetch -q origin main || exit 1
[ "$(git rev-parse HEAD)" = "$(git rev-parse origin/main)" ] && [ "$1" != "--force" ] && exit 0

git reset -q --hard origin/main
mkdir -p "$DEPLOYPATH/forms/data"
rsync -a --exclude='.git' --exclude='.cpanel.yml' --exclude='.gitignore' --exclude='deploy.sh' \
  --exclude='forms/config.php' --exclude='forms/data/*.sqlite*' ./ "$DEPLOYPATH"
[ -f "$DEPLOYPATH/forms/config.php" ] || cp "$DEPLOYPATH/forms/config.sample.php" "$DEPLOYPATH/forms/config.php"
echo "$(date '+%Y-%m-%d %H:%M') deployed $(git rev-parse --short HEAD)" >> "$REPO/../oboafest-deploy.log"
