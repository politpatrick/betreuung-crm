/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Volltextsuche im Inhalt der Dokumente (Text aus paperless) als Suchzeile in der Form der Listensuche von EspoCRM
 * (Klassen der Suchzeile: Breite, Höhe, Kapselform aus dem Thema; Lupe, „×“ zum Leeren). Auf der Seite Dokumente über
 * alle Dokumente, in der Liste „Dokumente“ an Person bzw. Vorgang nur über deren (betreuterId, vorgangId). Treffer mit
 * Datum, Absender, Typ,
 * Person und Textausschnitt; Klick öffnet das Dokument im CRM bzw. die Vorschau.
 */
define('betreuung:volltext', [], function () {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const datum = d => d ? d.split('-').reverse().join('.') : '';

    const suche = (q, seite, $e, optionen) => {
        if (q.length < 2) {
            $e.empty();

            return;
        }

        $e.html('<span class="text-muted">Suche …</span>');
        const bezug = Object.fromEntries(['betreuterId', 'vorgangId'].filter(k => optionen[k]).map(k => [k, optionen[k]]));

        Espo.Ajax.getRequest('Betreuung/dokumente/volltext', {q, seite, ...bezug}).then(r => {
            if (!r.enabled) {
                $e.html('<span class="text-muted">Volltextsuche braucht die Verbindung zu paperless (Administration → Integrationen).</span>');

                return;
            }

            const liste = r.liste.map(t => `<div class="bt-vt-treffer">
                <a href="${t.dokumentId ? `#Document/view/${esc(t.dokumentId)}` : `?entryPoint=betreuungPaperlessVorschau&id=${t.id}`}"
                    ${t.dokumentId ? '' : 'target="_blank"'}><strong>${esc(t.titel)}</strong></a>
                <span class="text-muted small">${[datum(t.datum), t.absender, t.typ].filter(Boolean).map(esc).join(' · ')}</span>
                ${t.personId && !optionen.betreuterId && !optionen.vorgangId ? ` · <a href="#Betreuter/view/${esc(t.personId)}">${esc(t.person)}</a>` : ''}
                <a class="small bt-vt-vorschau" href="?entryPoint=betreuungPaperlessVorschau&id=${t.id}" target="_blank">Vorschau</a>
                ${t.ausschnitt ? `<div class="bt-vt-auszug small">${t.ausschnitt}</div>` : ''}</div>`).join('');
            const weiter = r.total > seite * 20 ? `<a role="button" data-seite="${seite + 1}">weitere Treffer</a>` : '';

            $e.html(liste ? `<div class="small text-muted">${r.total} Treffer im Inhalt${r.liste.length < Math.min(20, r.total)
                ? ' (davon nur die angezeigten für dich sichtbar)' : ''}</div>${liste}${weiter}` : '<span class="text-muted">Keine Treffer im Inhalt.</span>');
        }).catch(() => $e.empty());
    };

    return {
        /**
         * Suchzeile vor $vor einfügen (einmal je Ansicht).
         * @param {JQuery} $vor
         * @param {{betreuterId?: string, vorgangId?: string, platzhalter?: string}} optionen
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
                suche($feld.val().trim(), 1, $e, optionen);
            };

            $feld.on('input', () => {
                leerenZeigen();
                clearTimeout(warte);
                warte = setTimeout(jetzt, 500);
            });
            $feld.on('keydown', e => e.key === 'Enter' && jetzt());
            $box.find('[data-name="volltextSuchen"]').on('click', jetzt);
            $leeren.on('click', () => {
                $feld.val('').trigger('focus');
                leerenZeigen();
                jetzt();
            });
            $e.on('click', '[data-seite]', e => suche($feld.val().trim(), +e.currentTarget.dataset.seite, $e, optionen));

            return $box;
        },
    };
});
