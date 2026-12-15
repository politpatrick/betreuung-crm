# EspoCRM 9: Fallstricke in diesem Projekt

Jeder Punkt hat schon einmal Zeit gekostet. Neue Erkenntnisse hier ergänzen, überholte streichen.

## Metadaten und Layouts

- Arrays in Modul-Metadaten **ersetzen** die von EspoCRM; anhängen nur mit `"__APPEND__"` als erstem Element.
- Modul-Layouts greifen nur mit Eintrag in `metadata/app/layouts.json` (`{"Scope": {"layout": {"module": "Betreuung"}}}`),
  sonst gewinnt das Modul des Objekts (Crm).
- `custom/Espo/Custom` (Entity Manager, Layout-Manager des Nutzers) schlägt alles aus dem Modul. Werte dort nur per
  Migration anpassen (siehe `Migration/Auswahllisten`).
- `bottomPanelsDetail`-Layout schaltet aufgeführte Panels **ein**: `activities`/`history` dort mit `"disabled": true`
  führen, sonst stehen sie doppelt (unten und in der Seitenspalte).
- `readOnly`-Felder verwirft EspoCRM beim Anlegen über die Oberfläche/API (nur PHP-Hooks dürfen sie setzen). Felder, die
  der Client beim Anlegen vorbelegt und danach fest sind (z. B. `vorgaenger` bei „Neuer Stand“/„Folgezahlung“), brauchen
  `readOnlyAfterCreate`. Tests solcher Abläufe über den Record-Dienst (`ServiceContainer`) statt `createEntity` führen.
- Objekt abschalten: `metadata/scopes/<Objekt>.json` mit `"disabled": true` – sperrt per ACL überall.
- Standardansicht je Feldtyp: `metadata/fields/<typ>.json` `{"view": …}` (genutzt für `link`, `linkMultiple`, `linkParent`,
  `enum`, `personName`). Enum-Suchfeld: `nativeSelect` nur während `super.afterRender()` setzen, sonst bricht der Filter.
- „+“ an Verknüpfungen: eingebaut (`createButton`, Schnellerfassung); Vorbelegung über `getCreateAttributes()`.
- Neue Auswahlwerte schreibt `Auswahlwerte` nach `custom/Espo/Custom` – die Liste dort ersetzt danach die des Moduls;
  neue Werte aus dem Modul darum per Migration ergänzen (`ensureAuswahlwerte`).
- Primärfilter: Klasse unter `Classes/Select/<Objekt>/PrimaryFilters` + `selectDefs`; eingebaute Filter, die alte Werte
  abfragen (z. B. Case „closed“), dort überschreiben. Schnellsuche: `textFilterClassName` in `selectDefs`.

## Server

- `config.php` liefert Objekte (`stdClass`), nicht Arrays.
- In `afterSave` liefert `getFetched()` noch die alten Werte (erst danach `updateFetchedValues`).
- Namen von `linkParent`-Feldern lädt `find()` nicht: `loadParentNameField('parent')`.
- Hook-Reihenfolge über `public static int $order` (kleiner = früher).
- `SaveOption` liegt unter `Espo\Core\ORM\Repository\Option\SaveOption` (`SKIP_HOOKS`, `SILENT`), nicht unter `Espo\ORM\…`.
  Mit `SKIP_HOOKS` schreibt das Speichern **keine** `…Ids` von Mehrfachverknüpfungen mit – danach `relateById()`.
- In `afterSave` nie **dieselbe** Instanz erneut speichern: Danach gelten ihre Änderungen als gespeichert, und spätere
  Hooks (auch der Verlauf) sehen `isAttributeChanged()` nicht mehr. Stattdessen eine frisch geladene Kopie speichern und
  den Hook mit `public static int $order = 100` zuletzt laufen lassen.
- paperless: `bulk_edit` mit `delete` läuft im Hintergrund. Für das sofortige Leeren des Papierkorbs (`trash/`) einzeln
  `DELETE documents/{id}/` verwenden. Leere `parameters` als Objekt senden (`new \stdClass()`), nicht als `[]`.
- Eigene Kennung beim Anlegen: `getNewEntity()`, `set('id', Util::generateId())`, speichern – so lassen sich Verweise
  vorab vergeben (Paketimport).
- Ein Rollback löscht keine Anhangdateien; das Testgerüst entfernt nach dem Lauf Dateien in `data/upload` ohne Datensatz,
  die während des Tests entstanden sind.
- Fristen/Aufgaben nie in Formeln (ADR 0009): Regeln in `Tools/Fristen`, Hooks rufen sie auf; Tests mit
  `tests/lib/espo-test.php` (Transaktion, zurückgerollt, paperless aus). Entfernte Dateien eines Pakets löscht die
  Installation der neuen Version selbst.
- Dienste: `getByClass(InjectableFactory::class)->create(Klasse::class)`; ACL-Manager über `$container->get('aclManager')`;
  `LayoutProvider` per `create`, nicht `getByClass`.
- Datenbank-Zugang für Prüfungen: Passwort aus `data/config-internal.php`, Tabellen in snake_case (`` `case` `` quoten).
- Entry Points des Kerns mit Eintrag in `app/entryPoints.json` (z. B. `oauthCallback`) ersetzt nur derselbe Eintrag im
  Modul (`className`); eine gleichnamige Klasse unter `EntryPoints/` allein greift dort nicht (ClassFinder kommt erst ohne
  `className` zum Zug). Prüfen über `Metadata->get(['app', 'entryPoints', …])`, nicht über den ClassFinder.
- Beziehungs-Panel: `layout` in `clientDefs.<Entität>.relationshipPanels.<link>` darf eine Spaltenliste sein (statt eines
  Layout-Namens); Zeilen je Seite über das Klassenfeld `recordsPerPage` einer eigenen Panel-Ansicht.
- Kommandozeile mit Speichern von Datensätzen (Skripte außerhalb des Testgerüsts): vorher `$app->setupSystemUser()`, sonst
  „Could not load 'user' service“ – nur im EspoCRM-Protokoll, nicht in der Ausgabe.

## Browser

- Bottom-Panels bekommen ihren Namen als `this.options.panelName`, nicht `this.name`.
- `detailActionList`-Handler erhalten die Record-View, `menu.detail.buttons` die Haupt-View.
- Eigene Spalten-Anordnung: Record-View setzt `bottomView`/`sideView` auf `betreuung:views/record/detail-*-persoenlich`.
- CSP: fremde Skripte (ONLYOFFICE `api.js`) über `clientCspScriptSourceList` freigeben (`CspFreigabe`).
- Logo: Leiste aus `metadata/themes/<Theme>.json` `logo` (helle Fassung, für Dark/Glass `logo-dunkel.png`), Anmeldeseite
  aus Config `logoSrc`; ein Firmenlogo (`companyLogoId`) hat überall Vorrang. Favicon über `app.client.favicon`.
- Nach Installation Browser-Cache mit Cmd+Shift+R leeren; Favicons hängen länger.
- Bearbeitbare Felder in einem eigenen Panel (Themenkarten): `createView(…, getFieldManager().getViewName(typ), {model,
  name, mode: 'detail', inlineEditDisabled, selector})` in ein `<div class="field" data-name>` innerhalb eines
  `<div class="cell">` – der Stift fürs Inline-Bearbeiten hängt an der Elternzelle. Speichern übernimmt die Feldansicht.
- Trefferlisten unter Textfeldern: `mousedown` mit `preventDefault()` (Fokus bleibt), gewählt wird per `click` –
  nur auf `mousedown` zu reagieren, übersieht programmatische Klicks (Browser-Test).

## Nebendienste

- paperless-ngx 3.x: Tasks-Endpunkt paginiert, Status klein geschrieben, `related_document_ids`; Tags beim Upload als
  wiederholte Multipart-Felder; Tag- und Korrespondentennamen müssen eindeutig sein.
- Berichtsvorlagen neu erzeugt (`tools/berichtsvorlagen-erzeugen.py`, reproduzierbar): MD5 **jeder** zuvor installierten
  Fassung in `vorlagen-fruehere.json` (build.sh aus der Git-Historie; `Migration/Vorlagen` liest sie), auch von Zwischenständen der lokalen
  Instanz – sonst bleibt beim Nutzer die alte Vorlage. Listen in Vorlagen: Tabellenzeile mit `{{liste.feld}}` (DocxMerge).
- ONLYOFFICE ruft EspoCRM über `host.docker.internal` (Colima) zurück; JWT-Geheimnis in `dienste.env`.
- ONLYOFFICE-PDF (`zuPdf`): Ankreuzfelder als Inhaltssteuerelement (`w14:checkbox`) fehlen im PDF – unabhängig von der
  Schrift; ausgeblendeter Text (`w:vanish`) wird mitgedruckt. VBA-Makros laufen nicht (werden beim Brief entfernt).
  Auch das Zeichen ☐ fehlt (nicht in Arial/Liberation Sans) – Kästchen als □ in Arial setzen. Hinweise für den Ausfüllenden
  als Word-Kommentare (nicht gedruckt). Formelfelder (`=SUM`) rechnet weder die PDF-Umwandlung noch
  `UpdateAllFields()` im docbuilder neu; nur Word (F9) bzw. „Feld aktualisieren“ im Editor (im ONLYOFFICE-Editor mit
  deutschen Beträgen und Textmarken-Formeln vom Nutzer bestätigt, 1.8.6).
- Testdaten: Institutionen/Kontakte legen per Hook einen paperless-Korrespondenten an. Testskripte mit `removeEntity`
  bzw. SQL-DELETE entfernen ihn nicht – danach paperless-Korrespondenten ohne Gegenstück prüfen und löschen.
- Testseiten außerhalb EspoCRM: jQuery steckt in `client/lib/espo.js`; Headless-Chromium unter
  `~/Library/Caches/ms-playwright/chromium_headless_shell-*`.
- Mitgelieferte Word-Vorlagen (`src/scripts/*.docx`) ersetzt die Installation nur, wenn die vorhandene Fassung in
  `src/scripts/vorlagen-fruehere.json` steht (= unverändert ausgeliefert). Die Liste schreibt `tools/vorlagen-pruefsummen.py`
  aus der Git-Historie; `build.sh` ruft es auf. Eine geänderte Vorlage erst committen, dann bauen – sonst kennt die
  nächste Fassung die vorige nicht (Test `vorlagen-test`).
- `templateContent` nie als Getter in einer Unterklasse: die Basisklasse legt es als Instanzfeld an und verdeckt den
  Getter („Can not get template“). In `setup()` zuweisen. Dialoge, die beim Speichern Felder der Akte schreiben,
  speichern nur, wenn ihr Formular dargestellt ist.
- Sichtbarkeitsregeln (dynamic logic) gehören nach `metadata/logicDefs/<Entity>.json` (`fields`, `panels`) – EspoCRM 10
  liest `clientDefs.dynamicLogic` nicht. Panel-Regeln brauchen einen `name` am Layout-Panel. Test `metadaten-test`.
- Zusammenführen (Merge) überträgt bei manyMany nur Beziehungsspalten, die in `columnAttributeMap` der Gegenseite
  stehen (für Account.betreute also an `Betreuter.institutionen`) – alle Spalten zuordnen, sonst gehen sie verloren.
  Der Merger löscht die Quelle ohne Kennzeichen; eine Löschsperre braucht deshalb eine eigene Merge-Aktion
  (`recordDefs.<Entity>.actions.merge`, hier `Tools/Beteiligte/Zusammenfuehren`).
- Spaltenzuordnung zum Anzeigen: `columnAttributeMap` gehört an den Link der **gelisteten** Entität (Account.betreute
  für die Liste Betreuter → Institutionen), nicht an den Link der Person.
- Heutiges Datum im Browser nie mit `new Date().toISOString().slice(0, 10)` (UTC – zwischen 0 und 1/2 Uhr der Vortag),
  sondern `new Date().toLocaleDateString('sv-SE')` (Ortszeit, JJJJ-MM-TT).
- Browser-Test in Handygröße: Schritt `handy:` in `tools/browser.mjs` (390 × 844, mobil).
- API-Aktionen (`Espo\Core\Api\Action`): `process(Request $request): Response` – mit zweitem Parameter antwortet die
  Route mit 200 und leerem Körper, ohne Fehler im Log.
- Entry Point ohne Anmeldung: `use Espo\Core\EntryPoint\Traits\NoAuth;` (z. B. Kalender-Abo über geheimen Schlüssel).
- **Tabellensperren beenden Transaktionen:** EspoCRMs Mail-Import (`DefaultImporter`, auch `ImportEmlService`) sperrt mit
  `LOCK TABLES` – in MySQL ein stilles COMMIT. Im Testgerüst ist die Sperre deshalb wirkungslos (eigener Locker per
  Reflection), und paperless wird am Ende ausdrücklich wieder eingeschaltet. Vorfall 10.12.2026: Testdaten festgeschrieben
  und paperless abgeschaltet, bis das Gerüst abgesichert war.
- **Umlaute in Fehlermeldungen:** Die Meldung einer Ausnahme (`BadRequest('…')`) geht als rohes UTF-8 im Header
  `X-Status-Reason` an den Browser, der ihn als Latin-1 liest („fÃ¼r“). Das Startskript `lib/fehlertexte.js` übersetzt den
  Header beim Lesen zurück.
- **Startskripte** (beim Laden der App, z. B. um feste EspoCRM-Ansichten zu ergänzen): Datei unter
  `client/custom/modules/betreuung/lib/`, eingetragen in `metadata/app/client.json` → `scriptList` (`__APPEND__`);
  Module darin mit `Espo.loader.require([...], fn)`.
- **Fremde Bibliotheken mit UMD-Kopf** (z. B. OpenCV.js) melden sich bei EspoCRMs `define` als anonymes AMD-Modul an
  und kommen dann nie als `window.cv` an: beim Laden per `<script>` kurz `define.amd` ausblenden (`betreuung:scanner`).
  Emscripten-Module haben ein eigenes `then()` – nie direkt damit ein Promise auflösen (Endlosschleife, Seite friert
  ein); vorher `delete modul.then`.
- **Anmeldung über OIDC (Pocket ID, ADR 0020):** Die Anmeldeseite zeigt dann einen Knopf (Popup zum Anmeldedienst);
  das Passwortformular für Admins (`oidcFallback`) klappt erst `[data-action="showFallback"]` auf – `tools/browser.mjs`
  klickt es. Admins brauchen `oidcAllowAdminUser`, sonst lehnt EspoCRM die OIDC-Anmeldung ab.
- **Dienste im Docker-Netz und auf dem Rechner:** paperless (Container) und EspoCRM (Rechner) erreichen Pocket ID unter
  verschiedenen Adressen. `INTERNAL_APP_URL` setzt Token/Benutzerinfo/Schlüssel im Discovery-Dokument auf
  `pocket-id:1411`; `Oidc::einstellungen` setzt sie für EspoCRM auf die Adresse des Ausstellers zurück.
- **Docker Hub** lief hier beim Abholen der Berechtigung wiederholt in Zeitüberschreitungen; dasselbe Image von ghcr.io
  ging sofort.
- **OIDC-Abmelden (`oidcLogoutUrl`)** mit Pocket ID leer lassen: EspoCRM kennt nur `{clientId}` und `{siteUrl}`, ohne
  `id_token_hint` leitet Pocket ID nicht zurück. **paperless/allauth** mit OIDC: `PAPERLESS_ACCOUNT_DEFAULT_HTTP_PROTOCOL`
  (sonst `https://`-Rücksprung), `oauth_pkce_enabled` in den App-Einstellungen, `SCOPE` mit `groups` auf Provider-Ebene.
- **Pocket ID startet nach dem Aufwachen des Macs neu** („host is not registered“): keine Störung, sondern die
  angehaltene VM. Zur Ursachensuche ausführliche Protokolle mit `POCKET_ID_LOG_LEVEL=debug docker compose … up -d
  --no-deps pocket-id`, Abgleich mit `pmset -g log | grep Wake`. Import einer Sicherung nur bei gestopptem Dienst.
- **Dashlet-Höhe:** Eine Einheit von `height` im Dashboard-Layout sind vier Rasterzeilen (je ca. 46 px bei 14 px
  Schrift), also rund 184 px – nicht die 40 px aus `dashboardCellHeight`. Viertelschritte (3,75) sind erlaubt.
- **Namen von Bezügen in Listen:** `find()` lädt `parentName` bzw. `…Name` von Links nicht; `loadParentNameField('parent')`
  bzw. `loadLinkField('betreuter')` aufrufen.
- **Strenger Rechtemodus ist an (Plan 2):** Jedes neue Objekt mit `acl` muss in alle drei Rollen
  (`Migration/Rollen.php`), sonst sehen normale Benutzer es nicht. `tests/zugang-test.php` schlägt dann fehl.
- **Zwei-Faktor:** Passwort-Anmeldungen verlangen einen TOTP-Code. Das Prüfkonto `claude` hat einen Schlüssel
  (`CLAUDE_TOTP_SECRET` in `dienste.env`); `tools/browser.mjs` rechnet den Code aus und bestätigt den zweiten Schritt.
- **nginx nur lokal:** EspoCRM lauscht auf `127.0.0.1:8090`/`[::1]:8090`. Container erreichen es über
  `host.docker.internal` (Colima leitet auf den Rechner um).
- **Filtern über verknüpfte Namen** (`betreuter.name`, `assignedUser.name`) lehnt EspoCRM ab („Complex expressions are
  forbidden in where“), `parentName` gibt es nicht als Spalte. Erst die IDs passender Datensätze holen, dann
  `in <link>Id` bzw. `linkedWith <link>`. Zusätzliche Bedingungen einer Liste gehören in `collection.whereAdditional`.
- **paperless-Volltext** findet nur ganze Wörter; Wortteile mit `*`. Bei Suchen mit `*` liefert `__search_hit__` keinen
  Ausschnitt.
