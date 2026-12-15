/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Liste „Dokumente“ an Person und Vorgang wie die Seite Dokumente, nur für diesen Bezug (Wunsch des Nutzers, 14.12.2026;
 * ersetzt dort das Panel „Schriftstücke“): Volltextsuche in seinen Dokumenten, Spalten mit Filterzeile
 * (betreuung:spaltenfilter), 20 Einträge je Seite; die Volltextsuche grenzt die Liste auf die passenden Dokumente ein. Was nur in paperless liegt (Tag der Person bzw. Feld „Vorgang“, aber
 * kein Dokument im CRM – etwa noch im Posteingang), nennt ein Hinweis über der Liste, damit nichts unbemerkt fehlt.
 * E-Mails (.eml) lassen sich wie bisher bei „Schriftstücke“ auf die Liste ziehen (betreuung:mail-ablage).
 */
define('betreuung:views/panels/dokumente-liste', ['views/record/panels/relationship', 'betreuung:volltext',
    'betreuung:mail-ablage'], function (RelationshipPanelView, Volltext, MailAblage) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const datum = d => d ? d.split('-').reverse().join('.') : '';

    return class extends RelationshipPanelView {

        recordsPerPage = 20

        /** Bezug für die Volltextsuche: Person oder Vorgang */
        bezug() {
            return this.model.entityType === 'Case' ? {vorgangId: this.model.id} : {betreuterId: this.model.id};
        }

        afterRender() {
            super.afterRender();

            // Spaltenfilter gelten sonst nur für Hauptlisten, nicht für Listen in Panels
            this.$el.addClass('bt-spaltenfilter');

            const $liste = this.$el.find('.list-container').first();

            if (!$liste.length || this.$el.find('.bt-vt').length) {
                return;
            }

            Volltext.einbauen($liste, {...this.bezug(), platzhalter: this.model.entityType === 'Case'
                ? 'Im Inhalt der Dokumente dieses Vorgangs suchen …' : 'Im Inhalt der Dokumente dieser Person suchen …',
                filtern: ids => this.eingrenzen(ids)});
            this.nurPaperlessZeigen($liste);
            this.mailAblageEinrichten($liste);
        }

        /** Treffer der Volltextsuche: nur diese Dokumente in der Liste (null: wieder alle) */
        eingrenzen(ids) {
            if (!this.collection) {
                return;
            }

            // „in“ mit leerer Liste kennt EspoCRM nicht – ohne Treffer eine Id, die es nicht gibt
            this.collection.whereAdditional = ids ? [{type: 'in', attribute: 'id', value: ids.length ? ids : ['-']}] : null;
            this.collection.offset = 0;
            this.collection.fetch();
        }

        mailAblageEinrichten($liste) {
            if (!this.getAcl().check('Email', 'create')) {
                return;
            }

            const istVorgang = this.model.entityType === 'Case';

            $liste.before(`<div class="bt-mail-hinweis small text-muted">
                <span class="fas fa-envelope-open-text" aria-hidden="true"></span> E-Mails (.eml) hierher ziehen</div>`);
            MailAblage.einrichten(this, this.$el, {
                betreuterId: istVorgang ? this.model.get('betreuterId') : this.model.id,
                vorgangId: istVorgang ? this.model.id : null,
                nachher: () => {
                    this.model.trigger('bt-aufgaben');
                    this.collection && this.collection.fetch();
                },
            });
        }

        nurPaperlessZeigen($liste) {
            Espo.Ajax.getRequest('Betreuung/dokumente/volltext', {art: 'nurPaperless', ...this.bezug()}).then(r => {
                if (!r.liste || !r.liste.length || this.$el.find('.bt-nur-paperless').length) {
                    return;
                }

                const n = r.liste.length;
                const eintraege = r.liste.map(d => `<li><a href="?entryPoint=betreuungPaperlessVorschau&id=${d.id}" target="_blank"
                    rel="noopener">${esc(d.titel || 'ohne Titel')}</a> <span class="text-muted">${datum(d.datum)}</span></li>`).join('');

                $liste.before(`<div class="bt-nur-paperless small">
                    <span class="fas fa-circle-info" aria-hidden="true"></span>
                    ${n === 1 ? 'Ein Schriftstück liegt' : `${n} Schriftstücke liegen`} nur in paperless, noch ohne Eintrag hier –
                    im <a href="#BetreuungPosteingang">Posteingang</a> zuordnen.
                    <ul>${eintraege}</ul></div>`);
            }).catch(() => {});
        }
    };
});
