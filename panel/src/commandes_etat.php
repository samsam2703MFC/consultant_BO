<?php
declare(strict_types=1);

/**
 * L'ÉTAT D'UNE COMMANDE CLIENT, UN SEUL (03/12/2026, audit des doublons, point 5 ; panel/docs/maquettes/commandes-un-etat/).
 *
 * Les commandes du jour se lisent dans TF Buddy par deux routes : `/shops/{s}/client-orders` pour la Liste de Commandes
 * (tout compte, la semaine et le mois aussi ; commandes_tournees.php) et `/panel/shops/{s}/franchise/dashboard` pour la
 * Préparation (le compte du magasin seul ; les lignes, la production, les tournées ; preparation_tfb.php). Aucune des deux
 * ne remplace l'autre sans perte. Elles avaient chacune leur état et leur « à préparer » : une commande encaissée pouvait
 * être « Remise » dans la Liste et « à préparer » dans la Préparation, et le rail comptait celui de la Liste.
 * Ici, une seule règle, appelée par les deux : la même commande montre le même état, avec les mêmes mots, et « à
 * préparer » se compte une fois. Les changements d'état ne se font que dans la Préparation (avec l'état lu).
 *
 * Fonctions pures, préfixe cmdEtat.
 */

/** Les états : [texte, ton] ; le ton est la couleur du texte (.cai-ok, .cai-bleu…), jamais un badge. */
const CMD_ETATS = [
    'nouvelle' => ['à préparer', ''],
    'production' => ['en production', 'bleu'],
    'prete' => ['prête', 'ok'],
    'remise' => ['remise', 'faible'],
    'nonretiree' => ['pas retirée', 'ko'],
    'attente' => ['paiement en attente', 'att'],
    'inconnu' => ['état inconnu', 'att'],
];

/**
 * L'état d'une commande de TF Buddy, quelle que soit la route qui l'a rendue. `$o` : la commande brute (`id_order_status`
 * 1 nouvelle, 5 en production, 2 prête, 3 remise, 4 pas retirée ; `order_status` en mots ; les horodatages ; le ticket
 * `id_transaction` ou `order_details.transaction.id` ; le paiement du webshop). `$quand` et `$now` : « AAAA-MM-JJ HH:MM ».
 * `$livree` : une livraison dit « livrée » au lieu de « remise ».
 * → ['etat' => clé | 'annulee', 'texte', 'ton', 'aPreparer' (nouvelle ou en production), 'retard' (à préparer, l'heure passée)].
 *
 * La règle (celle que la Liste avait mesurée à Halle) : une commande encaissée en caisse dont l'heure est passée est remise
 * (TF Buddy la laisse « nouvelle ») ; encaissée d'avance pour plus tard, elle garde son état. Un paiement en ligne pas
 * encore confirmé (webshop) : « paiement en attente », hors de « à préparer », tant que personne ne l'a commencée.
 * Une commande du webshop payée en ligne (05/12/2026, audit complet, 04, variante A ; cmdEtatPayeeEnLigne) : TF Buddy lui
 * donne un ticket dès le paiement, qui ne dit rien de la remise ; elle suit son état, et compte remise le jour du retrait
 * fini (date de Bruxelles).
 */
function cmdEtat(array $o, string $quand, string $now, bool $livree = false): array
{
    $d = is_array($o['order_details'] ?? null) ? $o['order_details'] : [];
    $mot = strtolower(trim((string) ($o['order_status'] ?? '')));
    $id = (int) ($o['id_order_status'] ?? 0);
    $ticket = (int) ($d['transaction']['id'] ?? $o['id_transaction'] ?? 0) > 0;
    $enLigne = cmdEtatPayeeEnLigne($o, $d);
    if (($o['non_collection_id_reason'] ?? null) !== null) { $cle = 'annulee'; }
    elseif (($o['issuing_timestamp'] ?? null) !== null || $mot === 'picked_up' || $mot === 'delivered' || $id === 3) { $cle = 'remise'; }
    elseif ($mot === 'unpicked' || $id === 4) { $cle = 'nonretiree'; }
    elseif ($ticket && !$enLigne && $quand !== '' && $quand <= $now) { $cle = 'remise'; }
    elseif ($enLigne && $quand !== '' && substr($quand, 0, 10) < substr($now, 0, 10)) { $cle = 'remise'; }
    elseif ($mot === 'completed' || $id === 2 || ($o['completion_timestamp'] ?? null) !== null) { $cle = 'prete'; }
    elseif ($mot === 'in_production' || $id === 5) { $cle = 'production'; }
    elseif ($id === 1 || $mot === 'new' || ($id === 0 && $mot === '')) { $cle = cmdEtatEnAttente($o, $d) ? 'attente' : 'nouvelle'; }
    else { $cle = 'inconnu'; }
    if ($cle === 'annulee') { return ['etat' => 'annulee', 'texte' => 'annulée', 'ton' => 'faible', 'aPreparer' => false, 'retard' => false]; }
    [$texte, $ton] = CMD_ETATS[$cle];
    if ($cle === 'remise' && $livree) { $texte = 'livrée'; }
    $aPreparer = $cle === 'nouvelle' || $cle === 'production';
    return ['etat' => $cle, 'texte' => $texte, 'ton' => $ton, 'aPreparer' => $aPreparer, 'retard' => $aPreparer && $quand !== '' && $quand < $now];
}

/** Une commande du webshop dont le paiement en ligne n'est pas confirmé (Stripe, ou un paiement en ligne sans méthode dite). */
function cmdEtatEnAttente(array $o, array $d): bool
{
    $web = !empty($o['is_webshop']) || ($o['channel'] ?? '') === 'webshop';
    if (!$web) { return false; }
    $statut = strtolower(trim((string) ($d['payment']['status'] ?? $o['webshop_payment_status'] ?? $o['payment_status'] ?? '')));
    $methode = strtolower(trim((string) ($d['payment']['method'] ?? $o['webshop_payment_method'] ?? '')));
    return $statut === 'pending' && in_array($methode, ['', 'stripe', 'online'], true);
}

/** Une commande du webshop payée en ligne : `is_webshop` et `payment_status` (la Liste), ou `channel` et le paiement du
 *  détail (la Préparation). Son ticket vient du paiement, pas de la remise. */
function cmdEtatPayeeEnLigne(array $o, array $d = []): bool
{
    if ($d === [] && is_array($o['order_details'] ?? null)) { $d = $o['order_details']; }
    $web = !empty($o['is_webshop']) || ($o['channel'] ?? '') === 'webshop';
    $statut = strtolower(trim((string) ($d['payment']['status'] ?? $o['webshop_payment_status'] ?? $o['payment_status'] ?? '')));
    return $web && $statut === 'paid';
}

/** L'instant du magasin (« AAAA-MM-JJ HH:MM », heure de Bruxelles) : le même « maintenant » pour la Liste et la Préparation. */
function cmdEtatMaintenant(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y-m-d H:i');
}

/** Le nombre de commandes à préparer d'une liste d'états (cmdEtat) : le même calcul pour la Liste, la Préparation et le rail. */
function cmdEtatAPreparer(array $etats): int
{
    return count(array_filter($etats, static fn ($e) => is_array($e) && !empty($e['aPreparer'])));
}
