<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Migration;

use Espo\Modules\Betreuung\Tools\Finanzen\Iban;
use Espo\Modules\Betreuung\Tools\Finanzen\IbanZuordnung;
use Espo\ORM\EntityManager;

/**
 * IBAN (Plan 28), Bestand: Konten ohne IBAN, deren „Nummer“ eine gültige IBAN ist, bekommen sie; Buchungen mit IBAN
 * und ohne Gegenseite im Adressbuch werden zugeordnet, wo das eindeutig geht.
 */
class Ibans implements Schritt
{
    public function __construct(
        private EntityManager $entityManager,
        private IbanZuordnung $zuordnung,
    ) {}

    public function ausfuehren(string $dateien): void
    {
        $pdo = $this->entityManager->getPDO();

        foreach ($pdo->query("SELECT id, nummer FROM betreuung_vermoegen WHERE deleted = 0 AND (iban IS NULL OR iban = '') AND nummer <> ''")
            ->fetchAll(\PDO::FETCH_ASSOC) as $k) {
            Iban::gueltig($k['nummer']) && $pdo->prepare('UPDATE betreuung_vermoegen SET iban = ? WHERE id = ?')
                ->execute([Iban::kompakt($k['nummer']), $k['id']]);
        }

        foreach ($pdo->query("SELECT id, iban FROM betreuung_buchung WHERE deleted = 0 AND partner_id IS NULL AND iban <> ''")
            ->fetchAll(\PDO::FETCH_ASSOC) as $b) {
            $p = $this->zuordnung->finde($b['iban']);
            $p && $pdo->prepare('UPDATE betreuung_buchung SET partner_type = ?, partner_id = ? WHERE id = ?')->execute([$p['typ'], $p['id'], $b['id']]);
        }
    }
}
