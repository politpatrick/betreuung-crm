<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Api;

use Espo\Core\Acl;
use Espo\Core\Api\Action;
use Espo\Core\Api\Request;
use Espo\Core\Api\Response;
use Espo\Core\Api\ResponseComposer;
use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Forbidden;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Akte\Paketimport as Import;

/**
 * Übergabepaket einspielen, je nach Route:
 * POST Betreuung/aktenpaket/teil {kennung?, daten: Base64} – ZIP in Teilen hochladen (Server-Grenze für Anfragen), → {kennung}
 * POST Betreuung/aktenpaket/vorschau {kennung} – Vorschau
 * POST Betreuung/aktenpaket/einspielen {kennung, wahl: {alteId: id|'neu'}, trotzDoppelt} – neue Akte, → {id}
 * Die hochgeladene Datei liegt im Temp-Verzeichnis, je Benutzer:in; nach dem Einspielen bzw. nach einem Tag wird sie gelöscht.
 */
class Paketimport implements Action
{
    private const HOECHSTENS = 500 * 1024 * 1024;

    public function __construct(
        private Import $import,
        private Acl $acl,
        private User $user,
    ) {}

    public function process(Request $request): Response
    {
        if (!$this->acl->checkScope('Betreuter', Acl\Table::ACTION_CREATE)) {
            throw new Forbidden();
        }

        $d = $request->getParsedBody();
        $pfad = $request->getResourcePath();

        if (str_ends_with($pfad, '/teil')) {
            return ResponseComposer::json(['kennung' => $this->teil(isset($d->kennung) ? (string) $d->kennung : null, (string) ($d->daten ?? ''))]);
        }

        $datei = $this->datei((string) ($d->kennung ?? ''));

        if (str_ends_with($pfad, '/vorschau')) {
            return ResponseComposer::json($this->import->vorschau($datei));
        }

        $id = $this->import->einspielen($datei, array_map('strval', (array) ($d->wahl ?? [])), !empty($d->trotzDoppelt));
        @unlink($datei);

        return ResponseComposer::json(['id' => $id]);
    }

    private function teil(?string $kennung, string $daten): string
    {
        $inhalt = base64_decode($daten, true);

        if ($inhalt === false || $inhalt === '') {
            throw new BadRequest('Leerer Teil.');
        }

        if ($kennung === null) {
            foreach (glob(sys_get_temp_dir() . '/betreuung-paket-*.zip') ?: [] as $alt) {
                filemtime($alt) < time() - 86400 && @unlink($alt);
            }

            $kennung = bin2hex(random_bytes(12));
            touch($this->pfad($kennung));
        }

        $datei = $this->datei($kennung);

        if (filesize($datei) + strlen($inhalt) > self::HOECHSTENS) {
            @unlink($datei);

            throw new BadRequest('Das Paket ist größer als 500 MB.');
        }

        file_put_contents($datei, $inhalt, FILE_APPEND);

        return $kennung;
    }

    private function datei(string $kennung): string
    {
        $pfad = $this->pfad($kennung);

        if (!is_file($pfad)) {
            throw new BadRequest('Das hochgeladene Paket ist nicht mehr da. Bitte erneut auswählen.');
        }

        return $pfad;
    }

    private function pfad(string $kennung): string
    {
        if (!preg_match('/^[0-9a-f]{24}$/', $kennung)) {
            throw new BadRequest('Ungültige Kennung.');
        }

        return sys_get_temp_dir() . '/betreuung-paket-' . preg_replace('/[^0-9a-zA-Z]/', '', $this->user->getId()) . '-' . $kennung . '.zip';
    }
}
