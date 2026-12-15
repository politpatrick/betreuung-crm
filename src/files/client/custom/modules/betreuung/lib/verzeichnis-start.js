/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Die Listen von Vorgängen, Aufgaben, Kontaktnachweisen, Dokumenten, Institutionen und Kontakten stehen im „Verzeichnis“
 * (Wunsch des Nutzers, 14.12.2026): Wer eine dieser Listen aufruft (Brotkrumen, Links der Startseite, nach dem Löschen),
 * landet auf deren Reiter dort. Das Verzeichnis selbst zeigt die Listen ohne Controller, darum keine Schleife.
 * Beim Start geladen (metadata app/client).
 */
(function () {
    Espo.loader.require(['controllers/record'], Record => {
        const Klasse = Record.default || Record;
        const bisher = Klasse.prototype.actionList;

        Klasse.prototype.actionList = function (params) {
            const reiter = (this.getMetadata().get(['clientDefs', 'BetreuungVerzeichnis', 'reiter']) || [])
                .find(r => r.scope === this.name);

            if (reiter) {
                this.getRouter().navigate(`#BetreuungVerzeichnis/index/reiter=${reiter.name}`, {trigger: true, replace: true});

                return;
            }

            return bisher.apply(this, arguments);
        };
    });
})();
