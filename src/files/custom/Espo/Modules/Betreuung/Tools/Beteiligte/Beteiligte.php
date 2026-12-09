<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Beteiligte;

use Espo\Core\Utils\Metadata;
use Espo\Modules\Betreuung\Tools\Protokoll\Verlauf;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Rollen in der Akte (Glossar: Beteiligte): Rolle, Zusatz (Qualifier, z. B. Fachrichtung oder „Tochter“), Aktenzeichen,
 * Notfallkontakt, informiert am, Rückmeldung am, seit/bis und Nachweise (Dokumente) stehen an der Verknüpfung
 * Person↔Institution bzw. Person↔Kontakt – dieselbe Institution kann bei zwei Personen verschiedene Rollen haben.
 * Aktiv ist eine Rolle zum Stichtag zwischen seit und bis; beendete bleiben im Verlauf (ADR 0011).
 * Rollenkatalog: metadata/app/betreuungRollen.
 */
class Beteiligte
{
    public const LINKS = ['Account' => 'institutionen', 'Contact' => 'kontakte'];
    private const SPALTEN = ['rolle', 'zusatz', 'aktenzeichen', 'notfallkontakt', 'informiertAm', 'rueckmeldungAm', 'seit', 'bis'];
    /** Bezeichnungen im Verlauf (Änderungsprotokoll, Plan 14c) */
    private const BEZEICHNUNG = ['rolle' => 'Rolle', 'zusatz' => 'Zusatz', 'aktenzeichen' => 'Aktenzeichen', 'notfallkontakt' => 'Notfallkontakt',
        'informiertAm' => 'informiert am', 'rueckmeldungAm' => 'Rückmeldung am', 'seit' => 'seit', 'bis' => 'bis'];

    public function __construct(
        private EntityManager $entityManager,
        private Metadata $metadata,
        private Verlauf $verlauf,
    ) {}

    /**
     * Alle Beteiligten der Person mit den Angaben an der Verknüpfung (aktiv = zum Stichtag zwischen seit und bis), nach
     * aktiv/beendet, Rolle (Katalogreihenfolge) und Name.
     *
     * @return list<array<string, mixed>>
     */
    public function liste(string $personId, ?string $stichtag = null): array
    {
        $stichtag ??= date('Y-m-d');
        $person = $this->entityManager->getEntityById('Betreuter', $personId);
        $zeilen = [];

        foreach ($person ? self::LINKS : [] as $typ => $link) {
            $beziehung = $this->entityManager->getRDBRepository('Betreuter')->getRelation($person, $link);

            foreach ($beziehung->find() as $e) {
                $z = ['typ' => $typ, 'id' => $e->getId(), 'name' => (string) $e->get('name'),
                    'telefon' => (string) $e->get('phoneNumber'), 'email' => (string) $e->get('emailAddress')];

                foreach (self::SPALTEN as $spalte) {
                    $z[$spalte] = $beziehung->getColumn($e, $spalte);
                }

                $z['rolle'] = (string) $z['rolle'];
                $z['zusatz'] = (string) $z['zusatz'];
                $z['aktenzeichen'] = (string) $z['aktenzeichen'];
                $z['notfallkontakt'] = (bool) $z['notfallkontakt'];
                $z['aktiv'] = (!$z['seit'] || $z['seit'] <= $stichtag) && (!$z['bis'] || $z['bis'] >= $stichtag);
                $z['nachweise'] = $this->dokumente((string) $beziehung->getColumn($e, 'nachweise'));
                $zeilen[] = $z;
            }
        }

        $rang = array_flip($this->rollenLabels());
        usort($zeilen, fn ($x, $y) => [$x['aktiv'] ? 0 : 1, $x['rolle'] === '' ? 1 : 0, $rang[$x['rolle']] ?? 999, $x['name']]
            <=> [$y['aktiv'] ? 0 : 1, $y['rolle'] === '' ? 1 : 0, $rang[$y['rolle']] ?? 999, $y['name']]);

        return $zeilen;
    }

    /**
     * Verknüpfen bzw. Angaben ändern; nur übergebene Spalten werden geschrieben.
     *
     * @param array<string, mixed> $werte
     */
    public function setzen(Entity $person, string $typ, string $id, array $werte): void
    {
        $ziel = isset(self::LINKS[$typ]) ? $this->entityManager->getEntityById($typ, $id) : null;

        if (!$ziel) {
            throw new \InvalidArgumentException('Unbekannte Institution bzw. Kontaktperson.');
        }

        $spalten = [];

        foreach (array_intersect_key($werte, array_flip(self::SPALTEN)) as $k => $v) {
            $spalten[$k] = match ($k) {
                'notfallkontakt' => (bool) $v,
                'informiertAm', 'rueckmeldungAm', 'seit', 'bis' => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null,
                default => mb_substr(trim((string) $v), 0, $k === 'zusatz' ? 150 : 100),
            };
        }

        if (array_key_exists('nachweiseIds', $werte)) {
            $ids = array_values(array_filter((array) $werte['nachweiseIds'], fn ($id) => is_string($id)
                && $this->entityManager->getEntityById('Document', $id)));
            $spalten['nachweise'] = $ids ? (string) json_encode($ids) : null;
        }

        $beziehung = $this->entityManager->getRDBRepository('Betreuter')->getRelation($person, self::LINKS[$typ]);
        $wert = fn (string $k, mixed $v) => match ($k) {
            'notfallkontakt' => $v ? 'ja' : 'nein',
            'informiertAm', 'rueckmeldungAm', 'seit', 'bis' => Verlauf::datum($v),
            default => (string) $v !== '' ? (string) $v : '–',
        };

        if (!$beziehung->isRelated($ziel)) {
            $beziehung->relate($ziel, $spalten);
            $angaben = array_filter(array_intersect_key($spalten, self::BEZEICHNUNG), fn ($v) => $v !== null && $v !== '' && $v !== false);
            $this->verlauf->eintrag($person->getId(), 'Beteiligte hinzugefügt: ' . $ziel->get('name') . ($angaben ? ' – ' . implode(', ',
                array_map(fn ($k) => $k === 'notfallkontakt' ? 'Notfallkontakt' : self::BEZEICHNUNG[$k] . ' ' . $wert($k, $spalten[$k]),
                    array_keys($angaben))) : ''));
        } elseif ($spalten) {
            $aenderungen = [];

            foreach (array_intersect_key(self::BEZEICHNUNG, $spalten) as $k => $label) {
                $alt = $wert($k, $beziehung->getColumn($ziel, $k));
                $neu = $wert($k, $spalten[$k]);
                $alt !== $neu && $aenderungen[] = "$label $alt → $neu";
            }

            $beziehung->updateColumns($ziel, $spalten);
            $aenderungen && $this->verlauf->eintrag($person->getId(), 'Beteiligte geändert: ' . $ziel->get('name') . ' – ' . implode('; ', $aenderungen));
        }
    }

    public function entfernen(Entity $person, string $typ, string $id): void
    {
        $ziel = isset(self::LINKS[$typ]) ? $this->entityManager->getEntityById($typ, $id) : null;

        $beziehung = $this->entityManager->getRDBRepository('Betreuter')->getRelation($person, self::LINKS[$typ]);

        if (!$ziel || !$beziehung->isRelated($ziel)) {
            return;
        }

        $rolle = (string) $beziehung->getColumn($ziel, 'rolle');
        $beziehung->unrelate($ziel);
        $this->verlauf->eintrag($person->getId(), 'Beteiligte entfernt: ' . $ziel->get('name') . ($rolle !== '' ? " – Rolle $rolle" : ''));
    }

    /**
     * @return array<string, string> Schlüssel => Bezeichnung
     */
    public function rollen(): array
    {
        $r = [];

        foreach ((array) $this->metadata->get(['app', 'betreuungRollen', 'rollen']) as $x) {
            $r[$x['name']] = $x['label'];
        }

        return $r;
    }

    /** „Rolle (Zusatz): Name“ – so erscheinen Beteiligte in Stammblatt-Zeilen. */
    public static function anzeige(array $z): string
    {
        $rolle = trim($z['rolle'] . ($z['zusatz'] !== '' ? ' (' . $z['zusatz'] . ')' : ''));

        return ($rolle !== '' ? $rolle . ': ' : '') . $z['name'] . ($z['aktenzeichen'] !== '' ? ' (Az. ' . $z['aktenzeichen'] . ')' : '');
    }

    /**
     * Platzhalter: beteiligte (Tabellenzeilen), rolle.<schlüssel> (Name (Zusatz), Tel., Az.), notfallkontakte(.text).
     *
     * @return array<string, string|list<array<string, string>>>
     */
    public function platzhalter(Entity $person, ?string $stichtag = null): array
    {
        $liste = array_values(array_filter($this->liste($person->getId(), $stichtag), fn ($z) => $z['aktiv']));
        $datum = fn (?string $d) => $d ? date('d.m.Y', strtotime($d)) : '';
        $kurz = fn (array $z) => $z['name'] . ($z['zusatz'] !== '' ? ' (' . $z['zusatz'] . ')' : '')
            . ($z['telefon'] !== '' ? ', Tel. ' . $z['telefon'] : '') . ($z['aktenzeichen'] !== '' ? ' (Az. ' . $z['aktenzeichen'] . ')' : '');
        $werte = ['beteiligte' => array_map(fn ($z) => [
            'name' => $z['name'],
            'rolle' => $z['rolle'],
            'zusatz' => $z['zusatz'],
            'rolleZusatz' => trim($z['rolle'] . ($z['zusatz'] !== '' ? ' (' . $z['zusatz'] . ')' : '')),
            'telefon' => $z['telefon'],
            'email' => $z['email'],
            'aktenzeichen' => $z['aktenzeichen'],
            'notfallkontakt' => $z['notfallkontakt'] ? 'ja' : '',
            'informiertAm' => $datum($z['informiertAm']),
            'rueckmeldungAm' => $datum($z['rueckmeldungAm']),
        ], $liste ?: [['name' => '', 'rolle' => '', 'zusatz' => '', 'telefon' => '', 'email' => '', 'aktenzeichen' => '',
            'notfallkontakt' => false, 'informiertAm' => null, 'rueckmeldungAm' => null]])];

        foreach ($this->rollen() as $schluessel => $label) {
            $werte['rolle.' . $schluessel] = implode('; ', array_map($kurz, array_filter($liste, fn ($z) => $z['rolle'] === $label)));
        }

        $notfall = array_values(array_filter($liste, fn ($z) => $z['notfallkontakt']));
        $werte['notfallkontakte.text'] = implode("\n", array_map(function ($z) {
            $rolle = implode(', ', array_filter([$z['rolle'], $z['zusatz']]));

            return $z['name'] . ($rolle !== '' ? " ($rolle)" : '') . ($z['telefon'] !== '' ? ', Tel. ' . $z['telefon'] : '');
        }, $notfall));

        return $werte;
    }

    /**
     * Nachweise aus der Spalte (JSON-Liste von Dokument-IDs) mit Namen; gelöschte Dokumente fallen weg.
     *
     * @return list<array{id: string, name: string}>
     */
    private function dokumente(string $json): array
    {
        $liste = [];

        foreach ((array) json_decode($json ?: '[]', true) as $id) {
            $doc = is_string($id) ? $this->entityManager->getEntityById('Document', $id) : null;
            $doc && $liste[] = ['id' => $id, 'name' => (string) $doc->get('name')];
        }

        return $liste;
    }

    /**
     * @return list<string>
     */
    private function rollenLabels(): array
    {
        return array_values($this->rollen());
    }
}
