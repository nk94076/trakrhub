#!/usr/bin/env bash
# One-time setup on the VPS (194.238.17.116) so that `git push vps main`
# deploys AdsTrackio live. Run as root:   bash vps-setup.sh
#
# What it does:
#   1. Installs git, nginx, PHP-FPM (+mysqli), certbot if missing
#   2. Creates bare repo /var/repo/trakrhub.git with a post-receive hook
#      that checks out main into /var/www/adstrackio and reloads PHP-FPM
#   3. Passes TRACKER_DOMAIN + DB credentials to PHP via the FPM pool
#   4. Creates an nginx vhost for adstrackio.com (if none exists) + HTTPS
set -euo pipefail

DOMAIN="${DOMAIN:-adstrackio.com}"
APP_DIR="${APP_DIR:-/var/www/adstrackio}"
REPO_DIR="${REPO_DIR:-/var/repo/trakrhub.git}"
BRANCH="${BRANCH:-main}"

[ "$(id -u)" -eq 0 ] || { echo "Run as root"; exit 1; }

echo "==> Packages"
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq
apt-get install -y -qq git nginx php-fpm php-mysql php-curl php-mbstring certbot python3-certbot-nginx >/dev/null

PHPV="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
FPM_SVC="php${PHPV}-fpm"
FPM_SOCK="/run/php/php${PHPV}-fpm.sock"
POOL="/etc/php/${PHPV}/fpm/pool.d/www.conf"
echo "    PHP ${PHPV}, socket ${FPM_SOCK}"

echo "==> Bare repo + deploy hook"
mkdir -p "$REPO_DIR" "$APP_DIR"
[ -f "$REPO_DIR/HEAD" ] || git init -q --bare "$REPO_DIR"
cat > "$REPO_DIR/hooks/post-receive" <<HOOK
#!/usr/bin/env bash
set -e
while read -r oldrev newrev ref; do
  if [ "\$ref" = "refs/heads/${BRANCH}" ]; then
    echo "==> Deploying ${BRANCH} to ${APP_DIR}"
    git --work-tree="${APP_DIR}" --git-dir="${REPO_DIR}" checkout -f "${BRANCH}"
    chown -R www-data:www-data "${APP_DIR}"
    find "${APP_DIR}" -type d -exec chmod 755 {} +
    find "${APP_DIR}" -type f -exec chmod 644 {} +
    systemctl reload ${FPM_SVC} || true
    echo "==> Live: \$(git --git-dir="${REPO_DIR}" log -1 --format='%h %s' ${BRANCH})"
  fi
done
HOOK
chmod +x "$REPO_DIR/hooks/post-receive"

echo "==> PHP env (TRACKER_DOMAIN + DB)"
if ! grep -q 'env\[TRACKER_DOMAIN\]' "$POOL"; then
  read -rp "DB host [localhost]: " DBH; DBH="${DBH:-localhost}"
  read -rp "DB name: " DBN
  read -rp "DB user: " DBU
  read -rsp "DB password: " DBP; echo
  cat >> "$POOL" <<ENV

; AdsTrackio
env[TRACKER_DOMAIN] = ${DOMAIN}
env[DB_HOST] = ${DBH}
env[DB_NAME] = ${DBN}
env[DB_USER] = ${DBU}
env[DB_PASSWORD] = "${DBP}"
ENV
  chmod 640 "$POOL"
fi
systemctl restart "$FPM_SVC"

echo "==> nginx vhost"
VHOST="/etc/nginx/sites-available/${DOMAIN}"
if ! grep -rqs "server_name.*${DOMAIN}" /etc/nginx/sites-enabled/; then
  cat > "$VHOST" <<NGX
server {
    listen 80;
    server_name ${DOMAIN} www.${DOMAIN};
    root ${APP_DIR};
    index index.php;

    location ~ /\.git { deny all; }
    location ~ ^/(required|Core|Models|Middleware)/ { deny all; }
    location ~ \.(sql|ini|zip|sh)\$ { deny all; }

    location / { try_files \$uri \$uri/ /index.php?\$query_string; }
    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:${FPM_SOCK};
    }
}
NGX
  ln -sf "$VHOST" "/etc/nginx/sites-enabled/${DOMAIN}"
  rm -f /etc/nginx/sites-enabled/default
fi
nginx -t && systemctl reload nginx

echo "==> HTTPS (needs ${DOMAIN} A record -> this server)"
certbot --nginx -d "$DOMAIN" -d "www.${DOMAIN}" --non-interactive --agree-tos \
  --register-unsafely-without-email --redirect || \
  echo "!! certbot failed: check DNS of ${DOMAIN} points to $(curl -s4 ifconfig.me), then rerun: certbot --nginx -d ${DOMAIN}"

cat <<DONE

Setup complete. On your PC (inside the trakrhub repo) run once:
  git remote add vps root@$(curl -s4 ifconfig.me):${REPO_DIR}
Then every deploy is just:
  git push vps ${BRANCH}
DONE
