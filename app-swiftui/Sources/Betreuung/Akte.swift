// Akte: eine betreute Person, ein Dokument im Editor oder ein Link in einem eigenen Fenster, das macOS als Fenstertab
// neben das Hauptfenster stellt (Apple-Review 15.12.2026). So geht, was Tabs am Mac können: in ein eigenes Fenster
// ziehen, „Alle Tabs anzeigen“, „Alle Fenster zusammenführen“, ⌃⇥. Oben stehen dieselben festen Tabs wie im
// Hauptfenster; ein Klick darauf holt das Hauptfenster nach vorn. Der Fenstertitel (= Name des Tabs) ist der Seitentitel.
// SPDX-License-Identifier: AGPL-3.0-or-later
import AppKit
import SwiftUI
import WebKit

@MainActor
final class Akte: NSObject, ObservableObject, NSWindowDelegate {
    let schluessel: String?
    let browser: Browser
    private(set) var fenster: NSWindow!
    /// Breite des Fensters, für die Tableiste in der Toolbar
    @Published var breite: CGFloat = 1200
    private unowned let arbeitsplatz: Arbeitsplatz
    private var beobachtung: NSKeyValueObservation?

    init(arbeitsplatz: Arbeitsplatz, browser: Browser, schluessel: String?, rahmen: NSRect?) {
        self.arbeitsplatz = arbeitsplatz
        self.browser = browser
        self.schluessel = schluessel
        super.init()

        let inhalt = NSHostingController(rootView: AktenAnsicht(akte: self, arbeitsplatz: arbeitsplatz))
        inhalt.sceneBridgingOptions = [.toolbars]
        let fenster = AktenFenster(contentViewController: inhalt)
        fenster.arbeitsplatz = arbeitsplatz
        fenster.styleMask = [.titled, .closable, .miniaturizable, .resizable]
        fenster.toolbarStyle = .unified
        fenster.titleVisibility = .hidden
        fenster.tabbingIdentifier = Arbeitsplatz.tabGruppe
        fenster.tabbingMode = .preferred
        fenster.isReleasedWhenClosed = false
        fenster.delegate = self
        fenster.title = "Neuer Tab"
        if let rahmen { fenster.setFrame(rahmen, display: false) }
        self.fenster = fenster

        // KVO meldet auf dem Hauptthread (WebKit ändert den Titel nur dort)
        beobachtung = browser.webView.observe(\.title, options: [.initial, .new]) { [weak self] webView, _ in
            MainActor.assumeIsolated {
                let titel = webView.title ?? ""
                self?.fenster.title = titel.isEmpty ? (webView.url?.host() ?? "Neuer Tab") : titel
            }
        }
    }

    func windowWillClose(_ notification: Notification) {
        beobachtung = nil
        arbeitsplatz.entfernen(self)
    }
}

/// Fenster einer Akte: „+“ in der Tableiste öffnet einen neuen Tab mit der Startseite
final class AktenFenster: NSWindow {
    weak var arbeitsplatz: Arbeitsplatz?

    override func newWindowForTab(_ sender: Any?) {
        arbeitsplatz?.neuerTab()
    }
}

/// Inhalt eines Aktenfensters: die Webansicht, darüber in der Toolbar die festen Tabs (keiner gewählt)
struct AktenAnsicht: View {
    @ObservedObject var akte: Akte
    @ObservedObject var arbeitsplatz: Arbeitsplatz

    var body: some View {
        WebAnsicht(webView: akte.browser.webView)
            .frame(minWidth: 640, minHeight: 500)
            .background(GeometryReader { g in
                Color.clear
                    .onAppear { akte.breite = g.size.width }
                    .onChange(of: g.size.width) { _, neu in akte.breite = neu }
            })
            .toolbar {
                ToolbarItem(placement: .principal) {
                    Reiterleiste(arbeitsplatz: arbeitsplatz, markieren: false)
                        .frame(width: max(360, akte.breite - 200))
                }
            }
    }
}
