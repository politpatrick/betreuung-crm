// Hauptfenster: oben die festen Tabs (Büro … Archiv), darunter die Webansicht; Personen, Editor und Links öffnen sich als
// Fenstertab daneben (Akte). Alle
// Ansichten bleiben geladen; sichtbar ist nur die gewählte, damit eine offene Akte oder ein Brief im Editor beim
// Wechseln nicht verloren geht.
// SPDX-License-Identifier: AGPL-3.0-or-later
import SwiftUI
import WebKit

struct Hauptfenster: View {
    @ObservedObject var arbeitsplatz: Arbeitsplatz

    var body: some View {
        ZStack {
            ForEach(arbeitsplatz.reiter) { r in
                WebAnsicht(webView: r.browser.webView)
                    .opacity(r.id == arbeitsplatz.auswahl ? 1 : 0)
                    .allowsHitTesting(r.id == arbeitsplatz.auswahl)
            }
        }
        // Fensterbreite für die Tableiste: die Toolbar gibt einem Element nur so viel Platz, wie es vorschlägt
        .background(GeometryReader { g in
            Color.clear
                .onAppear {
                    arbeitsplatz.fensterbreite = g.size.width
                    // erst jetzt hängt die Ansicht im Fenster
                    DispatchQueue.main.async { arbeitsplatz.hauptfensterEinrichten() }
                }
                .onChange(of: g.size.width) { _, neu in arbeitsplatz.fensterbreite = neu }
        })
        // Tabs in der Fenster-Toolbar (Titel ausgeblendet, BetreuungApp): eine Leiste statt Titel- und Tableiste, mit
        // dem Material des Systems (Apple-Review 15.12.2026). Der Titel bleibt für Fenstermenü und Mission Control.
        .toolbar {
            ToolbarItem(placement: .principal) {
                // mittig: links die Ampelknöpfe, rechts gleich viel Rand
                Reiterleiste(arbeitsplatz: arbeitsplatz)
                    .frame(width: max(360, arbeitsplatz.fensterbreite - 200))
            }
        }
        .navigationTitle(arbeitsplatz.fenstertitel)
    }
}

/// Feste Tabs mit Symbol und Namen – wird es eng, nur mit Symbol (Name im Tooltip und für VoiceOver). Ohne eigenen
/// Hintergrund – das Material der Toolbar trägt sie. In den Aktenfenstern ist keiner markiert (markieren false); ein
/// Klick holt dort das Hauptfenster nach vorn.
struct Reiterleiste: View {
    @ObservedObject var arbeitsplatz: Arbeitsplatz
    var markieren = true

    var body: some View {
        ViewThatFits(in: .horizontal) {
            leiste(mitNamen: true)
            leiste(mitNamen: false)
        }
    }

    private func leiste(mitNamen: Bool) -> some View {
        HStack(spacing: 2) {
            ForEach(arbeitsplatz.reiter) { r in
                ReiterKnopf(titel: r.bereich.titel, symbol: r.bereich.symbol, mitNamen: mitNamen,
                            gewaehlt: markieren && r.id == arbeitsplatz.auswahl, waehlen: { arbeitsplatz.waehlen(r.bereich) })
            }
        }
    }
}

/// Ein fester Tab: Knopf zum Wählen (mit Tastatur und VoiceOver bedienbar).
/// Gewählt: Fläche mit Haarlinie, nicht nur Farbe; Text immer in voller Stärke (Kontrast, Apple-Review 15.12.2026).
struct ReiterKnopf: View {
    let titel: String
    let symbol: String?
    var mitNamen = true
    let gewaehlt: Bool
    let waehlen: () -> Void

    var body: some View {
        Button(action: waehlen) {
            HStack(spacing: 6) {
                if let symbol {
                    Image(systemName: symbol).imageScale(.small)
                }
                if mitNamen || symbol == nil {
                    Text(titel).lineLimit(1)
                }
            }
            .padding(.horizontal, mitNamen ? 10 : 8)
            .frame(minHeight: 28)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .font(.callout)
        .foregroundStyle(.primary)
        .background {
            RoundedRectangle(cornerRadius: 6)
                .fill(gewaehlt ? Color(nsColor: .controlBackgroundColor) : .clear)
                .overlay(RoundedRectangle(cornerRadius: 6).strokeBorder(gewaehlt ? Color(nsColor: .separatorColor) : .clear,
                                                                        lineWidth: 0.5))
        }
        .help(titel)
        .accessibilityLabel(titel)
        .accessibilityAddTraits(gewaehlt ? .isSelected : [])
    }
}

struct WebAnsicht: NSViewRepresentable {
    let webView: WKWebView

    func makeNSView(context: Context) -> WKWebView { webView }
    func updateNSView(_ nsView: WKWebView, context: Context) {}
}
