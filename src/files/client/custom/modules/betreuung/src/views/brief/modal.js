/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Formular „Neues Dokument“: Vorlage (oder leeres Dokument), Absender, Empfänger und Titel wählen; das
 * Dokument entsteht bei der betreuten Person und öffnet sich in ONLYOFFICE. Empfänger-Vorschlag folgt der
 * Vorlage: leer → „Ich (intern)“, Briefvorlage → Gericht (solange der Empfänger nicht selbst gewählt wurde).
 * Ohne betreute Person (Aufruf aus der Dokumentliste) wird sie im Formular gewählt. Empfänger: zuerst die der Person,
 * dann das übrige Adressbuch; „+“ legt eine fehlende Institution oder einen Kontakt an.
 */
define('betreuung:views/brief/modal', ['views/modal', 'betreuung:suchauswahl', 'helpers/record-modal'],
    function (ModalView, Suche, RecordModal) {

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

    return class extends ModalView {

        templateContent = `
            <div class="form-group bt-person hidden"><label>Betreute Person</label>
                <select class="form-control" name="betreuterId"><option value="">Lade …</option></select></div>
            <div class="bt-brief"></div>`

        setup() {
            this.headerText = this.options.titel || 'Neues Dokument';
            this.betreuterId = this.options.betreuterId || null;
            this.buttonList = [
                {name: 'erstellen', label: 'Erstellen und öffnen', style: 'primary', disabled: true},
                {name: 'cancel', label: 'Abbrechen'},
            ];
            this.dropdownItemList = [{name: 'platzhalter', label: 'Platzhalter anzeigen'}];

            if (!this.betreuterId) {
                this.wait(Espo.Ajax.getRequest('Betreuter', {
                    select: 'id,name,aktenzeichen', orderBy: 'lastName', order: 'asc', maxSize: 200,
                    where: [{type: 'notIn', attribute: 'status', value: ['Aufgehoben', 'Archiviert']}],
                }).then(r => this.personen = r.list));
            }
        }

        afterRender() {
            if (this.personen) {
                this.$el.find('.bt-person').removeClass('hidden').find('select').html(
                    '<option value="">Bitte wählen …</option>' + this.personen.map(p =>
                        `<option value="${esc(p.id)}">${esc(p.name)}${p.aktenzeichen ? ' – ' + esc(p.aktenzeichen) : ''}</option>`).join(''))
                    .on('change', e => {
                        this.betreuterId = e.currentTarget.value || null;
                        this.ladeOptionen();
                    });

                Suche.init(this.$el.find('select[name="betreuterId"]').get(0));
            }

            this.ladeOptionen();
        }

        ladeOptionen() {
            const $box = this.$el.find('.bt-brief');
            this.disableButton('erstellen');

            if (!this.betreuterId) {
                $box.html('');

                return;
            }

            $box.html('<span class="text-muted">Lade …</span>');

            Espo.Ajax.getRequest(`Betreuung/brief/optionen/${this.betreuterId}`,
                this.options.vorgangId ? {vorgangId: this.options.vorgangId} : {}
            ).then(o => this.zeige(o)).catch(xhr => this.fehler(xhr));
        }

        zeige(o) {
            const $box = this.$el.find('.bt-brief');

            $box.html(`
                <div class="form-group"><label>Vorlage</label>
                    <select class="form-control" name="vorlageId">
                        <option value="leer">Leeres Textdokument</option>
                        ${o.vorlagen.map(v => `<option value="${esc(v.id)}">${esc(v.name)}</option>`).join('')}</select></div>
                <div class="form-group"><label>Titel / Betreff</label>
                    <input class="form-control" name="betreff" maxlength="150" placeholder="z. B. Aktennotiz Hausbesuch, Antrag auf Akteneinsicht"></div>
                <div class="form-group"><label>Stichtag</label>
                    <input type="date" class="form-control" name="stichtag" value="${new Date().toISOString().slice(0, 10)}" style="width: auto">
                    <div class="small text-muted">Für Berichte, Zahlungsübersicht und Vermögensverzeichnis: Stand zu diesem Tag
                        (Vermögensverzeichnis: Tag der Bestellung).</div></div>
                <div class="form-group"><label>Absender</label>
                    <select class="form-control" name="absender">${o.absender.map(e =>
                        `<option value="${esc(e.id)}">${esc(e.name)}</option>`).join('')}</select></div>
                <div class="form-group"><label>Empfänger</label>
                    <div class="input-group">
                        <select class="form-control" name="empfaenger">${this.empfaengerHtml(o.empfaenger)}</select>
                        <span class="input-group-btn">
                            <button type="button" class="btn btn-default btn-icon dropdown-toggle" data-toggle="dropdown"
                                title="Neu im Adressbuch anlegen"><span class="fas fa-plus"></span></button>
                            <ul class="dropdown-menu pull-right">
                                <li><a role="button" data-neu="Account">Neue Institution</a></li>
                                <li><a role="button" data-neu="Contact">Neuer Kontakt</a></li>
                            </ul>
                        </span>
                    </div>
                    <div class="small text-muted">Zuerst Gericht, Institutionen und Kontaktpersonen der Person${this.options.vorgangId
                        ? ' sowie Institution und Kontakte des Vorgangs' : ''}, dann das übrige Adressbuch; „Ich (intern)“ für
                        Aktennotizen. Der Brief verknüpft den Empfänger mit der Person.</div></div>`);

            $box.find('[data-neu]').on('click', e => this.empfaengerAnlegen(e.currentTarget.dataset.neu));

            // Empfänger passend zur Vorlage vorschlagen: leer → intern, Briefvorlage → Gericht
            const ich = o.empfaenger.find(e => e.name.startsWith('Ich'));
            const gericht = o.empfaenger.find(e => e.name.startsWith('Gericht:'));
            const vorschlag = vorlage => (vorlage === 'leer' ? ich : gericht || ich)?.id;
            this.empfaengerGewaehlt = false;

            $box.find('[name="empfaenger"]').val(vorschlag('leer'));

            // Auswahlfelder mit Textsuche (nach dem Vorbelegen)
            ['vorlageId', 'absender', 'empfaenger'].forEach(n =>
                Suche.init($box.find(`select[name="${n}"]`).get(0)));

            $box.find('select[name="empfaenger"]').on('change', () => this.empfaengerGewaehlt = true);
            $box.find('select[name="vorlageId"]').on('change', e => {
                const id = vorschlag(e.currentTarget.value);

                if (!this.empfaengerGewaehlt && id) {
                    Suche.setValue($box.find('select[name="empfaenger"]').get(0), id);
                }
            });

            this.enableButton('erstellen');
            $box.find('[name="betreff"]').trigger('focus');
        }

        empfaengerHtml(liste) {
            const option = e => `<option value="${esc(e.id)}">${esc(e.name)}</option>`;
            const adressbuch = liste.filter(e => e.gruppe === 'Adressbuch');

            return liste.filter(e => e.gruppe !== 'Adressbuch').map(option).join('')
                + (adressbuch.length ? `<optgroup label="Adressbuch">${adressbuch.map(option).join('')}</optgroup>` : '');
        }

        /** Fehlenden Empfänger anlegen (getippter Text als Name) und auswählen. */
        async empfaengerAnlegen(scope) {
            const el = this.$el.find('select[name="empfaenger"]').get(0);
            const text = $(el).next('.bt-such').find('input').val().trim();
            const gewaehlt = $(el).find('option:selected').text().trim();
            const name = text && text !== gewaehlt ? text : '';
            const woerter = name.split(/\s+/).filter(Boolean);
            const attribute = !name ? {} : scope === 'Contact'
                ? {lastName: woerter.pop(), firstName: woerter.join(' ') || null}
                : {name: name};

            await new RecordModal().showCreate(this, {
                entityType: scope,
                fullFormDisabled: true,
                attributes: attribute,
                afterSave: model => {
                    const art = scope === 'Account' ? 'Institution' : (model.get('accountId') ? 'Ansprechpartner' : 'Kontakt');
                    const id = scope + ':' + model.id;

                    $(el).prepend($('<option>').val(id).text(art + ': ' + model.get('name')));
                    Suche.init(el);
                    Suche.setValue(el, id);
                },
            });
        }

        actionErstellen() {
            const $box = this.$el.find('.bt-brief');

            this.disableButton('erstellen');
            Espo.Ui.notify('Erstelle Dokument …');

            Espo.Ajax.postRequest('Betreuung/brief', {
                betreuterId: this.betreuterId,
                vorgangId: this.options.vorgangId,
                aufgabeId: this.options.aufgabeId,
                vorlageId: $box.find('[name="vorlageId"]').val(),
                absender: $box.find('[name="absender"]').val(),
                empfaenger: $box.find('[name="empfaenger"]').val(),
                betreff: $box.find('[name="betreff"]').val(),
                stichtag: $box.find('[name="stichtag"]').val() || undefined,
            }).then(r => {
                Espo.Ui.notify(false);
                this.close();
                this.getRouter().navigate(`#BetreuungEditor/edit/${r.id}`, {trigger: true});
            }).catch(xhr => {
                Espo.Ui.notify(false);
                this.enableButton('erstellen');
                this.fehler(xhr);
            });
        }

        /** Platzhalter-Übersicht mit den Werten der gewählten Person, Absender, Empfänger und Stichtag. */
        actionPlatzhalter() {
            const $box = this.$el.find('.bt-brief');

            if (!this.betreuterId) {
                Espo.Ui.warning('Bitte zuerst die betreute Person wählen.');

                return;
            }

            this.createView('platzhalter', 'betreuung:views/modals/platzhalter', {
                betreuterId: this.betreuterId, vorgangId: this.options.vorgangId,
                absender: $box.find('[name="absender"]').val(), empfaenger: $box.find('[name="empfaenger"]').val(),
                stichtag: $box.find('[name="stichtag"]').val(),
            }, v => v.render());
        }

        fehler(xhr) {
            if (xhr && xhr.getResponseHeader) {
                xhr.errorIsHandled = true;
                Espo.Ui.error(reason(xhr) || `Fehler ${xhr.status}`, true);
            }
        }
    };
});
