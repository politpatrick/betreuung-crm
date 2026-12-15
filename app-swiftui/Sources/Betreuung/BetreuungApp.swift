// Einstieg der Mac-App: ein Hauptfenster mit Tabs in der Toolbar, Einstellungen (⌘,) für die Serveradressen.
// SPDX-License-Identifier: AGPL-3.0-or-later
import SwiftUI

@main
struct BetreuungApp: App {
    // @State ist im aktuellen SDK ein Makro, dessen Plugin nur Xcode mitbringt – @StateObject geht auch ohne
    @StateObject private var arbeitsplatz = Arbeitsplatz()

    var body: some Scene {
        Window("Betreuung", id: "haupt") {
            Hauptfenster(arbeitsplatz: arbeitsplatz)
                .frame(minWidth: 900, minHeight: 600)
        }
        .windowToolbarStyle(.unified(showsTitle: false))
        .commands {
            // „Schließen“ (⌘W) schließt im Hauptfenster den Reiter, nicht das Fenster
            CommandGroup(replacing: .saveItem) {
                Button("Tab schließen") { arbeitsplatz.schliessenBefehl() }
                    .keyboardShortcut("w")
            }
            CommandGroup(after: .toolbar) {
                Button("Neu laden") { arbeitsplatz.aktuell.webView.reload() }
                    .keyboardShortcut("r")
                Button("Zurück") { arbeitsplatz.aktuell.webView.goBack() }
                    .keyboardShortcut("[")
                Button("Vor") { arbeitsplatz.aktuell.webView.goForward() }
                    .keyboardShortcut("]")
            }
            CommandGroup(before: .windowList) {
                ForEach(Array(Bereich.allCases.enumerated()), id: \.element) { nummer, bereich in
                    Button(bereich.titel) { arbeitsplatz.waehlen(bereich) }
                        .keyboardShortcut(KeyEquivalent(Character(String(bereich == .archiv ? 0 : min(nummer + 1, 9)))))
                }
                // ⌃⇥ wie in Safari und Finder; ⌘⇧] und ⌘⇧[ gehen zusätzlich (Arbeitsplatz.tastenEinrichten)
                Button("Nächster Tab") { arbeitsplatz.blaettern(1) }
                    .keyboardShortcut(.tab, modifiers: .control)
                Button("Voriger Tab") { arbeitsplatz.blaettern(-1) }
                    .keyboardShortcut(.tab, modifiers: [.control, .shift])
                Divider()
            }
        }

        Settings {
            Einstellungen(arbeitsplatz: arbeitsplatz)
        }
    }
}
