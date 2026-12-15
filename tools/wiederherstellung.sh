#!/usr/bin/env bash
# Probelauf der Wiederherstellung: spielt eine verschlüsselte Sicherung (tools/sicherung.sh) in eine leere, getrennte
# Testinstanz ein – EspoCRM samt Uploads und Konfiguration, paperless-ngx, Pocket ID – und prüft, ob alles da ist und
# zusammenspielt. Die laufende Instanz wird nur gelesen (Programmcode von EspoCRM, Zahlen zum Vergleich). Die Testinstanz
# schreibt nichts nach außen (compose.test.yaml; Mailkonten und paperless-Workflows aus, Adressen auf die Testdienste).
# Der private Schlüssel wird nur im Speicher entschlüsselt; Klartext liegt nur in der Testinstanz selbst.
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Aufruf:
#   bash tools/wiederherstellung.sh --test ORDNER --schluessel /Volumes/STICK/betreuung-sicherung.age [--behalten]
#        ohne --behalten wird die Testinstanz nach bestandener Prüfung abgebaut; mit --behalten bleibt sie unter
#        http://localhost:8092 (CRM), :18000 (paperless), :11411 (Pocket ID) stehen
#   bash tools/wiederherstellung.sh --abbauen     # Testinstanz vollständig entfernen
#
# Anpassbar: ESPO_DIR=~/Sites/espocrm (laufende Instanz, Quelle des Programmcodes), SICHERUNG_DB_ADMIN=mariadb
set -euo pipefail

HIER="$(cd "$(dirname "$0")" && pwd)"
COMPOSE_FILE="$HIER/dienste/compose.yaml"
COMPOSE_TEST="$HIER/dienste/compose.test.yaml"
ROUTER="$HIER/dienste/espocrm-test-router.php"
ESPO="${ESPO_DIR:-$HOME/Sites/espocrm}"
ADMIN="${SICHERUNG_DB_ADMIN:-mariadb}"   # Konto, das Datenbanken und Benutzer anlegen darf (Homebrew: eigener Mac-Benutzer)
EXPORT=/usr/src/paperless/export

# Die Testinstanz – fest, damit --abbauen nie etwas anderes trifft
PROJEKT=betreuung-test
TEST_DIR="$HOME/Sites/espocrm-test"
TEST_DB=espocrm_test
TEST_PORT=8092 PAPERLESS_TEST_PORT=18000 POCKET_ID_TEST_PORT=11411
EINGANG="$HOME/Betreuung-Dienste/test-eingang"   # Colima gibt nur ~/Betreuung-Dienste frei
PID_DATEI="$TEST_DIR/data/php-server.pid"

if [[ -t 1 ]]; then log() { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }; else log() { printf '\n%s ==> %s\n' "$(date '+%F %T')" "$*"; }; fi
die() { printf '\033[1;31mFehler: %s\033[0m\n' "$*" >&2; exit 1; }
ENV_TEST="" TMPD="" ID="" ANGELEGT=""
dct() { docker compose -p "$PROJEKT" -f "$COMPOSE_FILE" -f "$COMPOSE_TEST" --env-file "$ENV_TEST" "$@"; }
entschluesseln() { age -d -i <(printf '%s\n' "$ID") "$ORDNER/$1.age"; }
env_wert() { sed -n "s/^$1=//p" "$ENV_TEST" | tail -1 | sed -e 's/^"//' -e 's/"$//'; }
test_sql() { mariadb --defaults-extra-file="$TMPD/test-db.cnf" -N "$TEST_DB" "$@"; }
belegt() { nc -z 127.0.0.1 "$1" 2>/dev/null; }

aufraeumen() {
    local rc=$?
    ID=""
    [[ -n "$TMPD" ]] && rm -rf "$TMPD"
    [[ $rc == 0 || -z "$ANGELEGT" ]] && return
    # EspoCRM schreibt Fehler der PHP-Schritte nur in sein Protokoll
    if ls "$TEST_DIR"/data/logs/espo-*.log >/dev/null 2>&1; then
        echo "Letzter Eintrag im EspoCRM-Protokoll der Testinstanz:" >&2
        grep -h 'ERROR\|CRITICAL' "$TEST_DIR"/data/logs/espo-*.log | tail -1 | cut -c1-400 >&2
    fi
    printf '\nDie Testinstanz bleibt zur Fehlersuche stehen. Entfernen: bash tools/wiederherstellung.sh --abbauen\n' >&2
}

warten_auf() {   # warten_auf URL SEKUNDEN – bis der Dienst selbst antwortet (5xx kommt vom Vorschaltdienst, solange er startet)
    local i code
    for ((i = 0; i < $2; i += 3)); do
        code="$(curl -s -o /dev/null -w '%{http_code}' "$1" || true)"
        [[ "$code" != 000 && "$code" != 5?? ]] && return 0
        sleep 3
    done
    die "$1 antwortet nicht nach $2 s."
}

abbauen() {
    [[ "$PROJEKT" != betreuung && "$TEST_DIR" == "$HOME/Sites/espocrm-test" ]] || die "Falsches Ziel für --abbauen."
    log "Testinstanz entfernen"
    if [[ -f "$PID_DATEI" ]]; then kill "$(cat "$PID_DATEI")" 2>/dev/null || true; fi
    docker compose -p "$PROJEKT" down -v --remove-orphans 2>&1 | grep -v '^$' || true
    $ADMIN <<SQL
DROP DATABASE IF EXISTS \`$TEST_DB\`;
DROP USER IF EXISTS '$TEST_DB'@'localhost';
SQL
    rm -rf "$TEST_DIR" "$EINGANG"
    echo "Testinstanz entfernt."
}

probelauf() {
    local behalten="$1" schluessel="$2"
    [[ -n "$ORDNER" && -f "$ORDNER/pruefsummen.sha256" ]] || die "Keine verschlüsselte Sicherung: ${ORDNER:-(kein Ordner angegeben)}"
    [[ -f "$schluessel" ]] || die "Schlüsseldatei fehlt: ${schluessel:-(--schluessel angeben)}"
    bash "$HIER/sicherung.sh" --pruefen "$ORDNER" >/dev/null || die "Prüfsummen weichen ab – Sicherung beschädigt."

    # leer und getrennt: nichts von einer früheren Testinstanz, Ports frei
    [[ ! -e "$TEST_DIR" ]] || die "Es gibt schon eine Testinstanz ($TEST_DIR) – erst: bash tools/wiederherstellung.sh --abbauen"
    [[ -z "$(docker volume ls -q --filter "label=com.docker.compose.project=$PROJEKT")" ]] \
        || die "Es gibt noch Volumes des Projekts $PROJEKT – erst: bash tools/wiederherstellung.sh --abbauen"
    [[ -z "$($ADMIN -N -e "SHOW DATABASES LIKE '$TEST_DB'")" ]] || die "Datenbank $TEST_DB gibt es schon – erst --abbauen."
    local p; for p in $TEST_PORT $PAPERLESS_TEST_PORT $POCKET_ID_TEST_PORT; do ! belegt "$p" || die "Port $p ist belegt."; done

    # Privater Schlüssel: mit Passphrase geschützt (sicherung.sh --schluessel) oder offen (nur Wegwerfschlüssel in Tests)
    if grep -q '^AGE-SECRET-KEY-' "$schluessel"; then
        ID="$(cat "$schluessel")"
    else
        echo "Passphrase des Sicherungsschlüssels:" >&2
        ID="$(age -d "$schluessel")" || die "Schlüssel ließ sich nicht öffnen (Passphrase?)."
    fi
    TMPD="$(mktemp -d)"; chmod 700 "$TMPD"
    trap aufraeumen EXIT

    log "Geheimnisse der Dienste aus der Sicherung"
    ENV_TEST="$TMPD/dienste.env"
    entschluesseln dienste.env > "$ENV_TEST" 2>/dev/null || die "Der Schlüssel passt nicht zu dieser Sicherung."
    local p_paperless p_pocket
    p_paperless="$(env_wert PAPERLESS_PORT)"; p_paperless="${p_paperless:-8000}"
    p_pocket="$(env_wert POCKET_ID_PORT)"; p_pocket="${p_pocket:-1411}"
    cat >> "$ENV_TEST" <<EOF

# Testinstanz (tools/wiederherstellung.sh)
PAPERLESS_PORT=$PAPERLESS_TEST_PORT
PAPERLESS_URL=http://localhost:$PAPERLESS_TEST_PORT
POCKET_ID_PORT=$POCKET_ID_TEST_PORT
POCKET_ID_URL=http://localhost:$POCKET_ID_TEST_PORT
PAPERLESS_EINGANG=$EINGANG
ONLYOFFICE_THEMA=$HIER/dienste/onlyoffice
EOF
    mkdir -p "$EINGANG"
    ANGELEGT=ja

    log "Pocket ID"
    entschluesseln pocket-id.zip | dct run --rm --no-deps -T pocket-id /app/pocket-id import --path - --yes
    dct up -d pocket-id

    log "paperless-ngx"
    dct up -d paperless paperless-zugang   # paperless ist nur über den Vorschaltdienst erreichbar (ADR 0022)
    warten_auf "http://127.0.0.1:$PAPERLESS_TEST_PORT/api/" 300
    entschluesseln paperless.zip | dct exec -T paperless sh -c "cat > $EXPORT/paperless.zip"
    dct exec -T paperless document_importer "$EXPORT/paperless.zip" --no-progress-bar
    # Workflows (Webhooks an das CRM) aus – der Container erreicht den Rechner auch ohne extra_hosts
    dct exec -T paperless python3 manage.py shell -c \
        'from documents.models import Workflow; Workflow.objects.update(enabled=False)'
    # Soll-Werte aus dem Export: Zahl der (nicht gelöschten) Dokumente, Nummer und Prüfsumme des ersten Originals
    local soll_paperless
    soll_paperless="$(dct exec -T paperless python3 -c '
import json, sys, zipfile
m = json.loads(zipfile.ZipFile(sys.argv[1]).read("manifest.json"))
d = [o for o in m if o.get("model") == "documents.document" and not o["fields"].get("deleted_at")]
print(len(d), d[0]["pk"] if d else 0, d[0]["fields"]["checksum"] if d else "-")' "$EXPORT/paperless.zip")"
    dct exec -T paperless sh -c "rm -rf $EXPORT/*"

    log "EspoCRM: Programm (aus $ESPO, nur gelesen) und gesicherte Dateien"
    rsync -a --exclude /data/ --exclude /custom/ --exclude /client/custom/ "$ESPO/" "$TEST_DIR/"
    entschluesseln espocrm-dateien.tar.gz | tar -xzf - -C "$TEST_DIR"
    mkdir -p "$TEST_DIR"/data/{cache,logs,tmp}

    log "EspoCRM: Datenbank $TEST_DB"
    local pw; pw="$(openssl rand -hex 16)"
    $ADMIN <<SQL
CREATE DATABASE \`$TEST_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER '$TEST_DB'@'localhost' IDENTIFIED BY '$pw';
GRANT ALL ON \`$TEST_DB\`.* TO '$TEST_DB'@'localhost';
SQL
    printf '[client]\nuser=%s\npassword=%s\nhost=localhost\n' "$TEST_DB" "$pw" > "$TMPD/test-db.cnf"
    entschluesseln espocrm.sql.gz | gunzip | test_sql

    # Konfiguration der Testkopie: eigene Datenbank, Adressen der Testdienste (sonst spräche sie mit den echten)
    local karte="$p_paperless=$PAPERLESS_TEST_PORT,$p_pocket=$POCKET_ID_TEST_PORT"
    php -- "$TEST_DIR" "$TEST_DB" "$pw" "$TEST_PORT" "$karte" <<'PHP'
<?php
[, $dir, $db, $pw, $port, $karte] = $argv;
$schreiben = fn ($f, $c) => file_put_contents($f, "<?php\nreturn " . var_export($c, true) . ";\n");
$intern = include "$dir/data/config-internal.php";
$intern['database'] = array_merge($intern['database'], ['dbname' => $db, 'user' => $db, 'password' => $pw, 'host' => 'localhost', 'port' => '']);
$schreiben("$dir/data/config-internal.php", $intern);
$c = include "$dir/data/config.php";
$alt = (string) parse_url($c['siteUrl'], PHP_URL_PORT);
$c['siteUrl'] = "http://localhost:$port";
$ports = [$alt => $port];
foreach (explode(',', $karte) as $paar) { [$von, $nach] = explode('=', $paar); $ports[$von] = $nach; }
file_put_contents("$dir/data/test-ports.json", json_encode($ports));
array_walk_recursive($c, function (&$v) use ($ports) {
    if (is_string($v)) {
        $v = preg_replace_callback('#^(https?://[^/:]+):(\d+)#', fn ($m) => isset($ports[$m[2]]) ? "$m[1]:{$ports[$m[2]]}" : $m[0], $v);
    }
});
$schreiben("$dir/data/config.php", $c);
PHP
    (cd "$TEST_DIR" && php command.php rebuild >/dev/null)

    # In der Testdatenbank: Integrationen auf die Testdienste, Mailkonten aus (ein Datenstand: nur die echte Instanz
    # ruft Mails ab). Cron läuft für die Testinstanz ohnehin nicht.
    (cd "$TEST_DIR" && php <<'PHP'
<?php
require 'bootstrap.php';
$app = new Espo\Core\Application();
$app->setupSystemUser();
$em = $app->getContainer()->getByClass(Espo\ORM\EntityManager::class);
$ports = json_decode(file_get_contents('data/test-ports.json'), true);
$umstellen = fn ($v) => is_string($v) ? preg_replace_callback('#^(https?://[^/:]+):(\d+)#',
    fn ($m) => isset($ports[$m[2]]) ? "$m[1]:{$ports[$m[2]]}" : $m[0], $v) : $v;
foreach ($em->getRDBRepository('Integration')->find() as $i) {
    $i->set('data', (object) array_map($umstellen, (array) $i->get('data')));
    $em->saveEntity($i);
}
foreach (['EmailAccount', 'InboundEmail'] as $typ) {
    foreach ($em->getRDBRepository($typ)->find() as $k) { $k->set('status', 'Inactive'); $em->saveEntity($k); }
}
PHP
    )
    rm -f "$TEST_DIR/data/test-ports.json"

    # paperless exportiert keine API-Tokens: das Token, mit dem das CRM paperless anspricht (Integration in der
    # gesicherten Datenbank), wieder beim paperless-Admin hinterlegen – nur über die Pipe, nie in der Ausgabe
    local admin; admin="$(env_wert PAPERLESS_ADMIN_USER)"; admin="${admin:-admin}"
    (cd "$TEST_DIR" && php -r 'require "bootstrap.php";
        echo (new Espo\Core\Application())->getContainer()->getByClass(Espo\ORM\EntityManager::class)
            ->getEntityById("Integration", "Paperless")?->get("token") ?? "";') \
        | dct exec -T paperless python3 manage.py shell -c "import sys
from django.contrib.auth.models import User
from rest_framework.authtoken.models import Token
k = sys.stdin.read().strip()
if k: Token.objects.create(user=User.objects.get(username='$admin'), key=k)"

    log "EspoCRM: Testserver auf http://localhost:$TEST_PORT"
    nohup php -d display_errors=0 -S "127.0.0.1:$TEST_PORT" -t "$TEST_DIR" "$ROUTER" > "$TEST_DIR/data/logs/php-server.log" 2>&1 &
    echo $! > "$PID_DATEI"
    warten_auf "http://127.0.0.1:$TEST_PORT/" 30

    pruefen "$soll_paperless"

    if [[ "$behalten" == ja ]]; then
        echo
        echo "Testinstanz bleibt stehen: CRM http://localhost:$TEST_PORT, paperless http://localhost:$PAPERLESS_TEST_PORT,"
        echo "Pocket ID http://localhost:$POCKET_ID_TEST_PORT. Entfernen: bash tools/wiederherstellung.sh --abbauen"
    else
        abbauen
    fi
}

pruefen() {
    log "Prüfung der Testinstanz"
    local fehler=0 t a b
    local live="$TMPD/live-db.cnf"
    php -r '$d = (include $argv[1])["database"]; printf("[client]\nuser=\"%s\"\npassword=\"%s\"\nhost=\"%s\"\n", $d["user"], $d["password"], $d["host"] ?: "localhost");' \
        "$ESPO/data/config-internal.php" > "$live"
    local live_db; live_db="$(php -r 'echo (include $argv[1])["database"]["dbname"];' "$ESPO/data/config-internal.php")"
    for t in betreuter account contact \`case\` task document attachment betreuung_abrechnung; do
        a=$(test_sql -e "SELECT COUNT(*) FROM $t WHERE deleted = 0")
        b=$(mariadb --defaults-extra-file="$live" -N -e "SELECT COUNT(*) FROM $t WHERE deleted = 0" "$live_db")
        printf '  %-24s Test %6s   laufend %6s\n' "$t" "$a" "$b"
    done
    echo "  (Unterschiede zur laufenden Instanz = Änderungen seit der Sicherung)"

    # Jede Anhangsdatei, auf die die Datenbank verweist, liegt in data/upload (Kopien verweisen über source_id)
    local fehlend=0 id
    while read -r id; do [[ -f "$TEST_DIR/data/upload/$id" ]] || fehlend=$((fehlend + 1)); done < <(test_sql -e \
        "SELECT DISTINCT COALESCE(source_id, id) FROM attachment WHERE deleted = 0 AND (storage IS NULL OR storage = 'EspoUploadDir')")
    printf '  %-24s %s\n' "Anhänge ohne Datei" "$fehlend"
    [[ $fehlend == 0 ]] || fehler=1

    # Anmeldung über die API mit dem Prüfkonto (Passwort und zweiter Schritt aus der gesicherten dienste.env)
    local code benutzer
    benutzer="$(env_wert CLAUDE_BENUTZER)"
    code="$(env_wert CLAUDE_TOTP_SECRET | php -r '
        $s = strtoupper(preg_replace("/[^A-Za-z2-7]/", "", stream_get_contents(STDIN))); $bin = ""; $puffer = 0; $bits = 0;
        foreach (str_split($s) as $z) { $puffer = ($puffer << 5) | strpos("ABCDEFGHIJKLMNOPQRSTUVWXYZ234567", $z); $bits += 5;
            if ($bits >= 8) { $bits -= 8; $bin .= chr(($puffer >> $bits) & 255); } }
        $h = hash_hmac("sha1", pack("J", intdiv(time(), 30)), $bin, true); $o = ord($h[19]) & 15;
        printf("%06d", (unpack("N", substr($h, $o, 4))[1] & 0x7fffffff) % 1000000);')"
    printf 'Espo-Authorization: %s\nEspo-Authorization-Code: %s\n' \
        "$(printf '%s:%s' "$benutzer" "$(env_wert CLAUDE_PASSWORT)" | base64)" "$code" > "$TMPD/kopf"
    local angemeldet antwort
    antwort="$(curl -s -D "$TMPD/antwortkopf" -H @"$TMPD/kopf" "http://127.0.0.1:$TEST_PORT/api/v1/App/user")"
    angemeldet="$(php -r '$j = json_decode(stream_get_contents(STDIN), true); echo $j["user"]["userName"] ?? "";' <<<"$antwort")"
    printf '  %-24s %s\n' "Anmeldung (API)" "$([[ -n "$benutzer" && "$angemeldet" == "$benutzer" ]] && echo ok \
        || echo "FEHLER ($(grep -i -E '^HTTP|^X-Status-Reason' "$TMPD/antwortkopf" | tr -d '\r' | tr '\n' ' '))")"
    [[ -n "$benutzer" && "$angemeldet" == "$benutzer" ]] || fehler=1

    # paperless: Dokumente gegen den Export; das CRM der Testinstanz holt ein Original aus dem Test-paperless
    local soll_anzahl soll_id soll_summe ist
    read -r soll_anzahl soll_id soll_summe <<<"$1"
    ist="$(dct exec -T paperless python3 manage.py shell -c 'from documents.models import Document; print(Document.objects.count())' | tail -1)"
    printf '  %-24s Test %6s   Sicherung %6s\n' "paperless-Dokumente" "$ist" "$soll_anzahl"
    [[ "$ist" == "$soll_anzahl" ]] || fehler=1
    if [[ "$soll_id" != 0 ]]; then
        ist="$(cd "$TEST_DIR" && php -- "$soll_id" <<'PHP'
<?php
require 'bootstrap.php';
$app = new Espo\Core\Application();
$app->setupSystemUser();
$c = $app->getContainer()->getByClass(Espo\Core\InjectableFactory::class)
    ->create(Espo\Modules\Betreuung\Tools\Paperless\Client::class);
[, $inhalt] = $c->binary("documents/{$argv[1]}/download/?original=true");
echo hash('sha256', $inhalt);   // paperless 3 führt SHA-256
PHP
        )"
        printf '  %-24s %s\n' "CRM → paperless (Original)" "$([[ "$ist" == "$soll_summe" ]] && echo ok || echo FEHLER)"
        [[ "$ist" == "$soll_summe" ]] || fehler=1
    fi

    # Pocket ID: Konten, Apps, Passkeys gegen den Export in der Sicherung
    local zaehle='import io, json, sys, zipfile
t = json.loads(zipfile.ZipFile(io.BytesIO(sys.stdin.buffer.read())).read("database.json"))["tables"]
print(len(t.get("users", [])), len(t.get("clients", [])), len(t.get("webauthn_credentials", [])))'
    a="$(entschluesseln pocket-id.zip | python3 -c "$zaehle")"
    b="$(dct exec -T pocket-id /app/pocket-id export --path - 2>/dev/null | python3 -c "$zaehle")"
    printf '  %-24s Test %s   Sicherung %s   (Konten Apps Passkeys)\n' "Pocket ID" "$b" "$a"
    [[ "$a" == "$b" ]] || fehler=1

    [[ $fehler == 0 ]] || die "Probelauf mit Abweichungen – siehe oben."
    echo "Probelauf bestanden: $ORDNER lässt sich vollständig wiederherstellen."
}

ORDNER=""
case "${1:-}" in
    --test)
        shift; ORDNER="${1:-}"; shift || true
        schluessel="" behalten=nein
        while [[ $# -gt 0 ]]; do
            case "$1" in
                --schluessel) schluessel="${2:-}"; shift 2 || shift ;;
                --behalten)   behalten=ja; shift ;;
                *)            die "Unbekannt: $1" ;;
            esac
        done
        ORDNER="${ORDNER%/}"
        probelauf "$behalten" "$schluessel" ;;
    --abbauen) abbauen ;;
    *) sed -n '2,15p' "$0"; exit 1 ;;
esac
