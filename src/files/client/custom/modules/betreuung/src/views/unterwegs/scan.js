/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Dokument scannen in Unterwegs (Plan 27): Seite fotografieren, die erkannten Ecken des Blatts mit dem Finger
 * nachziehen, Schwarzweiß/Graustufen/Farbe wählen, „Seite übernehmen“ entzerrt die Seite; mehrere Seiten werden ein PDF
 * im paperless-Posteingang (mit der Person als Tag), ohne paperless ein Dokument in der Akte.
 */
define('betreuung:views/unterwegs/scan', ['views/modal', 'betreuung:scanner'], function (ModalView, Scanner) {

    const AUFNAHME_LANG = 2400;
    const HOECHSTENS_MB = 40;

    return class extends ModalView {

        className = 'dialog dialog-record'

        templateContent = `
            <style>.bt-sc-flaeche { position: relative; touch-action: none; user-select: none; }
                .bt-sc-flaeche canvas { width: 100%; height: auto; display: block; border-radius: 6px; }
                .bt-sc-flaeche svg { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; }
                .bt-sc-flaeche polygon { fill: color-mix(in srgb, var(--brand-primary) 15%, transparent); stroke: var(--brand-primary); stroke-width: 2; }
                .bt-sc-griff { position: absolute; width: 36px; height: 36px; margin: -18px 0 0 -18px; border-radius: 50%;
                    background: color-mix(in srgb, var(--brand-primary) 35%, transparent); border: 3px solid var(--brand-primary); cursor: grab; touch-action: none; }
                .bt-sc-seiten { display: flex; flex-wrap: wrap; gap: 10px; margin: 12px 0; }
                .bt-sc-seite { position: relative; width: 96px; } .bt-sc-seite img { width: 96px; border: 1px solid var(--default-border-color); border-radius: 4px; }
                .bt-sc-seite button { position: absolute; top: 2px; right: 2px; padding: 0 6px; }
                .bt-sc-knoepfe { display: flex; flex-wrap: wrap; gap: 8px; margin: 10px 0; }</style>
            <div class="bt-sc">
                <div class="bt-sc-aufnahme">
                    <label class="btn btn-primary btn-lg" style="font-weight: normal"><span class="fas fa-camera"></span>
                        <span class="bt-sc-aufnahme-text">Seite fotografieren</span>
                        <input type="file" accept="image/*" capture="environment" style="display: none"></label>
                    <div class="text-muted small" style="margin-top: 6px">Blatt auf dunklen Untergrund legen, von oben fotografieren.</div>
                </div>
                <div class="bt-sc-bearbeiten hidden">
                    <div class="bt-sc-flaeche"><canvas></canvas><svg><polygon/></svg>
                        ${[0, 1, 2, 3].map(i => `<div class="bt-sc-griff" data-ecke="${i}"></div>`).join('')}</div>
                    <div class="bt-sc-knoepfe">
                        <div class="btn-group">${[['sw', 'Schwarzweiß'], ['grau', 'Graustufen'], ['farbe', 'Farbe']].map(([w, l], i) =>
                            `<button type="button" class="btn btn-default${i ? '' : ' active'}" data-modus="${w}">${l}</button>`).join('')}</div>
                        <button type="button" class="btn btn-primary" data-name="uebernehmen"><span class="fas fa-check"></span> Seite übernehmen</button>
                        <button type="button" class="btn btn-default" data-name="verwerfen">Verwerfen</button>
                    </div>
                    <div class="text-muted small">Die Ecken lassen sich mit dem Finger verschieben.</div>
                </div>
                <div class="bt-sc-seiten"></div>
                <div class="form-group"><label class="control-label">Bezeichnung (optional)</label>
                    <input class="form-control" name="titel" maxlength="100" placeholder="z. B. Brief der Krankenkasse"></div>
            </div>`

        setup() {
            this.headerText = 'Dokument scannen – ' + this.options.person.name;
            this.buttonList = [{name: 'ablegen', label: 'Ablegen', style: 'primary', disabled: true}, {name: 'cancel', label: 'Abbrechen'}];
            this.seiten = [];
            this.modus = 'sw';
        }

        afterRender() {
            this.$el.find('.bt-sc-aufnahme input').on('change', e => e.currentTarget.files[0] && this.aufnehmen(e.currentTarget.files[0]));
            this.$el.find('[data-modus]').on('click', e => {
                this.modus = e.currentTarget.dataset.modus;
                this.$el.find('[data-modus]').removeClass('active').filter(e.currentTarget).addClass('active');
            });
            this.$el.find('[data-name="uebernehmen"]').on('click', () => this.uebernehmen());
            this.$el.find('[data-name="verwerfen"]').on('click', () => this.bearbeiten(false));
            this.$el.find('.bt-sc-seiten').on('click', '[data-weg]', e => {
                this.seiten.splice(+e.currentTarget.dataset.weg, 1);
                this.zeigeSeiten();
            });
            this.griffe();
        }

        bearbeiten(an) {
            this.$el.find('.bt-sc-bearbeiten').toggleClass('hidden', !an);
            this.$el.find('.bt-sc-aufnahme').toggleClass('hidden', an);
            this.$el.find('.bt-sc-aufnahme input').val('');
        }

        async aufnehmen(datei) {
            Espo.Ui.notify('Bild wird geladen …');

            try {
                const bild = await createImageBitmap(datei, {imageOrientation: 'from-image'});
                const faktor = Math.min(1, AUFNAHME_LANG / Math.max(bild.width, bild.height));
                const leinwand = this.$el.find('.bt-sc-flaeche canvas').get(0);

                leinwand.width = Math.round(bild.width * faktor);
                leinwand.height = Math.round(bild.height * faktor);
                leinwand.getContext('2d').drawImage(bild, 0, 0, leinwand.width, leinwand.height);
                this.leinwand = leinwand;
                this.bearbeiten(true);
                Espo.Ui.notify(this.cv ? 'Blatt wird gesucht …' : 'Scanner wird geladen …');
                this.cv ??= await Scanner.laden();
                this.ecken = Scanner.ecken(this.cv, leinwand);
                this.zeigeEcken();
                Espo.Ui.notify(false);
            } catch (e) {
                Espo.Ui.notify(false);
                Espo.Ui.error(e.message || 'Das Bild konnte nicht verarbeitet werden.');
                this.bearbeiten(false);
            }
        }

        /** Griffe und Umriss an die Ecken setzen (Bild- in Anzeigekoordinaten). */
        zeigeEcken() {
            const l = this.leinwand;
            const s = l.clientWidth / l.width;

            this.$el.find('.bt-sc-griff').each((i, g) => {
                g.style.left = (this.ecken[i].x * s) + 'px';
                g.style.top = (this.ecken[i].y * s) + 'px';
            });
            this.$el.find('.bt-sc-flaeche polygon').attr('points', this.ecken.map(p => `${p.x * s},${p.y * s}`).join(' '));
        }

        /** Ecken mit Finger oder Maus verschieben. */
        griffe() {
            this.$el.find('.bt-sc-griff').on('pointerdown', e => {
                const griff = e.currentTarget;
                const i = +griff.dataset.ecke;

                griff.setPointerCapture(e.pointerId);
                // die Ecke bleibt dort, wo sie gegriffen wurde, statt unter den Finger zu springen
                const start = {x: e.clientX, y: e.clientY, ecke: {...this.ecken[i]}};
                const bewegen = ev => {
                    const s = this.leinwand.width / this.leinwand.getBoundingClientRect().width;

                    this.ecken[i] = {x: Math.min(Math.max(0, start.ecke.x + (ev.clientX - start.x) * s), this.leinwand.width),
                        y: Math.min(Math.max(0, start.ecke.y + (ev.clientY - start.y) * s), this.leinwand.height)};
                    this.zeigeEcken();
                };
                griff.addEventListener('pointermove', bewegen);
                griff.addEventListener('pointerup', () => griff.removeEventListener('pointermove', bewegen), {once: true});
            });
        }

        uebernehmen() {
            const seite = Scanner.entzerren(this.cv, this.leinwand, this.ecken, this.modus);
            const daten = seite.toDataURL('image/jpeg', 0.82);

            this.seiten.push(daten);
            this.zeigeSeiten();
            this.bearbeiten(false);
        }

        zeigeSeiten() {
            this.$el.find('.bt-sc-seiten').html(this.seiten.map((s, i) => `<div class="bt-sc-seite"><img src="${s}" alt="Seite ${i + 1}">
                <button type="button" class="btn btn-default btn-xs" data-weg="${i}" title="Seite entfernen">×</button>
                <div class="small text-muted text-center">Seite ${i + 1}</div></div>`).join(''));
            this.$el.find('.bt-sc-aufnahme-text').text(this.seiten.length ? 'Weitere Seite fotografieren' : 'Seite fotografieren');
            this.seiten.length ? this.enableButton('ablegen') : this.disableButton('ablegen');
        }

        actionAblegen() {
            const seiten = this.seiten.map(s => s.split(',')[1]);
            const mb = seiten.reduce((n, s) => n + s.length, 0) / 1024 / 1024;

            if (mb > HOECHSTENS_MB) {
                Espo.Ui.error(`Zusammen zu groß (${Math.round(mb)} MB) – bitte in zwei Scans aufteilen.`);

                return;
            }

            this.disableButton('ablegen');
            Espo.Ui.notify('Wird abgelegt …');
            Espo.Ajax.postRequest(`Betreuung/unterwegs/person/${this.options.person.id}/scan`,
                {seiten, titel: (this.$el.find('[name="titel"]').val() || '').trim()}).then(r => {
                Espo.Ui.notify(false);
                Espo.Ui.success(r.ziel === 'paperless'
                    ? `${seiten.length} Seite${seiten.length === 1 ? '' : 'n'} im Posteingang – paperless erkennt den Text`
                    : `${seiten.length} Seite${seiten.length === 1 ? '' : 'n'} als Dokument in der Akte abgelegt`);
                this.close();
            }).catch(() => {
                Espo.Ui.notify(false);
                this.enableButton('ablegen');
            });
        }
    };
});
