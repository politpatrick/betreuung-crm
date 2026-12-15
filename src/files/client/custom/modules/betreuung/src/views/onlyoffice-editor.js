/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * ONLYOFFICE-Editor für ein Dokument. Konfiguration und Signatur kommen vom Server; gespeichert wird
 * über den Rückkanal des Document Servers (automatisch und mit „Speichern“).
 */
define('betreuung:views/onlyoffice-editor', ['view'], function (View) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c =>
        ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    const reason = xhr => {
        const raw = xhr && xhr.getResponseHeader ? xhr.getResponseHeader('X-Status-Reason') : null;

        try {
            return raw ? new TextDecoder('utf-8').decode(Uint8Array.from(raw, c => c.charCodeAt(0))) : null;
        } catch (e) {
            return raw;
        }
    };

    // api.js einmal je Adresse laden
    const ladeApi = url => {
        window.btOnlyofficeApi = window.btOnlyofficeApi || {};

        return window.btOnlyofficeApi[url] = window.btOnlyofficeApi[url] || new Promise((resolve, reject) => {
            const s = document.createElement('script');
            s.src = url;
            s.onload = resolve;
            s.onerror = () => {
                delete window.btOnlyofficeApi[url];
                reject(new Error(`ONLYOFFICE ist unter ${url} nicht erreichbar. Läuft der Document Server?`));
            };
            document.head.appendChild(s);
        });
    };

    return class extends View {

        templateContent = `
            <div class="page-header bt-oo-header">
                <h3><a href="#Document/view/{{documentId}}" title="Zum Dokument"><span class="fas fa-arrow-left"></span></a>
                    <span class="bt-oo-title">Dokument</span></h3>
                <span class="text-muted small">Änderungen werden automatisch gespeichert.</span>
            </div>
            <div class="bt-oo-frame"><div id="bt-oo-editor"><span class="text-muted">Lade ONLYOFFICE …</span></div></div>
            <style>
                .bt-oo-header { display:flex; align-items:baseline; gap:12px; flex-wrap:wrap; }
                .bt-oo-header h3 { margin:0; }
                .bt-oo-frame { height: calc(100vh - 150px); min-height: 480px; }
                .bt-oo-frame iframe { border:0; }
            </style>
        `

        data() {
            return {documentId: this.options.documentId};
        }

        afterRender() {
            Espo.Ajax.getRequest(`Betreuung/onlyoffice/editor/${this.options.documentId}`)
                .then(r => {
                    this.$el.find('.bt-oo-title').text(r.documentName);
                    // Name im Browser-Tab bzw. im Tab der Mac-App
                    this.setPageTitle(r.documentName);

                    return ladeApi(r.apiUrl).then(() => {
                        if (this.isRemoved()) {
                            return;
                        }

                        this.editor = new window.DocsAPI.DocEditor('bt-oo-editor', Object.assign({}, r.config, {
                            width: '100%',
                            height: '100%',
                        }));
                    });
                })
                .catch(e => {
                    if (e && e.getResponseHeader) {
                        e.errorIsHandled = true;
                    }

                    const text = (e && e.getResponseHeader) ? (reason(e) || `Fehler ${e.status}`) : e.message;
                    this.$el.find('#bt-oo-editor').html(`<div class="alert alert-warning">${esc(text)}</div>`);
                });
        }

        onRemove() {
            if (this.editor && this.editor.destroyEditor) {
                this.editor.destroyEditor();
            }
        }
    };
});
