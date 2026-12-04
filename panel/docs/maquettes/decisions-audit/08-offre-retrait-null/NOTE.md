**Rien à coder : la modification garde `''` et 0** (`panel/src/offres_client.php:250-261`)

# 08 · Offres : modifier une offre en retrait, `null` ou non ?

**Question.** À la création, un retrait envoie `null` pour l'adresse et les frais ; faut-il aussi `null` sur le PATCH ?

**Le panel TF Buddy.** Création : `null` (`OfferService::insert`). Modification (`offer.view.php:703+`, formulaire natif →
`Offer::manage('edit')` → `OfferService::patch`, tel quel) : `toggleDeliveryInputs` (`:1023-1036`) éteint les quatre
champs (`disabled`), qui ne partent pas : **absents**, jamais `null`. Il éteint aussi la case retrait décochée (absente) :
une offre n'y repasse pas en livraison. La spécification (`OfferInput`, le même schéma pour POST et PATCH) :
`delivery_street`, `_zip`, `_city` en texte, `delivery_cost` en nombre ; `null` n'y est pas prévu.

**Options.** A : `null`, comme à la création. B : absents, comme le panel. C : garder `''` et 0 (aujourd'hui).

**Recommandation : C, garder.** `null` n'est ni dans la spécification du PATCH ni dans ce que le panel envoie en
modification ; il ne s'essaie pas sans écriture réelle. Les champs absents (B) laisseraient dans TF Buddy l'ancienne
adresse et les frais d'une offre passée de la livraison au retrait (au banc : « rue de la Station 14, 6040 Jumet », 15 €) :
le panel le fait par effet de bord (champs éteints), pas par choix. `''` et 0 sont dans les types de la spécification et
effacent l'ancienne adresse. En réel : aucune des 23 offres en retrait (magasins 2, 3, 4) n'a d'adresse ni de frais.

**Code.** Rien. Les corps des images sont ceux que le cockpit envoie au TF Buddy simulé du banc (`capturer.cjs`).

**Incertain.** Ce que le PDF de TF Buddy (`/offers/{id}/document`) montre d'une offre en retrait qui garde une adresse :
non vu. Ce que TF Buddy fait d'un `''` sur `delivery_zip` en réel : le dashboard l'envoie déjà, sans refus connu.
