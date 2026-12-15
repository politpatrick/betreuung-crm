// Tabs des Hauptfensters (Wunsch des Nutzers, 15.12.2026): fest vorn Büro (Startseite) und die Menüpunkte des CRM, dann
// das Archiv (paperless); dahinter Tabs je betreuter Person, Dokument im Editor und aus Links. Welche Seite des CRM in welchen Tab gehört, entscheidet das CRM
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
        case .crm: "Büro (CRM)"
        case .paperless: "Archiv (paperless)"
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

    var dienst: Dienst { self == .archiv ? .paperless : .crm }

    /// Seite des CRM (Teil ab „#“); leer: Startseite
    var seite: String {
        switch self {
        case .buero, .archiv: ""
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

/// Ein Tab: fest (bereich) oder dahinter, mit Schlüssel aus dem CRM („person:<id>“ …) oder aus einem Link (schließbar)
struct Reiter: Identifiable {
    let id = UUID()
    let bereich: Bereich?
    var schluessel: String? = nil
    let browser: Browser
}

@MainActor
final class Arbeitsplatz: ObservableObject {
    @Published private(set) var reiter: [Reiter] = []
    @Published var auswahl = UUID() {
        didSet { aktuell.vorbereiten() }
    }
    /// Breite des Fensters, für die Tableiste in der Toolbar (Hauptfenster)
    @Published var fensterbreite: CGFloat = 1200
    /// Seitentitel je Tab (document.title), für Tabs aus Links und den Fenstertitel
    @Published private(set) var seitentitel: [UUID: String] = [:]
    private var beobachtungen: [UUID: NSKeyValueObservation] = [:]

    init() {
        for bereich in Bereich.allCases {
            let browser = Browser(arbeitsplatz: self, startadresse: adresse(bereich), sofort: bereich == .buero)
            hinzufuegen(Reiter(bereich: bereich, browser: browser), nach: nil)
        }
        auswahl = reiter[0].id
        tastenEinrichten()
    }

    private var tastenWaechter: Any?

    /// ⌘⇧] und ⌘⇧[ (wie in Safari) neben ⌃⇥ aus dem Menü – ein Menüeintrag kennt nur ein Kürzel
    private func tastenEinrichten() {
        tastenWaechter = NSEvent.addLocalMonitorForEvents(matching: .keyDown) { [weak self] ereignis in
            let tasten = ereignis.modifierFlags.intersection(.deviceIndependentFlagsMask)
            guard tasten == [.command, .shift], let zeichen = ereignis.charactersIgnoringModifiers else { return ereignis }
            let schritt = ["]": 1, "}": 1, "[": -1, "{": -1][zeichen]
            guard let schritt else { return ereignis }
            MainActor.assumeIsolated { self?.blaettern(schritt) }
            return nil
        }
    }

    var aktuellerReiter: Reiter { reiter.first { $0.id == auswahl } ?? reiter[0] }
    var aktuell: Browser { aktuellerReiter.browser }

    func ansicht(_ bereich: Bereich) -> Browser? { reiter.first { $0.bereich == bereich }?.browser }

    func waehlen(_ bereich: Bereich) {
        if let r = reiter.first(where: { $0.bereich == bereich }) { auswahl = r.id }
    }

    /// Feste Tabs heißen wie ihr Bereich, die übrigen wie ihre Seite
    func titel(_ r: Reiter) -> String {
        if let bereich = r.bereich { return bereich.titel }
        if let t = seitentitel[r.id], !t.isEmpty { return t }
        return r.browser.webView.url?.host() ?? "Neuer Tab"
    }

    var fenstertitel: String {
        let r = aktuellerReiter
        guard let bereich = r.bereich else { return titel(r) }
        let t = seitentitel[r.id] ?? ""
        return t.isEmpty ? bereich.titel : t
    }

    /// Zu welchem Dienst gehört die Adresse? CRM und paperless können auf demselben Rechner liegen, darum mit Port
    func dienst(von url: URL) -> Dienst? {
        Dienst.allCases.first { d in
            let a = adresse(d)
            return a.scheme == url.scheme && a.host() == url.host() && a.port == url.port
        }
    }

    /// Nachricht des CRM (betreuung:app-reiter): Seite in ihren Tab – fester Tab, vorhandener Tab mit demselben
    /// Schlüssel (dieselbe Person nicht zweimal) oder ein neuer rechts vom gewählten
    func oeffnen(schluessel: String?, _ url: URL) {
        guard dienst(von: url) == .crm else {
            protokoll.error("Nachricht mit fremder Adresse verworfen: \(ohneParameter(url), privacy: .public)")
            return
        }
        if let s = schluessel, let bereich = Bereich(rawValue: s), let r = reiter.first(where: { $0.bereich == bereich }) {
            // Noch nicht geladen oder eine andere Seite: laden (nur die Adresse nach „#“ ändert sich, die Seite bleibt)
            if r.browser.webView.url != url { r.browser.laden(url) }
            auswahl = r.id
            return
        }
        if let s = schluessel, let r = reiter.first(where: { $0.schluessel == s }) {
            auswahl = r.id
            return
        }
        let r = Reiter(bereich: nil, schluessel: schluessel, browser: Browser(arbeitsplatz: self, startadresse: url))
        hinzufuegen(r, nach: auswahl)
        auswahl = r.id
    }

    /// Link in den anderen Dienst (Büro → Archiv und umgekehrt): im festen Tab dieses Dienstes laden und dorthin
    /// wechseln, statt die Seite im aktuellen zu ersetzen (Wunsch des Nutzers, 15.12.2026). false: kein solcher Link
    func imFestenReiter(_ url: URL, von quelle: URL?) -> Bool {
        guard let ziel = dienst(von: url), ziel != quelle.flatMap(dienst(von:)) else { return false }
        let bereich: Bereich = ziel == .paperless ? .archiv : .buero
        guard let r = reiter.first(where: { $0.bereich == bereich }) else { return false }
        r.browser.laden(url)
        auswahl = r.id
        protokoll.notice("In den Tab \(bereich.titel, privacy: .public): \(ohneParameter(url), privacy: .public)")
        return true
    }

    /// Link als Tab rechts vom gewählten; vorn (gewählt) oder dahinter (⌘-Klick, wie in Safari)
    func reiterOeffnen(_ url: URL, vorn: Bool) {
        let r = Reiter(bereich: nil, browser: Browser(arbeitsplatz: self, startadresse: url))
        hinzufuegen(r, nach: auswahl)
        if vorn { auswahl = r.id }
    }

    /// Fenster, das eine Seite öffnet (target=_blank, „Link in neuem Tab öffnen“): WebKit gibt die Konfiguration vor
    func reiterOeffnen(konfiguration: WKWebViewConfiguration) -> WKWebView {
        let r = Reiter(bereich: nil, browser: Browser(arbeitsplatz: self, konfiguration: konfiguration))
        hinzufuegen(r, nach: auswahl)
        auswahl = r.id
        return r.browser.webView
    }

    /// Nur Tabs hinter den festen; danach ist der linke Nachbar gewählt
    func schliessen(_ id: UUID) {
        guard let i = reiter.firstIndex(where: { $0.id == id }), reiter[i].bereich == nil else { return }
        if auswahl == id { auswahl = reiter[i - 1].id }
        reiter.remove(at: i)
        seitentitel[id] = nil
        beobachtungen[id] = nil
    }

    /// window.close() in einem Tab (z. B. Editor geschlossen)
    func schliessen(webView: WKWebView) {
        if let r = reiter.first(where: { $0.browser.webView === webView }) { schliessen(r.id) }
    }

    /// ⌘W: ein Popup oder die Einstellungen schließen sich selbst, im Hauptfenster der gewählte Tab hinter den festen
    func schliessenBefehl() {
        if let fenster = NSApp.keyWindow, fenster !== reiter[0].browser.webView.window {
            fenster.performClose(nil)
        } else if aktuellerReiter.bereich == nil {
            schliessen(auswahl)
        } else {
            NSSound.beep()
        }
    }

    /// ⌘⇧] / ⌘⇧[: nächster bzw. voriger Tab, ringsum
    func blaettern(_ schritt: Int) {
        guard let i = reiter.firstIndex(where: { $0.id == auswahl }) else { return }
        auswahl = reiter[(i + schritt + reiter.count) % reiter.count].id
    }

    private func hinzufuegen(_ r: Reiter, nach: UUID?) {
        // rechts vom gewählten, aber immer hinter den festen Tabs
        let fest = reiter.filter { $0.bereich != nil }.count
        let i = nach.flatMap { id in reiter.firstIndex { $0.id == id } }.map { max($0 + 1, fest) } ?? reiter.count
        reiter.insert(r, at: i)
        // KVO meldet auf dem Hauptthread (WebKit ändert den Titel nur dort)
        beobachtungen[r.id] = r.browser.webView.observe(\.title, options: [.initial, .new]) { [weak self] webView, _ in
            MainActor.assumeIsolated {
                self?.seitentitel[r.id] = webView.title ?? ""
            }
        }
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
        for r in reiter {
            if let bereich = r.bereich, bereich.dienst == dienst { r.browser.neuStarten(adresse(bereich)) }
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
