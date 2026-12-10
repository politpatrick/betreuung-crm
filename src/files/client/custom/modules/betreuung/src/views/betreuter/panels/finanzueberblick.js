/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Panel „Finanzen auf einen Blick“ an der betreuten Person (Reiter Finanzen): Einkommensarten mit Monatsbetrag,
 * Schulden mit Pfändung und Insolvenz, P-Konto – nur gelesen aus Zahlungen und Vermögen; erfasst wird dort.
 */
define('betreuung:views/betreuter/panels/finanzueberblick', ['views/record/panels/bottom'], function (BottomPanel) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const euro = b => Number(b || 0).toLocaleString('de-DE', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' €';

    return class extends BottomPanel {

        templateContent = `<div class="bt-fin"><span class="text-muted">Lade …</span></div>
            <style>.bt-fin { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; }
                .bt-fin h6 { margin: 0 0 6px; text-transform: uppercase; font-size: 11px; opacity: .7; }
                .bt-fin .bt-zeile { display: flex; justify-content: space-between; gap: 8px; }
                .bt-fin .bt-summe { border-top: 1px solid var(--default-border-color, #8884); margin-top: 4px; padding-top: 4px; font-weight: 600; }
                .bt-fin .bt-warn { color: var(--danger, #c9302c); }</style>`

        setup() {
            super.setup();
            this.buttonList = [{action: 'refresh', title: 'Aktualisieren', iconHtml: '<span class="fas fa-sync-alt"></span>'}];
            this.listenTo(this.model, 'bt-finanzen', () => this.isRendered() && this.laden());
        }

        afterRender() {
            this.laden();
        }

        actionRefresh() {
            this.laden();
        }

        laden() {
            Espo.Ajax.getRequest(`Betreuung/person/${this.model.id}/finanzen`)
                .then(r => this.zeigen(r))
                .catch(() => this.$el.find('.bt-fin').html('<span class="text-muted">Keine Berechtigung für Zahlungen und Vermögen.</span>'));
        }

        zeigen(r) {
            const s = r.schulden;
            const einkommen = r.einkommen.length
                ? r.einkommen.map(e => `<div class="bt-zeile"><span>${esc(e.art)}</span><span>${euro(e.monatlich)}</span></div>`).join('')
                    + `<div class="bt-zeile bt-summe"><span>monatlich</span><span>${euro(r.einkommenSumme)}</span></div>`
                : '<span class="text-muted">keine laufenden Einnahmen erfasst</span>';
            const schulden = s.anzahl
                ? `<div class="bt-zeile"><span>${s.anzahl} ${s.anzahl === 1 ? 'Verbindlichkeit' : 'Verbindlichkeiten'}</span>
                    <span>${s.summe ? euro(s.summe) : ''}</span></div>
                    ${s.pfaendungen.map(p => `<div class="bt-warn"><span class="fas fa-triangle-exclamation fa-sm"></span> ${esc(p)}</div>`).join('')}
                    ${s.insolvenz ? '<div class="bt-warn"><span class="fas fa-scale-balanced fa-sm"></span> Insolvenzverfahren</div>' : ''}`
                : '<span class="text-muted">keine Schulden erfasst</span>';
            const konto = [
                ...r.pKonto.map(k => `<div><span class="fas fa-shield-halved fa-sm"></span> ${esc(k)}: P-Konto</div>`),
                ...r.girokontenOhnePKonto.map(k => `<div${s.pfaendungen.length ? ' class="bt-warn"' : ''}>${esc(k)}: kein P-Konto</div>`),
            ].join('') || '<span class="text-muted">kein Girokonto erfasst</span>';

            this.$el.find('.bt-fin').html(`<div><h6>Einkommen</h6>${einkommen}</div><div><h6>Schulden</h6>${schulden}</div>
                <div><h6>Konto</h6>${konto}</div>`);
        }
    };
});
