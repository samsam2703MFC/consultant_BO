#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Le garde-fou des couleurs en dur de panel/public/dashboard/dashboard.css (décision 24 de l'audit complet, 05/12/2026 ;
 * Sam : « un lot à part, page par page », puis « ok vas-y, je te confie »). Sans base, sans réseau, sans navigateur.
 *
 *   php panel/bin/tests_couleurs_dashboard.php
 *
 * La règle est celle de `relever.cjs --faites` (panel/docs/maquettes/decisions-audit-complet/24-couleurs-ombres-en-dur/),
 * portée ici : une page faite (PAGES_FAITES) ne garde en dur que
 *   - le blanc, et le blanc en transparence ;
 *   - une autre opacité d'un jeton, écrite en rgba() avec les trois nombres du jeton (pas de color-mix : une tablette
 *     d'avant 2023 perdrait la couleur) ;
 *   - les valeurs de PERMISES, notées exprès pour la page, chacune avec sa raison.
 * Tout le reste est une couleur de trop : égale à un jeton (→ var(--jeton)), le repli d'une variable que global.css
 * définit toujours (→ retiré), une couleur dérivée du design system (→ son jeton de teinte : --accent-soft…), un presque
 * jeton (→ le jeton, montré à Sam s'il se voit), le noir en transparence (→ l'encre --ink), une couleur sans jeton.
 * La page d'une règle vient du préfixe de sa première classe, sinon du commentaire de section (comme relever.cjs).
 */

$racine = dirname(__DIR__, 2);
$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; } else { $ko++; echo "  KO  $nom" . ($detail !== '' ? "\n      $detail" : '') . "\n"; }
}

/** Les pages faites, lot par lot (NOTE.md de la décision 24). */
const PAGES_FAITES = [
    // Lot 1, 05/12/2026 : les pages sans presque jeton.
    'Produits', 'Concurrence', 'Fidélité', 'Promotions', 'Frais (Trésorerie)', 'Primes (Mon équipe)', 'Temps morts',
    // Lot 2, 05/12/2026 : peu de presque jetons ; ceux à ΔE > 2 tranchés par Sam le même jour (planche-lot2.png, suite codée).
    'Assistant IA', 'commun', 'Semaine, Mois, Année', 'Réclamations (Achats)',
    // Lot 3, 05/12/2026 : Tâches et contrôles, Production, Revue du soir ; ceux à ΔE > 2 tranchés par Sam (planche-lot3.png).
    'Tâches et contrôles', 'Production', 'Revue du soir',
    // Lot 4, 05/12/2026 : l'Opérationnel, avec le bleu unique des canaux ; ceux à ΔE > 2 attendent Sam (planche-lot4a.png…).
    'Opérationnel',
    // Lot 5, 09/12/2026 : le téléphone (cadre, mur, journée) ; l'en-tête passe au filet ; ceux à ΔE > 2 attendent Sam (planche-lot5.png).
    'Téléphone (cadre, mur, journée)',
];
/** La raison des presque jetons gardés (ΔE > 2) : Sam, 05/12/2026, devant les planches des lots 2 et 3 (« ok, make it like that »). */
const CCD_GARDE = 'presque un jeton, mais l’écart se verrait (ΔE > 2) : gardé, Sam l’a décidé le 05/12/2026 devant';
const CCD_SAM4 = 'presque un jeton, mais l’écart se verrait (ΔE > 2) : montré à Sam sur planche-lot4 (a, b…), en attente de sa réponse';
/** Lot 5 (le téléphone, 09/12/2026) : les presque jetons à ΔE > 2, montrés à Sam. */
const CCD_SAM5 = 'presque un jeton, mais l’écart se verrait (ΔE > 2) : montré à Sam sur planche-lot5a.png / planche-lot5b.png, en attente de sa réponse';
/** Les bleus que la NOTE comptait avec ceux des canaux, mais qui ne disent pas le webshop : laissés au lot 4, montrés à Sam. */
const CCD_BLEU = 'un bleu sans jeton qui ne dit pas le webshop : le bleu unique des canaux (--canal-web) ne le couvre pas ; montré à Sam sur planche-lot4 (a, b…)';

/** Les valeurs gardées exprès, par page : la valeur (hex en capitales, ou rgba(r, g, b, a)) → sa raison. */
const PERMISES = [
    'Promotions' => [
        '#0F3B5C' => 'le canal Livraison, un bleu nuit d’identification sans jeton : gardé au lot 4 (au bleu du click & collect, les deux ne se distingueraient plus dans les barres) ; ' . CCD_BLEU,
        '#3B342C' => 'le chiffre écrit sur la barre du comptoir (canaux), sans jeton (ΔE 9 de --ink) : gardé (lisible sur le gris --faint)',
    ],
    'Fidélité' => [
        '#2E6385' => '--fd-bingo : la couleur d’identification de la carte Bingo, sans jeton, gardée',
    ],
    'Primes (Mon équipe)' => [
        'rgba(34, 34, 34, 0.13)' => 'les points des primes : le gris des filets du système (34, 34, 34, celui de --row-line et --pill-line) à une autre opacité ; à --pill-line (0.14) le rendu changerait',
        'rgba(34, 34, 34, 0.28)' => 'un point de prime perdu ou en route : le même gris des filets, plus appuyé',
    ],
    'Assistant IA' => [
        '#E39A1F' => 'la jauge du budget IA presque vide et l’ombre d’un agent « pas content » : ' . CCD_GARDE . ' planche-lot2.png (--lev-xp, ΔE 3,5, est le jeton d’identification du levier XP, pas l’attention)',
        '#2E9E55' => 'l’ombre sous les pieds d’un agent très content : la couleur de l’humeur, une identification sans jeton',
        '#86C596' => 'l’ombre d’un agent content : la couleur de l’humeur',
        '#D93A2B' => 'l’ombre d’un agent pas content du tout : la couleur de l’humeur',
        '#CFC9C0' => 'l’ombre d’un agent à l’humeur du réseau : le gris de l’humeur',
    ],
    'commun' => [
        '#B8901F' => 'l’or du tracé de la valeur du magasin, sans jeton (ΔE 10 de --prize)',
        '#8A8178' => 'la loupe de la recherche du rail : un gris sans jeton (ΔE 5,7 du plus proche) ; le ramener au gris du système se verrait',
        '#2B2B2B' => 'le texte de la recherche du rail : un gris sans jeton (ΔE 5,8 de --ink)',
        '#C9A99C' => 'la bordure du champ de recherche au focus, sans jeton',
        '#A29A90' => 'l’aide du champ de recherche du rail, un gris sans jeton (ΔE 7)',
        '#9A9188' => 'le texte secondaire de la recherche du rail, un gris sans jeton (ΔE 9,9)',
        '#6D655D' => 'le mot trouvé dans la recherche du rail, un gris sans jeton (ΔE 5,4)',
        '#F2C9A0' => 'l’abricot de l’entrée Assistant IA du rail : une identification, sans jeton',
        '#EDBA88' => 'l’abricot de l’entrée Assistant IA du rail, survolée ou ouverte',
    ],
    'Semaine, Mois, Année' => [
        '#F0F7F2' => 'le fond vert pâle d’une tuile atteinte, sans jeton (proche de --table-head par la clarté, d’une autre teinte)',
        '#E5B6BC' => 'le bout rose du dégradé de la jauge d’un message, sans jeton',
        '#BFDCC6' => 'le bout vert du dégradé de la jauge d’un message, sans jeton',
        '#1F4E8C' => 'le bleu de l’information (priorité « info », une annotation) : ' . CCD_BLEU . ' (--chart-goal, le même bleu, ΔE 12,3)',
        '#FBEFF0' => 'le fond rose pâle d’une baisse, sans jeton (d’une autre teinte que --stop-soft)',
        '#E6C65A' => 'la bordure or d’une tuile « or », sans jeton',
        '#B45309' => 'l’orange d’un levier à surveiller, sans jeton',
        '#8D857C' => 'le gris d’un point d’évolution des leviers, sans jeton (ΔE 7 de --muted)',
    ],
    'Réclamations (Achats)' => [
        '#2A2622' => 'le fond posé sous une photo, sous une vignette : ' . CCD_GARDE . ' planche-lot2.png (« garder les noirs posés sur la photo » ; --ink, ΔE 4,1)',
        '#111111' => 'le texte des boutons sur l’image de la caméra : ' . CCD_GARDE . ' planche-lot2.png (« garder ceux de l’appareil photo » ; --ink, ΔE 3,5)',
        '#8A8580' => 'le fond d’une photo en attente, sans jeton',
        'rgba(0, 0, 0, 0.6)' => 'le noir posé sur une photo ou sur l’image de la caméra (bouton, ombre du texte) : hors du papier du système ; Sam : les textes sur photo gardent leur ombre',
        'rgba(0, 0, 0, 0.45)' => 'le bouton posé sur l’image de la caméra : hors du papier du système',
        'rgba(0, 0, 0, 0.7)' => 'l’ombre du message sur l’image de la caméra : gardée (Sam)',
        '#FF3B4A' => 'le repère rouge du viseur de la caméra, sans jeton',
        '#3ECF6A' => 'le viseur de la caméra quand l’étiquette est lue, sans jeton',
        '#FFD54A' => 'le bouton allumé sur l’image de la caméra (la lampe), sans jeton',
    ],
    'Tâches et contrôles' => [
        '#F0F7F2' => 'le fond vert pâle d’une réussite (tuile faite, pastille faite, bandeau sans écart, constat conforme), sans jeton : d’une autre teinte que --table-head ; --green-soft est transparent, sur le papier du bandeau l’écart se verrait',
        '#A8B545' => 'le vert-jaune d’une checklist en partie faite, dans le fil en miniature : une identification sans jeton',
        '#E5B6BC' => 'le rose d’une tâche non faite (fil, pastilles, points, reprise d’un écart) : une identification sans jeton',
        '#FBF3F4' => 'le fond rose pâle de la pastille « non faite », sans jeton (d’une autre teinte que --table-head)',
        '#EAD3D7' => 'le bord de la pastille « non faite » : presque --chart-prev (ΔE 0,6), mais ce jeton est réservé aux graphiques ; gardé',
        '#1F4E8C' => 'le bleu « contrôlé » d’un écart (puce, état, point) : ' . CCD_BLEU . ' (--chart-goal, ΔE 12,3)',
        '#E8B4BB' => 'le liseré de la gravité « majeure » et d’un écart à reprendre, un rose sans jeton',
        '#E8C9A0' => 'le liseré de la gravité « mineure », sans jeton (ΔE 9 de --prize-soft)',
        'rgba(34, 34, 34, 0.03)' => 'le survol d’une ligne d’écart : le gris des filets du système (34, 34, 34, celui de --row-line) à 3 % ; --table-head, le survol du système, est à ΔE 2,1',
        'rgba(0, 0, 0, 0.6)' => 'l’ombre du titre posé sur la photo, au téléphone : gardée (Sam : les textes sur photo gardent leur ombre)',
    ],
    'Production' => [
        '#7A4A12' => 'la cuisson 1 (bord de sa tuile, son étiquette, les barres de sa période) : l’identification d’une cuisson, sans jeton',
        '#F08A2C' => 'le bord de la tuile de la cuisson 2 : identification',
        '#1F5F8B' => 'la cuisson 3 (bord, texte de l’étiquette) : identification ; le bleu du canal Click & collect, sans en être un',
        '#5C5247' => 'la cuisson 4 (bord, texte de l’étiquette) : identification ; presque --muted-2 (ΔE 4,1) : ' . CCD_GARDE . ' planche-lot3.png',
        '#2D7A3E' => 'le bord de la tuile de la cuisson 5 : identification',
        '#F1E4D2' => 'le fond de l’étiquette de la cuisson 1 : identification ; presque --prize-soft (ΔE 2,6) : ' . CCD_GARDE . ' planche-lot3.png',
        '#FDEBD8' => 'le fond de l’étiquette de la cuisson 2 : identification ; presque --prize-soft (ΔE 3,4) : ' . CCD_GARDE . ' planche-lot3.png',
        '#B15D12' => 'le texte de l’étiquette de la cuisson 2 : identification',
        '#E2EEF7' => 'le fond de l’étiquette de la cuisson 3 : identification ; presque --chart-goal-soft (ΔE 0,9), un jeton réservé aux graphiques : gardé',
        '#E7E3DE' => 'le fond de l’étiquette de la cuisson 4 : identification ; presque --line (ΔE 1,6), le jeton des filets pour un fond : gardé',
        '#EEF6F0' => 'le fond vert pâle de l’alerte « rien à recuire », sans jeton',
        '#FDF3F4' => 'le fond rose pâle de l’heure en cours, sans jeton',
    ],
    'Opérationnel' => [
        // L'or de l'objectif atteint et du record (identification, gardé : NOTE, « or de l'objectif atteint »).
        '#FFFBE9' => 'le haut doré de la carte d’un objectif atteint : l’or de l’objectif atteint, une identification sans jeton',
        '#D9A520' => 'l’or de la barre d’un objectif atteint, du record, de la jauge « or » : identification',
        '#F2D268' => 'l’or clair de la barre qui brille (objectif atteint) : identification',
        '#FFF3B0' => 'le reflet de la barre qui brille : identification',
        '#5C4200' => 'le texte sur l’or (objectif atteint, record) : identification',
        '#F7E7A1' => 'le badge trophée, haut du dégradé : identification',
        '#E2B93B' => 'le badge trophée, bas du dégradé : identification',
        '#FFF3C4' => 'le bandeau du record, début du dégradé : identification',
        '#FFE27A' => 'le bandeau du record, milieu : identification',
        '#F5CF57' => 'le bandeau du record, fin : identification',
        '#F3E9C9' => 'la piste de la barre dorée : ' . CCD_SAM4 . ' (--prize-soft, ΔE 3,8 ; dans l’or de l’objectif atteint, garder est recommandé)',
        // Les gris et les teintes sans jeton.
        'rgba(34, 34, 34, 0.05)' => 'le survol d’une heure de la journée (règle sans doute morte) : le gris des filets du système (34, 34, 34) à 5 %',
        '#E5B6BC' => 'le rose d’un jour sous l’objectif, d’une perte, de la première intensité de la frise des postes (morte) : une identification sans jeton (le même qu’à Semaine, Mois)',
        '#E5C9A0' => 'la barre du coût matière du P&L, un sable sans jeton',
        '#5A1A24' => 'l’intensité 1 de la frise des postes (règle sans doute morte), sans jeton',
        '#C9707A' => 'l’intensité 2 de la frise des postes (règle sans doute morte), sans jeton',
        '#A83B48' => 'l’intensité 3 de la frise des postes (règle sans doute morte) : ' . CCD_SAM4 . ' (--chart-real, ΔE 2,4)',
        '#CFE3D2' => 'le liseré vert d’une case faite de la frise (règle sans doute morte), sans jeton',
        '#E8C1C6' => 'le liseré rose d’une case pas faite de la frise (règle sans doute morte), sans jeton',
        '#FBEFF0' => 'le fond rose pâle d’un stock à zéro, sans jeton (d’une autre teinte que --stop-soft)',
        '#F4F9F5' => 'le fond vert pâle d’un stock en ordre, sans jeton (d’une autre teinte que --table-head)',
        'rgba(178, 106, 0, 0.35)' => 'le liseré orange d’un stock à surveiller, sans jeton',
        'rgba(192, 24, 43, 0.35)' => 'le liseré rouge d’un stock négatif : ' . CCD_SAM4 . ' (--stop à 35 %, ΔE 5,2 posé sur blanc)',
        '#A49B8F' => 'le « i » de la comparaison sur 12 semaines, un gris sans jeton (ΔE 6,8)',
        '#FFF2E3' => 'le fond de la promotion du jour, de l’étiquette « devis » d’un client pro : ' . CCD_SAM4 . ' (--chip, ΔE 4,2)',
        '#FBECD8' => 'le fond d’une part à surveiller, d’un produit qui va manquer, d’une heure sous la prévision : ' . CCD_SAM4 . ' (--prize-soft, ΔE 2,3)',
        '#8A4E05' => 'le texte d’une part pro à surveiller, un brun sans jeton (ΔE 6,3 de --prize-ink)',
        '#F8E0E3' => 'le fond d’une rupture, d’une heure vide : ' . CCD_SAM4 . ' (--stop-soft, ΔE 3,3 ; --chart-prev, plus proche, est réservé aux graphiques)',
        '#8C1020' => 'le texte d’une part pro trop haute, de la projection du duel : ' . CCD_SAM4 . ' (--stop pour le dépassement, ΔE 8,5 ; --chart-real pour la projection, comme le fait déjà .op-ds)',
        '#A61E1E' => 'le texte et le tracé d’une baisse d’un canal : ' . CCD_SAM4 . ' (--stop, ΔE 2,8 ; son fond est passé à --stop à 10 %)',
        '#8A837B' => 'les textes du cumul d’un canal, un gris sans jeton (ΔE 6,3)',
        '#7A4A12' => 'l’étiquette « bundle » : identification sans jeton (le brun de la cuisson 1)',
        '#F08A2C' => 'l’étiquette « promotion » : identification sans jeton (l’orange de la cuisson 2)',
        '#F8E3E5' => 'le fond d’un verdict « à revoir », d’un jour sous J−7 : ' . CCD_SAM4 . ' (--stop-soft, ΔE 2,8)',
        '#FBE3E5' => 'le fond d’un invendu « casse » : ' . CCD_SAM4 . ' (--stop-soft, ΔE 2,9)',
        '#9F1424' => 'le texte d’un invendu « casse » : ' . CCD_SAM4 . ' (--stop, ΔE 6,2 ; --accent, plus proche, n’est pas une perte)',
        '#FDF0D8' => 'le fond d’un invendu « qualité » : ' . CCD_SAM4 . ' (--prize-soft, ΔE 2,02)',
        '#9A5A00' => 'le texte d’un invendu « qualité », un brun sans jeton (ΔE 8,2 de --prize-ink)',
        '#E3F1E5' => 'le fond d’un invendu « repris », un vert pâle sans jeton',
        '#8A7F72' => 'l’équipe dans la frise de la journée (recouverte par .op-ds : --muted-2), un gris sans jeton',
        '#BDB3A6' => 'l’équipe hors poste dans la frise (recouverte par .op-ds : --faint) : ' . CCD_SAM4 . ' (--faint, ΔE 2,04)',
        '#D9822B' => 'le four dans la frise de la journée (ligne retirée le 19/11/2026), identification',
        '#E8CBA0' => 'la vitrine dans la frise de la journée (ligne retirée), identification',
        '#6B4A14' => 'le texte de la vitrine dans la frise (ligne retirée) : ' . CCD_SAM4 . ' (--prize-ink, ΔE 4,6)',
        '#FFF6E8' => 'la ligne choisie de l’équipe du jour : ' . CCD_SAM4 . ' (--total-line, ΔE 3,6)',
        '#C9781E' => 'l’heure de pointe d’une personne de l’équipe, un orange sans jeton',
        '#F2E6D6' => 'l’étiquette « production » de l’équipe : ' . CCD_SAM4 . ' (--prize-soft, ΔE 3,2)',
        '#9A5F1F' => 'le texte de l’étiquette « production », identification',
        '#ECE8F3' => 'l’étiquette « vente » de l’équipe, un violet pâle d’identification',
        '#5F4F86' => 'le texte de l’étiquette « vente », identification',
        '#EADFCE' => 'le bord d’une heure de l’équipe : ' . CCD_SAM4 . ' (--line, ΔE 3,8)',
        '#7C6A9E' => 'la barre des ventes d’une heure de l’équipe, un violet d’identification',
        '#B8742A' => 'le four et la production d’une heure de l’équipe : ' . CCD_SAM4 . ' (--prize, ΔE 4,1)',
        '#8A5A12' => 'l’étiquette d’une ligne de la frise : ' . CCD_SAM4 . ' (--prize-ink, ΔE 4,3)',
        '#9A5A06' => 'le texte d’un produit qui va manquer, d’une heure sous la prévision, un brun sans jeton (ΔE 8,3 de --prize-ink)',
        '#2F5D8A' => 'le texte « trop » d’un produit, la fin de journée J−7 du duel (recouverts au bureau par .op-ds, visibles au téléphone) : ' . CCD_BLEU . ' ; J−7, comparaison, pas un objectif : --chart-goal (ΔE 7,3) n’a pas le rôle',
        '#9B1324' => 'le nombre de produits à manquer (recouvert par .op-ds : --stop), « sans recuisson » de la fiche de stock : ' . CCD_SAM4 . ' (--stop, ΔE 6,9)',
        '#F3F7F3' => 'le fond de l’heure d’un produit de la vitrine : ' . CCD_SAM4 . ' (--table-head, ΔE 3)',
        '#F3F7FB' => 'le fond de l’onglet long life choisi (recouvert par .op-ds) : ' . CCD_SAM4 . ' (--table-head, ΔE 4,5)',
        '#222222' => 'le liseré de l’heure en cours (short life, au téléphone) : ' . CCD_SAM4 . ' (--ink, ΔE 3,4)',
        '#6B655D' => 'le texte d’une heure vendue (short life), un gris sans jeton (ΔE 5)',
        '#E9F2EA' => 'le fond d’une heure prévue (short life) : identification du prévu, un vert pâle sans jeton',
        '#245F31' => 'le texte d’une heure prévue (short life) : identification du prévu',
        '#DCEBDF' => 'le fond prévu d’un total, d’une catégorie (short life) : identification du prévu',
        '#B45309' => 'l’orange d’une heure vendue sous la prévision, sans jeton (le même qu’à Semaine, Mois, Année)',
        '#3D3A36' => 'le texte d’une heure vendue (short life), un gris sans jeton (ΔE 10 de --ink)',
        '#2A78D6' => 'le focus d’une ligne de promotion, les ventes cumulées de la fiche de stock : ' . CCD_SAM4 . ' (le jeton le plus proche, --mc-fb, est Facebook : le focus irait à --accent, la vente cumulée au bleu unique --chart-goal, ΔE 7,2)',
        'rgba(42, 120, 214, 0.07)' => 'le point choisi du graphique de la fiche produit : le même bleu à 7 %, il suit #2A78D6',
        'rgba(235, 104, 52, 0.14)' => 'la zone orange de la légende de la fiche produit, sans jeton',
        '#D9A3AB' => 'les hachures de la projection du duel (recouvertes par .op-ds), un rose sans jeton',
        '#E9C4C9' => 'les hachures de la projection du duel (recouvertes par .op-ds) : ' . CCD_SAM4 . ' (--chart-prev, ΔE 5)',
        '#9FBBD6' => 'les hachures de la journée J−7 du duel (au téléphone) : ' . CCD_BLEU,
        '#C6D8E8' => 'les hachures de la journée J−7 du duel (au téléphone) : ' . CCD_BLEU,
        '#1F3F5E' => 'la fin de journée J−7 dans la barre du duel (recouverte par .op-ds) : ' . CCD_BLEU . ' ; J−7, comparaison, pas un objectif',
        '#A88D62' => 'le J−7 du B2B, le brun du canal pro éclairci : identification, sans jeton',
        '#D8C3A0' => 'les hachures de la journée J−7 du B2B : identification',
        '#E9DCC6' => 'les hachures de la journée J−7 du B2B (recouvertes par .op-ds) : ' . CCD_SAM4 . ' (--prize-soft, ΔE 2,7)',
        '#B39A70' => 'le J−7 du B2B heure par heure (trait, point, légende) : le brun clair du canal pro, identification',
        '#A1978A' => 'le nombre de clients d’une heure (recouvert par .op-ds : --muted), un gris sans jeton',
        '#B98A90' => 'le panier d’une heure qui pèse peu (recouvert par .op-ds : --muted), un rose sans jeton',
        '#E6DED3' => 'la piste d’une jauge de la frise des jours : presque --line (ΔE 1,5), le jeton des filets pour un fond ; --chip est à ΔE 2,2 : gardé',
        '#E9EEF6' => 'le fond de la réponse « pas besoin de recuire » : ' . CCD_SAM4 . ' (--chart-goal-soft, ΔE 3,1, un jeton d’identification)',
        '#1F4E8C' => 'le chiffre de la réponse « pas besoin de recuire », le prix d’une promotion : ' . CCD_BLEU . ' (--chart-goal, ΔE 12,3)',
        '#4B5A4E' => 'la phrase de la réponse de la fiche de stock, un gris vert sans jeton',
        '#8B8378' => 'les axes, la prévision et les légendes de la fiche de stock, un gris sans jeton (ΔE 6,3 de --muted)',
        '#CFC6BA' => 'la moyenne des derniers mêmes jours (fiche de stock), un gris sans jeton (ΔE 5,6 de --faint)',
        '#C2541F' => 'les cuissons de la fiche de stock, un orange sans jeton',
        '#6F675E' => 'une cuisson passée de la fiche de stock : ' . CCD_SAM4 . ' (--muted, ΔE 4,6)',
        '#EB6834' => 'la recuisson proposée de la fiche de stock, un orange sans jeton',
        '#F0E9DF' => 'le filet entre les cuissons de la fiche de stock : presque --chip (ΔE 0,7), un jeton de surface pour un filet ; --line est à ΔE 2,2 : gardé',
        '#FBE3E6' => 'le fond « sans recuisson » de la fiche de stock : ' . CCD_SAM4 . ' (--stop-soft, ΔE 3,3)',
        '#3B3631' => 'le nom d’un produit d’une promotion dépliée, un gris sans jeton (ΔE 9,2 de --ink)',
        '#D8D1C7' => 'la poignée d’une feuille au téléphone : ' . CCD_SAM4 . ' (--line, ΔE 3,6)',
        'rgba(0, 0, 0, 0.6)' => 'la croix posée sur une photo : hors du papier du système (comme aux Réclamations)',
        // Les pâles des bleus : presque --chart-goal-soft, un jeton réservé aux graphiques (le précédent du lot 3).
        '#E7F0F7' => 'le fond de l’étiquette « facture » d’un client pro : presque --chart-goal-soft (ΔE 1,9), réservé aux graphiques : gardé',
        '#E6EEF5' => 'le fond de l’étiquette « click & collect » : presque --chart-goal-soft (ΔE 1,9), réservé aux graphiques : gardé',
        '#DDE7EF' => 'le fond de l’étiquette « livraison » : presque --chart-goal-soft (ΔE 1), réservé aux graphiques : gardé',
        '#E2EEF7' => 'le fond d’un invendu « dégustation » : presque --chart-goal-soft (ΔE 0,9), réservé aux graphiques : gardé',
        '#E2ECF5' => 'le fond d’un produit « trop » (recouvert par .op-ds : --chip) : presque --chart-goal-soft (ΔE 1), réservé aux graphiques : gardé',
        // Le bleu de J−7 : presque --chart-goal, mais J−7 est une comparaison, pas un objectif (règle de la session : non codé).
        '#2F6EA5' => 'le bleu de J−7 (barre, courbe, points et légende du duel, chiffres du tableau), du long life (onglet L, jauge) et des commandes de la frise : presque --chart-goal (ΔE 1,9), mais J−7, comparaison, pas un objectif : gardé',
        // Les bleus qui ne disent pas le webshop.
        '#1F5F8B' => 'les clients pro en bleu (carte B2B, part du pro, la carte des canaux quand il y a du pro), l’état « en cours » d’une commande, l’étiquette « facture », un invendu « dégustation » : ' . CCD_BLEU . ' (le pro : --canal-pro, le brun du B2B ; les autres : --chart-goal, ΔE 6,1)',
        '#0F3B5C' => 'le canal Livraison (barre, tuile, piles, étiquette) : gardé (au bleu du click & collect, les deux ne se distingueraient plus) ; ' . CCD_BLEU,
    ],
    'Revue du soir' => [
        '#2D7A3E' => 'le vert d’une tâche faite (texte, rond, bord) : sans jeton (classe d), à ΔE 5,1 de --green ; gardé, Sam l’a décidé le 05/12/2026 devant planche-lot3.png (« aussi à voir »)',
        'rgba(45, 122, 62, 0.12)' => 'le fond du même vert, à 12 % : il suit le vert',
        '#F2D268' => 'l’or du mot « en cours » sur le bouton sombre de la revue, sans jeton',
        '#2E2924' => 'le survol du bouton sombre de la revue, sans jeton (ΔE 5,3 de --ink)',
        'rgba(0, 0, 0, 0.35)' => 'l’ombre portée du cadre de téléphone de la revue : gardée (Sam)',
        '#B45309' => 'l’orange d’une réponse à surveiller, sans jeton (le même qu’à Semaine, Mois, Année)',
        '#FDF4F5' => 'le fond rose pâle d’une checklist pas finie, sans jeton (d’une autre teinte que --paper)',
        '#7FB08A' => 'le rond « fait, pas coché », un vert pâle sans jeton',
    ],
    'Téléphone (cadre, mur, journée)' => [
        // Lot 5, 09/12/2026. Les couleurs d'identification du téléphone, sans jeton : gardées.
        '#D98A0B' => 'l’orange du feu « à surveiller » des trois onglets (points, petites barres, damier, semaine, légende), sans jeton : --prize, l’or, est à ΔE 9,6 ; --lev-xp (6,6) identifie le levier XP',
        'rgba(34, 34, 34, 0.18)' => 'le point neutre (« rien ou en cours ») des tuiles, des onglets, de la légende : le gris des filets du système (34, 34, 34) à 18 %',
        'rgba(34, 34, 34, 0.07)' => 'une case vide du damier : le gris des filets à 7 % ; presque --row-line (ΔE 0,4), mais c’est le jeton d’un filet, ici un fond : gardé',
        '#1F5F8B' => 'le CA pro en bleu au téléphone (.mb-r .v.pro) : ' . CCD_BLEU . ' ; il suit le pro en bleu du bureau (--canal-pro proposé au lot 4)',
        '#E5B6BC' => 'le bout rose de la jauge du rang dans le réseau, sans jeton (le même qu’à Semaine, Mois)',
        '#BFDCC6' => 'le bout vert de la jauge du rang dans le réseau, sans jeton (le même qu’à Semaine, Mois)',
        '#FDF5F6' => 'le fond rose pâle d’une tuile à reprendre, sans jeton (d’une autre teinte que --table-head)',
        '#E8B9C2' => 'les hachures roses du jour en cours (Semaine), avec --chart-real : sans jeton (--chart-prev est à ΔE 8,5)',
        '#CFC7BB' => 'le pointillé d’un jour à venir (Semaine), un gris sans jeton (ΔE 5,7 de --faint)',
        '#3B3631' => 'la journée : une personne qui arrive (texte, liseré), les cuissons ; un gris sans jeton (ΔE 9,2 de --ink), le même qu’à l’Opérationnel',
        '#5F6F86' => 'la journée : une personne au planning d’un autre jour, un bleu-gris sans jeton',
        // Les presque jetons à ΔE > 2 : montrés à Sam sur planche-lot5a.png / planche-lot5b.png, avec la recommandation.
        '#F5E3E5' => 'le fond de l’onglet ouvert de la barre du bas : ' . CCD_SAM5 . ' (--stop-soft, ΔE 3,1, est l’arrêt ; recommandé : --accent-soft-2, la sélection, ΔE 4,1)',
        '#F0DCB8' => 'le bord d’une tuile à surveiller : ' . CCD_SAM5 . ' (recommandé : --prize-soft, ΔE 4,2)',
        '#DDD5CA' => 'la barre d’une personne qui a fini (la journée, sa légende) : ' . CCD_SAM5 . ' (recommandé : --chip, ΔE 4,1 ; --line, 2,8, est le jeton des filets)',
        '#6F675E' => 'le nom d’une personne qui a fini (la journée) : ' . CCD_SAM5 . ' (recommandé : --muted, ΔE 4,6, comme au bureau)',
        '#F0C9CF' => 'le bord d’une tuile à reprendre : ' . CCD_SAM5 . ' (--chart-prev, ΔE 4,9, est réservé aux graphiques : gardé, recommandé)',
        '#D9D3C9' => 'la barre d’un jour sans verdict (Semaine) : ' . CCD_SAM5 . ' (--line, ΔE 3,2, est le jeton des filets : gardé, recommandé)',
        '#D9CFC3' => 'les petites barres d’une tuile : ' . CCD_SAM5 . ' (--line, ΔE 4,4 : gardé, recommandé ; règle peut-être morte)',
    ],
];

/** Les jetons de global.css proposés au relevé (§3), dans l'ordre de relever.cjs, plus ceux de la décision 24. */
const CCD_JETONS = ['--ink', '--muted-2', '--muted', '--faint', '--paper', '--table-head', '--total-line', '--chip', '--prize-soft', '--stop-soft',
    '--line', '--row-line', '--accent', '--danger', '--green', '--prize', '--prize-ink', '--stop',
    '--mc-fb', '--mc-ig', '--mc-meta', '--mc-gg', '--mc-nl', '--chart-real', '--chart-prev', '--chart-goal', '--chart-goal-soft', '--color-popup',
    '--lev-trafic', '--lev-recurrence', '--lev-xp', '--lev-food-cost', '--lev-labour-cost', '--lev-overhead-cost',
    '--accent-hover', '--accent-soft', '--accent-soft-2', '--green-soft', '--pill-line', '--veil', '--canal-web', '--canal-pro'];
/** Les couleurs dérivées du design system (§3) : elles ont leur jeton de teinte, écrites en dur elles sont de trop. */
const CCD_DERIVEES = [[141, 29, 44, 0.05], [141, 29, 44, 0.08], [63, 122, 82, 0.12], [179, 38, 30, 0.07], [34, 34, 34, 0.14], [24, 18, 20, 0.42], [111, 22, 34, 1.0]];
/** Les jetons neufs de la décision 24 (global.css et docs/DESIGN_SYSTEM.md §3). */
const CCD_NEUFS = ['--accent-hover' => '#6f1622', '--accent-soft' => 'rgba(141, 29, 44, 0.05)', '--accent-soft-2' => 'rgba(141, 29, 44, 0.08)',
    '--green-soft' => 'rgba(63, 122, 82, 0.12)', '--pill-line' => 'rgba(34, 34, 34, 0.14)', '--veil' => 'rgba(24, 18, 20, 0.42)',
    '--shadow-seg' => '0 1px 2px rgba(0, 0, 0, 0.08)', '--shadow-float' => '0 6px 18px rgba(28, 26, 23, 0.12)', '--canal-web' => '#1B6FA8', '--canal-pro' => '#7A5C2E'];

/* ---- La lecture d'une feuille (css.cjs) ------------------------------------------------------------------------- */
/** Les règles : [{sel, media, ligne, section, decls: [{prop, val, ligne}]}] ; les commentaires deviennent des blancs. */
function ccdRegles(string $css): array
{
    $coms = []; $nu = ''; $n = strlen($css);
    for ($i = 0; $i < $n;) {
        if (substr($css, $i, 2) === '/*') {
            $f = strpos($css, '*/', $i + 2); $fin = $f === false ? $n : $f + 2; $t = substr($css, $i, $fin - $i);
            $coms[] = ['pos' => $i, 'texte' => trim(substr($t, 2, -2)), 'enTete' => $i === 0 || $css[$i - 1] === "\n"];
            $nu .= (string) preg_replace('/[^\n]/', ' ', $t); $i = $fin;
        } elseif ($css[$i] === '"' || $css[$i] === "'") {
            $j = $i + 1; while ($j < $n && $css[$j] !== $css[$i]) { if ($css[$j] === '\\') { $j++; } $j++; }
            $nu .= substr($css, $i, $j + 1 - $i); $i = $j + 1;
        } else { $nu .= $css[$i++]; }
    }
    $lignes = ccdIndexLignes($nu);
    $section = static function (int $pos) use ($coms): ?string { $s = null; foreach ($coms as $c) { if ($c['pos'] > $pos) { break; } if ($c['enTete']) { $s = $c['texte']; } } return $s; };
    $out = []; $pile = []; $debut = 0; $par = 0; $m = strlen($nu);
    for ($i = 0; $i < $m; $i++) {
        $ch = $nu[$i];
        if ($ch === '(') { $par++; } elseif ($ch === ')') { $par--; }
        elseif ($ch === '{' && $par === 0) {
            $brut = substr($nu, $debut, $i - $debut);
            $pile[] = ['tete' => (string) preg_replace('/\s+/', ' ', trim($brut)), 'pos' => $debut + (strlen($brut) - strlen(ltrim($brut))), 'corps' => $i + 1];
            $debut = $i + 1;
        } elseif ($ch === '}' && $par === 0) {
            $b = array_pop($pile); if ($b === null) { $debut = $i + 1; continue; }
            $dedans = substr($nu, $b['corps'], $i - $b['corps']);
            if (!preg_match('/^@(media|supports|keyframes|-webkit-keyframes|container|layer)/', $b['tete']) && !str_contains($dedans, '{')) {
                $out[] = ['sel' => $b['tete'], 'ligne' => ccdLigne($lignes, $b['pos']), 'section' => $section($b['pos']), 'decls' => ccdDeclarations($nu, $b['corps'], $i, $lignes)];
            }
            $debut = $i + 1;
        } elseif ($ch === ';' && $par === 0 && !$pile) { $debut = $i + 1; }
    }
    return $out;
}
function ccdDeclarations(string $nu, int $a, int $z, array $lignes): array
{
    $L = []; $d = $a; $par = 0;
    $pousser = static function (int $fin) use (&$d, &$L, $nu, $lignes): void {
        $brut = substr($nu, $d, $fin - $d); $k = strpos($brut, ':'); if ($k === false || trim($brut) === '') { return; }
        $prop = trim(substr($brut, 0, $k));
        $L[] = ['prop' => str_starts_with($prop, '--') ? $prop : strtolower($prop), 'val' => trim(substr($brut, $k + 1)), 'ligne' => ccdLigne($lignes, $d + (strlen($brut) - strlen(ltrim($brut))))];
    };
    for ($i = $a; $i < $z; $i++) {
        $ch = $nu[$i];
        if ($ch === '(') { $par++; } elseif ($ch === ')') { $par--; }
        elseif ($ch === '"' || $ch === "'") { $j = $i + 1; while ($j < $z && $nu[$j] !== $ch) { if ($nu[$j] === '\\') { $j++; } $j++; } $i = $j; }
        elseif ($ch === ';' && $par === 0) { $pousser($i); $d = $i + 1; }
    }
    $pousser($z);
    return $L;
}
function ccdIndexLignes(string $t): array { $idx = [0]; $o = 0; while (($p = strpos($t, "\n", $o)) !== false) { $idx[] = $p + 1; $o = $p + 1; } return $idx; }
function ccdLigne(array $idx, int $pos): int { $a = 0; $b = count($idx) - 1; while ($a < $b) { $m = ($a + $b + 1) >> 1; if ($idx[$m] <= $pos) { $a = $m; } else { $b = $m - 1; } } return $a + 1; }

/* ---- Les couleurs d'une valeur ---------------------------------------------------------------------------------- */
const CCD_NOMMEES = ['white' => [255, 255, 255], 'black' => [0, 0, 0], 'red' => [255, 0, 0], 'green' => [0, 128, 0], 'blue' => [0, 0, 255], 'gray' => [128, 128, 128], 'grey' => [128, 128, 128],
    'silver' => [192, 192, 192], 'orange' => [255, 165, 0], 'yellow' => [255, 255, 0], 'gold' => [255, 215, 0], 'purple' => [128, 0, 128], 'pink' => [255, 192, 203], 'brown' => [165, 42, 42],
    'navy' => [0, 0, 128], 'teal' => [0, 128, 128], 'maroon' => [128, 0, 0], 'olive' => [128, 128, 0], 'lime' => [0, 255, 0], 'aqua' => [0, 255, 255], 'cyan' => [0, 255, 255], 'fuchsia' => [255, 0, 255], 'magenta' => [255, 0, 255],
    'crimson' => [220, 20, 60], 'tomato' => [255, 99, 71], 'coral' => [255, 127, 80], 'salmon' => [250, 128, 114], 'khaki' => [240, 230, 140], 'beige' => [245, 245, 220], 'ivory' => [255, 255, 240], 'linen' => [250, 240, 230],
    'whitesmoke' => [245, 245, 245], 'gainsboro' => [220, 220, 220], 'lightgray' => [211, 211, 211], 'lightgrey' => [211, 211, 211], 'darkgray' => [169, 169, 169], 'darkgrey' => [169, 169, 169], 'dimgray' => [105, 105, 105], 'dimgrey' => [105, 105, 105],
    'firebrick' => [178, 34, 34], 'darkred' => [139, 0, 0], 'indianred' => [205, 92, 92], 'seagreen' => [46, 139, 87], 'forestgreen' => [34, 139, 34], 'darkgreen' => [0, 100, 0], 'steelblue' => [70, 130, 180], 'royalblue' => [65, 105, 225],
    'slategray' => [112, 128, 144], 'slategrey' => [112, 128, 144], 'tan' => [210, 180, 140], 'peru' => [205, 133, 63], 'sienna' => [160, 82, 45], 'chocolate' => [210, 105, 30], 'goldenrod' => [218, 165, 32], 'darkorange' => [255, 140, 0], 'orangered' => [255, 69, 0]];

/** Les couleurs écrites en dur dans une valeur : [{texte, i, rgba}]. Les url(…), les noms de variable et les chaînes ne comptent pas. */
function ccdCouleurs(string $val): array
{
    $blanc = static fn (array $m): string => str_repeat(' ', strlen($m[0]));
    $masque = (string) preg_replace_callback('/url\([^)]*\)/i', $blanc, $val);
    $masque = (string) preg_replace_callback('/var\(\s*--[\w-]+/i', $blanc, $masque);
    $masque = (string) preg_replace_callback('/(["\'])(?:\\\\.|(?!\1).)*\1/', $blanc, $masque);
    $re = '/#[0-9a-fA-F]{3,8}(?![0-9a-zA-Z_-])|\b(?:rgba?|hsla?)\(\s*[^()]*\)|(?<![\w#.-])(?:' . implode('|', array_keys(CCD_NOMMEES)) . ')(?![\w-]|\s*\()/i';
    preg_match_all($re, $masque, $m, PREG_OFFSET_CAPTURE);
    $L = [];
    foreach ($m[0] as [$t, $i]) {
        $tl = strtolower($t);
        if ($t[0] === '#') { $rgba = ccdHex($t); }
        elseif (str_starts_with($tl, 'rgb')) { $rgba = ccdRgb($t); }
        elseif (str_starts_with($tl, 'hsl')) { $rgba = ccdHsl($t); }
        else { $rgba = array_merge(CCD_NOMMEES[$tl], [1.0]); }
        if ($rgba !== null) { $L[] = ['texte' => $t, 'i' => $i, 'rgba' => $rgba]; }
    }
    return $L;
}
function ccdHex(string $t): ?array
{
    $h = substr($t, 1); if (!in_array(strlen($h), [3, 4, 6, 8], true)) { return null; }
    $p = strlen($h) <= 4 ? array_map(static fn ($c) => $c . $c, str_split($h)) : str_split($h, 2);
    $n = array_map('hexdec', $p);
    return [$n[0], $n[1], $n[2], count($n) > 3 ? round($n[3] / 255 * 1000) / 1000 : 1.0];
}
function ccdNombres(string $t): array { preg_match_all('/-?\d*\.?\d+%?/', substr($t, strpos($t, '(') + 1, -1), $m); return $m[0]; }
function ccdRgb(string $t): ?array
{
    $n = ccdNombres($t); if (count($n) < 3) { return null; }
    $c = array_map(static fn ($x) => str_ends_with($x, '%') ? (int) round((float) $x * 2.55) : (int) round((float) $x), array_slice($n, 0, 3));
    $a = !isset($n[3]) ? 1.0 : (str_ends_with($n[3], '%') ? (float) $n[3] / 100 : (float) $n[3]);
    return [$c[0], $c[1], $c[2], $a];
}
function ccdHsl(string $t): ?array
{
    $n = ccdNombres($t); if (count($n) < 3) { return null; }
    $h = fmod(fmod((float) $n[0], 360) + 360, 360) / 360; $s = (float) $n[1] / 100; $l = (float) $n[2] / 100;
    $q = $l < 0.5 ? $l * (1 + $s) : $l + $s - $l * $s; $p = 2 * $l - $q;
    $f = static function (float $x) use ($p, $q): float { $x = fmod($x + 1, 1); return $x < 1 / 6 ? $p + ($q - $p) * 6 * $x : ($x < 1 / 2 ? $q : ($x < 2 / 3 ? $p + ($q - $p) * (2 / 3 - $x) * 6 : $p)); };
    $a = !isset($n[3]) ? 1.0 : (str_ends_with($n[3], '%') ? (float) $n[3] / 100 : (float) $n[3]);
    return [(int) round($f($h + 1 / 3) * 255), (int) round($f($h) * 255), (int) round($f($h - 1 / 3) * 255), $a];
}
function ccdMemes(array $x, array $y): bool { return $x[0] === $y[0] && $x[1] === $y[1] && $x[2] === $y[2] && abs($x[3] - $y[3]) < 0.0005; }
/** La clé d'une valeur dans PERMISES : #RRGGBB, ou rgba(r, g, b, a). */
function ccdCle(array $c): string
{
    return $c[3] >= 1 ? sprintf('#%02X%02X%02X', $c[0], $c[1], $c[2]) : sprintf('rgba(%d, %d, %d, %s)', $c[0], $c[1], $c[2], rtrim(rtrim(number_format($c[3], 3, '.', ''), '0'), '.'));
}

/* ---- Les jetons de global.css ----------------------------------------------------------------------------------- */
/** [brut: toutes les variables du :root, J: nom → rgba des jetons proposés]. */
function ccdJetons(string $globalCss): array
{
    $brut = [];
    foreach (ccdRegles($globalCss) as $r) { if ($r['sel'] === ':root') { foreach ($r['decls'] as $d) { if (str_starts_with($d['prop'], '--')) { $brut[$d['prop']] = $d['val']; } } } }
    $J = [];
    foreach (CCD_JETONS as $n) { $c = isset($brut[$n]) ? (ccdCouleurs($brut[$n])[0]['rgba'] ?? null) : null; if ($c !== null) { $J[$n] = $c; } }
    return [$brut, $J];
}

/* ---- La page d'une règle (relever.cjs, pageDe) ------------------------------------------------------------------ */
const CCD_CONTEXTE = '/^(mob|db-mob|db-rail-on|db-vue-[\w-]+|pp-emb|pm-emb|on|off|ok|ko|wa)$/';
const CCD_PAGES = [
    ['Téléphone (cadre, mur, journée)', '/^(mb|mbp|ma|jm)(-|$)/'],
    ['Opérationnel', '/^(op|vt|sk|eq|im|fr|co|fi)(-|$)|^db-(st(bar|t|l|d)?|pro|split|inv|j7|fz|per|cmdt|c12|or|badge|rec|promo|frise|al|tm|ent|jm|jours|casc|chart|pl|heat|hb)(-|$)|^bdl(-|$)/'],
    ['Tâches et contrôles', '/^(tj|cqf|cqk|cq|cqbd)(-|$)|^db-(taches|tdrop|nc\w*|cq\w*)(-|$)/'],
    ['Revue du soir', '/^rv(-|$)/'],
    ['Temps morts', '/^tm(-|$)/'],
    ['Production', '/^pp(-|$)/'],
    ['Primes (Mon équipe)', '/^pr(-|$)/'],
    ['Semaine, Mois, Année', '/^(qb|chr|cal|lv|ac|acp)(-|$)|^db-(an|nv|act|rit|s6\w*|dl|tui|bt|ndrop|tf|bench|rech)(-|$)/'],
    ['Frais (Trésorerie)', '/^fx(-|$)/'],
    ['Produits', '/^(pd|db-pd)(-|$)/'],
    ['Promotions', '/^(pm|pmc|cn|db-pmc)(-|$)/'],
    ['Concurrence', '/^bm(-|$)/'],
    ['Fidélité', '/^(fd|fdc|fdp|moi)(-|$)/'],
    ['Réclamations (Achats)', '/^rc(-|$)/'],
    ['Assistant IA', '/^(ia|ag|jb)(-|$)|^db-btn-ia(-|$)/'],
    ['Réseaux sociaux', '/^rx(-|$)/'],
    ['commun', '/^db-(rail|rq|av|nav|vpop|valo\w*|vtr|ong|btn|err|card|t|hd|titre|lab|mini|note|sk|tu)(-|$)|^(sidebar|dash)(-|$)/'],
];
const CCD_MOTS = [
    ['/t[ée]l[ée]phone|mobile/iu', 'Téléphone (cadre, mur, journée)'], ['/op[ée]rationnel|vitrine|short life|long life|duel|invendus|canaux|comptoir|clients pro/iu', 'Opérationnel'],
    ['/t[âa]ches|checklist|contr[ôo]les? en photo|non-conformit/iu', 'Tâches et contrôles'], ['/revue du soir/iu', 'Revue du soir'], ['/temps morts/iu', 'Temps morts'],
    ['/primes/iu', 'Primes (Mon équipe)'], ['/trimestre|ann[ée]e|semaine|mois|leviers|calendrier/iu', 'Semaine, Mois, Année'], ['/frais/iu', 'Frais (Trésorerie)'],
    ['/promotion|coefficient/iu', 'Promotions'], ['/produit/iu', 'Produits'], ['/concurren/iu', 'Concurrence'], ['/fid[ée]lit/iu', 'Fidélité'], ['/r[ée]clamation/iu', 'Réclamations (Achats)'],
    ['/assistant|agent/iu', 'Assistant IA'], ['/rail|barre du haut|valeur du magasin/iu', 'commun'],
];
function ccdPage(array $r): string
{
    $premier = explode(',', $r['sel'])[0];
    if ($r['sel'] === ':root') {
        foreach ($r['decls'] as $d) { if (str_starts_with($d['prop'], '--')) { foreach (CCD_PAGES as [$page, $re]) { if (preg_match($re, substr($d['prop'], 2))) { return $page; } } break; } }
    }
    if (preg_match('/\.op-ds(?![\w-])/', $premier)) { return 'Opérationnel'; }
    preg_match_all('/[.#][a-zA-Z][\w-]*/', $premier, $m);
    foreach ($m[0] as $c) { $c = substr($c, 1); if (preg_match(CCD_CONTEXTE, $c)) { continue; } foreach (CCD_PAGES as [$page, $re]) { if (preg_match($re, $c)) { return $page; } } }
    $s = mb_substr((string) $r['section'], 0, 160);
    foreach (CCD_MOTS as [$re, $page]) { if (preg_match($re, $s)) { return $page; } }
    return 'commun';
}

/* ---- La règle des pages faites (relever.cjs, interdites) -------------------------------------------------------- */
/** Les couleurs de trop : [{ligne, page, selecteur, propriete, valeur, pourquoi}]. */
function ccdInterdites(string $css, string $globalCss, array $pages, array $permises): array
{
    [$brut, $J] = ccdJetons($globalCss);
    $L = [];
    foreach (ccdRegles($css) as $r) {
        $page = ccdPage($r);
        if (!in_array($page, $pages, true)) { continue; }
        foreach ($r['decls'] as $d) {
            foreach (ccdCouleurs($d['val']) as $c) {
                [$R, $G, $B, $a] = $c['rgba'];
                $blanc = $R === 255 && $G === 255 && $B === 255;
                $pourquoi = null;
                if (preg_match('/var\(\s*(--[\w-]+)\s*,\s*$/', substr($d['val'], 0, $c['i']), $mm) && isset($brut[$mm[1]])) { $pourquoi = 'le repli de ' . $mm[1] . ', que global.css définit toujours : à retirer'; }
                elseif ($blanc && $a >= 1) { continue; }
                else {
                    foreach ($J as $n => $j) { if (ccdMemes($j, $c['rgba'])) { $pourquoi = 'égale à ' . $n . ' : var(' . $n . ')'; break; } }
                    if ($pourquoi === null) { foreach (CCD_DERIVEES as $dv) { if (ccdMemes($dv, $c['rgba'])) { $pourquoi = 'une couleur dérivée du design system : son jeton (§3)'; break; } } }
                    if ($pourquoi === null) {
                        if ($a < 1) {
                            if ($blanc) { continue; }
                            $base = false; foreach ($J as $j) { if ($j[3] >= 1 && $j[0] === $R && $j[1] === $G && $j[2] === $B) { $base = true; break; } }
                            if ($base) { continue; }
                            $pourquoi = $R === 0 && $G === 0 && $B === 0 ? 'du noir en transparence : l’encre --ink (28, 26, 23)' : 'la transparence d’une couleur qui n’est pas un jeton';
                        } else { $pourquoi = 'une couleur sans jeton, ou presque un jeton'; }
                    }
                }
                if (isset($permises[$page][ccdCle($c['rgba'])]) && !str_starts_with($pourquoi, 'le repli')) { continue; }
                $L[] = ['ligne' => $d['ligne'], 'page' => $page, 'selecteur' => $r['sel'], 'propriete' => $d['prop'], 'valeur' => $c['texte'], 'pourquoi' => $pourquoi];
            }
        }
    }
    return $L;
}
/** Les valeurs de PERMISES qui ne sont plus dans leur page (à retirer de la liste). */
function ccdPermisesSansObjet(string $css, array $permises): array
{
    $vues = [];
    foreach (ccdRegles($css) as $r) { $page = ccdPage($r); foreach ($r['decls'] as $d) { foreach (ccdCouleurs($d['val']) as $c) { $vues[$page][ccdCle($c['rgba'])] = true; } } }
    $L = [];
    foreach ($permises as $page => $V) { foreach (array_keys($V) as $v) { if (!isset($vues[$page][$v])) { $L[] = "$page : $v"; } } }
    return $L;
}

/* ---- Les vérifications ------------------------------------------------------------------------------------------ */
$css = (string) file_get_contents("$racine/panel/public/dashboard/dashboard.css");
$global = (string) file_get_contents("$racine/shared/public/assets/ds/global.css");
$ds = (string) file_get_contents("$racine/docs/DESIGN_SYSTEM.md");

echo "Les jetons neufs (global.css, DESIGN_SYSTEM.md §3)\n";
[$brut] = ccdJetons($global);
foreach (CCD_NEUFS as $n => $v) {
    verifie("$n: $v dans global.css", ($brut[$n] ?? null) === $v, 'trouvé : ' . ($brut[$n] ?? 'rien'));
    verifie("$n dans DESIGN_SYSTEM.md §3", str_contains($ds, "$n: $v;") || str_contains($ds, "`$n` | `$v`"));
}

echo "La règle elle-même, sur une feuille d'essai\n";
$essai = ".pd-a{color:#5c5852}.pd-b{color:var(--muted-2,#5c5852)}.pd-c{background:rgba(141,29,44,.05)}.pd-d{border:1px solid rgba(63,122,82,.25)}"
    . ".pd-e{background:#fff;border-color:rgba(255,255,255,.4)}.pd-f{box-shadow:0 1px 2px rgba(0,0,0,.08)}.pd-g{color:#2a2622}.pd-h{color:var(--pd-x,#123456)}.bm-i{color:#5c5852}";
$I = ccdInterdites($essai, $global, ['Produits'], []);
verifie('égale à un jeton, repli inutile, dérivée, noir, presque jeton, variable locale : 6 de trop ; blanc, opacité d’un jeton, autre page : rien',
    array_column($I, 'selecteur') === ['.pd-a', '.pd-b', '.pd-c', '.pd-f', '.pd-g', '.pd-h'], json_encode(array_column($I, 'selecteur')));
verifie('une valeur permise ne compte plus', count(ccdInterdites($essai, $global, ['Produits'], ['Produits' => ['#2A2622' => 'essai', '#123456' => 'essai']])) === 4);
verifie('la page d’une règle : préfixe, :root, commentaire de section', ccdPage(['sel' => '#db-pd .fi-voile', 'decls' => [], 'section' => null]) === 'Produits'
    && ccdPage(['sel' => ':root', 'decls' => [['prop' => '--pd-avant', 'val' => '#fff', 'ligne' => 1]], 'section' => null]) === 'Produits'
    && ccdPage(['sel' => '.zz', 'decls' => [], 'section' => 'Réclamation fournisseur'] ) === 'Réclamations (Achats)'
    && ccdPage(['sel' => '.zz', 'decls' => [], 'section' => null]) === 'commun');

echo "Les pages faites : " . implode(', ', PAGES_FAITES) . "\n";
$I = ccdInterdites($css, $global, PAGES_FAITES, PERMISES);
verifie('aucune couleur en dur de trop dans une page faite', $I === [],
    implode("\n      ", array_map(static fn ($c) => "dashboard.css:{$c['ligne']}  {$c['selecteur']} { {$c['propriete']}: {$c['valeur']} }  [{$c['page']} : {$c['pourquoi']}]", array_slice($I, 0, 40))) . (count($I) > 40 ? "\n      … " . count($I) . ' en tout' : ''));
verifie('chaque valeur permise est encore dans sa page (sinon : la retirer de PERMISES)', ccdPermisesSansObjet($css, PERMISES) === [], implode(' | ', ccdPermisesSansObjet($css, PERMISES)));
verifie('chaque page de PERMISES est une page faite', array_diff(array_keys(PERMISES), PAGES_FAITES) === []);
verifie('les règles mortes de la frise des contrôles (.cqf-x, .cqf-d, .cqf-c, .cqf-fl, qu’aucun script n’écrit) ne reviennent pas',
    !preg_match('/\.cqf-(x|d|c|fl)(?![\w-])/', (string) preg_replace('~/\*.*?\*/~s', '', $css)));
$mbHd = array_values(array_filter(ccdRegles($css), static fn ($r) => $r['sel'] === '.mb-hd'));
$mbOmbre = $mbHd ? (array_values(array_filter($mbHd[0]['decls'], static fn ($d) => $d['prop'] === 'box-shadow'))[0]['val'] ?? null) : null;
verifie('l’en-tête du téléphone (.mb-hd) : un filet, pas d’ombre portée (lot 5, décidé par Sam)', $mbOmbre === '0 1px 0 var(--line)', 'trouvé : ' . ($mbOmbre ?? 'rien'));
verifie('pas de color-mix() dans dashboard.css (une tablette d’avant 2023 perdrait la couleur)', !str_contains((string) preg_replace('~/\*.*?\*/~s', '', $css), 'color-mix('));

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
