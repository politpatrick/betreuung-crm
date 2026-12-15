// Hauptfenster: Seitenleiste mit den Bereichen, rechts die Webansicht. Alle Ansichten bleiben geladen; sichtbar ist
// nur die gewählte, damit eine offene Akte oder ein Brief im Editor beim Wechseln nicht verloren geht.
// SPDX-License-Identifier: AGPL-3.0-or-later
import SwiftUI
import WebKit

struct Hauptfenster: View {
    @ObservedObject var arbeitsplatz: Arbeitsplatz

    var body: some View {
        NavigationSplitView {
            List(Bereich.allCases, selection: $arbeitsplatz.auswahl) { bereich in
                Label(bereich.titel, systemImage: bereich.symbol).tag(bereich)
            }
            .navigationSplitViewColumnWidth(min: 160, ideal: 180)
        } detail: {
            ZStack {
                ForEach(Bereich.allCases) { bereich in
                    WebAnsicht(webView: arbeitsplatz.ansichten[bereich]!.webView)
                        .opacity(bereich == arbeitsplatz.auswahl ? 1 : 0)
                        .allowsHitTesting(bereich == arbeitsplatz.auswahl)
                }
            }
            .ignoresSafeArea()
        }
        .navigationTitle(arbeitsplatz.auswahl.titel)
    }
}

struct WebAnsicht: NSViewRepresentable {
    let webView: WKWebView

    func makeNSView(context: Context) -> WKWebView { webView }
    func updateNSView(_ nsView: WKWebView, context: Context) {}
}
