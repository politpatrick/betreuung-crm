<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Brief;

use Espo\Core\ORM\Repository\Option\SaveOption;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use stdClass;
use ZipArchive;

/**
 * Rückfragen vor dem Brief (Plan 2c.5): Fragen einer Briefvorlage aus dem Feld „Rückfragen“ (je Zeile
 * „name | Frage | Typ“, Typ text, datum, janein oder „auswahl: A, B“) und aus {{frage.name}} in der Word-Datei (Text).
 * Die Antworten werden zu Platzhaltern {{frage.name}} (Datum deutsch, ja/nein) und je Person und Vorlage gemerkt.
 */
class Rueckfragen
{
    private const TYPEN = ['text', 'datum', 'janein', 'auswahl'];

    public function __construct(private EntityManager $entityManager) {}

    /**
     * @return list<array{name: string, label: string, typ: string, optionen: list<string>}>
     */
    public function fragen(Entity $vorlage): array
    {
        $fragen = [];

        foreach (preg_split('/\R/u', (string) $vorlage->get('rueckfragen')) ?: [] as $zeile) {
            $teile = array_map('trim', explode('|', $zeile));

            if (!preg_match('/^\w+$/u', $teile[0] ?? '')) {
                continue;
            }

            [$typ, $optionen] = array_pad(array_map('trim', explode(':', $teile[2] ?? 'text', 2)), 2, '');
            $typ = in_array(mb_strtolower($typ), self::TYPEN, true) ? mb_strtolower($typ) : 'text';
            $fragen[$teile[0]] = ['name' => $teile[0], 'label' => ($teile[1] ?? '') ?: $this->label($teile[0]), 'typ' => $typ,
                'optionen' => $typ === 'auswahl' ? array_values(array_filter(array_map('trim', explode(',', $optionen)))) : []];
        }

        foreach ($this->ausDatei($vorlage) as $name) {
            $fragen[$name] ??= ['name' => $name, 'label' => $this->label($name), 'typ' => 'text', 'optionen' => []];
        }

        return array_values($fragen);
    }

    /** @return array<string, mixed> zuletzt gegebene Antworten dieser Person für diese Vorlage */
    public function gemerkt(Entity $person, string $vorlageId): array
    {
        return (array) (((array) $person->get('briefAntworten'))[$vorlageId] ?? []);
    }

    /**
     * Platzhalter frage.* aus den Antworten; die Antworten werden an der Person gemerkt.
     *
     * @return array<string, string>
     */
    public function werte(Entity $vorlage, Entity $person, ?stdClass $antworten): array
    {
        $werte = [];
        $gemerkt = [];

        foreach ($this->fragen($vorlage) as $f) {
            $a = $antworten?->{$f['name']} ?? null;
            $gemerkt[$f['name']] = $a;
            $werte['frage.' . $f['name']] = match (true) {
                $f['typ'] === 'janein' => $a === null || $a === '' ? '' : ($a && $a !== 'nein' ? 'ja' : 'nein'),
                $f['typ'] === 'datum' && is_string($a) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $a) => date('d.m.Y', strtotime($a)),
                default => trim((string) $a),
            };
        }

        if ($antworten !== null) {
            $alle = (array) $person->get('briefAntworten');
            $alle[$vorlage->getId()] = (object) $gemerkt;
            // nur das Merkfeld: ohne Hooks und Stream, die Akte gilt dadurch nicht als bearbeitet
            $this->entityManager->saveEntity($person->set('briefAntworten', (object) $alle), [SaveOption::SKIP_HOOKS => true,
                SaveOption::SILENT => true]);
        }

        return $werte;
    }

    /** @return list<string> Namen aus {{frage.name}} in Text, Kopf- und Fußzeilen der Word-Datei */
    private function ausDatei(Entity $vorlage): array
    {
        $datei = $vorlage->get('dateiId') ? $this->entityManager->getEntityById('Attachment', $vorlage->get('dateiId')) : null;
        $inhalt = $datei ? $this->entityManager->getRDBRepository('Attachment')->getContents($datei) : '';

        if ($inhalt === '') {
            return [];
        }

        $tmp = tempnam(sys_get_temp_dir(), 'rf');
        file_put_contents($tmp, $inhalt);
        $zip = new ZipArchive();
        $text = '';

        if ($zip->open($tmp) === true) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                preg_match('#^word/(document|header\d*|footer\d*)\.xml$#', $name) && $text .= strip_tags((string) $zip->getFromIndex($i)) . ' ';
            }

            $zip->close();
        }

        unlink($tmp);
        preg_match_all('/\{\{\s*frage\.(\w+)\s*\}\}|\{\{#(?:wenn|wennnicht)\s+frage\.(\w+)/u', $text, $m);

        return array_values(array_unique(array_filter([...$m[1], ...$m[2]])));
    }

    private function label(string $name): string
    {
        $woerter = explode(' ', (string) preg_replace('/(?<=[a-zäöüß])(?=[A-ZÄÖÜ])|_/u', ' ', $name));

        return trim(ucfirst($woerter[0]) . ' ' . implode(' ', array_map(fn ($w) => ucfirst($w), array_slice($woerter, 1))));
    }
}
