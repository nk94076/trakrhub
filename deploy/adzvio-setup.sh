#!/bin/bash
# One-time setup of Adzvio on a CloudPanel server.
#   adzvio.com      -> website (CloudPanel site must already exist)
#   app.adzvio.com  -> app, login and click tracker (created here if missing)
# Also: fresh database + schema, admin account, SSL, push-to-deploy from GitHub branch adzvio-live
# (checked every minute), and website sync on every deploy.
# Safe to run again: existing site, database, config and admin are kept.
set -euo pipefail

ROOT_DOMAIN="adzvio.com"
APP_DOMAIN="app.adzvio.com"
APP_USER="adzvio-app"
BRANCH="adzvio-live"
GITHUB="https://github.com/nk94076/trakrhub.git"
REPO="/var/repo/adzvio.git"
SITE_ENV="/etc/adzvio-site.env"

die() { echo "!! $*"; exit 1; }
[ "$(id -u)" = 0 ] || die "Run as root"
command -v clpctl >/dev/null || die "clpctl not found. This script is for CloudPanel servers."
command -v git >/dev/null || apt-get install -y -q git >/dev/null
IP="$(hostname -I | awk '{print $1}')"

ROOT_DIR="$(ls -d /home/*/htdocs/"$ROOT_DOMAIN" 2>/dev/null | head -1 || true)"
[ -n "$ROOT_DIR" ] || die "Create the site $ROOT_DOMAIN in CloudPanel first."

# ---------------------------------------------------------------- DNS
for d in "$ROOT_DOMAIN" "$APP_DOMAIN"; do
  got="$(getent ahostsv4 "$d" | awk 'NR==1{print $1}' || true)"
  if [ "$got" = "$IP" ]; then echo "==> DNS ok: $d -> $IP"
  else echo "!! DNS: $d points to '${got:-nothing}', should be $IP. Add an A record ($([ "$d" = "$ROOT_DOMAIN" ] && echo @ || echo app) -> $IP). SSL for it will fail until then."; fi
done

# ---------------------------------------------------------------- questions (only what is missing)
if [ ! -f "$SITE_ENV" ]; then
  echo "==> Company details for the website (Contact, About, Privacy, Terms)"
  read -rp "   Full address (one line): " A
  read -rp "   Support email (e.g. support@adzvio.com): " E
  read -rp "   Phone (e.g. +91 98xxxxxxxx): " P
  { printf "SITE_ADDRESS=%q\n" "$A"; printf "SITE_EMAIL=%q\n" "$E"; printf "SITE_PHONE=%q\n" "$P"; } > "$SITE_ENV"; chmod 600 "$SITE_ENV"
fi

# ---------------------------------------------------------------- app site
APP_DIR="$(ls -d /home/*/htdocs/"$APP_DOMAIN" 2>/dev/null | head -1 || true)"
if [ -z "$APP_DIR" ]; then
  PHPV="$(ls /etc/php 2>/dev/null | grep -E '^8\.[0-9]+$' | sort -V | tail -1 || true)"; PHPV="${PHPV:-8.3}"
  APP_PASS="$(openssl rand -base64 18 | tr -dc 'A-Za-z0-9' | head -c 20)Aa1!"
  echo "==> Creating site $APP_DOMAIN (PHP $PHPV)"
  clpctl site:add:php --domainName="$APP_DOMAIN" --phpVersion="$PHPV" --vhostTemplate='Generic' \
    --siteUser="$APP_USER" --siteUserPassword="$APP_PASS"
  echo "   CloudPanel site user: $APP_USER  password: $APP_PASS  (save this)"
  APP_DIR="/home/$APP_USER/htdocs/$APP_DOMAIN"
fi
APP_USER="$(echo "$APP_DIR" | cut -d/ -f3)"
CFG="$APP_DIR/required/local-config.php"

# ---------------------------------------------------------------- database
if [ ! -f "$CFG" ]; then
  DBN="adzvio"; DBU="adzvio"; DBP="$(openssl rand -base64 24 | tr -dc 'A-Za-z0-9' | head -c 24)"
  echo "==> Creating database $DBN"
  clpctl db:add --domainName="$APP_DOMAIN" --databaseName="$DBN" --databaseUserName="$DBU" --databaseUserPassword="$DBP"
  mkdir -p "$APP_DIR/required"
  cat > "$CFG" <<PHP
<?php
// Server-only settings. Not in git; deploys never overwrite it.
putenv('DB_HOST=127.0.0.1');
putenv('DB_NAME=$DBN');
putenv('DB_USER=$DBU');
putenv('DB_PASSWORD=$DBP');
putenv('TRACKER_DOMAIN=$APP_DOMAIN');
PHP
fi

# ---------------------------------------------------------------- git repo, deploy hook, auto-deploy
if [ ! -f "$REPO/HEAD" ]; then
  echo "==> Cloning $GITHUB ($BRANCH)"
  mkdir -p "$(dirname "$REPO")"
  git clone -q --bare --branch "$BRANCH" "$GITHUB" "$REPO" || die "Could not clone $BRANCH from GitHub."
  git --git-dir="$REPO" branch -f main "$BRANCH"
  git --git-dir="$REPO" symbolic-ref HEAD refs/heads/main
fi
cat > "$REPO/hooks/post-receive" <<HOOK
#!/usr/bin/env bash
set -e
while read -r oldrev newrev ref; do
  [ "\$ref" = "refs/heads/main" ] || continue
  echo "==> Deploying main to $APP_DIR"
  git --work-tree="$APP_DIR" --git-dir="$REPO" checkout -f main
  mkdir -p "$APP_DIR/uploads/creatives"
  chown -R $APP_USER:$APP_USER "$APP_DIR"
  find "$APP_DIR" -type d -exec chmod 755 {} +
  find "$APP_DIR" -type f -exec chmod 644 {} +
  chmod 600 "$APP_DIR/required/local-config.php" 2>/dev/null || true
  echo "==> Live: \$(git --git-dir="$REPO" log -1 --format='%h %s' main)"
  bash "$APP_DIR/deploy/sync-website.sh" || echo "!! website sync failed"
done
HOOK
chmod +x "$REPO/hooks/post-receive"

cat > /usr/local/bin/adzvio-deploy <<SH
#!/bin/bash
# Pulls GitHub branch $BRANCH and deploys it when it changed. Runs every minute from cron.
R=$REPO
git --git-dir=\$R fetch -q $GITHUB +$BRANCH:refs/remotes/gh/live || exit 1
NEW=\$(git --git-dir=\$R rev-parse refs/remotes/gh/live); OLD=\$(git --git-dir=\$R rev-parse main)
[ "\$NEW" = "\$OLD" ] && [ "\${1:-}" != "--force" ] && exit 0
git --git-dir=\$R update-ref refs/heads/main \$NEW
echo "\$(date '+%F %T') \$OLD -> \$NEW"
echo "\$OLD \$NEW refs/heads/main" | \$R/hooks/post-receive
SH
chmod +x /usr/local/bin/adzvio-deploy
echo '* * * * * root flock -n /tmp/adzvio-deploy.lock /usr/local/bin/adzvio-deploy >> /var/log/adzvio-deploy.log 2>&1' > /etc/cron.d/adzvio-deploy
touch /var/log/adzvio-deploy.log

echo "==> Deploying the app + website"
/usr/local/bin/adzvio-deploy --force

# ---------------------------------------------------------------- schema + admin
DB() { php -r '
  $c = []; foreach (file($argv[1]) as $l) if (preg_match("/putenv\(.(DB_[A-Z]+)=(.*).\);/", $l, $m)) $c[$m[1]] = $m[2];
  echo $c[$argv[2]] ?? "";' "$CFG" "$1"; }
DBH="$(DB DB_HOST)"; DBN="$(DB DB_NAME)"; DBU="$(DB DB_USER)"; DBP="$(DB DB_PASSWORD)"
export MYSQL_PWD="$DBP"
if ! mysql -h"$DBH" -u"$DBU" "$DBN" -N -e "SHOW TABLES LIKE 'users'" | grep -q users; then
  echo "==> Creating tables"
  git --git-dir="$REPO" show main:install/schema.sql | mysql -h"$DBH" -u"$DBU" "$DBN"
fi
ADMINS="$(mysql -h"$DBH" -u"$DBU" "$DBN" -N -e "SELECT COUNT(*) FROM users WHERE role='admin'")"
if [ "$ADMINS" = "0" ]; then
  echo "==> Admin account for $APP_DOMAIN"
  read -rp "   Admin name: " AN
  read -rp "   Admin email: " AE
  while :; do read -rsp "   Admin password (min 8 chars): " AP; echo; [ ${#AP} -ge 8 ] && break; echo "   Too short."; done
  AN="$AN" AE="$AE" AP="$AP" DBH="$DBH" DBN="$DBN" DBU="$DBU" php -r '
    $c = new mysqli(getenv("DBH"), getenv("DBU"), getenv("MYSQL_PWD"), getenv("DBN"));
    $s = $c->prepare("INSERT INTO users (name, username, email, password, role, status, plan) VALUES (?, ?, ?, ?, \"admin\", 1, \"pro\")");
    $n = getenv("AN"); $e = strtolower(trim(getenv("AE"))); $h = password_hash(getenv("AP"), PASSWORD_DEFAULT);
    $s->bind_param("ssss", $n, $n, $e, $h); $s->execute() or exit("!! could not create admin: " . $c->error . "\n");
    echo "   Admin created: $e\n";'
fi
unset MYSQL_PWD

# ---------------------------------------------------------------- SSL
ssl() {
  local d="$1" san="${2:-}"
  if [ "$(getent ahostsv4 "$d" | awk 'NR==1{print $1}')" != "$IP" ]; then echo "!! Skipping SSL for $d (DNS not pointing here yet)"; return; fi
  echo "==> SSL for $d"
  if [ -n "$san" ] && [ "$(getent ahostsv4 "$san" | awk 'NR==1{print $1}')" = "$IP" ]; then
    clpctl lets-encrypt:install:certificate --domainName="$d" --subjectAlternativeName="$san" || echo "!! SSL failed for $d"
  else
    clpctl lets-encrypt:install:certificate --domainName="$d" || echo "!! SSL failed for $d"
  fi
}
ssl "$APP_DOMAIN"
ssl "$ROOT_DOMAIN" "www.$ROOT_DOMAIN"

# ---------------------------------------------------------------- check
echo
echo "==> Checks"
code() { curl -s -o /dev/null -w "%{http_code} %{redirect_url}" --max-time 10 "$1" || echo "no answer"; }
echo "   Website:      $(code "https://$ROOT_DOMAIN/")"
echo "   Login page:   $(code "https://$APP_DOMAIN/a/login.php")"
echo "   Google click: $(code "https://$APP_DOMAIN/click.php?offer_id=1&aff_id=1&force_transparent=true&redirection_url=https%3A%2F%2F$ROOT_DOMAIN%2F")"
echo
echo "Done. Website: https://$ROOT_DOMAIN   App: https://$APP_DOMAIN/a/login.php"
echo "Deploys run by themselves every minute from GitHub branch $BRANCH. Manual: /usr/local/bin/adzvio-deploy"
