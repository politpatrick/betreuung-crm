// Einstellungen (⌘,): Serveradressen. Derselbe Bau arbeitet mit dem eigenen Mac (localhost), einem Rechner im Büro
// oder einem Server – nur die Adressen ändern sich.
// SPDX-License-Identifier: AGPL-3.0-or-later
import SwiftUI

struct Einstellungen: View {
    let arbeitsplatz: Arbeitsplatz
    @StateObject private var formular = Formular()

    /// Eingaben, solange sie noch nicht übernommen sind (ohne @State, siehe BetreuungApp)
    final class Formular: ObservableObject {
        @Published var eingaben: [Bereich: String] = [:]
        @Published var fehler: Bereich?
    }

    var body: some View {
        Form {
            ForEach(Bereich.allCases) { bereich in
                TextField(bereich.titel, text: Binding(
                    get: { formular.eingaben[bereich] ?? arbeitsplatz.adresse(bereich).absoluteString },
                    set: { formular.eingaben[bereich] = $0 }
                ))
                .onSubmit { uebernehmen(bereich) }
                if formular.fehler == bereich {
                    Text("Bitte eine vollständige Adresse mit http:// oder https:// eingeben.")
                        .font(.callout).foregroundStyle(.red)
                }
            }
            HStack {
                Spacer()
                Button("Übernehmen") { Bereich.allCases.forEach(uebernehmen) }
                    .keyboardShortcut(.defaultAction)
            }
        }
        .padding(20)
        .frame(width: 460)
    }

    private func uebernehmen(_ bereich: Bereich) {
        guard let text = formular.eingaben[bereich] else { return }
        if arbeitsplatz.adresseSetzen(text, fuer: bereich) {
            formular.eingaben[bereich] = nil
            if formular.fehler == bereich { formular.fehler = nil }
        } else {
            formular.fehler = bereich
        }
    }
}
