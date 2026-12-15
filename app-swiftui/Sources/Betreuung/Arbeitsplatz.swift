// Bereiche der Seitenleiste und ihre Webansichten. Jede Ansicht bleibt beim Wechseln bestehen (offene Akte, Editor);
// die Serveradressen stehen in den Einstellungen, damit dieselbe App mit dem eigenen Mac, einem Rechner im Büro oder
// einem Server arbeitet (Betriebsarten A–C).
// SPDX-License-Identifier: AGPL-3.0-or-later
import Foundation
import WebKit

enum Bereich: String, CaseIterable, Identifiable {
    case crm, paperless

    var id: String { rawValue }

    var titel: String {
        switch self {
        case .crm: "CRM"
        case .paperless: "paperless"
        }
    }

    var symbol: String {
        switch self {
        case .crm: "person.2.crop.square.stack"
        case .paperless: "doc.text.magnifyingglass"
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

@MainActor
final class Arbeitsplatz: ObservableObject {
    @Published var auswahl: Bereich = .crm
    private(set) var ansichten: [Bereich: Browser] = [:]

    init() {
        for bereich in Bereich.allCases {
            ansichten[bereich] = Browser(arbeitsplatz: self, startadresse: adresse(bereich))
        }
    }

    var aktuell: Browser { ansichten[auswahl]! }

    func adresse(_ bereich: Bereich) -> URL {
        let text = UserDefaults.standard.string(forKey: bereich.einstellung.schluessel) ?? bereich.einstellung.standard
        return Self.pruefen(text) ?? URL(string: bereich.einstellung.standard)!
    }

    /// Nur vollständige http- oder https-Adressen, ohne Pfad am Ende
    static func pruefen(_ text: String) -> URL? {
        let getrimmt = text.trimmingCharacters(in: .whitespaces).trimmingCharacters(in: CharacterSet(charactersIn: "/"))
        guard let url = URL(string: getrimmt), let schema = url.scheme?.lowercased(),
              schema == "http" || schema == "https", url.host() != nil else { return nil }
        return url
    }

    func adresseSetzen(_ text: String, fuer bereich: Bereich) -> Bool {
        guard let url = Self.pruefen(text) else { return false }
        UserDefaults.standard.set(url.absoluteString, forKey: bereich.einstellung.schluessel)
        ansichten[bereich]?.laden(url)
        return true
    }

    /// Gehört die Adresse zu einem der eigenen Dienste? Fremde Seiten (Karten, Gerichte …) öffnet der Standardbrowser.
    func istEigen(_ url: URL) -> Bool {
        if url.scheme == "about" || url.scheme == "blob" || url.scheme == "data" { return true }
        let eigene = Bereich.allCases.map { adresse($0) }
        return eigene.contains { $0.host() == url.host() }
    }

    /// Adressen von CRM und paperless – nur Anmeldungen mit Rücksprung dorthin führt die App im Systemfenster aus
    var eigeneDienste: [URL] { Bereich.allCases.map { adresse($0) } }
}
