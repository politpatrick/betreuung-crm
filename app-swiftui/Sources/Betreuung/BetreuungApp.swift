// Einstieg der Mac-App: ein Hauptfenster mit Seitenleiste, Einstellungen (⌘,) für die Serveradressen.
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
        .commands {
            CommandGroup(after: .toolbar) {
                Button("Neu laden") { arbeitsplatz.aktuell.webView.reload() }
                    .keyboardShortcut("r")
                Button("Zurück") { arbeitsplatz.aktuell.webView.goBack() }
                    .keyboardShortcut("[")
                Button("Vor") { arbeitsplatz.aktuell.webView.goForward() }
                    .keyboardShortcut("]")
            }
        }

        Settings {
            Einstellungen(arbeitsplatz: arbeitsplatz)
        }
    }
}
