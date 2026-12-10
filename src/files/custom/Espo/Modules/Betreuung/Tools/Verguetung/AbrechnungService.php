<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Verguetung;

use Espo\Core\Acl;
use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Exceptions\NotFound;
use Espo\Core\Utils\Log;
use Espo\Modules\Betreuung\Tools\Adressbuch\Anschrift;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Vergütungsabrechnungen zum Vorgang „Rechtliche Betreuung“: nächsten Zeitraum anlegen,
 * Positionen aus Vorlage und Monatsangaben berechnen.
 */
class AbrechnungService
{
    public const VORGANGSART = 'Rechtliche Betreuung';
    public const ENTITY = 'BetreuungAbrechnung';
    public const VORLAGE = 'BetreuungAbrechnungsvorlage';
    public const FRISTART = 'Vergütungsantrag';
    public const FRISTART_ZAHLUNG = 'Zahlungseingang prüfen';
    /** Wochen nach der Festsetzung, bis der Zahlungseingang geprüft wird */
    public const ZAHLUNG_WOCHEN = 6;

    /** Vorlagenfeld → Schlüssel im Rechner */
    public const PAUSCHALEN_FELDER = [
        'pNmStatErste12' => 'nichtMittellos.stationaer.erste12', 'pNmStatAb13' => 'nichtMittellos.stationaer.ab13',
        'pNmAndErste12' => 'nichtMittellos.andere.erste12', 'pNmAndAb13' => 'nichtMittellos.andere.ab13',
        'pMlStatErste12' => 'mittellos.stationaer.erste12', 'pMlStatAb13' => 'mittellos.stationaer.ab13',
        'pMlAndErste12' => 'mittellos.andere.erste12', 'pMlAndAb13' => 'mittellos.andere.ab13',
    ];

    /** Status, in denen eine Abrechnung ihren Zeitraum belegt. */
    private const BELEGT = ['Entwurf', 'Beantragt', 'Festgesetzt', 'Bezahlt'];

    public function __construct(
        private EntityManager $entityManager,
        private VerguetungsRechner $rechner,
        private Acl $acl,
        private Anschrift $anschrift,
        private Log $log,
    ) {}

    /**
     * Legt die Abrechnung für den nächsten abgelaufenen, noch nicht abgerechneten Zeitraum an.
     *
     * @throws BadRequest
     * @throws Forbidden
     * @throws NotFound
     */
    public function naechsteAbrechnung(string $caseId): Entity
    {
        $case = $this->entityManager->getEntityById('Case', $caseId);

        if (!$case) {
            throw new NotFound();
        }

        if (!$this->acl->checkEntityRead($case) || !$this->acl->checkScope(self::ENTITY, Acl\Table::ACTION_CREATE)) {
            throw new Forbidden('Keine Berechtigung, Vergütungsabrechnungen anzulegen.');
        }

        $vorlage = $this->getVorlage($case);
        $offen = $this->offeneZeitraeume($case, $vorlage, date('Y-m-d'));

        if (!$offen) {
            $naechster = $this->naechsterZeitraum($case, $vorlage);

            throw new BadRequest($naechster
                ? 'Der nächste Abrechnungszeitraum endet am ' . $this->fmt($naechster['bis']) . '. Abrechnen kannst du erst danach (§ 14 VBVG).'
                : 'Alle Zeiträume sind abgerechnet.');
        }

        $z = $offen[0];

        return $this->entityManager->createEntity(self::ENTITY, [
            'vorgangId' => $case->getId(),
            'abrechnungsvorlageId' => $vorlage->getId(),
            'monatVon' => $z['monatVon'],
            'monatBis' => $z['monatBis'],
            'status' => 'Entwurf',
            'assignedUserId' => $case->get('assignedUserId'),
            'teamsIds' => $case->getLinkMultipleIdList('teams'),
        ]);
    }

    /**
     * Abgelaufene Zeiträume ohne Abrechnung (VBVG: Quartale, Ehrenamt: Betreuungsjahre).
     *
     * @return list<array{monatVon: int, monatBis: int, von: string, bis: string}>
     */
    public function offeneZeitraeume(Entity $case, Entity $vorlage, string $stichtag): array
    {
        $belegt = [];

        foreach ($this->entityManager->getRDBRepository(self::ENTITY)
            ->where(['vorgangId' => $case->getId(), 'status' => self::BELEGT])
            ->find() as $a) {
            for ($n = (int) $a->get('monatVon'); $n <= (int) $a->get('monatBis'); $n++) {
                $belegt[$n] = true;
            }
        }

        return array_values(array_filter(
            $this->zeitraeume($case, $vorlage, $stichtag),
            fn ($z) => !isset($belegt[$z['monatVon']])
        ));
    }

    /**
     * @return list<array{monatVon: int, monatBis: int, von: string, bis: string}>
     */
    public function zeitraeume(Entity $case, Entity $vorlage, string $stichtag): array
    {
        [$beginn, $ab, $ende] = $this->daten($case);

        if ($vorlage->get('art') === 'Ehrenamt') {
            return array_map(
                fn ($j) => ['monatVon' => $j['jahr'], 'monatBis' => $j['jahr'], 'von' => $j['von'], 'bis' => $j['bis']],
                $this->rechner->betreuungsjahre($ab ?: $beginn, $ende, $stichtag)
            );
        }

        return $this->rechner->zeitraeume($beginn, $ab, $ende, $stichtag);
    }

    /**
     * Berechnet eine Abrechnung neu. Nur im Entwurf: Beantragte Abrechnungen bleiben unverändert.
     *
     * @throws BadRequest
     */
    public function berechne(Entity $abrechnung): void
    {
        $case = $this->entityManager->getEntityById('Case', (string) $abrechnung->get('vorgangId'));

        if (!$case || $case->get('vorgangsart') !== self::VORGANGSART) {
            throw new BadRequest('Abrechnungen gehören zu einem Vorgang „' . self::VORGANGSART . '“.');
        }

        $betreuter = $this->entityManager->getEntityById('Betreuter', (string) $case->get('betreuterId'));
        $vorlageId = $abrechnung->get('abrechnungsvorlageId') ?: $case->get('abrechnungsvorlageId');
        $vorlage = $vorlageId ? $this->entityManager->getEntityById(self::VORLAGE, $vorlageId) : null;

        if (!$betreuter || !$vorlage) {
            throw new BadRequest('Am Vorgang fehlen betreute Person oder Abrechnungsvorlage.');
        }

        [$beginn, $ab, $ende] = $this->daten($case);
        $ehrenamt = $vorlage->get('art') === 'Ehrenamt';
        $von = (int) $abrechnung->get('monatVon');
        $bis = (int) $abrechnung->get('monatBis');
        $angaben = $this->angaben($abrechnung, $betreuter);
        $hinweise = [];

        if ($ehrenamt) {
            $rows = [$this->rechner->aufwandspauschale(
                $ab ?: $beginn, $von, $ende,
                (float) $vorlage->get('aufwandspauschale'),
                $angaben[$von]['mittellos'] ?? $this->mittellos($betreuter)
            )];
            $ausschluss = $this->rechner->ausschlussfristAufwand($rows[0]['bis']);
        } else {
            $pauschalen = [];

            foreach (self::PAUSCHALEN_FELDER as $feld => $key) {
                $pauschalen[$key] = $vorlage->get($feld);
            }

            $rows = $this->rechner->positionen($beginn, $ab, $ende, $von, $bis, (int) $vorlage->get('verguetungsstufe'),
                $pauschalen, $angaben);
            $ausschluss = $rows ? $this->rechner->ausschlussfrist($this->rechner->monatsEnde($beginn, $rows[0]['monat'])) : null;

            foreach ($rows as $row) {
                if (($vorlage->get('gueltigAb') && $row['von'] < $vorlage->get('gueltigAb'))
                    || ($vorlage->get('gueltigBis') && $row['von'] > $vorlage->get('gueltigBis'))) {
                    $hinweise[] = "Monat {$row['monat']}: Die Abrechnungsvorlage gilt für diesen Zeitraum nicht.";
                }
            }
        }

        $summe = $staat = $person = 0.0;

        foreach ($rows as &$row) {
            $row += ['monat' => $row['jahr'] ?? null];
            $row['vonText'] = $this->fmt($row['von']);
            $row['bisText'] = $this->fmt($row['bis']);
            $row['aufenthalt'] = $ehrenamt ? '' : match ($row['stationaer']) {
                true => 'stationäre Einrichtung', false => 'andere Wohnform', null => '?' };
            $row['vermoegen'] = match ($row['mittellos']) { true => 'mittellos', false => 'nicht mittellos', null => '?' };
            $row['pauschaleText'] = $row['pauschale'] === null ? '' : number_format($row['pauschale'], 2, ',', '.');
            $row['betragText'] = $row['betrag'] === null ? '' : number_format($row['betrag'], 2, ',', '.');

            if ($row['hinweis']) {
                $hinweise[] = ($ehrenamt ? "Jahr {$row['jahr']}" : "Monat {$row['monat']}") . ': ' . $row['hinweis'];
            }

            if ($row['betrag'] !== null && $row['zahlung'] === null) {
                $hinweise[] = "Jahr {$row['jahr']}: Vermögensstatus angeben (wer zahlt?)";
                $row['betrag'] = null;
                $row['betragText'] = '';
            }

            if ($row['betrag'] !== null) {
                $summe += $row['betrag'];
                $row['zahlung'] === 'Staatskasse' ? $staat += $row['betrag'] : $person += $row['betrag'];
            }
        }

        unset($row);

        $zeitVon = $rows[0]['von'] ?? null;
        $zeitBis = $rows ? end($rows)['bis'] : null;
        $gericht = $betreuter->get('betreuungsgerichtId')
            ? $this->entityManager->getEntityById('Account', $betreuter->get('betreuungsgerichtId')) : null;

        $abrechnung->set([
            'abrechnungsvorlageId' => $vorlage->getId(),
            'betreuterId' => $betreuter->getId(),
            'art' => $vorlage->get('art'),
            'positionen' => $rows,
            'zeitraumVon' => $zeitVon,
            'zeitraumBis' => $zeitBis,
            'summe' => round($summe, 2), 'summeCurrency' => 'EUR',
            'summeStaatskasse' => round($staat, 2), 'summeStaatskasseCurrency' => 'EUR',
            'summeBetreuter' => round($person, 2), 'summeBetreuterCurrency' => 'EUR',
            'ausschlussfrist' => $ausschluss,
            'hinweise' => $hinweise ? implode("\n", array_unique($hinweise)) : null,
            'aktenzeichen' => $betreuter->get('aktenzeichen'),
            'gerichtAnschrift' => $gericht ? $this->anschrift->block($gericht) : null,
            'empfaengerAnschrift' => $this->anschrift->block($betreuter),
            'name' => ($ehrenamt ? 'Aufwandspauschale ' : 'Vergütung ') . $this->fmt($zeitVon) . '–' . $this->fmt($zeitBis)
                . ' – ' . $betreuter->get('name'),
        ]);
    }

    /**
     * Beim Ausstellen (Wechsel aus dem Entwurf): Pflichtangaben einer Rechnung prüfen (§ 14 Abs. 4 UStG)
     * und eine fortlaufende Rechnungsnummer je Präfix und Jahr vergeben. Ehrenamtliche stellen keine
     * Rechnung, dort entfällt beides.
     *
     * @throws BadRequest
     */
    public function stelleAus(Entity $abrechnung): void
    {
        if ($abrechnung->get('rechnungsnummer') || $abrechnung->get('art') === 'Ehrenamt') {
            return;
        }

        $vorlage = $this->entityManager->getEntityById(self::VORLAGE, (string) $abrechnung->get('abrechnungsvorlageId'));
        $empfaenger = (string) $abrechnung->get('empfaengerAnschrift');
        $fehlt = [];

        foreach (['absenderName' => 'Name', 'absenderStrasse' => 'Straße', 'absenderPlz' => 'PLZ', 'absenderOrt' => 'Ort'] as $f => $label) {
            if (!$vorlage?->get($f)) {
                $fehlt[] = "$label des Absenders";
            }
        }

        if (!$vorlage?->get('steuernummer') && !$vorlage?->get('ustIdNr')) {
            $fehlt[] = 'Steuernummer oder USt-IdNr.';
        }

        if (substr_count($empfaenger, "\n") < 2) {
            $fehlt[] = 'Anschrift der betreuten Person (Leistungsempfänger)';
        }

        if ($fehlt) {
            throw new BadRequest('Für die Rechnung fehlen: ' . implode(', ', $fehlt)
                . '. Absender und Steuernummer in der Abrechnungsvorlage, die Anschrift an der betreuten Person ergänzen.');
        }

        $praefix = trim((string) $vorlage->get('rechnungsnummerPraefix'));
        $basis = ($praefix !== '' ? "$praefix-" : '') . substr((string) ($abrechnung->get('antragAm') ?: date('Y-m-d')), 0, 4) . '-';
        $letzte = $this->entityManager->getRDBRepository(self::ENTITY)
            ->where(['rechnungsnummer*' => $basis . '%'])
            ->order('rechnungsnummer', 'DESC')
            ->findOne();
        $nr = $letzte ? (int) substr((string) $letzte->get('rechnungsnummer'), strlen($basis)) + 1 : 1;

        $abrechnung->set('rechnungsnummer', $basis . str_pad((string) $nr, 4, '0', STR_PAD_LEFT));
    }

    /**
     * Entwürfe neu berechnen, wenn sich Person, Gericht, Vorgang oder Vorlage ändern, damit Anschriften und
     * Beträge aktuell sind. Ausgestellte Abrechnungen bleiben, wie sie sind. Ein Entwurf, der sich nicht mehr berechnen
     * lässt (z. B. Vorgang gelöscht), wird übersprungen und im Protokoll genannt – er hält die übrigen nicht auf.
     *
     * @param array<string, mixed> $where
     */
    public function aktualisiereEntwuerfe(array $where): void
    {
        $entwuerfe = $this->entityManager->getRDBRepository(self::ENTITY)
            ->where($where + ['status' => 'Entwurf'])
            ->find();

        foreach ($entwuerfe as $entwurf) {
            try {
                $this->entityManager->saveEntity($entwurf);
            } catch (BadRequest $e) {
                $this->log->warning('Betreuung: Abrechnungsentwurf „' . $entwurf->get('name') . '“ (' . $entwurf->getId()
                    . ') nicht neu berechnet: ' . $e->getMessage());
            }
        }
    }

    /**
     * Aufgaben „Vergütungsantrag“ des Zeitraums erledigen, sobald beantragt.
     */
    public function erledigeAufgaben(Entity $abrechnung): void
    {
        if (!in_array($abrechnung->get('status'), ['Beantragt', 'Festgesetzt', 'Bezahlt'], true) || !$abrechnung->get('zeitraumBis')) {
            return;
        }

        $tasks = $this->entityManager->getRDBRepository('Task')
            ->where([
                'parentType' => 'Case',
                'parentId' => $abrechnung->get('vorgangId'),
                'fristart' => self::FRISTART,
                'status!=' => ['Completed', 'Canceled'],
                'dateStartDate>' => $abrechnung->get('zeitraumVon'),
                'dateStartDate<=' => $this->tagDanach($abrechnung->get('zeitraumBis')),
            ])
            ->find();

        foreach ($tasks as $task) {
            $task->set('status', 'Completed');
            $this->entityManager->saveEntity($task);
        }
    }

    /**
     * @return ?array{monatVon: int, monatBis: int, von: string, bis: string}
     */
    /**
     * Festgesetzt → Aufgabe „Zahlungseingang prüfen“ (einmal je Abrechnung); bezahlt oder abgelehnt → erledigt.
     */
    public function zahlungNachhalten(Entity $abrechnung): void
    {
        $name = self::FRISTART_ZAHLUNG . ' – ' . $abrechnung->get('name');
        $repo = $this->entityManager->getRDBRepository('Task');
        $bezug = ['parentType' => 'Case', 'parentId' => $abrechnung->get('vorgangId'), 'fristart' => self::FRISTART_ZAHLUNG, 'name' => $name];
        $status = $abrechnung->get('status');

        if ($status === 'Festgesetzt' && !$repo->where($bezug)->findOne()) {
            $ab = $abrechnung->get('festgesetztAm') ?: date('Y-m-d');
            $this->entityManager->createEntity('Task', $bezug + [
                'status' => 'Not Started',
                'dateEndDate' => date('Y-m-d', strtotime($ab . ' +' . self::ZAHLUNG_WOCHEN . ' weeks')),
                'assignedUserId' => $abrechnung->get('assignedUserId'),
                'teamsIds' => $abrechnung->getLinkMultipleIdList('teams'),
                'description' => 'Festgesetzt am ' . $this->fmt($ab) . ': ' . number_format((float) $abrechnung->get('summe'), 2, ',', '.')
                    . ' €. Zahlungseingang auf dem Konto prüfen; bei Eingang die Abrechnung auf „Bezahlt“ setzen.',
            ]);
        }

        if (in_array($status, ['Bezahlt', 'Abgelehnt'], true)) {
            foreach ($repo->where($bezug + ['status!=' => ['Completed', 'Canceled']])->find() as $task) {
                $task->set('status', 'Completed');
                $this->entityManager->saveEntity($task);
            }
        }
    }

    public function naechsterZeitraum(Entity $case, Entity $vorlage): ?array
    {
        return $this->offeneZeitraeume($case, $vorlage, '9999-12-31')[0] ?? null;
    }

    /**
     * @throws BadRequest
     */
    public function getVorlage(Entity $case): Entity
    {
        if ($case->get('vorgangsart') !== self::VORGANGSART) {
            throw new BadRequest('Abrechnen lässt sich nur ein Vorgang „' . self::VORGANGSART . '“.');
        }

        $vorlage = $case->get('abrechnungsvorlageId')
            ? $this->entityManager->getEntityById(self::VORLAGE, $case->get('abrechnungsvorlageId')) : null;

        if (!$vorlage) {
            throw new BadRequest('Bitte am Vorgang eine Abrechnungsvorlage auswählen.');
        }

        if (!$case->get('betreuungBeginn')) {
            throw new BadRequest('Bitte am Vorgang „Betreuung wirksam seit“ eintragen.');
        }

        return $vorlage;
    }

    public function tagDanach(string $date): string
    {
        return date('Y-m-d', strtotime("$date +1 day"));
    }

    /**
     * @return array{string, ?string, ?string}
     */
    private function daten(Entity $case): array
    {
        return [(string) $case->get('betreuungBeginn'), $case->get('abrechnungAb') ?: null, $case->get('betreuungEnde') ?: null];
    }

    /**
     * Angaben je Monat: aus den gespeicherten Positionen (vom Benutzer bestätigt), sonst aus der Person.
     *
     * @return array<int, array{stationaer: ?bool, mittellos: ?bool}>
     */
    private function angaben(Entity $abrechnung, Entity $betreuter): array
    {
        $out = [];

        for ($n = (int) $abrechnung->get('monatVon'); $n <= (int) $abrechnung->get('monatBis'); $n++) {
            $out[$n] = ['stationaer' => $this->stationaer($betreuter), 'mittellos' => $this->mittellos($betreuter)];
        }

        // Nur die beiden Angaben übernehmen; alles andere wird neu berechnet.
        $bool = fn (array $p, string $k, ?bool $default) =>
            array_key_exists($k, $p) && (is_bool($p[$k]) || $p[$k] === null) ? $p[$k] : $default;

        foreach ($abrechnung->get('positionen') ?? [] as $p) {
            $p = (array) $p;
            $n = (int) ($p['monat'] ?? $p['jahr'] ?? 0);

            if (isset($out[$n])) {
                $out[$n] = [
                    'stationaer' => $bool($p, 'stationaer', $out[$n]['stationaer']),
                    'mittellos' => $bool($p, 'mittellos', $out[$n]['mittellos']),
                ];
            }
        }

        return $out;
    }

    /**
     * Seit 2026 zählt nur die stationäre Einrichtung (§ 9 Abs. 3 VBVG); ambulant betreute Wohnformen
     * sind „andere Wohnform“.
     */
    private function stationaer(Entity $betreuter): ?bool
    {
        $wohnform = (string) $betreuter->get('wohnform');

        return $wohnform === '' ? null : $wohnform === 'Stationäre Einrichtung';
    }

    private function mittellos(Entity $betreuter): ?bool
    {
        return match ((string) $betreuter->get('verguetung')) {
            'Mittellos (Staatskasse)' => true,
            'Nicht mittellos (Betreute Person)' => false,
            default => null,
        };
    }

    private function fmt(?string $date): string
    {
        return $date ? date('d.m.Y', strtotime($date)) : '';
    }
}
