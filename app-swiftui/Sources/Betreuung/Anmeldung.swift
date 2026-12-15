// Anmeldung über Pocket ID im Systemfenster (ADR 0022). WKWebView erlaubt Passkeys nur mit Associated Domain, also
// HTTPS-Domain und Apple-Developer-Konto. Deshalb fängt die App die Autorisierungsanfrage von CRM oder paperless ab,
// kennzeichnet den state und öffnet dieselbe Adresse in ASWebAuthenticationSession, wo Passkeys gehen. Pocket ID leitet
// auf die gewohnte Rücksprung-Adresse zurück (dieselbe, die der Dienst beim Code-Tausch nennt). Dort reicht das CRM
// (Entry Point OauthCallback) bzw. der Vorschaltdienst vor paperless das Gekennzeichnete an betreuung:// weiter. Die App
// lädt dann die Rücksprung-Adresse mit Code und ursprünglichem state in der Ansicht, die die Anmeldung begonnen hat –
// dort liegt das Sitzungs-Cookie, gegen das der Dienst den state prüft.
// SPDX-License-Identifier: AGPL-3.0-or-later
import AuthenticationServices
import AppKit

@MainActor
final class Anmeldung: NSObject, ASWebAuthenticationPresentationContextProviding {
    static let kennzeichen = "betreuung-app."   // wie AppRueckkehr::KENNZEICHEN und die Regel in compose.yaml
    static let schema = "betreuung"

    private weak var fenster: NSWindow?
    private let rueckkehr: URL   // Rücksprung-Adresse aus der Anfrage
    private let fertig: (URL?) -> Void
    private var sitzung: ASWebAuthenticationSession?
    private var state = ""

    /// Rücksprung-Adresse einer Autorisierungsanfrage (OIDC, Antwort als Code), wenn sie zu einem eigenen Dienst führt
    static func rueckkehr(_ url: URL, eigeneDienste: [URL]) -> URL? {
        guard let teile = URLComponents(url: url, resolvingAgainstBaseURL: false) else { return nil }
        let werte = Dictionary((teile.queryItems ?? []).map { ($0.name, $0.value ?? "") }, uniquingKeysWith: { a, _ in a })
        guard werte["response_type"] == "code", werte["state"] != nil,
              let ziel = werte["redirect_uri"].flatMap(URL.init(string:)) else { return nil }
        let eigen = eigeneDienste.contains { $0.scheme == ziel.scheme && $0.host() == ziel.host() && $0.port == ziel.port }
        return eigen ? ziel : nil
    }

    /// fertig: Adresse, die die Ansicht laden soll – nil, wenn nichts zu laden ist (abgebrochen auf einer ganzen Seite)
    init(fenster: NSWindow?, rueckkehr: URL, fertig: @escaping (URL?) -> Void) {
        self.fenster = fenster
        self.rueckkehr = rueckkehr
        self.fertig = fertig
    }

    func starten(_ url: URL) {
        var teile = URLComponents(url: url, resolvingAgainstBaseURL: false)!
        teile.queryItems = teile.queryItems?.map { eintrag in
            guard eintrag.name == "state" else { return eintrag }
            state = eintrag.value ?? ""
            return URLQueryItem(name: "state", value: Self.kennzeichen + state)
        }
        let sitzung = ASWebAuthenticationSession(url: teile.url!, callbackURLScheme: Self.schema) { [weak self] antwort, fehler in
            Task { @MainActor in self?.beenden(antwort, fehler) }
        }
        sitzung.presentationContextProvider = self
        self.sitzung = sitzung
        if !sitzung.start() {
            beenden(nil, nil)
        }
    }

    private func beenden(_ antwort: URL?, _ fehler: Error?) {
        sitzung = nil
        var ziel = URLComponents(url: rueckkehr, resolvingAgainstBaseURL: false)!
        let werte = antwort.flatMap { URLComponents(url: $0, resolvingAgainstBaseURL: false)?.queryItems } ?? []
        // Das CRM gibt den state ohne Kennzeichen zurück, der Vorschaltdienst vor paperless mit
        let passt = werte.contains { $0.name == "state" && ($0.value == state || $0.value == Self.kennzeichen + state) }
        if passt {
            ziel.queryItems = werte.filter { ["code", "error", "error_description", "iss"].contains($0.name) }
                + [URLQueryItem(name: "state", value: state)]
            protokoll.notice("Anmeldung: Antwort erhalten, weiter an \(ohneParameter(self.rueckkehr), privacy: .public)")
            fertig(ziel.url!)
            return
        }
        let abgebrochen = (fehler as? ASWebAuthenticationSessionError)?.code == .canceledLogin
        protokoll.notice("Anmeldung \(abgebrochen ? "abgebrochen" : "fehlgeschlagen", privacy: .public): \(fehler?.localizedDescription ?? "ohne passende Antwort", privacy: .public)")
        // Im Popup des CRM ein Fehler mit dem ursprünglichen state, damit das CRM das Popup schließt; auf einer ganzen
        // Seite (paperless) bleibt einfach die Anmeldeseite stehen
        guard fenster != nil else { fertig(nil); return }
        ziel.queryItems = [
            URLQueryItem(name: "error", value: abgebrochen ? "access_denied" : "server_error"),
            URLQueryItem(name: "error_description", value: abgebrochen ? "Anmeldung abgebrochen" : "Anmeldung fehlgeschlagen"),
            URLQueryItem(name: "state", value: state),
        ]
        fertig(ziel.url!)
    }

    nonisolated func presentationAnchor(for session: ASWebAuthenticationSession) -> ASPresentationAnchor {
        MainActor.assumeIsolated { fenster ?? NSApp.keyWindow ?? NSApp.windows.first ?? ASPresentationAnchor() }
    }
}
