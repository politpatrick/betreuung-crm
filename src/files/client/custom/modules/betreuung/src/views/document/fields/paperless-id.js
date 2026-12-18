/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Feld „paperless“ am Dokument: Nummer in paperless mit Links zur PDF-Vorschau und zu paperless selbst.
 */
define('betreuung:views/document/fields/paperless-id', ['views/fields/int'], function (IntField) {

    return class extends IntField {

        detailTemplateContent = `{{#if value}}<a href="?entryPoint=betreuungPaperlessVorschau&id={{value}}" target="_blank"
            rel="noopener" title="PDF aus paperless öffnen"><span class="fas fa-file-pdf"></span> Nr. {{value}} · Vorschau</a>
            · <a href="#BetreuungArchiv/index/id={{value}}" title="Im Archiv öffnen (Fassungen, alle Angaben)">Im Archiv öffnen</a>
            {{#if veraltet}}<span class="text-warning small"> · im Büro gibt es eine neuere Fassung</span>{{/if}}
            {{else}}<span class="text-muted">nicht in paperless</span>{{/if}}`

        listTemplateContent = `{{#if value}}<a href="?entryPoint=betreuungPaperlessVorschau&id={{value}}" target="_blank"
            rel="noopener" title="PDF-Vorschau (Nr. {{value}})"><span class="fas fa-file-pdf"></span></a>
            &nbsp;<a href="#BetreuungArchiv/index/id={{value}}" title="Im Archiv öffnen (Nr. {{value}})"
                aria-label="Im Archiv öffnen"><span class="fas fa-box-archive"></span></a>{{/if}}`

        data() {
            const m = this.model;

            return {
                value: m.get(this.name),
                veraltet: !!m.get(this.name) && !!m.get('fileId') && m.get('fileId') !== m.get('paperlessDateiId'),
            };
        }
    };
});
