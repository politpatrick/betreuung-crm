/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Posteingang: paperless-ngx documents tagged as inbox, processed one after another. Diese Datei: Seite mit Liste,
 * Blättern und Admin-Aktionen; das Formular steht in posteingang/formular.js, Hilfen in posteingang/hilfen.js.
 */
define('betreuung:views/posteingang', ['view', 'betreuung:views/posteingang/hilfen', 'betreuung:views/posteingang/formular',
    'betreuung:datum-eingabe'],
    function (View, Hilfen, Formular, Datum) {

    const {esc, fmtDate, reason} = Hilfen;

    class Posteingang extends View {

        templateContent = `
            <div class="page-header bt-header">
                <h3>Posteingang <span class="bt-count text-muted"></span></h3>
                <div class="bt-actions">
                    <button class="btn btn-default btn-sm" data-action="reload" title="Neu laden">
                        <span class="fas fa-sync-alt"></span> Aktualisieren</button>
                    {{#if isAdmin}}<button class="btn btn-default btn-sm" data-action="syncTags"
                        title="Personen-Tags und Adressbuch (Institutionen, Kontakte ↔ Korrespondenten) mit paperless abgleichen">
                        <span class="fas fa-tags"></span> Mit paperless abgleichen</button>
                    <button class="btn btn-default btn-sm" data-action="setupWebhook"
                        title="Legt in paperless einen Workflow an, der für Bescheide mit Rechtsbehelfsbelehrung sofort eine Widerspruchsfrist erzeugt">
                        <span class="fas fa-bolt"></span> Fristen-Webhook einrichten</button>{{/if}}
                    <a class="btn btn-default btn-sm bt-paperless-link hidden" target="_blank" rel="noopener">
                        <span class="fas fa-external-link-alt"></span> paperless</a>
                </div>
            </div>
            <div class="bt-layout">
                <div class="bt-list panel panel-default"><div class="list-group"></div></div>
                <div class="bt-main">
                    <div class="bt-empty panel panel-default hidden"><div class="panel-body"></div></div>
                    <div class="bt-work hidden">
                        <div class="bt-preview panel panel-default"><iframe title="Vorschau"></iframe></div>
                        <form class="bt-form panel panel-default" autocomplete="off">
                            <div class="panel-body"></div>
                        </form>
                    </div>
                </div>
            </div>
            <style>
                .bt-header { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px; }
                .bt-header h3 { margin:0; }
                .bt-actions { display:flex; gap:6px; flex-wrap:wrap; }
                .bt-layout { display:grid; grid-template-columns: 260px 1fr; gap:12px; }
                .bt-list { max-height: calc(100vh - 160px); overflow-y:auto; margin:0; }
                .bt-list .list-group { margin:0; }
                .bt-list .list-group-item { cursor:pointer; border-left:3px solid transparent; color:inherit; }
                .bt-list .list-group-item.active { border-left-color: var(--brand-primary, #4a7ab5); }
                .bt-list .bt-item-title { font-weight:500; overflow-wrap:anywhere; }
                .bt-list .bt-item-meta { font-size:12px; opacity:.75; }
                .bt-work { display:grid; grid-template-columns: minmax(0,1fr) 380px; gap:12px; }
                .bt-preview { margin:0; min-height: 70vh; }
                .bt-preview iframe { width:100%; height: calc(100vh - 160px); min-height:60vh; border:0; display:block; }
                .bt-form { margin:0; }
                .bt-form .form-group { margin-bottom:10px; }
                .bt-form label { font-weight:500; margin-bottom:3px; }
                .bt-form .bt-sub { padding:8px 10px; border-radius:4px; background: rgba(127,127,127,.08); margin-top:6px; }
                .bt-form .bt-radio label { font-weight:normal; margin-right:12px; }
                .bt-hint { font-size:12px; opacity:.75; }
                .bt-chip { display:inline-block; margin:2px 4px 2px 0; padding:1px 8px; border-radius:10px;
                           background: rgba(127,127,127,.15); cursor:pointer; font-size:12px; }
                .bt-excerpt { font-size:12px; opacity:.8; max-height:120px; overflow:auto; white-space:pre-wrap; }
                .bt-buttons { display:flex; gap:8px; margin-top:12px; }
                .bt-form .input-group > .selectize-control { display:table-cell; width:100%; }
                .bt-form .input-group > .selectize-control .selectize-input { border-top-right-radius:0; border-bottom-right-radius:0; }
                .bt-form .input-group-btn .btn { padding-top:4px; padding-bottom:4px; }
                .bt-form .bt-new-option { margin-top:4px; }
                .bt-label-row { display:flex; justify-content:space-between; align-items:baseline; }
                @media (max-width: 1200px) {
                    .bt-work { grid-template-columns: 1fr; }
                    .bt-preview iframe { height:60vh; }
                }
                @media (max-width: 768px) {
                    .bt-layout { grid-template-columns: 1fr; }
                    .bt-list { max-height: 30vh; }
                }
            </style>
        `

        data() {
            return {isAdmin: this.getUser().isAdmin()};
        }

        setup() {
            Datum.einrichten(this);
            this.documents = [];
            this.currentId = null;
            this.persons = [];
            this.options = {correspondents: [], documentTypes: []};
            this.busy = false;

            this.addActionHandler('reload', () => this.loadList());
            this.addActionHandler('syncTags', () => this.syncTags());
            this.addActionHandler('setupWebhook', () => this.setupWebhook());

            this.wait(
                Promise.all([
                    Espo.Ajax.getRequest('Betreuung/paperless/optionen').then(o => this.options = o),
                    this.loadPersons(),
                ]).catch(xhr => {
                    xhr.errorIsHandled = true;
                    this.loadError = reason(xhr) || 'paperless-ngx ist nicht erreichbar.';
                })
            );
        }

        loadPersons() {
            // Only active persons the user may read (ACL is applied by the API).
            return Espo.Ajax.getRequest('Betreuter', {
                select: 'id,name,aktenzeichen,status',
                orderBy: 'lastName',
                order: 'asc',
                maxSize: 200,
                where: [{type: 'notIn', attribute: 'status', value: ['Aufgehoben', 'Archiviert']}],
            }).then(r => this.persons = r.list);
        }

        afterRender() {
            this.$count = this.$el.find('.bt-count');
            this.$list = this.$el.find('.bt-list .list-group');
            this.$empty = this.$el.find('.bt-empty');
            this.$work = this.$el.find('.bt-work');
            this.$frame = this.$el.find('.bt-preview iframe');
            this.$form = this.$el.find('.bt-form');

            this.$form.on('submit', e => { e.preventDefault(); this.assign(); });

            this.$el.on('keydown', e => {
                if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
                    e.preventDefault();
                    this.assign();
                }
            });

            if (this.loadError) {
                this.showEmpty(`<p><strong>Keine Verbindung zu paperless-ngx.</strong></p><p>${esc(this.loadError)}</p>
                    <p class="bt-hint">Einrichten unter Administration → Integrationen → paperless-ngx.</p>`);

                return;
            }

            this.loadList();
        }

        loadList(selectId = null) {
            Espo.Ui.notify(' ... ');

            return Espo.Ajax.getRequest('Betreuung/posteingang').then(r => {
                Espo.Ui.notify(false);
                this.documents = r.list;
                this.paperlessUrl = r.paperlessUrl;

                if (r.paperlessUrl) {
                    this.$el.find('.bt-paperless-link').attr('href', r.paperlessUrl).removeClass('hidden');
                }

                this.renderList();

                const next = this.documents.find(d => d.id === selectId) || this.documents[0];

                if (next) {
                    this.openDocument(next.id);
                } else {
                    this.showEmpty(`<p><strong>Der Posteingang ist leer.</strong></p>
                        <p class="bt-hint">Neue Scans in den Eingangsordner von paperless legen;
                        sie erscheinen hier nach der Texterkennung (meist unter einer Minute).</p>`);
                }
            }).catch(xhr => this.handleError(xhr));
        }

        renderList() {
            this.$count.text(this.documents.length ? `(${this.documents.length})` : '');

            this.$list.html(this.documents.map(d => `
                <a class="list-group-item ${d.id === this.currentId ? 'active' : ''}" data-id="${d.id}">
                    <div class="bt-item-title">${esc(d.title)}</div>
                    <div class="bt-item-meta">${fmtDate(d.created)} · ${d.page_count || '?'} S.
                        ${d.betreute.length ? ' · ' + esc(d.betreute.map(p => p.name).join(', ')) : ''}
                        ${d.frist ? `<div class="text-danger" title="Automatisch berechnete Widerspruchsfrist">
                            <span class="far fa-clock"></span> Frist ${fmtDate(d.frist)}</div>` : ''}</div>
                </a>`).join(''));

            this.$list.find('.list-group-item').on('click', e => {
                this.openDocument(parseInt(e.currentTarget.dataset.id));
            });
        }

        showEmpty(html) {
            this.currentId = null;
            this.$work.addClass('hidden');
            this.$empty.removeClass('hidden').find('.panel-body').html(html);
        }

        openDocument(id) {
            this.currentId = id;
            this.$list.find('.list-group-item').removeClass('active');
            this.$list.find(`[data-id="${id}"]`).addClass('active');
            this.$empty.addClass('hidden');
            this.$work.removeClass('hidden');
            this.$frame.attr('src', `?entryPoint=betreuungPaperlessVorschau&id=${id}`);
            this.$form.find('.panel-body').html('<span class="text-muted">Lade Vorschläge …</span>');

            Espo.Ajax.getRequest(`Betreuung/posteingang/${id}`)
                .then(r => {
                    if (this.currentId === id) {
                        this.renderForm(r);
                    }
                })
                .catch(xhr => this.handleError(xhr));
        }

        /**
         * @param {boolean} [removeCurrent] Remove the processed document from the list.
         */
        next(removeCurrent = false) {
            const index = this.documents.findIndex(d => d.id === this.currentId);

            if (removeCurrent && index !== -1) {
                this.documents.splice(index, 1);
            }

            this.renderList();

            if (!this.documents.length) {
                this.loadList();

                return;
            }

            const nextIndex = removeCurrent ? index : index + 1;
            const next = this.documents[nextIndex] || this.documents[0];

            this.openDocument(next.id);
        }

        syncTags() {
            Espo.Ui.notify('Gleiche mit paperless ab …');

            Espo.Ajax.postRequest('Betreuung/paperless/tagsAbgleichen').then(r => {
                const a = r.adressbuch || {};
                const text = `${r.count} Personen-Tags; Adressbuch: ${a.uebernommen || 0} Korrespondenten als Institution übernommen, `
                    + `${a.verknuepft || 0} verknüpft, ${a.abgeglichen || 0} nach paperless übertragen`;

                if (r.errors.length) {
                    Espo.Ui.error(`${text}. Fehler: ${r.errors.join('; ')}`, true);
                } else {
                    Espo.Ui.success(text, true);
                    Espo.Ajax.getRequest('Betreuung/paperless/optionen').then(o => this.options = o);
                }
            }).catch(xhr => this.handleError(xhr));
        }

        setupWebhook() {
            Espo.Ui.notify('Richte Webhook ein …');

            Espo.Ajax.postRequest('Betreuung/paperless/fristenWebhookEinrichten').then(r => {
                Espo.Ui.success(`Workflow in paperless angelegt. Ziel: ${r.url}`, true);
            }).catch(xhr => this.handleError(xhr));
        }

        handleError(xhr) {
            Espo.Ui.notify(false);

            if (xhr && xhr.getResponseHeader) {
                xhr.errorIsHandled = true;
                Espo.Ui.error(reason(xhr) || `Fehler ${xhr.status}`, true);
            }
        }
    }

    // Formular-Methoden (renderForm … assign) aus betreuung:views/posteingang/formular
    Object.getOwnPropertyNames(Formular.prototype).filter(n => n !== 'constructor')
        .forEach(n => Posteingang.prototype[n] = Formular.prototype[n]);

    return Posteingang;
});
