<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Migration;

use Espo\ORM\EntityManager;

/**
 * Rollen Betreuer/in, Büro/Verwaltung, Nur lesen (Vertretung/Praktikum) und das Beispielteam. Vorhandene Rollen bekommen
 * nur Rechte für neue Objekte; was jemand eingestellt hat, bleibt. Betreuer/in sieht das Audit-Protokoll (14c).
 */
class Rollen implements Schritt
{
    private const TEAM = 'Vertretungsgruppe A';

    public function __construct(private EntityManager $entityManager) {}

    public function ausfuehren(string $dateien): void
    {
        $entityManager = $this->entityManager;
        foreach ($this->getRoles() as $name => $data) {
            $exists = $entityManager->getRDBRepository('Role')->where(['name' => $name])->findOne();

            if ($exists) {
                // Upgrade: add permissions for new scopes, never overwrite existing ones.
                $current = (array) ($exists->get('data') ?? []);
                $missing = array_diff_key($data, $current);

                if ($missing) {
                    $exists->set('data', (object) array_merge($current, $missing));
                    $entityManager->saveEntity($exists);
                }

                // Änderungsprotokoll (14c): Betreuer:innen sehen alte Werte – nur wenn noch nichts eingestellt ist
                if ($name === 'Betreuer/in' && $exists->get('auditPermission') === 'not-set') {
                    $exists->set('auditPermission', 'yes');
                    $entityManager->saveEntity($exists);
                }

                continue;
            }

            $entityManager->createEntity('Role', [
                'name' => $name,
                'data' => $data,
                'fieldData' => (object) [],
                'assignmentPermission' => 'team',
                'userPermission' => 'team',
                'exportPermission' => $name === 'Büro/Verwaltung' ? 'yes' : 'no',
                'massUpdatePermission' => $name === 'Nur lesen (Vertretung/Praktikum)' ? 'no' : 'yes',
                'portalPermission' => 'no',
                'groupEmailAccountPermission' => 'no',
                'dataPrivacyPermission' => 'no',
                'auditPermission' => $name === 'Betreuer/in' ? 'yes' : 'no',
            ]);
        }

        if (!$entityManager->getRDBRepository('Team')->where(['name' => self::TEAM])->findOne()) {
            $entityManager->createEntity('Team', ['name' => self::TEAM]);
        }
    }

    /**
     * @return array<string, array<string, array<string, string>|bool>>
     */
    private function getRoles(): array
    {
        $full = fn (string $level, string $delete = 'own') =>
            ['create' => 'yes', 'read' => $level, 'edit' => $level, 'delete' => $delete, 'stream' => $level];
        $read = fn (string $level) =>
            ['create' => 'no', 'read' => $level, 'edit' => 'no', 'delete' => 'no', 'stream' => $level];
        $noStream = fn (array $a) => array_diff_key($a, ['stream' => true]);
        $shared = ['create' => 'yes', 'read' => 'all', 'edit' => 'all', 'delete' => 'no', 'stream' => 'all'];

        return [
            'Betreuer/in' => [
                'BetreuungZahlung' => $noStream($full('team')),
                'BetreuungVermoegen' => $noStream($full('team')),
                'BetreuungVermoegensstand' => $noStream($full('team')),
                'BetreuungBuchung' => $noStream($full('team')),
                'BetreuungMerkmal' => $noStream($full('team')),
                'BetreuungRegistrierung' => $noStream($full('own')),
                'BetreuungMitteilung' => $noStream($full('own')),
                'BetreuungVertretung' => $noStream(['create' => 'yes', 'read' => 'all', 'edit' => 'own', 'delete' => 'own']),
                'BetreuungAngabe' => $noStream($full('team')),
                'BetreuungZiel' => $noStream($full('team')),
                'BetreuungAufgabenvorlage' => $noStream($read('all')),
                'BetreuungStandardvorgang' => $noStream($read('all')),
                'BetreuungGenehmigung' => $noStream($full('team')),
                'BetreuungPosteingang' => true,
                'BetreuungBriefvorlage' => $noStream($read('all')),
                'BetreuungAbsenderprofil' => $noStream($read('all')),
                'BetreuungFeld' => $noStream($read('all')),
                'BetreuungFormular' => $noStream($read('all')),
                'BetreuungAbrechnung' => $noStream($full('team')),
                'BetreuungAbrechnungsvorlage' => $noStream($read('all')),
                'Betreuter' => $full('team', 'no'),
                'Case' => $full('team'),
                'Task' => $full('team'),
                'Meeting' => $full('team'),
                'Call' => $full('team'),
                'Document' => $noStream($full('team')),
                'Email' => ['create' => 'yes', 'read' => 'team', 'edit' => 'own', 'delete' => 'own'],
                'Account' => $shared,
                'Contact' => $shared,
                // Zugang absichern (Plan 2): im strengen Rechtemodus wäre ein nicht geregelter Bereich gesperrt
                'BetreuungLoeschung' => $noStream($read('team')),
                'Calendar' => true,
                'EmailTemplate' => $noStream(['create' => 'yes', 'read' => 'all', 'edit' => 'own', 'delete' => 'own']),
                'GlobalStream' => false,
                'Import' => false,
                'KnowledgeBaseArticle' => $noStream($read('all')),
                'Team' => ['read' => 'all'],
                'Template' => $noStream($read('all')),
                'User' => ['read' => 'all', 'edit' => 'own'],
                'WorkingTimeCalendar' => false,
            ],
            'Büro/Verwaltung' => [
                'BetreuungZahlung' => $noStream($full('all')),
                'BetreuungVermoegen' => $noStream($full('all')),
                'BetreuungVermoegensstand' => $noStream($full('all')),
                'BetreuungBuchung' => $noStream($full('all')),
                'BetreuungMerkmal' => $noStream($full('all')),
                'BetreuungRegistrierung' => $noStream($full('all')),
                'BetreuungMitteilung' => $noStream($full('all')),
                'BetreuungVertretung' => $noStream($full('all', 'all')),
                'BetreuungAngabe' => $noStream($full('all')),
                'BetreuungZiel' => $noStream($full('all')),
                'BetreuungAufgabenvorlage' => $noStream($full('all', 'no')),
                'BetreuungStandardvorgang' => $noStream($full('all', 'no')),
                'BetreuungGenehmigung' => $noStream($full('all')),
                'BetreuungPosteingang' => true,
                'BetreuungBriefvorlage' => $noStream($full('all', 'no')),
                'BetreuungAbsenderprofil' => $noStream($full('all', 'no')),
                'BetreuungFeld' => $noStream($read('all')),
                'BetreuungFormular' => $noStream($full('all', 'no')),
                'BetreuungAbrechnung' => $noStream($full('all')),
                'BetreuungAbrechnungsvorlage' => $noStream($full('all', 'no')),
                'Betreuter' => $full('all', 'no'),
                'Case' => $full('all', 'no'),
                'Task' => $full('all'),
                'Meeting' => $full('all'),
                'Call' => $full('all'),
                'Document' => $noStream($full('all')),
                'Email' => ['create' => 'yes', 'read' => 'team', 'edit' => 'own', 'delete' => 'own'],
                'Account' => $shared,
                'Contact' => $shared,
                // Zugang absichern (Plan 2): im strengen Rechtemodus wäre ein nicht geregelter Bereich gesperrt
                'BetreuungLoeschung' => $noStream($full('all', 'no')),
                'Calendar' => true,
                'EmailTemplate' => $noStream($full('all', 'all')),
                'GlobalStream' => true,
                'Import' => true,
                'KnowledgeBaseArticle' => $noStream($full('all', 'all')),
                'Team' => ['read' => 'all'],
                'Template' => $noStream($full('all', 'all')),
                'User' => ['read' => 'all', 'edit' => 'own'],
                'WorkingTimeCalendar' => true,
            ],
            'Nur lesen (Vertretung/Praktikum)' => [
                'BetreuungZahlung' => $noStream($read('team')),
                'BetreuungVermoegen' => $noStream($read('team')),
                'BetreuungVermoegensstand' => $noStream($read('team')),
                'BetreuungBuchung' => $noStream($read('team')),
                'BetreuungMerkmal' => $noStream($read('team')),
                'BetreuungRegistrierung' => $noStream($read('own')),
                'BetreuungMitteilung' => $noStream($read('own')),
                'BetreuungVertretung' => $noStream($read('all')),
                'BetreuungAngabe' => $noStream($read('team')),
                'BetreuungZiel' => $noStream($read('team')),
                'BetreuungAufgabenvorlage' => $noStream($read('all')),
                'BetreuungStandardvorgang' => $noStream($read('all')),
                'BetreuungGenehmigung' => $noStream($read('team')),
                'BetreuungPosteingang' => false,
                'BetreuungBriefvorlage' => $noStream($read('all')),
                'BetreuungAbsenderprofil' => $noStream($read('all')),
                'BetreuungFeld' => $noStream($read('all')),
                'BetreuungFormular' => $noStream($read('all')),
                'BetreuungAbrechnung' => $noStream($read('team')),
                'BetreuungAbrechnungsvorlage' => $noStream($read('all')),
                'Betreuter' => $read('team'),
                'Case' => $read('team'),
                'Task' => $read('team'),
                'Meeting' => $read('team'),
                'Call' => $read('team'),
                'Document' => $noStream($read('team')),
                'Email' => ['create' => 'no', 'read' => 'own', 'edit' => 'no', 'delete' => 'no'],
                'Account' => $read('all'),
                'Contact' => $read('all'),
                // Zugang absichern (Plan 2): im strengen Rechtemodus wäre ein nicht geregelter Bereich gesperrt
                'BetreuungLoeschung' => false,
                'Calendar' => true,
                'EmailTemplate' => $noStream($read('all')),
                'GlobalStream' => false,
                'Import' => false,
                'KnowledgeBaseArticle' => $noStream($read('all')),
                'Team' => ['read' => 'all'],
                'Template' => $noStream($read('all')),
                'User' => ['read' => 'all', 'edit' => 'own'],
                'WorkingTimeCalendar' => false,
            ],
        ];
    }
}
