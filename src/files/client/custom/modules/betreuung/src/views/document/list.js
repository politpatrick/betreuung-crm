/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Seite Dokumente mit Volltextsuche (Wunsch des Nutzers): „Im Inhalt suchen“ über der Liste sucht im erkannten Text
 * aller Dokumente in paperless (Route Betreuung/dokumente/volltext) und zeigt die Treffer mit Person, Datum, Absender
 * und Textausschnitt; Klick öffnet das Dokument im CRM bzw. die Vorschau. Die Liste darunter bleibt unverändert
 * (Spaltenfilter, Suche von EspoCRM).
 */
define('betreuung:views/document/list', ['views/list'], function (ListView) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const datum = d => d ? d.split('-').reverse().join('.') : '';

    return class extends ListView {

        afterRender() {
            super.afterRender();

            if (this.$el.find('.bt-vt').length) {
                return;
            }

            const $box = $(`<div class="bt-vt" style="margin-bottom: 14px">
                <div class="input-group">
                    <span class="input-group-addon"><span class="fas fa-magnifying-glass"></span></span>
                    <input class="form-control" name="volltext" placeholder="Im Inhalt aller Dokumente suchen (Text aus paperless) …"
                        autocomplete="off" spellcheck="false" aria-label="Volltextsuche im Inhalt">
                </div>
                <div class="bt-vt-ergebnis" style="margin-top: 8px"></div>
                <style>.bt-vt mark { background: color-mix(in srgb, var(--brand-warning) 35%, transparent); color: inherit; padding: 0 1px; border-radius: 2px; }
                    .bt-vt-treffer { padding: 8px 0; border-top: 1px solid var(--default-border-color); }
                    .bt-vt-treffer:first-child { border-top: 0; }
                    .bt-vt-auszug { color: var(--text-gray-color); margin-top: 2px; }</style>
            </div>`);

            this.$el.find('.list-container').first().before($box);

            let warte;
            const $e = $box.find('.bt-vt-ergebnis');

            $box.find('[name="volltext"]').on('input', e => {
                clearTimeout(warte);
                warte = setTimeout(() => this.suche(e.currentTarget.value.trim(), 1, $e), 500);
            });
            $e.on('click', '[data-seite]', e => this.suche($box.find('[name="volltext"]').val().trim(), +e.currentTarget.dataset.seite, $e));
        }

        suche(q, seite, $e) {
            if (q.length < 2) {
                $e.empty();

                return;
            }

            $e.html('<span class="text-muted">Suche …</span>');
            Espo.Ajax.getRequest('Betreuung/dokumente/volltext', {q, seite}).then(r => {
                if (!r.enabled) {
                    $e.html('<span class="text-muted">Volltextsuche braucht die Verbindung zu paperless (Administration → Integrationen).</span>');

                    return;
                }

                const liste = r.liste.map(t => `<div class="bt-vt-treffer">
                    <a href="${t.dokumentId ? `#Document/view/${esc(t.dokumentId)}` : `?entryPoint=betreuungPaperlessVorschau&id=${t.id}`}"
                        ${t.dokumentId ? '' : 'target="_blank"'}><strong>${esc(t.titel)}</strong></a>
                    <span class="text-muted small">${[datum(t.datum), t.absender, t.typ].filter(Boolean).map(esc).join(' · ')}</span>
                    ${t.personId ? ` · <a href="#Betreuter/view/${esc(t.personId)}">${esc(t.person)}</a>` : ''}
                    <a class="small" href="?entryPoint=betreuungPaperlessVorschau&id=${t.id}" target="_blank" style="margin-left: 6px">Vorschau</a>
                    ${t.ausschnitt ? `<div class="bt-vt-auszug small">${t.ausschnitt}</div>` : ''}</div>`).join('');
                const weiter = r.total > seite * 20 ? `<a role="button" data-seite="${seite + 1}">weitere Treffer</a>` : '';

                $e.html(liste ? `<div class="small text-muted">${r.total} Treffer im Inhalt${r.liste.length < Math.min(20, r.total)
                    ? ' (davon nur die angezeigten für dich sichtbar)' : ''}</div>${liste}${weiter}` : '<span class="text-muted">Keine Treffer im Inhalt.</span>');
            }).catch(() => $e.empty());
        }
    };
});
