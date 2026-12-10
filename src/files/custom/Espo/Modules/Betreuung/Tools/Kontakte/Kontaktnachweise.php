<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Kontakte;

use DateTimeImmutable;
use DateTimeZone;
use Espo\Core\Utils\Config;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Kontaktnachweise einer betreuten Person (Plan 25, ADR 0019): Termine, Telefonate und Aktennotizen an der Person und an
 * ihren Vorgängen (Objekt Meeting), dazu alte Anrufe – stattgefunden oder geplant, neueste zuerst. Filter: alle, „mit“
 * (persönliche Kontakte mit der Person, ohne Aktennotizen), „fuer“ (für die Person mit Dritten), „notiz“ (Aktennotizen).
 */
class Kontaktnachweise
{
    public const AKTENNOTIZ = 'Aktennotiz';
    public const MIT = 'mit der Person';
    public const FUER = 'für die Person';

    public function __construct(
        private EntityManager $entityManager,
        private Config $config,
    ) {}

    /**
     * @return list<array{id: string, typ: string, name: string, datum: string, uhrzeit: string, status: string, art: string,
     *     mitWem: string, partner: string, partnerTyp: string, partnerId: string, vorgang: string, ort: string}>
     */
    public function liste(string $personId, string $filter = 'alle', int $hoechstens = 200): array
    {
        $vorgaenge = [];

        foreach ($this->entityManager->getRDBRepository('Case')->select(['id', 'name'])->where(['betreuterId' => $personId])->find() as $c) {
            $vorgaenge[$c->getId()] = (string) $c->get('name');
        }

        $zone = new DateTimeZone($this->config->get('timeZone') ?: 'UTC');
        $wo = ['OR' => [['parentType' => 'Betreuter', 'parentId' => $personId], ['parentType' => 'Case', 'parentId' => array_keys($vorgaenge) ?: ['-']]]];
        $zeilen = [];

        foreach (['Meeting', 'Call'] as $typ) {
            foreach ($this->entityManager->getRDBRepository($typ)->where($wo)->order('dateStart', 'DESC')->limit(0, $hoechstens)->find() as $a) {
                $z = $this->zeile($a, $typ, $zone, $vorgaenge);

                if ($this->passt($z, $filter)) {
                    $zeilen[] = $z;
                }
            }
        }

        usort($zeilen, fn ($a, $b) => [$b['datum'], $b['uhrzeit'], $a['name']] <=> [$a['datum'], $a['uhrzeit'], $b['name']]);

        return array_slice($zeilen, 0, $hoechstens);
    }

    /** Zählt als persönlicher Kontakt mit der Person (für Warnung und Bericht 6.1)? */
    public static function mitPerson(Entity $a): bool
    {
        return $a->getEntityType() === 'Call'
            || (in_array($a->get('mitWem'), [null, '', self::MIT], true) && $a->get('kontaktart') !== self::AKTENNOTIZ);
    }

    /**
     * @param array<string, string> $vorgaenge
     * @return array<string, string>
     */
    private function zeile(Entity $a, string $typ, DateTimeZone $zone, array $vorgaenge): array
    {
        $start = $a->get('dateStart') ? (new DateTimeImmutable($a->get('dateStart'), new DateTimeZone('UTC')))->setTimezone($zone) : null;
        $partner = $typ === 'Meeting' && $a->get('gespraechspartnerId')
            ? $this->entityManager->getEntityById((string) $a->get('gespraechspartnerType'), (string) $a->get('gespraechspartnerId')) : null;

        return [
            'id' => $a->getId(),
            'typ' => $typ,
            'name' => (string) $a->get('name'),
            'datum' => $start?->format('Y-m-d') ?? '',
            'uhrzeit' => $start?->format('H:i') ?? '',
            'status' => (string) $a->get('status'),
            'art' => $typ === 'Call' ? 'Telefonat' : (string) ($a->get('kontaktart') ?: 'Termin'),
            'mitWem' => $typ === 'Call' ? self::MIT : (string) ($a->get('mitWem') ?: self::MIT),
            'partner' => (string) $partner?->get('name'),
            'partnerTyp' => (string) ($partner ? $a->get('gespraechspartnerType') : ''),
            'partnerId' => (string) ($partner ? $a->get('gespraechspartnerId') : ''),
            'vorgang' => $a->get('parentType') === 'Case' ? ($vorgaenge[$a->get('parentId')] ?? '') : '',
            'ort' => $typ === 'Meeting' ? (string) $a->get('ort') : '',
        ];
    }

    /** @param array<string, string> $z */
    private function passt(array $z, string $filter): bool
    {
        return match ($filter) {
            'mit' => $z['mitWem'] === self::MIT && $z['art'] !== self::AKTENNOTIZ,
            'fuer' => $z['mitWem'] === self::FUER,
            'notiz' => $z['art'] === self::AKTENNOTIZ,
            default => true,
        };
    }
}
