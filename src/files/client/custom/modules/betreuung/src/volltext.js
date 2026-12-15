/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Volltextsuche im Inhalt der Dokumente (Text aus paperless) am Reiter „Dokumente“ von Person bzw. Vorgang (betreuterId,
 * vorgangId) als Suchzeile in der Form der Listensuche von EspoCRM (Lupe, „×“ zum Leeren). Die Treffer grenzen die Liste
 * darunter ein (optionen.filtern, Wunsch 15.12.2026); was nur in paperless liegt, steht darüber. Im Verzeichnis sucht
 * stattdessen der Umschalter „Volltext“ an der Listensuche (betreuung:volltext-liste).
 */
define('betreuung:volltext', [], function () {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const datum = d => d ? d.split('-').reverse().join('.') : '';

    const ohnePaperless = '<span class="text-muted">Volltextsuche braucht die Verbindung zu paperless (Administration → Integrationen).</span>';

    const eingrenzen = (q, $e, optionen) => {
        if (q.length < 2) {
            $e.empty();
            optionen.filtern(null);

            return;
        }

        $e.html('<span class="text-muted">Suche …</span>');
        const bezug = Object.fromEntries(['betreuterId', 'vorgangId'].filter(k => optionen[k]).map(k => [k, optionen[k]]));

        Espo.Ajax.getRequest('Betreuung/dokumente/volltext', {art: 'treffer', q, ...bezug}).then(r => {
            if (!r.enabled) {
                $e.html(ohnePaperless);

                return;
            }

            optionen.filtern(r.ids);
            const n = r.ids.length;
            const nurPaperless = r.nurPaperless.map(d => `<li><a href="?entryPoint=betreuungPaperlessVorschau&id=${d.id}"
                target="_blank" rel="noopener">${esc(d.titel || 'ohne Titel')}</a> <span class="text-muted">${datum(d.datum)}</span></li>`).join('');

            $e.html(`<div class="small text-muted">${n ? `${n === 1 ? 'Ein Dokument enthält' : `${n} Dokumente enthalten`} „${esc(q)}“`
                : `Kein Dokument hier enthält „${esc(q)}“`}.</div>${nurPaperless ? `<div class="small">Nur in paperless, noch ohne
                Eintrag hier:<ul>${nurPaperless}</ul></div>` : ''}`);
        }).catch(() => $e.empty());
    };

    return {
        /**
         * Suchzeile vor $vor einfügen (einmal je Ansicht).
         * @param {JQuery} $vor
         * @param {{betreuterId?: string, vorgangId?: string, platzhalter?: string, filtern: function(?string[])}} optionen
         *     filtern: Ids der passenden Dokumente (null: Suche geleert)
         * @return {JQuery} die Suchzeile
         */
        einbauen($vor, optionen = {}) {
            const platzhalter = optionen.platzhalter || 'Im Inhalt aller Dokumente suchen (Text aus paperless) …';
            const $box = $(`<div class="bt-vt">
                <div class="row search-row">
                    <div class="form-group col-lg-7 col-md-10 col-sm-10">
                        <div class="input-group">
                            <input type="search" class="form-control" name="volltext" placeholder="${esc(platzhalter)}"
                                autocomplete="off" spellcheck="false" aria-label="Volltextsuche im Inhalt">
                            <div class="input-group-btn">
                                <button type="button" class="btn btn-default btn-icon btn-icon-x-wide" data-name="volltextSuchen"
                                    title="Im Inhalt suchen"><span class="fas fa-magnifying-glass"></span></button>
                            </div>
                            <div class="input-group-btn">
                                <button type="button" class="btn btn-text btn-icon btn-icon-wide" data-name="volltextLeeren"
                                    title="Zurücksetzen" style="visibility: hidden"><span class="fas fa-times"></span></button>
                                <span class="btn btn-text btn-icon btn-icon-wide" aria-hidden="true" style="visibility: hidden"></span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="bt-vt-ergebnis"></div>
            </div>`);

            $vor.before($box);

            let warte;
            const $e = $box.find('.bt-vt-ergebnis');
            const $feld = $box.find('[name="volltext"]');
            const $leeren = $box.find('[data-name="volltextLeeren"]');
            // Platz wie die Suchzeile der Liste: dort stehen hinter der Lupe „⋮“ und „Zurücksetzen“
            const leerenZeigen = () => $leeren.css('visibility', $feld.val() ? 'visible' : 'hidden');
            const jetzt = () => {
                clearTimeout(warte);
                eingrenzen($feld.val().trim(), $e, optionen);
            };

            $feld.on('input', () => {
                leerenZeigen();
                clearTimeout(warte);
                warte = setTimeout(jetzt, 500);
            });
            // Kein Rückgabewert: false hieße für jQuery „Taste verwerfen“ (Fehler 15.12.2026: Feld nahm nichts an)
            $feld.on('keydown', e => {
                if (e.key === 'Enter') {
                    jetzt();
                }
            });
            $box.find('[data-name="volltextSuchen"]').on('click', jetzt);
            $leeren.on('click', () => {
                $feld.val('').trigger('focus');
                leerenZeigen();
                jetzt();
            });

            return $box;
        },
    };
});
