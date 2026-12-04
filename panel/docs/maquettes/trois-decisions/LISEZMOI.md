# Les trois décisions en attente (04/12/2026)

Sam : « montre moi les 3 mock ups pour les 3 réponses à débloquer ». Rien n'est codé : chaque variante est l'écran réel
du banc (données FICTIVES), retouché dans la page pour la capture. Script : `capturer.cjs` (en tête, comment le relancer).

**Décidé le 04/12/2026** (Sam : « fait comme tu recommandes ») : **1 A**, **2 A**, **3 A**. Seul le téléphone se code ; le
plafond (au commandé) et les jours de livraison restent comme aujourd'hui.

## 1. Le téléphone : A, B ou un mélange page par page
`1-telephone-menu.png`, `1-telephone-produits.png` : aujourd'hui · A · B côte à côte. Le détail, page par page, et toutes
les captures : `../telephone-pwa/LISEZMOI.md` (§1).
- **A, prudente** : un bouton « Plus » (☰) ouvre un feuillet ; Produits, Boutique, Redevances se lisent seulement ; une
  seule action, « Payer par carte » (Redevances).
- **B, comme la PWA de TF Buddy** : le même feuillet ; on y change un prix (aperçu d'abord), compte le stock, crée une
  campagne, règle la boutique, Stripe, les appareils, l'imprimante, l'abonnement. Risque : la session TF Buddy du magasin
  reste 12 h dans le navigateur d'un téléphone partagé.

## 2. Le plafond d'une réclamation quand rien n'a été livré sur la ligne
Exemple fictif : Beurre AOP 82 %, 2 colis de 5 kg commandés, 0 livré.
- `2-A-commande.png` — **A, aujourd'hui au dashboard** : plafond = le commandé (10 kg) ; « Produit manquant » se réclame en
  entier.
- `2-B-livre.png` — **B, comme le panel TF Buddy** (`from_order.twig` : `max` = la quantité livrée) : au plus 0 kg, la ligne
  ne se réclame pas ; ce qui manque en entier se dit à la réception.

## 3. Nouvelle commande : une date libre ?
- `3-A-jours-de-livraison.png` — **A, aujourd'hui et comme le panel TF Buddy** : « Livrée le » ne propose que les jours de
  livraison du fournisseur (SLFood : mar. · jeu.).
- `3-B-liste.png`, `3-B-date-libre.png` — **B** : « Autre date… » au bout de la liste ouvre un calendrier ; une date hors des
  jours de livraison est dite en ocre (le fournisseur peut refuser ou livrer au jour suivant). À vérifier au banc avant
  de coder : que TF Buddy accepte une date hors de ses jours de livraison.
