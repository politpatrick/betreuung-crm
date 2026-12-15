/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Reiter über der ganzen Detailseite (beide Spalten): Jeder Reiter zeigt seine Feldbereiche (felder: Namen der
 * Layout-Bereiche, „*“ = alle sonst nicht zugeordneten, true = alle) und seine Panels der Haupt- und Seitenspalte,
 * die übrigen werden ausgeblendet. Zuordnung aus panel-anordnung.reiter()
 * (Standard aus clientDefs.<Entität>.betreuungReiter, je Benutzer in „Panels anordnen“ änderbar). Reiter ohne
 * Inhalt erscheinen nicht; hat ein Reiter keine Panels in der Seitenspalte, nutzt er die volle Breite.
 * Der gewählte Reiter bleibt in der Sitzung erhalten. Beim Bearbeiten bleiben die Reiter nutzbar und schalten die
 * Feldbereiche um (Reiter ohne Felder sind dann gesperrt, Panels ruhen); scheitert das Speichern an einem Feld in einem
 * anderen Reiter, wird dieser rot markiert und geöffnet. Zeichnet EspoCRM eine Spalte neu, gilt der Reiter erneut.
 */
define('betreuung:reiter-leiste', ['betreuung:panel-anordnung'], function (PanelAnordnung) {

    const AUS = 'bt-reiter-aus';
    let stilDa = false;

    const stil = () => {
        if (stilDa) {
            return;
        }

        stilDa = true;
        $('head').append(`<style>
            .${AUS} { display: none !important; }
            .record-grid.bt-ohne-seite { display: block; }
            .record-grid.bt-ohne-seite > .side { display: none; }
            .record-grid.bt-bearbeiten { display: grid; }
            .record-grid.bt-bearbeiten > .side { display: block; }
            .record-grid.bt-bearbeiten > .side .panel[data-name="default"].${AUS} { display: block !important; }
            .record-grid.bt-bearbeiten > .side .panel:not([data-name="default"]) { display: none; }
            .bt-reiter-leiste > .btn.bt-ungueltig { color: var(--state-danger-text); }
            .tabs.bt-reiter-leiste > .btn.btn-text { padding-left: 12px; padding-right: 12px; }
            .record-grid.bt-bearbeiten > .left > .bottom { display: none; }
            .record-grid.bt-bearbeiten.bt-karten-reiter > .left > .bottom { display: block; }
        </style>`);
    };

    /**
     * Reine Verteilung (testbar): je Reiter seine Feldbereiche und die vorhandenen Panels; Reiter ohne Inhalt entfallen.
     *
     * @param {{reiter: Array, von: function(string): string}} z
     * @param {string[]} haupt Panels der Hauptspalte
     * @param {string[]} seite Panels der Seitenspalte
     * @param {string[]} mitte Feldbereiche (Layout)
     */
    const verteilung = (z, haupt, seite, mitte = []) => {
        const benannt = z.reiter.flatMap(r => Array.isArray(r.felder) ? r.felder : []);
        const bereiche = r => r.felder === true ? mitte : !Array.isArray(r.felder) ? []
            : mitte.filter(n => r.felder.includes(n) || (r.felder.includes('*') && !benannt.includes(n)));

        return z.reiter
            .map(r => ({
                name: r.name,
                label: r.label,
                mitte: bereiche(r),
                haupt: haupt.filter(n => z.von(n) === r.name),
                seite: seite.filter(n => z.von(n) === r.name),
                // Reiter mit Themenkarten: im Bearbeiten anklickbar, seine Panels bleiben sichtbar
                imBearbeiten: !!r.imBearbeiten,
            }))
            .filter(r => r.mitte.length || r.haupt.length || r.seite.length);
    };

    /** Äußere Panels eines Bereichs (keine Panels innerhalb von Panels), auch gerade ausgeblendete. */
    const aeussere = $bereich => $bereich.find('.panel[data-name]')
        .filter((_, el) => !el.parentElement.closest('.panel'));

    const panelNamen = $bereich => aeussere($bereich).map((_, el) => el.dataset.name).get()
        .filter((n, i, a) => a.indexOf(n) === i);

    return {
        verteilung: verteilung,

        /** In afterRender() der Datensatz-Ansicht aufrufen. */
        einrichten(view) {
            const z = PanelAnordnung.reiter(view);
            const $grid = view.$el.find('.record-grid').first();

            if (!z || !$grid.length) {
                return;
            }

            stil();

            const $mitte = $grid.find('> .left > .middle');
            const $haupt = $grid.find('> .left > .bottom');
            const $seite = $grid.find('> .side');
            const reiter = verteilung(z, panelNamen($haupt), panelNamen($seite), panelNamen($mitte));

            if (reiter.length < 2) {
                return;
            }

            const schluessel = 'betreuungReiter.' + view.scope;
            let aktiv = 0;

            try {
                aktiv = Math.max(0, reiter.findIndex(r => r.name === sessionStorage.getItem(schluessel)));
            } catch (e) {}

            $grid.prev('.bt-reiter-leiste').remove();

            const $leiste = $(`<div class="tabs btn-group bt-reiter-leiste">${reiter.map((r, i) =>
                `<button type="button" class="btn btn-text" data-reiter="${i}"></button>`).join('')}</div>`);

            $leiste.find('button').each((i, el) => {
                $(el).text(reiter[i].label);
            });
            $grid.before($leiste);

            const zeigen = i => {
                const r = reiter[i];

                aktuell = i;
                $leiste.find('button').removeClass('active').eq(i).addClass('active');
                // Auf dem Handy ist die Leiste einzeilig zum Wischen: gewählten Reiter in den sichtbaren Bereich holen
                if ($leiste[0].scrollWidth > $leiste[0].clientWidth) {
                    const b = $leiste.find('button').get(i);

                    $leiste[0].scrollLeft = Math.max(0, b.offsetLeft - ($leiste[0].clientWidth - b.offsetWidth) / 2);
                }
                aeussere($mitte).get().forEach(el => el.classList.toggle(AUS, !r.mitte.includes(el.dataset.name)));
                $grid.find('> .left > .extra').toggleClass(AUS, !r.mitte.length);
                aeussere($haupt).get().forEach(el => el.classList.toggle(AUS, !r.haupt.includes(el.dataset.name)));
                aeussere($seite).get().forEach(el => el.classList.toggle(AUS, !r.seite.includes(el.dataset.name)));
                $grid.toggleClass('bt-ohne-seite', !r.seite.length);
                $grid.toggleClass('bt-karten-reiter', r.imBearbeiten);

                try {
                    sessionStorage.setItem(schluessel, r.name);
                } catch (e) {}

                // Panels, die erst sichtbar werden, laden/zeichnen lassen (z. B. Listen mit Breitenberechnung)
                view.trigger('bt-reiter', r.name);
                $(window).trigger('resize');
            };

            let aktuell = aktiv;

            // aktuellen Reiter erneut anwenden (nach Neuzeichnen einer Spalte)
            view.btReiterZeigen = () => zeigen(aktuell);
            // Bearbeiten: Reiter schalten nur Feldbereiche um, Reiter ohne Felder sind gesperrt, Panels ruhen – außer bei
            // Reitern mit Themenkarten (imBearbeiten): die bleiben anklickbar und zeigen ihre Karten
            view.btReiterBearbeiten = an => {
                $grid.toggleClass('bt-bearbeiten', an);
                $leiste.find('button').each((i, el) => {
                    el.disabled = an && !reiter[i].mitte.length && !reiter[i].imBearbeiten;
                    an || el.classList.remove('bt-ungueltig');
                });

                if (an && !reiter[aktuell].mitte.length && !reiter[aktuell].imBearbeiten) {
                    zeigen(Math.max(0, reiter.findIndex(r => r.mitte.length)));
                }
            };
            // Speichern gescheitert: Reiter mit ungültigen Feldern markieren und den ersten öffnen
            view.btReiterUngueltig = felder => {
                const nummern = felder.map(f => {
                    const el = $mitte.find(`.cell[data-name="${f}"]`).get(0);
                    const bereich = el && aeussere($mitte).get().find(p => p.contains(el));

                    return bereich ? reiter.findIndex(r => r.mitte.includes(bereich.dataset.name)) : -1;
                }).filter(i => i >= 0);

                nummern.forEach(i => $leiste.find('button').eq(i).addClass('bt-ungueltig'));
                nummern.length && !nummern.includes(aktuell) && zeigen(nummern[0]);
            };

            $leiste.on('click', 'button', e => zeigen(parseInt(e.currentTarget.dataset.reiter, 10)));
            zeigen(aktiv);

            if (view.btReiterVerbunden) {
                return;
            }

            // nur einmal je Ansicht verbinden; view.btReiterZeigen zeigt immer auf die aktuelle Leiste
            view.btReiterVerbunden = true;
            view.listenTo(view, 'after:set-edit-mode', () => view.btReiterBearbeiten && view.btReiterBearbeiten(true));
            view.listenTo(view, 'after:set-detail-mode', () => view.btReiterBearbeiten && view.btReiterBearbeiten(false));
            ['middle', 'bottom', 'side'].forEach(name => {
                const teil = view.getView(name);

                teil && view.listenTo(teil, 'after:render', () => view.btReiterZeigen && view.btReiterZeigen());
            });
        },
    };
});
