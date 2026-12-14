/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Formular „Neues Schreiben“: Vorlage (oder leeres Dokument), Absender, Empfänger und Titel wählen; das
 * Dokument entsteht bei der betreuten Person und öffnet sich in ONLYOFFICE. Empfänger-Vorschlag folgt der
 * Vorlage: leer → „Ich (intern)“, Briefvorlage → Gericht (solange der Empfänger nicht selbst gewählt wurde).
 * Ohne betreute Person (Aufruf aus der Dokumentliste) wird sie im Formular gewählt. Empfänger: zuerst die der Person,
 * dann das übrige Adressbuch; „+“ legt eine fehlende Institution oder einen Kontakt an. Hat die Vorlage Rückfragen
 * (Plan 2c.5), stehen sie unter der Vorlage, vorbelegt mit den letzten Antworten für diese Person.
 */
define('betreuung:views/brief/modal', ['views/modal', 'betreuung:suchauswahl', 'helpers/record-modal', 'betreuung:email-versand', 'betreuung:datum-eingabe'],
    function (ModalView, Suche, RecordModal, Versand, Datum) {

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
            Datum.einrichten(this);
            this.headerText = this.options.titel || 'Neues Schreiben';
            this.betreuterId = this.options.betreuterId || null;
            this.buttonList = [
                {name: 'erstellen', label: 'Erstellen und öffnen', style: 'primary', disabled: true},
                {name: 'alsEmail', label: 'Als E-Mail senden', disabled: true, hidden: !this.getAcl().check('Email', 'create')},
                {name: 'alsFax', label: 'Als Fax senden', disabled: true,
                    hidden: !this.getAcl().check('Email', 'create') || !this.getConfig().get('betreuungFaxVersand')},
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
            this.disableButton('alsEmail');
            this.disableButton('alsFax');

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
                <div class="bt-fragen"></div>
                <div class="form-group"><label>Titel / Betreff</label>
                    <input class="form-control" name="betreff" maxlength="150" placeholder="z. B. Aktennotiz Hausbesuch, Antrag auf Akteneinsicht"></div>
                <div class="form-group"><label>Stichtag</label>
                    <input type="date" class="form-control" name="stichtag" value="${new Date().toLocaleDateString('sv-SE')}" style="width: auto">
                    <div class="small text-muted">Für Berichte, Zahlungsübersicht und Vermögensverzeichnis: Stand zu diesem Tag
                        (Vermögensverzeichnis: Tag der Bestellung).</div></div>
                ${(o.profile || []).length ? `<div class="form-group"><label>Absenderprofil</label>
                    <select class="form-control" name="profilId"><option value="">ohne Profil (Vorlage wie gespeichert)</option>
                        ${o.profile.map(pr => `<option value="${esc(pr.id)}" ${pr.standard ? 'selected' : ''}>${esc(pr.name)}</option>`).join('')}</select>
                    <div class="small text-muted">Briefkopf, Logo und Absenderangaben aus dem Profil (Vorlagen → Absenderprofile).</div></div>` : ''}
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
                        interne Schreiben (Aktennotizen als Kontaktnachweis im Reiter „Persönliche Kontakte“). Der Brief verknüpft
                        den Empfänger mit der Person.</div></div>`);

            $box.find('[data-neu]').on('click', e => this.empfaengerAnlegen(e.currentTarget.dataset.neu));

            // Empfänger passend zur Vorlage vorschlagen: leer → intern, Briefvorlage → Gericht
            const ich = o.empfaenger.find(e => e.name.startsWith('Ich'));
            const gericht = o.empfaenger.find(e => e.name.startsWith('Gericht:'));
            const vorschlag = vorlage => (vorlage === 'leer' ? ich : gericht || ich)?.id;
            this.empfaengerGewaehlt = false;

            $box.find('[name="empfaenger"]').val(vorschlag('leer'));

            // Auswahlfelder mit Textsuche (nach dem Vorbelegen)
            ['vorlageId', 'profilId', 'absender', 'empfaenger'].forEach(n =>
                $box.find(`select[name="${n}"]`).length && Suche.init($box.find(`select[name="${n}"]`).get(0)));

            $box.find('select[name="empfaenger"]').on('change', () => this.empfaengerGewaehlt = true);
            this.vorlagen = o.vorlagen;
            $box.find('select[name="vorlageId"]').on('change', e => {
                const id = vorschlag(e.currentTarget.value);

                this.zeigeFragen(e.currentTarget.value);

                if (!this.empfaengerGewaehlt && id) {
                    Suche.setValue($box.find('select[name="empfaenger"]').get(0), id);
                }
            });

            this.enableButton('erstellen');
            this.enableButton('alsEmail');
            this.enableButton('alsFax');
            $box.find('[name="betreff"]').trigger('focus');
        }

        /** Rückfragen der gewählten Vorlage, vorbelegt mit den gemerkten Antworten. */
        zeigeFragen(vorlageId) {
            const v = (this.vorlagen || []).find(x => x.id === vorlageId);
            const $f = this.$el.find('.bt-fragen');
            const fragen = v ? v.fragen : [];
            const a = v ? v.antworten || {} : {};

            $f.html(fragen.length ? `<div class="panel panel-default" style="padding: 8px 12px; margin-bottom: 12px">
                <div class="small text-muted" style="margin-bottom: 6px">Rückfragen der Vorlage</div>
                ${fragen.map(f => `<div class="form-group" data-frage="${esc(f.name)}" data-typ="${esc(f.typ)}"><label>${esc(f.label)}</label>
                    ${f.typ === 'datum' ? `<input type="date" class="form-control" style="width: auto" value="${esc(a[f.name] || '')}">`
                    : f.typ === 'janein' ? `<div><label class="radio-inline"><input type="radio" name="frage-${esc(f.name)}" value="ja"
                        ${a[f.name] === true ? 'checked' : ''}> ja</label><label class="radio-inline"><input type="radio"
                        name="frage-${esc(f.name)}" value="nein" ${a[f.name] === false ? 'checked' : ''}> nein</label></div>`
                    : f.typ === 'auswahl' ? `<select class="form-control"><option value=""></option>${f.optionen.map(o =>
                        `<option value="${esc(o)}" ${a[f.name] === o ? 'selected' : ''}>${esc(o)}</option>`).join('')}</select>`
                    : `<input class="form-control" value="${esc(a[f.name] || '')}">`}</div>`).join('')}</div>` : '');
            $f.find('select').each((i, el) => Suche.init(el));
        }

        /** Antworten auf die Rückfragen (null ohne Fragen). */
        antworten() {
            const $fragen = this.$el.find('.bt-fragen [data-frage]');

            if (!$fragen.length) {
                return null;
            }

            const a = {};

            $fragen.each((i, el) => {
                const typ = el.dataset.typ;
                const radio = $(el).find('input[type="radio"]:checked').val();

                a[el.dataset.frage] = typ === 'janein' ? (radio === undefined ? null : radio === 'ja')
                    : ($(el).find('select, input').first().val() || '').trim();
            });

            return a;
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
            this.erstellen(r => this.getRouter().navigate(`#BetreuungEditor/edit/${r.id}`, {trigger: true}));
        }

        /** Brief erzeugen und gleich per E-Mail senden (Plan 12): Anhang als PDF, Empfänger des Briefs vorgewählt. */
        actionAlsEmail() {
            const empfaenger = this.$el.find('[name="empfaenger"]').val();
            const ansicht = this.getParentView();
            const personId = this.betreuterId;

            this.erstellen(r => Versand.oeffnen(ansicht, {personId, dokument: {id: r.id, name: (r.name || 'Brief') + '.docx'},
                vorgewaehlt: empfaenger ? [empfaenger] : []}));
        }

        /** Brief erzeugen und als Fax senden (Plan 34): Mail-zu-Fax mit PDF, Empfänger des Briefs vorgewählt. */
        actionAlsFax() {
            const empfaenger = this.$el.find('[name="empfaenger"]').val();
            const ansicht = this.getParentView();
            const personId = this.betreuterId;

            this.erstellen(r => Versand.oeffnen(ansicht, {personId, fax: true, dokument: {id: r.id, name: (r.name || 'Brief') + '.docx'},
                vorgewaehlt: empfaenger ? [empfaenger] : []}));
        }

        erstellen(danach) {
            const $box = this.$el.find('.bt-brief');

            this.disableButton('erstellen');
            this.disableButton('alsEmail');
            this.disableButton('alsFax');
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
                antworten: this.antworten() || undefined,
                profilId: $box.find('[name="profilId"]').val() || undefined,
            }).then(r => {
                Espo.Ui.notify(false);
                this.close();
                danach(r);
            }).catch(xhr => {
                Espo.Ui.notify(false);
                this.enableButton('erstellen');
            this.enableButton('alsEmail');
            this.enableButton('alsFax');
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
                stichtag: $box.find('[name="stichtag"]').val(), profilId: $box.find('[name="profilId"]').val(),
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
