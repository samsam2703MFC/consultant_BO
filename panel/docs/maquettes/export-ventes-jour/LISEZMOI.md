# Maquette : l'export des ventes du jour, chaque matin par e-mail (16/12/2026)

**Statut : validée et codée le 16/12/2026** (Sam : « Valider et coder »). Le point 4 (le même fichier dans Rapports ›
Jour) a sa maquette, `../rapports-jour-export/`, validée et codée le même jour.

Demande transmise par Sam, le 16/12/2026 : « recevoir chaque jour, par e-mail, un export complet de l'analyse des ventes
de la journée : mouvements et transactions, par clients, vendeuse, heure, produit et en euros… Format CSV ou Excel ? Fais-moi
une proposition à intégrer dans le dashboard. » Destinataire : **le franchisé, pour son magasin** (réponse de Sam).

Toutes les données de ce dossier sont **FICTIVES** (un mardi du « magasin de démonstration », graine fixe). Rien n'a été
lu dans TF Buddy, et rien n'a été lu ni écrit en ligne.

## Où

Paramètres › **Mails et automatisations**, une automatisation de plus, en tête de la liste. Elle utilise le même verrou
que les autres (boîte mail reliée et ouverte) et part de la boîte du magasin. La maquette v3 de cette page la prévoyait
déjà (« Moi : résumé de la journée »).

## Les captures

| Fichier | Ce qu'on voit |
|---|---|
| `avant-automatisations.png` | la page d'aujourd'hui (le vrai écran, réponses fictives) |
| `apres-automatisations.png` | la même page avec l'export : la ligne dans la liste, puis sa section (Quand, À qui, Le fichier, l'aperçu de l'e-mail, ce qui est parti) |
| `0-planche-avant-apres.png` | les deux côte à côte |
| `apres-excel-onglets.png` | les 8 onglets du fichier joint, lus dans le vrai fichier d'exemple |
| `Ventes-Gosselies-2026-12-15.xlsx` | **le fichier lui-même**, à ouvrir dans Excel (fictif) |

## Ce qui est proposé

- **Quand** : chaque matin à 06:00 (05:00 à 08:00 au choix), pour la journée de la veille. La veille est alors close :
  tous ses tickets et ses corrections sont passés. Un jour sans vente : rien ne part.
- **À qui** : une liste d'adresses tenue par le magasin (« Moi », un associé…), comme la liste de l'équipe.
- **Format : Excel**, un fichier, huit onglets :
  1. Résumé : CA TTC et HT, TVA par taux, tickets, panier, articles, remises, corrections, comparaison avec le même jour de la semaine d'avant, contrôle avec le Z ;
  2. Tickets : une ligne par ticket (heure, caisse, vendeuse, client, type, paiement, remise, TTC, HT, TVA) ;
  3. Lignes : une ligne par article vendu (de quoi tout recompter) ;
  4. Par vendeuse : tickets, articles, CA, panier, part, première et dernière vente ;
  5. Par heure ;
  6. Par produit : famille, catégorie, quantité, CA TTC et HT, coût matière, marge brute, food cost ;
  7. Par client : entreprises, particuliers reconnus, comptoir ;
  8. Mouvements de caisse : par moyen de paiement, puis les corrections de vente.

  En option, **Excel + CSV des lignes**, pour importer dans un autre logiciel. Un CSV seul n'a qu'un tableau par fichier :
  il en faudrait huit.
- **L'e-mail** : quatre chiffres (CA et évolution, tickets, panier, heure la plus forte) et le fichier joint. Pas de
  classement des vendeuses dans l'e-mail : il est dans le fichier.
- **Télécharger ce jour**, pour un jour passé ; **Envoyer un essai** à la boîte du magasin.

## Règles

- Tout est lu par l'API de TF Buddy, rien n'est gardé : la liste des tickets du jour, chaque ticket avec ses lignes (comme
  Caisse › Tickets et l'Analyse), le flux de caisse du jour, les corrections du jour. Un samedi chargé fait environ
  300 lectures, faites à 06:00, quand personne ne lit le dashboard.
- **Rapproché du Z** : la somme des tickets doit retomber sur le rapport de caisse du jour, au centime. Sinon l'e-mail
  le dit (« ne retombe pas sur le rapport de caisse : X € d'écart ») et le fichier part quand même.
- **Les clients** : nom et numéro, ni e-mail ni téléphone, puisque le fichier voyage par e-mail.
- **Les retraits d'espèces** n'y sont pas : TF Buddy ne les rend pas en lecture. L'onglet le dit.
- Chaque jour part une seule fois (le journal de la boîte, comme le rappel).

## À valider

1. **Excel** (et le CSV des lignes en option) : d'accord ?
2. **Les huit onglets** et leurs colonnes (voir le fichier) : à retirer, à ajouter ?
3. **06:00, la veille** : ou plutôt le soir même, à la fermeture (chiffres pas encore définitifs) ?
4. **Le même fichier dans Les chiffres › Rapports › Jour** (« Export complet, Excel ») : à ajouter aussi ?

## Refaire

```
php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
python3 panel/docs/maquettes/export-ventes-jour/generer_excel.py      # le fichier d'exemple et resume.json
python3 panel/docs/maquettes/export-ventes-jour/planche_excel.py      # excel.html
node panel/docs/maquettes/export-ventes-jour/capturer.cjs avant|apres|excel|planche
```

## Code (16/12/2026)

- Serveur : `panel/src/export_ventes.php` (préfixe `evj`) et `panel/src/xlsx.php` (le classeur écrit à la main,
  ZipArchive) ; routes `GET|POST /dashboard/boite/export-ventes`, `POST …/essai`, `GET …/fichier?jour=&format=xlsx|csv`
  (boîte reliée et ouverte, comme la boîte) ; l'horloge `bmCron` → `amCron` → `evjHorloge` (deux fichiers au plus par
  passage, de 05:00 à midi ; TF Buddy muet : réessai jusqu'à 11:30, puis « échec » dans Ce qui est parti).
- Écran : `panel/public/dashboard/automatisations.js` (la ligne, la section) et `automatisations.css` (`.ex-*`).
- Tests : `php panel/bin/tests_export_ventes.php`. Capture : `node panel/docs/maquettes/export-ventes-jour/capturer.cjs code`
  → `code-automatisations.png` (la route répondue par la capture, FICTIVE).
- Pas encore vu en ligne : le vrai TF Buddy, la vraie boîte.
