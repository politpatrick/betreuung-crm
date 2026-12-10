/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Anschrift in Google Maps oder Apple Karten öffnen: zwei kleine Links unter Anschriften (Adressfelder, Ort eines
 * Termins, Unterwegs). Die Adresse geht erst beim Klick an den Kartendienst. Karten.anhaengen(view) in afterRender
 * eines Adressfelds; Karten.html(text) für eigene Masken.
 */
define('betreuung:karten', [], function () {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);

    /** Mehrzeilige oder einzelne Teile → eine Zeile „Straße, PLZ Ort, Land“. */
    const zeile = (...teile) => teile.flatMap(t => String(t ?? '').split('\n')).map(t => t.trim()).filter(Boolean).join(', ');

    const links = adresse => {
        const q = encodeURIComponent(adresse);

        return {google: `https://www.google.com/maps/search/?api=1&query=${q}`, apple: `https://maps.apple.com/?q=${q}`};
    };

    const html = (adresse, knoepfe = false) => {
        const a = zeile(adresse);

        if (!a) {
            return '';
        }

        const l = links(a);
        const link = (href, icon, text) => knoepfe
            ? `<a class="btn btn-default" href="${esc(href)}" target="_blank" rel="noopener noreferrer"><span class="fas fa-${icon}"></span> ${text}</a>`
            : `<a href="${esc(href)}" target="_blank" rel="noopener noreferrer" style="display: inline"><span class="fas fa-${icon} fa-sm"></span>
                ${text}</a>`;

        return knoepfe ? `${link(l.google, 'map-location-dot', 'Google Maps')} ${link(l.apple, 'map', 'Apple Karten')}`
            : `<div class="bt-karten" style="display: block; font-size: 85%; margin-top: 2px">${link(l.google, 'map-location-dot', 'Google Maps')} · ${link(l.apple, 'map', 'Apple Karten')}</div>`;
    };

    return {
        zeile,
        links,
        html,

        /** Adressfeld (views/fields/address und Ableitungen) in der Detailansicht. */
        anhaengen(view) {
            if (view.mode !== view.MODE_DETAIL) {
                return;
            }

            const m = view.model;
            const ort = [m.get(view.postalCodeField), m.get(view.cityField)].filter(Boolean).join(' ');

            view.$el.find('.bt-karten').remove();
            view.$el.append(html(zeile(m.get(view.streetField), ort, m.get(view.countryField))));
        },
    };
});
