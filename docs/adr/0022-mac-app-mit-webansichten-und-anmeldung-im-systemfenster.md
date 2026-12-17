# 0022 Mac-App mit Webansichten; Anmeldung über Pocket ID im Systemfenster

**Status:** angenommen als Machbarkeitsstand (Dezember 2026, Entscheidung des Nutzers); die vollständige App folgt

## Kontext

Im Browser entstehen viele Fenster und Tabs (CRM, paperless, Editor). Am Mac soll eine App alles in einem Fenster mit
Seitenleiste bündeln, ohne etwas nachzubauen: Sie zeigt die vorhandenen Weboberflächen (WKWebView). PC und Telefon
bleiben beim Browser. Die Serveradresse ist wählbar, damit dieselbe App mit dem eigenen Mac, einem Rechner im Büro oder
einem Server arbeitet.

Die Anmeldung läuft über Pocket ID nur mit Passkey (ADR 0020). **WKWebView erlaubt WebAuthn nur einer App mit
Associated Domain (`webcredentials`) für die Domain der Passkeys** oder mit dem Browser-Recht
`com.apple.developer.web-browser.public-key-credential`, das Apple für Browser vergibt. Eine Associated Domain braucht
eine HTTPS-Domain mit `apple-app-site-association` und eine App mit Apple-Developer-Signatur – mit `localhost` geht das
nicht. Für fremde Anmeldedienste empfiehlt Apple `ASWebAuthenticationSession` (Systemfenster, Passkeys gehen dort).

`ASWebAuthenticationSession` fängt ohne Associated Domain nur eigene Schemata ab (`betreuung://`), keine
http-Rücksprünge. Ein eigenes Schema als Rücksprung-Adresse bei Pocket ID scheitert aber beim Code-Tausch: Pocket ID
(fosite) verlangt dort dieselbe Rücksprung-Adresse wie bei der Anmeldung (RFC 6749, 4.1.3), und EspoCRM nennt immer
`<Site-URL>/oauth-callback.php`.

## Entscheidung

- **App:** SwiftUI, Swift Package in `app-swiftui/`, ein Fenster mit Tabs oben (zuerst Seitenleiste; Tabs auf Wunsch
  des Nutzers, 15.12.2026). Fest: Büro (Startseite), jeder Menüpunkt des CRM (Posteingang, E-Mail, Betreute,
  Unterwegs, Kalender, Verzeichnis, Organisation, Vorlagen) und Archiv (paperless) – dieselbe Reihenfolge wie das Menü des CRM (`Migration/Menue::REIHENFOLGE`), feste Tabs laden
  erst beim ersten Öffnen. Jede Seite hat ihren Tab: Vorgänge, Aufgaben, Kontaktnachweise, Dokumente, Institutionen,
  Kontakte ins Verzeichnis, Vergütung usw. in die Organisation, Vorlagen in die Vorlagen – sonst zöge jeder feste Tab
  eine eigene Spur durchs CRM (Rückmeldung des Nutzers). Jede betreute Person, jedes Dokument im Editor und Links
  öffnen sich als Fenstertab von macOS (eigenes Fenster je Akte, `tabbingIdentifier` wie das Hauptfenster; Apple-Review
  15.12.2026: Systemtabs statt Eigenbau – ziehen, zusammenführen, „Alle Tabs anzeigen“); oben in jedem Fenster dieselben
  festen Tabs; „Nebeneinander“ (⌥⌘N) stellt den Tab vorn als eigenes Fenster rechts neben das Hauptfenster; in der Akte bleiben ihre Vorgänge, Aufgaben … beim Weiterklicken im Tab der Person. Personen in „Unterwegs“
  bleiben in dessen Tab. Welche Seite in welchen Tab gehört,
  entscheidet das CRM (`betreuung:app-reiter`, Klicks abgefangen in `lib/app-reiter-start.js`) und meldet es der App
  über `window.webkit.messageHandlers.betreuung` ({schluessel, adresse}); die App nimmt nur Adressen des CRM an. Im
  Browser gibt es die Nachricht nicht, dort bleibt alles beim Alten. Links ins jeweils andere System öffnen dessen
  festen Tab; die Tabs ersetzen in der App das Menü links im CRM (Klasse `bt-app`, von der App vor dem ersten Zeichnen
  gesetzt, Regeln in `thema.css`); ⌘-Klick, „Link in neuem Tab öffnen“ und neue Fenster ohne Größe werden weitere Tabs. Die Ansichten können, was die Oberflächen erwarten: Popups mit Größe (das
  Anmeldefenster des CRM) als Fenster, Dateiauswahl, Downloads,
  Rückfragen von JavaScript; fremde Links öffnet der Standardbrowser. Protokoll über das Unified Logging
  (`de.betreuung.app`), Adressen ohne Parameter.
- **Anmeldung im Systemfenster mit Brücke über oauth-callback.php:** Die App erkennt im Anmelde-Popup des CRM die
  Autorisierungsanfrage (Antwort `code`, Rücksprung auf `oauth-callback.php`), setzt `betreuung-app.` vor den state und
  öffnet die Adresse in `ASWebAuthenticationSession`. Pocket ID leitet wie immer auf `oauth-callback.php` zurück; der
  Entry Point der Erweiterung (`OauthCallback`, ersetzt den des Kerns über `app/entryPoints.json`) reicht nur
  Gekennzeichnetes an `betreuung://anmeldung` weiter, mit Code, Fehler und state ohne Kennzeichen, sonst nichts. Die App
  lädt das im Popup auf `oauth-callback.php`; das Anmeldefenster des CRM holt den Code dort wie im Browser ab. Pocket ID
  und die Rücksprung-Adresse bleiben unverändert, PKCE und state-Prüfung des CRM bleiben wirksam.
- **paperless über einen Vorschaltdienst:** paperless' Rücksprung (`/accounts/oidc/pocketid/login/callback/`) gehört
  paperless selbst. Deshalb steht Caddy (`paperless-zugang` in `compose.yaml`) auf Port 8000 vor paperless und reicht
  alles durch; nur einen Rücksprung mit `state` `betreuung-app.…` gibt er an `betreuung://anmeldung` weiter. Die App
  erkennt die Anmeldung auch als ganzen Seitenwechsel und lädt den Rücksprung mit ursprünglichem state in derselben
  Ansicht, wo paperless ihn gegen sein Sitzungs-Cookie prüft. Derselbe Vorschaltdienst trägt später HTTPS (Plan M6).
- **Bauen ohne Xcode** mit den Command Line Tools (`app-swiftui/bauen.sh`, Ad-hoc-Signatur für diesen Mac).

## Folgen

- Ohne Kennzeichen verhält sich `oauth-callback.php` wie im Kern; die Anmeldung im Browser ist unberührt.
- paperless ist nur noch über den Vorschaltdienst erreichbar (eigener Port im Docker-Netz). Warten auf paperless heißt
  deshalb: auf eine Antwort, die nicht 5xx ist – der Vorschaltdienst antwortet sofort mit 502, solange paperless startet.
- HTTPS-Rücksprünge kann `ASWebAuthenticationSession` ab macOS 14.4 auch selbst abfangen, nach allgemeinem
  Kenntnisstand (nicht geprüft) aber nur mit Associated Domain `applinks`, also mit Developer-Konto; die Brücken machen
  das unnötig.
- **SwiftUI ohne Xcode:** Im aktuellen SDK ist `@State` ein Makro, dessen Plugin nur Xcode mitbringt; die App nutzt
  `@StateObject`/`ObservableObject`. Vorschauen (`#Preview`) gehen ohne Xcode nicht. Für die vollständige App (M5)
  lohnt Xcode; nötig ist es nicht.
- Weitergabe an andere Macs braucht eine Developer-ID-Signatur und Notarisierung; bis dahin baut jeder Mac selbst.
- `ASWebAuthenticationSession` nutzt Safari oder den Standardbrowser; der Passkey muss dort verfügbar sein (iCloud-
  Schlüsselbund bzw. Passwortverwaltung des Browsers).
- Druck aus ONLYOFFICE und `window.print` sind in der Machbarkeits-App nicht umgesetzt.
