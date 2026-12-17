#!/usr/bin/env bash
# Publishes the public magazine website into a (sub)domain's web folder.
# Usage (from the app folder):  bash bin/deploy-site.sh [web folder]
# Default: ~/domains/dev.readthemissinglink.net/public_html  (Hostinger's folder for a subdomain created in hPanel)
set -euo pipefail
APP="$(cd "$(dirname "$0")/.." && pwd)"
WEB="${1:-$HOME/domains/dev.readthemissinglink.net/public_html}"
if [ ! -f "$APP/.env" ]; then echo "Missing $APP/.env"; exit 1; fi
if [ ! -d "$WEB" ]; then echo "Web folder $WEB does not exist - create the subdomain in hPanel first (Domains > Subdomains), then run again."; exit 1; fi
case "$(cd "$WEB" && pwd)/" in "$APP"/*) echo "The web folder must not be inside the app folder."; exit 1;; esac
cp -R "$APP/site/public/." "$WEB/"
printf "<?php return %s;\n" "'$APP'" > "$WEB/app-root.php"
rm -f "$WEB/default.php"
php -r 'require "'"$APP"'/app/bootstrap.php"; Migrate::ensure(); $n = Db::val("SELECT COUNT(*) FROM editions WHERE site_visible = 1"); echo "  ok   database connected, $n visible edition(s)\n";'
echo "Site deployed to $WEB"
