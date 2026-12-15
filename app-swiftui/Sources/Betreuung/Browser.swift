// Eine Webansicht mit allem, was die Oberflächen von CRM, paperless und ONLYOFFICE vom Browser erwarten: Popups mit
// Größe als eigenes Fenster (Anmeldung), andere neue Fenster und ⌘-Klicks als Reiter, Dateiauswahl zum Hochladen, Downloads in den Download-Ordner, Rückfragen von JavaScript.
// Alle Ansichten teilen den Standard-Datenspeicher, damit die Anmeldung bleibt.
// SPDX-License-Identifier: AGPL-3.0-or-later
import AppKit
import OSLog
import WebKit

/// Protokoll der App (Konsole oder: log stream --predicate 'subsystem == "de.betreuung.app"'), Adressen ohne Parameter
let protokoll = Logger(subsystem: "de.betreuung.app", category: "web")

func ohneParameter(_ url: URL?) -> String {
    guard let url, var teile = URLComponents(url: url, resolvingAgainstBaseURL: false) else { return "-" }
    teile.query = nil
    teile.fragment = nil
    return teile.string ?? "-"
}

/// Kontextmenü: „… in neuem Fenster öffnen“ öffnet in der App einen Tab (Browser, window.open ohne Größe) – so heißt es
/// auch (Wunsch des Nutzers, 15.12.2026)
final class Webseite: WKWebView {
    private static let tabStattFenster = [
        "WKMenuItemIdentifierOpenLinkInNewWindow": "Link in neuem Tab öffnen",
        "WKMenuItemIdentifierOpenImageInNewWindow": "Bild in neuem Tab öffnen",
        "WKMenuItemIdentifierOpenMediaInNewWindow": "Video in neuem Tab öffnen",
        "WKMenuItemIdentifierOpenFrameInNewWindow": "Rahmen in neuem Tab öffnen",
    ]

    override func willOpenMenu(_ menu: NSMenu, with event: NSEvent) {
        for eintrag in menu.items {
            if let titel = eintrag.identifier.flatMap({ Self.tabStattFenster[$0.rawValue] }) { eintrag.title = titel }
        }
        super.willOpenMenu(menu, with: event)
    }
}

/// Empfänger der Nachricht „betreuung“ aus dem CRM: {schluessel, adresse}. Eigene Klasse mit schwachem Verweis, weil
/// WebKit Empfänger festhält.
final class Nachrichten: NSObject, WKScriptMessageHandler {
    private weak var arbeitsplatz: Arbeitsplatz?

    init(arbeitsplatz: Arbeitsplatz) {
        self.arbeitsplatz = arbeitsplatz
    }

    func userContentController(_ userContentController: WKUserContentController, didReceive message: WKScriptMessage) {
        MainActor.assumeIsolated {
            guard let werte = message.body as? [String: Any], let text = werte["adresse"] as? String,
                  let url = URL(string: text) else { return }
            arbeitsplatz?.oeffnen(schluessel: werte["schluessel"] as? String, url)
        }
    }
}

@MainActor
final class Browser: NSObject {
    let webView: WKWebView
    private unowned let arbeitsplatz: Arbeitsplatz
    private weak var fenster: NSWindow?   // nur bei Popups: das eigene Fenster
    private var popups: [Browser] = []
    private var anmeldung: Anmeldung?
    /// Seite, die erst geladen wird, wenn der Tab zum ersten Mal gewählt ist
    private var startadresse: URL?

    /// sofort false: erst laden, wenn der Tab gebraucht wird (vorbereiten)
    init(arbeitsplatz: Arbeitsplatz, startadresse: URL, sofort: Bool = true) {
        let konfiguration = WKWebViewConfiguration()
        konfiguration.websiteDataStore = .default()
        konfiguration.preferences.javaScriptCanOpenWindowsAutomatically = true
        // Das CRM meldet, in welchen Tab eine Seite gehört (betreuung:app-reiter); Popups und Tabs aus window.open
        // erben die Konfiguration samt Empfänger
        konfiguration.userContentController.add(Nachrichten(arbeitsplatz: arbeitsplatz), name: "betreuung")
        // Kennzeichen vor dem ersten Zeichnen: das CRM blendet in der App sein Menü aus, die Tabs ersetzen es (thema.css)
        konfiguration.userContentController.addUserScript(WKUserScript(
            source: "document.documentElement.classList.add('bt-app')", injectionTime: .atDocumentStart, forMainFrameOnly: true))
        self.webView = Webseite(frame: .zero, configuration: konfiguration)
        self.arbeitsplatz = arbeitsplatz
        super.init()
        einrichten()
        if sofort { laden(startadresse) } else { self.startadresse = startadresse }
    }

    /// Popup oder Reiter aus window.open: WebKit gibt die Konfiguration vor, damit window.opener erhalten bleibt
    init(arbeitsplatz: Arbeitsplatz, konfiguration: WKWebViewConfiguration) {
        self.webView = Webseite(frame: .zero, configuration: konfiguration)
        self.arbeitsplatz = arbeitsplatz
        super.init()
        einrichten()
    }

    private func einrichten() {
        webView.uiDelegate = self
        webView.navigationDelegate = self
        webView.allowsBackForwardNavigationGestures = true
        webView.isInspectable = true   // Safari → Entwickler, zur Fehlersuche
    }

    func laden(_ url: URL) {
        startadresse = nil
        webView.load(URLRequest(url: url))
    }

    /// Tab gewählt: vorgemerkte Seite jetzt laden
    func vorbereiten() {
        if let url = startadresse { laden(url) }
    }

    /// Neue Startadresse (Einstellungen): geladene Tabs laden neu, vorgemerkte merken sie sich
    func neuStarten(_ url: URL) {
        if startadresse != nil { startadresse = url } else { laden(url) }
    }

    private func popupOeffnen(_ popup: Browser, merkmale: WKWindowFeatures) {
        let breite = merkmale.width?.doubleValue ?? 900
        let hoehe = merkmale.height?.doubleValue ?? 800
        let fenster = NSWindow(contentRect: NSRect(x: 0, y: 0, width: breite, height: hoehe),
                               styleMask: [.titled, .closable, .resizable, .miniaturizable], backing: .buffered, defer: false)
        fenster.isReleasedWhenClosed = false
        fenster.contentView = popup.webView
        fenster.title = "Betreuung"
        fenster.center()
        fenster.makeKeyAndOrderFront(nil)
        popup.fenster = fenster
        popups.append(popup)
        protokoll.notice("Popup geöffnet")
    }
}

extension Browser: WKUIDelegate {
    func webView(_ webView: WKWebView, createWebViewWith configuration: WKWebViewConfiguration,
                 for navigationAction: WKNavigationAction, windowFeatures: WKWindowFeatures) -> WKWebView? {
        if let url = navigationAction.request.url, !arbeitsplatz.istEigen(url) {
            NSWorkspace.shared.open(url)
            return nil
        }
        // „In paperless öffnen“ aus dem Büro (target=_blank) und umgekehrt: im festen Reiter des anderen Dienstes
        if let url = navigationAction.request.url, fenster == nil, arbeitsplatz.imFestenReiter(url, von: webView.url) {
            return nil
        }
        // Mit Größe (Anmelde-Popup des CRM: width=800,height=800) ein Fenster, sonst ein Reiter
        guard windowFeatures.width != nil || windowFeatures.height != nil else {
            return arbeitsplatz.reiterOeffnen(konfiguration: configuration)
        }
        let popup = Browser(arbeitsplatz: arbeitsplatz, konfiguration: configuration)
        popupOeffnen(popup, merkmale: windowFeatures)
        return popup.webView
    }

    func webViewDidClose(_ webView: WKWebView) {
        if let fenster {
            fenster.close()
        } else {
            arbeitsplatz.schliessen(webView: webView)
        }
    }

    func webView(_ webView: WKWebView, runOpenPanelWith parameters: WKOpenPanelParameters,
                 initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping @MainActor ([URL]?) -> Void) {
        let panel = NSOpenPanel()
        panel.allowsMultipleSelection = parameters.allowsMultipleSelection
        panel.canChooseDirectories = parameters.allowsDirectories
        panel.begin { antwort in completionHandler(antwort == .OK ? panel.urls : nil) }
    }

    func webView(_ webView: WKWebView, runJavaScriptAlertPanelWithMessage message: String,
                 initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping @MainActor () -> Void) {
        let hinweis = NSAlert()
        hinweis.messageText = message
        hinweis.runModal()
        completionHandler()
    }

    func webView(_ webView: WKWebView, runJavaScriptConfirmPanelWithMessage message: String,
                 initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping @MainActor (Bool) -> Void) {
        let frage = NSAlert()
        frage.messageText = message
        frage.addButton(withTitle: "OK")
        frage.addButton(withTitle: "Abbrechen")
        completionHandler(frage.runModal() == .alertFirstButtonReturn)
    }

    func webView(_ webView: WKWebView, runJavaScriptTextInputPanelWithPrompt prompt: String, defaultText: String?,
                 initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping @MainActor (String?) -> Void) {
        let frage = NSAlert()
        frage.messageText = prompt
        let feld = NSTextField(frame: NSRect(x: 0, y: 0, width: 300, height: 24))
        feld.stringValue = defaultText ?? ""
        frage.accessoryView = feld
        frage.addButton(withTitle: "OK")
        frage.addButton(withTitle: "Abbrechen")
        completionHandler(frage.runModal() == .alertFirstButtonReturn ? feld.stringValue : nil)
    }
}

extension Browser: WKNavigationDelegate {
    func webView(_ webView: WKWebView, decidePolicyFor navigationAction: WKNavigationAction) async -> WKNavigationActionPolicy {
        if navigationAction.shouldPerformDownload { return .download }
        guard let url = navigationAction.request.url else { return .allow }

        // Anmeldung über Pocket ID (CRM im Popup, paperless als ganze Seite): Passkeys gehen in WKWebView nicht –
        // im Systemfenster ausführen (ADR 0022)
        if navigationAction.targetFrame?.isMainFrame != false,
           let rueckkehr = Anmeldung.rueckkehr(url, eigeneDienste: arbeitsplatz.eigeneDienste) {
            let anmeldung = Anmeldung(fenster: fenster, rueckkehr: rueckkehr) { [weak self] ziel in
                if let ziel { self?.webView.load(URLRequest(url: ziel)) }
                self?.anmeldung = nil
            }
            self.anmeldung = anmeldung
            protokoll.notice("Anmeldung im Systemfenster für \(ohneParameter(rueckkehr), privacy: .public)")
            anmeldung.starten(url)
            return .cancel
        }

        // Links aus dem CRM auf fremde Seiten (Karten, Webseiten von Institutionen) im Standardbrowser
        if navigationAction.navigationType == .linkActivated, !arbeitsplatz.istEigen(url) {
            NSWorkspace.shared.open(url)
            return .cancel
        }

        // ⌘-Klick auf einen eigenen Link: Reiter dahinter, mit ⇧ vorn (wie in Safari)
        if navigationAction.navigationType == .linkActivated, navigationAction.modifierFlags.contains(.command), fenster == nil {
            arbeitsplatz.reiterOeffnen(url, vorn: navigationAction.modifierFlags.contains(.shift))
            return .cancel
        }

        // Gewöhnlicher Link in den anderen Dienst: in dessen festem Reiter, die Seite hier bleibt stehen
        if navigationAction.navigationType == .linkActivated, navigationAction.targetFrame?.isMainFrame == true, fenster == nil,
           arbeitsplatz.imFestenReiter(url, von: webView.url) {
            return .cancel
        }
        return .allow
    }

    func webView(_ webView: WKWebView, didFinish navigation: WKNavigation!) {
        protokoll.notice("Geladen: \(ohneParameter(webView.url), privacy: .public)")
    }

    func webView(_ webView: WKWebView, didFail navigation: WKNavigation!, withError error: Error) {
        protokoll.error("Fehler: \(ohneParameter(webView.url), privacy: .public) \(error.localizedDescription, privacy: .public)")
    }

    func webView(_ webView: WKWebView, didFailProvisionalNavigation navigation: WKNavigation!, withError error: Error) {
        protokoll.error("Nicht erreichbar: \(error.localizedDescription, privacy: .public)")
    }

    func webView(_ webView: WKWebView, decidePolicyFor navigationResponse: WKNavigationResponse) async -> WKNavigationResponsePolicy {
        navigationResponse.canShowMIMEType ? .allow : .download
    }

    func webView(_ webView: WKWebView, navigationAction: WKNavigationAction, didBecome download: WKDownload) {
        download.delegate = self
    }

    func webView(_ webView: WKWebView, navigationResponse: WKNavigationResponse, didBecome download: WKDownload) {
        download.delegate = self
    }
}

extension Browser: WKDownloadDelegate {
    func download(_ download: WKDownload, decideDestinationUsing response: URLResponse,
                  suggestedFilename: String) async -> URL? {
        let ordner = FileManager.default.urls(for: .downloadsDirectory, in: .userDomainMask)[0]
        let name = suggestedFilename as NSString
        var ziel = ordner.appendingPathComponent(suggestedFilename)
        var nummer = 2
        while FileManager.default.fileExists(atPath: ziel.path) {
            let neu = name.pathExtension.isEmpty ? "\(name) \(nummer)" : "\(name.deletingPathExtension) \(nummer).\(name.pathExtension)"
            ziel = ordner.appendingPathComponent(neu)
            nummer += 1
        }
        return ziel
    }

    func downloadDidFinish(_ download: WKDownload) {
        protokoll.notice("Download fertig")
        if let ziel = download.progress.fileURL {
            NSWorkspace.shared.activateFileViewerSelecting([ziel])
        }
    }
}
