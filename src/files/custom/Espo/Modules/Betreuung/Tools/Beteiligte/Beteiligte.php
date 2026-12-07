<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Beteiligte;

use Espo\Core\Utils\Metadata;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Rollen in der Akte (Glossar: Beteiligte): Rolle, Zusatz (Qualifier, z. B. Fachrichtung oder „Tochter“), Aktenzeichen,
 * Notfallkontakt, informiert am und Rückmeldung am stehen an der Verknüpfung Person↔Institution bzw. Person↔Kontakt –
 * dieselbe Institution kann bei zwei Personen verschiedene Rollen haben. Rollenkatalog: metadata/app/betreuungRollen.
 */
class Beteiligte
{
    public const LINKS = ['Account' => 'institutionen', 'Contact' => 'kontakte'];
    private const SPALTEN = ['rolle', 'zusatz', 'aktenzeichen', 'notfallkontakt', 'informiertAm', 'rueckmeldungAm'];

    public function __construct(
        private EntityManager $entityManager,
        private Metadata $metadata,
    ) {}

    /**
     * Alle Beteiligten der Person mit den Angaben an der Verknüpfung, nach Rolle (Katalogreihenfolge) und Name.
     *
     * @return list<array<string, mixed>>
     */
    public function liste(string $personId): array
    {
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
                $zeilen[] = $z;
            }
        }

        $rang = array_flip($this->rollenLabels());
        usort($zeilen, fn ($x, $y) => [$x['rolle'] === '' ? 1 : 0, $rang[$x['rolle']] ?? 999, $x['name']]
            <=> [$y['rolle'] === '' ? 1 : 0, $rang[$y['rolle']] ?? 999, $y['name']]);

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
                'informiertAm', 'rueckmeldungAm' => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null,
                default => mb_substr(trim((string) $v), 0, $k === 'zusatz' ? 150 : 100),
            };
        }

        $beziehung = $this->entityManager->getRDBRepository('Betreuter')->getRelation($person, self::LINKS[$typ]);

        if (!$beziehung->isRelated($ziel)) {
            $beziehung->relate($ziel, $spalten);
        } elseif ($spalten) {
            $beziehung->updateColumns($ziel, $spalten);
        }
    }

    public function entfernen(Entity $person, string $typ, string $id): void
    {
        $ziel = isset(self::LINKS[$typ]) ? $this->entityManager->getEntityById($typ, $id) : null;

        $ziel && $this->entityManager->getRDBRepository('Betreuter')->getRelation($person, self::LINKS[$typ])->unrelate($ziel);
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
    public function platzhalter(Entity $person): array
    {
        $liste = $this->liste($person->getId());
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
     * @return list<string>
     */
    private function rollenLabels(): array
    {
        return array_values($this->rollen());
    }
}
