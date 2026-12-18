// Tabs (Wunsch des Nutzers, 15.12.2026): fest in der Toolbar Büro (Startseite) und die Menüpunkte des CRM, zuletzt das
// Archiv (Seite des CRM, ADR 0024; paperless selbst nur zur Einrichtung); jede betreute Person, jedes Dokument im Editor und Links öffnen sich als Fenstertab von macOS
// (Akte; ziehen in ein eigenes Fenster, „Alle Tabs anzeigen“, zusammenführen – Apple-Review 15.12.2026). Welche Seite des CRM in welchen Tab gehört, entscheidet das CRM
// (betreuung:app-reiter) und meldet es über die Nachricht „betreuung“. Jede Ansicht bleibt beim Wechseln bestehen
// (offene Akte, Editor); die festen laden erst, wenn sie zum ersten Mal gebraucht werden. Die Serveradressen stehen in den
// Einstellungen, damit dieselbe App mit dem eigenen Mac, einem Rechner im Büro oder einem Server arbeitet (Betriebsarten A–C).
// SPDX-License-Identifier: AGPL-3.0-or-later
import AppKit
import Foundation
import WebKit

/// Die beiden Weboberflächen; ihre Adressen stehen in den Einstellungen
enum Dienst: String, CaseIterable, Identifiable {
    case crm, paperless

    var id: String { rawValue }

    var titel: String {
        switch self {
        case .crm: "Büro"
        case .paperless: "paperless (Einrichtung)"
        }
    }

    /// Schlüssel in den Einstellungen und Adresse, solange nichts eingetragen ist
    var einstellung: (schluessel: String, standard: String) {
        switch self {
        case .crm: ("crmAdresse", "http://localhost:8090")
        case .paperless: ("paperlessAdresse", "http://localhost:8000")
        }
    }
}

/// Feste Tabs: Startseite und jeder Menüpunkt des CRM in der Reihenfolge des Arbeitstags – dieselbe wie im Menü
/// (Migration/Menue::REIHENFOLGE): was hereinkommt, die Akten, Termine, Nachschlagen, das Seltene, zuletzt das Archiv.
/// rawValue = Schlüssel in betreuung:app-reiter. Die Tabs ersetzen in der App das Menü des CRM.
enum Bereich: String, CaseIterable, Identifiable {
    case buero, posteingang, email, personen, unterwegs, kalender, verzeichnis, organisation, vorlagen, archiv

    var id: String { rawValue }

    var titel: String {
        switch self {
        // Namen nach der Arbeit, nicht nach der Software (Wunsch des Nutzers, 15.12.2026)
        case .buero: "Büro"
        case .posteingang: "Posteingang"
        case .email: "E-Mail"
        case .personen: "Betreute"
        case .unterwegs: "Unterwegs"
        case .kalender: "Kalender"
        case .verzeichnis: "Verzeichnis"
        case .organisation: "Organisation"
        case .vorlagen: "Vorlagen"
        case .archiv: "Archiv"
        }
    }

    var symbol: String {
        switch self {
        case .buero: "house"
        case .posteingang: "tray.and.arrow.down"
        case .email: "envelope"
        case .personen: "person.2"
        case .unterwegs: "figure.walk"
        case .kalender: "calendar"
        case .verzeichnis: "list.bullet.rectangle"
        case .organisation: "building.2"
        case .vorlagen: "doc.on.doc"
        case .archiv: "archivebox"
        }
    }

    /// Alle festen Tabs zeigen das CRM – auch das Archiv (Seite „Archiv“, ADR 0024); paperless selbst nur zur Einrichtung
    var dienst: Dienst { .crm }

    /// Seite des CRM (Teil ab „#“); leer: Startseite
    var seite: String {
        switch self {
        case .buero: ""
        case .archiv: "#BetreuungArchiv"
        case .posteingang: "#BetreuungPosteingang"
        case .email: "#Email"
        case .personen: "#Betreuter"
        case .unterwegs: "#BetreuungUnterwegs"
        case .kalender: "#Calendar"
        case .verzeichnis: "#BetreuungVerzeichnis"
        case .organisation: "#BetreuungOrganisation"
        case .vorlagen: "#BetreuungVorlagen"
        }
    }
}

/// Ein fester Tab der Toolbar
struct Reiter: Identifiable {
    let id = UUID()
    let bereich: Bereich
    let browser: Browser
}

@MainActor
final class Arbeitsplatz: ObservableObject {
    /// Kennung der Fenstertabs von macOS: Hauptfenster und Akten bilden eine Gruppe
    static let tabGruppe = "de.betreuung.app.tabs"

    @Published private(set) var reiter: [Reiter] = []
    @Published var auswahl = UUID() {
        didSet { ansicht(auswahl)?.vorbereiten() }
    }
    /// Personen, Dokumente im Editor und Links: je ein Fenster, als Fenstertab von macOS (Apple-Review 15.12.2026)
    @Published private(set) var akten: [Akte] = []
    /// Breite des Hauptfensters, für die Tableiste in der Toolbar (Hauptfenster)
    @Published var fensterbreite: CGFloat = 1200

    init() {
        for bereich in Bereich.allCases {
            reiter.append(Reiter(bereich: bereich, browser: Browser(arbeitsplatz: self, startadresse: adresse(bereich),
                                                                     sofort: bereich == .buero)))
        }
        auswahl = reiter[0].id
    }

    /// Das Hauptfenster mit den festen Tabs (dort liegt die Ansicht des Büros)
    var hauptfenster: NSWindow? { reiter[0].browser.webView.window }

    /// Hauptfenster in die Gruppe der Fenstertabs aufnehmen (Hauptfenster.onAppear)
    func hauptfensterEinrichten() {
        guard let fenster = hauptfenster else { return }
        fenster.tabbingIdentifier = Self.tabGruppe
        fenster.tabbingMode = .preferred
    }

    var aktuellerReiter: Reiter { reiter.first { $0.id == auswahl } ?? reiter[0] }

    /// Ansicht für Menübefehle (Neu laden, Zurück, Vor): die des Fensters vorn
    var aktuell: Browser {
        akten.first { $0.fenster.isKeyWindow }?.browser ?? aktuellerReiter.browser
    }

    func ansicht(_ bereich: Bereich) -> Browser? { reiter.first { $0.bereich == bereich }?.browser }
    private func ansicht(_ id: UUID) -> Browser? { reiter.first { $0.id == id }?.browser }

    /// Festen Tab wählen – aus jedem Fenster: das Hauptfenster kommt nach vorn
    func waehlen(_ bereich: Bereich) {
        guard let r = reiter.first(where: { $0.bereich == bereich }) else { return }
        auswahl = r.id
        hauptfenster?.makeKeyAndOrderFront(nil)
    }

    /// Titel des Hauptfensters = Name seines Fenstertabs: der gewählte Bereich (der Seitentitel des CRM ist meist nur
    /// „Betreuung“)
    var fenstertitel: String { aktuellerReiter.bereich.titel }

    /// „+“ in der Tableiste von macOS: neuer Tab mit der Startseite des CRM
    func neuerTab() {
        reiterOeffnen(adresse(.buero), vorn: true)
    }

    /// Zu welchem Dienst gehört die Adresse? CRM und paperless können auf demselben Rechner liegen, darum mit Port
    func dienst(von url: URL) -> Dienst? {
        Dienst.allCases.first { d in
            let a = adresse(d)
            return a.scheme == url.scheme && a.host() == url.host() && a.port == url.port
        }
    }

    /// Nachricht des CRM (betreuung:app-reiter): Seite in ihren Tab – fester Tab, offene Akte mit demselben Schlüssel
    /// (dieselbe Person nicht zweimal) oder eine neue Akte als Fenstertab
    func oeffnen(schluessel: String?, _ url: URL) {
        guard dienst(von: url) == .crm else {
            protokoll.error("Nachricht mit fremder Adresse verworfen: \(ohneParameter(url), privacy: .public)")
            return
        }
        if let s = schluessel, let bereich = Bereich(rawValue: s), let r = reiter.first(where: { $0.bereich == bereich }) {
            // Noch nicht geladen oder eine andere Seite: laden (nur die Adresse nach „#“ ändert sich, die Seite bleibt)
            if r.browser.webView.url != url { r.browser.laden(url) }
            waehlen(bereich)
            return
        }
        if let s = schluessel, let a = akten.first(where: { $0.schluessel == s }) {
            a.fenster.makeKeyAndOrderFront(nil)
            return
        }
        akteOeffnen(Browser(arbeitsplatz: self, startadresse: url), schluessel: schluessel, vorn: true)
    }

    /// Link in den anderen Dienst: paperless (nur noch „Verwaltung in paperless“) als eigener Fenstertab, einer für alle
    /// Links dorthin; aus paperless zurück ins CRM in den Tab „Büro“. false: kein solcher Link
    func imFestenReiter(_ url: URL, von quelle: URL?) -> Bool {
        guard let ziel = dienst(von: url), ziel != quelle.flatMap(dienst(von:)) else { return false }
        if ziel == .paperless {
            if let a = akten.first(where: { $0.schluessel == "paperless" }) {
                a.browser.laden(url)
                a.fenster.makeKeyAndOrderFront(nil)
            } else {
                akteOeffnen(Browser(arbeitsplatz: self, startadresse: url), schluessel: "paperless", vorn: true)
            }
            protokoll.notice("paperless im Tab: \(ohneParameter(url), privacy: .public)")
            return true
        }
        ansicht(.buero)?.laden(url)
        waehlen(.buero)
        return true
    }

    /// Link als Fenstertab; vorn (gewählt) oder dahinter (⌘-Klick, wie in Safari)
    func reiterOeffnen(_ url: URL, vorn: Bool) {
        akteOeffnen(Browser(arbeitsplatz: self, startadresse: url), schluessel: nil, vorn: vorn)
    }

    /// Fenster, das eine Seite öffnet (target=_blank, „Link in neuem Tab öffnen“): WebKit gibt die Konfiguration vor
    func reiterOeffnen(konfiguration: WKWebViewConfiguration) -> WKWebView {
        let browser = Browser(arbeitsplatz: self, konfiguration: konfiguration)
        akteOeffnen(browser, schluessel: nil, vorn: true)
        return browser.webView
    }

    /// Neue Akte als Fenstertab rechts vom Fenster vorn (oder vom Hauptfenster)
    private func akteOeffnen(_ browser: Browser, schluessel: String?, vorn: Bool) {
        let bezug = NSApp.keyWindow.flatMap { $0.tabbingIdentifier == Self.tabGruppe ? $0 : nil } ?? hauptfenster
        let akte = Akte(arbeitsplatz: self, browser: browser, schluessel: schluessel, rahmen: bezug?.frame)
        akten.append(akte)
        if let bezug {
            bezug.addTabbedWindow(akte.fenster, ordered: .above)
            (vorn ? akte.fenster : bezug).makeKeyAndOrderFront(nil)
        } else {
            akte.fenster.makeKeyAndOrderFront(nil)
        }
    }

    /// Fenster einer Akte geschlossen (Akte.windowWillClose)
    func entfernen(_ akte: Akte) {
        akten.removeAll { $0 === akte }
    }

    /// window.close() in einer Akte (z. B. Editor geschlossen)
    func schliessen(webView: WKWebView) {
        akten.first { $0.browser.webView === webView }?.fenster.close()
    }

    /// ⌘W: Akten, Popups und Einstellungen schließen sich; das Hauptfenster mit den festen Tabs bleibt
    func schliessenBefehl() {
        if let fenster = NSApp.keyWindow, fenster !== hauptfenster {
            fenster.performClose(nil)
        } else {
            NSSound.beep()
        }
    }

    /// Fenster → Nebeneinander (⌥⌘N): die Akte vorn (sonst die zuletzt geöffnete) als eigenes Fenster in die rechte
    /// Hälfte des Bildschirms, das Hauptfenster in die linke – zwei Seiten gleichzeitig vor Augen, ohne Fenster zu ziehen
    func nebeneinander() {
        guard let haupt = hauptfenster, let akte = akten.first(where: { $0.fenster.isKeyWindow }) ?? akten.last,
              let bildschirm = haupt.screen ?? NSScreen.main else {
            NSSound.beep()
            return
        }
        let fenster = akte.fenster!
        if (fenster.tabGroup?.windows.count ?? 1) > 1 {
            fenster.moveTabToNewWindow(nil)
        }
        let flaeche = bildschirm.visibleFrame
        let links = (flaeche.width / 2).rounded(.down)
        haupt.setFrame(NSRect(x: flaeche.minX, y: flaeche.minY, width: links, height: flaeche.height), display: true)
        fenster.setFrame(NSRect(x: flaeche.minX + links, y: flaeche.minY, width: flaeche.width - links, height: flaeche.height), display: true)
        haupt.orderFront(nil)
        fenster.makeKeyAndOrderFront(nil)
    }

    /// ⌘⇧] / ⌘⇧[: nächster bzw. voriger fester Tab, ringsum (⌃⇥ wechselt die Fenstertabs, wie überall in macOS)
    func blaettern(_ schritt: Int) {
        guard let i = reiter.firstIndex(where: { $0.id == auswahl }) else { return }
        waehlen(reiter[(i + schritt + reiter.count) % reiter.count].bereich)
    }

    func adresse(_ dienst: Dienst) -> URL {
        let text = UserDefaults.standard.string(forKey: dienst.einstellung.schluessel) ?? dienst.einstellung.standard
        return Self.pruefen(text) ?? URL(string: dienst.einstellung.standard)!
    }

    /// Startadresse eines festen Tabs: Adresse des Dienstes, im CRM mit der Seite des Bereichs
    func adresse(_ bereich: Bereich) -> URL {
        let basis = adresse(bereich.dienst)
        return bereich.seite.isEmpty ? basis : URL(string: basis.absoluteString + "/" + bereich.seite) ?? basis
    }

    /// Nur vollständige http- oder https-Adressen, ohne Pfad am Ende
    static func pruefen(_ text: String) -> URL? {
        let getrimmt = text.trimmingCharacters(in: .whitespaces).trimmingCharacters(in: CharacterSet(charactersIn: "/"))
        guard let url = URL(string: getrimmt), let schema = url.scheme?.lowercased(),
              schema == "http" || schema == "https", url.host() != nil else { return nil }
        return url
    }

    /// Neue Adresse eines Dienstes: alle festen Tabs dieses Dienstes laden neu
    func adresseSetzen(_ text: String, fuer dienst: Dienst) -> Bool {
        guard let url = Self.pruefen(text) else { return false }
        UserDefaults.standard.set(url.absoluteString, forKey: dienst.einstellung.schluessel)
        for r in reiter where r.bereich.dienst == dienst {
            r.browser.neuStarten(adresse(r.bereich))
        }
        return true
    }

    /// Gehört die Adresse zu einem der eigenen Dienste? Fremde Seiten (Karten, Gerichte …) öffnet der Standardbrowser.
    func istEigen(_ url: URL) -> Bool {
        if url.scheme == "about" || url.scheme == "blob" || url.scheme == "data" { return true }
        let eigene = Dienst.allCases.map { adresse($0) }
        return eigene.contains { $0.host() == url.host() }
    }

    /// Adressen von CRM und paperless – nur Anmeldungen mit Rücksprung dorthin führt die App im Systemfenster aus
    var eigeneDienste: [URL] { Dienst.allCases.map { adresse($0) } }
}
