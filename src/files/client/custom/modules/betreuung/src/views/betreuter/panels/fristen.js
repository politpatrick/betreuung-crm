/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Panel „Offene Aufgaben“: Aufgaben der betreuten Person und ihrer Vorgänge, nach Fälligkeit.
 */
define('betreuung:views/betreuter/panels/fristen', ['views/record/panels/bottom'], function (BottomPanel) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c =>
        ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    const fmtDate = iso => iso ? iso.substring(0, 10).split('-').reverse().join('.') : '–';

    const daysBetween = (from, to) =>
        Math.round((new Date(to + 'T12:00:00') - new Date(from + 'T12:00:00')) / 86400000);

    return class extends BottomPanel {

        templateContent = `
            <div class="bt-fristen"><span class="text-muted">Lade …</span></div>
            <style>
                .bt-fristen table { margin-bottom:0; }
                .bt-fristen td { vertical-align:middle !important; }
                .bt-fristen .bt-due { white-space:nowrap; width:1%; font-weight:500; }
                .bt-fristen .bt-act { width:1%; white-space:nowrap; }
                .bt-fristen tr.bt-over .bt-due { color: var(--state-danger-text); }
                .bt-fristen tr.bt-soon .bt-due { color: var(--state-warning-text); }
                .bt-fristen .bt-sub { font-size:12px; opacity:.75; }
                @media (max-width: 768px) { .bt-fristen .bt-hide-sm { display:none; } }
            </style>
        `

        buttonList = [
            {action: 'refresh', title: 'Aktualisieren', iconHtml: '<span class="fas fa-sync-alt"></span>'},
        ]

        afterRender() {
            this.$box = this.$el.find('.bt-fristen');
            this.load();

            // Neu laden, wenn an der Person Aufgaben/Vorgänge geändert wurden.
            this.listenTo(this.model, 'after:relate after:unrelate update-all bt-aufgaben', () => this.load());
        }

        actionRefresh() {
            this.load();
        }

        load() {
            Espo.Ajax.getRequest(`Betreuung/betreuter/${this.model.id}/fristen`)
                .then(r => this.show(r))
                .catch(xhr => {
                    if (xhr) {
                        xhr.errorIsHandled = true;
                    }
                    this.$box.html('<span class="text-danger">Aufgaben konnten nicht geladen werden.</span>');
                });
        }

        show(r) {
            const hidden = r.hidden
                ? `<div class="bt-sub" style="margin-top:6px">${r.hidden} weitere Aufgabe(n) ohne Leserecht.</div>` : '';

            if (!r.list.length) {
                this.$box.html(`<span class="text-muted">Keine offenen Aufgaben.</span>${hidden}`);

                return;
            }

            const rows = r.list.map(t => {
                const days = t.dateEnd ? daysBetween(r.today, t.dateEnd) : null;
                const cls = days === null ? '' : days < 0 ? 'bt-over' : days <= 7 ? 'bt-soon' : '';
                const hint = days === null ? '' : days < 0 ? `seit ${-days} Tag${days === -1 ? '' : 'en'} überfällig`
                    : days === 0 ? 'heute' : `in ${days} Tag${days === 1 ? '' : 'en'}`;
                const vorfrist = t.dateStart && t.dateStart !== t.dateEnd && r.today >= t.dateStart && days >= 0
                    ? ' · Vorfrist läuft' : '';

                return `
                    <tr class="${cls}" data-id="${esc(t.id)}">
                        <td class="bt-due">${fmtDate(t.dateEnd)}<div class="bt-sub">${hint}${vorfrist}</div></td>
                        <td><a href="#Task/view/${esc(t.id)}">${esc(t.name)}</a>
                            <div class="bt-sub">${esc(t.fristart || '')}${t.vorgang
                                ? `${t.fristart ? ' · ' : ''}Vorgang: <a href="#Case/view/${esc(t.vorgang.id)}">${esc(t.vorgang.name)}</a>`
                                : ''}</div></td>
                        <td class="bt-hide-sm">${esc(t.assignedUserName || '')}</td>
                        <td class="bt-act">${t.canEdit ? `<button class="btn btn-default btn-sm" data-name="done"
                            title="Als erledigt markieren"><span class="fas fa-check"></span></button>` : ''}</td>
                    </tr>`;
            }).join('');

            this.$box.html(`
                <table class="table table-hover table-condensed">
                    <thead><tr><th>Fällig</th><th>Aufgabe</th><th class="bt-hide-sm">Zuständig</th><th></th></tr></thead>
                    <tbody>${rows}</tbody>
                </table>${hidden}`);

            this.$box.find('[data-name="done"]').on('click', e => {
                const $tr = $(e.currentTarget).closest('tr');
                const id = $tr.data('id');

                Espo.Ui.notify(' ... ');

                // Normale Aufgaben-API: Rechte und Folgefrist-Formel (Jahresbericht, Rechnungslegung) greifen.
                Espo.Ajax.putRequest(`Task/${id}`, {status: 'Completed'})
                    .then(() => {
                        Espo.Ui.success('Erledigt');
                        this.load();
                    });
            });
        }
    };
});
