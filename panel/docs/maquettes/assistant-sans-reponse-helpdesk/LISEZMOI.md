# Assistant IA : une question sans réponse part au bureau, si le franchisé le veut

Demande de Sam, 05/12/2026 : « s'il n'y a pas de réponse à la question, demander s'il faut la transmettre au helpdesk ; si
oui, utiliser l'API en place pour envoyer au helpdesk » (Assistance › Mes demandes).

**Maquette seulement : rien n'est codé.** Les captures sont la vraie page (site assemblé, « Magasin démo », équipe du banc) ;
la proposition et la confirmation y sont dessinées. La dernière capture est la vraie page Mes demandes après un vrai envoi
au banc (TF Buddy simulé, personnes fictives) avec le corps que l'écran enverrait. `node capturer.cjs <banc>` les refait.

| Capture | Ce qu'elle montre |
|---|---|
| `avant.png` | aujourd'hui : l'agent dit qu'il n'a pas la réponse, et rien d'autre |
| `apres-1-propose.png` | sous la réponse : « Voulez-vous que je transmette votre question au bureau ? » · Oui, transmettre au bureau · Non merci |
| `apres-2-transmise.png` | après « Oui » : « Question transmise au bureau (CASE-…) », en vert, et « Voir mes demandes › » |
| `apres-3-mes-demandes.png` | la question en tête d'Assistance › Mes demandes, statut Nouvelle |

## Ce qui existe

- L'agent n'a aucun moyen de dire « je n'ai pas la réponse » autrement que dans sa phrase : la réponse (`amSchema`,
  `panel/src/assistant_magasin.php`) n'a pas de champ pour ça. L'écran ne peut donc pas le savoir aujourd'hui.
- Une question peut aussi finir en erreur (refus du modèle, réponse coupée ou illisible, panne) : une ligne rouge, rien d'autre.
- L'envoi au bureau existe : `POST /dashboard/assistance/demande` (`wr_assistance_demande`), la route de « Nouvelle demande »
  de Mes demandes. Elle passe par le helpdesk du cockpit (`hdkPreparer`, `hdkSuivre` : SMS au bureau, suivi du consultant),
  avec le compte TF Buddy du magasin s'il est connecté, sinon celui du cockpit. C'est « une seule voie vers le bureau »
  (03/12/2026).

## Ce qui est proposé

1. **L'agent dit qu'il n'a pas la réponse** : un champ de plus dans sa réponse (`sansReponse`, vrai ou faux), que le prompt
   lui demande de mettre à vrai quand ni la fiche, ni ses outils, ni le manuel ne répondent. L'écran ne devine rien dans
   le texte.
2. **L'écran propose, il n'envoie jamais seul** : sous la réponse (Bilan et Conversation), la question et deux boutons.
   « Non merci » retire la ligne. La même proposition sous une question tombée en erreur.
3. **« Oui » envoie par la route en place**, sans formulaire :
   - titre : la question (190 caractères au plus) ;
   - description : la question, ce que l'agent a répondu, « transmise depuis l'Assistant IA » ;
   - sujet : d'après l'agent qui a répondu (voir la décision 3) ; ni urgent, ni réunion, ni photo.
4. **Après** : la référence en vert et « Voir mes demandes › ». Un refus est dit tel quel. Sans réponse du serveur :
   « issue incertaine, regardez dans Mes demandes » — jamais renvoyée (la règle du dashboard).
5. Une question déjà transmise ne se propose plus (gardé avec la question : `panel_aia_question`, une colonne de plus).

## À décider

1. **Quand proposer ?** Recommandé : quand l'agent dit qu'il n'a pas la réponse (le champ nouveau) **et** quand la question
   tombe en erreur. Variante : seulement quand l'agent le dit.
2. **Qui envoie ?** Recommandé : jamais l'agent seul, toujours après « Oui » (ce que la demande dit).
3. **Le sujet de la demande** (obligatoire dans TF Buddy), choisi sans le demander au franchisé. Recommandé :
   Community manager → Réseaux sociaux ; Spécialiste vente et Spécialiste marketing → Ventes ; Responsable production et
   Acheteur → Produit ; Assistant technique → Application ; Directeur financier et Assistant de direction → Stratégie ;
   les autres (Contrôle qualité, R.H., Formateur, Animateur réseau) → Activités opérationnelles. Variante : un menu du
   sujet à côté du bouton, pré-rempli.
4. **Le budget IA** (maquette `assistant-jauge-budget`) : une question sans réponse a quand même coûté ; elle compte comme
   les autres, sauf avis contraire.
