// Einstellungen (⌘,): Serveradressen. Derselbe Bau arbeitet mit dem eigenen Mac (localhost), einem Rechner im Büro
// oder einem Server – nur die Adressen ändern sich.
// SPDX-License-Identifier: AGPL-3.0-or-later
import SwiftUI

struct Einstellungen: View {
    let arbeitsplatz: Arbeitsplatz
    @StateObject private var formular = Formular()

    /// Eingaben, solange sie noch nicht übernommen sind (ohne @State, siehe BetreuungApp)
    final class Formular: ObservableObject {
        @Published var eingaben: [Dienst: String] = [:]
        @Published var fehler: Dienst?
    }

    var body: some View {
        Form {
            ForEach(Dienst.allCases) { dienst in
                TextField(dienst.titel, text: Binding(
                    get: { formular.eingaben[dienst] ?? arbeitsplatz.adresse(dienst).absoluteString },
                    set: { formular.eingaben[dienst] = $0 }
                ))
                .onSubmit { uebernehmen(dienst) }
                if formular.fehler == dienst {
                    Text("Bitte eine vollständige Adresse mit http:// oder https:// eingeben.")
                        .font(.callout).foregroundStyle(.red)
                }
            }
            HStack {
                Spacer()
                Button("Übernehmen") { Dienst.allCases.forEach(uebernehmen) }
                    .keyboardShortcut(.defaultAction)
            }
        }
        .padding(20)
        .frame(width: 460)
    }

    private func uebernehmen(_ dienst: Dienst) {
        guard let text = formular.eingaben[dienst] else { return }
        if arbeitsplatz.adresseSetzen(text, fuer: dienst) {
            formular.eingaben[dienst] = nil
            if formular.fehler == dienst { formular.fehler = nil }
        } else {
            formular.fehler = dienst
        }
    }
}
