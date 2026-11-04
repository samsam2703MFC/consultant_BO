<?php
/**
 * DIP « GBXATL V2.0 » (Google Doc du client, oct. 2026) découpé en modèles :
 * le corps du DIP et ses neuf annexes, chacune un modèle à part (annexe_de,
 * annexe_no). GÉNÉRÉ par la conversion du Google Doc — la numérotation des
 * articles du contrat (perdue dans le Google Doc) y est rétablie. Lu UNE fois
 * par crm_dip_2026_10() ; ensuite les textes vivent dans Paramètres →
 * Documents & mise en page. Aucune donnée de candidat.
 */
return [
    [
        'code' => 'dip',
        'n' => 0,
        'nom' => 'DIP — Document d’information précontractuelle',
        'desc' => 'Corps du DIP (Livre X, titre 2 CDE), sans ses annexes : elles sont des modèles à part, générées avec lui.',
        'vars' => [['key' => 'marque_office', 'label' => 'Marque — office d’enregistrement (ex. l’Office de l’Union européenne pour la propriété intellectuelle (EUIPO))', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'marque_titulaire', 'label' => 'Marque — titulaire de l’enregistrement (ex. la srl ASIMA)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'marque_date', 'label' => 'Marque — date d’enregistrement (ex. 12 mars 2023)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'marque_numero', 'label' => 'Marque — numéro d’enregistrement (l’ancien texte disait « 020230282ATELIERBY » : à vérifier sur le certificat)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'marque_classes', 'label' => 'Marque — classes de Nice (ex. 30, 35 et 43)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'stock_depart', 'label' => 'Stock de départ (montant ou composition, DIP chapitre III)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'civilite', 'label' => 'Civilité (Madame / Monsieur)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'nom', 'label' => 'Prénom et nom du candidat', 'source' => 'candidate.name', 'required' => true, 'defaultValue' => ''], ['key' => 'naissance', 'label' => 'Date et lieu de naissance (ex. né le 2 octobre 1992 à Namur)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'adresse_domicile', 'label' => 'Adresse du domicile', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'email', 'label' => 'E-mail du candidat', 'source' => 'candidate.email', 'required' => true, 'defaultValue' => ''], ['key' => 'telephone', 'label' => 'Téléphone portable du candidat', 'source' => 'candidate.phone', 'required' => true, 'defaultValue' => ''], ['key' => 'deuxieme_personne', 'label' => 'Deuxième personne (co-candidat)', 'source' => 'manual', 'required' => true, 'defaultValue' => 'non'], ['key' => 'civilite_2', 'label' => 'Deuxième personne — civilité (Madame / Monsieur)', 'source' => 'manual', 'required' => false, 'defaultValue' => ''], ['key' => 'nom_2', 'label' => 'Deuxième personne — prénom et nom', 'source' => 'manual', 'required' => false, 'defaultValue' => ''], ['key' => 'naissance_2', 'label' => 'Deuxième personne — date et lieu de naissance', 'source' => 'manual', 'required' => false, 'defaultValue' => ''], ['key' => 'adresse_domicile_2', 'label' => 'Deuxième personne — adresse du domicile', 'source' => 'manual', 'required' => false, 'defaultValue' => ''], ['key' => 'email_2', 'label' => 'Deuxième personne — e-mail', 'source' => 'manual', 'required' => false, 'defaultValue' => ''], ['key' => 'telephone_2', 'label' => 'Deuxième personne — téléphone portable', 'source' => 'manual', 'required' => false, 'defaultValue' => ''], ['key' => 'zone', 'label' => 'Lieu d\'exploitation souhaité', 'source' => 'candidate.zone', 'required' => true, 'defaultValue' => ''], ['key' => 'date', 'label' => 'Date du document', 'source' => 'system.today', 'required' => true, 'defaultValue' => ''], ['key' => 'droit_entree', 'label' => 'Droit d\'entrée (redevance initiale, en toutes lettres)', 'source' => 'manual', 'required' => true, 'defaultValue' => '15.000 € HT (quinze mille euros hors taxes)'], ['key' => 'acompte_droit_entree', 'label' => 'Acompte sur le droit d’entrée, payé à la signature du contrat', 'source' => 'manual', 'required' => true, 'defaultValue' => '50 % (cinquante pour cent)'], ['key' => 'com_lancement', 'label' => 'Communication de lancement, art. 7.1 / 26.4.1 (ex. 2.000 € HT (deux mille euros hors taxes))', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'garantie_bancaire', 'label' => 'Garantie bancaire, art. 8.3.4 / 27 (ex. 40.000 € (quarante mille euros))', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'formation_theorique', 'label' => 'Formation théorique — durée et lieu (ex. minimum 5 (cinq) jours au siège social du Franchiseur)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'formation_pratique', 'label' => 'Formation pratique — durée (ex. minimum 10 (dix) jours)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'redevance_marque', 'label' => 'Redevance de marque, art. 8.2.1 / 26.2.1', 'source' => 'manual', 'required' => true, 'defaultValue' => '2 % (deux pour cent) du Chiffre d’Affaires mensuel du Franchisé au titre du mois considéré'], ['key' => 'redevance_assistance', 'label' => 'Redevance d’assistance (comprend la formation continue), art. 8.2.2 / 26.2.2', 'source' => 'manual', 'required' => true, 'defaultValue' => '2 % (deux pour cent) du Chiffre d’Affaires mensuel du Franchisé au titre du mois considéré'], ['key' => 'redevance_marketing', 'label' => 'Redevance marketing (publicité nationale), art. 8.2.3 / 26.2.3', 'source' => 'manual', 'required' => true, 'defaultValue' => '2,5 % (deux et demi pour cent) du Chiffre d’Affaires mensuel du Franchisé au titre du mois considéré'], ['key' => 'redevance_caisse', 'label' => 'Système de caisse, webshop et annexes, art. 8.2.4 / 26.2.4', 'source' => 'manual', 'required' => true, 'defaultValue' => '350 € HT (trois cent cinquante euros hors taxes) par mois'], ['key' => 'redevance_cashdro', 'label' => 'Monnayeur CashDro (obligatoire), art. 8.2.5 / 26.2.5', 'source' => 'manual', 'required' => true, 'defaultValue' => '150 € HT (cent cinquante euros hors taxes) par mois'], ['key' => 'com_numerique', 'label' => 'Communication numérique, art. 7.3 / 26.4.3 (ex. 500 € HT par mois par Point de Vente)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'delai_mobilier', 'label' => 'Revente du mobilier après la fin du contrat, art. 15.4 (ex. six (6) mois)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'ref_territoire', 'label' => 'Annexe qui définit le territoire', 'source' => 'manual', 'required' => true, 'defaultValue' => 'l’annexe 1 « Territoire concédé »'], ['key' => 'reseau_points_vente', 'label' => 'Points de vente du réseau en Belgique', 'source' => 'manual', 'required' => true, 'defaultValue' => '3'], ['key' => 'reseau_franchises', 'label' => 'Points de vente sous contrat de franchise', 'source' => 'manual', 'required' => true, 'defaultValue' => '2']],
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>DOCUMENT D’INFORMATION PRÉCONTRACTUELLE</h1>
<p style="text-align:center"><strong>(Livre X, titre 2 du Code de droit économique)</strong></p>
<p class="dip-intro"><strong>SOMMAIRE</strong></p>
<ul>
<li><strong>Engagements et déclaration du candidat</strong></li>
<li><strong>Clause de confidentialité</strong></li>
<li><strong>Déclaration du candidat</strong></li>
<li><strong>Rappel des dispositions applicables au document d’information précontractuelle</strong></li>
<li><strong>Information sur la société du franchiseur</strong></li>
<li><strong>Information sur l’état général du marché, des produits et perspectives</strong></li>
<li><strong>Résultat de la personne qui octroie le droit</strong></li>
<li><strong>Présentation du réseau</strong></li>
<li><strong>Information sur le projet d’entreprise</strong></li>
<li><strong>Informations juridiques</strong></li>
<li><strong>Information financières</strong></li>
<li><strong>Annexes</strong></li>
</ul>
<h2>ENGAGEMENTS ET DÉCLARATIONS DU CANDIDAT</h2>
<table><tr><td>{{ civilite }} (prénoms et nom)</td><td>{{ nom }}</td></tr><tr><td>Date et lieu de naissance</td><td>{{ naissance }}</td></tr><tr><td>Adresse du domicile</td><td>{{ adresse_domicile }}</td></tr><tr><td>Adresse électronique</td><td>{{ email }}</td></tr><tr><td>Lieu d’exploitation souhaité</td><td>{{ zone }}</td></tr><tr><td>Numéro de téléphone portable</td><td>{{ telephone }}</td></tr></table>
<section data-si="deuxieme_personne=oui"><p class="dip-intro">Et :</p>
<table><tr><td>{{ civilite_2 }} (prénoms et nom)</td><td>{{ nom_2 }}</td></tr><tr><td>Date et lieu de naissance</td><td>{{ naissance_2 }}</td></tr><tr><td>Adresse du domicile</td><td>{{ adresse_domicile_2 }}</td></tr><tr><td>Adresse électronique</td><td>{{ email_2 }}</td></tr><tr><td>Numéro de téléphone portable</td><td>{{ telephone_2 }}</td></tr></table>
<p>Les deux personnes désignées ci-dessus présentent ensemble leur candidature : elles sont désignées ensemble sous le terme « <strong>Candidat</strong> », et chacune d’elles fait les déclarations et prend les engagements qui suivent.</p></section>
<p>Agissant tant en son nom qu’au nom et pour le compte de toute société commerciale qu’il viendraient à constituer, et qui seront désignés ci-après indifféremment sous le terme de « <strong>Candidat</strong> » et/ou de « <strong>Franchisé</strong> ».</p>
<p class="dip-intro">Le Candidat :</p>
<ul>
<li><strong>Reconnaît avoir reçu le présent Document d’Information Précontractuelle (ci-après désigné le « DIP ») au format électronique. Il contient les informations précontractuelles prévues par les dispositions du titre 2 du Livre X du Code de droit économique, lesquels sont intégralement reproduits ci-après, ce qui a permis au candidat de parfaitement fonder la présente déclaration ;</strong></li>
<li>S’engage à ne pas utiliser les informations non publiques et confidentielles contenues dans ces documents à des fins autres que l’étude de la signature du contrat de franchise et s’interdisent de les divulguer à tous tiers en dehors de l’étude de la présente franchise ;</li>
<li>Déclare avoir agi pour son seul compte et dans le seul but de devenir franchisé du réseau L’ATELIER BY ;</li>
<li><strong>S’engage à étudier, seul ou avec tout conseil de son choix, l’ensemble des éléments contenus dans les présentes et leurs annexes et s’engage à négocier de bonne foi sans intervenir pour le compte d’un tiers qui serait notamment un concurrent du réseau ;</strong></li>
<li>S’oblige à respecter et à faire respecter par ses conseils ou salariés à qui la communication des présentes s’impose la confidentialité de ce document, même dans l’hypothèse où le contrat ne serait pas signé ;</li>
<li>Reconnaît qu’il n’est soumis à aucun engagement contractuel de quelque nature que ce soit qui l’empêcherait de conclure le contrat de franchise, et notamment une clause de non-affiliation post-contractuelle avec une marque différente de l’Atelier ;</li>
<li>Reconnaît qu’il a été interrogé par le Franchiseur sur l’existence de tels engagements et qu’il lui a répondu que les engagements engagés actuellement, sont en harmonie avec l’exploitation de la franchise en question.</li>
</ul>
<p style="text-align:center"><strong><u>CLAUSE DE CONFIDENTIALITÉ</u></strong></p>
<p class="dip-intro"><strong>1. Objet :</strong></p>
<p>Le Candidat s’engage, tant pour la durée des pourparlers qu’après la signature du contrat de franchise, et ce pour quelque cause que ce soit, à ne pas communiquer, divulguer ou exploiter pour son propre compte ou pour le bénéfice d’un tiers, personne physique ou morale quelconque, toute information, connaissance, statistique confidentiels, concernant le Réseau et les méthodes d’exploitation de la franchise qui pourraient leur être communiqués ou dont il aurait eu connaissance en raison de l’exploitation de la franchise.</p>
<p class="dip-intro"><strong>2. Définition des Informations Confidentielles : </strong></p>
<p class="dip-intro">Seront considérés comme confidentielles au sens des présentes, toutes informations communiquées aux candidats quel qu’en soit le moyen ou support utilisé et ce, y compris à l’occasion de tout stage ou toutes visites faites chez des membres du Réseau, et, notamment toute connaissance, base de données, les méthodes et techniques communiqués par le Franchiseur pour l’exploitation de l’activité du Franchisé dans le Territoire, et sans que cette énumération soit exhaustive, les informations relatives au Savoir-Faire, à la clientèle, aux questions de promotion, aux questions financières, aux recherches, aux inventions, aux procédés, aux présentations graphiques, aux dessins, aux procédés techniques, aux informations comptables, financières ou commerciales, au fonctionnement du Réseau, et aux éléments compilés dans la Charte Graphique, la Charte Architecturale et le Manuel Opératoire en vue de l’exploitation de la Marque ou encore dans le Document d’Information Précontractuel, etc. Les Informations Confidentielles ne comprennent pas les informations qui :</p>
<p>1. Sont déjà régulièrement en possession du candidat au moment où l’information lui est divulguée (comme le démontrent les dossiers et les rapports des candidats précédant cette divulgation) ;</p>
<p>2. Sont dans le domaine public sans qu’il n’y ait eu faute de la part du candidat ;</p>
<p>3. Sont divulguées au candidat par un tiers n’étant soumis à aucune obligation de confidentialité envers le Franchiseur ;</p>
<p>4. Que le Franchiseur a expressément et par écrit autorisé à divulguer ;</p>
<p>5. Sont communiquées en réponse à l’ordonnance d’un tribunal ou à la demande de tout autre organisme judiciaire ou gouvernemental ou de tutelle dûment habilité.</p>
<p>Les informations délivrées au Candidat dans le cadre des pourparlers relatifs à son adhésion au Réseau sont présumées être confidentielles. Il appartiendra aux candidats de prouver que les informations qu’ils ont divulguées ne sont pas confidentielles pour qu’il puisse s’exonérer de leur responsabilité contractuelle.</p>
<p class="dip-intro"><strong>3. Engagement de non-divulgation des Informations Confidentielles :</strong></p>
<p>Les Informations Confidentielles apportées à la connaissance du candidat ne pourront être utilisées que dans le seul cadre du projet d’adhésion au Réseau.</p>
<p>Le candidat s’engage donc à ne communiquer les Informations Confidentielles reçues du Franchiseur ou de toute personne désignée par lui, qu’à ses dirigeants, employés ou conseils pour qui cette communication est strictement nécessaire afin de pouvoir étudier et évaluer la faisabilité de l’adhésion des candidats au Réseau en discussion entre les deux Parties ou ses modalités.</p>
<p>Le franchisé doit imposer à tout son personnel et à ses intervenants externes ayant des fonctions proches de la direction ou ayant accès aux Informations Confidentielles, le respect par contrat de ces engagements de confidentialité. Le Candidat assure et se porte fort du respect de ces obligations de confidentialité par toute personne à laquelle il aurait communiqué des informations confidentielles.</p>
<p>Le candidat déclare agir chacun pour eux seuls et aux seules fins de l’adhésion au Réseau. Ainsi, il reconnaît ne pas agir pour le compte d’un tiers, concurrent le cas échéant, ni pour obtenir des informations utiles à la création d’une entreprise concurrente du Franchiseur. En outre, il s'interdit d’exploiter directement ou par tout tiers interposé les Informations Confidentielles transmises, en tout ou partie, dans l’hypothèse où les discussions n'aboutissent pas à la conclusion du contrat. Le Candidat s’engage également à ne pas recruter dans les vingt-quatre (24) mois suivants la signature du présent engagement, un des dirigeants ou employés du Franchiseur, ayant eu connaissance du projet ainsi que des Informations Confidentielles, sauf accord exprès préalable du Franchiseur chez qui ledit dirigeant ou employé est recruté par l’autre Partie.</p>
<p class="dip-intro"><strong>4. Recours</strong> :</p>
<p>Sera considéré comme une violation de la présente clause, l’exploitation par la Franchisé ou la tentative d’exploitation de tout ou partie des méthodes du Franchiseur, pour l’exercice de son ou ses autres activité(s) ou pour l’exercice de l’activité de son conjoint éventuel, ou de tout tiers interposé dans l’hypothèse où le contrat ne serait pas conclu pour l’exploitation de cette ou ces activité(s).</p>
<p>Sera considérée comme une violation de la présente clause, toute participation au capital d’une société exploitant une activité concurrente aux activités du franchiseur.</p>
<p>Toute infraction à la présente clause entraînerait dès sa constatation, obligation pour le candidat de verser au Franchiseur une indemnité à titre de clause pénale de 100.000 € (cent mille euros), sans exclure la poursuite de l’entière réparation de son éventuel préjudice.</p>
<p class="dip-intro"><strong>5. Restitution des documents : </strong></p>
<p>Si le candidat venait à ne pas signer le contrat, il s’engage à restituer immédiatement le présent document et ses annexes et à détruire toute copie qui aurait pu en être faite, quel que soit le support, et ce à première demande du Franchiseur. Pour les besoins des présentes, le terme « document » inclut notamment les CDROMS, clés USB, disques durs externes, ainsi que tout support informatique susceptible de stocker des données et des informations ou d’être stockés comme données.</p>
<p class="dip-intro"><strong>6. Exactitude : </strong></p>
<p>Aucune garantie n’est fournie par le franchiseur concernant l’exactitude et le caractère complet des Informations Confidentielles.</p>
<p class="dip-intro"><strong>7. Les Liens juridiques :</strong></p>
<p>Le fait pour le Franchiseur de communiquer aux Candidat Franchisé suite à la signature des présentes, des “Informations Confidentielles” ne peut être considéré comme une offre ou une base de négociation ou comme créant une relation contractuelle entre les Parties.</p>
<p>Les Parties reconnaissent que le présent engagement ne constitue pas un engagement de conclure le contrat proposé. Chacune des Parties pourra mettre fin aux discussions et négociations relatives au projet à tout moment, sans que cela puisse faire naître au profit de l’une des Parties un quelconque droit à indemnisation de quelque nature et pour quelque cause que ce soit, le tout sous réserve de ce qui pourra être convenu par ailleurs.</p>
<p class="dip-intro"><strong>8. Cession des droits </strong>:</p>
<p>La communication des Informations Confidentielles ne peut être considérée comme accordant des droits ou une licence sur tout ou partie de ces Informations Confidentielles qui restent en tout état de cause la propriété exclusive du Franchiseur.</p>
<p style="text-align:center"><strong><u>DÉCLARATIONS DU CANDIDAT</u></strong></p>
<p class="dip-intro">Le candidat déclare :</p>
<ul>
<li><strong>que les informations qu’il a fourni au Franchiseur avant la remise du présent DIP</strong>, sur son état civil, sa situation matrimoniale, sa situation patrimoniale, tant en ce qui concerne l’état réel de son patrimoine que la répartition des actifs au sein de ce patrimoine, ses qualifications, son expérience professionnelle, son aptitude à exploiter de manière indépendante la franchise L’ATELIER BY, son absence de condamnations judiciaires et leur parfaite moralités, <strong>sont sincères et exactes, et qu’ils n’ont omis de communiquer aucune information pertinente au Franchiseur sur l’un quelconque des éléments de sa situation tels que rappelés ci-dessus</strong> ;</li>
<li><strong>que pour contracter en toute connaissance de cause et donner un consentement éclairé au contrat de franchise, ils s'engagent non seulement à étudier le présent document d’information précontractuelle, mais encore, à l’instar de tout autre commerçant indépendant, à analyser la future zone de chalandise sur laquelle il envisage d’exploiter la franchise, à établir lui-même avec l’appui de ses conseils, ses propres comptes prévisionnels, à rechercher, recueillir et analyser toute information utile et pertinente qui lui permette de mener une analyse du projet qu’ils se proposent de conduire et donner ainsi son consentement plein, entier et éclairé au contrat ;</strong></li>
<li><strong>Qu’elle est parfaitement informée des risques inhérents à l’exploitation d’une société commerciale et d’une franchise, qu’il les accepte et est disposé à en assumer la responsabilité ;</strong></li>
<li>Avoir personnellement reçu sur son adresse électronique mentionnée ci-dessus le fichier PDF contenant le présent DIP, et reçu sur son téléphone mobile personnel, dont le numéro de la ligne figure ci-dessus, la clé privée qu’il a personnellement utilisée pour signer électroniquement le présent DIP et l’horodater, le ticket d’horodatage de la signature électronique permettant d’établir la date et l’heure exacte de la signature du DIP.</li>
</ul>
<p>Fait en un exemplaire le {{ date }}</p>
<p>{{ nom }}</p>
<section data-si="deuxieme_personne=oui"><p>{{ nom_2 }}</p></section>
<p style="text-align:center"><strong>RAPPEL DES DISPOSITIONS APPLICABLES</strong></p>
<p style="text-align:center"><strong>AU DOCUMENT D’INFORMATION PRÉCONTRACTUELLE</strong></p>
<p><strong>Le Candidat est invité à prendre connaissance des dispositions légales et réglementaires reproduites ci-dessous et qui ont pour objectif de définir le cadre et le contenu de l’information qui lui est due par le Franchiseur.</strong></p>
<p>Le titre 2 du Livre X, du Code de droit économique impose une obligation d’information précontractuelle, au titre de laquelle le partenaire commercial doit fournir au candidat, au moins 1 (un) mois avant la conclusion de l’acte de partenariat commercial, un document particulier reprenant les données visées par l’article X.28 dudit Code ainsi qu’un projet de contrat.</p>
<p class="dip-intro"><strong><u>Article X.26 du Code de droit économique :</u></strong></p>
<p>« <em>Les dispositions de ce titre sont d’application aux accords de partenariat commerciaux tels que définis à l’article I.11, 2°, nonobstant toute clause contractuelle contraire.</em></p>
<p class="dip-intro"><em>Le présent titre n’est pas applicable :</em></p>
<ul>
<li><em>aux contrats d’agence d’assurance soumis à la loi du 27 mars 1995 relative à l’intermédiation en assurance et réassurance et à la distribution d’assurances ;</em></li>
<li><em>aux contrats d’agence bancaire soumis à la loi du 22 mars 2006 relative à l’intermédiation en services bancaires et en services d’investissement et à la distribution d’instruments financiers</em>. »</li>
</ul>
<p class="dip-intro"><strong><u>Article X.27 du Code de droit économique :</u></strong></p>
<p>« <em>Sous réserve de l’application de l’article X.29, la personne qui octroie le droit fournit à l’autre personne, au moins un mois avant la conclusion de l’accord de partenariat commercial visé à l’article I.11, 2°, le projet d’accord ainsi qu’un document particulier reprenant les données visées à l’article X.28. le projet d’accord et le document particulier sont mis à disposition par écrit ou sur un support durable et accessible à la personne qui reçoit le droit.</em></p>
<p><em>Si, après la communication du projet d’accord et du document particulier, une donnée reprise à l’article X.28 § 1er 1°, est modifiée dans ceux-ci, sauf si cette modification est sollicitée par écrit par celui qui reçoit le droit, celui qui octroie le droit fournit à l’autre personne, au moins un mois avant la conclusion de l’accord de partenariat commercial visé à l’article I.11, 2°, le projet d’accord modifié et un document particulier simplifié. Ce document particulier reprend au moins les dispositions contractuelles importantes, telles que prévues par l’article X.28 § 1er 1° qui ont été modifiées par rapport au document initial.</em></p>
<p><em>Sous réserve de l’application de l’article X.29, et à l’exception des obligations prises dans le cadre d’un accord de confidentialité, aucune autre obligation ne peut être prise, aucune autre rémunération, somme ou caution ne peut être demandée ou payée avant l’expiration du délai d’un mois visé au présent article.</em> »</p>
<p class="dip-intro"><strong><u>Article X.28 du Code de droit économique</u></strong> :</p>
<p class="dip-intro">« <em>§ 1. Le document particulier visé à l'article X.27 comprend deux parties qui reprennent les données suivantes :</em></p>
<p class="dip-intro"><em>1° dispositions contractuelles importantes, pour autant qu'elles soient prévues dans l'accord de partenariat commercial :</em></p>
<p>a) <em>la mention que l'accord de partenariat commercial est conclu ou non en considération de la personne ;</em></p>
<p>b) <em>les obligations ;</em></p>
<p>c) <em>les conséquences de la non-réalisation des obligations ;</em></p>
<p>d) <em>la rémunération directe que devra payer la personne qui reçoit le droit à celle qui octroie le droit et le mode de calcul de la rémunération indirecte que percevra la personne qui octroie le droit et, le cas échéant, son mode de révision en cours de contrat et lors de son renouvellement ;</em></p>
<p>e) <em>les clauses de non-concurrence, leur durée et leurs conditions ; </em></p>
<p>f) <em>la durée de l'accord de partenariat commercial et les conditions de son renouvellement ;</em></p>
<p>g) <em>les conditions de préavis et de fin de l'accord notamment en ce qui concerne les charges et investissements ;</em></p>
<p>h) <em>le droit de préemption ou l'option d'achat en faveur de la personne qui octroie le droit et les règles de détermination de la valeur du commerce lors de l'exercice de ce droit ou de cette option ;</em></p>
<p>i) <em>les exclusivités réservées à la personne qui octroie le droit.</em></p>
<p class="dip-intro"><em>2° Données pour l'appréciation correcte de l'accord de partenariat commercial :</em></p>
<p>a) <em>le nom ou la dénomination de la personne qui octroie le droit ainsi que ses coordonnées ;</em></p>
<p>b) <em>au cas où le droit est octroyé par une personne morale, l'identité et la qualité de la personne physique qui agit en son nom ;</em></p>
<p>c) <em>la nature des activités de la personne qui octroie le droit ;</em></p>
<p>d) <em>les droits de propriété intellectuelle dont l'usage est concédé ;</em></p>
<p>e) <em>le cas échéant, les comptes annuels des trois derniers exercices de la personne qui octroie le droit ;</em></p>
<p>f) <em>l'expérience de partenariat commercial et l'expérience dans l'exploitation de la formule commerciale en dehors d'un accord de partenariat commercial ;</em></p>
<p>g) <em>l'historique, l'état et les perspectives du marché où les activités s'exercent, d'un point de vue général et local ;</em></p>
<p>h) <em>l'historique, l'état et les perspectives de la part de marché du réseau d'un point de vue général et local ;</em></p>
<p>i) <em>le cas échéant pour chacune des trois dernières années écoulées, le nombre d'exploitants qui font partie du réseau belge et international ainsi que les perspectives d'expansion du réseau ;</em></p>
<p>j) <em>le cas échéant pour chacune des trois dernières années écoulées, le nombre d'accords de partenariat commercial conclus, le nombre d'accords de partenariat commercial auxquels il a été mis fin à l'initiative de la personne qui octroie le droit et à l'initiative de la personne qui reçoit le droit ainsi que le nombre d'accords de partenariat commercial non renouvelés à l'échéance de leur terme ;</em></p>
<p>k) <em>les charges et les investissements auxquels s'engage la personne qui reçoit le droit au début et au cours de l'exécution de l'accord de partenariat commercial en indiquant leur montant et leur destination ainsi que leur durée d'amortissement, le moment où ils seront engagés ainsi que leur sort en fin de contrat.</em></p>
<p><em>§ 2. Le Roi peut déterminer la forme du document particulier visé au § 1er. Il peut également compléter ou préciser la liste des données énumérées au § 1er, 1° et 2° </em>»<em>. </em></p>
<p><strong>Le Candidat a pris connaissance de la liste des informations définie par les articles X.26 à X.28 du Code de droit économique belge, qu’il considère comme exhaustive pour affirmer son consentement plein, entier et éclairé à la conclusion du Contrat. </strong></p>
<p><strong>Si le Candidat considérait que ces informations n’étaient pas suffisantes pour éclairer son consentement, il s’engage à mentionner au Franchiseur toute information utile à la perfection de son consentement, le Franchiseur se tenant à sa disposition pour lui communiquer, dès lors qu’il serait effectivement en possession des informations requises, c’est-à-dire qu’il les ait à sa disposition pour en avoir été le producteur ou le distributeur à la date de la demande du Candidat ou que ces informations aient été publiques et à ce titre aisément accessibles.</strong></p>
<p><strong>Le Candidat déclare par ailleurs être un professionnel, immatriculé ou en cours d’immatriculation à la Banque-Carrefour des Entreprises. A ce titre, il s’engage à se renseigner et mettre à profit la phase précontractuelle pour rechercher et obtenir toutes informations utiles à l’expression de son consentement plein, entier et éclairé au Contrat.</strong></p>
<p><strong>Le Candidat fera ainsi toute démarche personnelle propre à rechercher les informations qui lui sont nécessaires selon eux pour parfaire leur consentement. Il déclare qu’il ne pourra ignorer toute information publique (par exemple mais sans limitation, publiée au greffe des tribunaux, au Moniteur belge, dans la base de données des marques Benelux ou de tout autre office de propriété intellectuelle, sur un site internet ou dans la presse) ou accessible sur simple diligence de sa part (telle que par exemple mais sans limitation la poursuite de l’achat d’une étude de marché, accès aux comptes détaillés des autres membres du Réseau qui procèdent à leur dépôt sans confidentialité). </strong></p>
<p><strong>Dès lors que le Candidat ne solliciterait pas du Franchiseur d’informations complémentaires pendant la phase précontractuelle, il sera considéré qu’aucune autre information que celles énumérées par les articles X.26 à X.28 du Code de droit économique belge, et communiquées dans le présent DIP, n’étaient nécessaires au consentement du Candidat au contrat de franchise.</strong></p>
<h2>MISE A JOUR</h2>
<p>Les informations contenues dans le présent DIP sont à jour du <strong>01/06/2025</strong></p>
<p style="text-align:center"><strong><u>DEFINITIONS</u></strong></p>
<p>Les termes en majuscules dans le DIP ont, sauf avis contraire, le sens qui leur est donné dans le contrat de franchise (le « <strong>Contrat</strong> »), dont le projet est joint en Annexe 7.</p>
<h2>CHAPITRE I - INFORMATIONS SUR LA SOCIETE DU FRANCHISEUR</h2>
<h2>I - PRESENTATION DE L'ENTREPRISE</h2>
<h3>A - SON IDENTITE</h3>
<h4>1 - Identification de l'entreprise (article X.28, § 1er, 2°, a du Code de droit économique belge)</h4>
<h4>1-1 Dénomination, forme juridique, siège social, capital social</h4>
<table><tr><td>Dénomination sociale</td><td>Asima</td></tr><tr><td>Forme juridique</td><td>sprl</td></tr><tr><td>Montant du capital social</td><td>250 €</td></tr><tr><td>Activité exercée</td><td>Développement de la marque L’ATELIER BY, formation et accompagnement d’entreprises sous contrat de franchise, licences de marques,….</td></tr><tr><td>Adresse du siège social</td><td>ul. Stanisława Leszczyńskiego 4/29, 50-078 Wrocław Pologne</td></tr><tr><td>Téléphone</td><td>+48 725 038 049</td></tr><tr><td>Télécopie</td><td></td></tr><tr><td>Adresse de courrier électronique</td><td>franchiseatelie@gmail.com</td></tr><tr><td>Numéro individuel d’identification TVA</td><td>PL - 8971903536</td></tr></table>
<p>Le Candidat est invité à consulter l’extrait de la BCE de la société du Franchiseur qui demeure en <strong>Annexe 5.</strong></p>
<h4>1-2 Marque (article X.28, § 1er, 2°, d du Code de droit économique belge)</h4>
<p class="dip-intro">Désigne :</p>
<ul>
<li>La marque verbale de l’Union européenne « L’ATELIER BY », enregistrée auprès de {{ marque_office }} par {{ marque_titulaire }} le {{ marque_date }} sous le numéro {{ marque_numero }} dans les classes {{ marque_classes }}.</li>
<li>Toute autre marque sur laquelle le Franchiseur serait titulaire de droits et qu’il déciderait de substituer ou d’ajouter aux marques sélectionnées ci-dessus pour l’exploitation du Point de Vente, par simple Notification, le Franchisé acceptant par avance les substitutions ou ajouts de marques.</li>
</ul>
<p>Les certificats d’enregistrement de la Marque sont mis à la disposition du Candidat en <strong>Annexe 2</strong>.</p>
<h4>1-3 Immatriculation à la Banque Carrefour des Entreprises</h4>
<p>La société Asima sp. z o.o. est immatriculée à la Banque Carrefour des Entreprises sous le numéro REGON 521501279 depuis le 16/03/2022</p>
<p class="dip-intro"><strong><u>2 - Curriculum Vitae des dirigeants du réseau </u></strong></p>
<h4>2-1 Identité et expérience professionnelle des dirigeants du réseau L’ATELIER BY</h4>
<ul>
<li><strong><u>Monsieur Sam Verheyden, Président</u></strong></li>
<li>Expérience professionnelle</li>
</ul>
<p>Sam VERHEYDEN est né le 27/03/1985 à Ottignies Louvain La Neuve</p>
<p class="dip-intro">Expérience professionnelle :</p>
<ul>
<li>Arrive en Pologne a 18 ans avec une solide expérience en boulangerie, productions.</li>
<li>Rachat d’un atelier industriel dans le but de continuer à manufacturer les produits en augmentant la qualité tout en maîtrisant les coûts.</li>
<li>Développement continu jusqu’ a la période covid.</li>
<li>Re-concentration sur ce qui fait la stabilité du groupe et des magasins.</li>
<li>Démarrage de l'aventure en franchise avec un premier magasin en 2022.</li>
<li>Second magasin en 2023 à Gosselies</li>
<li>Objectif de développement de 4 magasins par an.</li>
<li>Développement en Belgique.</li>
</ul>
<p class="dip-intro"><strong><u>2-2 Antécédents judiciaires et/ou éventuelles cessations des paiements antérieures</u></strong></p>
<p>Il est ici expressément déclaré que le(s) dirigeant(s) du Franchiseur, cités au point 2-2 du présent document, n'ont jamais été condamnés pour crime ou délit, ou reconnu civilement responsable par décision de justice rendue définitive, au cours des dix dernières années pour fraude, abus de confiance, escroquerie, vol, ou détournement de fonds publics.</p>
<p class="dip-intro">Par ailleurs, les dirigeants ci-dessus définis n’ont pas, au cours des cinq dernières années :</p>
<ul>
<li>Été jugés coupable de banqueroute ;</li>
<li>Été déclarés en faillite personnelle ;</li>
<li>Été condamnés au comblement du passif social d'une entreprise ;</li>
<li>Exercé des fonctions d'encadrement ou de direction dans une entreprise, ou été associé dans une société de personnes qui aurait fait l'objet d'une procédure de sauvegarde, de redressement ou de liquidation judiciaire, et ce, pendant l'exercice de ses fonctions ou dans le délai d'un an à compter de la cessation desdites fonctions ;</li>
<li>Été reconnus en état de cessation des paiements et/ou fait l'objet d'une procédure de faillite personnelle ou de redressement en cours.</li>
</ul>
<h3>B - SON EVOLUTION</h3>
<h4>1 - L'évolution juridique de la société ASIMA</h4>
<p>Le savoir-faire est exploité et concédé par la société ASIMA (SPRL)</p>
<p>ul. Stanisława Leszczyńskiego 4/29, 50-078 Wrocław</p>
<p><strong>Il appartient au Candidat qui le souhaite, s’il l’estime nécessaire ou simplement utile pour éclairer son consentement au Contrat, de se rapprocher des greffes où les actes ayant conduit à la modification de la situation juridique de la société ont été déposés, pour les obtenir par ses propres moyens et les consulter à sa convenance. Les documents reflétant l’évolution juridique de la société ASIMA (SPRL) y sont en effet régulièrement déposés et constituent une information publique à la disposition du Candidat.</strong></p>
<h4>2 – L’évolution de l’enseigne et du réseau L’ATELIER BY</h4>
<p class="dip-intro">Le Savoir-Faire a été exploité dans les pilotes suivants avant le lancement du réseau des franchisés :</p>
<table><thead><tr><td><strong>Adresse du pilote</strong></td><td><strong>Identité de l’exploitant</strong></td><td><strong>Date de début d’exploitation </strong></td></tr></thead><tr><td>Grand Route 20 - 1435 Corbais</td><td>Loïc Verheyden</td><td>2001</td></tr><tr><td>Auguste Demaeghtlaan 228 - 1500 Halle</td><td>Alain Cailleau</td><td>2006</td></tr></table>
<p>Le premier contrat de franchise a été signé le 25/08/2022 avec JDSO FOOD.</p>
<p>La liste des Points de Vente exploités sous l’Enseigne figure en <strong>Annexe 6</strong> aux présentes.</p>
<p>Le réseau L’ATELIER BY est actuellement composé de <strong>{{ reseau_points_vente }}</strong> points de vente en Belgique.</p>
<h4>3 - Le savoir-faire mis à disposition dans le cadre du Contrat</h4>
<p>Le Savoir-Faire désigne l’ensemble secret, substantiel, c'est-à-dire significatif et utile au Franchisé, et identifié, des connaissances pratiques non brevetées mises au point par <strong>Asima (SRL)</strong> et formalisé notamment dans le Manuel Opératoire et les supports de la formation initiale prévue à l’article 4.1.1 du Contrat, documents en permettant l’identification, et mis à la disposition du Franchisé, par le Franchiseur (lequel est titulaire de droits sur la Marque et sur l’Enseigne au BENELUX) au moyen notamment de la formation initiale prévue à l’article 4.1.1 du Contrat et de la remise du Manuel Opératoire.</p>
<p>Les Parties conviennent expressément que le Savoir-Faire mis à disposition, et qui ne constitue pas une promesse de réitération par le Franchisé d’un succès qui aurait été éprouvé par le Franchiseur, lequel succès est d’abord fonction de l’investissement personnel du Franchisé dans l’exploitation de son Point de Vente, n’est pas un ensemble d’éléments qui seraient individuellement inconnus ou impossibles à obtenir par le Franchisé, ou procurant individuellement ou ensemble un avantage concurrentiel, mais qu’il s’agit d’un ensemble de moyens, notamment commerciaux, techniques ou organisationnels que le Franchisé n’aurait pas pu acquérir aussi facilement et immédiatement par lui-même.</p>
<p>Le Franchisé reconnaît que le Franchiseur a mis à sa disposition son expérience dans l’assemblage et la mise en œuvre des connaissances et techniques d’exploitation du Point de Vente. Le Franchisé considère que le Savoir-Faire ne lui était pas directement accessible et qu’il aurait dû exposer des investissements significatifs et poursuivre des recherches personnelles significatives pour y accéder.</p>
<p>En ce sens, le Franchiseur lui permet d’y accéder immédiatement. C’est ainsi que le Savoir-faire est tant secret que substantiel. Le Franchisé déclare ainsi expressément que c’est cet assemblage qui lui est directement utile, lui permettant de disposer des outils nécessaires à la distribution des Produits et à la prestation des Services, sans que le Franchisé n’exige une originalité des éléments composant le Savoir-Faire ni de celui-ci dans son ensemble, pas plus qu’il n’exige que ce Savoir-Faire lui procure un avantage concurrentiel. Le Franchisé considère que le Savoir-Faire du Franchiseur doit être apprécié seulement globalement, et non élément par élément.</p>
<p class="dip-intro">Le Savoir-Faire a été exploité au sein des points de vente pilotes suivants situés :</p>
<ul>
<li><strong>L’Atelier by Berlo - Corbais</strong></li>
</ul>
<p>Ainsi le Savoir-Faire a été testé en Belgique depuis 2001.</p>
<p>Le Franchisé considère que la durée, les circonstances et résultats de l’expérimentation du Savoir-Faire sont suffisants pour que le Savoir-Faire soit considéré par lui comme éprouvé, peu importe qu’il n’ait pas été expérimenté dans le pays où le Franchisé envisage son exploitation. Dès lors, il estime qu’il existe une contrepartie à la redevance de savoir-faire stipulée au Contrat.</p>
<p class="dip-intro">Le Savoir-Faire s’applique en particulier :</p>
<ul>
<li>à la sélection des Ingrédients et Produits, à leur achat et/ou référencement ;</li>
<li>aux techniques de vente des Produits sur place et à emporter et de prestation de Services;</li>
<li>au merchandising des Produits et Services ;</li>
<li>au respect des normes d’hygiène liée à la vente des Produits et à la prestation des Services;</li>
<li>au suivi de la relation client à sa fidélisation ;</li>
<li>à la définition des Recettes et l’élaboration de la Carte ;</li>
<li>à l’identité visuelle de la Marque et à la communication ;</li>
<li>à l’agencement du Point de Vente ;</li>
<li>à l’exploitation du Point de Vente.</li>
</ul>
<h4>4 – Définition et évolution des Produits et des Services</h4>
<p>La société ASIMA est titulaire de droits sur la Marque et sur l’Enseigne en Belgique, au Grand-Duché du Luxembourg et aux Pays-Bas, sous laquelle elle développe un réseau de franchise proposant à la vente des Produits conformément à la convention de Master Franchise signée par ASIMA.</p>
<p class="dip-intro"><strong>4-1 </strong>Les Produits désignent les produits fabriqués conformément aux Recettes et mettant en œuvre les Ingrédients et/ou les produits revendus en l’état au sein ou depuis le Point de Vente, dont les références sont précisées dans le Manuel Opératoire et/ou qui devront être conformes aux caractéristiques définies par le Franchiseur, et que le Franchisé s’engage à proposer à la vente dans ou depuis le Point de Vente. Ils comprennent les catégories de produits listés ci-après ou ceux qui seraient inclus ultérieurement dans la liste par le Franchiseur :</p>
<ul>
<li><em><u>Produits fabriqués conformément aux Recettes et mettant en œuvre les Ingrédients :</u></em></li>
<li>Annexe X</li>
<li><em><u>Produits revendus à l’état :</u></em></li>
<li>Annexe X</li>
</ul>
<p>Il est expressément rappelé que la liste des Produits pourra évoluer, pour tenir compte de l’évolution du marché et de l’évolution de la Carte, ce que le Franchisé accepte. Le Franchiseur pourra ainsi modifier unilatéralement cette liste, l’augmenter ou retirer provisoirement ou définitivement certains Produits. Le Franchiseur pourra également changer les Produits de catégories. Les Produits revendus en l’état pourront ainsi évoluer en Produits fabriqués conformément aux Recettes et mettant en œuvre les Ingrédients, et inversement.</p>
<p><strong>4-2 </strong>La société ASIMA est titulaire de droits sur la Marque et sur l’Enseigne en Belgique, au Grand-Duché du Luxembourg, sous laquelle elle développe un réseau de franchise proposant à la vente des services de restauration sur place, de vente à emporter des Produits, et ceux inclus ultérieurement dans la liste du Franchiseur, dont les caractéristiques sont précisées dans le Cahier des charges.</p>
<p>Les Services désignent les services de restauration sur place et à emporter ou ceux qui seraient inclus ultérieurement dans la liste des Services que le Franchisé s’engage à proposer dans le Point de Vente, à l’exclusion de tous services de livraison ne faisant pas partie du Savoir-Faire à la date des présentes.</p>
<p>Il est expressément rappelé que la liste des Services pourra évoluer, pour tenir compte de l’évolution du marché, ce que le Franchisé accepte. Le Franchiseur pourra ainsi modifier unilatéralement cette liste, l’augmenter ou retirer provisoirement ou définitivement certains Services.</p>
<p><strong>4-3 </strong>Il est expressément rappelé que la liste des Produits et/ou des Services pourra évoluer, pour tenir compte des besoins du marché et de l’évolution de la concurrence. Le Franchiseur pourra ainsi modifier unilatéralement ces listes, les augmenter ou retirer provisoirement ou définitivement certains Produits et/ou Services. Il pourra communiquer au Franchisé la liste actualisée des Produits et/ou des Services.</p>
<h3>C - SES ACTIVITES (article X.28, § 1er, 2°, c, du Code de droit économique belge)</h3>
<p class="dip-intro">La société Asima fournit aux franchisés du réseau des services en Belgique, dont le contenu est détaillé dans le Contrat proposé et qui portent notamment sur :</p>
<ul>
<li>la licence de la Marque et la mise à disposition de l'Enseigne ;</li>
<li>la mise à disposition du savoir-faire par la remise du Manuel Opératoire et la formation ;</li>
<li>l'assistance à la mise en œuvre du Savoir-Faire ;</li>
</ul>
<p>le tout dans les conditions définies au Contrat.</p>
<h3>D - INFORMATIONS SUR L’ETAT GENERAL DU MARCHÉ DES PRODUITS ET SERVICES FAISANT L’OBJET DU CONTRAT PROPOSÉ ET LES PERSPECTIVES DE DEVELOPPEMENT</h3>
<h4>1 - Le marché de l’activité du Franchiseur (article X.28, § 1er, 2°, g, du CDE)</h4>
<p>Ces informations concernent l’historique, l’état et les perspectives du marché général et local concerné par l’activité du Franchiseur.</p>
<p>Ces informations figurent en <strong>Annexe 3</strong> des présentes.</p>
<h4>2 - La part de marché du Franchiseur (article X.28, § 1er, 2°, h, du CDE)</h4>
<p>Ces informations concernent l’historique, l’état et les perspectives de la part de marché du réseau du Franchiseur, tant sur le marché local que général.</p>
<p>Ces informations figurent en <strong>Annexe 3</strong> des présentes.</p>
<p>Le Franchiseur remet au Franchisé un état général du marché (article X.28 du CDE).</p>
<p>Cet état est établi par un prestataire de service tiers, à partir notamment de la connaissance que ce prestataire a acquis relativement à la collecte et à la présentation des données pertinentes prescrites par la loi en vigueur. Une étude de marché approfondie établie sur base d’une location prédéfinie sera établie avant la signature du bail. Cette étude ne peut donc pas faire partie intégrante de ce DIP étant donné que la zone définitive n’est pas encore définie.</p>
<p>L’attention du Franchisé est attirée sur le fait que cet état consiste exclusivement dans la fourniture de données brutes sur le marché général des Produits et/ou des Services. Ces données sont relatives d’une part à la population de la zone et d’autre part à la concurrence établie sur la zone.</p>
<p>Le Candidat comprend que ces données, ainsi compilées, puisqu’elles sont brutes, ne sauraient être considérées comme constituant une étude de marché comportant des recommandations et/ou des éléments suffisants pour construire ses hypothèses d’activité et de chiffre d’affaires et/ou comprendre le marché sur lequel le Candidat s’établira.</p>
<p><strong>Le Candidat reconnaît qu’il lui appartient, afin de parfaire son consentement au projet envisagé au-delà de l’état général de marché qui lui a été remis par le Franchiseur conformément à la loi, de se renseigner et d’approfondir autant que de besoin l’étude du marché de l’activité qui est franchisée.</strong></p>
<p><strong>Il étudiera donc personnellement le marché et plus spécifiquement, au-delà de la liste des concurrents remise par le Franchiseur dans l’état général de marché, identifiera les entreprises concurrentes, leur positionnement, leur dynamique, de même que les caractéristiques générales de la demande et confronte ces données, en vue de parfaire sa connaissance du marché général.</strong></p>
<p><strong>A ce titre, le Franchisé effectuera ses propres investigations afin de parfaire sa connaissance du marché de l’activité du Franchiseur.</strong></p>
<p><strong>Le Franchisé reconnaît être pleinement informé et accepte le fait que des ajustements ou des modifications pourraient être requises en fonction de ses spécificités et qu’en conséquence le Contrat proposé contient des dispositions spécifiques en matière de remontées d’information et d’adaptation du Savoir-Faire, à laquelle il prendra une part active.</strong></p>
<h3>E- INFORMATIONS SUR L'ETAT LOCAL DU MARCHE ET SES PERSPECTIVES DE DEVELOPPEMENT</h3>
<p>(Article X.28 du Code de droit économique, §1er, 2°, g) et h))</p>
<p>Ces informations figurent en <strong>Annexe 4</strong> des présentes.</p>
<p>Le Franchiseur remet au Franchisé et à l’Associé un état du marché local au sens de l’article X.28 du CDE.</p>
<p>Cet état a été établi par un prestataire de service tiers, à partir notamment de la connaissance que ce prestataire a acquis relativement à la collecte et à la présentation des données pertinentes prescrites par la loi en vigueur.</p>
<p>L’attention du Franchisé a été attirée sur le fait que cet état consiste exclusivement dans la fourniture de données brutes sur le marché local. Ces données sont relatives d’une part à la population de la zone et d’autre part à la concurrence établie sur la zone.</p>
<p>Le Candidat comprend que ces données, ainsi compilées, puisqu’elles sont brutes, ne sauraient être considérées comme constituant une étude de marché comportant des recommandations et/ou des éléments suffisants pour construire des hypothèses d’activité et de chiffre d’affaires et/ou comprendre le marché sur lequel il s’établira.</p>
<p><strong>C’est pourquoi, il lui appartient, en sa qualité de commerçant indépendant, au-delà de l’état du marché local qui lui a été remis par le Franchiseur conformément à la loi, de se renseigner et d’approfondir autant que de besoin l’étude de sa zone de chalandise en réalisant ou en faisant réaliser une étude de marché.</strong></p>
<p><strong>Il étudiera donc personnellement sa zone de chalandise et plus spécifiquement, au-delà de la liste des concurrents remise par le Franchiseur dans l’état de marché, identifiera les entreprises concurrentes installées sur sa zone de chalandise ou y prestant des services concurrents des Services, en vue de parfaire sa connaissance du marché local. </strong></p>
<p class="dip-intro"><strong>A ce titre, le Franchisé effectuera ses propres investigations afin de parfaire sa connaissance de son marché local.</strong></p>
<h3>F - LES RÉSULTATS DE LA PERSONNE QUI OCTROIE LE DROIT (article X.28, § 1er, 2°, e, du Code de droit économique)</h3>
<p>En <strong>Annexe 5</strong> aux présentes sont fournis les trois derniers états financiers de la société Asima (SPRL).</p>
<p>Le Franchisé a compris que les états financiers de Asima (SPRL) ne le renseigne que sur la santé financière du Franchiseur, et ne donnent pas d’indications sur les résultats de l’exploitation de la Marque et du Savoir-Faire.</p>
<h2>II – LES DROITS DE PROPRIETE INTELLECTUELLE DONT L’USAGE EST CONCÉDÉ</h2>
<p>(Article X.28 du Code de droit économique, §1er, 2°, d))</p>
<p>Les droits de propriété intellectuelle dont l’usage est concédé figurent en Annexe 2.</p>
<h2>III- L'EXPÉRIENCE DE PARTENARIAT COMMERCIAL ET L'EXPÉRIENCE DANS L’EXPLOITATION DE LA FORMULE COMMERCIALE EN DEHORS D’UN ACCORD DE PARTENARIAT COMMERCIAL</h2>
<p>(Article X.28 du Code de droit économique, §1er, 2°, f))</p>
<p class="dip-intro"><strong>NÉANT pour la Belgique. </strong></p>
<h2>IV - PRESENTATION DU RESEAU D'EXPLOITATION L’ATELIER BY</h2>
<p>(Article X.28 du Code de droit économique, §1er, 2°, i) et j))</p>
<h3>A - EVOLUTION DU RÉSEAU D'EXPLOITANTS</h3>
<p>La liste détaillée des membres du Réseau figure en <strong>Annexe 6</strong>.</p>
<h3>B- LISTE DES ENTREPRISES APPARTENANT AU RÉSEAU</h3>
<h4>1 - Entreprises en filiale ou succursale</h4>
<ul>
<li><strong><u>Belgique </u>:</strong></li>
</ul>
<p>Il n’existe pour l’instant aucune entreprise filiale ou succursale exploitée sous l’enseigne en Belgique.</p>
<ul>
<li><strong><u>Autres pays :</u></strong></li>
</ul>
<p>Il n’existe aucune entreprise filiale ou succursale exploitée sous l’Enseigne dans d’autres pays que ceux visés ci-dessus.</p>
<h4>2.- Entreprises exploitant sous forme de franchise</h4>
<ul>
<li><strong><u>En Belgique :</u></strong></li>
</ul>
<p>Il existe à ce jour <strong>{{ reseau_franchises }}</strong> Points de Vente sous l’Enseigne, au titre d’un contrat de franchise, sur le territoire de la Belgique.</p>
<ul>
<li><strong><u>Voir annexe 6</u></strong></li>
</ul>
<h3>C - NOMBRE D’EXPLOITANTS APPARTENANT AU RÉSEAU DEPUIS LES TROIS DERNIÈRES ANNÉES (article X.28, § 1er, 2°, i, et j, du Code de droit économique belge)</h3>
<h4>1 - Nombre d’exploitants faisant partie du réseau au titre d’un contrat de franchise, depuis ces trois dernières années, est le suivant :</h4>
<table><thead><tr><td><strong>ANNEE</strong></td><td><strong>BELGIQUE</strong></td></tr></thead><tr><td><strong>2025</strong></td><td></td></tr><tr><td>Membres du réseau</td><td>2</td></tr><tr><td>Accords conclus</td><td>1</td></tr><tr><td>Résiliés par L’ATELIER BY</td><td>0</td></tr><tr><td>Résiliés par membres</td><td>0</td></tr><tr><td>Non-renouvelés</td><td>0</td></tr><tr><td><strong>2024</strong></td><td></td></tr><tr><td>Membres du réseau</td><td>2</td></tr><tr><td>Accords conclus</td><td>0</td></tr><tr><td>Résiliés par L’ATELIER BY</td><td>0</td></tr><tr><td>Résiliés par membres</td><td>0</td></tr><tr><td>Non-renouvelés</td><td>0</td></tr><tr><td><strong>2023</strong></td><td></td></tr><tr><td>Membres du réseau</td><td>2</td></tr><tr><td>Accords conclus</td><td>0</td></tr><tr><td>Résiliés par L’ATELIER BY</td><td>0</td></tr><tr><td>Résiliés par membres</td><td>0</td></tr><tr><td>Non-renouvelés</td><td>0</td></tr></table>
<h3>D. PERSPECTIVES D'ÉVOLUTION ET D’EXPANSION DU RÉSEAU (article X.28, § 1er, 2°, i, du CDE)</h3>
<p>Perspective d’ouverture de 2 magasins par an à partir de 2025.</p>
<h3>E. CESSATION DES RELATIONS CONTRACTUELLES AVEC DES FRANCHISES OU LICENCIÉS INTERVENUES AU COURS DE L’ANNEE PRECEDANT LA DATE DE LA REMISE DU PRÉSENT DOCUMENT.</h3>
<p class="dip-intro"><strong>NÉANT pour la Belgique. </strong></p>
<h2>CHAPITRE II - INFORMATIONS SUR LE PROJET D'ENTREPRISE DU CANDIDAT A LA FRANCHISE</h2>
<p>Le présent DIP présente ci-dessous les informations contractuelles requises par la loi. Toutefois, le Contrat dans son intégralité est porté à la connaissance du Candidat qui a ainsi le loisir d’en acquérir une complète connaissance, d’appréhender la portée des obligations du Contrat, d'apprécier leurs contreparties, l’équilibre des obligations réciproques, pour les négocier avant de les accepter librement. A cette fin, le projet de Contrat est reproduit en <strong>Annexe 7</strong> au présent DIP.</p>
<p>L’attention du Franchisé est encore plus particulièrement attirée sur les clauses ci-dessous, que le législateur a souhaité faire porter à sa connaissance plus spécifiquement, de par leur portée pour lui, qui a été estimée significative.</p>
<h2>I - INFORMATIONS JURIDIQUES</h2>
<h3>1) LES PRINCIPALES CLAUSES DU CONTRAT (article X.28, § 1er, 1°, du Code de droit économique belge)</h3>
<h3>A – QUALIFICATION JURIDIQUE DU CONTRAT PROPOSÉ</h3>
<p class="dip-intro">Texte des articles 1.1 et 1.2 du Contrat :</p>
<p><em>« </em><strong><em>1.1 Concession de franchise</em></strong></p>
<p><em>Le Franchiseur concède au Franchisé, qui accepte, selon les termes et conditions du Contrat, le droit et l’obligation de prester les Services et de distribuer les Produits, sous l’Enseigne, selon le Savoir-Faire, au sein et à partir du Point de Vente, en bénéficiant de l’assistance du Franchiseur définie à l’article 4 ci-dessous et de la licence de la Marque.</em></p>
<p class="dip-intro"><strong><em>1.2 Caractère spécifique de la concession de franchise </em></strong></p>
<p><em>La présente franchise est consentie spécifiquement pour le Point de Vente désigné à l’article 23 du Contrat, lequel devra être affecté exclusivement à l’exploitation de la franchise. </em></p>
<p><em>Le Franchisé ne pourra ouvrir aucun autre Point de Vente sur le Territoire que celui dont l’adresse est mentionnée à l’article 23 du Contrat. Il ne pourra pas déplacer ou transférer son activité dans un autre local ou site, sauf accord préalable et écrit du Franchiseur, et établissement d’un avenant spécifique au Contrat ».</em></p>
<h3>B – DURÉE, CONDITIONS DE RENOUVELLEMENT ET DE RÉSILIATION DU CONTRAT (article X.28, § 1er, 1°, f du Code de droit économique belge)</h3>
<h4>1 - Durée du contrat</h4>
<p class="dip-intro">Texte de l’article 2.1 du Contrat :</p>
<p><em>« 2.1 Définition de la durée</em></p>
<p><em>Le Contrat entre en vigueur à la date définie à l’article 25 du Contrat.</em></p>
<p><em>La durée du Contrat est de neuf (9) années à compter de cette date, augmentée du délai couru entre cette date et la date d’ouverture du Point de Vente au public qui devra intervenir au plus tard dans un délai de 4 mois suivant la date d’entrée en vigueur du Contrat. </em></p>
<p><em>Il restera en vigueur jusqu’à la survenance du Terme, date à laquelle il cessera de produire ses effets.</em></p>
<p><em>A dater de l’ouverture du Point de Vente, le Franchisé s’engage à maintenir le Point de Vente ouvert pendant la durée du Contrat et selon les horaires exigés ».</em></p>
<h4>2 - Absence de renouvellement</h4>
<p class="dip-intro">Texte de l’article 2.2 du Contrat :</p>
<p><em>« Le Contrat ne pourra pas se renouveler tacitement. Les relations des Parties prendront fin de plein droit au Terme, à défaut pour les Parties de conclure un nouveau contrat, et ce sans formalités ni indemnités de part et d'autre.</em></p>
<p><em>Dans l’hypothèse où, nonobstant ce qui précède, les relations entre les Parties se poursuivra pendant un délai d’au moins trois (3) mois après la survenance du Terme et alors même qu’elles n’auraient pas conclu de nouveau contrat, il est expressément convenu que les dispositions du Contrat continuent à s’appliquer, le contrat existant entre elles devenant néanmoins à durée indéterminée. Chacune des Parties pourra alors résilier ce contrat à tout moment, sous réserve de respecter un préavis de six (6) mois ».</em></p>
<h4>3 - Conditions de résiliation</h4>
<p class="dip-intro">Texte de l’article 12 du Contrat :</p>
<p class="dip-intro"><strong><em>« 12.1 Résiliation du Contrat par le Franchiseur</em></strong></p>
<p class="dip-intro"><strong><em>12.1.1 Résiliation sans mise en demeure préalable</em></strong></p>
<p><em>Afin de protéger le réseau et l’image de la Marque, et donc d’assurer au Franchisé l’exploitation paisible du Point de Vente pendant l’exécution du Contrat, le Franchiseur Notifie au Franchisé le jeu de la présente clause résolutoire, sans mise en demeure préalable, ni recours à une procédure judiciaire, en cas de manquement grave de celui-ci à ses obligations contractuelles et telles que limitativement énumérées ci-après :</em></p>
<ul>
<li><em>Si le Franchisé a, lors de sa candidature ou dans tous documents annexes, fourni au Franchiseur des informations contenant des déclarations fausses ou trompeuses, ou a omis tout fait matériel utile aux relations contractuelles ;</em></li>
<li><em>En cas de communication tendancieuse et/ou trompeuse ou fausse, notamment à d’autres Franchisés du Réseau et à des tiers, et/ou de tentative de déstabilisation du Réseau telles que définie à l’article 5.2.9 du Contrat ; </em></li>
<li><em>En cas de violation des clauses d’approvisionnement exclusif du Contrat ;</em></li>
<li><em>En cas de violation des règles légales et conventionnelles d’hygiène, de propreté et de nettoyage ;</em></li>
<li><em>En cas de non-respect d’une des dispositions des articles 11 (Cession du Contrat), 13 (Non-concurrence) ou 14 (Confidentialité).</em></li>
</ul>
<p class="dip-intro"><strong><em>12.1.2 Résiliation avec mise en demeure préalable</em></strong></p>
<p class="dip-intro"><em>En dehors des cas prévus ci-dessus, en cas d’inexécution ou de manquement par le Franchisé à l’une quelconque de ses obligations non listées à l’article 12.1.1 ci-dessus, à savoir :</em></p>
<ul>
<li><em>article 1.2 du Contrat relatif au caractère spécifique de la concession de franchise ;</em></li>
<li><em>article 1.4 du Contrat relatif à la territorialité de l’activité ;</em></li>
<li><em>article 3.2.2 du Contrat relatif à l’usage de la Marque ;</em></li>
<li><em>article 3.2.3 du Contrat relatif au développement de la notoriété de la Marque ;</em></li>
<li><em>article 3.2.4 du Contrat relatif aux atteintes à l’usage de la Marque ;</em></li>
<li><em>article 3.2.5 du Contrat relatif aux enseignes ;</em></li>
<li><em>article 3.2.6 du Contrat relatif à la Charte Graphique, aux Supports de communication et à la Papeterie commerciale ;</em></li>
<li><em>article 3.2.7 du Contrat relatif à l’affichage de la qualité de commerçant indépendant ;</em></li>
<li><em>article 4.1.1 du Contrat relatif à la formation initiale (et par renvoi à l’article 26.3.1 du Contrat) ;</em></li>
<li><em>article 4.1.2 du Contrat relatif à la formation permanente (et par renvoi à l’article 26.3.2 du Contrat) ;</em></li>
<li><em>article 4.2 du Contrat relatif au Manuel Opératoire ;</em></li>
<li><em>article 4.3.1 du Contrat relatif à l’assistance à la sélection de l’emplacement du Point de Vente par le Franchisé ;</em></li>
<li><em>article 4.3.2 du Contrat relatif à l’assistance à l’agencement et la décoration du Point de Vente;</em></li>
<li><em>article 4.4.1 du Contrat relatif à l’assistance informatique et les données ;</em></li>
<li><em>article 4.4.2 du Contrat relatif à l’animation du Réseau ;</em></li>
<li><em>article 4.4.3 du Contrat relatif aux visites et enquêtes ;</em></li>
<li><em>article 4.5 du Contrat relatif à la période de lancement ;</em></li>
<li><em>article 5.1.1 du Contrat relatif au respect général de l’image de la Marque et du Savoir-Faire ;</em></li>
<li><em>article 5.1.2 du Contrat relatif aux ventes et à la promotion des ventes ;</em></li>
<li><em>article 5.2.1 du Contrat relatif aux autorisations administratives et déclarations ;</em></li>
<li><em>article 5.2.2 du Contrat relatif au respect des obligations légales, réglementaires et normes contractuelles ;</em></li>
<li><em>article 5.2.3 du Contrat relatif au personnel du Franchisé ;</em></li>
<li><em>article 5.2.4 du Contrat relatif à l’exclusivité d’activité du Franchisé ;</em></li>
<li><em>article 5.2.5 du Contrat relatif aux assurances ;</em></li>
<li><em>article 5.2.6 du Contrat relatif à la promotion et la diffusion des Services et Produits sur Internet;</em></li>
<li><em>article 5.2.7 du Contrat relatif à la transmission des informations ;</em></li>
<li><em>article 5.2.8 du Contrat relatif aux règles de bonne conduite ;</em></li>
<li><em>article 5.2.9 du Contrat relatif à l’audit et à l’information ;</em></li>
<li><em>article 6 du Contrat relatif aux Produits et Services ;</em></li>
<li><em>article 7.1 du Contrat relatif à la communication de lancement (et par renvoi à l’article 26.4.1 du Contrat);</em></li>
<li><em>article 7.2 du Contrat relatif à la communication locale (et par renvoi à l’article 26.4.2 du Contrat);</em></li>
<li><em>article 7.3 du Contrat relatif à la communication numérique (et par renvoi à l’article 26.4.3 du Contrat ;</em></li>
<li><em>article 8.1 du Contrat relatif à la redevance initiale forfaitaire (et par renvoi à l’article 26.1.1 du Contrat);</em></li>
<li><em>article 8.2.1 du Contrat relatif à la redevance de marque (et par renvoi à l’article 26.2.1 du Contrat) ;</em></li>
<li><em>article 8.2.2 du Contrat relatif à la redevance d’assistance (et par renvoi à l’article 26.2.2 du Contrat) ;</em></li>
<li><em>article 8.3.1 du Contrat relatif aux modalités de paiement ;</em></li>
<li><em>article 8.3.4 du Contrat relatif à la garantie bancaire (et par renvoi à l’article 27 du Contrat) ;</em></li>
<li><em>article 9 du Contrat relatif à l’indépendance du Franchisé ;</em></li>
<li><em>article 24 du Contrat relatif au délai d’exécution des travaux,</em></li>
<li><em>ou de toutes autres obligations du Contrat, ou en cas d’agissements du Franchisé de nature à porter un préjudice au Franchiseur, </em></li>
</ul>
<p><em>Ce dernier pourra, après Notification faite au Franchisé et non suivie d’effets dans un délai d’1 (un) mois, résilier de plein droit le Contrat par une nouvelle Notification, et ce, sans formalité judiciaire. </em></p>
<p><em>La résiliation prendra effet à compter de la présentation de cette seconde Notification au Franchisé.</em></p>
<p class="dip-intro"><strong><em>12.2 Résiliation du Contrat par le Franchisé</em></strong></p>
<p><em>Réciproquement, et dans l’intérêt de l’équilibre entre les droits et obligations des Parties, le Franchisé Notifie au Franchiseur le jeu de la présente clause résolutoire, après une mise en demeure préalable Notifiée au Franchiseur visant l’obligation à exécuter dans un délai de trente (30) jours, en cas de manquement du Franchiseur à ses obligations contractuelles et telles que limitativement énumérées ci-après :</em></p>
<ul>
<li><em>En cas de non-fourniture de la formation initiale définie à l’article 4.1.1 du Contrat ;</em></li>
<li><em>En cas de non remise initiale du Manuel Opératoire conformément à l’article 4.2 du Contrat ;</em></li>
<li><em>En cas de non mise à disposition de la Marque conformément à l’article 3.1 du Contrat.</em></li>
</ul>
<p class="dip-intro"><strong><em>12.3 Astreinte</em></strong></p>
<p><em>En cas d’inexécution par le Franchisé de l’une quelconque des obligations mises à sa charge par le Contrat, le Franchisé sera redevable envers le Franchiseur d’une somme de cinq cents euros (500 €) par jour de retard et par manquement, sans préjudice des dommages et intérêts que le Franchiseur pourrait par ailleurs demander pour réparer intégralement le préjudice subi en raison de l’inexécution. </em></p>
<p><em>Ce montant sera dû dans les quinze (15) jours de la Notification, adressée par le Franchiseur au Franchisé et/ou l’Associé, d’une mise en demeure de se conformer à ses obligations contractuelles ».</em></p>
<h3>C – LES CONDITIONS DE CESSION DU CONTRAT (article X.28, § 1er, 1°, a et h du Code de droit économique belge)</h3>
<p class="dip-intro"><strong><u>1 – Caractère personnel du Contrat</u></strong></p>
<p class="dip-intro">Texte de l’article 10 du Contrat :</p>
<p><em>«</em><strong><em> 10 CARACTÈRE PERSONNEL DU CONTRAT DE FRANCHISE</em></strong></p>
<p><em>10.1 Le Contrat a été conclu en considération de la personne de l’Associé, qui détient la majorité du capital du Franchisé et dont les qualités personnelles constituent pour le Franchiseur une des raisons essentielles de signer le Contrat. Les cessions d’actions internes (à savoir entre actionnaires de la société du Franchisé) ainsi que les cessions aux sociétés dont l’Associé détient le contrôle au sens du Code des sociétés et associations sont autorisées moyennant la Notification de la cession au Franchiseur et pour autant que l’Associé en conserve le contrôle durant le Contrat. </em></p>
<p><em>10.2 Le Contrat est conclu « intuitu personae », mais l’intuitu personae n’est pas réciproque, le Franchisé ayant contracté en fonction du Savoir-Faire et de la Marque, et s’applique uniquement du Franchiseur vis-à-vis du Franchisé.</em></p>
<p><em>En conséquence, les modifications qui pourraient intervenir en la personne du Franchiseur telles que par exemple, fusion, scission, absorption, apport partiel d’actif, cession, transfert à une filiale et tout accord juridique ou commercial avec un tiers, seraient sans effet sur l’existence ou l’exécution du Contrat ».</em></p>
<p class="dip-intro"><strong><u>2 – Agrément – Préemption</u></strong></p>
<p class="dip-intro">Texte de l’article 11 du Contrat :</p>
<p>« <strong><em>11 AGRÉMENT – PRÉEMPTION </em></strong></p>
<p class="dip-intro"><strong><em>11.1 Notifications</em></strong></p>
<p><em>11.1.1 Le Franchisé ou l’Associé, selon que l’opération envisagée concerne l’un ou l’autre, s’engage à Notifier au Franchiseur tout projet d’opération qui aurait pour objet ou pour effet de transférer directement ou indirectement, immédiatement ou à terme, le Contrat, telle que, notamment, toute opération de cession du Contrat, du fonds de commerce ou des titres de l’Associé dans le capital social du Franchisé, afin que le Franchiseur puisse agréer ou non l’opération.</em></p>
<p><em>11.1.2 Dans les plus brefs délais, et au plus tard dans un délai de 45 jours suivant la confirmation des modalités de l’opération projetée, le Franchisé ou l’Associé devra, par lettre recommandée avec avis de réception, faire connaître au Franchiseur la nature et les conditions complètes de l’opération projetée, et y joindre le document original contenant le cas échéant l’offre reçue de tous tiers, ou une copie certifiée conforme dudit document, accompagnée de tous documents ayant précédé ou ayant été joints, ou ayant complété cette offre.</em></p>
<p class="dip-intro"><em>11.1.3 Ladite Notification devra préciser, au minimum :</em></p>
<ul>
<li><em>La désignation complète et la qualité de l’acquéreur, donataire, bénéficiaire ou tiers cocontractant de l’Associé ou du Franchisé ;</em></li>
<li><em>L’exposé détaillé des motifs des parties en cause ;</em></li>
<li><em>Le prix et les conditions de paiement prévus ;</em></li>
<li><em>Le cas échéant, un dossier de candidature à la franchise dûment complété et signé par chaque candidat avec engagement d’avoir à respecter toutes les obligations du contrat de franchise ou de signer le contrat de franchise type en vigueur, si la Notification survient avant la cessation des effets du Contrat ;</em></li>
<li><em>L’accord de principe du ou des organismes financiers éventuellement concernés ainsi que la description du financement de l’opération ;</em></li>
<li><em>Le projet d’acte envisagé, incluant le prix et les conditions de paiement prévus pour l’opération, portant accord entre les parties sous condition suspensive de l’agrément du Franchiseur, le projet d’acte comportant obligatoirement, ce dont le Franchisé et l’Associé se portent fort, la mention faite à l’acquéreur de l’existence du droit de préemption du Franchiseur, que le tiers acquéreur sera en conséquence présumé connaître ;</em></li>
<li><em>Si le projet de cession porte sur les droits sociaux du Franchisé, la liste à jour des associés/actionnaires du Franchisé, la répartition du capital social, les statuts à jour, les conventions existant entre associés/actionnaires, les conventions de compte-courant, le dernier bilan, la dernière situation comptable, les droits de toute nature qui auraient pu être consentis à des tiers sur ces droits sociaux.</em></li>
</ul>
<p class="dip-intro"><strong><em>11.2 Agrément du successeur</em></strong></p>
<p><em>Si le Franchisé ou l’Associé Notifie une opération au titre de l’article 11.1 ci-dessus, le Franchiseur débutera la procédure d’agrément au vu d’un projet sérieux et complet comportant au moins les informations visées à l’article 11.1.3 ci-dessus. </em></p>
<p><em>A réception de la notification des éléments ci-dessus, le Franchiseur disposera d’un délai de trente (30) jours pour faire connaître aux parties son accord ou son désaccord, sans préjudice de l’application de l’article 11.3 ci-après. Le silence gardé par le Franchiseur dans le délai de trente (30) jours vaut rejet de la demande d’agrément. </em></p>
<p><em>Le Franchiseur sera tenu de motiver, le cas échéant, sa décision de refus de la demande d’agrément.</em></p>
<p><em>En cas d’agrément du Franchiseur, le Franchisé ou l’Associé disposera d’un délai de quarante-cinq (45) jours pour réaliser l’opération envisagée aux conditions prévues. A défaut, le Franchisé ou l’Associé devra à nouveau informer le Franchiseur de l’opération envisagée dans les conditions prévues à l’article 11.1 ci-dessus.</em></p>
<p class="dip-intro"><strong><em>11.3 Droit de préemption du Franchiseur</em></strong></p>
<p><em>Dans tous les cas énumérés aux paragraphes 11.1 à 11.2 ci-dessus, le Franchiseur dispose d’un droit de préemption lui permettant d’acquérir, pour lui-même ou pour toute personne physique ou morale qu’il souhaiterait se substituer, le ou les biens concernés, aux conditions stipulées dans le projet.</em></p>
<p><em>Le Franchiseur dispose d’un délai de trente (30) jours à compter de la réception de la Notification du projet transmis par le Franchisé en vue de l’agrément, pour Notifier au Franchisé sa décision, qui pourra être assortie d’une demande de garantie financière des engagements financiers du cessionnaire ou locataire-gérant par le Franchisé et/ou l’Associé. Le défaut de réponse du Franchiseur dans un délai de trente (30) jours vaut renonciation à l’exercice du droit de préemption. </em></p>
<p><em>Si le Franchiseur décide d’exercer son droit de préemption, il dispose d’un délai de quarante-cinq (45) jours à compter de cette Notification pour signer tout acte et faire tout ce qui est nécessaire à l’exercice effectif de la préemption. Le droit de préemption est exercé aux conditions particulières de droit et de prix Notifiées par le Franchisé.</em></p>
<p><em>Le Franchisé octroie également au Franchiseur un droit de préemption, aux conditions visées ci-avant, lui permettant d’acquérir, pour lui-même ou pour toute personne physique ou morale qu’il souhaiterait se substituer, le fonds de commerce, et/ou lui permettant de rependre l’exploitation du Point de Vente, dès l’instant où il aura perdu la qualité de Franchisé (le cas échéant, à la suite d’une faillite). Dans l’acte d’acquisition du fonds de commerce, ou dans le bail commercial souscrit pour l’exploitation du Point de Vente, le Franchisé s’engage à insérer une faculté de substitution/cession au profit du Franchiseur ou de tout tiers à qui le Franchiseur accorderait le bénéfice du contrat de franchise, et ce, à titre gratuit</em> ».</p>
<h3>D – LE CHAMP DES EXCLUSIVITÉS (article X.28, § 1er, 1°, i du Code de droit économique belge)</h3>
<h4>1– Exclusivité territoriale</h4>
<p class="dip-intro">Texte des article 1.3 et 1.4 du Contrat :</p>
<p class="dip-intro"><strong><em>« 1.3 Exclusivité d’enseigne </em></strong></p>
<p><em>Le Contrat confère au Franchisé, une exclusivité de l’usage de la Marque pour la prestation des Services et la diffusion des Produits au sein ou à partir du Point de Vente, sous l’Enseigne sur le Territoire, cette exclusivité étant valable pour l’entière durée du Contrat.</em></p>
<p><em>L’exclusivité accordée au Franchisé s’entend d’une exclusivité d’enseigne. En conséquence, à l’intérieur du Territoire, le Franchiseur ne pourra implanter de nouveaux Points de Vente sous l’Enseigne que ce soit sous forme de licence de marque, de franchise, succursale ou filiale, ou toute autre moyen juridique distinct de la franchise.</em></p>
<p><em>En revanche, le Franchisé reconnaît et accepte expressément que les Produits et les Services peuvent être diffusés sur le Territoire par le Franchiseur, directement ou indirectement par l’intermédiaire de tiers, dès lors qu’ils ne le sont pas au sein ou à partir de Points de Vente mono marque exploités sous l’Enseigne et pour autant que cette diffusion ne mette pas œuvre les Services diffusées par le Franchisé et se limite aux Produits. Le Franchiseur sera en outre libre d’utiliser tout ou partie du Savoir-Faire sous une autre marque que la Marque, personnellement ou en recourant à la conclusion de tout contrat avec tout tiers.</em></p>
<p class="dip-intro"><strong><em>1.4 Territorialité de l’activité</em></strong></p>
<p><em>Le Franchisé s’engage à respecter les territoires concédés par le Franchiseur à tous tiers, ainsi que l’exclusivité que le Franchiseur s’est réservée sur les autres territoires. A ce titre, il n’y développera pas de campagnes de ventes actives (par exemple, sans que cette liste ne soit exhaustive, le publipostage, l'envoi de courriels non sollicités, ou les visites domiciliaires, les annonces publicitaires à la radio, à la télévision, dans la presse ou sur le réseau internet visant une cible géographique déterminée) »</em>.</p>
<h4>2 - Exclusivité d’approvisionnement</h4>
<p class="dip-intro"><strong><u>2-1 – Approvisionnement en Supports de Communication et de Papeterie Commerciale</u></strong></p>
<p class="dip-intro">Texte de 3.2.6.2 du Contrat, relatif à la conception des Supports de communication et de la Papeterie commerciale :</p>
<p>« <strong><em>3.2.6.2 Supports de communication – Papèterie commerciale</em></strong></p>
<p><em>Afin de préserver l’identité de la Marque, et l’homogénéité de son image, le Franchisé reconnaît qu’il est nécessaire que l’ensemble des Supports de Communication et de la Papeterie Commerciale comportent la Marque et soient exactement conformes à la Charte Graphique.</em></p>
<p><em>C’est pourquoi le Franchisé reconnaît qu’il est nécessaire que la conception de l’ensemble des Supports de Communication et de la Papèterie Commerciale soit réalisée dans des conditions comparables et performantes, ce que seule une centralisation de ces tâches entre les mains du Franchiseur peut autoriser. C’est pourquoi le Franchisé s’oblige à faire concevoir la Papèterie Commerciale et les Supports de Communication par le Franchiseur ou tout fournisseur référencé à titre exclusif par le Franchiseur, aux conditions générales et particulières de vente et au tarif en vigueur chez le Franchiseur ou le(s) fournisseur(s) référencé (s) à titre exclusif à la date de la commande. </em></p>
<p><em>Le Franchisé pourra faire fabriquer les Supports de Communication et la Papèterie commerciale auprès de tout fournisseur référencé par le Franchiseur ou, le cas échéant, auprès du Franchiseur.</em></p>
<p><em>Le Franchisé pourra également faire fabriquer les Supports de Communication et la Papèterie commerciale auprès de tout fournisseur de son choix, sous réserve que ces documents soient conformes à la Charte Graphique communiquée par le Franchiseur. </em></p>
<p><em>Le Franchisé s’engage dans ce cas à faire valider préalablement par écrit le bon à tirer et les tirages par le Franchiseur afin que ce dernier puisse s’assurer du respect de la Charte Graphique, lesquels seront réputés agréés par le Franchiseur en cas d’absence de réponse du Franchiseur dans un délai de quinze (15) jours suivant la communication par le Franchisé des bons à tirer et des tirages au Franchiseur. En cas de défaut de conformité des Supports de Communication et/ou de la Papeterie commerciale reproduisant la Marque, ainsi fabriqués par un tiers non référencé par le Franchiseur, le Franchisé ne pourra en faire usage et sera tenu de les détruire à ses seuls frais, en supportant seul toute conséquence. Ceci n’est pas valable si le franchiseur ne donne son désaccord andéans les délais prévu de (15) jours. </em></p>
<p><em>Le Franchiseur se réserve expressément le droit de modifier à tout moment la forme et/ou la présentation de tous éléments de la Charte Graphique, impliquant la modification des Supports de Communication et/ou de la Papeterie commerciale utilisant les éléments de la Charte Graphique.</em></p>
<p><em>Il notifiera ces modifications au Franchisé, qui devra prendre toutes mesures nécessaires à leur application, en bénéficiant pour ce faire des préavis commerciaux d’usage.</em></p>
<p><em>Afin de préserver l’Image de Marque et préserver l’identité commune du Réseau, les Supports de Communication et la Papèterie Commerciale utilisant les éléments de la Charte Graphique de la Marque sont conçus par le Franchiseur ou les fournisseurs référencés par le Franchiseur. Le Franchisé n’a pas le droit de modifier ou de compléter les Supports de Communication et la Papèterie Commerciale conçus par le Franchiseur ou par les fournisseurs référencés par le Franchiseur sans en avoir obtenu au préalable l’accord écrit »</em>.</p>
<h4>2-2 – Approvisionnement en matière d’assistance informatique</h4>
<p class="dip-intro">Texte de l’article 4.4.1 du Contrat, relatif à l’assistance informatique :</p>
<p>« <strong><em>4.4.1 Assistance informatique et données</em></strong></p>
<p><em>Le Franchiseur indiquera au Franchisé un ou des logiciels informatiques développés par lui-même ou un ou des tiers, disponible sur le marché et dont l’usage est requis pour assurer une image de la Marque. </em></p>
<p><em>Le Franchisé reconnaît qu’ils sont nécessaires pour la gestion du Point de Vente et globalement du Réseau, que les différents Points de Vente qui le composent disposent d’outils informatiques uniformisés, compatibles tant en termes de langages informatiques que de gestion des procédures. C’est pourquoi le Franchisé s’engage exclusivement à louer le ou les Logiciels au(x) éditeurs tiers, lesquels sont susceptibles de diffuser les Logiciels auprès d’autres personnes que les membres du Réseau, qui sera(ont) référencé(s) par le Franchiseur, et à respecter les dispositions du Manuel Opératoire relatives au Logiciel et au matériel informatique requis. </em></p>
<p><em>Le Franchisé se conformera à toutes les instructions de l’éditeur du Logiciel concernant les modalités d’utilisation du Logiciel.</em></p>
<p><em><u>(a) Evolutions du Logiciel et des fonctionnalités</u></em></p>
<p><em>Le Logiciel fonctionne par le biais d’un accès distant, lequel nécessite l’accès par le Franchisé au réseau Internet. Cet accès internet n’est pas compris dans le Contrat et devra être fourni par un opérateur de télécommunications tiers sous sa seule responsabilité, selon le libre choix du Franchisé. Le Franchisé prend l’engagement de souscrire un contrat d’accès au réseau internet lui garantissant toujours un débit suffisant pour permettre le fonctionnement rapide et efficace du Logiciel, selon les meilleures pratiques techniques disponibles sur le marché.</em></p>
<p><em>Le Franchisé déclare accepter les fonctionnalités décrites ci-dessus et donner d’ores et déjà son accord aux évolutions de fonctionnalités qui pourront être apportées au Logiciel.</em></p>
<p><em>Le Franchisé devra appliquer les modifications apportées au Logiciel, la ou les nouvelles versions du Logiciel, et le ou les nouveaux logiciels déployés au sein du Réseau, et ce dès leur date de mise à disposition, telle qu’elle sera communiquée au Franchisé par le Franchiseur ou l’éditeur du Logiciel. Le Franchisé donne par ailleurs d’ores et déjà son accord à tout changement de logiciel qui serait initié par le Franchiseur dans le cadre de l’exécution du Contrat, le nouveau logiciel choisi par le Franchiseur s’imposant au Franchisé. Si le Franchisé refusait d’utiliser le ou les nouveaux logiciels ou la nouvelle version du Logiciel, le Franchiseur pourrait considérer que le Franchisé a commis un manquement grave aux obligations résultant du Contrat et pourra mettre en œuvre la clause résolutoire expresse, et poursuivre la résiliation du Contrat en application de l’article 12.1.2 du Contrat.</em></p>
<p><em>Le Franchisé s’oblige à toujours disposer d’un Logiciel en bon état d’usage et permettant l’exploitation du Point de Vente, conformément aux dispositions du Manuel Opératoire.</em></p>
<p><em>Le Franchisé versera directement à l’éditeur du Logiciel le prix correspondant à l’achat ou à l’installation du Logiciel et/ou la redevance afférente à l’utilisation et/ou la maintenance du Logiciel aux conditions tarifaires en vigueur chez l’éditeur du Logiciel.</em></p>
<p><em>Le Franchisé s’engage à toujours disposer d’un matériel informatique compatible avec le Logiciel, ou tout nouveau logiciel qui lui serait substitué, et permettant l’utilisation de celui-ci selon les prescriptions du Franchiseur ou de l’éditeur du Logiciel. Le Franchisé sera responsable de l’entretien et de la maintenance de ce matériel.</em></p>
<p><em><u>(b) Données</u></em></p>
<ul>
<li><strong><em><u>Base de données</u></em></strong></li>
</ul>
<p><em>L’ensemble des données traitées par le Logiciel et de manière générale traitées suite à la mise en œuvre de tout outil de collecte dans la mesure où leur collecte a été permise par le positionnement et la notoriété de la Marque, constituent une base de données unique dont le Franchiseur est considéré comme le producteur au sens légal du terme.</em></p>
<p><em>Cette base de données comprend des données de toute nature y compris des données à caractère personnel (ci-après « DCP »). Le Franchiseur pourra en faire tout usage, en sa qualité de titulaire du droit du producteur de base de données, sous réserve de toutes stipulations contractuelles prévues aux présentes. </em></p>
<p><em>En conséquence, en sa qualité de titulaire du droit du producteur de base de données, mais aussi compte tenu de la notoriété de la Marque constituant un vecteur d’attraction de la clientèle, le Franchiseur consent au Franchisé pour l’exploitation de son activité, un droit d’usage de ladite base sur l’ensemble des éléments la composant dans les conditions prévues au Contrat, et ce pendant toute la durée du Contrat.</em></p>
<ul>
<li><strong><em><u>Données à caractère personnel</u></em></strong></li>
</ul>
<p><em>Le Franchiseur, en sa qualité de professionnel, qui met en œuvre quotidiennement le traitement de DCP dans le cadre de l’exercice de son activité, intervient à titre de responsable de traitement au sens de la réglementation applicable. </em></p>
<p><em>Lorsque le Franchisé exploite les données collectées dans la base de données du Franchiseur, il intervient en tant que sous-traitant au sens de cette même réglementation. </em></p>
<p><em>Intégrant le Réseau du Franchiseur, le Franchisé accepte de déléguer le choix du Logiciel au Franchiseur pour permettre une homogénéité de traitements des données, y compris ceux portant sur les DCP que le Franchisé collecte. </em></p>
<p><em>Le Franchisé sera par ailleurs responsable d’intégrer les DCP qu’il aura collectées dans ses propres bases de données, dans la base de données du Franchiseur.</em></p>
<p><em>Le Franchisé s’assurera auprès des personnes dont les données sont collectées qu’elles ont donné leur consentement non seulement à la collecte de leurs données mais également au transfert de données au Franchiseur. </em></p>
<p><em>Le Franchisé sera seul responsable des obligations lui incombant du fait de l’exploitation de ses bases de données propres, et interviendra à ce titre en tant que responsable de traitement au sens de la réglementation applicable. </em></p>
<p><em>Lorsque le Contrat cessera de produire ses effets, le Franchisé ne pourra plus avoir accès à la base de données du Franchiseur et devra restituer ou détruire les données qui y sont collectées. </em></p>
<p><em>Toutefois, le Franchiseur pourra conserver les données qu’il aura collectées dans sa propre base de données du fait de l’exploitation du Point de Vente. </em></p>
<p><em>Le Franchisé s’engage sans que cette liste ne soit exhaustive, à tenir ses registres des traitements, à mettre en œuvre les éventuelles études d’impact nécessaires, à respecter les droits des personnes dont les données personnelles sont collectées (droit à l’information, droit d’accès, droit de rectification, droit à la portabilité, droit d’opposition, droit à l’effacement des données, droit à la limitation du traitement) ainsi que, de façon générale, à prendre les mesures nécessaires pour assurer la confidentialité et la sécurité des données à caractère personnel dont il a la responsabilité, à prêter plus particulièrement attention aux éventuelles mentions que ses salariés pourraient porter sur les personnes dont les données sont collectées dans le cadre de leur activité, source de responsabilité et susceptible de porter atteinte à la réputation du Réseau, et se conformer aux lignes directrices et recommandations de l’Autorité de protection des données. </em></p>
<p><em>Conformément à l’article 32 du Règlement général sur la protection des données n°2016/679 du 27 avril 2016, et l’article 50 de la loi belge du 30 juillet 2018 relative à la protection des personnes physiques à l'égard des traitements de données à caractère personnel ,chacune des Parties garantit avoir mis et mettre en œuvre, pendant toute la durée du Contrat, toutes les mesures techniques et d’organisation liées à la sécurité et à la confidentialité nécessaires à la protection desdites DCP, notamment aux fins d’éviter leur destruction fortuite ou illicite, perte, altération, divulgation ou accès non autorisé.</em></p>
<p><em>Ces mesures doivent assurer, compte tenu de l’état de l’art et des coûts liés à leur mise en œuvre, un niveau de sécurité approprié au regard des risques présentés par le traitement et la nature des données à protéger.</em></p>
<p><em>Chacune des Parties s’engage à avoir mis en place un programme de formation de ses salariés au regard des enjeux de la protection des données à caractère personnel, portant notamment sur le respect des mesures de sécurité et le respect des finalités de traitement dont elle dispose en vertu du Contrat ».</em></p>
<h4>2-3 – Approvisionnement en Mobilier</h4>
<p class="dip-intro">Texte de l’article 4.3.2 (c) du Contrat, relatif à l’approvisionnement en Mobilier :</p>
<p>« <strong><em>4.3.2 Assistance à l’agencement et la décoration du Point de Vente</em></strong></p>
<p><em>[…]</em></p>
<p class="dip-intro"><strong><em>(c) Approvisionnement en Mobilier</em></strong></p>
<p><em>Le Franchisé reconnaît que la franchise « L’ATELIER BY » suppose une standardisation de l’image de Marque. Le Franchisé s’engage à ce que l’agencement intérieur et extérieur du Point de Vente respecte la décoration spécifique des Points de Vente du Réseau et à se mettre en harmonie avec les normes fixées par le Franchiseur en utilisant le Mobilier. La Charte Architecturale et l’agencement se caractérise par une architecture, un code couleur et des dessins spécifiques, dans lesquels le Mobilier, qui est spécifique et exclusif, s’insère selon une disposition établie. </em></p>
<p><em>Pour ces raisons, et puisqu’ils sont indispensables au maintien de l’identité de la Marque, et conçus spécialement pour être associés à l’exploitation de celle-ci, le Franchisé s’oblige à s’approvisionner exclusivement auprès du Franchiseur et/ou de ses fournisseurs référencés pour l’acquisition du Mobilier, aux conditions générales et particulières de vente et au tarif en vigueur chez le Franchiseur et/ou ses fournisseurs référencés à la date de la commande.</em></p>
<p><em>Il est expressément rappelé que la liste du Mobilier pourra évoluer, ce que le Franchisé accepte expressément. Le Franchiseur pourra ainsi modifier unilatéralement cette liste, l’augmenter ou retirer provisoirement ou définitivement certains éléments du Mobilier. Il ne pourra imposer, en cours de Contrat, au Franchisé, pour l’exploitation du Point de Vente, d’acquérir du mobilier pour une somme excédant 300 € par mètre carré et par période de quatre (4) années. Ces demandes d’évolution pourraient être réalisées une ou plusieurs fois au cours de chaque période de quatre (4) années, calculées à compter de la date de signature du Contrat, sous réserve que le montant total ne dépasse ce seuil ainsi défini. </em></p>
<p><em>En toute hypothèse, le Franchisé devra respecter de manière exacte les prescriptions du Franchiseur concernant le mobilier du Point de Vente, telles que décrites dans la Charte Architecturale ».</em></p>
<h4>2-4 – Approvisionnement en Produits</h4>
<p class="dip-intro">Texte de l’article 6.2 du Contrat, relatif à l’approvisionnement en Produits :</p>
<p><em>« </em><strong><em>6.2 Approvisionnement exclusif en Produits Exclusifs et Ingrédients Exclusifs</em></strong></p>
<p class="dip-intro"><strong><em>6.2.1 Approvisionnement exclusif en Produits Exclusifs et Ingrédients Exclusifs</em></strong></p>
<p><em>Le Franchiseur a défini dans le Manuel Opératoire une liste de Produits Exclusifs et d’Ingrédients Exclusifs répondant à des spécifications qualitatives minimales, essentiels au respect de l’image de la Marque, des Recettes et permettant d’assurer une uniformité des Produits de la Carte au sein du Réseau.</em></p>
<p><em>C’est pourquoi, comme condition déterminante du Contrat et afin de préserver la réputation de la Marque, l’homogénéité et l'identité commune du Réseau et de protéger l’image de la Marque, le Franchisé s’engage à s’approvisionner en Produits Exclusifs et en Ingrédients Exclusifs, qu’auprès du Franchiseur qui agira alors comme centrale d’achat, ou auprès des fournisseurs référencés à titre exclusif par le Franchiseur, qui agira alors comme centrale de référencement. Le Franchisé pourra également s’approvisionner en Produits Exclusifs et Ingrédients Exclusifs auprès des autres franchisés du Réseau.</em></p>
<p><em>Les Produits Exclusifs et les Ingrédients Exclusifs seront acquis par le Franchisé aux conditions générales et particulières de vente et au tarif en vigueur chez le Franchiseur ou chez le(s) fournisseur(s) référencé(s) à titre exclusif par le Franchiseur, le cas échéant, à la date de la commande. Le Franchisé s’engage à respecter les conditions générales et particulières de vente du Franchiseur et des fournisseurs référencés, le cas échéant, dont il reconnaît et accepte expressément le caractère évolutif.</em></p>
<p><em>Si pour une raison quelconque, le Franchisé ne peut se faire livrer ces Produits Exclusifs et Ingrédients Exclusifs en temps utile, il pourra s’adresser au fournisseur de son choix sous réserve d’informer préalablement le Franchiseur du nom du fournisseur et du ou des produit(s) concerné(s) et de pouvoir justifier a posteriori de ladite impossibilité de livraison.</em></p>
<p class="dip-intro"><strong><em>6.2.2 Approvisionnement en Produits Non Exclusifs et Ingrédients Non Exclusifs</em></strong></p>
<p><em>Pour les Produits Non Exclusifs et Ingrédients Non Exclusifs, le Franchisé devra s’approvisionner à hauteur de 75% auprès du Franchiseur ou des fournisseurs référencés par le Franchiseur. </em></p>
<p><em>Les Produits Non Exclusifs et Ingrédients Non Exclusifs seront acquis par le Franchisé aux conditions générales et particulières de vente et au tarif en vigueur chez le Franchiseur ou chez le(s) fournisseur(s) référencé(s) par le Franchiseur, le cas échéant, à la date de la commande. Le Franchisé s’engage à respecter les conditions générales et particulières de vente du Franchiseur et des fournisseurs référencés, le cas échéant, dont il reconnaît et accepte expressément le caractère évolutif.</em></p>
<p><em>Pour les 25% restant, le Franchisé pourra s’approvisionner auprès de tout fournisseur de son choix à condition que les Produits Non Exclusifs et Ingrédients Non Exclusifs respectent les spécifications définies par le Franchiseur dans le Manuel Opératoire et que les Produits Non Exclusifs et Ingrédients Non Exclusifs et le fournisseur choisi aient été préalablement agréés, sur le fondement de la satisfaction de ces spécifications, par le Franchiseur.</em></p>
<p><em>A cet effet, le Franchisé communiquera toute information à son Franchiseur sur le produit ou ingrédient qu’il souhaite acquérir et sur le fournisseur auprès duquel il souhaite s’approvisionner afin que le Franchiseur puisse se prononcer sur l’agrément ou non du produit ou ingrédient, et du fournisseur concerné. Le produit ou ingrédient et le fournisseur concerné seront réputés agréés en cas d’absence de réponse du Franchiseur dans un délai de quinze (15) jours suivant la communication par le Franchisé de l’information sur le produit ou ingrédient qu’il souhaite acquérir ou sur le fournisseur auprès duquel il souhaite s’approvisionner.</em></p>
<p><em>Afin de s’assurer du respect de l’Image de Marque, le Franchiseur pourra à tout moment demander au Franchisé de justifier du respect des conditions définies par le Franchiseur concernant les Produits et des Ingrédients acquis par le Franchisé ou concernant le fournisseur auprès duquel il s’approvisionne par la production de l’ensemble des factures d’achats des Produits et/ou Ingrédients.</em></p>
<p><em>Dans cette hypothèse, le Franchisé s’engage à adresser copie des factures ou à en permettre la consultation dans un délai de 8 (huit) jours à compter de la demande du Franchiseur.</em></p>
<p class="dip-intro"><strong><em>6.3 Référencement</em></strong></p>
<p><em>Dans le cas où une clause quelconque du Contrat fait référence au référencement d’un fournisseur, l’opération de référencement d’un fournisseur par le Franchiseur s’entend comme la présentation, par le Franchiseur au Franchisé, du fournisseur tiers, de ses conditions de vente, notamment de prix, et de ses produits ou services. L’évolution de ces conditions sera portée à la connaissance du Franchisé par le Franchiseur. Le Franchiseur agit, dans le cadre de cette opération de référencement, comme un courtier. Dans ce cadre, le rôle du Franchiseur est donc limité à la mise en relation des parties à l’opération de vente des produits ou de prestation des services considérés. Le Franchisé est informé que le Franchiseur peut recevoir du ou des fournisseur(s) référencé(s) une ou des commission(s) de courtage, du fait de la mise en relation réalisée et des ventes conclues successivement. En aucun cas, le Franchiseur n’est mandaté par le Franchisé à l’effet de négocier les conditions de vente, notamment de prix, des produits ou services en cause avec des tiers et ne peut être qualifié de mandataire. S’il négocie des conditions d’approvisionnement cadres, il ne fait que stipuler pour autrui.</em></p>
<p><em>Cet alinéa relatif à la qualification du rôle du Franchiseur dans l’opération de référencement s’applique à toute stipulation du Contrat visant un référencement de fournisseur, exclusif ou non ». </em></p>
<h4>3 – Exclusivité de collaboration : Non concurrence (article X.28, § 1er, 1°, e du CDE)</h4>
<p class="dip-intro">Texte de l’article 13.1 du Contrat, relatif à la non-concurrence pendant l’exécution du Contrat :</p>
<p><em>« </em><strong><em>13.1 Pendant l’exécution du Contrat : Non-concurrence</em></strong></p>
<p><em>Comme condition déterminante des présentes, et afin de préserver le Savoir-Faire, la réputation, l’identité commune, et l’Image de la Marque pendant la durée du Contrat, le Franchisé et l’Associé s’interdisent (eux-mêmes, leurs dirigeants de droit ou de fait et/ou leurs conjoints éventuels) de créer, participer ou s’intéresser, directement ou indirectement, par eux-mêmes ou par personne interposée, à l’exploitation de toute activité concurrente de celle du Réseau, sauf dérogation préalable et écrite donnée par le Franchiseur ».</em></p>
<h3>E – OBLIGATIONS DES PARTIES A LA CESSATION DU CONTRAT</h3>
<p class="dip-intro"><strong><u>1 – Non-concurrence post-contractuelle</u></strong></p>
<p class="dip-intro">Texte de l’article 13.2 du Contrat, relatif à la non-concurrence après la cessation des effets du Contrat :</p>
<p><em>« </em><strong><em>13.2 Après la cessation des effets du Contrat : Non-concurrence</em></strong></p>
<p><em>Comme condition déterminante du Contrat, et afin de préserver le Savoir-Faire, la réputation, l’identité commune et l’image de la Marque, en cas de cessation du Contrat pour quelque cause que ce soit, les Parties ont convenu que la stipulation d’une clause de non-concurrence était nécessaire à la protection du Savoir-Faire et de l’image de la Marque et n’était pas disproportionnée par rapport à cette nécessité pour le Franchiseur et dans l’intérêt du Réseau et de chacun de ses membres.</em></p>
<p><em>Ainsi, et pendant une période d’une (1) année après la cessation des effets du Contrat, quelle qu’en soit la cause, dans ou à partir du Point de Vente, le Franchisé et l’Associé s’interdisent (eux-mêmes, leurs dirigeants de droit ou de fait, l’Associé et/ou leurs conjoints éventuels et/ou leurs ascendants ou descendants) de créer, participer ou s’intéresser, directement ou indirectement, par eux-mêmes ou par personne interposée, à l’exploitation de toute activité concurrente de celle du Réseau, sauf dérogation préalable et écrite donnée par le Franchiseur.</em></p>
<p><em>Le Franchiseur pourra agir par voie de mesures provisionnelles pour faire cesser toute activité illicite concurrente qui serait entreprise par le Franchisé ou l’Associé (eux-mêmes, leurs dirigeants de droit ou de fait, et/ou leurs conjoints éventuels et/ou leurs ascendants ou descendants), en violation de la présente clause ».</em></p>
<p class="dip-intro"><strong><u>2 – Conséquences de la cessation du Contrat</u></strong></p>
<p class="dip-intro">Texte de l’article 15 du Contrat, relatif aux obligations des Parties à la cessation du Contrat :</p>
<p class="dip-intro"><strong><em>« 15 OBLIGATIONS DES PARTIES A LA CESSATION DU CONTRAT</em></strong></p>
<p class="dip-intro"><em>En cas de cessation du Contrat, pour quelque cause que ce soit, il est expressément convenu ce qui suit :</em></p>
<p class="dip-intro"><strong><em>15.1 Cessation de l’usage de la Marque, des droits de propriété intellectuelle et du Savoir-Faire</em></strong></p>
<p><em>Le Franchisé devra cesser immédiatement d’exploiter le Point de Vente sous l’Enseigne, d’utiliser le Savoir-Faire, et de faire référence à la Marque comme aux Droits de Propriété Intellectuelle appartenant au Franchiseur à peine de tous dommages et intérêts. De même, il ne pourra se présenter ou se prévaloir de la qualité de Franchisé ou d’ancien Franchisé du Réseau. </em></p>
<p><em>Il restituera immédiatement la Charte Graphique, la Charte Architecturale, le Manuel Opératoire et/ou les clés d’accès à ces supports ainsi que les supports de formation au Franchiseur.</em></p>
<p><em>Le Franchisé devra par ailleurs supprimer les fichiers informatiques contenant la Charte Graphique, la Charte Architecturale et le Manuel Opératoire et détruire toute version imprimée de la Charte Graphique, la Charte Architecturale et du Manuel Opératoire.</em></p>
<p><em>A ce titre, il cessera l’usage de tous logos, emblèmes, et de tous éléments publicitaires, promotionnels ou de communication reproduisant la Marque ou simplement distinctifs et liés à la franchise. </em></p>
<p><em>Le Franchisé devra, sous un délai de 30 (trente) jours, descendre, à ses frais, l’enseigne et supprimer de sa vitrine tout élément relatif à la Marque dès la cessation des effets du Contrat et cesser l’usage de tout document ou support comportant tout signe distinctif utilisant ou reproduisant la Marque.</em></p>
<p><em>Le Franchisé perd le droit d’utiliser la Marque pour ses lignes téléphoniques et son inscription dans les annuaires.</em></p>
<p><em>Le Franchisé devra cesser immédiatement toute utilisation, de quelque manière et à quelque titre que ce soit, le cas échéant, de l’ensemble des pages Internet du Site Internet, du blog, ou de la page d’un site de Réseau Social, qu’il avait créées pour faire la promotion des Services et Produits sous la Marque à compter de la date de cessation du Contrat.</em></p>
<p><em>Le Franchisé devra notamment faire disparaître de son site comme du site de tout tiers toute référence à la Marque, y compris si celle-ci résulte de techniques de référencement naturel ou est le fait de tiers, le Franchisé se portant fort de l’exécution de la présente clause par les tiers. A ce titre, il devra écrire, par lettre recommandée avec accusé de réception dans un délai de quinze (15) jours aux éditeurs des sites Internet associant la Marque à ses coordonnées en vue d’obtenir, à titre d’obligation de résultat, dans un délai de soixante (60) jours suivant la date de cessation des effets du Contrat, la cessation de l’usage de la Marque par ces tiers, et en justifier à première demande du Franchiseur.</em></p>
<p><em>Le Franchisé devra immédiatement procéder au retrait du Mobilier ainsi que de tous autres éléments dont il serait locataire ou dépositaire.</em></p>
<p><em>Le Franchisé procédera à toute modification complémentaire spécifique du Point de Vente afin de prévenir toute association ou ressemblance avec un Point de Vente sous l’Enseigne du Réseau. Le Franchisé devra cesser, dans un délai de trente (30) jours à compter de la cessation du Contrat, toute exploitation des agencements et du concept architectural tels que définis dans la Charte Architecturale, et devra notamment cesser l’utilisation, sans que cette liste ne soit exhaustive :</em></p>
<ul>
<li><em>Du Mobilier ;</em></li>
<li><em>De la totalité des éléments de PLV et ILV </em></li>
<li><em>Enseigne extérieure et intérieure ; </em></li>
<li><em>La couleur des murs du point de vente</em></li>
<li><em>Les uniformes du personnel</em></li>
<li><em>Les accessoires ( emballages outils personnalisés)</em></li>
</ul>
<p><em>Le Franchisé cessera d’exploiter le Savoir-Faire. Il ne pourra plus utiliser d’élément caractéristique du Savoir-Faire du Franchiseur.</em></p>
<p><em>Dans le cas où le Franchisé n’aurait pas satisfait à l’une des obligations du présent article, le Franchiseur pourra retirer l’aménagement intérieur, ainsi que tous éléments et matériels publicitaires portant la Marque, et tous les éléments dont il est propriétaire et figurant à l’intérieur du Point de Vente, aux frais avancés du Franchisé, sur simple ordonnance de référé rendue par le Président du Tribunal francophone de l’Entreprise de Bruxelles, ou toute autre juridiction compétente. </em></p>
<p class="dip-intro"><strong><em>15.2 Paiement des sommes restant dues au Franchiseur</em></strong></p>
<p><em>Le Franchisé s’acquittera immédiatement auprès du Franchiseur de toutes sommes qu’il pourrait rester lui devoir au titre du Contrat.</em></p>
<p class="dip-intro"><strong><em>15.3 Cessation de l’usage du Logiciel - utilisation des données clients</em></strong></p>
<p><em>En exécution des stipulations de l’article 15.1 ci-dessus, le Franchisé cessera immédiatement toute utilisation du Logiciel et des bases de données gérées par le Logiciel, dès la date de cessation du Contrat, pour quelque cause que ce soit.</em></p>
<p><em>Le Franchisé devra également conserver copie des e-mails de ses clients. Il sera seul responsable de toute sauvegarde à cet effet.</em></p>
<p class="dip-intro"><strong><em>15.4 Rachat du Mobilier et des agencements </em></strong></p>
<p><em>Le Franchiseur aura la faculté, qu’il pourra exercer par Notification, dans les six (6) mois à compter de la cessation des effets du Contrat, quelle qu’en soit la cause (survenance du Terme, résiliation, etc.), d’acheter comptant tout ou partie du Mobilier et des agencements, à leur valeur nette comptable, et à l’euro symbolique si la valeur nette comptable est nulle.</em></p>
<p><em>En outre, dans le cas où le Franchisé souhaiterait céder tout ou partie du Mobilier et des agencements dans les {{ delai_mobilier }} à compter de la cessation des effets du Contrat, il s’engage à le Notifier au Franchiseur préalablement à toute cession, en identifiant précisément le Mobilier, et les agencements concernés. </em></p>
<p><em>Le Franchiseur disposera alors d’un délai d’un (1) mois à compter de la réception de la Notification par le Franchisé de sa volonté de céder tout ou partie du Mobilier et des agencements, pendant laquelle le Franchisé ne pourra procéder à la cession envisagée au profit d’un tiers, pour Notifier au Franchisé s’il souhaite acquérir le Mobilier et les agencements concernés à leur valeur nette comptable à l’euro symbolique si la valeur nette comptable est nulle.</em></p>
<p><em>En l’absence de réponse du Franchiseur dans un délai d’un (1) mois à compter de la Notification par le Franchisé de sa volonté de céder tout ou partie du Mobilier et des agencements ou en cas de réponse négative du Franchiseur, le Franchisé sera libre de procéder à la cession envisagée au profit de tout tiers. </em></p>
<p><em>Le Franchiseur dispose par ailleurs d’un droit de préemption lui permettant d’acquérir, pour lui-même ou pour toute personne physique ou morale qu’il souhaiterait se substituer, tout ou partie du Mobilier, en cas d’ouverture à l’encontre du Franchisé, d’une procédure en réorganisation judiciaire, liquidation ou faillite et dès lors que le Franchisé souhaiterait vendre tout ou partie du Mobilier et des agencements.</em></p>
<p><em>Si le Franchiseur décide d’exercer son droit de préemption, il dispose d’un délai d’un (1) mois à compter de cette Notification pour signer tout acte et faire tout ce qui est nécessaire à l’exercice effectif de la préemption.</em></p>
<p><em>Le droit de préemption est exercé aux conditions particulières de droit et de prix fixées dans le projet de cession ou dans l’ordonnance du juge-commissaire autorisant la cession ou dans le procès-verbal de vente aux enchères après liquidation judiciaire, et Notifié au Franchiseur par le Franchisé.</em></p>
<p><em>Dès lors, toute promesse ou tout acte concernant ce ou ces biens devra comporter mention du droit du Franchiseur et être accepté par la tierce partie sans réserve.</em></p>
<p><em>Le droit de préemption du Franchiseur s’appliquera pendant toute la durée du Contrat ainsi que pendant les deux (2) ans à compter de la cessation des effets du Contrat, quelle qu’en soit la cause.</em></p>
<p><em>Il est expressément convenu que la présente clause vaut promesse de vente au profit du Franchiseur.</em></p>
<p class="dip-intro"><strong><em>15.5 Information de la clientèle</em></strong></p>
<p><em>Les Parties conviennent d’ores et déjà qu’à la date de cessation des effets du Contrat, pour quelque cause que ce soit, le Franchiseur adressera, sous son en-tête, un courrier à l’ensemble des clients et partenaires du Franchisé pour les informer de la cessation des effets du Contrat, lequel courrier sera conforme au modèle figurant dans le Manuel Opératoire ».</em></p>
<h3>F – TERRITOIRE</h3>
<p>Le Territoire correspond à la zone visée en <strong>{{ ref_territoire }}</strong> du Contrat.</p>
<h2>II - INFORMATIONS FINANCIERES - CHARGES ET INVESTISSEMENTS (article X.28, §1er, 2°, k, du Code de droit économique belge)</h2>
<h3>A – CHARGES ET INVESTISSEMENTS DU CANDIDAT FRANCHISE AVANT LE DÉMARRAGE DE L’EXPLOITATION</h3>
<h4>1 – Redevance initiale forfaitaire</h4>
<p class="dip-intro">Article 8.1 du Contrat :</p>
<p><em>« La redevance forfaitaire initiale est un élément incorporel, comportant pour le Franchisé le bénéfice immédiat des efforts et investissements consacrés par le Franchiseur à l’élaboration et au perfectionnement de son Savoir-Faire, et correspond au droit d’ouvrir le Point de Vente pendant la durée des droits nés du Contrat.</em></p>
<p><em>La redevance forfaitaire initiale comprend la formation initiale du Franchisé et du/des Responsable(s) définie à l’article 4.1.1 du Contrat, ainsi que la mise à disposition du garant d’ouverture pendant les six (6) premières semaines de la période de lancement définie à l’article 4.5 du Contrat.</em></p>
<p><em>La redevance forfaitaire initiale, dont le montant est stipulé à l’article 26.1.1 ci-après, est due par le Franchisé du seul fait de son adhésion au Réseau et ce dès la prise d'effet du Contrat.</em></p>
<p><em>La redevance forfaitaire initiale est directement liée à la durée du Contrat. Toutefois, la redevance forfaitaire initiale reste acquise au Franchiseur quel que soit le sort du Contrat, les droits qui sont la contrepartie de la redevance forfaitaire initiale naissant à la seule signature du Contrat pour sa durée, peu important ensuite qu’ils perdurent ou non. En aucun cas, le Franchisé ne pourra en exiger le remboursement.</em></p>
<p><em>En cas de cession du Point de Vente sous quelque forme que ce soit, et notamment en cas de cession de fonds de commerce, ou de transfert de la majorité des actions de la société propriétaire du Point de Vente dans le cadre des articles 10 et 11 du Contrat, il est expressément convenu que le cessionnaire paiera au Franchiseur, la redevance forfaitaire initiale dont le montant est défini à l’article 26.1.2 du Contrat et se verra consentir pour le Point de Vente, dans le cadre de la reprise, le bénéfice d'un nouveau contrat de franchise, aux normes et conditions juridiques applicables à cette date, après discussion de ces conditions entre les Parties, pour une nouvelle durée de neuf (9 ans) ».</em></p>
<p class="dip-intro">Article 26.1 du Contrat :</p>
<p><em>« Le montant de la redevance initiale forfaitaire défini à l’article 8.1 du Contrat est de {{ droit_entree }}. Un acompte de {{ acompte_droit_entree }} de ce montant est payé à la signature du Contrat ; le solde est payé à la prise d’effet du Contrat (article 25) ».</em></p>
<h4>2 - Frais d’agencement et d’ameublement</h4>
<p>Tous les frais d’agencement, d’aménagement et de signalétique du Point de Vente, et d’une manière générale tous les frais liés aux travaux nécessaires pour son ouverture et son exploitation seront engagés et supportés par le Franchisé.</p>
<p>Ces frais sont relatifs à la mise aux normes architecturales et visuelles de l’enseigne du local commercial. Ils sont récapitulés en <strong>Annexe 8</strong>. Les frais présentés le sont sur le fondement de l’expérience du Franchiseur, c’est-à-dire des coûts qu’il a exposés pour l’agencement et l’ameublement de ses pilotes. Ils ne doivent donc aucunement être compris comme ceux que le Franchisé exposera pour son propre projet ni comme des coûts maximums. Le Franchisé, devra, une fois établis les plans d’adaptation du concept architectural du Franchiseur au local d’exploitation qu’il aura trouvé, faire deviser les travaux à effectuer. Il ne pourra connaître qu’à ce moment-là de manière précise le coût des travaux d’agencement de l’ameublement, sous réserve des imprévus de chantier.</p>
<h4>3 – Stock de départ</h4>
<p>{{ stock_depart }}</p>
<h4>4 – Liste des fournitures de démarrage</h4>
<p>Le Franchisé doit disposer, avant tout démarrage de son activité, du matériel et des équipements figurant en <strong>Annexe 8</strong>.</p>
<h4>5 – Communication de lancement</h4>
<p>Le montant de la redevance de communication de lancement prévue à l’article 7.1 du Contrat est de {{ com_lancement }} (article 26.4.1 du Contrat).</p>
<h4>6 – Formation initiale</h4>
<p>Le coût et la durée de la formation initiale définie à l’article 4.1.1 du Contrat sont définis ci-après selon le bénéficiaire de la formation.</p>
<ul>
<li>Formation franchisé (comprise dans le droit d’entrée)</li>
<li>Formation manager (comprise dans le droit d’entrée)</li>
</ul>
<p class="dip-intro">La durée de la formation du Franchisé se répartit comme suit :</p>
<ul>
<li>une formation théorique de {{ formation_theorique }} ;</li>
<li>une formation pratique de {{ formation_pratique }} dans un Point de Vente L’ATELIER BY désigné par le Franchiseur.</li>
</ul>
<p>Le programme de formation et les compétences à acquérir figurent en <strong>Annexe 9</strong>.</p>
<p>La formation continue, comprise dans les redevances, est décrite en <strong>Annexe 17</strong>.</p>
<h4>7 – Garantie Bancaire</h4>
<p>Une garantie bancaire à première demande d’un montant de {{ garantie_bancaire }} fournie par une banque de premier ordre, devra être prise par le Franchisé en vue de garantir l’ensemble des sommes dues par le Franchisé au Franchiseur en application du Contrat.</p>
<h4>8 - Autres dépenses</h4>
<p>Les autres investissements, qui ne sont pas spécifiques à l’Enseigne, pourraient être les suivants, cette liste n’étant pas limitative : apport en capital, frais de constitution de société, achat de parts sociales, achat d'un fonds de commerce, droits d'enregistrement, droit au bail, loyers d'avance, assurances (y compris pour pertes d'exploitation), frais d'embauche de personnel, frais d’installation des utilités (électricité, eau, gaz, téléphone, internet, etc.), honoraires de conseils (expert-comptable, avocat, étude de marché).</p>
<p><strong>Le Candidat reconnaît qu’il lui appartient, en qualité de commerçant indépendant, de définir seul, et avec l’aide de ses propres conseils, l’ensemble des investissements et coûts non spécifiques à l’enseigne et liés au démarrage et/ou à l’exploitation d’une activité commerciale.</strong></p>
<p class="dip-intro"><strong><u>9 – Comptes prévisionnels du Candidat</u></strong></p>
<p>Le Franchiseur s’est tenu à la disposition du Candidat en lui fournissant des ratios de comptes d’exploitation basés sur les remontées d’informations financières d’un ou de plusieurs membres du Réseau ainsi que sur des données historiques des membres du Réseau, soit des données purement factuelles, constituant à ce titre des bases objectives, et dont le Franchisé est informé de la nature et de la qualité.</p>
<p>A ce titre, le Candidat reconnaît que les chiffres d’affaires qui pourront lui être communiqués par le Franchiseur ne constituent que des historiques des chiffres d’affaires des différents membres du Réseau et non des prévisions de chiffres d’affaires, dont le Candidat devra apprécier la pertinence par rapport à son projet. Les résultats passés des autres membres du Réseau ne peuvent en aucun cas préjuger des performances du Franchisé.</p>
<p>Le Candidat reconnaît expressément que les résultats passés des membres du Réseau ne peuvent en aucune manière constituer une promesse de chiffres d’affaires à venir dans la diffusion des Produits et des Services et que les coûts de production peuvent varier d’un pays à l’autre.</p>
<p>Le Candidat reconnaît donc être parfaitement informé du fait que les données présentées dans le présent DIP sont basées sur des marchés dont les caractéristiques sont différentes de celles du marché belge, notamment en termes de coûts de production.</p>
<p>Le Candidat reconnaît expressément que les résultats passés des membres du Réseau ne peuvent en aucune manière constituer une promesse de chiffres d’affaires à venir dans la diffusion des Produits et des Services.</p>
<p>Le Candidat reconnaît ainsi expressément que le Franchiseur ne lui fait aucune promesse ou garantie, de quelque manière que ce soit, quant à la réalisation d’un volume de chiffre d’affaires, un volume de vente des Prestations ni quant au résultat d’exploitation du Point de Vente. Le Candidat déclare d’ailleurs qu’il ne contracte pas en raison d’une espérance de chiffre d’affaires, de marge ou de rentabilité.</p>
<p>Le Franchiseur rappelle au Candidat qu’il convient d’être le plus prudent possible dans la construction des hypothèses de chiffre d’affaires et de marge, et de ne pas sous-estimer les charges liées à l’exploitation de son activité. A ce titre, le Candidat reconnaît qu’il lui appartient de faire procéder à toute étude financière préalable en fonction des caractéristiques de sa zone de chalandise (prix de l’immobilier, flux de chalands, nombre d’employés, etc.).</p>
<p>Ainsi, les comptes de résultat et bilan prévisionnels sont élaborés par le seul Candidat en collaboration avec son expert-comptable, qui opérera seul la recherche et la sélection des données sectorielles propres à construire les comptes prévisionnels du Franchisé, eu égard aux moyens et engagements du futur Franchisé, et à l’analyse qu’il pourra effectuer de sa zone de chalandise, sans que le Franchiseur n’intervienne d’aucune manière dans cette élaboration et dans la détermination du chiffre d’affaires prévisionnel du futur Franchisé ni n’intervienne dans l’appréciation de leur caractère raisonnable.</p>
<p>Pour l’aider dans ce travail, le Franchiseur remet en <strong>Annexe 11</strong> une trame budgétaire sur cinq ans qui applique au chiffre d’affaires les ratios moyens du référentiel du Réseau, en pourcentage du chiffre d’affaires. Les montants qui y figurent sont des hypothèses de calcul et non des prévisions : ils ne dispensent pas le Candidat et son expert-comptable d’établir leurs propres comptes prévisionnels.</p>
<p>Le Candidat peut solliciter des aides publiques à la création ou au financement de son entreprise. Une liste indicative des aides et des organismes à consulter figure en <strong>Annexe 12</strong> ; leurs conditions et leurs montants sont à vérifier auprès de chaque organisme au moment de la demande.</p>
<p>Les limites du business plan proposé par le Franchiseur et ses recommandations sur le financement du projet (leasing, fonds de roulement, ligne de crédit) figurent en <strong>Annexe 17</strong>.</p>
<p>En tout état de cause, le Candidat reconnaît qu’il a établi ou établira ses propres situations et comptes d’exploitation prévisionnels, sous sa seule responsabilité, à partir de sa connaissance personnelle des données.</p>
<p>En aucun cas le Franchiseur ne pourra être tenu pour responsable des écarts entre les comptes de résultat réels et les comptes de résultats prévisionnels, que le Franchisé est réputé avoir réalisé attentivement, assisté de ses conseils.</p>
<p><strong>L’attention du Candidat est attirée sur le fait que les charges d’exploitation varient en fonction des caractéristiques spécifiques de chaque zone de chalandise, notamment s’agissant du coût de l’immobilier, des flux de chalands des caractéristiques de la population, cette liste n’étant pas limitative, mais également en fonction du local qu’il aura trouvé pour y exploiter le Point de Vente (travaux de mise en état du local, frais d’installation des utilités, etc.).</strong></p>
<p><strong>Les ratios d’exploitation seront donc susceptibles de varier lors de l’exploitation du Point de Vente, selon les charges d’exploitation spécifiques à sa zone de chalandise.</strong></p>
<h3>B - CHARGES ET INVESTISSEMENTS LIÉS AU CONTRAT DE FRANCHISE AU COURS DE L'EXÉCUTION DU CONTRAT (art. X.28, §1er, 1°, d, du CDE)</h3>
<table><thead><tr><td><strong>DESTINATION</strong></td><td><strong>MONTANT EN EUROS HT</strong></td></tr></thead><tr><td>Redevance mensuelle</td><td>Le montant des redevances mensuelles prévues à l’article 8.2 est de :<br>• redevance de marque (article 8.2.1) : {{ redevance_marque }} ;<br>• redevance d’assistance (article 8.2.2) : {{ redevance_assistance }} ;<br>• redevance marketing (article 8.2.3) : {{ redevance_marketing }} ;<br>• système de caisse, webshop et annexes (article 8.2.4) : {{ redevance_caisse }} ;<br>• monnayeur CashDro, obligatoire (article 8.2.5) : {{ redevance_cashdro }} ;</td></tr><tr><td>Communication Locale</td><td>Le montant du budget que le Franchisé s’engage à consacrer à sa communication locale prévue à l’article 7.2 du Contrat est de 1% (un pour cent) du Chiffre d’affaires mensuel de l’ensemble des Point de Ventes exploités sur le Territoire du Franchisé au titre du mois considéré.</td></tr><tr><td>Communication numérique et nationale</td><td>Le montant de la redevance de communication numérique et nationale prévue à l’article 7.3 du Contrat est de {{ com_numerique }}.</td></tr></table>
<p>Pendant l’exécution du Contrat, le Franchisé sera en outre tenu de respecter en tous temps la Charte Architecturale et la Charte Graphique ainsi que tous les autres éléments qui sont susceptibles d’évoluer. Les adaptations et évolutions requises peuvent nécessiter des investissements inhérents au Contrat.</p>
<p>Le Franchisé sera en outre tenu de procéder à des travaux de mise au concept du Point de Vente, dès lors que les prescriptions architecturales du Franchiseur auraient évolué.</p>
<p class="dip-intro">Le Franchiseur pourra exiger du Franchisé qu’il procède à des travaux de mise au concept du Point de Vente, dès lors que les prescriptions architecturales du Franchiseur auraient évolué. Ces travaux devront être réalisés dans un délai de six (6) mois à compter de la demande adressée par le Franchiseur. Il ne pourra toutefois pas imposer au Franchisé des travaux dont le coût serait d’un montant supérieur au montant des travaux réalisés pour l’agencement initial du Point de Vente, amortis à la date de Notification par le Franchiseur de la demande d’exercice du présent article, pour les travaux de gros, second œuvre, d’agencement et de mise aux normes. Cette somme sera réévaluée annuellement, à la date anniversaire du Contrat, en fonction de l’indice du coût de la construction (ICC) tel que publié par l’ABEX, en application de la formule suivante :</p>
<p style="text-align:center">C1 = <u>C0 xICC1</u></p>
<p style="text-align:center">ICC0</p>
<p>C1 = coût révisé</p>
<p>C0 = coût d’origine, fixé au présent article</p>
<p>ICC0 = dernier indice ABEX publié à la date de la précédente révision ou indice d’origine (dernier indice publié à la date de signature du Contrat)</p>
<p>ICC1 = dernier indice ICC publié à la date de la révision.</p>
<h3>C - AMORTISSEMENTS DES CHARGES ET INVESTISSEMENTS</h3>
<p>Le Franchiseur met à la disposition du Candidat une estimation des amortissements des principales charges et principaux investissements que le Franchisé pourra être amené à réaliser dans le cadre du Contrat. Ces estimations sont fournies à titre indicatif et ne sont pas contraignantes pour le Franchisé qui reste seul responsable des décisions qu’il souhaite prendre à cet égard, sous réserve des dispositions du droit belge auxquelles le Franchisé s’engage à se conformer.</p>
<p>Annexe : Business plan</p>
<h3>D - SORT DES CHARGES ET INVESTISSEMENTS AU TERME DU CONTRAT DE FRANCHISE (art. X.28, §1er, 1°, g, et 2°, k, du CDE)</h3>
<p>Les investissements réalisés demeurent la propriété du Franchisé, à l’exception, en application de l’article 15 du Contrat, reproduit ci-après et relatif aux obligations des Parties à la cessation du Contrat, de tous les éléments distinctifs liés au concept L’ATELIER BY.</p>
<p class="dip-intro">Le Franchisé devra en particulier :</p>
<ul>
<li>cesser immédiatement d’exploiter le Point de Vente sous l’Enseigne, d’utiliser le Savoir-Faire, et de faire référence à la Marque comme aux Droits de Propriété Intellectuelle appartenant au Franchiseur à peine de tous dommages et intérêts ;</li>
<li>ne pas se présenter ou se prévaloir de la qualité de Franchisé ou d’ancien Franchisé du Réseau ;</li>
<li>restituer immédiatement la Charte Graphique, la Charte Architecturale, le Manuel Opératoire et/ou les clés d’accès à ces supports ainsi que les supports de formation au Franchiseur ;</li>
<li>supprimer les fichiers informatiques contenant la Charte Graphique, la Charte Architecturale et le Manuel Opératoire et détruire toute version imprimée de la Charte Graphique, la Charte Architecturale et du Manuel Opératoire ;</li>
<li>cesser l’usage de tous logos, emblèmes, et de tous éléments publicitaires, promotionnels ou de communication reproduisant la Marque ou simplement distinctifs et liés à la franchise ;</li>
<li>sous un délai de 30 (trente) jours, descendre, à ses frais, l’enseigne et supprimer de sa vitrine tout élément relatif à la Marque dès la cessation des effets du Contrat et cesser l’usage de tout document ou support comportant tout signe distinctif utilisant ou reproduisant la Marque ;</li>
<li>cesser d’utiliser la Marque pour ses lignes téléphoniques et son inscription dans les annuaires ;</li>
<li>cesser immédiatement toute utilisation, de quelque manière et à quelque titre que ce soit, le cas échéant, de l’ensemble des pages Internet du Site Internet, du blog, ou de la page d’un site de Réseau Social, qu’il avait créées pour faire la promotion des Services et Produits sous la Marque à compter de la date de cessation du Contrat ;</li>
<li>faire disparaître de son site comme du site de tout tiers toute référence à la Marque, y compris si celle-ci résulte de techniques de référencement naturel ou est le fait de tiers, le Franchisé se portant fort de l’exécution de la présente clause par les tiers. A ce titre, il devra écrire, par lettre recommandée avec accusé de réception dans un délai de quinze (15) jours aux éditeurs des sites Internet associant la Marque à ses coordonnées en vue d’obtenir, à titre d’obligation de résultat, dans un délai de soixante (60) jours suivant la date de cessation des effets du Contrat, la cessation de l’usage de la Marque par ces tiers, et en justifier à première demande du Franchiseur ;</li>
<li>procéder au retrait du Mobilier ainsi que de tous autres éléments dont il serait locataire ou dépositaire ;</li>
<li>procéder à toute modification complémentaire spécifique du Point de Vente afin de prévenir toute association ou ressemblance avec un Point de Vente sous l’Enseigne du Réseau ;</li>
<li>cesser, dans un délai de trente (30) jours à compter de la cessation du Contrat, toute exploitation des agencements et du concept architectural tels que définis dans la Charte Architecturale, et devra notamment cesser l’utilisation, sans que cette liste ne soit exhaustive :</li>
<li>Du Mobilier ;</li>
<li>De la totalité des éléments de PLV et ILV</li>
<li>Enseigne extérieure et intérieure ;</li>
<li>Store et lambrequin extérieur ;</li>
<li>Fresque sur pan béton ;</li>
<li>Logo lumineux ;</li>
<li>Logo au sol.</li>
<li>cesser d’exploiter le Savoir-Faire ;</li>
<li>ne plus utiliser les Recettes, la Carte et plus généralement tout autre élément caractéristique du Savoir-Faire du Franchiseur.</li>
<li>s’acquitter immédiatement auprès du Franchiseur de toutes sommes lui restant dues.</li>
<li>cesser immédiatement toute utilisation du Logiciel et des bases de données gérées par le Logiciel, dès la date de cessation du Contrat, pour quelque cause que ce soit ;</li>
<li>conserver copie des e-mails de ses clients ;</li>
<li>dans le cas où le Franchisé souhaiterait céder tout ou partie du Mobilier et des agencements dans les {{ delai_mobilier }} à compter de la cessation des effets du Contrat, le Notifier au Franchiseur préalablement à toute cession, en identifiant précisément le Mobilier, et les agencements concernés ;</li>
</ul>
<h3>E – RÉMUNÉRATION DIRECTE ET MODE DE CALCUL DE LA RÉMUNÉRATION INDIRECTE DU FRANCHISEUR</h3>
<p class="dip-intro"><strong>1- Au démarrage de l’exploitation</strong></p>
<table><thead><tr><td><strong>DESTINATION</strong></td><td><strong>MONTANT EN EUROS HT</strong></td></tr></thead><tr><td>Droit d’entrée</td><td>• {{ droit_entree }} ;<br>• dont un acompte de {{ acompte_droit_entree }} payé à la signature du Contrat, le solde à sa prise d’effet (article 25 du Contrat) ;</td></tr></table>
<p class="dip-intro"><strong>2 - Pendant l’exécution du Contrat</strong></p>
<table><thead><tr><td><strong>DESTINATION</strong></td><td><strong>MONTANT EN EUROS HT</strong></td></tr></thead><tr><td>Redevance mensuelle</td><td>Le montant des redevances mensuelles prévues à l’article 8.2 est de :<br>• redevance de marque (article 8.2.1) : {{ redevance_marque }} ;<br>• redevance d’assistance (article 8.2.2) : {{ redevance_assistance }} ;<br>• redevance marketing (article 8.2.3) : {{ redevance_marketing }} ;<br>• système de caisse, webshop et annexes (article 8.2.4) : {{ redevance_caisse }} ;<br>• monnayeur CashDro, obligatoire (article 8.2.5) : {{ redevance_cashdro }} ;</td></tr><tr><td>Communication locale</td><td>Le montant du budget que le Franchisé s’engage à consacrer à sa communication locale prévue à l’article 7.2 du Contrat est de 1% (un pour cent) du Chiffre d’affaires mensuel de l’ensemble du Point de Ventes exploités sur le Territoire du Franchisé au titre du mois considéré.</td></tr><tr><td>Communication numérique et nationale</td><td>Le montant de la redevance de communication numérique prévue à l’article 7.3 du Contrat est de {{ com_numerique }}.</td></tr><tr><td>Marge sur les produits acquis en vertu de l’article 6.2.1 relatif à l’obligation d’approvisionnement</td><td></td></tr></table>
<p>Ce que comprennent le droit d’entrée et les redevances, et ce qu’ils ne comprennent pas, est précisé en <strong>Annexe 17</strong>.</p>
<p>Le Franchiseur peut recevoir du ou des fournisseur(s) référencé(s) une ou des commission(s) de courtage, du fait de la mise en relation du Franchisé avec le(s) fournisseur(s) référencé(s) réalisée et des ventes conclues successivement (article 6.3 du Contrat). Ces commissions consistent en un pourcentage du chiffre d’affaires réalisé par le fournisseur avec les franchisés du Réseau.</p>
<h2>III - INFORMATIONS COMPLEMENTAIRES</h2>
<p class="dip-intro"><strong><u>1 – Accès aux documents formalisant le Savoir-Faire et appréciation de ceux-ci</u></strong></p>
<p>Le Candidat a pu ou aura accès, pendant la phase précontractuelle, au Manuel opératoire.</p>
<p>A cette occasion, il a pu ou pourra prendre connaissance du contenu du Savoir-Faire, lui permettant ainsi d’en apprécier la substance et de constater que seule la signature du Contrat lui permettrait d’accéder immédiatement aux connaissances décrites dans le Manuel Opératoire.</p>
<p class="dip-intro"><strong><u>2 – Visites de Points de Vente et questionnement des membres du réseau</u></strong></p>
<p>La liste de points de vente du Réseau étant communiquée au Candidat, ce dernier est expressément informé par le Franchiseur qu’il a la possibilité d’interroger les membres du Réseau sur l’exploitation de leur Point de Vente, leurs résultats et le cas échéant sur les problèmes existants.</p>
<p>Par ailleurs, il a été ou il sera proposé au Candidat de rendre visite à un ou plusieurs membres du Réseau, lui permettant à cette occasion de prendre connaissance de la Marque, de la mise en œuvre du Savoir-Faire, des Produits, des Services, de la Charte Architecturale et de la Charte Graphique, et interroger le responsable et le personnel sur le fonctionnement quotidien de celui-ci, lui permettant ainsi de recueillir les informations utiles à l’expression de son consentement plein, entier et éclairé au Contrat.</p>
<p>Ces visites ont permis ou permettront au Candidat d’appréhender très pratiquement l’efficacité de la mise en œuvre du Savoir-Faire, de constater son utilité opérationnelle pour l’exploitation d’un Point de Vente sous l’Enseigne et de prendre conscience de l’avantage qu’ils auraient à l’exploiter.</p>
<p>Pendant la période de réflexion qu’impose le DIP et avant la signature du contrat définitif, le Candidat franchisé s’engage à travailler 3 jours complets consécutifs dans la maison mère de Corbais afin de prendre conscience du type de tâches, de responsabilités et de contraintes qu’engendre le métier de franchisé.</p>
<p class="dip-intro"><strong><u>3 - Accès aux autres documents du Réseau</u></strong></p>
<p>Le Candidat a pu ou aura également accès, pendant la phase précontractuelle, à la Charte Architecturale et à la Charte Graphique.</p>
<p>A cette occasion, il a pu ou pourra prendre connaissance de l’ensemble des normes et caractéristiques graphiques du Réseau permettant l’identification visuelle de la Marque, du Point de Vente et de tout site Internet relatif aux Produits, aux Services et/ou à la Marque.</p>
<p class="dip-intro"><strong><u>4 - Recherche du local en vue de l’exploitation du Point de Vente</u></strong></p>
<p>Le Franchiseur a indiqué ou indiquera au Candidat les spécificités du local compatibles avec le Savoir-Faire et le maintien de l’image de la Marque, que ce soit en termes de typologie d’emplacement ou de caractéristiques techniques d’emplacement.</p>
<p>Le cadre de bail commercial du Réseau (les clauses que le bailleur signe dans le bail et les permis à vérifier avant de s’engager), les notions obligatoires du bail commercial en Belgique et un exemple de bail figurent en <strong>Annexe 10</strong>. Tout bail d’un Point de Vente respecte ce cadre et est validé par le Franchiseur avant sa signature ; il est joint au Contrat lors de la signature de celui-ci. Sans bail conforme, le Contrat n’est pas conclu.</p>
<p><strong>L’attention du Candidat est attiré sur le fait que cette indication ne saurait être comprise comme impliquant un conseil que le Franchiseur devrait au Candidat au regard du choix du local, pas plus qu’une validation des qualités de celui-ci et notamment du flux de chalands, du taux de captation de ces chalands, de la visibilité du local, de la vitrine ou de l’enseigne, de son adéquation au commerce envisagé ou de chiffres qui pourraient y être réalisés, ce que reconnaît et accepte expressément le Candidat.</strong></p>
<p><strong>Le Candidat a approuvé le choix du local pour l’implantation du Point de Vente et assume en conséquence seul les risques afférents à son choix, ce qu’il reconnaît et accepte sans réserve.</strong></p>
<p><strong>Le Candidat déclare s’être renseigné sur les travaux de ville en cours ou envisagés pouvant affecter à terme l’exploitation du Point de Vente.</strong></p>
<p><strong>Il s’engage à vérifier disposer des droits suffisants pour exploiter le local sous l’enseigne pour y fournir les prestations au titre du Contrat, de même qu’il vérifiera disposer d’un local régulièrement affecté et dont les caractéristiques permettent d’obtenir les autorisations administratives requises pour mettre le local en conformité selon les normes du Franchiseur.</strong></p>
<p class="dip-intro"><strong><u>5 – Contrôles du Point de Vente</u></strong></p>
<p>Le rythme des contrôles du Point de Vente (autocontrôle quotidien, visites du consultant et de la Marque, client mystère, visites surprises) figure en <strong>Annexe 18</strong>.</p>
<h2>CONCLUSION</h2>
<p>Il est rappelé qu’en tout état de cause, le Franchiseur n’est pas engagé par la signature des présentes, de sorte qu’il ne s’engage pas à signer un contrat de franchise avec le Candidat.</p>
<p>Le document pré contractuel ne peut être conçu, à l’endroit du Franchiseur que comme un élément de pourparlers. Il constitue seulement un document d’information prescrit par la loi, et dont la remise, au moins un mois avant la signature du Contrat, est obligatoire (article X.27 du Code de droit économique).</p>
<p>Sa délivrance ne constitue pas une offre de contracter qui l’engagerait ensuite à signer un contrat avec le Candidat. Sa remise ne présume ainsi nullement du consentement du Franchiseur au contrat, lequel ne saurait être considéré comme ayant été donné à ce jour, ce que reconnaît le Candidat.</p>
<p>Le Franchiseur, se tient à la disposition du Franchisé, commerçant indépendant, si celui-ci l’estimait nécessaire, pour lui fournir les informations, dans le mois qui suit la date des présentes, et avant la signature du contrat, que le candidat demanderait pour éclairer et parfaire son consentement au Contrat proposé au Candidat.</p>
<p class="dip-intro"><strong><u>IV - LISTE DES ANNEXES </u></strong></p>
<p><strong>ANNEXE 0</strong> : PRÉSENTATION DU PROJET</p>
<p><strong>ANNEXE 1</strong> : TERRITOIRE CONCÉDÉ (ZONE DE CHALANDISE)</p>
<p><strong>ANNEXE 2</strong> : CERTIFICATS D’ENREGISTREMENT DE LA MARQUE</p>
<p><strong>ANNEXE 3</strong> : ETAT GENERAL DU MARCHÉ ET PERSPECTIVES DE DÉVELOPPEMENT</p>
<p><strong>ANNEXE 4</strong> : ETAT DU MARCHÉ LOCAL ET SES PERSPECTIVES DE DÉVELOPPEMENT</p>
<p><strong>ANNEXE 5</strong> : BILANS ET COMPTES DE RÉSULTAT DE L’ATELIER BY</p>
<p><strong>ANNEXE 6</strong> : LISTE DES ENTREPRISES APPARTENANT AU RÉSEAU</p>
<p><strong>ANNEXE 7</strong> : PROJET DE CONTRAT DE FRANCHISE</p>
<p><strong>ANNEXE 8</strong> : LISTE DES FRAIS D'AMÉNAGEMENT ET AMEUBLEMENT</p>
<p><strong>ANNEXE 9</strong> : PROGRAMME DE FORMATION ET COMPÉTENCES À ACQUÉRIR</p>
<p><strong>ANNEXE 10</strong> : CADRE DE BAIL COMMERCIAL ET EXEMPLE DE BAIL</p>
<p><strong>ANNEXE 11</strong> : BUDGET INDICATIF SUR CINQ ANS</p>
<p><strong>ANNEXE 12</strong> : RECHERCHE DE SUBSIDES ET D’AIDES PUBLIQUES</p>
<p><strong>ANNEXE 13</strong> : ACCUSÉ DE RÉCEPTION DU DIP</p>
<p><strong>ANNEXE 14</strong> : ÉTUDE DE MARCHÉ CERTIFIÉE (JOINTE AU CONTRAT DE FRANCHISE LORS DE SA SIGNATURE)</p>
<p><strong>ANNEXE 15</strong> : DÉCLARATION D’APPORT PERSONNEL (JOINTE AU CONTRAT DE FRANCHISE LORS DE SA SIGNATURE)</p>
<p><strong>ANNEXE 16</strong> : MODÈLE DE PRATIQUE COMPTABLE (REMIS À LA SIGNATURE DU CONTRAT DE FRANCHISE)</p>
<p><strong>ANNEXE 17</strong> : CE QUE COMPRENNENT LE DROIT D’ENTRÉE ET LES REDEVANCES</p>
<p><strong>ANNEXE 18</strong> : GRILLE DES CONTRÔLES DU POINT DE VENTE</p>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Candidat</th></tr><tr><td></td><td></td></tr></table></div>
DIPHTML,
    ],
    [
        'code' => 'dip-annexe-0',
        'n' => 0,
        'nom' => 'DIP · Annexe 0 — Présentation du projet',
        'desc' => 'Le projet proposé au Candidat, lu sur la fiche de l’emplacement à la génération : le point de vente en bref (statut, surface, CA cible à maturité, investissement, ouverture visée, zone de chalandise), les visualisations extérieure et intérieure, la situation et le plan d’implantation.',
        'vars' => [['key' => 'zone', 'label' => 'Lieu d\'exploitation souhaité', 'source' => 'candidate.zone', 'required' => true, 'defaultValue' => '']],
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>ANNEXE 0 : PRÉSENTATION DU PROJET</h1>
<p>Les pages qui suivent présentent le projet proposé au Candidat ({{ zone }}) : le point de vente en bref, les visualisations extérieure et intérieure, sa situation et le plan d’implantation. Elles sont communiquées à titre indicatif et ne constituent pas un engagement sur l’aménagement définitif du Point de Vente.</p>
<section data-presentation="magasin"></section>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Candidat</th></tr><tr><td></td><td></td></tr></table></div>
DIPHTML,
    ],
    [
        'code' => 'dip-annexe-1',
        'n' => 1,
        'nom' => 'DIP · Annexe 1 — Territoire concédé',
        'vars' => [['key' => 'territoire', 'label' => 'Territoire concédé', 'source' => 'manual', 'required' => true, 'defaultValue' => 'L’emplacement exacte n’étant pas encore défini avec précision, le territoire sera défini à la signature du contrat']],
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>ANNEXE 1 : TERRITOIRE CONCÉDÉ (ZONE DE CHALANDISE)</h1>
<p>{{ territoire }}</p>
<div data-carte="zone"></div>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Candidat</th></tr><tr><td></td><td></td></tr></table></div>
DIPHTML,
    ],
    [
        'code' => 'dip-annexe-2',
        'n' => 2,
        'nom' => 'DIP · Annexe 2 — Certificats d’enregistrement de la marque',
        'vars' => [],
        'piece' => true,
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>ANNEXE 2 : CERTIFICATS D’ENREGISTREMENT DE LA MARQUE</h1>
<p>Voir pièce(s) jointe(s).</p>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Candidat</th></tr><tr><td></td><td></td></tr></table></div>
DIPHTML,
    ],
    [
        'code' => 'dip-annexe-3',
        'n' => 3,
        'nom' => 'DIP · Annexe 3 — État général du marché',
        'vars' => [],
        'piece' => true,
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>ANNEXE 3 : ETAT GENERAL DU MARCHÉ ET PERSPECTIVES DE DÉVELOPPEMENT</h1>
<p>Une étude de marché globale a été établie sur base de la région dans laquelle la zone de chalandise précise sera établie à la signature du contrat. Elle donne un aperçu général qui devra être prévu dans ce contrat.</p>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Candidat</th></tr><tr><td></td><td></td></tr></table></div>
DIPHTML,
    ],
    [
        'code' => 'dip-annexe-4',
        'n' => 4,
        'nom' => 'DIP · Annexe 4 — État du marché local',
        'vars' => [],
        'etude' => 'pre',
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>ANNEXE 4 : ETAT DU MARCHÉ LOCAL ET SES PERSPECTIVES DE DÉVELOPPEMENT</h1>
<p>La pré-étude de marché établie pour l’emplacement proposé est annexée au présent DIP. Elle présente l’état du marché local et ses perspectives de développement au sens de l’article X.28 du Code de droit économique. L’étude de marché certifiée sera jointe au contrat de franchise lors de sa signature.</p>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Candidat</th></tr><tr><td></td><td></td></tr></table></div>
DIPHTML,
    ],
    [
        'code' => 'dip-annexe-5',
        'n' => 5,
        'nom' => 'DIP · Annexe 5 — Bilans et comptes de résultat',
        'vars' => [],
        'piece' => true,
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>ANNEXE 5 : BILANS ET COMPTES DE RÉSULTAT DE L’ATELIER BY</h1>
<p>Voir pièce(s) jointe(s).</p>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Candidat</th></tr><tr><td></td><td></td></tr></table></div>
DIPHTML,
    ],
    [
        'code' => 'dip-annexe-6',
        'n' => 6,
        'nom' => 'DIP · Annexe 6 — Entreprises du réseau',
        'vars' => [],
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>ANNEXE 6 : LISTE DES ENTREPRISES APPARTENANT AU RÉSEAU</h1>
<h2>Les points de vente du réseau</h2>
<section data-reseau="annexe"></section>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Candidat</th></tr><tr><td></td><td></td></tr></table></div>
DIPHTML,
    ],
    [
        'code' => 'dip-annexe-7',
        'n' => 7,
        'nom' => 'Contrat de franchise',
        'type' => 'contrat',
        'desc' => 'Le contrat de franchise. Joint au DIP comme annexe 7 (« Projet de contrat »), généré seul à l’étape Signature.',
        'vars' => [['key' => 'marque_office', 'label' => 'Marque — office d’enregistrement (ex. l’Office de l’Union européenne pour la propriété intellectuelle (EUIPO))', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'marque_titulaire', 'label' => 'Marque — titulaire de l’enregistrement (ex. la srl ASIMA)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'marque_date', 'label' => 'Marque — date d’enregistrement (ex. 12 mars 2023)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'marque_numero', 'label' => 'Marque — numéro d’enregistrement (l’ancien texte disait « 020230282ATELIERBY » : à vérifier sur le certificat)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'marque_classes', 'label' => 'Marque — classes de Nice (ex. 30, 35 et 43)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'nom_domaine', 'label' => 'Nom de domaine de la marque (ex. atelierby.be)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'formation_cessionnaire', 'label' => 'Formation initiale du cessionnaire (durée, art. 26.3.1 C)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'indexation_debut', 'label' => 'Indexation — date de la première actualisation (art. 26.5, ex. 1er janvier 2028)', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'indexation_indice', 'label' => 'Indexation — mois de l’indice de référence (art. 26.5, ex. décembre 2026)', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'naissance', 'label' => 'Date et lieu de naissance (ex. né le 2 octobre 1992 à Namur)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'adresse_domicile', 'label' => 'Adresse du domicile', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'franchise_statut', 'label' => 'Société du franchisé', 'source' => 'manual', 'required' => true, 'defaultValue' => 'en formation'], ['key' => 'franchise_denomination', 'label' => 'Société du franchisé — dénomination', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'franchise_forme', 'label' => 'Société du franchisé — forme', 'source' => 'manual', 'required' => false, 'defaultValue' => 'société à responsabilité limitée'], ['key' => 'franchise_capital', 'label' => 'Société du franchisé — capital (ex. 5.000 €)', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-] €'], ['key' => 'franchise_bce', 'label' => 'Société du franchisé — n° BCE', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'franchise_siege', 'label' => 'Société du franchisé — siège social', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'franchise_representant', 'label' => 'Société du franchisé — représentant et qualité (ex. Monsieur Jean Dupont, en sa qualité de gérant)', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'fiduciaire_nom', 'label' => 'Fiduciaire du franchisé — nom du bureau', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'comptable_nom', 'label' => 'Comptable du franchisé — prénom et nom', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'comptable_contact', 'label' => 'Comptable du franchisé — téléphone et e-mail', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'apport_montant', 'label' => 'Apport réel déclaré — montant total (ex. 40.000 € (quarante mille euros))', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'apport_detail', 'label' => 'Apport réel déclaré — composition et origine (ex. épargne personnelle 30.000 €, donation familiale 10.000 €)', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'apport_compte', 'label' => 'Apport réel déclaré — établissement où les fonds sont déposés', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'associe', 'label' => 'Associé — civilité, prénom et nom (en général le candidat)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'nationalite', 'label' => 'Nationalité', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'situation_matrimoniale', 'label' => 'Situation matrimoniale', 'source' => 'manual', 'required' => false, 'defaultValue' => '[situation matrimoniale]'], ['key' => 'associe_parts', 'label' => 'Parts de l’Associé, art. 22', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-] actions du Franchisé, numérotées de [-] à [-], d’une valeur nominale de [-] euros chacune, représentant [-] % ([-] pour cent)'], ['key' => 'pdv_adresse', 'label' => 'Point de vente — adresse, art. 23', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'pdv_surface', 'label' => 'Point de vente — superficie totale (m²)', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'pdv_surface_vente', 'label' => 'Point de vente — surface de vente (m²)', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'date_contrat', 'label' => 'Date du contrat', 'source' => 'system.today', 'required' => true, 'defaultValue' => ''], ['key' => 'date_signature_dip', 'label' => 'Date de signature du DIP (art. II.2.2 et 28)', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'dip_numero', 'label' => 'Numéro du DIP (ex. DIP-2026-1031-JD)', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'date_effet', 'label' => 'Date d’effet du contrat, art. 25', 'source' => 'manual', 'required' => false, 'defaultValue' => '____________'], ['key' => 'droit_entree', 'label' => 'Droit d\'entrée (redevance initiale, en toutes lettres)', 'source' => 'manual', 'required' => true, 'defaultValue' => '15.000 € HT (quinze mille euros hors taxes)'], ['key' => 'acompte_droit_entree', 'label' => 'Acompte sur le droit d’entrée, payé à la signature du contrat', 'source' => 'manual', 'required' => true, 'defaultValue' => '50 % (cinquante pour cent)'], ['key' => 'com_lancement', 'label' => 'Communication de lancement, art. 7.1 / 26.4.1 (ex. 2.000 € HT (deux mille euros hors taxes))', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'garantie_bancaire', 'label' => 'Garantie bancaire, art. 8.3.4 / 27 (ex. 40.000 € (quarante mille euros))', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'formation_theorique', 'label' => 'Formation théorique — durée et lieu (ex. minimum 5 (cinq) jours au siège social du Franchiseur)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'formation_pratique', 'label' => 'Formation pratique — durée (ex. minimum 10 (dix) jours)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'redevance_marque', 'label' => 'Redevance de marque, art. 8.2.1 / 26.2.1', 'source' => 'manual', 'required' => true, 'defaultValue' => '2 % (deux pour cent) du Chiffre d’Affaires mensuel du Franchisé au titre du mois considéré'], ['key' => 'redevance_assistance', 'label' => 'Redevance d’assistance (comprend la formation continue), art. 8.2.2 / 26.2.2', 'source' => 'manual', 'required' => true, 'defaultValue' => '2 % (deux pour cent) du Chiffre d’Affaires mensuel du Franchisé au titre du mois considéré'], ['key' => 'redevance_marketing', 'label' => 'Redevance marketing (publicité nationale), art. 8.2.3 / 26.2.3', 'source' => 'manual', 'required' => true, 'defaultValue' => '2,5 % (deux et demi pour cent) du Chiffre d’Affaires mensuel du Franchisé au titre du mois considéré'], ['key' => 'redevance_caisse', 'label' => 'Système de caisse, webshop et annexes, art. 8.2.4 / 26.2.4', 'source' => 'manual', 'required' => true, 'defaultValue' => '350 € HT (trois cent cinquante euros hors taxes) par mois'], ['key' => 'redevance_cashdro', 'label' => 'Monnayeur CashDro (obligatoire), art. 8.2.5 / 26.2.5', 'source' => 'manual', 'required' => true, 'defaultValue' => '150 € HT (cent cinquante euros hors taxes) par mois'], ['key' => 'com_numerique', 'label' => 'Communication numérique, art. 7.3 / 26.4.3 (ex. 500 € HT par mois par Point de Vente)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'delai_mobilier', 'label' => 'Revente du mobilier après la fin du contrat, art. 15.4 (ex. six (6) mois)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'ref_territoire', 'label' => 'Annexe qui définit le territoire', 'source' => 'manual', 'required' => true, 'defaultValue' => 'l’annexe 1 « Territoire concédé »'], ['key' => 'droit_entree_cession', 'label' => 'Droit d\'entrée en cas de cession (art. 26.1.2)', 'source' => 'manual', 'required' => true, 'defaultValue' => '15.000 € HT (quinze mille euros hors taxes)'], ['key' => 'territoire', 'label' => 'Territoire concédé', 'source' => 'manual', 'required' => true, 'defaultValue' => 'L’emplacement exacte n’étant pas encore défini avec précision, le territoire sera défini à la signature du contrat'], ['key' => 'lancement_rupture_max', 'label' => 'Période de lancement, art. 4.5.4 : taux de rupture maximum avant 17 h (ex. 5 % (cinq pour cent))', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'lancement_ecart_production', 'label' => 'Période de lancement, art. 4.5.4 : écart toléré entre production réalisée et planifiée (ex. 10 % (dix pour cent))', 'source' => 'manual', 'required' => true, 'defaultValue' => '10 % (dix pour cent)'], ['key' => 'lancement_prolongation_max', 'label' => 'Période de lancement, art. 4.5.5 : prolongation maximum, à la charge du franchisé (ex. quatre (4) semaines)', 'source' => 'manual', 'required' => true, 'defaultValue' => 'quatre (4) semaines']],
        'etude' => 'cert',
        'etape2' => 'signature',
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<section data-si="dans_dossier=oui"><h1>ANNEXE 7 : PROJET DE CONTRAT DE FRANCHISE</h1></section>
<p style="text-align:center"><strong>CONTRAT DE FRANCHISE</strong></p>
<p style="text-align:center"><strong>{{ date_contrat }}</strong></p>
<p class="dip-intro"><strong>ENTRE</strong></p>
<p>Monsieur Sam Verheyden, représentant la srl ASIMA,</p>
<p><em>Ci-après dénommée le « </em><strong><em>Franchiseur</em></strong><em> » ou « </em><strong><em>L’Atelier by </em></strong><em>»</em></p>
<p class="dip-intro"><strong>ET </strong></p>
<section data-si="franchise_statut=constituée"><p>La société {{ franchise_denomination }}, {{ franchise_forme }}, immatriculée à la Banque Carrefour des Entreprises sous le numéro {{ franchise_bce }}, dont le siège social est sis {{ franchise_siege }},<strong> Le Franchisé</strong>, désigné à l’article 20 du Contrat,</p></section>
<section data-si="franchise_statut=en formation"><p>{{ associe }}, agissant au nom et pour le compte de la société {{ franchise_denomination }} en formation,<strong> Le Franchisé</strong>, désigné à l’article 20 du Contrat,</p></section>
<p>{{ associe }}, demeurant {{ adresse_domicile }},<strong> L’Associé</strong>, désigné à l’article 21 du Contrat</p>
<p><em>Ci-après dénommés indifféremment le « </em><strong><em>Franchisé</em></strong><em> » ou « </em><strong><em>l’Associé</em></strong><em> », agissant conjointement et solidairement.</em></p>
<p>Dénommées ensemble « <strong>Les Parties</strong> » ou individuellement « <strong>une Partie</strong> »,</p>
<p style="text-align:center">***</p>
<h2>I. DÉFINITIONS ET INTERPRÉTATION</h2>
<table><tr><td><strong>Architecte</strong></td><td>Le Franchiseur ou le(s) prestataire(s) référencé(s) à titre exclusif par le Franchiseur, au(x)quel(s) devra recourir le Franchisé pour la réalisation d’une visite technique et de relevé préalable à l’établissement des plans d’adaptation des éléments de la Charte Architecturale au local et des plans d’exécution des travaux du Point de Vente.</td></tr><tr><td><strong>Carte</strong></td><td>Ensemble des Produits, comprenant les produits fabriqués conformément aux Recettes et les produits revendus en l’état, définis par le Franchiseur dans le Manuel Opératoire et que le Franchisé s’engage à proposer à la clientèle du Point de Vente en vue de prester les Services.<br>Il est expressément rappelé que la liste des Produits de la Carte pourra évoluer ce que le Franchisé accepte. Le Franchiseur pourra ainsi modifier unilatéralement cette liste, l’augmenter ou retirer provisoirement ou définitivement certains Produits de la Carte.<br>La Carte contient également des formules c’est-à-dire des menus prédéfinis et composés de Produits de la Carte, associées à l’image de la Marque et que le Franchisé s’engage à proposer à la clientèle du Point de Vente.</td></tr><tr><td><strong>Charte Architecturale</strong></td><td>Ensemble des normes architecturales, des normes techniques de construction et d’agencement, ainsi que les préconisations d’agencement et d’ameublement du Point de Vente nécessaires au maintien de l’image de la Marque, telles que définies par le Franchiseur et que le Franchisé devra respecter. Le respect de la Charte Architecturale est nécessaire, outre au maintien de l’image de la Marque, au fonctionnement opérationnel du Point de Vente, et est à ce titre rattachable au Savoir-Faire.</td></tr><tr><td><strong>Charte Graphique</strong></td><td>Ensemble des normes et caractéristiques graphiques permettant l’identification visuelle de la Marque, du Point de Vente et du Site Internet par les tiers, que le Franchisé s’engage à respecter au sein du Point de Vente et à l’occasion de toute communication relative au Point de Vente, à la promotion des Services et des ventes, et de manière générale dans le cadre de l’exécution du Contrat.</td></tr><tr><td><strong>Chiffre d’Affaires</strong></td><td>Le montant hors taxes des ventes réalisées par le Franchisé cumulées sur une période considérée, nette des rabais, remises, ristournes ou reprises effectuées, et constituant le chiffre d’affaires réalisé par le Franchisé.</td></tr><tr><td><strong>Contrat</strong></td><td>Le présent contrat de franchise dans son intégralité, en ce compris les annexes.</td></tr><tr><td><strong>Document d’Information Précontractuelle ou DIP</strong></td><td>Le document d’information précontractuel prévu par le livre X, titre 2 du Code de droit économique et remis au Franchisé au moins un mois avant la signature des présentes.</td></tr><tr><td><strong>Enseigne</strong></td><td>La Marque, utilisée à titre d’enseigne, matérialisée sur un support identifiant le Point de Vente.</td></tr><tr><td><strong>Intranet</strong></td><td>Le Franchiseur mettra en place, dans le futur, un site internet propre au Réseau auquel le Franchisé aura accès dans le cadre de l’exploitation de son Point de Vente et dont les fonctionnalités et modalités d’accès seront définies ultérieurement.</td></tr><tr><td><strong>Ingrédients</strong></td><td>Ingrédients utilisés pour fabriquer les Produits conformément aux Recettes au sein ou depuis le Point de Vente, dont les références sont précisées dans le Manuel Opératoire ou dans les mercuriales communiquées par le Franchiseur, et que le Franchisé s’engage à utiliser pour fabriquer les Produits conformément aux Recettes dans le Point de Vente.<br>Il est expressément rappelé que la liste des Ingrédients pourra évoluer, pour tenir compte de l’évolution du marché et de l’évolution de la Carte, ce que le Franchisé accepte. Le Franchiseur pourra ainsi modifier unilatéralement cette liste, l’augmenter ou retirer provisoirement ou définitivement certains Ingrédients.</td></tr><tr><td><strong>Ingrédients Exclusifs</strong></td><td>Ingrédients spécifiques sélectionnés par le Franchiseur pour fabriquer les Produits conformément aux Recettes, spécifiques à l’image de la Marque, pour lesquels le Franchisé s’engage à ne s’approvisionner qu’auprès du Franchiseur ou tout fournisseur référencé par le Franchiseur.</td></tr><tr><td><strong>Ingrédients Non Exclusifs</strong></td><td>Ingrédients nécessaires pour fabriquer les Produits conformément aux Recettes, définis par le Franchiseur, que le Franchisé devra acquérir dans les conditions définies à l’article 6.2 du Contrat.</td></tr><tr><td><strong>Logiciel</strong></td><td>Le(s) logiciel(s) informatique(s) utilisé(s) exclusivement par le Franchisé pour l’exploitation du Point de Vente.</td></tr><tr><td><strong>Manuel Opératoire</strong></td><td>Document contenant l'ensemble des normes, méthodes et outils élaborés par le Franchiseur pour l'exploitation de la franchise et constituant l’expression et la formalisation du Savoir-Faire ou à tout le moins l’identification de la partie du Savoir-Faire à laquelle le Franchisé doit avoir accès pour l’exploitation du Point de Vente, ainsi que plus généralement les règles nécessaires à l’exploitation du Point de Vente.<br>Les courriels adressés par le Franchiseur, tout document et toute mise à jour des documents mis à disposition du Franchisé, de même que plus généralement tout support écrit y compris dématérialisé contenant des informations relatives au Savoir-Faire et communiquées par quelque moyen que ce soit, font partie intégrante du Manuel Opératoire et constituent l’expression et la formalisation du Savoir-Faire, quand bien même ils n’y seraient pas formellement incorporés.</td></tr><tr><td><strong>Marque</strong></td><td>Désigne :<br>• La marque de l’Union européenne « L’ATELIER BY », enregistrée auprès de {{ marque_office }} par {{ marque_titulaire }} le {{ marque_date }} sous le numéro {{ marque_numero }} dans les classes {{ marque_classes }}</td></tr><tr><td><strong>Mobilier</strong></td><td>Eléments de l’agencement, meubles meublants, objets de décoration spécifiques au Réseau définis dans la Charte Architecturale, contribuant à l’identification visuelle par les tiers, et que le Franchisé devra positionner et maintenir au sein du Point de Vente conformément à la Charte Architecturale.</td></tr><tr><td><strong>Nom de domaine</strong></td><td>Le nom de domaine {{ nom_domaine }} réservé ou à réserver (.be,.fr ;.ch .nl .it etc.), permettant de localiser le site Internet pour le Territoire.</td></tr><tr><td><strong>Notification</strong></td><td>Tout écrit adressé par l’une des Parties à l’autre, par lettre recommandée avec accusé de réception, par acte extrajudiciaire ou par service de courrier express international (type FEDEX, UPS ou autre, dès lors que le transport donne lieu à une lettre de voiture écrite). La date de la Notification est celle du dépôt de la lettre recommandée auprès des services postaux, du courrier express international ou celle de l’acte extrajudiciaire. L’emploi du verbe « Notifier » avec une majuscule désigne le fait pour une Partie d’effectuer une Notification au sens du Contrat.</td></tr><tr><td><strong>Produits</strong></td><td>Les produits fabriqués conformément aux Recettes et mettant en œuvre les Ingrédients et/ou les produits revendus en l’état au sein ou depuis le Point de Vente, dont les références sont précisées dans le Manuel Opératoire et/ou qui devront être conformes aux caractéristiques définies par le Franchiseur, et que le Franchisé s’engage à proposer à la vente dans ou depuis le Point de Vente. Ils comprennent les catégories de produits listés ci-après ou ceux qui seraient inclus ultérieurement dans la liste par le Franchiseur :<br>• <u>Produits fabriqués conformément aux Recettes et mettant en œuvre les Ingrédients :</u><br>• Produits transformés ;<br>• Desserts ;<br>• Boissons fraîches ;<br>• Boissons chaudes.<br>• <u>Produits revendus en l’état</u> :<br>• Desserts ;<br>• Boissons fraîches ;<br>• Boissons alcoolisées ;<br>• Snacks.<br>Il est expressément rappelé que la liste des Produits pourra évoluer, pour tenir compte de l’évolution du marché et de l’évolution de la Carte, ce que le Franchisé accepte. Le Franchiseur pourra ainsi modifier unilatéralement cette liste, l’augmenter ou retirer provisoirement ou définitivement certains Produits. Le Franchiseur pourra également changer les Produits de catégories. Les Produits revendus en l’état pourront ainsi évoluer en Produits fabriqués conformément aux Recettes et mettant en œuvre les Ingrédients, et inversement.</td></tr><tr><td><strong>Produits Exclusifs</strong></td><td>Produits spécifiquement sélectionnés par le Franchiseur participant à l’image de la Marque, pour lesquels le Franchisé s’engage à ne s’approvisionner qu’auprès du Franchiseur ou tout fournisseur référencé par le Franchiseur.</td></tr><tr><td><strong>Produits Non Exclusifs</strong></td><td>Produits revendus dans ou depuis le Point de Vente, définis par le Franchiseur, qui devront être conformes aux caractéristiques définies par le Franchiseur que le Franchisé devra acquérir dans les conditions définies à l’article 6-2 du Contrat.</td></tr><tr><td><strong>Propriété Industrielle ou Intellectuelle</strong></td><td>Droits de propriété ou d’usage du Franchiseur, portant sur tous signes distinctifs, dessin, image, logo, représentation graphique, musicale, olfactive associée à la Marque, sur toute œuvre sur laquelle la Marque serait apposée ou à laquelle elle serait associée.</td></tr><tr><td><strong>Recettes</strong></td><td>Recettes de cuisine définies par le Franchiseur et que le Franchisé s’engage à utiliser pour fabriquer les Produits mettant en œuvre les Ingrédients.<br>Le Franchisé reconnaît expressément le caractère évolutif des Recettes. Le Franchiseur pourra faire évoluer les Recettes selon les modalités qu’il aura définies.</td></tr><tr><td><strong>Réseau</strong></td><td>Le réseau des Points de Vente prestant les Services, exploités sous l’Enseigne, ces Points de Vente pouvant être exploités par le Franchiseur ou une société du groupe auquel il appartient, ou par des tiers en exécution d’un contrat comportant le droit d’exploiter l’Enseigne et de prester les Services.</td></tr><tr><td><strong>Réseau Social</strong></td><td>Une plateforme en ligne permettant à tout internaute de rejoindre ou de créer des réseaux d’utilisateurs et de partager notamment des informations, photos ou vidéos. Constituent notamment des Réseaux Sociaux les plateformes en ligne suivantes : Facebook, Twitter, LinkedIn, Instagram, Snapchat.</td></tr><tr><td><strong>Responsable </strong></td><td>Personne physique quel que soit son statut juridique ou social (gérant, mandataire, salarié ou autre) qui sera en charge de la gestion opérationnelle quotidienne du Point de Vente, dans l’hypothèse où le Franchisé ne consacrerait pas son activité professionnelle exclusive à l’exploitation du Point de Vente.</td></tr><tr><td><strong>Point de Vente</strong></td><td>Le local commercial à partir duquel le Franchisé exercera son activité et dont l’adresse est mentionnée à l’article 23 du Contrat.</td></tr><tr><td><strong>Savoir-Faire</strong></td><td>Ensemble secret, substantiel, c'est-à-dire significatif et utile au Franchisé, et identifié, des connaissances pratiques non brevetées mises au point par le Franchiseur et formalisé notamment dans le Manuel Opératoire et les supports de la formation initiale prévue à l’article 4.1.1 du Contrat, documents en permettant l’identification, et mis à la disposition du Franchisé au moyen notamment de la formation initiale prévue à l’article 4.1.1 du Contrat et de la remise du Manuel Opératoire.<br>Les Parties conviennent expressément que le Savoir-Faire mis à disposition, et qui ne constitue pas une promesse de réitération par le Franchisé d’un succès qui aurait été éprouvé par le Franchiseur, lequel succès est d’abord fonction de l’investissement personnel du Franchisé dans l’exploitation de son Point de Vente, n’est pas un ensemble d’éléments qui seraient individuellement inconnus ou impossibles à obtenir par le Franchisé, ou procurant individuellement ou ensemble un avantage concurrentiel, mais qu’il s’agit d’un ensemble de moyens, notamment commerciaux, techniques ou organisationnels que le Franchisé n’aurait pas pu acquérir aussi facilement et immédiatement par lui-même.<br>Le Franchisé reconnaît que le Franchiseur a mis à sa disposition son expérience dans l’assemblage et la mise en œuvre des connaissances et techniques d’exploitation du Point de Vente. Le Franchisé considère que le Savoir-Faire ne lui était pas directement accessible et qu’il aurait dû exposer des investissements significatifs et poursuivre des recherches personnelles significatives pour y accéder.<br>En ce sens, le Franchiseur lui permet d’y accéder immédiatement. C’est ainsi que le Savoir-faire est tant secret que substantiel. Le Franchisé déclare ainsi expressément que c’est cet assemblage qui lui est directement utile, lui permettant de disposer des outils nécessaires à la distribution des Produits et à la prestation des Services, sans que le Franchisé n’exige une originalité des éléments composant le Savoir-Faire ni de celui-ci dans son ensemble, pas plus qu’il n’exige que ce Savoir-Faire lui procure un avantage concurrentiel. Le Franchisé considère que le Savoir-Faire du Franchiseur doit être apprécié seulement globalement, et non élément par élément.<br>Le Savoir-Faire a été exploité en Belgique au sein des Points de Vente suivants situés :<br>• L’Atelier by Berlo, Grand Route 20, 1435 CORBAIS<br>Ainsi le Savoir-Faire a été testé en Belgique depuis 2001<br>Le Franchiseur a formalisé le Savoir-Faire.<br>Le Franchisé considère que la durée, les circonstances et résultats de l’expérimentation du Savoir-Faire sont suffisants pour que le Savoir-Faire soit considéré par lui comme éprouvé. Dès lors, il estime qu’il existe une contrepartie à la redevance de Savoir-Faire stipulée au Contrat.<br>Le Savoir-Faire s’applique en particulier :<br>• à la sélection des Ingrédients et Produits, à leur achat et/ou référencement ;<br>• aux techniques de vente des Produits sur place et à emporter et de prestation de Services ;<br>• au merchandising des Produits et Services ;<br>• au respect des normes d’hygiène liée à la vente des Produits et à la prestation des Services ;<br>• au suivi de la relation client à sa fidélisation ;<br>• à la définition des Recettes et l’élaboration de la Carte ;<br>• à l’identité visuelle de la Marque et à la communication ;<br>• à l’agencement du Point de Vente ;<br>• à l’exploitation du Point de Vente.</td></tr><tr><td><strong>Services</strong></td><td>Les services de restauration sur place et à emporter ou ceux qui seraient inclus ultérieurement dans la liste des Services que le Franchisé s’engage à proposer dans le Point de Vente, à l’exclusion de tous services de livraison ne faisant pas partie du Savoir-Faire à la date des présentes.<br>Le Franchisé ne pourra effectuer aucun service de livraison à domicile ou en entreprise, à moins de recourir, pour la prestation des services de livraison, au prestataire tiers qui sera référencé à titre exclusif par le Franchiseur.<br>Il est expressément rappelé que la liste des Services pourra évoluer, pour tenir compte de l’évolution du marché, ce que le Franchisé accepte. Le Franchiseur pourra ainsi modifier unilatéralement cette liste, l’augmenter ou retirer provisoirement ou définitivement certains Services.</td></tr><tr><td><strong>Site Internet</strong></td><td>Le site Internet que le Franchiseur mettra à disposition du Franchisé en vue de promouvoir et diffuser les Produits et Services, dans les conditions définies à l’article 5.2.6 du Contrat.</td></tr><tr><td><strong>Supports de communication</strong></td><td>Ensemble des éléments de communication, de promotion et d’information sur le lieu de vente, destinés à la communication auprès de la clientèle ou de tiers, tels que, de manière non exhaustive, vitrophanies, enseignes, roll up, kakémonos, stickers, plaquettes, emballages et sacs portant la Marque, flyers, leaflet, et devant être conformes à la Charte Graphique.</td></tr><tr><td><strong>Terme</strong></td><td>Date à laquelle le Contrat cessera d’être en vigueur, soit neuf (9) années après la date de sa signature s’il n’est pas préalablement résilié, quel que soit l’auteur de la résiliation ou la cause de résiliation.</td></tr><tr><td><strong>Territoire</strong></td><td>Le territoire contractuel exclusif défini en <strong>{{ ref_territoire }}</strong>.</td></tr></table>
<p>En fonction du contexte, les termes indiqués au singulier renvoient également au pluriel et inversement.</p>
<p>Les délais visés dans la Convention se calculent de minuit à minuit. Ils sont calculés depuis le lendemain du jour de l'acte ou de l'événement qui y donne cours. Le jour de l'échéance est compris dans le délai. Lorsque le jour de l'échéance est un samedi, un dimanche ou un jour férié légal en Belgique, celui-ci est reporté au plus prochain jour ouvrable. Tous les délais se calculent en jours calendrier, sauf disposition contraire de la présente Convention. Les délais établis en mois ou en années se calculent de quantième à veille de quantième.</p>
<p>Les titres des articles du Contrat n’ont pas de portée juridique et ne pourront pas servir à interpréter celui-ci.</p>
<p>Sauf mention contraire, toute référence dans le Contrat à un « <em>Article</em> », un sous-article ou une « <em>Annexe</em> » doit être considérée comme une référence à un article, un sous-article ou une annexe du Contrat.</p>
<p>Les Annexes font partie intégrante du Contrat. Toute référence au Contrat comprend les Annexes et inversement.</p>
<h2>II. PREAMBULE</h2>
<h3>II.1. CONTENU DU CONTRAT</h3>
<p>Le Franchiseur dispose des droits sur la Marque et sur les supports formalisant le Savoir-Faire en vertu de l’enregistrement de la Marque auprès de {{ marque_office }} sous le numéro {{ marque_numero }}.</p>
<p>Le Franchiseur a développé un réseau de Points de Vente « L’ATELIER BY » en Belgique distribuant les Produits et diffusant les Services, exploités en succursales et en franchise.</p>
<p>Dans le cadre de son développement, le Franchiseur a décidé d’accroître la distribution des Produits et la diffusion Services par le biais de la formule de franchise.</p>
<p>Le Franchisé et l’Associé, souhaitant bénéficier de la licence de la Marque et de la mise à disposition du Savoir-Faire, se sont portés candidats pour exploiter le Point de Vente en franchise.</p>
<p>Le Contrat a ainsi pour objet de définir les obligations des Parties spécifiquement pour l’exploitation du Point de Vente.</p>
<h3>II.2. DÉROULEMENT DE LA PÉRIODE PRÉCONTRACTUELLE</h3>
<p>Le Franchisé et l’Associé reconnaissent n’avoir pas connu, avant de signer le Contrat, le Savoir-Faire pris dans sa globalité, et en général ce qui est nécessaire à l’exploitation d’un Point de Vente sous l’Enseigne, et reconnaissent en conséquence apprendre du Franchiseur ce qui est nécessaire à l’exercice de cette activité dans le cadre de la présente concession de franchise.</p>
<h4>II.2.1. Remise du DIP</h4>
<p class="dip-intro">Le Franchisé et l’Associé reconnaissent avoir reçu un mois au moins avant la signature du Contrat :</p>
<ul>
<li>Un document d’information précontractuelle au sens des dispositions du Livre X, titre 2 du Code de droit économique ;</li>
<li>Le projet du Contrat.</li>
</ul>
<p>Ils déclarent que le DIP comportait une reproduction intégrale des dispositions des articles X.27 et X.28 du Livre X, titre 2 du Code de droit économique, listant l’information que doit contenir tout document d’information précontractuelle. Connaissance prise de ces textes et après avoir pu examiner cette information précontractuelle et la confronter à celle que leur doit le Franchiseur, le Franchisé et l’Associé confirment que le document d’information précontractuelle a répondu aux exigences légales.</p>
<p>Le Franchisé et l’Associé rappellent en outre que le DIP a régulièrement indiqué la limite de l’obligation d’information précontractuelle et qu’ils ont pris conscience qu’ils avaient, au-delà de cette information qui leur était communiquée, l’obligation de se renseigner par eux-mêmes, comme de poser toutes questions complémentaires au Franchiseur sur les points utiles à l’expression de leur consentement éclairé au Contrat.</p>
<p>Le délai dont ils ont bénéficié entre la date de remise du DIP et celle de signature du Contrat a été largement suffisant pour qu’ils puissent non seulement prendre connaissance des informations contenues dans celui-ci, les analyser avec l’aide de leurs conseils, mais aussi en rechercher d’autres et poser au Franchiseur toute question utile.</p>
<p>Ils ont ainsi eu le temps nécessaire pour réfléchir et se faire conseiller, en particulier sur le sérieux du Franchiseur comme sur les caractéristiques de la Marque.</p>
<h4>II.2.2. Signature du DIP</h4>
<p>Le Franchisé reconnaît avoir signé le DIP en date du {{ date_signature_dip }}</p>
<h4>II.2.3. Obligation de se renseigner</h4>
<p>Le Franchisé et l’Associé déclarent être des professionnels, immatriculés ou en cours d’immatriculation à la Banque Carrefour des Entreprises. A ce titre, le devoir de se renseigner et de mettre à profit la phase précontractuelle pour rechercher et obtenir toutes informations utiles à l’expression de leur consentement plein, entier et éclairé aux présentes s’impose à eux.</p>
<p>En pratique, le Franchisé et l’Associé confirment que pendant la période précontractuelle, cette possibilité leur a été ouverte sans restriction, qu’ils aient choisi ou non de l’exercer pleinement ou ponctuellement.</p>
<p>Le Franchisé et l’Associé déclarent que leur attention a été attirée dans le DIP sur l’intérêt qu’ils avaient à se faire conseiller par tout professionnel compétent, et notamment par tout expert-comptable et par tout avocat de leur choix, avant la signature du Contrat.</p>
<h4>II.2.4. Diligences accomplies pendant la période d’information précontractuelle</h4>
<p>(a) <u>Visite de Points de Vente et questionnement de distributeurs du réseau</u></p>
<p>Le Franchisé et l’Associé reconnaissent qu'ils ont eu à leur disposition la liste des Points de Vente exploités au sein du Réseau et qu’ils ont eu la possibilité d’interroger leurs exploitants sur les problèmes existants, ainsi que sur leurs résultats, et, à cette occasion pu prendre connaissance de la Marque, de la mise en œuvre du Savoir-Faire, des Produits, des Services, de la Charte Graphique et de la Charte Architecturale, et interroger le responsable et le personnel sur le fonctionnement quotidien de celui-ci.</p>
<p>(b) <u>Accès aux documents formalisant le Savoir-Faire et appréciation de ceux-ci</u></p>
<p>Ils ont également pu avoir accès à la Charte Architecturale, à la Charte Graphique et au Manuel Opératoire.</p>
<p>A ces occasions, ils ont pris connaissance de la gamme de Produits et de la qualité des Produits, jugées satisfaisantes.</p>
<p>Plus généralement, le Franchisé et l’Associé ont pu constater qu’ils ne connaissaient pas le Savoir-Faire ainsi identifié et juger de l’utilité de ce Savoir-Faire pour leur entreprise. Ils ont ainsi pu apprécier les qualités essentielles du Savoir-Faire, qu’ils ont jugé propre à fonder une relation de concession de franchise.</p>
<p>(c) <u>Compréhension du marché</u></p>
<p>Le Franchiseur leur a remis un état du marché local au sens du Livre X du Code de droit économique.</p>
<p>Cet état a été établi par un prestataire de service tiers, à partir notamment de la connaissance que ce prestataire a acquis relativement à la collecte et à la présentation des données pertinentes prescrites par la loi en vigueur.</p>
<p>L’attention du Franchisé et de l’Associé a été attirée sur le fait que cet état consistait exclusivement dans la fourniture de données brutes sur le marché général et local.</p>
<p>Le Franchisé et l’Associé ont compris que ces données, ainsi compilées, puisqu’elles sont brutes, ne sauraient être considérées comme constituant une étude de marché comportant des recommandations et/ou des éléments suffisants pour construire des hypothèses d’activité et de chiffre d’affaires et/ou comprendre le marché sur lequel ils s’établissent.</p>
<p>C’est pourquoi, il leur a appartenu, en leur qualité de commerçants indépendants, au-delà de l’état du marché local qui leur a été remis par le Franchiseur conformément à la loi, de se renseigner et d’approfondir autant que de besoin l’étude de leur zone de chalandise en réalisant ou en faisant réaliser une étude de marché.</p>
<p>Le Franchisé et l’Associé ont donc étudié personnellement la zone de chalandise et plus spécifiquement, la liste des concurrents remise par le Franchiseur, déclarent avoir identifié les entreprises concurrentes installées sur la zone de chalandise ou y prestant des services concurrençant les Services.</p>
<p>Leur analyse leur a permis d’identifier le potentiel de la zone de chalandise et de parfaire leur connaissance de leur marché tant national que local.</p>
<p>Le Franchisé et l’Associé déclare en outre connaître le marché belge de la restauration.</p>
<p>Le Franchisé et l’Associé reconnaissent que l’ensemble des informations et/ou documents qui leur auraient été transmis pendant la phase précontractuelle par le Franchiseur concernent l’exploitation de la Marque et du Savoir-Faire sur des zones autres que la zone de chalandise du Franchisé et reconnaît en conséquence que ces informations et/ou documents pourront devoir être contextualisés à la zone de chalandise concernée avant de les utiliser.</p>
<p>Le Franchisé et l’Associé déclarent qu’en tout état de cause, ils n’ont pas contracté en raison des caractéristiques de leur futur marché, mais pour bénéficier de la Marque en vue de l’exploiter à titre d’Enseigne et du Savoir-Faire pour diffuser les Services au sein et le cas échéant à partir du Point de Vente.</p>
<p>A ce titre, le Franchisé a effectué ses propres investigations afin de parfaire sa connaissance de son marché local. Le Franchisé a communiqué au Franchiseur l’étude qu’il a réalisée. Le Franchiseur en a accusé réception sans en contrôler le contenu ni la pertinence, actant seulement de ce que le Franchisé a réalisé ses propres investigations et s’en satisfait pour consentir aux présentes de manière éclairée.</p>
<p>(d) <u>Prévisions d’activité</u></p>
<p>Le Franchisé et l’Associé reconnaissent expressément que le Franchiseur ne leur a fait aucune promesse ou garantie, de quelque manière que ce soit, quant à la réalisation d’un volume de chiffre d’affaires, d’un volume de vente des Produits et des Services ni quant au résultat d’exploitation tiré de l’exploitation du Point de Vente.</p>
<p>Ils confirment d’ailleurs qu’ils n’ont pas déterminé leur consentement au Contrat en fonction d’anticipation ou de garanties de chiffre d’affaires, de marge, de soldes intermédiaires de gestion, de profit ou de revenu personnel.</p>
<p>S’ils ont établi des projections d’activité, cela n’avait pour but que de satisfaire aux exigences des prêteurs de deniers sollicités pour le financement des investissements afférents au Point de Vente.</p>
<p>Le Franchisé et l’Associé confirment que le Franchiseur ne leur a communiqué rien d’autre que des chiffres d’affaires historiques d’un Point de Vente pilote et non des prévisions de chiffres d’affaires. Ils ne se sont pas engagés en fonction de ces historiques de chiffres d’affaires, dont ils ont été attentifs à la pertinence par rapport à leur projet.</p>
<p>Ils confirment en outre que leur attention a été spécialement attirée par le Franchiseur sur le fait que les performances passées d’autres membres du Réseau ne pouvaient en aucun cas préjuger des performances futures de l’exploitation du Point de Vente.</p>
<p>C’est pourquoi le Franchisé et l’Associé se sont fait assister d’un expert-comptable qui a opéré seul la recherche et la sélection des données sectorielles propres à construire les comptes prévisionnels du Franchisé, en collaboration avec celui-ci et l’Associé.</p>
<p>Ainsi, le Franchisé et l’Associé ont établi personnellement leurs projections d’activité, pour les seuls besoins du financement de leur activité, en collaboration avec leur conseil, sans que le Franchiseur n’intervienne dans l’établissement de celles-ci et dans la détermination des chiffres prévisionnels.</p>
<p>Le Franchisé a communiqué au Franchiseur les comptes prévisionnels qu’il a élaborés. Le Franchiseur en a accusé réception sans en contrôler le contenu ni la pertinence, actant seulement de ce que le Franchisé a réalisé ses propres comptes prévisionnels et s’en satisfait pour consentir aux présentes de manière éclairée.</p>
<p>Le Franchiseur n’a pas apprécié le caractère raisonnable des comptes établis par ses contractants. Toutefois, il leur rappelle en tant que de besoin qu’il convient d’être le plus prudent possible dans la construction des hypothèses de chiffre d’affaires et de marge, et en revanche de ne pas sous-estimer les charges d’exploitation, et ainsi qu’il le leur avait indiqué dans le DIP, les incite à la plus grande prudence. Le silence qu’il aurait pu garder à réception des prévisionnels du Franchisé ne peut en aucun cas s’interpréter comme une validation de ceux-ci.</p>
<p>(e) <u>Recherche du local dans lequel le Point de Vente est installé</u></p>
<p>Le Franchiseur a indiqué au Franchisé les spécificités du local compatibles avec le Savoir-Faire et le maintien de l’image de la Marque, que ce soit en termes de typologie d’emplacement ou de caractéristiques techniques de l’emplacement.</p>
<p>Cette indication ne saurait être comprise comme impliquant un conseil que le Franchiseur devrait au Franchisé au regard du choix du local, pas plus qu’une validation des qualités commerciales de celui-ci et notamment du flux de chalands, du taux de captation de ses chalands, de la visibilité du local, de la vitrine ou de l’enseigne, de son adéquation au commerce envisagé, ou des chiffres qui pourraient y être réalisés.</p>
<p>Le Franchisé et l’Associé ont recherché et trouvé un local pour l’implantation du Point de Vente et assument en conséquence seuls les risques afférents à ces choix.</p>
<p>Ils se sont renseignés sur les travaux de ville en cours ou envisagés pouvant affecter à terme l’exploitation du Point de Vente.</p>
<p>Ils ont vérifié disposer de droits suffisants pour exploiter le local sous l’enseigne pour y diffuser les Services, de même qu’ils ont vérifié disposer d’un local régulièrement affecté et dont les caractéristiques permettent d’obtenir les autorisations administratives requises pour mettre le local en conformité avec la Charte Architecturale.</p>
<p>(f) <u>Financement de l’activité envisagée</u></p>
<p>Le Franchisé et l’Associé ont pris connaissance des investissements spécifiques au concept indiqués dans le DIP, et qui constituent dans leur esprit des minima susceptibles d’augmenter. Ils ont apprécié, ainsi que le Franchiseur les y invitait dans le DIP, tous les autres postes d’investissement qui ne sont pas spécifiques à l’enseigne. Avec l’aide de leur expert-comptable, ils ont aussi calculé leur besoin en fonds de roulement. Ils ont en conséquence préparé le financement des investissements requis et du fonds de roulement, en conservant une capacité financière adaptée selon eux pour parer à la non-réalisation de leurs prévisions.</p>
<p>L’apport dont ils ont déclaré disposer dans le dossier de candidature à l’exploitation de l’Enseigne remis au Franchiseur est exact et ils confirment qu’ils l’affecteront à leur projet, de manière à ce que les fonds propres ou quasi-fonds propres indiqués au Franchiseur soit effectivement investis.</p>
<h4>II.2.5. Détermination du consentement du Franchisé et de l’Associé</h4>
<p>Le Franchisé et l’Associé contractent aux présentes en raison de l’existence du Savoir-Faire, de l’existence de la Marque et des droits que le Franchiseur détient sur celle-ci, afin de pouvoir utiliser ce signe distinctif.</p>
<p>Le Franchisé et l’Associé reconnaissent que la notoriété de la Marque peut être limitée et déclarent d’ailleurs qu’ils n’ont pas contracté en raison d’un taux supposé de notoriété de la Marque, qu’elle soit spontanée ou assistée.</p>
<p>Le Franchisé et l’Associé reconnaissent avoir mentionné au Franchiseur, pendant la période précontractuelle, toute information qu’il souhaitait obtenir et qui présentait à leurs yeux une importance quelconque pour l’expression d’un consentement éclairé au Contrat. Ils ont obtenu du Franchiseur tout document ou information souhaitée avant de s’engager.</p>
<p>Ils déclarent en outre qu’ils ne peuvent en aucun cas légitimement ignorer toute information publique (par exemple mais sans limitation, au greffe des tribunaux, au Moniteur belge, dans les bases de données des marques Benelux, de l’EUIPO (Office de l'Union européenne pour la propriété intellectuelle) et de l’OMPI (Organisation mondiale de la propriété intellectuelle), sur un site internet ou dans la presse) ou accessible sur simple diligence de leur part (telle que par exemple mais sans limitation, la poursuite de l’achat d’une étude de marché, accès aux comptes détaillés des autres membres du Réseau qui procèdent à leur dépôt sans confidentialité).</p>
<h4>II.2.6. Liberté de contracter</h4>
<p>Le Franchisé et l’Associé déclarent avoir souhaité librement bénéficier du Savoir-Faire et exploiter la Marque, sans y avoir été contraints d’une quelconque manière par le Franchiseur ou les circonstances, fussent-elles économiques. Ils avaient ainsi le choix de contracter ou non et ont choisi de contracter.</p>
<h4>II.2.7. Analyse et négociation du Contrat</h4>
<p class="dip-intro">Le Franchisé et l’Associé déclarent avoir :</p>
<ul>
<li>étudié le Contrat pour appréhender la portée des obligations souscrites, apprécier leurs contreparties, l’équilibre des obligations réciproques ;</li>
<li>pris connaissance exacte de la portée de toutes ses clauses essentielles, notamment celles visées dans le DIP, et de toute autre qu’il juge essentielle ;</li>
<li>compris que les conditions générales ne s’imposaient pas à eux mais pouvaient être discutées avec le Franchiseur ;</li>
<li>avoir formulé leurs commentaires sur le Contrat ;</li>
<li>avoir négocié les conditions du Contrat de manière effective.</li>
</ul>
<p>Le résultat de ces négociations est exprimé par les clauses du Contrat, telles qu’acceptées ci-après.</p>
<h4>II.2.8. Déclarations du Franchisé et de l’Associé sur leur situation</h4>
<p class="dip-intro">Le Franchisé et l’Associé déclarent par ailleurs :</p>
<ul>
<li>n’être soumis à aucun engagement contractuel de quelque nature que ce soit qui les empêcheraient de conclure le Contrat, et notamment une clause de non-concurrence et/ou de non-affiliation post-contractuelle ;</li>
<li>avoir été interrogé par le Franchiseur sur l’existence de tels engagement et avoir répondu qu’ils étaient inexistants ;</li>
<li>ne jamais avoir été en état de réorganisation judiciaire ou en faillite, ou avoir été représentant légal ou l’associé d’une société en réorganisation judiciaire ou en faillite ;</li>
<li>n’avoir jamais été condamnés pour la commission d’un délit ou d’un crime.</li>
</ul>
<p>Le Franchisé et l’Associé confirment avoir communiqué au Franchiseur, au cours de la période précontractuelle des informations complètes, exactes, sincères et véridiques.</p>
<p>Toutes ces déclarations sont absolument déterminantes du consentement du Franchiseur au Contrat.</p>
<h3>II.3. RECOURS À UNE SOCIÉTÉ COMMERCIALE</h3>
<p>L’Associé déclare qu’il a défini seul les modalités d’organisation de son exploitation.</p>
<p>Il a décidé de constituer une société commerciale dédiée à cette exploitation, dans le but notamment d’isoler son patrimoine professionnel de son patrimoine privé, qu’il a ainsi souhaité protéger.</p>
<p>La constitution de cette société avait aussi pour but d’en faciliter le financement, en se laissant la possibilité de recourir au financement en capital ou par l’émission de dette, mais aussi afin d’en faciliter à terme la cession.</p>
<h3>II.4. CONFIRMATION DE LA VOLONTE DE CONTRACTER</h3>
<p>En conséquence, le Franchisé et l’Associé ont choisi librement de devenir franchisés du Réseau en tout connaissance de cause. Ils effectuent cette déclaration au vu des informations recueillies ou qu’ils auraient dû recueillir au cours de la phase précontractuelle, après s’être assuré personnellement, comme doit le faire tout commerçant indépendant, de la faisabilité de leur projet, de leurs intérêts et capacités à mener à bien l’exploitation du Point de Vente, tant sur le plan intellectuel et moral que sur le plan financier.</p>
<p>Le Franchisé et l’Associé se déclarent parfaitement informés des possibilités et des exigences de la formule de franchise et maintiennent l’expression de leur de désir de bénéficier de la Marque, du Savoir-faire et des avantages, mais aussi des sujétions, que représente la participation à un réseau de commerce organisé en franchise.</p>
<p>Le Franchisé reconnaît en outre prendre le risque de développer son activité commerciale sous sa seule responsabilité, mais selon les prescriptions liées à l’image de la Marque, du Réseau.</p>
<p>Le Contrat définit les droits et obligations réciproques existant entre le Franchiseur, le Franchisé et l’Associé, et de façon plus générale, entre le Franchisé et le Réseau.</p>
<p>En conséquence, et conformément au présent préambule qui traduit la commune intention des Parties, celles-ci entendent convenir de ce qui suit.</p>
<p style="text-align:center"><strong>CECI EXPOSE, IL A ETE ARRETE ET CONVENU CE QUI SUIT :</strong></p>
<h2>III. CONDITIONS GENERALES SOUMISES A LA DISCUSSION DES PARTIES PRÉALABLEMENT À LA CONCLUSION DU CONTRAT</h2>
<h3>1 CONTENU DU CONTRAT</h3>
<h4>1.1 Concession de franchise</h4>
<p>Le Franchiseur concède au Franchisé, qui accepte, selon les termes et conditions du Contrat, le droit et l’obligation de prester les Services et de distribuer les Produits, sous l’Enseigne, selon le Savoir-Faire, au sein et à partir du Point de Vente, en bénéficiant de l’assistance du Franchiseur définie à l’article 4 ci-dessous et de la licence de la Marque.</p>
<h4>1.2 Caractère spécifique de la concession de franchise</h4>
<p>La présente franchise est consentie spécifiquement pour le Point de Vente désigné à l’article 23 du Contrat, lequel devra être affecté exclusivement à l’exploitation de la franchise.</p>
<p>Le Franchisé ne pourra ouvrir aucun autre Point de Vente sur le Territoire que celui dont l’adresse est mentionnée à l’article 23 du Contrat. Il ne pourra pas déplacer ou transférer son activité dans un autre local ou site, sauf accord préalable et écrit du Franchiseur, et établissement d’un avenant spécifique au Contrat.</p>
<h4>1.3 Exclusivité d’enseigne</h4>
<p>Le Contrat confère au Franchisé, une exclusivité de l’usage de la Marque pour la prestation des Services et la diffusion des Produits au sein ou à partir du Point de Vente, sous l’Enseigne sur le Territoire, cette exclusivité étant valable pour l’entière durée du Contrat.</p>
<p>L’exclusivité accordée au Franchisé s’entend d’une exclusivité d’enseigne. En conséquence, à l’intérieur du Territoire, le Franchiseur ne pourra implanter de nouveaux Points de Vente sous l’Enseigne que ce soit sous forme de licence de marque, de franchise, succursale ou filiale, ou toute autre moyen juridique distinct de la franchise.</p>
<p>En revanche, le Franchisé reconnaît et accepte expressément que les Produits et les Services peuvent être diffusés sur le Territoire par le Franchiseur, directement ou indirectement par l’intermédiaire de tiers, dès lors qu’ils ne le sont pas au sein ou à partir de Points de Vente mono marque exploités sous l’Enseigne et pour autant que cette diffusion ne mette pas œuvre les Services diffusées par le Franchisé et se limite aux Produits. Le Franchiseur sera en outre libre d’utiliser tout ou partie du Savoir-Faire sous une autre marque que la Marque, personnellement ou en recourant à la conclusion de tout contrat avec tout tiers.</p>
<h4>1.4 Territorialité de l’activité</h4>
<p>Le Franchisé s’engage à respecter les territoires concédés par le Franchiseur à tous tiers, ainsi que l’exclusivité que le Franchiseur s’est réservée sur les autres territoires. A ce titre, il n’y développera pas de campagnes de ventes actives (par exemple, sans que cette liste ne soit exhaustive, le publipostage, l'envoi de courriels non sollicités, ou les visites domiciliaires, les annonces publicitaires à la radio, à la télévision, dans la presse ou sur le réseau internet visant une cible géographique déterminée).</p>
<h3>2 DUREE</h3>
<h4>2.1 Définition de la durée</h4>
<p>Le Contrat entre en vigueur à la date définie à l’article 25 du Contrat.</p>
<p>La durée du Contrat est de neuf (9) années à compter de cette date, augmentée du délai couru entre cette date et la date d’ouverture du Point de Vente au public qui devra intervenir au plus tard dans un délai de 4 mois suivant la date d’entrée en vigueur du Contrat.</p>
<p>Il restera en vigueur jusqu’à la survenance du Terme, date à laquelle il cessera de produire ses effets.</p>
<p>A dater de l’ouverture du Point de Vente, le Franchisé s’engage à maintenir le Point de Vente ouvert pendant la durée du Contrat et selon les horaires exigés.</p>
<h4>2.2 Renouvellement</h4>
<p>Le Contrat ne pourra pas se renouveler tacitement. Les relations des Parties prendront fin de plein droit au Terme, à défaut pour les Parties de conclure un nouveau contrat, et ce sans formalités ni indemnités de part ni d’autre.</p>
<p>Dans l’hypothèse où, nonobstant ce qui précède, les relations entre les Parties se poursuivraient pendant un délai d’au moins trois (3) mois après la survenance du Terme et alors même qu’elles n’auraient pas conclu de nouveau contrat, il est expressément convenu que les dispositions du Contrat continueraient à s’appliquer, le contrat existant entre elles devenant néanmoins à durée indéterminée. Chacune des Parties pourra alors résilier ce contrat à tout moment, sous réserve de respecter un préavis de six (6) mois.</p>
<h3>3 MARQUE – DROITS DE PROPRIETE INTELLECTUELLE</h3>
<h4>3.1 Obligations du Franchiseur</h4>
<p>A titre d’obligation essentielle, le Franchiseur accorde au Franchisé le droit d’usage de la Marque pour la prestation des Services et la diffusion des Produits au sein ou à partir du Point de Vente selon le Savoir-Faire et dans le cadre du strict respect des dispositions du Contrat.</p>
<p>Le Franchiseur garantit au Franchisé la seule existence de la Marque.</p>
<p>Le Franchiseur déclare que la Marque, au moment de la conclusion du présent contrat, ne fait l'objet d'aucune cession, totale ou partielle, ni engagement au titre d'une quelconque sûreté, tel un nantissement spécial ou général, y compris un gage civil, qu’elle ne fait l’objet d’aucune contestation ou instance quelle qu’elle soit.</p>
<h4>3.2 Obligations du Franchisé</h4>
<p class="dip-l3"><u>3.2.1 Evolution de la Marque</u></p>
<p>Le Franchisé reconnaît le caractère évolutif du Réseau et de l’Enseigne.</p>
<p>La Marque pourra ainsi désigner toute autre marque sur laquelle le Franchiseur détiendrait des droits, et sous laquelle il souhaiterait que soit exploité tout ou une partie du Réseau, en vue de la distribution des Produits et de la prestation des Servies.</p>
<p>En conséquence, le Franchisé accepte et s’engage expressément à mettre en œuvre, dans le cadre de l’exécution du Contrat, toute évolution de la Marque et de l’Enseigne qui serait Notifiée par le Franchiseur, et ce, sans que cette évolution d’Enseigne puisse constituer un motif de résiliation du Contrat aux torts du Franchiseur.</p>
<p>Le Franchisé disposera d’un délai de deux (2) mois à dater de la Notification de l’évolution de l’Enseigne pour procéder aux modifications impliquées par celle-ci, notamment, modification de l’enseigne du Point de Vente, de la Papeterie commerciale et des Supports de communication et de manière générale, de tout élément permettant l’identification visuelle du Réseau par les tiers, selon les modalités qui lui seront communiquées par le Franchiseur.</p>
<p class="dip-l3"><u>3.2.2 Usage de la Marque</u></p>
<p>Le Franchisé s’oblige à utiliser exclusivement la Marque à titre d’Enseigne pour diffuser les Services et Produits au sein ou à partir du Point de Vente, conformément au Savoir-Faire, et à utiliser la Marque aux fins de reproduction sur ses Supports de Communication en vue de la diffusion des Produits dans les conditions et selon les modalités définies à l’article 3.2.6 du Contrat. Le Franchisé devra mentionner sa dénomination et les éléments de son identification.</p>
<p>Aucun service autre que les Services ne pourra être presté en utilisant la Marque et aucun produit autre que les Produits ne pourra être vendu en utilisant la Marque. Le Franchisé s’interdit d’utiliser toute autre marque pour désigner ou prester les Services et diffuser les Produits. Ces obligations sont déterminantes du consentement du Franchiseur au Contrat.</p>
<p>Aucune autre utilisation de la Marque ne peut être opérée.</p>
<p>Il est expressément précisé que tous signes distinctifs afférents à la Marque restent la propriété inaliénable et indivisible du titulaire de la Marque et de ses ayants droits. Le Franchisé reconnaît au seul titulaire de la Marque et/ou au Franchiseur le droit de déposer des déclinaisons de la Marque pour désigner d’autres catégories de produits ou services non couvertes par le Contrat notamment, ou, plus largement, tout produit ou service qu’il jugerait utile de désigner.</p>
<p>Le Franchisé reconnaît qu’il n’a acquis aucun droit, titre ou intérêt dans la Marque, à l’exception du droit de l’utiliser dans le cadre du Contrat. Il s’interdit en conséquence de déposer la Marque ou toutes marques contrefactrices, non distinctives et/ou susceptibles de prêter à confusion avec elle et de manière générale de porter atteinte aux droits de marque. Ces interdictions valent tant sur le Territoire que dans tout pays étranger et ce même si les classes de dépôt sont différentes de celles retenues pour la Marque.</p>
<p>De même, il s’interdit de déposer la Marque ou toute autre marque contrefactrice susceptible de créer un doute dans l’esprit des tiers, comme nom de domaine, de l’utiliser en quelque lieu que ce soit comme dénomination, nom commercial, enseigne, nom de domaine, ou sous quelque forme que ce soit qui soit susceptible de créer une antériorité à son profit.</p>
<p>Le Franchisé s’interdit d’adjoindre à la Marque toute autre marque, dénomination, logo, signe distinctif quelconque, suffixe ou préfixe, de modifier en quoi que ce soit son apparence, ses caractéristiques ou celles de la Papeterie commerciale et / ou des Supports de communication associés à la Marque.</p>
<p>Le Franchisé ne pourra en aucun cas concéder de quelque manière et à quelque titre que ce soit un quelconque droit à un tiers sur l’utilisation de la Marque et d’une manière générale sur tous emblèmes, modèles, sigles et signes distinctifs du Réseau.</p>
<p>L’utilisation de la Marque concédée lui est strictement personnelle.</p>
<p>La Marque ne pourra en aucun cas figurer dans la dénomination sociale du Franchisé, être inscrite à une quelconque rubrique de la Banque Carrefour des Entreprises ou au registre des personnes morales, ou figurer sur le libellé de ses comptes bancaires, sous quelque forme que ce soit. Le Franchisé s’engage ainsi à toujours apparaître et agir sous sa propre dénomination sociale et à faire usage de la Marque dans le seul cadre et sous les restrictions du Contrat.</p>
<p>L’ensemble des obligations de cette clause à la charge du Franchisé est au surplus souscrit par l’Associé qui s’y oblige, en se portant également fort de toute société commerciale ou tout groupement dans lequel il viendrait à participer, directement ou indirectement, à quelque titre que ce soit.</p>
<p>Les dispositions du présent article, à l’exception du premier alinéa, continueront à produire effet, nonobstant la cessation du Contrat, pour quelque cause que ce soit, tant à l’endroit du Franchisé qu’à celui de l’Associé leur vie durant, qu’il agisse directement ou indirectement, quelle que soit sa qualité, tant sur le Territoire que dans tout autre Etat.</p>
<p class="dip-l3"><u>3.2.3 Développement de la notoriété de la Marque</u></p>
<p>Le Franchisé s’engage à contribuer au développement et au maintien de la Marque. Il s’efforcera de communiquer sur la Marque et sur son entreprise en des termes positifs, en se conformant aux éléments de langage propres à la Marque, tels que définis dans le Manuel Opératoire. Le Franchiseur se tiendra à la disposition du Franchisé pour l’aider à répondre aux sollicitations des médias ou pour concevoir ses messages avant leur diffusion, cette coordination étant utile à l’homogénéité du discours public relatif à la Marque.</p>
<p>Le Franchisé s’interdit tout propos à caractère diffamatoire à l’endroit du Franchiseur et tout dénigrement susceptible d’affecter les Services, la Marque et/ou directement ou indirectement le Réseau. Toute violation de la présente clause constitue un manquement grave constitutif d’une tentative de déstabilisation du Réseau et justifie la résiliation sans préavis du Contrat aux torts du Franchisé dans les conditions définies à l’article 12.1.1 du Contrat.</p>
<p>Le Franchisé s’abstiendra de dire, de faire, ou, plus généralement, d’adopter une attitude qui serait de nature à nuire à l’image de la Marque, tant durant la période précontractuelle et contractuelle que pendant la période post-contractuelle.</p>
<p class="dip-l3"><u>3.2.4 Atteintes à l’usage de la Marque</u></p>
<p>Le Franchisé devra informer le Franchiseur sans aucun délai de toute atteinte à la Marque et/ou au concept qui serait le fait d’un tiers et dont il aurait connaissance, ainsi que de l’usage par des tiers de toute autre marque, enseigne et/ou dénomination sociale susceptible de prêter à confusion avec la Marque. Il fournira au Franchiseur toutes les informations qu’il possédera sur de telles utilisations ou contrefaçons.</p>
<p>Conformément à l’article 25 du Règlement (UE) 2017/1001 du 14 juin 2017 sur la marque de l’Union européenne, le titulaire de la Marque décidera seul de l’opportunité d’une action en contrefaçon. S’il juge une telle action nécessaire, il en assumera le coût et recueillera le bénéfice des éventuels dommages et intérêts pouvant être obtenus.</p>
<p>En outre, chacune des parties aura la faculté de poursuivre tout tiers en concurrence illicite, déloyale ou parasitaire dans la mesure de son intérêt et à ses seuls frais, risques et profits. Le Franchisé s’oblige cependant à obtenir l’accord préalable et écrit du Franchiseur avant l’introduction de toute action. Dans cette perspective, il lui adressera l’ensemble des pièces établissant les éléments de faits et de droit permettant de fonder la demande qu’il envisage de formuler en justice.</p>
<p class="dip-l3"><u>3.2.5 Enseignes</u></p>
<p>Le Franchisé devra, à ses frais, apposer et maintenir en façade de son local une ou des enseignes à la Marque, selon la Charte Architecturale.</p>
<p>Le Franchisé s’engage à faire le nécessaire en vue d’obtenir les autorisations administratives nécessaires à la pose de l’enseigne. Le Franchiseur ne pourra être tenu responsable de la non-obtention de ces autorisations ou de leur délai d’obtention.</p>
<p class="dip-l3"><u>3.2.6 Charte graphique - Supports de communication et Papèterie commerciale</u></p>
<p class="dip-intro">Le Franchiseur n’a pas développé de supports de communication spécifiques. Dans l’hypothèse où de tels supports sont développés, le Franchisé s’engage à le respecter comme suit :</p>
<p><em>Charte graphique</em></p>
<p>Le Franchisé devra impérativement respecter la Charte Graphique pour la diffusion des Services et Produits au sein et à partir du Point de Vente et qu’il devra respecter strictement.</p>
<p>Le Franchiseur conserve la propriété exclusive de la Charge Graphique et des supports accessibles ainsi que de l’identifiant, de sorte qu’au terme du Contrat, ceux-ci (et/ou copies de ceux-ci) seront restitués au Franchiseur.</p>
<p><em>Supports de communication – Papèterie commerciale</em></p>
<p>Afin de préserver l’identité de la Marque, et l’homogénéité de son image, le Franchisé reconnaît qu’il est nécessaire que l’ensemble des Supports de Communication et de la Papeterie Commerciale comportent la Marque et soient exactement conformes à la Charte Graphique.</p>
<p>C’est pourquoi le Franchisé reconnaît qu’il est nécessaire que la conception de l’ensemble des Supports de Communication et de la Papèterie Commerciale soit réalisée dans des conditions comparables et performantes, ce que seule une centralisation de ces tâches entre les mains du Franchiseur peut autoriser. C’est pourquoi le Franchisé s’oblige à faire concevoir la Papèterie Commerciale et les Supports de Communication par le Franchiseur ou tout fournisseur référencé à titre exclusif par le Franchiseur, aux conditions générales et particulières de vente et au tarif en vigueur chez le Franchiseur ou le(s) fournisseur(s) référencé (s) à titre exclusif à la date de la commande.</p>
<p>Le Franchisé pourra faire fabriquer les Supports de Communication et la Papèterie commerciale auprès de tout fournisseur référencé par le Franchiseur ou, le cas échéant, auprès du Franchiseur.</p>
<p>Le Franchisé pourra également faire fabriquer les Supports de Communication et la Papèterie commerciale auprès de tout fournisseur de son choix, sous réserve que ces documents soient conformes à la Charte Graphique communiquée par le Franchiseur.</p>
<p>Le Franchisé s’engage dans ce cas à faire valider préalablement par écrit le bon à tirer et les tirages par le Franchiseur afin que ce dernier puisse s’assurer du respect de la Charte Graphique, lesquels seront réputés agréés par le Franchiseur en cas d’absence de réponse du Franchiseur dans un délai de quinze (15) jours suivant la communication par le Franchisé des bons à tirer et des tirages au Franchiseur. En cas de défaut de conformité des Supports de Communication et/ou de la Papeterie commerciale reproduisant la Marque, ainsi fabriqués par un tiers non référencé par le Franchiseur, le Franchisé ne pourra en faire usage et sera tenu de les détruire à ses seuls frais, en supportant seul toute conséquence. Ceci n’est pas valable si le franchiseur ne donne son désaccord andéans les délais prévu de (15) jours.</p>
<p>Le Franchiseur se réserve expressément le droit de modifier à tout moment la forme et/ou la présentation de tous éléments de la Charte Graphique, impliquant la modification des Supports de Communication et/ou de la Papeterie commerciale utilisant les éléments de la Charte Graphique.</p>
<p>Il notifiera ces modifications au Franchisé, qui devra prendre toutes mesures nécessaires à leur application, en bénéficiant pour ce faire des préavis commerciaux d’usage.</p>
<p>Afin de préserver l’Image de Marque et préserver l’identité commune du Réseau, les Supports de Communication et la Papèterie Commerciale utilisant les éléments de la Charte Graphique de la Marque sont conçus par le Franchiseur ou les fournisseurs référencés par le Franchiseur. Le Franchisé n’a pas le droit de modifier ou de compléter les Supports de Communication et la Papèterie Commerciale conçus par le Franchiseur ou par les fournisseurs référencés par le Franchiseur sans en avoir obtenu au préalable l’accord écrit.</p>
<p class="dip-l3"><u>3.2.7 Affichage de la qualité de commerçant indépendant</u></p>
<p>La dénomination « L’ATELIER BY » devra figurer sur les documents publicitaires, commerciaux ou sociaux du Franchisé, sans aucune exception, précédée des mots en caractère suffisamment importants et apparents « Société {{ franchise_denomination }} – commerçant indépendant, membre du réseau « L’ATELIER BY », de manière à ce qu’elle ne puisse être confondue avec le nom ou la dénomination propre du Franchisé qui sera toujours tenu de faire état de son propre nom et de sa propre adresse, en particulier dans tous les documents et papiers commerciaux, sociaux ou publicitaires.</p>
<p>Le nom ou la dénomination sociale du Franchisé devra apparaître sur tous les documents sociaux, commerciaux ou publicitaires de ce dernier, pour que les tiers ne puissent avoir aucun doute sur l’identité du propriétaire responsable du Point de Vente du Franchisé et la nature de sa relation avec le Franchiseur.</p>
<p>Le Franchisé devra également apposer visiblement dans le Point de Vente et à l’extérieur de celle-ci, une affiche/plaque mentionnant son statut de Franchisé indépendant, par adjonction à son propre nom et à la Marque « L’ATELIER BY », et dont le modèle pourra être fourni par le Franchiseur.</p>
<h3>4 MISE A DISPOSITION DU SAVOIR-FAIRE</h3>
<h4>4.1 Formation au Savoir-Faire</h4>
<p class="dip-l3"><u>4.1.1 Formation initiale</u></p>
<p><em>Obligations du Franchiseur</em></p>
<p>Le Franchiseur assurera, lui-même ou par l’intermédiaire de tous prestataires de son choix, la formation initiale du Franchisé, du/des Responsable(s) du Point de Vente dans la connaissance du Savoir-Faire.</p>
<p>Cette formation, dont la durée est définie à l’article 26.3.1 du Contrat, se déroulera en tout lieu et aux dates désignées par le Franchiseur ou toute société tierce choisie par le Franchiseur, et pourra prendre toutes formes définies par le Franchiseur.</p>
<p>La formation initiale du Franchisé et du/des Responsable(s) est comprise dans la redevance initiale forfaitaire.</p>
<p><em>Obligations du Franchisé</em></p>
<p>Le Franchisé s’engage à suivre la formation initiale telle que prévue à l’article 4.1.1 ci-dessus. Il prend un engagement d’assiduité. Le Franchisé se porte fort du respect du suivi de la formation initiale ci-dessus définie par le(s) Responsable(s).</p>
<p>L’exploitation du Point de Vente ne pourra commencer qu’après que le Franchisé et/ou le Responsable aura(ont) suivi la formation initiale. De même, l’exploitation du Point de Vente ne pourra être confiée qu’à une personne ayant suivi la formation initiale.</p>
<p>De même, le personnel du Point de Vente visé à l’article 26.3.1 ne pourra intégrer son poste de travail qu’après avoir suivi la formation initiale.</p>
<p>Le Franchisé s’engage à Notifier au Franchiseur, tout remplacement ou toute nouvelle embauche de Responsable, avant leur date d’entrée en fonction, et dans un délai d’une durée minimum de la durée du la formation initiale correspondant au poste concerné, afin de permettre au Franchiseur d’organiser leur formation initiale.</p>
<p>Aussi, à l’issue de la formation initiale du Franchisé, du/des Responsable(s), un test dont les modalités sont définies par le Franchiseur dans le Manuel Opératoire sera remis par ce dernier au Franchisé et/ou au(x) Responsable(s). Les tests seront considérés comme satisfaisants selon les modalités définies par le Franchiseur.</p>
<p>Par ailleurs, les Parties pourront convenir d’une formation supplémentaire du/des Responsable(s), facturé selon les montants figurant à l’article 26.3.1 du Contrat.</p>
<p><em>Obligations du cessionnaire</em></p>
<p>En cas de cession du Point de Vente sous quelque forme que ce soit, et notamment en cas de cession de fonds de commerce, ou de transfert de la majorité des parts ou actions de la société propriétaire du Point de Vente dans le cadre des articles 10 et 11 du Contrat, il est expressément convenu que le cessionnaire devra suivre la formation initiale définie à l’article 4.1.1 du Contrat et selon les modalités définies aux articles 4.1.1 et 26.3.1 du Contrat ainsi que par le Franchiseur ou celles, y compris de tarifs, qui seraient en vigueur dans le Réseau à la date de la cession. Le Franchisé se porte fort du respect de cet engagement par le cessionnaire.</p>
<p class="dip-l3"><u>4.1.2 Formation permanente au Savoir-faire</u></p>
<p>(a) <em>Obligations du Franchiseur</em></p>
<p>Le Franchiseur pourra proposer au Franchisé et/ou au Responsable et à son personnel des formations destinées à permettre au Franchisé et à son personnel de s’adapter et de mettre en œuvre toute évolution du Savoir-Faire.</p>
<p>Ces formations se dérouleront aux lieux, dates et modalités fixés par le Franchiseur ou toute société tierce choisie par le Franchiseur.</p>
<p><em>Obligations du Franchisé</em></p>
<p>Le Franchisé s’engage à assister aux formations permanentes, à raison de 5 (cinq) jours maximum par an, et s’engage à payer le prix défini à l’article 26.3.2 du Contrat. Le Franchisé se porte fort du respect du suivi, par le Responsable, de la formation permanente ci-dessus définie.</p>
<h4>4.2 Manuel opératoire</h4>
<p class="dip-l3"><u>4.2.1 Formalisation du Savoir-faire</u></p>
<p>Le Franchisé reconnaît la nécessité d’appliquer le Savoir-Faire et s’engage à appliquer et respecter le Savoir-Faire pour l’exploitation de son Point de Vente.</p>
<p>Le Franchiseur a mis au point un Manuel Opératoire qui constitue une expression de la formalisation écrite du Savoir-Faire et permet son identification. Le Manuel Opératoire peut contenir mais ne contient pas obligatoirement la Charte Architecturale et la Charte Graphique.</p>
<p>Pour faire bénéficier le Franchisé des évolutions du Savoir-Faire, les différents éléments du Manuel Opératoire seront, si cela apparaît nécessaire au Franchiseur, actualisés par le Franchiseur qui informera le Franchisé de toutes les adaptations du Savoir-Faire, lesquelles seront communiquées par le Franchiseur au Franchisé. Il n’est contractualisé aucune fréquence d’actualisation du Manuel Opératoire.</p>
<p>Le Franchisé reconnaît expressément au Franchiseur des droits d’auteur réservés sur le contenu du Manuel Opératoire. Toute copie partielle ou totale du Manuel Opératoire constitue une contrefaçon.</p>
<p>Le Franchisé reconnaît l’extrême confidentialité de tous les éléments du Manuel Opératoire, auxquels s’appliquera la clause de confidentialité inclue à l’article 14 du Contrat. Il s’interdit ainsi toute copie ou toute transmission, sous quelque forme que ce soit, de tout ou partie du Manuel Opératoire à des tiers non autorisés sans avoir reçu préalablement une autorisation écrite du Franchiseur.</p>
<p>La remise du Manuel Opératoire sera effectuée par la remise au Franchisé d’un accès au fichier via un système informatique en permettant la consultation à distance, à titre de dépôt gratuit, et dont le Franchisé aura accusé réception.</p>
<p>Il est expressément précisé que le Franchiseur conserve la propriété exclusive du Manuel Opératoire.</p>
<p>Le défaut de prise de mesures propres à assurer la confidentialité du Manuel Opératoire et leur utilisation par le seul Franchisé, comme leur communication à tout tiers constitue une violation de la clause de confidentialité stipulée à l’article 14 du Contrat.</p>
<p class="dip-l3"><u>4.2.2 Evolution du Savoir-faire</u></p>
<p>Le Savoir-faire a un caractère évolutif. Le Franchisé reconnaît et accepte expressément le caractère intrinsèquement évolutif du Savoir-Faire. Il s’engage en conséquence à appliquer immédiatement toute modification apportée par le Franchiseur, qui pourra seul introduire une modification du Savoir-Faire.</p>
<p>Le Franchisé reconnaît expressément que la définition du Savoir-Faire ainsi que de ses évolutions appartient au seul Franchiseur. Le Franchisé s’engage en conséquence à appliquer toute évolution du Savoir-Faire qui lui serait communiquée par le Franchiseur, quand bien même le Franchisé n’approuverait pas les évolutions du Savoir-Faire initiée par le Franchiseur, notamment dans l’hypothèse où le Franchisé considèrerait que les évolutions du Savoir-Faire communiquées ne seraient pas prises dans l’intérêt supérieur du Réseau.</p>
<p>Le Franchisé reconnaît que le Franchiseur a seul la maîtrise de l’évolution du Savoir-Faire. Il admet que cette évolution peut comprendre l’adjonction éventuelle de nouveaux Services et/ou Produits, de nouvelles procédures, techniques et nouveaux outils. En cas d’adjonction de nouveaux services et/ou produits, il s’engage à les proposer sans délai à sa clientèle.</p>
<h4>4.3 Assistance initiale</h4>
<p class="dip-l3"><u>4.3.1 Assistance à la sélection de l’emplacement du Point de Vente par le Franchisé</u></p>
<p>Le Franchisé recherchera seul l’emplacement de son Point de Vente selon les spécifications (typologie d’implantation, surface, forme, linéaire de vitrine, flux) fournies par le Franchiseur assurant une standardisation minimum de l’image de la Marque. Aussi, le Franchisé s’oblige à respecter les préconisations et spécifications de typologie minimum qui lui sont communiquées par le Franchiseur pour la sélection de l’emplacement du Point de Vente, dans le but de préserver l’homogénéité de l’image du Réseau.</p>
<p>Le Franchiseur ou tout tiers mandaté à cet effet, vérifiera la conformité du Point de Vente aux préconisations et spécifications communiquées au Franchisé, par une visite du Point de Vente, ou à distance, sur la base de photographies, plans et informations du Point de Vente transmises par le Franchisé ou tout autre élément que le Franchiseur pourrait solliciter.</p>
<p>Cette approbation ne constitue en aucun cas une garantie de conformité du local à la règlementation en matière de construction ou d’urbanisme, de ses qualités intrinsèques, de sa commercialité, de la capacité du Franchisé à réaliser un chiffre d’affaires à partir de ce local ou autre. Le Franchisé restera seul responsable du choix de l’emplacement du Point de Vente.</p>
<p class="dip-l3"><u>4.3.2 Assistance à l’agencement et la décoration du Point de Vente</u></p>
<p>(a) <em>Agencement initial et décoration du Point de Vente</em></p>
<p>L’architecture, l’agencement et la décoration doivent répondre à des normes spécifiques définies par le Franchiseur auxquelles le Franchisé est tenu de se conformer, et que le Franchiseur communiquera au Franchisé dans la Charte Architecturale et dans la Charte Graphique que le Franchisé s’engage à respecter pour l’aménagement du Point de Vente.</p>
<p>Le Franchisé s’engage à faire le nécessaire en vue d’obtenir les autorisations administratives nécessaires au démarrage des travaux d’agencement du Point de Vente, tels que, sans que cette liste soit limitative, les autorisations de pose de l’enseigne, de modification de la façade, de terrasse ouverte ou fermée, ou de pose de parquet, étant rappelé que le Point de Vente devra ouvrir au public dans un délai maximum fixé à l’article 24 du Contrat. Le Franchiseur ne pourra être tenu responsable ni encourir aucun grief du fait de la non-obtention de ces autorisations, laquelle placerait le Franchisé en situation d’inexécution contractuelle.</p>
<p>A la demande du Franchisé, le Franchiseur pourra assister le Franchisé dans ses démarches.</p>
<p>En vue d’assurer l’homogénéité de l’image du Réseau, de son identité et de sa réputation, le Franchisé s’engage à recourir à l’Architecte pour la réalisation des plans d’adaptation des éléments de la Charte Architecturale au local et les plans d’exécution des travaux et s’engage à respecter les plans établis par celui-ci.</p>
<p>Le Franchisé pourra recourir à tout maître d’œuvre de son choix, et aura le libre choix des entreprises intervenantes pour l’exécution des travaux.</p>
<p>A l’issue des travaux, qui devront être effectués dans le délai fixé à l’article 24 du Contrat, le Franchiseur ou tout tiers mandaté à cet effet, vérifiera, par une visite du Point de Vente, que les travaux effectués sont absolument conformes aux plans d’adaptation et d’exécution et à l’identité visuelle d’un Point de Vente sous l’Enseigne, avant le démarrage de l’exploitation. Il pourra également vérifier la conformité du Point de Vente aux préconisations et spécifications communiquées au Franchisé, à distance, sur la base de photographies, plans et informations du Point de Vente transmises par le Franchisé ou tout autre élément que le Franchiseur pourrait solliciter ou par une visite du Point de Vente. Cette vérification ne porte que sur cet aspect et n’emporte aucune validation ou assurance des travaux effectués et de leur conformité aux règles de l’art. Cette vérification ne constitue pas plus dans l’esprit des Parties un cas d’agrément du local, lequel ne saurait se déduire du simple respect et du contrôle du respect de prescriptions architecturales pour l’aménagement du Point de Vente, cette stipulation n’ayant aucun autre objet que d’assurer pour le public une homogénéité de l’image de la Marque.</p>
<p>L’exploitation du Point de Vente ne pourra débuter, et le Point de Vente ne pourra être ouvert au public, en l’absence de conformité de l’agencement et/ou de l’aménagement du Point de Vente à la Charte Architecturale. Dans ce cas, le Franchisé devra entreprendre tous travaux rectificatifs dans les plus brefs délais, afin de respecter le délai fixé à l’article 24 du Contrat.</p>
<p>Tous les frais d’agencement, d’aménagement et de signalétique du Point de Vente, et d’une manière générale tous les frais liés aux travaux nécessaires pour son ouverture et son exploitation seront engagés et supportés par le Franchisé.</p>
<p>Le Franchisé assume seul la responsabilité de la réception des travaux. Le Franchiseur ne saurait encourir aucune responsabilité du fait des travaux réalisés.</p>
<p><em>Evolution </em></p>
<p>Le Franchisé reconnaît l’importance et la nécessité de l’adaptation de l’image de la Marque et du Réseau à l’évolution du marché et de la clientèle. Il reconnaît en conséquence la nécessité d’avoir à procéder à des modifications des aménagements intérieurs et extérieurs du Point de Vente qui résulteraient d’une évolution de la Charte Architecturale postérieure à l’agencement initial du Point de Vente réalisé en exécution du point 4.3.2 (a) ci-dessus.</p>
<p class="dip-intro">Le Franchiseur pourra exiger du Franchisé qu’il procède à des travaux de mise au concept du Point de Vente, dès lors que les prescriptions architecturales du Franchiseur auraient évolué. Ces travaux devront être réalisés dans un délai de six (6) mois à compter de la demande adressée par le Franchiseur. Il ne pourra toutefois pas imposer au Franchisé des travaux dont le coût serait d’un montant supérieur au montant des travaux réalisés pour l’agencement initial du Point de Vente, amortis à la date de Notification par le Franchiseur de la demande d’exercice du présent article, pour les travaux de gros, second œuvre, d’agencement et de mise aux normes. Cette somme sera réévaluée annuellement, à la date anniversaire du Contrat, en fonction de l’indice du coût de la construction (ICC) tel que publié par l’ABEX, en application de la formule suivante :</p>
<p style="text-align:center">C1 = <u>C0 xICC1</u></p>
<p style="text-align:center">ICC0</p>
<p>C1 = coût révisé</p>
<p>C0 = coût d’origine, fixé au présent article</p>
<p>ICC0 = dernier indice ABEX publié à la date de la précédente révision ou indice d’origine (dernier indice publié à la date de signature du Contrat)</p>
<p>ICC1 = dernier indice ICC publié à la date de la révision.</p>
<p>Dans l’hypothèse où le Franchiseur demande au Franchisé de procéder à ces transformations à compter de la 5ème (cinquième) année glissante suivant la signature du Contrat, un nouveau contrat conforme au contrat alors en vigueur dans le Réseau d’une durée de neuf (9) années sera signé avec le Franchisé à compter de la réalisation des travaux, à moins que le Franchisé ne préfère que le Contrat prenne fin au Terme.</p>
<p>Ne sont pas compris dans cette somme les frais d’entretien courants tel que peinture, entretien des sols, climatisation et électricité que le Franchisé devra engager pour maintenir l’image du Point de Vente.</p>
<p><em>Approvisionnement en Mobilier</em></p>
<p>Le Franchisé reconnaît que la franchise « L’ATELIER BY » suppose une standardisation de l’image de Marque. Le Franchisé s’engage à ce que l’agencement intérieur et extérieur du Point de Vente respecte la décoration spécifique des Points de Vente du Réseau et à se mettre en harmonie avec les normes fixées par le Franchiseur en utilisant le Mobilier. La Charte Architecturale et l’agencement se caractérise par une architecture, un code couleur et des dessins spécifiques, dans lesquels le Mobilier, qui est spécifique et exclusif, s’insère selon une disposition établie.</p>
<p>Pour ces raisons, et puisqu’ils sont indispensables au maintien de l’identité de la Marque, et conçus spécialement pour être associés à l’exploitation de celle-ci, le Franchisé s’oblige à s’approvisionner exclusivement auprès du Franchiseur et/ou de ses fournisseurs référencés pour l’acquisition du Mobilier, aux conditions générales et particulières de vente et au tarif en vigueur chez le Franchiseur et/ou ses fournisseurs référencés à la date de la commande.</p>
<p>Il est expressément rappelé que la liste du Mobilier pourra évoluer, ce que le Franchisé accepte expressément. Le Franchiseur pourra ainsi modifier unilatéralement cette liste, l’augmenter ou retirer provisoirement ou définitivement certains éléments du Mobilier. Il ne pourra imposer, en cours de Contrat, au Franchisé, pour l’exploitation du Point de Vente, d’acquérir du mobilier pour une somme excédant 300 € par mètre carré et par période de quatre (4) années. Ces demandes d’évolution pourraient être réalisées une ou plusieurs fois au cours de chaque période de quatre (4) années, calculées à compter de la date de signature du Contrat, sous réserve que le montant total ne dépasse ce seuil ainsi défini.</p>
<p>En toute hypothèse, le Franchisé devra respecter de manière exacte les prescriptions du Franchiseur concernant le mobilier du Point de Vente, telles que décrites dans la Charte Architecturale.</p>
<p><em>Entretien des agencements et de l’aménagement du Point de Vente</em></p>
<p>En vue d’assurer l’homogénéité du Réseau, son identité et sa réputation le Franchisé s’engage, pendant l’exécution du Contrat, à entretenir et à maintenir en parfait état d’entretien les sols, les murs, les peintures ainsi que le Mobilier et les éléments d’agencement et d’aménagement autres que le Mobilier.</p>
<p class="dip-l3"><u>4.3.3 Aide à l’ouverture du Point de Vente</u></p>
<p>L’ouverture du Point de Vente est suivie de la période de lancement définie à l’article 4.5 du Contrat, pendant laquelle le Franchiseur met à la disposition du Franchisé un garant d’ouverture chargé de l’assister dans la mise en œuvre du Savoir-Faire, conformément au Manuel Opératoire.</p>
<h4>4.4 Assistance commerciale et appui permanent</h4>
<p class="dip-l3"><u>4.4.1 Assistance informatique et données</u></p>
<p>Le Franchiseur indiquera au Franchisé un ou des logiciels informatiques développés par lui-même ou un ou des tiers, disponible sur le marché et dont l’usage est requis pour assurer une image de la Marque.</p>
<p>Le Franchisé reconnaît qu’ils sont nécessaires pour la gestion du Point de Vente et globalement du Réseau, que les différents Points de Vente qui le composent disposent d’outils informatiques uniformisés, compatibles tant en termes de langages informatiques que de gestion des procédures. C’est pourquoi le Franchisé s’engage exclusivement à louer le ou les Logiciels au(x) éditeurs tiers, lesquels sont susceptibles de diffuser les Logiciels auprès d’autres personnes que les membres du Réseau, qui sera(ont) référencé(s) par le Franchiseur, et à respecter les dispositions du Manuel Opératoire relatives au Logiciel et au matériel informatique requis.</p>
<p>Le Franchisé se conformera à toutes les instructions de l’éditeur du Logiciel concernant les modalités d’utilisation du Logiciel.</p>
<p>(a) <u>Evolutions du Logiciel et des fonctionnalités</u></p>
<p>Le Logiciel fonctionne par le biais d’un accès distant, lequel nécessite l’accès par le Franchisé au réseau Internet. Cet accès internet n’est pas compris dans le Contrat et devra être fourni par un opérateur de télécommunications tiers sous sa seule responsabilité, selon le libre choix du Franchisé. Le Franchisé prend l’engagement de souscrire un contrat d’accès au réseau internet lui garantissant toujours un débit suffisant pour permettre le fonctionnement rapide et efficace du Logiciel, selon les meilleures pratiques techniques disponibles sur le marché.</p>
<p>Le Franchisé déclare accepter les fonctionnalités décrites ci-dessus et donner d’ores et déjà son accord aux évolutions de fonctionnalités qui pourront être apportées au Logiciel.</p>
<p>Le Franchisé devra appliquer les modifications apportées au Logiciel, la ou les nouvelles versions du Logiciel, et le ou les nouveaux logiciels déployés au sein du Réseau, et ce dès leur date de mise à disposition, telle qu’elle sera communiquée au Franchisé par le Franchiseur ou l’éditeur du Logiciel. Le Franchisé donne par ailleurs d’ores et déjà son accord à tout changement de logiciel qui serait initié par le Franchiseur dans le cadre de l’exécution du Contrat, le nouveau logiciel choisi par le Franchiseur s’imposant au Franchisé. Si le Franchisé refusait d’utiliser le ou les nouveaux logiciels ou la nouvelle version du Logiciel, le Franchiseur pourra considérer que le Franchisé a commis un manquement grave aux obligations résultant du Contrat et pourra mettre en œuvre la clause résolutoire expresse, et poursuivre la résiliation du Contrat en application de l’article 12.1.2 du Contrat.</p>
<p>Le Franchisé s’oblige à toujours disposer d’un Logiciel en bon état d’usage et permettant l’exploitation du Point de Vente, conformément aux dispositions du Manuel Opératoire.</p>
<p>Le Franchisé versera directement à l’éditeur du Logiciel le prix correspondant à l’achat ou à l’installation du Logiciel et/ou la redevance afférente à l’utilisation et/ou la maintenance du Logiciel aux conditions tarifaires en vigueur chez l’éditeur du Logiciel.</p>
<p>Le Franchisé s’engage à toujours disposer d’un matériel informatique compatible avec le Logiciel, ou tout nouveau logiciel qui lui serait substitué, et permettant l’utilisation de celui-ci selon les prescriptions du Franchiseur ou de l’éditeur du Logiciel. Le Franchisé sera responsable de l’entretien et de la maintenance de ce matériel.</p>
<p>(b) <em><u>Données</u></em></p>
<ul>
<li><strong><em><u>Base de données</u></em></strong></li>
</ul>
<p>L’ensemble des données traitées par le Logiciel et de manière générale traitées suite à la mise en œuvre de tout outil de collecte dans la mesure où leur collecte a été permise par le positionnement et la notoriété de la Marque, constituent une base de données unique dont le Franchiseur est considéré comme le producteur au sens légal du terme.</p>
<p>Cette base de données comprend des données de toute nature y compris des données à caractère personnel (ci-après « DCP »). Le Franchiseur pourra en faire tout usage, en sa qualité de titulaire du droit du producteur de base de données, sous réserve de toutes stipulations contractuelles prévues aux présentes.</p>
<p>En conséquence, en sa qualité de titulaire du droit du producteur de base de données, mais aussi compte tenu de la notoriété de la Marque constituant un vecteur d’attraction de la clientèle, le Franchiseur consent au Franchisé pour l’exploitation de son activité, un droit d’usage de ladite base sur l’ensemble des éléments la composant dans les conditions prévues au Contrat, et ce pendant toute la durée du Contrat.</p>
<ul>
<li><strong><em><u>Données à caractère personnel</u></em></strong></li>
</ul>
<p>Le Franchiseur, en sa qualité de professionnel, qui met en œuvre quotidiennement le traitement de DCP dans le cadre de l’exercice de son activité, intervient à titre de responsable de traitement au sens de la règlementation applicable.</p>
<p>Lorsque le Franchisé exploite les données collectées dans la base de données du Franchiseur, il intervient en tant que sous-traitant au sens de cette même règlementation.</p>
<p>Intégrant le Réseau du Franchiseur, le Franchisé accepte de déléguer le choix du Logiciel au Franchiseur pour permettre une homogénéité de traitements des données, y compris ceux portant sur les DCP que le Franchisé collecte.</p>
<p>Le Franchisé sera par ailleurs responsable d’intégrer les DCP qu’il aura collectées dans ses propres bases de données, dans la base de données du Franchiseur.</p>
<p>Le Franchisé s’assurera auprès des personnes dont les données sont collectées qu’elles ont donné leur consentement non seulement à la collecte de leurs données mais également au transfert de données au Franchiseur.</p>
<p>Le Franchisé sera seul responsable des obligations lui incombant du fait de l’exploitation de ses bases de données propres, et interviendra à ce titre en tant que responsable de traitement au sens de la règlementation applicable.</p>
<p>Lorsque le Contrat cessera de produire ses effets, le Franchisé ne pourra plus avoir accès à la base de données du Franchiseur et devra restituer ou détruire les données qui y sont collectées.</p>
<p>Toutefois, le Franchiseur pourra conserver les données qu’il aura collectées dans sa propre base de données du fait de l’exploitation du Point de Vente.</p>
<p>Le Franchisé s’engage sans que cette liste ne soit exhaustive, à tenir ses registres des traitements, à mettre en œuvre les éventuelles études d’impact nécessaires, à respecter les droits des personnes dont les données personnelles sont collectées (droit à l’information, droit d’accès, droit de rectification, droit à la portabilité, droit d’opposition, droit à l’effacement des données, droit à la limitation du traitement) ainsi que, de façon générale, à prendre les mesures nécessaires pour assurer la confidentialité et la sécurité des données à caractère personnel dont il a la responsabilité, à prêter plus particulièrement attention aux éventuelles mentions que ses salariés pourraient porter sur les personnes dont les données sont collectées dans le cadre de leur activité, source de responsabilité et susceptible de porter atteinte à la réputation du Réseau, et se conformer aux lignes directrices et recommandations de l’Autorité de protection des données.</p>
<p>Conformément à l’article 32 du Règlement général sur la protection des données n°2016/679 du 27 avril 2016, et l’article 50 de la loi belge du 30 juillet 2018 relative à la protection des personnes physiques à l'égard des traitements de données à caractère personnel ,chacune des Parties garantit avoir mis et mettre en œuvre, pendant toute la durée du Contrat, toutes les mesures techniques et d’organisation liées à la sécurité et à la confidentialité nécessaires à la protection desdites DCP, notamment aux fins d’éviter leur destruction fortuite ou illicite, perte, altération, divulgation ou accès non autorisé.</p>
<p>Ces mesures doivent assurer, compte tenu de l’état de l’art et des coûts liés à leur mise en œuvre, un niveau de sécurité approprié au regard des risques présentés par le traitement et la nature des données à protéger.</p>
<p>Chacune des Parties s’engage à avoir mis en place un programme de formation de ses salariés au regard des enjeux de la protection des données à caractère personnel, portant notamment sur le respect des mesures de sécurité et le respect des finalités de traitement dont elle dispose en vertu du Contrat.</p>
<p class="dip-l3"><u>4.4.2 Animation du Réseau</u></p>
<p>Le Franchiseur pourra organiser des réunions, selon le rythme et les modalités qu’il déterminera, afin notamment d’indiquer au Franchisé les évolutions du Savoir-Faire et de l’image de la Marque.</p>
<p>Le Franchisé s’engage à assister à l’ensemble des réunions, à ses frais, lesquelles pourront prendre la forme de téléconférences o u de visioconférences.</p>
<p class="dip-l3"><u>4.4.3 Visites et enquêtes</u></p>
<p>(a) <em>Visites</em></p>
<p>Le Franchiseur, ayant clairement défini le Savoir-Faire, pourra effectuer ou faire effectuer par tout tiers des visites annoncées ou impromptues afin de s’assurer du respect de l’image de la Marque, du Savoir-Faire et du Manuel Opératoire, y compris en recourant à la technique du client mystère.</p>
<p>Le rythme de ces contrôles (autocontrôle quotidien, visites du consultant et de la Marque, client mystère, visites surprises) est décrit dans la grille des contrôles du Réseau (annexe 18 du DIP).</p>
<p>Le Franchisé s’engage à laisser un libre accès au Point de Vente et à toutes ses parties au représentant du Franchiseur (ou à ses prestataires) afin de lui permettre d’effectuer sa visite dans des conditions normales.</p>
<p>A l’issue de la visite, le représentant du Franchiseur remplira un bordereau de visite, qui sera signé par le Franchisé. En cas de refus de signature, le Franchiseur Notifiera le compte rendu de visite au Franchisé qui pourra en retour Notifier ses observations dans les dix (10) jours de la Notification du compte-rendu. A défaut d’observations formulées dans ce délai, les termes du compte-rendu seront tenus pour exacts et ne pourront plus être contestés par le Franchisé.</p>
<p>(b) <em>Enquêtes</em></p>
<p>Le Franchisé accepte, dans l’intérêt du Réseau et de l’exploitation du Point de Vente, que le Franchiseur puisse procéder si bon lui semble à des enquêtes auprès des clients du Point de Vente au moyen de tous questionnaires, et selon tous moyens habituels en pareille matière, soit, sans que cette liste soit exhaustive, par sondage, enquête téléphonique, questionnaire adressé par courrier y compris électronique ou formulaire en ligne sur le réseau Internet.</p>
<h4>4.5 Période de lancement</h4>
<p class="dip-l3"><u>4.5.1 Objet</u></p>
<p>Le Franchisé reconnaît que les six (6) premières semaines d’exploitation du Point de Vente constituent une période de lancement déterminante pour la performance durable du Point de Vente (la « Période de Lancement »).</p>
<p class="dip-l3"><u>4.5.2 Garant d’ouverture</u></p>
<p>Pendant la Période de Lancement, le Franchiseur met à la disposition du Franchisé, au Point de Vente et à temps plein, un garant d’ouverture chargé de l’application des procédures du Réseau, conformément au Manuel Opératoire. Cette prestation est comprise dans la redevance forfaitaire initiale visée à l’article 8.1 du Contrat.</p>
<p class="dip-l3"><u>4.5.3 Paramètres d’exploitation</u></p>
<p>Pendant la Période de Lancement, les paramètres d’exploitation suivants sont déterminés par le Franchiseur : volumes de production par famille de produits, assortiment, horaires d’ouverture, effectif minimum par créneau et standards de présentation. Le Franchisé, qui demeure responsable de l’exploitation du Point de Vente et de son personnel, s’engage à les appliquer intégralement et à ne pas les réduire ni les modifier de sa propre initiative.</p>
<p>Toute demande d’adaptation est adressée au garant d’ouverture et tranchée par le Franchiseur dans un délai de quarante-huit (48) heures.</p>
<p class="dip-l3"><u>4.5.4 Fin de la Période de Lancement</u></p>
<p class="dip-intro">La Période de Lancement prend fin à l’issue de six (6) semaines, ou à une date antérieure si le Point de Vente atteint les indicateurs de performance suivants :</p>
<ul>
<li>un taux de rupture avant 17 heures inférieur à {{ lancement_rupture_max }} ;</li>
<li>un écart entre la production réalisée et la production planifiée compris dans une fourchette de plus ou moins {{ lancement_ecart_production }} ;</li>
<li>un panier moyen et un nombre de tickets par heure au niveau cible communiqué par le Franchiseur avant l’ouverture.</li>
</ul>
<p>Lorsque ces indicateurs sont atteints avant le terme des six (6) semaines, la présence du garant d’ouverture peut être réduite à partir de la quatrième semaine.</p>
<p class="dip-l3"><u>4.5.5 Prolongation</u></p>
<p>Si ces indicateurs ne sont pas atteints au terme des six (6) semaines, la Période de Lancement est prolongée par tranches d’une (1) semaine jusqu’à leur atteinte, dans la limite de {{ lancement_prolongation_max }} supplémentaires, et le Franchiseur en analyse la cause avec le Franchisé. Le coût de la prolongation est à la charge du Franchisé.</p>
<p class="dip-l3"><u>4.5.6 Évaluation du Franchisé</u></p>
<p style="color:#B42318">À la fin de la Période de Lancement, le garant d’ouverture remet au Franchiseur une évaluation écrite du Franchisé, dont une copie est communiquée au Franchisé. Cette évaluation est prise en compte pour l’accès du Franchisé au parcours tremplin du Réseau.</p>
<p class="dip-l3"><u>4.5.7 Manquement</u></p>
<p>Le non-respect par le Franchisé des paramètres d’exploitation fixés pendant la Période de Lancement constitue un manquement à ses obligations contractuelles au sens de l’article 12.1.2 du Contrat.</p>
<h3>5 EXPLOITATION DU POINT DE VENTE</h3>
<h4>5.1 Respect de l’image de Marque et du Savoir-Faire</h4>
<p class="dip-l3"><u>5.1.1 Respect général de l’image de Marque et du Savoir-Faire</u></p>
<p class="dip-intro">Le Franchisé reconnaît la nécessité, dans l’intérêt du Réseau et chacun de ses membres, pour préserver l’image de la Marque, de respecter scrupuleusement le Manuel Opératoire. Il s’engage à :</p>
<ul>
<li>assurer un service de qualité irréprochable à la clientèle ;</li>
<li>veiller à la conservation de l’image de la Marque qui est pour le public un standard de qualité et en particulier, veiller à respecter le positionnement de la Marque ;</li>
<li>se conformer au Savoir-Faire et au Manuel Opératoire, dans toutes leurs dimensions et leurs adaptations ;</li>
<li>maintenir le Point de Vente ouvert et exploité, veiller au parfait état du Point de Vente, tant à l’intérieur qu’à l’extérieur, procéder à toute déclaration ou formalité et obtenir toute autorisation, habilitation et agrément nécessaires à l’exploitation du Point de Vente ;</li>
<li>veiller à ce que sa réputation commerciale ne soit pas suspectée ;</li>
<li>n’adopter en aucune circonstance un comportement qui puisse nuire à l’image de la Marque et à la réputation de l’Enseigne.</li>
</ul>
<p class="dip-l3"><u>5.1.2 Vente et promotion des ventes</u></p>
<p>(a) <em>Prix de vente</em></p>
<p>Le Franchisé est un commerçant indépendant. A ce titre, il détermine librement ses prix de vente et dispose de la maîtrise de ses marges.</p>
<p>Toutefois, l’unité du réseau suppose une cohérence en termes d’image de Marque. Le prix de vente des Produits est l’un des facteurs déterminant cette cohérence et impacte directement l’image de la Marque.</p>
<p>En conséquence, le Franchiseur communiquera au Franchisé les prix de revente maximaux conseillés, étant précisé que le Franchisé devra respecter ces prix maximaux et ne pourra fixer ses prix qu’à la baisse.</p>
<p>(b) <em>Opérations promotionnelles</em></p>
<p>En sa qualité de membre du Réseau sous l’Enseigne, le Franchisé sera destinataire d’informations sur la politique de promotion des Services et/ou des Produits objet d'une communication publique. A ce titre, il recevra du Franchiseur au cas par cas, les annonces des opérations promotionnelles à venir sur une périodicité définie par le Franchiseur.</p>
<p>Le Franchisé s’engage à mettre en œuvre l’ensemble des opérations promotionnelles qui seront initiées par le Franchiseur et n’ayant aucun impact sur les prix de vente des Services et/ou des Produits et/ou sur ses marges réalisées dans le cadre de l’exploitation du Point de Vente.</p>
<p>Le Franchisé s’engage par ailleurs à mettre en œuvre l’ensemble des opérations promotionnelles initiées par le Franchiseur et qui influeraient sur les prix des ventes des Services et/ou des Produits, afin de ne pas nuire à l’image de la Marque, dès lors que la durée de la totalité de ces opérations ponctuelles ayant un impact sur les prix de vente des Produits est inférieure à six (6) semaines par an.</p>
<p>Au-delà de cette durée, au cas où le Franchisé souhaiterait ne pas participer à l’une des opérations prévues, il devra le notifier au Franchiseur, par lettre recommandée avec accusé de réception, au moins trente (30) jours ouvrés avant l’opération promotionnelle en cause, de telle sorte que celui-ci puisse mentionner dans toute communication publique, qu’il n’y participe pas.</p>
<p class="dip-intro">Dans le cadre de la mise en œuvre des opérations promotionnelles, le Franchisé s’obligera à:</p>
<ul>
<li>respecter strictement la PLV (« Publicité sur le lieu de vente » signifie l'ensemble des supports publicitaires présentés sur le lieu de vente) et l’ILV (« Information sur le lieu de vente » signifie l'ensemble de la signalétique mise en place sur le lieu de vente, qui permet de guider les consommateurs vers les produits qu'ils recherchent et comprend également toutes les informations pratiques qui sont proposées par le Franchisé sur un type de produit) définies spécifiquement par le Franchiseur ;</li>
<li>Acquérir les Supports de communication dans les conditions précisées à l’article 3.2.6 du Contrat.</li>
</ul>
<p>En dehors des opérations promotionnelles organisées par le Franchiseur, le Franchisé a le droit d’organiser les actions de promotion des Services et/ou Produits qu’il souhaite. Il s’engage toutefois, dans le cadre de ces opérations, à respecter l’image de la Marque.</p>
<p>Dans cette hypothèse, le Franchisé s’engage à faire préalablement et formellement agréer, par écrit, toutes opérations promotionnelles et tous supports promotionnels par le Franchiseur afin qu’il s’assure du respect de la Charte Graphique et de l’image de la Marque, le contrôle du Franchiseur ne portant que sur ces points. Aucune opération de promotion des ventes ne pourra être mise en œuvre par le Franchisé à défaut d’agrément préalable du Franchiseur, le silence gardé par le Franchiseur au-delà d’un délai de quinze (15) jours ouvrés suivant la communication par le Franchisé au Franchiseur des opérations promotionnelles et des supports promotionnels envisagés valant agrément.</p>
<p>(c) <em>Publicité sur le lieu de vente (P.L.V.) / Information sur le lieu de vente (I.L.V.)</em></p>
<p>Le Franchiseur pourra prévoir la mise en place de PLV et d’ILV.</p>
<p>La PLV et l’ILV soulignent et renforcent le positionnement de la Marque.</p>
<p>Afin de présenter à la clientèle l’image d’un réseau homogène et spécifique et de respecter l’image de la Marque, le Franchisé reconnaît que seul le Franchiseur sera habilité à définir cette PLV et ILV.</p>
<p>Dans cette hypothèse, le Franchisé s’engagera à ne mettre en place que la PLV et l’ILV définies par le Franchiseur, à l’exception de toute autre. Le Franchisé respectera l’utilisation des signes distinctifs de la Marque et ne devra apposer, ni afficher tant à l’intérieur qu’à l’extérieur de lu Point de Vente ou en vitrine, aucun élément promotionnel ou publicitaire autres que ceux relatifs à la Marque, sauf accord écrit du Franchiseur.</p>
<p>La responsabilité de la définition de l’ILV et de la PLV reviendra entièrement au Franchiseur. Tous les supports nécessaires seront définis par le Franchiseur. Le Franchisé n’aura pas le droit de modifier ou de compléter les éléments d’ILV et de PLV.</p>
<p>La PLV et l’ILV concernent notamment, sans que celle liste ne soit limitative, tout élément de décoration des murs, de la vitrine, accroché ou posé, fixe ou mobile. A ce titre, le Franchisé s’engage à mettre en place toute vitrine, vitrophanie ou toute PLV / ILV définies par le Franchiseur.</p>
<p>Le Franchiseur Notifiera au Franchisé la mise en place de ce système, sans que le présent article qui constitue une anticipation de la mise en œuvre possible de PLV et d’ILV ne constitue un engagement du Franchiseur de mettre en œuvre un tel mécanisme.</p>
<p>(d) <em>Programmes musicaux et audiovisuels</em></p>
<p>Afin de préserver l’homogénéité et l’identité commune du Réseau, le Franchisé s’engage à diffuser dans le Point de Vente les programmes musicaux et/ou audiovisuels et publicitaires élaboré par le prestataire choisi par le Franchiseur ou par le Franchiseur lui-même et validés par ce dernier notamment les playlists qui lui seront fournies sur SPOTIFY. A ce titre, le Franchisé devra effectuer une déclaration auprès de la SABAM ou des autres organismes compétents et leur verser les redevances éventuellement dues pour la diffusion de ces programmes. Les Programmes musicaux et audiovisuels pourront être adaptés et mis à jour par le Franchiseur</p>
<p>Le Franchisé s’engage également à conclure tout contrat nécessaire à l’utilisation de ces programmes musicaux et/ou audiovisuels et publicitaires avec le prestataire choisi par le Franchiseur dans le respect de la charte graphique le cas échéant.</p>
<p>Le Franchisé en tant qu’exploitant d’un établissement diffusant de la musique à titre habituel s’engage également à respecter les dispositions légales en vigueur relatives à la préservation de la tranquillité et la lutte contre le bruit.</p>
<p>(e) <em>Cartes de fidélité</em></p>
<p>Le Franchiseur pourra développer un programme de fidélisation de la clientèle.</p>
<p>En cas de mise en œuvre d’un tel programme par le Franchiseur, le Franchisé s’obligera à déployer ce programme de fidélisation dans le Point de Vente.</p>
<p>Le Franchisé s’engage à respecter les règles de fonctionnement des programmes de fidélisation de la clientèle tels que le Manuel Opératoire les définit ou pourra les définir, en particulier pour le Territoire. Cet engagement est déterminant pour assurer la satisfaction de la clientèle tout comme le respect des règles légales et règlementaires en matière de promotion des ventes et de publicité.</p>
<p>Il est d’ores et déjà convenu que les avantages acquis liés à la carte de fidélité seront valables dans tout le Réseau et pourront notamment consister dans des réductions de prix ou des gratuités. Le Franchisé chez qui l’avantage acquis lié à la carte de fidélité est utilisé en supporte seul le coût, sans qu’aucun système de compensation ou de reversement des avantages accordés aux clients par le Franchisé ne soit institué au sein du Réseau. Il s’engage à prester les Services et/ou vendre les Produits en contrepartie de l’avantage fidélité acquis par le client, lequel avantage constitue pour le client un titre de créance opposable au Franchisé.</p>
<h4>5.2 Exploitation du Point de Vente</h4>
<p class="dip-l3"><u>5.2.1 Autorisations administratives et déclarations</u></p>
<p>Le Franchisé sera responsable de l’obtention des autorisations administratives et de l’accomplissement de formalités qui seraient requises pour l’exploitation du Point de Vente et reconnaît expressément que l’exploitation du Point de Vente ne pourra débuter en cas de non-obtention des autorisations nécessaires.</p>
<p>Le Franchisé s’engage par ailleurs à ce que le Point de Vente soit conforme aux normes de sécurité et d'accessibilité, notamment pour les personnes handicapées.</p>
<p>Le Franchisé sera responsable du respect de l’obligation d’obtention des autorisations administratives précités ou de toutes autres autorisations administratives qui seraient requises pour l’exploitation du Point de Vente, de l’accomplissement de toutes déclarations et plus généralement de toutes formalités qui seraient requises pour l’exploitation du Point de Vente, comme il sera responsable du maintien en vigueur de ces autorisations pendant la durée d’exploitation du Point de Vente.</p>
<p class="dip-l3"><u>5.2.2 Respect des obligations légales, règlementaires et normes contractuelles</u></p>
<p class="dip-intro">Le Franchisé veillera à respecter :</p>
<ul>
<li>les lois et règlements en vigueur sur le Territoire et applicables à son activité ;</li>
<li>ses obligations contractuelles vis-à-vis des tiers.</li>
</ul>
<p>Le Franchisé respectera notamment les règles légales et conventionnelles d’hygiène, de propreté et de nettoyage.</p>
<p>Le Franchisé s’engage expressément à se soumettre, à la fréquence qui sera déterminée par le Franchiseur, à des contrôles sanitaires réguliers. Le Franchisé reconnaît expressément que ces contrôles sont institués dans le but de préserver l’image de la Marque et la réputation du réseau. Les coûts liés aux contrôles sanitaires du Point de Vente seront à la charge du Franchisé.</p>
<p>Si deux contrôles successifs révèlent des irrégularités significatives dans le respect par le Franchisé des obligations légales et conventionnelles, notamment en matière d’hygiène, de propreté et de nettoyage, le Franchisé sera considéré comme ayant commis une inexécution contractuelle d’une gravité telle qu’elle justifierait la résiliation du Contrat dans les conditions de l’article 12 du Contrat.</p>
<p>Le respect des lois et règlements comme le respect de ses obligations contractuelles est un déterminant de l’image de la Marque, qui ne doit pas souffrir de ce fait d’atteinte à sa réputation. C’est pourquoi la violation par le Franchisé de ses engagements, qu’ils soient légaux ou contractuels, est considéré par les Parties comme constitutif d’une violation du Contrat et d’une atteinte à l’image de la Marque justifiant la mise en œuvre de la clause résolutoire expresse.</p>
<p class="dip-l3"><u>5.2.3 Personnel</u></p>
<p>Le Franchisé disposera en permanence d’un personnel suffisant et qualifié, selon les critères définis dans le Manuel Opératoire et les règles légales en vigueur en Belgique et applicables à son activité, pour exploiter d’une manière satisfaisante le Point de Vente. A ce titre, le Franchiseur communiquera des fiches de poste au Franchisé.</p>
<p>Il veillera en outre à la parfaite tenue telle que décrite dans le Manuel Opératoire, tant vestimentaire que de comportement, de son personnel et s’assurera en particulier que le personnel respecte la tenue vestimentaire préconisée dans le Manuel Opératoire, à l’exclusion de tous autres.</p>
<p>Le Franchisé sera responsable du respect par son personnel des présentes clauses et conditions et lui fera prendre l’engagement, dans la limite de ce qui le concerne, de respecter les obligations du Contrat et d’en assurer les conséquences, et notamment en ce qui concerne la confidentialité et la non-concurrence.</p>
<p>Il s’assurera enfin du respect des règles sanitaires et d’hygiène, liées à la nature particulière des Services, par son personnel et détaillées dans le Manuel Opératoire.</p>
<p class="dip-l3"><u>5.2.4 Activités</u></p>
<p>Le Franchisé consacrera un temps suffisant pour assurer une exploitation satisfaisante du Savoir-Faire et exploiter au mieux son marché local, de manière à ne pas pénaliser, par son manque d’implication, le Réseau tout entier.</p>
<p class="dip-intro">Le Franchisé s'engage à respecter les normes d’exploitation préconisées par le Franchiseur, telles que décrites au Contrat et au savoir-faire ainsi qu’à participer à la promotion de son image, notamment :</p>
<ul>
<li>en assurant un service de qualité, conforme aux normes du réseau, qu'il déclare parfaitement connaître, et plus généralement à user de relations courtoises tant vis-à-vis de la clientèle et des fournisseurs, que de l'ensemble des franchisés,</li>
<li>en respectant scrupuleusement les horaires établis par le Franchiseur sachant que cela participe de l’uniformité du Réseau ;</li>
<li>en veillant pendant toute la durée du Contrat au parfait état d'entretien du Point de Vente, en s'assurant qu'il est toujours en parfaite conformité avec les normes du réseau et en suivant les recommandations du Franchiseur,</li>
<li>en participant obligatoirement et activement aux réunions organisées par le Franchiseur et aux structures de dialogue mises en place au sein du réseau.</li>
</ul>
<p>Si le Franchisé venait, en cours d’exécution du Contrat, à exercer une autre activité professionnelle, il prend l’engagement de le Notifier au Franchiseur au plus tard à la date de démarrage de cette activité. Il recrutera dans ce cas un Responsable, qu’il fera former par le Franchiseur et s’assurera d’une implication suffisante dans l’exploitation du Point de Vente pour au minimum maintenir sa performance.</p>
<p>Il est rappelé que les performances commerciales et financières du Franchisé sont fonction de son travail, de ses qualités professionnelles, de son affabilité et de son intelligence commerciale.</p>
<p class="dip-l3"><u>5.2.5 Assurances</u></p>
<p>Le Franchisé sera seul responsable de tout sinistre ou dommage susceptible d’intervenir à l’occasion de l’installation ou de l’exploitation de son Point de Vente ainsi que des dommages causés par ses actes ou ses omissions ou un membre de son personnel, en rapport avec sa diffusion des Services et Produits.</p>
<p>Le Franchisé s’oblige à souscrire auprès d’une ou de plusieurs compagnies d’assurance notoirement solvable(s) toutes les polices d’assurance nécessaires à l’exercice de son activité dans le cadre du Contrat et notamment une assurance responsabilité civile, une assurance responsabilité au titre des dommages corporels, matériels et immatériels causés dans l’exploitation du Point de Vente au personnel, employé, clients ou tous tiers, ainsi qu’une assurance pour les pertes d’exploitation. Le Franchisé devra également assurer le Mobilier pour les mêmes risques.</p>
<p>Le Franchisé devra communiquer au Franchiseur les polices d’assurances pour ces risques avant l’ouverture du Point de Vente.</p>
<p>Il s’engage à justifier, à la demande du Franchiseur, du maintien en vigueur des polices d’assurance susvisées, en adressant au Franchiseur une copie desdites polices, ainsi que les quittances du paiement des primes à première demande du Franchiseur.</p>
<p>Si le Franchisé omet d’établir ou maintenir en vigueur les polices d’assurances requises ou omet de fournir les copies susvisées, le Franchiseur se réserve le droit, nonobstant tous autres recours et droits réservés du Franchiseur, de faire établir lui-même et au frais du Franchisé les polices concernées, à moins qu’il ne préfère mettre fin au Contrat en application de la clause résolutoire expresse, sans préjudice de tous autres droits et recours.</p>
<p class="dip-l3"><u>5.2.6 Promotion et vente des services et produits par internet</u></p>
<p>(a) <em>Site internet du Franchiseur</em></p>
<p>Le Franchiseur a créé un site Internet accessible via l’adresse <strong><em><u>https://atelierby.be/franchises-landing/</u></em></strong>] qui comporte une présentation du concept « L’ATELIER BY » et de l’offre de Produits et Services ainsi qu’un lien vers un ou des site(s) tiers permettant de commander et de se faire livrer par l’intermédiaire de ce/ces prestataire(s) tiers, ces fonctionnalités étant évolutives.</p>
<p>En application du principe de limitation des ventes actives énoncé à l’article 1.4, le Franchisé ne devra en aucune manière procéder à des ventes de Services et/ou des Produits par le biais d’e-mailings, d’achat de mots clés locaux dans le cadre des campagnes GOOGLE ADWORDS ou toute autre technique de vente active, visant spécifiquement la clientèle d’un Point de Vente exploité sous l’Enseigne par un tiers ou par le Franchiseur en dehors de sa zone de chalandise.</p>
<p>(b) <em>Site Internet de tiers</em></p>
<p>Le Franchisé ne pourra diffuser les Services et Produits via des sites de distributeurs tiers et/ou inclure les Services dans des offres d’achats groupés.</p>
<p>(c) <em>Réseaux Sociaux</em></p>
<p>Le Franchiseur gérera lui les différentes pages en ligne sur les réseaux sociaux (notamment INSTAGRAM, TikTok et FACEBOOK, etc.).</p>
<p class="dip-l3"><u>5.2.7 Transmission des informations</u></p>
<p>Afin de permettre au Franchiseur d’avoir connaissance des informations nécessaires à la bonne gestion du Réseau et à la facturation des redevances contractuelles, le Franchisé autorise le Franchiseur à accéder à l’ensemble des informations traitées par le Logiciel, à prendre connaissance, à en conserver une copie, à les traiter et à les exploiter. Ces informations pourront être utilisées par le Franchiseur à des fins d’étude, de gestion, et être communiquées de manière anonyme aux autres franchisés du réseau.</p>
<p>Le Franchiseur fournira au Franchisé, à la signature du contrat, un modèle de pratique comptable présenté en Annexe 16 dans le cadre de l’exploitation du Point de Vente. Le Franchisé reste néanmoins libre d’organiser sa comptabilité comme il l’entend et le Franchiseur ne pourra en aucun cas être tenu responsable du respect des obligations comptables et fiscales du Franchisé même si ce dernier respecte le modèle de pratique comptable. Ce modèle de pratique comptable pourra être adapté par le Franchiseur.</p>
<p>Le Franchisé permettra au Franchiseur de s’adresser directement au comptable du Franchisé afin de relever toute information utile relativement à la comptabilité du Point de Vente. Le Franchisé donnera instruction à son comptable par écrit au plus tard lors de l’entrée en vigueur du Contrat de répondre sans délai aux demandes du Franchiseur. Dans le même sens, le Franchisé s’engage à donner instruction à son comptable de suivre les pratiques comptables recommandées par le Franchiseur lorsque ledit comptable communique des informations au Franchiseur sachant que le Franchisé assume seul ses obligations fiscales et comptables à l’égard des tiers (notamment l’administration fiscale). Le modèle de pratique comptable ne devra être respecté par le Franchisé que dans le cadre de sa communication d’informations au Franchiseur.</p>
<p>À la date du Contrat, la comptabilité du Franchisé est tenue par la fiduciaire {{ fiduciaire_nom }} ; le comptable en charge du dossier est {{ comptable_nom }} ({{ comptable_contact }}). Le Franchisé informe le Franchiseur par Notification de tout changement de fiduciaire ou de comptable, dans les quinze (15) jours.</p>
<p>Dans l’hypothèse où les informations du Franchisé ne pourraient être remontées au Franchiseur par le biais du Logiciel, notamment en cas de panne, le Franchisé s’engage à communiquer son Chiffre d’affaires mensuel au Franchiseur tous les 5èmes jours du mois considéré, afin de permettre le calcul des redevances contractuelles. A défaut, il est expressément convenu que les redevances seront calculées sur la base du Chiffre d’affaires réalisé dans le Point de Vente le mois précédent, puis régularisées en fonction du Chiffre d’affaires réel.</p>
<p class="dip-intro">Le Franchisé communiquera également au Franchiseur les informations suivantes, dans les délais ci-dessous indiqués :</p>
<p>a) une copie de sa déclaration de TVA de l’année précédente, dans un délai maximum de 3 (trois) mois suivant la fin de l’exercice comptable, ainsi qu’un tableau de bord financier ;</p>
<p>b) dans les 3 (trois) mois suivant la clôture de chaque exercice comptable, des états financiers annuels comprenant au moins un bilan, un compte de résultat complet et des annexes détaillées, attestés par un expert-comptable ou certifiés par un commissaire aux comptes, ainsi qu’une balance d’achats par fournisseur référencé ;</p>
<p>c) tout autre besoin demandé par le Franchiseur (paiement employés, paiement ONSS, …).</p>
<p>En tout état de cause, le Franchisé devra répondre à toute demande de renseignements émanant du Franchiseur sur la situation commerciale, financière et technique de son exploitation et lui communiquer toutes informations utiles.</p>
<p class="dip-l3"><u>5.2.8 Règles de bonne conduite</u></p>
<p>Le Franchisé s’engage à toujours se comporter vis-à-vis du Franchiseur et des autres membres du réseau comme un commerçant et un partenaire loyal et de bonne foi. L’obligation de loyauté du Franchisé, ainsi que celle du Franchiseur dans leur collaboration sont essentielles et déterminantes du présent contrat.</p>
<p>En conséquence, il devra à tout moment vérifier et ne communiquer au Franchiseur que des informations complètes, exactes, sincères et véridiques, la qualité de chaque information étant essentielle à l’établissement des relations contractuelles.</p>
<p>Dans ce cadre notamment, le Franchisé s’engage, dans les six (6) mois de la signature du Contrat, à opérer toute vérification nécessaire quant aux informations qui lui ont été fournies par le Franchiseur durant la phase précontractuelle, le Franchiseur se tenant pour sa part à disposition du Franchisé pour répondre dans ce cadre, et dans la mesure du possible, à ses questions et lui fournir le cas échéant toute justification raisonnablement requise par le Franchisé à ce titre.</p>
<p>Il confirme avoir communiqué, au cours de la période précontractuelle des informations complètes, exactes, sincères et véridiques. Il garantit avoir dûment informé le Franchiseur préalablement à la signature du Contrat dans l’hypothèse où il aurait été associé dans une société ayant déposé son bilan ou dans l’hypothèse où il aurait fait l’objet d’une condamnation judiciaire ayant résulté d’un dépôt de bilan, ou de toute condamnation à une interdiction de gestion et/ou d’exercer certains types de commerces.</p>
<p class="dip-intro">Le Franchisé s’engage à ne communiquer aucune information, par voie orale ou écrite, qui soit trompeuse, fausse, partielle ou de nature tendancieuse, à d’autres franchisés ou à tout tiers, et dont la conséquence pourrait être notamment une tentative de déstabilisation du Réseau qui consisterait par exemple, sans que cette liste doive être considérée comme limitative :</p>
<ul>
<li>par la volonté manifestée de manière concomitante par plusieurs franchisés de vouloir quitter le Réseau ;</li>
<li>par la formulation concomitante et concertée de revendications par plusieurs franchisés, assortie de menaces de résiliation ou d’actions judiciaires à l’encontre du Franchiseur ;</li>
<li>par le refus concomitant et concerté de plusieurs franchisés de régler leurs redevances, exprimé directement ou par la simple révocation des autorisations de prélèvement, assorti ou non de revendications formulées vis-à-vis du Franchiseur ;</li>
<li>par la circularisation à des tiers d’un courrier type de protestations ou de griefs au Franchiseur visant ou non l’acquisition de la clause résolutoire ;</li>
<li>par l’incitation d’autres franchisés à l’inexécution de leur contrat ;</li>
<li>par l’incitation du personnel du Franchiseur à l’inexécution de leurs contrats ou le débauchage de ce personnel ;</li>
<li>par le dénigrement public du Franchiseur et / ou de la Marque et / ou du Savoir-Faire, quel que soit le média utilisé.</li>
</ul>
<p>Le Franchisé s’engage, le cas échéant, à résoudre ses griefs et litiges avec bonne foi et loyauté par la communication et la négociation directes avec le Franchiseur.</p>
<p>Le Franchisé étant une personne morale, l’Associé s’engage à détenir directement ou indirectement pendant toute la durée du Contrat, la majorité des titres représentatifs du capital et des droits de vote de la personne morale, et à en être dirigeant afin d’assurer en permanence un réel contrôle de la gestion du Point de Vente.</p>
<p>Pendant la durée du Contrat et sauf accord préalable et écrit du Franchiseur, le Franchisé ne pourra employer ou chercher à employer directement ou indirectement une personne employée par le Franchiseur, une de ses filiales ou par tout franchisé du Réseau.</p>
<p class="dip-l3"><u>5.2.9 Audit et information</u></p>
<p>Le Franchisé s’engage à réserver le meilleur accueil au Franchiseur ou à toute personne désignée par celui-ci en vue de procéder à un audit permettant au Franchiseur de s’assurer de la bonne gestion du Point de Vente par le Franchisé. Dans ce cadre, le Franchisé s’engage à communiquer au Franchiseur ou toute personne désignée par ce dernier tous documents comptables, juridiques, commerciaux, fiscaux, sociaux, techniques ou autres relatifs au Franchisé pour la période antérieure à la date de réalisation de l’audit, ainsi qu’à laisser le Franchiseur, ou toutes personnes mandatées par ce dernier, accéder aux locaux du Franchisé ou de son expert-comptable afin de pouvoir consulter et le cas échéant prendre copie desdits documents.</p>
<p>Le Franchisé s’engage à suivre l’ensemble des recommandations faites par le Franchiseur ou toute personne désignée par celui-ci dans le cadre de l’audit réalisé.</p>
<h3>6 PRODUITS &amp; SERVICES</h3>
<h4>6.1 Diffusion des Produits et Services</h4>
<p class="dip-intro">Le Franchisé reconnaît au Franchiseur le droit à la maîtrise exclusive :</p>
<ul>
<li>de la définition du Savoir-Faire ;</li>
<li>de la définition des Produits ;</li>
<li>de la définition des Services.</li>
</ul>
<p>Le Franchisé s’engage à fournir dans le Point de Vente l’intégralité des Services, à l’exclusion de tout autre service, sauf accord préalable écrit du Franchiseur, et s’oblige à proposer à la clientèle dans le Point de Vente l’intégralité des Produits et seulement ces Produits afin de respecter en tous points la cohérence et l’image de Marque et de répondre à la demande de la clientèle. Le Franchisé s’interdit de proposer dans le Point de Vente tout produit autre que les Produits.</p>
<p>En tout état de cause, le Franchisé s’engage à disposer en permanence d’un stock quantitativement suffisant de Produits pour satisfaire les besoins de sa clientèle, et ce, quelle que soit l’évolution de son chiffre d’affaires. Le Franchisé reconnaît qu’un stock qui serait demeuré à un niveau trop faible de son fait est un facteur de ruptures préjudiciable à la réalisation de son chiffre d’affaires.</p>
<h4>6.2 Approvisionnement exclusif en Produits Exclusifs et Ingrédients Exclusifs</h4>
<p class="dip-l3"><u>6.2.1 Approvisionnement exclusif en Produits Exclusifs et Ingrédients Exclusifs</u></p>
<p>Le Franchiseur a défini dans le Manuel Opératoire une liste de Produits Exclusifs et d’Ingrédients Exclusifs répondant à des spécifications qualitatives minimales, essentiels au respect de l’image de la Marque, des Recettes et permettant d’assurer une uniformité des Produits de la Carte au sein du Réseau.</p>
<p>C’est pourquoi, comme condition déterminante du Contrat et afin de préserver la réputation de la Marque, l’homogénéité et l'identité commune du Réseau et de protéger l’image de la Marque, le Franchisé s’engage à s’approvisionner en Produits Exclusifs et en Ingrédients Exclusifs, qu’auprès du Franchiseur qui agira alors comme centrale d’achat, ou auprès des fournisseurs référencés à titre exclusif par le Franchiseur, qui agira alors comme centrale de référencement. Le Franchisé pourra également s’approvisionner en Produits Exclusifs et Ingrédients Exclusifs auprès des autres franchisés du Réseau.</p>
<p>Les Produits Exclusifs et les Ingrédients Exclusifs seront acquis par le Franchisé aux conditions générales et particulières de vente et au tarif en vigueur chez le Franchiseur ou chez le(s) fournisseur(s) référencé(s) à titre exclusif par le Franchiseur, le cas échéant, à la date de la commande. Le Franchisé s’engage à respecter les conditions générales et particulières de vente du Franchiseur et des fournisseurs référencés, le cas échéant, dont il reconnaît et accepte expressément le caractère évolutif.</p>
<p>Si pour une raison quelconque, le Franchisé ne peut se faire livrer ces Produits Exclusifs et Ingrédients Exclusifs en temps utile, il pourra s’adresser au fournisseur de son choix sous réserve d’informer préalablement le Franchiseur du nom du fournisseur et du ou des produit(s) concerné(s) et de pouvoir justifier a posteriori de ladite impossibilité de livraison.</p>
<p class="dip-l3"><u>6.2.2 Approvisionnement en Produits Non Exclusifs et Ingrédients Non Exclusifs</u></p>
<p>Pour les Produits Non Exclusifs et Ingrédients Non Exclusifs, le Franchisé devra s’approvisionner à hauteur de 75% auprès du Franchiseur ou des fournisseurs référencés par le Franchiseur.</p>
<p>Les Produits Non Exclusifs et Ingrédients Non Exclusifs seront acquis par le Franchisé aux conditions générales et particulières de vente et au tarif en vigueur chez le Franchiseur ou chez le(s) fournisseur(s) référencé(s) par le Franchiseur, le cas échéant, à la date de la commande. Le Franchisé s’engage à respecter les conditions générales et particulières de vente du Franchiseur et des fournisseurs référencés, le cas échéant, dont il reconnaît et accepte expressément le caractère évolutif.</p>
<p>Pour les 25% restant, le Franchisé pourra s’approvisionner auprès de tout fournisseur de son choix à condition que les Produits Non Exclusifs et Ingrédients Non Exclusifs respectent les spécifications définies par le Franchiseur dans le Manuel Opératoire et que les Produits Non Exclusifs et Ingrédients Non Exclusifs et le fournisseur choisi aient été préalablement agréés, sur le fondement de la satisfaction de ces spécifications, par le Franchiseur.</p>
<p>A cet effet, le Franchisé communiquera toute information à son Franchiseur sur le produit ou ingrédient qu’il souhaite acquérir et sur le fournisseur auprès duquel il souhaite s’approvisionner afin que le Franchiseur puisse se prononcer sur l’agrément ou non du produit ou ingrédient, et du fournisseur concerné. Le produit ou ingrédient et le fournisseur concerné seront réputés agréés en cas d’absence de réponse du Franchiseur dans un délai de quinze (15) jours suivant la communication par le Franchisé de l’information sur le produit ou ingrédient qu’il souhaite acquérir ou sur le fournisseur auprès duquel il souhaite s’approvisionner.</p>
<p>Afin de s’assurer du respect de l’Image de Marque, le Franchiseur pourra à tout moment demander au Franchisé de justifier du respect des conditions définies par le Franchiseur concernant les Produits et des Ingrédients acquis par le Franchisé ou concernant le fournisseur auprès duquel il s’approvisionne par la production de l’ensemble des factures d’achats des Produits et/ou Ingrédients.</p>
<p>Dans cette hypothèse, le Franchisé s’engage à adresser copie des factures ou à en permettre la consultation dans un délai de 8 (huit) jours à compter de la demande du Franchiseur.</p>
<h4>6.3 Référencement</h4>
<p>Dans le cas où une clause quelconque du Contrat fait référence au référencement d’un fournisseur, l’opération de référencement d’un fournisseur par le Franchiseur s’entend comme la présentation, par le Franchiseur au Franchisé, du fournisseur tiers, de ses conditions de vente, notamment de prix, et de ses produits ou services. L’évolution de ces conditions sera portée à la connaissance du Franchisé par le Franchiseur. Le Franchiseur agit, dans le cadre de cette opération de référencement, comme un courtier. Dans ce cadre, le rôle du Franchiseur est donc limité à la mise en relation des parties à l’opération de vente des produits ou de prestation des services considérés. Le Franchisé est informé que le Franchiseur peut recevoir du ou des fournisseur(s) référencé(s) une ou des commission(s) de courtage, du fait de la mise en relation réalisée et des ventes conclues successivement. En aucun cas, le Franchiseur n’est mandaté par le Franchisé à l’effet de négocier les conditions de vente, notamment de prix, des produits ou services en cause avec des tiers et ne peut être qualifié de mandataire. S’il négocie des conditions d’approvisionnement cadres, il ne fait que stipuler pour autrui.</p>
<p>Cet alinéa relatif à la qualification du rôle du Franchiseur dans l’opération de référencement s’applique à toute stipulation du Contrat visant un référencement de fournisseur, exclusif ou non.</p>
<h3>7 COMMUNICATION</h3>
<h4>7.1 Communication de lancement</h4>
<p>Le Franchisé reconnaît l’importance de la communication de lancement pour développer son chiffre d’affaires et s’engage en conséquence à effectuer une campagne de publicité et de communication à l’ouverture du Point de Vente conformément au plan de communication de lancement qui lui aura été, le cas échéant, préalablement communiqué par le Franchiseur.</p>
<p>Le Franchisé consacrera un budget minimum tel que défini à l’article 26.4.1 ci-après à sa communication de lancement.</p>
<p>Les Supports de Communication de lancement seront acquis par le Franchisé dans les conditions précisées à l’article 3.2.6 du Contrat.</p>
<h4>7.2 Communication locale</h4>
<p>Le Franchisé s’engage à effectuer, tous les ans, des campagnes de publicité et de communication locale.</p>
<p>Il devra communiquer préalablement au Franchiseur, pour agrément, tout projet d’opération de communication. L’agrément du Franchiseur portera sur le graphisme, le texte et le support de l’opération de communication projetée. L’absence de réponse du Franchiseur dans un délai de 8 (huit) jours à compter de la date de réception du projet, vaudra acceptation du projet.</p>
<p>Le Franchisé s’engage à consacrer un budget minimum tel que défini à l’article 26.4.2 du Contrat à sa communication locale et à en justifier à première demande du Franchiseur.</p>
<p>La conception et la fabrication des Supports de Communication seront effectuées dans les conditions définies à l’article 3.2.6 du Contrat.</p>
<h4>7.3 Communication numérique</h4>
<p>Le développement de l’image de Marque et de la notoriété du Réseau ainsi que le développement et la fidélisation de la clientèle nécessitent la mise en place d’une communication numérique harmonisée.</p>
<p>Le Franchisé, conscient de l’importance de la présence du Point de Vente sur des plateformes numériques, de l’animation de celles-ci et d’une bonne gestion de l’image du Point de Vente sur ces plateformes (e-réputation), reconnaît que la communication numérique du Point de Vente sera effectuée directement par le Franchiseur.</p>
<p>En contrepartie, le Franchisé paiera au Franchiseur une redevance mensuelle de communication numérique définie à l’article 26.4.3 du Contrat.</p>
<h3>8 DISPOSITIONS FINANCIERES</h3>
<p>Le paiement de la redevance initiale forfaitaire et des redevances stipulées au présent article est une obligation essentielle du Franchisé au titre du Contrat. Les prix stipulés au présent article ne sont pas réductibles.</p>
<h4>8.1 Redevance forfaitaire initiale</h4>
<p>La redevance forfaitaire initiale est un élément incorporel, comportant pour le Franchisé le bénéfice immédiat des efforts et investissements consacrés par le Franchiseur à l’élaboration et au perfectionnement de son Savoir-Faire, et correspond au droit d’ouvrir le Point de Vente pendant la durée des droits nés du Contrat.</p>
<p>La redevance forfaitaire initiale comprend la formation initiale du Franchisé et du/des Responsable(s) définie à l’article 4.1.1 du Contrat, ainsi que la mise à disposition du garant d’ouverture pendant les six (6) premières semaines de la période de lancement définie à l’article 4.5 du Contrat.</p>
<p>La redevance forfaitaire initiale, dont le montant est stipulé à l’article 26.1.1 ci-après, est due par le Franchisé du seul fait de son adhésion au Réseau et ce dès la prise d'effet du Contrat.</p>
<p>La redevance forfaitaire initiale est directement liée à la durée du Contrat. Toutefois, la redevance forfaitaire initiale reste acquise au Franchiseur quel que soit le sort du Contrat, les droits qui sont la contrepartie de la redevance forfaitaire initiale naissant à la seule signature du Contrat pour sa durée, peu important ensuite qu’ils perdurent ou non. En aucun cas, le Franchisé ne pourra en exiger le remboursement.</p>
<p>En cas de renouvellement du Contrat, le Franchisé sera redevable d’une redevance de renouvellement correspondant à un 1/3 du montant de la redevance forfaitaire initiale en vigueur au moment du renouvellement.</p>
<p>En cas de cession du Point de Vente sous quelque forme que ce soit, et notamment en cas de cession de fonds de commerce, ou de transfert de la majorité des actions de la société propriétaire du Point de Vente dans le cadre des articles 10 et 11 du Contrat, il est expressément convenu que le cessionnaire paiera au Franchiseur, la redevance forfaitaire initiale dont le montant est défini à l’article 26.1.2 du Contrat et se verra consentir pour le Point de Vente, dans le cadre de la reprise, le bénéfice d'un nouveau contrat de franchise, aux normes et conditions juridiques applicables à cette date, après discussion de ces conditions entre les Parties, pour une nouvelle durée de neuf (9 ans).</p>
<h4>8.2 Redevances</h4>
<p class="dip-l3"><u>8.2.1 Redevance de marque</u></p>
<p>En contrepartie de l’utilisation de la Marque pendant la durée du Contrat, le Franchisé devra verser au Franchiseur une redevance mensuelle calculée par application du taux prévu à l’article 26.2.1 du Contrat.</p>
<p>La base d’application de la redevance de Marque est le montant du Chiffre d’affaires mensuel réalisé par le Franchisé.</p>
<p>La redevance de Marque sera payée par prélèvement bancaire autorisé à terme échu le 15ème jour du mois suivant le mois considéré.</p>
<p class="dip-l3"><u>8.2.2 Redevance d’assistance</u></p>
<p>En contrepartie de l’assistance apportée par le Franchiseur au Franchisé pendant la durée du Contrat, le Franchisé devra verser au Franchiseur une redevance mensuelle calculée par application du taux prévu à l’article 26.2.2 du Contrat.</p>
<p>La base d’application de la redevance d’assistance est le montant du Chiffre d’affaires mensuel réalisé par le Franchisé.</p>
<p>La redevance d’assistance couvre notamment la formation permanente prévue à l’article 4.1.2 (article 26.3.2) ; ce qu’elle comprend est précisé en annexe 17 du DIP.</p>
<p>La redevance d’assistance sera payée par prélèvement bancaire autorisé à terme échu le 15ème jour du mois suivant le mois considéré.</p>
<p class="dip-l3"><u>8.2.3 Redevance marketing</u></p>
<p>En contrepartie du support publicitaire et commercial apportée par le Franchiseur au Franchisé pendant la durée du Contrat, le Franchisé devra verser au Franchiseur une redevance mensuelle calculée par application du taux prévu à l’article 26.2.3 du Contrat.</p>
<p>La base d’application de la redevance marketing est le montant du Chiffre d’affaires mensuel réalisé par le Franchisé.</p>
<p class="dip-l3"><u>8.2.4 Système de caisse, webshop et annexes</u></p>
<p>En contrepartie de la mise à disposition du système de caisse, du webshop et de leurs annexes pendant la durée du Contrat, le Franchisé devra verser au Franchiseur une redevance mensuelle forfaitaire telle que prévue à l’article 26.2.4 du Contrat.</p>
<p>Cette redevance sera payée par prélèvement bancaire autorisé à terme échu le 15ème jour du mois suivant le mois considéré.</p>
<p class="dip-l3"><u>8.2.5 Monnayeur CashDro</u></p>
<p>L’équipement du Point de Vente d’un monnayeur automatique CashDro est obligatoire. En contrepartie de sa mise à disposition pendant la durée du Contrat, le Franchisé devra verser au Franchiseur une redevance mensuelle forfaitaire telle que prévue à l’article 26.2.5 du Contrat.</p>
<p>Cette redevance sera payée par prélèvement bancaire autorisé à terme échu le 15ème jour du mois suivant le mois considéré.</p>
<h4>8.3 Dispositions générales</h4>
<p class="dip-l3"><u>8.3.1 Modalités de paiement</u></p>
<p>Si, au jour de la signature des présentes, le Franchisé ne dispose pas d’un compte bancaire, il s’engage à transmettre au Franchiseur un relevé d’identité bancaire et une autorisation de prélèvement SEPA pour toutes les sommes dues au Franchiseur au titre du Contrat, à l’ouverture dudit compte, laquelle ne saurait intervenir plus de trente (30) jours suivant la signature des présentes.</p>
<p>De même, en cas de changement d’établissement bancaire, le Franchisé devra adresser un nouveau relevé d’identité bancaire et une autorisation de prélèvement dans les 5 (cinq) jours suivant ledit changement.</p>
<p>Le Franchisé sera seul responsable de l’accomplissement de toutes formalité, déclaration, autorisation, ainsi que de toute retenue à la source ou tout paiement de tous impôts, droits ou taxes qui serait requis par la législation ou la règlementation en vigueur dans le pays sur le Territoire, auprès de toute banque, de tout organisme ou autorité compétente sur le Territoire, en particulier, mais sans que cela ne soit limitatif, en matière de règlementation des changes, pour permettre notamment le transfert effectif en Belgique de toutes les sommes dues en exécution du Contrat, en matière douanière, en matière sanitaire et en matière fiscale.</p>
<p>Dans ce cadre le Franchisé devra notamment demander au Franchiseur, dans des délais compatibles avec la réalisation de ces formalités, déclarations, autorisations, retenues à la source ou paiements et compatibles avec les délais prévus au Contrat, toute information ou document requis. Le Franchiseur s’engage à communiquer les informations ou documents requis dans les meilleurs délais.</p>
<p>Les montants indiqués dans le Contrat sont hors taxes, et nets de tous droits et impôts qui serait requis par la législation ou la règlementation en vigueur dans le pays d’implantation du Point de Vente, auprès de toute banque, de tout organisme ou autorité compétente dans ce pays, en particulier, mais sans que cela ne soit limitatif, en matière de règlementation des changes, en matière douanière, en matière sanitaire et en matière fiscale. Les impôts, taxes, charges fiscales ou contributions de toutes natures existants et à venir applicables au jour d’émission de chaque facture seront répercutés de plein droit au Franchisé, à hauteur de leurs montants réels. Ainsi et notamment, toute retenue à la source sera exclusivement à la charge du Franchisé. Le Franchisé est tenu de fournir le cas échéant au Franchiseur tout justificatif permettant d’obtenir un crédit d’impôt ou une réduction d’impôt.</p>
<p class="dip-l3"><u>8.3.2 Intérêts de retard - Déchéance du terme – Frais de recouvrement</u></p>
<p>Pour tout paiement en retard ou prorogation d’effets, de toute somme due au Franchiseur, le Franchisé paiera un intérêt égal au taux bancaire directeur pratiqué par la Banque Centrale Européenne, majoré de 10 (dix) points sur la somme due, à compter de la date d’échéance jusqu’à son paiement effectif, l'intérêt payé par le franchisé ne pourra en aucun cas être inférieur à 3 fois le taux d’intérêt légal.</p>
<p>Le défaut de paiement d’une seule facture à son échéance, après mise en demeure Notifiée au Franchisé et non suivie d’effet dans les 30 (trente) jours rendrait immédiatement exigible l’intégralité des créances du Franchiseur sur le Franchisé.</p>
<p class="dip-l3"><u>8.3.3 Frais de transport et de séjour</u></p>
<p>Les frais de séjour, d’hébergement et de transport du Franchisé, du Responsable et / ou de son personnel, ainsi que les salaires, frais et coûts du Franchisé, et/ou du Responsable et / ou de son personnel, tant dans le cadre de la participation à la formation initiale, qu’à toute réunion ou autre évènement d’animation du Réseau et plus généralement tous les frais de cette nature nécessités par l’exécution du Contrat, sont à la charge du Franchisé et ne sont pas compris dans les montants facturés au titre des redevances prévues dans le Contrat.</p>
<p>Réciproquement, les frais de séjour, d’hébergement et de transport du personnel du Franchiseur sont à la charge du Franchiseur.</p>
<p class="dip-l3"><u>8.3.4 Garantie bancaire</u></p>
<p>Le Franchisé s’engage à fournir, avant l’ouverture du Point de Vente, et à maintenir pendant toute la durée d’exécution du Contrat, une garantie bancaire à première demande.</p>
<p>Cette garantie bancaire, qui devra être fournie par une banque internationale de premier ordre, est prise par le Franchisé en vue de garantir l’ensemble des sommes dues par le Franchisé au Franchiseur en application du Contrat. Le Franchisé s’engage à souscrire une garantie bancaire d’un montant défini à l’article 27 du Contrat.</p>
<p>Le Franchisé s’engage à Notifier au Franchiseur l’ensemble des documents attestant de l’obtention de la garantie bancaire définie au présent article, avant l’ouverture du Point de Vente. Par la suite, pendant l’exécution du Contrat, le Franchisé s’engage à justifier à première demande du Franchiseur disposer d’une garantie bancaire conformément aux stipulations du présent article.</p>
<p class="dip-l3"><u>8.3.5 Monnaie contractuelle</u></p>
<p>La monnaie contractuelle est l’euro. En conséquence, toutes les sommes dues par l’une ou l’autre des Parties en exécution du Contrat sera payée eu euros.</p>
<h3>9 INDEPENDANCE DU FRANCHISE</h3>
<p>Il est expressément entendu que le respect de certaines règles et normes spécifiques au Réseau, nécessaire pour que le Franchisé bénéficie des avantages découlant du concept « L’ATELIER BY », n’implique aucune restriction dans la direction de son entreprise, ou de sa qualité de commerçant indépendant.</p>
<p>Le Franchiseur ne saurait encourir aucune responsabilité du fait des actes accomplis par le Franchisé, ses employés, ou les personnes assurant la gestion effective de son entreprise.</p>
<p>Le Franchisé ne pourra engager d’une quelconque manière le Franchiseur en dehors de l’exécution des obligations prévues au Contrat.</p>
<p>Le Franchisé et l’Associé ont conscience du fait que le marché sur lequel les Services sont diffusés évolue, peut se contracter voire disparaître. Ils ont conscience de ce que les évolutions des techniques peuvent rendre les produits et/ou les services obsolescents. De même ils savent que les coûts de facteurs de production peuvent se renchérir et se modifier très sensiblement au point de ne plus permettre une exécution rentable du Contrat. Les canaux de distribution peuvent aussi évoluer au détriment du Point de Vente et/ou du Site Internet. D’ailleurs, le Franchisé et l’Associé rappellent qu’aucune de ces évolutions n’est en réalité imprévisible. Ils déclarent en conséquence pleinement accepter le risque de telles évolutions des circonstances économiques et l’assumer.</p>
<p>Le Franchisé et l’Associé certifient sur l’honneur que toutes les déclarations concernant leur situation financière et professionnelle sont véridiques et complètes.</p>
<h3>10 CARACTERE PERSONNEL DU CONTRAT DE FRANCHISE</h3>
<p>Le Contrat a été conclu en considération de la personne de l’Associé, qui détient la majorité du capital du Franchisé et dont les qualités personnelles constituent pour le Franchiseur une des raisons essentielles de signer le Contrat. Les cessions d’actions internes (à savoir entre actionnaires de la société du Franchisé) ainsi que les cessions aux sociétés dont l’Associé détient le contrôle au sens du Code des sociétés et associations sont autorisées moyennant la Notification de la cession au Franchiseur et pour autant que l’Associé en conserve le contrôle durant le Contrat.</p>
<p>Le Contrat est conclu « intuitu personae », mais l’intuitu personae n’est pas réciproque, le Franchisé ayant contracté en fonction du Savoir-Faire et de la Marque, et s’applique uniquement du Franchiseur vis-à-vis du Franchisé.</p>
<p>En conséquence, les modifications qui pourraient intervenir en la personne du Franchiseur telles que par exemple, fusion, scission, absorption, apport partiel d’actif, cession, transfert à une filiale et tout accord juridique ou commercial avec un tiers, seraient sans effet sur l’existence ou l’exécution du Contrat.</p>
<h3>11 AGREMENT – PREEMPTION</h3>
<h4>11.1 Notifications</h4>
<p>Le Franchisé ou l’Associé, selon que l’opération envisagée concerne l’un ou l’autre, s’engage à Notifier au Franchiseur tout projet d’opération qui aurait pour objet ou pour effet de transférer directement ou indirectement, immédiatement ou à terme, le Contrat, telle que, notamment, toute opération de cession du Contrat, du fonds de commerce ou des titres de l’Associé dans le capital social du Franchisé, afin que le Franchiseur puisse agréer ou non l’opération.</p>
<p>Dans les plus brefs délais, et au plus tard dans un délai de 45 jours suivant la confirmation des modalités de l’opération projetée, le Franchisé ou l’Associé devra, par lettre recommandée avec avis de réception, faire connaître au Franchiseur la nature et les conditions complètes de l’opération projetée, et y joindre le document original contenant le cas échéant l’offre reçue de tous tiers, ou une copie certifiée conforme dudit document, accompagnée de tous documents ayant précédé ou ayant été joints, ou ayant complété cette offre.</p>
<p class="dip-intro">Ladite Notification devra préciser, au minimum :</p>
<ul>
<li>La désignation complète et la qualité de l’acquéreur, donataire, bénéficiaire ou tiers cocontractant de l’Associé ou du Franchisé ;</li>
<li>L’exposé détaillé des motifs des parties en cause ;</li>
<li>Le prix et les conditions de paiement prévus ;</li>
<li>Le cas échéant, un dossier de candidature à la franchise dûment complété et signé par chaque candidat avec engagement d’avoir à respecter toutes les obligations du contrat de franchise ou de signer le contrat de franchise type en vigueur, si la Notification survient avant la cessation des effets du Contrat ;</li>
<li>L’accord de principe du ou des organismes financiers éventuellement concernés ainsi que la description du financement de l’opération ;</li>
<li>Le projet d’acte envisagé, incluant le prix et les conditions de paiement prévus pour l’opération, portant accord entre les parties sous condition suspensive de l’agrément du Franchiseur, le projet d’acte comportant obligatoirement, ce dont le Franchisé et l’Associé se portent fort, la mention faite à l’acquéreur de l’existence du droit de préemption du Franchiseur, que le tiers acquéreur sera en conséquence présumé connaître ;</li>
<li>Si le projet de cession porte sur les droits sociaux du Franchisé, la liste à jour des associés/actionnaires du Franchisé, la répartition du capital social, les statuts à jour, les conventions existant entre associés/actionnaires, les conventions de compte-courant, le dernier bilan, la dernière situation comptable, les droits de toute nature qui auraient pu être consentis à des tiers sur ces droits sociaux.</li>
</ul>
<h4>11.2 Agrément du successeur</h4>
<p>Si le Franchisé ou l’Associé Notifie une opération au titre de l’article 11.1 ci-dessus, le Franchiseur débutera la procédure d’agrément au vu d’un projet sérieux et complet comportant au moins les informations visées à l’article 11.1.3 ci-dessus.</p>
<p>A réception de la notification des éléments ci-dessus, le Franchiseur disposera d’un délai de trente (30) jours pour faire connaître aux parties son accord ou son désaccord, sans préjudice de l’application de l’article 11.3 ci-après. Le silence gardé par le Franchiseur dans le délai de trente (30) jours vaut rejet de la demande d’agrément.</p>
<p>Le Franchiseur sera tenu de motiver, le cas échéant, sa décision de refus de la demande d’agrément.</p>
<p>En cas d’agrément du Franchiseur, le Franchisé ou l’Associé disposera d’un délai de quarante-cinq (45) jours pour réaliser l’opération envisagée aux conditions prévues. A défaut, le Franchisé ou l’Associé devra à nouveau informer le Franchiseur de l’opération envisagée dans les conditions prévues à l’article 11.1 ci-dessus.</p>
<h4>11.3 Droit de préemption du Franchiseur</h4>
<p>Dans tous les cas énumérés aux paragraphes 11.1 à 11.2 ci-dessus, le Franchiseur dispose d’un droit de préemption lui permettant d’acquérir, pour lui-même ou pour toute personne physique ou morale qu’il souhaiterait se substituer, le ou les biens concernés, aux conditions stipulées dans le projet.</p>
<p>Le Franchiseur dispose d’un délai de trente (30) jours à compter de la réception de la Notification du projet transmis par le Franchisé en vue de l’agrément, pour Notifier au Franchisé sa décision, qui pourra être assortie d’une demande de garantie financière des engagements financiers du cessionnaire ou locataire-gérant par le Franchisé et/ou l’Associé. Le défaut de réponse du Franchiseur dans un délai de trente (30) jours vaut renonciation à l’exercice du droit de préemption.</p>
<p>Si le Franchiseur décide d’exercer son droit de préemption, il dispose d’un délai de quarante-cinq (45) jours à compter de cette Notification pour signer tout acte et faire tout ce qui est nécessaire à l’exercice effectif de la préemption. Le droit de préemption est exercé aux conditions particulières de droit et de prix Notifiées par le Franchisé.</p>
<p>Le Franchisé octroie également au Franchiseur un droit de préemption, aux conditions visées ci-avant, lui permettant d’acquérir, pour lui-même ou pour toute personne physique ou morale qu’il souhaiterait se substituer, le fonds de commerce, et/ou lui permettant de rependre l’exploitation du Point de Vente, dès l’instant où il aura perdu la qualité de Franchisé (le cas échéant, à la suite d’une faillite). Dans l’acte d’acquisition du fonds de commerce, ou dans le bail commercial souscrit pour l’exploitation du Point de Vente, le Franchisé s’engage à insérer une faculté de substitution/cession au profit du Franchiseur ou de tout tiers à qui le Franchiseur accorderait le bénéfice du contrat de franchise, et ce, à titre gratuit.</p>
<h3>12 RESILIATION</h3>
<h4>12.1 Résiliation du Contrat par le Franchiseur</h4>
<p class="dip-l3"><u>12.1.1 Résiliation sans mise en demeure préalable</u></p>
<p class="dip-intro">Afin de protéger le réseau et l’image de la Marque, et donc d’assurer au Franchisé l’exploitation paisible du Point de Vente pendant l’exécution du Contrat, le Franchiseur Notifiera au Franchisé le jeu de la présente clause résolutoire, sans mise en demeure préalable, ni recours à une procédure judiciaire, en cas de manquement grave de celui-ci à ses obligations contractuelles et telles que limitativement énumérées ci-après :</p>
<ul>
<li>Si le Franchisé a, lors de sa candidature ou dans tous documents annexes, fourni au Franchiseur des informations contenant des déclarations fausses ou trompeuses, ou a omis tout fait matériel utile aux relations contractuelles ;</li>
<li>En cas de communication tendancieuse et/ou trompeuse ou fausse, notamment à d’autres Franchisés du Réseau et à des tiers, et/ou de tentative de déstabilisation du Réseau telles que définie à l’article 5.2.9 du Contrat ;</li>
<li>En cas de violation des clauses d’approvisionnement exclusif du Contrat ;</li>
<li>En cas de violation des règles légales et conventionnelles d’hygiène, de propreté et de nettoyage ;</li>
<li>En cas de non-respect d’une des dispositions des articles 11 (Cession du Contrat), 13 (Non-concurrence) ou 14 (Confidentialité).</li>
</ul>
<p class="dip-l3"><u>12.1.2 Résiliation avec mise en demeure préalable</u></p>
<p class="dip-intro">En dehors des cas prévus ci-dessus, en cas d’inexécution ou de manquement par le Franchisé à l’une quelconque de ses obligations non listées à l’article 12.1.1 ci-dessus, à savoir :</p>
<ul>
<li>article 1.2 du Contrat relatif au caractère spécifique de la concession de franchise ;</li>
<li>article 1.4 du Contrat relatif à la territorialité de l’activité ;</li>
<li>article 3.2.2 du Contrat relatif à l’usage de la Marque ;</li>
<li>article 3.2.3 du Contrat relatif au développement de la notoriété de la Marque ;</li>
<li>article 3.2.4 du Contrat relatif aux atteintes à l’usage de la Marque ;</li>
<li>article 3.2.5 du Contrat relatif aux enseignes ;</li>
<li>article 3.2.6 du Contrat relatif à la Charte Graphique, aux Supports de communication et à la Papeterie commerciale ;</li>
<li>article 3.2.7 du Contrat relatif à l’affichage de la qualité de commerçant indépendant ;</li>
<li>article 4.1.1 du Contrat relatif à la formation initiale (et par renvoi à l’article 26.3.1 du Contrat) ;</li>
<li>article 4.1.2 du Contrat relatif à la formation permanente (et par renvoi à l’article 26.3.2 du Contrat) ;</li>
<li>article 4.2 du Contrat relatif au Manuel Opératoire ;</li>
<li>article 4.3.1 du Contrat relatif à l’assistance à la sélection de l’emplacement du Point de Vente par le Franchisé ;</li>
<li>article 4.3.2 du Contrat relatif à l’assistance à l’agencement et la décoration du Point de Vente;</li>
<li>article 4.4.1 du Contrat relatif à l’assistance informatique et les données ;</li>
<li>article 4.4.2 du Contrat relatif à l’animation du Réseau ;</li>
<li>article 4.4.3 du Contrat relatif aux visites et enquêtes ;</li>
<li>article 4.5 du Contrat relatif à la période de lancement ;</li>
<li>article 5.1.1 du Contrat relatif au respect général de l’image de la Marque et du Savoir-Faire ;</li>
<li>article 5.1.2 du Contrat relatif aux ventes et à la promotion des ventes ;</li>
<li>article 5.2.1 du Contrat relatif aux autorisations administratives et déclarations ;</li>
<li>article 5.2.2 du Contrat relatif au respect des obligations légales, réglementaires et normes contractuelles ;</li>
<li>article 5.2.3 du Contrat relatif au personnel du Franchisé ;</li>
<li>article 5.2.4 du Contrat relatif à l’exclusivité d’activité du Franchisé ;</li>
<li>article 5.2.5 du Contrat relatif aux assurances ;</li>
<li>article 5.2.6 du Contrat relatif à la promotion et la diffusion des Services et Produits sur Internet;</li>
<li>article 5.2.7 du Contrat relatif à la transmission des informations ;</li>
<li>article 5.2.8 du Contrat relatif aux règles de bonne conduite ;</li>
<li>article 5.2.9 du Contrat relatif à l’audit et à l’information ;</li>
<li>article 6 du Contrat relatif aux Produits et Services ;</li>
<li>article 7.1 du Contrat relatif à la communication de lancement (et par renvoi à l’article 26.4.1 du Contrat) ;</li>
<li>article 7.2 du Contrat relatif à la communication locale (et par renvoi à l’article 26.4.2 du Contrat);</li>
<li>article 7.3 du Contrat relatif à la communication numérique (et par renvoi à l’article 26.4.3 du Contrat ;</li>
<li>article 8.1 du Contrat relatif à la redevance initiale forfaitaire (et par renvoi à l’article 26.1.1 du Contrat) ;</li>
<li>article 8.2.1 du Contrat relatif à la redevance de marque (et par renvoi à l’article 26.2.1 du Contrat) ;</li>
<li>article 8.2.2 du Contrat relatif à la redevance d’assistance (et par renvoi à l’article 26.2.2 du Contrat) ;</li>
<li>article 8.3.1 du Contrat relatif aux modalités de paiement ;</li>
<li>article 8.3.4 du Contrat relatif à la garantie bancaire (et par renvoi à l’article 27 du Contrat) ;</li>
<li>article 9 du Contrat relatif à l’indépendance du Franchisé ;</li>
<li>article 24 du Contrat relatif au délai d’exécution des travaux,</li>
<li>ou de toutes autres obligations du Contrat, ou en cas d’agissements du Franchisé de nature à porter un préjudice au Franchiseur,</li>
</ul>
<p>ce dernier pourra, après Notification faite au Franchisé et non suivie d’effets dans un délai d’1 (un) mois, résilier de plein droit le Contrat par une nouvelle Notification, et ce, sans formalité judiciaire.</p>
<p>La résiliation prendra effet à compter de la présentation de cette seconde Notification au Franchisé.</p>
<h4>12.2 Résiliation du Contrat par le Franchisé</h4>
<p class="dip-intro">Réciproquement, et dans l’intérêt de l’équilibre entre les droits et obligations des Parties, le Franchisé Notifiera au Franchiseur le jeu de la présente clause résolutoire, après une mise en demeure préalable Notifiée au Franchiseur visant l’obligation à exécuter dans un délai de trente (30) jours, en cas de manquement du Franchiseur à ses obligations contractuelles et telles que limitativement énumérées ci-après :</p>
<ul>
<li>En cas de non-fourniture de la formation initiale définie à l’article 4.1.1 du Contrat ;</li>
<li>En cas de non remise initiale du Manuel Opératoire conformément à l’article 4.2 du Contrat ;</li>
<li>En cas de non mise à disposition de la Marque conformément à l’article 3.1 du Contrat.</li>
</ul>
<h4>12.3 Astreinte</h4>
<p>En cas d’inexécution par le Franchisé de l’une quelconque des obligations mises à sa charge par le Contrat, le Franchisé sera redevable envers le Franchiseur d’une somme de cinq cents euros (500 €) par jour de retard et par manquement, sans préjudice des dommages et intérêts que le Franchiseur pourrait par ailleurs demander pour réparer intégralement le préjudice subi en raison de l’inexécution.</p>
<p>Ce montant sera dû dans les quinze (15) jours de la Notification, adressée par le Franchiseur au Franchisé et/ou l’Associé, d’une mise en demeure de se conformer à ses obligations contractuelles.</p>
<h3>13 NON-CONCURRENCE</h3>
<h4>13.1 Pendant l’exécution du Contrat : Non-concurrence</h4>
<p>Comme condition déterminante des présentes, et afin de préserver le Savoir-Faire, la réputation, l’identité commune, et l’Image de la Marque pendant la durée du Contrat, le Franchisé et l’Associé s’interdisent (eux-mêmes, leurs dirigeants de droit ou de fait et/ou leurs conjoints éventuels) de créer, participer ou s’intéresser, directement ou indirectement, par eux-mêmes ou par personne interposée, à l’exploitation de toute activité concurrente de celle du Réseau, sauf dérogation préalable et écrite donnée par le Franchiseur.</p>
<h4>13.2 Après la cessation des effets du Contrat : Non-concurrence</h4>
<p>Comme condition déterminante du Contrat, et afin de préserver le Savoir-Faire, la réputation, l’identité commune et l’image de la Marque, en cas de cessation du Contrat pour quelque cause que ce soit, les Parties ont convenu que la stipulation d’une clause de non-concurrence était nécessaire à la protection du Savoir-Faire et de l’image de la Marque et n’était pas disproportionnée par rapport à cette nécessité pour le Franchiseur et dans l’intérêt du Réseau et de chacun de ses membres.</p>
<p>Ainsi, et pendant une période d’une (1) année après la cessation des effets du Contrat, quelle qu’en soit la cause, dans ou à partir du Point de Vente, le Franchisé et l’Associé s’interdisent (eux-mêmes, leurs dirigeants de droit ou de fait, l’Associé et/ou leurs conjoints éventuels et/ou leurs ascendants ou descendants) de créer, participer ou s’intéresser, directement ou indirectement, par eux-mêmes ou par personne interposée, à l’exploitation de toute activité concurrente de celle du Réseau, sauf dérogation préalable et écrite donnée par le Franchiseur.</p>
<p>Le Franchiseur pourra agir par voie de mesures provisionnelles pour faire cesser toute activité illicite concurrente qui serait entreprise par le Franchisé ou l’Associé (eux-mêmes, leurs dirigeants de droit ou de fait, et/ou leurs conjoints éventuels et/ou leurs ascendants ou descendants), en violation de la présente clause.</p>
<h3>14 CONFIDENTIALITÉ</h3>
<p>Le Franchisé et l’Associé s’engagent, tant pour la durée des présentes qu’après sa cessation pour quelque cause que ce soit, à ne communiquer, divulguer ou exploiter pour son propre compte ou pour le bénéfice d’un tiers, personne physique ou morale, toute information, connaissance ou savoir-faire confidentiels, concernant les méthodes d’exploitation de la franchise « L’ATELIER BY » qui pourraient lui être communiquées ou dont il aurait eu connaissance en raison de l’exploitation du Point de Vente.</p>
<p>Seront notamment considérés comme confidentiels au sens des présentes, toute information, connaissance, et notamment le Savoir-Faire, le Manuel Opératoire, communiqués aux personnes précitées par le Franchiseur pour l’exploitation du Point de Vente, de même que le contenu du Contrat.</p>
<p class="dip-intro">Sera considérée comme une violation de la présente clause, la tentative par le Franchisé, l’Associé, dont la personnalité a déterminé le consentement du Franchiseur d’exploiter en tout ou partie le concept « L’ATELIER BY » :</p>
<ul>
<li>Dans son ou ses autres entreprises dans lesquelles il détient le contrôle et/ou une participation majoritaire ;</li>
<li>Dans l’entreprise dans laquelle son conjoint, descendants ou ascendants détiendraient directement ou par personne interposée une participation même minoritaire;</li>
<li>Dans toute entreprise dans laquelle il détiendrait, directement ou par personne interposée une participation minoritaire ;</li>
<li>Dans l’hypothèse où le contrat de franchise du Réseau ne serait pas conclu pour cette ou ces entreprise(s).</li>
</ul>
<p>Le Franchisé et l’Associé devront imposer à leur personnel et intervenants externes qui ont des fonctions proches de la direction ou qui ont accès aux informations confidentielles, le respect par contrat de ces engagements de confidentialité.</p>
<p>En cas de non-respect de la présente clause, le Franchisé s’engage à payer au Franchiseur à titre de clause pénale, une somme de 30.000 € (trente mille euros), sans préjudice de tous ses autres droits et recours.</p>
<p>L’application de cette clause ne fait pas obstacle à la communication par le Franchisé aux administrations compétentes de toutes informations dont la communication est rendue obligatoire par la loi.</p>
<h3>15 OBLIGATIONS DES PARTIES A LA CESSATION DU CONTRAT</h3>
<p class="dip-intro">En cas de cessation du Contrat, pour quelque cause que ce soit, il est expressément convenu ce qui suit :</p>
<h4>15.1 Cessation de l’usage de la Marque, des droits de propriété intellectuelle et du Savoir-Faire</h4>
<p>Le Franchisé devra cesser immédiatement d’exploiter le Point de Vente sous l’Enseigne, d’utiliser le Savoir-Faire, et de faire référence à la Marque comme aux Droits de Propriété Intellectuelle appartenant au Franchiseur à peine de tous dommages et intérêts. De même, il ne pourra se présenter ou se prévaloir de la qualité de Franchisé ou d’ancien Franchisé du Réseau.</p>
<p>Il restituera immédiatement la Charte Graphique, la Charte Architecturale, le Manuel Opératoire et/ou les clés d’accès à ces supports ainsi que les supports de formation au Franchiseur.</p>
<p>Le Franchisé devra par ailleurs supprimer les fichiers informatiques contenant la Charte Graphique, la Charte Architecturale et le Manuel Opératoire et détruire toute version imprimée de la Charte Graphique, la Charte Architecturale et du Manuel Opératoire.</p>
<p>A ce titre, il cessera l’usage de tous logos, emblèmes, et de tous éléments publicitaires, promotionnels ou de communication reproduisant la Marque ou simplement distinctifs et liés à la franchise.</p>
<p>Le Franchisé devra, sous un délai de 30 (trente) jours, descendre, à ses frais, l’enseigne et supprimer de sa vitrine tout élément relatif à la Marque dès la cessation des effets du Contrat et cesser l’usage de tout document ou support comportant tout signe distinctif utilisant ou reproduisant la Marque.</p>
<p>Le Franchisé perd le droit d’utiliser la Marque pour ses lignes téléphoniques et son inscription dans les annuaires.</p>
<p>Le Franchisé devra cesser immédiatement toute utilisation, de quelque manière et à quelque titre que ce soit, le cas échéant, de l’ensemble des pages Internet du Site Internet, du blog, ou de la page d’un site de Réseau Social, qu’il avait créées pour faire la promotion des Services et Produits sous la Marque à compter de la date de cessation du Contrat.</p>
<p>Le Franchisé devra notamment faire disparaître de son site comme du site de tout tiers toute référence à la Marque, y compris si celle-ci résulte de techniques de référencement naturel ou est le fait de tiers, le Franchisé se portant fort de l’exécution de la présente clause par les tiers. A ce titre, il devra écrire, par lettre recommandée avec accusé de réception dans un délai de quinze (15) jours aux éditeurs des sites Internet associant la Marque à ses coordonnées en vue d’obtenir, à titre d’obligation de résultat, dans un délai de soixante (60) jours suivant la date de cessation des effets du Contrat, la cessation de l’usage de la Marque par ces tiers, et en justifier à première demande du Franchiseur.</p>
<p>Le Franchisé devra immédiatement procéder au retrait du Mobilier ainsi que de tous autres éléments dont il serait locataire ou dépositaire.</p>
<p class="dip-intro">Le Franchisé procédera à toute modification complémentaire spécifique du Point de Vente afin de prévenir toute association ou ressemblance avec un Point de Vente sous l’Enseigne du Réseau. Le Franchisé devra cesser, dans un délai de trente (30) jours à compter de la cessation du Contrat, toute exploitation des agencements et du concept architectural tels que définis dans la Charte Architecturale, et devra notamment cesser l’utilisation, sans que cette liste ne soit exhaustive :</p>
<ul>
<li>Du Mobilier ;</li>
<li>De la totalité des éléments de PLV et ILV</li>
<li>Enseigne extérieure et intérieure ;</li>
<li>Des uniformes</li>
<li>La couleur des murs de l’établissement</li>
<li>Les accessoires tels qu’emballages, outils</li>
<li>Les entêtes de courriers, noms propres des produits</li>
</ul>
<p>Le Franchisé cessera d’exploiter le Savoir-Faire. Il ne pourra plus utiliser d’élément caractéristique du Savoir-Faire du Franchiseur.</p>
<p>Dans le cas où le Franchisé n’aurait pas satisfait à l’une des obligations du présent article, le Franchiseur pourra retirer l’aménagement intérieur, ainsi que tous éléments et matériels publicitaires portant la Marque, et tous les éléments dont il est propriétaire et figurant à l’intérieur du Point de Vente, aux frais avancés du Franchisé, sur simple ordonnance de référé rendue par le Président du Tribunal francophone de l’Entreprise de Bruxelles, ou toute autre juridiction compétente.</p>
<h4>15.2 Paiement des sommes restant dues au Franchiseur</h4>
<p>Le Franchisé s’acquittera immédiatement auprès du Franchiseur de toutes sommes qu’il pourrait rester lui devoir au titre du Contrat.</p>
<h4>15.3 Cessation de l’usage du Logiciel - utilisation des données clients</h4>
<p>En exécution des stipulations de l’article 15.1 ci-dessus, le Franchisé cessera immédiatement toute utilisation du Logiciel et des bases de données gérées par le Logiciel, dès la date de cessation du Contrat, pour quelque cause que ce soit.</p>
<p>Le Franchisé devra également conserver copie des e-mails de ses clients. Il sera seul responsable de toute sauvegarde à cet effet.</p>
<h4>15.4 Rachat du Mobilier et des agencements</h4>
<p>Le Franchiseur aura la faculté, qu’il pourra exercer par Notification, dans les six (6) mois à compter de la cessation des effets du Contrat, quelle qu’en soit la cause (survenance du Terme, résiliation, etc.), d’acheter comptant tout ou partie du Mobilier et des agencements, à leur valeur nette comptable, et à l’euro symbolique si la valeur nette comptable est nulle.</p>
<p>En outre, dans le cas où le Franchisé souhaiterait céder tout ou partie du Mobilier et des agencements dans les {{ delai_mobilier }} à compter de la cessation des effets du Contrat, il s’engage à le Notifier au Franchiseur préalablement à toute cession, en identifiant précisément le Mobilier, et les agencements concernés.</p>
<p>Le Franchiseur disposera alors d’un délai d’un (1) mois à compter de la réception de la Notification par le Franchisé de sa volonté de céder tout ou partie du Mobilier et des agencements, pendant laquelle le Franchisé ne pourra procéder à la cession envisagée au profit d’un tiers, pour Notifier au Franchisé s’il souhaite acquérir le Mobilier et les agencements concernés à leur valeur nette comptable à l’euro symbolique si la valeur nette comptable est nulle.</p>
<p>En l’absence de réponse du Franchiseur dans un délai d’un (1) mois à compter de la Notification par le Franchisé de sa volonté de céder tout ou partie du Mobilier et des agencements ou en cas de réponse négative du Franchiseur, le Franchisé sera libre de procéder à la cession envisagée au profit de tout tiers.</p>
<p>Le Franchiseur dispose par ailleurs d’un droit de préemption lui permettant d’acquérir, pour lui-même ou pour toute personne physique ou morale qu’il souhaiterait se substituer, tout ou partie du Mobilier, en cas d’ouverture à l’encontre du Franchisé, d’une procédure en réorganisation judiciaire, liquidation ou faillite et dès lors que le Franchisé souhaiterait vendre tout ou partie du Mobilier et des agencements.</p>
<p>Si le Franchiseur décide d’exercer son droit de préemption, il dispose d’un délai d’un (1) mois à compter de cette Notification pour signer tout acte et faire tout ce qui est nécessaire à l’exercice effectif de la préemption.</p>
<p>Le droit de préemption est exercé aux conditions particulières de droit et de prix fixées dans le projet de cession ou dans l’ordonnance du juge-commissaire autorisant la cession ou dans le procès-verbal de vente aux enchères après liquidation judiciaire, et Notifié au Franchiseur par le Franchisé.</p>
<p>Dès lors, toute promesse ou tout acte concernant ce ou ces biens devra comporter mention du droit du Franchiseur et être accepté par la tierce partie sans réserve.</p>
<p>Le droit de préemption du Franchiseur s’appliquera pendant toute la durée du Contrat ainsi que pendant les deux (2) ans à compter de la cessation des effets du Contrat, quelle qu’en soit la cause.</p>
<p>Il est expressément convenu que la présente clause vaut promesse de vente au profit du Franchiseur.</p>
<h4>15.5 Information de la clientèle</h4>
<p>Les Parties conviennent d’ores et déjà qu’à la date de cessation des effets du Contrat, pour quelque cause que ce soit, le Franchiseur adressera, sous son en-tête, un courrier à l’ensemble des clients et partenaires du Franchisé pour les informer de la cessation des effets du Contrat, lequel courrier sera conforme au modèle figurant dans le Manuel Opératoire.</p>
<h3>16 DIVISIBILITE</h3>
<p>S’il advenait pour quelque cause que ce soit, qu’une ou plusieurs des clauses du Contrat ne puisse être appliquées ou soient déclarées non valides par une décision de justice définitive, toutes les autres clauses demeureraient valables et auraient force de loi entre les parties, à condition cependant qu’il ne soit pas porté atteinte aux clauses fondamentales du Contrat, en l’absence desquelles les parties n’auraient pas contracté.</p>
<p>Le cas échéant, les autres contrats conclus entre les Parties existent de manière autonome et ne sont pas liés au Contrat, avec lequel ils ne sauraient constituer un ensemble contractuel indivisible. Ils n’ont donc pas à avoir d’échéance commune. Ils se poursuivront donc dans leurs termes respectifs à la date à laquelle le Contrat cessera lui-même de produire ses effets, sans être frappés d’aucune manière de caducité.</p>
<h3>17 TOLÉRANCE</h3>
<p>Le non-exercice par le Franchiseur d’un recours auquel il a droit, en vertu des présentes, à cause de quelque défaut ou omission du Franchisé, n’affecte pas son droit d’exercer ledit recours pour tout autre manquement subséquent du même ordre ou d’un ordre différent, ou même pour celui qui n’a pas fait l’objet d’un recours ou d’une réclamation immédiate.</p>
<p>L’omission par le Franchiseur d’invoquer la résiliation de plein droit des présentes ou d’exercer un droit acquis en vertu des présentes, n’affectera en aucune façon son droit de l’invoquer ou de l’exercer dans le futur.</p>
<h3>18 DONNÉES PERSONNELLES DU FRANCHISÉ ET DE L'ASSOCIÉ</h3>
<p>Les données à caractère personnel contenues dans les questionnaires de candidatures, le Contrat et leurs suites concernant le Franchisé et / ou l’Associé, le représentant légal, les associés ou actionnaires, les salariés du Franchisé sont toutes nécessaires à l’étude, la gestion, l’exécution et le suivi des contrats souscrits du Franchiseur.</p>
<p>Les informations concernant le Franchisé, l’Associé, le représentant légal, les associés ou actionnaires du Franchisé pourront également, sauf opposition, être communiquées aux fournisseurs référencés par le Franchiseur.</p>
<p>Sauf opposition, le Franchisé, l’Associé, le représentant légal, les associés ou actionnaires, les salariés du Franchisé pourront recevoir des actualités et des offres de la part du Franchiseur ou des fournisseurs référencés par le Franchiseur.</p>
<p class="dip-intro">Conformément au Règlement européen n° 2016/679 du 27 avril 2016 relatif à la protection des personnes physiques à l’égard du traitement des données à caractère personnel et à la libre circulation de ces données, ainsi qu’à la loi du 30 juillet 2018 relative à la protection des personnes physiques à l'égard des traitements de données à caractère personnel, le Franchisé, l’Associé, le représentant légal, les associés ou actionnaires du Franchisé disposent des droits suivants :</p>
<ul>
<li>droit d’accès,</li>
<li>droit de rectification</li>
<li>droit de suppression,</li>
<li>droit à l’effacement des informations le concernant ainsi que,</li>
<li>d’un droit d’opposition à recevoir des offres de la part du Franchiseur ou des fournisseurs référencés par le Franchiseur,</li>
<li>droit à la limitation du traitement,</li>
<li>droit de définir les directives générales et particulières définissant la manière dont elle entend que soient exercés, après son décès, ces droits,</li>
<li>droit à la portabilité, et</li>
<li>droit d’introduire une réclamation auprès de l’Autorité de protection des données.</li>
</ul>
<p>Pour toute demande, le Franchisé, l’Associé, le représentant légal, les associés ou actionnaires, et les salariés du Franchisé peuvent s’adresser au siège social du Franchiseur.</p>
<h3>19 DROIT APPLICABLE – LANGUE – COMPETENCE</h3>
<p>Le Contrat est soumis au droit belge.</p>
<p>La langue du Contrat est le français. La version française est la seule à faire foi pour l’interprétation du Contrat par toute juridiction, prévalant sur toute traduction éventuellement établie, laquelle n’a pu être fournie que pour information et ne pouvant créer de droits.</p>
<p>En cas de litige relatif au Contrat, tenant, notamment, à sa formation, sa validité, son interprétation, son exécution ou son inexécution, son interruption ou sa résiliation, les Parties conviennent de soumettre le litige à la compétence exclusive des tribunaux de l’entreprise francophones du siège social du Franchiseur, même en cas de référé, de demande incidente ou de pluralité de défendeurs.</p>
<h2>IV. CONDITIONS PARTICULIÈRES COMPORTANT LES DÉSIGNATIONS AINSI QUE LES DÉROGATIONS AUX CONDITIONS GÉNÉRALES ISSUES DE LA NÉGOCIATION CONDUITE ENTRE LES PARTIES</h2>
<h3>20 DESIGNATION DU FRANCHISE</h3>
<section data-si="franchise_statut=en formation">
<p>Le Franchisé est <strong>{{ associe }}</strong>, {{ naissance }}, de nationalité {{ nationalite }}, demeurant {{ adresse_domicile }}, {{ situation_matrimoniale }}, <strong>agissant au nom et pour le compte de la société {{ franchise_denomination }} en formation</strong>, {{ franchise_forme }}, au capital de {{ franchise_capital }}, en cours d’immatriculation à la Banque Carrefour des Entreprises, dont le siège social sera sis à {{ franchise_siege }}.</p>
<p>A compter de la date de l’immatriculation régulière de la société {{ franchise_denomination }} à la Banque Carrefour des Entreprises, le Contrat sera réputé avoir été conclu par le Franchisé dès l’origine.</p>
<p>A défaut d’immatriculation de la société du Franchisé, la personne ayant agi au nom de la société en formation avant que celle-ci ait acquis la jouissance de la personnalité morale, soit {{ associe }}, {{ naissance }}, de nationalité {{ nationalite }}, demeurant {{ adresse_domicile }}, {{ situation_matrimoniale }}, sera tenue personnellement et indéfiniment des actes ainsi accomplis.</p>
<p>En outre, et dans l’hypothèse où la société du Franchisé ne serait pas immatriculée, la personne ayant agi au nom de la société en formation/l’Associé s’engage à s’immatriculer à la Banque Carrefour des Entreprises en tant qu’entrepreneur individuel.</p>
<p>Enfin, la personne ayant agi au nom de la société en formation/l’Associé reconnaît qu’il a la qualité de commerçant qu’en signant le Contrat, il contracte un engagement commercial, lequel demeurerait valide, nonobstant le défaut d’immatriculation de l’Associé en qualité de commerçant à la Banque Carrefour des Entreprises,</p>
</section>
<section data-si="franchise_statut=constituée">
<p>Le Franchisé est la <strong>société {{ franchise_denomination }}</strong>, {{ franchise_forme }}, au capital de {{ franchise_capital }}, immatriculée à la Banque Carrefour des Entreprises sous le numéro {{ franchise_bce }}, dont le siège social est sis {{ franchise_siege }}, représentée aux présentes par {{ franchise_representant }}, et disposant de tous pouvoirs à l’effet des présentes.</p>
</section>
<h3>21 DESIGNATION DE L’ASSOCIE – SOLIDARITE</h3>
<p class="dip-intro">S’il n’existe qu’un associé détenant le contrôle de la société au sens de l’article 1:17 du Code des sociétés et des associations :</p>
<p>L’Associé est <strong>{{ associe }}</strong>, {{ naissance }}, de nationalité {{ nationalite }}, et demeurant {{ adresse_domicile }}, {{ situation_matrimoniale }}, lequel en est le dirigeant tant en droit qu’en fait.</p>
<p>L’Associé et le Franchisé s’engagent solidairement dans l’exécution des obligations pesant sur eux au titre du Contrat.</p>
<h3>22 IDENTIFICATION DES DROITS SOCIAUX DE L’ASSOCIE</h3>
<p>A la date de signature du Contrat, l’Associé possède {{ associe_parts }} du capital social et des droits de vote du Franchisé.</p>
<p>L’apport personnel réellement disponible, déclaré par le Franchisé et l’Associé, figure en annexe 15 « Déclaration d’apport personnel ». Les engagements personnels de l’Associé sont précisés dans le contrat d’associé signé le même jour.</p>
<h3>23 DESIGNATION DU POINT DE VENTE</h3>
<p>Le Point de Vente désigne le local situé à l’adresse suivante : {{ pdv_adresse }}, d’une superficie totale de {{ pdv_surface }} m² et d’une surface de vente de {{ pdv_surface_vente }} m².</p>
<p>Le Point de Vente sera exploité en vertu d’un bail commercial ou professionnel à signer par le Franchisé, soumis aux dispositions en vigueur sur le Territoire, à moins que celui-ci ne soit propriétaire des locaux concernés.</p>
<p>Le bail respecte le cadre de bail commercial du Réseau remis au Franchisé avec le DIP (annexe 10 du DIP) : il est validé par le Franchiseur avant sa signature et comporte notamment les clauses, signées par le bailleur, de caractère accessoire au Contrat, de substitution et cession libre au profit du Franchiseur, de sous-location, de droit de préemption sur l’immeuble, de financement et de permis. Il est joint au Contrat lors de la signature de celui-ci.</p>
<p>Le Franchisé s’engage à remettre une copie de chaque bail au Franchiseur dès la signature de celui-ci, ou le cas échéant le titre de propriété concernant les locaux en question.</p>
<h3>24 DATE D’OUVERTURE DU POINT DE VENTE – DELAI D’EXECUTION DES TRAVAUX</h3>
<p>Les Parties conviennent que la date d’ouverture du Point de Vente est celle de la fin du délai d’exécution des travaux définis à l’article 4.3.2 (a) du Contrat, les travaux devant être exécutés dans un délai de quatre (4) mois à compter de la date de signature du Contrat.</p>
<p>Le Franchisé s’engage à agir avec diligence dans l’accomplissement de toutes les formalités et dans la réalisation de tous les travaux nécessaires à l’ouverture du Point de Vente. Le Franchisé s’engage à informer le Franchiseur, par Notification, de la date effective d’ouverture dix (10) jours avant l’ouverture du Point de Vente.</p>
<p>Le Franchisé devra informer le Franchiseur, dans les meilleurs délais, de la survenance de tout événement exceptionnel susceptible de l’empêcher d’ouvrir le Point de Vente avant la date prévue par le présent article. Il fournira au Franchiseur toutes les informations qu’il possédera sur ledit évènement. Une nouvelle échéance d’ouverture du Point de Vente pourra être décidée d’un commun accord par les Parties et devra faire l’objet d’un avenant au Contrat. En l’absence d’avenant au Contrat, l’ouverture du Point de Vente devra avoir lieu avant la date fixée par le présent article, à peine d’inexécution pour le Franchisé.</p>
<p>Le Franchiseur s’engage à faire ses meilleurs efforts pour ne pas entraver le déroulement des travaux d’aménagement du local du Franchisé par son inertie.</p>
<h3>25 DATE D’EFFET DU CONTRAT</h3>
<p>Le Contrat prend effet le {{ date_effet }}.</p>
<h3>26 DISPOSITIONS FINANCIERES</h3>
<h4>26.1 Redevance initiale forfaitaire</h4>
<p class="dip-l3"><u>26.1.1 Montant initial</u></p>
<p>Le montant de la redevance initiale forfaitaire défini à l’article 8.1 du Contrat est de {{ droit_entree }}.</p>
<p>Un acompte de {{ acompte_droit_entree }} de ce montant est payé à la signature du Contrat ; le solde est payé à la prise d’effet du Contrat (article 25).</p>
<p class="dip-l3"><u>26.1.2 Montant en cas de cession</u></p>
<p>Le montant la redevance initiale forfaitaire que devra payer le cessionnaire en cas de cession du Contrat, tel que défini à l’article 8.1 du Contrat, sera d’un montant de {{ droit_entree_cession }}.</p>
<h4>26.2 Redevances</h4>
<p class="dip-l3"><u>26.2.1 Redevance de marque</u></p>
<p>Le montant de la redevance de Marque prévue à l’article 8.2.1 est de {{ redevance_marque }}.</p>
<p>26.2.2 <u>Redevance d’assistance</u></p>
<p>Le montant de la redevance d’assistance prévue à l’article 8.2.2 est de {{ redevance_assistance }}.</p>
<p>26.2.3<u> Redevance marketing</u></p>
<p>Le montant de la redevance publicitaire prévue à l’article 8.2.3 est de {{ redevance_marketing }}.</p>
<p class="dip-l3"><u>26.2.4 Système de caisse, webshop et annexes</u></p>
<p>Le montant de la redevance du système de caisse, du webshop et de leurs annexes prévue à l’article 8.2.4 est de {{ redevance_caisse }}.</p>
<p class="dip-l3"><u>26.2.5 Monnayeur CashDro</u></p>
<p>Le montant de la redevance du monnayeur CashDro, obligatoire, prévue à l’article 8.2.5 est de {{ redevance_cashdro }}.</p>
<h4>26.3 Formation</h4>
<p class="dip-l3"><u>26.3.1 Formation initiale</u></p>
<p class="dip-intro"><strong>A.</strong> <strong>Formation initiale du Franchisé, du/des Responsable(s)</strong></p>
<p>Le coût et la durée de la formation initiale définie à l’article 4.1.1 du Contrat sont définis ci-après selon le bénéficiaire de la formation.</p>
<ul>
<li>Formation franchisé (comprise dans le droit d’entrée)</li>
<li>Formation manager (comprise dans le droit d’entrée)</li>
</ul>
<p>Après la quatrième ouverture du franchisé, le franchiseur lui permettra le libre choix de faire ses formations par lui-même sans devoir rémunérer le franchiseur.</p>
<p class="dip-intro">La durée de la formation du Franchisé se répartit comme suit :</p>
<ul>
<li>une formation théorique de {{ formation_theorique }} ;</li>
<li>une formation pratique de {{ formation_pratique }} dans un Point de Vente L’ATELIER BY désigné par le Franchiseur.</li>
</ul>
<p class="dip-intro"><strong>Formations supplémentaires du Responsable :</strong></p>
<p>Responsable : à convenir à la signature du contrat soit par jour soit pour la période définie</p>
<p class="dip-intro"><strong>B.</strong> <strong>Formation initiale complémentaire du Franchisé et du/des Responsable(s)</strong></p>
<p>En cas d’échec de la formation initiale, le Franchisé devra à nouveau suivre la formation à sa charge.</p>
<p class="dip-intro"><strong>C.</strong> <strong>Formation initiale du cessionnaire</strong></p>
<p>La formation initiale du cessionnaire défini à l’article 4.1.1 du Contrat est de {{ formation_cessionnaire }}.</p>
<p class="dip-l3"><u>26.3.2 Formation permanente et de recyclage du Franchisé et du Responsable du Point de Vente</u></p>
<p>Le coût de la formation permanente du Franchisé et/ou du Responsable est comprise dans les royalties</p>
<h4>26.4 Communication</h4>
<p class="dip-l3"><u>26.4.1 Communication de lancement</u></p>
<p>Le montant de la redevance de communication de lancement prévue à l’article 7.1 du Contrat est de {{ com_lancement }}</p>
<p class="dip-l3"><u>26.4.2 Communication locale</u></p>
<p>Le montant du budget que le Franchisé s’engage à consacrer à sa communication locale prévue à l’article 7.2 du Contrat est de 1 % (1 pour cent) du Chiffre d’Affaires mensuel du Franchisé au titre du mois considéré.</p>
<p class="dip-l3"><u>26.4.3 Communication numérique</u></p>
<p>Le montant de la redevance de communication numérique prévue à l’article 7.3 du Contrat est de {{ com_numerique }} ;</p>
<h4>26.5 Indexation</h4>
<p>Toutes les sommes forfaitaires dues en application du Contrat seront actualisées de plein droit, au 1er janvier de chaque année, et pour la première fois le {{ indexation_debut }}, par application de l’indice du prix de la consommation (publié par le STATBEL), l’indice de référence étant celui du mois de {{ indexation_indice }}.</p>
<p class="dip-intro">La formule suivante est appliquée :</p>
<p style="text-align:center">P1= <u>P0xS1</u></p>
<p style="text-align:center">S0</p>
<p>P1 = prix révisé</p>
<p>P0 = prix d’origine, fixé aux présentes</p>
<p>S0 = dernier indice publié à la date de la précédente révision ou indice de référence (indice du mois de {{ indexation_indice }})</p>
<p>S1 = dernier indice publié à la date de la révision</p>
<p>Cette actualisation ne s’appliquera qu’à la hausse, les montants figurant ci-dessus constituant des montants minimums applicables pendant la durée du Contrat.</p>
<h3>27 GARANTIE BANCAIRE</h3>
<p>Le montant de la garantie bancaire définie à l’article 8.3.4 du Contrat est de {{ garantie_bancaire }}.</p>
<h3>28 SIGNATURE ELECTRONIQUE DU DIP</h3>
<p>Le Franchisé reconnaît avoir reçu et signé personnellement le DIP n° {{ dip_numero }} le : {{ date_signature_dip }}.</p>
<p>Fait en un exemplaire original</p>
<p class="dip-intro"><strong>Le Franchiseur Le Franchisé L’Associé</strong></p>
<h2>ANNEXE 1 : TERRITOIRE CONCÉDÉ (ZONE DE CHALANDISE)</h2>
<p>{{ territoire }}</p>
<div data-carte="zone"></div>
<h2>ANNEXE 14 : ÉTUDE DE MARCHÉ CERTIFIÉE</h2>
<section data-si="dans_dossier="><p data-etude="certifiee">L’étude de marché certifiée établie pour le Point de Vente est jointe à la présente annexe et en fait partie intégrante. Le Franchisé et l’Associé reconnaissent l’avoir reçue et en avoir pris connaissance avant la signature du Contrat.</p></section>
<section data-si="dans_dossier=oui"><p>L’étude de marché certifiée établie pour le Point de Vente sera jointe au Contrat lors de sa signature et en fera partie intégrante.</p></section>
<p>Cette étude ne constitue ni une garantie de chiffre d’affaires ni un engagement du Franchiseur sur la rentabilité du Point de Vente (article II.2.3).</p>
<h2>ANNEXE 15 : DÉCLARATION D’APPORT PERSONNEL</h2>
<p>Le Franchisé et l’Associé déclarent, sous leur responsabilité, que l’apport personnel réellement disponible pour le financement du Point de Vente s’élève, à la date du Contrat, à <strong>{{ apport_montant }}</strong>.</p>
<p>Composition et origine des fonds : {{ apport_detail }}.</p>
<p>Les fonds sont déposés auprès de : {{ apport_compte }}.</p>
<p>Ils certifient que cet apport n’est grevé d’aucun engagement qui n’aurait pas été déclaré au Franchiseur (prêt, garantie, condition de remboursement) et s’engagent à en justifier sur simple demande (extrait de compte, attestation bancaire). Ils reconnaissent que le Franchiseur a apprécié leur candidature au vu de cette déclaration ; une déclaration inexacte pourra être invoquée par le Franchiseur comme un manquement au Contrat.</p>
<p>Fait à ………………………, le {{ date_contrat }}.</p>
<table><thead><tr><td><strong>Le Franchisé</strong></td><td><strong>L’Associé</strong></td></tr></thead><tr><td><br>« Lu et approuvé »<br><br><br></td><td><br>« Lu et approuvé »<br><br><br></td></tr></table>
<h2>ANNEXE 16 : MODÈLE DE PRATIQUE COMPTABLE</h2>
<section data-si="dans_dossier="><p>Le modèle de pratique comptable visé à l’article 5.2.7 est joint à la présente annexe et en fait partie intégrante.</p></section>
<section data-si="dans_dossier=oui"><p>Le modèle de pratique comptable visé à l’article 5.2.7 sera remis au Franchisé lors de la signature du Contrat et en fera partie intégrante.</p></section>
</div>
<section data-si="dans_dossier=oui"><div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Candidat</th></tr><tr><td></td><td></td></tr></table></div></section><section data-si="dans_dossier="><div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Franchisé</th><th>L’Associé</th></tr><tr><td></td><td></td><td></td></tr></table></div></section>
DIPHTML,
    ],
    [
        'code' => 'dip-annexe-8',
        'n' => 8,
        'nom' => 'DIP · Annexe 8 — Frais d’aménagement et dépenses liées à l’enseigne',
        'vars' => [],
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>ANNEXE 8 : LISTE DES FRAIS D’AMENAGEMENT ET AUTRES DEPENSES SPECIFIQUES LIEES A L’ENSEIGNE</h1>
<ul>
<li><strong><u>Liste des frais d’aménagement d’un Point de Vente sous l’Enseigne </u></strong></li>
</ul>
<p class="dip-intro"><u>Rappel :</u></p>
<p>Ces données ne sont fournies qu’à titre indicatif, elles ont été obtenues à partir de chiffres moyens tirés de la connaissance du montant des travaux préalables à l’ouverture du Point de Vente sous enseigne et qui ont pu être portés à la connaissance du Franchiseur. A ce titre, ces chiffres ne peuvent être compris comme des maximum s’appliquant au projet du Franchisé.</p>
<p>Ces montants peuvent varier notamment selon les caractéristiques du local (surface, caractéristiques, emplacement, etc.), la zone de chalandise, l’étendue des travaux qui devront être réalisés dans le local, ou encore les fournisseurs choisis. Il conviendra donc pour le candidat de déterminer lui-même ces coûts en prenant en compte les caractéristiques du local qui aura été choisi.</p>
<p class="dip-intro"><strong>Exemple pour une surface d’environ 200 m²</strong></p>
<table><thead><tr><td><strong>Type de coût</strong></td><td><strong>Coût Estimé HT</strong></td><td><strong>Commentaires</strong></td></tr></thead><tr><td><strong>Travaux d’agencement</strong></td><td>3000 €/m²</td><td></td></tr><tr><td><strong>Mise en conformité ERP</strong></td><td>30.000 €</td><td></td></tr><tr><td><strong>Ventilation / Extraction</strong></td><td>35.000 €</td><td></td></tr><tr><td><strong>Concept store intérieur</strong></td><td>36.000 €</td><td></td></tr><tr><td><strong>Concept Store Extérieur</strong></td><td>25.000 €</td><td></td></tr><tr><td><strong>Equipement de cuisine</strong></td><td>38.000 €</td><td></td></tr><tr><td><strong>Agencement intérieur et terrasse</strong></td><td>28.000 €</td><td></td></tr><tr><td><strong>Agencement extérieur</strong></td><td>20.000 €</td><td></td></tr></table>
<p>* Ce tableau n’inclut ni le pas de porte ou droit au bail éventuel, les honoraires d’agence immobilière et le dépôt de garantie initial lié à la location, ni les autres dépenses liées à la création d’une entreprise mais non spécifiques à l’enseigne (constitution de la société, frais de conseils etc…).</p>
<ul>
<li><strong><u>Autres dépenses relatives à l’Enseigne </u></strong></li>
</ul>
<table><thead><tr><td><strong>Type de coût</strong></td><td><strong>Coût estimé HT</strong></td><td><strong>Commentaires</strong></td></tr></thead><tr><td><strong>Equipements informatique et numérique</strong></td><td>4.100 €</td><td>Location 119 €/ mois</td></tr><tr><td><strong>Auxiliaires sono Bose</strong></td><td>3.500 €</td><td></td></tr><tr><td><strong>Visite technique Chef projet travaux</strong></td><td>400 €</td><td>Hors frais de déplacement</td></tr><tr><td><strong>Plans d’adaptation des éléments de la Charte Architecturale au local et plans d’exécution des travaux du Point de Vente </strong></td><td>14.000 €</td><td></td></tr></table>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Candidat</th></tr><tr><td></td><td></td></tr></table></div>
DIPHTML,
    ],
    [
        'code' => 'dip-annexe-9',
        'n' => 9,
        'nom' => 'DIP · Annexe 9 — Programme de formation et compétences à acquérir',
        'vars' => [['key' => 'formation_theorique', 'label' => 'Formation théorique — durée et lieu (ex. minimum 5 (cinq) jours au siège social du Franchiseur)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'formation_pratique', 'label' => 'Formation pratique — durée (ex. minimum 10 (dix) jours)', 'source' => 'manual', 'required' => true, 'defaultValue' => '']],
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>ANNEXE 9 : PROGRAMME DE FORMATION ET COMPÉTENCES À ACQUÉRIR</h1>
<h2>1. Organisation de la formation initiale</h2>
<p class="dip-intro">La formation initiale définie à l’article 4.1.1 du Contrat se répartit comme suit :</p>
<ul>
<li>une formation théorique de {{ formation_theorique }} ;</li>
<li>une formation pratique de {{ formation_pratique }} dans un Point de Vente L’ATELIER BY désigné par le Franchiseur.</li>
</ul>
<p>Chaque module et chaque compétence sont validés par le formateur, le consultant qualité et le Franchiseur.</p>
<h2>2. Programme détaillé : le Guide des formations et compétences</h2>
<p>Le programme détaillé de la formation figure dans le « Guide des formations et compétences » de L’ATELIER BY : les vingt-cinq modules de formation et leur durée, les compétences à acquérir, réparties en cinq blocs (transversal, vente, traiteur, boulangerie, management), et les évaluations de validation.</p>
<p>Ce guide est tenu à jour par le Franchiseur à partir de son référentiel de formation. Il est remis au Franchisé avant le début de la formation initiale. Le Candidat peut le consulter sur simple demande avant la signature du Contrat.</p>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Candidat</th></tr><tr><td></td><td></td></tr></table></div>
DIPHTML,
    ],
    [
        'code' => 'dip-annexe-10',
        'n' => 10,
        'nom' => 'DIP · Annexe 10 — Cadre de bail commercial et exemple de bail',
        'desc' => 'Le cadre de bail du réseau (clauses signées par le bailleur, permis socio-économique à vérifier, bail joint au contrat), les règles impératives du bail commercial en Belgique et un exemple de bail à adapter.',
        'vars' => [['key' => 'pdv_adresse', 'label' => 'Point de vente — adresse, art. 23', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'pdv_surface', 'label' => 'Point de vente — superficie totale (m²)', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'bail_preavis', 'label' => 'Bail — préavis de sortie des deux premières années', 'source' => 'manual', 'required' => false, 'defaultValue' => 'trois (3) mois'], ['key' => 'bail_paliers', 'label' => 'Bail — loyer progressif par paliers sur les…', 'source' => 'manual', 'required' => false, 'defaultValue' => 'trois (3) premières années'], ['key' => 'bail_deduction', 'label' => 'Bail — part des investissements du preneur déduite du loyer', 'source' => 'manual', 'required' => false, 'defaultValue' => '50 % (cinquante pour cent)'], ['key' => 'bail_preemption_delai', 'label' => 'Bail — délai du droit de préemption sur l’immeuble', 'source' => 'manual', 'required' => false, 'defaultValue' => 'soixante (60) jours'], ['key' => 'bail_financement_delai', 'label' => 'Bail — délai d’obtention du crédit (clause suspensive)', 'source' => 'manual', 'required' => false, 'defaultValue' => 'nonante (90) jours'], ['key' => 'bail_permis_delai', 'label' => 'Bail — délai d’obtention des permis', 'source' => 'manual', 'required' => false, 'defaultValue' => 'six (6) mois']],
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>ANNEXE 10 : CADRE DE BAIL COMMERCIAL ET EXEMPLE DE BAIL</h1>
<p><strong>Tout bail d’un Point de Vente L’ATELIER BY en Belgique respecte le présent cadre et est validé par le Franchiseur avant sa signature. Sans bail conforme, pas de contrat de franchise.</strong></p>
<p>Le Point de Vente sera exploité en vertu d’un bail commercial à signer par le Franchisé (article 23 du Contrat). Le Candidat reçoit d’abord le présent DIP : le Contrat ne peut être signé qu’après un délai de réflexion d’un mois, soit trente et un (31) jours, à compter de sa remise (article X.27 du Code de droit économique). Le bail, conforme au présent cadre, est joint au Contrat lors de la signature de celui-ci.</p>
<p>La présente annexe est fournie à titre d’information : le Candidat fait relire son bail par son conseil avant de le signer.</p>
<h2>1. Cadre de bail commercial</h2>
<h3>1.1 Durée et sortie</h3>
<ul>
<li>Bail de neuf (9) ans, aux mêmes dates et aux mêmes échéances que le contrat de franchise.</li>
<li>Renouvellement pour neuf (9) ans, à demander entre le dix-huitième et le quinzième mois avant l’échéance ; le Franchiseur suit ce calendrier.</li>
<li>Sortie simple les deux premières années : le preneur peut mettre fin au bail à tout moment, moyennant un préavis de {{ bail_preavis }}, sans indemnité.</li>
<li>Ensuite, sortie légale à l’expiration de chaque triennat. L’indemnité éventuelle est réglée par le contrat de franchise.</li>
<li>Destination large : boulangerie, pâtisserie, petite restauration, vente à emporter.</li>
</ul>
<h3>1.2 Loyer</h3>
<ul>
<li>Loyer progressif, par paliers sur les {{ bail_paliers }}.</li>
<li>Par défaut, {{ bail_deduction }} des investissements du preneur dans l’immeuble sont déduits du loyer, répartis sur les douze (12) premiers mois, dix-huit (18) au plus, sur factures.</li>
</ul>
<h3>1.3 Clauses signées par le bailleur dans le bail</h3>
<p class="dip-intro">Ce sont des conditions sans lesquelles le Franchiseur ne contracte pas. Un engagement du seul Franchisé ne suffit pas : chacune est écrite dans le bail et signée par le bailleur.</p>
<table><thead><tr><td style="width:46mm"><strong>Clause</strong></td><td><strong>Ce que le bail prévoit</strong></td></tr></thead>
<tr><td><strong>1. Caractère accessoire</strong></td><td>Le bail est l’accessoire du contrat de franchise L’ATELIER BY : il y est directement lié et lui est subordonné, ce que le bailleur reconnaît. Les lieux servent uniquement à un Point de Vente sous l’Enseigne.</td></tr>
<tr><td><strong>2. Substitution et cession libre</strong></td><td>À la fin du contrat de franchise, quelle qu’en soit la cause, le Franchiseur ou tout tiers qu’il désigne peut reprendre le bail gratuitement, sans indemnité ni droit d’entrée, pour garantir la continuité de l’exploitation. Le preneur peut céder librement le bail au Franchiseur ou à la société désignée par lui. Le bailleur renonce d’avance à s’y opposer.</td></tr>
<tr><td><strong>3. Sous-location</strong></td><td>Autorisée d’avance, en tout ou en partie, au Franchiseur, à toute société qu’il désigne ou à un franchisé du Réseau, sans nouvel accord ni majoration de loyer.</td></tr>
<tr><td><strong>4. Droit de préemption sur l’immeuble</strong></td><td>En cas de vente de l’immeuble à un tiers, le Franchiseur a la priorité d’achat : le bailleur lui notifie le prix et les conditions par lettre recommandée, et le Franchiseur dispose de {{ bail_preemption_delai }} pour acquérir aux mêmes conditions, lui-même ou par une société qu’il désigne.</td></tr>
<tr><td><strong>5. Clause suspensive de financement</strong></td><td>Le bail est conclu sous la condition de l’obtention, par le preneur, des crédits d’investissement dans les {{ bail_financement_delai }} de sa signature. À défaut, établi par deux refus bancaires écrits, le bail est considéré comme nul, sans indemnité : seuls les loyers dus jusqu’à la rupture sont payés.</td></tr>
<tr><td><strong>6. Permis socio-économique et aptitude des lieux</strong></td><td>Le bailleur garantit que les lieux peuvent accueillir un commerce alimentaire. Si un permis requis (implantation commerciale, dit permis « socio-économique », urbanisme ou environnement) est refusé ou n’est pas obtenu dans les {{ bail_permis_delai }} de la signature, le bail prend fin sans indemnité.</td></tr>
<tr><td><strong>7. Fin du bail</strong></td><td>Dépose de l’enseigne et des éléments de marque, sauf reprise du bail par le Franchiseur. Le sort des aménagements et du matériel est réglé par le contrat de franchise.</td></tr>
</table>
<h3>1.4 À vérifier avant de signer le bail</h3>
<p class="dip-intro">Avant de s’engager, le Candidat vérifie auprès de la commune que le local peut accueillir le Point de Vente, et transmet ses réponses au Franchiseur avec le projet de bail :</p>
<table><thead><tr><td style="width:46mm"><strong>Vérification</strong></td><td><strong>Ce qui est vérifié</strong></td><td style="width:42mm"><strong>Auprès de</strong></td></tr></thead>
<tr><td><strong>Permis socio-économique</strong> (implantation commerciale)</td><td>Si un permis d’implantation commerciale est requis : en règle générale au-delà de 400 m² de surface commerciale nette, ou dans un ensemble commercial. Wallonie : permis d’implantation commerciale ; Bruxelles : permis socio-économique ; Flandre : omgevingsvergunning voor kleinhandelsactiviteiten.</td><td>La commune (urbanisme ou développement économique)</td></tr>
<tr><td><strong>Urbanisme</strong></td><td>L’affectation commerciale du bien (permis d’urbanisme, situation de droit) ; si le changement d’affectation, les travaux de façade, l’enseigne et l’extraction exigent un permis.</td><td>La commune (urbanisme)</td></tr>
<tr><td><strong>Environnement</strong></td><td>La déclaration ou le permis d’environnement qu’exigent les installations (fours, froid, extraction).</td><td>La commune (environnement)</td></tr>
<tr><td><strong>Commerce alimentaire</strong></td><td>L’aptitude du local : évacuations, ventilation et extraction, sanitaires du personnel, raccordements (électricité, eau, gaz) ; l’enregistrement ou l’autorisation de l’AFSCA.</td><td>Le bailleur, l’architecte, l’AFSCA</td></tr>
<tr><td><strong>Validation</strong></td><td>Le projet de bail, contrôlé clause par clause au regard du point 1.3, et les réponses de la commune.</td><td>Le Franchiseur, avant la signature du bail</td></tr>
</table>
<h2>2. Notions obligatoires du bail commercial</h2>
<p>En Belgique, le bail commercial est régi par la loi du 30 avril 1951 sur les baux commerciaux, applicable dans les trois Régions sous réserve de leurs modifications. Ses règles principales sont impératives : une clause qui les écarte au détriment du preneur est sans effet.</p>
<table><thead><tr><td><strong>Notion</strong></td><td><strong>Règle</strong></td><td><strong>Ce que le Candidat vérifie</strong></td></tr></thead>
<tr><td>Champ d’application</td><td>Bail d’un immeuble affecté principalement, par le preneur, au commerce de détail ou à l’activité d’un artisan directement en contact avec le public.</td><td>La destination « boulangerie-pâtisserie, petite restauration, vente à emporter » est écrite dans le bail.</td></tr>
<tr><td>Durée</td><td>Neuf ans au moins (article 3), même si le bail prévoit une durée plus courte. Un bail d’un an au plus (bail commercial de courte durée) échappe à ces règles : il ne convient pas à l’exploitation d’un Point de Vente sous l’Enseigne.</td><td>La date de prise de cours et les échéances, alignées sur celles du Contrat et compatibles avec l’ouverture prévue (article 24 du Contrat).</td></tr>
<tr><td>Résiliation par le preneur</td><td>À l’expiration de chaque triennat, moyennant un préavis de six mois, par exploit d’huissier ou lettre recommandée.</td><td>Les dates des triennats et le délai de préavis.</td></tr>
<tr><td>Résiliation par le bailleur</td><td>À l’expiration de chaque triennat, moyennant un préavis d’un an, seulement pour exercer lui-même un commerce dans les lieux (ou le faire exercer par les proches que la loi désigne), et seulement si le bail le prévoit.</td><td>Que cette faculté n’est pas prévue, ou pas élargie.</td></tr>
<tr><td>Renouvellement</td><td>Le preneur peut obtenir le renouvellement de son bail à trois reprises, pour neuf ans chaque fois (article 13). La demande se fait entre le dix-huitième et le quinzième mois avant l’expiration du bail, par exploit d’huissier ou lettre recommandée, en précisant les conditions proposées ; le silence du bailleur pendant trois mois vaut accord (article 14).</td><td>La fenêtre de la demande, notée dès la signature.</td></tr>
<tr><td>Révision du loyer</td><td>À l’expiration de chaque triennat, chaque partie peut demander au juge de paix la révision du loyer si la valeur locative normale s’écarte d’au moins 15 % du loyer en vigueur, en raison de circonstances nouvelles (article 6).</td><td>Le loyer de départ au regard des loyers du quartier.</td></tr>
<tr><td>Indexation</td><td>Une fois par an, à la date anniversaire de l’entrée en vigueur, si le bail la prévoit.</td><td>La formule et l’indice de départ.</td></tr>
<tr><td>Cession et sous-location</td><td>Le preneur peut céder son bail ou sous-louer avec la cession de son fonds de commerce ; le bailleur ne peut s’y opposer que pour de justes motifs (article 10).</td><td>Que le bail contient les clauses 2 et 3 du cadre (point 1.3) : reprise et cession libre au profit du Franchiseur, sous-location autorisée d’avance.</td></tr>
<tr><td>Transformations</td><td>Le preneur peut effectuer les transformations utiles à son activité, dans les limites et selon la procédure de la loi (article 7).</td><td>Que les travaux d’aménagement à la Charte Architecturale sont autorisés par écrit.</td></tr>
<tr><td>État des lieux</td><td>Un état des lieux d’entrée détaillé, établi contradictoirement, fixe l’état du bien et protège le preneur à sa sortie.</td><td>Qu’il est établi avant les travaux, photos à l’appui.</td></tr>
<tr><td>Enregistrement</td><td>Le bail écrit est enregistré auprès du SPF Finances dans le délai légal.</td><td>La preuve de l’enregistrement, remise au Franchiseur avec la copie du bail (article 23 du Contrat).</td></tr>
<tr><td>Garantie locative</td><td>Montant et forme libres pour un bail commercial (compte bloqué, garantie bancaire).</td><td>Le montant et les conditions de sa libération.</td></tr>
<tr><td>Charges, taxes et assurances</td><td>Le précompte immobilier, les charges communes et les assurances sont répartis par le bail.</td><td>La liste complète de ce qui est à charge du preneur.</td></tr>
</table>
<h2>3. Exemple de bail commercial</h2>
<p class="dip-intro">Exemple conforme au cadre (point 1) : les mentions entre crochets sont à compléter ou à négocier.</p>
<p style="text-align:center"><strong>BAIL COMMERCIAL</strong></p>
<p><strong>Entre :</strong> [nom ou dénomination, adresse ou siège social, n° d’entreprise du bailleur], ci-après « le Bailleur » ;</p>
<p><strong>Et :</strong> [dénomination, forme, siège social, n° d’entreprise du preneur], représenté par [nom et qualité], ci-après « le Preneur » ;</p>
<p><strong>En présence de :</strong> la srl ASIMA, franchiseur du réseau « L’ATELIER BY », ci-après « le Franchiseur », qui intervient pour accepter le bénéfice des articles 3, 11, 12 et 16.</p>
<p class="dip-l3">Article 1 : Objet</p>
<p>Le Bailleur donne à bail au Preneur, qui accepte, le bien situé {{ pdv_adresse }}, d’une superficie d’environ {{ pdv_surface }} m², comprenant [description : surface de vente, laboratoire, réserve, sanitaires, cave], tel qu’il est décrit dans l’état des lieux d’entrée.</p>
<p class="dip-l3">Article 2 : Destination</p>
<p>Le bien est destiné à l’exploitation d’un commerce de boulangerie, de pâtisserie, de petite restauration et de vente à emporter, sous l’enseigne « L’ATELIER BY ». Les lieux servent uniquement à un point de vente sous cette enseigne ; le Preneur peut y exercer toute activité connexe.</p>
<p class="dip-l3">Article 3 : Caractère accessoire</p>
<p>Le présent bail est conclu en considération du contrat de franchise « L’ATELIER BY » signé par le Preneur avec le Franchiseur. Il en est l’accessoire : il y est directement lié et lui est subordonné, ce que le Bailleur reconnaît.</p>
<p class="dip-l3">Article 4 : Durée et sortie</p>
<p>Le bail est consenti pour neuf années consécutives prenant cours le [date], aux mêmes dates et aux mêmes échéances que le contrat de franchise. Pendant les deux premières années, le Preneur peut y mettre fin à tout moment, moyennant un préavis de {{ bail_preavis }}, sans indemnité. Ensuite, il peut y mettre fin à l’expiration de chaque triennat, moyennant un préavis de six mois, par exploit d’huissier ou lettre recommandée.</p>
<p class="dip-l3">Article 5 : Renouvellement</p>
<p>Le Preneur bénéficie du droit au renouvellement prévu par la loi sur les baux commerciaux : trois renouvellements de neuf ans, à demander entre le dix-huitième et le quinzième mois avant l’expiration du bail. Le Preneur en informe le Franchiseur, qui suit ce calendrier.</p>
<p class="dip-l3">Article 6 : Loyer</p>
<p>Le loyer progresse par paliers sur les {{ bail_paliers }} : [montant] € par mois la première année, [montant] € la deuxième année, [montant] € la troisième année, puis [montant] € par mois, hors charges [hors TVA / TVA comprise], payable par anticipation le [premier] jour de chaque mois sur le compte [IBAN] du Bailleur.</p>
<p>{{ bail_deduction }} des investissements réalisés par le Preneur dans l’immeuble sont déduits du loyer, sur présentation des factures, répartis sur les douze (12) premiers mois du bail, dix-huit (18) au plus.</p>
<p class="dip-l3">Article 7 : Indexation</p>
<p>Le loyer est indexé une fois par an, à la date anniversaire de la prise de cours du bail, selon la formule : loyer de base × nouvel indice ÷ indice de départ (indice santé du mois qui précède la signature du bail).</p>
<p class="dip-l3">Article 8 : Charges, taxes et assurances</p>
<p>Sont à charge du Preneur : [consommations privatives, quote-part des charges communes, taxes liées à l’exploitation]. Le précompte immobilier est à charge du [Bailleur / Preneur]. Chaque partie assure ses biens ; le Preneur assure sa responsabilité locative [avec abandon de recours réciproque].</p>
<p class="dip-l3">Article 9 : Travaux et aménagements</p>
<p>Le Bailleur autorise dès à présent les travaux d’aménagement conformes à la charte architecturale de l’enseigne « L’ATELIER BY », sur plans remis préalablement.</p>
<p class="dip-l3">Article 10 : Garantie</p>
<p>Le Preneur constitue une garantie égale à [nombre] mois de loyer, sous la forme [d’un compte bloqué à son nom / d’une garantie bancaire].</p>
<p class="dip-l3">Article 11 : Substitution, cession et sous-location</p>
<p>À la fin du contrat de franchise, quelle qu’en soit la cause, le Franchiseur ou tout tiers qu’il désigne peut reprendre le présent bail, à titre gratuit, sans indemnité ni droit d’entrée, aux mêmes conditions, pour garantir la continuité de l’exploitation. Le Preneur peut céder librement le bail au Franchiseur ou à la société désignée par lui, et sous-louer tout ou partie du bien au Franchiseur, à toute société qu’il désigne ou à un franchisé du réseau « L’ATELIER BY », sans nouvel accord ni majoration de loyer. Le Bailleur y consent dès à présent et renonce à s’y opposer. Pour le surplus, la cession et la sous-location suivent la loi sur les baux commerciaux.</p>
<p class="dip-l3">Article 12 : Droit de préemption</p>
<p>En cas de vente de l’immeuble à un tiers, le Bailleur notifie au Franchiseur, par lettre recommandée, le prix et les conditions de la vente envisagée. Le Franchiseur dispose de {{ bail_preemption_delai }} à compter de la réception pour acquérir l’immeuble aux mêmes conditions, lui-même ou par une société qu’il désigne. Sans réponse dans ce délai, le Bailleur est libre de vendre au tiers, aux conditions notifiées.</p>
<p class="dip-l3">Article 13 : Clause suspensive de financement</p>
<p>Le présent bail est conclu sous la condition de l’obtention, par le Preneur, des crédits d’investissement nécessaires à l’aménagement et à l’exploitation du bien, dans les {{ bail_financement_delai }} de sa signature. Si ces crédits ne sont pas obtenus dans ce délai, ce qu’établissent deux refus bancaires écrits, le bail est considéré comme nul, sans indemnité de part et d’autre ; seuls les loyers dus jusqu’à la rupture sont payés.</p>
<p class="dip-l3">Article 14 : Permis et aptitude des lieux</p>
<p>Le Bailleur garantit que le bien peut accueillir un commerce alimentaire et prête son concours aux demandes de permis. Le Preneur sollicite sans délai les permis requis pour son exploitation : implantation commerciale (permis dit « socio-économique »), urbanisme, environnement. Si l’un d’eux est refusé ou n’est pas obtenu dans les {{ bail_permis_delai }} de la signature du bail, le bail prend fin sans indemnité de part et d’autre.</p>
<p class="dip-l3">Article 15 : Enseigne</p>
<p>Le Preneur peut apposer l’enseigne et la signalétique de la franchise en façade, dans le respect des règles d’urbanisme.</p>
<p class="dip-l3">Article 16 : Fin du bail</p>
<p>À la fin du bail, le Preneur dépose l’enseigne et les éléments de marque « L’ATELIER BY », sauf reprise du bail par le Franchiseur. Le sort des aménagements et du matériel est réglé par le contrat de franchise ; à défaut, ils [restent acquis au Bailleur sans indemnité / sont retirés par le Preneur].</p>
<p class="dip-l3">Article 17 : État des lieux</p>
<p>Un état des lieux d’entrée détaillé est établi contradictoirement avant l’entrée dans les lieux et avant les travaux, photos à l’appui, à frais partagés.</p>
<p class="dip-l3">Article 18 : Enregistrement</p>
<p>Le bail est enregistré dans le délai légal, à l’initiative et aux frais du [Preneur / Bailleur]. Une copie du bail enregistré est remise au Franchiseur.</p>
<p class="dip-l3">Article 19 : Droit applicable</p>
<p>Le bail est soumis au droit belge et à la loi sur les baux commerciaux. Le juge de paix du lieu du bien est compétent.</p>
<p>Fait à ………………………, le ……………, en [quatre] exemplaires originaux, dont un pour l’enregistrement et un pour le Franchiseur.</p>
<table><thead><tr><td style="width:33%"><strong>Le Bailleur</strong></td><td style="width:33%"><strong>Le Preneur</strong></td><td><strong>Le Franchiseur</strong><br>pour acceptation des articles 3, 11, 12 et 16</td></tr></thead><tr><td><br><br><br></td><td><br><br><br></td><td><br><br><br></td></tr></table>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Candidat</th></tr><tr><td></td><td></td></tr></table></div>
DIPHTML,
    ],
    [
        'code' => 'dip-annexe-11',
        'n' => 11,
        'nom' => 'DIP · Annexe 11 — Budget indicatif sur cinq ans',
        'desc' => 'Le compte de résultat du référentiel (% du CA) appliqué au CA de chaque année : 5e année = maturité, années précédentes par la progression annuelle.',
        'vars' => [['key' => 'ca_maturite', 'label' => 'Chiffre d’affaires à maturité — 5e année (€ HT par an, ex. 450000)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'croissance_ca', 'label' => 'Progression du chiffre d’affaires par an (%)', 'source' => 'manual', 'required' => true, 'defaultValue' => '7,5']],
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>ANNEXE 11 : BUDGET INDICATIF SUR CINQ ANS</h1>
<p>Trame remise au Candidat pour être complétée avec son expert-comptable. Elle applique au chiffre d’affaires de chaque année les ratios moyens du référentiel du Réseau L’ATELIER BY, en pourcentage du chiffre d’affaires hors taxes. Le chiffre d’affaires de la cinquième année, celle d’un Point de Vente arrivé à maturité, est le chiffre d’affaires potentiel retenu pour ce Point de Vente à l’issue de la pré-étude de marché (annexe 4) ; les années précédentes s’en déduisent par la progression annuelle indiquée.</p>
<section data-budget="5ans"><p><strong>[Le tableau se calcule à la génération du document, à partir du référentiel du Réseau.]</strong></p></section>
<p><strong>Avertissement.</strong> Ces montants sont des hypothèses de calcul et non des prévisions. Ils ne constituent ni une étude de marché, ni un compte prévisionnel, ni un engagement du Franchiseur sur le chiffre d’affaires ou la rentabilité du Point de Vente. Ils s’arrêtent à l’excédent brut d’exploitation : les charges financières (crédit, leasing), les amortissements et les impôts restent à calculer. Le Candidat établit ses propres comptes prévisionnels avec son expert-comptable, sous sa seule responsabilité.</p>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Candidat</th></tr><tr><td></td><td></td></tr></table></div>
DIPHTML,
    ],
    [
        'code' => 'dip-annexe-12',
        'n' => 12,
        'nom' => 'DIP · Annexe 12 — Recherche de subsides et d’aides publiques',
        'desc' => 'Aides régionales, fédérales et communales à explorer, démarche et suivi des demandes.',
        'vars' => [],
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>ANNEXE 12 : RECHERCHE DE SUBSIDES ET D’AIDES PUBLIQUES</h1>
<p>Le Candidat peut solliciter des aides publiques pour la création de son entreprise, le financement de ses investissements ou ses premiers engagements de personnel. La liste ci-dessous est indicative : les aides, leurs conditions et leurs montants changent régulièrement et dépendent de la Région du Point de Vente, de la forme de l’entreprise et de la situation du Candidat. Le Candidat les vérifie auprès de chaque organisme au moment de sa demande, de préférence AVANT la signature des bons de commande : une aide à l’investissement exige souvent d’être demandée avant la dépense. Le Franchiseur ne garantit l’obtention d’aucune aide.</p>
<h2>1. Démarche</h2>
<ul>
<li>Identifier la Région du Point de Vente : elle détermine la plupart des aides (Wallonie, Bruxelles-Capitale, Flandre).</li>
<li>Prendre contact avec le guichet d’information de la Région (1890 en Wallonie, hub.brussels à Bruxelles, VLAIO en Flandre) avec le plan financier établi avec l’expert-comptable.</li>
<li>Associer le banquier : plusieurs aides complètent un crédit bancaire (prêt subordonné, garantie publique).</li>
<li>Noter pour chaque aide la date limite, les pièces exigées et l’obligation éventuelle de demander avant d’investir.</li>
</ul>
<h2>2. Aides à explorer</h2>
<table><thead><tr><td><strong>Région</strong></td><td><strong>Aide</strong></td><td><strong>Pour quoi</strong></td><td><strong>Où s’informer</strong></td></tr></thead>
<tr><td>Wallonie</td><td>Prêts et garanties de Wallonie Entreprendre</td><td>Compléter le crédit bancaire (prêt subordonné), garantir une partie du crédit</td><td>wallonie-entreprendre.be</td></tr>
<tr><td>Wallonie</td><td>Prêt « coup de pouce »</td><td>Un proche prête à l’entreprise et bénéficie d’un avantage fiscal</td><td>1890.be</td></tr>
<tr><td>Wallonie</td><td>Primes à l’investissement des PME</td><td>Une partie des investissements (aménagement, équipements)</td><td>economie.wallonie.be</td></tr>
<tr><td>Wallonie</td><td>Chèques-entreprises</td><td>Conseil, accompagnement et formation de l’entrepreneur, en partie pris en charge</td><td>cheques-entreprises.be</td></tr>
<tr><td>Wallonie</td><td>Aides à l’emploi (Impulsion, Plan Formation-Insertion)</td><td>Réduire le coût des premiers travailleurs engagés</td><td>leforem.be</td></tr>
<tr><td>Bruxelles-Capitale</td><td>Primes à l’investissement</td><td>Une partie des investissements d’une PME bruxelloise</td><td>economie-emploi.brussels</td></tr>
<tr><td>Bruxelles-Capitale</td><td>Prêts de finance&amp;invest.brussels</td><td>Compléter le crédit bancaire, prêt de proximité</td><td>finance.brussels</td></tr>
<tr><td>Bruxelles-Capitale</td><td>Aides à l’emploi (Activa.brussels, stage First)</td><td>Réduire le coût des travailleurs engagés</td><td>actiris.brussels</td></tr>
<tr><td>Flandre</td><td>KMO-portefeuille</td><td>Formation et conseil de l’entrepreneur, en partie pris en charge</td><td>vlaio.be</td></tr>
<tr><td>Flandre</td><td>Prêts et garanties de PMV (Winwinlening, Starteslening)</td><td>Prêt d’un proche avec avantage fiscal, prêt subordonné, garantie</td><td>pmv.eu</td></tr>
<tr><td>Flandre</td><td>Aides à l’emploi (VDAB, IBO)</td><td>Former et engager un demandeur d’emploi</td><td>vdab.be</td></tr>
<tr><td>Fédéral</td><td>Réduction des cotisations patronales pour les premiers engagements</td><td>Réduire les cotisations sociales des premiers travailleurs</td><td>socialsecurity.be</td></tr>
<tr><td>Fédéral</td><td>Microcrédit (microStart)</td><td>Petit crédit pour un entrepreneur qui n’accède pas au crédit bancaire</td><td>microstart.be</td></tr>
<tr><td>Toutes Régions</td><td>Aides communales et provinciales</td><td>Primes à l’installation d’un commerce, à la rénovation d’une façade, au commerce de centre-ville</td><td>Administration communale du Point de Vente</td></tr>
</table>
<h2>3. Suivi des demandes</h2>
<table><thead><tr><td><strong>Aide demandée</strong></td><td><strong>Organisme</strong></td><td><strong>Date de la demande</strong></td><td><strong>Montant demandé</strong></td><td><strong>Réponse</strong></td></tr></thead>
<tr><td><br></td><td></td><td></td><td></td><td></td></tr>
<tr><td><br></td><td></td><td></td><td></td><td></td></tr>
<tr><td><br></td><td></td><td></td><td></td><td></td></tr>
<tr><td><br></td><td></td><td></td><td></td><td></td></tr>
</table>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Candidat</th></tr><tr><td></td><td></td></tr></table></div>
DIPHTML,
    ],
    [
        'code' => 'dip-annexe-13',
        'n' => 13,
        'nom' => 'DIP · Annexe 13 — Accusé de réception du DIP',
        'desc' => 'Dernière feuille du DIP : le candidat accuse réception du DIP n° … et de ses annexes (date, lieu, mode de remise, envoi DocuSign sous 3 jours, délai de 31 jours).',
        'vars' => [['key' => 'civilite', 'label' => 'Civilité (Madame / Monsieur)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'nom', 'label' => 'Prénom et nom du candidat', 'source' => 'candidate.name', 'required' => true, 'defaultValue' => ''], ['key' => 'adresse_domicile', 'label' => 'Adresse du domicile', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'email', 'label' => 'E-mail du candidat', 'source' => 'candidate.email', 'required' => true, 'defaultValue' => ''], ['key' => 'telephone', 'label' => 'Téléphone portable du candidat', 'source' => 'candidate.phone', 'required' => true, 'defaultValue' => ''], ['key' => 'deuxieme_personne', 'label' => 'Deuxième personne (co-candidat)', 'source' => 'manual', 'required' => true, 'defaultValue' => 'non'], ['key' => 'civilite_2', 'label' => 'Deuxième personne — civilité (Madame / Monsieur)', 'source' => 'manual', 'required' => false, 'defaultValue' => ''], ['key' => 'nom_2', 'label' => 'Deuxième personne — prénom et nom', 'source' => 'manual', 'required' => false, 'defaultValue' => ''], ['key' => 'adresse_domicile_2', 'label' => 'Deuxième personne — adresse du domicile', 'source' => 'manual', 'required' => false, 'defaultValue' => ''], ['key' => 'email_2', 'label' => 'Deuxième personne — e-mail', 'source' => 'manual', 'required' => false, 'defaultValue' => ''], ['key' => 'telephone_2', 'label' => 'Deuxième personne — téléphone portable', 'source' => 'manual', 'required' => false, 'defaultValue' => ''], ['key' => 'zone', 'label' => 'Lieu d\'exploitation souhaité', 'source' => 'candidate.zone', 'required' => true, 'defaultValue' => ''], ['key' => 'date_signature_dip', 'label' => 'Date de signature du DIP (art. II.2.2 et 28)', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'dip_numero', 'label' => 'Numéro du DIP (ex. DIP-2026-1031-JD)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'lieu_remise', 'label' => 'Accusé de réception — lieu de la remise du DIP', 'source' => 'manual', 'required' => false, 'defaultValue' => '……………………'], ['key' => 'mode_remise', 'label' => 'Accusé de réception — mode de remise', 'source' => 'manual', 'required' => false, 'defaultValue' => 'en main propre']],
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>ANNEXE 13 : ACCUSÉ DE RÉCEPTION DU DOCUMENT D’INFORMATION PRÉCONTRACTUELLE</h1>
<table>
<tr><td style="width:46mm"><strong>Document</strong></td><td>Document d’information précontractuelle (DIP) du réseau L’ATELIER BY et ses annexes 1 à 13</td></tr>
<tr><td><strong>Numéro du DIP</strong></td><td>{{ dip_numero }}</td></tr>
<tr><td><strong>Candidat</strong></td><td>{{ civilite }} {{ nom }}</td></tr>
<tr><td><strong>Domicile</strong></td><td>{{ adresse_domicile }}</td></tr>
<tr><td><strong>E-mail · téléphone</strong></td><td>{{ email }} · {{ telephone }}</td></tr>
<tr><td><strong>Projet</strong></td><td>Point de Vente L’ATELIER BY — {{ zone }}</td></tr>
<tr><td><strong>Remis par</strong></td><td>Le Franchiseur, la srl ASIMA, représentée par Monsieur Sam Verheyden</td></tr>
<tr><td><strong>Date de la remise</strong></td><td>{{ date_signature_dip }}</td></tr>
<tr><td><strong>Lieu de la remise</strong></td><td>{{ lieu_remise }}</td></tr>
<tr><td><strong>Mode de remise</strong></td><td>{{ mode_remise }}</td></tr>
</table>
<section data-si="deuxieme_personne=oui"><table>
<tr><td style="width:46mm"><strong>Second candidat</strong></td><td>{{ civilite_2 }} {{ nom_2 }}</td></tr>
<tr><td><strong>Domicile</strong></td><td>{{ adresse_domicile_2 }}</td></tr>
<tr><td><strong>E-mail · téléphone</strong></td><td>{{ email_2 }} · {{ telephone_2 }}</td></tr>
</table></section>
<p>Je soussigné(e), {{ civilite }} {{ nom }}, reconnais avoir reçu ce jour le Document d’information précontractuelle n° {{ dip_numero }} du réseau L’ATELIER BY, accompagné des annexes cochées ci-dessous et du projet de contrat de franchise (Annexe 7), en application des articles X.26 à X.30 du Code de droit économique.</p>
<section data-si="deuxieme_personne=oui"><p>Je soussigné(e), {{ civilite_2 }} {{ nom_2 }}, reconnais avoir reçu ce jour le même Document d’information précontractuelle n° {{ dip_numero }}, les mêmes annexes et le même projet de contrat de franchise, aux mêmes conditions ; les déclarations qui suivent valent aussi pour moi.</p></section>
<p>Le DIP et ses annexes me seront également envoyés par DocuSign, pour signature électronique, dans les trois (3) jours de la présente remise.</p>
<p>Je reconnais avoir été informé(e) que le contrat de franchise ne pourra être conclu qu’après l’expiration d’un délai de trente et un (31) jours à compter de cette remise (article X.27 du Code de droit économique), et que la présente remise n’engage ni le Franchiseur ni moi-même à conclure ce contrat.</p>
<p class="dip-intro">Annexes reçues :</p>
<table>
<tr><td style="width:8mm">☐</td><td>Annexe 0</td><td>Présentation du projet</td></tr>
<tr><td style="width:8mm">☐</td><td>Annexe 1</td><td>Territoire concédé (zone de chalandise)</td></tr>
<tr><td style="width:8mm">☐</td><td>Annexe 2</td><td>Certificats d’enregistrement de la marque</td></tr>
<tr><td style="width:8mm">☐</td><td>Annexe 3</td><td>État général du marché et perspectives de développement</td></tr>
<tr><td style="width:8mm">☐</td><td>Annexe 4</td><td>État du marché local et ses perspectives de développement</td></tr>
<tr><td style="width:8mm">☐</td><td>Annexe 5</td><td>Bilans et comptes de résultat de L’Atelier By</td></tr>
<tr><td style="width:8mm">☐</td><td>Annexe 6</td><td>Liste des entreprises appartenant au Réseau</td></tr>
<tr><td style="width:8mm">☐</td><td>Annexe 7</td><td>Projet de contrat de franchise</td></tr>
<tr><td style="width:8mm">☐</td><td>Annexe 8</td><td>Liste des frais d’aménagement et ameublement</td></tr>
<tr><td style="width:8mm">☐</td><td>Annexe 9</td><td>Programme de formation et compétences à acquérir</td></tr>
<tr><td style="width:8mm">☐</td><td>Annexe 10</td><td>Cadre de bail commercial et exemple de bail</td></tr>
<tr><td style="width:8mm">☐</td><td>Annexe 11</td><td>Budget indicatif sur cinq ans</td></tr>
<tr><td style="width:8mm">☐</td><td>Annexe 12</td><td>Recherche de subsides et d’aides publiques</td></tr>
<tr><td style="width:8mm">☐</td><td>Annexe 13</td><td>Le présent accusé de réception</td></tr>
<tr><td style="width:8mm">☐</td><td>Annexe 14</td><td>Étude de marché certifiée, à cocher à la signature du contrat de franchise</td></tr>
<tr><td style="width:8mm">☐</td><td>Annexe 15</td><td>Déclaration d’apport personnel, à cocher à la signature du contrat de franchise</td></tr>
<tr><td style="width:8mm">☐</td><td>Annexe 16</td><td>Modèle de pratique comptable, à cocher à la signature du contrat de franchise</td></tr>
<tr><td style="width:8mm">☐</td><td>Annexe 17</td><td>Ce que comprennent le droit d’entrée et les redevances</td></tr>
<tr><td style="width:8mm">☐</td><td>Annexe 18</td><td>Grille des contrôles du Point de Vente</td></tr>
</table>
<p>Fait à {{ lieu_remise }}, le {{ date_signature_dip }}, en autant d’exemplaires originaux que de parties, chaque partie reconnaissant avoir reçu le sien.</p>
<table><thead><tr><td><strong>Le Candidat</strong><br>« Reçu le DIP n° {{ dip_numero }} et ses annexes »</td><td><strong>Pour le Franchiseur</strong></td></tr></thead><tr><td><br><br><br><br></td><td><br><br><br><br></td></tr></table>
<section data-si="deuxieme_personne=oui"><table><thead><tr><td><strong>Le second Candidat</strong>, {{ nom_2 }}<br>« Reçu le DIP n° {{ dip_numero }} et ses annexes »</td></tr></thead><tr><td><br><br><br><br></td></tr></table></section>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Candidat</th></tr><tr><td></td><td></td></tr></table></div>
DIPHTML,
    ],
    [
        'code' => 'dip-annexe-17',
        'n' => 17,
        'nom' => 'DIP · Annexe 17 — Ce que comprennent le droit d’entrée et les redevances',
        'desc' => 'Redevances (marque, assistance, marketing), ce qui est compris ou non dans le droit d’entrée et les redevances, formation continue, business plan, recommandations financières.',
        'vars' => [['key' => 'redevance_marque', 'label' => 'Redevance de marque, art. 8.2.1 / 26.2.1', 'source' => 'manual', 'required' => true, 'defaultValue' => '2 % (deux pour cent) du Chiffre d’Affaires mensuel du Franchisé au titre du mois considéré'], ['key' => 'redevance_assistance', 'label' => 'Redevance d’assistance (comprend la formation continue), art. 8.2.2 / 26.2.2', 'source' => 'manual', 'required' => true, 'defaultValue' => '2 % (deux pour cent) du Chiffre d’Affaires mensuel du Franchisé au titre du mois considéré'], ['key' => 'redevance_marketing', 'label' => 'Redevance marketing (publicité nationale), art. 8.2.3 / 26.2.3', 'source' => 'manual', 'required' => true, 'defaultValue' => '2,5 % (deux et demi pour cent) du Chiffre d’Affaires mensuel du Franchisé au titre du mois considéré'], ['key' => 'redevance_caisse', 'label' => 'Système de caisse, webshop et annexes, art. 8.2.4 / 26.2.4', 'source' => 'manual', 'required' => true, 'defaultValue' => '350 € HT (trois cent cinquante euros hors taxes) par mois'], ['key' => 'redevance_cashdro', 'label' => 'Monnayeur CashDro (obligatoire), art. 8.2.5 / 26.2.5', 'source' => 'manual', 'required' => true, 'defaultValue' => '150 € HT (cent cinquante euros hors taxes) par mois'], ['key' => 'com_lancement', 'label' => 'Communication de lancement, art. 7.1 / 26.4.1 (ex. 2.000 € HT (deux mille euros hors taxes))', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'coach_tarif', 'label' => 'Coach conseillé du 5e au 15e jour d’ouverture, tarif (annexe 17)', 'source' => 'manual', 'required' => true, 'defaultValue' => '350 € (trois cent cinquante euros) par jour'], ['key' => 'bfr_conseille', 'label' => 'Besoin en fonds de roulement conseillé (annexe 17)', 'source' => 'manual', 'required' => true, 'defaultValue' => '15.000 € (quinze mille euros)'], ['key' => 'ligne_credit_conseillee', 'label' => 'Ligne de crédit à négocier dès le départ (annexe 17)', 'source' => 'manual', 'required' => true, 'defaultValue' => '30.000 € (trente mille euros)']],
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>ANNEXE 17 : CE QUE COMPRENNENT LE DROIT D’ENTRÉE ET LES REDEVANCES</h1>
<p>La présente annexe précise, à titre d’information, ce que couvrent le droit d’entrée (redevance forfaitaire initiale, article 8.1 du Contrat) et les redevances mensuelles (article 8.2 du Contrat), ce qu’ils ne couvrent pas, et les points d’attention financiers du projet. Elle ne modifie pas le Contrat : les engagements des Parties sont ceux du Contrat.</p>
<h2>1. Les redevances mensuelles</h2>
<p class="dip-intro">Les redevances sont calculées sur le Chiffre d’Affaires mensuel réalisé par le Franchisé et payées par prélèvement bancaire le 15 du mois suivant le mois considéré :</p>
<table><thead><tr><td><strong>Redevance</strong></td><td><strong>Montant</strong></td><td><strong>Contrat</strong></td><td><strong>Ce qu’elle finance</strong></td></tr></thead>
<tr><td>Redevance de marque</td><td>{{ redevance_marque }}</td><td>8.2.1 et 26.2.1</td><td>L’usage de la Marque, de l’Enseigne et du Savoir-Faire.</td></tr>
<tr><td>Redevance d’assistance</td><td>{{ redevance_assistance }}</td><td>8.2.2 et 26.2.2</td><td>L’assistance permanente du Franchiseur : visites du consultant, suivi des résultats et formation continue (point 4 ci-dessous).</td></tr>
<tr><td>Redevance marketing</td><td>{{ redevance_marketing }}</td><td>8.2.3 et 26.2.3</td><td>La publicité et la communication nationales du Réseau.</td></tr>
<tr><td>Système de caisse, webshop et annexes</td><td>{{ redevance_caisse }}</td><td>8.2.4 et 26.2.4</td><td>Le système de caisse, le webshop et leurs annexes.</td></tr>
<tr><td>Monnayeur CashDro (obligatoire)</td><td>{{ redevance_cashdro }}</td><td>8.2.5 et 26.2.5</td><td>Le monnayeur CashDro.</td></tr>
</table>
<h2>2. Ce que comprennent le droit d’entrée et les redevances</h2>
<ul>
<li>L’exclusivité du territoire tel que défini dans le Contrat (annexe 1).</li>
<li>La formation technique de base.</li>
<li>La formation administrative relative à l’exploitation du Point de Vente.</li>
<li style="color:#B42318">La recherche du local et les plans d’architecte du Point de Vente. [À CONFIRMER : le Contrat (article 5) prévoit le recours à l’architecte désigné par le Franchiseur ; préciser qui en supporte les honoraires.]</li>
<li>L’accompagnement auprès de la banque du Franchisé pour l’obtention du prêt et des contrats de leasing.</li>
<li style="color:#B42318">La première publicité de lancement du Point de Vente. [À CONFIRMER : le Contrat prévoit une redevance de communication de lancement payée par le Franchisé (articles 7.1 et 26.4.1, {{ com_lancement }}).]</li>
<li>La supervision et le suivi du chantier.</li>
<li style="color:#B42318">L’étude de marché réalisée par Geo Consulting. [À CONFIRMER : le DIP cite l’étude de marché parmi les honoraires de conseil à charge du Candidat (chapitre II, II.A.8) ; préciser de quelle étude il s’agit (pré-étude, annexe 4, ou étude certifiée, annexe 14).]</li>
<li style="color:#B42318">L’accompagnement du Franchisé avant l’ouverture et pendant les sept (7) premiers jours d’ouverture. [À CONFIRMER : le Contrat (article 4.5) prévoit un garant d’ouverture à temps plein pendant les six (6) premières semaines, compris dans la redevance forfaitaire initiale (article 8.1).]</li>
</ul>
<h2>3. Ce qu’ils ne comprennent pas</h2>
<ul>
<li>Les déplacements et le logement du Franchisé pendant la formation.</li>
<li style="color:#B42318">L’accompagnement du Franchisé du cinquième (5e) au quinzième (15e) jour d’ouverture : le recours à un coach est vivement conseillé, au tarif de {{ coach_tarif }}. [À CONFIRMER : à mettre en accord avec le point 2 (sept premiers jours compris) et avec l’article 4.5 du Contrat (six semaines).]</li>
<li>La publicité locale, si le Franchisé souhaite renforcer sa campagne d’ouverture (communication locale, article 7.2 du Contrat).</li>
<li>Le plan financier, à établir par le Candidat avec son fiscaliste ou son expert-comptable, sur la base du modèle du Réseau.</li>
</ul>
<h2>4. La formation continue</h2>
<p>La formation initiale (article 4.1.1 du Contrat) comprend les formations de base ; elle est comprise dans le droit d’entrée (article 8.1). La formation continue (article 4.1.2) est comprise dans les redevances (article 26.3.2) : elle relève de la redevance d’assistance. Elle est assurée en fonction du stade d’évolution du Point de Vente et de la formation du Franchisé ; elle est continue et adaptée à ses besoins.</p>
<p class="dip-intro">Exemples de formations :</p>
<ul>
<li>Gestion du personnel.</li>
<li>Gestion des conflits.</li>
<li>Comment engager le bon collaborateur.</li>
<li>Comment démarcher et se constituer une base de nouveaux clients.</li>
<li>Gestion du temps.</li>
<li>Vente suggestive.</li>
<li>Élaborer son budget.</li>
<li>Interpréter ses résultats.</li>
<li>Lire un bilan et agir en conséquence.</li>
<li>Gérer sa trésorerie et son plan de liquidités.</li>
<li>Optimiser ses horaires.</li>
<li>Garder sa motivation.</li>
</ul>
<h2>5. Le business plan et l’investissement</h2>
<p>Le business plan proposé par le Franchiseur est une base de calcul établie sur un loyer type et sur des chiffres et dépenses issus des Points de Vente du Réseau, mis à jour en continu. Il ne constitue ni une prévision ni une promesse de chiffre d’affaires (chapitre II, II.A.9 du DIP, et annexe 11).</p>
<p class="dip-intro">L’investissement présenté est une base prudente. Il ne tient pas compte des éléments propres au projet, à examiner avant de s’engager :</p>
<ul>
<li>le bâtiment : la négociation des loyers avant la signature du bail (loyers avant l’ouverture, loyers dégressifs) ; une étude approfondie de l’état du bâtiment au moment de l’état des lieux et des aménagements à prévoir ; les permis accordés et leurs délais (annexe 10) ;</li>
<li>les leasings accordés, qui diminuent l’investissement de départ.</li>
</ul>
<h2>6. Les finances : recommandations du Franchiseur</h2>
<ul>
<li>Négocier un leasing pour un maximum d’appareils.</li>
<li>Prévoir un besoin en fonds de roulement (BFR) de {{ bfr_conseille }}.</li>
<li>Négocier dès le départ une ligne de crédit de {{ ligne_credit_conseillee }}.</li>
</ul>
<p>Ces montants sont des recommandations ; ils sont à valider par le Candidat avec sa banque et son expert-comptable.</p>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Candidat</th></tr><tr><td></td><td></td></tr></table></div>
DIPHTML,
    ],
    [
        'code' => 'dip-annexe-18',
        'n' => 18,
        'nom' => 'DIP · Annexe 18 — Grille des contrôles du point de vente',
        'desc' => 'Autocontrôle quotidien, visite mensuelle du consultant, visite trimestrielle de la Marque, client mystère trimestriel, visite surprise semestrielle.',
        'vars' => [],
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>ANNEXE 18 : GRILLE DES CONTRÔLES DU POINT DE VENTE</h1>
<p>Le Franchiseur s’assure du respect de l’image de la Marque, du Savoir-Faire et du Manuel Opératoire par des visites annoncées ou impromptues et par la technique du client mystère (article 4.4.3 du Contrat). La grille ci-dessous en donne le rythme prévu au sein du Réseau.</p>
<h2>1. Les contrôles</h2>
<table><thead><tr><td><strong>Contrôle</strong></td><td><strong>Rythme</strong></td><td><strong>Annoncé</strong></td><td><strong>Réalisé par</strong></td><td><strong>Porte notamment sur</strong></td><td><strong>Trace</strong></td></tr></thead>
<tr><td>Autocontrôle</td><td>Tous les jours</td><td>Sans objet</td><td>Le Franchisé et son équipe</td><td>Hygiène et sécurité alimentaire (températures, traçabilité, dates), fraîcheur et présentation des produits, propreté, caisse</td><td>Fiches d’autocontrôle conservées au Point de Vente et présentées lors des visites</td></tr>
<tr><td>Visite du consultant</td><td>Une fois par mois</td><td>Annoncée</td><td>Le consultant du Franchiseur</td><td>Résultats, application du Savoir-Faire, équipe, plan d’action, besoins de formation continue (annexe 17)</td><td>Bordereau de visite (article 4.4.3)</td></tr>
<tr><td>Visite de la Marque</td><td>Une fois par trimestre</td><td>Annoncée ou non</td><td>Le Franchiseur</td><td>Image de la Marque, Charte Architecturale et Charte Graphique, assortiment, respect du Savoir-Faire et du Manuel Opératoire</td><td>Bordereau de visite (article 4.4.3)</td></tr>
<tr><td>Client mystère</td><td>Une fois par trimestre</td><td>Non annoncé</td><td>Un tiers mandaté par le Franchiseur</td><td>Expérience du client : accueil, attente, conseil, produits, propreté, encaissement</td><td>Rapport communiqué au Franchisé</td></tr>
<tr><td>Visite surprise</td><td>Une fois par semestre</td><td>Non annoncée</td><td>Le Franchiseur ou un tiers mandaté</td><td>Contrôle de l’ensemble du Point de Vente, en particulier l’hygiène et la sécurité alimentaire</td><td>Bordereau de visite (article 4.4.3)</td></tr>
</table>
<h2>2. Une année type</h2>
<table><thead><tr><td><strong>Contrôle</strong></td><td><strong>Nombre par an</strong></td></tr></thead>
<tr><td>Autocontrôle</td><td>Chaque jour d’ouverture</td></tr>
<tr><td>Visite du consultant</td><td>12</td></tr>
<tr><td>Visite de la Marque</td><td>4</td></tr>
<tr><td>Client mystère</td><td>4</td></tr>
<tr><td>Visite surprise</td><td>2</td></tr>
</table>
<h2>3. Suite des contrôles</h2>
<ul>
<li>Le Franchisé laisse un libre accès au Point de Vente et à toutes ses parties au représentant du Franchiseur ou à ses prestataires (article 4.4.3).</li>
<li>Chaque visite donne lieu à un bordereau de visite signé par le Franchisé ; il peut faire part de ses observations dans les dix (10) jours de la Notification du compte rendu (article 4.4.3).</li>
<li>Les écarts constatés sont repris dans le plan d’action suivi lors des visites du consultant.</li>
<li>Le Franchiseur peut réaliser d’autres visites dans les conditions de l’article 4.4.3 du Contrat.</li>
<li>Les contrôles des autorités (AFSCA, service d’incendie, inspection sociale…) s’ajoutent à cette grille et restent de la responsabilité du Franchisé.</li>
</ul>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Candidat</th></tr><tr><td></td><td></td></tr></table></div>
DIPHTML,
    ],
    [
        'code' => 'guide-pre-ouverture',
        'n' => 0,
        'type' => 'guide',
        'seul' => true,
        'etape2' => true,
        'facultatif' => true,
        'nom' => 'Guide pré-ouverture',
        'desc' => 'Remis au franchisé après la signature : rétro-planning de l’ouverture (annexe 1) et accompagnement commercial du lancement (annexe 2). Hors DIP et hors contrat.',
        'vars' => [['key' => 'nom', 'label' => 'Prénom et nom du candidat', 'source' => 'candidate.name', 'required' => true, 'defaultValue' => ''], ['key' => 'zone', 'label' => 'Lieu d\'exploitation souhaité', 'source' => 'candidate.zone', 'required' => true, 'defaultValue' => ''], ['key' => 'date', 'label' => 'Date du document', 'source' => 'system.today', 'required' => true, 'defaultValue' => '']],
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>GUIDE PRÉ-OUVERTURE</h1>
<p><strong>Franchisé :</strong> {{ nom }}<br><strong>Point de Vente :</strong> {{ zone }}<br><strong>Date :</strong> {{ date }}</p>
<p>Ce guide est remis au Franchisé après la signature du Contrat de franchise. Il l’accompagne dans la préparation de l’ouverture de son Point de Vente : les étapes à franchir entre la signature et l’ouverture, puis le suivi sur place et les actions commerciales du lancement.</p>
<p>Ce guide est un document d’accompagnement. Il ne fait partie ni du Document d’information précontractuelle (DIP) ni du Contrat de franchise et ne modifie aucun de leurs engagements : en cas de différence, le Contrat prévaut. Les dates, montants et simulations qu’il contient sont indicatifs.</p>
<h2>Contenu du guide</h2>
<table><thead><tr><td><strong>Annexe</strong></td><td><strong>Objet</strong></td></tr></thead>
<tr><td>Annexe 1</td><td>Rétro-planning de l’ouverture à partir de la signature du contrat</td></tr>
<tr><td>Annexe 2</td><td>Accompagnement commercial à l’ouverture et programme de fidélisation</td></tr>
</table>
<p>Les dates réelles sont suivies dans le compte à rebours d’ouverture partagé avec le Franchisé par une application dédiée.</p>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Franchisé</th></tr><tr><td></td><td></td></tr></table></div>
DIPHTML,
    ],
    [
        'code' => 'guide-pre-ouverture-annexe-1',
        'n' => 1,
        'type' => 'guide',
        'parent' => 'guide-pre-ouverture',
        'nom' => 'Guide pré-ouverture · Annexe 1 — Rétro-planning de l’ouverture',
        'desc' => 'Les étapes de la signature du contrat à l’ouverture, puis la période de lancement (indicatif, le countdown fixe les dates).',
        'vars' => [['key' => 'delai_signature_ouverture', 'label' => 'Délai estimé entre la signature du contrat et l’ouverture (guide pré-ouverture, annexe 1)', 'source' => 'manual', 'required' => true, 'defaultValue' => 'quatre (4) à six (6) mois, selon le local, les travaux et les permis'], ['key' => 'acompte_droit_entree', 'label' => 'Acompte sur le droit d’entrée, payé à la signature du contrat', 'source' => 'manual', 'required' => true, 'defaultValue' => '50 % (cinquante pour cent)'], ['key' => 'garantie_bancaire', 'label' => 'Garantie bancaire, art. 8.3.4 / 27 (ex. 40.000 € (quarante mille euros))', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'formation_theorique', 'label' => 'Formation théorique — durée et lieu (ex. minimum 5 (cinq) jours au siège social du Franchiseur)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'formation_pratique', 'label' => 'Formation pratique — durée (ex. minimum 10 (dix) jours)', 'source' => 'manual', 'required' => true, 'defaultValue' => '']],
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>GUIDE PRÉ-OUVERTURE · ANNEXE 1 : RÉTRO-PLANNING DE L’OUVERTURE À PARTIR DE LA SIGNATURE DU CONTRAT</h1>
<p>Ce rétro-planning indique, à titre indicatif, l’enchaînement des étapes entre la signature du Contrat de franchise (S) et l’ouverture du Point de Vente (J), puis la période de lancement. Le délai entre la signature et l’ouverture est estimé à {{ delai_signature_ouverture }}. Les dates réelles sont fixées avec le Franchiseur dans le compte à rebours d’ouverture créé à la signature du Contrat et partagé avec le Franchisé par une application dédiée.</p>
<h2>1. Rappel : avant la signature</h2>
<ul>
<li>Remise du DIP et de ses annexes ; accusé de réception (annexe 13 du DIP).</li>
<li>Délai de réflexion d’un mois au moins entre la remise du DIP et la signature du Contrat (article X.27 du Code de droit économique).</li>
<li>Bail commercial conforme au cadre du Réseau (annexe 10 du DIP), validé par le Franchiseur : il est joint au Contrat lors de sa signature.</li>
</ul>
<h2>2. De la signature à l’ouverture</h2>
<table><thead><tr><td><strong>Quand</strong></td><td><strong>Étape</strong></td><td><strong>Qui</strong></td><td><strong>Repère</strong></td></tr></thead>
<tr><td>S</td><td>Signature du Contrat ; paiement de l’acompte de {{ acompte_droit_entree }} du droit d’entrée ; bail signé joint au Contrat ; étude de marché certifiée (annexe 14 du contrat) et déclaration d’apport personnel (annexe 15 du contrat)</td><td>Ensemble</td><td>Articles 25 et 26.1</td></tr>
<tr><td>S + 1 semaine</td><td>Création du compte à rebours d’ouverture et envoi de l’accès à l’application ; désignation du consultant</td><td>Le Franchiseur</td><td></td></tr>
<tr><td>S à J-120</td><td>Constitution de la société si elle est en formation ; financement : banque, leasings, ligne de crédit et fonds de roulement (annexe 17 du DIP) ; garantie bancaire de {{ garantie_bancaire }}</td><td>Le Franchisé, accompagné par le Franchiseur</td><td>Article 8.3.4, annexe 17 du DIP</td></tr>
<tr><td>J-120</td><td>Bail commercial enregistré ; état des lieux d’entrée</td><td>Ensemble</td><td>Annexe 10 du DIP</td></tr>
<tr><td>J-90</td><td>Permis : socio-économique, urbanisme, environnement</td><td>Le Franchisé</td><td>Annexe 10 du DIP</td></tr>
<tr><td>J-90 à J-60</td><td>Plans d’adaptation et d’exécution ; devis ; commandes à long délai (chambre froide, mobilier de cuisine)</td><td>Ensemble</td><td>Article 5, annexe 8 du DIP</td></tr>
<tr><td>J-60 à J-15</td><td>Formation initiale du Franchisé et du Responsable : formation théorique de {{ formation_theorique }}, formation pratique de {{ formation_pratique }}</td><td>Le Franchiseur</td><td>Article 4.1.1, annexe 9 du DIP</td></tr>
<tr><td>J-61 à J-23</td><td>Travaux : électricité, peintures et carrelage, chambre froide, mobilier de cuisine, enseigne, éclairage, caisse et terminal de paiement ; réunion de chantier chaque semaine</td><td>Le Franchisé ; supervision du chantier par le Franchiseur</td><td>Annexe 8 du DIP</td></tr>
<tr><td>J-55 à J-15</td><td>Démarches administratives : AFSCA, numéro ONSS, contrats de travail et règlement de travail, contrats de services (déchets, nuisibles, sécurité incendie)</td><td>Le Franchisé</td><td></td></tr>
<tr><td>J-52 à J-7</td><td>Recrutement de l’équipe, puis formation des collaborateurs</td><td>Ensemble</td><td></td></tr>
<tr><td>J-30 à J</td><td>Préparation de la communication d’ouverture et du programme de fidélisation</td><td>Ensemble</td><td>Article 7.1, annexe 2 du guide</td></tr>
<tr><td>J-15 à J-2</td><td>Essai de tous les appareils ; journées de service test ; vérification de la conformité du Point de Vente ; nettoyage final</td><td>Ensemble</td><td>Article 5</td></tr>
<tr><td>J</td><td>Ouverture du Point de Vente ; réception d’ouverture</td><td>Ensemble</td><td></td></tr>
</table>
<h2>3. Après l’ouverture</h2>
<table><thead><tr><td><strong>Quand</strong></td><td><strong>Étape</strong></td><td><strong>Repère</strong></td></tr></thead>
<tr><td>J à J + 6 semaines</td><td>Période de lancement, avec le garant d’ouverture</td><td>Article 4.5</td></tr>
<tr><td>J + 30 et J + 60 jours</td><td>Bilans du programme de fidélisation</td><td>Annexe 2 du guide</td></tr>
<tr><td>Ensuite</td><td>Rythme des contrôles du Point de Vente et formation continue</td><td>Annexes 17 et 18 du DIP</td></tr>
</table>
<p>Ce calendrier est indicatif : les délais réels dépendent notamment du local, des travaux, des permis, du financement et des fournisseurs. Il n’engage pas le Franchiseur sur une date d’ouverture.</p>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Franchisé</th></tr><tr><td></td><td></td></tr></table></div>
DIPHTML,
    ],
    [
        'code' => 'guide-pre-ouverture-annexe-2',
        'n' => 2,
        'type' => 'guide',
        'parent' => 'guide-pre-ouverture',
        'nom' => 'Guide pré-ouverture · Annexe 2 — Accompagnement commercial et fidélisation',
        'desc' => 'Suivi sur place, actions de départ, programme de fidélisation en quatre visites (vouchers), financement à confirmer, simulation.',
        'vars' => [],
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>GUIDE PRÉ-OUVERTURE · ANNEXE 2 : ACCOMPAGNEMENT COMMERCIAL À L’OUVERTURE ET PROGRAMME DE FIDÉLISATION</h1>
<p>La présente annexe décrit le suivi sur place et les actions commerciales prévues au départ du Point de Vente, dont un programme de découverte et de fidélisation des premiers clients. Elle distingue ce qui est prévu au Contrat, les modalités qui restent à préciser (mentionnées [À CONFIRMER]) et les hypothèses de simulation. Elle ne contient aucune garantie de chiffre d’affaires, de fidélisation ou de rentabilité.</p>
<h2>1. Suivi sur place et actions de départ</h2>
<table><thead><tr><td><strong>Action</strong></td><td><strong>Ce qui est prévu</strong></td><td><strong>Source</strong></td></tr></thead>
<tr><td>Garant d’ouverture</td><td>Présence sur place pendant la période de lancement, selon les modalités de l’article 4.5 du Contrat.</td><td>Contrat, article 4.5</td></tr>
<tr><td>Communication de lancement</td><td>Campagne d’ouverture du Point de Vente.</td><td>Contrat, articles 7.1 et 26.4.1</td></tr>
<tr><td>Communication locale</td><td>Budget de communication locale du Franchisé.</td><td>Contrat, article 7.2</td></tr>
<tr><td>Visites du consultant</td><td>Visite mensuelle annoncée, suivi des résultats et plan d’action.</td><td>Annexe 18 du DIP</td></tr>
<tr><td>Programme de fidélisation</td><td>Parcours de découverte en quatre visites décrit ci-dessous.</td><td>[À CONFIRMER] : non prévu au Contrat à ce jour</td></tr>
</table>
<h2>2. Objectif du programme de fidélisation</h2>
<p>À l’ouverture du Point de Vente, le Réseau souhaite mettre en place un parcours de découverte et de fidélisation reposant sur des vouchers personnalisés. L’objectif est d’encourager plusieurs visites rapprochées, de faire découvrir les produits signature et de créer une habitude de fréquentation.</p>
<p>Le dimensionnement envisagé est de 300 nouveaux clients participants par Point de Vente. Ce nombre est un objectif de campagne, et non une garantie de recrutement ou de fidélisation.</p>
<p>Quatre expériences satisfaisantes sont considérées comme un objectif commercial favorable à la fidélisation. La quatrième visite ne prouve pas et ne garantit pas qu’un client devient régulier.</p>
<h2>3. Parcours proposé</h2>
<table><thead><tr><td><strong>Visite</strong></td><td><strong>Achat minimum payé par le client</strong></td><td><strong>Avantage</strong></td></tr></thead>
<tr><td>Première visite</td><td>3 €</td><td>Remise du voucher permettant de bénéficier du cadeau de la deuxième visite.</td></tr>
<tr><td>Deuxième visite</td><td>3 €</td><td>Assortiment de produits signature d’une valeur publique de 10 € offert, puis remise du voucher suivant.</td></tr>
<tr><td>Troisième visite</td><td>5 €</td><td>Assortiment de produits signature d’une valeur publique de 15 € offert, puis remise du voucher suivant.</td></tr>
<tr><td>Quatrième visite</td><td>7 €</td><td>Une tarte entière au choix ou un assortiment de quatre quarts de tartes de saveurs différentes, selon les stocks disponibles.</td></tr>
</table>
<ul>
<li>Les montants destinés aux consommateurs s’entendent TVA comprise (TTC).</li>
<li>Les achats minimums s’entendent hors produits offerts.</li>
<li>Les vouchers donnent droit à des produits ; ils ne constituent pas des bons de réduction monétaires.</li>
<li>Les assortiments sont définis à partir des prix habituels réels et peuvent être adaptés aux préférences du client.</li>
<li>Pour les simulations uniquement, la tarte entière ou les quatre quarts de tartes sont valorisés à 19,90 € TTC.</li>
</ul>
<h2>4. Modalités opérationnelles proposées</h2>
<p class="dip-intro">Les modalités suivantes sont des paramètres à confirmer avant le lancement [À CONFIRMER] :</p>
<ul>
<li>un parcours par client identifié ;</li>
<li>des visites réalisées à des dates différentes ;</li>
<li>chaque voucher utilisable dès le lendemain de son émission, pendant sept (7) jours ;</li>
<li>une utilisation unique par voucher ;</li>
<li>des conditions de cumul clairement communiquées ;</li>
<li>une traçabilité des émissions et des utilisations dans l’outil de gestion du Point de Vente, sous réserve que cet outil le permette [À CONFIRMER] ;</li>
<li>une information visible sur les produits concernés, leur disponibilité et les conditions de l’offre.</li>
</ul>
<p class="dip-intro">Répartition opérationnelle envisagée :</p>
<table><thead><tr><td><strong>Le Réseau</strong></td><td><strong>Le Point de Vente</strong></td></tr></thead>
<tr><td>Conception et paramétrage de la campagne : règles du parcours, vouchers, supports d’information.</td><td>Accueil des clients, présentation des offres, disponibilité des produits concernés, validation des vouchers.</td></tr>
</table>
<h2>5. Financement et responsabilités</h2>
<p>L’hypothèse de travail est que l’atelier de production du Réseau (« l’usine ») prend en charge les produits offerts. Cette prise en charge doit être formalisée avant le lancement.</p>
<table><thead><tr><td><strong>Élément</strong></td><td><strong>État</strong></td></tr></thead>
<tr><td>Entité responsable de la prise en charge</td><td>[À CONFIRMER]</td></tr>
<tr><td>Produits éligibles</td><td>[À CONFIRMER]</td></tr>
<tr><td>Plafond de la prise en charge</td><td>[À CONFIRMER]</td></tr>
<tr><td>Durée de la campagne</td><td>[À CONFIRMER]</td></tr>
<tr><td>Justificatifs à fournir par le Franchisé</td><td>[À CONFIRMER]</td></tr>
<tr><td>Mode de compensation du Franchisé (fourniture gratuite des produits ou émission d’avoirs)</td><td>[À CONFIRMER]</td></tr>
</table>
<p>Pour 300 clients utilisant tous les cadeaux, leur valeur publique totale serait de : 300 × (10 € + 15 € + 19,90 €) = 13 470 € TTC. Il s’agit de la valeur publique des produits offerts, et non d’une somme versée au Franchisé.</p>
<table><thead><tr><td><strong>Autres coûts de la campagne</strong></td><td><strong>Prise en charge</strong></td></tr></thead>
<tr><td>Supports publicitaires</td><td>[À CONFIRMER]</td></tr>
<tr><td>Diffusion locale</td><td>[À CONFIRMER]</td></tr>
<tr><td>Emballages</td><td>[À CONFIRMER]</td></tr>
<tr><td>Logistique</td><td>[À CONFIRMER]</td></tr>
<tr><td>Travail en magasin</td><td>[À CONFIRMER]</td></tr>
</table>
<p>Aucune gratuité n’est accordée au-delà de ce qui sera confirmé par écrit.</p>
<h2>6. Illustration du potentiel commercial</h2>
<p class="dip-intro">La simulation suivante repose sur les hypothèses :</p>
<ul>
<li>deux visites par semaine et par client devenu régulier ;</li>
<li>un ticket moyen de 12,50 € TTC ;</li>
<li>un mois moyen calculé sur 52 semaines divisées par 12.</li>
</ul>
<p>Un client régulier représente donc 2 × 12,50 € × 52 ÷ 12 = 108,33 € TTC de chiffre d’affaires mensuel moyen.</p>
<table><thead><tr><td><strong>Clients devenus réguliers parmi les 300 participants</strong></td><td><strong>CA mensuel TTC théorique</strong></td></tr></thead>
<tr><td>75 clients (25 %)</td><td>8 125 €</td></tr>
<tr><td>150 clients (50 %)</td><td>16 250 €</td></tr>
<tr><td>225 clients (75 %)</td><td>24 375 €</td></tr>
<tr><td>300 clients (100 %)</td><td>32 500 €</td></tr>
</table>
<p>Ces taux sont des scénarios illustratifs, et non des taux de conversion observés. Le scénario de 300 clients réguliers représente 390 000 € TTC sur douze mois complets de fréquentation à ce rythme ; il ne s’agit pas du chiffre d’affaires attendu de la première année d’ouverture.</p>
<p>Ces montants sont du chiffre d’affaires, avant toute charge. Ils ne sont supplémentaires que si les achats sont réellement additionnels. Ils dépendent notamment de la conversion, du maintien de la fréquentation, du panier réel, de la saisonnalité et du contexte local. Ils ne constituent ni une prévision ni une promesse de chiffre d’affaires (chapitre II, II.A.9 du DIP).</p>
<h2>7. Suivi et avis clients</h2>
<ul>
<li>Le suivi porte sur les inscriptions, le passage d’une visite à la suivante, les vouchers utilisés, le coût des cadeaux et les retours des participants 30 et 60 jours après la fin du parcours.</li>
<li>Après la quatrième visite, une demande d’avis Google sincère peut être adressée aux participants selon une règle objective, sans sélection fondée sur leur satisfaction.</li>
<li>Aucun cadeau ne dépend du dépôt d’un avis ni de sa note. Aucun nombre ni aucune note d’avis n’est promis.</li>
</ul>
<h2 style="color:#B42318">8. À confirmer avant la remise du présent guide</h2>
<ul style="color:#B42318">
<li>Les paramètres du parcours (point 4) et l’outil qui en assure la traçabilité.</li>
<li>L’entité qui prend en charge les produits offerts, le plafond, la durée, les justificatifs et le mode de compensation (fourniture gratuite ou avoirs).</li>
<li>La prise en charge des supports publicitaires, de la diffusion locale, des emballages, de la logistique et du travail en magasin.</li>
<li>Le lien du programme avec le Contrat : il n’y figure pas à ce jour ; dire s’il fait l’objet d’un engagement du Franchiseur, d’un avenant ou d’une simple proposition.</li>
<li>La conformité du programme au droit de la consommation (information sur les offres conjointes et les conditions) et au RGPD (identification des clients, durée de conservation), à faire valider juridiquement.</li>
</ul>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Franchisé</th></tr><tr><td></td><td></td></tr></table></div>
DIPHTML,
    ],
    [
        'code' => 'guide-formations-competences',
        'n' => 0,
        'type' => 'guide',
        'seul' => true,
        'etape_formation' => true,
        'facultatif' => true,
        'nom' => 'Guide des formations et compétences',
        'desc' => 'Remis au franchisé avant sa formation : les onze blocs et leur formateur, le tableau de suivi (phase, niveau visé), les modules, le catalogue des formations, les compétences, les plans par profil, les évaluations (TF Buddy) et une fiche de validation signée par bloc. Hors DIP et hors contrat ; l’annexe 9 du DIP y renvoie.',
        'vars' => [['key' => 'nom', 'label' => 'Prénom et nom du candidat', 'source' => 'candidate.name', 'required' => true, 'defaultValue' => ''], ['key' => 'zone', 'label' => 'Lieu d\'exploitation souhaité', 'source' => 'candidate.zone', 'required' => true, 'defaultValue' => ''], ['key' => 'date', 'label' => 'Date du document', 'source' => 'system.today', 'required' => true, 'defaultValue' => ''], ['key' => 'formation_theorique', 'label' => 'Formation théorique — durée et lieu (ex. minimum 5 (cinq) jours au siège social du Franchiseur)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'formation_pratique', 'label' => 'Formation pratique — durée (ex. minimum 10 (dix) jours)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'formateur_1', 'label' => 'Formateur · bloc 1 : Le réseau et la franchise (Franchiseur)', 'source' => 'manual', 'required' => false, 'defaultValue' => '……………………'], ['key' => 'formateur_2', 'label' => 'Formateur · bloc 2 : Emplacement et stratégie d’ouverture (Consultant développement)', 'source' => 'manual', 'required' => false, 'defaultValue' => '……………………'], ['key' => 'formateur_3', 'label' => 'Formateur · bloc 3 : Business plan et pilotage financier (Consultant finance)', 'source' => 'manual', 'required' => false, 'defaultValue' => '……………………'], ['key' => 'formateur_4', 'label' => 'Formateur · bloc 4 : Outils numériques (Consultant digital)', 'source' => 'manual', 'required' => false, 'defaultValue' => '……………………'], ['key' => 'formateur_5', 'label' => 'Formateur · bloc 5 : Recrutement et accueil (Consultant RH)', 'source' => 'manual', 'required' => false, 'defaultValue' => '……………………'], ['key' => 'formateur_6', 'label' => 'Formateur · bloc 6 : Hygiène, sécurité, allergènes (Responsable qualité)', 'source' => 'manual', 'required' => false, 'defaultValue' => '……………………'], ['key' => 'formateur_7', 'label' => 'Formateur · bloc 7 : Production technique (Formateur métier)', 'source' => 'manual', 'required' => false, 'defaultValue' => '……………………'], ['key' => 'formateur_8', 'label' => 'Formateur · bloc 8 : Vente, caisse, vitrine (Business coach)', 'source' => 'manual', 'required' => false, 'defaultValue' => '……………………'], ['key' => 'formateur_9', 'label' => 'Formateur · bloc 9 : Stage pratique (Magasin école du réseau)', 'source' => 'manual', 'required' => false, 'defaultValue' => '……………………'], ['key' => 'formateur_10', 'label' => 'Formateur · bloc 10 : Mise en route de la boutique (Garant d’ouverture (article 4.5 du Contrat))', 'source' => 'manual', 'required' => false, 'defaultValue' => '……………………'], ['key' => 'formateur_11', 'label' => 'Formateur · bloc 11 : Formation continue (Business coach, avec les consultants RH, marketing et finance)', 'source' => 'manual', 'required' => false, 'defaultValue' => '……………………']],
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>GUIDE DES FORMATIONS ET COMPÉTENCES</h1>
<p><strong>Franchisé :</strong> {{ nom }}<br><strong>Point de Vente :</strong> {{ zone }}<br><strong>Date :</strong> {{ date }}</p>
<p>Ce guide détaille le programme de formation prévu à l’article 4.1.1 du Contrat de franchise et décrit à l’annexe 9 du Document d’information précontractuelle (DIP) : les modules de la formation initiale, qui forme quoi et quand, ce qui est compris dans le droit d’entrée et dans les redevances, le catalogue des formations du réseau, les compétences à acquérir et les plans de formation par profil. Il est remis au Franchisé avant le début de sa formation.</p>
<p>Ce guide est un document d’accompagnement, tenu à jour par le Franchiseur à partir de son référentiel de formation (version 25). Il ne modifie aucun engagement du Contrat : en cas de différence, le Contrat prévaut.</p>
<section data-formation="suivi"><h2>Tableau de suivi de la formation</h2>
<p>La formation est organisée en onze blocs : neuf avant l’ouverture, un à l’ouverture et un de formation continue après l’ouverture. Chacun est confié à un formateur. En fin de bloc, le formateur note le niveau atteint pour chaque compétence et signe la fiche de validation du bloc (§ 8) avec le Franchisé, sur papier ou dans l’application de formation (lien et QR code remis par le Franchiseur). Une compétence est maîtrisée quand le niveau visé est atteint.</p>
<table><thead><tr><td><strong>Bloc</strong></td><td><strong>Phase</strong></td><td><strong>Formations</strong></td><td><strong>Formateur</strong></td><td><strong>Compétences</strong></td><td><strong>Validé le</strong></td></tr></thead>
<tr><td><strong>1.</strong> Le réseau et la franchise</td><td>Pré-ouverture</td><td>FO-31, FO-32, FO-35</td><td>{{ formateur_1 }}<br><span style="color:#86868B">Franchiseur</span></td><td>3</td><td>……………</td></tr>
<tr><td><strong>2.</strong> Emplacement et stratégie d’ouverture</td><td>Pré-ouverture</td><td>FO-33, FO-38</td><td>{{ formateur_2 }}<br><span style="color:#86868B">Consultant développement</span></td><td>2</td><td>……………</td></tr>
<tr><td><strong>3.</strong> Business plan et pilotage financier</td><td>Pré-ouverture</td><td>FO-34</td><td>{{ formateur_3 }}<br><span style="color:#86868B">Consultant finance</span></td><td>2</td><td>……………</td></tr>
<tr><td><strong>4.</strong> Outils numériques</td><td>Pré-ouverture</td><td>FO-36</td><td>{{ formateur_4 }}<br><span style="color:#86868B">Consultant digital</span></td><td>1</td><td>……………</td></tr>
<tr><td><strong>5.</strong> Recrutement et accueil</td><td>Pré-ouverture</td><td>FO-29, FO-30</td><td>{{ formateur_5 }}<br><span style="color:#86868B">Consultant RH</span></td><td>2</td><td>……………</td></tr>
<tr><td><strong>6.</strong> Hygiène, sécurité, allergènes</td><td>Pré-ouverture</td><td>FO-02, FO-16</td><td>{{ formateur_6 }}<br><span style="color:#86868B">Responsable qualité</span></td><td>4</td><td>……………</td></tr>
<tr><td><strong>7.</strong> Production technique</td><td>Pré-ouverture</td><td>FO-03, FO-07, FO-08, FO-09, FO-12, modules du § 2</td><td>{{ formateur_7 }}<br><span style="color:#86868B">Formateur métier</span></td><td>9</td><td>……………</td></tr>
<tr><td><strong>8.</strong> Vente, caisse, vitrine</td><td>Pré-ouverture</td><td>FO-01, FO-14, FO-20</td><td>{{ formateur_8 }}<br><span style="color:#86868B">Business coach</span></td><td>8</td><td>……………</td></tr>
<tr><td><strong>9.</strong> Stage pratique</td><td>Pré-ouverture</td><td>FO-37</td><td>{{ formateur_9 }}<br><span style="color:#86868B">Magasin école du réseau</span></td><td>1</td><td>……………</td></tr>
<tr><td><strong>10.</strong> Mise en route de la boutique</td><td>Ouverture</td><td>FO-24, FO-27</td><td>{{ formateur_10 }}<br><span style="color:#86868B">Garant d’ouverture (article 4.5 du Contrat)</span></td><td>3</td><td>……………</td></tr>
<tr><td><strong>11.</strong> Formation continue</td><td>Continu</td><td>FO-06, FO-18, FO-29, FO-43, FO-45, FO-13, FO-19, FO-24, FO-05, FO-41</td><td>{{ formateur_11 }}<br><span style="color:#86868B">Business coach (avec les consultants RH, marketing et finance)</span></td><td>10</td><td>……………</td></tr>
</table>
</section>
<h2>1. Organisation de la formation initiale</h2>
<ul>
<li>une formation théorique de {{ formation_theorique }} ;</li>
<li>une formation pratique de {{ formation_pratique }} dans un Point de Vente L’ATELIER BY désigné par le Franchiseur.</li>
</ul>
<p>Chaque module et chaque compétence sont validés par le formateur, le consultant qualité et le Franchiseur.</p>
<h2>2. Modules de formation</h2>
<table><thead><tr><td><strong>Domaine</strong></td><td><strong>Module</strong></td><td><strong>Contenu</strong></td><td><strong>Durée indicative</strong></td></tr></thead>
<tr><td>Boulangerie</td><td>Appliquer une dorure sur les viennoiseries</td><td>Appliquer une dorure sur les viennoiseries sans trop appuyer sur la pâte.</td><td>1 h</td></tr>
<tr><td>Boulangerie</td><td>Cuisson des cakes</td><td>Cuisson douce et uniforme (four préchauffé à 160-170 °C) pour éviter que le cake ne se dessèche.</td><td>2 h</td></tr>
<tr><td>Boulangerie</td><td>Cuisson des cookies</td><td>Façonner les cookies et les cuire à 170-180 °C pendant 10 à 12 minutes pour des cookies moelleux.</td><td>2 h</td></tr>
<tr><td>Boulangerie</td><td>Cuisson des sandwiches et brioches</td><td>Préchauffage du four à 170-180 °C (chaleur tournante), temps de cuisson selon le produit.</td><td>36 h</td></tr>
<tr><td>Boulangerie</td><td>Cuisson des viennoiseries</td><td>Préchauffage du four à 170-180 °C (chaleur tournante), temps de cuisson selon le type de viennoiserie.</td><td>36 h</td></tr>
<tr><td>Boulangerie</td><td>Pain et petite boulangerie</td><td>Cuire et présenter le pain et la petite boulangerie selon les fiches techniques de la franchise.</td><td>2 h</td></tr>
<tr><td>Gestion</td><td>Organisation fonctionnelle</td><td>Mise en place, lecture des listes de production.</td><td>6 h</td></tr>
<tr><td>Pâtisserie</td><td>Appareil à flan</td><td>Préparer un mélange équilibré d’œufs, de sucre, de lait et de crème pour un flan onctueux, à la bonne texture après cuisson.</td><td>4 h</td></tr>
<tr><td>Pâtisserie</td><td>Choux, éclairs, chouquettes</td><td>Réaliser la pâte à choux, les éclairs et les chouquettes selon les fiches techniques.</td><td>5 h</td></tr>
<tr><td>Pâtisserie</td><td>Cuisson des tartes aux fruits</td><td>Cuisson homogène (four préchauffé à 180 °C) pendant 30 à 40 minutes selon les fruits et la garniture.</td><td>6 h</td></tr>
<tr><td>Pâtisserie</td><td>Cuisson des tartes crues</td><td>Tartes préparées avec une base de pâte et garnies avant d’être mises au four.</td><td>2 h</td></tr>
<tr><td>Pâtisserie</td><td>Dresser à la poche</td><td>Dresser avec précision les préparations à la poche pour un résultat esthétique.</td><td>2 h</td></tr>
<tr><td>Pâtisserie</td><td>Ganache</td><td>Réaliser une ganache pour les desserts en suivant la recette.</td><td>2 h</td></tr>
<tr><td>Pâtisserie</td><td>Gâteaux d’anniversaire</td><td>Réaliser et décorer les gâteaux d’anniversaire selon les fiches techniques.</td><td>2 h</td></tr>
<tr><td>Pâtisserie</td><td>Napper une tarte</td><td>Napper les tartes avec soin pour ne pas abîmer les fruits.</td><td>1 h</td></tr>
<tr><td>Pâtisserie</td><td>Croûtes aux fruits</td><td>Préparer les croûtes aux fruits en respectant la recette.</td><td>4 h</td></tr>
<tr><td>Pâtisserie</td><td>Tartes aux fruits frais</td><td>Fraises, tutti frutti, bananes, framboises.</td><td>4 h</td></tr>
<tr><td>Pâtisserie</td><td>Tartissière</td><td>Finitions.</td><td>4 h</td></tr>
<tr><td>Recette &amp; composition</td><td>Composition traiteur</td><td>Suivre les étapes de réalisation des compositions traiteur selon la recette.</td><td>40 h</td></tr>
<tr><td>Recette &amp; composition</td><td>Crème mousseline</td><td>Techniques pour obtenir la texture souhaitée pour chaque type de crème.</td><td>1 h</td></tr>
<tr><td>Recette &amp; composition</td><td>Crème pâtissière</td><td>Maîtriser la cuisson et l’épaississement pour obtenir une crème lisse, sans grumeaux.</td><td>1 h</td></tr>
<tr><td>Traiteur</td><td>Lasagnes et cannellonis</td><td>Préparer la béchamel, superposer pâte et garniture, cuire au four à 180 °C pendant 30 à 40 minutes.</td><td>4 h</td></tr>
<tr><td>Traiteur</td><td>Cuisson des quiches</td><td>Cuire entre 25 et 35 minutes à 180 °C, jusqu’à une pâte dorée et une garniture cuite.</td><td>1 h</td></tr>
<tr><td>Traiteur</td><td>Poké</td><td>Préparer les pokés selon la recette.</td><td>4 h</td></tr>
<tr><td>Traiteur</td><td>Salades froides</td><td>Préparer les salades froides en respectant la recette de la franchise.</td><td>12 h</td></tr>
<tr><td></td><td><strong>Total</strong></td><td></td><td><strong>184 h</strong></td></tr></table>
<h2>3. Qui forme quoi, et quand</h2>
<p>Les codes renvoient au catalogue des formations (§ 4).</p>
<table><thead><tr><td><strong>Quand</strong></td><td><strong>Formation</strong></td><td><strong>Qui forme</strong></td><td><strong>Compris dans</strong></td></tr></thead>
<tr><td rowspan="9"><strong>Avant l’ouverture</strong></td><td>Identité, modèle de franchise, Manuel opératoire (FO-31, FO-32, FO-35)</td><td>Franchiseur</td><td>Droit d’entrée</td></tr>
<tr><td>Emplacement, stratégie d’ouverture à J-90 (FO-33, FO-38)</td><td>Consultant développement</td><td>Droit d’entrée</td></tr>
<tr><td>Business plan et bouclage financier (FO-34)</td><td>Consultant finance</td><td>Droit d’entrée (le plan financier se fait avec votre fiscaliste, non compris)</td></tr>
<tr><td>Outils numériques : caisse, TF Buddy (FO-36)</td><td>Consultant digital</td><td>Droit d’entrée</td></tr>
<tr><td>Recrutement, accueil des nouveaux collaborateurs (FO-29, FO-30)</td><td>Consultant RH</td><td>Droit d’entrée</td></tr>
<tr><td>Hygiène, HACCP, allergènes (FO-02, FO-16)</td><td>Responsable qualité</td><td>Droit d’entrée</td></tr>
<tr><td>Production technique (FO-03, FO-07 à FO-09, FO-12 et les modules du § 2)</td><td>Formateur métier</td><td>Droit d’entrée</td></tr>
<tr><td>Vente, caisse, vitrine (FO-01, FO-14, FO-20)</td><td>Business coach</td><td>Droit d’entrée</td></tr>
<tr><td>Stage pratique (FO-37)</td><td>Magasin école du réseau</td><td>Droit d’entrée</td></tr>
<tr><td rowspan="1"><strong>Ouverture</strong></td><td>Mise en route : planning, casse et invendus (FO-24, FO-27)</td><td>Garant d’ouverture (article 4.5 du Contrat)</td><td>Droit d’entrée</td></tr>
<tr><td rowspan="1"><strong>Équipe</strong></td><td>Vendeurs, opérateurs, chefs de section (plans de formation du § 6)</td><td>Le franchisé ou son responsable, avec les supports du réseau ; contrôle par le business coach</td><td>Supports compris</td></tr>
<tr><td rowspan="6"><strong>Formation continue</strong></td><td>Gestion du personnel, conflits (FO-06, FO-18)</td><td>Business coach</td><td rowspan="6">Redevance d’assistance (formation continue, article 8.2.2 du Contrat)</td></tr>
<tr><td>Engager le bon collaborateur (FO-29)</td><td>Consultant RH</td></tr>
<tr><td>Démarcher, constituer une base de clients (FO-43, FO-45)</td><td>Consultant marketing</td></tr>
<tr><td>Vente suggestive (FO-13, FO-19)</td><td>Business coach</td></tr>
<tr><td>Horaires (FO-24), gestion du temps, motivation (formation à créer)</td><td>Business coach, seulement si nécessaire</td></tr>
<tr><td>Budget, résultats, bilan, trésorerie (FO-05, FO-41)</td><td>Consultant finance <span style="color:#B42318">[À CONFIRMER]</span></td></tr>
</table>
<h2>4. Catalogue des formations du réseau</h2>
<p>Le réseau propose 53 formations. Chacune est animée par la personne indiquée et validée par une évaluation enregistrée dans TF Buddy.</p>
<h3>Formation initiale du franchisé</h3>
<table><thead><tr><td><strong>Code</strong></td><td><strong>Formation</strong></td><td><strong>Domaine</strong></td><td><strong>Fréquence</strong></td><td><strong>Animée par</strong></td></tr></thead>
<tr><td>FO-31</td><td>Identité et ADN de L’Atelier By</td><td>Gestion</td><td>Ponctuelle</td><td>Franchiseur</td></tr>
<tr><td>FO-32</td><td>Modèle de franchise et cadre contractuel</td><td>Gestion</td><td>Ponctuelle</td><td>Franchiseur</td></tr>
<tr><td>FO-33</td><td>Étude de marché et emplacement</td><td>Gestion</td><td>Ponctuelle</td><td>Consultant développement</td></tr>
<tr><td>FO-34</td><td>Bouclage financier et business plan</td><td>Gestion</td><td>Ponctuelle</td><td>Consultant finance</td></tr>
<tr><td>FO-35</td><td>Manuel opératoire : lecture intégrale et cas pratiques</td><td>Gestion</td><td>Ponctuelle</td><td>Franchiseur</td></tr>
<tr><td>FO-36</td><td>Outils numériques : TF Buddy et écosystème informatique</td><td>Gestion</td><td>Ponctuelle</td><td>Consultant digital</td></tr>
<tr><td>FO-37</td><td>Stage pratique dans un magasin école (4 à 6 semaines)</td><td>Vente · Production</td><td>Ponctuelle</td><td>Magasin école du réseau</td></tr>
<tr><td>FO-38</td><td>Stratégie d’ouverture, de J-90 à J</td><td>Gestion</td><td>Ponctuelle</td><td>Consultant développement</td></tr>
</table>
<h3>Production et recettes</h3>
<table><thead><tr><td><strong>Code</strong></td><td><strong>Formation</strong></td><td><strong>Domaine</strong></td><td><strong>Fréquence</strong></td><td><strong>Animée par</strong></td></tr></thead>
<tr><td>FO-03</td><td>Production et recettes signature</td><td>Boulangerie · Pâtisserie · Traiteur</td><td>Semestrielle</td><td>Formateur métier</td></tr>
<tr><td>FO-07</td><td>Boulangerie technique</td><td>Boulangerie · Pâtisserie</td><td>Annuelle</td><td>Formateur métier</td></tr>
<tr><td>FO-08</td><td>Pâtisserie technique</td><td>Pâtisserie</td><td>Annuelle</td><td>Formateur métier</td></tr>
<tr><td>FO-09</td><td>Viennoiserie et feuilletage</td><td>Boulangerie · Pâtisserie</td><td>Annuelle</td><td>Formateur métier</td></tr>
<tr><td>FO-11</td><td>Barista et boissons chaudes</td><td>Vente</td><td>Semestrielle</td><td>Formateur métier</td></tr>
</table>
<h3>Opérations du point de vente</h3>
<table><thead><tr><td><strong>Code</strong></td><td><strong>Formation</strong></td><td><strong>Domaine</strong></td><td><strong>Fréquence</strong></td><td><strong>Animée par</strong></td></tr></thead>
<tr><td>FO-10</td><td>Traiteur : préparations froides et chaudes</td><td>Opérationnel</td><td>Annuelle</td><td>Business coach</td></tr>
<tr><td>FO-46</td><td>Click &amp; Collect et livraison : préparation et remise</td><td>Opérationnel</td><td>Annuelle</td><td>Business coach</td></tr>
<tr><td>FO-47</td><td>Webshop : gestion du catalogue et du stock en ligne</td><td>Gestion</td><td>Annuelle</td><td>Business coach</td></tr>
<tr><td>FO-51</td><td>Sandwicherie : pain, garnitures et formules</td><td>Opérationnel</td><td>Annuelle</td><td>Business coach</td></tr>
<tr><td>FO-52</td><td>Salades et bowls : compositions signature</td><td>Opérationnel</td><td>Annuelle</td><td>Business coach</td></tr>
<tr><td>FO-53</td><td>Comptoir fromages : sélection, conservation et conseil</td><td>Opérationnel</td><td>Annuelle</td><td>Business coach</td></tr>
</table>
<h3>Vente et organisation</h3>
<table><thead><tr><td><strong>Code</strong></td><td><strong>Formation</strong></td><td><strong>Domaine</strong></td><td><strong>Fréquence</strong></td><td><strong>Animée par</strong></td></tr></thead>
<tr><td>FO-01</td><td>Formation vendeur (initiale et recyclage)</td><td>Vente</td><td>Semestrielle</td><td>Business coach</td></tr>
<tr><td>FO-04</td><td>Merchandising et expérience client</td><td>Vente</td><td>Annuelle</td><td>Business coach</td></tr>
<tr><td>FO-05</td><td>Pilotage commercial (franchisé, responsable)</td><td>Gestion</td><td>Annuelle</td><td>Business coach</td></tr>
<tr><td>FO-12</td><td>Cuisson et gestion du four</td><td>Boulangerie · Pâtisserie</td><td>Annuelle</td><td>Formateur métier</td></tr>
<tr><td>FO-13</td><td>Vente conseil approfondie</td><td>Vente</td><td>Semestrielle</td><td>Business coach</td></tr>
<tr><td>FO-14</td><td>Encaissement et gestion de la caisse</td><td>Vente</td><td>Semestrielle</td><td>Business coach</td></tr>
<tr><td>FO-15</td><td>Service client premium</td><td>Vente</td><td>Annuelle</td><td>Business coach</td></tr>
<tr><td>FO-17</td><td>Accueil multilingue (FR, NL, EN)</td><td>Vente</td><td>Annuelle</td><td>Business coach</td></tr>
<tr><td>FO-18</td><td>Gestion des conflits avec les clients</td><td>Vente</td><td>Annuelle</td><td>Business coach</td></tr>
<tr><td>FO-19</td><td>Vente additionnelle et complémentaire</td><td>Vente</td><td>Semestrielle</td><td>Business coach</td></tr>
<tr><td>FO-20</td><td>Vitrine et merchandising visuel</td><td>Vente</td><td>Trimestrielle</td><td>Business coach</td></tr>
<tr><td>FO-24</td><td>Planification et gestion des plannings</td><td>Gestion</td><td>Annuelle</td><td>Business coach</td></tr>
<tr><td>FO-25</td><td>Inventaire et gestion des stocks</td><td>Gestion</td><td>Annuelle</td><td>Business coach</td></tr>
<tr><td>FO-26</td><td>Réception des marchandises et ProdAtelier</td><td>Gestion</td><td>Annuelle</td><td>Responsable qualité</td></tr>
<tr><td>FO-27</td><td>Gestion de la casse et des invendus</td><td>Gestion</td><td>Annuelle</td><td>Business coach</td></tr>
</table>
<h3>Hygiène, sécurité et conformité</h3>
<table><thead><tr><td><strong>Code</strong></td><td><strong>Formation</strong></td><td><strong>Domaine</strong></td><td><strong>Fréquence</strong></td><td><strong>Animée par</strong></td></tr></thead>
<tr><td>FO-02</td><td>Hygiène et HACCP (obligatoire chaque année)</td><td>Boulangerie · Pâtisserie · Traiteur · Vente</td><td>Annuelle</td><td>Responsable qualité</td></tr>
<tr><td>FO-16</td><td>Allergènes et réglementation FIC</td><td>Vente · Production</td><td>Annuelle</td><td>Responsable qualité</td></tr>
<tr><td>FO-44</td><td>Réglementation alimentaire avancée</td><td>Vente · Production</td><td>Annuelle</td><td>Responsable qualité</td></tr>
</table>
<h3>Encadrement</h3>
<table><thead><tr><td><strong>Code</strong></td><td><strong>Formation</strong></td><td><strong>Domaine</strong></td><td><strong>Fréquence</strong></td><td><strong>Animée par</strong></td></tr></thead>
<tr><td>FO-21</td><td>Chef de section vente</td><td>Vente</td><td>Annuelle</td><td>Business coach</td></tr>
<tr><td>FO-22</td><td>Chef de section boulangerie-pâtisserie</td><td>Boulangerie · Pâtisserie</td><td>Annuelle</td><td>Formateur métier</td></tr>
<tr><td>FO-23</td><td>Chef de section traiteur</td><td>Traiteur</td><td>Annuelle</td><td>Formateur métier</td></tr>
<tr><td>FO-28</td><td>Adjoint du manager</td><td>Vente · Production</td><td>Annuelle</td><td>Business coach</td></tr>
</table>
<h3>Ressources humaines</h3>
<table><thead><tr><td><strong>Code</strong></td><td><strong>Formation</strong></td><td><strong>Domaine</strong></td><td><strong>Fréquence</strong></td><td><strong>Animée par</strong></td></tr></thead>
<tr><td>FO-29</td><td>Recrutement et sourcing</td><td>Gestion</td><td>Annuelle</td><td>Consultant RH</td></tr>
<tr><td>FO-30</td><td>Accueil d’un nouveau collaborateur</td><td>Gestion</td><td>Annuelle</td><td>Consultant RH</td></tr>
</table>
<h3>Échanges entre franchisés</h3>
<table><thead><tr><td><strong>Code</strong></td><td><strong>Formation</strong></td><td><strong>Domaine</strong></td><td><strong>Fréquence</strong></td><td><strong>Animée par</strong></td></tr></thead>
<tr><td>FO-06</td><td>Animation d’équipe et RH (franchisé, responsable)</td><td>Gestion</td><td>Annuelle</td><td>Business coach</td></tr>
<tr><td>FO-48</td><td>Vente en ligne omnicanale : stratégie et pilotage</td><td>Stratégique</td><td>Annuelle</td><td>Business coach</td></tr>
</table>
<h3>Formation continue</h3>
<table><thead><tr><td><strong>Code</strong></td><td><strong>Formation</strong></td><td><strong>Domaine</strong></td><td><strong>Fréquence</strong></td><td><strong>Animée par</strong></td></tr></thead>
<tr><td>FO-39</td><td>Master class métier annuelle</td><td>Boulangerie · Pâtisserie · Traiteur</td><td>Annuelle</td><td>Formateur métier</td></tr>
<tr><td>FO-40</td><td>Veille concurrentielle et comparaison au réseau</td><td>Gestion</td><td>Annuelle</td><td>Business coach</td></tr>
<tr><td>FO-41</td><td>Gestion financière avancée</td><td>Gestion</td><td>Annuelle</td><td>Consultant finance</td></tr>
<tr><td>FO-42</td><td>Développement vers plusieurs boutiques</td><td>Gestion</td><td>Ponctuelle</td><td>Franchiseur</td></tr>
<tr><td>FO-43</td><td>Communication locale et réseaux sociaux</td><td>Gestion</td><td>Annuelle</td><td>Consultant marketing</td></tr>
<tr><td>FO-45</td><td>Animation commerciale et saisons</td><td>Vente</td><td>Annuelle</td><td>Business coach</td></tr>
</table>
<h3>Pilotage de plusieurs boutiques</h3>
<table><thead><tr><td><strong>Code</strong></td><td><strong>Formation</strong></td><td><strong>Domaine</strong></td><td><strong>Fréquence</strong></td><td><strong>Animée par</strong></td></tr></thead>
<tr><td>FO-49</td><td>Gérant de plusieurs boutiques : gouvernance et pilotage</td><td>Stratégique</td><td>Annuelle</td><td>Direction du Franchiseur</td></tr>
<tr><td>FO-50</td><td>Reporting consolidé et arbitrage entre boutiques</td><td>Stratégique</td><td>Annuelle</td><td>Direction du Franchiseur</td></tr>
</table>
<h2>5. Compétences à acquérir</h2>
<p>56 compétences, réparties en 15 familles ; chacune est enseignée par la formation indiquée (§ 4).</p>
<h3>Vente</h3>
<table><thead><tr><td><strong>Compétence</strong></td><td><strong>Description</strong></td><td><strong>Formation</strong></td><td><strong>Niveau attendu</strong></td></tr></thead>
<tr><td>Accueil client en moins de 3 secondes</td><td>Regard, sourire et bonjour en moins de 3 secondes à chaque entrée d’un client.</td><td>FO-01</td><td>Débutant → confirmé</td></tr>
<tr><td>Conseil produit</td><td>Orienter le client, expliquer la gamme, raconter le produit, recommander ce qui lui convient.</td><td>FO-01</td><td>Confirmé</td></tr>
<tr><td>Vente additionnelle et complémentaire</td><td>Une proposition complémentaire au moins par client (boisson et pâtisserie, formule).</td><td>FO-01</td><td>Confirmé</td></tr>
<tr><td>Encaissement et caisse</td><td>Ticket remis, écart de caisse inférieur à 0,5 %, moyens de paiement, clôture journalière.</td><td>FO-01</td><td>Débutant → confirmé</td></tr>
<tr><td>Fidélisation et application de fidélité</td><td>Inscription à l’application, activation du programme, identification par NFC ou QR, panier ambassadeur.</td><td>FO-01</td><td>Confirmé</td></tr>
<tr><td>Standards de l’expérience client</td><td>Accueil en moins de 3 secondes, sourire, formule d’au revoir, ticket systématique : mesurables au chronomètre.</td><td>FO-04</td><td>Confirmé</td></tr>
<tr><td>Vente B2B traiteur</td><td>Prise de commande par téléphone ou e-mail, devis, suivi de la livraison, facturation aux professionnels.</td><td>FO-15</td><td>Expert</td></tr>
<tr><td>Gestion des conflits avec les clients</td><td>Écoute active, désescalade, geste commercial, relais au franchisé.</td><td>FO-18</td><td>Confirmé</td></tr>
<tr><td>Vitrine et merchandising visuel</td><td>Montage du matin, réassort, étiquetage selon la charte, photos des produits, propreté.</td><td>FO-20</td><td>Confirmé</td></tr>
</table>
<h3>Transversal</h3>
<table><thead><tr><td><strong>Compétence</strong></td><td><strong>Description</strong></td><td><strong>Formation</strong></td><td><strong>Niveau attendu</strong></td></tr></thead>
<tr><td>HACCP et hygiène</td><td>5M, températures, 14 allergènes, lavage des mains, fiches HACCP ; formation obligatoire chaque année.</td><td>FO-02</td><td>Base → validé</td></tr>
<tr><td>Premier entré, premier sorti et dates limites</td><td>Produits les plus anciens devant, contrôle continu des dates limites, retrait immédiat d’un produit dépassé.</td><td>FO-02</td><td>Confirmé</td></tr>
<tr><td>Merchandising de la vitrine</td><td>Plan de vitrine, présentation face au client, signalétique des produits phares, charte de la marque, renouvellement de la publicité sur le lieu de vente.</td><td>FO-04</td><td>Confirmé</td></tr>
<tr><td>Sécurité au travail</td><td>Équipements de protection, gestes et postures, équipements à risque (four, trancheuse), procédures en cas d’incident.</td><td>FO-02</td><td>Base</td></tr>
<tr><td>Conformité réglementaire</td><td>Affichages obligatoires, allergènes (FIC), étiquetage, droits et devoirs de l’employeur.</td><td>FO-16</td><td>Validé</td></tr>
<tr><td>Accueil multilingue</td><td>Accueil en français, en néerlandais et en anglais, vocabulaire des produits.</td><td>FO-17</td><td>Confirmé</td></tr>
</table>
<h3>Production</h3>
<table><thead><tr><td><strong>Compétence</strong></td><td><strong>Description</strong></td><td><strong>Formation</strong></td><td><strong>Niveau attendu</strong></td></tr></thead>
<tr><td>Pain et boulangerie technique</td><td>Pétrissage, hydratation, pousse contrôlée, façonnage, cuisson de la gamme signature.</td><td>FO-07</td><td>Notions → confirmé</td></tr>
<tr><td>Viennoiserie et feuilletage</td><td>Tourage, détrempe, beurrage, croissants et couques signature.</td><td>FO-09</td><td>Notions → confirmé</td></tr>
<tr><td>Pâtisserie technique</td><td>Crèmes, ganaches, montage, glaçages, finitions de la gamme signature.</td><td>FO-08</td><td>Base → confirmé</td></tr>
<tr><td>Salades et traiteur froid</td><td>Composition, conservation, dates limites, dressage.</td><td>FO-10</td><td>Base</td></tr>
<tr><td>Sandwichs et wraps</td><td>Garniture, montage, conservation, emballage pour le client.</td><td>FO-10</td><td>Base</td></tr>
<tr><td>Cuisson et gestion du four</td><td>Vagues de cuisson, programmes du four, température et durée, défournement, lecture du produit cuit.</td><td>FO-12</td><td>Confirmé</td></tr>
</table>
<h3>Traiteur</h3>
<table><thead><tr><td><strong>Compétence</strong></td><td><strong>Description</strong></td><td><strong>Formation</strong></td><td><strong>Niveau attendu</strong></td></tr></thead>
<tr><td>Traiteur froid</td><td>Sandwichs, salades, plats froids selon les recettes et les standards de la marque.</td><td>FO-10</td><td>Confirmé</td></tr>
<tr><td>Traiteur chaud</td><td>Cuisson des plats chauds, dressage, températures de service, organisation du poste chaud.</td><td>FO-10</td><td>Confirmé</td></tr>
<tr><td>Traiteur B2B et événements</td><td>Commandes d’entreprises, devis, livraisons groupées, facturation aux professionnels.</td><td>FO-15</td><td>Expert</td></tr>
</table>
<h3>Barista</h3>
<table><thead><tr><td><strong>Compétence</strong></td><td><strong>Description</strong></td><td><strong>Formation</strong></td><td><strong>Niveau attendu</strong></td></tr></thead>
<tr><td>Extraction de l’espresso</td><td>Mouture, tassage, temps d’extraction, température de l’eau : un espresso conforme.</td><td>FO-11</td><td>Base → confirmé</td></tr>
<tr><td>Latte art et boissons au lait</td><td>Texture du lait, micro-mousse, motifs (cœur, rosette), boissons de la gamme.</td><td>FO-11</td><td>Confirmé</td></tr>
</table>
<h3>Sandwicherie</h3>
<table><thead><tr><td><strong>Compétence</strong></td><td><strong>Description</strong></td><td><strong>Formation</strong></td><td><strong>Niveau attendu</strong></td></tr></thead>
<tr><td>Sandwicherie et formules</td><td>Choix du pain, préparation des garnitures, assemblage propre, formules du midi (sandwich, boisson, dessert), conservation en vitrine et rotation.</td><td>FO-51</td><td>Débutant → confirmé</td></tr>
</table>
<h3>Salades et bowls</h3>
<table><thead><tr><td><strong>Compétence</strong></td><td><strong>Description</strong></td><td><strong>Formation</strong></td><td><strong>Niveau attendu</strong></td></tr></thead>
<tr><td>Salades et bowls signature</td><td>Recettes signature, sauces et assaisonnements, présentation en vitrine et à la commande, emballage à emporter compatible avec la livraison.</td><td>FO-52</td><td>Débutant → confirmé</td></tr>
</table>
<h3>Fromages</h3>
<table><thead><tr><td><strong>Compétence</strong></td><td><strong>Description</strong></td><td><strong>Formation</strong></td><td><strong>Niveau attendu</strong></td></tr></thead>
<tr><td>Comptoir fromages et conseil</td><td>Connaissance de la gamme (familles, origines, profils de goût), chaîne du froid, découpe respectueuse du produit, conseil et accords (pain, vin, confitures).</td><td>FO-53</td><td>Confirmé</td></tr>
</table>
<h3>Click &amp; Collect et livraison</h3>
<table><thead><tr><td><strong>Compétence</strong></td><td><strong>Description</strong></td><td><strong>Formation</strong></td><td><strong>Niveau attendu</strong></td></tr></thead>
<tr><td>Préparation des commandes à emporter et livrées</td><td>Lecture de la commande (application ou plateforme), sélection des produits du plus ancien au plus récent, emballage adapté (sec, frais, chaud), étiquetage, zone d’attente, notification du statut.</td><td>FO-46</td><td>Débutant → confirmé</td></tr>
<tr><td>Remise de la commande au client ou au livreur</td><td>Vérification de l’identité (nom et QR) ou du livreur, contrôle final, geste commercial, clôture par scan du QR, demande d’avis Google.</td><td>FO-46</td><td>Confirmé</td></tr>
<tr><td>Litiges sur les commandes en ligne</td><td>Réclamation (produit manquant ou abîmé, livraison hors créneau), geste commercial proportionné, relais vers la plateforme, traçabilité dans TF Buddy.</td><td>FO-46</td><td>Confirmé → expert</td></tr>
</table>
<h3>Webshop</h3>
<table><thead><tr><td><strong>Compétence</strong></td><td><strong>Description</strong></td><td><strong>Formation</strong></td><td><strong>Niveau attendu</strong></td></tr></thead>
<tr><td>Gestion du catalogue en ligne</td><td>Mise à jour des produits (photos, descriptions, prix, allergènes), disponibilités, créneaux de retrait, promotions, plateformes de livraison.</td><td>FO-47</td><td>Confirmé → expert</td></tr>
<tr><td>Pilotage des ventes en ligne</td><td>Visiteurs, conversion, panier moyen en ligne comparé à la boutique, ruptures, sources de trafic, retour des campagnes ; plan d’action mensuel.</td><td>FO-48</td><td>Expert</td></tr>
</table>
<h3>Stocks</h3>
<table><thead><tr><td><strong>Compétence</strong></td><td><strong>Description</strong></td><td><strong>Formation</strong></td><td><strong>Niveau attendu</strong></td></tr></thead>
<tr><td>Inventaire et gestion des stocks</td><td>Procédure hebdomadaire, valorisation, écarts, rotations, alertes dans TF Buddy.</td><td>FO-25</td><td>Confirmé</td></tr>
<tr><td>Réception des marchandises</td><td>Livraisons de l’atelier de production du réseau, conformité, chaîne du froid, anomalies.</td><td>FO-26</td><td>Confirmé</td></tr>
<tr><td>Gestion de la casse et des invendus</td><td>Pesée, traçabilité dans TF Buddy, analyse des causes, plan de réduction, valorisation des invendus.</td><td>FO-27</td><td>Confirmé</td></tr>
</table>
<h3>Planification</h3>
<table><thead><tr><td><strong>Compétence</strong></td><td><strong>Description</strong></td><td><strong>Formation</strong></td><td><strong>Niveau attendu</strong></td></tr></thead>
<tr><td>Planification des équipes</td><td>Prévision de la fréquentation, dimensionnement de l’équipe, respect du droit du travail, planning dans TF Buddy.</td><td>FO-24</td><td>Confirmé</td></tr>
<tr><td>Ouverture de la boutique</td><td>Équipements, contrôle HACCP du matin, vitrine, propreté, briefing de cinq minutes.</td><td>FO-01</td><td>Base</td></tr>
<tr><td>Fermeture de la boutique</td><td>Inventaire, comptage de la caisse, nettoyage en profondeur, mise en sécurité.</td><td>FO-01</td><td>Base</td></tr>
</table>
<h3>Ressources humaines</h3>
<table><thead><tr><td><strong>Compétence</strong></td><td><strong>Description</strong></td><td><strong>Formation</strong></td><td><strong>Niveau attendu</strong></td></tr></thead>
<tr><td>Briefing du matin</td><td>Cinq minutes : produits du jour, priorité commerciale, énergie de l’équipe, informations du Franchiseur.</td><td>FO-06</td><td>Confirmé</td></tr>
<tr><td>Réunion hebdomadaire</td><td>Ordre du jour, animation, suivi des actions, retour sur la semaine, planning de la semaine suivante.</td><td>FO-06</td><td>Confirmé</td></tr>
<tr><td>Évaluation des collaborateurs</td><td>Évaluation des compétences dans TF Buddy, entretien semestriel, plan de développement individuel.</td><td>FO-06</td><td>Expert</td></tr>
<tr><td>Accueil d’un nouveau collaborateur</td><td>Contrat, cinq premiers jours, parcours à 30, 60 et 90 jours, évaluation de la période d’essai.</td><td>FO-30</td><td>Confirmé</td></tr>
<tr><td>Recrutement et sourcing</td><td>Recherche de candidats, entretiens, sélection sur les compétences, intégration, marque employeur.</td><td>FO-29</td><td>Confirmé</td></tr>
<tr><td>Gestion des conflits et droit du travail</td><td>Méthode de résolution des conflits, droit du travail belge (durée du travail, congés, contrats).</td><td>FO-06</td><td>Expert</td></tr>
</table>
<h3>Pilotage</h3>
<table><thead><tr><td><strong>Compétence</strong></td><td><strong>Description</strong></td><td><strong>Formation</strong></td><td><strong>Niveau attendu</strong></td></tr></thead>
<tr><td>Pilotage commercial de la vente</td><td>Ticket moyen, articles par ticket, part des formules dans le chiffre d’affaires, ventes des produits phares comparées au réseau.</td><td>FO-05</td><td>Confirmé</td></tr>
<tr><td>Pilotage de la production</td><td>Plan de production, casse, marge par produit, indicateurs du laboratoire.</td><td>FO-05</td><td>Confirmé</td></tr>
<tr><td>Pilotage du traiteur</td><td>Activité B2B, marge traiteur, prévisions, délai de paiement des clients professionnels.</td><td>FO-05</td><td>Confirmé</td></tr>
<tr><td>Pilotage de la franchise</td><td>Reporting au Franchiseur, redevances, tableau de bord TF Buddy, compte de résultat mensuel, comparaison au réseau.</td><td>FO-05</td><td>Expert</td></tr>
<tr><td>Lecture du tableau de bord</td><td>Chiffre d’affaires, ticket, marge, part des formules, indicateurs hebdomadaires et mensuels : décider à partir des données.</td><td>FO-05</td><td>Confirmé</td></tr>
<tr><td>Gestion financière avancée</td><td>Analyse des écarts, optimisation de la marge, politique de prix, trésorerie.</td><td>FO-41</td><td>Expert</td></tr>
<tr><td>Passage à plusieurs boutiques</td><td>Passage d’une à deux puis trois boutiques, délégation, structure d’encadrement.</td><td>FO-42</td><td>Expert</td></tr>
</table>
<h3>Plusieurs boutiques</h3>
<table><thead><tr><td><strong>Compétence</strong></td><td><strong>Description</strong></td><td><strong>Formation</strong></td><td><strong>Niveau attendu</strong></td></tr></thead>
<tr><td>Délégation à plusieurs sites</td><td>Faire monter en compétences un manager par boutique, définir ce qui est délégué, rituel de reporting, contrôle sans microgestion, confiance.</td><td>FO-49</td><td>Expert</td></tr>
<tr><td>Reporting consolidé de plusieurs boutiques</td><td>Indicateurs et comptes de résultat agrégés chaque semaine et chaque mois, tableau de bord consolidé, écarts entre sites, arbitrage des ressources.</td><td>FO-50</td><td>Expert</td></tr>
<tr><td>Mobilité des équipes entre boutiques</td><td>Rotations volontaires de collaborateurs polyvalents, cadre contractuel (avenant ou clause de mobilité), planification, incitants.</td><td>FO-49</td><td>Confirmé → expert</td></tr>
</table>
<h2>6. Plans de formation par profil</h2>
<h3>Étudiant ou flexi-job</h3>
<p><strong>Format :</strong> Parcours autonome : cinq capsules vidéo, un mini-livret, une check-list de prise de poste et un quiz final.</p>
<table><thead><tr><td><strong>Bloc</strong></td><td><strong>Contenu</strong></td><td><strong>Formations</strong></td></tr></thead>
<tr><td>1. Les indispensables</td><td>Accueil du client (sourire, contact)<br>Les bases de la vente</td><td>FO-01</td></tr>
<tr><td>2. Les réflexes commerciaux</td><td>Toujours proposer un complément<br>Poser une question au client</td><td>FO-19</td></tr>
<tr><td>3. Les produits clés</td><td>Les meilleures ventes à connaître<br>Les produits à mettre en avant</td><td>FO-13</td></tr>
<tr><td>4. Le rush</td><td>Être rapide et efficace<br>Prioriser sans perdre en qualité</td><td>FO-14</td></tr>
<tr><td>5. Mise en situation</td><td>Jeux de rôle simples<br>Cas concrets du quotidien</td><td>FO-01</td></tr>
</table>
<h3>Vendeur ou vendeuse</h3>
<p><strong>Format :</strong> Sessions en groupe par boutique, d’un ou deux jours ; le franchisé y participe avec son équipe et assure le relais en boutique.</p>
<table><thead><tr><td><strong>Bloc</strong></td><td><strong>Contenu</strong></td><td><strong>Formations</strong></td></tr></thead>
<tr><td>1. Les bases de la vente</td><td>Les cinq étapes de la vente<br>Posture, attitude, énergie</td><td>FO-01</td></tr>
<tr><td>2. La vente additionnelle</td><td>Proposer systématiquement<br>Des techniques simples et naturelles<br>Augmenter le panier moyen</td><td>FO-19</td></tr>
<tr><td>3. La connaissance des produits</td><td>Savoir présenter les produits<br>Les mettre en valeur (fraîcheur, fabrication)</td><td>FO-13</td></tr>
<tr><td>4. L’expérience client</td><td>L’accueil du client<br>La gestion des files et du rush<br>Créer une expérience agréable</td><td>FO-04, FO-15</td></tr>
<tr><td>5. Les situations difficiles</td><td>Les clients mécontents<br>Le stress et la pression</td><td>FO-18</td></tr>
<tr><td>6. Mise en pratique</td><td>Jeux de rôle<br>Scénarios réels (client pressé, hésitant)</td><td>FO-13, FO-19</td></tr>
</table>
<h3>Gérant (le franchisé)</h3>
<p><strong>Format :</strong> Un ou deux blocs à chaque journée de rencontre trimestrielle du réseau, après un diagnostic individuel ; les six blocs sont couverts en un an environ.</p>
<table><thead><tr><td><strong>Bloc</strong></td><td><strong>Contenu</strong></td><td><strong>Formations</strong></td></tr></thead>
<tr><td>1. Pilotage du business</td><td>Lecture du compte de résultat<br>Suivi quotidien<br>Indicateurs clés</td><td>FO-05</td></tr>
<tr><td>2. Gestion du point de vente</td><td>Organisation de l’équipe<br>Horaires et productivité<br>Standards opérationnels</td><td>FO-24, FO-25</td></tr>
<tr><td>3. Stratégie commerciale</td><td>Structurer l’offre (gamme, formules, marges)<br>Merchandising<br>Mise en avant</td><td>FO-04, FO-20</td></tr>
<tr><td>4. Développement du chiffre d’affaires</td><td>Panier moyen<br>Ventes additionnelles<br>B2B (entreprises, écoles)</td><td>FO-15, FO-19</td></tr>
<tr><td>5. Management et leadership</td><td>Motivation de l’équipe<br>Formation des vendeurs<br>Culture commerciale</td><td>FO-06, FO-29, FO-30</td></tr>
<tr><td>6. Marketing local</td><td>Attirer<br>Fidéliser<br>Être visible localement</td><td>FO-43, FO-45</td></tr>
</table>
<h3>Gérant de plusieurs boutiques</h3>
<p><strong>Format :</strong> Pour le franchisé qui gère deux boutiques ou plus, après le plan Gérant : quatre blocs sur deux jours, puis un accompagnement individuel chaque trimestre.</p>
<table><thead><tr><td><strong>Bloc</strong></td><td><strong>Contenu</strong></td><td><strong>Formations</strong></td></tr></thead>
<tr><td>1. Gouvernance et délégation</td><td>Un manager par boutique, formé et autonome<br>Ce qui est délégué, boutique par boutique<br>Le reporting du manager au franchisé<br>Contrôler sans microgestion</td><td>FO-49</td></tr>
<tr><td>2. Équipes de plusieurs boutiques</td><td>Collaborateurs polyvalents<br>Cadre contractuel de la mobilité<br>Rotations planifiées<br>Absences et congés partagés</td><td>FO-49</td></tr>
<tr><td>3. Finances consolidées</td><td>Compte de résultat consolidé chaque mois<br>Rentabilité par boutique<br>Boutique qui sous-performe : plan d’action<br>Répartition du budget marketing</td><td>FO-50</td></tr>
<tr><td>4. Cas pratique sur ses boutiques</td><td>Tableau de bord consolidé<br>Trois actions à court terme<br>Deux chantiers à long terme</td><td>FO-49, FO-50</td></tr>
</table>
<section data-tfbuddy="formations" data-no="7"><h2>7. Évaluations de validation</h2>
<p>Les évaluations de validation sont enregistrées dans TF Buddy.</p>
</section>
<section data-formation="fiches"><div style="page-break-before:always;break-before:page"></div>
<h2>8. Fiches de validation des blocs</h2>
<p>Niveaux : 1 Débutant · 2 Notions · 3 Base · 4 Confirmé · 5 Expert. Le niveau visé est en gras et souligné ; entourez le niveau atteint. Une compétence sous le niveau visé est reprise.</p>
<table style="margin-top:2mm"><tr><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C"><strong>BLOC 1 · LE RÉSEAU ET LA FRANCHISE</strong></td><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C;text-align:right;width:38%">Pré-ouverture · FO-31, FO-32, FO-35</td></tr></table>
<table><tr><td style="width:32%"><strong>Formateur</strong></td><td>{{ formateur_1 }}, Franchiseur</td></tr><tr><td><strong>Franchisé</strong></td><td>{{ nom }}</td></tr><tr><td><strong>Dates de la formation</strong></td><td>du ……………… au ……………… · durée : ……… heures</td></tr><tr><td><strong>Lieu</strong></td><td>……………………………………</td></tr></table>
<h3>Compétences : niveau atteint</h3>
<table><thead><tr><td><strong>Compétence ou formation</strong></td><td><strong>Phase</strong></td><td><strong>Visé</strong></td><td><strong>Niveau atteint (à entourer)</strong></td><td><strong>Commentaire</strong></td></tr></thead>
<tr><td><strong>Identité et ADN de L’Atelier By</strong></td><td>Pré-ouverture</td><td>Base</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Modèle de franchise et cadre contractuel</strong></td><td>Pré-ouverture</td><td>Base</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Manuel opératoire : lecture intégrale et cas pratiques</strong></td><td>Pré-ouverture</td><td>Base</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
</table>
<h3>Validation du bloc</h3>
<p>Le formateur confirme que le Franchisé a suivi la formation du bloc et note, pour chaque compétence, le niveau atteint. Des photos de la formation sont jointes à la validation dans l’application.</p>
<table style="break-inside:avoid;page-break-inside:avoid"><tr><td style="width:50%;height:26mm;vertical-align:top"><strong>Le formateur</strong><br>{{ formateur_1 }}<br>Date : ………………<br>Signature :</td><td style="height:26mm;vertical-align:top"><strong>Le Franchisé</strong><br>{{ nom }}<br>Date : ………………<br>Signature :</td></tr></table>
<div style="page-break-before:always;break-before:page"></div>
<table style="margin-top:2mm"><tr><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C"><strong>BLOC 2 · EMPLACEMENT ET STRATÉGIE D’OUVERTURE</strong></td><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C;text-align:right;width:38%">Pré-ouverture · FO-33, FO-38</td></tr></table>
<table><tr><td style="width:32%"><strong>Formateur</strong></td><td>{{ formateur_2 }}, Consultant développement</td></tr><tr><td><strong>Franchisé</strong></td><td>{{ nom }}</td></tr><tr><td><strong>Dates de la formation</strong></td><td>du ……………… au ……………… · durée : ……… heures</td></tr><tr><td><strong>Lieu</strong></td><td>……………………………………</td></tr></table>
<h3>Compétences : niveau atteint</h3>
<table><thead><tr><td><strong>Compétence ou formation</strong></td><td><strong>Phase</strong></td><td><strong>Visé</strong></td><td><strong>Niveau atteint (à entourer)</strong></td><td><strong>Commentaire</strong></td></tr></thead>
<tr><td><strong>Étude de marché et emplacement</strong></td><td>Pré-ouverture</td><td>Base</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Stratégie d’ouverture, de J-90 à J</strong></td><td>Pré-ouverture</td><td>Base</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
</table>
<h3>Validation du bloc</h3>
<p>Le formateur confirme que le Franchisé a suivi la formation du bloc et note, pour chaque compétence, le niveau atteint. Des photos de la formation sont jointes à la validation dans l’application.</p>
<table style="break-inside:avoid;page-break-inside:avoid"><tr><td style="width:50%;height:26mm;vertical-align:top"><strong>Le formateur</strong><br>{{ formateur_2 }}<br>Date : ………………<br>Signature :</td><td style="height:26mm;vertical-align:top"><strong>Le Franchisé</strong><br>{{ nom }}<br>Date : ………………<br>Signature :</td></tr></table>
<div style="page-break-before:always;break-before:page"></div>
<table style="margin-top:2mm"><tr><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C"><strong>BLOC 3 · BUSINESS PLAN ET PILOTAGE FINANCIER</strong></td><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C;text-align:right;width:38%">Pré-ouverture · FO-34</td></tr></table>
<table><tr><td style="width:32%"><strong>Formateur</strong></td><td>{{ formateur_3 }}, Consultant finance</td></tr><tr><td><strong>Franchisé</strong></td><td>{{ nom }}</td></tr><tr><td><strong>Dates de la formation</strong></td><td>du ……………… au ……………… · durée : ……… heures</td></tr><tr><td><strong>Lieu</strong></td><td>……………………………………</td></tr></table>
<h3>Compétences : niveau atteint</h3>
<table><thead><tr><td><strong>Compétence ou formation</strong></td><td><strong>Phase</strong></td><td><strong>Visé</strong></td><td><strong>Niveau atteint (à entourer)</strong></td><td><strong>Commentaire</strong></td></tr></thead>
<tr><td><strong>Lecture du tableau de bord</strong></td><td>Pré-ouverture</td><td>Confirmé</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Pilotage de la franchise</strong></td><td>Pré-ouverture</td><td>Expert</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">5</span></td><td style="width:22%"></td></tr>
</table>
<h3>Validation du bloc</h3>
<p>Le formateur confirme que le Franchisé a suivi la formation du bloc et note, pour chaque compétence, le niveau atteint. Des photos de la formation sont jointes à la validation dans l’application.</p>
<table style="break-inside:avoid;page-break-inside:avoid"><tr><td style="width:50%;height:26mm;vertical-align:top"><strong>Le formateur</strong><br>{{ formateur_3 }}<br>Date : ………………<br>Signature :</td><td style="height:26mm;vertical-align:top"><strong>Le Franchisé</strong><br>{{ nom }}<br>Date : ………………<br>Signature :</td></tr></table>
<div style="page-break-before:always;break-before:page"></div>
<table style="margin-top:2mm"><tr><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C"><strong>BLOC 4 · OUTILS NUMÉRIQUES</strong></td><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C;text-align:right;width:38%">Pré-ouverture · FO-36</td></tr></table>
<table><tr><td style="width:32%"><strong>Formateur</strong></td><td>{{ formateur_4 }}, Consultant digital</td></tr><tr><td><strong>Franchisé</strong></td><td>{{ nom }}</td></tr><tr><td><strong>Dates de la formation</strong></td><td>du ……………… au ……………… · durée : ……… heures</td></tr><tr><td><strong>Lieu</strong></td><td>……………………………………</td></tr></table>
<h3>Compétences : niveau atteint</h3>
<table><thead><tr><td><strong>Compétence ou formation</strong></td><td><strong>Phase</strong></td><td><strong>Visé</strong></td><td><strong>Niveau atteint (à entourer)</strong></td><td><strong>Commentaire</strong></td></tr></thead>
<tr><td><strong>Outils numériques : TF Buddy et écosystème informatique</strong></td><td>Pré-ouverture</td><td>Base</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
</table>
<h3>Validation du bloc</h3>
<p>Le formateur confirme que le Franchisé a suivi la formation du bloc et note, pour chaque compétence, le niveau atteint. Des photos de la formation sont jointes à la validation dans l’application.</p>
<table style="break-inside:avoid;page-break-inside:avoid"><tr><td style="width:50%;height:26mm;vertical-align:top"><strong>Le formateur</strong><br>{{ formateur_4 }}<br>Date : ………………<br>Signature :</td><td style="height:26mm;vertical-align:top"><strong>Le Franchisé</strong><br>{{ nom }}<br>Date : ………………<br>Signature :</td></tr></table>
<div style="page-break-before:always;break-before:page"></div>
<table style="margin-top:2mm"><tr><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C"><strong>BLOC 5 · RECRUTEMENT ET ACCUEIL</strong></td><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C;text-align:right;width:38%">Pré-ouverture · FO-29, FO-30</td></tr></table>
<table><tr><td style="width:32%"><strong>Formateur</strong></td><td>{{ formateur_5 }}, Consultant RH</td></tr><tr><td><strong>Franchisé</strong></td><td>{{ nom }}</td></tr><tr><td><strong>Dates de la formation</strong></td><td>du ……………… au ……………… · durée : ……… heures</td></tr><tr><td><strong>Lieu</strong></td><td>……………………………………</td></tr></table>
<h3>Compétences : niveau atteint</h3>
<table><thead><tr><td><strong>Compétence ou formation</strong></td><td><strong>Phase</strong></td><td><strong>Visé</strong></td><td><strong>Niveau atteint (à entourer)</strong></td><td><strong>Commentaire</strong></td></tr></thead>
<tr><td><strong>Recrutement et sourcing</strong></td><td>Pré-ouverture</td><td>Confirmé</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Accueil d’un nouveau collaborateur</strong></td><td>Pré-ouverture</td><td>Confirmé</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
</table>
<h3>Validation du bloc</h3>
<p>Le formateur confirme que le Franchisé a suivi la formation du bloc et note, pour chaque compétence, le niveau atteint. Des photos de la formation sont jointes à la validation dans l’application.</p>
<table style="break-inside:avoid;page-break-inside:avoid"><tr><td style="width:50%;height:26mm;vertical-align:top"><strong>Le formateur</strong><br>{{ formateur_5 }}<br>Date : ………………<br>Signature :</td><td style="height:26mm;vertical-align:top"><strong>Le Franchisé</strong><br>{{ nom }}<br>Date : ………………<br>Signature :</td></tr></table>
<div style="page-break-before:always;break-before:page"></div>
<table style="margin-top:2mm"><tr><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C"><strong>BLOC 6 · HYGIÈNE, SÉCURITÉ, ALLERGÈNES</strong></td><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C;text-align:right;width:38%">Pré-ouverture · FO-02, FO-16</td></tr></table>
<table><tr><td style="width:32%"><strong>Formateur</strong></td><td>{{ formateur_6 }}, Responsable qualité</td></tr><tr><td><strong>Franchisé</strong></td><td>{{ nom }}</td></tr><tr><td><strong>Dates de la formation</strong></td><td>du ……………… au ……………… · durée : ……… heures</td></tr><tr><td><strong>Lieu</strong></td><td>……………………………………</td></tr></table>
<h3>Compétences : niveau atteint</h3>
<table><thead><tr><td><strong>Compétence ou formation</strong></td><td><strong>Phase</strong></td><td><strong>Visé</strong></td><td><strong>Niveau atteint (à entourer)</strong></td><td><strong>Commentaire</strong></td></tr></thead>
<tr><td><strong>HACCP et hygiène</strong></td><td>Pré-ouverture</td><td>Base</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Premier entré, premier sorti et dates limites</strong></td><td>Pré-ouverture</td><td>Confirmé</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Sécurité au travail</strong></td><td>Pré-ouverture</td><td>Base</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Conformité réglementaire</strong></td><td>Pré-ouverture</td><td>Base</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
</table>
<h3>Validation du bloc</h3>
<p>Le formateur confirme que le Franchisé a suivi la formation du bloc et note, pour chaque compétence, le niveau atteint. Des photos de la formation sont jointes à la validation dans l’application.</p>
<table style="break-inside:avoid;page-break-inside:avoid"><tr><td style="width:50%;height:26mm;vertical-align:top"><strong>Le formateur</strong><br>{{ formateur_6 }}<br>Date : ………………<br>Signature :</td><td style="height:26mm;vertical-align:top"><strong>Le Franchisé</strong><br>{{ nom }}<br>Date : ………………<br>Signature :</td></tr></table>
<div style="page-break-before:always;break-before:page"></div>
<table style="margin-top:2mm"><tr><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C"><strong>BLOC 7 · PRODUCTION TECHNIQUE</strong></td><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C;text-align:right;width:38%">Pré-ouverture · FO-03, FO-07, FO-08, FO-09, FO-12, modules du § 2</td></tr></table>
<table><tr><td style="width:32%"><strong>Formateur</strong></td><td>{{ formateur_7 }}, Formateur métier</td></tr><tr><td><strong>Franchisé</strong></td><td>{{ nom }}</td></tr><tr><td><strong>Dates de la formation</strong></td><td>du ……………… au ……………… · durée : ……… heures</td></tr><tr><td><strong>Lieu</strong></td><td>……………………………………</td></tr></table>
<h3>Compétences : niveau atteint</h3>
<table><thead><tr><td><strong>Compétence ou formation</strong></td><td><strong>Phase</strong></td><td><strong>Visé</strong></td><td><strong>Niveau atteint (à entourer)</strong></td><td><strong>Commentaire</strong></td></tr></thead>
<tr><td><strong>Pain et boulangerie technique</strong></td><td>Pré-ouverture</td><td>Confirmé</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Viennoiserie et feuilletage</strong></td><td>Pré-ouverture</td><td>Confirmé</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Pâtisserie technique</strong></td><td>Pré-ouverture</td><td>Confirmé</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Cuisson et gestion du four</strong></td><td>Pré-ouverture</td><td>Confirmé</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Traiteur froid</strong></td><td>Pré-ouverture</td><td>Confirmé</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Traiteur chaud</strong></td><td>Pré-ouverture</td><td>Confirmé</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Extraction de l’espresso</strong></td><td>Pré-ouverture</td><td>Confirmé</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Sandwicherie et formules</strong></td><td>Pré-ouverture</td><td>Confirmé</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Salades et bowls signature</strong></td><td>Pré-ouverture</td><td>Confirmé</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
</table>
<h3>Validation du bloc</h3>
<p>Le formateur confirme que le Franchisé a suivi la formation du bloc et note, pour chaque compétence, le niveau atteint. Des photos de la formation sont jointes à la validation dans l’application.</p>
<table style="break-inside:avoid;page-break-inside:avoid"><tr><td style="width:50%;height:26mm;vertical-align:top"><strong>Le formateur</strong><br>{{ formateur_7 }}<br>Date : ………………<br>Signature :</td><td style="height:26mm;vertical-align:top"><strong>Le Franchisé</strong><br>{{ nom }}<br>Date : ………………<br>Signature :</td></tr></table>
<div style="page-break-before:always;break-before:page"></div>
<table style="margin-top:2mm"><tr><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C"><strong>BLOC 8 · VENTE, CAISSE, VITRINE</strong></td><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C;text-align:right;width:38%">Pré-ouverture · FO-01, FO-14, FO-20</td></tr></table>
<table><tr><td style="width:32%"><strong>Formateur</strong></td><td>{{ formateur_8 }}, Business coach</td></tr><tr><td><strong>Franchisé</strong></td><td>{{ nom }}</td></tr><tr><td><strong>Dates de la formation</strong></td><td>du ……………… au ……………… · durée : ……… heures</td></tr><tr><td><strong>Lieu</strong></td><td>……………………………………</td></tr></table>
<h3>Compétences : niveau atteint</h3>
<table><thead><tr><td><strong>Compétence ou formation</strong></td><td><strong>Phase</strong></td><td><strong>Visé</strong></td><td><strong>Niveau atteint (à entourer)</strong></td><td><strong>Commentaire</strong></td></tr></thead>
<tr><td><strong>Accueil client en moins de 3 secondes</strong></td><td>Pré-ouverture</td><td>Confirmé</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Conseil produit</strong></td><td>Pré-ouverture</td><td>Confirmé</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Vente additionnelle et complémentaire</strong></td><td>Pré-ouverture</td><td>Confirmé</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Encaissement et caisse</strong></td><td>Pré-ouverture</td><td>Confirmé</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Fidélisation et application de fidélité</strong></td><td>Pré-ouverture</td><td>Confirmé</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Vitrine et merchandising visuel</strong></td><td>Pré-ouverture</td><td>Confirmé</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Ouverture de la boutique</strong></td><td>Pré-ouverture</td><td>Base</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Fermeture de la boutique</strong></td><td>Pré-ouverture</td><td>Base</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
</table>
<h3>Validation du bloc</h3>
<p>Le formateur confirme que le Franchisé a suivi la formation du bloc et note, pour chaque compétence, le niveau atteint. Des photos de la formation sont jointes à la validation dans l’application.</p>
<table style="break-inside:avoid;page-break-inside:avoid"><tr><td style="width:50%;height:26mm;vertical-align:top"><strong>Le formateur</strong><br>{{ formateur_8 }}<br>Date : ………………<br>Signature :</td><td style="height:26mm;vertical-align:top"><strong>Le Franchisé</strong><br>{{ nom }}<br>Date : ………………<br>Signature :</td></tr></table>
<div style="page-break-before:always;break-before:page"></div>
<table style="margin-top:2mm"><tr><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C"><strong>BLOC 9 · STAGE PRATIQUE</strong></td><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C;text-align:right;width:38%">Pré-ouverture · FO-37</td></tr></table>
<table><tr><td style="width:32%"><strong>Formateur</strong></td><td>{{ formateur_9 }}, Magasin école du réseau</td></tr><tr><td><strong>Franchisé</strong></td><td>{{ nom }}</td></tr><tr><td><strong>Dates de la formation</strong></td><td>du ……………… au ……………… · durée : ……… heures</td></tr><tr><td><strong>Lieu</strong></td><td>……………………………………</td></tr></table>
<h3>Compétences : niveau atteint</h3>
<table><thead><tr><td><strong>Compétence ou formation</strong></td><td><strong>Phase</strong></td><td><strong>Visé</strong></td><td><strong>Niveau atteint (à entourer)</strong></td><td><strong>Commentaire</strong></td></tr></thead>
<tr><td><strong>Stage pratique dans un magasin école (4 à 6 semaines)</strong></td><td>Pré-ouverture</td><td>Base</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
</table>
<h3>Validation du bloc</h3>
<p>Le formateur confirme que le Franchisé a suivi la formation du bloc et note, pour chaque compétence, le niveau atteint. Des photos de la formation sont jointes à la validation dans l’application.</p>
<table style="break-inside:avoid;page-break-inside:avoid"><tr><td style="width:50%;height:26mm;vertical-align:top"><strong>Le formateur</strong><br>{{ formateur_9 }}<br>Date : ………………<br>Signature :</td><td style="height:26mm;vertical-align:top"><strong>Le Franchisé</strong><br>{{ nom }}<br>Date : ………………<br>Signature :</td></tr></table>
<div style="page-break-before:always;break-before:page"></div>
<table style="margin-top:2mm"><tr><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C"><strong>BLOC 10 · MISE EN ROUTE DE LA BOUTIQUE</strong></td><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C;text-align:right;width:38%">Ouverture · FO-24, FO-27</td></tr></table>
<table><tr><td style="width:32%"><strong>Formateur</strong></td><td>{{ formateur_10 }}, Garant d’ouverture (article 4.5 du Contrat)</td></tr><tr><td><strong>Franchisé</strong></td><td>{{ nom }}</td></tr><tr><td><strong>Dates de la formation</strong></td><td>du ……………… au ……………… · durée : ……… heures</td></tr><tr><td><strong>Lieu</strong></td><td>……………………………………</td></tr></table>
<h3>Compétences : niveau atteint</h3>
<table><thead><tr><td><strong>Compétence ou formation</strong></td><td><strong>Phase</strong></td><td><strong>Visé</strong></td><td><strong>Niveau atteint (à entourer)</strong></td><td><strong>Commentaire</strong></td></tr></thead>
<tr><td><strong>Planification des équipes</strong></td><td>Ouverture</td><td>Confirmé</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Gestion de la casse et des invendus</strong></td><td>Ouverture</td><td>Confirmé</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Inventaire et gestion des stocks</strong></td><td>Ouverture</td><td>Confirmé</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
</table>
<h3>Validation du bloc</h3>
<p>Le formateur confirme que le Franchisé a suivi la formation du bloc et note, pour chaque compétence, le niveau atteint. Des photos de la formation sont jointes à la validation dans l’application.</p>
<table style="break-inside:avoid;page-break-inside:avoid"><tr><td style="width:50%;height:26mm;vertical-align:top"><strong>Le formateur</strong><br>{{ formateur_10 }}<br>Date : ………………<br>Signature :</td><td style="height:26mm;vertical-align:top"><strong>Le Franchisé</strong><br>{{ nom }}<br>Date : ………………<br>Signature :</td></tr></table>
<div style="page-break-before:always;break-before:page"></div>
<table style="margin-top:2mm"><tr><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C"><strong>BLOC 11 · FORMATION CONTINUE</strong></td><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C;text-align:right;width:38%">Continu · FO-06, FO-18, FO-29, FO-43, FO-45, FO-13, FO-19, FO-24, FO-05, FO-41</td></tr></table>
<table><tr><td style="width:32%"><strong>Formateur</strong></td><td>{{ formateur_11 }}, Business coach (avec les consultants RH, marketing et finance)</td></tr><tr><td><strong>Franchisé</strong></td><td>{{ nom }}</td></tr><tr><td><strong>Dates de la formation</strong></td><td>du ……………… au ……………… · durée : ……… heures</td></tr><tr><td><strong>Lieu</strong></td><td>……………………………………</td></tr></table>
<h3>Compétences : niveau atteint</h3>
<table><thead><tr><td><strong>Compétence ou formation</strong></td><td><strong>Phase</strong></td><td><strong>Visé</strong></td><td><strong>Niveau atteint (à entourer)</strong></td><td><strong>Commentaire</strong></td></tr></thead>
<tr><td><strong>Animation d’équipe et RH (franchisé, responsable)</strong></td><td>Continu</td><td>Base</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Gestion des conflits avec les clients</strong></td><td>Continu</td><td>Base</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Recrutement et sourcing</strong></td><td>Continu</td><td>Base</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Communication locale et réseaux sociaux</strong></td><td>Continu</td><td>Base</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Animation commerciale et saisons</strong></td><td>Continu</td><td>Base</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Vente conseil approfondie</strong></td><td>Continu</td><td>Base</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Vente additionnelle et complémentaire</strong></td><td>Continu</td><td>Base</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Planification et gestion des plannings</strong></td><td>Continu</td><td>Base</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Pilotage commercial (franchisé, responsable)</strong></td><td>Continu</td><td>Base</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
<tr><td><strong>Gestion financière avancée</strong></td><td>Continu</td><td>Base</td><td style="white-space:nowrap"><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">1</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">2</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;font-weight:bold;text-decoration:underline">3</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">4</span><span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm;color:#5A5A5F">5</span></td><td style="width:22%"></td></tr>
</table>
<h3>Validation du bloc</h3>
<p>Le formateur confirme que le Franchisé a suivi la formation du bloc et note, pour chaque compétence, le niveau atteint. Des photos de la formation sont jointes à la validation dans l’application.</p>
<table style="break-inside:avoid;page-break-inside:avoid"><tr><td style="width:50%;height:26mm;vertical-align:top"><strong>Le formateur</strong><br>{{ formateur_11 }}<br>Date : ………………<br>Signature :</td><td style="height:26mm;vertical-align:top"><strong>Le Franchisé</strong><br>{{ nom }}<br>Date : ………………<br>Signature :</td></tr></table>
</section>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Franchisé</th></tr><tr><td></td><td></td></tr></table></div>
DIPHTML,
    ],
    [
        'code' => 'contrat-associe',
        'n' => 0,
        'nom' => 'Contrat d’associé',
        'type' => 'contrat',
        'seul' => true,
        'etape2' => 'signature',
        'desc' => 'Engagement personnel de l’Associé envers le Franchiseur (solidarité, implication, contrôle, confidentialité, non-concurrence). Généré avec le contrat, à l’étape Signature.',
        'vars' => [['key' => 'franchise_statut', 'label' => 'Société du franchisé', 'source' => 'manual', 'required' => true, 'defaultValue' => 'en formation'], ['key' => 'franchise_denomination', 'label' => 'Société du franchisé — dénomination', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'franchise_forme', 'label' => 'Société du franchisé — forme', 'source' => 'manual', 'required' => false, 'defaultValue' => 'société à responsabilité limitée'], ['key' => 'franchise_bce', 'label' => 'Société du franchisé — n° BCE', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'franchise_siege', 'label' => 'Société du franchisé — siège social', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'franchise_representant', 'label' => 'Société du franchisé — représentant et qualité (ex. Monsieur Jean Dupont, en sa qualité de gérant)', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'associe', 'label' => 'Associé — civilité, prénom et nom (en général le candidat)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'naissance', 'label' => 'Date et lieu de naissance (ex. né le 2 octobre 1992 à Namur)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'nationalite', 'label' => 'Nationalité', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'adresse_domicile', 'label' => 'Adresse du domicile', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'situation_matrimoniale', 'label' => 'Situation matrimoniale', 'source' => 'manual', 'required' => false, 'defaultValue' => '[situation matrimoniale]'], ['key' => 'associe_parts', 'label' => 'Parts de l’Associé, art. 22', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-] actions du Franchisé, numérotées de [-] à [-], d’une valeur nominale de [-] euros chacune, représentant [-] % ([-] pour cent)'], ['key' => 'pdv_adresse', 'label' => 'Point de vente — adresse, art. 23', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'date_contrat', 'label' => 'Date du contrat', 'source' => 'system.today', 'required' => true, 'defaultValue' => ''], ['key' => 'date_signature_dip', 'label' => 'Date de signature du DIP (art. II.2.2 et 28)', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'dip_numero', 'label' => 'Numéro du DIP (ex. DIP-2026-1031-JD)', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]']],
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<p style="text-align:center"><strong>CONTRAT D’ASSOCIÉ</strong></p>
<p style="text-align:center">Engagement personnel de l’Associé — réseau L’ATELIER BY</p>
<p style="text-align:center"><strong>{{ date_contrat }}</strong></p>
<p class="dip-intro"><strong>ENTRE</strong></p>
<p>Monsieur Sam Verheyden, représentant la srl ASIMA,</p>
<p><em>Ci-après dénommée le « </em><strong><em>Franchiseur</em></strong><em> » ou « </em><strong><em>L’Atelier by </em></strong><em>»</em></p>
<p class="dip-intro"><strong>ET</strong></p>
<p>{{ associe }}, {{ naissance }}, de nationalité {{ nationalite }}, demeurant {{ adresse_domicile }}, {{ situation_matrimoniale }},</p>
<p><em>Ci-après dénommé « </em><strong><em>l’Associé</em></strong><em> »,</em></p>
<p class="dip-intro"><strong>EN PRÉSENCE DE</strong></p>
<section data-si="franchise_statut=constituée"><p>la société {{ franchise_denomination }}, {{ franchise_forme }}, immatriculée à la Banque Carrefour des Entreprises sous le numéro {{ franchise_bce }}, dont le siège social est sis {{ franchise_siege }}, représentée par {{ franchise_representant }},<strong> le Franchisé</strong>,</p></section>
<section data-si="franchise_statut=en formation"><p>{{ associe }}, agissant au nom et pour le compte de la société {{ franchise_denomination }} en formation,<strong> le Franchisé</strong>,</p></section>
<p>qui intervient au présent contrat pour en prendre acte.</p>
<p style="text-align:center">***</p>
<h2>PRÉAMBULE</h2>
<p>Le Franchiseur et le Franchisé concluent ce jour un contrat de franchise L’ATELIER BY (le « Contrat ») pour l’exploitation du Point de Vente situé {{ pdv_adresse }}.</p>
<p>Le Contrat a été conclu en considération de la personne de l’Associé (article 10 du Contrat), qui détient {{ associe_parts }} du capital social et des droits de vote du Franchisé (article 22 du Contrat) et dont les qualités personnelles ont déterminé le Franchiseur.</p>
<p>Le présent contrat précise les engagements que l’Associé prend personnellement envers le Franchiseur. Il complète le Contrat et ne le remplace pas. Les termes qui commencent par une majuscule ont le sens que leur donne le Contrat.</p>
<h3>1 OBJET</h3>
<p>L’Associé s’engage personnellement envers le Franchiseur, aux côtés du Franchisé, dans les termes du présent contrat et du Contrat.</p>
<h3>2 DÉCLARATIONS DE L’ASSOCIÉ</h3>
<p class="dip-intro">L’Associé déclare :</p>
<ul>
<li>avoir reçu le Document d’Information Précontractuelle n° {{ dip_numero }} et ses annexes le {{ date_signature_dip }}, un mois au moins avant la signature du Contrat et du présent contrat (article X.27 du Code de droit économique) ;</li>
<li>détenir {{ associe_parts }} du capital social et des droits de vote du Franchisé, et en être le dirigeant tant en droit qu’en fait ;</li>
<li>que l’apport personnel déclaré dans l’annexe 15 « Déclaration d’apport personnel » du Contrat est exact ;</li>
<li>n’être lié par aucun engagement de non-concurrence ou d’exclusivité qui l’empêcherait d’exécuter le Contrat.</li>
</ul>
<h3>3 SOLIDARITÉ</h3>
<p>L’Associé est tenu solidairement avec le Franchisé de l’exécution de toutes les obligations du Contrat (article 21 du Contrat). Le Franchiseur peut en réclamer l’exécution à l’un ou à l’autre.</p>
<h3>4 IMPLICATION PERSONNELLE</h3>
<p>L’Associé assure personnellement la direction effective du Point de Vente. Il suit la formation initiale prévue à l’article 4.1.1 du Contrat et veille à ce que le personnel du Point de Vente applique le Savoir-Faire. Il n’exerce aucune autre activité professionnelle qui l’empêcherait de se consacrer à l’exploitation du Point de Vente sans l’accord écrit du Franchiseur.</p>
<h3>5 MAINTIEN DU CONTRÔLE DU FRANCHISÉ</h3>
<p>Pendant toute la durée du Contrat, l’Associé ne cède, ne donne, n’apporte ni ne nantit tout ou partie de ses droits sociaux dans le Franchisé, et ne consent aucune opération qui lui ferait perdre le contrôle du Franchisé, sans l’agrément préalable du Franchiseur, selon la procédure des articles 10 et 11 du Contrat.</p>
<h3>6 CONFIDENTIALITÉ</h3>
<p>L’Associé est personnellement tenu de l’obligation de confidentialité prévue à l’article 14 du Contrat, pendant la durée du Contrat et après sa cessation, dans les conditions qui y sont prévues.</p>
<h3>7 NON-CONCURRENCE ET NON-RÉAFFILIATION</h3>
<p>L’Associé est personnellement tenu des engagements de non-concurrence pendant la durée du Contrat et de non-réaffiliation après sa cessation prévus à l’article 13 du Contrat, dans les conditions, la durée et le périmètre qui y sont fixés, qu’il agisse seul, par une société qu’il contrôle ou par personne interposée.</p>
<h3>8 DURÉE</h3>
<p>Le présent contrat prend effet à la signature du Contrat et dure aussi longtemps que celui-ci. Les articles 6 et 7 continuent de produire leurs effets après la cessation du Contrat, pour la durée prévue par celui-ci.</p>
<h3>9 DONNÉES PERSONNELLES</h3>
<p>Les données personnelles de l’Associé sont traitées dans les conditions de l’article 18 du Contrat.</p>
<h3>10 DROIT APPLICABLE – COMPÉTENCE</h3>
<p>Le présent contrat est soumis au droit belge. Tout litige relatif au présent contrat relève des juridictions désignées à l’article 19 du Contrat.</p>
<p>Fait à ………………………, le {{ date_contrat }}, en trois exemplaires originaux, chaque partie reconnaissant avoir reçu le sien.</p>
<table><thead><tr><td><strong>Le Franchiseur</strong></td><td><strong>L’Associé</strong></td><td><strong>Le Franchisé (intervenant)</strong></td></tr></thead><tr><td><br><br><br></td><td><br><br><br></td><td><br><br><br></td></tr></table>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>L’Associé</th><th>Le Franchisé</th></tr><tr><td></td><td></td><td></td></tr></table></div>
DIPHTML,
    ],
    [
        'code' => 'convention-pret',
        'n' => 0,
        'nom' => 'Convention de prêt avec garantie',
        'type' => 'contrat',
        'seul' => true,
        'etape2' => 'signature',
        'facultatif' => true,
        'desc' => 'Prêt à la société du franchisé (montant, objet, taux), garanti par la conversion en actions des actionnaires signataires ; annexes : contrat de franchise, échéancier, mandat de prélèvement, pacte d’actionnaires. À générer si nécessaire, à l’étape Signature.',
        'vars' => [['key' => 'pret_date', 'label' => 'Convention de prêt : date', 'source' => 'system.today', 'required' => true, 'defaultValue' => ''], ['key' => 'preteur_texte', 'label' => 'Convention de prêt : le Prêteur (nom, adresse ou siège, n° BCE ; un par ligne s’ils sont plusieurs)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'franchise_denomination', 'label' => 'Société du franchisé — dénomination', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'franchise_forme', 'label' => 'Société du franchisé — forme', 'source' => 'manual', 'required' => false, 'defaultValue' => 'société à responsabilité limitée'], ['key' => 'franchise_bce', 'label' => 'Société du franchisé — n° BCE', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'franchise_siege', 'label' => 'Société du franchisé — siège social', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'date_contrat', 'label' => 'Date du contrat de franchise', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'pret_actions_franchiseur', 'label' => 'Convention de prêt : actions de la Société détenues par le Franchiseur', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'pret_objet', 'label' => 'Convention de prêt : ce que le prêt finance (ex. l’aménagement du Point de Vente)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'pret_montant', 'label' => 'Convention de prêt : montant, en lettres et en chiffres (ex. quarante mille euros (40.000 EUR))', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'pret_taux', 'label' => 'Convention de prêt : taux d’intérêt annuel', 'source' => 'manual', 'required' => false, 'defaultValue' => '4,5 %'], ['key' => 'pret_actionnaires', 'label' => 'Convention de prêt : actionnaires dont les actions garantissent le prêt (art. 3)', 'source' => 'manual', 'required' => true, 'defaultValue' => '']],
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<p style="text-align:center"><strong>CONVENTION DE PRÊT AVEC GARANTIE</strong></p>
<p style="text-align:center"><strong>{{ pret_date }}</strong></p>
<p class="dip-intro"><strong>ENTRE</strong></p>
<p style="white-space:pre-line">{{ preteur_texte }}</p>
<p><em>Ci-après dénommé(s) le « </em><strong><em>Prêteur</em></strong><em> »,</em></p>
<p>D’UNE PART,</p>
<p class="dip-intro"><strong>ET</strong></p>
<p>La {{ franchise_forme }} {{ franchise_denomination }}, dont le siège est établi à {{ franchise_siege }} et inscrite à la Banque-Carrefour des Entreprises sous le numéro {{ franchise_bce }},</p>
<p><em>Ci-après dénommée la « </em><strong><em>Société</em></strong><em> »,</em></p>
<p>D’AUTRE PART.</p>
<p>Le Prêteur et la Société sont ci-après dénommés ensemble les « Parties » ou individuellement une « Partie ».</p>
<p class="dip-intro"><strong>IL A ÉTÉ PRÉALABLEMENT EXPOSÉ CE QUI SUIT :</strong></p>
<p>(A) La Société a signé le {{ date_contrat }} un contrat de franchise avec la srl ASIMA, franchiseur du réseau « L’ATELIER BY » (le « Franchiseur »), repris en Annexe 1, aux termes duquel la Société exploite, en qualité de franchisé, un magasin distribuant des produits de boulangerie, pâtisserie et traiteur.</p>
<p>(B) Le Franchiseur détient {{ pret_actions_franchiseur }} actions de la Société.</p>
<p>(C) Afin d’accompagner la Société et en vue de financer {{ pret_objet }}, le Prêteur s’engage à mettre à disposition de la Société, à titre de prêt, la somme globale de {{ pret_montant }}.</p>
<p class="dip-intro"><strong>CECI EXPOSÉ, IL A ÉTÉ CONVENU CE QUI SUIT :</strong></p>
<h3>1 OBJET : PRÊT</h3>
<p>Le Prêteur prête à la Société, qui accepte, une somme de {{ pret_montant }} destinée à couvrir {{ pret_objet }} dans le cadre de la mise sur pied de la franchise, conformément à la convention reprise en Annexe 1 (le « Prêt »).</p>
<h3>2 MODALITÉS DE REMBOURSEMENT DU PRÊT</h3>
<p>Le Prêt consenti à la Société portera intérêt au taux annuel de {{ pret_taux }}. En cas de remboursement en cours d’année, les intérêts seront calculés au prorata temporis de la période écoulée.</p>
<p>Les intérêts seront payés conformément à l’échéancier repris en Annexe 2 et par prélèvement automatique dont l’autorisation figure en Annexe 3.</p>
<p>Pour le cas où le Prêteur ne demanderait pas leur paiement, ces intérêts seront portés au crédit du montant en principal dû et porteront eux-mêmes intérêt au taux ci-dessus défini.</p>
<h3>3 GARANTIE</h3>
<p class="dip-intro">Le Prêteur, avec faculté de substitution, aura la faculté de convertir les montants restant dus en actions de la Société détenues par les actionnaires suivants : {{ pret_actionnaires }}, signataires de la présente convention de prêt :</p>
<ul>
<li>en cas d’inexécution de ses obligations par la Société ;</li>
<li>en cas de faillite ou de mise en liquidation de la Société.</li>
</ul>
<p>Les modalités de cette conversion sont précisées dans le pacte d’actionnaires de la Société repris en Annexe 4. En cas de conversion, le Prêt dont il est question dans la présente convention sera considéré comme remboursé.</p>
<h3>4 REMBOURSEMENT ANTICIPÉ</h3>
<p class="dip-intro">4.1 Le Prêt sera toutefois exigible et sera remboursé par anticipation par la Société en cas de survenance de l’un des événements suivants avant la date d’échéance reprise en Annexe 2 :</p>
<p>(a) la cession de tout ou partie des liens contractuels de la Société avec le Prêteur, à l’initiative de la Société ou du Prêteur ;</p>
<p>(b) la cession totale par le Prêteur de sa participation dans la Société ;</p>
<p>(c) la cession du contrôle de la Société à un tiers ;</p>
<p>(d) l’entrée d’un nouvel associé dans le capital de la Société.</p>
<p>4.2 Le Prêt pourra par ailleurs, à tout moment, faire l’objet d’un remboursement anticipé total ou partiel à l’initiative de la Société. Aucune indemnité de remboursement anticipé ne sera due.</p>
<h3>5 LOI APPLICABLE ET COMPÉTENCE</h3>
<p>5.1 La présente convention est exclusivement régie par le droit belge et sera interprétée conformément à ce dernier.</p>
<p>5.2 Tout litige auquel la présente convention pourrait donner lieu, et notamment pour sa validité, sa formation, sa conclusion, son interprétation ou son exécution, sera exclusivement soumis à la compétence des tribunaux de l’arrondissement du siège social de la Société.</p>
<p>Fait à ………………………, le {{ pret_date }}, en autant d’exemplaires originaux que de Parties, chacune reconnaissant avoir reçu le sien.</p>
<table><thead><tr><td style="width:33%"><strong>Le Prêteur</strong></td><td style="width:33%"><strong>La Société</strong><br>{{ franchise_denomination }}</td><td><strong>Les actionnaires visés à l’article 3</strong></td></tr></thead><tr><td><br><br><br>Nom :<br>Titre / qualité :</td><td><br><br><br>Nom :<br>Titre / qualité :</td><td><br><br><br>Nom :<br>Titre / qualité :</td></tr></table>
<h3>ANNEXES</h3>
<p>Annexe 1 : Contrat de franchise</p>
<p>Annexe 2 : Échéancier de remboursement</p>
<p>Annexe 3 : Mandat de prélèvement</p>
<p>Annexe 4 : Pacte d’actionnaires de la Société</p>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Prêteur</th><th>La Société</th></tr><tr><td></td><td></td></tr></table></div>
DIPHTML,
    ],
    [
        'code' => 'pacte-actionnaires',
        'n' => 0,
        'nom' => 'Pacte d’actionnaires',
        'type' => 'contrat',
        'seul' => true,
        'etape2' => 'signature',
        'facultatif' => true,
        'desc' => 'Pacte entre ASIMA (Actionnaire Franchiseur) et l’Actionnaire Franchisé, en présence de la société du franchisé et, s’il y a une convention de prêt, du Prêteur : information financière, accord sur les décisions importantes, promesse de vente des actions, agrément et préemption ; annexe 2 = acte d’adhésion. À générer si nécessaire, à l’étape Signature.',
        'vars' => [['key' => 'pacte_date', 'label' => 'Pacte d’actionnaires : date', 'source' => 'system.today', 'required' => true, 'defaultValue' => ''], ['key' => 'franchiseur_siege', 'label' => 'Franchiseur ASIMA : siège social', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'franchiseur_bce', 'label' => 'Franchiseur ASIMA : n° BCE', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'franchiseur_representant', 'label' => 'Franchiseur ASIMA : représentant et qualité (ex. Monsieur Sam Verheyden, en sa qualité de gérant)', 'source' => 'manual', 'required' => true, 'defaultValue' => 'Monsieur Sam Verheyden'], ['key' => 'associe', 'label' => 'Associé — civilité, prénom et nom (en général le candidat)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'adresse_domicile', 'label' => 'Adresse du domicile', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'franchise_denomination', 'label' => 'Société du franchisé — dénomination', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'franchise_forme', 'label' => 'Société du franchisé — forme', 'source' => 'manual', 'required' => false, 'defaultValue' => 'société à responsabilité limitée'], ['key' => 'franchise_bce', 'label' => 'Société du franchisé — n° BCE', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'franchise_siege', 'label' => 'Société du franchisé — siège social', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'franchise_representant', 'label' => 'Société du franchisé — représentant et qualité (ex. Monsieur Jean Dupont, en sa qualité de gérant)', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'date_contrat', 'label' => 'Date du contrat de franchise', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'pacte_actions_franchise', 'label' => 'Pacte d’actionnaires : nombre d’actions de l’Actionnaire Franchisé', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'pret_actions_franchiseur', 'label' => 'Pacte d’actionnaires : nombre d’actions de l’Actionnaire Franchiseur', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'pacte_part_franchise', 'label' => 'Pacte d’actionnaires : part de l’Actionnaire Franchisé dans le capital', 'source' => 'manual', 'required' => false, 'defaultValue' => '95 %'], ['key' => 'pacte_part_franchiseur', 'label' => 'Pacte d’actionnaires : part de l’Actionnaire Franchiseur dans le capital', 'source' => 'manual', 'required' => false, 'defaultValue' => '5 %'], ['key' => 'pacte_seuil_impaye', 'label' => 'Pacte d’actionnaires : impayé qui ouvre l’information et la promesse de vente (art. 4.1 et 6.1.1)', 'source' => 'manual', 'required' => false, 'defaultValue' => '10.000,00 euros'], ['key' => 'pacte_multiple_ebe', 'label' => 'Pacte d’actionnaires : multiple de l’EBE pour valoriser les actions (art. 6.3.1)', 'source' => 'manual', 'required' => false, 'defaultValue' => '4,5'], ['key' => 'pacte_duree', 'label' => 'Pacte d’actionnaires : durée initiale, en années (la même que le contrat de franchise)', 'source' => 'manual', 'required' => false, 'defaultValue' => 'neuf (9)'], ['key' => 'preteur_texte', 'label' => 'Convention de prêt : le Prêteur (nom, adresse ou siège, n° BCE ; un par ligne s’ils sont plusieurs)', 'source' => 'manual', 'required' => false, 'defaultValue' => ''], ['key' => 'pacte_pret', 'label' => 'Pacte d’actionnaires : une convention de prêt l’accompagne (annexe 3)', 'source' => 'manual', 'required' => true, 'defaultValue' => 'oui']],
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<p style="text-align:center"><strong>PACTE D’ACTIONNAIRES</strong></p>
<p style="text-align:center"><strong>{{ pacte_date }}</strong></p>
<p class="dip-intro"><strong>ENTRE</strong></p>
<p>(1) La société à responsabilité limitée ASIMA, dont le siège est établi à {{ franchiseur_siege }} et inscrite à la Banque-Carrefour des Entreprises sous le numéro {{ franchiseur_bce }}, représentée par {{ franchiseur_representant }} ;</p>
<p><em>Ci-après dénommée « </em><strong><em>ASIMA</em></strong><em> » ou l’« </em><strong><em>Actionnaire Franchiseur</em></strong><em> » ;</em></p>
<p class="dip-intro"><strong>ET</strong></p>
<p>(2) {{ associe }}, demeurant {{ adresse_domicile }} ;</p>
<p><em>Ci-après dénommé(e) l’« </em><strong><em>Actionnaire Franchisé</em></strong><em> » ;</em></p>
<p class="dip-intro"><strong>EN PRÉSENCE DE</strong></p>
<p>(3) La {{ franchise_forme }} {{ franchise_denomination }}, dont le siège est établi à {{ franchise_siege }} et inscrite à la Banque-Carrefour des Entreprises sous le numéro {{ franchise_bce }}, représentée par {{ franchise_representant }} ;</p>
<p><em>Ci-après dénommée la « </em><strong><em>Société</em></strong><em> » ;</em></p>
<section data-si="pacte_pret=oui">
<p class="dip-intro"><strong>ET EN PRÉSENCE DE</strong></p>
<p style="white-space:pre-line">(4) {{ preteur_texte }}</p>
<p><em>Ci-après dénommé(e) le « </em><strong><em>Prêteur</em></strong><em> » ;</em></p>
<p>Les Parties sub (1) à (4) sont dénommées conjointement les « Parties » et séparément une « Partie ».</p>
</section>
<section data-si="pacte_pret=non"><p>Les Parties sub (1) à (3) sont dénommées conjointement les « Parties » et séparément une « Partie ».</p></section>
<p class="dip-intro"><strong>IL A ÉTÉ PRÉALABLEMENT EXPOSÉ CE QUI SUIT :</strong></p>
<p>(A) En date du {{ date_contrat }}, la Société et l’Actionnaire Franchiseur ont conclu un contrat de franchise portant sur l’exploitation d’un point de vente sous l’enseigne « L’ATELIER BY » (ci-après, le « Contrat de franchise »), repris en Annexe 1.</p>
<p class="dip-intro">(B) {{ associe }} et ASIMA sont actionnaires de la Société au jour de la signature du présent pacte (ci-après, le « Pacte ») selon la répartition suivante :</p>
<ul>
<li>{{ associe }} détient {{ pacte_actions_franchise }} actions ;</li>
<li>ASIMA détient {{ pret_actions_franchiseur }} actions.</li>
</ul>
<p>(C) La participation minoritaire de l’Actionnaire Franchiseur au sein de la Société a pour objectif de permettre à l’Actionnaire Franchiseur de réagir avec rapidité et efficacité afin de ne pas rester spectateur d’une situation financière dégradée et/ou risquée de la Société dans l’exploitation de la franchise.</p>
<p>(D) Ainsi, dans la perspective de préserver la stabilité de la Société ainsi que la pérennité de l’exploitation du point de vente par cette dernière sous l’enseigne « L’ATELIER BY » (ci-après, le « Point de vente »), les Parties souhaitent établir un actionnariat stable de la Société et la gestion de cette dernière par les accords et engagements définis dans le Pacte. Les Parties reconnaissent et conviennent que les accords repris dans le Pacte sont également pris dans l’intérêt de la Société.</p>
<p>(E) La Société est partie au Pacte afin qu’il lui soit opposable et qu’elle soit en mesure de le respecter dans les cas où il lui serait applicable.</p>
<p class="dip-intro"><strong>CECI EXPOSÉ, IL A ÉTÉ CONVENU CE QUI SUIT :</strong></p>
<h2>TITRE I : DISPOSITIONS GÉNÉRALES</h2>
<h3>ARTICLE 1 : OBJET</h3>
<p class="dip-intro">1.1 Afin d’atteindre l’objectif exposé aux points (C) et (D) du Préambule, les Parties conviennent de la mise en place d’un système fonctionnant autour des trois axes suivants :</p>
<p>(a) l’Actionnaire Franchiseur bénéficiera d’une information préalable quant aux éléments financiers de la Société ainsi qu’aux éléments susceptibles d’affecter sa pérennité ou celle de l’exploitation du Point de vente (voyez l’article 4) ;</p>
<p>(b) l’Actionnaire Franchiseur devra donner son accord sur les décisions importantes pour la Société en ce qu’elles présentent un caractère stratégique ou sont susceptibles d’avoir une incidence sur la continuité ou la viabilité économique de la Société et/ou du Point de vente (voyez l’article 5) ;</p>
<p>(c) l’Actionnaire Franchiseur bénéficiera d’une promesse de vente des Actions de l’Actionnaire Franchisé en cas de difficultés financières conséquentes de la Société (voyez l’article 6).</p>
<p>1.2 En sus de ce qui précède, les Parties conviennent de régir par le Pacte leur collaboration dans le cadre de la gouvernance et de la gestion de la Société.</p>
<h3>ARTICLE 2 : DÉFINITIONS ET INTERPRÉTATION</h3>
<h4>2.1 Définitions</h4>
<table>
<tr><td style="width:32%"><strong>« Acte d’adhésion »</strong></td><td>signifie le modèle de l’acte dans la forme fixée dans l’Annexe 2 ;</td></tr>
<tr><td><strong>« Actions »</strong></td><td>signifie toutes les actions émises par la Société que les Actionnaires possèdent ou posséderaient ultérieurement ainsi que toutes celles qui seraient issues desdites actions ou leur seraient substituées par suite d’opérations de toute nature (division, transformation, apport, fusion, apport partiel d’actifs, etc.) ;</td></tr>
<tr><td><strong>« Actionnaire »</strong></td><td>désigne toute personne physique ou morale détenant une ou des Action(s) et signataire du Pacte ou qui viendrait à y adhérer ultérieurement ;</td></tr>
<tr><td><strong>« Administrateur(s) »</strong></td><td>désigne un ou plusieurs membre(s) du conseil d’administration ;</td></tr>
<tr><td><strong>« Annexes »</strong></td><td>signifie les annexes au Pacte ;</td></tr>
<tr><td><strong>« Cession »</strong></td><td>signifie toute opération ayant pour objet ou conséquence, directe ou indirecte, le transfert de la propriété ou du bénéfice économique d’une ou plusieurs Action(s) ou de tout autre droit lié à une ou plusieurs Action(s) (tel que le droit de vote ou le droit au dividende), toute forme de démembrement de la propriété d’une ou plusieurs Action(s), à titre onéreux ou à titre gratuit, entre vifs ou à cause de mort, que ce soit, sans que cette liste ne soit limitative, par voie de vente, donation, succession, échange, certification, apport, apport d’universalité, apport de branche d’activité, fusion, scission ou toute autre forme de transmission universelle ; le verbe « céder » sera interprété en conséquence ;</td></tr>
<tr><td><strong>« Cessionnaire »</strong></td><td>désigne un ou plusieurs bénéficiaires d’une Cession, agissant ou non de concert et préalablement ou non Actionnaire de la Société ;</td></tr>
<tr><td><strong>« Décisions importantes »</strong></td><td>désigne (i) toute décision des Actionnaires susceptible d’entraîner une modification des Statuts, (ii) toute décision relative à la distribution des dividendes, (iii) toute décision relative à la Cession des Actions détenues par la Société dans une société tierce ou à la prise de participation par la Société dans une société tierce et (iv) toute décision relative à la création de filiale par la Société, à la mise en location-gérance du fonds de commerce, à la cession du fonds de commerce, à la fusion ou encore à la cessation des activités de la Société ou de ses filiales ;</td></tr>
<tr><td><strong>« Droit de Préemption »</strong></td><td>a la signification visée à l’article 7.3 ;</td></tr>
<tr><td><strong>« Filiale(s) »</strong></td><td>signifie une société et/ou les sociétés dans laquelle ou lesquelles la Société détient un pouvoir de contrôle au sens de l’article 1:16 du Code des sociétés et des associations ;</td></tr>
<tr><td><strong>« Groupe »</strong></td><td>signifie la Société et ses Filiales ;</td></tr>
<tr><td><strong>« Notification de Cession »</strong></td><td>signifie la notification telle que visée à l’article 7.2.3 ;</td></tr>
<tr><td><strong>« Notification du Droit de Préemption »</strong></td><td>a la signification prévue à l’article 7.3.2 ;</td></tr>
<tr><td><strong>« Offrant »</strong></td><td>a la signification prévue à l’article 7.2.1 ;</td></tr>
<tr><td><strong>« Pacte »</strong></td><td>signifie le présent pacte en ce compris ses Annexes ;</td></tr>
<tr><td><strong>« Participation »</strong></td><td>désigne les Actions émises dont chaque Actionnaire est titulaire dans le capital de la Société en proportion du nombre total des Actions émises au moment de l’événement et du calcul du niveau de ladite Participation ;</td></tr>
<tr><td><strong>« Prix de Cession »</strong></td><td>a la signification prévue à l’article 7.2.3 ;</td></tr>
<tr><td><strong>« Société »</strong></td><td>signifie la {{ franchise_forme }} {{ franchise_denomination }} dont le siège est établi à {{ franchise_siege }} et inscrite à la Banque-Carrefour des Entreprises sous le numéro {{ franchise_bce }} ;</td></tr>
<tr><td><strong>« Statuts »</strong></td><td>signifie les statuts de la Société ;</td></tr>
<tr><td><strong>« Tiers »</strong></td><td>désigne toute personne non signataire du Pacte ;</td></tr>
<tr><td><strong>« Titres »</strong></td><td>désigne (i) les Actions, (ii) toutes valeurs mobilières émises par la Société donnant droit, immédiatement ou à terme, à une quotité du capital social ou des droits de vote de la Société, notamment et sans que cette liste soit limitative, par conversion, remboursement, souscription, présentation ou exercice d’un bon, et (iii) tout droit d’attribution, de souscription ou de priorité à ces Actions et valeurs mobilières.</td></tr>
</table>
<p>2.2 Les termes et expressions utilisés au pluriel dans le Pacte auront la même signification, sauf stipulation contraire, que lorsqu’ils sont utilisés au singulier et réciproquement.</p>
<p>2.3 Dans le Pacte, sauf mention contraire, toute référence à un article, sous-article ou annexe doit être considérée comme une référence à un article, sous-article ou annexe du Pacte.</p>
<p>2.4 Les Annexes font partie intégrante du Pacte.</p>
<p>2.5 Les délais visés dans le Pacte se calculent de minuit à minuit. Ils sont calculés depuis le lendemain du jour de l’acte ou de l’événement qui y donne cours. Le jour de l’échéance est compris dans le délai. Lorsque le jour de l’échéance est un samedi, un dimanche ou un jour férié légal en Belgique, celui-ci est reporté au plus prochain jour ouvrable. Tous les délais se calculent en jours calendrier, sauf disposition contraire du Pacte. Les délais établis en mois ou en années se calculent de quantième à veille de quantième.</p>
<p>2.6 Par l’utilisation de l’expression « usera de ses meilleurs efforts » (ou toute expression équivalente ou dérivée de celle-ci) dans le Pacte, les Parties ont l’intention de faire référence au concept de droit belge de l’« obligation de moyen ».</p>
<p>2.7 Par l’utilisation de l’expression « fera en sorte que » ou « veillera à » (ou toute expression équivalente ou dérivée de celle-ci) dans le Pacte, les Parties ont l’intention de faire référence au concept de droit belge du « porte-fort ».</p>
<p>2.8 Les titres des articles et sous-articles ont pour seul objet de faciliter la lecture et la référence à d’autres articles ou sous-articles du Pacte. Ils ne définissent, limitent ou décrivent en aucune manière la portée ou le contenu des articles ou sous-articles auxquels ils se rapportent.</p>
<p>2.9 Les paragraphes en italique sont une reproduction des dispositions des Statuts auxquelles il ne serait pas dérogé par le Pacte.</p>
<h2>TITRE II : ACTIONNARIAT DE LA SOCIÉTÉ</h2>
<h3>ARTICLE 3 : TITULAIRES, FORME ET DROITS ATTACHÉS AUX ACTIONS</h3>
<p>3.1 L’actionnariat de la Société est réparti comme suit à la date du Pacte :</p>
<table><thead><tr><td><strong>Actionnaires</strong></td><td style="width:26%"><strong>Actions</strong></td><td style="width:22%"><strong>Pourcentage</strong></td></tr></thead>
<tr><td>ASIMA</td><td>{{ pret_actions_franchiseur }} actions</td><td>{{ pacte_part_franchiseur }}</td></tr>
<tr><td>{{ associe }}</td><td>{{ pacte_actions_franchise }} actions</td><td>{{ pacte_part_franchise }}</td></tr>
</table>
<p>3.2 Toutes les Actions bénéficient de droits identiques, sous réserve des dispositions du Pacte ou des Statuts.</p>
<h2>TITRE III : SYSTÈME DE GOUVERNANCE ET DE SAUVEGARDE</h2>
<h3>ARTICLE 4 : INFORMATION PRÉALABLE DE L’ACTIONNAIRE FRANCHISEUR SUR LES INFORMATIONS FINANCIÈRES</h3>
<p>4.1 L’Actionnaire Franchisé s’engage et se porte fort de la communication par la Société à l’Actionnaire Franchiseur des informations et des documents décrits ci-après selon les modalités suivantes :</p>
<p><u>(a) Les documents financiers</u></p>
<p>La Société communiquera chaque année, endéans les cent-vingt (120) jours suivant la clôture de l’exercice comptable : un rapport de gestion, les comptes annuels de la Société ainsi que le budget prévisionnel de l’exercice suivant.</p>
<p>En outre, endéans les soixante (60) jours de la fin du premier semestre de l’exercice comptable, la Société communiquera à l’Actionnaire Franchiseur une situation comptable semestrielle de la Société comprenant un bilan et un compte de résultat détaillé. Dans l’hypothèse où cette situation comptable ferait état d’un solde de trésorerie négatif et d’un résultat semestriel négatif, la Société communiquera également un plan de trésorerie prévisionnel du second semestre dudit exercice comptable.</p>
<p><u>(b) Les informations stratégiques</u></p>
<p>La Société communiquera à l’Actionnaire Franchiseur toute information et toute décision qui se rapportent à toute situation ou tout événement majeur susceptible (i) d’avoir un effet significatif défavorable sur la répartition ou la structure de l’actionnariat de la Société, (ii) de créer des pertes significatives pour la Société, (iii) de compromettre l’exécution du Contrat de franchise ou (iv) de mettre en péril l’exploitation du Point de vente.</p>
<p>En particulier, l’Actionnaire Franchiseur devra être informé par la Société de l’utilisation totale de la ligne de découvert autorisée par l’une des banques de la Société lorsque cette utilisation totale s’ajoute à un impayé de la Société supérieur à {{ pacte_seuil_impaye }} (notamment dettes fournisseurs, bailleur, franchiseur, sociales, etc.).</p>
<h3>ARTICLE 5 : NÉCESSITÉ D’ACCORD DE L’ACTIONNAIRE FRANCHISEUR SUR LES DÉCISIONS IMPORTANTES</h3>
<p>5.1 L’Actionnaire Franchisé s’engage à obtenir l’accord de l’Actionnaire Franchiseur en cas de prise de Décisions importantes selon les modalités prévues aux sous-articles 5.2 et suivants.</p>
<p>5.2 Lorsque la prise d’une Décision importante est envisagée, l’Actionnaire Franchisé devra obligatoirement consulter l’Actionnaire Franchiseur au moins quinze (15) jours avant la date de réalisation projetée de l’opération en lui transmettant au préalable l’intégralité des documents nécessaires à l’instruction de la question. La transmission des documents se fait par courrier recommandé avec accusé de réception et par e-mail.</p>
<p>5.3 L’accord de l’Actionnaire Franchiseur sur les Décisions importantes sera communiqué par tous moyens écrits.</p>
<p>5.4 En cas d’absence de réponse de l’Actionnaire Franchiseur endéans les quatorze (14) jours suivant la réception des documents mentionnés à l’article 5.2, l’Actionnaire Franchiseur est présumé avoir donné son accord pour la prise de la Décision importante.</p>
<p>5.5 En tout état de cause, les Parties s’interdisent de demander l’inscription à l’ordre du jour d’une assemblée générale de projets de résolution portant sur des Décisions importantes qui n’auraient pas préalablement recueilli l’autorisation de l’Actionnaire Franchiseur.</p>
<h3>ARTICLE 6 : PROMESSE DE VENTE EN FAVEUR DE L’ACTIONNAIRE FRANCHISEUR (OU OPTION D’ACHAT)</h3>
<h4>6.1 Les hypothèses de mise en œuvre de la promesse de vente</h4>
<p class="dip-intro">6.1.1 L’Actionnaire Franchiseur aura la faculté de mettre en œuvre les dispositions du présent article 6 relatives à la promesse de vente en sa faveur dans les cas suivants :</p>
<p>(a) en cas d’utilisation totale de la ligne de découvert autorisée par l’une des banques de la Société et d’au moins un impayé par la Société d’une dette supérieure à {{ pacte_seuil_impaye }} (notamment dettes fournisseurs, bailleur, franchiseur, fiscales, sociales, etc.) (conditions cumulatives) ;</p>
<p>(b) en cas de cessation de paiements, de faillite, d’insolvabilité de la Société ou si le patrimoine de la Société fait l’objet d’une saisie exécutoire au profit d’un tiers ;</p>
<p class="dip-intro">(c) en cas de cessation du Contrat de franchise pour l’une des raisons suivantes :</p>
<ul>
<li>non-renouvellement du Contrat de franchise ;</li>
<li>résiliation par la Société pour toute cause de résiliation ;</li>
<li>résiliation par l’Actionnaire Franchiseur pour faute de la Société ou de l’Actionnaire Franchisé au Contrat de franchise ;</li>
</ul>
<p>(d) la Société a pris la décision de cesser l’exploitation du Point de vente ;</p>
<p>(e) en cas de cession des Actions entraînant un changement de l’actionnaire majoritaire, en cas de démission ou de révocation de l’Actionnaire Franchisé en sa qualité d’administrateur, et lorsqu’un tiers non agréé par l’Actionnaire Franchiseur ou non signataire du Pacte entre au capital de la Société ;</p>
<section data-si="pacte_pret=oui">
<p>(f) en cas de non-respect de l’obligation de communication visée à l’article 4.1 (communication des éléments financiers), dans un délai de huit (8) jours suivant la mise en demeure, restée sans effet, adressée par lettre recommandée avec avis de réception par l’Actionnaire Franchiseur ;</p>
<p>(g) en cas de non-respect par la Société des modalités et obligations fixées dans la Convention de prêt octroyé par le Prêteur et reprise en Annexe 3.</p>
</section>
<section data-si="pacte_pret=non">
<p>(f) en cas de non-respect de l’obligation de communication visée à l’article 4.1 (communication des éléments financiers), dans un délai de huit (8) jours suivant la mise en demeure, restée sans effet, adressée par lettre recommandée avec avis de réception par l’Actionnaire Franchiseur.</p>
</section>
<h4>6.2 Modalités de mise en œuvre de l’option d’achat par l’Actionnaire Franchiseur</h4>
<p>6.2.1 En cas de réalisation de l’un des cas exposés à l’article 6.1.1, l’Actionnaire Franchisé consent à proposer à vendre la totalité de ses Actions à l’Actionnaire Franchiseur sans que cet engagement vaille obligation pour ce dernier d’acheter lesdites Actions.</p>
<p class="dip-intro">6.2.2 Les modalités sont les suivantes :</p>
<p>(a) L’Actionnaire Franchiseur notifiera sa volonté de lever l’option d’achat portant sur les Actions de l’Actionnaire Franchisé à tout moment pendant une période de douze (12) mois suivant la survenance de l’un des événements listés à l’article 6.1.1.</p>
<p>(b) Si l’Actionnaire Franchiseur lève l’option d’achat, il s’engage inconditionnellement à verser le prix des Actions sous promesse de vente dans les quarante-cinq (45) jours de la notification de la levée et, le cas échéant, le solde de la créance en compte courant à l’Actionnaire Franchisé et ce, par virement bancaire.</p>
<p>(c) L’Actionnaire Franchisé devra alors remettre à l’Actionnaire Franchiseur un ordre de mouvement, valablement établi et dûment signé, concernant l’intégralité de ses Actions de la Société, concomitamment au paiement du prix des Actions sous promesse de vente et, le cas échéant, du prix du solde de la créance en compte courant à l’Actionnaire Franchisé.</p>
<p>(d) Pour le calcul de la valorisation des Actions, le BFR et la Trésorerie nette seront calculés à partir de la dernière situation comptable de la Société dont dispose l’Actionnaire Franchiseur. La moyenne des 3 derniers Excédents Bruts d’Exploitation sera calculée sans tenir compte de la dernière situation comptable intermédiaire de la Société. Dans l’hypothèse où, à la date de la valorisation, la Société n’a pas établi 3 comptes sociaux annuels successifs, il ne sera retenu que des comptes existants pour la détermination de la moyenne de référence.</p>
<p>(e) En cas de défaillance de l’Actionnaire Franchisé dans l’exécution du présent article, le ou les Actionnaires Franchisés donnent mandat d’intérêt commun au représentant légal de la Société de signer en leur nom l’ordre de mouvement pour les Actions sous promesse de vente en exercice de la promesse, à condition que le prix leur soit versé s’ils ont indiqué les références de leur compte bancaire, ou bien consigné à leur bénéfice auprès de la Caisse des Dépôts et Consignations ou sur le compte de tiers (compte qualité) de l’avocat de l’Actionnaire Franchiseur.</p>
<p>(f) En cas de décès d’un Actionnaire Franchisé tenu par la promesse de vente, ses héritiers ou ayants droit, qu’ils soient mineurs ou incapables, seront tenus solidairement et indivisiblement de l’exécution des obligations de la promesse de vente pour le compte de l’Actionnaire Franchisé décédé, l’Actionnaire Franchiseur étant d’ores et déjà dispensé d’effectuer la signification prévue à l’article 877 du Code civil.</p>
<p>6.2.3 L’Actionnaire Franchisé s’engage irrévocablement à céder à l’Actionnaire Franchiseur les Actions sous promesse de vente qu’il détient au sein du capital de la Société et ce, dans les conditions visées au présent article.</p>
<p style="color:#B42318">6.2.4 L’Actionnaire Franchiseur aura la possibilité de payer le prix de vente en transférant toute créance directe ou indirecte qu’il détiendrait sur la Société vers l’Actionnaire Franchisé, qui accepte. Ce montant viendra en déduction du prix de vente et la créance sera considérée comme remboursée à la Société.</p>
<h4>6.3 Prix de vente des Actions sous promesse de vente</h4>
<p class="dip-intro">6.3.1 Le prix de vente des Actions sous promesse de vente à l’Actionnaire Franchiseur (ci-après le « Prix de vente des Actions sous promesse ») sera égal à :</p>
<p style="text-align:center"><strong>N × Valorisation de référence</strong></p>
<p class="dip-intro">où N est la proportion des Actions sous promesse de vente par rapport au nombre total d’Actions :</p>
<p style="text-align:center">N = Nombre d’Actions sous promesse de vente ÷ Nombre d’Actions composant le capital social de la Société</p>
<p class="dip-intro">et où la Valorisation de référence est déterminée par :</p>
<p style="text-align:center">({{ pacte_multiple_ebe }} × moyenne des 3 derniers Excédents Bruts d’Exploitation de la Société) + Besoin en fonds de roulement (BFR) + Trésorerie nette.</p>
<section data-si="pacte_pret=oui"><p>L’Actionnaire Franchiseur aura également la possibilité de payer le prix de vente en transférant la créance que le Prêteur ou l’Actionnaire Franchiseur détient sur la Société en vertu de la Convention de prêt (Annexe 3) vers l’Actionnaire Franchisé, qui accepte, étant précisé qu’en aucun cas le prix de vente ne pourra être inférieur au montant du solde restant dû du prêt octroyé par le Prêteur ou l’Actionnaire Franchiseur à la Société ; l’Actionnaire Franchisé s’engage à rembourser si nécessaire le montant dû à l’Actionnaire Franchiseur ou au Prêteur après compensation entre le solde restant dû du prêt et le prix de vente des Actions. <span style="color:#B42318">Lorsque le Prêteur n’est pas l’Actionnaire Franchiseur, le montant du prêt dont la créance est ainsi transférée sera considéré comme remboursé par la Société à due concurrence.</span></p></section>
<p>Sur demande de l’Actionnaire Franchiseur, la Société a l’obligation de lui communiquer une situation comptable intermédiaire de moins de trois mois, réalisée par un expert-comptable.</p>
<p>À défaut de communication à l’Actionnaire Franchiseur de cette situation dans un délai de quinze (15) jours à la suite de sa demande, l’Actionnaire Franchisé s’engage à régulariser la cession de ses Actions à l’Actionnaire Franchiseur, conformément à l’article 6.2.2. Le montant du Prix de vente sera versé par l’Actionnaire Franchiseur sur un compte rubriqué auprès de tout établissement bancaire acceptant cette mission.</p>
<p style="color:#B42318">Dès communication à l’Actionnaire Franchiseur de la situation demandée, l’Actionnaire Franchiseur actualisera la valorisation du BFR et de la Trésorerie nette. Le montant du Prix de vente sera ainsi recalculé. L’Actionnaire Franchiseur s’engage à verser le Prix de vente au plus tard dans un délai de quarante-cinq (45) jours à compter de la réception de la situation comptable.</p>
<p class="dip-intro">Si, à l’issue d’une durée de quatre (4) mois à compter de la demande de l’Actionnaire Franchiseur, la situation comptable n’a toujours pas été communiquée à l’Actionnaire Franchiseur, les Parties actualiseront le Prix de vente en considérant que la somme du BFR et de la Trésorerie nette représente une valeur négative telle que :</p>
<p style="text-align:center">({{ pacte_multiple_ebe }} × moyenne des 3 derniers Excédents Bruts d’Exploitation) + (BFR + Trésorerie nette) = 0.</p>
<p>L’Actionnaire Franchiseur pourra obtenir de l’établissement bancaire que lui soit versé le Prix de vente.</p>
<p class="dip-l3">6.3.2 Désaccord sur la valorisation des Actions sous promesse de vente</p>
<p>À défaut d’accord sur le calcul des éléments composant la valorisation des Actions sous promesse de vente, l’une quelconque des Parties pourra désigner un expert (ci-après l’« Expert ») chargé d’effectuer le calcul de ces éléments et statuant dans les conditions des articles 962 et suivants du Code judiciaire. L’Expert sera tenu de se conformer à la formule ci-dessus, sa mission consistant à trancher le désaccord des Parties sur le calcul des éléments de la valorisation et non à évaluer le Prix de vente selon des critères économiques différents de ceux de ladite formule.</p>
<p>L’Expert sera désigné d’un commun accord dans un délai de quinze (15) jours ouvrés à compter de la survenance du différend sur la fixation du Prix de vente ou, à défaut de désignation dans ce délai, par le Président du Tribunal de l’entreprise du siège de la Société, statuant en la forme des référés à la requête de la Partie la plus diligente.</p>
<p>Les Parties s’engagent à se conformer à la décision de l’Expert portant sur le Prix de vente. Le coût et les frais liés à la nomination de l’Expert seront répartis à parts égales entre les Parties.</p>
<h2>TITRE IV : TRANSFERT D’ACTIONS</h2>
<h3>ARTICLE 7 : CESSIONS D’ACTIONS</h3>
<h4>7.1 Cession autorisée</h4>
<p>7.1.1 Les Parties conviennent qu’elles pourront procéder de plein droit à la cession de leurs Actions envers une société dont elles détiennent le contrôle au sens du Code des sociétés et des associations, moyennant simple notification aux autres Parties et l’adhésion par la société cessionnaire au présent Pacte.</p>
<p>7.1.2 Cette cession est strictement conditionnée par la conclusion d’un accord préalable entre la société cessionnaire des Actions et les Parties autres que la Partie cédante, aux termes duquel la société cessionnaire sera tenue de revendre ses Actions aux Parties à leur première demande, aux mêmes conditions de prix, dans l’hypothèse où la Partie cédante ne détiendrait plus le contrôle de la société cessionnaire. La Partie cédante s’engage à spontanément et sans délai notifier une telle perte de contrôle aux autres Parties.</p>
<p>7.1.3 Les Parties conviennent qu’elles pourront également procéder de plein droit à la cession de leurs Actions entre Actionnaires.</p>
<h4>7.2 Agrément</h4>
<p>7.2.1 Toute Cession de Titres par un Actionnaire (ci-après, l’« Actionnaire Cédant ») à un tiers (ci-après, l’« Offrant ») est soumise à l’agrément de l’unanimité des Actionnaires.</p>
<p>7.2.2 Les héritiers et légataires qui ne deviendraient pas de plein droit Actionnaires aux termes des Statuts seront tenus de solliciter, selon les mêmes formalités, l’agrément des Actionnaires.</p>
<p class="dip-intro">7.2.3 L’Actionnaire Cédant devra adresser par courrier recommandé, par courrier ordinaire ou par e-mail à l’adresse électronique de la Société une notification (la « Notification de Cession ») contenant les éléments suivants :</p>
<p>(a) le nombre de Titres offerts ;</p>
<p>(b) le nom, le prénom, la profession et l’adresse de l’Offrant ainsi que l’identité des personnes physiques contrôlant en dernier ressort l’Offrant ;</p>
<p>(c) la date de réalisation de la Cession ;</p>
<p>(d) le prix proposé (ci-après le « Prix de Cession ») et une description détaillée de toutes autres conditions financières ;</p>
<p>(e) les liens financiers ou autres, le cas échéant, existant entre l’Actionnaire Cédant et l’Offrant ;</p>
<p>(f) toutes les conditions et modalités de Cession proposées de bonne foi par l’Offrant ;</p>
<p>(g) un engagement ferme et irrévocable de l’Offrant d’adhérer au Pacte en cas de réalisation de la Cession à son profit, dans des termes identiques au modèle d’Acte d’adhésion figurant en Annexe 2.</p>
<p>7.2.4 L’agrément de l’Offrant résulte d’une décision de l’assemblée générale qui devra intervenir dans les quarante-cinq (45) jours de la réception de la Notification de Cession, à l’unanimité des voix. Le conseil d’administration notifie au plus tard dans les cinq (5) jours suivant l’expiration du délai de quarante-cinq (45) jours susvisé la décision de l’assemblée générale de la Société à l’Actionnaire Cédant, par lettre recommandée avec accusé de réception ou lettre remise en main propre.</p>
<p>7.2.5 Si la Cession est agréée, elle est soumise au Droit de Préemption défini à l’article 7.3.</p>
<p>7.2.6 Si la Cession n’est pas agréée, l’Actionnaire Cédant doit, dans un délai de dix (10) jours à compter de la notification du refus d’agrément, indiquer à la Société au moyen d’une lettre recommandée avec accusé de réception ou d’une lettre remise en main propre adressée au conseil d’administration s’il entend renoncer à son projet de Cession. À défaut de renonciation dans le délai susmentionné, l’Actionnaire Cédant est présumé vouloir poursuivre l’opération.</p>
<p>7.2.7 En l’absence de renonciation de l’Actionnaire Cédant, le conseil d’administration est tenu, dans un délai de quatre (4) mois à compter de la notification du refus, de faire acquérir les Actions faisant l’objet de la Cession (les « Actions Offertes ») soit par la Société, soit par les Actionnaires. Cette cession décidée par le conseil d’administration sera soumise à la procédure de Droit de Préemption en faveur des autres Actionnaires telle qu’elle est organisée à l’article 7.3 ci-après.</p>
<p>7.2.8 Si le conseil d’administration n’a pas fait racheter dans le délai de quatre (4) mois précité les Actions faisant l’objet de la Cession par la Société ou par un ou plusieurs Actionnaire(s), l’Actionnaire Cédant pourra procéder à la Cession projetée à condition toutefois que cette Cession intervienne au plus tard dans un délai de vingt (20) jours suivant l’expiration du délai de quatre (4) mois visé ci-dessus. La Cession projetée ne pourra être effectuée qu’aux conditions mentionnées dans la Notification de Cession.</p>
<p>7.2.9 L’Actionnaire Cédant devra en outre informer la Société de la réalisation de la Cession ainsi que des conditions de ladite Cession dans un délai de deux (2) jours à compter de ladite réalisation. À défaut de réalisation de la Cession à l’expiration du délai de vingt (20) jours mentionné ci-avant, comme en cas de modification des conditions mentionnées dans la Notification de Cession, la procédure de Cession exposée au présent article devra être réitérée dans son intégralité, une nouvelle Notification de Cession faisant naître les mêmes droits et obligations qu’un nouveau projet de Cession.</p>
<h4>7.3 Droit de Préemption</h4>
<p>7.3.1 Lorsqu’une Cession est agréée par l’assemblée générale conformément à l’article 7.2 du Pacte, la Notification de Cession réalisée par l’Actionnaire Cédant vaudra offre irrévocable de Cession pendant une période de quarante-cinq (45) jours à compter de la notification de la décision d’agrément de l’Offrant. Un Droit de Préemption est alors ouvert en faveur des autres Actionnaires de la Société.</p>
<p>7.3.2 À ce titre, le conseil d’administration envoie par courriel avec accusé de réception, dans un délai de cinq (5) jours à compter de la notification de l’agrément de la Cession par l’assemblée générale, la Notification de Cession à l’ensemble des Actionnaires et les invite à exercer leur Droit de Préemption (la « Notification du Droit de Préemption ») sur tout ou partie des Actions Offertes. L’exercice du Droit de Préemption se fait par l’envoi d’une lettre recommandée ou d’un courriel avec accusé de réception au conseil d’administration et à l’Actionnaire Cédant (la « Notification de Préemption ») dans un délai de maximum quarante-cinq (45) jours calendrier à compter de l’envoi de la Notification du Droit de Préemption, étant précisé que si tous les Actionnaires notifient leur volonté d’exercer ou de ne pas exercer leur Droit de Préemption avant ce délai de quarante-cinq (45) jours, c’est ce délai plus court qui s’applique. La Notification de Préemption indique le nombre d’Actions que l’Actionnaire exerçant le Droit de Préemption se propose d’acquérir. Après l’expiration de ce délai de quarante-cinq (45) jours calendrier, chaque Actionnaire qui n’aura pas notifié sa volonté d’acquérir les Actions sera présumé avoir renoncé à son Droit de Préemption.</p>
<p>7.3.3 Le ou les Actionnaire(s) ayant exercé leur Droit de Préemption sera(ont) tenu(s) de payer le Prix de Cession dans un délai de quarante-cinq (45) jours, sauf accord conclu directement entre les Actionnaires concernés pour fixer un autre montant. L’Actionnaire Cédant sera tenu, moyennant le paiement du prix, de transférer les Actions à ce ou ces Actionnaire(s).</p>
<p>7.3.4 Le Droit de Préemption ne s’applique que si l’intégralité des Actions Offertes a été souscrite par les Actionnaires ayant exercé leur Droit de Préemption.</p>
<p>7.3.5 Pour l’application du présent article, si plusieurs Actionnaires entendent exercer leur Droit de Préemption sur la totalité des Actions Offertes ou sur un nombre total d’Actions supérieur au nombre d’Actions Offertes, leur Droit de Préemption s’exercera en proportion des Actions qu’ils détiennent dans la Société.</p>
<p>7.3.6 Dans l’hypothèse d’une cession d’Actions dispensée de la procédure d’agrément en vertu des articles 7.1 et 7.2, l’Actionnaire Cédant communiquera au conseil d’administration par lettre recommandée l’ensemble des informations de la Notification de Cession visée à l’article 7.2 de manière à permettre aux autres Actionnaires d’exercer leur Droit de Préemption. Le conseil d’administration transmettra cette Notification de Cession à l’ensemble des Actionnaires dans les cinq (5) jours de sa réception et la procédure de préemption exposée au présent article s’appliquera mutatis mutandis.</p>
<h3>ARTICLE 8 : SÛRETÉ NÉGATIVE</h3>
<p>8.1 Les Actionnaires s’interdisent de gager leurs Titres ou de constituer une quelconque sûreté sur ceux-ci.</p>
<h3>ARTICLE 9 : DISPOSITIONS COMMUNES AUX ARTICLES 7.2 ET 7.3</h3>
<h4>9.1 Cession des Actions</h4>
<p class="dip-intro">9.1.1 Dans le cas où il ne serait pas fait application du Droit de Préemption visé à l’article 7.3, l’Actionnaire désirant céder ses Actions ne pourra y procéder :</p>
<p>(a) qu’au bénéfice du Tiers identifié dans la Notification de Cession ; et</p>
<p>(b) qu’aux prix et conditions indiqués dans la Notification de Cession.</p>
<p>9.1.2 Le défaut de Cession des Actions concernées par la cession envisagée, dans les conditions ci-dessus, dans un délai de nonante (90) jours à compter de la renonciation expresse ou implicite à l’application du Droit de Préemption visé à l’article 7.3, entraînera de plein droit, pour l’Actionnaire désirant céder les Actions concernées par la Cession envisagée, renonciation à la Cession envisagée et obligation de mettre à nouveau en œuvre, le cas échéant, la procédure prévue à l’article 7.2.3.</p>
<h4>9.2 Sanction en cas de non-respect de la procédure d’agrément et du Droit de Préemption</h4>
<p>9.2.1 Toute Cession au profit d’un Tiers qui interviendrait en violation des articles 7.2 et 7.3 sera nulle de plein droit et ne sera dès lors en aucun cas opposable à la Société ou aux Parties. La Société refusera de procéder à la transcription dans le registre des actionnaires de toute cession qui ne serait pas conforme aux dispositions du Pacte.</p>
<h3>ARTICLE 10 : ADHÉSION</h3>
<p>10.1 En cas de Cession d’Actions dans les conditions prévues par le Pacte, le Cédant s’engage à ce que le Tiers cessionnaire accepte expressément et par écrit, préalablement à la Cession envisagée, de se soumettre aux stipulations du Pacte (et ceci, en cas de Cession des Actions, en lieu et place de l’Actionnaire Cédant) selon le modèle repris en Annexe 2. La justification de cette adhésion devra être produite aux autres Parties préalablement à la réalisation de la cession projetée.</p>
<p>10.2 Plus généralement, tout Tiers devenant Actionnaire de la Société, de quelque manière que ce soit, devra préalablement à son entrée dans la Société adhérer au Pacte. Ainsi, aucun apport supplémentaire auprès de la Société au profit de Tiers ou autre émission de Titres de la Société au profit de Tiers ne pourra être réalisé avant que le Tiers considéré ait adhéré au Pacte selon le modèle repris en Annexe 2.</p>
<h2>TITRE V : AUTRES ENGAGEMENTS ET DISPOSITIONS DIVERSES</h2>
<h3>ARTICLE 11 : RELATION AVEC LES STATUTS</h3>
<p>11.1 En cas de contradiction ou de différence entre les dispositions du Pacte et celles des Statuts, les dispositions du Pacte prévaudront entre les Parties.</p>
<p>11.2 Les Parties déclarent avoir pris connaissance du contenu des Statuts de la Société et s’engagent à prendre toutes les mesures utiles, en ce compris de voter à l’assemblée générale, pour amender les Statuts en vue de pouvoir donner plein et entier effet au Pacte dans le cas où une des hypothèses visées se réaliserait.</p>
<h3>ARTICLE 12 : MODIFICATIONS ET RENONCIATIONS</h3>
<p>12.1 Toute modification du Pacte devra intervenir par écrit et de commun accord entre toutes les Parties ou leurs représentants dûment mandatés.</p>
<p>12.2 Le défaut ou le retard de l’une des Parties à se prévaloir d’un droit ou d’un recours découlant du Pacte ne peut en aucun cas être considéré comme constituant une renonciation à ce droit ou recours, ou à tout autre droit ou recours dont elle pourrait se prévaloir en vertu du Pacte.</p>
<p>12.3 Sauf disposition contraire du Pacte, toute renonciation devra être écrite et signée par la Partie ayant renoncé à son droit ou par ses représentants dûment mandatés.</p>
<h3>ARTICLE 13 : NOTIFICATIONS</h3>
<p>13.1 Toute notification relative au Pacte entre Parties sera valablement notifiée aux coordonnées reprises en préambule, à charge des Parties de spontanément notifier leur changement d’adresse aux autres Parties et à la Société.</p>
<p class="dip-intro">13.2 Toute notification sera censée être effective dès sa réception, et sera censée être reçue par l’autre Partie :</p>
<p>(a) au moment de sa réception, en cas de remise en mains propres ou de livraison par courrier express ;</p>
<p>(b) le premier jour ouvrable suivant la date de l’envoi, en cas de notification par courrier recommandé à la poste, si l’expéditeur et le destinataire résident tous deux dans le même pays ; et</p>
<p>(c) le troisième jour ouvrable (dans le pays du destinataire) suivant la date de l’envoi, en cas de notification par courrier recommandé à la poste, si l’expéditeur et le destinataire ne résident pas dans le même pays.</p>
<h3>ARTICLE 14 : DIVISIBILITÉ DES ARTICLES</h3>
<p>14.1 Si l’un des articles du Pacte venait à être déclaré nul ou inopposable, en tout ou en partie, en vertu de toute disposition de droit applicable, un tel article sera réputé non écrit et cette nullité ou inopposabilité n’affectera pas la validité des autres articles du Pacte.</p>
<p>14.2 Chacune des Parties s’efforcera de négocier immédiatement et de bonne foi un article valable en remplacement de celui-ci ayant les effets économiques les plus proches de ceux envisagés par l’article déclaré nul ou inopposable.</p>
<h3>ARTICLE 15 : SUCCESSEURS ET AYANTS CAUSE</h3>
<p>15.1 Le Pacte lie les Parties et la Société ainsi que leurs successeurs et ayants cause respectifs.</p>
<p>15.2 Aucune des Parties ne peut céder ou transmettre, à titre onéreux ou gratuit, tout ou partie de ses droits ou obligations résultant du Pacte à un Tiers, sans l’accord préalable et écrit des autres Parties.</p>
<h3>ARTICLE 16 : CONFIDENTIALITÉ</h3>
<p>16.1 Sous réserve des exceptions légales impératives ou touchant à l’ordre public ou d’une décision ou d’un ordre régulier d’une autorité, chaque Partie s’engage à garder confidentielles toutes les dispositions du Pacte, toutes les négociations menées dans le cadre du Pacte, ainsi que toutes les informations reçues dans le cadre de ces négociations et de l’exécution du Pacte, et s’interdit, en conséquence, de les divulguer à quelque tiers que ce soit sans avoir obtenu au préalable le consentement écrit des autres Parties.</p>
<p>16.2 À cet effet, chaque Partie prendra toutes les dispositions requises, le cas échéant auprès de son personnel ou auprès d’entreprises ou entités auxquelles elle aurait recours, afin de maintenir le caractère confidentiel desdites informations. Chaque Partie s’engage notamment à en limiter la diffusion aux seuls membres de son personnel qui en auront besoin dans l’exercice de leurs fonctions pour l’exécution du Pacte.</p>
<h3>ARTICLE 17 : INTÉGRALITÉ DE L’ACCORD DES PARTIES</h3>
<p>17.1 Le Pacte (ainsi que les documents auxquels il se réfère) remplace et annule tout accord, communication, offre, proposition ou correspondance, verbal ou écrit, échangé ou conclu antérieurement entre les Parties et ayant trait au même objet.</p>
<h3>ARTICLE 18 : ENTRÉE EN VIGUEUR ET DURÉE</h3>
<p>18.1 Le Pacte entre en vigueur à compter de la date du Pacte et est conclu pour une durée initiale de {{ pacte_duree }} années. Le Pacte sera automatiquement renouvelé pour des périodes successives de cinq (5) années sauf notification écrite contraire par l’une des Parties au moins douze (12) mois avant le terme du Pacte. Les Parties seront tenues par les termes du Pacte aussi longtemps qu’elles seront titulaires d’une ou plusieurs Actions.</p>
<h3>ARTICLE 19 : COMMUNICATIONS</h3>
<p>19.1 Aucune communication relative au Pacte ni aux opérations visées par celui-ci ne pourra être faite par une Partie sans l’accord écrit préalable des autres Parties.</p>
<h3>ARTICLE 20 : DROIT APPLICABLE</h3>
<p>20.1 Le Pacte est régi par le droit belge.</p>
<h3>ARTICLE 21 : COURS ET TRIBUNAUX</h3>
<p>21.1 Tous différends découlant du Pacte ou en relation avec celui-ci seront tranchés définitivement par les cours et tribunaux de l’arrondissement judiciaire du Brabant wallon.</p>
<div style="break-inside:avoid;page-break-inside:avoid">
<h3>ANNEXES</h3>
<p>Annexe 1 : Contrat de franchise</p>
<p>Annexe 2 : Acte d’adhésion au Pacte d’actionnaires de la Société</p>
<section data-si="pacte_pret=oui"><p>Annexe 3 : Convention de prêt</p></section>
</div>
<div style="break-inside:avoid;page-break-inside:avoid">
<p>Fait à ………………………, le {{ pacte_date }}, en autant d’exemplaires originaux que de Parties, chacune des Parties reconnaissant avoir reçu son exemplaire pour l’exécuter de bonne foi.</p>
<section data-si="pacte_pret=oui"><table><thead><tr><td style="width:25%"><strong>L’Actionnaire Franchiseur</strong><br>ASIMA</td><td style="width:25%"><strong>L’Actionnaire Franchisé</strong><br>{{ associe }}</td><td style="width:25%"><strong>La Société</strong><br>{{ franchise_denomination }}</td><td><strong>Le Prêteur</strong></td></tr></thead><tr><td><br><br><br>Nom :<br>Titre / qualité :</td><td><br><br><br>Nom :</td><td><br><br><br>Nom :<br>Titre / qualité :</td><td><br><br><br>Nom :<br>Titre / qualité :</td></tr></table></section><section data-si="pacte_pret=non"><table><thead><tr><td style="width:33%"><strong>L’Actionnaire Franchiseur</strong><br>ASIMA</td><td style="width:33%"><strong>L’Actionnaire Franchisé</strong><br>{{ associe }}</td><td><strong>La Société</strong><br>{{ franchise_denomination }}</td></tr></thead><tr><td><br><br><br>Nom :<br>Titre / qualité :</td><td><br><br><br>Nom :</td><td><br><br><br>Nom :<br>Titre / qualité :</td></tr></table></section>
</div>
<h2 style="break-before:page;page-break-before:always">ANNEXE 2 : ACTE D’ADHÉSION AU PACTE D’ACTIONNAIRES DE LA SOCIÉTÉ</h2>
<p style="text-align:center"><strong>ACTE D’ADHÉSION</strong></p>
<p>LE PRÉSENT ACTE est signé le ………………………</p>
<p class="dip-intro"><strong>ENTRE :</strong></p>
<p>(1) ……………………………………………… (le « Nouvel Actionnaire ») ;</p>
<p>(2) ……………………………………………… (l’« Ancien Actionnaire »), et</p>
<p>(3) ……………………………………………… (les « Actionnaires Existants »).</p>
<p class="dip-intro"><strong>ATTENDU QUE :</strong></p>
<p>(A) L’Ancien Actionnaire et les Actionnaires Existants sont parties à un pacte d’actionnaires en date du {{ pacte_date }} (le « Pacte »).</p>
<p>(B) Le Nouvel Actionnaire propose d’acheter ……… actions de la {{ franchise_forme }} {{ franchise_denomination }}, dont le siège social est établi à {{ franchise_siege }} (BCE {{ franchise_bce }}) (la « Société »), à l’Ancien Actionnaire.</p>
<p class="dip-intro"><strong>IL EST CONVENU CE QUI SUIT :</strong></p>
<p>1. Le Nouvel Actionnaire confirme qu’il a reçu une copie du Pacte.</p>
<p>2. Le Nouvel Actionnaire confirme qu’il deviendra titulaire de ……… actions de la Société et s’engage à détenir les actions conformément aux Statuts de la Société et au Pacte.</p>
<p>3. Le Nouvel Actionnaire s’engage envers les Actionnaires Existants à être lié par le Pacte comme si le Nouvel Actionnaire était partie au Pacte et y était nommé en tant qu’actionnaire, et à observer et exécuter toutes les dispositions et obligations du Pacte applicables à un actionnaire ou le liant en vertu du Pacte, dans la mesure où ces dispositions et obligations doivent être observées ou exécutées le jour ou après la date du présent acte.</p>
<p>4. Les Actionnaires Existants s’engagent envers le Nouvel Actionnaire à observer et exécuter toutes les dispositions et obligations du Pacte applicables à un actionnaire ou le liant en vertu du Pacte, et reconnaissent que le Nouvel Actionnaire a droit aux droits et aux avantages du Pacte comme si le Nouvel Actionnaire avait été nommé dans le Pacte à la place de l’Ancien Actionnaire, à compter de la date du présent acte.</p>
<p>5. Cet acte est conclu au profit (a) de toutes les parties au Pacte et (b) de toute autre personne qui, après la date du Pacte (que ce soit avant ou après l’exécution de cet acte), jouit des droits ou est tenue à des obligations en vertu du Pacte ou y a adhéré.</p>
<p>6. L’adresse du Nouvel Actionnaire pour les notifications est la suivante : ………………………………………………</p>
<p>7. Cet acte est régi par le droit belge et sera interprété conformément à celui-ci.</p>
<div style="break-inside:avoid;page-break-inside:avoid">
<p>Fait à ………………………, le ………………………, en autant d’exemplaires originaux qu’il y a de parties.</p>
<table><thead><tr><td style="width:33%"><strong>Le Nouvel Actionnaire</strong></td><td style="width:33%"><strong>L’Ancien Actionnaire</strong></td><td><strong>Les Actionnaires Existants</strong></td></tr></thead><tr><td><br><br><br>Nom :</td><td><br><br><br>Nom :</td><td><br><br><br>Nom :</td></tr></table>
</div>
</div>
<section data-si="pacte_pret=oui"><div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>L’Actionnaire Franchiseur</th><th>L’Actionnaire Franchisé</th><th>La Société</th><th>Le Prêteur</th></tr><tr><td></td><td></td><td></td><td></td></tr></table></div></section>
<section data-si="pacte_pret=non"><div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>L’Actionnaire Franchiseur</th><th>L’Actionnaire Franchisé</th><th>La Société</th></tr><tr><td></td><td></td><td></td></tr></table></div></section>
DIPHTML,
    ],
    [
        'code' => 'avenant-contrat',
        'n' => 0,
        'nom' => 'Avenant au contrat de franchise',
        'type' => 'contrat',
        'seul' => true,
        'desc' => 'Modifie un ou plusieurs articles du contrat de franchise signé. Généré depuis Légal → Contrats.',
        'vars' => [['key' => 'franchise_statut', 'label' => 'Société du franchisé', 'source' => 'manual', 'required' => true, 'defaultValue' => 'en formation'], ['key' => 'franchise_denomination', 'label' => 'Société du franchisé — dénomination', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'franchise_forme', 'label' => 'Société du franchisé — forme', 'source' => 'manual', 'required' => false, 'defaultValue' => 'société à responsabilité limitée'], ['key' => 'franchise_bce', 'label' => 'Société du franchisé — n° BCE', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'franchise_siege', 'label' => 'Société du franchisé — siège social', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'franchise_representant', 'label' => 'Société du franchisé — représentant et qualité (ex. Monsieur Jean Dupont, en sa qualité de gérant)', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'associe', 'label' => 'Associé — civilité, prénom et nom (en général le candidat)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'adresse_domicile', 'label' => 'Adresse du domicile', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'pdv_adresse', 'label' => 'Point de vente — adresse, art. 23', 'source' => 'manual', 'required' => false, 'defaultValue' => '[-]'], ['key' => 'date_contrat', 'label' => 'Date du contrat de franchise modifié', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'avenant_no', 'label' => 'Avenant — numéro', 'source' => 'manual', 'required' => true, 'defaultValue' => '1'], ['key' => 'avenant_objet', 'label' => 'Avenant — objet (ex. report de la date d’ouverture du Point de Vente)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'avenant_articles', 'label' => 'Avenant — articles du contrat modifiés (ex. article 24)', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'avenant_texte', 'label' => 'Avenant — nouvelle rédaction', 'source' => 'manual', 'required' => true, 'defaultValue' => ''], ['key' => 'avenant_effet', 'label' => 'Avenant — date de prise d’effet', 'source' => 'manual', 'required' => true, 'defaultValue' => 'jour de sa signature'], ['key' => 'avenant_date', 'label' => 'Avenant — date de signature', 'source' => 'system.today', 'required' => true, 'defaultValue' => '']],
        'body' => <<<'DIPHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<p style="text-align:center"><strong>AVENANT N° {{ avenant_no }} AU CONTRAT DE FRANCHISE</strong></p>
<p style="text-align:center">du {{ date_contrat }}</p>
<p class="dip-intro"><strong>ENTRE</strong></p>
<p>Monsieur Sam Verheyden, représentant la srl ASIMA,</p>
<p><em>Ci-après dénommée le « </em><strong><em>Franchiseur</em></strong><em> » ou « </em><strong><em>L’Atelier by </em></strong><em>»</em></p>
<p class="dip-intro"><strong>ET</strong></p>
<section data-si="franchise_statut=constituée"><p>la société {{ franchise_denomination }}, {{ franchise_forme }}, immatriculée à la Banque Carrefour des Entreprises sous le numéro {{ franchise_bce }}, dont le siège social est sis {{ franchise_siege }}, représentée par {{ franchise_representant }},<strong> le Franchisé</strong>,</p></section>
<section data-si="franchise_statut=en formation"><p>{{ associe }}, agissant au nom et pour le compte de la société {{ franchise_denomination }} en formation,<strong> le Franchisé</strong>,</p></section>
<p>{{ associe }}, demeurant {{ adresse_domicile }},<strong> l’Associé</strong>,</p>
<p>Dénommés ensemble « <strong>les Parties</strong> »,</p>
<p style="text-align:center">***</p>
<h2>IL EST PRÉALABLEMENT EXPOSÉ</h2>
<p>Les Parties ont conclu le {{ date_contrat }} un contrat de franchise L’ATELIER BY pour l’exploitation du Point de Vente situé {{ pdv_adresse }} (le « Contrat »).</p>
<p>Elles sont convenues de le modifier sur le point suivant : {{ avenant_objet }}.</p>
<h2>IL EST CONVENU CE QUI SUIT</h2>
<h3>ARTICLE 1 – MODIFICATION</h3>
<p class="dip-intro">Les dispositions suivantes du Contrat sont modifiées : {{ avenant_articles }}. Elles sont désormais rédigées comme suit :</p>
<p style="white-space:pre-line;border-left:2px solid #C7C7CC;padding-left:4mm">{{ avenant_texte }}</p>
<h3>ARTICLE 2 – PRISE D’EFFET</h3>
<p>Le présent avenant prend effet le {{ avenant_effet }}.</p>
<h3>ARTICLE 3 – AUTRES DISPOSITIONS</h3>
<p>Toutes les dispositions du Contrat que le présent avenant ne modifie pas demeurent inchangées et continuent de produire leurs effets. Le présent avenant fait partie intégrante du Contrat.</p>
<p>Fait à ………………………, le {{ avenant_date }}, en trois exemplaires originaux, chaque partie reconnaissant avoir reçu le sien.</p>
<table><thead><tr><td><strong>Le Franchiseur</strong></td><td><strong>Le Franchisé</strong></td><td><strong>L’Associé</strong></td></tr></thead><tr><td><br><br><br></td><td><br><br><br></td><td><br><br><br></td></tr></table>
</div>
<div class="doc-paraphe"><p>Paraphe des parties :</p><table><tr><th>Le Franchiseur</th><th>Le Franchisé</th><th>L’Associé</th></tr><tr><td></td><td></td><td></td></tr></table></div>
DIPHTML,
    ],
];
