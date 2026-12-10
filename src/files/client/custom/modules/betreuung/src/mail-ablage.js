/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Ablagefläche für E-Mails per Drag-and-Drop (Plan 35): .eml-Dateien (Apple Mail, Outlook für Mac, Thunderbird, Outlook
 * im Web „Herunterladen“) auf die Fläche ziehen; sie werden eingelesen und der Person bzw. dem Vorgang zugeordnet und
 * kommen danach mit dem Ablage-Job nach paperless. .msg (Outlook für Windows) lehnt der Server mit Hinweis ab.
 * MailAblage.einrichten(view, $flaeche, {betreuterId, vorgangId, nachher}).
 */
define('betreuung:mail-ablage', [], function () {

    const MAIL = /\.(eml|msg)$/i;
    const base64 = datei => new Promise((ok, fehler) => {
        const r = new FileReader();
        r.onload = () => ok(String(r.result).split(',')[1] || '');
        r.onerror = fehler;
        r.readAsDataURL(datei);
    });

    return {
        einrichten(view, $flaeche, ziel) {
            const traegtDateien = e => [...((e.originalEvent || e).dataTransfer?.types || [])].includes('Files');

            $flaeche.on('dragover', e => {
                if (traegtDateien(e)) {
                    e.preventDefault();
                    $flaeche.addClass('bt-mail-ziel');
                }
            }).on('dragleave drop', () => $flaeche.removeClass('bt-mail-ziel')).on('drop', async e => {
                const dateien = [...((e.originalEvent || e).dataTransfer?.files || [])].filter(f => MAIL.test(f.name));

                if (!dateien.length) {
                    return;
                }

                e.preventDefault();

                for (const datei of dateien) {
                    if (datei.size > 30 * 1024 * 1024) {
                        Espo.Ui.error(`„${datei.name}“ ist größer als 30 MB.`);
                        continue;
                    }

                    Espo.Ui.notify(`„${datei.name}“ wird abgelegt …`);

                    try {
                        const r = await Espo.Ajax.postRequest('Betreuung/email/ablegen', {name: datei.name, inhalt: await base64(datei),
                            betreuterId: ziel.betreuterId, vorgangId: ziel.vorgangId || null});
                        Espo.Ui.notify(false);
                        Espo.Ui.success(r.neu ? `„${r.name}“ abgelegt – in paperless in wenigen Minuten`
                            : `„${r.name}“ lag schon vor und ist jetzt dieser Akte zugeordnet`);
                    } catch (x) {
                        Espo.Ui.notify(false);
                    }
                }

                ziel.nachher && ziel.nachher();
            });

            if (!document.getElementById('bt-mail-ablage-stil')) {
                $('head').append(`<style id="bt-mail-ablage-stil">.bt-mail-ziel { outline: 2px dashed var(--brand-primary, #4a7ab5);
                    outline-offset: 4px; border-radius: 6px; }</style>`);
            }
        },
    };
});
