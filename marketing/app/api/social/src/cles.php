<?php

declare(strict_types=1);

/**
 * erp_cles — la table des clés commune à tout l'ERP, vue de l'API Social (règle de la réorganisation du 19/11/2026,
 * appliquée ici le 09/12/2026 à l'entrée de l'application Marketing dans consultant_BO) : c'est le SEUL fichier de
 * l'API Social qui écrit une requête sur `erp_cles`. Les autres passent par ces fonctions — comme le cockpit passe
 * par `shared/src/erp_cles.php` et l'API du Marketing par `api/src/Support/Keys.php`. Un contrôle le vérifie :
 * `php shared/bin/tests_cles_acces.php`.
 *
 * Deux sortes de lignes :
 *   - les clés du module, `mar.social.{nom}` (portail `mar`), CHIFFRÉES (SocCles, bootstrap.php) ;
 *   - les clés communes (portail `commun` : Meta, jeton de service des portails, jeton de Trooper), en clair, lues
 *     par leur nom ; le module n'écrit que celles de la connexion Meta, qu'il tient.
 *
 * Ce fichier ne déchiffre rien et ne garde rien en mémoire : il lit et écrit, c'est tout.
 */

/** La table existe-t-elle ? (`$relire` : après l'avoir créée.) */
function socClesTable(bool $relire = false): bool
{
    return Db::hasTable('erp_cles', $relire);
}

/** Crée la table si elle manque : même définition dans tous les portails (migration 046 du Marketing). */
function socClesSchema(): void
{
    Db::exec("CREATE TABLE IF NOT EXISTS erp_cles (cle VARCHAR(80) NOT NULL PRIMARY KEY, valeur MEDIUMTEXT NULL,"
        . " secret TINYINT(1) NOT NULL DEFAULT 1, indice VARCHAR(12) NULL, portail VARCHAR(20) NOT NULL DEFAULT 'commun',"
        . ' integration VARCHAR(60) NULL, maj_le DATETIME NOT NULL, maj_par VARCHAR(160) NULL, INDEX idx_erp_cles_portail (portail))'
        . ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}

/**
 * Verse une fois dans erp_cles les lignes « social » de l'ancienne table mar_keys (rien n'est écrasé). Vrai si
 * quelque chose a pu être versé : qui garde les clés en mémoire doit alors les relire.
 */
function socClesReprendreAnciennes(): bool
{
    if (!Db::hasTable('mar_keys') || Db::row("SELECT 1 FROM erp_cles WHERE cle LIKE 'mar.social.%' LIMIT 1") !== null) { return false; }
    Db::exec("INSERT IGNORE INTO erp_cles (cle, valeur, secret, indice, portail, integration, maj_le, maj_par)
              SELECT CONCAT('mar.social.', name), ciphertext, 1, hint, 'mar', 'Social', updated_at, 'Social' FROM mar_keys WHERE module = 'social'");
    return true;
}

/** Une ligne par son nom exact, telle qu'elle est rangée (non rognée, chiffrée si elle l'est) ; '' sans table ni ligne. */
function socCleLire(string $cle): string
{
    $r = socClesTable() ? Db::row('SELECT valeur FROM erp_cles WHERE cle = ?', [$cle]) : null;
    return $r !== null ? (string) $r['valeur'] : '';
}

/** Les clés chiffrées du module : [nom => valeur chiffrée], le préfixe `mar.social.` retiré. Vide sans table. */
function socClesChiffrees(): array
{
    $out = [];
    if (!socClesTable()) { return $out; }
    foreach (Db::rows("SELECT cle, valeur FROM erp_cles WHERE portail = 'mar' AND cle LIKE 'mar.social.%'") as $r) { $out[substr((string) $r['cle'], 11)] = (string) $r['valeur']; }
    return $out;
}

/** Écrit une clé chiffrée du module dans erp_cles (`mar.social.{nom}`). */
function socCleEcrire(string $nom, string $chiffre, ?string $indice): void
{
    Db::exec("INSERT INTO erp_cles (cle, valeur, secret, indice, portail, integration, maj_le, maj_par) VALUES (?, ?, 1, ?, 'mar', 'Social', ?, 'Social')
              ON DUPLICATE KEY UPDATE valeur = VALUES(valeur), indice = VALUES(indice), maj_le = VALUES(maj_le)", ['mar.social.' . $nom, $chiffre, $indice, date('Y-m-d H:i:s')]);
}

/** Retire une clé du module (erp_cles et, tant qu'elle existe, l'ancienne mar_keys). */
function socCleRetirer(string $nom): void
{
    if (socClesTable()) { Db::exec('DELETE FROM erp_cles WHERE cle = ?', ['mar.social.' . $nom]); }
    if (Db::hasTable('mar_keys')) { Db::exec("DELETE FROM mar_keys WHERE module = 'social' AND name = ?", [$nom]); }
}

/**
 * Les clés communes (en clair) dont le nom commence par `$prefixe` : [cle => valeur rognée]. Sans table, la requête
 * échoue : à l'appelant de dire ce que cela vaut (une base sans table des clés n'est pas une base sans clés).
 */
function socClesCommunes(string $prefixe): array
{
    $out = [];
    foreach (Db::rows("SELECT cle, valeur FROM erp_cles WHERE portail = 'commun' AND cle LIKE ?", [addcslashes($prefixe, '\\_%') . '%']) as $r) { $out[(string) $r['cle']] = trim((string) $r['valeur']); }
    return $out;
}

/**
 * Écrit une clé commune que le module tient (la connexion Meta), en clair ; vide : retirée. La date ne bouge que si
 * la valeur change. `$secret` : jamais au navigateur, l'indice garde ses quatre derniers caractères.
 */
function socCleCommuneEcrire(string $cle, string $valeur, bool $secret, string $integration, string $par, ?string $maintenant = null): void
{
    if ($valeur === '') { Db::exec('DELETE FROM erp_cles WHERE cle = ?', [$cle]); return; }
    Db::exec("INSERT INTO erp_cles (cle, valeur, secret, indice, portail, integration, maj_le, maj_par) VALUES (?, ?, ?, ?, 'commun', ?, ?, ?)
              ON DUPLICATE KEY UPDATE maj_le = IF(valeur <=> VALUES(valeur), maj_le, VALUES(maj_le)), valeur = VALUES(valeur),
                  secret = VALUES(secret), indice = VALUES(indice), portail = 'commun', maj_par = VALUES(maj_par)",
        [$cle, $valeur, $secret ? 1 : 0, $secret ? (strlen($valeur) >= 8 ? '…' . substr($valeur, -4) : '…') : null, $integration, $maintenant ?? date('Y-m-d H:i:s'), $par]);
}
