/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Panel „Dokumente“ an der Aufgabe: Dokumente der Aufgabe mit „In ONLYOFFICE bearbeiten“; „Brief/Dokument erstellen“
 * (Briefvorlagen mit den Daten der Person, Vorgang der Aufgabe) und „Dokument verknüpfen“. Neue Briefe aus der Aufgabe
 * liegen automatisch hier.
 */
define('betreuung:views/task/panels/dokumente', ['views/record/panels/bottom', 'betreuung:editor'], function (BottomPanel, Editor) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const datum = d => d ? d.slice(0, 10).split('-').reverse().join('.') : '';
    const BEARBEITBAR = ['docx', 'doc', 'odt', 'rtf', 'txt', 'xlsx', 'xls', 'ods', 'csv', 'pptx', 'ppt', 'odp', 'pdf'];

    return class extends BottomPanel {

        templateContent = `<div class="bt-adok"><span class="text-muted">Lade …</span></div>`

        setup() {
            super.setup();
            this.darf = this.getAcl().checkModel(this.model, 'edit');
            this.buttonList = this.darf ? [
                {action: 'brief', title: 'Brief/Dokument erstellen', iconHtml: '<span class="fas fa-file-signature"></span>'},
                {action: 'verknuepfen', title: 'Dokument verknüpfen', iconHtml: '<span class="fas fa-link"></span>'},
            ] : [];
        }

        afterRender() {
            this.$el.find('.bt-adok').on('click', '[data-loesen]', e => this.loesen(e.currentTarget.dataset.loesen));
            this.laden();
        }

        actionRefresh() {
            this.laden();
        }

        actionBrief() {
            this.createView('brief', 'betreuung:views/brief/modal', {
                betreuterId: this.model.get('betreuterId'),
                vorgangId: this.model.get('parentType') === 'Case' ? this.model.get('parentId') : null,
                aufgabeId: this.model.id,
                titel: 'Dokument zur Aufgabe',
            }, v => v.render());
        }

        actionVerknuepfen() {
            this.createView('auswahl', 'views/modals/select-records', {
                scope: 'Document', entityType: 'Document', multiple: true, createButton: false,
                onSelect: modelle => Espo.Ajax.postRequest(`Task/${this.model.id}/dokumente`, {ids: modelle.map(m => m.id)})
                    .then(() => this.laden()),
            }, v => v.render());
        }

        loesen(id) {
            this.confirm('Dokument von der Aufgabe lösen? Das Dokument selbst bleibt.', () =>
                Espo.Ajax.deleteRequest(`Task/${this.model.id}/dokumente`, {id: id}).then(() => this.laden()));
        }

        laden() {
            Espo.Ajax.getRequest(`Task/${this.model.id}/dokumente`, {maxSize: 50, select: 'name,fileName,dokumentDatum,createdAt'})
                .then(r => this.zeige(r.list))
                .catch(() => this.$el.find('.bt-adok').html('<span class="text-danger">Dokumente konnten nicht geladen werden.</span>'));
        }

        zeige(liste) {
            this.$el.find('.bt-adok').html(liste.length ? `<table class="table table-condensed">
                <tbody>${liste.map(d => `<tr>
                    <td><a href="#Document/view/${esc(d.id)}"><span class="fas fa-file-alt fa-sm"></span> ${esc(d.name)}</a></td>
                    <td class="text-muted small" style="width: 1%; white-space: nowrap">${datum(d.dokumentDatum || d.createdAt)}</td>
                    <td style="width: 1%; white-space: nowrap">
                        ${BEARBEITBAR.includes(String(d.fileName || '').toLowerCase().split('.').pop())
                            ? `<a class="btn btn-default btn-xs" href="${Editor.adresse(d.id)}"><span class="fas fa-pen fa-sm"></span> Bearbeiten</a>` : ''}
                        ${this.darf ? `<button type="button" class="btn btn-link btn-xs" data-loesen="${esc(d.id)}" title="Von der Aufgabe lösen">×</button>` : ''}
                    </td></tr>`).join('')}</tbody></table>`
                : '<span class="text-muted">Noch keine Dokumente. „Brief/Dokument erstellen“ oder „Dokument verknüpfen“ oben rechts.</span>');
        }
    };
});
