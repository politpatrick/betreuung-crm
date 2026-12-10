/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Panel „Schriftstücke“: paperless-ngx documents of this betreute Person (tag) or this Vorgang (custom field).
 */
define('betreuung:views/betreuter/panels/schriftstuecke', ['views/record/panels/bottom', 'betreuung:mail-ablage'], function (BottomPanel, MailAblage) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c =>
        ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    const fmtDate = iso => iso ? iso.substring(0, 10).split('-').reverse().join('.') : '';

    const reason = xhr => {
        const raw = xhr && xhr.getResponseHeader ? xhr.getResponseHeader('X-Status-Reason') : null;

        if (!raw) {
            return null;
        }

        try {
            return new TextDecoder('utf-8').decode(Uint8Array.from(raw, c => c.charCodeAt(0)));
        } catch (e) {
            return raw;
        }
    };

    return class extends BottomPanel {

        templateContent = `
            <div class="bt-docs">
                <div class="bt-docs-bar">
                    <input type="search" class="form-control input-sm bt-docs-search"
                        placeholder="Volltext durchsuchen …" aria-label="Schriftstücke durchsuchen">
                    <span class="text-muted bt-docs-count"></span>
                    <span class="text-muted small bt-docs-mail" style="margin-left: auto"><span class="fas fa-envelope-open-text"></span>
                        E-Mails (.eml) hierher ziehen</span>
                </div>
                <div class="bt-docs-body"><span class="text-muted">Lade …</span></div>
                <div class="bt-docs-more hidden">
                    <a role="button" class="btn btn-default btn-sm" data-name="more">Weitere laden</a>
                </div>
            </div>
            <style>
                .bt-docs-bar { display:flex; gap:10px; align-items:center; margin-bottom:8px; }
                .bt-docs-bar input { max-width:320px; }
                .bt-docs table { margin-bottom:6px; }
                .bt-docs td { vertical-align:middle !important; }
                .bt-docs .bt-date { white-space:nowrap; width:1%; }
                .bt-docs .bt-ext { width:1%; white-space:nowrap; }
                .bt-docs .label { margin-left:6px; }
                @media (max-width: 768px) { .bt-docs .bt-hide-sm { display:none; } }
            </style>
        `

        buttonList = [
            {action: 'refresh', title: 'Aktualisieren', iconHtml: '<span class="fas fa-sync-alt"></span>'},
        ]

        setup() {
            super.setup();

            this.search = '';
            this.page = 1;
            this.items = [];
        }

        afterRender() {
            this.$body = this.$el.find('.bt-docs-body');
            this.$count = this.$el.find('.bt-docs-count');
            this.$more = this.$el.find('.bt-docs-more');

            let timer = null;

            this.$el.find('.bt-docs-search').on('input', e => {
                clearTimeout(timer);
                timer = setTimeout(() => {
                    this.search = e.currentTarget.value;
                    this.load(true);
                }, 350);
            });

            if (this.getAcl().check('Email', 'create')) {
                const istVorgang = this.model.entityType === 'Case';

                MailAblage.einrichten(this, this.$el.find('.bt-docs'), {
                    betreuterId: istVorgang ? this.model.get('betreuterId') : this.model.id,
                    vorgangId: istVorgang ? this.model.id : null,
                    nachher: () => this.model.trigger('bt-aufgaben'),
                });
            } else {
                this.$el.find('.bt-docs-mail').addClass('hidden');
            }

            this.$more.find('[data-name="more"]').on('click', () => {
                this.page++;
                this.load(false);
            });

            this.load(true);
        }

        actionRefresh() {
            this.load(true);
        }

        load(reset) {
            if (reset) {
                this.page = 1;
                this.items = [];
            }

            const scope = this.model.entityType === 'Case' ? 'vorgang' : 'betreuter';

            Espo.Ajax.getRequest(`Betreuung/${scope}/${this.model.id}/schriftstuecke`, {
                suche: this.search,
                seite: this.page,
            }).then(r => this.show(r)).catch(xhr => {
                if (xhr) {
                    xhr.errorIsHandled = true;
                }

                this.$body.html(`<span class="text-danger">${esc(reason(xhr) || 'Schriftstücke konnten nicht geladen werden.')}</span>`);
            });
        }

        show(r) {
            if (!r.enabled) {
                this.$body.html('<span class="text-muted">paperless-ngx ist nicht verbunden.</span>');
                this.$el.find('.bt-docs-bar').addClass('hidden');

                return;
            }

            if (r.noTag) {
                this.$el.find('.bt-docs-bar').addClass('hidden');
                this.$body.html(`<span class="text-muted">Für diese Person gibt es noch kein paperless-Tag.
                    Es entsteht beim nächsten Speichern oder über Posteingang → „Personen-Tags abgleichen“.</span>`);

                return;
            }

            this.paperlessUrl = r.paperlessUrl;
            this.items = this.items.concat(r.list);
            this.$count.text(r.total ? `${r.total} Schriftstück${r.total === 1 ? '' : 'e'}` : '');
            this.$more.toggleClass('hidden', this.items.length >= r.total);

            if (!this.items.length) {
                this.$body.html(`<span class="text-muted">${this.search
                    ? 'Keine Treffer.' : this.model.entityType === 'Case'
                        ? 'Noch keine Schriftstücke. Zuordnen über den Posteingang (Vorgang „bestehender“ oder „neu“).'
                        : 'Noch keine Schriftstücke zugeordnet.'}</span>`);

                return;
            }

            this.$body.html(`
                <table class="table table-hover table-condensed">
                    <thead><tr>
                        <th class="bt-date">Datum</th><th>Titel</th>
                        <th class="bt-hide-sm">Absender</th><th class="bt-hide-sm">Typ</th><th></th>
                    </tr></thead>
                    <tbody>${this.items.map(d => `
                        <tr>
                            <td class="bt-date">${fmtDate(d.created)}</td>
                            <td><a href="?entryPoint=betreuungPaperlessVorschau&id=${d.id}" target="_blank"
                                rel="noopener" title="PDF öffnen">${esc(d.title)}</a>
                                ${d.inInbox ? '<span class="label label-warning">im Posteingang</span>' : ''}</td>
                            <td class="bt-hide-sm">${esc(d.correspondent || '')}</td>
                            <td class="bt-hide-sm">${esc(d.documentType || '')}</td>
                            <td class="bt-ext"><a href="${esc(this.paperlessUrl)}/documents/${d.id}/details"
                                target="_blank" rel="noopener" title="In paperless öffnen">
                                <span class="fas fa-external-link-alt"></span></a></td>
                        </tr>`).join('')}
                    </tbody>
                </table>`);
        }
    };
});
