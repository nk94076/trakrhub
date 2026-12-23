#!/bin/bash
# One-time setup of the tracker APP on a CloudPanel server, for:
#   app.esarkariyojna.com  (login + click tracker)
# This does NOT touch the main site esarkariyojna.com (content site) at all.
# It sets up: local-config.php (DB + brand + owner), schema, admin/owner account,
# push-to-deploy from GitHub branch esarkariyojna-live (checked every minute), and SSL
# for the app domain only. Safe to run again: existing config, DB data and admin are kept.
set -euo pipefail

APP_DOMAIN="app.esarkariyojna.com"
APP_USER="esarkariyojna-app"
BRANCH="esarkariyojna-live"
GITHUB="https://github.com/nk94076/trakrhub.git"
REPO="/var/repo/esarkariyojna.git"
SLUG="esarkariyojna"
# Brand shown inside the app (not secret):
BRAND="esarkariyojna"
COMPANY="esarkariyojna"
SITE_URL="https://esarkariyojna.com"

die() { echo "!! $*"; exit 1; }
[ "$(id -u)" = 0 ] || die "Run as root"
command -v clpctl >/dev/null || die "clpctl not found. This script is for CloudPanel servers."
command -v git >/dev/null || apt-get install -y -q git >/dev/null
IP="$(hostname -I | awk '{print $1}')"

# ---------------------------------------------------------------- DNS
got="$(getent ahostsv4 "$APP_DOMAIN" | awk 'NR==1{print $1}' || true)"
if [ "$got" = "$IP" ]; then echo "==> DNS ok: $APP_DOMAIN -> $IP"
else echo "!! DNS: $APP_DOMAIN points to '${got:-nothing}', should be $IP. Add an A record (app -> $IP). SSL will fail until then."; fi

# ---------------------------------------------------------------- app site (create only if missing)
APP_DIR="$(ls -d /home/*/htdocs/"$APP_DOMAIN" 2>/dev/null | head -1 || true)"
if [ -z "$APP_DIR" ]; then
  PHPV="$(ls /etc/php 2>/dev/null | grep -E '^8\.[0-9]+$' | sort -V | tail -1 || true)"; PHPV="${PHPV:-8.3}"
  echo "==> Site $APP_DOMAIN not found. Creating it (PHP $PHPV, site user $APP_USER)."
  read -rsp "   Choose a CloudPanel site-user password for $APP_USER: " APP_PASS; echo
  clpctl site:add:php --domainName="$APP_DOMAIN" --phpVersion="$PHPV" --vhostTemplate='Generic' \
    --siteUser="$APP_USER" --siteUserPassword="$APP_PASS"
  APP_DIR="/home/$APP_USER/htdocs/$APP_DOMAIN"
fi
APP_USER="$(echo "$APP_DIR" | cut -d/ -f3)"
CFG="$APP_DIR/required/local-config.php"
echo "==> App folder: $APP_DIR"

# ---------------------------------------------------------------- local-config.php (DB + brand + owner)
if [ ! -f "$CFG" ]; then
  echo "==> Database + owner settings (you created the DB in CloudPanel already)"
  read -rp  "   DB name [esarkariyojna-app]: " DBN; DBN="${DBN:-esarkariyojna-app}"
  read -rp  "   DB user [esarkariyojna-app]: " DBU; DBU="${DBU:-esarkariyojna-app}"
  read -rsp "   DB password: " DBP; echo
  while :; do
    read -rp "   Owner email (full control + login audit): " OWNER_EMAIL
    [ -n "$OWNER_EMAIL" ] && [[ "$OWNER_EMAIL" == *@*.* ]] && break
    echo "   Enter a valid email."
  done
  # test the DB connection before writing config
  if ! MYSQL_PWD="$DBP" mysql -h127.0.0.1 -u"$DBU" "$DBN" -e "SELECT 1" >/dev/null 2>&1; then
    die "Could not connect to DB '$DBN' as '$DBU'. Check the name/user/password in CloudPanel and run again."
  fi
  mkdir -p "$APP_DIR/required"
  cat > "$CFG" <<PHP
<?php
// Server-only settings. Not in git; deploys never overwrite it.
putenv('DB_HOST=127.0.0.1');
putenv('DB_NAME=$DBN');
putenv('DB_USER=$DBU');
putenv('DB_PASSWORD=$DBP');
putenv('TRACKER_DOMAIN=$APP_DOMAIN');
putenv('APP_BRAND=$BRAND');
putenv('APP_COMPANY=$COMPANY');
putenv('APP_SITE_URL=$SITE_URL');
putenv('OWNER_EMAILS=$OWNER_EMAIL');
PHP
  chmod 600 "$CFG"
  echo "   Wrote $CFG (owner: $OWNER_EMAIL)"
else
  echo "==> Keeping existing $CFG"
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
  # remove server-only files from the public app folder
  rm -rf "$APP_DIR/install" "$APP_DIR/deploy" 2>/dev/null || true
  echo "==> Live: \$(git --git-dir="$REPO" log -1 --format='%h %s' main)"
done
HOOK
chmod +x "$REPO/hooks/post-receive"

cat > /usr/local/bin/${SLUG}-deploy <<SH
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
chmod +x /usr/local/bin/${SLUG}-deploy
echo "* * * * * root flock -n /tmp/${SLUG}-deploy.lock /usr/local/bin/${SLUG}-deploy >> /var/log/${SLUG}-deploy.log 2>&1" > /etc/cron.d/${SLUG}-deploy
touch /var/log/${SLUG}-deploy.log

echo "==> Deploying the app"
/usr/local/bin/${SLUG}-deploy --force

# ---------------------------------------------------------------- schema + admin/owner
DB() { php -r '
  $c = []; foreach (file($argv[1]) as $l) if (preg_match("/putenv\(.(DB_[A-Z]+|OWNER_EMAILS)=(.*).\);/", $l, $m)) $c[$m[1]] = $m[2];
  echo $c[$argv[2]] ?? "";' "$CFG" "$1"; }
DBN="$(DB DB_NAME)"; DBU="$(DB DB_USER)"; DBP="$(DB DB_PASSWORD)"; OWNER_EMAIL="$(DB OWNER_EMAILS)"
export MYSQL_PWD="$DBP"
if ! mysql -h127.0.0.1 -u"$DBU" "$DBN" -N -e "SHOW TABLES LIKE 'users'" | grep -q users; then
  echo "==> Creating tables"
  git --git-dir="$REPO" show main:install/schema.sql | mysql -h127.0.0.1 -u"$DBU" "$DBN"
fi
USERS="$(mysql -h127.0.0.1 -u"$DBU" "$DBN" -N -e "SELECT COUNT(*) FROM users")"
if [ "$USERS" = "0" ]; then
  echo "==> Owner account for $APP_DOMAIN (email: $OWNER_EMAIL)"
  read -rp "   Owner name: " AN
  while :; do read -rsp "   Owner password (min 8 chars): " AP; echo; [ ${#AP} -ge 8 ] && break; echo "   Too short."; done
  AN="$AN" AE="$OWNER_EMAIL" AP="$AP" DBN="$DBN" DBU="$DBU" php -r '
    $c = new mysqli("127.0.0.1", getenv("DBU"), getenv("MYSQL_PWD"), getenv("DBN"));
    $s = $c->prepare("INSERT INTO users (name, username, email, password, role, status, plan) VALUES (?, ?, ?, ?, \"admin\", 1, \"pro\")");
    $n = getenv("AN"); $e = strtolower(trim(getenv("AE"))); $h = password_hash(getenv("AP"), PASSWORD_DEFAULT);
    $s->bind_param("ssss", $n, $n, $e, $h); $s->execute() or exit("!! could not create owner: " . $c->error . "\n");
    echo "   Owner created: $e\n";'
fi
unset MYSQL_PWD

# ---------------------------------------------------------------- SSL (app domain only)
if [ "$(getent ahostsv4 "$APP_DOMAIN" | awk 'NR==1{print $1}')" = "$IP" ]; then
  echo "==> SSL for $APP_DOMAIN"
  clpctl lets-encrypt:install:certificate --domainName="$APP_DOMAIN" || echo "!! SSL failed for $APP_DOMAIN (retry after DNS is live)"
else
  echo "!! Skipping SSL for $APP_DOMAIN (DNS not pointing here yet)"
fi

# ---------------------------------------------------------------- check
echo
echo "==> Checks"
code() { curl -s -o /dev/null -w "%{http_code}" --max-time 10 "$1" || echo "no answer"; }
echo "   Login page:   $(code "https://$APP_DOMAIN/a/login.php")"
echo "   Google click: $(code "https://$APP_DOMAIN/click.php?offer_id=1&aff_id=1&force_transparent=true&redirection_url=https%3A%2F%2Fexample.com%2F")"
echo
echo "Done. App: https://$APP_DOMAIN/a/login.php"
echo "Deploys run by themselves every minute from GitHub branch $BRANCH. Manual: /usr/local/bin/${SLUG}-deploy"
