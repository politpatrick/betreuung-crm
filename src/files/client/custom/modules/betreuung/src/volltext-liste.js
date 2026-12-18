/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Volltext an der Suche der Listen im Verzeichnis (Wunsch des Nutzers, 15.12.2026): Umschalter „Spalten | Volltext“
 * neben dem Suchfeld. „Spalten“ ist die Suche von EspoCRM über die Spalten der Liste; „Volltext“ sucht in allen Texten
 * und im Verlauf, bei Dokumenten im Inhalt aus paperless (Betreuung/verzeichnis/volltext). Ergebnis ist dieselbe Liste,
 * eingegrenzt auf die Treffer – mit allen übrigen Filtern –, unter jedem Treffer eine Zeile mit der Fundstelle.
 * Die Wahl gilt für alle Reiter und bleibt in der Sitzung.
 */
define('betreuung:volltext-liste', [], function () {

    const SCHLUESSEL = 'betreuungVolltextModus';

    const lesen = () => {
        try {
            return sessionStorage.getItem(SCHLUESSEL) === 'volltext';
        } catch (e) {
            return false;
        }
    };

    const merken = aktiv => {
        try {
            sessionStorage.setItem(SCHLUESSEL, aktiv ? 'volltext' : 'spalten');
        } catch (e) {}
    };

    return {
        /**
         * @param {import('views/list').default} liste Listenansicht mit Suche (views/list)
         */
        einrichten(liste) {
            const suche = liste.getView('search');
            const collection = liste.collection;
            // EspoCRM zeichnet die Suchzeile neu (z. B. beim Wechsel des Filters „Alle ▾“) – Feld daher immer neu suchen
            const feld = () => suche.$el.find('input[data-name="textFilter"]');

            if (!suche || !feld().length || suche.btVolltext) {
                return;
            }

            suche.btVolltext = true;

            let aktiv = lesen();
            let stellen = {};
            const $schalter = $(`<div class="btn-group bt-segment bt-vt-modus" role="group" aria-label="Suchart">
                <button type="button" class="btn btn-text" data-modus="spalten" title="In den Spalten der Liste suchen">Spalten</button>
                <button type="button" class="btn btn-text" data-modus="volltext"
                    title="In allen Texten und im Verlauf suchen, bei Dokumenten im Inhalt">Volltext</button></div>`);

            const anzeigen = () => {
                $schalter.find('button').each((i, el) => {
                    const an = (el.dataset.modus === 'volltext') === aktiv;

                    el.classList.toggle('active', an);
                    el.setAttribute('aria-pressed', an ? 'true' : 'false');
                });
                feld().attr('placeholder', aktiv ? 'In allen Texten und im Verlauf suchen …' : liste.translate('Search'));
            };

            const aufheben = () => {
                collection.whereAdditional = null;
                stellen = {};
            };

            // Die Suche von EspoCRM bleibt zuständig (Filter, Sortierung, Seiten); im Volltext läuft sie ohne eigenen
            // Suchtext, eingegrenzt auf die Treffer
            const bisher = suche.search.bind(suche);

            suche.search = async () => {
                const $feld = feld();
                const q = $feld.val().trim();

                if (!aktiv || q.length < 2) {
                    aufheben();

                    return bisher();
                }

                let r;

                try {
                    r = await Espo.Ajax.getRequest('Betreuung/verzeichnis/volltext', {scope: liste.scope, q});
                } catch (e) {
                    return;
                }

                if (!r.enabled) {
                    Espo.Ui.warning('Der Volltext in Dokumenten braucht die Verbindung zu paperless (Administration → Integrationen).');
                }

                if (r.mehr) {
                    Espo.Ui.warning('Mehr als 500 Treffer – gezeigt werden die ersten 500. Bitte genauer suchen.');
                }

                stellen = r.stellen || {};
                // „in“ mit leerer Liste kennt EspoCRM nicht – ohne Treffer eine Id, die es nicht gibt
                collection.whereAdditional = [{type: 'in', attribute: 'id', value: r.ids.length ? r.ids : ['-']}];
                $feld.val('');

                try {
                    bisher();
                } finally {
                    $feld.val(q);
                }
            };

            liste.listenTo(suche, 'reset', aufheben);

            $schalter.on('click', 'button', e => {
                const neu = e.currentTarget.dataset.modus === 'volltext';

                if (neu === aktiv) {
                    return;
                }

                aktiv = neu;
                merken(aktiv);
                anzeigen();

                if (feld().val().trim() || collection.whereAdditional) {
                    suche.search();
                }
            });

            // Umschalter neben das Suchfeld – nach jedem Neuzeichnen der Suchzeile wieder (Fehler 18.12.2026: nach Wechsel
            // des Filters war er verschwunden); detach behält die Klick-Ereignisse
            const anbringen = () => {
                const $gruppe = feld().closest('.input-group');

                $gruppe.length && !$gruppe.next().is($schalter) && $gruppe.after($schalter.detach());
                anzeigen();
            };

            anbringen();
            liste.listenTo(suche, 'after:render', anbringen);

            // Fundstelle als eigene Zeile unter dem Treffer – auch nach Blättern, Sortieren und neuem Zeichnen der Liste
            const behaelter = liste.$el.find('.list-container').get(0);
            const zeilen = () => {
                behaelter.querySelectorAll('tr.bt-vt-stelle').forEach(tr => {
                    const vor = tr.previousElementSibling;

                    if (!vor || !stellen[vor.dataset.id]) {
                        tr.remove();
                    }
                });
                behaelter.querySelectorAll('tr[data-id]').forEach(tr => {
                    const html = stellen[tr.dataset.id];
                    const naechste = tr.nextElementSibling;

                    if (!html || (naechste && naechste.classList.contains('bt-vt-stelle'))) {
                        return;
                    }

                    const stelle = document.createElement('tr');

                    stelle.className = 'bt-vt-stelle';
                    // vom Server: Text maskiert, nur <mark> um das Suchwort
                    stelle.innerHTML = `<td colspan="${tr.children.length}"><div class="bt-vt-auszug small">${html}</div></td>`;
                    tr.after(stelle);
                });
            };

            if (behaelter) {
                const beobachter = new MutationObserver(zeilen);

                beobachter.observe(behaelter, {childList: true, subtree: true});
                liste.once('remove', () => beobachter.disconnect());
            }

            // Volltext aus der Sitzung mit Text im Feld: gleich wieder anwenden
            aktiv && feld().val().trim() && suche.search();
        },
    };
});
