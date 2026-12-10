/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Standardansicht für Felder vom Typ „link-parent“ (z. B. Absender/Empfänger eines Dokuments): Vorschläge mit grauem
 * Zusatz (siehe auswahl-zusatz), die Art (Institution, Kontakt …) als Suchfeld und „+“ zum Anlegen eines fehlenden
 * Eintrags der gewählten Art (siehe anlegen).
 */
define('betreuung:views/fields/link-parent', ['views/fields/link-parent', 'betreuung:auswahl-zusatz', 'betreuung:anlegen',
    'betreuung:suchauswahl', 'ui/select', 'helpers/record-modal'], function (Feld, Zusatz, Anlegen, Suche, Select, RecordModal) {

    return class extends Feld {

        getMandatorySelectAttributeList() {
            return Zusatz.attribute(super.getMandatorySelectAttributeList(), this.foreignScope);
        }

        afterRender() {
            super.afterRender();

            if (!this.isEditMode()) {
                return;
            }

            Zusatz.anzeigen(this, this.$elementName);

            if (!this.$elementType || !this.$elementType.length) {
                return;
            }

            const art = this.$elementType.get(0);

            Select.destroy(art);
            // Abbau der EspoCRM-Auswahl lässt das <select> auf der letzten Option stehen. Ohne gespeicherte Art:
            // „Betreute Person“, wenn möglich (so war es bisher im Alltag), sonst die erste Art.
            if (!this.model.get(this.typeName) && this.foreignScopeList.includes('Betreuter')) {
                this.foreignScope = 'Betreuter';
            }

            this.foreignScope && (art.value = this.foreignScope);
            Suche.init(art);
            this.$elementType.next('.bt-such').css('min-width', '170px');

            this.$plus = $('<button type="button" class="btn btn-default btn-icon" title="Neu anlegen">' +
                '<i class="fas fa-plus"></i></button>').on('click', () => this.neuAnlegen());
            this.$el.find('.input-group-btn').first().prepend(this.$plus);
            this.plusZeigen();
            this.$elementType.on('change', () => this.plusZeigen());
        }

        actionClearLink() {
            // wie EspoCRM, nur ohne dessen Auswahlliste (die Art ist hier ein Suchfeld)
            if (this.foreignScopeList.length) {
                this.foreignScope = this.foreignScopeList[0];
                this.$elementType.val(this.foreignScope).trigger('change.suchauswahl');
                this.plusZeigen();
            }

            this.$elementName.val('');
            this.$elementId.val('');
            this.trigger('change');
        }

                art() {
            return (this.$elementType && this.$elementType.val()) || this.foreignScope;
        }

        plusZeigen() {
            const scope = this.art();

            this.$plus.toggleClass('hidden', !Anlegen.SCOPES.includes(scope) || !this.getAcl().checkScope(scope, 'create'));
        }

        async neuAnlegen() {
            const scope = this.art();

            await new RecordModal().showCreate(this, {
                entityType: scope,
                fullFormDisabled: true,
                attributes: Anlegen.attribute(this, this.$elementName, scope),
                afterSave: model => {
                    this.foreignScope = scope;
                    this.select(model);
                },
            });
        }
    };
});
