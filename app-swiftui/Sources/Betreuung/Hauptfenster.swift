// Hauptfenster: oben die Tabs (Büro … Archiv fest, dahinter Personen, Editor und Links), darunter die Webansicht. Alle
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
                .onAppear { arbeitsplatz.fensterbreite = g.size.width }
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

/// Tableiste wie in Safari: feste Tabs mit Symbol und Namen – wird es eng (schmales Fenster, viele Personen offen), nur
/// mit Symbol (Name im Tooltip und für VoiceOver); dahinter die übrigen Tabs, seitlich verschiebbar, der gewählte bleibt
/// sichtbar, am Ende „Alle Tabs“ als Menü. Ohne eigenen Hintergrund – das Material der Toolbar trägt sie.
struct Reiterleiste: View {
    @ObservedObject var arbeitsplatz: Arbeitsplatz

    var body: some View {
        ViewThatFits(in: .horizontal) {
            leiste(mitNamen: true)
            leiste(mitNamen: false)
        }
    }

    private func leiste(mitNamen: Bool) -> some View {
        HStack(spacing: 2) {
            ForEach(arbeitsplatz.reiter.filter { $0.bereich != nil }) { r in
                knopf(r, mitNamen: mitNamen)
            }
            let weitere = arbeitsplatz.reiter.filter { $0.bereich == nil }
            if !weitere.isEmpty {
                Divider().frame(height: 16).padding(.horizontal, 4)
                ScrollViewReader { leiste in
                    ScrollView(.horizontal, showsIndicators: false) {
                        HStack(spacing: 2) {
                            ForEach(weitere) { r in knopf(r, mitNamen: true).id(r.id) }
                        }
                    }
                    .onChange(of: arbeitsplatz.auswahl) { _, neu in
                        let ruhig = NSWorkspace.shared.accessibilityDisplayShouldReduceMotion
                        withAnimation(ruhig ? nil : .easeOut(duration: 0.15)) { leiste.scrollTo(neu) }
                    }
                }
                alleTabs(weitere)
            }
        }
    }

    /// Alle Tabs hinter den festen als Menü (wie in Safari): auch die, die aus der Leiste gerollt sind (Apple-Review 15.12.2026)
    private func alleTabs(_ weitere: [Reiter]) -> some View {
        Menu {
            ForEach(weitere) { r in
                Button { arbeitsplatz.auswahl = r.id } label: {
                    if r.id == arbeitsplatz.auswahl {
                        Label(arbeitsplatz.titel(r), systemImage: "checkmark")
                    } else {
                        Text(arbeitsplatz.titel(r))
                    }
                }
            }
        } label: {
            Image(systemName: "chevron.down").imageScale(.small)
                .frame(width: 24, height: 28)
        }
        .menuStyle(.borderlessButton)
        .menuIndicator(.hidden)
        .fixedSize()
        .help("Alle Tabs")
        .accessibilityLabel("Alle offenen Tabs (\(weitere.count))")
    }

    private func knopf(_ r: Reiter, mitNamen: Bool) -> some View {
        ReiterKnopf(titel: arbeitsplatz.titel(r), symbol: r.bereich?.symbol, mitNamen: mitNamen,
                    gewaehlt: r.id == arbeitsplatz.auswahl, waehlen: { arbeitsplatz.auswahl = r.id },
                    schliessen: r.bereich == nil ? { arbeitsplatz.schliessen(r.id) } : nil)
    }
}

/// Ein Tab: Knopf zum Wählen (mit Tastatur und VoiceOver bedienbar), bei Tabs hinter den festen daneben „Schließen“.
/// Gewählt: Fläche mit Haarlinie, nicht nur Farbe; Text immer in voller Stärke (Kontrast, Apple-Review 15.12.2026).
struct ReiterKnopf: View {
    let titel: String
    let symbol: String?
    var mitNamen = true
    let gewaehlt: Bool
    let waehlen: () -> Void
    let schliessen: (() -> Void)?

    var body: some View {
        HStack(spacing: 0) {
            Button(action: waehlen) {
                HStack(spacing: 6) {
                    if let symbol {
                        Image(systemName: symbol).imageScale(.small)
                    }
                    if mitNamen || symbol == nil {
                        Text(titel).lineLimit(1).truncationMode(.tail)
                    }
                }
                .padding(.leading, mitNamen ? 10 : 8)
                .padding(.trailing, schliessen == nil ? (mitNamen ? 10 : 8) : 2)
                .frame(maxWidth: schliessen == nil ? nil : .infinity, minHeight: 28, alignment: .leading)
                .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .help(titel)
            .accessibilityLabel(titel)
            .accessibilityAddTraits(gewaehlt ? .isSelected : [])

            if let schliessen {
                Button(action: schliessen) {
                    Image(systemName: "xmark").font(.caption2.weight(.semibold))
                        .frame(width: 24, height: 24)
                        .contentShape(Rectangle())
                }
                .buttonStyle(.borderless)
                .padding(.trailing, 2)
                .help("Tab schließen")
                .accessibilityLabel("Tab „\(titel)“ schließen")
            }
        }
        .font(.callout)
        .foregroundStyle(.primary)
        .frame(minWidth: schliessen == nil ? nil : 80, maxWidth: schliessen == nil ? nil : 220)
        .background {
            RoundedRectangle(cornerRadius: 6)
                .fill(gewaehlt ? Color(nsColor: .controlBackgroundColor) : .clear)
                .overlay(RoundedRectangle(cornerRadius: 6).strokeBorder(gewaehlt ? Color(nsColor: .separatorColor) : .clear,
                                                                        lineWidth: 0.5))
        }
    }
}

struct WebAnsicht: NSViewRepresentable {
    let webView: WKWebView

    func makeNSView(context: Context) -> WKWebView { webView }
    func updateNSView(_ nsView: WKWebView, context: Context) {}
}
