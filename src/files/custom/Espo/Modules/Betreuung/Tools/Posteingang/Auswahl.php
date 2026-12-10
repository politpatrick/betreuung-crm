<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Posteingang;

use Espo\Core\Acl;
use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Error;
use Espo\Core\Exceptions\Forbidden;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Adressbuch\Organisation;
use Espo\Modules\Betreuung\Tools\Paperless\Client;
use Espo\Modules\Betreuung\Tools\Paperless\KorrespondentSync;
use Espo\ORM\EntityManager;
use stdClass;

/**
 * Auswahl im Posteingang: Absender (Institutionen, Privatpersonen) und Dokumenttypen; neue Einträge im Adressbuch,
 * Ansprechpartner/innen und Dokumenttypen direkt aus dem Formular.
 */
class Auswahl
{
    public function __construct(
        private Client $client,
        private EntityManager $entityManager,
        private Acl $acl,
        private User $user,
        private KorrespondentSync $korrespondenten,
        private Organisation $organisation,
        private Zugriff $zugriff,
    ) {}

    /**
     * Correspondents and document types for the dropdowns.
     *
     * @throws Forbidden
     * @throws Error
     */
    public function getOptions(): stdClass
    {
        $this->zugriff->pruefen();

        $map = fn (array $item) => ['id' => $item['id'], 'name' => $item['name']];
        $adressbuch = [];

        // Absender: Institutionen/Einheiten und Privatpersonen; Ansprechpartner wählt man separat.
        if ($this->acl->checkScope('Account', Acl\Table::ACTION_READ)) {
            // Einheiten tragen ihre Organisation im Namen
            foreach ($this->entityManager->getRDBRepository('Account')->order('name')->find() as $e) {
                $adressbuch[] = ['id' => 'Account:' . $e->getId(), 'name' => $e->get('name'), 'gruppe' => 'Institutionen',
                    'ort' => $this->organisation->ort($e)];
            }

            usort($adressbuch, fn ($a, $b) => strcoll($a['name'], $b['name']));
        }

        if ($this->acl->checkScope('Contact', Acl\Table::ACTION_READ)) {
            foreach ($this->entityManager->getRDBRepository('Contact')->where(['accountId' => null])->order('lastName')->find() as $e) {
                $adressbuch[] = ['id' => 'Contact:' . $e->getId(), 'name' => $e->get('name'), 'gruppe' => 'Privatpersonen',
                    'ort' => $e->get('addressCity')];
            }
        }

        // Gleiche Namen unterscheidbar machen: Ort als Zusatz (in der Auswahl grau dahinter, nicht im Titel)
        $anzahl = array_count_values(array_map(fn ($e) => mb_strtolower((string) $e['name']), $adressbuch));

        foreach ($adressbuch as &$eintrag) {
            $ort = trim((string) ($eintrag['ort'] ?? ''));

            if ($anzahl[mb_strtolower((string) $eintrag['name'])] > 1 && $ort !== '') {
                $eintrag['zusatz'] = $ort;
            }

            unset($eintrag['ort']);
        }

        unset($eintrag);

        return (object) [
            'correspondents' => $adressbuch,
            'documentTypes' => array_map($map, $this->client->all('document_types/', ['ordering' => 'name'])),
        ];
    }

    /**
     * Neuer Absender oder Dokumenttyp in paperless. Gibt es den Namen schon, wird der vorhandene geliefert.
     *
     * @return array{id: int, name: string}
     * @throws BadRequest
     * @throws Forbidden
     * @throws Error
     */
    public function createOption(string $art, string $name, string $typ = 'Account', ?string $accountId = null): array
    {
        $this->zugriff->pruefen();

        if ($art === 'ansprechpartner') {
            return $this->neuerAnsprechpartner(mb_substr(trim(preg_replace('/\s+/u', ' ', $name)), 0, 128), (string) $accountId);
        }

        $path = ['correspondent' => 'correspondents/', 'documentType' => 'document_types/'][$art] ?? null;
        $name = mb_substr(trim(preg_replace('/\s+/u', ' ', $name)), 0, 128);

        if (!$path || $name === '') {
            throw new BadRequest('Bitte einen Namen angeben.');
        }

        if ($art === 'correspondent') {
            return $this->neuerAdressbuchEintrag(in_array($typ, KorrespondentSync::TYPEN, true) ? $typ : 'Account', $name);
        }

        $existing = $this->client->json('GET', $path, ['name__iexact' => $name, 'fields' => 'id,name']);
        // Automatische Zuordnung: paperless lernt aus den zugeordneten Dokumenten.
        $item = ($existing['results'] ?? [])[0]
            ?? $this->client->json('POST', $path, [], ['name' => $name, 'matching_algorithm' => 6]);

        return ['id' => (int) $item['id'], 'name' => (string) $item['name']];
    }

    /**
     * Neuer Kontakt bei einer Institution (Ansprechpartner/in). Bekommt keinen eigenen Korrespondenten.
     *
     * @return array{id: string, name: string}
     * @throws BadRequest
     * @throws Forbidden
     */
    private function neuerAnsprechpartner(string $name, string $accountId): array
    {
        $institution = $accountId !== '' ? $this->entityManager->getEntityById('Account', $accountId) : null;

        if ($name === '' || !$institution || !$this->acl->checkEntityRead($institution)) {
            throw new BadRequest('Bitte Name und Institution angeben.');
        }

        if (!$this->acl->checkScope('Contact', Acl\Table::ACTION_CREATE)) {
            throw new Forbidden('Keine Berechtigung, Kontakte anzulegen.');
        }

        $teile = preg_split('/\s+/u', $name);
        $nachname = array_pop($teile);
        $kontakt = $this->entityManager->createEntity('Contact', [
            'firstName' => implode(' ', $teile) ?: null,
            'lastName' => $nachname,
            'accountId' => $institution->getId(),
            'rolle' => 'Sachbearbeiter/in',
            'assignedUserId' => $this->user->getId(),
        ]);

        return ['id' => $kontakt->getId(), 'name' => (string) $kontakt->get('name')];
    }

    /**
     * Neue Institution bzw. neuer Kontakt aus dem Posteingang (gleichnamige werden wiederverwendet).
     *
     * @return array{id: string, name: string, gruppe: string}
     * @throws Forbidden
     * @throws Error
     */
    private function neuerAdressbuchEintrag(string $typ, string $name): array
    {
        if (!$this->acl->checkScope($typ, Acl\Table::ACTION_CREATE)) {
            throw new Forbidden('Keine Berechtigung, Einträge im Adressbuch anzulegen.');
        }

        $gruppe = $typ === 'Account' ? 'Institutionen' : 'Privatpersonen';

        if ($typ === 'Account') {
            $e = $this->entityManager->getRDBRepository('Account')->where(['name' => $name])->findOne()
                ?? $this->entityManager->createEntity('Account', ['name' => $name, 'assignedUserId' => $this->user->getId()]);
        } else {
            $teile = preg_split('/\s+/u', $name);
            $nachname = array_pop($teile);
            $e = $this->entityManager->createEntity('Contact', [
                'firstName' => implode(' ', $teile) ?: null,
                'lastName' => $nachname,
                'assignedUserId' => $this->user->getId(),
            ]);
        }

        if (!$e->get('paperlessKorrespondentId')) {
            $this->korrespondenten->sync($e);
        }

        return ['id' => "$typ:" . $e->getId(), 'name' => (string) $e->get('name'), 'gruppe' => $gruppe];
    }
}
