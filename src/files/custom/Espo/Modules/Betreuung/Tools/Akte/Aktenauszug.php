<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Akte;

use Espo\Core\Acl;
use Espo\Core\Utils\Language;
use Espo\Core\Utils\Metadata;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Finanzen\Finanzblatt;
use Espo\Modules\Betreuung\Tools\Onlyoffice\OnlyofficeService;
use Espo\Modules\Betreuung\Tools\Stammblatt\Stammblatt;
use Espo\Modules\Betreuung\Tools\Zahlungen\Zahlungen;
use Espo\Modules\Betreuung\Tools\Ziele\Ziele;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use Espo\Tools\Layout\LayoutProvider;

/**
 * Akte drucken (Plan 2c.9): Aktenauszug der Person mit wählbaren Bereichen als HTML, über ONLYOFFICE als PDF-Dokument
 * (intern) bei der Person. Nur ausgefüllte Angaben; Werte wie in der Oberfläche (Auswahl übersetzt, Datum deutsch).
 */
class Aktenauszug
{
    public const BEREICHE = [
        'stammdaten' => 'Stammdaten und Betreuung',
        'stammblatt' => 'Stammblatt',
        'beteiligte' => 'Beteiligte (Rollen in der Akte)',
        'ziele' => 'Ziele und Maßnahmen',
        'finanzen' => 'Finanzen (Konten, Einnahmen und Ausgaben, Schulden, Verträge)',
        'vorgaenge' => 'Vorgänge und Aufgaben',
        'kontakte' => 'Persönliche Kontakte',
        'dokumente' => 'Dokumente',
    ];
    private const STIL = 'body{font-family:Arial,sans-serif;font-size:10pt;color:#222} h1{font-size:16pt;color:#1F4E79;margin:0 0 2pt}
        h2{font-size:12.5pt;color:#1F4E79;border-bottom:1px solid #1F4E79;margin:16pt 0 6pt} h3{font-size:10.5pt;margin:10pt 0 3pt}
        .klein{font-size:8.5pt;color:#555} table{border-collapse:collapse;width:100%;margin-bottom:6pt}
        td,th{border:1px solid #bbb;padding:2pt 4pt;vertical-align:top;font-size:9pt;text-align:left} th{background:#eee;width:32%}
        table.liste th{width:auto} ul{margin:2pt 0 4pt 14pt;padding:0}';

    public function __construct(
        private EntityManager $entityManager,
        private Metadata $metadata,
        private Language $language,
        private Acl $acl,
        private User $user,
        private LayoutProvider $layout,
        private Stammblatt $stammblatt,
        private Beteiligte $beteiligte,
        private Ziele $ziele,
        private Finanzblatt $finanzblatt,
        private Zahlungen $zahlungen,
        private OnlyofficeService $onlyoffice,
    ) {}

    /** @return array<string, string> */
    public function bereiche(): array
    {
        return self::BEREICHE;
    }

    /** @param list<string> $bereiche */
    public function html(Entity $p, array $bereiche, ?string $stichtag = null): string
    {
        $stichtag ??= date('Y-m-d');
        $teile = [];

        foreach (array_keys(self::BEREICHE) as $b) {
            if (in_array($b, $bereiche, true)) {
                $teile[] = '<h2>' . self::e(self::BEREICHE[$b]) . '</h2>' . ($this->{'teil' . ucfirst($b)}($p, $stichtag) ?: '<p class="klein">keine Angaben</p>');
            }
        }

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Aktenauszug</title><style>' . self::STIL . '</style></head><body>'
            . '<h1>Aktenauszug – ' . self::e((string) $p->get('name')) . '</h1>'
            . '<p class="klein">Akte ' . self::e((string) $p->get('aktennummer')) . ($p->get('aktenzeichen') ? ' · Az. ' . self::e((string) $p->get('aktenzeichen')) : '')
            . ' · Stand ' . date('d.m.Y', strtotime($stichtag)) . ' · erstellt von ' . self::e((string) $this->user->get('name')) . ' · vertraulich</p>'
            . implode('', $teile) . '</body></html>';
    }

    /**
     * Als PDF-Dokument (intern) bei der Person ablegen.
     *
     * @param list<string> $bereiche
     */
    public function erstellen(Entity $p, array $bereiche, ?string $stichtag = null): Entity
    {
        $html = $this->entityManager->createEntity('Attachment', ['name' => 'Aktenauszug.html', 'type' => 'text/html',
            'role' => 'Attachment', 'contents' => $this->html($p, $bereiche, $stichtag)]);

        try {
            $pdf = $this->onlyoffice->zuPdf($html);
        } finally {
            $this->entityManager->removeEntity($html);
        }

        $name = 'Aktenauszug – ' . $p->get('name') . ' – ' . date('d.m.Y');
        $att = $this->entityManager->createEntity('Attachment', ['name' => preg_replace('/[\/\\\\:*?"<>|]+/', '-', $name) . '.pdf',
            'type' => 'application/pdf', 'role' => 'Attachment', 'relatedType' => 'Document', 'field' => 'file', 'contents' => $pdf]);
        $doc = $this->entityManager->createEntity('Document', ['name' => $name, 'fileId' => $att->getId(), 'status' => 'Active',
            'betreuteIds' => [$p->getId()], 'richtung' => 'Intern', 'dokumentDatum' => date('Y-m-d'),
            'assignedUserId' => $this->user->getId(), 'teamsIds' => $p->getLinkMultipleIdList('teams')]);
        $this->entityManager->saveEntity($att->set('relatedId', $doc->getId()));

        return $doc;
    }

    private function teilStammdaten(Entity $p): string
    {
        $karten = [];

        foreach ($this->stammblatt->bereiche() as $b) {
            foreach ((array) ($b['angaben'] ?? []) as $k) {
                $karten = [...$karten, ...($k['felder'] ?? [])];
            }
        }

        $html = '';

        foreach ((array) json_decode((string) $this->layout->get('Betreuter', 'detail'), true) as $panel) {
            $zeilen = '';

            foreach ((array) ($panel['rows'] ?? []) as $reihe) {
                foreach ((array) $reihe as $zelle) {
                    $f = is_array($zelle) ? (string) ($zelle['name'] ?? '') : '';
                    $wert = $f !== '' && !in_array($f, $karten, true) ? $this->wert($p, $f) : '';
                    $wert !== '' && $zeilen .= '<tr><th>' . self::e($this->label($f)) . '</th><td>' . self::mehrzeilig($wert) . '</td></tr>';
                }
            }

            $zeilen !== '' && $html .= (($panel['label'] ?? '') !== '' ? '<h3>' . self::e($this->language->translateLabel((string) $panel['label'], 'labels', 'Betreuter')) . '</h3>' : '')
                . '<table>' . $zeilen . '</table>';
        }

        return $html;
    }

    private function teilStammblatt(Entity $p, string $stichtag): string
    {
        $html = '';
        $arten = (array) $this->metadata->get(['app', 'betreuungAngaben', 'arten']);

        foreach ($this->stammblatt->bereiche() as $b) {
            $teil = '';

            foreach ($this->stammblatt->zeilen($p->getId(), $b['name'], $stichtag) as $z) {
                $zeilen = '';

                foreach ($z['felder'] ?? [] as $f) {
                    $w = $this->wert($p, $f);
                    $w !== '' && $zeilen .= '<tr><th>' . self::e($this->label($f)) . '</th><td>' . self::mehrzeilig($w) . '</td></tr>';
                }

                foreach ($z['angaben'] ?? [] as $art => $liste) {
                    $liste && $zeilen .= '<tr><th>' . self::e($arten[$art]['label'] ?? $art) . '</th><td><ul>'
                        . implode('', array_map(fn ($a) => '<li>' . self::e($a['anzeige']) . '</li>', $liste)) . '</ul></td></tr>';
                }

                foreach (['istStand' => 'Ist-Stand', 'ressourcen' => 'Ressourcen / Selbstständigkeit', 'wunsch' => 'Wunsch der Person'] as $f => $l) {
                    trim((string) $z[$f]) !== '' && $zeilen .= '<tr><th>' . $l . '</th><td>' . self::mehrzeilig($z[$f]) . '</td></tr>';
                }

                $z['ziele'] && $zeilen .= '<tr><th>Ziele</th><td><ul>' . implode('', array_map(fn ($g) => '<li>' . self::e($g['name'] . ' – ' . $g['stand']) . '</li>', $z['ziele'])) . '</ul></td></tr>';
                $z['beteiligte'] && $zeilen .= '<tr><th>Beteiligte</th><td>' . self::e(implode('; ', array_column($z['beteiligte'], 'anzeige'))) . '</td></tr>';
                $zeilen !== '' && $teil .= '<h3>' . self::e($z['merkmal']) . '</h3><table>' . $zeilen . '</table>';
            }

            $teil !== '' && $html .= '<h3 style="color:#1F4E79">' . self::e($b['label']) . '</h3>' . $teil;
        }

        return $html;
    }

    private function teilBeteiligte(Entity $p, string $stichtag): string
    {
        $d = fn (?string $x) => $x ? date('d.m.Y', strtotime($x)) : '';
        $zeilen = array_map(fn ($z) => [Beteiligte::anzeige($z), $z['name'] . ($z['aktiv'] ? '' : ' (beendet)'), trim($z['telefon'] . ' ' . $z['email']),
            $z['aktenzeichen'], trim(($z['seit'] ? 'seit ' . $d($z['seit']) : '') . ($z['bis'] ? ' bis ' . $d($z['bis']) : ''))], $this->beteiligte->liste($p->getId(), $stichtag));

        return $this->tabelle(['Rolle', 'Name', 'Telefon / E-Mail', 'Aktenzeichen', 'Zeitraum'], $zeilen);
    }

    private function teilZiele(Entity $p, string $stichtag): string
    {
        $w = $this->ziele->platzhalter($p, null, $stichtag);
        $tab = $this->tabelle(['Ziel', 'Bereich', 'bis wann', 'Stand', 'Begründung'],
            array_map(fn ($z) => [$z['name'], $z['bereich'], $z['zielDatum'], $z['stand'] . ($z['standAm'] ? ' am ' . $z['standAm'] : ''), $z['begruendung']], $w['ziele']));

        return $tab . ($w['ziele.massnahmen'] !== '' ? '<h3>Maßnahmen je Ziel</h3><p>' . self::mehrzeilig($w['ziele.massnahmen']) . '</p>' : '');
    }

    private function teilFinanzen(Entity $p, string $stichtag): string
    {
        $w = $this->finanzblatt->platzhalter($p, $stichtag);
        $voll = fn (array $liste) => array_values(array_filter($liste, fn ($z) => implode('', $z) !== ''));
        $b7a = array_values(array_filter($w['b7a'], fn ($z) => $z['einnahme'] !== '' || $z['ausgabe'] !== ''));
        $l = $this->zahlungen->laufend($p->getId(), $stichtag);
        $euro = fn (float $b) => number_format($b, 2, ',', '.');
        $zahl = fn (array $z, string $art) => [$art, $z['bezeichnung'], $z['partner'], $euro((float) $z['betrag']) . ' € ' . $z['turnus'], $euro((float) $z['monatlich'])];
        $laufend = [...array_map(fn ($z) => $zahl($z, 'Einnahme'), $l['einnahmen']), ...array_map(fn ($z) => $zahl($z, 'Ausgabe'), $l['ausgaben'])];

        return ($voll($w['b7']) ? '<h3>Konten und Vermögen</h3>' . $this->tabelle(['Vermögenswert', 'Art', 'Institut', 'Nummer', 'Stand', 'Zugriff'],
                array_map(fn ($z) => [$z['name'], $z['art'], $z['institut'], $z['nummer'], $z['stand'], $z['zugriff']], $voll($w['b7']))) : '')
            . ($laufend ? '<h3>Laufende Zahlungen</h3>' . $this->tabelle(['Art', 'Zahlung', 'von / an', 'Betrag', 'monatlich €'], $laufend) : '')
            . ($b7a ? '<h3>Monatliche Einnahmen und Ausgaben je Position</h3>' . $this->tabelle(['Position', 'Einnahme €', 'Ausgabe €', 'Zahlweg'],
                [...array_map(fn ($z) => [$z['position'], $z['einnahme'], $z['ausgabe'], $z['zahlweg']], $b7a), ['Summe', $w['b7a.einnahmen'], $w['b7a.ausgaben'], '']]) : '')
            . ($voll($w['b8']) ? '<h3>Schulden</h3>' . $this->tabelle(['Gläubiger', 'Aktenzeichen', 'Forderung', 'Titel', 'Rate', 'Nächster Schritt'],
                array_map('array_values', $voll($w['b8']))) : '')
            . ($voll($w['b9']) ? '<h3>Versicherungen und Verträge</h3>' . $this->tabelle(['Vertrag', 'Anbieter', 'Beitrag', 'Kündigungsfrist', 'Bewertung'],
                array_map('array_values', $voll($w['b9']))) : '');
    }

    private function teilVorgaenge(Entity $p): string
    {
        $d = fn (?string $x) => $x ? date('d.m.Y', strtotime($x)) : '';
        $faelle = array_values(array_filter(iterator_to_array($this->entityManager->getRDBRepository('Case')
            ->where(['betreuterId' => $p->getId()])->order('name')->find()), fn ($c) => $this->acl->checkEntityRead($c)));
        $ids = array_map(fn ($c) => $c->getId(), $faelle);
        $aufgaben = array_values(array_filter(iterator_to_array($this->entityManager->getRDBRepository('Task')->where(['OR' => [
            ['betreuterId' => $p->getId()], ['parentType' => 'Betreuter', 'parentId' => $p->getId()],
            ...($ids ? [['parentType' => 'Case', 'parentId' => $ids]] : [])],
            'AND' => [['OR' => [['status!=' => ['Completed', 'Canceled']], ['dateEndDate>=' => date('Y-m-d', strtotime('-1 year'))]]]]])
            ->order('dateEndDate')->limit(0, 300)->find()), fn ($a) => $this->acl->checkEntityRead($a)));
        $status = fn (string $s) => $this->language->translateOption($s, 'status', 'Task');

        return '<h3>Vorgänge</h3>' . $this->tabelle(['Vorgang', 'Art', 'Status'], array_map(fn ($c) => [$c->get('name'),
                (string) $c->get('vorgangsart'), $this->language->translateOption((string) $c->get('status'), 'status', 'Case')], $faelle))
            . '<h3>Aufgaben (offen und im letzten Jahr erledigt)</h3>' . $this->tabelle(['Aufgabe', 'Fällig', 'Status', 'Bezug', 'Ergebnis'],
                array_map(fn ($a) => [$a->get('name'), $d($a->get('dateEndDate')), $status((string) $a->get('status')), (string) $a->get('parentName'),
                    (string) $a->get('ergebnis')], $aufgaben));
    }

    private function teilKontakte(Entity $p): string
    {
        $zeilen = [];

        foreach (['Meeting' => 'Termin', 'Call' => 'Anruf'] as $typ => $art) {
            foreach ($this->entityManager->getRDBRepository($typ)->where(['parentType' => 'Betreuter', 'parentId' => $p->getId(), 'status' => 'Held'])
                ->order('dateStart', 'DESC')->limit(0, 100)->find() as $k) {
                $tag = $k->get('dateStartDate') ?: substr((string) $k->get('dateStart'), 0, 10);
                $this->acl->checkEntityRead($k) && $zeilen[] = [$tag, ($k->get('kontaktart') ?: $art), (string) $k->get('name'), (string) $k->get('description')];
            }
        }

        usort($zeilen, fn ($a, $b) => strcmp($b[0], $a[0]));

        return $this->tabelle(['Datum', 'Art', 'Betreff', 'Notiz'], array_map(fn ($z) => [date('d.m.Y', strtotime($z[0])), $z[1], $z[2], $z[3]], $zeilen));
    }

    private function teilDokumente(Entity $p): string
    {
        $docs = array_filter(iterator_to_array($this->entityManager->getRDBRepository('Betreuter')->getRelation($p, 'dokumente')
            ->order('dokumentDatum', 'DESC')->limit(0, 500)->find()), fn ($d) => $this->acl->checkEntityRead($d));

        return $this->tabelle(['Datum', 'Dokument', 'Richtung', 'paperless'], array_map(fn ($d) => [$d->get('dokumentDatum') ? date('d.m.Y', strtotime($d->get('dokumentDatum'))) : '',
            (string) $d->get('name'), (string) $d->get('richtung'), $d->get('paperlessId') ? 'Nr. ' . $d->get('paperlessId') : ''], array_values($docs)));
    }

    /** Feldwert wie in der Oberfläche; leer, wenn nicht lesbar oder nicht gesetzt. */
    public function wert(Entity $e, string $feld): string
    {
        $typ = (string) $this->metadata->get(['entityDefs', $e->getEntityType(), 'fields', $feld, 'type']);

        if ($typ === '' || in_array($feld, $this->acl->getScopeForbiddenFieldList($e->getEntityType(), 'read'), true)) {
            return '';
        }

        $v = $e->get($feld);
        $o = fn ($x) => $this->language->translateOption((string) $x, $feld, $e->getEntityType());

        return trim(match ($typ) {
            'date' => $v ? date('d.m.Y', strtotime($v)) : '',
            'datetime', 'datetimeOptional' => $v ? date('d.m.Y', strtotime($v)) : '',
            'bool' => $v ? 'ja' : '',
            'enum' => $v ? $o($v) : '',
            'multiEnum', 'array', 'checklist' => implode(', ', array_map($o, (array) $v)),
            'link' => (string) $e->get($feld . 'Name'),
            'linkMultiple' => implode(', ', (array) $e->get($feld . 'Names')),
            'address' => trim($e->get($feld . 'Street') . "\n" . trim($e->get($feld . 'PostalCode') . ' ' . $e->get($feld . 'City'))),
            'personName' => (string) $e->get('name'),
            'email', 'phone' => (string) $e->get($feld),
            'int', 'float', 'currency', 'autoincrement' => $v === null ? '' : (string) $v,
            'varchar', 'text', 'wysiwyg' => (string) $v,
            default => is_scalar($v) ? (string) $v : '',
        });
    }

    private function label(string $feld): string
    {
        return $this->language->translateLabel($feld, 'fields', 'Betreuter');
    }

    /** @param list<list<mixed>> $zeilen */
    private function tabelle(array $kopf, array $zeilen): string
    {
        return $zeilen ? '<table class="liste"><tr>' . implode('', array_map(fn ($k) => '<th>' . self::e($k) . '</th>', $kopf)) . '</tr>'
            . implode('', array_map(fn ($z) => '<tr>' . implode('', array_map(fn ($w) => '<td>' . self::mehrzeilig((string) $w) . '</td>', $z)) . '</tr>', $zeilen))
            . '</table>' : '';
    }

    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function mehrzeilig(string $s): string
    {
        return nl2br(self::e(trim($s)), false);
    }
}
