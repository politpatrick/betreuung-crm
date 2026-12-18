#!/usr/bin/env python3
# Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
# Copyright (c) 2026 Patrick
# SPDX-License-Identifier: AGPL-3.0-or-later
"""
Prüfsummen (MD5) aller früher ausgelieferten Fassungen der mitgelieferten Word-Vorlagen aus der Git-Historie nach
src/scripts/vorlagen-fruehere.json schreiben. Die Installation ersetzt eine vorhandene Vorlage nur, wenn sie einer
dieser Fassungen entspricht (also nicht von Hand geändert wurde). build.sh ruft das Skript vor jedem Bau auf.
"""
import hashlib
import json
import subprocess
from pathlib import Path

WURZEL = Path(__file__).resolve().parent.parent
ZIEL = WURZEL / 'src/scripts/vorlagen-fruehere.json'


def git(*args: str) -> bytes:
    return subprocess.run(['git', '-C', str(WURZEL), *args], check=True, capture_output=True).stdout


def main() -> None:
    # bekannte Einträge behalten (auch Fassungen, die nie einzeln committet wurden), nur ergänzen
    ergebnis = json.loads(ZIEL.read_text(encoding='utf-8')) if ZIEL.exists() else {}

    for datei in sorted((WURZEL / 'src/scripts').glob('*.docx')):
        pfad = datei.relative_to(WURZEL).as_posix()
        summen = ergebnis.get(datei.name, [])

        for commit in git('rev-list', 'HEAD', '--', pfad).decode().split():
            try:
                summe = hashlib.md5(git('show', f'{commit}:{pfad}')).hexdigest()
            except subprocess.CalledProcessError:
                continue  # in diesem Commit gelöscht
            summe in summen or summen.append(summe)

        # auch die gerade gebaute Fassung: sie wird mit diesem Paket ausgeliefert, auch wenn sie nie committet wird
        # (sonst gilt ein Zwischenstand beim Nutzer später als „selbst bearbeitet“ und wird nie mehr erneuert)
        aktuell = hashlib.md5(datei.read_bytes()).hexdigest()
        aktuell in summen or summen.append(aktuell)

        ergebnis[datei.name] = summen

    ZIEL.write_text(json.dumps(ergebnis, indent=4) + '\n', encoding='utf-8')


if __name__ == '__main__':
    main()
