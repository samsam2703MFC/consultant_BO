# Pour TF Buddy : le signe des différés dans le CSV des ventes du mois

À envoyer par Sam (décision du 16/12/2026 : « corriger au dashboard, et le signaler à TF Buddy »). Exemple aux montants
fictifs ; le cas réel se montre sur un mois du magasin, en privé.

---

Bonjour,

Dans le CSV des ventes du mois (`GET /shops/{id}/reports/sales/monthly/csv?month_year=AAAA-MM`), la colonne
`total_deferral_gross` des lignes de jour est négative, alors que le PDF du même mois et le bloc « MONTHLY SUMMARY » du
même fichier donnent les différés en positif.

Exemple : un jour à 470,00 € (`total_gross`), payé 300,00 € par carte et 50,00 € en espèces, avec 120,00 € de différés.
Le fichier écrit `total_deferral_gross` = -120,00. Avec ce signe, paiements + différés = 230,00 € au lieu de 470,00 €, et
la somme des jours est l'opposé du `total_deferral_gross` du bloc du mois.

Les autres colonnes des jours correspondent au PDF. Pouvez-vous écrire les différés des jours en positif, comme le PDF ?
De notre côté, le dashboard remet le signe en attendant ; il ne touchera plus rien quand le fichier sera corrigé.

Merci.
