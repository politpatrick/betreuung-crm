<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Classes\Select;

use Espo\Core\Select\Text\Filter;
use Espo\Core\Select\Text\Filter\Data;
use Espo\Core\Select\Text\MetadataProvider;
use Espo\Core\Utils\Language;
use Espo\Core\Utils\Metadata;
use Espo\ORM\Entity;
use Espo\ORM\Query\Part\Condition as Cond;
use Espo\ORM\Query\Part\Expression as Expr;
use Espo\ORM\Query\Part\Where\AndGroup;
use Espo\ORM\Query\Part\Where\OrGroup;
use Espo\ORM\Query\Part\WhereItem;
use Espo\ORM\Query\SelectBuilder;
use Espo\Tools\Layout\LayoutProvider;

/**
 * Suchfeld über den Listen (Wunsch des Nutzers, 14.12.2026): sucht über alle Spalten der Liste, dazu die Felder aus
 * entityDefs.collection.textFilterFields. Jedes Wort muss in irgendeiner Spalte vorkommen (Teile genügen, Groß-/
 * Kleinschreibung egal). Je Spaltentyp: Text und Zahlen direkt, verknüpfte Namen über einen Join (mehrere Personen ohne
 * Dopplung), Absender/Empfänger und „Bezieht sich auf“ (wechselnder Bereich) über Unterabfragen, Auswahlfelder über ihre
 * Bezeichnung, Datum als 24.11.2026, 11.2026 oder 2026. Eingetragen in selectDefs.<Bereich>.textFilterClassName.
 */
class AlleSpalten implements Filter
{
    /** @var array<string, true> bereits verknüpfte Links */
    private array $joins = [];

    public function __construct(
        private string $entityType,
        private Metadata $metadata,
        private MetadataProvider $metadataProvider,
        private Language $language,
        private LayoutProvider $layoutProvider,
    ) {}

    public function apply(SelectBuilder $queryBuilder, Data $data): void
    {
        $woerter = preg_split('/\s+/u', trim(str_replace('*', '', $data->getFilter())), -1, PREG_SPLIT_NO_EMPTY);

        if (!$woerter) {
            return;
        }

        $felder = $this->felder();
        $alle = AndGroup::createBuilder();

        foreach ($woerter as $wort) {
            $eines = OrGroup::createBuilder();

            foreach ($felder as $feld) {
                foreach ($this->bedingungen($queryBuilder, $feld, $wort) as $bedingung) {
                    $eines->add($bedingung);
                }
            }

            $gruppe = $eines->build();
            $alle->add($gruppe->getItemCount() ? $gruppe : Cond::equal(Expr::column('id'), null));
        }

        $queryBuilder->where($alle->build());
    }

    /**
     * Spalten der Liste, dann die Suchfelder aus den Metadaten (ohne Dopplung).
     *
     * @return list<string>
     */
    private function felder(): array
    {
        $layout = json_decode($this->layoutProvider->get($this->entityType, 'list') ?? '[]', true) ?: [];
        $namen = array_map(fn ($spalte) => (string) ($spalte['name'] ?? ''), $layout);
        $namen = array_merge($namen, $this->metadata->get(['entityDefs', $this->entityType, 'collection', 'textFilterFields']) ?? []);

        return array_values(array_unique(array_filter($namen)));
    }

    /**
     * @return list<WhereItem>
     */
    private function bedingungen(SelectBuilder $qb, string $feld, string $wort): array
    {
        $enthaelt = '%' . addcslashes($wort, '%_\\') . '%';

        // Feld eines verknüpften Datensatzes (z. B. betreuter.lastName aus textFilterFields)
        if (str_contains($feld, '.')) {
            [$link] = explode('.', $feld);
            $this->verknuepfen($qb, $link);

            return [Cond::like(Expr::column($feld), $enthaelt)];
        }

        $typ = $this->metadata->get(['entityDefs', $this->entityType, 'fields', $feld, 'type']);

        switch ($typ) {
            case 'link':
            case 'linkMultiple':
            case 'linkOne':
                $ziel = $this->metadata->get(['entityDefs', $this->entityType, 'links', $feld, 'entity']);

                if (!$ziel) {
                    return [];
                }

                $this->verknuepfen($qb, $feld);

                return array_map(fn ($spalte) => Cond::like(Expr::column("$feld.$spalte"), $enthaelt), $this->namensspalten($ziel));

            case 'linkParent':
                return $this->bezugBedingungen($feld, $enthaelt);

            case 'enum':
            case 'multiEnum':
            case 'array':
                return $this->auswahlBedingungen($feld, $wort);

            case 'date':
            case 'datetime':
            case 'datetimeOptional':
                return $this->datumBedingungen($feld, $typ, $wort);

            case 'int':
            case 'autoincrement':
            case 'float':
                return ctype_digit($wort) ? [Cond::equal(Expr::column($feld), (int) $wort)] : [];

            case 'personName':
                // Der Name einer Person ist keine Spalte, sondern Vor- und Nachname
                return [Cond::like(Expr::column('firstName'), $enthaelt), Cond::like(Expr::column('lastName'), $enthaelt)];

            case 'bool':
            case null:
                return [];
        }

        // Text, Adresse, Webseite, E-Mail, Telefon: E-Mail und Telefon liegen in eigenen Tabellen (Join wie EspoCRM)
        if ($this->metadataProvider->getAttributeType($this->entityType, $feld) === Entity::FOREIGN) {
            $link = $this->metadataProvider->getAttributeRelationParam($this->entityType, $feld);

            if (!$link) {
                return [];
            }

            $this->verknuepfen($qb, $link);
        }

        return [Cond::like(Expr::column($feld), $enthaelt)];
    }

    private function verknuepfen(SelectBuilder $qb, string $link): void
    {
        if (isset($this->joins[$link])) {
            return;
        }

        $this->joins[$link] = true;
        $qb->leftJoin($link);

        // Mehrere Personen an einem Dokument: ohne distinct erschiene das Dokument je Person einmal
        if (in_array($this->metadataProvider->getRelationType($this->entityType, $link), [Entity::HAS_MANY, Entity::MANY_MANY], true)) {
            $qb->distinct();
        }
    }

    /**
     * Namensspalten eines Bereichs: Personen über Vor- und Nachname, sonst name.
     *
     * @return list<string>
     */
    private function namensspalten(string $scope): array
    {
        return $this->metadata->get(['entityDefs', $scope, 'fields', 'name', 'type']) === 'personName'
            ? ['firstName', 'lastName'] : ['name'];
    }

    /**
     * Absender, Empfänger, „Bezieht sich auf“: je möglichem Bereich die passenden Datensätze per Unterabfrage.
     *
     * @return list<WhereItem>
     */
    private function bezugBedingungen(string $feld, string $enthaelt): array
    {
        $bereiche = $this->metadata->get(['entityDefs', $this->entityType, 'fields', $feld, 'entityList'])
            ?? $this->metadata->get(['entityDefs', $this->entityType, 'links', $feld, 'entityList']) ?? [];
        $liste = [];

        foreach ($bereiche as $bereich) {
            $passend = OrGroup::createBuilder();

            foreach ($this->namensspalten($bereich) as $spalte) {
                $passend->add(Cond::like(Expr::column($spalte), $enthaelt));
            }

            $unter = SelectBuilder::create()->from($bereich)->select('id')
                ->where(['deleted' => false])->where($passend->build())->build();

            $liste[] = AndGroup::createBuilder()
                ->add(Cond::equal(Expr::column($feld . 'Type'), $bereich))
                ->add(Cond::in(Expr::column($feld . 'Id'), $unter))
                ->build();
        }

        return $liste;
    }

    /**
     * Auswahlfelder: Werte, deren Bezeichnung das Wort enthält.
     *
     * @return list<WhereItem>
     */
    private function auswahlBedingungen(string $feld, string $wort): array
    {
        $optionen = $this->metadata->get(['entityDefs', $this->entityType, 'fields', $feld, 'options']) ?? [];
        $typ = $this->metadata->get(['entityDefs', $this->entityType, 'fields', $feld, 'type']);
        $werte = array_values(array_filter($optionen, fn ($wert) => $wert !== '' && $wert !== null && (
            mb_stripos((string) $this->language->translateOption($wert, $feld, $this->entityType), $wort) !== false
            || mb_stripos((string) $wert, $wort) !== false)));

        if (!$werte) {
            return [];
        }

        // Mehrfachauswahl liegt als JSON-Liste in einer Spalte
        if ($typ !== 'enum') {
            return array_map(fn ($wert) => Cond::like(Expr::column($feld), '%"' . addcslashes((string) $wert, '%_\\"') . '"%'), $werte);
        }

        return [Cond::in(Expr::column($feld), $werte)];
    }

    /**
     * Datum als 24.11.2026 (Tag), 11.2026 (Monat) oder 2026 (Jahr).
     *
     * @return list<WhereItem>
     */
    private function datumBedingungen(string $feld, string $typ, string $wort): array
    {
        $bereich = self::zeitraum($wort);

        if (!$bereich) {
            return [];
        }

        [$von, $bis] = $bereich;

        if ($typ === 'date') {
            return [AndGroup::createBuilder()->add(Cond::greaterOrEqual(Expr::column($feld), $von))
                ->add(Cond::less(Expr::column($feld), $bis))->build()];
        }

        $liste = [AndGroup::createBuilder()->add(Cond::greaterOrEqual(Expr::column($feld), "$von 00:00:00"))
            ->add(Cond::less(Expr::column($feld), "$bis 00:00:00"))->build()];

        // Ganztägige Einträge (Datum ohne Uhrzeit) stehen in <feld>Date
        if ($typ === 'datetimeOptional') {
            $liste[] = AndGroup::createBuilder()->add(Cond::greaterOrEqual(Expr::column($feld . 'Date'), $von))
                ->add(Cond::less(Expr::column($feld . 'Date'), $bis))->build();
        }

        return $liste;
    }

    /**
     * @return ?array{string, string} [von, bis) als Y-m-d
     */
    public static function zeitraum(string $wort): ?array
    {
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $wort, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            $tag = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);

            return [$tag, date('Y-m-d', strtotime("$tag +1 day"))];
        }

        if (preg_match('/^(\d{1,2})\.(\d{4})$/', $wort, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 12) {
            $monat = sprintf('%04d-%02d-01', $m[2], $m[1]);

            return [$monat, date('Y-m-d', strtotime("$monat +1 month"))];
        }

        if (preg_match('/^(19|20)\d{2}$/', $wort)) {
            return ["$wort-01-01", ((int) $wort + 1) . '-01-01'];
        }

        return null;
    }
}
