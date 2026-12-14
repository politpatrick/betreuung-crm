#!/usr/bin/env bash
# paperless-ngx und ONLYOFFICE Docs auf macOS in Docker (Colima, ohne Docker Desktop)
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Aufruf:
#   bash install-dienste-macos.sh              # installieren, starten oder aktualisieren
#   bash install-dienste-macos.sh --status     # Zustand anzeigen
#   bash install-dienste-macos.sh --stop       # Dienste stoppen
#   bash install-dienste-macos.sh --start      # Dienste starten
#   bash install-dienste-macos.sh --uninstall  # Container entfernen (Daten-Volumes bleiben)
#
# Anpassbar: BETREUUNG_DIENSTE=~/Betreuung-Dienste  ESPO_PORT=8090
# Versionen und Ports: tools/dienste/compose.yaml bzw. Variablen in der env-Datei
# (~/Library/Application Support/Betreuung/dienste.env).
set -euo pipefail

HIER="$(cd "$(dirname "$0")" && pwd)"
COMPOSE_FILE="$HIER/dienste/compose.yaml"
DIENSTE="${BETREUUNG_DIENSTE:-$HOME/Betreuung-Dienste}"
ESPO_PORT="${ESPO_PORT:-8090}"
CONF_DIR="$HOME/Library/Application Support/Betreuung"
ENV_FILE="$CONF_DIR/dienste.env"

log()  { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33mWarnung: %s\033[0m\n' "$*"; }
die()  { printf '\033[1;31mFehler: %s\033[0m\n' "$*" >&2; exit 1; }
dc()   { docker compose -f "$COMPOSE_FILE" --env-file "$ENV_FILE" "$@"; }
zufall() { openssl rand -hex "$1"; }

case "${1:-}" in
  --status) colima status 2>&1 || true; dc ps; exit 0 ;;
  --stop)   dc stop; exit 0 ;;
  --start)  colima status >/dev/null 2>&1 || colima start; dc up -d; exit 0 ;;
  --uninstall)
    dc down
    echo "Container entfernt. Daten-Volumes bleiben (docker volume ls | grep betreuung); löschen mit: docker compose … down -v"
    exit 0 ;;
  "") ;;
  *) die "Unbekannte Option: $1" ;;
esac

log "Prüfe Voraussetzungen"
[[ "$(uname -s)" == "Darwin" ]] || die "Dieses Skript ist für macOS. Auf Linux: docker compose mit tools/dienste/compose.yaml."
command -v brew >/dev/null || die "Homebrew fehlt: https://brew.sh"

log "Installiere Colima, Docker-Kommandozeile und Compose (Homebrew)"
for p in colima docker docker-compose; do brew list "$p" >/dev/null 2>&1 || brew install "$p"; done
mkdir -p "$HOME/.docker/cli-plugins"
ln -sfn "$(brew --prefix)/opt/docker-compose/bin/docker-compose" "$HOME/.docker/cli-plugins/docker-compose"

log "Ordner $DIENSTE (Eingangsordner für Scans, Farbthema für ONLYOFFICE)"
mkdir -p "$DIENSTE/paperless-eingang" "$DIENSTE/onlyoffice-thema"
# Colima gibt nur $DIENSTE an die Container frei – darum liegt die Themen-Datei dort (Quelle: tools/onlyoffice-thema.py)
cp "$HIER"/dienste/onlyoffice/betreuung-*.json "$DIENSTE/onlyoffice-thema/"

log "Starte Colima (4 CPU, 8 GB RAM) mit Zugriff auf $DIENSTE"
if ! colima status >/dev/null 2>&1; then
  colima start --cpu 4 --memory 8 --disk 60 --mount "$DIENSTE:w"
fi
brew services start colima >/dev/null 2>&1 || warn "Autostart von Colima nicht eingerichtet (brew services start colima)."

log "Zugangsdaten"
mkdir -p "$CONF_DIR"
if [[ ! -s "$ENV_FILE" ]]; then
  (umask 077; cat > "$ENV_FILE" <<ENV
PAPERLESS_DB_PASSWORD=$(zufall 16)
PAPERLESS_SECRET_KEY=$(zufall 32)
PAPERLESS_ADMIN_USER=admin
PAPERLESS_ADMIN_PASSWORD=$(zufall 8)
PAPERLESS_EINGANG=$DIENSTE/paperless-eingang
ONLYOFFICE_JWT_SECRET=$(zufall 32)
HOST_UID=$(id -u)
HOST_GID=$(id -g)
ENV
  )
fi
# Später hinzugekommene Werte in bestehenden Einrichtungen ergänzen (vorhandene bleiben unverändert)
ergaenze() { grep -q "^$1=" "$ENV_FILE" || (umask 077; printf '%s=%s\n' "$1" "$2" >> "$ENV_FILE"); }
ergaenze POCKET_ID_ENCRYPTION_KEY "$(openssl rand -base64 32)"
ergaenze ONLYOFFICE_THEMA "$DIENSTE/onlyoffice-thema"
echo "gespeichert in: $ENV_FILE"
# shellcheck disable=SC1090
source "$ENV_FILE"

log "Lade und starte die Dienste (beim ersten Mal ca. 5 GB)"
dc pull
dc up -d

warte() { # $1 Name, $2 URL, $3 Prüfung (grep -E)
  printf 'Warte auf %s ' "$1"
  for _ in $(seq 1 120); do
    if curl -s -m 3 -o /dev/null -w '%{http_code} ' "$2" 2>/dev/null | grep -qE "$3"; then echo ' bereit.'; return 0; fi
    printf '.'; sleep 3
  done
  echo; die "$1 antwortet nicht. Logs: docker compose -f $COMPOSE_FILE logs"
}
warte paperless "http://localhost:8000/api/" '^(200|302|401|403) '
warte ONLYOFFICE "http://localhost:8091/healthcheck" '^200 '
warte "Pocket ID" "http://localhost:1411/.well-known/openid-configuration" '^200 '

log "API-Token für EspoCRM"
TOKEN="$(curl -s -X POST -d "username=$PAPERLESS_ADMIN_USER&password=$PAPERLESS_ADMIN_PASSWORD" http://localhost:8000/api/token/ \
  | sed -n 's/.*"token": *"\([^"]*\)".*/\1/p')"
[[ -n "$TOKEN" ]] || warn "Token nicht erhalten – in paperless unter Profil → API-Auth-Token erzeugen."

if [[ -n "$TOKEN" ]] && ! curl -s -H "Authorization: Token $TOKEN" "http://localhost:8000/api/tags/?is_inbox_tag=true" | grep -q '"count": *[1-9]'; then
  log "Lege das Posteingangs-Tag an (neue Scans bekommen es automatisch)"
  curl -s -o /dev/null -w 'HTTP %{http_code}\n' -H "Authorization: Token $TOKEN" -H 'Content-Type: application/json' \
    -d '{"name":"Posteingang","is_inbox_tag":true,"color":"#e5534b","matching_algorithm":0}' http://localhost:8000/api/tags/
fi

log "Prüfe, ob die Dienste EspoCRM erreichen"
ESPO_URL="http://host.docker.internal:$ESPO_PORT"
for s in paperless onlyoffice; do
  CODE="$(dc exec -T "$s" curl -s -o /dev/null -m 5 -w '%{http_code}' "$ESPO_URL/" 2>/dev/null || true)"
  if [[ "$CODE" =~ ^(200|301|302)$ ]]; then echo "$s → EspoCRM: erreichbar (HTTP $CODE)"; else warn "$s erreicht EspoCRM unter $ESPO_URL nicht (HTTP ${CODE:-–})."; fi
done

cat <<INFO

Fertig.

paperless-ngx   http://localhost:8000   Benutzer $PAPERLESS_ADMIN_USER, Passwort $PAPERLESS_ADMIN_PASSWORD
                Eingangsordner für Scans: $DIENSTE/paperless-eingang
ONLYOFFICE      http://localhost:8091
Pocket ID       http://localhost:1411   eine Anmeldung für CRM und paperless: tools/anmeldung-einrichten.sh

In EspoCRM unter Administration → Integrationen eintragen:

  paperless-ngx:  Adresse (vom Server aus)        http://127.0.0.1:8000
                  API-Token                       ${TOKEN:-(siehe oben)}
                  Adresse für Links im Browser    http://localhost:8000
                  EspoCRM-Adresse für paperless   $ESPO_URL

  ONLYOFFICE:     Adresse des Document Servers    http://localhost:8091
                  JWT-Geheimnis                   $ONLYOFFICE_JWT_SECRET
                  EspoCRM-Adresse für ONLYOFFICE  $ESPO_URL

Danach im Posteingang „Personen-Tags abgleichen“ und „Fristen-Webhook einrichten“.
INFO
