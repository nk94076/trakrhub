#!/bin/bash
# Copies website/ from the app checkout to the adstrackio.com CloudPanel site and fills in
# {{ADDRESS}}, {{EMAIL}}, {{PHONE}} from /etc/adstrackio-site.env.
# First run: if that file is missing, the values are read from the current live contact page.
set -e
APP=$(ls -d /home/*/htdocs/app.adstrackio.com 2>/dev/null | head -1)
ROOT=$(ls -d /home/*/htdocs/adstrackio.com 2>/dev/null | head -1)
[ -n "$APP" ] && [ -n "$ROOT" ] && [ -d "$APP/website" ] || { echo "website sync: nothing to do"; exit 0; }
ENVF=/etc/adstrackio-site.env
if [ ! -f "$ENVF" ]; then
  php -r '
    $h = @file_get_contents($argv[1]) ?: "";
    $g = function ($re) use ($h) { return preg_match($re, $h, $m) ? trim(html_entity_decode(strip_tags($m[1]))) : ""; };
    $v = ["SITE_EMAIL" => $g("#mailto:([^\"]+)\"#"), "SITE_PHONE" => $g("#<h3>Phone</h3><p>(.*?)<br>#s"), "SITE_ADDRESS" => $g("#<h3>Office</h3><p>[^<]*<br>(.*?)</p>#s")];
    foreach ($v as $k => $x) { if (strpos($x, "{{") !== false) $x = ""; echo $k, "=", escapeshellarg($x), "\n"; }
  ' "$ROOT/contact/index.html" > "$ENVF"
  chmod 600 "$ENVF"
  echo "website sync: saved company details to $ENVF (edit it to change them):"; cat "$ENVF"
fi
set -a; . "$ENVF"; set +a
cp -r "$APP/website/." "$ROOT/"
SITE_ROOT="$ROOT" php -r '
  $r = ["{{ADDRESS}}" => getenv("SITE_ADDRESS") ?: "India", "{{EMAIL}}" => getenv("SITE_EMAIL") ?: "support@adstrackio.com", "{{PHONE}}" => getenv("SITE_PHONE") ?: ""];
  $r = array_map(fn($x) => htmlspecialchars($x, ENT_QUOTES, "UTF-8"), $r);
  $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(getenv("SITE_ROOT"), FilesystemIterator::SKIP_DOTS));
  $n = 0; foreach ($it as $f) if (preg_match("/\.html$/", $f)) { $s = file_get_contents($f); $t = strtr($s, $r); if ($t !== $s) { file_put_contents($f, $t); $n++; } }
  echo "website sync: filled details in $n pages\n";'
U=$(stat -c %U "$ROOT"); chown -R "$U:$U" "$ROOT"
find "$ROOT" -type d -exec chmod 755 {} +; find "$ROOT" -type f -exec chmod 644 {} +
rm -rf "$APP/website"   # don't serve a second copy on app.adstrackio.com
echo "website sync: live at https://adstrackio.com/"
