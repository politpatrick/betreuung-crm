<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Posteingang;

use Espo\Core\Acl;
use Espo\Core\Exceptions\Error;
use Espo\Core\Exceptions\Forbidden;
use Espo\Modules\Betreuung\Tools\Paperless\Kennzeichen;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Zugriff im Posteingang: wer den Posteingang nutzen darf, welche betreuten Personen zu paperless-Tags gehören (nur
 * lesbare) und ob ein Schriftstück sichtbar ist – das einer lesbaren Person oder, noch ohne Person, im Posteingang.
 */
class Zugriff
{
    public const SCOPE = 'BetreuungPosteingang';

    public function __construct(
        private EntityManager $entityManager,
        private Acl $acl,
        private Kennzeichen $kennzeichen,
    ) {}

    /**
     * @throws Forbidden
     */
    public function pruefen(): void
    {
        if (!$this->acl->checkScope(Zugriff::SCOPE) || !$this->acl->checkScope('Betreuter', Acl\Table::ACTION_READ)) {
            throw new Forbidden('Kein Zugriff auf den Posteingang.');
        }
    }

    /**
     * paperless tag id → readable betreute Personen.
     *
     * @param int[] $tagIds
     * @return array<int, Entity>
     */
    public function personen(array $tagIds, bool $onlyReadable = true): array
    {
        $tagIds = array_values(array_unique(array_filter($tagIds)));

        if (!$tagIds) {
            return [];
        }

        $map = [];
        $collection = $this->entityManager->getRDBRepository('Betreuter')
            ->where(['paperlessTagId' => $tagIds])
            ->find();

        foreach ($collection as $entity) {
            if (!$onlyReadable || $this->acl->checkEntityRead($entity)) {
                $map[(int) $entity->get('paperlessTagId')] = $entity;
            }
        }

        return $map;
    }

    /**
     * @param int[] $tags
     * @throws Forbidden
     * @throws Error
     */
    public function dokumentPruefen(array $tags): void
    {
        if ($this->personen($tags)) {
            return;
        }

        $belongsToSomeoneElse = (bool) $this->personen($tags, false);
        $inInbox = (bool) array_intersect($tags, $this->kennzeichen->inboxTagIds());

        if (!$belongsToSomeoneElse && $inInbox && $this->acl->checkScope(Zugriff::SCOPE)) {
            return;
        }

        throw new Forbidden('Kein Zugriff auf dieses Schriftstück.');
    }

    /**
     * Personen der Tags in der Form der Oberfläche.
     *
     * @param int[] $tagIds
     * @param array<int, Entity> $personMap
     * @return list<array{id: string, name: mixed, aktenzeichen: mixed}>
     */
    public function auswahl(array $tagIds, array $personMap): array
    {
        $out = [];

        foreach (array_unique($tagIds) as $tagId) {
            if (isset($personMap[$tagId])) {
                $e = $personMap[$tagId];
                $out[] = ['id' => $e->getId(), 'name' => $e->get('name'), 'aktenzeichen' => $e->get('aktenzeichen')];
            }
        }

        return $out;
    }
}
