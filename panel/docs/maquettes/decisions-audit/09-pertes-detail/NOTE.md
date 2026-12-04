**Fait le 04/12/2026 : option A** (`public/dashboard/doc.js:99`, `:109` ; `public/dashboard/produits.js:122-124`).
# 09 · Le détail des pertes : raisons, employés, heures, incidents (part 5, D3 bis)

**La question.** « Détail PDF » (Pertes) ouvre notre pièce : le top 5 et tous les produits. Les raisons, les employés, les heures et les incidents n'y sont pas. Faut-il ouvrir l'original de TF Buddy par défaut (A), ou recomposer ce détail (B) ?

**Le panel TF Buddy** sert son PDF `GET /shops/{s}/products/waste-evidence/full/pdf` tel quel. Le dashboard l'a déjà derrière « Original TF Buddy ». En ligne, il répond 200 aux comptes du cockpit.

**Pas de recomposition depuis le JSON.** `GET /shops/{s}/products/waste` ne donne que la raison principale de chaque produit (`top_reason`, `top_reason_count`). Vérifié en GET (magasin 3, novembre) : la somme fait 1 002 / 36 / 13 pièces ; l'original donne 1 008 / 38 / 14.

**B, d'où viendraient les données :**
- `GET /panel/shops/{s}/inventory/movements?type=WASTE&from&to` : 100 lignes par page au plus, avec `next_cursor`. Chaque ligne donne `product_name`, `quantity`, `reason`, `employee_name`, `created_at_local`. Ou `…/movements/export?type=WASTE&from&to` : un CSV avec toutes les lignes. Ces routes existent (Stock › Mouvements les lit ; le proxy répond 401, pas 404), mais ne s'ouvrent qu'au compte du magasin.
- Deux routes ne servent pas : `GET /shops/{s}/products/{p}/waste` répond 500 (« Call to undefined method », vu en GET) ; `…/waste-reports/today` ne donne que le jour même, au jeton d'un appareil de cuisine.
- Doublon : les incidents un à un sont déjà dans Stock › Mouvements, type « Pertes » (qui, quand, raison), avec leur CSV.

**Recommandation : A.**
- Ce sont les chiffres de TF Buddy, par définition. Rien de nouveau n'est lu, et cela marche sans le compte du magasin.
- « Notre version » reste à un clic.
- B demande le compte du magasin, ne se vérifie pas sur les vraies données, et pourrait donner un troisième total. TF Buddy en a déjà deux : 1 060 dans le PDF détaillé, 1 061 dans le PDF de synthèse.

**Le code (A).**
- `doc.js:99` : `ouvrir` accepte `debut: 'original'` et `charger(debut)` (`:109`) lit l'URL avec `original=1` (`urlDe`, `:70`), au téléphone aussi (`:102`). `produits.js:124` : `doc` passe `debut: 'original'` pour `pertes-detail`. Rien ne change au serveur.
- Vérifié au banc (`capturer.cjs code`, `code.png`) : la seule pièce demandée porte `original=1`, le bouton dit « Notre version », et « Notre version » ouvre la pièce composée (sans `original`). `node --check` sur les deux fichiers.
- `code.png` : l'en-tête et le bouton sont le vrai écran codé ; la page est celle de A, dessinée (le banc ne rend qu'un PDF vide).

**Incertain.** Pour B : que les mouvements « WASTE » donnent les mêmes totaux que l'original ; on ne peut pas l'essayer sans le compte du magasin. Dans les captures, la page de A est dessinée, avec un magasin et des employés fictifs, car le banc n'a qu'un PDF vide.
