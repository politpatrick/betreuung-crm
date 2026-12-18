<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Finanzen;

use Espo\ORM\EntityManager;

/**
 * Leistungsart einer Einnahme (Rente, Bürgergeld, Wohngeld …) – Grundlage der Einkommensarten in „Finanzen auf einen
 * Blick“. Für vorhandene Einnahmen ohne Leistungsart wird sie aus dem Namen übernommen, aber nur, wenn genau eine Art
 * passt („Rente“ allein oder „Kindergeld und Wohngeld“ bleiben offen).
 */
class Leistungsart
{
    /** Leistungsart => Suchmuster im Namen (Kleinschreibung) */
    private const MUSTER = [
        'Altersrente' => '/altersrente|regelaltersrente/',
        'Erwerbsminderungsrente' => '/erwerbsminderung|em-rente/',
        'Witwen-/Waisenrente' => '/witwe|witwer|waisen/',
        'Betriebsrente' => '/betriebsrente|zusatzversorgung|vbl/',
        'Bürgergeld' => '/bürgergeld|buergergeld|alg ?ii|hartz/',
        'Grundsicherung im Alter/bei Erwerbsminderung' => '/grundsicherung/',
        'Hilfe zum Lebensunterhalt' => '/hilfe zum lebensunterhalt|\bhlu\b/',
        'Wohngeld' => '/wohngeld/',
        'Kindergeld' => '/kindergeld/',
        'Arbeitslosengeld' => '/arbeitslosengeld(?! ?ii)|\balg ?i?\b(?! ?ii)/',
        'Krankengeld' => '/krankengeld/',
        'Pflegegeld' => '/pflegegeld/',
        'Erwerbseinkommen' => '/\blohn\b|gehalt|minijob/',
        'Werkstattlohn' => '/werkstatt|wfbm/',
        'Unterhalt' => '/unterhalt(?!s?vorschuss)/',
        'Unterhaltsvorschuss' => '/unterhaltsvorschuss|\buvg\b/',
        'Elterngeld' => '/elterngeld/',
        'Mutterschaftsgeld' => '/mutterschaftsgeld/',
        'BAföG' => '/baf(ö|oe)g/',
        'Berufsausbildungsbeihilfe' => '/berufsausbildungsbeihilfe|\bbab\b/',
        'Opferentschädigung (SGB XIV)' => '/opferentsch|sgb xiv|\boeg\b/',
    ];

    public function __construct(private EntityManager $entityManager) {}

    public static function ausName(string $name): ?string
    {
        $n = mb_strtolower($name);
        $treffer = array_keys(array_filter(self::MUSTER, fn ($m) => preg_match($m, $n) === 1));

        // „Werkstattlohn“ enthält auch „lohn“: die spezifischere Art gewinnt
        if (in_array('Werkstattlohn', $treffer, true)) {
            $treffer = array_values(array_diff($treffer, ['Erwerbseinkommen']));
        }

        return count($treffer) === 1 ? $treffer[0] : null;
    }

    /**
     * Bestand (Installation/Update): Einnahmen ohne Leistungsart nach dem Namen einordnen.
     *
     * @return int Anzahl eingeordneter Einnahmen
     */
    public function bestand(): int
    {
        $n = 0;

        foreach ($this->entityManager->getRDBRepository('BetreuungZahlung')
            ->where(['richtung' => 'Einnahme', 'OR' => [['leistungsart' => null], ['leistungsart' => '']]])->find() as $z) {
            $art = self::ausName((string) $z->get('name'));

            if ($art) {
                $this->entityManager->getQueryExecutor()->execute($this->entityManager->getQueryBuilder()->update()
                    ->in('BetreuungZahlung')->set(['leistungsart' => $art])->where(['id' => $z->getId()])->build());
                $n++;
            }
        }

        return $n;
    }
}
