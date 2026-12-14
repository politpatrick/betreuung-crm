/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Funktionen aus dem „…“-Menü sichtbar einbinden (Wunsch des Nutzers): Gruppen nach Zweck als beschriftete Knöpfe
 * neben „Bearbeiten“, Panel-Aktionen als Knopf im Kopf ihres Panels. Die Originaleinträge bleiben unsichtbar im
 * „…“-Menü und werden beim Klick ausgelöst – Rechte, Sichtbarkeitsregeln und Aktionen von EspoCRM bleiben unverändert.
 * Panels laden teils später; ein Beobachter ergänzt ihre Knöpfe, sobald der Kopf da ist. Eingehängt über
 * lib/aktionsleiste-start.js.
 */
define('betreuung:aktionsleiste', ['betreuung:aktionsleiste-plan'], function (Plan) {

    const esc = s => $('<div>').text(s ?? '').html();
    const original = (view, name) => view.$el.find(`.detail-button-container .dropdown-menu a[data-name="${name}"]`).first();
    // Echter Klick: EspoCRM liest Eigenschaften des Ereignisses (ctrlKey …), die ein jQuery-trigger nicht hat
    const ausloesen = (view, name) => { const a = original(view, name).get(0); a && a.click(); };
    const text = $a => $a.find('.item-text').text().trim() || $a.text().trim();
    const icon = ($a, eigenes) => eigenes ? `<span class="${esc(eigenes)}"></span>` : ($a.find('.item-icon').prop('outerHTML') || '');

    const panelsEinrichten = (view, plan) => {
        for (const p of plan.panels) {
            const $kopf = view.$el.find(`.panel[data-name="${p.panel}"] > .panel-heading .panel-actions-container`).first();

            if (!$kopf.length || $kopf.find(`[data-bt-aktion="${p.name}"]`).length) {
                continue;
            }

            const $a = original(view, p.name);
            const $knopf = $(`<button type="button" class="btn btn-default btn-sm bt-panel-aktion" data-bt-aktion="${esc(p.name)}">
                ${icon($a, p.icon)} <span>${esc(p.label || text($a))}</span></button>`);

            $knopf.on('click', e => (e.preventDefault(), ausloesen(view, p.name)));
            $kopf.prepend($knopf);
        }
    };

    const leiste = {
        einrichten(view) {
            const konfig = view.getMetadata().get(['clientDefs', view.entityType || view.scope, 'aktionen']);

            if (!konfig || !view.$el || view.isRemoved()) {
                return;
            }

            const $menue = view.$el.find('.detail-button-container .dropdown-menu').first();
            const sichtbar = $menue.find('li:not(.hidden) > a[data-name]').get().map(a => a.dataset.name);
            const plan = Plan.plan(konfig, sichtbar);

            view.$el.find('.detail-button-container .bt-aktion-gruppe').remove();
            $menue.find('li.bt-verschoben').removeClass('bt-verschoben');
            plan.verschoben.forEach(n => original(view, n).closest('li').addClass('bt-verschoben'));

            // Trennlinien, die nach dem Verschieben am Rand oder doppelt stehen, ausblenden
            const $sichtbar = $menue.children('li:not(.bt-verschoben):not(.hidden)');
            $menue.children('li.divider').removeClass('bt-verschoben');
            $sichtbar.each((i, li) => {
                const $li = $(li);
                const naechstes = $sichtbar.get(i + 1);
                $li.hasClass('divider') && (i === 0 || !naechstes || $(naechstes).hasClass('divider')) && $li.addClass('bt-verschoben');
            });

            const $nach = view.$el.find('.detail-button-container .actions-btn-group').first();

            plan.gruppen.slice().reverse().forEach(g => {
                if (g.einzeln) {
                    const $a = original(view, g.namen[0]);
                    const $g = $(`<div class="btn-group bt-aktion-gruppe"><button type="button" class="btn btn-default">
                        ${icon($a, g.icon)} <span>${esc(text($a))}</span></button></div>`);

                    $g.find('button').on('click', () => ausloesen(view, g.namen[0]));
                    $nach.after($g);

                    return;
                }

                const $g = $(`<div class="btn-group bt-aktion-gruppe">
                    <button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown" aria-haspopup="true">
                        ${g.icon ? `<span class="${esc(g.icon)}"></span> ` : ''}<span>${esc(g.label)}</span> <span class="caret"></span></button>
                    <ul class="dropdown-menu pull-left"></ul></div>`);

                g.namen.forEach(n => {
                    const $a = original(view, n);
                    const $li = $(`<li><a role="button" tabindex="0">${icon($a)}<span class="item-text">${esc(text($a))}</span></a></li>`);

                    $li.find('a').on('click keydown', e => {
                        if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') {
                            return;
                        }

                        e.preventDefault();
                        ausloesen(view, n);
                    });
                    $g.find('ul').append($li);
                });
                $nach.after($g);
            });

            panelsEinrichten(view, plan);

            // Sichtbarkeit der Originale hängt am Datensatz (z. B. „Zur Löschung freigeben“) – nach Änderungen neu verteilen
            if (!view.btAktionsHorcher && view.model) {
                let t;

                view.btAktionsHorcher = true;
                view.listenTo(view.model, 'sync change', () => {
                    clearTimeout(t);
                    t = setTimeout(() => !view.isRemoved() && leiste.einrichten(view), 50);
                });
            }

            if (plan.panels.length && !view.btAktionsBeobachter && window.MutationObserver) {
                let warte;

                view.btAktionsBeobachter = new MutationObserver(() => {
                    clearTimeout(warte);
                    warte = setTimeout(() => !view.isRemoved() && panelsEinrichten(view, plan), 80);
                });
                view.btAktionsBeobachter.observe(view.$el.get(0), {childList: true, subtree: true});
                view.once('remove', () => view.btAktionsBeobachter && view.btAktionsBeobachter.disconnect());
            }
        },
    };

    return leiste;
});
