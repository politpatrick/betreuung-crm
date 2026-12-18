<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Migration;

use Espo\Core\Utils\Config;
use Espo\Core\Utils\Config\ConfigWriter;
use Espo\Core\Utils\Metadata;
use Espo\ORM\EntityManager;

/**
 * Kataloge: Standardvorgänge und Aufgabenvorlagen aus den Metadaten anlegen bzw. erneuern (geänderte bleiben, gelöschte
 * kommen nicht wieder), alte Vorgangsvorlagen aus 1.15.0 übernehmen und vorhandene Vorgänge einem Standardvorgang
 * zuordnen. Bei der ersten Anlage kommen die Kataloge ins Menü (der Schritt Menue fasst sie unter „Vorlagen“ zusammen).
 */
class Kataloge implements Schritt
{
    public function __construct(
        private EntityManager $entityManager,
        private Metadata $metadata,
        private Config $config,
        private ConfigWriter $configWriter,
    ) {}

    public function ausfuehren(string $dateien): void
    {
        $entityManager = $this->entityManager;
        $this->vorgangsvorlagenUmstellen($entityManager);
        $erstmals = !$entityManager->getRDBRepository('BetreuungAufgabenvorlage')->count();
        $erstmalsStandard = !$entityManager->getRDBRepository('BetreuungStandardvorgang')->count();
        $this->createStandardvorgaenge($entityManager);
        $this->createAufgabenvorlagen($entityManager);
        $this->vorgaengeZuordnen($entityManager);

        $tabList = $this->config->get('tabList') ?? [];
        $neu = $tabList;
        $erstmals && !in_array('BetreuungAufgabenvorlage', $neu, true) && $neu[] = 'BetreuungAufgabenvorlage';
        $erstmalsStandard && !in_array('BetreuungStandardvorgang', $neu, true) && $neu[] = 'BetreuungStandardvorgang';

        if ($neu !== $tabList) {
            $this->configWriter->set('tabList', $neu);
            $this->configWriter->save();
        }
    }

    /**
     * Mitgelieferte Aufgabenvorlagen (metadata/app/betreuungAufgabenvorlagen) anlegen bzw. erneuern. Kennung + Prüfsumme:
     * vom Nutzer geänderte Vorlagen bleiben, gelöschte kommen nicht wieder.
     */
    private function createAufgabenvorlagen(EntityManager $entityManager): void
    {
        $felder = ['name', 'vorgangsart', 'vorgangName', 'rolle', 'stammblattBereich', 'stammblattMerkmal', 'beschreibung', 'aufgaben', 'hinweise'];
        $summe = fn (array $w) => md5((string) json_encode(array_map(fn ($f) => (string) ($w[$f] ?? ''), $felder)));
        $repo = $entityManager->getRDBRepository('BetreuungAufgabenvorlage');
        $pdo = $entityManager->getPDO();

        foreach ((array) $this->metadata->get(['app', 'betreuungAufgabenvorlagen', 'vorlagen']) as $def) {
            $neu = array_intersect_key($def, array_flip($felder));
            $vorhanden = $repo->where(['kennung' => $def['kennung']])->findOne();

            // Thema der Vorlage: Standardvorgang über seine Kennung (nur setzen, wenn noch keiner gewählt ist)
            $sv = !empty($def['standardvorgang'])
                ? $entityManager->getRDBRepository('BetreuungStandardvorgang')->where(['kennung' => $def['standardvorgang']])->findOne() : null;

            if ($vorhanden) {
                $jetzt = $summe(array_map(fn ($f) => $vorhanden->get($f), array_combine($felder, $felder)));

                if ($jetzt === $vorhanden->get('standardHash') && $jetzt !== $summe($neu)) {
                    // unveränderte Vorlage folgt dem Katalog – auch beim Thema (z. B. Wohnungsauflösung, 1.78.0)
                    $vorhanden->set($neu + ['standardHash' => $summe($neu)] + ($sv ? ['standardvorgangId' => $sv->getId()] : []));
                }

                $sv && !$vorhanden->get('standardvorgangId') && $vorhanden->set('standardvorgangId', $sv->getId());
                $vorhanden->isAttributeChanged('standardHash') || $vorhanden->isAttributeChanged('standardvorgangId')
                    ? $entityManager->saveEntity($vorhanden) : null;

                continue;
            }

            $neu['standardvorgangId'] = $sv?->getId();
            $geloescht = $pdo->prepare('SELECT COUNT(*) FROM betreuung_aufgabenvorlage WHERE kennung = ? AND deleted = 1');
            $geloescht->execute([$def['kennung']]);

            if (!$geloescht->fetchColumn()) {
                $entityManager->createEntity('BetreuungAufgabenvorlage', $neu + ['kennung' => $def['kennung'], 'aktiv' => true,
                    'standardHash' => $summe($neu)]);
            }
        }
    }

    /**
     * Mitgelieferte Standardvorgänge (metadata/app/betreuungStandardvorgaenge) anlegen bzw. erneuern – wie bei den
     * Aufgabenvorlagen: geänderte bleiben, gelöschte kommen nicht wieder.
     */
    private function createStandardvorgaenge(EntityManager $entityManager): void
    {
        $felder = ['name', 'vorgangsart', 'aufgabenkreis', 'rollen', 'stammblattZeilen', 'signale', 'beschreibung', 'hinweise'];
        $summe = fn (array $w) => md5((string) json_encode(array_map(fn ($f) => (string) ($w[$f] ?? ''), $felder)));
        $repo = $entityManager->getRDBRepository('BetreuungStandardvorgang');
        $pdo = $entityManager->getPDO();

        foreach ((array) $this->metadata->get(['app', 'betreuungStandardvorgaenge', 'vorgaenge']) as $def) {
            $neu = array_intersect_key($def, array_flip($felder));
            $vorhanden = $repo->where(['kennung' => $def['kennung']])->findOne();

            if ($vorhanden) {
                $jetzt = $summe(array_map(fn ($f) => $vorhanden->get($f), array_combine($felder, $felder)));

                if ($jetzt === $vorhanden->get('standardHash') && $jetzt !== $summe($neu)) {
                    $vorhanden->set($neu + ['standardHash' => $summe($neu)]);
                    $entityManager->saveEntity($vorhanden);
                }

                continue;
            }

            $geloescht = $pdo->prepare('SELECT COUNT(*) FROM betreuung_standardvorgang WHERE kennung = ? AND deleted = 1');
            $geloescht->execute([$def['kennung']]);

            if (!$geloescht->fetchColumn()) {
                $entityManager->createEntity('BetreuungStandardvorgang', $neu + ['kennung' => $def['kennung'], 'aktiv' => true,
                    'standardHash' => $summe($neu)]);
            }
        }
    }

    /**
     * Bestand mitziehen: vorhandene Vorgänge ohne Standardvorgang über ihren Namen zuordnen (gleicher Name, bekannte
     * Varianten, „Mietwohnung …“). Ändert nur das leere Feld „Standardvorgang“.
     */
    private function vorgaengeZuordnen(EntityManager $entityManager): void
    {
        $standard = [];

        foreach ($entityManager->getRDBRepository('BetreuungStandardvorgang')->where(['kennung!=' => null])->find() as $sv) {
            $standard[(string) $sv->get('kennung')] = $sv;
            $standard['name:' . mb_strtolower((string) $sv->get('name'))] = $sv;
        }

        $varianten = ['pflegeheim' => 'einrichtung', 'heim' => 'einrichtung', 'medizinische unterlagen' => 'medizin',
            'pflegeversicherung' => 'pflegekasse', 'jobcenter' => 'buergergeld', 'sozialhilfe' => 'grundsicherung', 'grundsicherung' => 'grundsicherung'];

        foreach ($entityManager->getRDBRepository('Case')->where(['standardvorgangId' => null, 'betreuterId!=' => null])->find() as $c) {
            $name = mb_strtolower(trim((string) $c->get('name')));
            $sv = $standard['name:' . $name] ?? (isset($varianten[$name]) ? ($standard[$varianten[$name]] ?? null) : null)
                ?? (str_starts_with($name, 'mietwohnung') ? ($standard['mietwohnung'] ?? null) : null);

            if ($sv) {
                $c->set('standardvorgangId', $sv->getId());
                $entityManager->saveEntity($c, ['skipHooks' => true, 'silent' => true]);
            }
        }
    }

    /**
     * 1.15.0 → 1.16: Vorgangsvorlagen werden Aufgabenvorlagen (ADR 0001). Eigene oder geänderte Vorlagen übernehmen,
     * dann die alte Tabelle und die Vorgangs-Felder aus 1.15.0 entfernen (Ergebnis gehört an die Aufgabe).
     */
    private function vorgangsvorlagenUmstellen(EntityManager $entityManager): void
    {
        $pdo = $entityManager->getPDO();

        if (!$pdo->query("SHOW TABLES LIKE 'betreuung_vorgangsvorlage'")->fetchColumn()) {
            return;
        }

        $felder = ['name', 'vorgangsart', 'rolle', 'stammblattBereich', 'stammblattMerkmal', 'beschreibung', 'aufgaben', 'hinweise'];
        $spalten = ['name', 'vorgangsart', 'rolle', 'stammblatt_bereich', 'stammblatt_merkmal', 'beschreibung', 'aufgaben', 'hinweise'];
        $summe = fn (array $w) => md5((string) json_encode(array_map(fn ($f) => (string) ($w[$f] ?? ''), $felder)));

        foreach ($pdo->query('SELECT kennung, standard_hash, aktiv, ' . implode(', ', $spalten)
            . ' FROM betreuung_vorgangsvorlage WHERE deleted = 0')->fetchAll(\PDO::FETCH_ASSOC) as $alt) {
            $werte = array_combine($felder, array_map(fn ($sp) => $alt[$sp], $spalten));

            // unveränderte mitgelieferte kommen ohnehin neu; eigene bzw. geänderte übernehmen
            if ($alt['kennung'] && $summe($werte) === $alt['standard_hash']) {
                continue;
            }

            $entityManager->createEntity('BetreuungAufgabenvorlage', $werte + ['aktiv' => (bool) $alt['aktiv']]);
        }

        $pdo->exec('DROP TABLE betreuung_vorgangsvorlage');

        foreach (['vorlage_id', 'stammblatt_bereich', 'stammblatt_merkmal', 'ergebnis', 'ergebnis_ab', 'ergebnis_uebernehmen',
            'ergebnis_uebernommen'] as $spalte) {
            $pdo->exec("ALTER TABLE `case` DROP COLUMN IF EXISTS `$spalte`");
        }
    }
}
