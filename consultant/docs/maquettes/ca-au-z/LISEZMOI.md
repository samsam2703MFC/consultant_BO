# Le CA au Z partout, la journée en cours en direct (17/12/2026)

Demande de Sam : « je dois avoir les mêmes chiffres » que le tableau P&L de TF Buddy. Audit :
`consultant/docs/audit-ca-tfbuddy-2026-12-17.md`. Choix de Sam (17/12/2026) : **le Z partout**, la journée en cours
relue en direct, l'heure de lecture affichée.

- `avant-resultat.png` : Résultat › Mois tel que Sam l'a vu le 17/12 (Gosselies 43 986 €, lu plus tôt dans la journée).
- `apres-resultat.png` (`apres-resultat.html`) : le même écran au Z, mois en cours relu à l'ouverture puis toutes les
  5 minutes, « lu à 18:11 » ; Gosselies 44 732,10 €, le chiffre de TF Buddy à la même minute (`monthly-summary`).
- `ecrans.png` (`ecrans.html`) : les écrans qui lisent aujourd'hui une autre route que le Z, et leur chiffre de
  novembre avant et après (Gosselies, Sombreffe).

Source du Z en direct : `/shops/{s}/statistics/monthly-summary?date_from=AAAA-MM&date_to=AAAA-MM`
› `sales_before_corrections` (un appel par magasin et par mois, égal au centime à la somme des Z du mois et au tableau
P&L de TF Buddy) ; par jour, `daily-summary` comme aujourd'hui.

Reste ouvert : la règle du B2B (TF Buddy, tickets ≥ 100 € ; cockpit, client avec une TVA valide) ; les primes par
vendeuse (`sales/employees`, pas de Z par vendeuse), hors de ce lot.

Capturer : `node consultant/docs/maquettes/ca-au-z/capturer.js`.
