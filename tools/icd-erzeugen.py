#!/usr/bin/env python3
# Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
# Copyright (c) 2026 Patrick
# SPDX-License-Identifier: AGPL-3.0-or-later
"""
Suchliste der ICD-10-GM für die Diagnose-Auswahl erzeugen.

Quelle: ICD-10-GM Version 2026, Systematisches Verzeichnis, herausgegeben vom BfArM im Auftrag des BMG (maschinenlesbare
Fassung, als JSON aufbereitet im Projekt icf-icd-mcp, data/icd10gm.json). Die Texte bleiben unverändert; Titel von
Unterkodes, die die Klassifikation nur zusammen mit dem Obertitel liest („combined“), werden mit „: “ angehängt.

Aufruf: python3 tools/icd-erzeugen.py <pfad/zu/icd10gm.json>
Ergebnis: src/files/custom/Espo/Modules/Betreuung/Daten/icd10gm.json – [[kode, titel, einschlüsse], …] und meta.
"""
import json
import sys
from pathlib import Path

ZIEL = Path(__file__).resolve().parent.parent / 'src/files/custom/Espo/Modules/Betreuung/Daten/icd10gm.json'


def main(quelle: str) -> None:
    d = json.load(open(quelle, encoding='utf-8'))
    codes = d['codes']

    def titel(k: str) -> str:
        c = codes[k]
        p = c.get('parent')
        return titel(p) + ': ' + c['title'] if c.get('combined') and p in codes and codes[p]['kind'] == 'category' else c['title']

    def text(e) -> str:
        return e if isinstance(e, str) else e.get('text', '')

    liste = [[k, titel(k), ' | '.join(text(e) for e in c.get('inclusions', []))]
             for k, c in codes.items() if c['kind'] == 'category']
    meta = {'quelle': 'ICD-10-GM Version ' + d['meta']['version'] + ', Systematisches Verzeichnis, © WHO; deutsche Fassung '
            'herausgegeben vom BfArM im Auftrag des BMG', 'stand': d['meta']['date']}
    ZIEL.write_text(json.dumps({'meta': meta, 'kodes': liste}, ensure_ascii=False, separators=(',', ':')), encoding='utf-8')
    print(f'{len(liste)} Kodes → {ZIEL.name} ({ZIEL.stat().st_size // 1024} KB)')


if __name__ == '__main__':
    main(sys.argv[1])
