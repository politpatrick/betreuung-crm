/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Platzhalter-Übersicht (Plan 2c.3): alle Platzhalter für Vorlagen mit dem Wert der gewählten Person, nach Gruppen;
 * Suche über Name und Wert (jedes Wort zählt), Klick kopiert den Platzhalter. Listen zeigen die Felder einer Tabellenzeile.
 * Dazu eine Kurzanleitung für bedingte Textbausteine (2c.4). Optionen: betreuterId, absender, empfaenger, vorgangId, stichtag.
 */
define('betreuung:views/modals/platzhalter', ['views/modal'], function (ModalView) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const normal = s => String(s ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    const kurz = s => s.length > 90 ? s.slice(0, 90) + ' …' : s;
    // nach dem Rendern einsetzen: im templateContent würde Handlebars die {{#wenn}}-Beispiele selbst auswerten
    const HILFE = `<details style="margin: 8px 0"><summary class="small">Bedingte Textbausteine</summary><div class="small" style="margin-top: 4px">
                <code>{{#wenn betreuter.einwilligungsvorbehalt}}</code> … <code>{{/wenn}}</code> – Text nur, wenn der Wert nicht leer,
                nicht „nein“ und nicht „0“ ist; <code>{{#wennnicht …}}</code> … <code>{{/wennnicht}}</code> umgekehrt;
                <code>{{sonst}}</code> für die Alternative. Vergleiche: <code>{{#wenn betreuter.pflegegrad >= 3}}</code>,
                <code>{{#wenn betreuter.verguetung = "Mittellos (Staatskasse)"}}</code> (=, !=, &lt;, &gt;, &lt;=, &gt;=).
                Stehen die Marken allein in einem Absatz, entfallen ganze Absätze. Listen-Platzhalter in einer Tabellenzeile
                wiederholen die Zeile je Eintrag.</div></details>`;

    return class extends ModalView {

        className = 'dialog dialog-record'

        templateContent = `<div class="bt-ph">
            <input class="form-control" name="suche" placeholder="Suchen, z. B. „geburt“, „rolle haus“, „ziele“ …" autocomplete="off">
            <div class="bt-ph-hilfe"></div>
            <div class="bt-ph-liste"><span class="text-muted">Lade …</span></div>
            <style>.bt-ph code[data-kopie] { cursor: pointer; } .bt-ph td { vertical-align: top; }
                .bt-ph .bt-ph-wert { opacity: .8; word-break: break-word; } .bt-ph h5 { margin: 14px 0 4px; text-transform: uppercase; font-size: 12px; opacity: .7; }</style>
        </div>`

        setup() {
            this.headerText = 'Platzhalter' + (this.options.name ? ' – Werte von ' + this.options.name : '');
            this.buttonList = [{name: 'cancel', label: 'Schließen'}];
            const q = {betreuterId: this.options.betreuterId};

            ['absender', 'empfaenger', 'vorgangId', 'stichtag', 'profilId'].forEach(k => this.options[k] && (q[k] = this.options[k]));
            this.wait(Espo.Ajax.getRequest('Betreuung/platzhalter', q).then(r => this.gruppen = r.gruppen));
        }

        afterRender() {
            this.$el.find('.bt-ph-hilfe').html(HILFE);
            this.zeige('');
            this.$el.find('[name="suche"]').on('input', e => this.zeige(e.currentTarget.value)).focus();
            this.$el.on('click', 'code[data-kopie]', e => {
                const text = e.currentTarget.dataset.kopie;

                navigator.clipboard && navigator.clipboard.writeText(text).then(() => Espo.Ui.success('Kopiert: ' + text));
            });
        }

        zeige(suche) {
            const woerter = normal(suche).split(/\s+/).filter(Boolean);
            const passt = (...t) => woerter.every(w => normal(t.join(' ')).includes(w));
            const zeile = e => `<tr><td style="width: 45%"><code data-kopie="${esc(e.platzhalter)}" title="Klicken zum Kopieren">${esc(e.platzhalter)}</code></td>
                <td class="bt-ph-wert">${e.wert ? esc(kurz(e.wert)) : '<span class="text-muted">– leer –</span>'}</td></tr>`;
            const html = (this.gruppen || []).map(g => {
                const eintraege = g.eintraege.filter(e => passt(g.gruppe, e.platzhalter, e.wert));
                const listen = g.listen.filter(l => passt(g.gruppe, l.name, ...l.felder.map(f => f.platzhalter + ' ' + f.wert)));

                return eintraege.length || listen.length ? `<h5>${esc(g.gruppe)}</h5><table class="table table-condensed"><tbody>
                    ${eintraege.map(zeile).join('')}
                    ${listen.map(l => `<tr><td colspan="2"><strong>Tabelle ${esc(l.name)}</strong>
                        <span class="small text-muted">– eine Tabellenzeile mit diesen Platzhaltern wird je Eintrag wiederholt (${l.anzahl} bei dieser Person)</span></td></tr>
                        ${l.felder.map(zeile).join('') || '<tr><td colspan="2" class="small text-muted">keine Einträge – Felder erscheinen, sobald es einen Eintrag gibt</td></tr>'}`).join('')}
                    </tbody></table>` : '';
            }).join('');

            this.$el.find('.bt-ph-liste').html(html || '<span class="text-muted">Keine Treffer.</span>');
        }
    };
});
