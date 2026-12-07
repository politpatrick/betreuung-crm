<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Brief;

use Espo\Core\Acl;
use Espo\Core\Utils\Metadata;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Alle Felder eines Datensatzes als Platzhalter (<präfix><feld>), lesbar formatiert: Datum deutsch, Mehrfachauswahl mit
 * Komma, ja/nein, Verknüpfung mit Namen. Felder, die der Benutzer nicht lesen darf, und technische Felder fehlen.
 * So steht jedes neue Feld ohne Codeänderung in Vorlagen bereit.
 */
class Feldwerte
{
    /** Technische Felder ohne Sinn in Briefen. */
    private const INTERN = ['fristenAngelegt', 'paperlessTagId', 'paperlessKorrespondentId', 'deleted'];
    private const TYPEN_OHNE = ['personName', 'address', 'password', 'jsonObject', 'jsonArray', 'attachmentMultiple', 'image',
        'file', 'linkParent', 'foreign', 'map', 'wysiwyg'];

    public function __construct(
        private EntityManager $entityManager,
        private Metadata $metadata,
        private Acl $acl,
    ) {}

    /**
     * @return array<string, string>
     */
    public function alle(Entity $e, string $praefix): array
    {
        $typ = $e->getEntityType();
        $verboten = $this->acl->getScopeForbiddenFieldList($typ, 'read');
        $werte = [];

        foreach ((array) $this->metadata->get(['entityDefs', $typ, 'fields']) as $feld => $defs) {
            if (in_array($feld, self::INTERN, true) || in_array($feld, $verboten, true)
                || in_array($defs['type'] ?? '', self::TYPEN_OHNE, true) || !empty($defs['notStorable']) && ($defs['type'] ?? '') !== 'linkMultiple') {
                continue;
            }

            $werte[$praefix . $feld] = $this->wert($e, $feld, (string) ($defs['type'] ?? ''));
        }

        return $werte;
    }

    private function wert(Entity $e, string $feld, string $typ): string
    {
        $v = $e->get($feld);

        return match ($typ) {
            'date' => $v ? date('d.m.Y', strtotime($v)) : '',
            'datetime', 'datetimeOptional' => $v ? date('d.m.Y', strtotime($v)) : '',
            'bool' => $v ? 'ja' : 'nein',
            'multiEnum', 'array', 'checklist' => implode(', ', (array) $v),
            'link' => (string) ($e->get($feld . 'Name') ?? $this->name($e, $feld)),
            'linkMultiple' => implode(', ', array_values((array) $e->get($feld . 'Names'))),
            'float', 'currency' => $v === null ? '' : number_format((float) $v, 2, ',', '.'),
            default => is_scalar($v) ? (string) $v : '',
        };
    }

    private function name(Entity $e, string $feld): string
    {
        $id = $e->get($feld . 'Id');
        $ziel = $id ? $this->entityManager->getDefs()->getEntity($e->getEntityType())->getRelation($feld)->getForeignEntityType() : null;

        return $ziel ? (string) $this->entityManager->getEntityById($ziel, $id)?->get('name') : '';
    }
}
