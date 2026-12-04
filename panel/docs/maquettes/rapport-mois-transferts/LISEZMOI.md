# Rapport du mois : la page des factures reportées (maquette, 04/12/2026)

Sam, sur une capture de la page 5 / 5 du rapport du mois : « cette page dans le rapport mensuel doit être retravaillée
comme les autres au design system ».

**Statut : codé le 04/12/2026, variante B** (Sam : « B, code le et met en ligne »). Code : `panel/src/rapport_transferts.php`
(relecture `rtrLire`, regroupement `rtrGrouper`, page `rtrHtml`, PDF `rtrRefaire`), branché dans `ep_rapports_document`
(`panel/src/rapports_tfb.php`) pour `mois-pdf`, `reports-entrantes` et `reports-sortantes` (`dmOriginal`, 3e argument).
`poppler-utils` est installé par `shared/bin/deploy.sh`. Tests : `php panel/bin/tests_rapport_transferts.php`.

`code.png` : la page refaite, par `php code.php` (un rapport fictif de deux pages passé dans `rtrRefaire`). Le rendu est
fait par Chromium ici ; au serveur, c'est wkhtmltopdf.

La maquette : données fictives, planche `planche.png`, images `avant.png`, `apres-A.png`, `apres-B.png`, refaites par
`node capturer.cjs`.

Vérifié le 04/12/2026 sur le vrai rapport de novembre d'un magasin, en lecture seule et sans rien garder. Les 13 lignes
relues retombent au centime sur les totaux de la page, et sont regroupées en 3 lignes.

## Ce qui se passe aujourd'hui
- **Qui fait le PDF.** L'onglet Rapports › Mois sert tel quel le PDF de TF Buddy (`reports/sales/monthly/new`, TCPDF).
  Les pages 1 à 4 (« Document de caisse ») suivent déjà le gabarit.
- **La page 5.** TF Buddy y ajoute le « Document de transfert - entrees de facturation ».
  - Elle est mise en page à part : police à empattements, en-têtes rouges, points décimaux, pas d'accent à « entrées ».
  - Elle a une ligne par article : 12 lignes pour 3 factures.
- **On ne peut pas la corriger chez TF Buddy.** Le code qui fait ce PDF est dans l'API de TF Buddy, pas dans un dépôt
  accessible ici.
- **Les autres PDF.** Les boutons « Factures reportées sortantes / entrantes » du même onglet servent ce document seul,
  dans le même style que la page 5.

## Proposé
- **Le cockpit refait cette page.** En servant le PDF, il garde les pages de TF Buddy, sauf la ou les pages « Document de
  transfert ». À leur place, il pose une page composée au gabarit des pages 1 à 4 : même en-tête, même pied, même
  numéro de page.
- **D'où viennent les chiffres.** De la page de TF Buddy elle-même : ses lignes, son résumé, sa TVA par taux.
- **Garde-fou.** Si les lignes relues ne retombent pas exactement sur les totaux qu'elle imprime, le PDF part tel quel.
  Pareil si les outils manquent sur le serveur (`pdftotext`, `pdfseparate`, `pdfunite` du paquet `poppler-utils`, que
  le déploiement installerait).
- **Les PDF seuls.** La même page sert pour les « Factures reportées sortantes / entrantes ».
- **A ou B.**
  - A garde les lignes de TF Buddy, une par article.
  - B (proposé) fait une ligne par facture, date de vente et taux de TVA. Les totaux et la TVA par taux ne changent
    pas ; la colonne « Mois source » redit la date de vente et « Mois cible » est toujours le mois du rapport, donc
    B ne les garde pas.
- **À dire aussi à TF Buddy.** Le mieux reste que leur page suive leur propre gabarit.

## Incertain
- La page « sorties de facturation », quand elle existe, n'a pas été vue sur un vrai rapport. Le garde-fou la laisse
  telle quelle si elle ne se relit pas.
- Si la page refaite tient en moins de pages que celle de TF Buddy, le « Page n / N » des pages 1 à 4 compte encore
  l'ancienne page.
