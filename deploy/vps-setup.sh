#!/usr/bin/env bash
# AdsTrackio — one-time push-to-deploy setup for a CloudPanel server.
# Run as root ON THE SERVER:   bash /root/vps-setup.sh
# (put adstrackio-live.patch in /root first to deploy the latest fix)
#
#  1. Creates the adstrackio.com PHP site in CloudPanel (if missing)
#  2. Writes DB settings to required/local-config.php (kept out of git)
#  3. Creates bare repo /var/repo/trakrhub.git; every push to main
#     is checked out into the site's htdocs automatically
#  4. Deploys GitHub code + adstrackio-live.patch now
#  5. Installs a Let's Encrypt certificate via CloudPanel
set -euo pipefail

DOMAIN="${DOMAIN:-adstrackio.com}"
SITE_USER="${SITE_USER:-adstrackio}"
PHP_VERSION="${PHP_VERSION:-8.3}"
REPO_DIR="/var/repo/trakrhub.git"
GITHUB="https://github.com/nk94076/trakrhub.git"
PATCH="/root/adstrackio-live.patch"

[ "$(id -u)" -eq 0 ] || { echo "Run as root"; exit 1; }
command -v clpctl >/dev/null || { echo "clpctl not found (is this CloudPanel?)"; exit 1; }
command -v git >/dev/null || apt-get install -y -qq git

# --- 1. Site -----------------------------------------------------------------
EXISTING_DIR="$(ls -d /home/*/htdocs/"$DOMAIN" 2>/dev/null | head -1 || true)"
if [ -n "$EXISTING_DIR" ]; then
  APP_DIR="$EXISTING_DIR"
  SITE_USER="$(echo "$APP_DIR" | cut -d/ -f3)"
  echo "==> Site exists: $APP_DIR (user $SITE_USER)"
  BACKUP="/root/adstrackio-backup-$(date +%Y%m%d-%H%M%S).tar.gz"
  tar czf "$BACKUP" -C "$APP_DIR" . && echo "    Backup of current files: $BACKUP"
else
  SITE_PASS="$(openssl rand -base64 18 | tr -dc 'A-Za-z0-9' | head -c 20)Aa1!"
  echo "==> Creating CloudPanel site $DOMAIN (PHP $PHP_VERSION)"
  clpctl site:add:php --domainName="$DOMAIN" --phpVersion="$PHP_VERSION" \
    --vhostTemplate='Generic' --siteUser="$SITE_USER" --siteUserPassword="$SITE_PASS"
  APP_DIR="/home/$SITE_USER/htdocs/$DOMAIN"
  echo "    Site user: $SITE_USER  password: $SITE_PASS  (save this)"
fi

# --- 2. DB config (local only, never in git) -----------------------------------
LOCAL_CFG="$APP_DIR/required/local-config.php"
mkdir -p "$APP_DIR/required"
if [ ! -f "$LOCAL_CFG" ]; then
  echo "==> Database settings"
  read -rp "Create a NEW database in CloudPanel? [y/N]: " NEWDB
  if [[ "$NEWDB" =~ ^[Yy]$ ]]; then
    DBN="adstrackio"; DBU="adstrackio"
    DBP="$(openssl rand -base64 18 | tr -dc 'A-Za-z0-9' | head -c 24)"
    clpctl db:add --domainName="$DOMAIN" --databaseName="$DBN" \
      --databaseUserName="$DBU" --databaseUserPassword="$DBP"
    DBH="127.0.0.1"
    echo "    New DB '$DBN' created (empty: import your SQL dump into it)"
  else
    read -rp "DB host [127.0.0.1]: " DBH; DBH="${DBH:-127.0.0.1}"
    read -rp "DB name: " DBN
    read -rp "DB user: " DBU
    read -rsp "DB password: " DBP; echo
  fi
  cat > "$LOCAL_CFG" <<PHP
<?php
// Server-only settings. Not tracked in git; deploys never overwrite it.
putenv('DB_HOST=$DBH');
putenv('DB_NAME=$DBN');
putenv('DB_USER=$DBU');
putenv('DB_PASSWORD=$DBP');
putenv('TRACKER_DOMAIN=$DOMAIN');
PHP
fi

# --- 3. Bare repo + auto-deploy hook -------------------------------------------
echo "==> Git push-to-deploy repo: $REPO_DIR"
if [ ! -f "$REPO_DIR/HEAD" ]; then
  mkdir -p "$(dirname "$REPO_DIR")"
  git clone -q --bare "$GITHUB" "$REPO_DIR"
  DEFAULT="$(git --git-dir="$REPO_DIR" symbolic-ref --short HEAD)"
  git --git-dir="$REPO_DIR" branch -f main "$DEFAULT"
  git --git-dir="$REPO_DIR" symbolic-ref HEAD refs/heads/main
fi
cat > "$REPO_DIR/hooks/post-receive" <<HOOK
#!/usr/bin/env bash
set -e
while read -r oldrev newrev ref; do
  [ "\$ref" = "refs/heads/main" ] || continue
  echo "==> Deploying main to $APP_DIR"
  git --work-tree="$APP_DIR" --git-dir="$REPO_DIR" checkout -f main
  chown -R $SITE_USER:$SITE_USER "$APP_DIR"
  find "$APP_DIR" -type d -exec chmod 755 {} +
  find "$APP_DIR" -type f -exec chmod 644 {} +
  chmod 600 "$APP_DIR/required/local-config.php" 2>/dev/null || true
  echo "==> Live: \$(git --git-dir="$REPO_DIR" log -1 --format='%h %s' main)"
done
HOOK
chmod +x "$REPO_DIR/hooks/post-receive"

# --- 4. Deploy now (GitHub code + latest patch) --------------------------------
if [ -f "$PATCH" ]; then
  echo "==> Applying $PATCH"
  TMP="$(mktemp -d)"
  git clone -q "$REPO_DIR" "$TMP"
  git -C "$TMP" -c user.name=deploy -c user.email=deploy@"$DOMAIN" am -q --keep-cr "$PATCH" || {
    git -C "$TMP" am --abort || true; echo "!! patch failed"; exit 1; }
  git -C "$TMP" push -q origin HEAD:main
  rm -rf "$TMP"
else
  echo "==> No patch file, deploying current main"
  OLD="$(git --git-dir="$REPO_DIR" rev-parse main)"
  echo "0 $OLD refs/heads/main" | "$REPO_DIR/hooks/post-receive"
fi

# --- 5. SSL --------------------------------------------------------------------
echo "==> Let's Encrypt for $DOMAIN"
clpctl lets-encrypt:install:certificate --domainName="$DOMAIN" || \
  echo "!! SSL failed: point $DOMAIN A record to this server, then rerun: clpctl lets-encrypt:install:certificate --domainName=$DOMAIN"

cat <<DONE

==== Done ====
Test:
  curl -sI "https://$DOMAIN/click.php?offer_id=1&aff_id=1&force_transparent=true&redirection_url=https%3A%2F%2Fexample.org%2F"
Future deploys from your PC (inside your trakrhub clone):
  git remote add vps root@$(hostname -I | cut -d' ' -f1):$REPO_DIR   # once
  git push vps HEAD:main
DONE
