/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Panels „Vorgänge“, „Aufgaben“, „Dokumente“ an Institution und Kontakt: alles, woran sie beteiligt sind
 * (eine Organisation mit Einheiten und Ansprechpartnern). Welche Liste, ergibt sich aus dem Panel-Namen.
 */
define('betreuung:views/panels/bezuege', ['views/record/panels/bottom'], function (BottomPanel) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c =>
        ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    const datum = iso => iso ? iso.substring(0, 10).split('-').reverse().join('.') : '–';
    const link = (scope, o) => o ? `<a href="#${scope}/view/${esc(o.id)}">${esc(o.name)}</a>` : '';

    const ARTEN = {bezugVorgaenge: 'vorgaenge', bezugAufgaben: 'aufgaben', bezugDokumente: 'dokumente'};
    const LEER = {vorgaenge: 'Keine Vorgänge.', aufgaben: 'Keine offenen Aufgaben.', dokumente: 'Keine Dokumente.'};

    return class extends BottomPanel {

        templateContent = `
            <div class="bt-bezug"><span class="text-muted">Lade …</span></div>
            <style>
                .bt-bezug table { margin-bottom: 0; }
                .bt-bezug .bt-sub { font-size: 12px; opacity: .75; }
                .bt-bezug .bt-eng { white-space: nowrap; width: 1%; }
                .bt-bezug tr.bt-erledigt { opacity: .55; }
                .bt-bezug tr.bt-ueber .bt-eng { color: var(--state-danger-text); }
                @media (max-width: 768px) { .bt-bezug .bt-hide-sm { display: none; } }
            </style>`

        setup() {
            super.setup();

            this.art = ARTEN[this.options.panelName || (this.options.defs || {}).name];
            this.alle = false;
            this.buttonList = [
                {action: 'refresh', title: 'Aktualisieren', iconHtml: '<span class="fas fa-sync-alt"></span>'},
            ];

            if (this.art === 'aufgaben') {
                this.actionList = [{action: 'alleUmschalten', label: 'Erledigte ein-/ausblenden'}];
            }
        }

        afterRender() {
            this.$box = this.$el.find('.bt-bezug');
            this.laden();
        }

        actionRefresh() {
            this.laden();
        }

        actionAlleUmschalten() {
            this.alle = !this.alle;
            this.laden();
        }

        laden() {
            Espo.Ajax.getRequest(`Betreuung/bezuege/${this.model.entityType}/${this.model.id}/${this.art}`, {alle: this.alle})
                .then(r => this.zeigen(r))
                .catch(xhr => {
                    if (xhr) {
                        xhr.errorIsHandled = true;
                    }

                    this.$box.html('<span class="text-danger">Konnte nicht geladen werden.</span>');
                });
        }

        zeigen(r) {
            const hinweis = r.hidden ? `<div class="bt-sub" style="margin-top:6px">${r.hidden} weitere ohne Leserecht.</div>` : '';

            if (!r.list.length) {
                this.$box.html(`<span class="text-muted">${this.alle ? 'Keine Aufgaben.' : LEER[this.art]}</span>${hinweis}`);

                return;
            }

            this.$box.html(`<table class="table table-hover table-condensed">${this[this.art](r)}</table>${hinweis}`);
        }

        vorgaenge(r) {
            return `<thead><tr><th>Vorgang</th><th>Betreute Person</th><th class="bt-hide-sm">Vorgangsart</th>
                    <th class="bt-hide-sm">über</th><th>Status</th></tr></thead>
                <tbody>${r.list.map(v => `<tr class="${v.status === 'Abgeschlossen' ? 'bt-erledigt' : ''}">
                    <td>${link('Case', v)}</td>
                    <td>${link('Betreuter', v.person)}</td>
                    <td class="bt-hide-sm">${esc(v.vorgangsart || '')}</td>
                    <td class="bt-hide-sm bt-sub">${esc(v.grund)}</td>
                    <td>${esc(this.getLanguage().translateOption(v.status, 'status', 'Case'))}</td>
                </tr>`).join('')}</tbody>`;
        }

        aufgaben(r) {
            return `<thead><tr><th>Fällig</th><th>Aufgabe</th><th>Betreute Person</th><th class="bt-hide-sm">Vorgang</th></tr></thead>
                <tbody>${r.list.map(t => `<tr class="${t.erledigt ? 'bt-erledigt' : (t.faellig && t.faellig < r.today ? 'bt-ueber' : '')}">
                    <td class="bt-eng">${datum(t.faellig)}</td>
                    <td>${link('Task', t)}<div class="bt-sub">${esc(t.aufgabenart || '')}${t.erledigt
                        ? (t.aufgabenart ? ' · ' : '') + esc(this.getLanguage().translateOption(t.status, 'status', 'Task')) : ''}</div></td>
                    <td>${link('Betreuter', t.person)}</td>
                    <td class="bt-hide-sm">${link('Case', t.vorgang)}</td>
                </tr>`).join('')}</tbody>`;
        }

        dokumente(r) {
            return `<thead><tr><th>Datum</th><th>Dokument</th><th>Betreute Person</th><th class="bt-hide-sm">Vorgang</th></tr></thead>
                <tbody>${r.list.map(d => `<tr>
                    <td class="bt-eng">${datum(d.datum)}</td>
                    <td>${link('Document', d)}<div class="bt-sub">${esc(d.rolle)}</div></td>
                    <td>${d.personen.map(p => link('Betreuter', p)).join(', ')}</td>
                    <td class="bt-hide-sm">${link('Case', d.vorgang)}</td>
                </tr>`).join('')}</tbody>`;
        }
    };
});
