<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Formulare;

use Espo\Modules\Betreuung\Tools\Onlyoffice\DocxMerge;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Formularsammlung (Plan 2c.8): ein Formular ist ein ausfüllbares PDF mit Feldzuordnung – je Zeile
 * „PDF-Feld = Wert“, der Wert mit Platzhaltern und Bedingungen wie in Word-Vorlagen ({{betreuter.vorname}},
 * {{#wenn …}}ja{{/wenn}}). Beim Hochladen werden alle Felder als Zeilen vorbereitet (mit Hinweis auf Art und Optionen).
 */
class Formulare
{
    public const ENTITY = 'BetreuungFormular';
    private const UMBRUCH = '</w:t><w:br/><w:t xml:space="preserve">';

    public function __construct(
        private EntityManager $entityManager,
        private PdfFormular $pdf,
        private DocxMerge $merge,
    ) {}

    /** Vor dem Speichern: neue PDF-Felder als Zeilen „Feld = “ anhängen (vorhandene Zuordnungen bleiben). */
    public function vorbereiten(Entity $formular): void
    {
        if (!$formular->isAttributeChanged('dateiId') && trim((string) $formular->get('zuordnung')) !== '') {
            return;
        }

        $inhalt = $this->inhalt($formular);

        if ($inhalt === null || $this->pdf->qpdf() === null) {
            return;
        }

        $zuordnung = rtrim((string) $formular->get('zuordnung'));
        $da = array_keys($this->zeilen($zuordnung));
        $neu = [];

        foreach ($this->pdf->felder($inhalt) as $f) {
            if (in_array($f['name'], $da, true)) {
                continue;
            }

            $hinweis = array_filter([$f['beschreibung'], ['text' => '', 'kaestchen' => 'Kästchen: an bei ja', 'optionen' => 'eine von',
                'auswahl' => 'Auswahl', 'sonstiges' => ''][$f['typ']] . ($f['optionen'] ? ': ' . implode(', ', $f['optionen']) : '')]);
            $neu[] = ($hinweis ? '# ' . implode(' – ', $hinweis) . "\n" : '') . $f['name'] . ' = ';
        }

        $neu && $formular->set('zuordnung', ltrim($zuordnung . "\n" . implode("\n", $neu)));
    }

    /**
     * PDF mit den Werten der Akte füllen.
     *
     * @param array<string, mixed> $platzhalter
     */
    public function erzeugen(Entity $formular, array $platzhalter): string
    {
        $werte = [];

        foreach ($this->zeilen((string) $formular->get('zuordnung')) as $feld => $ausdruck) {
            $text = html_entity_decode(str_replace(self::UMBRUCH, "\n", $this->merge->ersetze($ausdruck, $platzhalter)), ENT_QUOTES | ENT_XML1, 'UTF-8');
            $werte[$feld] = trim((string) preg_replace('/\{\{[^}]*\}\}/u', '', $text));
        }

        return $this->pdf->fuellen((string) $this->inhalt($formular), $werte);
    }

    public function inhalt(Entity $formular): ?string
    {
        $att = $formular->get('dateiId') ? $this->entityManager->getEntityById('Attachment', $formular->get('dateiId')) : null;
        $inhalt = $att ? $this->entityManager->getRDBRepository('Attachment')->getContents($att) : '';

        return $inhalt !== '' ? $inhalt : null;
    }

    /** @return array<string, string> Feldname => Ausdruck (Kommentarzeilen mit # übergangen) */
    private function zeilen(string $text): array
    {
        $zeilen = [];

        foreach (preg_split('/\R/u', $text) ?: [] as $zeile) {
            if (str_starts_with(ltrim($zeile), '#') || !str_contains($zeile, '=')) {
                continue;
            }

            [$feld, $wert] = explode('=', $zeile, 2);
            trim($feld) !== '' && $zeilen[trim($feld)] = trim($wert);
        }

        return $zeilen;
    }
}
