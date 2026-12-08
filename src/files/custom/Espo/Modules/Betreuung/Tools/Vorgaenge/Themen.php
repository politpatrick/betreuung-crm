<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Vorgaenge;

use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Zuordnung Stammblatt-Zeile ↔ Standardvorgang (Feld „Stammblatt-Zeilen“, je Zeile „Bereich | Merkmal“) und die
 * Vorgänge einer Person zu diesen Standardvorgängen. Ohne Abhängigkeit zu Briefen, damit das Stammblatt sie nutzen kann.
 */
class Themen
{
    /** @var ?list<Entity> */
    private ?array $aktive = null;

    public function __construct(private EntityManager $entityManager) {}

    /**
     * @return list<array{0: string, 1: string}>
     */
    public function zeilenListe(string $text): array
    {
        $liste = [];

        foreach (preg_split('/\R/', $text) ?: [] as $z) {
            $teile = array_map('trim', explode('|', $z, 2));
            count($teile) === 2 && $teile[0] !== '' && $teile[1] !== '' && $liste[] = [$teile[0], $teile[1]];
        }

        return $liste;
    }

    /**
     * @return list<Entity>
     */
    public function aktive(): array
    {
        return $this->aktive ??= iterator_to_array($this->entityManager->getRDBRepository('BetreuungStandardvorgang')
            ->where(['aktiv' => true])->order('name')->find());
    }

    /**
     * Standardvorgänge, zu deren Stammblatt-Zeilen diese Zeile gehört.
     *
     * @return list<Entity>
     */
    public function fuerZeile(string $bereich, string $merkmal): array
    {
        return array_values(array_filter($this->aktive(),
            fn ($s) => in_array([$bereich, $merkmal], $this->zeilenListe((string) $s->get('stammblattZeilen')), true)));
    }

    /**
     * Vorgänge der Person je Standardvorgang (Id des Standardvorgangs => Vorgänge).
     *
     * @return array<string, list<array{id: string, name: string, status: string}>>
     */
    public function vorgaengeDerPerson(string $personId): array
    {
        $je = [];

        foreach ($this->entityManager->getRDBRepository('Case')->select(['id', 'name', 'status', 'standardvorgangId'])
            ->where(['betreuterId' => $personId, 'standardvorgangId!=' => null])->order('name')->find() as $c) {
            $je[(string) $c->get('standardvorgangId')][] = ['id' => $c->getId(), 'name' => (string) $c->get('name'),
                'status' => (string) $c->get('status')];
        }

        return $je;
    }

    /**
     * Offener Themen-Vorgang der Person für eine Stammblatt-Zeile (erster passender Standardvorgang), sonst null.
     *
     * @return ?array{id: string, name: string, status: string}
     */
    public function offenerVorgang(string $personId, string $bereich, string $merkmal): ?array
    {
        $je = $this->vorgaengeDerPerson($personId);

        foreach ($this->fuerZeile($bereich, $merkmal) as $sv) {
            foreach ($je[$sv->getId()] ?? [] as $c) {
                if ($c['status'] !== 'Abgeschlossen') {
                    return $c;
                }
            }
        }

        return null;
    }
}
