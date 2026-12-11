#!/usr/bin/env bash
# EspoCRM-Testinstallation auf macOS (Homebrew: php@8.4 + MariaDB + nginx)
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Aufruf:
#   bash install-espocrm.sh              # installieren
#   bash install-espocrm.sh --cron       # nur Hintergrundjobs (cron.php jede Minute) einrichten
#   bash install-espocrm.sh --uninstall  # alles wieder entfernen
#
# Anpassbar über Umgebungsvariablen:
#   ESPO_DIR=~/Sites/espocrm  ESPO_PORT=8090  ESPOCRM_VERSION=9.x.y  DB_PASS=espocrm
set -euo pipefail

ESPO_DIR="${ESPO_DIR:-$HOME/Sites/espocrm}"
ESPO_PORT="${ESPO_PORT:-8090}"          # nicht 8080: dort lauscht Homebrews nginx-Standardserver
PHP_FORMULA="php@8.4"
DB_NAME="espocrm"
DB_USER="espocrm"
DB_PASS="${DB_PASS:-espocrm}"

log()  { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33mWarnung: %s\033[0m\n' "$*"; }
die()  { printf '\033[1;31mFehler: %s\033[0m\n' "$*" >&2; exit 1; }

[[ "$(uname -s)" == "Darwin" ]] || die "Dieses Skript ist für macOS gedacht."
command -v brew >/dev/null || die "Homebrew nicht gefunden."

BREW_PREFIX="$(brew --prefix)"
NGINX_CONF="$BREW_PREFIX/etc/nginx/servers/espocrm.conf"
PHP_INI_DIR="$BREW_PREFIX/etc/php/8.4/conf.d"
PHP_INI="$PHP_INI_DIR/99-espocrm.ini"

# ---------------------------------------------------------------- Hintergrundjobs (cron)
# EspoCRM braucht für geplante Aufgaben (Fristen nachholen, Vergütungsanträge, E-Mail-Abruf) einen Aufruf
# von cron.php jede Minute. Auf dem Mac übernimmt das ein LaunchAgent des Benutzers.
CRON_LABEL="de.betreuung.espocrm.cron"
CRON_PLIST="$HOME/Library/LaunchAgents/$CRON_LABEL.plist"

cron_einrichten() {
  local php_bin="$1"
  mkdir -p "$HOME/Library/LaunchAgents" "$HOME/Library/Logs"
  cat > "$CRON_PLIST" <<PLIST
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0"><dict>
  <key>Label</key><string>$CRON_LABEL</string>
  <key>ProgramArguments</key><array><string>$php_bin</string><string>-f</string><string>cron.php</string></array>
  <key>WorkingDirectory</key><string>$ESPO_DIR</string>
  <key>StartInterval</key><integer>60</integer>
  <key>RunAtLoad</key><true/>
  <key>StandardErrorPath</key><string>$HOME/Library/Logs/espocrm-cron.log</string>
</dict></plist>
PLIST
  launchctl bootout "gui/$(id -u)/$CRON_LABEL" >/dev/null 2>&1 || true
  launchctl bootstrap "gui/$(id -u)" "$CRON_PLIST"
  echo "Hintergrundjobs laufen jede Minute ($CRON_PLIST, Fehler: ~/Library/Logs/espocrm-cron.log)."
}

if [[ "${1:-}" == "--cron" ]]; then
  [[ -f "$ESPO_DIR/cron.php" ]] || die "Keine EspoCRM-Installation in $ESPO_DIR."
  log "Richte Hintergrundjobs ein"
  cron_einrichten "$(brew --prefix "$PHP_FORMULA")/bin/php"
  exit 0
fi

# ---------------------------------------------------------------- Deinstallation
if [[ "${1:-}" == "--uninstall" ]]; then
  log "Entferne EspoCRM-Testinstallation"
  if command -v mariadb >/dev/null && mariadb-admin ping >/dev/null 2>&1; then
    mariadb -u "$(whoami)" -e "DROP DATABASE IF EXISTS \`$DB_NAME\`; DROP USER IF EXISTS '$DB_USER'@'localhost';" || warn "DB konnte nicht entfernt werden."
  fi
  launchctl bootout "gui/$(id -u)/$CRON_LABEL" >/dev/null 2>&1 || true
  rm -f "$NGINX_CONF" "$PHP_INI" "$CRON_PLIST"
  rm -rf "$ESPO_DIR"
  brew services stop nginx        >/dev/null 2>&1 || true
  brew services stop "$PHP_FORMULA" >/dev/null 2>&1 || true
  brew services stop mariadb      >/dev/null 2>&1 || true
  echo
  echo "Fertig. Dienste gestoppt, Dateien und Datenbank entfernt."
  echo "Pakete komplett löschen (falls sonst nicht gebraucht):"
  echo "  brew uninstall nginx $PHP_FORMULA mariadb"
  exit 0
fi

# ---------------------------------------------------------------- 1. Pakete
log "Installiere Pakete ($PHP_FORMULA, mariadb, nginx)"
for f in "$PHP_FORMULA" mariadb nginx; do
  brew list --formula "$f" >/dev/null 2>&1 || brew install "$f"
done
PHP_BIN="$(brew --prefix "$PHP_FORMULA")/bin/php"

# ---------------------------------------------------------------- 2. PHP-Einstellungen
log "Setze PHP-Einstellungen für EspoCRM"
mkdir -p "$PHP_INI_DIR"
cat > "$PHP_INI" <<'EOF'
memory_limit = 256M
max_execution_time = 180
max_input_time = 180
post_max_size = 50M
upload_max_filesize = 50M
EOF

missing=""
PHP_MODULES="$("$PHP_BIN" -m)"
for ext in pdo_mysql gd openssl zip mbstring iconv curl xml exif; do
  grep -qix "$ext" <<<"$PHP_MODULES" || missing="$missing $ext"
done
[[ -z "$missing" ]] || warn "Fehlende PHP-Erweiterungen:$missing"

# ---------------------------------------------------------------- 3. Dienste
log "Starte Dienste"
brew services restart mariadb
brew services restart "$PHP_FORMULA"

printf 'Warte auf MariaDB'
for _ in $(seq 1 30); do
  mariadb-admin ping >/dev/null 2>&1 && break
  printf '.'; sleep 1
done
echo
mariadb-admin ping >/dev/null 2>&1 || die "MariaDB startet nicht (brew services list prüfen)."

# ---------------------------------------------------------------- 4. Datenbank
log "Lege Datenbank '$DB_NAME' und Benutzer '$DB_USER' an"
mariadb -u "$(whoami)" <<SQL
CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
FLUSH PRIVILEGES;
SQL

# ---------------------------------------------------------------- 5. EspoCRM herunterladen
if [[ -f "$ESPO_DIR/public/index.php" ]]; then
  log "EspoCRM liegt bereits in $ESPO_DIR – überspringe Download"
else
  log "Lade EspoCRM herunter"
  ZIP_URL=""
  if [[ -n "${ESPOCRM_VERSION:-}" ]]; then
    ZIP_URL="https://www.espocrm.com/downloads/EspoCRM-${ESPOCRM_VERSION}.zip"
  else
    RELEASE_JSON="$(curl -fsSL https://api.github.com/repos/espocrm/espocrm/releases/latest || true)"
    ZIP_URL="$(printf '%s' "$RELEASE_JSON" \
      | grep -o '"browser_download_url": *"[^"]*/EspoCRM-[0-9.]*\.zip"' \
      | head -1 | sed 's/.*"\(https[^"]*\)"/\1/' || true)"
    if [[ -z "$ZIP_URL" ]]; then
      VER="$(printf '%s' "$RELEASE_JSON" | grep -o '"tag_name": *"[^"]*"' | head -1 | sed 's/.*"\([^"]*\)"$/\1/' || true)"
      [[ -n "$VER" ]] || die "Version nicht ermittelbar. Bitte so aufrufen: ESPOCRM_VERSION=9.x.y bash $0"
      ZIP_URL="https://www.espocrm.com/downloads/EspoCRM-${VER}.zip"
    fi
  fi
  echo "Quelle: $ZIP_URL"

  TMP="$(mktemp -d)"
  trap 'rm -rf "$TMP"' EXIT
  curl -fL --progress-bar -o "$TMP/espocrm.zip" "$ZIP_URL" || die "Download fehlgeschlagen."
  unzip -q "$TMP/espocrm.zip" -d "$TMP/x"   || die "ZIP-Datei ungültig."

  SRC="$(dirname "$(find "$TMP/x" -maxdepth 3 -path '*/public/index.php' | head -1)")"
  SRC="$(dirname "$SRC")"
  [[ -f "$SRC/public/index.php" ]] || die "Unerwarteter ZIP-Aufbau (public/index.php fehlt)."

  mkdir -p "$ESPO_DIR"
  cp -R "$SRC"/. "$ESPO_DIR"/
fi
chmod -R u+rwX "$ESPO_DIR"

# ---------------------------------------------------------------- 6. nginx
log "Konfiguriere nginx auf Port $ESPO_PORT"
mkdir -p "$(dirname "$NGINX_CONF")"
cat > "$NGINX_CONF" <<'EOF'
server {
    listen 127.0.0.1:__PORT__;   # nur dieser Rechner; Container erreichen ihn über host.docker.internal
    listen [::1]:__PORT__;
    server_name localhost;
    root __ROOT__/public;
    index index.php;
    client_max_body_size 50M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass 127.0.0.1:9000;
        fastcgi_index index.php;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_read_timeout 180;
    }

    location /api/v1/ {
        if (!-e $request_filename) {
            rewrite ^/api/v1/(.*)$ /api/v1/index.php last;
            break;
        }
    }

    location /portal/ {
        try_files $uri $uri/ /portal/index.php?$query_string;
    }

    location /client {
        root __ROOT__;
        autoindex off;
    }

    location ~ /\.ht {
        deny all;
    }
}
EOF
sed -i '' -e "s|__PORT__|$ESPO_PORT|g" -e "s|__ROOT__|$ESPO_DIR|g" "$NGINX_CONF"

nginx -t || die "nginx-Konfiguration fehlerhaft (siehe oben)."
brew services restart nginx

# ---------------------------------------------------------------- 7. Prüfen
log "Prüfe Erreichbarkeit"
URL="http://localhost:$ESPO_PORT"
CODE="000"
for _ in $(seq 1 15); do
  CODE="$(curl -s -o /dev/null -w '%{http_code}' "$URL" || true)"
  [[ "$CODE" =~ ^(200|302)$ ]] && break
  sleep 1
done

log "Richte Hintergrundjobs ein"
cron_einrichten "$PHP_BIN"

if [[ "$CODE" =~ ^(200|302)$ ]]; then
  log "Fertig – EspoCRM antwortet (HTTP $CODE)"
else
  warn "EspoCRM antwortet mit HTTP $CODE. 502 = php-fpm läuft nicht (brew services list)."
fi

cat <<EOF

  Öffne:      $URL
  Installer-Daten für die Datenbank:
    Host:       localhost
    Datenbank:  $DB_NAME
    Benutzer:   $DB_USER
    Passwort:   $DB_PASS

  Hintergrundjobs (cron.php) laufen jede Minute über den LaunchAgent $CRON_LABEL.

  Wieder entfernen:  bash $0 --uninstall
EOF

open "$URL" 2>/dev/null || true
