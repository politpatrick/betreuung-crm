<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Adressbuch;

use Espo\Core\Acl;
use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Exceptions\NotFound;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use stdClass;

/**
 * Wo kommt eine Institution bzw. ein Kontakt vor? Vorgänge, Aufgaben und Dokumente, an denen sie beteiligt sind.
 * Eine Organisation zählt mit ihren Einheiten und Ansprechpartnern, eine Einheit mit ihren Ansprechpartnern.
 *
 *  - Dokumente: als Absender, Empfänger oder Ansprechpartner,
 *  - Vorgänge: als Institution oder Kontakt des Vorgangs, oder weil ein solches Dokument dazu gehört,
 *  - Aufgaben: direkt an der Institution bzw. dem Kontakt oder an einem dieser Vorgänge.
 */
class Bezuege
{
    public const ARTEN = ['vorgaenge', 'aufgaben', 'dokumente'];

    private const ERLEDIGT = ['Completed', 'Canceled'];
    private const GRENZE = 300;

    public function __construct(
        private EntityManager $entityManager,
        private Acl $acl,
        private Organisation $organisation,
    ) {}

    /**
     * @throws BadRequest
     * @throws Forbidden
     * @throws NotFound
     */
    public function get(string $typ, string $id, string $art, bool $alle = false): stdClass
    {
        if (!in_array($typ, ['Account', 'Contact'], true) || !in_array($art, self::ARTEN, true)) {
            throw new BadRequest();
        }

        $eintrag = $this->entityManager->getEntityById($typ, $id);

        if (!$eintrag) {
            throw new NotFound();
        }

        if (!$this->acl->checkEntityRead($eintrag)) {
            throw new Forbidden();
        }

        [$accounts, $contacts] = $this->beteiligte($eintrag);

        $liste = match ($art) {
            'dokumente' => $this->dokumente($accounts, $contacts),
            'vorgaenge' => $this->vorgaenge($accounts, $contacts),
            'aufgaben' => $this->aufgaben($accounts, $contacts, $alle),
        };

        $sichtbar = array_values(array_filter($liste, fn ($e) => $this->acl->checkEntityRead($e['entity'])));

        return (object) [
            'list' => array_map(fn ($e) => $e['daten'], $sichtbar),
            'hidden' => count($liste) - count($sichtbar),
            'today' => date('Y-m-d'),
        ];
    }

    /**
     * @return array{0: string[], 1: string[]} Institutionen, Kontakte
     */
    private function beteiligte(Entity $eintrag): array
    {
        if ($eintrag->getEntityType() === 'Contact') {
            return [[], [$eintrag->getId()]];
        }

        $accounts = $eintrag->get('uebergeordnetId') ? [$eintrag->getId()] : $this->organisation->familie($eintrag);
        $contacts = [];

        foreach ($this->entityManager->getRDBRepository('Contact')->select(['id'])->where(['accountId' => $accounts])->find() as $k) {
            $contacts[] = $k->getId();
        }

        return [$accounts, $contacts];
    }

    /**
     * @param string[] $accounts
     * @param string[] $contacts
     * @return list<array{entity: Entity, daten: array<string, mixed>}>
     */
    private function dokumente(array $accounts, array $contacts): array
    {
        $out = [];

        foreach ($this->dokumentListe($accounts, $contacts) as $doc) {
            $rollen = [];
            $doc->loadParentNameField('absender');
            $doc->loadParentNameField('empfaenger');

            foreach (['absender' => 'Absender', 'empfaenger' => 'Empfänger'] as $feld => $rolle) {
                $typ = $doc->get($feld . 'Type');
                $id = $doc->get($feld . 'Id');

                if (($typ === 'Account' && in_array($id, $accounts, true)) || ($typ === 'Contact' && in_array($id, $contacts, true))) {
                    $rollen[] = $rolle . (count($accounts) + count($contacts) > 1 ? ': ' . $doc->get($feld . 'Name') : '');
                }
            }

            if (in_array($doc->get('ansprechpartnerId'), $contacts, true)) {
                $rollen[] = 'Ansprechpartner' . (count($contacts) > 1 || $accounts ? ': ' . $doc->get('ansprechpartnerName') : '');
            }

            $doc->loadLinkMultipleField('betreute');

            $out[] = ['entity' => $doc, 'daten' => [
                'id' => $doc->getId(),
                'name' => $doc->get('name'),
                'datum' => $doc->get('dokumentDatum'),
                'rolle' => implode(' · ', $rollen),
                'personen' => $this->namen((array) $doc->get('betreuteIds'), (array) ($doc->get('betreuteNames') ?? [])),
                'vorgang' => $doc->get('vorgangId') ? ['id' => $doc->get('vorgangId'), 'name' => $doc->get('vorgangName')] : null,
            ]];
        }

        return $out;
    }

    /**
     * @param string[] $accounts
     * @param string[] $contacts
     * @return list<array{entity: Entity, daten: array<string, mixed>}>
     */
    private function vorgaenge(array $accounts, array $contacts): array
    {
        $gruende = [];
        $grund = function (string $id, string $text) use (&$gruende) {
            $gruende[$id] ??= [];
            in_array($text, $gruende[$id], true) || $gruende[$id][] = $text;
        };

        if ($accounts) {
            foreach ($this->entityManager->getRDBRepository('Case')->select(['id'])->where(['accountId' => $accounts])->find() as $c) {
                $grund($c->getId(), 'Institution');
            }
        }

        if ($contacts) {
            foreach ($this->entityManager->getRDBRepository('Case')->select(['id'])->distinct()->join('contacts')
                ->where(['contacts.id' => $contacts])->find() as $c) {
                $grund($c->getId(), 'Kontakt');
            }
        }

        foreach ($this->dokumentListe($accounts, $contacts) as $doc) {
            $doc->get('vorgangId') && $grund($doc->get('vorgangId'), 'Dokumente');
        }

        if (!$gruende) {
            return [];
        }

        $out = [];

        foreach ($this->entityManager->getRDBRepository('Case')->where(['id' => array_keys($gruende)])
            ->order('status')->order('modifiedAt', 'DESC')->limit(0, self::GRENZE)->find() as $case) {
            $out[] = ['entity' => $case, 'daten' => [
                'id' => $case->getId(),
                'name' => $case->get('name'),
                'person' => $case->get('betreuterId') ? ['id' => $case->get('betreuterId'), 'name' => $case->get('betreuterName')] : null,
                'vorgangsart' => $case->get('vorgangsart'),
                'status' => $case->get('status'),
                'grund' => implode(', ', $gruende[$case->getId()]),
            ]];
        }

        // offene zuerst
        usort($out, fn ($a, $b) => ($a['daten']['status'] === 'Abgeschlossen') <=> ($b['daten']['status'] === 'Abgeschlossen'));

        return $out;
    }

    /**
     * @param string[] $accounts
     * @param string[] $contacts
     * @return list<array{entity: Entity, daten: array<string, mixed>}>
     */
    private function aufgaben(array $accounts, array $contacts, bool $alle): array
    {
        $vorgaenge = array_map(fn ($v) => $v['daten']['id'], $this->vorgaenge($accounts, $contacts));
        $or = [];

        $accounts && $or[] = ['parentType' => 'Account', 'parentId' => $accounts];
        $contacts && $or[] = ['parentType' => 'Contact', 'parentId' => $contacts];
        $vorgaenge && $or[] = ['parentType' => 'Case', 'parentId' => $vorgaenge];

        // Aufgaben, an denen die Institution bzw. der Kontakt als Beteiligte eingetragen ist
        $beteiligt = [];

        foreach (['Account' => [$accounts, 'institutionen'], 'Contact' => [$contacts, 'kontakte']] as $typ => [$ids, $link]) {
            foreach ($ids as $id) {
                $e = $this->entityManager->getEntityById($typ, $id);

                foreach ($e ? $this->entityManager->getRDBRepository($typ)->getRelation($e, 'betreuungAufgaben')->select(['id'])->find() : [] as $a) {
                    $beteiligt[] = $a->getId();
                }
            }
        }

        $beteiligt && $or[] = ['id' => array_values(array_unique($beteiligt))];

        if (!$or) {
            return [];
        }

        $where = ['OR' => $or];
        $alle || $where['status!='] = self::ERLEDIGT;
        $out = [];

        foreach ($this->entityManager->getRDBRepository('Task')->where($where)->limit(0, self::GRENZE)->find() as $t) {
            $t->loadParentNameField('parent');
            $out[] = ['entity' => $t, 'daten' => [
                'id' => $t->get('id'),
                'name' => $t->get('name'),
                'faellig' => $t->get('dateEndDate') ?? (substr((string) $t->get('dateEnd'), 0, 10) ?: null),
                'aufgabenart' => $t->get('fristart'),
                'status' => $t->get('status'),
                'erledigt' => in_array($t->get('status'), self::ERLEDIGT, true),
                'person' => $t->get('betreuterId') ? ['id' => $t->get('betreuterId'), 'name' => $t->get('betreuterName')] : null,
                'vorgang' => $t->get('parentType') === 'Case' ? ['id' => $t->get('parentId'), 'name' => $t->get('parentName')] : null,
            ]];
        }

        // offene vor erledigten, dann nach Fälligkeit (ohne Datum am Ende)
        usort($out, fn ($a, $b) => [$a['daten']['erledigt'], $a['daten']['faellig'] === null, $a['daten']['faellig']]
            <=> [$b['daten']['erledigt'], $b['daten']['faellig'] === null, $b['daten']['faellig']]);

        return $out;
    }

    /**
     * @param string[] $accounts
     * @param string[] $contacts
     * @return iterable<Entity>
     */
    private function dokumentListe(array $accounts, array $contacts): iterable
    {
        $or = [];

        foreach (['absender', 'empfaenger'] as $feld) {
            $accounts && $or[] = [$feld . 'Type' => 'Account', $feld . 'Id' => $accounts];
            $contacts && $or[] = [$feld . 'Type' => 'Contact', $feld . 'Id' => $contacts];
        }

        $contacts && $or[] = ['ansprechpartnerId' => $contacts];

        return $or ? $this->entityManager->getRDBRepository('Document')->where(['OR' => $or])
            ->order('dokumentDatum', 'DESC')->order('createdAt', 'DESC')->limit(0, self::GRENZE)->find() : [];
    }

    /**
     * @param string[] $ids
     * @param array<string, string>|object $namen
     * @return list<array{id: string, name: string}>
     */
    private function namen(array $ids, array|object $namen): array
    {
        $namen = (array) $namen;

        return array_map(fn ($id) => ['id' => $id, 'name' => (string) ($namen[$id] ?? '')], $ids);
    }
}
