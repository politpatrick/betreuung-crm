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
                .frame(minWidth: 640, minHeight: 500)
        }
        .windowToolbarStyle(.unified(showsTitle: false))
        .commands {
            // „Schließen“ (⌘W) schließt den Fenstertab einer Akte; das Hauptfenster mit den festen Tabs bleibt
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
                // ⌃⇥ und ⌃⇧⇥ wechseln die Fenstertabs (Personen, Editor), wie überall in macOS
                // eine Akte neben dem Hauptfenster, je halber Bildschirm – z. B. Dokument lesen, Akte ausfüllen
                Button("Nebeneinander") { arbeitsplatz.nebeneinander() }
                    .keyboardShortcut("n", modifiers: [.command, .option])
                    .disabled(arbeitsplatz.akten.isEmpty)
                Divider()
                Button("Nächster Bereich") { arbeitsplatz.blaettern(1) }
                    .keyboardShortcut("]", modifiers: [.command, .shift])
                Button("Voriger Bereich") { arbeitsplatz.blaettern(-1) }
                    .keyboardShortcut("[", modifiers: [.command, .shift])
                Divider()
            }
        }

        Settings {
            Einstellungen(arbeitsplatz: arbeitsplatz)
        }
    }
}
