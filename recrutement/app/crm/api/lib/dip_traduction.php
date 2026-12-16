<?php
/**
 * DIP : la traduction néerlandaise ajoutée au DIP français officiel (16/12/2026).
 *
 * Le DIP français est TOUJOURS l'officiel ; le DIP NL généré à côté est une traduction, marquée
 * `crm_documents.traduction = 1`. La mention vit DANS le HTML du document : un encadré en tête et
 * un paragraphe-marqueur `<p class="doc-traduction-pied">` que le moteur PDF extrait pour en faire
 * la ligne de pied de CHAQUE page. Ce fichier ne touche pas la base : des fonctions pures.
 */

/** La classe du paragraphe-marqueur du pied (la ligne « Vertaling — … » répétée sur chaque page). */
const DIPT_PIED_CLASSE = 'doc-traduction-pied';

/** Le motif du paragraphe-marqueur (groupe 1 : son contenu) — la seule définition, partagée avec docpdf.php. */
const DIPT_PIED_RE = '#<p\s[^>]*class="(?:[^"]*\s)?' . DIPT_PIED_CLASSE . '(?:\s[^"]*)?"[^>]*>(.*?)</p>#su';

/**
 * La clé sous laquelle `stage_document_attachments` range un document de l'étape : le modèle (et
 * le n° d'un avenant, « Avenant n° 2 »), suivi de « |t » pour une traduction — le dernier document
 * FR ET la dernière traduction partent donc tous deux, jamais l'un à la place de l'autre.
 */
function dipt_cle_envoi(int $templateId, string $code, string $name, bool $traduction): string
{
    $cle = (string) $templateId;
    if ($code === 'avenant-contrat') $cle .= '|' . trim((string) preg_split('/\s+—\s+/u', $name)[0]);
    return $traduction ? $cle . '|t' : $cle;
}

/**
 * Le pied de traduction d'un HTML : [texte, HTML sans le marqueur]. Le texte est celui du premier
 * `<p class="doc-traduction-pied">…</p>` (balises retirées, entités décodées) ; sans marqueur,
 * ['', $html].
 */
function dipt_pied(string $html): array
{
    $re = DIPT_PIED_RE;
    if (!preg_match($re, $html, $m)) return ['', $html];
    $texte = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    return [$texte, (string) preg_replace($re, '', $html)];
}
