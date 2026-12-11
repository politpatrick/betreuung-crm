# 0020 Eine Anmeldung für CRM und paperless mit Pocket ID

**Status:** angenommen (Dezember 2026, Entscheidung des Nutzers; Plan 31)

## Kontext

EspoCRM und paperless haben getrennte Konten und Passwörter. ONLYOFFICE hat keine eigenen Benutzer; es öffnet Dateien
nur über das CRM (signierte Aufrufe) und ist damit schon abgedeckt. Ziel: einmal anmelden, danach beide Programme ohne
zweite Anmeldung; ein gesperrtes Konto sperrt beide. Das Outlook-Add-in (Plan 34) soll später dieselbe Anmeldung nutzen.

Geprüfte Wege: gemeinsamer Anmeldedienst über OpenID Connect (EspoCRM kann OIDC eingebaut, paperless über
django-allauth), Benutzerabgleich ohne Anmeldedienst (Passwörter blieben getrennt), paperless nur über das CRM. Geprüfte
Anmeldedienste: Pocket ID (BSD-2), Authelia (Apache-2.0), Keycloak (Apache-2.0).

## Entscheidung

- **Pocket ID** als weiterer Docker-Dienst neben paperless und ONLYOFFICE (`tools/dienste/compose.yaml`), nur auf
  `127.0.0.1:1411`. Anmeldung **nur mit Passkey** (Touch ID/Face ID), kein Passwort. Version fest auf **v3.0.0**; die Ersteinrichtung beginnt auf der Startseite (`/signup/setup`), nicht unter `/setup`: für
  eine neue Einrichtung, damit kein späterer Umzug von v2 nötig ist; v3 erlaubt `http://`-Rücksprünge zu `localhost`.
- **EspoCRM:** Anmeldemethode OIDC mit Pocket ID. Benutzer werden über den Benutzernamen (`preferred_username`)
  zugeordnet, nicht neu angelegt. **Admins dürfen zusätzlich mit Passwort anmelden** (`oidcFallback`) – Notausgang,
  falls Pocket ID nicht läuft, und Zugang für das Prüfkonto. Normale Benutzer nur über Pocket ID.
- **paperless:** Anmeldung über Pocket ID (allauth `openid_connect`), Konten entstehen bei der ersten Anmeldung; wer in
  der Pocket-ID-Gruppe **`betreuung-admin`** (intern `betreuung_admin`) ist, wird Superuser. Die normale paperless-Anmeldung bleibt für `admin`
  und den API-Zugang des CRM.
- paperless erreicht Pocket ID im Container unter derselben Adresse wie der Browser (`http://localhost:1411`) über
  einen kleinen Weiterleitungsdienst (socat) im Netz von paperless; sonst stimmen Aussteller und Endpunkte nicht.
- Einrichtung mit `tools/anmeldung-einrichten.sh`: Die Schritte, die nur der Mensch kann (Passkey anlegen, Apps in
  Pocket ID eintragen), führt das Skript an; Client-IDs und Geheimnisse landen in `dienste.env` bzw. der
  EspoCRM-Konfiguration, nie im Repository. `--zurueck` stellt EspoCRM wieder auf Passwort-Anmeldung.

## Folgen

- **Abmelden im CRM meldet nur das CRM ab.** Pocket ID leitet nach dem Abmelden nur mit `id_token_hint` zurück, den
  EspoCRM nicht mitgibt – man bliebe in der Pocket-ID-Oberfläche. Die nächste CRM-Anmeldung verlangt trotzdem den
  Passkey (`prompt=login`).
- Einrichtung am 11.12.2026 gezeigt: paperless baut Rücksprünge sonst mit `https://`
  (`PAPERLESS_ACCOUNT_DEFAULT_HTTP_PROTOCOL=http`), Pocket ID verlangt PKCE (`oauth_pkce_enabled`), paperless fragt
  `groups` nur mit eigenem `SCOPE` an, Gruppen heißen intern mit Unterstrich (`betreuung_admin`). Die vorhandene
  paperless-Anmeldung des Nutzers (`admin`) wurde mit Pocket ID verbunden statt ein neues Konto anzulegen.

- Sperren eines Benutzers in Pocket ID verhindert neue Anmeldungen in CRM und paperless; laufende Sitzungen enden mit
  ihrem Ablauf. Admins können sich in EspoCRM weiter mit Passwort anmelden (bewusst, s. o.).
- Zugriff vom Handy unterwegs braucht für Passkeys HTTPS und einen Namen statt `localhost` – erst mit dem Fernzugang
  (eigener Plan), dann `APP_URL` und Rücksprung-Adressen umstellen.
- **Neustart nach dem Ruhezustand:** Schläft der Mac, hält die Docker-VM an; Pocket ID 3.0.0 hält danach seine
  interne Lebendmeldung für abgelaufen, beendet sich und wird von Docker sofort neu gestartet (am 11.12.2026 zehnmal,
  jedes Mal kurz nach dem Aufwachen). Folge nur: eine Anmeldung in genau dieser Sekunde schlägt fehl. Dauerhaft löst
  das erst ein Rechner, der nicht schläft (eigener Plan Server/Fernzugang).
- Ein Dienst mehr: Pocket ID sichern (Volume `pocket-id-data`), sonst sind Passkeys und Apps weg; die Passwort-Anmeldung
  der Admins bleibt als Rückweg.
