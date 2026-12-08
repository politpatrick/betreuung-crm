<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Verguetung;

use Espo\Core\Acl;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Export für die Buchhaltung (Plan 2c.11) als CSV für Excel und Buchhaltungsprogramme: Semikolon, Dezimalkomma,
 * deutsches Datum, UTF-8 mit BOM, Zeilenende CRLF.
 * - uebersicht(): je Vergütungsabrechnung eine Zeile; Zeitraum nach Antrag, Festsetzung oder Zahlung.
 * - buchungen(): Zahlungseingänge (bezahlte Abrechnungen nach Zahlungsdatum), je Kostenträger eine Buchung mit Konto
 *   und Gegenkonto aus der Config „betreuungBuchhaltung“ (kontoBank, kontoErloese) – sonst leer zum Ergänzen.
 */
class Buchhaltungsexport
{
    public const BEZUG = ['antrag' => 'antragAm', 'festsetzung' => 'festgesetztAm', 'zahlung' => 'bezahltAm'];

    public function __construct(
        private EntityManager $entityManager,
        private Acl $acl,
    ) {}

    public function uebersicht(string $von, string $bis, string $bezug = 'antrag'): string
    {
        $zeilen = [['Rechnungsnummer', 'Antrag am', 'Festgesetzt am', 'Bezahlt am', 'Status', 'Betreute Person', 'Aktenzeichen', 'Zeitraum von',
            'Zeitraum bis', 'Art', 'Kostenträger', 'Betrag gesamt', 'davon Staatskasse', 'davon betreute Person']];

        foreach ($this->abrechnungen(self::BEZUG[$bezug] ?? 'antragAm', $von, $bis) as $a) {
            $zeilen[] = [(string) $a->get('rechnungsnummer'), $this->datum($a->get('antragAm')), $this->datum($a->get('festgesetztAm')),
                $this->datum($a->get('bezahltAm')), (string) $a->get('status'), (string) $a->get('betreuterName'), $this->aktenzeichen($a),
                $this->datum($a->get('zeitraumVon')), $this->datum($a->get('zeitraumBis')), (string) $a->get('art'), $this->kostentraeger($a),
                $this->betrag($a->get('summe')), $this->betrag($a->get('summeStaatskasse')), $this->betrag($a->get('summeBetreuter'))];
        }

        return $this->csv($zeilen);
    }

    /** @param array{kontoBank?: string, kontoErloese?: string} $konten */
    public function buchungen(string $von, string $bis, array $konten): string
    {
        $zeilen = [['Datum', 'Belegnummer', 'Buchungstext', 'Betrag', 'Kostenträger', 'Konto', 'Gegenkonto']];

        foreach ($this->abrechnungen('bezahltAm', $von, $bis) as $a) {
            $text = 'Vergütung ' . $a->get('betreuterName') . ($a->get('zeitraumVon') ? ' ' . $this->datum($a->get('zeitraumVon')) . '–'
                . $this->datum($a->get('zeitraumBis')) : '') . ($this->aktenzeichen($a) !== '' ? ' (' . $this->aktenzeichen($a) . ')' : '');
            $teile = array_filter(['Staatskasse' => (float) $a->get('summeStaatskasse'), 'betreute Person' => (float) $a->get('summeBetreuter')]);
            $teile = $teile ?: ['' => (float) $a->get('summe')];

            foreach ($teile as $traeger => $betrag) {
                $zeilen[] = [$this->datum($a->get('bezahltAm')), (string) $a->get('rechnungsnummer'), $text, $this->betrag($betrag), $traeger,
                    (string) ($konten['kontoBank'] ?? ''), (string) ($konten['kontoErloese'] ?? '')];
            }
        }

        return $this->csv($zeilen);
    }

    /** @return list<Entity> lesbare Abrechnungen mit Datum im Zeitraum, nach Datum */
    private function abrechnungen(string $feld, string $von, string $bis): array
    {
        $where = [$feld . '>=' => $von, $feld . '<=' => $bis];
        $feld === 'bezahltAm' && $where['status'] = 'Bezahlt';

        return array_values(array_filter(iterator_to_array($this->entityManager->getRDBRepository('BetreuungAbrechnung')
            ->where($where)->order($feld)->order('rechnungsnummer')->find()), fn ($a) => $this->acl->checkEntityRead($a)));
    }

    private function aktenzeichen(Entity $a): string
    {
        if ($a->get('aktenzeichen')) {
            return (string) $a->get('aktenzeichen');
        }

        $p = $a->get('betreuterId') ? $this->entityManager->getEntityById('Betreuter', $a->get('betreuterId')) : null;

        return (string) $p?->get('aktenzeichen');
    }

    private function kostentraeger(Entity $a): string
    {
        $s = (float) $a->get('summeStaatskasse');
        $b = (float) $a->get('summeBetreuter');

        return $s > 0 && $b > 0 ? 'Staatskasse und betreute Person' : ($s > 0 ? 'Staatskasse' : ($b > 0 ? 'betreute Person' : ''));
    }

    private function datum(?string $d): string
    {
        return $d ? date('d.m.Y', strtotime($d)) : '';
    }

    private function betrag(mixed $b): string
    {
        return number_format((float) $b, 2, ',', '');
    }

    /** @param list<list<string>> $zeilen */
    private function csv(array $zeilen): string
    {
        $feld = fn (string $w) => preg_match('/[;"\r\n]/', $w) ? '"' . str_replace('"', '""', $w) . '"' : $w;

        return "\xEF\xBB\xBF" . implode('', array_map(fn ($z) => implode(';', array_map($feld, $z)) . "\r\n", $zeilen));
    }
}
