<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Verzeichnis;

use Espo\Core\Acl;
use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Error;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Select\SelectBuilderFactory;
use Espo\Core\Utils\Language;
use Espo\Core\Utils\Metadata;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Dokumente\Volltext as Dokumente;
use Espo\ORM\EntityManager;
use Espo\ORM\Query\Part\Condition as Cond;
use Espo\ORM\Query\Part\Expression as Expr;
use Espo\ORM\Query\Part\Where\OrGroup;
use Espo\ORM\Query\SelectBuilder;

/**
 * Volltext im Verzeichnis (Wunsch des Nutzers, 15.12.2026): Umschalter „Spalten | Volltext“ an der Suche. Im Volltext
 * zählen alle Textfelder (lange wie Beschreibung, kurze wie Name) des Datensatzes und die Einträge in seinem Verlauf, bei Dokumenten der
 * erkannte Text aus paperless. Jedes Wort muss irgendwo vorkommen, Teile genügen (Pflegekass findet Pflegekasse) – darum
 * LIKE statt MySQL-Volltextindex, der nur ganze Wörter kennt; für die Datenmenge eines Büros genügt das. Ergebnis sind die
 * Ids für die Liste (die Liste prüft die Rechte selbst noch einmal) und je Treffer die Stelle mit markiertem Wort.
 */
class Volltext
{
    /** Bereiche des Verzeichnisses (clientDefs.BetreuungVerzeichnis.reiter) */
    private const BEREICHE = ['Case', 'Task', 'Meeting', 'Document', 'Account', 'Contact'];
    private const HOECHSTENS = 500;

    public function __construct(
        private EntityManager $entityManager,
        private Metadata $metadata,
        private Language $language,
        private SelectBuilderFactory $selectBuilderFactory,
        private User $user,
        private Acl $acl,
        private Dokumente $dokumente,
    ) {}

    /**
     * @return array{enabled: bool, ids: list<string>, stellen: array<string, string>, mehr: bool}
     * @throws BadRequest
     * @throws Forbidden
     * @throws Error
     */
    public function suche(string $scope, string $q): array
    {
        if (!in_array($scope, self::BEREICHE, true)) {
            throw new BadRequest('Volltext nur in den Bereichen des Verzeichnisses.');
        }

        if (!$this->acl->checkScope($scope, Acl\Table::ACTION_READ)) {
            throw new Forbidden();
        }

        $woerter = self::woerter($q);

        if (!$woerter) {
            return ['enabled' => true, 'ids' => [], 'stellen' => [], 'mehr' => false];
        }

        if ($scope === 'Document') {
            $r = $this->dokumente->treffer(implode(' ', $woerter));

            return ['enabled' => $r['enabled'], 'ids' => array_slice($r['ids'], 0, self::HOECHSTENS),
                'stellen' => $r['stellen'], 'mehr' => count($r['ids']) > self::HOECHSTENS];
        }

        $felder = $this->textfelder($scope);
        $builder = $this->selectBuilderFactory->create()->from($scope)->forUser($this->user)->withStrictAccessControl()
            ->buildQueryBuilder();

        foreach ($woerter as $wort) {
            $enthaelt = '%' . addcslashes($wort, '%_\\') . '%';
            $oder = OrGroup::createBuilder();

            foreach ($felder as $feld) {
                $oder->add(Cond::like(Expr::column($feld), $enthaelt));
            }

            $oder->add(Cond::in(Expr::column('id'), SelectBuilder::create()->from('Note')->select('parentId')
                ->where(['deleted' => false, 'parentType' => $scope, 'type' => 'Post'])
                ->where(Cond::like(Expr::column('post'), $enthaelt))->build()));
            $builder->where($oder->build());
        }

        $zeilen = iterator_to_array($this->entityManager->getRDBRepository($scope)
            ->clone($builder->select(array_merge(['id'], $felder))->limit(0, self::HOECHSTENS + 1)->build())->find());
        $mehr = count($zeilen) > self::HOECHSTENS;
        $zeilen = array_slice($zeilen, 0, self::HOECHSTENS);
        $stellen = [];

        foreach ($zeilen as $zeile) {
            foreach ($felder as $feld) {
                $text = (string) $zeile->get($feld);
                $text = $this->metadata->get(['entityDefs', $scope, 'fields', $feld, 'type']) === 'wysiwyg'
                    ? html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8') : $text;
                $auszug = Dokumente::auszugAus($text, $woerter);

                if ($auszug !== '') {
                    $stellen[$zeile->getId()] = $this->bezeichnung($this->language->translateLabel($feld, 'fields', $scope)) . $auszug;
                    break;
                }
            }
        }

        $ohne = array_values(array_filter(array_map(fn ($z) => $z->getId(), $zeilen), fn ($id) => !isset($stellen[$id])));

        foreach ($ohne ? $this->entityManager->getRDBRepository('Note')->select(['parentId', 'post'])
            ->where(['parentType' => $scope, 'type' => 'Post', 'parentId' => $ohne])->order('createdAt', 'DESC')->find() : [] as $notiz) {
            $id = (string) $notiz->get('parentId');
            // Verlaufseinträge sind Markdown: Hervorhebungen und Code-Zeichen in der Stelle weglassen
            $auszug = isset($stellen[$id]) ? '' : Dokumente::auszugAus(self::ohneMarkdown((string) $notiz->get('post')), $woerter);

            if ($auszug !== '') {
                $stellen[$id] = $this->bezeichnung('Verlauf') . $auszug;
            }
        }

        return ['enabled' => true, 'ids' => array_map(fn ($z) => $z->getId(), $zeilen), 'stellen' => $stellen, 'mehr' => $mehr];
    }

    /**
     * @return list<string> Wörter ab zwei Zeichen, ohne Platzhalter
     */
    public static function woerter(string $q): array
    {
        $woerter = preg_split('/\s+/u', trim(str_replace(['*', '"'], '', mb_substr($q, 0, 200))), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter($woerter, fn ($w) => mb_strlen($w) >= 2));
    }

    public static function ohneMarkdown(string $text): string
    {
        return (string) preg_replace('/\*\*|__|`+/u', '', $text);
    }

    /**
     * Eigene Textfelder eines Bereichs, die in der Datenbank stehen: lange (text, wysiwyg), dann kurze (varchar, z. B.
     * Name). Namen verknüpfter Datensätze (Institution am Vorgang) findet die Suche über die Spalten.
     *
     * @return list<string>
     */
    private function textfelder(string $scope): array
    {
        $lang = [];
        $kurz = [];

        foreach ($this->metadata->get(['entityDefs', $scope, 'fields']) ?? [] as $name => $def) {
            if (!empty($def['notStorable']) || !empty($def['disabled'])) {
                continue;
            }

            match ($def['type'] ?? null) {
                'text', 'wysiwyg' => $lang[] = $name,
                'varchar' => $kurz[] = $name,
                default => null,
            };
        }

        // Lange Texte zuerst: deren Stelle sagt mehr als ein Name, der ohnehin in der Liste steht
        return array_merge($lang, $kurz);
    }

    private function bezeichnung(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ': ';
    }
}
