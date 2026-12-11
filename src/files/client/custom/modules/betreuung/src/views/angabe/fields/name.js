/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Bezeichnung einer Angabe: Textfeld mit Trefferliste darunter (jedes Wort zählt, Pfeile, Enter, Escape). Diagnosen
 * kommen aus dem ICD-10-GM und tragen den Kode mit ein; Allergien und Hilfsmittel aus Grundliste und schon benutzten
 * Bezeichnungen. Freie Eingaben bleiben möglich.
 */
define('betreuung:views/angabe/fields/name', ['views/fields/varchar'], function (Varchar) {

    const esc = s => $('<div>').text(s ?? '').html();

    return class extends Varchar {

        afterRender() {
            super.afterRender();

            if (!this.isEditMode() || !this.$element || !this.$element.length) {
                return;
            }

            this.$element.attr('autocomplete', 'off').wrap('<div class="bt-such bt-angabe-such" style="position: relative"></div>');
            this.$liste = $('<ul class="dropdown-menu" style="width: 100%; max-height: 340px; overflow-y: auto"></ul>').insertAfter(this.$element);
            this.treffer = [];
            this.aktiv = -1;
            this.$element.on('input', () => {
                clearTimeout(this.warte);
                this.warte = setTimeout(() => this.suchen(), 200);
            });
            this.$element.on('keydown', e => this.taste(e));
            this.$element.on('blur', () => setTimeout(() => this.$liste.hide(), 150));
            // mousedown hält den Fokus im Feld (sonst schließt blur die Liste vor dem Klick)
            this.$liste.on('mousedown', e => e.preventDefault());
            this.$liste.on('click', 'li[data-i]', e => this.waehlen(Number(e.currentTarget.dataset.i)));
        }

        suchen() {
            const q = this.$element.val().trim();
            const art = this.model.get('art');

            if (q.length < 2 || !art) {
                this.$liste.hide();

                return;
            }

            Espo.Ajax.getRequest('Betreuung/angaben/vorschlaege', {art, q}).then(r => {
                if (this.$element.val().trim() !== q) {
                    return;
                }

                this.treffer = r.liste;
                this.aktiv = -1;
                this.$liste.html(r.liste.map((t, i) => `<li data-i="${i}"><a role="button" style="white-space: normal">
                    ${t.code ? `<strong>${esc(t.code)}</strong> ` : ''}${esc(t.name)}
                    ${t.hinweis ? `<div class="small text-muted">${esc(t.hinweis)}</div>` : ''}</a></li>`).join('')
                    + (r.liste.length ? '' : '<li class="small text-muted" style="padding: 3px 20px">keine Treffer – die Eingabe bleibt als freie Bezeichnung</li>')
                    + (r.quelle ? `<li class="small text-muted" style="padding: 3px 20px; border-top: 1px solid var(--default-border-color)">Quelle: ${esc(r.quelle)}</li>` : ''))
                    .show();
            }).catch(() => this.$liste.hide());
        }

        taste(e) {
            if (!this.$liste.is(':visible') || !this.treffer.length) {
                return;
            }

            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                this.aktiv = (this.aktiv + (e.key === 'ArrowDown' ? 1 : -1) + this.treffer.length) % this.treffer.length;
                this.$liste.children().removeClass('active').filter(`[data-i="${this.aktiv}"]`).addClass('active').get(0)?.scrollIntoView({block: 'nearest'});
            } else if (e.key === 'Enter' && this.aktiv >= 0) {
                e.preventDefault();
                this.waehlen(this.aktiv);
            } else if (e.key === 'Escape') {
                e.stopPropagation();
                this.$liste.hide();
            }
        }

        waehlen(i) {
            const t = this.treffer[i];

            this.$element.val(t.name);
            this.$liste.hide();
            this.model.set(t.code ? {name: t.name, code: t.code} : {name: t.name});
            this.trigger('change');
        }
    };
});
