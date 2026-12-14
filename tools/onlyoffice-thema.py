#!/usr/bin/env python3
# Farbthema „Betreuung“ für die ONLYOFFICE-Editoren (hell und dunkel) nach der Designvorgabe des CRM (thema.css):
# Grund #f5f5f7, Text #1d1d1f, ein Blau #0071e3, Links #0066cc, Haarlinien #d2d2d7.
# Ein eigenes Thema braucht nur die abweichenden Farben: die übrigen Werte liefert ONLYOFFICE über :root (klassisch hell)
# bzw. .theme-type-dark (klassisch dunkel), die es jedem eigenen Thema seines Typs mitgibt. Werte der „modernen“ Themen
# (theme-white/-night) taugen nicht als Grundlage – deren Aufbau hängt an einem eigenen Symbolsatz.
# Ergebnis: tools/dienste/onlyoffice/betreuung-{hell,dunkel}.json (auf dem Mac zusätzlich nach
# ~/Betreuung-Dienste/onlyoffice-thema kopiert), im Container eingehängt in web-apps/apps/common/main/resources/themes/
# (compose.yaml). Im Editor einmal unter Anzeigen → Thema der Benutzeroberfläche wählen; die Wahl bleibt im Browser.
#   python3 tools/onlyoffice-thema.py
# SPDX-License-Identifier: AGPL-3.0-or-later
import json
import pathlib

# Je Thema eine Datei: der Document Server liefert unter /themes.json den Inhalt jeder Datei des Ordners als einen Eintrag
# aus – mehrere Themen in einer Datei kämen verschachtelt an und würden übergangen.
ZIEL = pathlib.Path(__file__).resolve().parent / 'dienste' / 'onlyoffice'
ARTEN = ['document', 'spreadsheet', 'presentation', 'pdf', 'visio']

BLAU, BLAU_HOVER, BLAU_GEDRUECKT = '#0071e3', '#0062c4', '#0055b3'

HELL = {
    **{f'toolbar-header-{a}': '#f5f5f7' for a in ARTEN},
    # Symbole und Schrift auf der Kopfleiste: dort sonst weiß (gedacht für farbige Kopfleisten)
    **{f'text-toolbar-header-on-background-{a}': '#1d1d1f' for a in ARTEN},
    'button-header-normal-icon-offset-x': '0', 'button-header-active-icon-offset-x': '0',   # dunkle statt weiße Symbole
    **{f'highlight-header-tab-underline-{a}': BLAU for a in ARTEN},
    **{f'highlight-toolbar-tab-underline-{a}': BLAU for a in ARTEN},
    'background-normal': '#ffffff', 'background-toolbar': '#ffffff', 'background-toolbar-tab': '#ffffff',
    'background-statusbar': '#f5f5f7', 'background-toolbar-additional': '#f5f5f7', 'background-pane': '#f5f5f7',
    'background-pane-additional': '#f5f5f7',
    'background-primary-dialog-button': BLAU, 'background-accent-button': BLAU,
    'highlight-primary-dialog-button-hover': BLAU_HOVER, 'highlight-primary-dialog-button-pressed': BLAU_GEDRUECKT,
    'highlight-button-hover': '#e8e8ed', 'highlight-button-pressed': '#d2d2d7', 'highlight-button-pressed-hover': '#d2d2d7',
    'highlight-text-select': BLAU,
    'border-toolbar': '#d2d2d7', 'border-divider': '#d2d2d7', 'border-regular-control': '#d2d2d7',
    'border-preview-select': BLAU, 'border-control-focus': BLAU, 'border-button-pressed-focus': BLAU_HOVER,
    'text-normal': '#1d1d1f', 'text-normal-pressed': '#1d1d1f', 'text-secondary': '#6e6e73', 'text-tertiary': '#86868b',
    'text-toolbar-header': '#1d1d1f', 'text-alt-key-hint': '#1d1d1f',
    'text-link': '#0066cc', 'text-link-hover': '#0055b3', 'text-link-active': '#0055b3', 'text-link-visited': '#0066cc',
    'icon-normal': '#1d1d1f', 'icon-normal-pressed': '#1d1d1f', 'icon-toolbar-header': '#1d1d1f', 'icon-gray-primary': '#1d1d1f',
    'icon-blue-primary': BLAU,
    'canvas-background': '#f5f5f7',
}

DUNKEL = {
    **{f'toolbar-header-{a}': '#1d1d1f' for a in ARTEN},
    **{f'highlight-header-tab-underline-{a}': '#2997ff' for a in ARTEN},
    **{f'highlight-toolbar-tab-underline-{a}': '#2997ff' for a in ARTEN},
    'background-normal': '#1d1d1f', 'background-toolbar': '#1d1d1f', 'background-toolbar-tab': '#1d1d1f',
    'background-statusbar': '#1d1d1f', 'background-toolbar-additional': '#1d1d1f', 'background-pane': '#000000',
    'background-pane-additional': '#000000',
    'background-primary-dialog-button': BLAU, 'background-accent-button': BLAU,
    'highlight-primary-dialog-button-hover': BLAU_HOVER, 'highlight-primary-dialog-button-pressed': BLAU_GEDRUECKT,
    'highlight-text-select': BLAU,
    'border-toolbar': '#424245', 'border-divider': '#424245', 'border-regular-control': '#424245',
    'border-preview-select': BLAU, 'border-control-focus': BLAU, 'border-button-pressed-focus': BLAU_HOVER,
    'text-normal': '#f5f5f7', 'text-normal-pressed': '#f5f5f7', 'text-secondary': '#a1a1a6', 'text-tertiary': '#86868b',
    'text-toolbar-header': '#f5f5f7',
    'text-link': '#2997ff', 'text-link-hover': '#5cb0ff', 'text-link-active': '#5cb0ff', 'text-link-visited': '#2997ff',
    'icon-normal': '#f5f5f7', 'icon-normal-pressed': '#f5f5f7', 'icon-toolbar-header': '#f5f5f7',
    'icon-blue-primary': '#2997ff',
    'canvas-background': '#000000',
}


def main() -> None:
    themen = [{'id': tid, 'name': name, 'l10n': {'de': name}, 'type': typ, 'colors': farben}
              for tid, name, typ, farben in [('theme-betreuung-hell', 'Betreuung hell', 'light', HELL),
                                              ('theme-betreuung-dunkel', 'Betreuung dunkel', 'dark', DUNKEL)]]

    ZIEL.mkdir(parents=True, exist_ok=True)
    # Auf dem Mac sieht der Container nur ~/Betreuung-Dienste (install-dienste-macos.sh) – dort die Kopie auffrischen
    kopie = pathlib.Path.home() / 'Betreuung-Dienste' / 'onlyoffice-thema'

    for thema in themen:
        name = thema['id'].removeprefix('theme-') + '.json'
        inhalt = json.dumps(thema, ensure_ascii=False, indent=1) + '\n'
        (ZIEL / name).write_text(inhalt, encoding='utf-8')
        print(f'tools/dienste/onlyoffice/{name}: {len(thema["colors"])} Farben')

        if kopie.is_dir():
            (kopie / name).write_text(inhalt, encoding='utf-8')

    if kopie.is_dir():
        print(f'kopiert nach {kopie} – wirksam nach Neustart von ONLYOFFICE')


if __name__ == '__main__':
    main()
