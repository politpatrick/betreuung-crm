<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Akte;

use Espo\Core\Acl;
use Espo\Core\Utils\Metadata;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use RuntimeException;
use ZipArchive;

/**
 * Akte ausgliedern (Plan 2c.9): Übergabe-/Archivpaket als ZIP – alle Daten der Person als JSON (je Bereich eine Datei),
 * der Aktenauszug als HTML, auf Wunsch die Dokumentdateien und ein LIESMICH. Für Abgabe, Betreuerwechsel und als
 * Grundlage für das Löschkonzept. Nur, was der Benutzer lesen darf; technische Hilfsfelder fehlen.
 */
class Aktenpaket
{
    public function __construct(
        private EntityManager $entityManager,
        private Metadata $metadata,
        private Acl $acl,
        private User $user,
        private Beteiligte $beteiligte,
        private Aktenauszug $auszug,
    ) {}

    /** ZIP als temporäre Datei; der Aufrufer löscht sie nach dem Senden. */
    public function zip(Entity $p, bool $mitDokumenten): string
    {
        $pfad = tempnam(sys_get_temp_dir(), 'akte');
        $zip = new ZipArchive();

        if ($zip->open($pfad, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Das Paket ließ sich nicht anlegen.');
        }

        $id = $p->getId();
        $repo = fn (string $typ) => $this->entityManager->getRDBRepository($typ);
        $liste = fn (string $typ, array $wo) => array_values(array_map(fn ($e) => $this->daten($e),
            array_filter(iterator_to_array($repo($typ)->where($wo)->find()), fn ($e) => $this->acl->checkEntityRead($e))));
        $json = fn (string $name, mixed $daten) => $zip->addFromString('daten/' . $name . '.json',
            (string) json_encode($daten, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $vorgaenge = $liste('Case', ['betreuterId' => $id]);
        $vorgangIds = array_column($vorgaenge, 'id');

        $json('person', $this->daten($p));
        $json('merkmale', $liste('BetreuungMerkmal', ['betreuterId' => $id]));
        $json('angaben', $liste('BetreuungAngabe', ['betreuterId' => $id]));
        $json('ziele', $liste('BetreuungZiel', ['betreuterId' => $id]));
        $json('zahlungen', $liste('BetreuungZahlung', ['betreuterId' => $id]));
        $json('vermoegen', array_map(fn ($po) => $po + ['staende' => $liste('BetreuungVermoegensstand', ['postenId' => $po['id']]),
            'buchungen' => $liste('BetreuungBuchung', ['postenId' => $po['id']])],
            $liste('BetreuungVermoegen', ['betreuterId' => $id])));
        $json('genehmigungen', $liste('BetreuungGenehmigung', ['betreuterId' => $id]));
        $json('vorgaenge', $vorgaenge);
        $json('aufgaben', $liste('Task', ['OR' => [['betreuterId' => $id], ['parentType' => 'Betreuter', 'parentId' => $id],
            ...($vorgangIds ? [['parentType' => 'Case', 'parentId' => $vorgangIds]] : [])]]));
        $json('kontakte', [...array_map(fn ($k) => $k + ['typ' => 'Meeting'], $liste('Meeting', ['parentType' => 'Betreuter', 'parentId' => $id])),
            ...array_map(fn ($k) => $k + ['typ' => 'Call'], $liste('Call', ['parentType' => 'Betreuter', 'parentId' => $id]))]);
        $json('beteiligte', array_map(function ($z) {
            $e = $this->entityManager->getEntityById($z['typ'], $z['id']);

            return $z + ['stammdaten' => $e && $this->acl->checkEntityRead($e) ? $this->daten($e) : null];
        }, $this->beteiligte->liste($id)));

        $doks = [];
        $namen = [];

        foreach ($this->entityManager->getRDBRepository('Betreuter')->getRelation($p, 'dokumente')->order('dokumentDatum')->find() as $d) {
            if (!$this->acl->checkEntityRead($d)) {
                continue;
            }

            $datei = null;
            $att = $mitDokumenten && $d->get('fileId') ? $this->entityManager->getEntityById('Attachment', $d->get('fileId')) : null;
            $inhalt = $att ? $this->entityManager->getRDBRepository('Attachment')->getContents($att) : '';

            if ($inhalt !== '') {
                $basis = 'dokumente/' . ($d->get('dokumentDatum') ?: 'ohne-datum') . '_' . trim((string) preg_replace('/[^\pL\pN._ -]+/u', '-', (string) $d->get('name')), ' -');
                $endung = pathinfo((string) $att->get('name'), PATHINFO_EXTENSION);
                $datei = mb_substr($basis, 0, 150) . ($endung !== '' ? '.' . $endung : '');

                for ($i = 2; isset($namen[$datei]); $i++) {
                    $datei = mb_substr($basis, 0, 150) . "_$i" . ($endung !== '' ? '.' . $endung : '');
                }

                $namen[$datei] = true;
                $zip->addFromString($datei, $inhalt);
            }

            $doks[] = $this->daten($d) + ['datei' => $datei];
        }

        $json('dokumente', $doks);
        $zip->addFromString('paket.json', (string) json_encode(['format' => Paketimport::FORMAT, 'erstellt' => date('c')]));
        $zip->addFromString('aktenauszug.html', $this->auszug->html($p, array_keys(Aktenauszug::BEREICHE)));
        $zip->addFromString('LIESMICH.txt', implode("\r\n", [
            'Übergabepaket der Akte ' . $p->get('name') . ' (Akte ' . $p->get('aktennummer') . ')',
            'Erstellt am ' . date('d.m.Y H:i') . ' von ' . $this->user->get('name') . ' mit der EspoCRM-Erweiterung „Betreuung“.',
            '',
            'aktenauszug.html  – lesbarer Auszug aller Bereiche (im Browser öffnen, drucken)',
            'daten/*.json      – alle Daten je Bereich (UTF-8, maschinenlesbar): person, merkmale (Stammblatt), angaben,',
            '                    ziele, zahlungen, vermoegen (mit Ständen), genehmigungen, vorgaenge, aufgaben, kontakte,',
            '                    beteiligte (Rolle in der Akte mit Stammdaten), dokumente (mit Pfad der Datei im Paket)',
            'paket.json        – Formatkennung für das Wiedereinspielen (Personenliste → „Paket einspielen“)',
            'dokumente/        – ' . ($mitDokumenten ? 'die Dokumentdateien (Datum_Name)' : 'nicht enthalten (ohne Dokumentdateien erstellt)'),
            '',
            'Enthält personenbezogene und Gesundheitsdaten: nur verschlüsselt weitergeben und nach Gebrauch löschen.',
        ]));
        $zip->close();

        return $pfad;
    }

    /** @return array<string, mixed> Werte ohne gesperrte und technische Felder */
    private function daten(Entity $e): array
    {
        $typ = $e->getEntityType();
        $weg = $this->acl->getScopeForbiddenAttributeList($typ, 'read');

        foreach ((array) $this->metadata->get(['entityDefs', $typ, 'fields']) as $feld => $defs) {
            if (!empty($defs['utility']) || in_array($defs['type'] ?? '', ['password'], true)) {
                $weg = [...$weg, $feld, $feld . 'Id', $feld . 'Name', $feld . 'Ids', $feld . 'Names'];
            }
        }

        return array_diff_key((array) $e->getValueMap(), array_flip([...$weg, 'deleted']));
    }
}
