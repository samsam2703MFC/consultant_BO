<?php
declare(strict_types=1);

/*
 * Version NÉERLANDAISE des modèles du Registre légal (DIP et ses annexes, contrat de franchise,
 * contrat d'associé, convention de prêt, pacte d'actionnaires, avenant) — client, 31 oct. 2026 :
 * « tous les documents du Registre légal doivent être bilingues, un en FR et un en NL, selon la
 * langue du candidat ».
 *
 * GÉNÉRÉ depuis lib/dip_2026_10.php (même squelette HTML, mêmes variables {{ … }}, mêmes blocs
 * data-si en français : contrôlé balise par balise à la génération). Traduction juridique en
 * néerlandais de Belgique, À FAIRE RELIRE par un juriste néerlandophone avant la première remise
 * à un candidat. Ensuite les textes vivent dans Paramètres → Documents (onglet NL) ; crm_dip_maj
 * ne repasse jamais sur une version NL retouchée (DIP_ANCIENS_NL).
 *
 * code => ['nom' => nom du modèle en NL, 'body' => corps NL, 'defauts' => valeurs par défaut NL].
 */

return [
    'dip' => [
        'nom' => 'DIP — Precontractueel informatiedocument',
        'defauts' => ['droit_entree' => '15.000 € excl. btw (vijftienduizend euro exclusief btw)', 'acompte_droit_entree' => '50 % (vijftig procent)', 'redevance_marque' => '2 % (twee procent) van de maandelijkse Omzet van de Franchisenemer voor de betrokken maand', 'redevance_assistance' => '2 % (twee procent) van de maandelijkse Omzet van de Franchisenemer voor de betrokken maand', 'redevance_marketing' => '2,5 % (tweeënhalf procent) van de maandelijkse Omzet van de Franchisenemer voor de betrokken maand', 'redevance_caisse' => '350 € excl. btw (driehonderdvijftig euro exclusief btw) per maand', 'redevance_cashdro' => '150 € excl. btw (honderdvijftig euro exclusief btw) per maand', 'ref_territoire' => 'bijlage 1 “Toegekend grondgebied”'],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>PRECONTRACTUEEL INFORMATIEDOCUMENT</h1>
<p style="text-align:center"><strong>(Boek X, titel 2 van het Wetboek van economisch recht)</strong></p>
<p class="dip-intro"><strong>INHOUD</strong></p>
<ul>
<li><strong>Verbintenissen en verklaring van de kandidaat</strong></li>
<li><strong>Vertrouwelijkheidsclausule</strong></li>
<li><strong>Verklaring van de kandidaat</strong></li>
<li><strong>Herinnering aan de bepalingen die van toepassing zijn op het precontractueel informatiedocument</strong></li>
<li><strong>Informatie over de vennootschap van de franchisegever</strong></li>
<li><strong>Informatie over de algemene toestand van de markt, de producten en de vooruitzichten</strong></li>
<li><strong>Resultaten van de persoon die het recht verleent</strong></li>
<li><strong>Voorstelling van het netwerk</strong></li>
<li><strong>Informatie over het ondernemingsproject</strong></li>
<li><strong>Juridische informatie</strong></li>
<li><strong>Financiële informatie</strong></li>
<li><strong>Bijlagen</strong></li>
</ul>
<h2>VERBINTENISSEN EN VERKLARINGEN VAN DE KANDIDAAT</h2>
<table><tr><td>{{ civilite }} (voornamen en naam)</td><td>{{ nom }}</td></tr><tr><td>Geboortedatum en geboorteplaats</td><td>{{ naissance }}</td></tr><tr><td>Adres van de woonplaats</td><td>{{ adresse_domicile }}</td></tr><tr><td>E-mailadres</td><td>{{ email }}</td></tr><tr><td>Gewenste exploitatieplaats</td><td>{{ zone }}</td></tr><tr><td>Mobiel telefoonnummer</td><td>{{ telephone }}</td></tr></table>
<section data-si="deuxieme_personne=oui"><p class="dip-intro">En:</p>
<table><tr><td>{{ civilite_2 }} (voornamen en naam)</td><td>{{ nom_2 }}</td></tr><tr><td>Geboortedatum en geboorteplaats</td><td>{{ naissance_2 }}</td></tr><tr><td>Adres van de woonplaats</td><td>{{ adresse_domicile_2 }}</td></tr><tr><td>E-mailadres</td><td>{{ email_2 }}</td></tr><tr><td>Mobiel telefoonnummer</td><td>{{ telephone_2 }}</td></tr></table>
<p>De twee hierboven aangeduide personen stellen zich samen kandidaat: zij worden samen aangeduid met de term “<strong>Kandidaat</strong>”, en elk van hen legt de hiernavolgende verklaringen af en gaat de hiernavolgende verbintenissen aan.</p></section>
<p>Handelend zowel in eigen naam als in naam en voor rekening van elke handelsvennootschap die hij zou oprichten, en die hierna zonder onderscheid worden aangeduid met de term “<strong>Kandidaat</strong>” en/of “<strong>Franchisenemer</strong>”.</p>
<p class="dip-intro">De Kandidaat:</p>
<ul>
<li><strong>Erkent dit Precontractueel Informatiedocument (hierna het “DIP” genoemd) in elektronische vorm te hebben ontvangen. Het bevat de precontractuele informatie voorgeschreven door de bepalingen van titel 2 van Boek X van het Wetboek van economisch recht, die hierna integraal worden weergegeven, wat de kandidaat in staat heeft gesteld deze verklaring met volledige kennis van zaken af te leggen;</strong></li>
<li>Verbindt zich ertoe de niet-openbare en vertrouwelijke informatie in deze documenten niet te gebruiken voor andere doeleinden dan het onderzoek met het oog op de ondertekening van de franchiseovereenkomst, en verbiedt zich deze aan derden bekend te maken buiten het onderzoek van deze franchise;</li>
<li>Verklaart uitsluitend voor eigen rekening te hebben gehandeld en met als enig doel franchisenemer van het netwerk L’ATELIER BY te worden;</li>
<li><strong>Verbindt zich ertoe, alleen of met elke adviseur van zijn keuze, alle elementen van dit document en zijn bijlagen te bestuderen, en verbindt zich ertoe te goeder trouw te onderhandelen zonder op te treden voor rekening van een derde, die met name een concurrent van het netwerk zou zijn;</strong></li>
<li>Verplicht zich ertoe de vertrouwelijkheid van dit document na te leven en te doen naleven door zijn adviseurs of werknemers aan wie de mededeling ervan noodzakelijk is, zelfs indien de overeenkomst niet zou worden ondertekend;</li>
<li>Erkent dat hij aan geen enkele contractuele verbintenis van welke aard ook onderworpen is die hem zou beletten de franchiseovereenkomst te sluiten, en met name aan geen postcontractueel niet-aansluitingsbeding met een ander merk dan L’Atelier;</li>
<li>Erkent dat de Franchisegever hem heeft ondervraagd over het bestaan van dergelijke verbintenissen en dat hij hem heeft geantwoord dat de verbintenissen die hij op dit ogenblik is aangegaan, verenigbaar zijn met de exploitatie van de betrokken franchise.</li>
</ul>
<p style="text-align:center"><strong><u>VERTROUWELIJKHEIDSCLAUSULE</u></strong></p>
<p class="dip-intro"><strong>1. Voorwerp:</strong></p>
<p>De Kandidaat verbindt zich ertoe, zowel voor de duur van de onderhandelingen als na de ondertekening van de franchiseovereenkomst, en dit om welke reden ook, geen enkele vertrouwelijke informatie, kennis of statistiek betreffende het Netwerk en de exploitatiemethoden van de franchise, die hem zou worden meegedeeld of waarvan hij kennis zou hebben gekregen naar aanleiding van de exploitatie van de franchise, mee te delen, bekend te maken of te exploiteren voor eigen rekening of ten voordele van een derde, natuurlijke persoon of rechtspersoon.</p>
<p class="dip-intro"><strong>2. Definitie van de Vertrouwelijke Informatie: </strong></p>
<p class="dip-intro">Als vertrouwelijk in de zin van dit document wordt beschouwd: alle informatie die aan de kandidaten wordt meegedeeld, ongeacht het gebruikte middel of de gebruikte drager, met inbegrip van de informatie verkregen tijdens een stage of bezoeken bij leden van het Netwerk, en met name alle kennis, databanken, methoden en technieken die door de Franchisegever worden meegedeeld voor de exploitatie van de activiteit van de Franchisenemer in het Grondgebied, en, zonder dat deze opsomming beperkend is, de informatie betreffende de Knowhow, het cliënteel, promotiekwesties, financiële kwesties, onderzoek, uitvindingen, procedés, grafische voorstellingen, tekeningen, technische procedés, boekhoudkundige, financiële of commerciële informatie, de werking van het Netwerk, en de elementen samengebracht in het Grafisch Charter, het Architecturaal Charter en het Operationeel Handboek met het oog op de exploitatie van het Merk, of nog in het Precontractueel Informatiedocument, enz. De Vertrouwelijke Informatie omvat niet de informatie die:</p>
<p>1. Reeds rechtmatig in het bezit van de kandidaat is op het ogenblik waarop de informatie hem wordt bekendgemaakt (zoals blijkt uit de dossiers en verslagen van de kandidaten die aan deze bekendmaking voorafgaan);</p>
<p>2. Tot het publieke domein behoort zonder dat de kandidaat daaraan enige fout heeft;</p>
<p>3. Aan de kandidaat wordt bekendgemaakt door een derde die ten aanzien van de Franchisegever aan geen enkele vertrouwelijkheidsverplichting onderworpen is;</p>
<p>4. Waarvan de Franchisegever uitdrukkelijk en schriftelijk de bekendmaking heeft toegestaan;</p>
<p>5. Wordt meegedeeld in antwoord op een bevel van een rechtbank of op verzoek van elke andere daartoe gemachtigde gerechtelijke, overheids- of toezichthoudende instantie.</p>
<p>De informatie die aan de Kandidaat wordt verstrekt in het kader van de onderhandelingen over zijn toetreding tot het Netwerk, wordt vermoed vertrouwelijk te zijn. Het komt de kandidaten toe te bewijzen dat de informatie die zij hebben bekendgemaakt niet vertrouwelijk is, om zich van hun contractuele aansprakelijkheid te kunnen bevrijden.</p>
<p class="dip-intro"><strong>3. Verbintenis tot niet-bekendmaking van de Vertrouwelijke Informatie:</strong></p>
<p>De Vertrouwelijke Informatie die ter kennis van de kandidaat wordt gebracht, mag uitsluitend worden gebruikt in het kader van het project van toetreding tot het Netwerk.</p>
<p>De kandidaat verbindt zich er dus toe de Vertrouwelijke Informatie die hij van de Franchisegever of van elke door hem aangeduide persoon heeft ontvangen, enkel mee te delen aan zijn bestuurders, werknemers of adviseurs voor wie deze mededeling strikt noodzakelijk is om de haalbaarheid van de toetreding van de kandidaten tot het Netwerk, waarover tussen beide Partijen wordt onderhandeld, of de modaliteiten ervan te kunnen bestuderen en beoordelen.</p>
<p>De franchisenemer moet aan al zijn personeel en aan zijn externe medewerkers met functies die dicht bij de directie aanleunen of die toegang hebben tot de Vertrouwelijke Informatie, contractueel de naleving van deze vertrouwelijkheidsverbintenissen opleggen. De Kandidaat staat in en maakt zich sterk voor de naleving van deze vertrouwelijkheidsverplichtingen door elke persoon aan wie hij vertrouwelijke informatie zou hebben meegedeeld.</p>
<p>De kandidaat verklaart elk uitsluitend voor zichzelf en enkel met het oog op de toetreding tot het Netwerk te handelen. Hij erkent aldus niet te handelen voor rekening van een derde, in voorkomend geval een concurrent, noch om informatie te verkrijgen die nuttig is voor de oprichting van een onderneming die de Franchisegever beconcurreert. Bovendien verbiedt hij zich de meegedeelde Vertrouwelijke Informatie, geheel of gedeeltelijk, rechtstreeks of via een tussengeschoven derde te exploiteren indien de besprekingen niet tot het sluiten van de overeenkomst leiden. De Kandidaat verbindt zich er eveneens toe om binnen de vierentwintig (24) maanden na de ondertekening van deze verbintenis geen bestuurder of werknemer van de Franchisegever aan te werven die kennis heeft gehad van het project en van de Vertrouwelijke Informatie, behoudens uitdrukkelijk voorafgaand akkoord van de Franchisegever bij wie de betrokken bestuurder of werknemer door de andere Partij wordt aangeworven.</p>
<p class="dip-intro"><strong>4. Verhaal</strong>:</p>
<p>Als een schending van deze clausule wordt beschouwd: de exploitatie of de poging tot exploitatie door de Franchisenemer van alle of een deel van de methoden van de Franchisegever, voor de uitoefening van zijn andere activiteit(en) of voor de uitoefening van de activiteit van zijn eventuele echtgenoot of echtgenote, of van elke tussengeschoven derde, indien de overeenkomst niet zou worden gesloten, met het oog op de exploitatie van deze activiteit(en).</p>
<p>Als een schending van deze clausule wordt beschouwd: elke deelneming in het kapitaal van een vennootschap die een activiteit uitoefent die concurreert met de activiteiten van de franchisegever.</p>
<p>Elke inbreuk op deze clausule brengt vanaf de vaststelling ervan voor de kandidaat de verplichting mee om aan de Franchisegever een vergoeding ten titel van schadebeding van 100.000 € (honderdduizend euro) te betalen, onverminderd de vordering tot volledige vergoeding van zijn eventuele schade.</p>
<p class="dip-intro"><strong>5. Teruggave van de documenten: </strong></p>
<p>Indien de kandidaat de overeenkomst niet zou ondertekenen, verbindt hij zich ertoe dit document en zijn bijlagen onmiddellijk terug te geven en elke kopie die ervan zou zijn gemaakt, ongeacht de drager, te vernietigen, en dit op eerste verzoek van de Franchisegever. Voor de toepassing van dit document omvat de term “document” met name cd-roms, usb-sticks, externe harde schijven, alsook elke informaticadrager waarop gegevens en informatie kunnen worden opgeslagen of die als gegevens kunnen worden opgeslagen.</p>
<p class="dip-intro"><strong>6. Juistheid: </strong></p>
<p>De franchisegever geeft geen enkele waarborg met betrekking tot de juistheid en de volledigheid van de Vertrouwelijke Informatie.</p>
<p class="dip-intro"><strong>7. Juridische banden:</strong></p>
<p>Het feit dat de Franchisegever na de ondertekening van dit document “Vertrouwelijke Informatie” meedeelt aan de Kandidaat-Franchisenemer, kan niet worden beschouwd als een aanbod of een onderhandelingsbasis, noch als het ontstaan van een contractuele relatie tussen de Partijen.</p>
<p>De Partijen erkennen dat deze verbintenis geen verbintenis vormt om de voorgestelde overeenkomst te sluiten. Elk van de Partijen kan de besprekingen en onderhandelingen over het project op elk ogenblik beëindigen, zonder dat dit ten voordele van een van de Partijen enig recht op schadevergoeding van welke aard en om welke reden ook kan doen ontstaan, dit alles onder voorbehoud van wat elders zou kunnen worden overeengekomen.</p>
<p class="dip-intro"><strong>8. Overdracht van rechten </strong>:</p>
<p>De mededeling van de Vertrouwelijke Informatie kan niet worden beschouwd als het toekennen van rechten of van een licentie op het geheel of een deel van deze Vertrouwelijke Informatie, die in elk geval de exclusieve eigendom van de Franchisegever blijft.</p>
<p style="text-align:center"><strong><u>VERKLARINGEN VAN DE KANDIDAAT</u></strong></p>
<p class="dip-intro">De kandidaat verklaart:</p>
<ul>
<li><strong>dat de informatie die hij vóór de overhandiging van dit DIP aan de Franchisegever heeft verstrekt</strong> over zijn burgerlijke stand, zijn burgerlijke staat, zijn vermogenstoestand, zowel wat de werkelijke staat van zijn vermogen als de verdeling van de activa binnen dat vermogen betreft, zijn kwalificaties, zijn beroepservaring, zijn geschiktheid om de franchise L’ATELIER BY zelfstandig te exploiteren, de afwezigheid van gerechtelijke veroordelingen en zijn onberispelijke moraliteit, <strong>oprecht en juist is, en dat hij geen enkele relevante informatie over om het even welk element van zijn situatie zoals hierboven herhaald aan de Franchisegever heeft verzwegen</strong>;</li>
<li><strong>dat hij, om met volledige kennis van zaken te contracteren en een geïnformeerde toestemming tot de franchiseovereenkomst te geven, zich ertoe verbindt niet alleen dit precontractueel informatiedocument te bestuderen, maar bovendien, zoals elke andere zelfstandige handelaar, het toekomstige verzorgingsgebied waarin hij de franchise wil exploiteren te analyseren, zelf, met de steun van zijn adviseurs, zijn eigen prognoses op te stellen, en alle nuttige en relevante informatie op te zoeken, te verzamelen en te analyseren die hem in staat stelt het project dat hij wil uitvoeren te analyseren en aldus zijn volledige, volkomen en geïnformeerde toestemming tot de overeenkomst te geven;</strong></li>
<li><strong>dat hij volkomen op de hoogte is van de risico’s die inherent zijn aan de exploitatie van een handelsvennootschap en van een franchise, dat hij deze aanvaardt en bereid is er de verantwoordelijkheid voor te dragen;</strong></li>
<li>persoonlijk op zijn hierboven vermelde e-mailadres het pdf-bestand met dit DIP te hebben ontvangen, en op zijn persoonlijke mobiele telefoon, waarvan het nummer hierboven is vermeld, de private sleutel te hebben ontvangen die hij persoonlijk heeft gebruikt om dit DIP elektronisch te ondertekenen en van een tijdstempel te voorzien, alsook het tijdstempelbewijs van de elektronische handtekening waarmee de exacte datum en het exacte uur van de ondertekening van het DIP kunnen worden vastgesteld.</li>
</ul>
<p>Opgemaakt in één exemplaar op {{ date }}</p>
<p>{{ nom }}</p>
<section data-si="deuxieme_personne=oui"><p>{{ nom_2 }}</p></section>
<p style="text-align:center"><strong>HERINNERING AAN DE BEPALINGEN DIE VAN TOEPASSING ZIJN</strong></p>
<p style="text-align:center"><strong>OP HET PRECONTRACTUEEL INFORMATIEDOCUMENT</strong></p>
<p><strong>De Kandidaat wordt verzocht kennis te nemen van de hieronder weergegeven wettelijke en reglementaire bepalingen, die tot doel hebben het kader en de inhoud te bepalen van de informatie die de Franchisegever hem verschuldigd is.</strong></p>
<p>Titel 2 van Boek X van het Wetboek van economisch recht legt een precontractuele informatieverplichting op, krachtens welke de handelspartner, ten minste 1 (één) maand vóór het sluiten van de commerciële samenwerkingsovereenkomst, aan de kandidaat een afzonderlijk document moet bezorgen met de gegevens bedoeld in artikel X.28 van dat Wetboek, alsook een ontwerp van overeenkomst.</p>
<p class="dip-intro"><strong><u>Artikel X.26 van het Wetboek van economisch recht:</u></strong></p>
<p>“<em>De bepalingen van deze titel zijn van toepassing op de commerciële samenwerkingsovereenkomsten zoals gedefinieerd in artikel I.11, 2°, niettegenstaande elke andersluidende contractuele bepaling.</em></p>
<p class="dip-intro"><em>Deze titel is niet van toepassing:</em></p>
<ul>
<li><em>op de verzekeringsagentuurovereenkomsten die onderworpen zijn aan de wet van 27 maart 1995 betreffende de verzekerings- en herverzekeringsbemiddeling en de distributie van verzekeringen;</em></li>
<li><em>op de bankagentuurovereenkomsten die onderworpen zijn aan de wet van 22 maart 2006 betreffende de bemiddeling in bank- en beleggingsdiensten en de distributie van financiële instrumenten</em>.”</li>
</ul>
<p class="dip-intro"><strong><u>Artikel X.27 van het Wetboek van economisch recht:</u></strong></p>
<p>“<em>Onder voorbehoud van de toepassing van artikel X.29 verstrekt de persoon die het recht verleent aan de andere persoon, minstens één maand vóór het sluiten van de commerciële samenwerkingsovereenkomst bedoeld in artikel I.11, 2°, het ontwerp van overeenkomst evenals een afzonderlijk document dat de gegevens bedoeld in artikel X.28 bevat. Het ontwerp van overeenkomst en het afzonderlijk document worden schriftelijk of op een voor de persoon die het recht verkrijgt duurzame en toegankelijke drager ter beschikking gesteld.</em></p>
<p><em>Indien na de mededeling van het ontwerp van overeenkomst en van het afzonderlijk document een gegeven bedoeld in artikel X.28 § 1, 1°, hierin wordt gewijzigd, behoudens indien deze wijziging schriftelijk wordt gevraagd door de persoon die het recht verkrijgt, verstrekt de persoon die het recht verleent aan de andere persoon, minstens één maand vóór het sluiten van de commerciële samenwerkingsovereenkomst bedoeld in artikel I.11, 2°, het gewijzigde ontwerp van overeenkomst en een vereenvoudigd afzonderlijk document. Dit afzonderlijk document bevat ten minste de belangrijke contractuele bepalingen, zoals bepaald in artikel X.28 § 1, 1°, die werden gewijzigd ten opzichte van het oorspronkelijke document.</em></p>
<p><em>Onder voorbehoud van de toepassing van artikel X.29, en met uitzondering van de verbintenissen aangegaan in het kader van een vertrouwelijkheidsovereenkomst, mag geen enkele andere verbintenis worden aangegaan en mag geen enkele andere vergoeding, som of waarborg worden gevraagd of betaald vóór het verstrijken van de in dit artikel bedoelde termijn van één maand.</em>”</p>
<p class="dip-intro"><strong><u>Artikel X.28 van het Wetboek van economisch recht</u></strong>:</p>
<p class="dip-intro">“<em>§ 1. Het afzonderlijk document bedoeld in artikel X.27 bevat twee delen die de volgende gegevens bevatten:</em></p>
<p class="dip-intro"><em>1° belangrijke contractuele bepalingen, voor zover ze zijn voorzien in de commerciële samenwerkingsovereenkomst:</em></p>
<p>a) <em>de vermelding of de commerciële samenwerkingsovereenkomst al dan niet met inachtneming van de persoon wordt gesloten;</em></p>
<p>b) <em>de verbintenissen;</em></p>
<p>c) <em>de gevolgen van het niet nakomen van de verbintenissen;</em></p>
<p>d) <em>de rechtstreekse vergoeding die de persoon die het recht verkrijgt moet betalen aan de persoon die het recht verleent, en de berekeningswijze van de onrechtstreekse vergoeding die de persoon die het recht verleent zal ontvangen en, in voorkomend geval, de wijze van herziening ervan in de loop van de overeenkomst en bij de hernieuwing ervan;</em></p>
<p>e) <em>de niet-concurrentiebedingen, hun duur en hun voorwaarden; </em></p>
<p>f) <em>de duur van de commerciële samenwerkingsovereenkomst en de voorwaarden voor de hernieuwing ervan;</em></p>
<p>g) <em>de voorwaarden voor opzegging en beëindiging van de overeenkomst, in het bijzonder wat de lasten en investeringen betreft;</em></p>
<p>h) <em>het voorkooprecht of de aankoopoptie ten voordele van de persoon die het recht verleent en de regels voor de waardebepaling van de handelszaak bij de uitoefening van dit recht of deze optie;</em></p>
<p>i) <em>de exclusiviteiten die zijn voorbehouden aan de persoon die het recht verleent.</em></p>
<p class="dip-intro"><em>2° Gegevens voor de correcte beoordeling van de commerciële samenwerkingsovereenkomst:</em></p>
<p>a) <em>de naam of de benaming van de persoon die het recht verleent, alsook zijn contactgegevens;</em></p>
<p>b) <em>ingeval het recht wordt verleend door een rechtspersoon, de identiteit en de hoedanigheid van de natuurlijke persoon die in zijn naam optreedt;</em></p>
<p>c) <em>de aard van de activiteiten van de persoon die het recht verleent;</em></p>
<p>d) <em>de intellectuele eigendomsrechten waarvan het gebruik wordt toegestaan;</em></p>
<p>e) <em>in voorkomend geval, de jaarrekeningen van de laatste drie boekjaren van de persoon die het recht verleent;</em></p>
<p>f) <em>de ervaring met commerciële samenwerking en de ervaring met de exploitatie van de commerciële formule buiten een commerciële samenwerkingsovereenkomst;</em></p>
<p>g) <em>de historiek, de staat en de vooruitzichten van de markt waarin de activiteiten worden uitgeoefend, vanuit algemeen en lokaal oogpunt;</em></p>
<p>h) <em>de historiek, de staat en de vooruitzichten van het marktaandeel van het netwerk, vanuit algemeen en lokaal oogpunt;</em></p>
<p>i) <em>in voorkomend geval, voor elk van de drie voorbije jaren, het aantal uitbaters dat deel uitmaakt van het Belgische en het internationale netwerk, alsook de expansievooruitzichten van het netwerk;</em></p>
<p>j) <em>in voorkomend geval, voor elk van de drie voorbije jaren, het aantal gesloten commerciële samenwerkingsovereenkomsten, het aantal commerciële samenwerkingsovereenkomsten dat werd beëindigd op initiatief van de persoon die het recht verleent en op initiatief van de persoon die het recht verkrijgt, alsook het aantal commerciële samenwerkingsovereenkomsten dat op de vervaldag niet werd hernieuwd;</em></p>
<p>k) <em>de lasten en de investeringen waartoe de persoon die het recht verkrijgt zich verbindt bij de aanvang en tijdens de uitvoering van de commerciële samenwerkingsovereenkomst, met opgave van hun bedrag en hun bestemming, alsook hun afschrijvingstermijn, het ogenblik waarop ze zullen worden aangegaan en hun lot bij het einde van de overeenkomst.</em></p>
<p><em>§ 2. De Koning kan de vorm bepalen van het in § 1 bedoelde afzonderlijk document. Hij kan eveneens de lijst van de in § 1, 1° en 2°, opgesomde gegevens aanvullen of verduidelijken </em>”<em>. </em></p>
<p><strong>De Kandidaat heeft kennis genomen van de lijst van informatie zoals bepaald in de artikelen X.26 tot X.28 van het Belgische Wetboek van economisch recht, die hij als volledig beschouwt om zijn volledige, volkomen en geïnformeerde toestemming tot het sluiten van de Overeenkomst te bevestigen. </strong></p>
<p><strong>Indien de Kandidaat zou oordelen dat deze informatie niet volstaat om zijn toestemming te onderbouwen, verbindt hij zich ertoe de Franchisegever elke informatie te melden die nuttig is om zijn toestemming te vervolmaken; de Franchisegever houdt zich te zijner beschikking om hem die mee te delen, voor zover hij werkelijk in het bezit is van de gevraagde informatie, dit wil zeggen dat hij erover beschikt omdat hij er op de datum van het verzoek van de Kandidaat de producent of de verspreider van was, of omdat deze informatie openbaar en als zodanig gemakkelijk toegankelijk was.</strong></p>
<p><strong>De Kandidaat verklaart bovendien een professioneel te zijn, ingeschreven of in de loop van inschrijving bij de Kruispuntbank van Ondernemingen. In die hoedanigheid verbindt hij zich ertoe zich te informeren en de precontractuele fase te benutten om alle informatie op te zoeken en te verkrijgen die nuttig is voor het geven van zijn volledige, volkomen en geïnformeerde toestemming tot de Overeenkomst.</strong></p>
<p><strong>De Kandidaat zal aldus elke persoonlijke stap ondernemen die geschikt is om de informatie op te zoeken die hij volgens hem nodig heeft om zijn toestemming te vervolmaken. Hij verklaart dat hij geen enkele informatie zal kunnen negeren die openbaar is (bijvoorbeeld, zonder beperking, gepubliceerd bij de griffie van de rechtbanken, in het Belgisch Staatsblad, in de Benelux-merkendatabank of bij elk ander bureau voor intellectuele eigendom, op een website of in de pers) of toegankelijk mits een eenvoudige inspanning van zijn kant (zoals bijvoorbeeld, zonder beperking, de aankoop van een marktstudie, de toegang tot de gedetailleerde rekeningen van de andere leden van het Netwerk die deze zonder vertrouwelijkheid neerleggen). </strong></p>
<p><strong>Indien de Kandidaat tijdens de precontractuele fase geen bijkomende informatie aan de Franchisegever zou vragen, zal worden aangenomen dat geen enkele andere informatie dan die welke is opgesomd in de artikelen X.26 tot X.28 van het Belgische Wetboek van economisch recht en is meegedeeld in dit DIP, noodzakelijk was voor de toestemming van de Kandidaat tot de franchiseovereenkomst.</strong></p>
<h2>BIJWERKING</h2>
<p>De informatie in dit DIP is bijgewerkt op <strong>01/06/2025</strong></p>
<p style="text-align:center"><strong><u>DEFINITIES</u></strong></p>
<p>De termen met hoofdletter in het DIP hebben, behoudens andersluidende vermelding, de betekenis die eraan wordt gegeven in de franchiseovereenkomst (de “<strong>Overeenkomst</strong>”), waarvan het ontwerp als Bijlage 7 is bijgevoegd.</p>
<h2>HOOFDSTUK I - INFORMATIE OVER DE VENNOOTSCHAP VAN DE FRANCHISEGEVER</h2>

<h2>I - VOORSTELLING VAN DE ONDERNEMING</h2>
<h3>A - HAAR IDENTITEIT</h3>
<h4>1 - Identificatie van de onderneming (artikel X.28, § 1, 2°, a van het Belgische Wetboek van economisch recht)</h4>
<h4>1-1 Benaming, rechtsvorm, maatschappelijke zetel, maatschappelijk kapitaal</h4>
<table><tr><td>Maatschappelijke benaming</td><td>Asima</td></tr><tr><td>Rechtsvorm</td><td>bv</td></tr><tr><td>Bedrag van het maatschappelijk kapitaal</td><td>250 €</td></tr><tr><td>Uitgeoefende activiteit</td><td>Ontwikkeling van het merk L’ATELIER BY, opleiding en begeleiding van ondernemingen onder franchiseovereenkomst, merklicenties, ….</td></tr><tr><td>Adres van de maatschappelijke zetel</td><td>ul. Stanisława Leszczyńskiego 4/29, 50-078 Wrocław Polen</td></tr><tr><td>Telefoon</td><td>+48 725 038 049</td></tr><tr><td>Fax</td><td></td></tr><tr><td>E-mailadres</td><td>franchiseatelie@gmail.com</td></tr><tr><td>Individueel btw-identificatienummer</td><td>PL - 8971903536</td></tr></table>
<p>De Kandidaat wordt verzocht het KBO-uittreksel van de vennootschap van de Franchisegever te raadplegen, dat is opgenomen in <strong>Bijlage 5.</strong></p>
<h4>1-2 Merk (artikel X.28, § 1, 2°, d van het Belgische Wetboek van economisch recht)</h4>
<p class="dip-intro">Duidt aan:</p>
<ul>
<li>Het woordmerk van de Europese Unie “L’ATELIER BY”, ingeschreven bij {{ marque_office }} door {{ marque_titulaire }} op {{ marque_date }} onder het nummer {{ marque_numero }} in de klassen {{ marque_classes }}.</li>
<li>Elk ander merk waarop de Franchisegever rechten zou houden en dat hij zou beslissen in de plaats te stellen van of toe te voegen aan de hierboven geselecteerde merken voor de exploitatie van het Verkooppunt, door eenvoudige Kennisgeving, waarbij de Franchisenemer de vervangingen of toevoegingen van merken bij voorbaat aanvaardt.</li>
</ul>
<p>De inschrijvingscertificaten van het Merk worden ter beschikking van de Kandidaat gesteld in <strong>Bijlage 2</strong>.</p>
<h4>1-3 Inschrijving bij de Kruispuntbank van Ondernemingen</h4>
<p>De vennootschap Asima sp. z o.o. is ingeschreven bij de Kruispuntbank van Ondernemingen onder het nummer REGON 521501279 sinds 16/03/2022</p>
<p class="dip-intro"><strong><u>2 - Curriculum vitae van de leidinggevenden van het netwerk </u></strong></p>
<h4>2-1 Identiteit en beroepservaring van de leidinggevenden van het netwerk L’ATELIER BY</h4>
<ul>
<li><strong><u>De heer Sam Verheyden, Voorzitter</u></strong></li>
<li>Beroepservaring</li>
</ul>
<p>Sam VERHEYDEN is geboren op 27/03/1985 te Ottignies Louvain La Neuve</p>
<p class="dip-intro">Beroepservaring:</p>
<ul>
<li>Komt op 18-jarige leeftijd in Polen aan met een stevige ervaring in bakkerij en productie.</li>
<li>Overname van een industrieel atelier met het doel de producten te blijven vervaardigen en daarbij de kwaliteit te verhogen en tegelijk de kosten te beheersen.</li>
<li>Voortdurende ontwikkeling tot aan de covidperiode.</li>
<li>Hernieuwde focus op wat de stabiliteit van de groep en van de winkels uitmaakt.</li>
<li>Start van het franchiseavontuur met een eerste winkel in 2022.</li>
<li>Tweede winkel in 2023 in Gosselies</li>
<li>Ontwikkelingsdoelstelling van 4 winkels per jaar.</li>
<li>Ontwikkeling in België.</li>
</ul>
<p class="dip-intro"><strong><u>2-2 Gerechtelijke antecedenten en/of eventuele vroegere stakingen van betaling</u></strong></p>
<p>Hierbij wordt uitdrukkelijk verklaard dat de leidinggevende(n) van de Franchisegever, vermeld in punt 2-2 van dit document, in de loop van de laatste tien jaar nooit werden veroordeeld wegens een misdaad of wanbedrijf, noch bij een definitief geworden gerechtelijke beslissing burgerlijk aansprakelijk werden gesteld, wegens fraude, misbruik van vertrouwen, oplichting, diefstal of verduistering van overheidsgelden.</p>
<p class="dip-intro">Bovendien werden de hierboven bepaalde leidinggevenden in de loop van de laatste vijf jaar niet:</p>
<ul>
<li>Schuldig bevonden aan bankbreuk;</li>
<li>Persoonlijk failliet verklaard;</li>
<li>Veroordeeld tot aanzuivering van het passief van een onderneming;</li>
<li>Belast met kader- of directiefuncties in een onderneming, noch waren zij vennoot in een personenvennootschap die het voorwerp heeft uitgemaakt van een procedure van gerechtelijke bescherming, gerechtelijke reorganisatie of vereffening, en dit tijdens de uitoefening van hun functies of binnen een termijn van één jaar vanaf de beëindiging van die functies;</li>
<li>In staat van staking van betaling bevonden en/of het voorwerp van een lopende procedure van persoonlijk faillissement of gerechtelijke reorganisatie.</li>
</ul>
<h3>B - HAAR EVOLUTIE</h3>
<h4>1 - De juridische evolutie van de vennootschap ASIMA</h4>
<p>De knowhow wordt geëxploiteerd en in licentie gegeven door de vennootschap ASIMA (BV)</p>
<p>ul. Stanisława Leszczyńskiego 4/29, 50-078 Wrocław</p>
<p><strong>Het staat de Kandidaat die dit wenst vrij, indien hij dit noodzakelijk of gewoon nuttig acht om zijn toestemming tot de Overeenkomst te onderbouwen, zich te wenden tot de griffies waar de akten die tot de wijziging van de juridische toestand van de vennootschap hebben geleid, zijn neergelegd, om deze op eigen initiatief te verkrijgen en naar eigen goeddunken te raadplegen. De documenten die de juridische evolutie van de vennootschap ASIMA (BV) weergeven, worden er immers regelmatig neergelegd en vormen openbare informatie die ter beschikking van de Kandidaat staat.</strong></p>
<h4>2 - De evolutie van het uithangbord en van het netwerk L’ATELIER BY</h4>
<p class="dip-intro">De Knowhow werd geëxploiteerd in de volgende pilootzaken vóór de lancering van het netwerk van franchisenemers:</p>
<table><thead><tr><td><strong>Adres van de pilootzaak</strong></td><td><strong>Identiteit van de uitbater</strong></td><td><strong>Begindatum van de exploitatie </strong></td></tr></thead><tr><td>Grand Route 20 - 1435 Corbais</td><td>Loïc Verheyden</td><td>2001</td></tr><tr><td>Auguste Demaeghtlaan 228 - 1500 Halle</td><td>Alain Cailleau</td><td>2006</td></tr></table>
<p>De eerste franchiseovereenkomst werd op 25/08/2022 ondertekend met JDSO FOOD.</p>
<p>De lijst van de Verkooppunten die onder het Uithangbord worden geëxploiteerd, is opgenomen in <strong>Bijlage 6</strong> bij dit document.</p>
<p>Het netwerk L’ATELIER BY bestaat momenteel uit <strong>{{ reseau_points_vente }}</strong> verkooppunten in België.</p>
<h4>3 - De knowhow die in het kader van de Overeenkomst ter beschikking wordt gesteld</h4>
<p>De Knowhow duidt het geheime, substantiële, dit wil zeggen betekenisvolle en voor de Franchisenemer nuttige, en geïdentificeerde geheel van niet-geoctrooieerde praktische kennis aan dat door <strong>Asima (BV)</strong> werd ontwikkeld en met name is vastgelegd in het Operationeel Handboek en in het materiaal van de initiële opleiding bedoeld in artikel 4.1.1 van de Overeenkomst, documenten die de identificatie ervan mogelijk maken, en dat door de Franchisegever (die houder is van rechten op het Merk en op het Uithangbord in de BENELUX) ter beschikking van de Franchisenemer wordt gesteld, met name door middel van de initiële opleiding bedoeld in artikel 4.1.1 van de Overeenkomst en de overhandiging van het Operationeel Handboek.</p>
<p>De Partijen komen uitdrukkelijk overeen dat de ter beschikking gestelde Knowhow, die geen belofte inhoudt dat de Franchisenemer een succes zal herhalen dat de Franchisegever zou hebben behaald, welk succes in de eerste plaats afhangt van de persoonlijke inzet van de Franchisenemer in de exploitatie van zijn Verkooppunt, geen geheel van elementen is die afzonderlijk onbekend of onmogelijk te verkrijgen zouden zijn voor de Franchisenemer, of die afzonderlijk of samen een concurrentievoordeel zouden opleveren, maar dat het gaat om een geheel van middelen, met name commerciële, technische of organisatorische, die de Franchisenemer niet even gemakkelijk en onmiddellijk zelf had kunnen verwerven.</p>
<p>De Franchisenemer erkent dat de Franchisegever zijn ervaring in het samenbrengen en toepassen van de kennis en technieken voor de exploitatie van het Verkooppunt te zijner beschikking heeft gesteld. De Franchisenemer is van oordeel dat de Knowhow niet rechtstreeks voor hem toegankelijk was en dat hij aanzienlijke investeringen had moeten doen en aanzienlijk persoonlijk onderzoek had moeten verrichten om er toegang toe te krijgen.</p>
<p>In die zin geeft de Franchisegever hem er onmiddellijk toegang toe. Zo is de Knowhow zowel geheim als substantieel. De Franchisenemer verklaart aldus uitdrukkelijk dat het deze samenstelling is die hem rechtstreeks van nut is, doordat zij hem de nodige instrumenten verschaft voor de distributie van de Producten en het verlenen van de Diensten, zonder dat de Franchisenemer originaliteit vereist van de elementen waaruit de Knowhow bestaat, noch van de Knowhow in haar geheel, en evenmin vereist dat deze Knowhow hem een concurrentievoordeel oplevert. De Franchisenemer is van oordeel dat de Knowhow van de Franchisegever enkel in haar geheel en niet element per element moet worden beoordeeld.</p>
<p class="dip-intro">De Knowhow werd geëxploiteerd in de volgende pilootverkooppunten, gelegen te:</p>
<ul>
<li><strong>L’Atelier by Berlo - Corbais</strong></li>
</ul>
<p>Aldus werd de Knowhow in België getest sinds 2001.</p>
<p>De Franchisenemer is van oordeel dat de duur, de omstandigheden en de resultaten van het beproeven van de Knowhow volstaan opdat hij de Knowhow als beproefd beschouwt, ongeacht of deze al dan niet werd beproefd in het land waar de Franchisenemer de exploitatie ervan overweegt. Bijgevolg meent hij dat er een tegenprestatie bestaat voor de knowhowvergoeding die in de Overeenkomst is bedongen.</p>
<p class="dip-intro">De Knowhow heeft in het bijzonder betrekking op:</p>
<ul>
<li>de selectie van de Ingrediënten en Producten, de aankoop en/of de referentiëring ervan;</li>
<li>de technieken voor de verkoop van de Producten ter plaatse en om mee te nemen en voor het verlenen van Diensten;</li>
<li>de merchandising van de Producten en Diensten;</li>
<li>de naleving van de hygiënenormen verbonden aan de verkoop van de Producten en het verlenen van de Diensten;</li>
<li>de opvolging van de klantenrelatie en de klantenbinding;</li>
<li>de bepaling van de Recepten en de samenstelling van de Kaart;</li>
<li>de visuele identiteit van het Merk en de communicatie;</li>
<li>de inrichting van het Verkooppunt;</li>
<li>de exploitatie van het Verkooppunt.</li>
</ul>
<h4>4 - Definitie en evolutie van de Producten en de Diensten</h4>
<p>De vennootschap ASIMA is houder van rechten op het Merk en op het Uithangbord in België, in het Groothertogdom Luxemburg en in Nederland, waaronder zij een franchisenetwerk ontwikkelt dat Producten te koop aanbiedt overeenkomstig de door ASIMA ondertekende Master Franchise-overeenkomst.</p>
<p class="dip-intro"><strong>4-1 </strong>De Producten duiden de producten aan die worden vervaardigd overeenkomstig de Recepten en met gebruik van de Ingrediënten en/of de producten die als zodanig worden doorverkocht in of vanuit het Verkooppunt, waarvan de referenties zijn gepreciseerd in het Operationeel Handboek en/of die moeten voldoen aan de door de Franchisegever bepaalde kenmerken, en die de Franchisenemer zich ertoe verbindt in of vanuit het Verkooppunt te koop aan te bieden. Zij omvatten de hierna opgesomde productcategorieën of die welke de Franchisegever later in de lijst zou opnemen:</p>
<ul>
<li><em><u>Producten vervaardigd overeenkomstig de Recepten en met gebruik van de Ingrediënten:</u></em></li>
<li>Bijlage X</li>
<li><em><u>Producten die als zodanig worden doorverkocht:</u></em></li>
<li>Bijlage X</li>
</ul>
<p>Er wordt uitdrukkelijk aan herinnerd dat de lijst van de Producten kan evolueren om rekening te houden met de evolutie van de markt en de evolutie van de Kaart, wat de Franchisenemer aanvaardt. De Franchisegever kan deze lijst aldus eenzijdig wijzigen, uitbreiden of bepaalde Producten tijdelijk of definitief schrappen. De Franchisegever kan de Producten eveneens van categorie laten veranderen. Producten die als zodanig worden doorverkocht, kunnen aldus evolueren tot Producten vervaardigd overeenkomstig de Recepten en met gebruik van de Ingrediënten, en omgekeerd.</p>
<p><strong>4-2 </strong>De vennootschap ASIMA is houder van rechten op het Merk en op het Uithangbord in België en in het Groothertogdom Luxemburg, waaronder zij een franchisenetwerk ontwikkelt dat diensten van restauratie ter plaatse en van verkoop om mee te nemen van de Producten aanbiedt, alsook de diensten die later in de lijst van de Franchisegever worden opgenomen, waarvan de kenmerken zijn gepreciseerd in het Lastenboek.</p>
<p>De Diensten duiden de diensten van restauratie ter plaatse en om mee te nemen aan, of die welke later zouden worden opgenomen in de lijst van de Diensten die de Franchisenemer zich ertoe verbindt in het Verkooppunt aan te bieden, met uitsluiting van alle leveringsdiensten die op de datum van dit document geen deel uitmaken van de Knowhow.</p>
<p>Er wordt uitdrukkelijk aan herinnerd dat de lijst van de Diensten kan evolueren om rekening te houden met de evolutie van de markt, wat de Franchisenemer aanvaardt. De Franchisegever kan deze lijst aldus eenzijdig wijzigen, uitbreiden of bepaalde Diensten tijdelijk of definitief schrappen.</p>
<p><strong>4-3 </strong>Er wordt uitdrukkelijk aan herinnerd dat de lijst van de Producten en/of de Diensten kan evolueren om rekening te houden met de behoeften van de markt en de evolutie van de concurrentie. De Franchisegever kan deze lijsten aldus eenzijdig wijzigen, uitbreiden of bepaalde Producten en/of Diensten tijdelijk of definitief schrappen. Hij kan de bijgewerkte lijst van de Producten en/of de Diensten aan de Franchisenemer meedelen.</p>
<h3>C - HAAR ACTIVITEITEN (artikel X.28, § 1, 2°, c, van het Belgische Wetboek van economisch recht)</h3>
<p class="dip-intro">De vennootschap Asima verleent aan de franchisenemers van het netwerk diensten in België, waarvan de inhoud in de voorgestelde Overeenkomst is uiteengezet en die met name betrekking hebben op:</p>
<ul>
<li>de licentie op het Merk en de terbeschikkingstelling van het Uithangbord;</li>
<li>de terbeschikkingstelling van de knowhow door de overhandiging van het Operationeel Handboek en de opleiding;</li>
<li>de bijstand bij de toepassing van de Knowhow;</li>
</ul>
<p>dit alles onder de voorwaarden bepaald in de Overeenkomst.</p>
<h3>D - INFORMATIE OVER DE ALGEMENE TOESTAND VAN DE MARKT VAN DE PRODUCTEN EN DIENSTEN DIE HET VOORWERP VAN DE VOORGESTELDE OVEREENKOMST UITMAKEN EN DE ONTWIKKELINGSVOORUITZICHTEN</h3>
<h4>1 - De markt van de activiteit van de Franchisegever (artikel X.28, § 1, 2°, g, van het WER)</h4>
<p>Deze informatie betreft de historiek, de staat en de vooruitzichten van de algemene en lokale markt waarop de activiteit van de Franchisegever betrekking heeft.</p>
<p>Deze informatie is opgenomen in <strong>Bijlage 3</strong> bij dit document.</p>
<h4>2 - Het marktaandeel van de Franchisegever (artikel X.28, § 1, 2°, h, van het WER)</h4>
<p>Deze informatie betreft de historiek, de staat en de vooruitzichten van het marktaandeel van het netwerk van de Franchisegever, zowel op de lokale als op de algemene markt.</p>
<p>Deze informatie is opgenomen in <strong>Bijlage 3</strong> bij dit document.</p>
<p>De Franchisegever overhandigt aan de Franchisenemer een algemene marktsituatie in de zin van artikel X.28 van het WER.</p>
<p>Deze situatie wordt opgesteld door een externe dienstverlener, met name op basis van de kennis die deze dienstverlener heeft verworven inzake het verzamelen en voorstellen van de relevante gegevens die door de geldende wet zijn voorgeschreven. Een grondige marktstudie op basis van een vooraf bepaalde locatie zal worden opgesteld vóór de ondertekening van de huurovereenkomst. Deze studie kan dus geen integrerend deel uitmaken van dit DIP, aangezien de definitieve zone nog niet is bepaald.</p>
<p>De aandacht van de Franchisenemer wordt erop gevestigd dat deze situatie uitsluitend bestaat in het verstrekken van ruwe gegevens over de algemene markt van de Producten en/of de Diensten. Deze gegevens hebben enerzijds betrekking op de bevolking van de zone en anderzijds op de in de zone gevestigde concurrentie.</p>
<p>De Kandidaat begrijpt dat deze aldus samengebrachte gegevens, aangezien zij ruw zijn, niet kunnen worden beschouwd als een marktstudie met aanbevelingen en/of voldoende elementen om zijn hypothesen inzake activiteit en omzet op te bouwen en/of de markt te begrijpen waarop de Kandidaat zich zal vestigen.</p>
<p><strong>De Kandidaat erkent dat het hem toekomt, om zijn toestemming tot het overwogen project te vervolmaken, verder dan de algemene marktsituatie die de Franchisegever hem overeenkomstig de wet heeft overhandigd, zich te informeren en de studie van de markt van de gefranchiseerde activiteit zo nodig te verdiepen.</strong></p>
<p><strong>Hij zal de markt dus persoonlijk bestuderen en meer bepaald, verder dan de lijst van concurrenten die de Franchisegever in de algemene marktsituatie heeft overhandigd, de concurrerende ondernemingen, hun positionering en hun dynamiek identificeren, evenals de algemene kenmerken van de vraag, en deze gegevens met elkaar vergelijken om zijn kennis van de algemene markt te vervolmaken.</strong></p>
<p><strong>In dit verband zal de Franchisenemer zijn eigen onderzoek verrichten om zijn kennis van de markt van de activiteit van de Franchisegever te vervolmaken.</strong></p>
<p><strong>De Franchisenemer erkent volledig geïnformeerd te zijn en aanvaardt dat aanpassingen of wijzigingen vereist zouden kunnen zijn naargelang van zijn specifieke kenmerken, en dat de voorgestelde Overeenkomst bijgevolg specifieke bepalingen bevat inzake het terugkoppelen van informatie en het aanpassen van de Knowhow, waaraan hij actief zal deelnemen.</strong></p>
<h3>E- INFORMATIE OVER DE TOESTAND VAN DE LOKALE MARKT EN DE ONTWIKKELINGSVOORUITZICHTEN ERVAN</h3>
<p>(Artikel X.28 van het Wetboek van economisch recht, §1, 2°, g) en h))</p>
<p>Deze informatie is opgenomen in <strong>Bijlage 4</strong> bij dit document.</p>
<p>De Franchisegever overhandigt aan de Franchisenemer en aan de Vennoot een situatie van de lokale markt in de zin van artikel X.28 van het WER.</p>
<p>Deze situatie werd opgesteld door een externe dienstverlener, met name op basis van de kennis die deze dienstverlener heeft verworven inzake het verzamelen en voorstellen van de relevante gegevens die door de geldende wet zijn voorgeschreven.</p>
<p>De aandacht van de Franchisenemer werd erop gevestigd dat deze situatie uitsluitend bestaat in het verstrekken van ruwe gegevens over de lokale markt. Deze gegevens hebben enerzijds betrekking op de bevolking van de zone en anderzijds op de in de zone gevestigde concurrentie.</p>
<p>De Kandidaat begrijpt dat deze aldus samengebrachte gegevens, aangezien zij ruw zijn, niet kunnen worden beschouwd als een marktstudie met aanbevelingen en/of voldoende elementen om hypothesen inzake activiteit en omzet op te bouwen en/of de markt te begrijpen waarop hij zich zal vestigen.</p>
<p><strong>Daarom komt het hem toe, in zijn hoedanigheid van zelfstandig handelaar, verder dan de situatie van de lokale markt die de Franchisegever hem overeenkomstig de wet heeft overhandigd, zich te informeren en de studie van zijn verzorgingsgebied zo nodig te verdiepen door een marktstudie uit te voeren of te laten uitvoeren.</strong></p>
<p><strong>Hij zal zijn verzorgingsgebied dus persoonlijk bestuderen en meer bepaald, verder dan de lijst van concurrenten die de Franchisegever in de marktsituatie heeft overhandigd, de concurrerende ondernemingen identificeren die in zijn verzorgingsgebied gevestigd zijn of er diensten verlenen die met de Diensten concurreren, om zijn kennis van de lokale markt te vervolmaken. </strong></p>
<p class="dip-intro"><strong>In dit verband zal de Franchisenemer zijn eigen onderzoek verrichten om zijn kennis van zijn lokale markt te vervolmaken.</strong></p>
<h3>F - DE RESULTATEN VAN DE PERSOON DIE HET RECHT VERLEENT (artikel X.28, § 1, 2°, e, van het Wetboek van economisch recht)</h3>
<p>In <strong>Bijlage 5</strong> bij dit document worden de laatste drie jaarrekeningen van de vennootschap Asima (BV) verstrekt.</p>
<p>De Franchisenemer heeft begrepen dat de jaarrekeningen van Asima (BV) hem enkel informeren over de financiële gezondheid van de Franchisegever en geen aanwijzingen geven over de resultaten van de exploitatie van het Merk en van de Knowhow.</p>
<h2>II - DE INTELLECTUELE EIGENDOMSRECHTEN WAARVAN HET GEBRUIK WORDT TOEGESTAAN</h2>
<p>(Artikel X.28 van het Wetboek van economisch recht, §1, 2°, d))</p>
<p>De intellectuele eigendomsrechten waarvan het gebruik wordt toegestaan, zijn opgenomen in Bijlage 2.</p>
<h2>III- DE ERVARING MET COMMERCIËLE SAMENWERKING EN DE ERVARING MET DE EXPLOITATIE VAN DE COMMERCIËLE FORMULE BUITEN EEN COMMERCIËLE SAMENWERKINGSOVEREENKOMST</h2>
<p>(Artikel X.28 van het Wetboek van economisch recht, §1, 2°, f))</p>
<p class="dip-intro"><strong>NIHIL voor België. </strong></p>
<h2>IV - VOORSTELLING VAN HET EXPLOITATIENETWERK L’ATELIER BY</h2>
<p>(Artikel X.28 van het Wetboek van economisch recht, §1, 2°, i) en j))</p>
<h3>A - EVOLUTIE VAN HET NETWERK VAN UITBATERS</h3>
<p>De gedetailleerde lijst van de leden van het Netwerk is opgenomen in <strong>Bijlage 6</strong>.</p>
<h3>B- LIJST VAN DE ONDERNEMINGEN DIE TOT HET NETWERK BEHOREN</h3>
<h4>1 - Ondernemingen als dochteronderneming of bijkantoor</h4>
<ul>
<li><strong><u>België </u>:</strong></li>
</ul>
<p>Er bestaat op dit ogenblik geen enkele dochteronderneming of geen enkel bijkantoor dat onder het uithangbord in België wordt geëxploiteerd.</p>
<ul>
<li><strong><u>Andere landen:</u></strong></li>
</ul>
<p>Er bestaat geen enkele dochteronderneming of geen enkel bijkantoor dat onder het Uithangbord wordt geëxploiteerd in andere landen dan de hierboven bedoelde.</p>
<h4>2.- Ondernemingen die in franchise exploiteren</h4>
<ul>
<li><strong><u>In België:</u></strong></li>
</ul>
<p>Er bestaan op heden <strong>{{ reseau_franchises }}</strong> Verkooppunten onder het Uithangbord, op grond van een franchiseovereenkomst, op het grondgebied van België.</p>
<ul>
<li><strong><u>Zie bijlage 6</u></strong></li>
</ul>
<h3>C - AANTAL UITBATERS DIE TOT HET NETWERK BEHOREN OVER DE LAATSTE DRIE JAAR (artikel X.28, § 1, 2°, i, en j, van het Belgische Wetboek van economisch recht)</h3>
<h4>1 - Het aantal uitbaters dat op grond van een franchiseovereenkomst deel uitmaakt van het netwerk, over de laatste drie jaar, is het volgende:</h4>
<table><thead><tr><td><strong>JAAR</strong></td><td><strong>BELGIË</strong></td></tr></thead><tr><td><strong>2025</strong></td><td></td></tr><tr><td>Leden van het netwerk</td><td>2</td></tr><tr><td>Gesloten overeenkomsten</td><td>1</td></tr><tr><td>Beëindigd door L’ATELIER BY</td><td>0</td></tr><tr><td>Beëindigd door leden</td><td>0</td></tr><tr><td>Niet hernieuwd</td><td>0</td></tr><tr><td><strong>2024</strong></td><td></td></tr><tr><td>Leden van het netwerk</td><td>2</td></tr><tr><td>Gesloten overeenkomsten</td><td>0</td></tr><tr><td>Beëindigd door L’ATELIER BY</td><td>0</td></tr><tr><td>Beëindigd door leden</td><td>0</td></tr><tr><td>Niet hernieuwd</td><td>0</td></tr><tr><td><strong>2023</strong></td><td></td></tr><tr><td>Leden van het netwerk</td><td>2</td></tr><tr><td>Gesloten overeenkomsten</td><td>0</td></tr><tr><td>Beëindigd door L’ATELIER BY</td><td>0</td></tr><tr><td>Beëindigd door leden</td><td>0</td></tr><tr><td>Niet hernieuwd</td><td>0</td></tr></table>
<h3>D. VOORUITZICHTEN INZAKE EVOLUTIE EN EXPANSIE VAN HET NETWERK (artikel X.28, § 1, 2°, i, van het WER)</h3>
<p>Vooruitzicht van de opening van 2 winkels per jaar vanaf 2025.</p>
<h3>E. BEËINDIGING VAN DE CONTRACTUELE RELATIES MET FRANCHISENEMERS OF LICENTIEHOUDERS IN DE LOOP VAN HET JAAR VOORAFGAAND AAN DE DATUM VAN OVERHANDIGING VAN DIT DOCUMENT.</h3>
<p class="dip-intro"><strong>NIHIL voor België. </strong></p>
<h2>HOOFDSTUK II - INFORMATIE OVER HET ONDERNEMINGSPROJECT VAN DE KANDIDAAT-FRANCHISENEMER</h2>
<p>Dit DIP geeft hieronder de door de wet vereiste contractuele informatie weer. De Overeenkomst wordt evenwel in haar geheel ter kennis van de Kandidaat gebracht, die aldus de gelegenheid heeft er volledige kennis van te nemen, de draagwijdte van de verplichtingen van de Overeenkomst te vatten, hun tegenprestaties en het evenwicht van de wederzijdse verplichtingen te beoordelen, om erover te onderhandelen alvorens ze vrij te aanvaarden. Daartoe is het ontwerp van Overeenkomst opgenomen in <strong>Bijlage 7</strong> bij dit DIP.</p>
<p>De aandacht van de Franchisenemer wordt nog meer in het bijzonder gevestigd op de onderstaande clausules, die de wetgever specifiek ter kennis van hem heeft willen brengen wegens hun draagwijdte voor hem, die als aanzienlijk werd beoordeeld.</p>

<h2>I - JURIDISCHE INFORMATIE</h2>
<h3>1) DE BELANGRIJKSTE BEPALINGEN VAN DE OVEREENKOMST (artikel X.28, § 1, 1°, van het Belgische Wetboek van economisch recht)</h3>
<h3>A - JURIDISCHE KWALIFICATIE VAN DE VOORGESTELDE OVEREENKOMST</h3>
<p class="dip-intro">Tekst van de artikelen 1.1 en 1.2 van de Overeenkomst:</p>
<p><em>“ </em><strong><em>1.1 Franchiseverlening</em></strong></p>
<p><em>De Franchisegever verleent aan de Franchisenemer, die aanvaardt, volgens de bepalingen en voorwaarden van de Overeenkomst, het recht en de verplichting om de Diensten te verrichten en de Producten te verdelen, onder het Uithangbord, volgens de Knowhow, in en vanuit het Verkooppunt, met het genot van de bijstand van de Franchisegever zoals omschreven in artikel 4 hieronder en van de licentie op het Merk.</em></p>
<p class="dip-intro"><strong><em>1.2 Specifiek karakter van de franchiseverlening </em></strong></p>
<p><em>Deze franchise wordt specifiek verleend voor het Verkooppunt aangeduid in artikel 23 van de Overeenkomst, dat uitsluitend voor de uitbating van de franchise moet worden bestemd. </em></p>
<p><em>De Franchisenemer mag op het Grondgebied geen ander Verkooppunt openen dan het Verkooppunt waarvan het adres in artikel 23 van de Overeenkomst is vermeld. Hij mag zijn activiteit niet verplaatsen of overbrengen naar een ander pand of een andere locatie, behoudens voorafgaand schriftelijk akkoord van de Franchisegever en het opstellen van een specifiek addendum bij de Overeenkomst”.</em></p>
<h3>B - DUUR, VOORWAARDEN VOOR HERNIEUWING EN BEËINDIGING VAN DE OVEREENKOMST (artikel X.28, § 1, 1°, f van het Belgische Wetboek van economisch recht)</h3>
<h4>1 - Duur van de overeenkomst</h4>
<p class="dip-intro">Tekst van artikel 2.1 van de Overeenkomst:</p>
<p><em>“ 2.1 Bepaling van de duur</em></p>
<p><em>De Overeenkomst treedt in werking op de datum bepaald in artikel 25 van de Overeenkomst.</em></p>
<p><em>De duur van de Overeenkomst bedraagt negen (9) jaar te rekenen vanaf die datum, vermeerderd met de termijn die verstrijkt tussen die datum en de datum van opening van het Verkooppunt voor het publiek, die uiterlijk binnen een termijn van 4 maanden na de datum van inwerkingtreding van de Overeenkomst moet plaatsvinden. </em></p>
<p><em>Zij blijft van kracht tot aan de Einddatum, de datum waarop zij ophoudt gevolgen te hebben.</em></p>
<p><em>Vanaf de opening van het Verkooppunt verbindt de Franchisenemer zich ertoe het Verkooppunt gedurende de duur van de Overeenkomst en volgens de vereiste openingsuren open te houden”.</em></p>
<h4>2 - Geen hernieuwing</h4>
<p class="dip-intro">Tekst van artikel 2.2 van de Overeenkomst:</p>
<p><em>“ De Overeenkomst kan niet stilzwijgend worden hernieuwd. De relaties tussen de Partijen nemen van rechtswege een einde op de Einddatum, tenzij de Partijen een nieuwe overeenkomst sluiten, en dit zonder formaliteiten of vergoedingen van welke zijde ook.</em></p>
<p><em>Indien, niettegenstaande wat voorafgaat, de relaties tussen de Partijen gedurende een termijn van ten minste drie (3) maanden na de Einddatum worden voortgezet, ook al hebben zij geen nieuwe overeenkomst gesloten, wordt uitdrukkelijk overeengekomen dat de bepalingen van de Overeenkomst van toepassing blijven, waarbij de tussen hen bestaande overeenkomst evenwel een overeenkomst van onbepaalde duur wordt. Elk van de Partijen kan die overeenkomst dan op elk ogenblik beëindigen, mits naleving van een opzegtermijn van zes (6) maanden”.</em></p>
<h4>3 - Voorwaarden voor beëindiging</h4>
<p class="dip-intro">Tekst van artikel 12 van de Overeenkomst:</p>
<p class="dip-intro"><strong><em>“ 12.1 Beëindiging van de Overeenkomst door de Franchisegever</em></strong></p>
<p class="dip-intro"><strong><em>12.1.1 Beëindiging zonder voorafgaande ingebrekestelling</em></strong></p>
<p><em>Om het netwerk en het imago van het Merk te beschermen, en dus de Franchisenemer het rustige genot van de uitbating van het Verkooppunt tijdens de uitvoering van de Overeenkomst te waarborgen, brengt de Franchisegever de Franchisenemer bij Kennisgeving op de hoogte van de toepassing van dit ontbindend beding, zonder voorafgaande ingebrekestelling en zonder gerechtelijke procedure, in geval van een ernstige tekortkoming van de Franchisenemer aan zijn contractuele verplichtingen, zoals hierna limitatief opgesomd:</em></p>
<ul>
<li><em>Indien de Franchisenemer, bij zijn kandidatuur of in enig bijgevoegd document, aan de Franchisegever informatie heeft verstrekt die valse of misleidende verklaringen bevat, of enig wezenlijk feit dat van belang is voor de contractuele relatie heeft verzwegen;</em></li>
<li><em>In geval van tendentieuze en/of misleidende of valse communicatie, met name aan andere Franchisenemers van het Netwerk en aan derden, en/of van een poging tot destabilisatie van het Netwerk zoals omschreven in artikel 5.2.9 van de Overeenkomst; </em></li>
<li><em>In geval van schending van de bepalingen van de Overeenkomst inzake exclusieve bevoorrading;</em></li>
<li><em>In geval van schending van de wettelijke en contractuele regels inzake hygiëne, netheid en reiniging;</em></li>
<li><em>In geval van niet-naleving van een van de bepalingen van de artikelen 11 (Overdracht van de Overeenkomst), 13 (Niet-concurrentie) of 14 (Vertrouwelijkheid).</em></li>
</ul>
<p class="dip-intro"><strong><em>12.1.2 Beëindiging met voorafgaande ingebrekestelling</em></strong></p>
<p class="dip-intro"><em>Buiten de hierboven bedoelde gevallen, in geval van niet-uitvoering of tekortkoming door de Franchisenemer aan om het even welke van zijn verplichtingen die niet in artikel 12.1.1 hierboven zijn opgesomd, te weten:</em></p>
<ul>
<li><em>artikel 1.2 van de Overeenkomst betreffende het specifieke karakter van de franchiseverlening;</em></li>
<li><em>artikel 1.4 van de Overeenkomst betreffende de territorialiteit van de activiteit;</em></li>
<li><em>artikel 3.2.2 van de Overeenkomst betreffende het gebruik van het Merk;</em></li>
<li><em>artikel 3.2.3 van de Overeenkomst betreffende de ontwikkeling van de bekendheid van het Merk;</em></li>
<li><em>artikel 3.2.4 van de Overeenkomst betreffende de inbreuken op het gebruik van het Merk;</em></li>
<li><em>artikel 3.2.5 van de Overeenkomst betreffende de uithangborden;</em></li>
<li><em>artikel 3.2.6 van de Overeenkomst betreffende het Grafisch Charter, de Communicatiedragers en het Handelsdrukwerk;</em></li>
<li><em>artikel 3.2.7 van de Overeenkomst betreffende de vermelding van de hoedanigheid van zelfstandig handelaar;</em></li>
<li><em>artikel 4.1.1 van de Overeenkomst betreffende de initiële opleiding (en door verwijzing artikel 26.3.1 van de Overeenkomst);</em></li>
<li><em>artikel 4.1.2 van de Overeenkomst betreffende de permanente opleiding (en door verwijzing artikel 26.3.2 van de Overeenkomst);</em></li>
<li><em>artikel 4.2 van de Overeenkomst betreffende het Operationeel Handboek;</em></li>
<li><em>artikel 4.3.1 van de Overeenkomst betreffende de bijstand bij de keuze van de locatie van het Verkooppunt door de Franchisenemer;</em></li>
<li><em>artikel 4.3.2 van de Overeenkomst betreffende de bijstand bij de inrichting en de decoratie van het Verkooppunt;</em></li>
<li><em>artikel 4.4.1 van de Overeenkomst betreffende de IT-bijstand en de gegevens;</em></li>
<li><em>artikel 4.4.2 van de Overeenkomst betreffende de animatie van het Netwerk;</em></li>
<li><em>artikel 4.4.3 van de Overeenkomst betreffende de bezoeken en onderzoeken;</em></li>
<li><em>artikel 4.5 van de Overeenkomst betreffende de lanceringsperiode;</em></li>
<li><em>artikel 5.1.1 van de Overeenkomst betreffende de algemene eerbiediging van het imago van het Merk en van de Knowhow;</em></li>
<li><em>artikel 5.1.2 van de Overeenkomst betreffende de verkoop en de verkoopbevordering;</em></li>
<li><em>artikel 5.2.1 van de Overeenkomst betreffende de administratieve vergunningen en aangiften;</em></li>
<li><em>artikel 5.2.2 van de Overeenkomst betreffende de naleving van de wettelijke en reglementaire verplichtingen en de contractuele normen;</em></li>
<li><em>artikel 5.2.3 van de Overeenkomst betreffende het personeel van de Franchisenemer;</em></li>
<li><em>artikel 5.2.4 van de Overeenkomst betreffende de exclusiviteit van de activiteit van de Franchisenemer;</em></li>
<li><em>artikel 5.2.5 van de Overeenkomst betreffende de verzekeringen;</em></li>
<li><em>artikel 5.2.6 van de Overeenkomst betreffende de promotie en de verspreiding van de Diensten en Producten op het internet;</em></li>
<li><em>artikel 5.2.7 van de Overeenkomst betreffende het doorgeven van informatie;</em></li>
<li><em>artikel 5.2.8 van de Overeenkomst betreffende de gedragsregels;</em></li>
<li><em>artikel 5.2.9 van de Overeenkomst betreffende de audit en de informatie;</em></li>
<li><em>artikel 6 van de Overeenkomst betreffende de Producten en Diensten;</em></li>
<li><em>artikel 7.1 van de Overeenkomst betreffende de lanceringscommunicatie (en door verwijzing artikel 26.4.1 van de Overeenkomst);</em></li>
<li><em>artikel 7.2 van de Overeenkomst betreffende de lokale communicatie (en door verwijzing artikel 26.4.2 van de Overeenkomst);</em></li>
<li><em>artikel 7.3 van de Overeenkomst betreffende de digitale communicatie (en door verwijzing artikel 26.4.3 van de Overeenkomst);</em></li>
<li><em>artikel 8.1 van de Overeenkomst betreffende de forfaitaire initiële vergoeding (en door verwijzing artikel 26.1.1 van de Overeenkomst);</em></li>
<li><em>artikel 8.2.1 van de Overeenkomst betreffende de merkvergoeding (en door verwijzing artikel 26.2.1 van de Overeenkomst);</em></li>
<li><em>artikel 8.2.2 van de Overeenkomst betreffende de bijstandsvergoeding (en door verwijzing artikel 26.2.2 van de Overeenkomst);</em></li>
<li><em>artikel 8.3.1 van de Overeenkomst betreffende de betalingsmodaliteiten;</em></li>
<li><em>artikel 8.3.4 van de Overeenkomst betreffende de bankgarantie (en door verwijzing artikel 27 van de Overeenkomst);</em></li>
<li><em>artikel 9 van de Overeenkomst betreffende de onafhankelijkheid van de Franchisenemer;</em></li>
<li><em>artikel 24 van de Overeenkomst betreffende de uitvoeringstermijn van de werken,</em></li>
<li><em>of aan enige andere verplichting van de Overeenkomst, of in geval van handelingen van de Franchisenemer die de Franchisegever schade kunnen berokkenen, </em></li>
</ul>
<p><em>kan deze laatste, na een Kennisgeving aan de Franchisenemer die binnen een termijn van 1 (één) maand zonder gevolg is gebleven, de Overeenkomst van rechtswege beëindigen door een nieuwe Kennisgeving, en dit zonder gerechtelijke formaliteit. </em></p>
<p><em>De beëindiging heeft uitwerking vanaf de aanbieding van deze tweede Kennisgeving aan de Franchisenemer.</em></p>
<p class="dip-intro"><strong><em>12.2 Beëindiging van de Overeenkomst door de Franchisenemer</em></strong></p>
<p><em>Wederkerig, en in het belang van het evenwicht tussen de rechten en verplichtingen van de Partijen, brengt de Franchisenemer de Franchisegever bij Kennisgeving op de hoogte van de toepassing van dit ontbindend beding, na een voorafgaande ingebrekestelling die bij Kennisgeving aan de Franchisegever is gericht en die de binnen een termijn van dertig (30) dagen uit te voeren verplichting aanwijst, in geval van een tekortkoming van de Franchisegever aan zijn contractuele verplichtingen, zoals hierna limitatief opgesomd:</em></p>
<ul>
<li><em>In geval van het niet verstrekken van de initiële opleiding omschreven in artikel 4.1.1 van de Overeenkomst;</em></li>
<li><em>In geval van het niet initieel overhandigen van het Operationeel Handboek overeenkomstig artikel 4.2 van de Overeenkomst;</em></li>
<li><em>In geval van het niet ter beschikking stellen van het Merk overeenkomstig artikel 3.1 van de Overeenkomst.</em></li>
</ul>
<p class="dip-intro"><strong><em>12.3 Dwangsom</em></strong></p>
<p><em>In geval van niet-uitvoering door de Franchisenemer van om het even welke verplichting die de Overeenkomst hem oplegt, is de Franchisenemer aan de Franchisegever een bedrag van vijfhonderd euro (500 €) per dag vertraging en per tekortkoming verschuldigd, onverminderd de schadevergoeding die de Franchisegever daarnaast kan vorderen om de door de niet-uitvoering geleden schade volledig te herstellen. </em></p>
<p><em>Dit bedrag is verschuldigd binnen vijftien (15) dagen na de Kennisgeving, door de Franchisegever aan de Franchisenemer en/of de Vennoot gericht, van een ingebrekestelling om zijn contractuele verplichtingen na te komen”.</em></p>
<h3>C - DE VOORWAARDEN VOOR OVERDRACHT VAN DE OVEREENKOMST (artikel X.28, § 1, 1°, a en h van het Belgische Wetboek van economisch recht)</h3>
<p class="dip-intro"><strong><u>1 - Persoonlijk karakter van de Overeenkomst</u></strong></p>
<p class="dip-intro">Tekst van artikel 10 van de Overeenkomst:</p>
<p><em>“</em><strong><em> 10 PERSOONLIJK KARAKTER VAN DE FRANCHISEOVEREENKOMST</em></strong></p>
<p><em>10.1 De Overeenkomst werd gesloten met het oog op de persoon van de Vennoot, die de meerderheid van het kapitaal van de Franchisenemer aanhoudt en wiens persoonlijke kwaliteiten voor de Franchisegever een van de essentiële redenen vormen om de Overeenkomst te ondertekenen. Interne overdrachten van aandelen (te weten tussen aandeelhouders van de vennootschap van de Franchisenemer) alsook overdrachten aan vennootschappen waarover de Vennoot de controle heeft in de zin van het Wetboek van vennootschappen en verenigingen zijn toegestaan mits Kennisgeving van de overdracht aan de Franchisegever en voor zover de Vennoot er gedurende de Overeenkomst de controle over behoudt. </em></p>
<p><em>10.2 De Overeenkomst wordt “intuitu personae” gesloten, maar het intuitu personae is niet wederkerig, aangezien de Franchisenemer heeft gecontracteerd op grond van de Knowhow en het Merk, en geldt uitsluitend in hoofde van de Franchisegever ten aanzien van de Franchisenemer.</em></p>
<p><em>Bijgevolg hebben wijzigingen die zich in de persoon van de Franchisegever zouden kunnen voordoen, zoals bijvoorbeeld fusie, splitsing, overname, gedeeltelijke inbreng van activa, overdracht, overbrenging naar een dochtervennootschap en elk juridisch of commercieel akkoord met een derde, geen gevolg voor het bestaan of de uitvoering van de Overeenkomst”.</em></p>
<p class="dip-intro"><strong><u>2 - Goedkeuring en voorkooprecht</u></strong></p>
<p class="dip-intro">Tekst van artikel 11 van de Overeenkomst:</p>
<p>“ <strong><em>11 GOEDKEURING EN VOORKOOPRECHT </em></strong></p>
<p class="dip-intro"><strong><em>11.1 Kennisgevingen</em></strong></p>
<p><em>11.1.1 De Franchisenemer of de Vennoot, naargelang de voorgenomen verrichting de ene of de andere betreft, verbindt zich ertoe de Franchisegever bij Kennisgeving op de hoogte te brengen van elk ontwerp van verrichting die tot doel of tot gevolg zou hebben de Overeenkomst rechtstreeks of onrechtstreeks, onmiddellijk of op termijn over te dragen, zoals met name elke overdracht van de Overeenkomst, van de handelszaak of van de effecten van de Vennoot in het maatschappelijk kapitaal van de Franchisenemer, opdat de Franchisegever de verrichting al dan niet kan goedkeuren.</em></p>
<p><em>11.1.2 Zo spoedig mogelijk, en uiterlijk binnen een termijn van 45 dagen na de bevestiging van de modaliteiten van de voorgenomen verrichting, moet de Franchisenemer of de Vennoot, per aangetekende brief met ontvangstbewijs, de Franchisegever de aard en de volledige voorwaarden van de voorgenomen verrichting meedelen, en daarbij het originele document voegen dat in voorkomend geval het van enige derde ontvangen bod bevat, of een eensluidend verklaard afschrift van dat document, samen met alle documenten die aan dat bod zijn voorafgegaan, eraan zijn toegevoegd of het hebben aangevuld.</em></p>
<p class="dip-intro"><em>11.1.3 Die Kennisgeving moet ten minste vermelden:</em></p>
<ul>
<li><em>De volledige identiteit en de hoedanigheid van de verkrijger, begiftigde, begunstigde of derde-medecontractant van de Vennoot of van de Franchisenemer;</em></li>
<li><em>De gedetailleerde uiteenzetting van de beweegredenen van de betrokken partijen;</em></li>
<li><em>De voorziene prijs en betalingsvoorwaarden;</em></li>
<li><em>In voorkomend geval, een door elke kandidaat behoorlijk ingevuld en ondertekend kandidatuurdossier voor de franchise, met de verbintenis alle verplichtingen van de franchiseovereenkomst na te leven of de geldende standaardfranchiseovereenkomst te ondertekenen, indien de Kennisgeving plaatsvindt vóór het einde van de gevolgen van de Overeenkomst;</em></li>
<li><em>Het principeakkoord van de eventueel betrokken financiële instelling(en) alsook de beschrijving van de financiering van de verrichting;</em></li>
<li><em>Het voorgenomen ontwerp van akte, met inbegrip van de voor de verrichting voorziene prijs en betalingsvoorwaarden, houdende akkoord tussen de partijen onder de opschortende voorwaarde van de goedkeuring door de Franchisegever, waarbij het ontwerp van akte verplicht, waarvoor de Franchisenemer en de Vennoot zich sterk maken, de aan de verkrijger gerichte vermelding bevat van het bestaan van het voorkooprecht van de Franchisegever, waarvan de derde-verkrijger bijgevolg geacht wordt kennis te hebben;</em></li>
<li><em>Indien het ontwerp van overdracht betrekking heeft op de aandelen van de Franchisenemer, de bijgewerkte lijst van de vennoten/aandeelhouders van de Franchisenemer, de verdeling van het maatschappelijk kapitaal, de bijgewerkte statuten, de bestaande overeenkomsten tussen vennoten/aandeelhouders, de rekening-courantovereenkomsten, de laatste balans, de laatste boekhoudkundige staat, en de rechten van welke aard ook die aan derden op die aandelen zouden zijn toegekend.</em></li>
</ul>
<p class="dip-intro"><strong><em>11.2 Goedkeuring van de opvolger</em></strong></p>
<p><em>Indien de Franchisenemer of de Vennoot een verrichting ter Kennis brengt op grond van artikel 11.1 hierboven, vat de Franchisegever de goedkeuringsprocedure aan op basis van een ernstig en volledig ontwerp dat ten minste de in artikel 11.1.3 hierboven bedoelde informatie bevat. </em></p>
<p><em>Bij ontvangst van de kennisgeving van bovenstaande gegevens beschikt de Franchisegever over een termijn van dertig (30) dagen om de partijen zijn akkoord of zijn weigering mee te delen, onverminderd de toepassing van artikel 11.3 hierna. Het stilzwijgen van de Franchisegever binnen de termijn van dertig (30) dagen geldt als afwijzing van het goedkeuringsverzoek. </em></p>
<p><em>De Franchisegever is gehouden zijn beslissing tot weigering van het goedkeuringsverzoek in voorkomend geval te motiveren.</em></p>
<p><em>In geval van goedkeuring door de Franchisegever beschikt de Franchisenemer of de Vennoot over een termijn van vijfenveertig (45) dagen om de voorgenomen verrichting tegen de voorziene voorwaarden te verwezenlijken. Bij gebreke daarvan moet de Franchisenemer of de Vennoot de Franchisegever opnieuw van de voorgenomen verrichting op de hoogte brengen onder de voorwaarden bepaald in artikel 11.1 hierboven.</em></p>
<p class="dip-intro"><strong><em>11.3 Voorkooprecht van de Franchisegever</em></strong></p>
<p><em>In alle gevallen opgesomd in de paragrafen 11.1 tot 11.2 hierboven beschikt de Franchisegever over een voorkooprecht dat hem toelaat het betrokken goed of de betrokken goederen te verwerven, voor zichzelf of voor elke natuurlijke of rechtspersoon die hij in zijn plaats wenst te stellen, tegen de in het ontwerp bedongen voorwaarden.</em></p>
<p><em>De Franchisegever beschikt over een termijn van dertig (30) dagen vanaf de ontvangst van de Kennisgeving van het door de Franchisenemer met het oog op de goedkeuring overgemaakte ontwerp om de Franchisenemer bij Kennisgeving van zijn beslissing op de hoogte te brengen, die gepaard kan gaan met een verzoek om een financiële waarborg door de Franchisenemer en/of de Vennoot voor de financiële verbintenissen van de overnemer of huurder-beheerder. Het uitblijven van een antwoord van de Franchisegever binnen een termijn van dertig (30) dagen geldt als afstand van de uitoefening van het voorkooprecht. </em></p>
<p><em>Indien de Franchisegever beslist zijn voorkooprecht uit te oefenen, beschikt hij over een termijn van vijfenveertig (45) dagen vanaf die Kennisgeving om elke akte te ondertekenen en al het nodige te doen voor de daadwerkelijke uitoefening van de voorkoop. Het voorkooprecht wordt uitgeoefend tegen de bijzondere voorwaarden inzake rechten en prijs die door de Franchisenemer ter Kennis zijn gebracht.</em></p>
<p><em>De Franchisenemer verleent de Franchisegever eveneens een voorkooprecht, onder de hiervoor bedoelde voorwaarden, dat hem toelaat de handelszaak te verwerven, voor zichzelf of voor elke natuurlijke of rechtspersoon die hij in zijn plaats wenst te stellen, en/of de uitbating van het Verkooppunt over te nemen, zodra hij de hoedanigheid van Franchisenemer heeft verloren (in voorkomend geval ten gevolge van een faillissement). De Franchisenemer verbindt zich ertoe in de akte van verwerving van de handelszaak, of in de handelshuurovereenkomst die voor de uitbating van het Verkooppunt wordt gesloten, een mogelijkheid tot indeplaatsstelling/overdracht op te nemen ten gunste van de Franchisegever of van elke derde aan wie de Franchisegever het voordeel van de franchiseovereenkomst zou toekennen, en dit kosteloos</em> ”.</p>
<h3>D - HET TOEPASSINGSGEBIED VAN DE EXCLUSIVITEITEN (artikel X.28, § 1, 1°, i van het Belgische Wetboek van economisch recht)</h3>
<h4>1 - Territoriale exclusiviteit</h4>
<p class="dip-intro">Tekst van de artikelen 1.3 en 1.4 van de Overeenkomst:</p>
<p class="dip-intro"><strong><em>“ 1.3 Exclusiviteit van het Uithangbord </em></strong></p>
<p><em>De Overeenkomst verleent de Franchisenemer een exclusiviteit op het gebruik van het Merk voor het verrichten van de Diensten en de verspreiding van de Producten in of vanuit het Verkooppunt, onder het Uithangbord op het Grondgebied, waarbij deze exclusiviteit geldt voor de volledige duur van de Overeenkomst.</em></p>
<p><em>De aan de Franchisenemer verleende exclusiviteit is een exclusiviteit van het Uithangbord. Bijgevolg mag de Franchisegever binnen het Grondgebied geen nieuwe Verkooppunten onder het Uithangbord vestigen, noch in de vorm van een merklicentie, een franchise, een bijkantoor of een dochtervennootschap, noch via enig ander juridisch middel dat van de franchise verschilt.</em></p>
<p><em>Daarentegen erkent en aanvaardt de Franchisenemer uitdrukkelijk dat de Producten en de Diensten op het Grondgebied door de Franchisegever kunnen worden verspreid, rechtstreeks of onrechtstreeks via derden, voor zover dit niet gebeurt in of vanuit monomerk-Verkooppunten die onder het Uithangbord worden uitgebaat en voor zover die verspreiding geen gebruik maakt van de door de Franchisenemer aangeboden Diensten en zich tot de Producten beperkt. De Franchisegever is bovendien vrij om de Knowhow geheel of gedeeltelijk te gebruiken onder een ander merk dan het Merk, persoonlijk of door het sluiten van enige overeenkomst met enige derde.</em></p>
<p class="dip-intro"><strong><em>1.4 Territorialiteit van de activiteit</em></strong></p>
<p><em>De Franchisenemer verbindt zich ertoe de door de Franchisegever aan derden toegekende grondgebieden te eerbiedigen, alsook de exclusiviteit die de Franchisegever zich op de andere grondgebieden heeft voorbehouden. In dat verband zal hij er geen actieve verkoopcampagnes voeren (bijvoorbeeld, zonder dat deze lijst volledig is, direct mailing, het verzenden van ongevraagde e-mails, huisbezoeken, reclameboodschappen op de radio, op de televisie, in de pers of op het internet die op een bepaald geografisch doelpubliek zijn gericht)”</em>.</p>
<h4>2 - Exclusieve bevoorrading</h4>
<p class="dip-intro"><strong><u>2-1 - Bevoorrading met Communicatiedragers en Handelsdrukwerk</u></strong></p>
<p class="dip-intro">Tekst van artikel 3.2.6.2 van de Overeenkomst, betreffende het ontwerp van de Communicatiedragers en het Handelsdrukwerk:</p>
<p>“ <strong><em>3.2.6.2 Communicatiedragers en Handelsdrukwerk</em></strong></p>
<p><em>Om de identiteit van het Merk en de homogeniteit van zijn imago te vrijwaren, erkent de Franchisenemer dat het noodzakelijk is dat alle Communicatiedragers en al het Handelsdrukwerk het Merk dragen en exact in overeenstemming zijn met het Grafisch Charter.</em></p>
<p><em>Daarom erkent de Franchisenemer dat het noodzakelijk is dat het ontwerp van alle Communicatiedragers en van al het Handelsdrukwerk in vergelijkbare en performante omstandigheden gebeurt, wat enkel een centralisatie van die taken in handen van de Franchisegever mogelijk maakt. Daarom verbindt de Franchisenemer zich ertoe het Handelsdrukwerk en de Communicatiedragers te laten ontwerpen door de Franchisegever of door elke leverancier die door de Franchisegever exclusief is gerefereerd, tegen de algemene en bijzondere verkoopsvoorwaarden en het tarief die op de datum van de bestelling gelden bij de Franchisegever of de exclusief gerefereerde leverancier(s). </em></p>
<p><em>De Franchisenemer mag de Communicatiedragers en het Handelsdrukwerk laten vervaardigen bij elke door de Franchisegever gerefereerde leverancier of, in voorkomend geval, bij de Franchisegever.</em></p>
<p><em>De Franchisenemer mag de Communicatiedragers en het Handelsdrukwerk eveneens laten vervaardigen bij elke leverancier van zijn keuze, op voorwaarde dat die documenten in overeenstemming zijn met het door de Franchisegever meegedeelde Grafisch Charter. </em></p>
<p><em>De Franchisenemer verbindt zich er in dat geval toe de drukproef en de oplagen vooraf schriftelijk door de Franchisegever te laten goedkeuren, opdat deze laatste zich van de naleving van het Grafisch Charter kan vergewissen; zij worden geacht door de Franchisegever te zijn goedgekeurd bij gebrek aan antwoord van de Franchisegever binnen een termijn van vijftien (15) dagen na de mededeling van de drukproeven en de oplagen door de Franchisenemer aan de Franchisegever. In geval van niet-conformiteit van de Communicatiedragers en/of het Handelsdrukwerk waarop het Merk is weergegeven en die aldus door een niet door de Franchisegever gerefereerde derde zijn vervaardigd, mag de Franchisenemer ze niet gebruiken en is hij gehouden ze op zijn uitsluitende kosten te vernietigen, waarbij hij alleen alle gevolgen draagt. Dit geldt niet indien de Franchisegever zijn afkeuring niet binnen de voorziene termijn van (15) dagen meedeelt. </em></p>
<p><em>De Franchisegever behoudt zich uitdrukkelijk het recht voor om op elk ogenblik de vorm en/of de voorstelling van alle elementen van het Grafisch Charter te wijzigen, wat de wijziging meebrengt van de Communicatiedragers en/of het Handelsdrukwerk waarin de elementen van het Grafisch Charter worden gebruikt.</em></p>
<p><em>Hij stelt de Franchisenemer van die wijzigingen in kennis; de Franchisenemer moet alle nodige maatregelen nemen om ze toe te passen en geniet daartoe de gebruikelijke commerciële termijnen.</em></p>
<p><em>Om het Merkimago en de gemeenschappelijke identiteit van het Netwerk te vrijwaren, worden de Communicatiedragers en het Handelsdrukwerk waarin de elementen van het Grafisch Charter van het Merk worden gebruikt, ontworpen door de Franchisegever of door de door de Franchisegever gerefereerde leveranciers. De Franchisenemer heeft niet het recht om de Communicatiedragers en het Handelsdrukwerk die door de Franchisegever of door de door de Franchisegever gerefereerde leveranciers zijn ontworpen, te wijzigen of aan te vullen zonder daarvoor vooraf het schriftelijk akkoord te hebben verkregen”</em>.</p>
<h4>2-2 - Bevoorrading inzake IT-bijstand</h4>
<p class="dip-intro">Tekst van artikel 4.4.1 van de Overeenkomst, betreffende de IT-bijstand:</p>
<p>“ <strong><em>4.4.1 IT-bijstand en gegevens</em></strong></p>
<p><em>De Franchisegever wijst de Franchisenemer een of meer softwareprogramma's aan, ontwikkeld door hemzelf of door een of meer derden, beschikbaar op de markt en waarvan het gebruik vereist is om het imago van het Merk te waarborgen. </em></p>
<p><em>De Franchisenemer erkent dat het voor het beheer van het Verkooppunt en van het Netwerk in zijn geheel noodzakelijk is dat de verschillende Verkooppunten waaruit het bestaat over uniforme IT-tools beschikken, die zowel qua programmeertalen als qua procedurebeheer compatibel zijn. Daarom verbindt de Franchisenemer zich ertoe de Software uitsluitend te huren bij de derde-uitgever(s) die door de Franchisegever is (zijn) gerefereerd en die de Software ook aan andere personen dan de leden van het Netwerk kunnen verspreiden, en de bepalingen van het Operationeel Handboek betreffende de Software en het vereiste IT-materiaal na te leven. </em></p>
<p><em>De Franchisenemer leeft alle instructies van de uitgever van de Software betreffende de gebruiksmodaliteiten van de Software na.</em></p>
<p><em><u>(a) Evoluties van de Software en van de functionaliteiten</u></em></p>
<p><em>De Software werkt via toegang op afstand, waarvoor de Franchisenemer toegang tot het internet nodig heeft. Die internettoegang is niet in de Overeenkomst begrepen en moet door een derde telecomoperator worden geleverd onder diens uitsluitende verantwoordelijkheid, naar vrije keuze van de Franchisenemer. De Franchisenemer verbindt zich ertoe een internettoegangscontract af te sluiten dat hem steeds een voldoende bandbreedte waarborgt om de snelle en efficiënte werking van de Software mogelijk te maken, volgens de beste op de markt beschikbare technische praktijken.</em></p>
<p><em>De Franchisenemer verklaart de hierboven beschreven functionaliteiten te aanvaarden en nu reeds zijn akkoord te geven met de evoluties van de functionaliteiten die aan de Software kunnen worden aangebracht.</em></p>
<p><em>De Franchisenemer moet de aan de Software aangebrachte wijzigingen, de nieuwe versie(s) van de Software en de nieuwe software die binnen het Netwerk wordt uitgerold, toepassen vanaf de datum waarop ze ter beschikking worden gesteld, zoals die door de Franchisegever of de uitgever van de Software aan de Franchisenemer wordt meegedeeld. De Franchisenemer geeft bovendien nu reeds zijn akkoord met elke softwarewijziging die door de Franchisegever in het kader van de uitvoering van de Overeenkomst zou worden doorgevoerd, waarbij de door de Franchisegever gekozen nieuwe software bindend is voor de Franchisenemer. Indien de Franchisenemer zou weigeren de nieuwe software of de nieuwe versie van de Software te gebruiken, kan de Franchisegever oordelen dat de Franchisenemer een ernstige tekortkoming aan de uit de Overeenkomst voortvloeiende verplichtingen heeft begaan, het uitdrukkelijk ontbindend beding toepassen en de beëindiging van de Overeenkomst nastreven met toepassing van artikel 12.1.2 van de Overeenkomst.</em></p>
<p><em>De Franchisenemer verbindt zich ertoe steeds over Software in goede gebruiksstaat te beschikken die de uitbating van het Verkooppunt mogelijk maakt, overeenkomstig de bepalingen van het Operationeel Handboek.</em></p>
<p><em>De Franchisenemer betaalt rechtstreeks aan de uitgever van de Software de prijs voor de aankoop of de installatie van de Software en/of de vergoeding voor het gebruik en/of het onderhoud van de Software, tegen de bij de uitgever van de Software geldende tariefvoorwaarden.</em></p>
<p><em>De Franchisenemer verbindt zich ertoe steeds over IT-materiaal te beschikken dat compatibel is met de Software, of met elke nieuwe software die haar zou vervangen, en dat het gebruik ervan mogelijk maakt volgens de voorschriften van de Franchisegever of van de uitgever van de Software. De Franchisenemer is verantwoordelijk voor het onderhoud van dat materiaal.</em></p>
<p><em><u>(b) Gegevens</u></em></p>
<ul>
<li><strong><em><u>Databank</u></em></strong></li>
</ul>
<p><em>Alle gegevens die door de Software worden verwerkt en, in het algemeen, die worden verwerkt na de inzet van enig verzamelinstrument, voor zover de verzameling ervan mogelijk werd gemaakt door de positionering en de bekendheid van het Merk, vormen één enkele databank waarvan de Franchisegever als de producent in de wettelijke zin van het woord wordt beschouwd.</em></p>
<p><em>Die databank omvat gegevens van welke aard ook, met inbegrip van persoonsgegevens (hierna de “Persoonsgegevens”). De Franchisegever mag er elk gebruik van maken, in zijn hoedanigheid van houder van het recht van de producent van de databank, onder voorbehoud van alle contractuele bedingen waarin deze Overeenkomst voorziet. </em></p>
<p><em>Bijgevolg verleent de Franchisegever, in zijn hoedanigheid van houder van het recht van de producent van de databank, maar ook gelet op de bekendheid van het Merk die klanten aantrekt, de Franchisenemer voor de uitbating van zijn activiteit een gebruiksrecht op die databank, voor alle elementen waaruit zij bestaat, onder de in de Overeenkomst bepaalde voorwaarden, en dit gedurende de volledige duur van de Overeenkomst.</em></p>
<ul>
<li><strong><em><u>Persoonsgegevens</u></em></strong></li>
</ul>
<p><em>De Franchisegever, die als professional dagelijks Persoonsgegevens verwerkt in het kader van de uitoefening van zijn activiteit, treedt op als verwerkingsverantwoordelijke in de zin van de toepasselijke regelgeving. </em></p>
<p><em>Wanneer de Franchisenemer de in de databank van de Franchisegever verzamelde gegevens gebruikt, treedt hij op als verwerker in de zin van diezelfde regelgeving. </em></p>
<p><em>Door toe te treden tot het Netwerk van de Franchisegever aanvaardt de Franchisenemer de keuze van de Software aan de Franchisegever over te laten, om een homogene verwerking van de gegevens mogelijk te maken, met inbegrip van de verwerking van de Persoonsgegevens die de Franchisenemer verzamelt. </em></p>
<p><em>De Franchisenemer is bovendien verantwoordelijk voor het opnemen van de Persoonsgegevens die hij in zijn eigen databanken heeft verzameld, in de databank van de Franchisegever.</em></p>
<p><em>De Franchisenemer vergewist zich er bij de personen van wie de gegevens worden verzameld van dat zij hun toestemming hebben gegeven, niet alleen voor de verzameling van hun gegevens maar ook voor de overdracht van de gegevens aan de Franchisegever. </em></p>
<p><em>De Franchisenemer is als enige verantwoordelijk voor de verplichtingen die op hem rusten wegens het gebruik van zijn eigen databanken, en treedt in dat opzicht op als verwerkingsverantwoordelijke in de zin van de toepasselijke regelgeving. </em></p>
<p><em>Wanneer de Overeenkomst ophoudt gevolgen te hebben, heeft de Franchisenemer geen toegang meer tot de databank van de Franchisegever en moet hij de daarin verzamelde gegevens teruggeven of vernietigen. </em></p>
<p><em>De Franchisegever mag evenwel de gegevens bewaren die hij ingevolge de uitbating van het Verkooppunt in zijn eigen databank heeft verzameld. </em></p>
<p><em>De Franchisenemer verbindt zich ertoe, zonder dat deze lijst volledig is, zijn verwerkingsregisters bij te houden, de eventueel vereiste effectbeoordelingen uit te voeren, de rechten te eerbiedigen van de personen van wie de persoonsgegevens worden verzameld (recht op informatie, recht van inzage, recht op rectificatie, recht op overdraagbaarheid, recht van bezwaar, recht op gegevenswissing, recht op beperking van de verwerking) alsook, in het algemeen, de nodige maatregelen te nemen om de vertrouwelijkheid en de veiligheid te waarborgen van de persoonsgegevens waarvoor hij verantwoordelijk is, bijzondere aandacht te besteden aan de eventuele vermeldingen die zijn werknemers in het kader van hun activiteit zouden kunnen aanbrengen over de personen van wie de gegevens worden verzameld, wat een bron van aansprakelijkheid is en de reputatie van het Netwerk kan schaden, en zich te schikken naar de richtsnoeren en aanbevelingen van de Gegevensbeschermingsautoriteit. </em></p>
<p><em>Overeenkomstig artikel 32 van de Algemene Verordening Gegevensbescherming nr. 2016/679 van 27 april 2016 en artikel 50 van de Belgische wet van 30 juli 2018 betreffende de bescherming van natuurlijke personen met betrekking tot de verwerking van persoonsgegevens, waarborgt elk van de Partijen dat zij, gedurende de volledige duur van de Overeenkomst, alle technische en organisatorische maatregelen inzake veiligheid en vertrouwelijkheid heeft genomen en neemt die nodig zijn voor de bescherming van die Persoonsgegevens, met name om de toevallige of onrechtmatige vernietiging, het verlies, de wijziging, de bekendmaking of de ongeoorloofde toegang ervan te voorkomen.</em></p>
<p><em>Die maatregelen moeten, rekening houdend met de stand van de techniek en de kosten van de uitvoering ervan, een beveiligingsniveau waarborgen dat is afgestemd op de risico's die de verwerking met zich meebrengt en op de aard van de te beschermen gegevens.</em></p>
<p><em>Elk van de Partijen verbindt zich ertoe een opleidingsprogramma voor haar werknemers te hebben ingevoerd met betrekking tot de uitdagingen van de bescherming van persoonsgegevens, dat met name betrekking heeft op de naleving van de veiligheidsmaatregelen en van de verwerkingsdoeleinden waarover zij krachtens de Overeenkomst beschikt”.</em></p>
<h4>2-3 - Bevoorrading met Meubilair</h4>
<p class="dip-intro">Tekst van artikel 4.3.2 (c) van de Overeenkomst, betreffende de bevoorrading met Meubilair:</p>
<p>“ <strong><em>4.3.2 Bijstand bij de inrichting en de decoratie van het Verkooppunt</em></strong></p>
<p><em>[…]</em></p>
<p class="dip-intro"><strong><em>(c) Bevoorrading met Meubilair</em></strong></p>
<p><em>De Franchisenemer erkent dat de franchise “L’ATELIER BY” een standaardisering van het Merkimago veronderstelt. De Franchisenemer verbindt zich ertoe dat de binnen- en buiteninrichting van het Verkooppunt de specifieke decoratie van de Verkooppunten van het Netwerk eerbiedigt en zich in overeenstemming te brengen met de door de Franchisegever vastgelegde normen door het Meubilair te gebruiken. Het Architecturaal Charter en de inrichting worden gekenmerkt door een specifieke architectuur, een specifieke kleurcode en specifieke ontwerpen, waarin het Meubilair, dat specifiek en exclusief is, volgens een vastgelegde opstelling wordt ingepast. </em></p>
<p><em>Om die redenen, en aangezien het onontbeerlijk is voor het behoud van de identiteit van het Merk en speciaal is ontworpen om met de uitbating ervan te worden verbonden, verbindt de Franchisenemer zich ertoe zich voor de aankoop van het Meubilair uitsluitend te bevoorraden bij de Franchisegever en/of zijn gerefereerde leveranciers, tegen de algemene en bijzondere verkoopsvoorwaarden en het tarief die op de datum van de bestelling gelden bij de Franchisegever en/of zijn gerefereerde leveranciers.</em></p>
<p><em>Er wordt uitdrukkelijk aan herinnerd dat de lijst van het Meubilair kan evolueren, wat de Franchisenemer uitdrukkelijk aanvaardt. De Franchisegever kan die lijst aldus eenzijdig wijzigen, uitbreiden of bepaalde elementen van het Meubilair tijdelijk of definitief schrappen. Hij mag de Franchisenemer in de loop van de Overeenkomst niet verplichten om voor de uitbating van het Verkooppunt meubilair aan te kopen voor een bedrag van meer dan 300 € per vierkante meter en per periode van vier (4) jaar. Die verzoeken tot aanpassing kunnen een of meerdere keren per periode van vier (4) jaar worden gedaan, te rekenen vanaf de datum van ondertekening van de Overeenkomst, op voorwaarde dat het totale bedrag die aldus bepaalde drempel niet overschrijdt. </em></p>
<p><em>In elk geval moet de Franchisenemer de voorschriften van de Franchisegever betreffende het meubilair van het Verkooppunt, zoals beschreven in het Architecturaal Charter, nauwgezet naleven”.</em></p>
<h4>2-4 - Bevoorrading met Producten</h4>
<p class="dip-intro">Tekst van artikel 6.2 van de Overeenkomst, betreffende de bevoorrading met Producten:</p>
<p><em>“ </em><strong><em>6.2 Exclusieve bevoorrading met Exclusieve Producten en Exclusieve Ingrediënten</em></strong></p>
<p class="dip-intro"><strong><em>6.2.1 Exclusieve bevoorrading met Exclusieve Producten en Exclusieve Ingrediënten</em></strong></p>
<p><em>De Franchisegever heeft in het Operationeel Handboek een lijst vastgelegd van Exclusieve Producten en Exclusieve Ingrediënten die aan minimale kwaliteitsspecificaties beantwoorden, die essentieel zijn voor de eerbiediging van het imago van het Merk en van de Recepten, en die de uniformiteit van de Producten van de Kaart binnen het Netwerk waarborgen.</em></p>
<p><em>Daarom, als bepalende voorwaarde van de Overeenkomst en om de reputatie van het Merk, de homogeniteit en de gemeenschappelijke identiteit van het Netwerk te vrijwaren en het imago van het Merk te beschermen, verbindt de Franchisenemer zich ertoe zich voor Exclusieve Producten en Exclusieve Ingrediënten uitsluitend te bevoorraden bij de Franchisegever, die dan als aankoopcentrale optreedt, of bij de door de Franchisegever exclusief gerefereerde leveranciers, waarbij de Franchisegever dan als referenceringscentrale optreedt. De Franchisenemer mag zich voor Exclusieve Producten en Exclusieve Ingrediënten eveneens bevoorraden bij de andere franchisenemers van het Netwerk.</em></p>
<p><em>De Exclusieve Producten en de Exclusieve Ingrediënten worden door de Franchisenemer aangekocht tegen de algemene en bijzondere verkoopsvoorwaarden en het tarief die op de datum van de bestelling gelden bij de Franchisegever of, in voorkomend geval, bij de door de Franchisegever exclusief gerefereerde leverancier(s). De Franchisenemer verbindt zich ertoe de algemene en bijzondere verkoopsvoorwaarden van de Franchisegever en, in voorkomend geval, van de gerefereerde leveranciers na te leven, waarvan hij het evolutieve karakter uitdrukkelijk erkent en aanvaardt.</em></p>
<p><em>Indien de Franchisenemer om welke reden ook die Exclusieve Producten en Exclusieve Ingrediënten niet tijdig geleverd kan krijgen, mag hij zich wenden tot de leverancier van zijn keuze, op voorwaarde dat hij de Franchisegever vooraf op de hoogte brengt van de naam van de leverancier en van het (de) betrokken product(en) en dat hij die onmogelijkheid van levering achteraf kan aantonen.</em></p>
<p class="dip-intro"><strong><em>6.2.2 Bevoorrading met Niet-Exclusieve Producten en Niet-Exclusieve Ingrediënten</em></strong></p>
<p><em>Voor de Niet-Exclusieve Producten en Niet-Exclusieve Ingrediënten moet de Franchisenemer zich voor 75% bevoorraden bij de Franchisegever of bij de door de Franchisegever gerefereerde leveranciers. </em></p>
<p><em>De Niet-Exclusieve Producten en Niet-Exclusieve Ingrediënten worden door de Franchisenemer aangekocht tegen de algemene en bijzondere verkoopsvoorwaarden en het tarief die op de datum van de bestelling gelden bij de Franchisegever of, in voorkomend geval, bij de door de Franchisegever gerefereerde leverancier(s). De Franchisenemer verbindt zich ertoe de algemene en bijzondere verkoopsvoorwaarden van de Franchisegever en, in voorkomend geval, van de gerefereerde leveranciers na te leven, waarvan hij het evolutieve karakter uitdrukkelijk erkent en aanvaardt.</em></p>
<p><em>Voor de resterende 25% mag de Franchisenemer zich bevoorraden bij elke leverancier van zijn keuze, op voorwaarde dat de Niet-Exclusieve Producten en Niet-Exclusieve Ingrediënten voldoen aan de specificaties die de Franchisegever in het Operationeel Handboek heeft vastgelegd en dat de Niet-Exclusieve Producten en Niet-Exclusieve Ingrediënten en de gekozen leverancier vooraf door de Franchisegever zijn goedgekeurd op grond van het voldoen aan die specificaties.</em></p>
<p><em>Daartoe deelt de Franchisenemer zijn Franchisegever alle informatie mee over het product of ingrediënt dat hij wenst aan te kopen en over de leverancier bij wie hij zich wenst te bevoorraden, opdat de Franchisegever zich kan uitspreken over de al dan niet goedkeuring van het product of ingrediënt en van de betrokken leverancier. Het product of ingrediënt en de betrokken leverancier worden geacht te zijn goedgekeurd bij gebrek aan antwoord van de Franchisegever binnen een termijn van vijftien (15) dagen na de mededeling door de Franchisenemer van de informatie over het product of ingrediënt dat hij wenst aan te kopen of over de leverancier bij wie hij zich wenst te bevoorraden.</em></p>
<p><em>Om zich van de eerbiediging van het Merkimago te vergewissen, kan de Franchisegever de Franchisenemer op elk ogenblik vragen de naleving aan te tonen van de door de Franchisegever vastgelegde voorwaarden betreffende de door de Franchisenemer aangekochte Producten en Ingrediënten of betreffende de leverancier bij wie hij zich bevoorraadt, door het voorleggen van alle aankoopfacturen van de Producten en/of Ingrediënten.</em></p>
<p><em>In dat geval verbindt de Franchisenemer zich ertoe een kopie van de facturen te bezorgen of de inzage ervan mogelijk te maken binnen een termijn van 8 (acht) dagen te rekenen vanaf het verzoek van de Franchisegever.</em></p>
<p class="dip-intro"><strong><em>6.3 Referencering</em></strong></p>

<p><em>Ingeval enige bepaling van de Overeenkomst verwijst naar de referentiëring van een leverancier, wordt onder de referentiëring van een leverancier door de Franchisegever verstaan: de voorstelling, door de Franchisegever aan de Franchisenemer, van de derde leverancier, van diens verkoopvoorwaarden, met name de prijzen, en van diens producten of diensten. De evolutie van deze voorwaarden wordt door de Franchisegever ter kennis van de Franchisenemer gebracht. De Franchisegever treedt in het kader van deze referentiëring op als makelaar. In dat kader is de rol van de Franchisegever dus beperkt tot het in contact brengen van de partijen bij de verkoop van de betrokken producten of de levering van de betrokken diensten. De Franchisenemer is ervan op de hoogte dat de Franchisegever van de gerefereerde leverancier(s) een of meer makelaarscommissies kan ontvangen wegens het tot stand gebrachte contact en de achtereenvolgens gesloten verkopen. In geen geval wordt de Franchisegever door de Franchisenemer gemachtigd om de verkoopvoorwaarden, met name de prijzen, van de betrokken producten of diensten met derden te onderhandelen, en hij kan niet als lasthebber worden aangemerkt. Indien hij kaderbevoorradingsvoorwaarden onderhandelt, doet hij niets anders dan een beding ten behoeve van een derde maken.</em></p>
<p><em>Deze alinea betreffende de kwalificatie van de rol van de Franchisegever bij de referentiëring is van toepassing op elke bepaling van de Overeenkomst die een al dan niet exclusieve referentiëring van een leverancier beoogt.” </em></p>
<h4>3 - Exclusiviteit van samenwerking: niet-concurrentie (artikel X.28, § 1, 1°, e van het WER)</h4>
<p class="dip-intro">Tekst van artikel 13.1 van de Overeenkomst, betreffende de niet-concurrentie tijdens de uitvoering van de Overeenkomst:</p>
<p><em>“</em><strong><em>13.1 Tijdens de uitvoering van de Overeenkomst: niet-concurrentie</em></strong></p>
<p><em>Als doorslaggevende voorwaarde van deze overeenkomst, en teneinde de Knowhow, de reputatie, de gemeenschappelijke identiteit en het Merkimago tijdens de duur van de Overeenkomst te vrijwaren, verbinden de Franchisenemer en de Vennoot zich ertoe (zijzelf, hun bestuurders in rechte of in feite en/of hun eventuele echtgenoten) om, rechtstreeks of onrechtstreeks, zelf of via een tussenpersoon, geen enkele activiteit die concurreert met die van het Netwerk op te richten, eraan deel te nemen of er belang bij te hebben, behoudens voorafgaande schriftelijke afwijking toegestaan door de Franchisegever.”</em></p>
<h3>E - VERPLICHTINGEN VAN DE PARTIJEN BIJ HET EINDE VAN DE OVEREENKOMST</h3>
<p class="dip-intro"><strong><u>1 - Postcontractuele niet-concurrentie</u></strong></p>
<p class="dip-intro">Tekst van artikel 13.2 van de Overeenkomst, betreffende de niet-concurrentie na het einde van de uitwerking van de Overeenkomst:</p>
<p><em>“</em><strong><em>13.2 Na het einde van de uitwerking van de Overeenkomst: niet-concurrentie</em></strong></p>
<p><em>Als doorslaggevende voorwaarde van de Overeenkomst, en teneinde de Knowhow, de reputatie, de gemeenschappelijke identiteit en het imago van het Merk te vrijwaren, zijn de Partijen overeengekomen dat, in geval van beëindiging van de Overeenkomst om welke reden ook, het bedingen van een niet-concurrentieclausule noodzakelijk was voor de bescherming van de Knowhow en van het imago van het Merk en niet onevenredig was ten opzichte van die noodzaak voor de Franchisegever en in het belang van het Netwerk en van elk van zijn leden.</em></p>
<p><em>Aldus verbinden de Franchisenemer en de Vennoot zich ertoe (zijzelf, hun bestuurders in rechte of in feite, de Vennoot en/of hun eventuele echtgenoten en/of hun bloedverwanten in opgaande of neerdalende lijn) om, gedurende een periode van één (1) jaar na het einde van de uitwerking van de Overeenkomst, ongeacht de oorzaak ervan, in of vanuit het Verkooppunt, rechtstreeks of onrechtstreeks, zelf of via een tussenpersoon, geen enkele activiteit die concurreert met die van het Netwerk op te richten, eraan deel te nemen of er belang bij te hebben, behoudens voorafgaande schriftelijke afwijking toegestaan door de Franchisegever.</em></p>
<p><em>De Franchisegever kan door middel van voorlopige maatregelen optreden om elke ongeoorloofde concurrerende activiteit te doen staken die door de Franchisenemer of de Vennoot (zijzelf, hun bestuurders in rechte of in feite en/of hun eventuele echtgenoten en/of hun bloedverwanten in opgaande of neerdalende lijn) in strijd met dit beding zou worden ondernomen.”</em></p>
<p class="dip-intro"><strong><u>2 - Gevolgen van het einde van de Overeenkomst</u></strong></p>
<p class="dip-intro">Tekst van artikel 15 van de Overeenkomst, betreffende de verplichtingen van de Partijen bij het einde van de Overeenkomst:</p>
<p class="dip-intro"><strong><em>“15 VERPLICHTINGEN VAN DE PARTIJEN BIJ HET EINDE VAN DE OVEREENKOMST</em></strong></p>
<p class="dip-intro"><em>In geval van beëindiging van de Overeenkomst, om welke reden ook, wordt uitdrukkelijk het volgende overeengekomen:</em></p>
<p class="dip-intro"><strong><em>15.1 Stopzetting van het gebruik van het Merk, van de intellectuele eigendomsrechten en van de Knowhow</em></strong></p>
<p><em>De Franchisenemer moet onmiddellijk ophouden het Verkooppunt onder het Uithangbord uit te baten, de Knowhow te gebruiken en te verwijzen naar het Merk en naar de Intellectuele Eigendomsrechten die aan de Franchisegever toebehoren, op straffe van schadevergoeding. Evenmin mag hij zich voordoen als of zich beroepen op de hoedanigheid van Franchisenemer of voormalig Franchisenemer van het Netwerk. </em></p>
<p><em>Hij geeft het Grafisch Charter, het Architecturaal Charter, het Operationeel Handboek en/of de toegangssleutels tot deze dragers, alsook het opleidingsmateriaal, onmiddellijk terug aan de Franchisegever.</em></p>
<p><em>De Franchisenemer moet bovendien de computerbestanden die het Grafisch Charter, het Architecturaal Charter en het Operationeel Handboek bevatten, wissen en elke gedrukte versie van het Grafisch Charter, het Architecturaal Charter en het Operationeel Handboek vernietigen.</em></p>
<p><em>In dat verband staakt hij het gebruik van alle logo's, emblemen en van alle reclame-, promotie- of communicatie-elementen die het Merk weergeven of die eenvoudigweg onderscheidend en met de franchise verbonden zijn. </em></p>
<p><em>De Franchisenemer moet, binnen een termijn van 30 (dertig) dagen, op eigen kosten het uithangbord verwijderen en elk element dat naar het Merk verwijst uit zijn etalage weghalen zodra de Overeenkomst ophoudt uitwerking te hebben, en het gebruik staken van elk document of elke drager met enig onderscheidend teken dat het Merk gebruikt of weergeeft.</em></p>
<p><em>De Franchisenemer verliest het recht om het Merk te gebruiken voor zijn telefoonlijnen en zijn vermelding in de telefoongidsen.</em></p>
<p><em>De Franchisenemer moet vanaf de datum van beëindiging van de Overeenkomst onmiddellijk elk gebruik staken, op welke wijze en in welke hoedanigheid ook, in voorkomend geval, van alle internetpagina's van de Website, van de blog of van de pagina op een Sociaal Netwerk die hij had aangemaakt om de Diensten en Producten onder het Merk te promoten.</em></p>
<p><em>De Franchisenemer moet met name elke verwijzing naar het Merk van zijn website en van de website van elke derde laten verdwijnen, ook wanneer die verwijzing het gevolg is van natuurlijke zoekmachineoptimalisatie of van het toedoen van derden, waarbij de Franchisenemer zich sterk maakt voor de uitvoering van dit beding door de derden. In dat verband moet hij binnen een termijn van vijftien (15) dagen per aangetekende brief met ontvangstbevestiging schrijven aan de uitgevers van de websites die het Merk met zijn gegevens in verband brengen, teneinde, bij wijze van resultaatsverbintenis, binnen een termijn van zestig (60) dagen na de datum waarop de Overeenkomst ophoudt uitwerking te hebben, de stopzetting van het gebruik van het Merk door deze derden te verkrijgen, en dit op eerste verzoek van de Franchisegever aan te tonen.</em></p>
<p><em>De Franchisenemer moet onmiddellijk overgaan tot de verwijdering van het Meubilair alsook van alle andere elementen waarvan hij huurder of bewaarnemer zou zijn.</em></p>
<p><em>De Franchisenemer voert elke bijkomende specifieke wijziging aan het Verkooppunt uit om elke associatie met of gelijkenis met een Verkooppunt onder het Uithangbord van het Netwerk te voorkomen. De Franchisenemer moet, binnen een termijn van dertig (30) dagen vanaf het einde van de Overeenkomst, elke exploitatie van de inrichting en van het architecturale concept zoals omschreven in het Architecturaal Charter staken, en moet met name het gebruik staken van, zonder dat deze lijst volledig is:</em></p>
<ul>
<li><em>Het Meubilair;</em></li>
<li><em>Alle PLV- en ILV-elementen (reclame en informatie op het verkooppunt) </em></li>
<li><em>Het uithangbord buiten en binnen; </em></li>
<li><em>De kleur van de muren van het verkooppunt</em></li>
<li><em>De uniformen van het personeel</em></li>
<li><em>De accessoires (gepersonaliseerde verpakkingen en gereedschap)</em></li>
</ul>
<p><em>De Franchisenemer staakt de exploitatie van de Knowhow. Hij mag geen enkel kenmerkend element van de Knowhow van de Franchisegever meer gebruiken.</em></p>
<p><em>Ingeval de Franchisenemer niet aan een van de verplichtingen van dit artikel zou hebben voldaan, kan de Franchisegever de binneninrichting, alsook alle reclame-elementen en -materialen die het Merk dragen en alle elementen waarvan hij eigenaar is en die zich binnen het Verkooppunt bevinden, weghalen, waarbij de kosten door de Franchisenemer worden voorgeschoten, op eenvoudige beschikking in kort geding van de Voorzitter van de Franstalige Ondernemingsrechtbank te Brussel of van elk ander bevoegd rechtscollege. </em></p>
<p class="dip-intro"><strong><em>15.2 Betaling van de aan de Franchisegever nog verschuldigde bedragen</em></strong></p>
<p><em>De Franchisenemer betaalt onmiddellijk aan de Franchisegever alle bedragen die hij hem uit hoofde van de Overeenkomst nog verschuldigd zou zijn.</em></p>
<p class="dip-intro"><strong><em>15.3 Stopzetting van het gebruik van de Software - gebruik van de klantgegevens</em></strong></p>
<p><em>Ter uitvoering van de bepalingen van artikel 15.1 hierboven staakt de Franchisenemer onmiddellijk elk gebruik van de Software en van de door de Software beheerde databanken, vanaf de datum van beëindiging van de Overeenkomst, om welke reden ook.</em></p>
<p><em>De Franchisenemer moet eveneens een kopie van de e-mails van zijn klanten bewaren. Hij is als enige verantwoordelijk voor elke back-up daartoe.</em></p>
<p class="dip-intro"><strong><em>15.4 Terugkoop van het Meubilair en de inrichting </em></strong></p>
<p><em>De Franchisegever heeft de mogelijkheid, die hij door middel van een Kennisgeving kan uitoefenen binnen zes (6) maanden na het einde van de uitwerking van de Overeenkomst, ongeacht de oorzaak ervan (bereiken van de Einddatum, beëindiging, enz.), om het Meubilair en de inrichting geheel of gedeeltelijk contant te kopen tegen hun nettoboekwaarde, en tegen de symbolische euro indien de nettoboekwaarde nul is.</em></p>
<p><em>Bovendien verbindt de Franchisenemer zich ertoe, ingeval hij het Meubilair en de inrichting geheel of gedeeltelijk zou willen overdragen binnen de {{ delai_mobilier }} na het einde van de uitwerking van de Overeenkomst, dit vóór elke overdracht per Kennisgeving aan de Franchisegever mee te delen, met nauwkeurige omschrijving van het betrokken Meubilair en de betrokken inrichting. </em></p>
<p><em>De Franchisegever beschikt dan over een termijn van één (1) maand vanaf de ontvangst van de Kennisgeving door de Franchisenemer van diens voornemen om het Meubilair en de inrichting geheel of gedeeltelijk over te dragen, gedurende welke de Franchisenemer de voorgenomen overdracht aan een derde niet mag uitvoeren, om de Franchisenemer per Kennisgeving mee te delen of hij het betrokken Meubilair en de betrokken inrichting wenst te verwerven tegen hun nettoboekwaarde, tegen de symbolische euro indien de nettoboekwaarde nul is.</em></p>
<p><em>Bij gebrek aan antwoord van de Franchisegever binnen een termijn van één (1) maand vanaf de Kennisgeving door de Franchisenemer van diens voornemen om het Meubilair en de inrichting geheel of gedeeltelijk over te dragen, of in geval van een negatief antwoord van de Franchisegever, staat het de Franchisenemer vrij de voorgenomen overdracht aan elke derde uit te voeren. </em></p>
<p><em>De Franchisegever beschikt bovendien over een voorkooprecht dat hem toelaat om, voor zichzelf of voor elke natuurlijke persoon of rechtspersoon die hij in zijn plaats zou willen stellen, het Meubilair geheel of gedeeltelijk te verwerven in geval van opening, ten aanzien van de Franchisenemer, van een procedure van gerechtelijke reorganisatie, vereffening of faillissement, en zodra de Franchisenemer het Meubilair en de inrichting geheel of gedeeltelijk zou willen verkopen.</em></p>
<p><em>Indien de Franchisegever beslist zijn voorkooprecht uit te oefenen, beschikt hij over een termijn van één (1) maand vanaf deze Kennisgeving om elke akte te ondertekenen en alles te doen wat nodig is voor de daadwerkelijke uitoefening van het voorkooprecht.</em></p>
<p><em>Het voorkooprecht wordt uitgeoefend tegen de bijzondere voorwaarden inzake recht en prijs die zijn vastgelegd in het ontwerp van overdracht, in de beschikking van de rechter-commissaris die de overdracht toestaat of in het proces-verbaal van openbare verkoop na gerechtelijke vereffening, en die door de Franchisenemer per Kennisgeving aan de Franchisegever worden meegedeeld.</em></p>
<p><em>Bijgevolg moet elke belofte of elke akte betreffende dit goed of deze goederen de vermelding van het recht van de Franchisegever bevatten en zonder voorbehoud door de derde partij worden aanvaard.</em></p>
<p><em>Het voorkooprecht van de Franchisegever geldt gedurende de volledige duur van de Overeenkomst alsook gedurende de twee (2) jaar na het einde van de uitwerking van de Overeenkomst, ongeacht de oorzaak ervan.</em></p>
<p><em>Er wordt uitdrukkelijk overeengekomen dat dit beding geldt als verkoopbelofte ten gunste van de Franchisegever.</em></p>
<p class="dip-intro"><strong><em>15.5 Informatie aan het cliënteel</em></strong></p>
<p><em>De Partijen komen nu reeds overeen dat de Franchisegever, op de datum waarop de Overeenkomst ophoudt uitwerking te hebben, om welke reden ook, onder zijn briefhoofd een brief richt aan alle klanten en partners van de Franchisenemer om hen in te lichten over het einde van de uitwerking van de Overeenkomst, welke brief overeenstemt met het model dat in het Operationeel Handboek is opgenomen.”</em></p>
<h3>F - GRONDGEBIED</h3>
<p>Het Grondgebied stemt overeen met het gebied bedoeld in <strong>{{ ref_territoire }}</strong> van de Overeenkomst.</p>
<h2>II - FINANCIËLE INFORMATIE - LASTEN EN INVESTERINGEN (artikel X.28, § 1, 2°, k, van het Belgisch Wetboek van economisch recht)</h2>
<h3>A - LASTEN EN INVESTERINGEN VAN DE KANDIDAAT-FRANCHISENEMER VÓÓR DE START VAN DE EXPLOITATIE</h3>
<h4>1 - Forfaitaire initiële vergoeding</h4>
<p class="dip-intro">Artikel 8.1 van de Overeenkomst:</p>
<p><em>“De forfaitaire initiële vergoeding is een immaterieel element, dat voor de Franchisenemer het onmiddellijke voordeel inhoudt van de inspanningen en investeringen die de Franchisegever aan de uitwerking en de vervolmaking van zijn Knowhow heeft gewijd, en stemt overeen met het recht om het Verkooppunt te openen gedurende de duur van de rechten die uit de Overeenkomst voortvloeien.</em></p>
<p><em>De forfaitaire initiële vergoeding omvat de initiële opleiding van de Franchisenemer en van de Verantwoordelijke(n) zoals omschreven in artikel 4.1.1 van de Overeenkomst, alsook de terbeschikkingstelling van de openingsbegeleider gedurende de eerste zes (6) weken van de lanceringsperiode bepaald in artikel 4.5 van de Overeenkomst.</em></p>
<p><em>De forfaitaire initiële vergoeding, waarvan het bedrag in artikel 26.1.1 hierna is bepaald, is door de Franchisenemer verschuldigd door het loutere feit van zijn toetreding tot het Netwerk, en dit vanaf de inwerkingtreding van de Overeenkomst.</em></p>
<p><em>De forfaitaire initiële vergoeding is rechtstreeks verbonden met de duur van de Overeenkomst. De forfaitaire initiële vergoeding blijft evenwel definitief verworven door de Franchisegever, ongeacht het lot van de Overeenkomst, aangezien de rechten die de tegenprestatie van de forfaitaire initiële vergoeding vormen, ontstaan bij de loutere ondertekening van de Overeenkomst voor de duur ervan, ongeacht of zij nadien al dan niet blijven voortbestaan. In geen geval kan de Franchisenemer de terugbetaling ervan eisen.</em></p>
<p><em>In geval van overdracht van het Verkooppunt in welke vorm ook, en met name in geval van overdracht van de handelszaak of van overdracht van de meerderheid van de aandelen van de vennootschap die eigenaar is van het Verkooppunt in het kader van de artikelen 10 en 11 van de Overeenkomst, wordt uitdrukkelijk overeengekomen dat de overnemer aan de Franchisegever de forfaitaire initiële vergoeding betaalt waarvan het bedrag in artikel 26.1.2 van de Overeenkomst is bepaald, en dat hem voor het Verkooppunt, in het kader van de overname, het voordeel van een nieuwe franchiseovereenkomst wordt toegekend, volgens de op die datum geldende normen en juridische voorwaarden, na bespreking van die voorwaarden tussen de Partijen, voor een nieuwe duur van negen (9) jaar.”</em></p>
<p class="dip-intro">Artikel 26.1 van de Overeenkomst:</p>
<p><em>“Het bedrag van de forfaitaire initiële vergoeding zoals omschreven in artikel 8.1 van de Overeenkomst bedraagt {{ droit_entree }}. Een voorschot van {{ acompte_droit_entree }} van dit bedrag wordt betaald bij de ondertekening van de Overeenkomst; het saldo wordt betaald bij de inwerkingtreding van de Overeenkomst (artikel 25).”</em></p>
<h4>2 - Inrichtings- en meubileringskosten</h4>
<p>Alle kosten voor de inrichting, de aanpassing en de bewegwijzering van het Verkooppunt en, in het algemeen, alle kosten verbonden aan de werken die nodig zijn voor de opening en de exploitatie ervan, worden door de Franchisenemer aangegaan en gedragen.</p>
<p>Deze kosten hebben betrekking op het in overeenstemming brengen van het handelspand met de architecturale en visuele normen van het Uithangbord. Zij worden samengevat in <strong>Bijlage 8</strong>. De voorgestelde kosten zijn gebaseerd op de ervaring van de Franchisegever, dat wil zeggen op de kosten die hij heeft gemaakt voor de inrichting en de meubilering van zijn pilootvestigingen. Zij mogen dus geenszins worden begrepen als de kosten die de Franchisenemer voor zijn eigen project zal maken, noch als maximumkosten. De Franchisenemer moet, zodra de plannen voor de aanpassing van het architecturale concept van de Franchisegever aan het door hem gevonden handelspand zijn opgesteld, offertes laten opmaken voor de uit te voeren werken. Pas op dat ogenblik kan hij de kosten van de inrichtings- en meubileringswerken nauwkeurig kennen, onder voorbehoud van onvoorziene omstandigheden op de werf.</p>
<h4>3 - Beginvoorraad</h4>
<p>{{ stock_depart }}</p>
<h4>4 - Lijst van de opstartbenodigdheden</h4>
<p>De Franchisenemer moet, vóór elke start van zijn activiteit, beschikken over het materiaal en de uitrusting vermeld in <strong>Bijlage 8</strong>.</p>
<h4>5 - Lanceringscommunicatie</h4>
<p>Het bedrag van de vergoeding voor lanceringscommunicatie bepaald in artikel 7.1 van de Overeenkomst bedraagt {{ com_lancement }} (artikel 26.4.1 van de Overeenkomst).</p>
<h4>6 - Initiële opleiding</h4>
<p>De kostprijs en de duur van de initiële opleiding zoals omschreven in artikel 4.1.1 van de Overeenkomst worden hierna bepaald volgens de begunstigde van de opleiding.</p>
<ul>
<li>Opleiding van de franchisenemer (inbegrepen in de instapvergoeding)</li>
<li>Opleiding van de manager (inbegrepen in de instapvergoeding)</li>
</ul>
<p class="dip-intro">De duur van de opleiding van de Franchisenemer is als volgt verdeeld:</p>
<ul>
<li>een theoretische opleiding van {{ formation_theorique }};</li>
<li>een praktische opleiding van {{ formation_pratique }} in een door de Franchisegever aangewezen Verkooppunt L’ATELIER BY.</li>
</ul>
<p>Het opleidingsprogramma en de te verwerven competenties zijn opgenomen in <strong>Bijlage 9</strong>.</p>
<p>De voortgezette opleiding, inbegrepen in de vergoedingen, wordt beschreven in <strong>Bijlage 17</strong>.</p>
<h4>7 - Bankgarantie</h4>
<p>De Franchisenemer moet een bankgarantie op eerste verzoek ten bedrage van {{ garantie_bancaire }}, verstrekt door een eersterangsbank, stellen tot waarborg van alle bedragen die de Franchisenemer krachtens de Overeenkomst aan de Franchisegever verschuldigd is.</p>
<h4>8 - Andere uitgaven</h4>
<p>De andere investeringen, die niet specifiek zijn voor het Uithangbord, kunnen de volgende zijn, zonder dat deze lijst beperkend is: kapitaalinbreng, oprichtingskosten van de vennootschap, aankoop van aandelen, aankoop van een handelszaak, registratierechten, overname van de huurovereenkomst (huurrecht), vooruitbetaalde huur, verzekeringen (met inbegrip van de verzekering tegen bedrijfsschade), aanwervingskosten voor personeel, aansluitingskosten voor nutsvoorzieningen (elektriciteit, water, gas, telefoon, internet, enz.), erelonen van adviseurs (accountant, advocaat, marktstudie).</p>
<p><strong>De Kandidaat erkent dat het hem, in zijn hoedanigheid van zelfstandig handelaar, toekomt om alleen, en met de hulp van zijn eigen adviseurs, alle investeringen en kosten te bepalen die niet specifiek zijn voor het uithangbord en die verbonden zijn aan de start en/of de exploitatie van een handelsactiviteit.</strong></p>
<p class="dip-intro"><strong><u>9 - Prognoses van de Kandidaat</u></strong></p>
<p>De Franchisegever heeft zich ter beschikking van de Kandidaat gehouden door hem ratio's van exploitatierekeningen te verstrekken die gebaseerd zijn op de financiële informatie aangeleverd door een of meer leden van het Netwerk alsook op historische gegevens van de leden van het Netwerk, zijnde louter feitelijke gegevens, die in die zin objectieve grondslagen vormen en waarvan de Franchisenemer op de hoogte is van de aard en de kwaliteit.</p>
<p>In dat verband erkent de Kandidaat dat de omzetcijfers die hem door de Franchisegever kunnen worden meegedeeld, louter historische omzetcijfers van de verschillende leden van het Netwerk zijn en geen omzetprognoses, waarvan de Kandidaat de relevantie voor zijn project zelf moet beoordelen. De resultaten uit het verleden van de andere leden van het Netwerk kunnen in geen geval vooruitlopen op de prestaties van de Franchisenemer.</p>
<p>De Kandidaat erkent uitdrukkelijk dat de resultaten uit het verleden van de leden van het Netwerk op geen enkele wijze een belofte van toekomstige omzet bij de verspreiding van de Producten en de Diensten kunnen vormen en dat de productiekosten van land tot land kunnen verschillen.</p>
<p>De Kandidaat erkent dus volledig op de hoogte te zijn van het feit dat de in dit DIP voorgestelde gegevens gebaseerd zijn op markten waarvan de kenmerken verschillen van die van de Belgische markt, met name wat de productiekosten betreft.</p>
<p>De Kandidaat erkent uitdrukkelijk dat de resultaten uit het verleden van de leden van het Netwerk op geen enkele wijze een belofte van toekomstige omzet bij de verspreiding van de Producten en de Diensten kunnen vormen.</p>
<p>De Kandidaat erkent aldus uitdrukkelijk dat de Franchisegever hem geen enkele belofte of garantie geeft, op welke wijze ook, wat betreft het behalen van een bepaald omzetvolume, een bepaald verkoopvolume van de Diensten of het exploitatieresultaat van het Verkooppunt. De Kandidaat verklaart overigens dat hij de overeenkomst niet aangaat op grond van een verwachting inzake omzet, marge of rentabiliteit.</p>
<p>De Franchisegever herinnert de Kandidaat eraan dat hij zo voorzichtig mogelijk moet zijn bij het opstellen van de omzet- en margehypothesen en de lasten verbonden aan de exploitatie van zijn activiteit niet mag onderschatten. In dat verband erkent de Kandidaat dat het hem toekomt om elke voorafgaande financiële studie te laten uitvoeren in functie van de kenmerken van zijn verzorgingsgebied (vastgoedprijzen, passantenstromen, aantal werknemers, enz.).</p>
<p>Aldus worden de geraamde resultatenrekeningen en balansen uitsluitend door de Kandidaat opgesteld, in samenwerking met zijn accountant, die als enige het opzoeken en selecteren verricht van de sectorgegevens die geschikt zijn om de prognoses van de Franchisenemer op te stellen, rekening houdend met de middelen en verbintenissen van de toekomstige Franchisenemer en met de analyse die hij van zijn verzorgingsgebied kan maken, zonder dat de Franchisegever op enigerlei wijze tussenkomt in die opstelling en in de bepaling van de geraamde omzet van de toekomstige Franchisenemer, noch in de beoordeling van de redelijkheid ervan.</p>
<p>Om hem bij dit werk te helpen, bezorgt de Franchisegever in <strong>Bijlage 11</strong> een budgetmodel over vijf jaar dat op de omzet de gemiddelde ratio's van het referentiekader van het Netwerk toepast, uitgedrukt in percentage van de omzet. De bedragen die erin voorkomen zijn rekenhypothesen en geen prognoses: zij ontslaan de Kandidaat en zijn accountant niet van het opstellen van hun eigen prognoses.</p>
<p>De Kandidaat kan overheidssteun aanvragen voor de oprichting of de financiering van zijn onderneming. Een indicatieve lijst van de steunmaatregelen en van de te raadplegen instanties is opgenomen in <strong>Bijlage 12</strong>; de voorwaarden en bedragen ervan moeten bij elke instantie worden nagegaan op het ogenblik van de aanvraag.</p>
<p>De grenzen van het door de Franchisegever voorgestelde businessplan en zijn aanbevelingen over de financiering van het project (leasing, bedrijfskapitaal, kredietlijn) zijn opgenomen in <strong>Bijlage 17</strong>.</p>
<p>In elk geval erkent de Kandidaat dat hij zijn eigen geraamde situaties en exploitatierekeningen heeft opgesteld of zal opstellen, onder zijn uitsluitende verantwoordelijkheid, op basis van zijn persoonlijke kennis van de gegevens.</p>
<p>In geen geval kan de Franchisegever aansprakelijk worden gesteld voor de verschillen tussen de werkelijke resultatenrekeningen en de geraamde resultatenrekeningen, die de Franchisenemer geacht wordt zorgvuldig te hebben opgesteld, bijgestaan door zijn adviseurs.</p>
<p><strong>De aandacht van de Kandidaat wordt gevestigd op het feit dat de exploitatielasten variëren naargelang van de specifieke kenmerken van elk verzorgingsgebied, met name wat betreft de vastgoedkosten, de passantenstromen en de kenmerken van de bevolking, zonder dat deze lijst beperkend is, maar ook naargelang van het pand dat hij zal hebben gevonden om er het Verkooppunt uit te baten (werken om het pand in orde te brengen, aansluitingskosten voor nutsvoorzieningen, enz.).</strong></p>
<p><strong>De exploitatieratio's kunnen dus variëren tijdens de exploitatie van het Verkooppunt, naargelang van de exploitatielasten die specifiek zijn voor zijn verzorgingsgebied.</strong></p>
<h3>B - LASTEN EN INVESTERINGEN VERBONDEN AAN DE FRANCHISEOVEREENKOMST TIJDENS DE UITVOERING VAN DE OVEREENKOMST (art. X.28, § 1, 1°, d, van het WER)</h3>
<table><thead><tr><td><strong>BESTEMMING</strong></td><td><strong>BEDRAG IN EURO EXCL. BTW</strong></td></tr></thead><tr><td>Maandelijkse vergoeding</td><td>Het bedrag van de maandelijkse vergoedingen bepaald in artikel 8.2 bedraagt:<br>• merkvergoeding (artikel 8.2.1): {{ redevance_marque }};<br>• bijstandsvergoeding (artikel 8.2.2): {{ redevance_assistance }};<br>• marketingbijdrage (artikel 8.2.3): {{ redevance_marketing }};<br>• kassasysteem, webshop en aanverwante diensten (artikel 8.2.4): {{ redevance_caisse }};<br>• CashDro-muntautomaat, verplicht (artikel 8.2.5): {{ redevance_cashdro }};</td></tr><tr><td>Lokale communicatie</td><td>Het bedrag van het budget dat de Franchisenemer zich ertoe verbindt te besteden aan zijn lokale communicatie, bepaald in artikel 7.2 van de Overeenkomst, bedraagt 1% (één procent) van de maandelijkse Omzet van alle Verkooppunten die op het Grondgebied van de Franchisenemer worden uitgebaat, voor de betrokken maand.</td></tr><tr><td>Digitale en nationale communicatie</td><td>Het bedrag van de bijdrage voor digitale en nationale communicatie bepaald in artikel 7.3 van de Overeenkomst bedraagt {{ com_numerique }}.</td></tr></table>
<p>Tijdens de uitvoering van de Overeenkomst is de Franchisenemer bovendien gehouden te allen tijde het Architecturaal Charter en het Grafisch Charter na te leven, alsook alle andere elementen die kunnen evolueren. De vereiste aanpassingen en evoluties kunnen investeringen vergen die inherent zijn aan de Overeenkomst.</p>
<p>De Franchisenemer is bovendien gehouden werken uit te voeren om het Verkooppunt in overeenstemming te brengen met het concept, zodra de architecturale voorschriften van de Franchisegever zouden zijn geëvolueerd.</p>
<p class="dip-intro">De Franchisegever kan van de Franchisenemer eisen dat hij werken uitvoert om het Verkooppunt in overeenstemming te brengen met het concept, zodra de architecturale voorschriften van de Franchisegever zouden zijn geëvolueerd. Deze werken moeten worden uitgevoerd binnen een termijn van zes (6) maanden vanaf het verzoek van de Franchisegever. Hij kan de Franchisenemer evenwel geen werken opleggen waarvan de kostprijs hoger zou zijn dan het bedrag van de werken die voor de initiële inrichting van het Verkooppunt zijn uitgevoerd, afgeschreven op de datum van de Kennisgeving door de Franchisegever van het verzoek tot toepassing van dit artikel, voor de ruwbouw-, afwerkings-, inrichtings- en conformeringswerken. Dit bedrag wordt jaarlijks herzien, op de verjaardag van de Overeenkomst, in functie van de index van de bouwkosten (ICC) zoals gepubliceerd door de ABEX, met toepassing van de volgende formule:</p>
<p style="text-align:center">C1 = <u>C0 xICC1</u></p>
<p style="text-align:center">ICC0</p>
<p>C1 = herziene kostprijs</p>
<p>C0 = oorspronkelijke kostprijs, vastgesteld in dit artikel</p>
<p>ICC0 = laatste ABEX-index gepubliceerd op de datum van de vorige herziening of oorspronkelijke index (laatste index gepubliceerd op de datum van ondertekening van de Overeenkomst)</p>
<p>ICC1 = laatste ICC-index gepubliceerd op de datum van de herziening.</p>
<h3>C - AFSCHRIJVINGEN VAN DE LASTEN EN INVESTERINGEN</h3>
<p>De Franchisegever stelt de Kandidaat een raming ter beschikking van de afschrijvingen van de voornaamste lasten en investeringen die de Franchisenemer in het kader van de Overeenkomst zou kunnen moeten doen. Deze ramingen worden ter informatie verstrekt en zijn niet bindend voor de Franchisenemer, die als enige verantwoordelijk blijft voor de beslissingen die hij in dat verband wenst te nemen, onder voorbehoud van de bepalingen van het Belgische recht waaraan de Franchisenemer zich verbindt te voldoen.</p>
<p>Bijlage: Businessplan</p>
<h3>D - LOT VAN DE LASTEN EN INVESTERINGEN BIJ HET EINDE VAN DE FRANCHISEOVEREENKOMST (art. X.28, § 1, 1°, g, en 2°, k, van het WER)</h3>
<p>De gedane investeringen blijven eigendom van de Franchisenemer, met uitzondering, met toepassing van artikel 15 van de Overeenkomst, hierna weergegeven en betreffende de verplichtingen van de Partijen bij het einde van de Overeenkomst, van alle onderscheidende elementen die verbonden zijn aan het concept L’ATELIER BY.</p>
<p class="dip-intro">De Franchisenemer moet in het bijzonder:</p>
<ul>
<li>onmiddellijk ophouden het Verkooppunt onder het Uithangbord uit te baten, de Knowhow te gebruiken en te verwijzen naar het Merk en naar de Intellectuele Eigendomsrechten die aan de Franchisegever toebehoren, op straffe van schadevergoeding;</li>
<li>zich niet voordoen als of zich niet beroepen op de hoedanigheid van Franchisenemer of voormalig Franchisenemer van het Netwerk;</li>
<li>het Grafisch Charter, het Architecturaal Charter, het Operationeel Handboek en/of de toegangssleutels tot deze dragers, alsook het opleidingsmateriaal, onmiddellijk teruggeven aan de Franchisegever;</li>
<li>de computerbestanden die het Grafisch Charter, het Architecturaal Charter en het Operationeel Handboek bevatten, wissen en elke gedrukte versie van het Grafisch Charter, het Architecturaal Charter en het Operationeel Handboek vernietigen;</li>
<li>het gebruik staken van alle logo's, emblemen en van alle reclame-, promotie- of communicatie-elementen die het Merk weergeven of die eenvoudigweg onderscheidend en met de franchise verbonden zijn;</li>
<li>binnen een termijn van 30 (dertig) dagen, op eigen kosten het uithangbord verwijderen en elk element dat naar het Merk verwijst uit zijn etalage weghalen zodra de Overeenkomst ophoudt uitwerking te hebben, en het gebruik staken van elk document of elke drager met enig onderscheidend teken dat het Merk gebruikt of weergeeft;</li>
<li>ophouden het Merk te gebruiken voor zijn telefoonlijnen en zijn vermelding in de telefoongidsen;</li>
<li>vanaf de datum van beëindiging van de Overeenkomst onmiddellijk elk gebruik staken, op welke wijze en in welke hoedanigheid ook, in voorkomend geval, van alle internetpagina's van de Website, van de blog of van de pagina op een Sociaal Netwerk die hij had aangemaakt om de Diensten en Producten onder het Merk te promoten;</li>
<li>elke verwijzing naar het Merk van zijn website en van de website van elke derde laten verdwijnen, ook wanneer die verwijzing het gevolg is van natuurlijke zoekmachineoptimalisatie of van het toedoen van derden, waarbij de Franchisenemer zich sterk maakt voor de uitvoering van dit beding door de derden. In dat verband moet hij binnen een termijn van vijftien (15) dagen per aangetekende brief met ontvangstbevestiging schrijven aan de uitgevers van de websites die het Merk met zijn gegevens in verband brengen, teneinde, bij wijze van resultaatsverbintenis, binnen een termijn van zestig (60) dagen na de datum waarop de Overeenkomst ophoudt uitwerking te hebben, de stopzetting van het gebruik van het Merk door deze derden te verkrijgen, en dit op eerste verzoek van de Franchisegever aan te tonen;</li>
<li>overgaan tot de verwijdering van het Meubilair alsook van alle andere elementen waarvan hij huurder of bewaarnemer zou zijn;</li>
<li>elke bijkomende specifieke wijziging aan het Verkooppunt uitvoeren om elke associatie met of gelijkenis met een Verkooppunt onder het Uithangbord van het Netwerk te voorkomen;</li>
<li>binnen een termijn van dertig (30) dagen vanaf het einde van de Overeenkomst elke exploitatie van de inrichting en van het architecturale concept zoals omschreven in het Architecturaal Charter staken, en met name het gebruik staken van, zonder dat deze lijst volledig is:</li>
<li>Het Meubilair;</li>
<li>Alle PLV- en ILV-elementen (reclame en informatie op het verkooppunt)</li>
<li>Het uithangbord buiten en binnen;</li>
<li>Buitenzonwering en lambrekijn;</li>
<li>Muurschildering op betonwand;</li>
<li>Verlicht logo;</li>
<li>Logo op de vloer.</li>
<li>de exploitatie van de Knowhow staken;</li>
<li>de Recepten, de Kaart en meer in het algemeen elk ander kenmerkend element van de Knowhow van de Franchisegever niet meer gebruiken.</li>
<li>onmiddellijk aan de Franchisegever alle hem nog verschuldigde bedragen betalen.</li>
<li>vanaf de datum van beëindiging van de Overeenkomst, om welke reden ook, onmiddellijk elk gebruik van de Software en van de door de Software beheerde databanken staken;</li>
<li>een kopie van de e-mails van zijn klanten bewaren;</li>
<li>ingeval de Franchisenemer het Meubilair en de inrichting geheel of gedeeltelijk zou willen overdragen binnen de {{ delai_mobilier }} na het einde van de uitwerking van de Overeenkomst, dit vóór elke overdracht per Kennisgeving aan de Franchisegever meedelen, met nauwkeurige omschrijving van het betrokken Meubilair en de betrokken inrichting;</li>
</ul>
<h3>E - RECHTSTREEKSE VERGOEDING EN BEREKENINGSWIJZE VAN DE ONRECHTSTREEKSE VERGOEDING VAN DE FRANCHISEGEVER</h3>
<p class="dip-intro"><strong>1- Bij de start van de exploitatie</strong></p>
<table><thead><tr><td><strong>BESTEMMING</strong></td><td><strong>BEDRAG IN EURO EXCL. BTW</strong></td></tr></thead><tr><td>Instapvergoeding</td><td>• {{ droit_entree }};<br>• waarvan een voorschot van {{ acompte_droit_entree }} betaald bij de ondertekening van de Overeenkomst, het saldo bij de inwerkingtreding ervan (artikel 25 van de Overeenkomst);</td></tr></table>
<p class="dip-intro"><strong>2 - Tijdens de uitvoering van de Overeenkomst</strong></p>
<table><thead><tr><td><strong>BESTEMMING</strong></td><td><strong>BEDRAG IN EURO EXCL. BTW</strong></td></tr></thead><tr><td>Maandelijkse vergoeding</td><td>Het bedrag van de maandelijkse vergoedingen bepaald in artikel 8.2 bedraagt:<br>• merkvergoeding (artikel 8.2.1): {{ redevance_marque }};<br>• bijstandsvergoeding (artikel 8.2.2): {{ redevance_assistance }};<br>• marketingbijdrage (artikel 8.2.3): {{ redevance_marketing }};<br>• kassasysteem, webshop en aanverwante diensten (artikel 8.2.4): {{ redevance_caisse }};<br>• CashDro-muntautomaat, verplicht (artikel 8.2.5): {{ redevance_cashdro }};</td></tr><tr><td>Lokale communicatie</td><td>Het bedrag van het budget dat de Franchisenemer zich ertoe verbindt te besteden aan zijn lokale communicatie, bepaald in artikel 7.2 van de Overeenkomst, bedraagt 1% (één procent) van de maandelijkse Omzet van alle Verkooppunten die op het Grondgebied van de Franchisenemer worden uitgebaat, voor de betrokken maand.</td></tr><tr><td>Digitale en nationale communicatie</td><td>Het bedrag van de bijdrage voor digitale communicatie bepaald in artikel 7.3 van de Overeenkomst bedraagt {{ com_numerique }}.</td></tr><tr><td>Marge op de producten aangekocht krachtens artikel 6.2.1 betreffende de bevoorradingsverplichting</td><td></td></tr></table>
<p>Wat de instapvergoeding en de vergoedingen omvatten, en wat zij niet omvatten, wordt verduidelijkt in <strong>Bijlage 17</strong>.</p>
<p>De Franchisegever kan van de gerefereerde leverancier(s) een of meer makelaarscommissies ontvangen wegens het tot stand gebrachte contact tussen de Franchisenemer en de gerefereerde leverancier(s) en de achtereenvolgens gesloten verkopen (artikel 6.3 van de Overeenkomst). Deze commissies bestaan uit een percentage van de omzet die de leverancier realiseert met de franchisenemers van het Netwerk.</p>
<h2>III - AANVULLENDE INFORMATIE</h2>
<p class="dip-intro"><strong><u>1 - Toegang tot de documenten waarin de Knowhow is vastgelegd en beoordeling ervan</u></strong></p>
<p>De Kandidaat heeft tijdens de precontractuele fase toegang gehad of zal toegang hebben tot het Operationeel Handboek.</p>
<p>Bij die gelegenheid heeft hij kennis kunnen nemen of zal hij kennis kunnen nemen van de inhoud van de Knowhow, waardoor hij de substantie ervan kan beoordelen en kan vaststellen dat alleen de ondertekening van de Overeenkomst hem onmiddellijk toegang zou geven tot de kennis die in het Operationeel Handboek is beschreven.</p>
<p class="dip-intro"><strong><u>2 - Bezoeken aan Verkooppunten en bevraging van de leden van het netwerk</u></strong></p>
<p>Aangezien de lijst van de verkooppunten van het Netwerk aan de Kandidaat wordt meegedeeld, wordt deze laatste door de Franchisegever uitdrukkelijk ingelicht dat hij de mogelijkheid heeft om de leden van het Netwerk te bevragen over de exploitatie van hun Verkooppunt, hun resultaten en, in voorkomend geval, over de bestaande problemen.</p>
<p>Bovendien werd of wordt de Kandidaat voorgesteld een bezoek te brengen aan een of meer leden van het Netwerk, zodat hij bij die gelegenheid kennis kan nemen van het Merk, van de toepassing van de Knowhow, van de Producten, van de Diensten, van het Architecturaal Charter en van het Grafisch Charter, en de verantwoordelijke en het personeel kan bevragen over de dagelijkse werking ervan, waardoor hij de nuttige informatie kan verzamelen om zijn volledige, volwaardige en geïnformeerde toestemming tot de Overeenkomst te geven.</p>
<p>Deze bezoeken hebben de Kandidaat in staat gesteld of zullen hem in staat stellen om de doeltreffendheid van de toepassing van de Knowhow heel praktisch te vatten, het operationele nut ervan voor de exploitatie van een Verkooppunt onder het Uithangbord vast te stellen en zich bewust te worden van het voordeel dat hij zou hebben bij de exploitatie ervan.</p>
<p>Tijdens de bedenktijd die het DIP oplegt en vóór de ondertekening van de definitieve overeenkomst, verbindt de Kandidaat-franchisenemer zich ertoe 3 volledige opeenvolgende dagen te werken in het moederhuis in Corbais, om zich bewust te worden van het soort taken, verantwoordelijkheden en beperkingen dat het beroep van franchisenemer met zich meebrengt.</p>
<p class="dip-intro"><strong><u>3 - Toegang tot de andere documenten van het Netwerk</u></strong></p>
<p>De Kandidaat heeft tijdens de precontractuele fase eveneens toegang gehad of zal toegang hebben tot het Architecturaal Charter en het Grafisch Charter.</p>
<p>Bij die gelegenheid heeft hij kennis kunnen nemen of zal hij kennis kunnen nemen van alle grafische normen en kenmerken van het Netwerk die de visuele identificatie mogelijk maken van het Merk, van het Verkooppunt en van elke website betreffende de Producten, de Diensten en/of het Merk.</p>
<p class="dip-intro"><strong><u>4 - Zoeken naar het pand met het oog op de exploitatie van het Verkooppunt</u></strong></p>
<p>De Franchisegever heeft de Kandidaat de specifieke kenmerken van het pand aangegeven of zal die aangeven die verenigbaar zijn met de Knowhow en met het behoud van het imago van het Merk, zowel wat het type vestigingsplaats als wat de technische kenmerken van de vestigingsplaats betreft.</p>
<p>Het kader voor de handelshuurovereenkomst van het Netwerk (de clausules die de verhuurder in de huurovereenkomst ondertekent en de vergunningen die vóór elke verbintenis moeten worden nagegaan), de verplichte begrippen van de handelshuur in België en een voorbeeld van huurovereenkomst zijn opgenomen in <strong>Bijlage 10</strong>. Elke huurovereenkomst van een Verkooppunt leeft dit kader na en wordt vóór de ondertekening ervan door de Franchisegever gevalideerd; zij wordt bij de ondertekening van de Overeenkomst aan deze laatste gehecht. Zonder conforme huurovereenkomst komt de Overeenkomst niet tot stand.</p>
<p><strong>De aandacht van de Kandidaat wordt gevestigd op het feit dat deze aanwijzing niet kan worden begrepen als een advies dat de Franchisegever aan de Kandidaat verschuldigd zou zijn met betrekking tot de keuze van het pand, noch als een validatie van de kwaliteiten ervan en met name van de passantenstroom, van de mate waarin die passanten worden aangetrokken, van de zichtbaarheid van het pand, van de etalage of van het uithangbord, van de geschiktheid ervan voor de beoogde handel of van de cijfers die er zouden kunnen worden behaald, wat de Kandidaat uitdrukkelijk erkent en aanvaardt.</strong></p>
<p><strong>De Kandidaat heeft de keuze van het pand voor de vestiging van het Verkooppunt goedgekeurd en draagt bijgevolg alleen de risico's verbonden aan zijn keuze, wat hij zonder voorbehoud erkent en aanvaardt.</strong></p>
<p><strong>De Kandidaat verklaart zich te hebben geïnformeerd over de lopende of geplande openbare werken die op termijn de exploitatie van het Verkooppunt kunnen beïnvloeden.</strong></p>
<p><strong>Hij verbindt zich ertoe na te gaan of hij over voldoende rechten beschikt om het pand onder het uithangbord uit te baten en er de diensten uit hoofde van de Overeenkomst te verlenen, en hij gaat eveneens na of hij beschikt over een pand met een regelmatige bestemming waarvan de kenmerken het mogelijk maken de vereiste administratieve vergunningen te verkrijgen om het pand in overeenstemming te brengen met de normen van de Franchisegever.</strong></p>

<p class="dip-intro"><strong><u>5 - Controles van het Verkooppunt</u></strong></p>
<p>Het ritme van de controles van het Verkooppunt (dagelijkse zelfcontrole, bezoeken van de consultant en van het Merk, mysterieklant, verrassingsbezoeken) is opgenomen in <strong>Bijlage 18</strong>.</p>
<h2>CONCLUSIE</h2>
<p>Er wordt aan herinnerd dat de Franchisegever in elk geval niet gebonden is door de ondertekening van dit document, zodat hij zich er niet toe verbindt een franchiseovereenkomst met de Kandidaat te sluiten.</p>
<p>Het precontractuele document kan, wat de Franchisegever betreft, enkel worden opgevat als een element van de onderhandelingen. Het vormt slechts een door de wet voorgeschreven informatiedocument, waarvan de overhandiging, ten minste één maand vóór de ondertekening van de Overeenkomst, verplicht is (artikel X.27 van het Wetboek van economisch recht).</p>
<p>De afgifte ervan vormt geen aanbod tot contracteren dat hem vervolgens zou verplichten een overeenkomst met de Kandidaat te ondertekenen. De overhandiging ervan houdt dus geenszins een vermoeden in van de instemming van de Franchisegever met de overeenkomst, die niet kan worden geacht op heden te zijn gegeven, wat de Kandidaat erkent.</p>
<p>De Franchisegever houdt zich ter beschikking van de Franchisenemer, zelfstandig handelaar, indien deze dat nodig zou achten, om hem, in de maand die volgt op de datum van dit document en vóór de ondertekening van de overeenkomst, de informatie te verstrekken die de kandidaat zou vragen om zijn toestemming tot de aan de Kandidaat voorgestelde Overeenkomst te verduidelijken en te vervolmaken.</p>
<p class="dip-intro"><strong><u>IV - LIJST VAN DE BIJLAGEN </u></strong></p>
<p><strong>BIJLAGE 0</strong>: VOORSTELLING VAN HET PROJECT</p>
<p><strong>BIJLAGE 1</strong>: TOEGEKEND GRONDGEBIED (VERZORGINGSGEBIED)</p>
<p><strong>BIJLAGE 2</strong>: REGISTRATIECERTIFICATEN VAN HET MERK</p>
<p><strong>BIJLAGE 3</strong>: ALGEMENE MARKTSITUATIE EN ONTWIKKELINGSPERSPECTIEVEN</p>
<p><strong>BIJLAGE 4</strong>: SITUATIE VAN DE LOKALE MARKT EN ONTWIKKELINGSPERSPECTIEVEN ERVAN</p>
<p><strong>BIJLAGE 5</strong>: BALANSEN EN RESULTATENREKENINGEN VAN L’ATELIER BY</p>
<p><strong>BIJLAGE 6</strong>: LIJST VAN DE ONDERNEMINGEN DIE TOT HET NETWERK BEHOREN</p>
<p><strong>BIJLAGE 7</strong>: ONTWERP VAN FRANCHISEOVEREENKOMST</p>
<p><strong>BIJLAGE 8</strong>: LIJST VAN DE INRICHTINGS- EN MEUBILERINGSKOSTEN</p>
<p><strong>BIJLAGE 9</strong>: OPLEIDINGSPROGRAMMA EN TE VERWERVEN COMPETENTIES</p>
<p><strong>BIJLAGE 10</strong>: KADER VOOR DE HANDELSHUUROVEREENKOMST EN VOORBEELD VAN HUUROVEREENKOMST</p>
<p><strong>BIJLAGE 11</strong>: INDICATIEF BUDGET OVER VIJF JAAR</p>
<p><strong>BIJLAGE 12</strong>: ZOEKEN NAAR SUBSIDIES EN OVERHEIDSSTEUN</p>
<p><strong>BIJLAGE 13</strong>: ONTVANGSTBEVESTIGING VAN HET DIP</p>
<p><strong>BIJLAGE 14</strong>: GECERTIFICEERDE MARKTSTUDIE (BIJ DE ONDERTEKENING BIJ DE FRANCHISEOVEREENKOMST GEVOEGD)</p>
<p><strong>BIJLAGE 15</strong>: VERKLARING VAN EIGEN INBRENG (BIJ DE ONDERTEKENING BIJ DE FRANCHISEOVEREENKOMST GEVOEGD)</p>
<p><strong>BIJLAGE 16</strong>: MODEL VAN BOEKHOUDPRAKTIJK (BIJ DE ONDERTEKENING VAN DE FRANCHISEOVEREENKOMST OVERHANDIGD)</p>
<p><strong>BIJLAGE 17</strong>: WAT DE INSTAPVERGOEDING EN DE VERGOEDINGEN OMVATTEN</p>
<p><strong>BIJLAGE 18</strong>: CONTROLEROOSTER VAN HET VERKOOPPUNT</p>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Kandidaat</th></tr><tr><td></td><td></td></tr></table></div>

NLHTML,
    ],
    'dip-annexe-0' => [
        'nom' => 'DIP · Bijlage 0 — Voorstelling van het project',
        'defauts' => [],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>BIJLAGE 0: VOORSTELLING VAN HET PROJECT</h1>
<p>De volgende pagina’s stellen het aan de Kandidaat voorgestelde project voor ({{ zone }}): het verkooppunt in het kort, de visualisaties van de buiten- en de binnenkant, de ligging en het inplantingsplan. Zij worden louter ter informatie meegedeeld en vormen geen verbintenis met betrekking tot de definitieve inrichting van het Verkooppunt.</p>
<section data-presentation="magasin"></section>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Kandidaat</th></tr><tr><td></td><td></td></tr></table></div>
NLHTML,
    ],
    'dip-annexe-1' => [
        'nom' => 'DIP · Bijlage 1 — Toegekend grondgebied',
        'defauts' => ['territoire' => 'Aangezien de exacte locatie nog niet nauwkeurig is bepaald, zal het grondgebied bij de ondertekening van de overeenkomst worden vastgelegd'],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>BIJLAGE 1: TOEGEKEND GRONDGEBIED (VERZORGINGSGEBIED)</h1>
<p>{{ territoire }}</p>
<div data-carte="zone"></div>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Kandidaat</th></tr><tr><td></td><td></td></tr></table></div>
NLHTML,
    ],
    'dip-annexe-2' => [
        'nom' => 'DIP · Bijlage 2 — Merkcertificaten',
        'defauts' => [],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>BIJLAGE 2: MERKCERTIFICATEN</h1>
<p>Zie bijgevoegd(e) stuk(ken).</p>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Kandidaat</th></tr><tr><td></td><td></td></tr></table></div>
NLHTML,
    ],
    'dip-annexe-3' => [
        'nom' => 'DIP · Bijlage 3 — Algemene marktsituatie',
        'defauts' => [],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>BIJLAGE 3: ALGEMENE MARKTSITUATIE EN ONTWIKKELINGSPERSPECTIEVEN</h1>
<p>Een globale marktstudie werd opgesteld op basis van de regio waarin het precieze verzorgingsgebied bij de ondertekening van de overeenkomst zal worden vastgelegd. Zij geeft een algemeen overzicht dat in die overeenkomst zal moeten worden opgenomen.</p>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Kandidaat</th></tr><tr><td></td><td></td></tr></table></div>
NLHTML,
    ],
    'dip-annexe-4' => [
        'nom' => 'DIP · Bijlage 4 — Lokale marktsituatie',
        'defauts' => [],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>BIJLAGE 4: LOKALE MARKTSITUATIE EN ONTWIKKELINGSPERSPECTIEVEN</h1>
<p>De voorafgaande marktstudie die voor de voorgestelde locatie werd opgesteld, is bij dit DIP gevoegd. Zij geeft de situatie van de lokale markt en de ontwikkelingsperspectieven ervan weer in de zin van artikel X.28 van het Wetboek van economisch recht. De gecertificeerde marktstudie zal bij de ondertekening bij de franchiseovereenkomst worden gevoegd.</p>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Kandidaat</th></tr><tr><td></td><td></td></tr></table></div>
NLHTML,
    ],
    'dip-annexe-5' => [
        'nom' => 'DIP · Bijlage 5 — Jaarrekeningen',
        'defauts' => [],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>BIJLAGE 5: JAARREKENINGEN VAN L’ATELIER BY</h1>
<p>Zie bijgevoegd(e) stuk(ken).</p>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Kandidaat</th></tr><tr><td></td><td></td></tr></table></div>
NLHTML,
    ],
    'dip-annexe-6' => [
        'nom' => 'DIP · Bijlage 6 — Ondernemingen van het netwerk',
        'defauts' => [],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>BIJLAGE 6: LIJST VAN DE ONDERNEMINGEN DIE TOT HET NETWERK BEHOREN</h1>
<h2>De verkooppunten van het netwerk</h2>
<section data-reseau="annexe"></section>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Kandidaat</th></tr><tr><td></td><td></td></tr></table></div>
NLHTML,
    ],
    'dip-annexe-7' => [
        'nom' => 'Franchiseovereenkomst',
        'defauts' => ['lancement_ecart_production' => '10 % (tien procent)', 'lancement_prolongation_max' => 'vier (4) weken', 'droit_entree' => '15.000 € excl. btw (vijftienduizend euro exclusief btw)', 'droit_entree_cession' => '15.000 € excl. btw (vijftienduizend euro exclusief btw)', 'acompte_droit_entree' => '50 % (vijftig procent)', 'redevance_marque' => '2 % (twee procent) van de maandelijkse Omzet van de Franchisenemer voor de betrokken maand', 'redevance_assistance' => '2 % (twee procent) van de maandelijkse Omzet van de Franchisenemer voor de betrokken maand', 'redevance_marketing' => '2,5 % (tweeënhalf procent) van de maandelijkse Omzet van de Franchisenemer voor de betrokken maand', 'redevance_caisse' => '350 € excl. btw (driehonderdvijftig euro exclusief btw) per maand', 'redevance_cashdro' => '150 € excl. btw (honderdvijftig euro exclusief btw) per maand', 'ref_territoire' => 'bijlage 1 “Toegekend grondgebied”', 'territoire' => 'Aangezien de exacte locatie nog niet nauwkeurig is bepaald, zal het grondgebied bij de ondertekening van de overeenkomst worden vastgelegd', 'franchise_forme' => 'besloten vennootschap', 'franchise_capital' => '[-] €', 'situation_matrimoniale' => '[burgerlijke staat]', 'associe_parts' => '[-] aandelen van de Franchisenemer, genummerd van [-] tot [-], met een nominale waarde van [-] euro elk, die [-] % ([-] procent) vertegenwoordigen'],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<section data-si="dans_dossier=oui"><h1>BIJLAGE 7: ONTWERP VAN FRANCHISEOVEREENKOMST</h1></section>
<p style="text-align:center"><strong>FRANCHISEOVEREENKOMST</strong></p>
<p style="text-align:center"><strong>{{ date_contrat }}</strong></p>
<p class="dip-intro"><strong>TUSSEN</strong></p>
<p>De heer Sam Verheyden, vertegenwoordiger van de bv ASIMA,</p>
<p><em>Hierna genoemd de “</em><strong><em>Franchisegever</em></strong><em>” of “</em><strong><em>L’Atelier by</em></strong><em>”</em></p>
<p class="dip-intro"><strong>EN </strong></p>
<section data-si="franchise_statut=constituée"><p>De vennootschap {{ franchise_denomination }}, {{ franchise_forme }}, ingeschreven in de Kruispuntbank van Ondernemingen onder het nummer {{ franchise_bce }}, met maatschappelijke zetel te {{ franchise_siege }},<strong> De Franchisenemer</strong>, aangeduid in artikel 20 van de Overeenkomst,</p></section>
<section data-si="franchise_statut=en formation"><p>{{ associe }}, handelend in naam en voor rekening van de vennootschap {{ franchise_denomination }} in oprichting,<strong> De Franchisenemer</strong>, aangeduid in artikel 20 van de Overeenkomst,</p></section>
<p>{{ associe }}, wonende te {{ adresse_domicile }},<strong> De Vennoot</strong>, aangeduid in artikel 21 van de Overeenkomst</p>
<p><em>Hierna zonder onderscheid genoemd de “</em><strong><em>Franchisenemer</em></strong><em>” of “</em><strong><em>de Vennoot</em></strong><em>”, gezamenlijk en hoofdelijk handelend.</em></p>
<p>Samen genoemd “<strong>De Partijen</strong>” of afzonderlijk “<strong>een Partij</strong>”,</p>
<p style="text-align:center">***</p>
<h2>I. DEFINITIES EN INTERPRETATIE</h2>
<table><tr><td><strong>Architect</strong></td><td>De Franchisegever of de dienstverlener(s) die door de Franchisegever op exclusieve basis is (zijn) aangewezen en op wie de Franchisenemer een beroep moet doen voor het uitvoeren van een technisch bezoek en een opmeting voorafgaand aan het opstellen van de plannen voor de aanpassing van de elementen van het Architecturaal Charter aan het pand en van de uitvoeringsplannen van de werken aan het Verkooppunt.</td></tr><tr><td><strong>Kaart</strong></td><td>Het geheel van de Producten, bestaande uit de producten die overeenkomstig de Recepten worden vervaardigd en de producten die in ongewijzigde staat worden doorverkocht, zoals door de Franchisegever bepaald in het Operationeel Handboek en die de Franchisenemer zich ertoe verbindt aan het cliënteel van het Verkooppunt aan te bieden met het oog op het verlenen van de Diensten.<br>Er wordt uitdrukkelijk aan herinnerd dat de lijst van de Producten van de Kaart kan evolueren, wat de Franchisenemer aanvaardt. De Franchisegever kan deze lijst aldus eenzijdig wijzigen, uitbreiden of bepaalde Producten tijdelijk of definitief van de Kaart halen.<br>De Kaart bevat eveneens formules, dat wil zeggen vooraf bepaalde menu's samengesteld uit Producten van de Kaart, die verbonden zijn aan het imago van het Merk en die de Franchisenemer zich ertoe verbindt aan het cliënteel van het Verkooppunt aan te bieden.</td></tr><tr><td><strong>Architecturaal Charter</strong></td><td>Het geheel van de architecturale normen, de technische bouw- en inrichtingsnormen, alsook de aanbevelingen inzake inrichting en meubilering van het Verkooppunt die noodzakelijk zijn voor het behoud van het imago van het Merk, zoals bepaald door de Franchisegever en die de Franchisenemer moet naleven. De naleving van het Architecturaal Charter is noodzakelijk, naast het behoud van het imago van het Merk, voor de operationele werking van het Verkooppunt, en is als zodanig verbonden aan de Knowhow.</td></tr><tr><td><strong>Grafisch Charter</strong></td><td>Het geheel van de grafische normen en kenmerken die de visuele identificatie van het Merk, het Verkooppunt en de Website door derden mogelijk maken, en die de Franchisenemer zich ertoe verbindt na te leven in het Verkooppunt en bij elke communicatie met betrekking tot het Verkooppunt, de promotie van de Diensten en van de verkoop, en in het algemeen in het kader van de uitvoering van de Overeenkomst.</td></tr><tr><td><strong>Omzet</strong></td><td>Het bedrag exclusief btw van de door de Franchisenemer gerealiseerde verkopen, gecumuleerd over een beschouwde periode, na aftrek van kortingen, rabatten, ristorno's of terugnames, en dat de door de Franchisenemer gerealiseerde omzet vormt.</td></tr><tr><td><strong>Overeenkomst</strong></td><td>De onderhavige franchiseovereenkomst in haar geheel, met inbegrip van de bijlagen.</td></tr><tr><td><strong>Precontractueel Informatiedocument of DIP</strong></td><td>Het precontractueel informatiedocument bedoeld in boek X, titel 2 van het Wetboek van economisch recht, dat ten minste één maand vóór de ondertekening van onderhavige overeenkomst aan de Franchisenemer werd overhandigd.</td></tr><tr><td><strong>Uithangbord</strong></td><td>Het Merk, gebruikt als uithangbord, aangebracht op een drager die het Verkooppunt identificeert.</td></tr><tr><td><strong>Intranet</strong></td><td>De Franchisegever zal in de toekomst een eigen website voor het Netwerk opzetten waartoe de Franchisenemer toegang zal hebben in het kader van de uitbating van zijn Verkooppunt en waarvan de functionaliteiten en de toegangsmodaliteiten later zullen worden bepaald.</td></tr><tr><td><strong>Ingrediënten</strong></td><td>Ingrediënten die worden gebruikt om de Producten overeenkomstig de Recepten te vervaardigen in of vanuit het Verkooppunt, waarvan de referenties zijn vermeld in het Operationeel Handboek of in de prijslijsten die door de Franchisegever worden meegedeeld, en die de Franchisenemer zich ertoe verbindt te gebruiken om de Producten overeenkomstig de Recepten in het Verkooppunt te vervaardigen.<br>Er wordt uitdrukkelijk aan herinnerd dat de lijst van de Ingrediënten kan evolueren om rekening te houden met de evolutie van de markt en de evolutie van de Kaart, wat de Franchisenemer aanvaardt. De Franchisegever kan deze lijst aldus eenzijdig wijzigen, uitbreiden of bepaalde Ingrediënten tijdelijk of definitief schrappen.</td></tr><tr><td><strong>Exclusieve Ingrediënten</strong></td><td>Specifieke ingrediënten die door de Franchisegever zijn geselecteerd om de Producten overeenkomstig de Recepten te vervaardigen, die eigen zijn aan het imago van het Merk en waarvoor de Franchisenemer zich ertoe verbindt zich uitsluitend te bevoorraden bij de Franchisegever of bij elke door de Franchisegever aangewezen leverancier.</td></tr><tr><td><strong>Niet-Exclusieve Ingrediënten</strong></td><td>Ingrediënten die noodzakelijk zijn om de Producten overeenkomstig de Recepten te vervaardigen, bepaald door de Franchisegever, die de Franchisenemer moet aankopen onder de voorwaarden bepaald in artikel 6.2 van de Overeenkomst.</td></tr><tr><td><strong>Software</strong></td><td>Het (de) computerprogramma('s) dat (die) uitsluitend door de Franchisenemer wordt (worden) gebruikt voor de uitbating van het Verkooppunt.</td></tr><tr><td><strong>Operationeel Handboek</strong></td><td>Document dat het geheel van de normen, methoden en instrumenten bevat die door de Franchisegever zijn uitgewerkt voor de uitbating van de franchise en dat de uitdrukking en de formalisering van de Knowhow vormt, of op zijn minst de identificatie van het deel van de Knowhow waartoe de Franchisenemer toegang moet hebben voor de uitbating van het Verkooppunt, alsook meer in het algemeen de regels die noodzakelijk zijn voor de uitbating van het Verkooppunt.<br>De e-mails die door de Franchisegever worden verstuurd, elk document en elke bijwerking van de documenten die ter beschikking van de Franchisenemer worden gesteld, evenals meer in het algemeen elke schriftelijke drager, met inbegrip van gedematerialiseerde dragers, die informatie met betrekking tot de Knowhow bevat en op welke wijze ook wordt meegedeeld, maken integraal deel uit van het Operationeel Handboek en vormen de uitdrukking en de formalisering van de Knowhow, zelfs indien zij er niet formeel in zouden zijn opgenomen.</td></tr><tr><td><strong>Merk</strong></td><td>Verwijst naar:<br>• Het merk van de Europese Unie “L’ATELIER BY”, ingeschreven bij {{ marque_office }} door {{ marque_titulaire }} op {{ marque_date }} onder het nummer {{ marque_numero }} in de klassen {{ marque_classes }}</td></tr><tr><td><strong>Meubilair</strong></td><td>Inrichtingselementen, roerende meubelen, decoratievoorwerpen die eigen zijn aan het Netwerk en bepaald zijn in het Architecturaal Charter, die bijdragen tot de visuele identificatie door derden en die de Franchisenemer in het Verkooppunt moet plaatsen en behouden overeenkomstig het Architecturaal Charter.</td></tr><tr><td><strong>Domeinnaam</strong></td><td>De domeinnaam {{ nom_domaine }}, gereserveerd of te reserveren (.be, .fr, .ch, .nl, .it enz.), die het mogelijk maakt de website voor het Grondgebied te lokaliseren.</td></tr><tr><td><strong>Kennisgeving</strong></td><td>Elk geschrift dat door een van de Partijen aan de andere wordt gericht per aangetekende brief met ontvangstbevestiging, bij buitengerechtelijke akte of via een internationale koeriersdienst (van het type FEDEX, UPS of andere, voor zover het vervoer aanleiding geeft tot een schriftelijke vrachtbrief). De datum van de Kennisgeving is die van de afgifte van de aangetekende brief bij de postdiensten of bij de internationale koeriersdienst, of die van de buitengerechtelijke akte. Het gebruik van het werkwoord “Kennisgeven” met een hoofdletter duidt op het feit dat een Partij een Kennisgeving verricht in de zin van de Overeenkomst.</td></tr><tr><td><strong>Producten</strong></td><td>De producten die overeenkomstig de Recepten en met gebruik van de Ingrediënten worden vervaardigd en/of de producten die in ongewijzigde staat worden doorverkocht in of vanuit het Verkooppunt, waarvan de referenties zijn vermeld in het Operationeel Handboek en/of die moeten voldoen aan de door de Franchisegever bepaalde kenmerken, en die de Franchisenemer zich ertoe verbindt te koop aan te bieden in of vanuit het Verkooppunt. Zij omvatten de hierna opgesomde productcategorieën of die welke later door de Franchisegever in de lijst zouden worden opgenomen:<br>• <u>Producten vervaardigd overeenkomstig de Recepten en met gebruik van de Ingrediënten:</u><br>• Verwerkte producten;<br>• Desserts;<br>• Koude dranken;<br>• Warme dranken.<br>• <u>Producten doorverkocht in ongewijzigde staat</u>:<br>• Desserts;<br>• Koude dranken;<br>• Alcoholische dranken;<br>• Snacks.<br>Er wordt uitdrukkelijk aan herinnerd dat de lijst van de Producten kan evolueren om rekening te houden met de evolutie van de markt en de evolutie van de Kaart, wat de Franchisenemer aanvaardt. De Franchisegever kan deze lijst aldus eenzijdig wijzigen, uitbreiden of bepaalde Producten tijdelijk of definitief schrappen. De Franchisegever kan de Producten eveneens van categorie laten veranderen. De in ongewijzigde staat doorverkochte Producten kunnen aldus evolueren tot Producten die overeenkomstig de Recepten en met gebruik van de Ingrediënten worden vervaardigd, en omgekeerd.</td></tr><tr><td><strong>Exclusieve Producten</strong></td><td>Producten die specifiek door de Franchisegever zijn geselecteerd en bijdragen tot het imago van het Merk, waarvoor de Franchisenemer zich ertoe verbindt zich uitsluitend te bevoorraden bij de Franchisegever of bij elke door de Franchisegever aangewezen leverancier.</td></tr><tr><td><strong>Niet-Exclusieve Producten</strong></td><td>Producten die in of vanuit het Verkooppunt worden doorverkocht, bepaald door de Franchisegever, die moeten voldoen aan de door de Franchisegever bepaalde kenmerken en die de Franchisenemer moet aankopen onder de voorwaarden bepaald in artikel 6-2 van de Overeenkomst.</td></tr><tr><td><strong>Industriële of Intellectuele Eigendom</strong></td><td>Eigendoms- of gebruiksrechten van de Franchisegever op alle onderscheidende tekens, tekeningen, beelden, logo's, grafische, muzikale of olfactorische voorstellingen die aan het Merk zijn verbonden, en op elk werk waarop het Merk zou worden aangebracht of waarmee het zou worden geassocieerd.</td></tr><tr><td><strong>Recepten</strong></td><td>Keukenrecepten bepaald door de Franchisegever en die de Franchisenemer zich ertoe verbindt te gebruiken om de Producten met gebruik van de Ingrediënten te vervaardigen.<br>De Franchisenemer erkent uitdrukkelijk het evolutieve karakter van de Recepten. De Franchisegever kan de Recepten laten evolueren volgens de modaliteiten die hij zal hebben bepaald.</td></tr><tr><td><strong>Netwerk</strong></td><td>Het netwerk van Verkooppunten die de Diensten verlenen en onder het Uithangbord worden uitgebaat, waarbij deze Verkooppunten kunnen worden uitgebaat door de Franchisegever of door een vennootschap van de groep waartoe hij behoort, of door derden in uitvoering van een overeenkomst die het recht omvat om het Uithangbord te exploiteren en de Diensten te verlenen.</td></tr><tr><td><strong>Sociaal Netwerk</strong></td><td>Een onlineplatform dat elke internetgebruiker in staat stelt netwerken van gebruikers te vervoegen of op te richten en onder meer informatie, foto's of video's te delen. Als Sociale Netwerken gelden onder meer de volgende onlineplatformen: Facebook, Twitter, LinkedIn, Instagram, Snapchat.</td></tr><tr><td><strong>Verantwoordelijke </strong></td><td>Natuurlijke persoon, ongeacht zijn juridisch of sociaal statuut (zaakvoerder, lasthebber, werknemer of andere), die belast zal zijn met het dagelijkse operationele beheer van het Verkooppunt, in de veronderstelling dat de Franchisenemer zijn beroepsactiviteit niet uitsluitend aan de uitbating van het Verkooppunt zou wijden.</td></tr><tr><td><strong>Verkooppunt</strong></td><td>Het handelspand van waaruit de Franchisenemer zijn activiteit zal uitoefenen en waarvan het adres is vermeld in artikel 23 van de Overeenkomst.</td></tr><tr><td><strong>Knowhow</strong></td><td>Het geheime, substantiële, dat wil zeggen betekenisvolle en voor de Franchisenemer nuttige, en geïdentificeerde geheel van niet-geoctrooieerde praktische kennis die door de Franchisegever is ontwikkeld en met name is geformaliseerd in het Operationeel Handboek en in het materiaal van de initiële opleiding bedoeld in artikel 4.1.1 van de Overeenkomst, documenten die de identificatie ervan mogelijk maken, en die ter beschikking van de Franchisenemer wordt gesteld met name door middel van de initiële opleiding bedoeld in artikel 4.1.1 van de Overeenkomst en de overhandiging van het Operationeel Handboek.<br>De Partijen komen uitdrukkelijk overeen dat de ter beschikking gestelde Knowhow, die geen belofte inhoudt dat de Franchisenemer een succes zal herhalen dat de Franchisegever zou hebben ervaren, welk succes in de eerste plaats afhangt van de persoonlijke inzet van de Franchisenemer in de uitbating van zijn Verkooppunt, geen geheel van elementen is die individueel onbekend of onmogelijk te verkrijgen zouden zijn voor de Franchisenemer, of die individueel of samen een concurrentieel voordeel zouden opleveren, maar dat het gaat om een geheel van middelen, met name commerciële, technische of organisatorische, die de Franchisenemer niet even gemakkelijk en onmiddellijk zelf had kunnen verwerven.<br>De Franchisenemer erkent dat de Franchisegever hem zijn ervaring in het samenbrengen en toepassen van de kennis en de technieken voor de uitbating van het Verkooppunt ter beschikking heeft gesteld. De Franchisenemer is van oordeel dat de Knowhow niet rechtstreeks voor hem toegankelijk was en dat hij aanzienlijke investeringen had moeten doen en aanzienlijk persoonlijk onderzoek had moeten verrichten om er toegang toe te krijgen.<br>In die zin verschaft de Franchisegever hem er onmiddellijk toegang toe. Zo is de Knowhow zowel geheim als substantieel. De Franchisenemer verklaart aldus uitdrukkelijk dat het dit samenbrengen is dat voor hem rechtstreeks nuttig is, doordat het hem in staat stelt te beschikken over de instrumenten die nodig zijn voor de distributie van de Producten en het verlenen van de Diensten, zonder dat de Franchisenemer originaliteit eist van de elementen waaruit de Knowhow bestaat, noch van de Knowhow als geheel, en evenmin eist dat deze Knowhow hem een concurrentieel voordeel verschaft. De Franchisenemer is van oordeel dat de Knowhow van de Franchisegever uitsluitend in zijn geheel moet worden beoordeeld, en niet element per element.<br>De Knowhow werd in België geëxploiteerd in de volgende Verkooppunten, gelegen te:<br>• L’Atelier by Berlo, Grand Route 20, 1435 CORBAIS<br>Aldus werd de Knowhow in België getest sinds 2001<br>De Franchisegever heeft de Knowhow geformaliseerd.<br>De Franchisenemer is van oordeel dat de duur, de omstandigheden en de resultaten van het beproeven van de Knowhow volstaan opdat de Knowhow door hem als beproefd wordt beschouwd. Bijgevolg meent hij dat er een tegenprestatie bestaat voor de vergoeding voor de Knowhow die in de Overeenkomst is bedongen.<br>De Knowhow heeft in het bijzonder betrekking op:<br>• de selectie van de Ingrediënten en Producten, de aankoop en/of referentiëring ervan;<br>• de verkooptechnieken voor de Producten ter plaatse en om mee te nemen en voor het verlenen van de Diensten;<br>• de merchandising van de Producten en Diensten;<br>• de naleving van de hygiënenormen verbonden aan de verkoop van de Producten en het verlenen van de Diensten;<br>• de opvolging van de klantenrelatie tot en met de klantenbinding;<br>• de bepaling van de Recepten en de samenstelling van de Kaart;<br>• de visuele identiteit van het Merk en de communicatie;<br>• de inrichting van het Verkooppunt;<br>• de uitbating van het Verkooppunt.</td></tr><tr><td><strong>Diensten</strong></td><td>De restauratiediensten ter plaatse en om mee te nemen, of die welke later in de lijst van de Diensten zouden worden opgenomen, die de Franchisenemer zich ertoe verbindt in het Verkooppunt aan te bieden, met uitsluiting van alle leveringsdiensten die op de datum van onderhavige overeenkomst geen deel uitmaken van de Knowhow.<br>De Franchisenemer mag geen enkele leveringsdienst aan huis of aan bedrijven verrichten, tenzij hij voor het verlenen van de leveringsdiensten een beroep doet op de derde dienstverlener die door de Franchisegever op exclusieve basis zal worden aangewezen.<br>Er wordt uitdrukkelijk aan herinnerd dat de lijst van de Diensten kan evolueren om rekening te houden met de evolutie van de markt, wat de Franchisenemer aanvaardt. De Franchisegever kan deze lijst aldus eenzijdig wijzigen, uitbreiden of bepaalde Diensten tijdelijk of definitief schrappen.</td></tr><tr><td><strong>Website</strong></td><td>De website die de Franchisegever ter beschikking van de Franchisenemer zal stellen met het oog op de promotie en de verspreiding van de Producten en Diensten, onder de voorwaarden bepaald in artikel 5.2.6 van de Overeenkomst.</td></tr><tr><td><strong>Communicatiedragers</strong></td><td>Het geheel van de communicatie-, promotie- en informatie-elementen op de verkoopplaats, bestemd voor de communicatie naar het cliënteel of naar derden, zoals, niet-limitatief, raamstickers, uithangborden, roll-ups, kakemono's, stickers, brochures, verpakkingen en zakken met het Merk, flyers, folders, en die in overeenstemming moeten zijn met het Grafisch Charter.</td></tr><tr><td><strong>Einddatum</strong></td><td>Datum waarop de Overeenkomst ophoudt van kracht te zijn, zijnde negen (9) jaar na de datum van ondertekening ervan indien zij niet voortijdig wordt beëindigd, ongeacht wie de beëindiging doorvoert of wat de oorzaak van de beëindiging is.</td></tr><tr><td><strong>Grondgebied</strong></td><td>Het exclusieve contractuele grondgebied bepaald in <strong>{{ ref_territoire }}</strong>.</td></tr></table>
<p>Naargelang de context verwijzen de in het enkelvoud vermelde termen eveneens naar het meervoud en omgekeerd.</p>
<p>De in de Overeenkomst bedoelde termijnen worden berekend van middernacht tot middernacht. Zij worden berekend vanaf de dag na die van de handeling of de gebeurtenis die ze doet ingaan. De vervaldag is in de termijn begrepen. Wanneer de vervaldag een zaterdag, een zondag of een wettelijke feestdag in België is, wordt hij verschoven naar de eerstvolgende werkdag. Alle termijnen worden berekend in kalenderdagen, behoudens andersluidende bepaling in onderhavige Overeenkomst. De termijnen die in maanden of jaren zijn vastgesteld, worden berekend van de zoveelste tot de dag vóór de zoveelste.</p>
<p>De titels van de artikelen van de Overeenkomst hebben geen juridische draagwijdte en kunnen niet dienen om deze te interpreteren.</p>
<p>Behoudens andersluidende vermelding moet elke verwijzing in de Overeenkomst naar een “<em>Artikel</em>”, een subartikel of een “<em>Bijlage</em>” worden beschouwd als een verwijzing naar een artikel, een subartikel of een bijlage van de Overeenkomst.</p>
<p>De Bijlagen maken integraal deel uit van de Overeenkomst. Elke verwijzing naar de Overeenkomst omvat de Bijlagen en omgekeerd.</p>
<h2>II. PREAMBULE</h2>
<h3>II.1. INHOUD VAN DE OVEREENKOMST</h3>
<p>De Franchisegever beschikt over de rechten op het Merk en op de dragers waarin de Knowhow is geformaliseerd krachtens de inschrijving van het Merk bij {{ marque_office }} onder het nummer {{ marque_numero }}.</p>
<p>De Franchisegever heeft in België een netwerk van Verkooppunten “L’ATELIER BY” ontwikkeld die de Producten verdelen en de Diensten verspreiden, uitgebaat in eigen filialen en in franchise.</p>
<p>In het kader van zijn ontwikkeling heeft de Franchisegever beslist de distributie van de Producten en de verspreiding van de Diensten uit te breiden via de franchiseformule.</p>
<p>De Franchisenemer en de Vennoot, die wensen te genieten van de licentie op het Merk en van de terbeschikkingstelling van de Knowhow, hebben zich kandidaat gesteld om het Verkooppunt in franchise uit te baten.</p>
<p>De Overeenkomst heeft aldus tot doel de verplichtingen van de Partijen specifiek voor de uitbating van het Verkooppunt te bepalen.</p>
<h3>II.2. VERLOOP VAN DE PRECONTRACTUELE PERIODE</h3>
<p>De Franchisenemer en de Vennoot erkennen dat zij, vóór de ondertekening van de Overeenkomst, de Knowhow in zijn geheel niet kenden, en in het algemeen evenmin wat nodig is voor de uitbating van een Verkooppunt onder het Uithangbord, en erkennen bijgevolg van de Franchisegever te leren wat nodig is voor de uitoefening van deze activiteit in het kader van de onderhavige franchiseconcessie.</p>
<h4>II.2.1. Overhandiging van het DIP</h4>
<p class="dip-intro">De Franchisenemer en de Vennoot erkennen ten minste één maand vóór de ondertekening van de Overeenkomst te hebben ontvangen:</p>
<ul>
<li>Een precontractueel informatiedocument in de zin van de bepalingen van Boek X, titel 2 van het Wetboek van economisch recht;</li>
<li>Het ontwerp van de Overeenkomst.</li>
</ul>
<p>Zij verklaren dat het DIP een integrale weergave bevatte van de bepalingen van de artikelen X.27 en X.28 van Boek X, titel 2 van het Wetboek van economisch recht, waarin de informatie wordt opgesomd die elk precontractueel informatiedocument moet bevatten. Na kennis te hebben genomen van deze teksten en na deze precontractuele informatie te hebben kunnen onderzoeken en te hebben kunnen toetsen aan die welke de Franchisegever hun verschuldigd is, bevestigen de Franchisenemer en de Vennoot dat het precontractueel informatiedocument aan de wettelijke vereisten heeft voldaan.</p>
<p>De Franchisenemer en de Vennoot herinneren er bovendien aan dat het DIP op regelmatige wijze de grens van de precontractuele informatieplicht heeft aangegeven en dat zij zich ervan bewust zijn geworden dat zij, naast deze informatie die hun werd meegedeeld, de verplichting hadden zich zelf te informeren en alle bijkomende vragen aan de Franchisegever te stellen over de punten die nuttig zijn voor het uitdrukken van hun geïnformeerde toestemming tot de Overeenkomst.</p>
<p>De termijn waarover zij hebben beschikt tussen de datum van overhandiging van het DIP en die van de ondertekening van de Overeenkomst was ruimschoots voldoende om niet alleen kennis te nemen van de daarin vervatte informatie en deze met de hulp van hun adviseurs te analyseren, maar ook om andere informatie op te zoeken en de Franchisegever elke nuttige vraag te stellen.</p>
<p>Zij hebben aldus de nodige tijd gehad om na te denken en zich te laten adviseren, in het bijzonder over de ernst van de Franchisegever en over de kenmerken van het Merk.</p>
<h4>II.2.2. Ondertekening van het DIP</h4>
<p>De Franchisenemer erkent het DIP te hebben ondertekend op {{ date_signature_dip }}</p>
<h4>II.2.3. Verplichting om zich te informeren</h4>
<p>De Franchisenemer en de Vennoot verklaren professionelen te zijn, ingeschreven of in de loop van inschrijving in de Kruispuntbank van Ondernemingen. Als zodanig rust op hen de plicht om zich te informeren en de precontractuele fase te benutten om alle informatie op te zoeken en te verkrijgen die nuttig is voor het uitdrukken van hun volledige, gehele en geïnformeerde toestemming tot onderhavige overeenkomst.</p>
<p>In de praktijk bevestigen de Franchisenemer en de Vennoot dat deze mogelijkheid hun tijdens de precontractuele periode zonder beperking werd geboden, ongeacht of zij ervoor hebben gekozen die volledig of punctueel uit te oefenen.</p>
<p>De Franchisenemer en de Vennoot verklaren dat hun aandacht in het DIP werd gevestigd op het belang dat zij erbij hadden zich te laten adviseren door elke bevoegde professional, en met name door elke accountant en elke advocaat van hun keuze, vóór de ondertekening van de Overeenkomst.</p>
<h4>II.2.4. Stappen ondernomen tijdens de precontractuele informatieperiode</h4>
<p>(a) <u>Bezoek aan Verkooppunten en bevraging van distributeurs van het netwerk</u></p>
<p>De Franchisenemer en de Vennoot erkennen dat zij de lijst van de binnen het Netwerk uitgebate Verkooppunten ter beschikking hebben gehad en dat zij de mogelijkheid hebben gehad de uitbaters ervan te ondervragen over de bestaande problemen en over hun resultaten, en dat zij bij die gelegenheid kennis hebben kunnen nemen van het Merk, de toepassing van de Knowhow, de Producten, de Diensten, het Grafisch Charter en het Architecturaal Charter, en de verantwoordelijke en het personeel hebben kunnen ondervragen over de dagelijkse werking ervan.</p>
<p>(b) <u>Toegang tot de documenten waarin de Knowhow is geformaliseerd en beoordeling ervan</u></p>
<p>Zij hebben eveneens toegang kunnen krijgen tot het Architecturaal Charter, het Grafisch Charter en het Operationeel Handboek.</p>
<p>Bij die gelegenheden hebben zij kennis genomen van het gamma van de Producten en van de kwaliteit van de Producten, die bevredigend werden bevonden.</p>
<p>Meer in het algemeen hebben de Franchisenemer en de Vennoot kunnen vaststellen dat zij de aldus geïdentificeerde Knowhow niet kenden en hebben zij het nut van deze Knowhow voor hun onderneming kunnen beoordelen. Zij hebben aldus de essentiële kwaliteiten van de Knowhow kunnen beoordelen, die zij geschikt hebben bevonden om een franchiseconcessierelatie op te bouwen.</p>
<p>(c) <u>Begrip van de markt</u></p>
<p>De Franchisegever heeft hun een staat van de lokale markt overhandigd in de zin van Boek X van het Wetboek van economisch recht.</p>
<p>Deze staat werd opgesteld door een derde dienstverlener, met name op basis van de kennis die deze dienstverlener heeft verworven met betrekking tot het verzamelen en het voorstellen van de relevante gegevens die door de geldende wet zijn voorgeschreven.</p>
<p>De aandacht van de Franchisenemer en van de Vennoot werd gevestigd op het feit dat deze staat uitsluitend bestond in het verstrekken van ruwe gegevens over de algemene en de lokale markt.</p>
<p>De Franchisenemer en de Vennoot hebben begrepen dat deze aldus samengebrachte gegevens, aangezien zij ruw zijn, niet kunnen worden beschouwd als een marktstudie die aanbevelingen en/of voldoende elementen bevat om hypothesen inzake activiteit en omzet op te stellen en/of om de markt te begrijpen waarop zij zich vestigen.</p>
<p>Daarom kwam het hun toe, in hun hoedanigheid van zelfstandige handelaars, om, naast de staat van de lokale markt die hun door de Franchisegever overeenkomstig de wet werd overhandigd, zich te informeren en de studie van hun verzorgingsgebied voor zover nodig uit te diepen door een marktstudie uit te voeren of te laten uitvoeren.</p>
<p>De Franchisenemer en de Vennoot hebben dus persoonlijk het verzorgingsgebied bestudeerd en meer bepaald de door de Franchisegever overhandigde lijst van concurrenten, en verklaren de concurrerende ondernemingen te hebben geïdentificeerd die in het verzorgingsgebied gevestigd zijn of er diensten verlenen die met de Diensten concurreren.</p>
<p>Hun analyse heeft hen in staat gesteld het potentieel van het verzorgingsgebied te identificeren en hun kennis van zowel hun nationale als hun lokale markt te vervolmaken.</p>
<p>De Franchisenemer en de Vennoot verklaren bovendien de Belgische horecamarkt te kennen.</p>
<p>De Franchisenemer en de Vennoot erkennen dat alle informatie en/of documenten die hun tijdens de precontractuele fase door de Franchisegever zouden zijn overgemaakt, betrekking hebben op de exploitatie van het Merk en van de Knowhow in andere gebieden dan het verzorgingsgebied van de Franchisenemer, en erkennen bijgevolg dat deze informatie en/of documenten mogelijk moeten worden gecontextualiseerd naar het betrokken verzorgingsgebied alvorens ze te gebruiken.</p>
<p>De Franchisenemer en de Vennoot verklaren dat zij in elk geval niet hebben gecontracteerd omwille van de kenmerken van hun toekomstige markt, maar om te genieten van het Merk, met het oog op de exploitatie ervan als Uithangbord, en van de Knowhow om de Diensten te verspreiden in en in voorkomend geval vanuit het Verkooppunt.</p>
<p>In dat opzicht heeft de Franchisenemer zijn eigen onderzoek verricht om zijn kennis van zijn lokale markt te vervolmaken. De Franchisenemer heeft de door hem uitgevoerde studie aan de Franchisegever meegedeeld. De Franchisegever heeft de ontvangst ervan bevestigd zonder de inhoud of de relevantie ervan te controleren, en heeft enkel akte genomen van het feit dat de Franchisenemer zijn eigen onderzoek heeft verricht en zich daarmee tevreden stelt om op geïnformeerde wijze met onderhavige overeenkomst in te stemmen.</p>
<p>(d) <u>Activiteitsprognoses</u></p>
<p>De Franchisenemer en de Vennoot erkennen uitdrukkelijk dat de Franchisegever hun op geen enkele wijze enige belofte of garantie heeft gegeven met betrekking tot het behalen van een bepaald omzetvolume of een bepaald verkoopvolume van de Producten en de Diensten, noch met betrekking tot het bedrijfsresultaat uit de uitbating van het Verkooppunt.</p>
<p>Zij bevestigen overigens dat zij hun toestemming tot de Overeenkomst niet hebben laten afhangen van verwachtingen of garanties inzake omzet, marge, tussentijdse beheerssaldi, winst of persoonlijk inkomen.</p>
<p>Indien zij activiteitsprojecties hebben opgesteld, was dat enkel om te voldoen aan de vereisten van de geldschieters die werden aangesproken voor de financiering van de investeringen met betrekking tot het Verkooppunt.</p>
<p>De Franchisenemer en de Vennoot bevestigen dat de Franchisegever hun niets anders heeft meegedeeld dan historische omzetcijfers van een pilootverkooppunt en geen omzetprognoses. Zij hebben zich niet verbonden op basis van deze historische omzetcijfers, waarvan zij de relevantie ten aanzien van hun project aandachtig hebben beoordeeld.</p>
<p>Zij bevestigen bovendien dat de Franchisegever hun aandacht er in het bijzonder op heeft gevestigd dat de prestaties uit het verleden van andere leden van het Netwerk in geen geval konden vooruitlopen op de toekomstige prestaties van de uitbating van het Verkooppunt.</p>
<p>Daarom hebben de Franchisenemer en de Vennoot zich laten bijstaan door een accountant die alleen het onderzoek en de selectie heeft verricht van de sectorgegevens die geschikt zijn om de prognoserekeningen van de Franchisenemer op te stellen, in samenwerking met deze laatste en de Vennoot.</p>
<p>Aldus hebben de Franchisenemer en de Vennoot persoonlijk hun activiteitsprojecties opgesteld, uitsluitend ten behoeve van de financiering van hun activiteit, in samenwerking met hun adviseur, zonder dat de Franchisegever is tussengekomen in het opstellen ervan en in het bepalen van de prognosecijfers.</p>
<p>De Franchisenemer heeft de door hem uitgewerkte prognoserekeningen aan de Franchisegever meegedeeld. De Franchisegever heeft de ontvangst ervan bevestigd zonder de inhoud of de relevantie ervan te controleren, en heeft enkel akte genomen van het feit dat de Franchisenemer zijn eigen prognoserekeningen heeft opgesteld en zich daarmee tevreden stelt om op geïnformeerde wijze met onderhavige overeenkomst in te stemmen.</p>
<p>De Franchisegever heeft de redelijkheid van de door zijn medecontractanten opgestelde rekeningen niet beoordeeld. Hij herinnert hen er evenwel voor zover nodig aan dat het past zo voorzichtig mogelijk te zijn bij het opstellen van de hypothesen inzake omzet en marge, en daarentegen de exploitatiekosten niet te onderschatten, en, zoals hij hun in het DIP had aangegeven, spoort hij hen aan tot de grootste voorzichtigheid. Het stilzwijgen dat hij bij ontvangst van de prognoses van de Franchisenemer zou hebben bewaard, kan in geen geval worden geïnterpreteerd als een validering ervan.</p>
<p>(e) <u>Zoeken naar het pand waarin het Verkooppunt is gevestigd</u></p>
<p>De Franchisegever heeft de Franchisenemer de specifieke kenmerken van het pand aangegeven die verenigbaar zijn met de Knowhow en met het behoud van het imago van het Merk, zowel wat het type van ligging als wat de technische kenmerken van de ligging betreft.</p>
<p>Deze aanwijzing kan niet worden begrepen als een advies dat de Franchisegever aan de Franchisenemer verschuldigd zou zijn met betrekking tot de keuze van het pand, en evenmin als een validering van de commerciële kwaliteiten ervan, met name de passantenstroom, de mate waarin deze passanten worden aangetrokken, de zichtbaarheid van het pand, van de etalage of van het uithangbord, de geschiktheid ervan voor de beoogde handel, of de cijfers die er zouden kunnen worden gerealiseerd.</p>
<p>De Franchisenemer en de Vennoot hebben een pand gezocht en gevonden voor de vestiging van het Verkooppunt en dragen bijgevolg alleen de risico's die aan deze keuzes verbonden zijn.</p>
<p>Zij hebben zich geïnformeerd over de lopende of geplande stadswerken die op termijn de uitbating van het Verkooppunt zouden kunnen beïnvloeden.</p>
<p>Zij hebben nagegaan dat zij over voldoende rechten beschikken om het pand onder het uithangbord uit te baten om er de Diensten te verspreiden, en zij hebben eveneens nagegaan dat zij beschikken over een pand met een regelmatige bestemming en waarvan de kenmerken het mogelijk maken de vereiste administratieve vergunningen te verkrijgen om het pand in overeenstemming te brengen met het Architecturaal Charter.</p>
<p>(f) <u>Financiering van de beoogde activiteit</u></p>
<p>De Franchisenemer en de Vennoot hebben kennis genomen van de in het DIP vermelde investeringen die specifiek zijn voor het concept en die in hun ogen minima vormen die kunnen toenemen. Zij hebben, zoals de Franchisegever hen daartoe in het DIP uitnodigde, alle andere investeringsposten beoordeeld die niet specifiek zijn voor het uithangbord. Met de hulp van hun accountant hebben zij ook hun behoefte aan bedrijfskapitaal berekend. Zij hebben bijgevolg de financiering van de vereiste investeringen en van het bedrijfskapitaal voorbereid, met behoud van een volgens hen aangepaste financiële capaciteit om het hoofd te bieden aan het niet-uitkomen van hun prognoses.</p>
<p>De inbreng waarover zij verklaard hebben te beschikken in het kandidatuurdossier voor de uitbating van het Uithangbord dat aan de Franchisegever werd overhandigd, is juist en zij bevestigen dat zij deze aan hun project zullen besteden, zodat de aan de Franchisegever opgegeven eigen middelen of quasi-eigen middelen daadwerkelijk worden geïnvesteerd.</p>
<h4>II.2.5. Bepaling van de toestemming van de Franchisenemer en van de Vennoot</h4>
<p>De Franchisenemer en de Vennoot sluiten onderhavige overeenkomst omwille van het bestaan van de Knowhow, het bestaan van het Merk en de rechten die de Franchisegever daarop heeft, teneinde dit onderscheidend teken te kunnen gebruiken.</p>
<p>De Franchisenemer en de Vennoot erkennen dat de bekendheid van het Merk beperkt kan zijn en verklaren overigens dat zij niet hebben gecontracteerd omwille van een verondersteld bekendheidspercentage van het Merk, spontaan of geholpen.</p>
<p>De Franchisenemer en de Vennoot erkennen de Franchisegever tijdens de precontractuele periode alle informatie te hebben vermeld die zij wensten te verkrijgen en die in hun ogen van enig belang was voor het uitdrukken van een geïnformeerde toestemming tot de Overeenkomst. Zij hebben van de Franchisegever elk gewenst document en elke gewenste informatie verkregen alvorens zich te verbinden.</p>
<p>Zij verklaren bovendien dat zij in geen geval op legitieme wijze onwetend kunnen zijn van publieke informatie (bijvoorbeeld, maar niet beperkt tot, bij de griffie van de rechtbanken, in het Belgisch Staatsblad, in de Benelux-merkendatabank, bij het EUIPO (Bureau voor intellectuele eigendom van de Europese Unie) en bij de WIPO (Wereldorganisatie voor de intellectuele eigendom), op een website of in de pers) of van informatie die toegankelijk is mits een eenvoudige inspanning van hun kant (zoals bijvoorbeeld, maar niet beperkt tot, het aankopen van een marktstudie, de toegang tot de gedetailleerde rekeningen van de andere leden van het Netwerk die deze zonder vertrouwelijkheid neerleggen).</p>
<h4>II.2.6. Contractvrijheid</h4>
<p>De Franchisenemer en de Vennoot verklaren vrijelijk te hebben gewenst van de Knowhow te genieten en het Merk te exploiteren, zonder daartoe op enigerlei wijze te zijn gedwongen door de Franchisegever of door de omstandigheden, ook al waren die van economische aard. Zij hadden aldus de keuze om al dan niet te contracteren en hebben ervoor gekozen te contracteren.</p>
<h4>II.2.7. Analyse en onderhandeling van de Overeenkomst</h4>
<p class="dip-intro">De Franchisenemer en de Vennoot verklaren:</p>
<ul>
<li>de Overeenkomst te hebben bestudeerd om de draagwijdte van de aangegane verplichtingen te vatten en de tegenprestaties ervan en het evenwicht van de wederzijdse verplichtingen te beoordelen;</li>
<li>nauwkeurig kennis te hebben genomen van de draagwijdte van al haar essentiële bedingen, met name die welke in het DIP zijn bedoeld, en van elk ander beding dat zij essentieel achten;</li>
<li>te hebben begrepen dat de algemene voorwaarden hun niet werden opgelegd maar met de Franchisegever konden worden besproken;</li>
<li>hun opmerkingen over de Overeenkomst te hebben geformuleerd;</li>
<li>de voorwaarden van de Overeenkomst daadwerkelijk te hebben onderhandeld.</li>
</ul>
<p>Het resultaat van deze onderhandelingen komt tot uiting in de bedingen van de Overeenkomst, zoals hierna aanvaard.</p>
<h4>II.2.8. Verklaringen van de Franchisenemer en van de Vennoot over hun situatie</h4>
<p class="dip-intro">De Franchisenemer en de Vennoot verklaren bovendien:</p>
<ul>
<li>niet gebonden te zijn door enige contractuele verbintenis van welke aard ook die hen zou beletten de Overeenkomst te sluiten, en met name een postcontractueel niet-concurrentie- en/of niet-aansluitingsbeding;</li>
<li>door de Franchisegever te zijn ondervraagd over het bestaan van dergelijke verbintenissen en te hebben geantwoord dat deze onbestaande waren;</li>
<li>nooit in staat van gerechtelijke reorganisatie of van faillissement te zijn geweest, noch wettelijk vertegenwoordiger of vennoot te zijn geweest van een vennootschap in gerechtelijke reorganisatie of in faillissement;</li>
<li>nooit te zijn veroordeeld voor het plegen van een wanbedrijf of een misdaad.</li>
</ul>
<p>De Franchisenemer en de Vennoot bevestigen de Franchisegever tijdens de precontractuele periode volledige, juiste, oprechte en waarheidsgetrouwe informatie te hebben meegedeeld.</p>
<p>Al deze verklaringen zijn absoluut bepalend voor de toestemming van de Franchisegever tot de Overeenkomst.</p>
<h3>II.3. BEROEP OP EEN HANDELSVENNOOTSCHAP</h3>
<p>De Vennoot verklaart dat hij alleen de organisatiemodaliteiten van zijn uitbating heeft bepaald.</p>
<p>Hij heeft beslist een handelsvennootschap op te richten die aan deze uitbating is gewijd, met name om zijn beroepsvermogen af te scheiden van zijn privévermogen, dat hij aldus heeft willen beschermen.</p>
<p>De oprichting van deze vennootschap had eveneens tot doel de financiering ervan te vergemakkelijken, door de mogelijkheid open te laten een beroep te doen op financiering met kapitaal of door de uitgifte van schuld, maar ook om op termijn de overdracht ervan te vergemakkelijken.</p>
<h3>II.4. BEVESTIGING VAN DE WIL OM TE CONTRACTEREN</h3>
<p>Bijgevolg hebben de Franchisenemer en de Vennoot er vrijelijk en met volledige kennis van zaken voor gekozen franchisenemers van het Netwerk te worden. Zij leggen deze verklaring af in het licht van de informatie die zij tijdens de precontractuele fase hebben verzameld of hadden moeten verzamelen, na zich persoonlijk, zoals elke zelfstandige handelaar moet doen, te hebben vergewist van de haalbaarheid van hun project en van hun belangen en capaciteiten om de uitbating van het Verkooppunt tot een goed einde te brengen, zowel op intellectueel en moreel als op financieel vlak.</p>
<p>De Franchisenemer en de Vennoot verklaren zich volkomen geïnformeerd over de mogelijkheden en de vereisten van de franchiseformule en handhaven de uitdrukking van hun wens om te genieten van het Merk, de Knowhow en de voordelen, maar ook de verplichtingen, die de deelname aan een in franchise georganiseerd handelsnetwerk met zich meebrengt.</p>
<p>De Franchisenemer erkent bovendien het risico te nemen om zijn handelsactiviteit onder zijn eigen uitsluitende verantwoordelijkheid te ontwikkelen, doch volgens de voorschriften verbonden aan het imago van het Merk en van het Netwerk.</p>
<p>De Overeenkomst bepaalt de wederzijdse rechten en verplichtingen tussen de Franchisegever, de Franchisenemer en de Vennoot, en meer in het algemeen tussen de Franchisenemer en het Netwerk.</p>
<p>Bijgevolg, en overeenkomstig onderhavige preambule die de gemeenschappelijke bedoeling van de Partijen weergeeft, wensen zij het volgende overeen te komen.</p>
<p style="text-align:center"><strong>DIT UITEENGEZET ZIJNDE, WERD HET VOLGENDE VASTGESTELD EN OVEREENGEKOMEN:</strong></p>
<h2>III. ALGEMENE VOORWAARDEN DIE VOORAFGAAND AAN HET SLUITEN VAN DE OVEREENKOMST TER BESPREKING AAN DE PARTIJEN WORDEN VOORGELEGD</h2>
<h3>1 INHOUD VAN DE OVEREENKOMST</h3>
<h4>1.1 Toekenning van de franchise</h4>
<p>De Franchisegever kent aan de Franchisenemer, die aanvaardt, volgens de bepalingen en voorwaarden van de Overeenkomst, het recht en de verplichting toe om de Diensten te verlenen en de Producten te verdelen, onder het Uithangbord, volgens de Knowhow, in en vanuit het Verkooppunt, met het genot van de bijstand van de Franchisegever zoals omschreven in artikel 4 hieronder en van de licentie op het Merk.</p>
<h4>1.2 Specifiek karakter van de toekenning van de franchise</h4>
<p>De onderhavige franchise wordt specifiek toegekend voor het Verkooppunt aangeduid in artikel 23 van de Overeenkomst, dat uitsluitend voor de uitbating van de franchise bestemd moet worden.</p>
<p>De Franchisenemer mag op het Grondgebied geen ander Verkooppunt openen dan het Verkooppunt waarvan het adres in artikel 23 van de Overeenkomst is vermeld. Hij mag zijn activiteit niet verplaatsen of overbrengen naar een ander pand of een andere locatie, behoudens voorafgaande schriftelijke toestemming van de Franchisegever en de opmaak van een specifiek addendum bij de Overeenkomst.</p>
<h4>1.3 Exclusiviteit van het Uithangbord</h4>
<p>De Overeenkomst verleent aan de Franchisenemer een exclusiviteit op het gebruik van het Merk voor het verlenen van de Diensten en de verspreiding van de Producten in of vanuit het Verkooppunt, onder het Uithangbord, op het Grondgebied; deze exclusiviteit geldt voor de volledige duur van de Overeenkomst.</p>
<p>De aan de Franchisenemer toegekende exclusiviteit moet worden begrepen als een exclusiviteit van het Uithangbord. Bijgevolg mag de Franchisegever binnen het Grondgebied geen nieuwe Verkooppunten onder het Uithangbord vestigen, noch in de vorm van een merklicentie, een franchise, een bijkantoor of een dochtervennootschap, noch via enig ander juridisch middel dat van de franchise verschilt.</p>
<p>Daarentegen erkent en aanvaardt de Franchisenemer uitdrukkelijk dat de Producten en de Diensten op het Grondgebied door de Franchisegever mogen worden verspreid, rechtstreeks of onrechtstreeks via derden, voor zover dit niet gebeurt in of vanuit monomerk-Verkooppunten die onder het Uithangbord worden uitgebaat, en voor zover die verspreiding geen gebruik maakt van de door de Franchisenemer verleende Diensten en beperkt blijft tot de Producten. De Franchisegever is bovendien vrij om de Knowhow geheel of gedeeltelijk te gebruiken onder een ander merk dan het Merk, hetzij persoonlijk, hetzij door enige overeenkomst met enige derde te sluiten.</p>
<h4>1.4 Territorialiteit van de activiteit</h4>
<p>De Franchisenemer verbindt zich ertoe de grondgebieden te eerbiedigen die de Franchisegever aan derden heeft toegekend, alsook de exclusiviteit die de Franchisegever zich op de andere grondgebieden heeft voorbehouden. In dat opzicht zal hij er geen actieve verkoopcampagnes voeren (bijvoorbeeld, zonder dat deze lijst volledig is: direct mailing, het versturen van ongevraagde e-mails, huisbezoeken, reclameboodschappen op de radio, op de televisie, in de pers of op het internet die op een bepaald geografisch doelpubliek zijn gericht).</p>
<h3>2 DUUR</h3>
<h4>2.1 Bepaling van de duur</h4>
<p>De Overeenkomst treedt in werking op de datum bepaald in artikel 25 van de Overeenkomst.</p>
<p>De duur van de Overeenkomst bedraagt negen (9) jaar vanaf die datum, vermeerderd met de termijn die verstrijkt tussen die datum en de datum van opening van het Verkooppunt voor het publiek, die uiterlijk binnen een termijn van 4 maanden na de datum van inwerkingtreding van de Overeenkomst moet plaatsvinden.</p>
<p>Zij blijft van kracht tot het intreden van de Einddatum, datum waarop zij ophoudt gevolgen te hebben.</p>
<p>Vanaf de opening van het Verkooppunt verbindt de Franchisenemer zich ertoe het Verkooppunt gedurende de duur van de Overeenkomst en volgens de vereiste openingsuren open te houden.</p>
<h4>2.2 Hernieuwing</h4>
<p>De Overeenkomst kan niet stilzwijgend worden hernieuwd. De betrekkingen tussen de Partijen eindigen van rechtswege op de Einddatum indien de Partijen geen nieuwe overeenkomst sluiten, en dit zonder formaliteiten of vergoedingen van de ene of de andere zijde.</p>
<p>Indien, niettegenstaande wat voorafgaat, de betrekkingen tussen de Partijen gedurende een termijn van ten minste drie (3) maanden na het intreden van de Einddatum zouden worden voortgezet zonder dat zij een nieuwe overeenkomst hebben gesloten, wordt uitdrukkelijk overeengekomen dat de bepalingen van de Overeenkomst van toepassing blijven, waarbij de tussen hen bestaande overeenkomst evenwel een overeenkomst van onbepaalde duur wordt. Elk van de Partijen kan die overeenkomst dan op elk ogenblik beëindigen, mits inachtneming van een opzegtermijn van zes (6) maanden.</p>
<h3>3 MERK: INTELLECTUELE EIGENDOMSRECHTEN</h3>
<h4>3.1 Verplichtingen van de Franchisegever</h4>
<p>Als essentiële verplichting verleent de Franchisegever aan de Franchisenemer het gebruiksrecht op het Merk voor het verlenen van de Diensten en de verspreiding van de Producten in of vanuit het Verkooppunt, volgens de Knowhow en met strikte naleving van de bepalingen van de Overeenkomst.</p>
<p>De Franchisegever waarborgt aan de Franchisenemer enkel het bestaan van het Merk.</p>
<p>De Franchisegever verklaart dat het Merk, op het ogenblik van het sluiten van de onderhavige overeenkomst, niet het voorwerp uitmaakt van enige gehele of gedeeltelijke overdracht, noch van enige verbintenis uit hoofde van enige zekerheid, zoals een bijzondere of algemene inpandgeving, met inbegrip van een burgerlijk pand, en dat het niet het voorwerp uitmaakt van enige betwisting of enig geding van welke aard ook.</p>
<h4>3.2 Verplichtingen van de Franchisenemer</h4>
<p class="dip-l3"><u>3.2.1 Evolutie van het Merk</u></p>
<p>De Franchisenemer erkent het evolutieve karakter van het Netwerk en van het Uithangbord.</p>
<p>Het Merk kan aldus elk ander merk aanduiden waarop de Franchisegever rechten zou bezitten en waaronder hij het Netwerk geheel of gedeeltelijk zou willen laten uitbaten, met het oog op de verdeling van de Producten en het verlenen van de Diensten.</p>
<p>Bijgevolg aanvaardt de Franchisenemer en verbindt hij zich er uitdrukkelijk toe om, in het kader van de uitvoering van de Overeenkomst, elke evolutie van het Merk en van het Uithangbord die de Franchisegever bij Kennisgeving zou meedelen, door te voeren, en dit zonder dat die evolutie van het Uithangbord een grond tot beëindiging van de Overeenkomst ten laste van de Franchisegever kan vormen.</p>
<p>De Franchisenemer beschikt over een termijn van twee (2) maanden vanaf de Kennisgeving van de evolutie van het Uithangbord om de wijzigingen door te voeren die daaruit voortvloeien, met name de wijziging van het uithangbord van het Verkooppunt, van het Handelsdrukwerk en van de Communicatiedragers en, in het algemeen, van elk element dat de visuele identificatie van het Netwerk door derden mogelijk maakt, volgens de modaliteiten die de Franchisegever hem zal meedelen.</p>
<p class="dip-l3"><u>3.2.2 Gebruik van het Merk</u></p>
<p>De Franchisenemer verbindt zich ertoe uitsluitend het Merk als Uithangbord te gebruiken om de Diensten en Producten in of vanuit het Verkooppunt te verspreiden, overeenkomstig de Knowhow, en het Merk te gebruiken voor de weergave op zijn Communicatiedragers met het oog op de verspreiding van de Producten, onder de voorwaarden en volgens de modaliteiten bepaald in artikel 3.2.6 van de Overeenkomst. De Franchisenemer moet zijn benaming en zijn identificatiegegevens vermelden.</p>
<p>Geen enkele andere dienst dan de Diensten mag met gebruik van het Merk worden verleend en geen enkel ander product dan de Producten mag met gebruik van het Merk worden verkocht. Het is de Franchisenemer verboden enig ander merk te gebruiken om de Diensten aan te duiden of te verlenen en de Producten te verspreiden. Deze verplichtingen zijn bepalend voor de toestemming van de Franchisegever tot de Overeenkomst.</p>
<p>Geen enkel ander gebruik van het Merk is toegestaan.</p>
<p>Er wordt uitdrukkelijk gepreciseerd dat alle onderscheidende tekens die betrekking hebben op het Merk de onvervreemdbare en ondeelbare eigendom blijven van de houder van het Merk en van zijn rechthebbenden. De Franchisenemer erkent dat uitsluitend de houder van het Merk en/of de Franchisegever het recht heeft om varianten van het Merk te deponeren om met name andere categorieën van producten of diensten aan te duiden die niet door de Overeenkomst worden gedekt, of, ruimer, elk product of elke dienst die hij nuttig acht aan te duiden.</p>
<p>De Franchisenemer erkent dat hij geen enkel recht, geen enkele titel en geen enkel belang in het Merk heeft verworven, met uitzondering van het recht om het in het kader van de Overeenkomst te gebruiken. Het is hem bijgevolg verboden het Merk of enig namaakmerk, niet-onderscheidend merk en/of merk dat verwarring met het Merk kan stichten te deponeren en, in het algemeen, afbreuk te doen aan de merkrechten. Deze verbodsbepalingen gelden zowel op het Grondgebied als in elk ander land, en dit zelfs indien de klassen van het depot verschillen van die welke voor het Merk zijn weerhouden.</p>
<p>Evenzo is het hem verboden het Merk of enig ander namaakmerk dat twijfel kan doen ontstaan bij derden als domeinnaam te registreren, of het waar dan ook te gebruiken als benaming, handelsnaam, uithangbord, domeinnaam of in enige andere vorm die te zijnen gunste een anterioriteit zou kunnen doen ontstaan.</p>
<p>Het is de Franchisenemer verboden aan het Merk enig ander merk, enige benaming, enig logo, enig onderscheidend teken, achtervoegsel of voorvoegsel toe te voegen, of op enigerlei wijze het uiterlijk of de kenmerken ervan te wijzigen, dan wel die van het Handelsdrukwerk en/of van de Communicatiedragers die met het Merk verbonden zijn.</p>
<p>De Franchisenemer mag in geen geval, op welke wijze en uit welken hoofde ook, aan een derde enig recht toekennen op het gebruik van het Merk en, in het algemeen, op alle emblemen, modellen, letterwoorden en onderscheidende tekens van het Netwerk.</p>
<p>Het hem toegekende gebruik van het Merk is strikt persoonlijk.</p>
<p>Het Merk mag in geen geval voorkomen in de maatschappelijke benaming van de Franchisenemer, worden ingeschreven in enige rubriek van de Kruispuntbank van Ondernemingen of in het rechtspersonenregister, of voorkomen in de benaming van zijn bankrekeningen, in welke vorm dan ook. De Franchisenemer verbindt zich er aldus toe steeds onder zijn eigen maatschappelijke benaming op te treden en te handelen en het Merk uitsluitend binnen het kader en onder de beperkingen van de Overeenkomst te gebruiken.</p>
<p>Alle verplichtingen van deze clausule ten laste van de Franchisenemer worden bovendien onderschreven door de Vennoot, die zich daartoe verbindt en zich tevens sterk maakt voor elke handelsvennootschap of elke groepering waarin hij, rechtstreeks of onrechtstreeks en uit welken hoofde ook, zou gaan deelnemen.</p>
<p>De bepalingen van dit artikel, met uitzondering van het eerste lid, blijven gevolgen hebben, niettegenstaande de beëindiging van de Overeenkomst om welke reden ook, zowel ten aanzien van de Franchisenemer als ten aanzien van de Vennoot, hun leven lang, ongeacht of hij rechtstreeks of onrechtstreeks handelt en in welke hoedanigheid ook, zowel op het Grondgebied als in elke andere Staat.</p>
<p class="dip-l3"><u>3.2.3 Ontwikkeling van de bekendheid van het Merk</u></p>
<p>De Franchisenemer verbindt zich ertoe bij te dragen tot de ontwikkeling en de instandhouding van het Merk. Hij zal ernaar streven over het Merk en over zijn onderneming in positieve bewoordingen te communiceren, met inachtneming van de taalelementen die eigen zijn aan het Merk, zoals omschreven in het Operationeel Handboek. De Franchisegever houdt zich ter beschikking van de Franchisenemer om hem te helpen bij het beantwoorden van verzoeken van de media of bij het opstellen van zijn boodschappen vóór de verspreiding ervan, aangezien die coördinatie nuttig is voor de eenvormigheid van het publieke discours over het Merk.</p>
<p>De Franchisenemer onthoudt zich van elke lasterlijke uitlating ten aanzien van de Franchisegever en van elke kleinering die de Diensten, het Merk en/of, rechtstreeks of onrechtstreeks, het Netwerk kan schaden. Elke schending van deze clausule vormt een ernstige tekortkoming die een poging tot destabilisatie van het Netwerk uitmaakt en rechtvaardigt de beëindiging van de Overeenkomst zonder opzegtermijn ten laste van de Franchisenemer, onder de voorwaarden bepaald in artikel 12.1.1 van de Overeenkomst.</p>
<p>De Franchisenemer zal zich ervan onthouden iets te zeggen of te doen, of meer in het algemeen een houding aan te nemen, die het imago van het Merk zou kunnen schaden, zowel tijdens de precontractuele en de contractuele periode als tijdens de postcontractuele periode.</p>
<p class="dip-l3"><u>3.2.4 Inbreuken op het gebruik van het Merk</u></p>
<p>De Franchisenemer moet de Franchisegever onverwijld op de hoogte brengen van elke inbreuk op het Merk en/of op het concept door een derde waarvan hij kennis zou hebben, alsook van het gebruik door derden van enig ander merk, uithangbord en/of enige andere maatschappelijke benaming die verwarring met het Merk kan stichten. Hij bezorgt de Franchisegever alle informatie waarover hij beschikt over dergelijk gebruik of dergelijke namaak.</p>
<p>Overeenkomstig artikel 25 van Verordening (EU) 2017/1001 van 14 juni 2017 inzake het Uniemerk beslist de houder van het Merk alleen over de opportuniteit van een vordering wegens namaak. Indien hij een dergelijke vordering noodzakelijk acht, draagt hij de kosten ervan en komt de eventuele schadevergoeding die kan worden verkregen hem toe.</p>
<p>Bovendien heeft elk van de partijen de mogelijkheid om elke derde te vervolgen wegens onrechtmatige, oneerlijke of parasitaire mededinging, in de mate van haar belang en uitsluitend op eigen kosten, risico en voordeel. De Franchisenemer verbindt zich er evenwel toe de voorafgaande schriftelijke toestemming van de Franchisegever te verkrijgen vóór het instellen van enige vordering. Met het oog daarop bezorgt hij hem alle stukken waaruit de feitelijke en juridische elementen blijken die de vordering kunnen staven die hij in rechte wenst in te stellen.</p>
<p class="dip-l3"><u>3.2.5 Uithangborden</u></p>
<p>De Franchisenemer moet op eigen kosten op de gevel van zijn pand een of meer uithangborden met het Merk aanbrengen en in stand houden, overeenkomstig het Architecturaal Charter.</p>
<p>De Franchisenemer verbindt zich ertoe het nodige te doen om de administratieve vergunningen te verkrijgen die voor het plaatsen van het uithangbord vereist zijn. De Franchisegever kan niet aansprakelijk worden gesteld voor het niet verkrijgen van die vergunningen of voor de termijn waarbinnen ze worden verkregen.</p>
<p class="dip-l3"><u>3.2.6 Grafisch Charter - Communicatiedragers en Handelsdrukwerk</u></p>
<p class="dip-intro">De Franchisegever heeft geen specifieke communicatiedragers ontwikkeld. Indien dergelijke dragers worden ontwikkeld, verbindt de Franchisenemer zich ertoe deze als volgt na te leven:</p>
<p><em>Grafisch Charter</em></p>
<p>De Franchisenemer moet het Grafisch Charter verplicht naleven voor de verspreiding van de Diensten en Producten in en vanuit het Verkooppunt, en moet dit strikt in acht nemen.</p>
<p>De Franchisegever behoudt de exclusieve eigendom van het Grafisch Charter en van de toegankelijke dragers alsook van de identificatiecode, zodat deze (en/of kopieën ervan) bij het einde van de Overeenkomst aan de Franchisegever worden teruggegeven.</p>
<p><em>Communicatiedragers en Handelsdrukwerk</em></p>
<p>Om de identiteit van het Merk en de eenvormigheid van zijn imago te vrijwaren, erkent de Franchisenemer dat het noodzakelijk is dat alle Communicatiedragers en al het Handelsdrukwerk het Merk dragen en volledig in overeenstemming zijn met het Grafisch Charter.</p>
<p>Daarom erkent de Franchisenemer dat het noodzakelijk is dat het ontwerp van alle Communicatiedragers en van al het Handelsdrukwerk onder vergelijkbare en performante voorwaarden gebeurt, wat enkel mogelijk is door die taken bij de Franchisegever te centraliseren. Daarom verbindt de Franchisenemer zich ertoe het Handelsdrukwerk en de Communicatiedragers te laten ontwerpen door de Franchisegever of door elke leverancier die door de Franchisegever op exclusieve basis is erkend, tegen de algemene en bijzondere verkoopsvoorwaarden en het tarief die op de datum van de bestelling gelden bij de Franchisegever of bij de op exclusieve basis erkende leverancier(s).</p>
<p>De Franchisenemer mag de Communicatiedragers en het Handelsdrukwerk laten vervaardigen bij elke door de Franchisegever erkende leverancier of, in voorkomend geval, bij de Franchisegever.</p>
<p>De Franchisenemer mag de Communicatiedragers en het Handelsdrukwerk eveneens laten vervaardigen bij elke leverancier van zijn keuze, op voorwaarde dat die documenten in overeenstemming zijn met het door de Franchisegever meegedeelde Grafisch Charter.</p>
<p>De Franchisenemer verbindt zich er in dat geval toe de drukproef en de oplagen vooraf schriftelijk door de Franchisegever te laten goedkeuren, zodat deze zich van de naleving van het Grafisch Charter kan vergewissen; zij worden geacht door de Franchisegever te zijn goedgekeurd indien de Franchisegever niet antwoordt binnen een termijn van vijftien (15) dagen na de mededeling van de drukproeven en de oplagen door de Franchisenemer aan de Franchisegever. Indien de Communicatiedragers en/of het Handelsdrukwerk waarop het Merk is weergegeven en die aldus door een niet door de Franchisegever erkende derde zijn vervaardigd, niet in overeenstemming zijn, mag de Franchisenemer ze niet gebruiken en is hij gehouden ze op eigen kosten te vernietigen, waarbij hij alleen alle gevolgen draagt. Dit geldt niet indien de franchisegever zijn afkeuring niet binnen de voorziene termijn van (15) dagen meedeelt.</p>
<p>De Franchisegever behoudt zich uitdrukkelijk het recht voor om op elk ogenblik de vorm en/of de voorstelling van alle elementen van het Grafisch Charter te wijzigen, wat de wijziging meebrengt van de Communicatiedragers en/of van het Handelsdrukwerk waarin de elementen van het Grafisch Charter worden gebruikt.</p>
<p>Hij geeft de Franchisenemer kennis van die wijzigingen; de Franchisenemer moet alle nodige maatregelen nemen om ze toe te passen en geniet daartoe de gebruikelijke commerciële termijnen.</p>
<p>Om het Merkimago en de gemeenschappelijke identiteit van het Netwerk te vrijwaren, worden de Communicatiedragers en het Handelsdrukwerk waarin de elementen van het Grafisch Charter van het Merk worden gebruikt, ontworpen door de Franchisegever of door de door de Franchisegever erkende leveranciers. De Franchisenemer heeft niet het recht de door de Franchisegever of door de door de Franchisegever erkende leveranciers ontworpen Communicatiedragers en het Handelsdrukwerk te wijzigen of aan te vullen zonder daarvoor vooraf de schriftelijke toestemming te hebben verkregen.</p>
<p class="dip-l3"><u>3.2.7 Bekendmaking van de hoedanigheid van zelfstandig handelaar</u></p>
<p>De benaming “L’ATELIER BY” moet zonder enige uitzondering voorkomen op de reclame-, handels- of vennootschapsdocumenten van de Franchisenemer, voorafgegaan door de woorden, in voldoende grote en zichtbare letters, “Vennootschap {{ franchise_denomination }}, zelfstandig handelaar, lid van het netwerk L’ATELIER BY”, zodat zij niet kan worden verward met de eigen naam of benaming van de Franchisenemer, die steeds gehouden is zijn eigen naam en zijn eigen adres te vermelden, in het bijzonder in alle handels-, vennootschaps- of reclamedocumenten en -papieren.</p>
<p>De naam of de maatschappelijke benaming van de Franchisenemer moet voorkomen op al zijn vennootschaps-, handels- of reclamedocumenten, zodat derden geen enkele twijfel kunnen hebben over de identiteit van de verantwoordelijke eigenaar van het Verkooppunt van de Franchisenemer en over de aard van zijn relatie met de Franchisegever.</p>
<p>De Franchisenemer moet eveneens in het Verkooppunt en aan de buitenzijde ervan zichtbaar een affiche/plaat aanbrengen die zijn statuut van zelfstandige Franchisenemer vermeldt, als toevoeging aan zijn eigen naam en aan het Merk “L’ATELIER BY”, en waarvan het model door de Franchisegever kan worden verstrekt.</p>
<h3>4 TERBESCHIKKINGSTELLING VAN DE KNOWHOW</h3>
<h4>4.1 Opleiding in de Knowhow</h4>
<p class="dip-l3"><u>4.1.1 Initiële opleiding</u></p>
<p><em>Verplichtingen van de Franchisegever</em></p>
<p>De Franchisegever verzorgt, zelf of via dienstverleners van zijn keuze, de initiële opleiding van de Franchisenemer en van de Verantwoordelijke(n) van het Verkooppunt in de kennis van de Knowhow.</p>
<p>Die opleiding, waarvan de duur in artikel 26.3.1 van de Overeenkomst is bepaald, vindt plaats op elke plaats en op de data die door de Franchisegever of door een door de Franchisegever gekozen derde vennootschap worden aangewezen, en kan elke door de Franchisegever bepaalde vorm aannemen.</p>
<p>De initiële opleiding van de Franchisenemer en van de Verantwoordelijke(n) is begrepen in de forfaitaire initiële vergoeding.</p>
<p><em>Verplichtingen van de Franchisenemer</em></p>
<p>De Franchisenemer verbindt zich ertoe de initiële opleiding te volgen zoals bepaald in artikel 4.1.1 hierboven. Hij verbindt zich tot een regelmatige aanwezigheid. De Franchisenemer maakt zich sterk dat de Verantwoordelijke(n) de hierboven omschreven initiële opleiding volgt (volgen).</p>
<p>De uitbating van het Verkooppunt mag pas aanvangen nadat de Franchisenemer en/of de Verantwoordelijke de initiële opleiding heeft (hebben) gevolgd. Evenzo mag de uitbating van het Verkooppunt enkel worden toevertrouwd aan een persoon die de initiële opleiding heeft gevolgd.</p>
<p>Evenzo mag het personeel van het Verkooppunt bedoeld in artikel 26.3.1 zijn functie pas opnemen na de initiële opleiding te hebben gevolgd.</p>
<p>De Franchisenemer verbindt zich ertoe de Franchisegever bij Kennisgeving op de hoogte te brengen van elke vervanging of elke nieuwe aanwerving van een Verantwoordelijke, vóór de datum van indiensttreding en met een termijn die ten minste gelijk is aan de duur van de initiële opleiding die met de betrokken functie overeenstemt, zodat de Franchisegever hun initiële opleiding kan organiseren.</p>
<p>Bovendien wordt na afloop van de initiële opleiding van de Franchisenemer en van de Verantwoordelijke(n) door de Franchisegever een test, waarvan de modaliteiten door de Franchisegever in het Operationeel Handboek zijn bepaald, aan de Franchisenemer en/of aan de Verantwoordelijke(n) voorgelegd. De tests worden als voldoende beschouwd volgens de door de Franchisegever bepaalde modaliteiten.</p>
<p>Daarnaast kunnen de Partijen een bijkomende opleiding van de Verantwoordelijke(n) overeenkomen, gefactureerd volgens de bedragen vermeld in artikel 26.3.1 van de Overeenkomst.</p>
<p><em>Verplichtingen van de overnemer</em></p>
<p>In geval van overdracht van het Verkooppunt in welke vorm ook, en met name in geval van overdracht van de handelszaak of van overdracht van de meerderheid van de aandelen van de vennootschap die eigenaar is van het Verkooppunt in het kader van de artikelen 10 en 11 van de Overeenkomst, wordt uitdrukkelijk overeengekomen dat de overnemer de initiële opleiding moet volgen zoals omschreven in artikel 4.1.1 van de Overeenkomst en volgens de modaliteiten bepaald in de artikelen 4.1.1 en 26.3.1 van de Overeenkomst alsook door de Franchisegever, of volgens de modaliteiten, tarieven inbegrepen, die op de datum van de overdracht in het Netwerk van kracht zouden zijn. De Franchisenemer maakt zich sterk dat de overnemer die verbintenis nakomt.</p>
<p class="dip-l3"><u>4.1.2 Permanente opleiding in de Knowhow</u></p>
<p>(a) <em>Verplichtingen van de Franchisegever</em></p>
<p>De Franchisegever kan aan de Franchisenemer en/of aan de Verantwoordelijke en zijn personeel opleidingen voorstellen die de Franchisenemer en zijn personeel in staat stellen zich aan te passen aan elke evolutie van de Knowhow en deze toe te passen.</p>
<p>Die opleidingen vinden plaats op de plaatsen, op de data en volgens de modaliteiten die door de Franchisegever of door een door de Franchisegever gekozen derde vennootschap worden vastgelegd.</p>
<p><em>Verplichtingen van de Franchisenemer</em></p>
<p>De Franchisenemer verbindt zich ertoe de permanente opleidingen bij te wonen, ten belope van maximaal 5 (vijf) dagen per jaar, en verbindt zich ertoe de prijs te betalen die in artikel 26.3.2 van de Overeenkomst is bepaald. De Franchisenemer maakt zich sterk dat de Verantwoordelijke de hierboven omschreven permanente opleiding volgt.</p>
<h4>4.2 Operationeel Handboek</h4>
<p class="dip-l3"><u>4.2.1 Formalisering van de Knowhow</u></p>
<p>De Franchisenemer erkent de noodzaak om de Knowhow toe te passen en verbindt zich ertoe de Knowhow toe te passen en na te leven bij de uitbating van zijn Verkooppunt.</p>
<p>De Franchisegever heeft een Operationeel Handboek uitgewerkt dat een uitdrukking vormt van de schriftelijke formalisering van de Knowhow en de identificatie ervan mogelijk maakt. Het Operationeel Handboek kan het Architecturaal Charter en het Grafisch Charter bevatten, maar bevat deze niet noodzakelijk.</p>
<p>Om de Franchisenemer de evoluties van de Knowhow te laten genieten, worden de verschillende elementen van het Operationeel Handboek, indien de Franchisegever dit nodig acht, door de Franchisegever bijgewerkt; de Franchisegever brengt de Franchisenemer op de hoogte van alle aanpassingen van de Knowhow, die door de Franchisegever aan de Franchisenemer worden meegedeeld. Er wordt contractueel geen frequentie voor de bijwerking van het Operationeel Handboek vastgelegd.</p>
<p>De Franchisenemer erkent uitdrukkelijk dat de Franchisegever voorbehouden auteursrechten op de inhoud van het Operationeel Handboek bezit. Elke gedeeltelijke of volledige kopie van het Operationeel Handboek vormt namaak.</p>
<p>De Franchisenemer erkent het uiterst vertrouwelijke karakter van alle elementen van het Operationeel Handboek, waarop de vertrouwelijkheidsclausule van artikel 14 van de Overeenkomst van toepassing is. Het is hem aldus verboden het Operationeel Handboek geheel of gedeeltelijk, in welke vorm ook, te kopiëren of aan niet-gemachtigde derden over te maken zonder vooraf een schriftelijke toestemming van de Franchisegever te hebben ontvangen.</p>
<p>De overhandiging van het Operationeel Handboek gebeurt door aan de Franchisenemer een toegang tot het bestand te verlenen via een informaticasysteem dat de raadpleging op afstand mogelijk maakt, ten titel van kosteloze bewaargeving, en waarvan de Franchisenemer de ontvangst zal hebben bevestigd.</p>
<p>Er wordt uitdrukkelijk gepreciseerd dat de Franchisegever de exclusieve eigendom van het Operationeel Handboek behoudt.</p>
<p>Het niet nemen van maatregelen om de vertrouwelijkheid van het Operationeel Handboek en het gebruik ervan door uitsluitend de Franchisenemer te waarborgen, evenals de mededeling ervan aan enige derde, vormt een schending van de vertrouwelijkheidsclausule bepaald in artikel 14 van de Overeenkomst.</p>
<p class="dip-l3"><u>4.2.2 Evolutie van de Knowhow</u></p>
<p>De Knowhow heeft een evolutief karakter. De Franchisenemer erkent en aanvaardt uitdrukkelijk het intrinsiek evolutieve karakter van de Knowhow. Hij verbindt zich er bijgevolg toe elke door de Franchisegever aangebrachte wijziging onmiddellijk toe te passen; alleen de Franchisegever kan een wijziging van de Knowhow invoeren.</p>
<p>De Franchisenemer erkent uitdrukkelijk dat de omschrijving van de Knowhow en van de evoluties ervan uitsluitend aan de Franchisegever toekomt. De Franchisenemer verbindt zich er bijgevolg toe elke evolutie van de Knowhow toe te passen die de Franchisegever hem zou meedelen, zelfs indien de Franchisenemer de door de Franchisegever geïnitieerde evoluties van de Knowhow niet zou goedkeuren, met name indien de Franchisenemer van oordeel zou zijn dat de meegedeelde evoluties van de Knowhow niet in het hogere belang van het Netwerk zijn genomen.</p>
<p>De Franchisenemer erkent dat alleen de Franchisegever de evolutie van de Knowhow beheerst. Hij aanvaardt dat die evolutie de eventuele toevoeging van nieuwe Diensten en/of Producten, nieuwe procedures, technieken en nieuwe instrumenten kan omvatten. In geval van toevoeging van nieuwe diensten en/of producten verbindt hij zich ertoe deze onverwijld aan zijn klanten aan te bieden.</p>
<h4>4.3 Initiële bijstand</h4>
<p class="dip-l3"><u>4.3.1 Bijstand bij de keuze van de locatie van het Verkooppunt door de Franchisenemer</u></p>
<p>De Franchisenemer zoekt zelf de locatie van zijn Verkooppunt volgens de specificaties (type van vestiging, oppervlakte, vorm, lengte van de etalage, passantenstroom) die de Franchisegever verstrekt en die een minimale standaardisering van het imago van het Merk waarborgen. De Franchisenemer verbindt zich er dan ook toe de aanbevelingen en minimale typologische specificaties na te leven die de Franchisegever hem meedeelt voor de keuze van de locatie van het Verkooppunt, teneinde de eenvormigheid van het imago van het Netwerk te vrijwaren.</p>
<p>De Franchisegever, of elke daartoe gemachtigde derde, gaat na of het Verkooppunt in overeenstemming is met de aan de Franchisenemer meegedeelde aanbevelingen en specificaties, door een bezoek aan het Verkooppunt of op afstand, op basis van foto's, plannen en informatie over het Verkooppunt die de Franchisenemer bezorgt, of van elk ander element dat de Franchisegever zou kunnen opvragen.</p>
<p>Die goedkeuring vormt in geen geval een waarborg dat het pand in overeenstemming is met de bouw- of stedenbouwkundige reglementering, noch een waarborg van zijn intrinsieke kwaliteiten, van zijn commerciële waarde, van het vermogen van de Franchisenemer om vanuit dat pand een omzet te realiseren, of van enig ander element. De Franchisenemer blijft als enige verantwoordelijk voor de keuze van de locatie van het Verkooppunt.</p>
<p class="dip-l3"><u>4.3.2 Bijstand bij de inrichting en de decoratie van het Verkooppunt</u></p>
<p>(a) <em>Initiële inrichting en decoratie van het Verkooppunt</em></p>
<p>De architectuur, de inrichting en de decoratie moeten beantwoorden aan specifieke normen die door de Franchisegever zijn bepaald, waaraan de Franchisenemer zich moet conformeren en die de Franchisegever aan de Franchisenemer meedeelt in het Architecturaal Charter en in het Grafisch Charter, die de Franchisenemer zich ertoe verbindt na te leven bij de inrichting van het Verkooppunt.</p>
<p>De Franchisenemer verbindt zich ertoe het nodige te doen om de administratieve vergunningen te verkrijgen die vereist zijn voor de aanvang van de inrichtingswerken van het Verkooppunt, zoals, zonder dat deze lijst beperkend is, de vergunningen voor het plaatsen van het uithangbord, de wijziging van de gevel, een open of gesloten terras, of het leggen van parket, waarbij eraan wordt herinnerd dat het Verkooppunt voor het publiek moet openen binnen de maximumtermijn bepaald in artikel 24 van de Overeenkomst. De Franchisegever kan niet aansprakelijk worden gesteld en kan geen enkel verwijt worden gemaakt wegens het niet verkrijgen van die vergunningen, wat de Franchisenemer in een toestand van contractuele niet-nakoming zou brengen.</p>
<p>Op verzoek van de Franchisenemer kan de Franchisegever de Franchisenemer bij zijn stappen bijstaan.</p>
<p>Om de eenvormigheid van het imago van het Netwerk, van zijn identiteit en van zijn reputatie te waarborgen, verbindt de Franchisenemer zich ertoe een beroep te doen op de Architect voor het opstellen van de plannen voor de aanpassing van de elementen van het Architecturaal Charter aan het pand en van de uitvoeringsplannen van de werken, en verbindt hij zich ertoe de door deze laatste opgestelde plannen na te leven.</p>
<p>De Franchisenemer mag een beroep doen op elke bouwdirectie van zijn keuze en heeft de vrije keuze van de aannemers die de werken uitvoeren.</p>
<p>Na afloop van de werken, die binnen de in artikel 24 van de Overeenkomst bepaalde termijn moeten worden uitgevoerd, gaat de Franchisegever, of elke daartoe gemachtigde derde, door een bezoek aan het Verkooppunt na of de uitgevoerde werken volledig in overeenstemming zijn met de aanpassings- en uitvoeringsplannen en met de visuele identiteit van een Verkooppunt onder het Uithangbord, vóór de aanvang van de uitbating. Hij kan eveneens nagaan of het Verkooppunt in overeenstemming is met de aan de Franchisenemer meegedeelde aanbevelingen en specificaties, op afstand, op basis van foto's, plannen en informatie over het Verkooppunt die de Franchisenemer bezorgt of van elk ander element dat de Franchisegever zou kunnen opvragen, dan wel door een bezoek aan het Verkooppunt. Die controle heeft enkel betrekking op dat aspect en houdt geen enkele goedkeuring of waarborg in van de uitgevoerde werken en van hun overeenstemming met de regels van de kunst. Die controle vormt in de geest van de Partijen evenmin een goedkeuring van het pand, die niet kan worden afgeleid uit het louter naleven en het controleren van de naleving van architecturale voorschriften voor de inrichting van het Verkooppunt; deze bepaling heeft geen ander doel dan voor het publiek een eenvormig imago van het Merk te waarborgen.</p>
<p>De uitbating van het Verkooppunt mag niet aanvangen, en het Verkooppunt mag niet voor het publiek worden geopend, indien de inrichting en/of de aankleding van het Verkooppunt niet in overeenstemming is met het Architecturaal Charter. In dat geval moet de Franchisenemer zo spoedig mogelijk alle herstelwerken uitvoeren om de in artikel 24 van de Overeenkomst bepaalde termijn na te leven.</p>
<p>Alle kosten voor de inrichting, de aankleding en de bewegwijzering van het Verkooppunt en, in het algemeen, alle kosten verbonden aan de werken die voor de opening en de uitbating ervan nodig zijn, worden door de Franchisenemer aangegaan en gedragen.</p>
<p>De Franchisenemer draagt als enige de verantwoordelijkheid voor de oplevering van de werken. De Franchisegever kan geen enkele aansprakelijkheid oplopen wegens de uitgevoerde werken.</p>
<p><em>Evolutie </em></p>
<p>De Franchisenemer erkent het belang en de noodzaak van de aanpassing van het imago van het Merk en van het Netwerk aan de evolutie van de markt en van de klanten. Hij erkent bijgevolg de noodzaak om wijzigingen aan te brengen aan de binnen- en buiteninrichting van het Verkooppunt die zouden voortvloeien uit een evolutie van het Architecturaal Charter na de initiële inrichting van het Verkooppunt, uitgevoerd ter uitvoering van punt 4.3.2 (a) hierboven.</p>
<p class="dip-intro">De Franchisegever kan van de Franchisenemer eisen dat hij werken uitvoert om het Verkooppunt in overeenstemming te brengen met het concept, zodra de architecturale voorschriften van de Franchisegever zijn geëvolueerd. Die werken moeten worden uitgevoerd binnen een termijn van zes (6) maanden vanaf het verzoek van de Franchisegever. Hij kan de Franchisenemer evenwel geen werken opleggen waarvan de kostprijs hoger zou zijn dan het bedrag van de werken die voor de initiële inrichting van het Verkooppunt zijn uitgevoerd, afgeschreven op de datum van de Kennisgeving door de Franchisegever van het verzoek tot toepassing van dit artikel, voor de ruwbouw-, afwerkings-, inrichtings- en normaliseringswerken. Dat bedrag wordt jaarlijks herzien, op de verjaardatum van de Overeenkomst, op basis van de index van de bouwkosten (ICC) zoals gepubliceerd door de ABEX, met toepassing van de volgende formule:</p>
<p style="text-align:center">C1 = <u>C0 xICC1</u></p>
<p style="text-align:center">ICC0</p>
<p>C1 = herziene kostprijs</p>
<p>C0 = oorspronkelijke kostprijs, bepaald in dit artikel</p>
<p>ICC0 = laatste ABEX-index gepubliceerd op de datum van de vorige herziening of oorspronkelijke index (laatste index gepubliceerd op de datum van ondertekening van de Overeenkomst)</p>
<p>ICC1 = laatste ICC-index gepubliceerd op de datum van de herziening.</p>
<p>Indien de Franchisegever de Franchisenemer verzoekt die verbouwingen uit te voeren vanaf het 5de (vijfde) lopende jaar na de ondertekening van de Overeenkomst, wordt met de Franchisenemer een nieuwe overeenkomst van negen (9) jaar ondertekend, in overeenstemming met de overeenkomst die op dat ogenblik in het Netwerk van kracht is, met ingang van de uitvoering van de werken, tenzij de Franchisenemer verkiest dat de Overeenkomst op de Einddatum eindigt.</p>
<p>Niet in dat bedrag begrepen zijn de lopende onderhoudskosten, zoals schilderwerk, onderhoud van de vloeren, klimaatregeling en elektriciteit, die de Franchisenemer moet maken om het imago van het Verkooppunt in stand te houden.</p>
<p><em>Bevoorrading in Meubilair</em></p>
<p>De Franchisenemer erkent dat de franchise “L’ATELIER BY” een standaardisering van het Merkimago veronderstelt. De Franchisenemer verbindt zich ertoe dat de binnen- en buiteninrichting van het Verkooppunt de specifieke decoratie van de Verkooppunten van het Netwerk in acht neemt, en zich in overeenstemming te brengen met de door de Franchisegever vastgelegde normen door het Meubilair te gebruiken. Het Architecturaal Charter en de inrichting worden gekenmerkt door een specifieke architectuur, kleurcode en tekeningen, waarin het Meubilair, dat specifiek en exclusief is, volgens een vastgelegde opstelling wordt ingepast.</p>
<p>Om die redenen, en omdat zij onontbeerlijk zijn voor het behoud van de identiteit van het Merk en speciaal zijn ontworpen om met de uitbating ervan te worden geassocieerd, verbindt de Franchisenemer zich ertoe zich voor de aankoop van het Meubilair uitsluitend bij de Franchisegever en/of zijn erkende leveranciers te bevoorraden, tegen de algemene en bijzondere verkoopsvoorwaarden en het tarief die op de datum van de bestelling bij de Franchisegever en/of zijn erkende leveranciers gelden.</p>
<p>Er wordt uitdrukkelijk aan herinnerd dat de lijst van het Meubilair kan evolueren, wat de Franchisenemer uitdrukkelijk aanvaardt. De Franchisegever kan die lijst aldus eenzijdig wijzigen, uitbreiden of bepaalde elementen van het Meubilair tijdelijk of definitief schrappen. Hij kan de Franchisenemer tijdens de duur van de Overeenkomst, voor de uitbating van het Verkooppunt, niet verplichten meubilair aan te kopen voor een bedrag van meer dan 300 € per vierkante meter en per periode van vier (4) jaar. Die verzoeken tot evolutie kunnen een of meerdere keren worden gedaan tijdens elke periode van vier (4) jaar, berekend vanaf de datum van ondertekening van de Overeenkomst, op voorwaarde dat het totale bedrag de aldus bepaalde drempel niet overschrijdt.</p>
<p>In elk geval moet de Franchisenemer de voorschriften van de Franchisegever betreffende het meubilair van het Verkooppunt nauwkeurig naleven, zoals beschreven in het Architecturaal Charter.</p>
<p><em>Onderhoud van de inrichting en de aankleding van het Verkooppunt</em></p>
<p>Om de eenvormigheid van het Netwerk, zijn identiteit en zijn reputatie te waarborgen, verbindt de Franchisenemer zich ertoe om tijdens de uitvoering van de Overeenkomst de vloeren, de muren, het schilderwerk alsook het Meubilair en de andere inrichtings- en aankledingselementen dan het Meubilair te onderhouden en in perfecte staat van onderhoud te houden.</p>
<p class="dip-l3"><u>4.3.3 Hulp bij de opening van het Verkooppunt</u></p>
<p>De opening van het Verkooppunt wordt gevolgd door de lanceringsperiode bepaald in artikel 4.5 van de Overeenkomst, gedurende welke de Franchisegever een openingsbegeleider ter beschikking van de Franchisenemer stelt, die tot taak heeft hem bij te staan bij de toepassing van de Knowhow, overeenkomstig het Operationeel Handboek.</p>
<h4>4.4 Commerciële bijstand en permanente ondersteuning</h4>
<p class="dip-l3"><u>4.4.1 Informaticabijstand en gegevens</u></p>
<p>De Franchisegever wijst de Franchisenemer een of meer softwareprogramma's aan die door hemzelf of door een of meer derden zijn ontwikkeld, op de markt beschikbaar zijn en waarvan het gebruik vereist is om het imago van het Merk te waarborgen.</p>
<p>De Franchisenemer erkent dat het voor het beheer van het Verkooppunt en van het Netwerk in zijn geheel noodzakelijk is dat de verschillende Verkooppunten waaruit het bestaat over eenvormige informatica-instrumenten beschikken, die zowel op het vlak van programmeertalen als op het vlak van het beheer van de procedures compatibel zijn. Daarom verbindt de Franchisenemer zich ertoe de Software uitsluitend te huren bij de derde-uitgever(s) die door de Franchisegever is (zijn) erkend en die de Software ook aan andere personen dan de leden van het Netwerk kunnen verspreiden, en de bepalingen van het Operationeel Handboek betreffende de Software en het vereiste informaticamaterieel na te leven.</p>
<p>De Franchisenemer houdt zich aan alle instructies van de uitgever van de Software betreffende de gebruiksmodaliteiten van de Software.</p>
<p>(a) <u>Evoluties van de Software en van de functionaliteiten</u></p>
<p>De Software werkt via een toegang op afstand, wat vereist dat de Franchisenemer toegang heeft tot het internet. Die internettoegang is niet in de Overeenkomst begrepen en moet door een derde telecomoperator worden geleverd, onder zijn uitsluitende verantwoordelijkheid en naar vrije keuze van de Franchisenemer. De Franchisenemer verbindt zich ertoe een internettoegangscontract af te sluiten dat hem steeds een voldoende snelheid waarborgt om de snelle en efficiënte werking van de Software mogelijk te maken, volgens de beste technische praktijken die op de markt beschikbaar zijn.</p>
<p>De Franchisenemer verklaart de hierboven beschreven functionaliteiten te aanvaarden en nu reeds zijn akkoord te geven met de evoluties van de functionaliteiten die aan de Software kunnen worden aangebracht.</p>
<p>De Franchisenemer moet de aan de Software aangebrachte wijzigingen, de nieuwe versie(s) van de Software en de nieuwe software die binnen het Netwerk wordt uitgerold toepassen, en dit vanaf de datum van terbeschikkingstelling ervan, zoals die door de Franchisegever of door de uitgever van de Software aan de Franchisenemer wordt meegedeeld. De Franchisenemer geeft daarnaast nu reeds zijn akkoord met elke verandering van software die de Franchisegever in het kader van de uitvoering van de Overeenkomst zou initiëren, waarbij de door de Franchisegever gekozen nieuwe software bindend is voor de Franchisenemer. Indien de Franchisenemer weigert de nieuwe software of de nieuwe versie van de Software te gebruiken, kan de Franchisegever oordelen dat de Franchisenemer een ernstige tekortkoming aan de verplichtingen uit de Overeenkomst heeft begaan, kan hij het uitdrukkelijk ontbindend beding toepassen en de beëindiging van de Overeenkomst nastreven met toepassing van artikel 12.1.2 van de Overeenkomst.</p>
<p>De Franchisenemer verbindt zich ertoe steeds over Software in goede gebruiksstaat te beschikken die de uitbating van het Verkooppunt mogelijk maakt, overeenkomstig de bepalingen van het Operationeel Handboek.</p>
<p>De Franchisenemer betaalt rechtstreeks aan de uitgever van de Software de prijs voor de aankoop of de installatie van de Software en/of de vergoeding voor het gebruik en/of het onderhoud van de Software, tegen de tariefvoorwaarden die bij de uitgever van de Software gelden.</p>
<p>De Franchisenemer verbindt zich ertoe steeds over informaticamaterieel te beschikken dat compatibel is met de Software, of met elke nieuwe software die deze zou vervangen, en dat het gebruik ervan mogelijk maakt volgens de voorschriften van de Franchisegever of van de uitgever van de Software. De Franchisenemer is verantwoordelijk voor het onderhoud en de instandhouding van dat materieel.</p>
<p>(b) <em><u>Gegevens</u></em></p>
<ul>
<li><strong><em><u>Databank</u></em></strong></li>
</ul>
<p>Alle gegevens die door de Software worden verwerkt en, in het algemeen, die worden verwerkt ingevolge het gebruik van enig verzamelinstrument, voor zover de verzameling ervan mogelijk is gemaakt door de positionering en de bekendheid van het Merk, vormen één enkele databank waarvan de Franchisegever als de producent in de wettelijke zin van het woord wordt beschouwd.</p>
<p>Die databank omvat gegevens van elke aard, met inbegrip van persoonsgegevens (hierna “DCP”). De Franchisegever mag er elk gebruik van maken, in zijn hoedanigheid van houder van het recht van de producent van de databank, onder voorbehoud van alle contractuele bepalingen van de onderhavige overeenkomst.</p>
<p>Bijgevolg verleent de Franchisegever, in zijn hoedanigheid van houder van het recht van de producent van de databank, maar ook gelet op de bekendheid van het Merk die klanten aantrekt, aan de Franchisenemer voor de uitoefening van zijn activiteit een gebruiksrecht op die databank, op alle elementen waaruit zij bestaat, onder de voorwaarden bepaald in de Overeenkomst, en dit gedurende de volledige duur van de Overeenkomst.</p>
<ul>
<li><strong><em><u>Persoonsgegevens</u></em></strong></li>
</ul>

<p>De Franchisegever, die in zijn hoedanigheid van professional dagelijks DCP verwerkt in het kader van de uitoefening van zijn activiteit, treedt op als verwerkingsverantwoordelijke in de zin van de toepasselijke regelgeving.</p>
<p>Wanneer de Franchisenemer de gegevens exploiteert die in de databank van de Franchisegever zijn verzameld, treedt hij op als verwerker in de zin van diezelfde regelgeving.</p>
<p>Door toe te treden tot het Netwerk van de Franchisegever aanvaardt de Franchisenemer de keuze van de Software aan de Franchisegever over te laten, om een homogene verwerking van de gegevens mogelijk te maken, met inbegrip van de verwerking van de DCP die de Franchisenemer verzamelt.</p>
<p>De Franchisenemer is bovendien verantwoordelijk voor het integreren, in de databank van de Franchisegever, van de DCP die hij in zijn eigen databanken heeft verzameld.</p>
<p>De Franchisenemer vergewist zich er bij de personen van wie de gegevens worden verzameld van dat zij hun toestemming hebben gegeven, niet alleen voor het verzamelen van hun gegevens, maar ook voor de overdracht van de gegevens aan de Franchisegever.</p>
<p>De Franchisenemer is als enige verantwoordelijk voor de verplichtingen die op hem rusten uit hoofde van de exploitatie van zijn eigen databanken, en treedt in dat opzicht op als verwerkingsverantwoordelijke in de zin van de toepasselijke regelgeving.</p>
<p>Wanneer de Overeenkomst ophoudt uitwerking te hebben, heeft de Franchisenemer geen toegang meer tot de databank van de Franchisegever en moet hij de daarin verzamelde gegevens teruggeven of vernietigen.</p>
<p>De Franchisegever mag evenwel de gegevens bewaren die hij in zijn eigen databank heeft verzameld naar aanleiding van de exploitatie van het Verkooppunt.</p>
<p>De Franchisenemer verbindt zich ertoe, zonder dat deze opsomming exhaustief is, zijn verwerkingsregisters bij te houden, de eventueel noodzakelijke effectbeoordelingen uit te voeren, de rechten te eerbiedigen van de personen van wie de persoonsgegevens worden verzameld (recht op informatie, recht van inzage, recht op rectificatie, recht op overdraagbaarheid, recht van bezwaar, recht op wissing van de gegevens, recht op beperking van de verwerking) en, in het algemeen, de nodige maatregelen te nemen om de vertrouwelijkheid en de beveiliging te waarborgen van de persoonsgegevens waarvoor hij verantwoordelijk is, in het bijzonder aandacht te besteden aan de eventuele vermeldingen die zijn werknemers in het kader van hun activiteit zouden kunnen aanbrengen over de personen van wie de gegevens worden verzameld, wat een bron van aansprakelijkheid vormt en de reputatie van het Netwerk kan schaden, en zich te schikken naar de richtsnoeren en aanbevelingen van de Gegevensbeschermingsautoriteit.</p>
<p>Overeenkomstig artikel 32 van de Algemene Verordening Gegevensbescherming nr. 2016/679 van 27 april 2016 en artikel 50 van de Belgische wet van 30 juli 2018 betreffende de bescherming van natuurlijke personen met betrekking tot de verwerking van persoonsgegevens, waarborgt elk van de Partijen dat zij, gedurende de hele looptijd van de Overeenkomst, alle technische en organisatorische maatregelen inzake beveiliging en vertrouwelijkheid heeft genomen en neemt die nodig zijn voor de bescherming van de genoemde DCP, met name om de toevallige of onrechtmatige vernietiging, het verlies, de wijziging, de bekendmaking of de ongeoorloofde toegang ervan te voorkomen.</p>
<p>Deze maatregelen moeten, rekening houdend met de stand van de techniek en de kosten van de uitvoering ervan, een passend beveiligingsniveau waarborgen gelet op de risico’s die de verwerking met zich meebrengt en de aard van de te beschermen gegevens.</p>
<p>Elk van de Partijen verbindt zich ertoe een opleidingsprogramma voor haar werknemers te hebben ingevoerd met betrekking tot de uitdagingen van de bescherming van persoonsgegevens, dat met name betrekking heeft op de naleving van de beveiligingsmaatregelen en van de verwerkingsdoeleinden waarover zij krachtens de Overeenkomst beschikt.</p>
<p class="dip-l3"><u>4.4.2 Animatie van het Netwerk</u></p>
<p>De Franchisegever kan vergaderingen organiseren, volgens het ritme en de nadere regels die hij bepaalt, met name om de Franchisenemer te informeren over de evoluties van de Knowhow en van het imago van het Merk.</p>
<p>De Franchisenemer verbindt zich ertoe alle vergaderingen op eigen kosten bij te wonen; deze kunnen de vorm aannemen van teleconferenties of videoconferenties.</p>
<p class="dip-l3"><u>4.4.3 Bezoeken en enquêtes</u></p>
<p>(a) <em>Bezoeken</em></p>
<p>De Franchisegever, die de Knowhow duidelijk heeft omschreven, kan aangekondigde of onaangekondigde bezoeken uitvoeren of door een derde laten uitvoeren om zich te vergewissen van de naleving van het imago van het Merk, van de Knowhow en van het Operationeel Handboek, ook door een beroep te doen op de techniek van de mysterieklant.</p>
<p>Het ritme van die controles (dagelijkse zelfcontrole, bezoeken van de consultant en van het Merk, mysterieklant, verrassingsbezoeken) wordt beschreven in het controlerooster van het Netwerk (bijlage 18 van het DIP).</p>
<p>De Franchisenemer verbindt zich ertoe de vertegenwoordiger van de Franchisegever (of diens dienstverleners) vrije toegang te verlenen tot het Verkooppunt en al zijn onderdelen, zodat deze zijn bezoek in normale omstandigheden kan uitvoeren.</p>
<p>Na afloop van het bezoek vult de vertegenwoordiger van de Franchisegever een bezoekformulier in, dat door de Franchisenemer wordt ondertekend. Bij weigering van ondertekening brengt de Franchisegever het bezoekverslag ter Kennis van de Franchisenemer, die op zijn beurt zijn opmerkingen ter Kennis kan brengen binnen tien (10) dagen na de Kennisgeving van het verslag. Bij gebrek aan opmerkingen binnen die termijn worden de bewoordingen van het verslag voor juist gehouden en kunnen zij door de Franchisenemer niet meer worden betwist.</p>
<p>(b) <em>Enquêtes</em></p>
<p>De Franchisenemer aanvaardt, in het belang van het Netwerk en van de exploitatie van het Verkooppunt, dat de Franchisegever naar eigen goeddunken enquêtes kan houden bij de klanten van het Verkooppunt door middel van alle vragenlijsten en volgens alle in dergelijke aangelegenheden gebruikelijke middelen, zoals, zonder dat deze opsomming exhaustief is, een peiling, een telefonische enquête, een per post of elektronisch verzonden vragenlijst of een onlineformulier op het internet.</p>
<h4>4.5 Lanceringsperiode</h4>
<p class="dip-l3"><u>4.5.1 Voorwerp</u></p>
<p>De Franchisenemer erkent dat de eerste zes (6) weken van de uitbating van het Verkooppunt een lanceringsperiode vormen die bepalend is voor de duurzame prestaties van het Verkooppunt (de “Lanceringsperiode”).</p>
<p class="dip-l3"><u>4.5.2 Openingsbegeleider</u></p>
<p>Tijdens de Lanceringsperiode stelt de Franchisegever de Franchisenemer, in het Verkooppunt en voltijds, een openingsbegeleider ter beschikking die belast is met de toepassing van de procedures van het Netwerk, overeenkomstig het Operationeel Handboek. Deze dienst is begrepen in de forfaitaire initiële vergoeding bedoeld in artikel 8.1 van de Overeenkomst.</p>
<p class="dip-l3"><u>4.5.3 Exploitatieparameters</u></p>
<p>Tijdens de Lanceringsperiode worden de volgende exploitatieparameters door de Franchisegever bepaald: productievolumes per productfamilie, assortiment, openingsuren, minimale personeelsbezetting per tijdvak en presentatienormen. De Franchisenemer, die verantwoordelijk blijft voor de uitbating van het Verkooppunt en voor zijn personeel, verbindt zich ertoe ze volledig toe te passen en ze niet op eigen initiatief te verminderen of te wijzigen.</p>
<p>Elk verzoek tot aanpassing wordt aan de openingsbegeleider gericht en door de Franchisegever binnen achtenveertig (48) uur beslecht.</p>
<p class="dip-l3"><u>4.5.4 Einde van de Lanceringsperiode</u></p>
<p class="dip-intro">De Lanceringsperiode eindigt na afloop van zes (6) weken, of op een eerdere datum indien het Verkooppunt de volgende prestatie-indicatoren bereikt:</p>
<ul>
<li>een percentage uitverkochte producten vóór 17 uur lager dan {{ lancement_rupture_max }};</li>
<li>een afwijking tussen de gerealiseerde en de geplande productie binnen een marge van plus of min {{ lancement_ecart_production }};</li>
<li>een gemiddeld winkelmandje en een aantal tickets per uur op het streefniveau dat de Franchisegever vóór de opening heeft meegedeeld.</li>
</ul>
<p>Wanneer deze indicatoren vóór het einde van de zes (6) weken worden bereikt, kan de aanwezigheid van de openingsbegeleider vanaf de vierde week worden verminderd.</p>
<p class="dip-l3"><u>4.5.5 Verlenging</u></p>
<p>Indien deze indicatoren na afloop van de zes (6) weken niet zijn bereikt, wordt de Lanceringsperiode verlengd met periodes van één (1) week tot zij bereikt zijn, met een maximum van {{ lancement_prolongation_max }} extra, en analyseert de Franchisegever de oorzaak ervan met de Franchisenemer. De kosten van de verlenging zijn ten laste van de Franchisenemer.</p>
<p class="dip-l3"><u>4.5.6 Evaluatie van de Franchisenemer</u></p>
<p style="color:#B42318">Na afloop van de Lanceringsperiode bezorgt de openingsbegeleider de Franchisegever een schriftelijke evaluatie van de Franchisenemer, waarvan een kopie aan de Franchisenemer wordt meegedeeld. Met deze evaluatie wordt rekening gehouden voor de toegang van de Franchisenemer tot het springplanktraject van het Netwerk.</p>
<p class="dip-l3"><u>4.5.7 Tekortkoming</u></p>
<p>De niet-naleving door de Franchisenemer van de tijdens de Lanceringsperiode vastgestelde exploitatieparameters vormt een tekortkoming aan zijn contractuele verplichtingen in de zin van artikel 12.1.2 van de Overeenkomst.</p>
<h3>5 EXPLOITATIE VAN HET VERKOOPPUNT</h3>
<h4>5.1 Naleving van het Merkimago en van de Knowhow</h4>
<p class="dip-l3"><u>5.1.1 Algemene naleving van het Merkimago en van de Knowhow</u></p>
<p class="dip-intro">De Franchisenemer erkent de noodzaak, in het belang van het Netwerk en van elk van zijn leden en om het imago van het Merk te vrijwaren, het Operationeel Handboek nauwgezet na te leven. Hij verbindt zich ertoe:</p>
<ul>
<li>een onberispelijke kwaliteitsvolle dienstverlening aan de klanten te verzekeren;</li>
<li>te waken over het behoud van het imago van het Merk, dat voor het publiek een kwaliteitsstandaard is, en in het bijzonder de positionering van het Merk te respecteren;</li>
<li>zich te schikken naar de Knowhow en het Operationeel Handboek, in al hun dimensies en aanpassingen;</li>
<li>het Verkooppunt open en in exploitatie te houden, te waken over de perfecte staat van het Verkooppunt, zowel binnen als buiten, alle aangiften of formaliteiten te verrichten en alle vergunningen, machtigingen en erkenningen te verkrijgen die nodig zijn voor de exploitatie van het Verkooppunt;</li>
<li>erover te waken dat zijn commerciële reputatie niet in opspraak komt;</li>
<li>in geen geval een gedrag aan te nemen dat het imago van het Merk en de reputatie van het Uithangbord kan schaden.</li>
</ul>
<p class="dip-l3"><u>5.1.2 Verkoop en verkoopbevordering</u></p>
<p>(a) <em>Verkoopprijs</em></p>
<p>De Franchisenemer is een zelfstandig handelaar. In die hoedanigheid bepaalt hij vrij zijn verkoopprijzen en beschikt hij over de controle over zijn marges.</p>
<p>De eenheid van het netwerk veronderstelt evenwel een coherentie op het vlak van het Merkimago. De verkoopprijs van de Producten is een van de factoren die deze coherentie bepalen en heeft een rechtstreekse impact op het imago van het Merk.</p>
<p>Bijgevolg deelt de Franchisegever aan de Franchisenemer de maximale aanbevolen wederverkoopprijzen mee, met dien verstande dat de Franchisenemer deze maximumprijzen moet naleven en zijn prijzen enkel lager mag vaststellen.</p>
<p>(b) <em>Promotieacties</em></p>
<p>In zijn hoedanigheid van lid van het Netwerk onder het Uithangbord ontvangt de Franchisenemer informatie over het promotiebeleid voor de Diensten en/of de Producten waarover publiek wordt gecommuniceerd. In dat kader ontvangt hij van de Franchisegever, geval per geval, de aankondigingen van de komende promotieacties, met een door de Franchisegever bepaalde periodiciteit.</p>
<p>De Franchisenemer verbindt zich ertoe alle promotieacties uit te voeren die door de Franchisegever worden opgezet en die geen enkele impact hebben op de verkoopprijzen van de Diensten en/of de Producten en/of op de marges die hij in het kader van de exploitatie van het Verkooppunt realiseert.</p>
<p>De Franchisenemer verbindt zich er bovendien toe alle door de Franchisegever opgezette promotieacties uit te voeren die een invloed zouden hebben op de verkoopprijzen van de Diensten en/of de Producten, teneinde het imago van het Merk niet te schaden, voor zover de totale duur van deze eenmalige acties met een impact op de verkoopprijzen van de Producten minder dan zes (6) weken per jaar bedraagt.</p>
<p>Boven die duur moet de Franchisenemer, indien hij niet wenst deel te nemen aan een van de geplande acties, dit aan de Franchisegever melden per aangetekende brief met ontvangstbevestiging, ten minste dertig (30) werkdagen vóór de betrokken promotieactie, zodat deze laatste in elke publieke communicatie kan vermelden dat hij er niet aan deelneemt.</p>
<p class="dip-intro">In het kader van de uitvoering van de promotieacties verbindt de Franchisenemer zich ertoe:</p>
<ul>
<li>de PLV (“Publiciteit op het verkooppunt” betekent het geheel van de reclamedragers die op het verkooppunt worden gepresenteerd) en de ILV (“Informatie op het verkooppunt” betekent het geheel van de op het verkooppunt aangebrachte bewegwijzering, die de consumenten naar de producten leidt die zij zoeken en die ook alle praktische informatie omvat die de Franchisenemer over een type product aanbiedt), zoals specifiek door de Franchisegever bepaald, strikt na te leven;</li>
<li>de Communicatiedragers te verwerven onder de voorwaarden bepaald in artikel 3.2.6 van de Overeenkomst.</li>
</ul>
<p>Buiten de door de Franchisegever georganiseerde promotieacties heeft de Franchisenemer het recht de promotieacties voor de Diensten en/of Producten te organiseren die hij wenst. Hij verbindt zich er evenwel toe in het kader van die acties het imago van het Merk te respecteren.</p>
<p>In dat geval verbindt de Franchisenemer zich ertoe alle promotieacties en alle promotiedragers vooraf en formeel, schriftelijk, door de Franchisegever te laten goedkeuren, zodat deze zich kan vergewissen van de naleving van het Grafisch Charter en van het imago van het Merk, waarbij de controle van de Franchisegever enkel op die punten betrekking heeft. Geen enkele verkoopbevorderende actie mag door de Franchisenemer worden uitgevoerd zonder voorafgaande goedkeuring van de Franchisegever, met dien verstande dat het stilzwijgen van de Franchisegever na een termijn van vijftien (15) werkdagen volgend op de mededeling door de Franchisenemer aan de Franchisegever van de geplande promotieacties en promotiedragers als goedkeuring geldt.</p>
<p>(c) <em>Publiciteit op het verkooppunt (P.L.V.) / Informatie op het verkooppunt (I.L.V.)</em></p>
<p>De Franchisegever kan voorzien in het aanbrengen van PLV en ILV.</p>
<p>De PLV en de ILV onderstrepen en versterken de positionering van het Merk.</p>
<p>Om aan de klanten het beeld van een homogeen en specifiek netwerk te bieden en het imago van het Merk te respecteren, erkent de Franchisenemer dat enkel de Franchisegever bevoegd is om deze PLV en ILV te bepalen.</p>
<p>In dat geval verbindt de Franchisenemer zich ertoe enkel de door de Franchisegever bepaalde PLV en ILV aan te brengen, met uitsluiting van elke andere. De Franchisenemer respecteert het gebruik van de onderscheidende tekens van het Merk en mag, zowel binnen als buiten het Verkooppunt of in de etalage, geen enkel ander promotie- of reclame-element aanbrengen of uitstallen dan die welke betrekking hebben op het Merk, behoudens schriftelijk akkoord van de Franchisegever.</p>
<p>De verantwoordelijkheid voor het bepalen van de ILV en de PLV ligt volledig bij de Franchisegever. Alle nodige dragers worden door de Franchisegever bepaald. De Franchisenemer heeft niet het recht de ILV- en PLV-elementen te wijzigen of aan te vullen.</p>
<p>De PLV en de ILV betreffen met name, zonder dat deze opsomming beperkend is, elk decoratie-element van de muren of van de etalage, opgehangen of geplaatst, vast of mobiel. In dat kader verbindt de Franchisenemer zich ertoe elke etalage, raambestickering of elke door de Franchisegever bepaalde PLV / ILV aan te brengen.</p>
<p>De Franchisegever brengt de invoering van dit systeem ter Kennis van de Franchisenemer, zonder dat dit artikel, dat vooruitloopt op de mogelijke invoering van PLV en ILV, een verbintenis van de Franchisegever inhoudt om een dergelijk mechanisme in te voeren.</p>
<p>(d) <em>Muziek- en audiovisuele programma’s</em></p>
<p>Om de homogeniteit en de gemeenschappelijke identiteit van het Netwerk te vrijwaren, verbindt de Franchisenemer zich ertoe in het Verkooppunt de muziek- en/of audiovisuele en reclameprogramma’s uit te zenden die zijn samengesteld door de door de Franchisegever gekozen dienstverlener of door de Franchisegever zelf en door deze laatste zijn gevalideerd, met name de afspeellijsten die hem via SPOTIFY worden bezorgd. In dat kader moet de Franchisenemer aangifte doen bij SABAM of bij de andere bevoegde instanties en hun de eventueel verschuldigde vergoedingen betalen voor het uitzenden van deze programma’s. De muziek- en audiovisuele Programma’s kunnen door de Franchisegever worden aangepast en bijgewerkt.</p>
<p>De Franchisenemer verbindt zich er eveneens toe elke overeenkomst te sluiten die nodig is voor het gebruik van deze muziek- en/of audiovisuele en reclameprogramma’s met de door de Franchisegever gekozen dienstverlener, in voorkomend geval met inachtneming van het grafisch charter.</p>
<p>De Franchisenemer, als exploitant van een inrichting waar gewoonlijk muziek wordt uitgezonden, verbindt zich er eveneens toe de geldende wettelijke bepalingen inzake het bewaren van de rust en de bestrijding van geluidshinder na te leven.</p>
<p>(e) <em>Klantenkaarten</em></p>
<p>De Franchisegever kan een getrouwheidsprogramma voor de klanten ontwikkelen.</p>
<p>Indien de Franchisegever een dergelijk programma invoert, verbindt de Franchisenemer zich ertoe dit getrouwheidsprogramma in het Verkooppunt uit te rollen.</p>
<p>De Franchisenemer verbindt zich ertoe de werkingsregels van de getrouwheidsprogramma’s voor de klanten na te leven zoals het Operationeel Handboek ze bepaalt of zal bepalen, in het bijzonder voor het Grondgebied. Deze verbintenis is bepalend om de tevredenheid van de klanten te verzekeren, evenals de naleving van de wettelijke en reglementaire regels inzake verkoopbevordering en reclame.</p>
<p>Er wordt nu reeds overeengekomen dat de verworven voordelen verbonden aan de klantenkaart geldig zijn in het hele Netwerk en met name kunnen bestaan uit prijsverminderingen of gratis producten. De Franchisenemer bij wie het verworven voordeel verbonden aan de klantenkaart wordt gebruikt, draagt alleen de kosten ervan, zonder dat binnen het Netwerk enig systeem van compensatie of terugstorting van de door de Franchisenemer aan de klanten toegekende voordelen wordt ingesteld. Hij verbindt zich ertoe de Diensten te verlenen en/of de Producten te verkopen in ruil voor het door de klant verworven getrouwheidsvoordeel, welk voordeel voor de klant een schuldvordering vormt die tegenstelbaar is aan de Franchisenemer.</p>
<h4>5.2 Exploitatie van het Verkooppunt</h4>
<p class="dip-l3"><u>5.2.1 Administratieve vergunningen en aangiften</u></p>
<p>De Franchisenemer is verantwoordelijk voor het verkrijgen van de administratieve vergunningen en het vervullen van de formaliteiten die vereist zouden zijn voor de exploitatie van het Verkooppunt, en erkent uitdrukkelijk dat de exploitatie van het Verkooppunt niet kan aanvangen indien de nodige vergunningen niet worden verkregen.</p>
<p>De Franchisenemer verbindt zich er bovendien toe dat het Verkooppunt voldoet aan de veiligheids- en toegankelijkheidsnormen, met name voor personen met een handicap.</p>
<p>De Franchisenemer is verantwoordelijk voor de naleving van de verplichting tot het verkrijgen van de voormelde administratieve vergunningen of van alle andere administratieve vergunningen die vereist zouden zijn voor de exploitatie van het Verkooppunt, voor het verrichten van alle aangiften en, meer in het algemeen, van alle formaliteiten die vereist zouden zijn voor de exploitatie van het Verkooppunt, en is eveneens verantwoordelijk voor het in stand houden van deze vergunningen gedurende de hele exploitatieduur van het Verkooppunt.</p>
<p class="dip-l3"><u>5.2.2 Naleving van de wettelijke en reglementaire verplichtingen en van de contractuele normen</u></p>
<p class="dip-intro">De Franchisenemer waakt over de naleving van:</p>
<ul>
<li>de wetten en reglementen die op het Grondgebied van kracht zijn en op zijn activiteit van toepassing zijn;</li>
<li>zijn contractuele verplichtingen ten aanzien van derden.</li>
</ul>
<p>De Franchisenemer leeft met name de wettelijke en conventionele regels inzake hygiëne, netheid en reiniging na.</p>
<p>De Franchisenemer verbindt zich er uitdrukkelijk toe zich, met de door de Franchisegever bepaalde frequentie, te onderwerpen aan regelmatige sanitaire controles. De Franchisenemer erkent uitdrukkelijk dat deze controles worden ingesteld om het imago van het Merk en de reputatie van het netwerk te vrijwaren. De kosten van de sanitaire controles van het Verkooppunt zijn ten laste van de Franchisenemer.</p>
<p>Indien twee opeenvolgende controles aanzienlijke onregelmatigheden aan het licht brengen in de naleving door de Franchisenemer van de wettelijke en conventionele verplichtingen, met name inzake hygiëne, netheid en reiniging, wordt de Franchisenemer geacht een contractuele tekortkoming te hebben begaan die zo ernstig is dat zij de beëindiging van de Overeenkomst rechtvaardigt onder de voorwaarden van artikel 12 van de Overeenkomst.</p>
<p>De naleving van de wetten en reglementen, net als de naleving van zijn contractuele verplichtingen, is bepalend voor het imago van het Merk, waarvan de reputatie hierdoor geen schade mag lijden. Daarom wordt de schending door de Franchisenemer van zijn verbintenissen, of die nu wettelijk of contractueel zijn, door de Partijen beschouwd als een schending van de Overeenkomst en een aantasting van het imago van het Merk die de toepassing van het uitdrukkelijk ontbindend beding rechtvaardigt.</p>
<p class="dip-l3"><u>5.2.3 Personeel</u></p>
<p>De Franchisenemer beschikt permanent over voldoende en gekwalificeerd personeel, volgens de criteria bepaald in het Operationeel Handboek en de in België geldende wettelijke regels die op zijn activiteit van toepassing zijn, om het Verkooppunt op bevredigende wijze te exploiteren. In dat kader bezorgt de Franchisegever functieomschrijvingen aan de Franchisenemer.</p>
<p>Hij waakt bovendien over het onberispelijke voorkomen van zijn personeel, zoals beschreven in het Operationeel Handboek, zowel wat kledij als wat gedrag betreft, en vergewist zich er in het bijzonder van dat het personeel de in het Operationeel Handboek voorgeschreven kledij draagt, met uitsluiting van elke andere.</p>
<p>De Franchisenemer is verantwoordelijk voor de naleving van deze clausules en voorwaarden door zijn personeel en laat het personeel de verbintenis aangaan om, voor zover het hen aanbelangt, de verplichtingen van de Overeenkomst na te leven en de gevolgen ervan te dragen, met name wat de vertrouwelijkheid en de niet-concurrentie betreft.</p>
<p>Hij vergewist zich ten slotte van de naleving door zijn personeel van de sanitaire en hygiëneregels die verband houden met de bijzondere aard van de Diensten en die in het Operationeel Handboek nader zijn omschreven.</p>
<p class="dip-l3"><u>5.2.4 Activiteiten</u></p>
<p>De Franchisenemer besteedt voldoende tijd om een bevredigende exploitatie van de Knowhow te verzekeren en zijn lokale markt optimaal te bewerken, zodat hij door een gebrek aan inzet het hele Netwerk niet benadeelt.</p>
<p class="dip-intro">De Franchisenemer verbindt zich ertoe de door de Franchisegever aanbevolen exploitatienormen na te leven, zoals beschreven in de Overeenkomst en in de knowhow, en bij te dragen tot de promotie van zijn imago, met name:</p>
<ul>
<li>door een kwaliteitsvolle dienstverlening te verzekeren, conform de normen van het netwerk, die hij verklaart perfect te kennen, en meer in het algemeen door hoffelijke betrekkingen te onderhouden, zowel met de klanten en de leveranciers als met alle franchisenemers,</li>
<li>door de door de Franchisegever vastgestelde openingsuren nauwgezet na te leven, wetende dat dit bijdraagt tot de uniformiteit van het Netwerk;</li>
<li>door gedurende de hele looptijd van de Overeenkomst te waken over de perfecte staat van onderhoud van het Verkooppunt, door zich ervan te vergewissen dat het steeds volledig conform de normen van het netwerk is en door de aanbevelingen van de Franchisegever op te volgen,</li>
<li>door verplicht en actief deel te nemen aan de door de Franchisegever georganiseerde vergaderingen en aan de binnen het netwerk opgezette overlegstructuren.</li>
</ul>
<p>Indien de Franchisenemer in de loop van de uitvoering van de Overeenkomst een andere beroepsactiviteit zou gaan uitoefenen, verbindt hij zich ertoe dit uiterlijk op de startdatum van die activiteit ter Kennis van de Franchisegever te brengen. Hij werft in dat geval een Verantwoordelijke aan, die hij door de Franchisegever laat opleiden, en verzekert een voldoende betrokkenheid bij de exploitatie van het Verkooppunt om de prestaties ervan minstens op peil te houden.</p>
<p>Er wordt aan herinnerd dat de commerciële en financiële prestaties van de Franchisenemer afhangen van zijn werk, zijn professionele kwaliteiten, zijn vriendelijkheid en zijn commercieel inzicht.</p>
<p class="dip-l3"><u>5.2.5 Verzekeringen</u></p>
<p>De Franchisenemer is als enige aansprakelijk voor elk schadegeval of elke schade die zich kan voordoen naar aanleiding van de inrichting of de exploitatie van zijn Verkooppunt, evenals voor de schade veroorzaakt door zijn handelingen of nalatigheden of die van een lid van zijn personeel, in verband met zijn verspreiding van de Diensten en Producten.</p>
<p>De Franchisenemer verbindt zich ertoe bij een of meer notoir solvabele verzekeringsmaatschappijen alle verzekeringspolissen af te sluiten die nodig zijn voor de uitoefening van zijn activiteit in het kader van de Overeenkomst, en met name een verzekering burgerlijke aansprakelijkheid, een aansprakelijkheidsverzekering voor lichamelijke, materiële en immateriële schade die bij de exploitatie van het Verkooppunt wordt veroorzaakt aan het personeel, werknemers, klanten of derden, evenals een verzekering tegen bedrijfsschade. De Franchisenemer moet het Meubilair eveneens verzekeren tegen dezelfde risico’s.</p>
<p>De Franchisenemer moet de verzekeringspolissen voor deze risico’s vóór de opening van het Verkooppunt aan de Franchisegever bezorgen.</p>
<p>Hij verbindt zich ertoe op verzoek van de Franchisegever aan te tonen dat de voormelde verzekeringspolissen van kracht blijven, door de Franchisegever op diens eerste verzoek een kopie van de genoemde polissen en de kwijtingen van de betaling van de premies te bezorgen.</p>
<p>Indien de Franchisenemer nalaat de vereiste verzekeringspolissen af te sluiten of in stand te houden, of nalaat de voormelde kopieën te bezorgen, behoudt de Franchisegever zich het recht voor, onverminderd alle andere rechtsmiddelen en voorbehouden rechten van de Franchisegever, de betrokken polissen zelf en op kosten van de Franchisenemer te laten afsluiten, tenzij hij verkiest de Overeenkomst te beëindigen met toepassing van het uitdrukkelijk ontbindend beding, onverminderd alle andere rechten en rechtsmiddelen.</p>
<p class="dip-l3"><u>5.2.6 Promotie en verkoop van de diensten en producten via het internet</u></p>
<p>(a) <em>Website van de Franchisegever</em></p>
<p>De Franchisegever heeft een website gecreëerd die toegankelijk is via het adres <strong><em><u>https://atelierby.be/franchises-landing/</u></em></strong>] met een voorstelling van het concept “L’ATELIER BY” en van het aanbod aan Producten en Diensten, evenals een link naar een of meer websites van derden waarmee via deze derde dienstverlener(s) kan worden besteld en geleverd, waarbij deze functionaliteiten kunnen evolueren.</p>
<p>Met toepassing van het beginsel van beperking van de actieve verkoop bepaald in artikel 1.4 mag de Franchisenemer op geen enkele wijze Diensten en/of Producten verkopen via e-mailings, de aankoop van lokale trefwoorden in het kader van GOOGLE ADWORDS-campagnes of enige andere techniek van actieve verkoop die specifiek gericht is op de klanten van een Verkooppunt dat onder het Uithangbord wordt geëxploiteerd door een derde of door de Franchisegever buiten zijn verzorgingsgebied.</p>
<p>(b) <em>Websites van derden</em></p>
<p>De Franchisenemer mag de Diensten en Producten niet verspreiden via websites van derde verdelers en/of de Diensten niet opnemen in aanbiedingen voor groepsaankopen.</p>
<p>(c) <em>Sociale media</em></p>
<p>De Franchisegever beheert zelf de verschillende onlinepagina’s op de sociale media (met name INSTAGRAM, TikTok en FACEBOOK, enz.).</p>
<p class="dip-l3"><u>5.2.7 Overdracht van informatie</u></p>
<p>Om de Franchisegever in staat te stellen kennis te nemen van de informatie die nodig is voor het goede beheer van het Netwerk en voor de facturatie van de contractuele vergoedingen, machtigt de Franchisenemer de Franchisegever om toegang te hebben tot alle door de Software verwerkte informatie, er kennis van te nemen, er een kopie van te bewaren, ze te verwerken en te exploiteren. Deze informatie kan door de Franchisegever worden gebruikt voor studie- en beheersdoeleinden en op anonieme wijze aan de andere franchisenemers van het netwerk worden meegedeeld.</p>
<p>De Franchisegever bezorgt de Franchisenemer bij de ondertekening van de overeenkomst een model van boekhoudpraktijk, opgenomen in Bijlage 16, in het kader van de exploitatie van het Verkooppunt. De Franchisenemer blijft niettemin vrij zijn boekhouding te organiseren zoals hij dat wenst en de Franchisegever kan in geen geval aansprakelijk worden gesteld voor de naleving van de boekhoudkundige en fiscale verplichtingen van de Franchisenemer, zelfs indien deze laatste het model van boekhoudpraktijk volgt. Dit model van boekhoudpraktijk kan door de Franchisegever worden aangepast.</p>
<p>De Franchisenemer staat de Franchisegever toe zich rechtstreeks tot de boekhouder van de Franchisenemer te wenden om alle nuttige informatie over de boekhouding van het Verkooppunt op te vragen. De Franchisenemer geeft zijn boekhouder uiterlijk bij de inwerkingtreding van de Overeenkomst schriftelijk de instructie om onverwijld op de verzoeken van de Franchisegever te antwoorden. In dezelfde zin verbindt de Franchisenemer zich ertoe zijn boekhouder de instructie te geven de door de Franchisegever aanbevolen boekhoudpraktijken te volgen wanneer die boekhouder informatie aan de Franchisegever meedeelt, met dien verstande dat de Franchisenemer alleen zijn fiscale en boekhoudkundige verplichtingen ten aanzien van derden (met name de belastingadministratie) draagt. Het model van boekhoudpraktijk moet door de Franchisenemer enkel worden nageleefd in het kader van zijn mededeling van informatie aan de Franchisegever.</p>
<p>Op de datum van de Overeenkomst wordt de boekhouding van de Franchisenemer gevoerd door het boekhoudkantoor {{ fiduciaire_nom }}; de boekhouder die het dossier beheert is {{ comptable_nom }} ({{ comptable_contact }}). De Franchisenemer brengt elke verandering van boekhoudkantoor of boekhouder binnen vijftien (15) dagen per Kennisgeving ter kennis van de Franchisegever.</p>
<p>Indien de informatie van de Franchisenemer niet via de Software aan de Franchisegever kan worden doorgegeven, met name bij een storing, verbindt de Franchisenemer zich ertoe zijn maandelijkse Omzet telkens op de 5de dag van de betrokken maand aan de Franchisegever mee te delen, om de berekening van de contractuele vergoedingen mogelijk te maken. Bij gebreke daarvan wordt uitdrukkelijk overeengekomen dat de vergoedingen worden berekend op basis van de Omzet die in het Verkooppunt de vorige maand werd gerealiseerd, en vervolgens worden geregulariseerd op basis van de werkelijke Omzet.</p>
<p class="dip-intro">De Franchisenemer deelt de Franchisegever eveneens de volgende informatie mee, binnen de hierna vermelde termijnen:</p>
<p>a) een kopie van zijn btw-aangifte van het vorige jaar, binnen een termijn van maximaal 3 (drie) maanden na het einde van het boekjaar, evenals een financiële boordtabel;</p>
<p>b) binnen 3 (drie) maanden na de afsluiting van elk boekjaar, de jaarlijkse financiële staten die ten minste een balans, een volledige resultatenrekening en gedetailleerde toelichtingen omvatten, geattesteerd door een accountant of gecertificeerd door een commissaris, evenals een aankoopbalans per gerefereerde leverancier;</p>
<p>c) alle andere door de Franchisegever gevraagde gegevens (betaling van werknemers, betaling RSZ, …).</p>
<p>In elk geval moet de Franchisenemer antwoorden op elk verzoek om inlichtingen van de Franchisegever over de commerciële, financiële en technische toestand van zijn exploitatie en hem alle nuttige informatie meedelen.</p>
<p class="dip-l3"><u>5.2.8 Regels van goed gedrag</u></p>
<p>De Franchisenemer verbindt zich ertoe zich ten aanzien van de Franchisegever en de andere leden van het netwerk steeds te gedragen als een loyale handelaar en partner te goeder trouw. De loyaliteitsverplichting van de Franchisenemer, evenals die van de Franchisegever, in hun samenwerking is essentieel en bepalend voor deze overeenkomst.</p>
<p>Bijgevolg moet hij te allen tijde nagaan dat hij aan de Franchisegever enkel volledige, juiste, oprechte en waarheidsgetrouwe informatie meedeelt, aangezien de kwaliteit van elke informatie essentieel is voor de totstandkoming van de contractuele betrekkingen.</p>
<p>In dat kader verbindt de Franchisenemer zich er met name toe, binnen zes (6) maanden na de ondertekening van de Overeenkomst, alle nodige verificaties uit te voeren met betrekking tot de informatie die hem door de Franchisegever tijdens de precontractuele fase werd verstrekt, waarbij de Franchisegever zich van zijn kant ter beschikking van de Franchisenemer houdt om in dat kader, en in de mate van het mogelijke, zijn vragen te beantwoorden en hem in voorkomend geval elke verantwoording te verstrekken die de Franchisenemer in dat verband redelijkerwijs vraagt.</p>
<p>Hij bevestigt tijdens de precontractuele periode volledige, juiste, oprechte en waarheidsgetrouwe informatie te hebben meegedeeld. Hij waarborgt de Franchisegever vóór de ondertekening van de Overeenkomst naar behoren te hebben ingelicht indien hij vennoot zou zijn geweest in een vennootschap die de boeken heeft neergelegd, of indien hij het voorwerp zou zijn geweest van een gerechtelijke veroordeling naar aanleiding van een neerlegging van de boeken, of van enige veroordeling tot een bestuursverbod en/of een verbod om bepaalde soorten handel uit te oefenen.</p>
<p class="dip-intro">De Franchisenemer verbindt zich ertoe geen enkele mondelinge of schriftelijke informatie mee te delen aan andere franchisenemers of aan derden die misleidend, onjuist, gedeeltelijk of tendentieus is en die met name zou kunnen leiden tot een poging om het Netwerk te destabiliseren, bijvoorbeeld, zonder dat deze opsomming als beperkend mag worden beschouwd:</p>
<ul>
<li>door de gelijktijdig door meerdere franchisenemers geuite wil om het Netwerk te verlaten;</li>
<li>door het gelijktijdig en in onderling overleg formuleren van eisen door meerdere franchisenemers, gepaard met dreigingen van beëindiging of gerechtelijke stappen tegen de Franchisegever;</li>
<li>door de gelijktijdige en in onderling overleg genomen weigering van meerdere franchisenemers om hun vergoedingen te betalen, rechtstreeks geuit of door de loutere herroeping van de domiciliëringsmachtigingen, al dan niet gepaard met eisen ten aanzien van de Franchisegever;</li>
<li>door het rondsturen aan derden van een standaardbrief met protesten of grieven tegen de Franchisegever, al dan niet gericht op het inroepen van het ontbindend beding;</li>
<li>door andere franchisenemers aan te zetten tot de niet-uitvoering van hun overeenkomst;</li>
<li>door het personeel van de Franchisegever aan te zetten tot de niet-uitvoering van hun overeenkomsten of door dat personeel af te werven;</li>
<li>door het publiekelijk in diskrediet brengen van de Franchisegever en / of het Merk en / of de Knowhow, ongeacht het gebruikte medium.</li>
</ul>
<p>De Franchisenemer verbindt zich ertoe zijn grieven en geschillen in voorkomend geval te goeder trouw en loyaal op te lossen door rechtstreekse communicatie en onderhandeling met de Franchisegever.</p>
<p>Aangezien de Franchisenemer een rechtspersoon is, verbindt de Vennoot zich ertoe gedurende de hele looptijd van de Overeenkomst rechtstreeks of onrechtstreeks de meerderheid van de effecten die het kapitaal en de stemrechten van de rechtspersoon vertegenwoordigen aan te houden, en er bestuurder van te zijn, teneinde permanent een daadwerkelijke controle over het beheer van het Verkooppunt te verzekeren.</p>
<p>Tijdens de looptijd van de Overeenkomst en behoudens voorafgaand schriftelijk akkoord van de Franchisegever mag de Franchisenemer geen persoon in dienst nemen of trachten in dienst te nemen, rechtstreeks of onrechtstreeks, die in dienst is van de Franchisegever, van een van zijn dochtervennootschappen of van een franchisenemer van het Netwerk.</p>
<p class="dip-l3"><u>5.2.9 Audit en informatie</u></p>
<p>De Franchisenemer verbindt zich ertoe de Franchisegever of elke door hem aangewezen persoon zo goed mogelijk te ontvangen met het oog op een audit die de Franchisegever in staat stelt zich te vergewissen van het goede beheer van het Verkooppunt door de Franchisenemer. In dat kader verbindt de Franchisenemer zich ertoe aan de Franchisegever of aan elke door deze laatste aangewezen persoon alle boekhoudkundige, juridische, commerciële, fiscale, sociale, technische of andere documenten met betrekking tot de Franchisenemer mee te delen voor de periode vóór de datum van de audit, en de Franchisegever of elke door hem gemachtigde persoon toegang te verlenen tot de lokalen van de Franchisenemer of van zijn accountant om de genoemde documenten te kunnen raadplegen en er in voorkomend geval een kopie van te nemen.</p>
<p>De Franchisenemer verbindt zich ertoe alle aanbevelingen op te volgen die de Franchisegever of elke door hem aangewezen persoon in het kader van de uitgevoerde audit formuleert.</p>
<h3>6 PRODUCTEN &amp; DIENSTEN</h3>
<h4>6.1 Verspreiding van de Producten en Diensten</h4>
<p class="dip-intro">De Franchisenemer erkent dat de Franchisegever het recht heeft op de exclusieve zeggenschap over:</p>
<ul>
<li>de omschrijving van de Knowhow;</li>
<li>de omschrijving van de Producten;</li>
<li>de omschrijving van de Diensten.</li>
</ul>
<p>De Franchisenemer verbindt zich ertoe in het Verkooppunt alle Diensten te verlenen, met uitsluiting van elke andere dienst, behoudens voorafgaand schriftelijk akkoord van de Franchisegever, en verbindt zich ertoe aan de klanten in het Verkooppunt alle Producten en enkel die Producten aan te bieden, teneinde de coherentie en het Merkimago in alle opzichten te respecteren en aan de vraag van de klanten te voldoen. Het is de Franchisenemer verboden in het Verkooppunt enig ander product dan de Producten aan te bieden.</p>
<p>In elk geval verbindt de Franchisenemer zich ertoe permanent over een kwantitatief voldoende voorraad Producten te beschikken om aan de behoeften van zijn klanten te voldoen, en dit ongeacht de evolutie van zijn omzet. De Franchisenemer erkent dat een voorraad die door zijn toedoen op een te laag niveau zou zijn gebleven, een oorzaak van stockbreuken is die de realisatie van zijn omzet schaadt.</p>
<h4>6.2 Exclusieve bevoorrading in Exclusieve Producten en Exclusieve Ingrediënten</h4>
<p class="dip-l3"><u>6.2.1 Exclusieve bevoorrading in Exclusieve Producten en Exclusieve Ingrediënten</u></p>
<p>De Franchisegever heeft in het Operationeel Handboek een lijst van Exclusieve Producten en Exclusieve Ingrediënten vastgelegd die aan minimale kwalitatieve specificaties voldoen, die essentieel zijn voor de naleving van het imago van het Merk en van de Recepten en die een uniformiteit van de Producten van de Kaart binnen het Netwerk mogelijk maken.</p>
<p>Daarom verbindt de Franchisenemer zich ertoe, als bepalende voorwaarde van de Overeenkomst en om de reputatie van het Merk, de homogeniteit en de gemeenschappelijke identiteit van het Netwerk te vrijwaren en het imago van het Merk te beschermen, zich voor Exclusieve Producten en Exclusieve Ingrediënten uitsluitend te bevoorraden bij de Franchisegever, die dan optreedt als aankoopcentrale, of bij de door de Franchisegever exclusief gerefereerde leveranciers, waarbij de Franchisegever dan optreedt als referentiecentrale. De Franchisenemer mag zich voor Exclusieve Producten en Exclusieve Ingrediënten eveneens bevoorraden bij de andere franchisenemers van het Netwerk.</p>
<p>De Exclusieve Producten en de Exclusieve Ingrediënten worden door de Franchisenemer aangekocht tegen de algemene en bijzondere verkoopsvoorwaarden en het tarief die op de datum van de bestelling gelden bij de Franchisegever of, in voorkomend geval, bij de door de Franchisegever exclusief gerefereerde leverancier(s). De Franchisenemer verbindt zich ertoe de algemene en bijzondere verkoopsvoorwaarden van de Franchisegever en, in voorkomend geval, van de gerefereerde leveranciers na te leven, waarvan hij het evolutieve karakter uitdrukkelijk erkent en aanvaardt.</p>
<p>Indien de Franchisenemer om welke reden ook deze Exclusieve Producten en Exclusieve Ingrediënten niet tijdig geleverd kan krijgen, mag hij zich wenden tot de leverancier van zijn keuze, op voorwaarde dat hij de Franchisegever vooraf op de hoogte brengt van de naam van de leverancier en van het (de) betrokken product(en), en dat hij de genoemde onmogelijkheid van levering achteraf kan aantonen.</p>
<p class="dip-l3"><u>6.2.2 Bevoorrading in Niet-Exclusieve Producten en Niet-Exclusieve Ingrediënten</u></p>
<p>Voor de Niet-Exclusieve Producten en Niet-Exclusieve Ingrediënten moet de Franchisenemer zich voor 75% bevoorraden bij de Franchisegever of bij de door de Franchisegever gerefereerde leveranciers.</p>
<p>De Niet-Exclusieve Producten en Niet-Exclusieve Ingrediënten worden door de Franchisenemer aangekocht tegen de algemene en bijzondere verkoopsvoorwaarden en het tarief die op de datum van de bestelling gelden bij de Franchisegever of, in voorkomend geval, bij de door de Franchisegever gerefereerde leverancier(s). De Franchisenemer verbindt zich ertoe de algemene en bijzondere verkoopsvoorwaarden van de Franchisegever en, in voorkomend geval, van de gerefereerde leveranciers na te leven, waarvan hij het evolutieve karakter uitdrukkelijk erkent en aanvaardt.</p>
<p>Voor de overige 25% mag de Franchisenemer zich bevoorraden bij elke leverancier van zijn keuze, op voorwaarde dat de Niet-Exclusieve Producten en Niet-Exclusieve Ingrediënten voldoen aan de door de Franchisegever in het Operationeel Handboek vastgelegde specificaties en dat de Niet-Exclusieve Producten en Niet-Exclusieve Ingrediënten en de gekozen leverancier vooraf door de Franchisegever zijn goedgekeurd op grond van het voldoen aan die specificaties.</p>
<p>Daartoe deelt de Franchisenemer aan zijn Franchisegever alle informatie mee over het product of ingrediënt dat hij wenst aan te kopen en over de leverancier bij wie hij zich wenst te bevoorraden, zodat de Franchisegever zich kan uitspreken over het al dan niet goedkeuren van het product of ingrediënt en van de betrokken leverancier. Het product of ingrediënt en de betrokken leverancier worden geacht te zijn goedgekeurd indien de Franchisegever niet antwoordt binnen een termijn van vijftien (15) dagen na de mededeling door de Franchisenemer van de informatie over het product of ingrediënt dat hij wenst aan te kopen of over de leverancier bij wie hij zich wenst te bevoorraden.</p>
<p>Om zich te vergewissen van de naleving van het Merkimago kan de Franchisegever de Franchisenemer te allen tijde vragen de naleving aan te tonen van de door de Franchisegever bepaalde voorwaarden betreffende de door de Franchisenemer aangekochte Producten en Ingrediënten of betreffende de leverancier bij wie hij zich bevoorraadt, door alle aankoopfacturen van de Producten en/of Ingrediënten voor te leggen.</p>
<p>In dat geval verbindt de Franchisenemer zich ertoe een kopie van de facturen te bezorgen of de raadpleging ervan mogelijk te maken binnen een termijn van 8 (acht) dagen te rekenen vanaf het verzoek van de Franchisegever.</p>
<h4>6.3 Referentiëring</h4>
<p>Wanneer enige clausule van de Overeenkomst verwijst naar de referentiëring van een leverancier, wordt onder de referentiëring van een leverancier door de Franchisegever verstaan: de voorstelling, door de Franchisegever aan de Franchisenemer, van de derde leverancier, van zijn verkoopsvoorwaarden, met name zijn prijzen, en van zijn producten of diensten. De evolutie van deze voorwaarden wordt door de Franchisegever ter kennis van de Franchisenemer gebracht. De Franchisegever treedt in het kader van deze referentiëring op als makelaar. In dat kader is de rol van de Franchisegever dus beperkt tot het met elkaar in contact brengen van de partijen bij de verkoop van de betrokken producten of de levering van de betrokken diensten. De Franchisenemer wordt ervan in kennis gesteld dat de Franchisegever van de gerefereerde leverancier(s) een of meer makelaarscommissies kan ontvangen wegens de tot stand gebrachte contacten en de achtereenvolgens gesloten verkopen. In geen geval is de Franchisegever door de Franchisenemer gemachtigd om de verkoopsvoorwaarden, met name de prijzen, van de betrokken producten of diensten met derden te onderhandelen en kan hij niet als lasthebber worden aangemerkt. Indien hij raambevoorradingsvoorwaarden onderhandelt, doet hij niets anders dan bedingen ten behoeve van een derde.</p>
<p>Dit lid betreffende de kwalificatie van de rol van de Franchisegever bij de referentiëring is van toepassing op elke bepaling van de Overeenkomst die een referentiëring van een leverancier beoogt, exclusief of niet.</p>
<h3>7 COMMUNICATIE</h3>
<h4>7.1 Lanceringscommunicatie</h4>
<p>De Franchisenemer erkent het belang van de lanceringscommunicatie voor de ontwikkeling van zijn omzet en verbindt zich er bijgevolg toe bij de opening van het Verkooppunt een reclame- en communicatiecampagne te voeren overeenkomstig het lanceringscommunicatieplan dat hem, in voorkomend geval, vooraf door de Franchisegever werd meegedeeld.</p>
<p>De Franchisenemer besteedt aan zijn lanceringscommunicatie een minimumbudget zoals bepaald in artikel 26.4.1 hierna.</p>
<p>De Communicatiedragers voor de lancering worden door de Franchisenemer verworven onder de voorwaarden bepaald in artikel 3.2.6 van de Overeenkomst.</p>
<h4>7.2 Lokale communicatie</h4>
<p>De Franchisenemer verbindt zich ertoe elk jaar lokale reclame- en communicatiecampagnes te voeren.</p>
<p>Hij moet elk ontwerp van communicatieactie vooraf ter goedkeuring aan de Franchisegever voorleggen. De goedkeuring van de Franchisegever heeft betrekking op de vormgeving, de tekst en de drager van de geplande communicatieactie. Het uitblijven van een antwoord van de Franchisegever binnen een termijn van 8 (acht) dagen te rekenen vanaf de datum van ontvangst van het ontwerp geldt als aanvaarding van het ontwerp.</p>
<p>De Franchisenemer verbindt zich ertoe aan zijn lokale communicatie een minimumbudget te besteden zoals bepaald in artikel 26.4.2 van de Overeenkomst en dit op eerste verzoek van de Franchisegever aan te tonen.</p>
<p>Het ontwerp en de productie van de Communicatiedragers gebeuren onder de voorwaarden bepaald in artikel 3.2.6 van de Overeenkomst.</p>
<h4>7.3 Digitale communicatie</h4>
<p>De ontwikkeling van het Merkimago en van de bekendheid van het Netwerk, evenals de ontwikkeling en de binding van de klanten, vereisen de invoering van een geharmoniseerde digitale communicatie.</p>
<p>De Franchisenemer, die zich bewust is van het belang van de aanwezigheid van het Verkooppunt op digitale platformen, van de animatie ervan en van een goed beheer van het imago van het Verkooppunt op die platformen (e-reputatie), erkent dat de digitale communicatie van het Verkooppunt rechtstreeks door de Franchisegever wordt verzorgd.</p>
<p>Als tegenprestatie betaalt de Franchisenemer aan de Franchisegever een maandelijkse bijdrage digitale communicatie zoals bepaald in artikel 26.4.3 van de Overeenkomst.</p>
<h3>8 FINANCIËLE BEPALINGEN</h3>
<p>De betaling van de forfaitaire initiële vergoeding en van de in dit artikel bedongen vergoedingen is een essentiële verbintenis van de Franchisenemer krachtens de Overeenkomst. De in dit artikel bedongen prijzen zijn niet voor vermindering vatbaar.</p>
<h4>8.1 Forfaitaire initiële vergoeding</h4>
<p>De forfaitaire initiële vergoeding is een immaterieel element dat voor de Franchisenemer het onmiddellijke voordeel inhoudt van de inspanningen en investeringen die de Franchisegever heeft besteed aan de uitwerking en de vervolmaking van zijn Knowhow, en stemt overeen met het recht om het Verkooppunt te openen gedurende de duur van de uit de Overeenkomst voortvloeiende rechten.</p>
<p>De forfaitaire initiële vergoeding omvat de initiële opleiding van de Franchisenemer en van de Verantwoordelijke(n) zoals bepaald in artikel 4.1.1 van de Overeenkomst, alsook de terbeschikkingstelling van de openingsbegeleider gedurende de eerste zes (6) weken van de lanceringsperiode bepaald in artikel 4.5 van de Overeenkomst.</p>
<p>De forfaitaire initiële vergoeding, waarvan het bedrag is bepaald in artikel 26.1.1 hierna, is door de Franchisenemer verschuldigd door het loutere feit van zijn toetreding tot het Netwerk, en dit vanaf de inwerkingtreding van de Overeenkomst.</p>
<p>De forfaitaire initiële vergoeding is rechtstreeks verbonden met de duur van de Overeenkomst. De forfaitaire initiële vergoeding blijft evenwel definitief verworven door de Franchisegever, ongeacht het lot van de Overeenkomst, aangezien de rechten die de tegenprestatie van de forfaitaire initiële vergoeding vormen, ontstaan bij de loutere ondertekening van de Overeenkomst voor de duur ervan, ongeacht of zij nadien al dan niet blijven voortbestaan. De Franchisenemer kan in geen geval de terugbetaling ervan eisen.</p>
<p>In geval van hernieuwing van de Overeenkomst is de Franchisenemer een hernieuwingsvergoeding verschuldigd die overeenstemt met 1/3 van het bedrag van de forfaitaire initiële vergoeding die geldt op het ogenblik van de hernieuwing.</p>
<p>In geval van overdracht van het Verkooppunt, in welke vorm ook, en met name in geval van overdracht van de handelszaak of van overdracht van de meerderheid van de aandelen van de vennootschap die eigenaar is van het Verkooppunt in het kader van de artikelen 10 en 11 van de Overeenkomst, wordt uitdrukkelijk overeengekomen dat de overnemer aan de Franchisegever de forfaitaire initiële vergoeding betaalt waarvan het bedrag is bepaald in artikel 26.1.2 van de Overeenkomst, en dat hem voor het Verkooppunt, in het kader van de overname, het voordeel van een nieuwe franchiseovereenkomst wordt toegekend, volgens de op die datum geldende normen en juridische voorwaarden, na bespreking van die voorwaarden tussen de Partijen, voor een nieuwe duur van negen (9) jaar.</p>
<h4>8.2 Vergoedingen</h4>
<p class="dip-l3"><u>8.2.1 Merkvergoeding</u></p>
<p>Als tegenprestatie voor het gebruik van het Merk gedurende de duur van de Overeenkomst betaalt de Franchisenemer aan de Franchisegever een maandelijkse vergoeding, berekend door toepassing van het percentage bepaald in artikel 26.2.1 van de Overeenkomst.</p>
<p>De berekeningsbasis van de Merkvergoeding is het bedrag van de maandelijkse Omzet die door de Franchisenemer wordt gerealiseerd.</p>
<p>De Merkvergoeding wordt betaald via toegestane bankdomiciliëring, na vervallen termijn, op de 15de dag van de maand die volgt op de betrokken maand.</p>
<p class="dip-l3"><u>8.2.2 Bijstandsvergoeding</u></p>
<p>Als tegenprestatie voor de bijstand die de Franchisegever gedurende de duur van de Overeenkomst aan de Franchisenemer verleent, betaalt de Franchisenemer aan de Franchisegever een maandelijkse vergoeding, berekend door toepassing van het percentage bepaald in artikel 26.2.2 van de Overeenkomst.</p>
<p>De berekeningsbasis van de bijstandsvergoeding is het bedrag van de maandelijkse Omzet die door de Franchisenemer wordt gerealiseerd.</p>
<p>De bijstandsvergoeding dekt met name de permanente opleiding bepaald in artikel 4.1.2 (artikel 26.3.2); wat zij omvat, wordt verduidelijkt in bijlage 17 van het DIP.</p>
<p>De bijstandsvergoeding wordt betaald via toegestane bankdomiciliëring, na vervallen termijn, op de 15de dag van de maand die volgt op de betrokken maand.</p>
<p class="dip-l3"><u>8.2.3 Marketingbijdrage</u></p>
<p>Als tegenprestatie voor de reclame- en commerciële ondersteuning die de Franchisegever gedurende de duur van de Overeenkomst aan de Franchisenemer verleent, betaalt de Franchisenemer aan de Franchisegever een maandelijkse bijdrage, berekend door toepassing van het percentage bepaald in artikel 26.2.3 van de Overeenkomst.</p>
<p>De berekeningsbasis van de marketingbijdrage is het bedrag van de maandelijkse Omzet die door de Franchisenemer wordt gerealiseerd.</p>
<p class="dip-l3"><u>8.2.4 Kassasysteem, webshop en toebehoren</u></p>
<p>Als tegenprestatie voor de terbeschikkingstelling van het kassasysteem, de webshop en het toebehoren ervan gedurende de duur van de Overeenkomst betaalt de Franchisenemer aan de Franchisegever een maandelijkse forfaitaire vergoeding zoals bepaald in artikel 26.2.4 van de Overeenkomst.</p>
<p>Deze vergoeding wordt betaald via toegestane bankdomiciliëring, na vervallen termijn, op de 15de dag van de maand die volgt op de betrokken maand.</p>
<p class="dip-l3"><u>8.2.5 CashDro-muntautomaat</u></p>
<p>De uitrusting van het Verkooppunt met een automatische CashDro-muntautomaat is verplicht. Als tegenprestatie voor de terbeschikkingstelling ervan gedurende de duur van de Overeenkomst betaalt de Franchisenemer aan de Franchisegever een maandelijkse forfaitaire vergoeding zoals bepaald in artikel 26.2.5 van de Overeenkomst.</p>
<p>Deze vergoeding wordt betaald via toegestane bankdomiciliëring, na vervallen termijn, op de 15de dag van de maand die volgt op de betrokken maand.</p>
<h4>8.3 Algemene bepalingen</h4>
<p class="dip-l3"><u>8.3.1 Betalingsmodaliteiten</u></p>
<p>Indien de Franchisenemer op de dag van de ondertekening van deze Overeenkomst niet over een bankrekening beschikt, verbindt hij zich ertoe om bij de opening van die rekening, die niet later dan dertig (30) dagen na de ondertekening van deze Overeenkomst mag plaatsvinden, aan de Franchisegever zijn bankrekeninggegevens en een SEPA-domiciliëringsmandaat te bezorgen voor alle bedragen die krachtens de Overeenkomst aan de Franchisegever verschuldigd zijn.</p>
<p>Evenzo moet de Franchisenemer, bij verandering van bankinstelling, binnen de 5 (vijf) dagen na die verandering nieuwe bankrekeninggegevens en een nieuw domiciliëringsmandaat overmaken.</p>
<p>De Franchisenemer is als enige verantwoordelijk voor het vervullen van alle formaliteiten, aangiften en vergunningen, alsook voor elke inhouding aan de bron of elke betaling van alle belastingen, rechten of heffingen die vereist zouden zijn door de wetgeving of de reglementering die van kracht is in het land op het Grondgebied, bij elke bank, elke instelling of bevoegde overheid op het Grondgebied, in het bijzonder, maar niet beperkt tot, inzake deviezenreglementering, met name om de daadwerkelijke overdracht naar België mogelijk te maken van alle bedragen die ter uitvoering van de Overeenkomst verschuldigd zijn, inzake douane, inzake gezondheid en inzake fiscaliteit.</p>
<p>In dat kader moet de Franchisenemer met name aan de Franchisegever, binnen termijnen die verenigbaar zijn met het vervullen van die formaliteiten, aangiften, vergunningen, inhoudingen aan de bron of betalingen en met de in de Overeenkomst bepaalde termijnen, alle vereiste informatie of documenten vragen. De Franchisegever verbindt zich ertoe de vereiste informatie of documenten zo spoedig mogelijk mee te delen.</p>
<p>De in de Overeenkomst vermelde bedragen zijn exclusief btw en netto van alle rechten en belastingen die vereist zouden zijn door de wetgeving of de reglementering die van kracht is in het land van vestiging van het Verkooppunt, bij elke bank, elke instelling of bevoegde overheid in dat land, in het bijzonder, maar niet beperkt tot, inzake deviezenreglementering, inzake douane, inzake gezondheid en inzake fiscaliteit. De bestaande en toekomstige belastingen, heffingen, fiscale lasten of bijdragen van welke aard ook die van toepassing zijn op de dag van uitgifte van elke factuur, worden van rechtswege aan de Franchisenemer doorgerekend ten belope van hun werkelijke bedrag. Zo is met name elke inhouding aan de bron uitsluitend ten laste van de Franchisenemer. De Franchisenemer is ertoe gehouden om in voorkomend geval aan de Franchisegever elk bewijsstuk te bezorgen dat het mogelijk maakt een belastingkrediet of een belastingvermindering te verkrijgen.</p>
<p class="dip-l3"><u>8.3.2 Verwijlinteresten, verval van de termijn, invorderingskosten</u></p>
<p>Voor elke laattijdige betaling of verlenging van handelspapier met betrekking tot enig aan de Franchisegever verschuldigd bedrag betaalt de Franchisenemer een interest gelijk aan de basisrentevoet van de Europese Centrale Bank, verhoogd met 10 (tien) punten, op het verschuldigde bedrag, vanaf de vervaldag tot de daadwerkelijke betaling ervan; de door de Franchisenemer betaalde interest mag in geen geval lager zijn dan 3 maal de wettelijke rentevoet.</p>
<p>Het niet-betalen van één enkele factuur op haar vervaldag, na een aan de Franchisenemer ter Kennis gebrachte ingebrekestelling die binnen de 30 (dertig) dagen zonder gevolg is gebleven, maakt alle schuldvorderingen van de Franchisegever op de Franchisenemer onmiddellijk opeisbaar.</p>
<p class="dip-l3"><u>8.3.3 Reis- en verblijfkosten</u></p>
<p>De verblijf-, overnachtings- en reiskosten van de Franchisenemer, van de Verantwoordelijke en/of van zijn personeel, alsook de lonen, kosten en uitgaven van de Franchisenemer en/of van de Verantwoordelijke en/of van zijn personeel, zowel in het kader van de deelname aan de initiële opleiding als aan elke vergadering of ander animatie-evenement van het Netwerk, en meer in het algemeen alle kosten van die aard die de uitvoering van de Overeenkomst vereist, zijn ten laste van de Franchisenemer en zijn niet begrepen in de bedragen die worden gefactureerd uit hoofde van de in de Overeenkomst bepaalde vergoedingen.</p>
<p>Omgekeerd zijn de verblijf-, overnachtings- en reiskosten van het personeel van de Franchisegever ten laste van de Franchisegever.</p>
<p class="dip-l3"><u>8.3.4 Bankgarantie</u></p>
<p>De Franchisenemer verbindt zich ertoe om vóór de opening van het Verkooppunt een bankgarantie op eerste verzoek te verstrekken en die gedurende de volledige uitvoeringsduur van de Overeenkomst in stand te houden.</p>
<p>Deze bankgarantie, die moet worden verstrekt door een internationale bank van eerste rang, wordt door de Franchisenemer gesteld tot waarborg van alle bedragen die de Franchisenemer krachtens de Overeenkomst aan de Franchisegever verschuldigd is. De Franchisenemer verbindt zich ertoe een bankgarantie te onderschrijven voor een bedrag dat is bepaald in artikel 27 van de Overeenkomst.</p>
<p>De Franchisenemer verbindt zich ertoe om vóór de opening van het Verkooppunt alle documenten waaruit het verkrijgen van de in dit artikel bepaalde bankgarantie blijkt, ter Kennis van de Franchisegever te brengen. Vervolgens verbindt de Franchisenemer zich ertoe om tijdens de uitvoering van de Overeenkomst op eerste verzoek van de Franchisegever aan te tonen dat hij over een bankgarantie beschikt overeenkomstig de bepalingen van dit artikel.</p>
<p class="dip-l3"><u>8.3.5 Contractuele munt</u></p>
<p>De contractuele munt is de euro. Bijgevolg worden alle bedragen die door de ene of de andere Partij ter uitvoering van de Overeenkomst verschuldigd zijn, in euro betaald.</p>
<h3>9 ONAFHANKELIJKHEID VAN DE FRANCHISENEMER</h3>
<p>Er wordt uitdrukkelijk overeengekomen dat de naleving van bepaalde regels en normen die eigen zijn aan het Netwerk en die noodzakelijk zijn opdat de Franchisenemer de voordelen van het concept “L’ATELIER BY” zou genieten, geen enkele beperking inhoudt van de leiding van zijn onderneming of van zijn hoedanigheid van zelfstandig handelaar.</p>
<p>De Franchisegever kan geen enkele aansprakelijkheid oplopen voor de handelingen van de Franchisenemer, zijn werknemers of de personen die het daadwerkelijke beheer van zijn onderneming waarnemen.</p>
<p>De Franchisenemer kan de Franchisegever op geen enkele wijze verbinden buiten de uitvoering van de in de Overeenkomst bepaalde verbintenissen.</p>
<p>De Franchisenemer en de Vennoot zijn zich ervan bewust dat de markt waarop de Diensten worden verspreid, evolueert, kan krimpen of zelfs kan verdwijnen. Zij zijn zich ervan bewust dat technische evoluties de producten en/of de diensten verouderd kunnen maken. Evenzo weten zij dat de kosten van de productiefactoren kunnen stijgen en zeer aanzienlijk kunnen wijzigen, in die mate dat een rendabele uitvoering van de Overeenkomst niet langer mogelijk is. Ook de distributiekanalen kunnen evolueren ten nadele van het Verkooppunt en/of de Website. De Franchisenemer en de Vennoot herinneren er overigens aan dat geen enkele van die evoluties in werkelijkheid onvoorzienbaar is. Zij verklaren bijgevolg het risico van dergelijke evoluties van de economische omstandigheden volledig te aanvaarden en te dragen.</p>
<p>De Franchisenemer en de Vennoot verklaren op eer dat alle verklaringen betreffende hun financiële en professionele situatie waarheidsgetrouw en volledig zijn.</p>
<h3>10 PERSOONLIJK KARAKTER VAN DE FRANCHISEOVEREENKOMST</h3>
<p>De Overeenkomst is gesloten met het oog op de persoon van de Vennoot, die de meerderheid van het kapitaal van de Franchisenemer aanhoudt en wiens persoonlijke kwaliteiten voor de Franchisegever een van de essentiële redenen vormen om de Overeenkomst te ondertekenen. Interne overdrachten van aandelen (namelijk tussen aandeelhouders van de vennootschap van de Franchisenemer) alsook overdrachten aan vennootschappen waarover de Vennoot de controle heeft in de zin van het Wetboek van vennootschappen en verenigingen, zijn toegestaan mits Kennisgeving van de overdracht aan de Franchisegever en voor zover de Vennoot gedurende de Overeenkomst de controle erover behoudt.</p>
<p>De Overeenkomst wordt “intuitu personae” gesloten, maar het intuitu personae is niet wederkerig, aangezien de Franchisenemer heeft gecontracteerd op grond van de Knowhow en het Merk, en het geldt uitsluitend vanwege de Franchisegever ten aanzien van de Franchisenemer.</p>
<p>Bijgevolg hebben de wijzigingen die zich in de persoon van de Franchisegever zouden kunnen voordoen, zoals bijvoorbeeld een fusie, splitsing, overname, gedeeltelijke inbreng van activa, overdracht, overdracht aan een dochtervennootschap en elk juridisch of commercieel akkoord met een derde, geen gevolgen voor het bestaan of de uitvoering van de Overeenkomst.</p>
<h3>11 GOEDKEURING EN VOORKOOPRECHT</h3>
<h4>11.1 Kennisgevingen</h4>
<p>De Franchisenemer of de Vennoot, naargelang de voorgenomen verrichting de ene of de andere betreft, verbindt zich ertoe elk ontwerp van verrichting die tot doel of tot gevolg zou hebben de Overeenkomst rechtstreeks of onrechtstreeks, onmiddellijk of op termijn over te dragen, zoals met name elke verrichting tot overdracht van de Overeenkomst, van de handelszaak of van de aandelen van de Vennoot in het maatschappelijk kapitaal van de Franchisenemer, ter Kennis van de Franchisegever te brengen, zodat de Franchisegever de verrichting al dan niet kan goedkeuren.</p>
<p>Zo spoedig mogelijk, en uiterlijk binnen een termijn van 45 dagen na de bevestiging van de modaliteiten van de voorgenomen verrichting, moet de Franchisenemer of de Vennoot, per aangetekende brief met ontvangstbewijs, de aard en de volledige voorwaarden van de voorgenomen verrichting aan de Franchisegever meedelen, en daarbij het originele document voegen dat in voorkomend geval het van een derde ontvangen bod bevat, of een voor eensluidend verklaard afschrift van dat document, samen met alle documenten die aan dat bod zijn voorafgegaan, eraan zijn toegevoegd of het hebben aangevuld.</p>
<p class="dip-intro">Die Kennisgeving moet minstens het volgende vermelden:</p>
<ul>
<li>De volledige identificatie en de hoedanigheid van de verkrijger, begiftigde, begunstigde of derde-medecontractant van de Vennoot of van de Franchisenemer;</li>
<li>De omstandige uiteenzetting van de beweegredenen van de betrokken partijen;</li>
<li>De prijs en de voorziene betalingsvoorwaarden;</li>
<li>In voorkomend geval, een kandidatuurdossier voor de franchise, naar behoren ingevuld en ondertekend door elke kandidaat, met de verbintenis om alle verplichtingen van de franchiseovereenkomst na te leven of om de op dat ogenblik geldende standaardfranchiseovereenkomst te ondertekenen, indien de Kennisgeving plaatsvindt vóór het einde van de gevolgen van de Overeenkomst;</li>
<li>Het principeakkoord van de eventueel betrokken financiële instelling(en) alsook de beschrijving van de financiering van de verrichting;</li>
<li>Het ontwerp van de beoogde akte, met inbegrip van de prijs en de voor de verrichting voorziene betalingsvoorwaarden, houdende akkoord tussen de partijen onder de opschortende voorwaarde van de goedkeuring door de Franchisegever, waarbij het ontwerp van akte verplicht, waarvoor de Franchisenemer en de Vennoot zich sterk maken, de vermelding aan de verkrijger bevat van het bestaan van het voorkooprecht van de Franchisegever, waarvan de derde-verkrijger bijgevolg geacht wordt kennis te hebben;</li>
<li>Indien het ontwerp van overdracht betrekking heeft op de maatschappelijke rechten van de Franchisenemer: de bijgewerkte lijst van de vennoten/aandeelhouders van de Franchisenemer, de verdeling van het maatschappelijk kapitaal, de bijgewerkte statuten, de bestaande overeenkomsten tussen vennoten/aandeelhouders, de rekening-courantovereenkomsten, de laatste balans, de laatste boekhoudkundige staat, en de rechten van welke aard ook die aan derden zouden zijn toegekend op die maatschappelijke rechten.</li>
</ul>
<h4>11.2 Goedkeuring van de opvolger</h4>
<p>Indien de Franchisenemer of de Vennoot een verrichting ter Kennis brengt krachtens artikel 11.1 hierboven, start de Franchisegever de goedkeuringsprocedure op basis van een ernstig en volledig ontwerp dat minstens de in artikel 11.1.3 hierboven bedoelde informatie bevat.</p>
<p>Bij ontvangst van de kennisgeving van de bovenstaande elementen beschikt de Franchisegever over een termijn van dertig (30) dagen om de partijen zijn akkoord of zijn weigering mee te delen, onverminderd de toepassing van artikel 11.3 hierna. Het stilzwijgen van de Franchisegever binnen de termijn van dertig (30) dagen geldt als verwerping van het verzoek tot goedkeuring.</p>
<p>De Franchisegever is ertoe gehouden om, in voorkomend geval, zijn beslissing tot weigering van het verzoek tot goedkeuring te motiveren.</p>
<p>In geval van goedkeuring door de Franchisegever beschikt de Franchisenemer of de Vennoot over een termijn van vijfenveertig (45) dagen om de voorgenomen verrichting tegen de voorziene voorwaarden te verwezenlijken. Bij gebreke daarvan moet de Franchisenemer of de Vennoot de Franchisegever opnieuw informeren over de voorgenomen verrichting volgens de voorwaarden bepaald in artikel 11.1 hierboven.</p>
<h4>11.3 Voorkooprecht van de Franchisegever</h4>
<p>In alle gevallen opgesomd in de paragrafen 11.1 tot 11.2 hierboven beschikt de Franchisegever over een voorkooprecht dat hem toelaat om, voor zichzelf of voor elke natuurlijke of rechtspersoon die hij in zijn plaats zou willen stellen, het betrokken goed of de betrokken goederen te verwerven tegen de in het ontwerp bedongen voorwaarden.</p>
<p>De Franchisegever beschikt over een termijn van dertig (30) dagen vanaf de ontvangst van de Kennisgeving van het ontwerp dat de Franchisenemer met het oog op de goedkeuring heeft overgemaakt, om zijn beslissing ter Kennis van de Franchisenemer te brengen, waarbij die beslissing gepaard kan gaan met een verzoek om een financiële waarborg van de financiële verbintenissen van de overnemer of huurder-uitbater door de Franchisenemer en/of de Vennoot. Het uitblijven van een antwoord van de Franchisegever binnen een termijn van dertig (30) dagen geldt als verzaking aan de uitoefening van het voorkooprecht.</p>
<p>Indien de Franchisegever beslist zijn voorkooprecht uit te oefenen, beschikt hij over een termijn van vijfenveertig (45) dagen vanaf die Kennisgeving om elke akte te ondertekenen en alles te doen wat nodig is voor de daadwerkelijke uitoefening van de voorkoop. Het voorkooprecht wordt uitgeoefend tegen de bijzondere rechts- en prijsvoorwaarden die door de Franchisenemer ter Kennis zijn gebracht.</p>
<p>De Franchisenemer kent de Franchisegever eveneens een voorkooprecht toe, tegen de hiervoor bedoelde voorwaarden, dat hem toelaat om, voor zichzelf of voor elke natuurlijke of rechtspersoon die hij in zijn plaats zou willen stellen, de handelszaak te verwerven en/of de uitbating van het Verkooppunt over te nemen, zodra hij de hoedanigheid van Franchisenemer heeft verloren (in voorkomend geval ten gevolge van een faillissement). De Franchisenemer verbindt zich ertoe om in de akte van verwerving van de handelszaak, of in de handelshuurovereenkomst die voor de uitbating van het Verkooppunt wordt gesloten, een mogelijkheid tot indeplaatsstelling/overdracht op te nemen ten gunste van de Franchisegever of van elke derde aan wie de Franchisegever het voordeel van de franchiseovereenkomst zou toekennen, en dit kosteloos.</p>
<h3>12 BEËINDIGING</h3>
<h4>12.1 Beëindiging van de Overeenkomst door de Franchisegever</h4>
<p class="dip-l3"><u>12.1.1 Beëindiging zonder voorafgaande ingebrekestelling</u></p>
<p class="dip-intro">Om het netwerk en het imago van het Merk te beschermen, en dus om de Franchisenemer de rustige uitbating van het Verkooppunt tijdens de uitvoering van de Overeenkomst te verzekeren, brengt de Franchisegever de toepassing van dit ontbindend beding ter Kennis van de Franchisenemer, zonder voorafgaande ingebrekestelling en zonder gerechtelijke procedure, in geval van een ernstige tekortkoming van deze laatste aan zijn contractuele verplichtingen, zoals hierna limitatief opgesomd:</p>
<ul>
<li>Indien de Franchisenemer bij zijn kandidatuur of in enig bijgevoegd document aan de Franchisegever informatie heeft verstrekt die valse of misleidende verklaringen bevat, of enig wezenlijk feit heeft verzwegen dat van belang is voor de contractuele relatie;</li>
<li>In geval van tendentieuze en/of misleidende of valse communicatie, met name aan andere Franchisenemers van het Netwerk en aan derden, en/of van een poging tot destabilisatie van het Netwerk zoals bepaald in artikel 5.2.9 van de Overeenkomst;</li>
<li>In geval van schending van de bedingen van exclusieve bevoorrading van de Overeenkomst;</li>
<li>In geval van schending van de wettelijke en conventionele regels inzake hygiëne, netheid en reiniging;</li>
<li>In geval van niet-naleving van een van de bepalingen van de artikelen 11 (Overdracht van de Overeenkomst), 13 (Niet-concurrentie) of 14 (Vertrouwelijkheid).</li>
</ul>
<p class="dip-l3"><u>12.1.2 Beëindiging met voorafgaande ingebrekestelling</u></p>
<p class="dip-intro">Buiten de hierboven bepaalde gevallen, in geval van niet-uitvoering of tekortkoming door de Franchisenemer aan om het even welke van zijn verplichtingen die niet in artikel 12.1.1 hierboven zijn opgesomd, namelijk:</p>
<ul>
<li>artikel 1.2 van de Overeenkomst betreffende het specifieke karakter van de franchiseconcessie;</li>
<li>artikel 1.4 van de Overeenkomst betreffende de territorialiteit van de activiteit;</li>
<li>artikel 3.2.2 van de Overeenkomst betreffende het gebruik van het Merk;</li>
<li>artikel 3.2.3 van de Overeenkomst betreffende de ontwikkeling van de bekendheid van het Merk;</li>
<li>artikel 3.2.4 van de Overeenkomst betreffende de inbreuken op het gebruik van het Merk;</li>
<li>artikel 3.2.5 van de Overeenkomst betreffende de uithangborden;</li>
<li>artikel 3.2.6 van de Overeenkomst betreffende het Grafisch Charter, de Communicatiedragers en het Handelsdrukwerk;</li>
<li>artikel 3.2.7 van de Overeenkomst betreffende het kenbaar maken van de hoedanigheid van zelfstandig handelaar;</li>
<li>artikel 4.1.1 van de Overeenkomst betreffende de initiële opleiding (en door verwijzing artikel 26.3.1 van de Overeenkomst);</li>
<li>artikel 4.1.2 van de Overeenkomst betreffende de permanente opleiding (en door verwijzing artikel 26.3.2 van de Overeenkomst);</li>
<li>artikel 4.2 van de Overeenkomst betreffende het Operationeel Handboek;</li>
<li>artikel 4.3.1 van de Overeenkomst betreffende de bijstand bij de keuze van de vestigingsplaats van het Verkooppunt door de Franchisenemer;</li>
<li>artikel 4.3.2 van de Overeenkomst betreffende de bijstand bij de inrichting en de decoratie van het Verkooppunt;</li>
<li>artikel 4.4.1 van de Overeenkomst betreffende de informaticabijstand en de gegevens;</li>
<li>artikel 4.4.2 van de Overeenkomst betreffende de animatie van het Netwerk;</li>
<li>artikel 4.4.3 van de Overeenkomst betreffende de bezoeken en onderzoeken;</li>
<li>artikel 4.5 van de Overeenkomst betreffende de lanceringsperiode;</li>
<li>artikel 5.1.1 van de Overeenkomst betreffende de algemene eerbiediging van het imago van het Merk en van de Knowhow;</li>
<li>artikel 5.1.2 van de Overeenkomst betreffende de verkoop en de verkoopbevordering;</li>
<li>artikel 5.2.1 van de Overeenkomst betreffende de administratieve vergunningen en aangiften;</li>
<li>artikel 5.2.2 van de Overeenkomst betreffende de naleving van de wettelijke en reglementaire verplichtingen en de contractuele normen;</li>
<li>artikel 5.2.3 van de Overeenkomst betreffende het personeel van de Franchisenemer;</li>
<li>artikel 5.2.4 van de Overeenkomst betreffende de exclusiviteit van de activiteit van de Franchisenemer;</li>
<li>artikel 5.2.5 van de Overeenkomst betreffende de verzekeringen;</li>
<li>artikel 5.2.6 van de Overeenkomst betreffende de promotie en de verspreiding van de Diensten en Producten op het internet;</li>
<li>artikel 5.2.7 van de Overeenkomst betreffende het doorgeven van informatie;</li>
<li>artikel 5.2.8 van de Overeenkomst betreffende de gedragsregels;</li>
<li>artikel 5.2.9 van de Overeenkomst betreffende de audit en de informatie;</li>
<li>artikel 6 van de Overeenkomst betreffende de Producten en Diensten;</li>
<li>artikel 7.1 van de Overeenkomst betreffende de lanceringscommunicatie (en door verwijzing artikel 26.4.1 van de Overeenkomst);</li>
<li>artikel 7.2 van de Overeenkomst betreffende de lokale communicatie (en door verwijzing artikel 26.4.2 van de Overeenkomst);</li>
<li>artikel 7.3 van de Overeenkomst betreffende de digitale communicatie (en door verwijzing artikel 26.4.3 van de Overeenkomst);</li>
<li>artikel 8.1 van de Overeenkomst betreffende de forfaitaire initiële vergoeding (en door verwijzing artikel 26.1.1 van de Overeenkomst);</li>
<li>artikel 8.2.1 van de Overeenkomst betreffende de merkvergoeding (en door verwijzing artikel 26.2.1 van de Overeenkomst);</li>
<li>artikel 8.2.2 van de Overeenkomst betreffende de bijstandsvergoeding (en door verwijzing artikel 26.2.2 van de Overeenkomst);</li>
<li>artikel 8.3.1 van de Overeenkomst betreffende de betalingsmodaliteiten;</li>
<li>artikel 8.3.4 van de Overeenkomst betreffende de bankgarantie (en door verwijzing artikel 27 van de Overeenkomst);</li>
<li>artikel 9 van de Overeenkomst betreffende de onafhankelijkheid van de Franchisenemer;</li>
<li>artikel 24 van de Overeenkomst betreffende de uitvoeringstermijn van de werken,</li>
<li>of van alle andere verplichtingen van de Overeenkomst, of in geval van handelingen van de Franchisenemer die van aard zijn de Franchisegever nadeel te berokkenen,</li>
</ul>
<p>kan deze laatste, na een aan de Franchisenemer gerichte Kennisgeving die binnen een termijn van 1 (één) maand zonder gevolg is gebleven, de Overeenkomst van rechtswege beëindigen door een nieuwe Kennisgeving, en dit zonder gerechtelijke formaliteit.</p>
<p>De beëindiging treedt in werking vanaf de aanbieding van die tweede Kennisgeving aan de Franchisenemer.</p>
<h4>12.2 Beëindiging van de Overeenkomst door de Franchisenemer</h4>
<p class="dip-intro">Omgekeerd, en in het belang van het evenwicht tussen de rechten en verplichtingen van de Partijen, brengt de Franchisenemer de toepassing van dit ontbindend beding ter Kennis van de Franchisegever, na een voorafgaande, aan de Franchisegever ter Kennis gebrachte ingebrekestelling met vermelding van de binnen een termijn van dertig (30) dagen uit te voeren verplichting, in geval van tekortkoming van de Franchisegever aan zijn contractuele verplichtingen, zoals hierna limitatief opgesomd:</p>
<ul>
<li>In geval van het niet-verstrekken van de initiële opleiding zoals bepaald in artikel 4.1.1 van de Overeenkomst;</li>
<li>In geval van het niet-overhandigen van het Operationeel Handboek bij aanvang overeenkomstig artikel 4.2 van de Overeenkomst;</li>
<li>In geval van het niet ter beschikking stellen van het Merk overeenkomstig artikel 3.1 van de Overeenkomst.</li>
</ul>
<h4>12.3 Dwangsom</h4>
<p>In geval van niet-uitvoering door de Franchisenemer van om het even welke van de verplichtingen die de Overeenkomst hem oplegt, is de Franchisenemer aan de Franchisegever een bedrag van vijfhonderd euro (500 €) per dag vertraging en per tekortkoming verschuldigd, onverminderd de schadevergoeding die de Franchisegever daarnaast zou kunnen vorderen tot volledig herstel van de schade die hij door de niet-uitvoering heeft geleden.</p>
<p>Dat bedrag is verschuldigd binnen de vijftien (15) dagen na de Kennisgeving, door de Franchisegever gericht aan de Franchisenemer en/of de Vennoot, van een ingebrekestelling om zich naar zijn contractuele verplichtingen te schikken.</p>
<h3>13 NIET-CONCURRENTIE</h3>
<h4>13.1 Tijdens de uitvoering van de Overeenkomst: Niet-concurrentie</h4>
<p>Als doorslaggevende voorwaarde van deze Overeenkomst, en om de Knowhow, de reputatie, de gemeenschappelijke identiteit en het Merkimago gedurende de duur van de Overeenkomst te vrijwaren, verbinden de Franchisenemer en de Vennoot zich ertoe (zijzelf, hun bestuurders in rechte of in feite en/of hun eventuele echtgenoten) om, rechtstreeks of onrechtstreeks, zelf of via een tussenpersoon, geen enkele activiteit die concurrerend is met die van het Netwerk op te richten, eraan deel te nemen of er belang bij te hebben, behoudens voorafgaande en schriftelijke afwijking toegestaan door de Franchisegever.</p>
<h4>13.2 Na het einde van de gevolgen van de Overeenkomst: Niet-concurrentie</h4>
<p>Als doorslaggevende voorwaarde van de Overeenkomst, en om de Knowhow, de reputatie, de gemeenschappelijke identiteit en het imago van het Merk te vrijwaren, zijn de Partijen, in geval van beëindiging van de Overeenkomst om welke reden ook, overeengekomen dat het bedingen van een niet-concurrentiebeding noodzakelijk was voor de bescherming van de Knowhow en van het imago van het Merk, en niet onevenredig was ten opzichte van die noodzaak voor de Franchisegever en in het belang van het Netwerk en van elk van zijn leden.</p>
<p>Zo verbinden de Franchisenemer en de Vennoot zich ertoe (zijzelf, hun bestuurders in rechte of in feite, de Vennoot en/of hun eventuele echtgenoten en/of hun bloedverwanten in opgaande of neerdalende lijn) om gedurende een periode van één (1) jaar na het einde van de gevolgen van de Overeenkomst, om welke reden ook, in of vanuit het Verkooppunt, rechtstreeks of onrechtstreeks, zelf of via een tussenpersoon, geen enkele activiteit die concurrerend is met die van het Netwerk op te richten, eraan deel te nemen of er belang bij te hebben, behoudens voorafgaande en schriftelijke afwijking toegestaan door de Franchisegever.</p>
<p>De Franchisegever kan via voorlopige maatregelen optreden om elke onrechtmatige concurrerende activiteit te doen staken die door de Franchisenemer of de Vennoot (zijzelf, hun bestuurders in rechte of in feite en/of hun eventuele echtgenoten en/of hun bloedverwanten in opgaande of neerdalende lijn) in strijd met dit beding zou worden ondernomen.</p>
<h3>14 VERTROUWELIJKHEID</h3>
<p>De Franchisenemer en de Vennoot verbinden zich ertoe om, zowel gedurende de duur van deze Overeenkomst als na het einde ervan om welke reden ook, geen enkele vertrouwelijke informatie, kennis of knowhow betreffende de uitbatingsmethoden van de franchise “L’ATELIER BY” die hun zou worden meegedeeld of waarvan zij kennis zouden hebben gekregen naar aanleiding van de uitbating van het Verkooppunt, mee te delen, bekend te maken of te exploiteren voor eigen rekening of ten voordele van een derde, natuurlijke of rechtspersoon.</p>
<p>Worden met name als vertrouwelijk in de zin van deze Overeenkomst beschouwd: alle informatie en kennis, en met name de Knowhow en het Operationeel Handboek, die door de Franchisegever aan de voornoemde personen worden meegedeeld voor de uitbating van het Verkooppunt, evenals de inhoud van de Overeenkomst.</p>
<p class="dip-intro">Wordt beschouwd als een schending van dit beding: de poging van de Franchisenemer of de Vennoot, wiens persoonlijkheid de toestemming van de Franchisegever heeft bepaald, om het concept “L’ATELIER BY” geheel of gedeeltelijk te exploiteren:</p>
<ul>
<li>In zijn andere onderneming(en) waarover hij de controle en/of een meerderheidsparticipatie heeft;</li>
<li>In de onderneming waarin zijn echtgenoot of zijn bloedverwanten in neerdalende of opgaande lijn rechtstreeks of via een tussenpersoon een zelfs minderheidsparticipatie zouden aanhouden;</li>
<li>In elke onderneming waarin hij rechtstreeks of via een tussenpersoon een minderheidsparticipatie zou aanhouden;</li>
<li>In het geval dat voor die onderneming(en) geen franchiseovereenkomst van het Netwerk zou worden gesloten.</li>
</ul>
<p>De Franchisenemer en de Vennoot moeten hun personeel en externe medewerkers die functies uitoefenen die dicht bij de directie staan of die toegang hebben tot de vertrouwelijke informatie, contractueel de naleving van deze vertrouwelijkheidsverbintenissen opleggen.</p>
<p>In geval van niet-naleving van dit beding verbindt de Franchisenemer zich ertoe aan de Franchisegever, bij wijze van schadebeding, een bedrag van 30.000 € (dertigduizend euro) te betalen, onverminderd al zijn andere rechten en rechtsmiddelen.</p>
<p>De toepassing van dit beding staat niet in de weg aan de mededeling door de Franchisenemer aan de bevoegde overheden van alle informatie waarvan de mededeling wettelijk verplicht is.</p>
<h3>15 VERPLICHTINGEN VAN DE PARTIJEN BIJ HET EINDE VAN DE OVEREENKOMST</h3>
<p class="dip-intro">In geval van beëindiging van de Overeenkomst, om welke reden ook, wordt uitdrukkelijk het volgende overeengekomen:</p>
<h4>15.1 Stopzetting van het gebruik van het Merk, van de intellectuele eigendomsrechten en van de Knowhow</h4>
<p>De Franchisenemer moet onmiddellijk ophouden het Verkooppunt onder het Uithangbord uit te baten, de Knowhow te gebruiken en te verwijzen naar het Merk en naar de Intellectuele Eigendomsrechten die aan de Franchisegever toebehoren, op straffe van schadevergoeding. Evenzo mag hij zich niet voordoen als of zich beroepen op de hoedanigheid van Franchisenemer of voormalig Franchisenemer van het Netwerk.</p>
<p>Hij geeft onmiddellijk het Grafisch Charter, het Architecturaal Charter, het Operationeel Handboek en/of de toegangssleutels tot die dragers, alsook het opleidingsmateriaal, aan de Franchisegever terug.</p>
<p>De Franchisenemer moet bovendien de computerbestanden die het Grafisch Charter, het Architecturaal Charter en het Operationeel Handboek bevatten, verwijderen en elke gedrukte versie van het Grafisch Charter, het Architecturaal Charter en het Operationeel Handboek vernietigen.</p>
<p>In dat verband staakt hij het gebruik van alle logo's, emblemen en alle reclame-, promotie- of communicatie-elementen die het Merk weergeven of die louter onderscheidend zijn en met de franchise verband houden.</p>
<p>De Franchisenemer moet binnen een termijn van 30 (dertig) dagen, op eigen kosten, het uithangbord verwijderen en uit zijn etalage elk element dat met het Merk verband houdt weghalen, vanaf het einde van de gevolgen van de Overeenkomst, en het gebruik staken van elk document of elke drager met een onderscheidend teken dat het Merk gebruikt of weergeeft.</p>
<p>De Franchisenemer verliest het recht om het Merk te gebruiken voor zijn telefoonlijnen en zijn inschrijving in de gidsen.</p>
<p>De Franchisenemer moet vanaf de datum van beëindiging van de Overeenkomst onmiddellijk elk gebruik staken, op welke wijze en in welke hoedanigheid ook, in voorkomend geval, van alle internetpagina's van de Website, van de blog of van de pagina op een sociaalnetwerksite die hij had aangemaakt om de Diensten en Producten onder het Merk te promoten.</p>
<p>De Franchisenemer moet met name van zijn website en van de website van elke derde elke verwijzing naar het Merk laten verdwijnen, ook wanneer die het gevolg is van natuurlijke zoekmachineoptimalisatie of het werk is van derden, waarbij de Franchisenemer zich sterk maakt voor de uitvoering van dit beding door de derden. In dat verband moet hij binnen een termijn van vijftien (15) dagen per aangetekende brief met ontvangstbevestiging de uitgevers van de websites die het Merk met zijn gegevens associëren aanschrijven, teneinde, als resultaatsverbintenis, binnen een termijn van zestig (60) dagen na de datum van het einde van de gevolgen van de Overeenkomst de stopzetting van het gebruik van het Merk door die derden te verkrijgen, en dit op eerste verzoek van de Franchisegever aan te tonen.</p>
<p>De Franchisenemer moet onmiddellijk overgaan tot de verwijdering van het Meubilair alsook van alle andere elementen waarvan hij huurder of bewaarnemer zou zijn.</p>
<p class="dip-intro">De Franchisenemer voert elke bijkomende specifieke wijziging aan het Verkooppunt uit om elke associatie met of gelijkenis met een Verkooppunt onder het Uithangbord van het Netwerk te voorkomen. De Franchisenemer moet binnen een termijn van dertig (30) dagen vanaf de beëindiging van de Overeenkomst elke exploitatie van de inrichting en van het architecturale concept zoals bepaald in het Architecturaal Charter staken, en moet met name, zonder dat deze lijst limitatief is, het gebruik staken van:</p>
<ul>
<li>Het Meubilair;</li>
<li>Alle PLV- en ILV-elementen (reclame en informatie op het verkooppunt)</li>
<li>Het uithangbord binnen en buiten;</li>
<li>De uniformen</li>
<li>De kleur van de muren van de zaak</li>
<li>De accessoires zoals verpakkingen en gereedschap</li>
<li>De briefhoofden en de eigennamen van de producten</li>
</ul>
<p>De Franchisenemer staakt de exploitatie van de Knowhow. Hij mag geen enkel kenmerkend element van de Knowhow van de Franchisegever meer gebruiken.</p>
<p>Indien de Franchisenemer niet aan een van de verplichtingen van dit artikel zou hebben voldaan, kan de Franchisegever de binneninrichting, alsook alle elementen en reclamematerialen die het Merk dragen, en alle elementen waarvan hij eigenaar is en die zich in het Verkooppunt bevinden, verwijderen op voorgeschoten kosten van de Franchisenemer, op eenvoudige beschikking in kort geding van de Voorzitter van de Franstalige Ondernemingsrechtbank te Brussel of van elke andere bevoegde rechtbank.</p>
<h4>15.2 Betaling van de aan de Franchisegever nog verschuldigde bedragen</h4>
<p>De Franchisenemer betaalt onmiddellijk aan de Franchisegever alle bedragen die hij hem krachtens de Overeenkomst nog verschuldigd zou zijn.</p>
<h4>15.3 Stopzetting van het gebruik van de Software, gebruik van de klantengegevens</h4>
<p>Ter uitvoering van de bepalingen van artikel 15.1 hierboven staakt de Franchisenemer onmiddellijk elk gebruik van de Software en van de door de Software beheerde databanken, vanaf de datum van beëindiging van de Overeenkomst, om welke reden ook.</p>
<p>De Franchisenemer moet eveneens een kopie van de e-mails van zijn klanten bewaren. Hij is als enige verantwoordelijk voor elke back-up daartoe.</p>
<h4>15.4 Overname van het Meubilair en de inrichting</h4>
<p>De Franchisegever heeft de mogelijkheid, die hij door Kennisgeving kan uitoefenen binnen de zes (6) maanden vanaf het einde van de gevolgen van de Overeenkomst, om welke reden ook (bereiken van de Einddatum, beëindiging, enz.), om het Meubilair en de inrichting geheel of gedeeltelijk contant aan te kopen tegen hun nettoboekwaarde, en tegen de symbolische euro indien de nettoboekwaarde nul is.</p>
<p>Bovendien verbindt de Franchisenemer zich ertoe, indien hij het Meubilair en de inrichting geheel of gedeeltelijk zou willen overdragen binnen de {{ delai_mobilier }} vanaf het einde van de gevolgen van de Overeenkomst, dit vóór elke overdracht ter Kennis van de Franchisegever te brengen, met nauwkeurige identificatie van het betrokken Meubilair en de betrokken inrichting.</p>
<p>De Franchisegever beschikt dan over een termijn van één (1) maand vanaf de ontvangst van de Kennisgeving door de Franchisenemer van zijn voornemen om het Meubilair en de inrichting geheel of gedeeltelijk over te dragen, gedurende welke de Franchisenemer niet tot de voorgenomen overdracht ten gunste van een derde mag overgaan, om de Franchisenemer ter Kennis te brengen of hij het betrokken Meubilair en de betrokken inrichting wenst te verwerven tegen hun nettoboekwaarde, of tegen de symbolische euro indien de nettoboekwaarde nul is.</p>
<p>Bij gebreke van antwoord van de Franchisegever binnen een termijn van één (1) maand vanaf de Kennisgeving door de Franchisenemer van zijn voornemen om het Meubilair en de inrichting geheel of gedeeltelijk over te dragen, of in geval van een negatief antwoord van de Franchisegever, staat het de Franchisenemer vrij om de voorgenomen overdracht ten gunste van elke derde uit te voeren.</p>
<p>De Franchisegever beschikt bovendien over een voorkooprecht dat hem toelaat om, voor zichzelf of voor elke natuurlijke of rechtspersoon die hij in zijn plaats zou willen stellen, het Meubilair geheel of gedeeltelijk te verwerven in geval van opening, ten aanzien van de Franchisenemer, van een procedure van gerechtelijke reorganisatie, vereffening of faillissement, en zodra de Franchisenemer het Meubilair en de inrichting geheel of gedeeltelijk zou willen verkopen.</p>
<p>Indien de Franchisegever beslist zijn voorkooprecht uit te oefenen, beschikt hij over een termijn van één (1) maand vanaf die Kennisgeving om elke akte te ondertekenen en alles te doen wat nodig is voor de daadwerkelijke uitoefening van de voorkoop.</p>
<p>Het voorkooprecht wordt uitgeoefend tegen de bijzondere rechts- en prijsvoorwaarden die zijn vastgelegd in het ontwerp van overdracht, in de beschikking van de rechter-commissaris die de overdracht toestaat of in het proces-verbaal van openbare verkoop na gerechtelijke vereffening, en die door de Franchisenemer ter Kennis van de Franchisegever zijn gebracht.</p>
<p>Bijgevolg moet elke belofte of elke akte betreffende dat goed of die goederen de vermelding van het recht van de Franchisegever bevatten en zonder voorbehoud door de derde partij worden aanvaard.</p>
<p>Het voorkooprecht van de Franchisegever geldt gedurende de volledige duur van de Overeenkomst alsook gedurende de twee (2) jaar vanaf het einde van de gevolgen van de Overeenkomst, om welke reden ook.</p>
<p>Er wordt uitdrukkelijk overeengekomen dat dit beding geldt als verkoopbelofte ten gunste van de Franchisegever.</p>
<h4>15.5 Informatie aan het cliënteel</h4>
<p>De Partijen komen nu reeds overeen dat de Franchisegever op de datum van het einde van de gevolgen van de Overeenkomst, om welke reden ook, onder zijn briefhoofd een brief richt aan alle klanten en partners van de Franchisenemer om hen te informeren over het einde van de gevolgen van de Overeenkomst, welke brief overeenstemt met het model dat in het Operationeel Handboek is opgenomen.</p>
<h3>16 DEELBAARHEID</h3>
<p>Indien, om welke reden ook, een of meer bedingen van de Overeenkomst niet kunnen worden toegepast of door een definitieve rechterlijke beslissing ongeldig worden verklaard, blijven alle andere bedingen geldig en hebben zij kracht van wet tussen de partijen, op voorwaarde evenwel dat geen afbreuk wordt gedaan aan de fundamentele bedingen van de Overeenkomst, zonder welke de partijen niet zouden hebben gecontracteerd.</p>
<p>In voorkomend geval bestaan de andere tussen de Partijen gesloten overeenkomsten autonoom en zijn zij niet verbonden met de Overeenkomst, waarmee zij geen ondeelbaar contractueel geheel kunnen vormen. Zij hoeven dus geen gemeenschappelijke vervaldag te hebben. Zij worden dus volgens hun respectieve bepalingen voortgezet op de datum waarop de Overeenkomst zelf ophoudt gevolgen te hebben, zonder op enige wijze te vervallen.</p>
<h3>17 GEDOGEN</h3>
<p>Het feit dat de Franchisegever een rechtsmiddel waarop hij krachtens deze Overeenkomst recht heeft wegens enige tekortkoming of nalatigheid van de Franchisenemer, niet uitoefent, doet geen afbreuk aan zijn recht om dat rechtsmiddel uit te oefenen voor elke andere latere tekortkoming van dezelfde of van een andere aard, of zelfs voor de tekortkoming die niet onmiddellijk het voorwerp heeft uitgemaakt van een rechtsmiddel of een klacht.</p>
<p>Het verzuim van de Franchisegever om de beëindiging van rechtswege van deze Overeenkomst in te roepen of om een krachtens deze Overeenkomst verworven recht uit te oefenen, doet op geen enkele wijze afbreuk aan zijn recht om dit in de toekomst in te roepen of uit te oefenen.</p>
<h3>18 PERSOONSGEGEVENS VAN DE FRANCHISENEMER EN VAN DE VENNOOT</h3>
<p>De persoonsgegevens die zijn opgenomen in de kandidatuurvragenlijsten, de Overeenkomst en de gevolgen ervan, betreffende de Franchisenemer en/of de Vennoot, de wettelijke vertegenwoordiger, de vennoten of aandeelhouders en de werknemers van de Franchisenemer, zijn alle noodzakelijk voor de studie, het beheer, de uitvoering en de opvolging van de met de Franchisegever gesloten overeenkomsten.</p>
<p>De informatie betreffende de Franchisenemer, de Vennoot, de wettelijke vertegenwoordiger, de vennoten of aandeelhouders van de Franchisenemer kan eveneens, behoudens verzet, worden meegedeeld aan de door de Franchisegever erkende leveranciers.</p>
<p>Behoudens verzet kunnen de Franchisenemer, de Vennoot, de wettelijke vertegenwoordiger, de vennoten of aandeelhouders en de werknemers van de Franchisenemer nieuws en aanbiedingen ontvangen van de Franchisegever of van de door de Franchisegever erkende leveranciers.</p>
<p class="dip-intro">Overeenkomstig de Europese Verordening nr. 2016/679 van 27 april 2016 betreffende de bescherming van natuurlijke personen in verband met de verwerking van persoonsgegevens en betreffende het vrije verkeer van die gegevens, alsook de wet van 30 juli 2018 betreffende de bescherming van natuurlijke personen met betrekking tot de verwerking van persoonsgegevens, beschikken de Franchisenemer, de Vennoot, de wettelijke vertegenwoordiger en de vennoten of aandeelhouders van de Franchisenemer over de volgende rechten:</p>
<ul>
<li>recht op inzage,</li>
<li>recht op rectificatie</li>
<li>recht op verwijdering,</li>
<li>recht op wissing van de hem betreffende gegevens, alsook</li>
<li>een recht van bezwaar tegen het ontvangen van aanbiedingen vanwege de Franchisegever of vanwege de door de Franchisegever gerefereerde leveranciers,</li>
<li>recht op beperking van de verwerking,</li>
<li>recht om de algemene en bijzondere richtlijnen vast te leggen die bepalen op welke wijze deze rechten na zijn overlijden moeten worden uitgeoefend,</li>
<li>recht op overdraagbaarheid, en</li>
<li>recht om een klacht in te dienen bij de Gegevensbeschermingsautoriteit.</li>
</ul>
<p>Voor elk verzoek kunnen de Franchisenemer, de Vennoot, de wettelijke vertegenwoordiger, de vennoten of aandeelhouders en de werknemers van de Franchisenemer zich wenden tot de maatschappelijke zetel van de Franchisegever.</p>
<h3>19 TOEPASSELIJK RECHT, TAAL EN BEVOEGDHEID</h3>
<p>De Overeenkomst is onderworpen aan het Belgische recht.</p>
<p>De taal van de Overeenkomst is het Frans. Enkel de Franse versie is rechtsgeldig voor de interpretatie van de Overeenkomst door elke rechtsinstantie en heeft voorrang op elke eventueel opgestelde vertaling, die enkel ter informatie kon worden verstrekt en geen rechten kan doen ontstaan.</p>
<p>In geval van een geschil met betrekking tot de Overeenkomst, met name over haar totstandkoming, geldigheid, interpretatie, uitvoering of niet-uitvoering, onderbreking of beëindiging, komen de Partijen overeen het geschil voor te leggen aan de exclusieve bevoegdheid van de Franstalige ondernemingsrechtbanken van de zetel van de Franchisegever, ook in geval van kort geding, tussenvordering of meerdere verweerders.</p>
<h2>IV. BIJZONDERE VOORWAARDEN MET DE AANDUIDINGEN EN DE AFWIJKINGEN VAN DE ALGEMENE VOORWAARDEN DIE VOORTVLOEIEN UIT DE TUSSEN DE PARTIJEN GEVOERDE ONDERHANDELINGEN</h2>
<h3>20 AANDUIDING VAN DE FRANCHISENEMER</h3>
<section data-si="franchise_statut=en formation">
<p>De Franchisenemer is <strong>{{ associe }}</strong>, {{ naissance }}, van {{ nationalite }} nationaliteit, wonende te {{ adresse_domicile }}, {{ situation_matrimoniale }}, <strong>handelend in naam en voor rekening van de vennootschap {{ franchise_denomination }} in oprichting</strong>, {{ franchise_forme }}, met een kapitaal van {{ franchise_capital }}, waarvan de inschrijving bij de Kruispuntbank van Ondernemingen lopende is en waarvan de maatschappelijke zetel gevestigd zal zijn te {{ franchise_siege }}.</p>
<p>Vanaf de datum van de regelmatige inschrijving van de vennootschap {{ franchise_denomination }} bij de Kruispuntbank van Ondernemingen wordt de Overeenkomst geacht van bij de aanvang door de Franchisenemer te zijn gesloten.</p>
<p>Bij gebrek aan inschrijving van de vennootschap van de Franchisenemer is de persoon die in naam van de vennootschap in oprichting heeft gehandeld voordat deze rechtspersoonlijkheid heeft verkregen, namelijk {{ associe }}, {{ naissance }}, van {{ nationalite }} nationaliteit, wonende te {{ adresse_domicile }}, {{ situation_matrimoniale }}, persoonlijk en onbeperkt aansprakelijk voor de aldus gestelde handelingen.</p>
<p>Bovendien verbindt de persoon die in naam van de vennootschap in oprichting heeft gehandeld/de Vennoot zich ertoe, indien de vennootschap van de Franchisenemer niet zou worden ingeschreven, zich bij de Kruispuntbank van Ondernemingen in te schrijven als eenmanszaak.</p>
<p>Ten slotte erkent de persoon die in naam van de vennootschap in oprichting heeft gehandeld/de Vennoot dat hij de hoedanigheid van handelaar heeft en dat hij door de ondertekening van de Overeenkomst een handelsverbintenis aangaat, die geldig blijft niettegenstaande het ontbreken van de inschrijving van de Vennoot als handelaar bij de Kruispuntbank van Ondernemingen,</p>
</section>
<section data-si="franchise_statut=constituée">
<p>De Franchisenemer is de <strong>vennootschap {{ franchise_denomination }}</strong>, {{ franchise_forme }}, met een kapitaal van {{ franchise_capital }}, ingeschreven bij de Kruispuntbank van Ondernemingen onder het nummer {{ franchise_bce }}, met maatschappelijke zetel te {{ franchise_siege }}, hierbij vertegenwoordigd door {{ franchise_representant }}, die over alle bevoegdheden beschikt om deze overeenkomst te sluiten.</p>
</section>
<h3>21 AANDUIDING VAN DE VENNOOT, HOOFDELIJKHEID</h3>
<p class="dip-intro">Indien er slechts één vennoot is die de controle over de vennootschap heeft in de zin van artikel 1:17 van het Wetboek van vennootschappen en verenigingen:</p>
<p>De Vennoot is <strong>{{ associe }}</strong>, {{ naissance }}, van {{ nationalite }} nationaliteit, wonende te {{ adresse_domicile }}, {{ situation_matrimoniale }}, die er zowel in rechte als in feite de bestuurder van is.</p>
<p>De Vennoot en de Franchisenemer verbinden zich hoofdelijk tot de uitvoering van de verplichtingen die krachtens de Overeenkomst op hen rusten.</p>
<h3>22 IDENTIFICATIE VAN DE AANDELEN VAN DE VENNOOT</h3>
<p>Op de datum van ondertekening van de Overeenkomst bezit de Vennoot {{ associe_parts }} van het maatschappelijk kapitaal en van de stemrechten van de Franchisenemer.</p>
<p>De werkelijk beschikbare eigen inbreng, verklaard door de Franchisenemer en de Vennoot, is opgenomen in bijlage 15 “Verklaring van eigen inbreng”. De persoonlijke verbintenissen van de Vennoot worden gepreciseerd in de vennotenovereenkomst die dezelfde dag wordt ondertekend.</p>
<h3>23 AANDUIDING VAN HET VERKOOPPUNT</h3>
<p>Het Verkooppunt is het pand gelegen op het volgende adres: {{ pdv_adresse }}, met een totale oppervlakte van {{ pdv_surface }} m² en een verkoopoppervlakte van {{ pdv_surface_vente }} m².</p>
<p>Het Verkooppunt wordt uitgebaat krachtens een door de Franchisenemer te ondertekenen handelshuurovereenkomst of huurovereenkomst voor beroepsdoeleinden, onderworpen aan de op het Grondgebied geldende bepalingen, tenzij de Franchisenemer eigenaar is van de betrokken lokalen.</p>
<p>De huurovereenkomst voldoet aan het kader voor de handelshuurovereenkomst van het Netwerk dat samen met het DIP aan de Franchisenemer werd overhandigd (bijlage 10 van het DIP): zij wordt vóór de ondertekening door de Franchisegever gevalideerd en bevat met name de door de verhuurder ondertekende clausules inzake het accessoire karakter ten opzichte van de Overeenkomst, de indeplaatsstelling en vrije overdracht ten gunste van de Franchisegever, de onderverhuring, het voorkooprecht op het gebouw, de financiering en de vergunningen. Zij wordt bij de ondertekening van de Overeenkomst aan deze laatste gehecht.</p>
<p>De Franchisenemer verbindt zich ertoe de Franchisegever een kopie van elke huurovereenkomst te bezorgen zodra deze is ondertekend, of in voorkomend geval de eigendomstitel van de betrokken lokalen.</p>
<h3>24 OPENINGSDATUM VAN HET VERKOOPPUNT, UITVOERINGSTERMIJN VAN DE WERKEN</h3>
<p>De Partijen komen overeen dat de openingsdatum van het Verkooppunt samenvalt met het einde van de uitvoeringstermijn van de werken bepaald in artikel 4.3.2 (a) van de Overeenkomst, waarbij de werken moeten worden uitgevoerd binnen een termijn van vier (4) maanden vanaf de datum van ondertekening van de Overeenkomst.</p>
<p>De Franchisenemer verbindt zich ertoe met de nodige zorgvuldigheid alle formaliteiten te vervullen en alle werken uit te voeren die nodig zijn voor de opening van het Verkooppunt. De Franchisenemer verbindt zich ertoe de Franchisegever per Kennisgeving op de hoogte te brengen van de effectieve openingsdatum, tien (10) dagen vóór de opening van het Verkooppunt.</p>
<p>De Franchisenemer moet de Franchisegever zo spoedig mogelijk op de hoogte brengen van elke uitzonderlijke gebeurtenis die hem zou kunnen beletten het Verkooppunt vóór de in dit artikel bepaalde datum te openen. Hij verstrekt de Franchisegever alle informatie waarover hij met betrekking tot die gebeurtenis beschikt. Een nieuwe uiterste openingsdatum van het Verkooppunt kan in onderling akkoord door de Partijen worden vastgelegd en moet het voorwerp uitmaken van een addendum bij de Overeenkomst. Bij gebrek aan een addendum bij de Overeenkomst moet de opening van het Verkooppunt plaatsvinden vóór de in dit artikel vastgelegde datum, op straffe van niet-uitvoering in hoofde van de Franchisenemer.</p>
<p>De Franchisegever verbindt zich ertoe alles in het werk te stellen om het verloop van de inrichtingswerken van het pand van de Franchisenemer niet door zijn stilzitten te belemmeren.</p>
<h3>25 DATUM VAN INWERKINGTREDING VAN DE OVEREENKOMST</h3>
<p>De Overeenkomst treedt in werking op {{ date_effet }}.</p>
<h3>26 FINANCIËLE BEPALINGEN</h3>
<h4>26.1 Forfaitaire initiële vergoeding</h4>
<p class="dip-l3"><u>26.1.1 Initieel bedrag</u></p>
<p>Het bedrag van de forfaitaire initiële vergoeding bepaald in artikel 8.1 van de Overeenkomst bedraagt {{ droit_entree }}.</p>
<p>Een voorschot van {{ acompte_droit_entree }} van dit bedrag wordt betaald bij de ondertekening van de Overeenkomst; het saldo wordt betaald bij de inwerkingtreding van de Overeenkomst (artikel 25).</p>
<p class="dip-l3"><u>26.1.2 Bedrag in geval van overdracht</u></p>
<p>Het bedrag van de forfaitaire initiële vergoeding die de overnemer in geval van overdracht van de Overeenkomst moet betalen, zoals bepaald in artikel 8.1 van de Overeenkomst, bedraagt {{ droit_entree_cession }}.</p>
<h4>26.2 Vergoedingen</h4>
<p class="dip-l3"><u>26.2.1 Merkvergoeding</u></p>
<p>Het bedrag van de Merkvergoeding bepaald in artikel 8.2.1 bedraagt {{ redevance_marque }}.</p>
<p>26.2.2 <u>Bijstandsvergoeding</u></p>
<p>Het bedrag van de bijstandsvergoeding bepaald in artikel 8.2.2 bedraagt {{ redevance_assistance }}.</p>
<p>26.2.3<u> Marketingbijdrage</u></p>
<p>Het bedrag van de reclamebijdrage bepaald in artikel 8.2.3 bedraagt {{ redevance_marketing }}.</p>
<p class="dip-l3"><u>26.2.4 Kassasysteem, webshop en toebehoren</u></p>
<p>Het bedrag van de vergoeding voor het kassasysteem, de webshop en hun toebehoren bepaald in artikel 8.2.4 bedraagt {{ redevance_caisse }}.</p>
<p class="dip-l3"><u>26.2.5 CashDro-muntautomaat</u></p>
<p>Het bedrag van de vergoeding voor de verplichte CashDro-muntautomaat bepaald in artikel 8.2.5 bedraagt {{ redevance_cashdro }}.</p>
<h4>26.3 Opleiding</h4>
<p class="dip-l3"><u>26.3.1 Initiële opleiding</u></p>
<p class="dip-intro"><strong>A.</strong> <strong>Initiële opleiding van de Franchisenemer en van de Verantwoordelijke(n)</strong></p>
<p>De kostprijs en de duur van de initiële opleiding bepaald in artikel 4.1.1 van de Overeenkomst worden hierna bepaald naargelang de begunstigde van de opleiding.</p>
<ul>
<li>Opleiding franchisenemer (inbegrepen in de instapvergoeding)</li>
<li>Opleiding manager (inbegrepen in de instapvergoeding)</li>
</ul>
<p>Na de vierde opening van de franchisenemer laat de franchisegever hem de vrije keuze om zijn opleidingen zelf te verzorgen zonder de franchisegever daarvoor te moeten vergoeden.</p>
<p class="dip-intro">De duur van de opleiding van de Franchisenemer is als volgt verdeeld:</p>
<ul>
<li>een theoretische opleiding van {{ formation_theorique }};</li>
<li>een praktische opleiding van {{ formation_pratique }} in een door de Franchisegever aangewezen Verkooppunt L’ATELIER BY.</li>
</ul>
<p class="dip-intro"><strong>Bijkomende opleidingen van de Verantwoordelijke:</strong></p>
<p>Verantwoordelijke: overeen te komen bij de ondertekening van de overeenkomst, hetzij per dag, hetzij voor de bepaalde periode</p>
<p class="dip-intro"><strong>B.</strong> <strong>Aanvullende initiële opleiding van de Franchisenemer en van de Verantwoordelijke(n)</strong></p>
<p>Indien de initiële opleiding niet met succes wordt afgerond, moet de Franchisenemer de opleiding opnieuw volgen, op zijn kosten.</p>
<p class="dip-intro"><strong>C.</strong> <strong>Initiële opleiding van de overnemer</strong></p>
<p>De initiële opleiding van de overnemer bepaald in artikel 4.1.1 van de Overeenkomst bedraagt {{ formation_cessionnaire }}.</p>
<p class="dip-l3"><u>26.3.2 Permanente opleiding en bijscholing van de Franchisenemer en van de Verantwoordelijke van het Verkooppunt</u></p>
<p>De kostprijs van de permanente opleiding van de Franchisenemer en/of van de Verantwoordelijke is inbegrepen in de royalty’s</p>
<h4>26.4 Communicatie</h4>
<p class="dip-l3"><u>26.4.1 Lanceringscommunicatie</u></p>
<p>Het bedrag van de vergoeding voor de lanceringscommunicatie bepaald in artikel 7.1 van de Overeenkomst bedraagt {{ com_lancement }}</p>
<p class="dip-l3"><u>26.4.2 Lokale communicatie</u></p>
<p>Het budget dat de Franchisenemer zich ertoe verbindt te besteden aan zijn lokale communicatie bepaald in artikel 7.2 van de Overeenkomst bedraagt 1 % (één procent) van de maandelijkse Omzet van de Franchisenemer voor de betrokken maand.</p>
<p class="dip-l3"><u>26.4.3 Digitale communicatie</u></p>
<p>Het bedrag van de bijdrage voor digitale communicatie bepaald in artikel 7.3 van de Overeenkomst bedraagt {{ com_numerique }};</p>
<h4>26.5 Indexering</h4>
<p>Alle forfaitaire bedragen die krachtens de Overeenkomst verschuldigd zijn, worden van rechtswege geactualiseerd op 1 januari van elk jaar, en voor de eerste maal op {{ indexation_debut }}, door toepassing van de consumptieprijsindex (gepubliceerd door STATBEL), waarbij de referentie-index die van de maand {{ indexation_indice }} is.</p>
<p class="dip-intro">De volgende formule wordt toegepast:</p>
<p style="text-align:center">P1= <u>P0xS1</u></p>
<p style="text-align:center">S0</p>
<p>P1 = herziene prijs</p>
<p>P0 = oorspronkelijke prijs, vastgelegd in deze overeenkomst</p>
<p>S0 = laatste index gepubliceerd op de datum van de vorige herziening of referentie-index (index van de maand {{ indexation_indice }})</p>
<p>S1 = laatste index gepubliceerd op de datum van de herziening</p>
<p>Deze actualisering wordt enkel in stijgende zin toegepast; de hierboven vermelde bedragen zijn minimumbedragen die gedurende de looptijd van de Overeenkomst van toepassing zijn.</p>
<h3>27 BANKGARANTIE</h3>
<p>Het bedrag van de bankgarantie bepaald in artikel 8.3.4 van de Overeenkomst bedraagt {{ garantie_bancaire }}.</p>
<h3>28 ELEKTRONISCHE ONDERTEKENING VAN HET DIP</h3>
<p>De Franchisenemer erkent het DIP nr. {{ dip_numero }} persoonlijk te hebben ontvangen en ondertekend op: {{ date_signature_dip }}.</p>
<p>Opgemaakt in één origineel exemplaar</p>
<p class="dip-intro"><strong>De Franchisegever De Franchisenemer De Vennoot</strong></p>
<h2>BIJLAGE 1: TOEGEKEND GRONDGEBIED (VERZORGINGSGEBIED)</h2>
<p>{{ territoire }}</p>
<div data-carte="zone"></div>
<h2>BIJLAGE 14: GECERTIFICEERDE MARKTSTUDIE</h2>
<section data-si="dans_dossier="><p data-etude="certifiee">De gecertificeerde marktstudie die voor het Verkooppunt werd opgesteld, is bij deze bijlage gevoegd en maakt er integrerend deel van uit. De Franchisenemer en de Vennoot erkennen ze vóór de ondertekening van de Overeenkomst te hebben ontvangen en er kennis van te hebben genomen.</p></section>
<section data-si="dans_dossier=oui"><p>De gecertificeerde marktstudie die voor het Verkooppunt werd opgesteld, zal bij de ondertekening bij de Overeenkomst worden gevoegd en er integrerend deel van uitmaken.</p></section>
<p>Deze studie vormt noch een omzetgarantie, noch een verbintenis van de Franchisegever over de rentabiliteit van het Verkooppunt (artikel II.2.3).</p>
<h2>BIJLAGE 15: VERKLARING VAN EIGEN INBRENG</h2>
<p>De Franchisenemer en de Vennoot verklaren, onder hun verantwoordelijkheid, dat de eigen inbreng die werkelijk beschikbaar is voor de financiering van het Verkooppunt op de datum van de Overeenkomst <strong>{{ apport_montant }}</strong> bedraagt.</p>
<p>Samenstelling en herkomst van de middelen: {{ apport_detail }}.</p>
<p>De middelen zijn gedeponeerd bij: {{ apport_compte }}.</p>
<p>Zij verklaren dat deze inbreng niet bezwaard is met enige verbintenis die niet aan de Franchisegever werd meegedeeld (lening, waarborg, terugbetalingsvoorwaarde) en verbinden zich ertoe dit op eenvoudig verzoek te staven (rekeninguittreksel, bankattest). Zij erkennen dat de Franchisegever hun kandidatuur op grond van deze verklaring heeft beoordeeld; een onjuiste verklaring kan door de Franchisegever worden ingeroepen als een tekortkoming aan de Overeenkomst.</p>
<p>Opgemaakt te ………………………, op {{ date_contrat }}.</p>
<table><thead><tr><td><strong>De Franchisenemer</strong></td><td><strong>De Vennoot</strong></td></tr></thead><tr><td><br>“Gelezen en goedgekeurd”<br><br><br></td><td><br>“Gelezen en goedgekeurd”<br><br><br></td></tr></table>
<h2>BIJLAGE 16: MODEL VAN BOEKHOUDPRAKTIJK</h2>
<section data-si="dans_dossier="><p>Het model van boekhoudpraktijk bedoeld in artikel 5.2.7 is bij deze bijlage gevoegd en maakt er integrerend deel van uit.</p></section>
<section data-si="dans_dossier=oui"><p>Het model van boekhoudpraktijk bedoeld in artikel 5.2.7 wordt bij de ondertekening van de Overeenkomst aan de Franchisenemer overhandigd en zal er integrerend deel van uitmaken.</p></section>
</div>
<section data-si="dans_dossier=oui"><div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Kandidaat</th></tr><tr><td></td><td></td></tr></table></div></section><section data-si="dans_dossier="><div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Franchisenemer</th><th>De Vennoot</th></tr><tr><td></td><td></td><td></td></tr></table></div></section>
NLHTML,
    ],
    'dip-annexe-8' => [
        'nom' => 'DIP · Bijlage 8 — Inrichtingskosten en uitgaven verbonden aan het uithangbord',
        'defauts' => [],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>BIJLAGE 8: LIJST VAN DE INRICHTINGSKOSTEN EN ANDERE SPECIFIEKE UITGAVEN VERBONDEN AAN HET UITHANGBORD</h1>
<ul>
<li><strong><u>Lijst van de inrichtingskosten van een Verkooppunt onder het Uithangbord </u></strong></li>
</ul>
<p class="dip-intro"><u>Ter herinnering:</u></p>
<p>Deze gegevens worden enkel ter indicatie verstrekt; zij zijn verkregen op basis van gemiddelde cijfers, afgeleid uit de kennis van het bedrag van de werken die aan de opening van het Verkooppunt onder het uithangbord voorafgaan en die ter kennis van de Franchisegever konden worden gebracht. Als zodanig kunnen deze cijfers niet worden begrepen als maxima die op het project van de Franchisenemer van toepassing zijn.</p>
<p>Deze bedragen kunnen variëren, met name naargelang de kenmerken van het pand (oppervlakte, kenmerken, ligging, enz.), het verzorgingsgebied, de omvang van de werken die in het pand moeten worden uitgevoerd, of nog de gekozen leveranciers. De kandidaat zal deze kosten dus zelf moeten bepalen, rekening houdend met de kenmerken van het pand dat zal zijn gekozen.</p>
<p class="dip-intro"><strong>Voorbeeld voor een oppervlakte van ongeveer 200 m²</strong></p>
<table><thead><tr><td><strong>Soort kost</strong></td><td><strong>Geraamde kost excl. btw</strong></td><td><strong>Opmerkingen</strong></td></tr></thead><tr><td><strong>Inrichtingswerken</strong></td><td>3000 €/m²</td><td></td></tr><tr><td><strong>Conformiteit publiek toegankelijke inrichting (ERP)</strong></td><td>30.000 €</td><td></td></tr><tr><td><strong>Ventilatie / Afzuiging</strong></td><td>35.000 €</td><td></td></tr><tr><td><strong>Concept store binnen</strong></td><td>36.000 €</td><td></td></tr><tr><td><strong>Concept Store buiten</strong></td><td>25.000 €</td><td></td></tr><tr><td><strong>Keukenuitrusting</strong></td><td>38.000 €</td><td></td></tr><tr><td><strong>Binneninrichting en terras</strong></td><td>28.000 €</td><td></td></tr><tr><td><strong>Buiteninrichting</strong></td><td>20.000 €</td><td></td></tr></table>
<p>* Deze tabel omvat noch het eventuele sleutelgeld of de vergoeding voor het huurrecht, de erelonen van het vastgoedkantoor en de initiële huurwaarborg verbonden aan de huur, noch de andere uitgaven die verbonden zijn aan de oprichting van een onderneming maar niet specifiek zijn voor het uithangbord (oprichting van de vennootschap, adviseurskosten, enz.).</p>
<ul>
<li><strong><u>Andere uitgaven met betrekking tot het Uithangbord </u></strong></li>
</ul>
<table><thead><tr><td><strong>Soort kost</strong></td><td><strong>Geraamde kost excl. btw</strong></td><td><strong>Opmerkingen</strong></td></tr></thead><tr><td><strong>Informatica- en digitale uitrusting</strong></td><td>4.100 €</td><td>Huur 119 €/ maand</td></tr><tr><td><strong>Bose geluidsapparatuur</strong></td><td>3.500 €</td><td></td></tr><tr><td><strong>Technisch bezoek projectleider werken</strong></td><td>400 €</td><td>Exclusief verplaatsingskosten</td></tr><tr><td><strong>Plannen voor de aanpassing van de elementen van het Architecturaal Charter aan het pand en uitvoeringsplannen van de werken van het Verkooppunt </strong></td><td>14.000 €</td><td></td></tr></table>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Kandidaat</th></tr><tr><td></td><td></td></tr></table></div>
NLHTML,
    ],
    'dip-annexe-9' => [
        'nom' => 'DIP · Bijlage 9 — Opleidingsprogramma en te verwerven competenties',
        'defauts' => [],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>BIJLAGE 9: OPLEIDINGSPROGRAMMA EN TE VERWERVEN COMPETENTIES</h1>
<h2>1. Organisatie van de initiële opleiding</h2>
<p class="dip-intro">De initiële opleiding zoals bepaald in artikel 4.1.1 van de Overeenkomst is als volgt opgebouwd:</p>
<ul>
<li>een theoretische opleiding van {{ formation_theorique }};</li>
<li>een praktische opleiding van {{ formation_pratique }} in een Verkooppunt L’ATELIER BY dat door de Franchisegever wordt aangewezen.</li>
</ul>
<p>Elke module en elke competentie worden gevalideerd door de opleider, de kwaliteitsconsultant en de Franchisegever.</p>
<h2>2. Gedetailleerd programma: de Gids voor opleidingen en competenties</h2>
<p>Het gedetailleerde opleidingsprogramma staat in de “Gids voor opleidingen en competenties” van L’ATELIER BY: de vijfentwintig opleidingsmodules en hun duur, de te verwerven competenties, verdeeld over vijf blokken (transversaal, verkoop, traiteur, bakkerij, management), en de validatie-evaluaties.</p>
<p>Deze gids wordt door de Franchisegever bijgehouden op basis van zijn opleidingsreferentiekader. Hij wordt vóór het begin van de initiële opleiding aan de Franchisenemer overhandigd. De Kandidaat kan hem op eenvoudig verzoek inkijken vóór de ondertekening van de Overeenkomst.</p>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Kandidaat</th></tr><tr><td></td><td></td></tr></table></div>
NLHTML,
    ],
    'dip-annexe-10' => [
        'nom' => 'DIP · Bijlage 10 — Kader voor de handelshuurovereenkomst en voorbeeld van huurovereenkomst',
        'defauts' => ['bail_preavis' => 'drie (3) maanden', 'bail_paliers' => 'drie (3) eerste jaren', 'bail_deduction' => '50 % (vijftig procent)', 'bail_preemption_delai' => 'zestig (60) dagen', 'bail_financement_delai' => 'negentig (90) dagen', 'bail_permis_delai' => 'zes (6) maanden'],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>BIJLAGE 10: KADER VOOR DE HANDELSHUUROVEREENKOMST EN VOORBEELD VAN HUUROVEREENKOMST</h1>
<p><strong>Elke huurovereenkomst voor een Verkooppunt L’ATELIER BY in België leeft dit kader na en wordt door de Franchisegever gevalideerd vóór de ondertekening ervan. Zonder conforme huurovereenkomst, geen franchiseovereenkomst.</strong></p>
<p>Het Verkooppunt zal worden uitgebaat op grond van een handelshuurovereenkomst die door de Franchisenemer moet worden ondertekend (artikel 23 van de Overeenkomst). De Kandidaat ontvangt eerst dit DIP: de Overeenkomst kan pas worden ondertekend na een bedenktermijn van één maand, hetzij eenendertig (31) dagen, te rekenen vanaf de overhandiging ervan (artikel X.27 van het Wetboek van economisch recht). De huurovereenkomst, conform dit kader, wordt bij de ondertekening van de Overeenkomst daaraan gehecht.</p>
<p>Deze bijlage wordt ter informatie verstrekt: de Kandidaat laat zijn huurovereenkomst door zijn raadsman nalezen vóór hij ze ondertekent.</p>
<h2>1. Kader voor de handelshuurovereenkomst</h2>
<h3>1.1 Duur en uitstap</h3>
<ul>
<li>Huurovereenkomst van negen (9) jaar, op dezelfde data en met dezelfde vervaldagen als de franchiseovereenkomst.</li>
<li>Hernieuwing voor negen (9) jaar, aan te vragen tussen de achttiende en de vijftiende maand vóór de vervaldag; de Franchisegever volgt deze kalender op.</li>
<li>Eenvoudige uitstap tijdens de eerste twee jaar: de huurder kan de huurovereenkomst op elk ogenblik beëindigen, mits een opzegtermijn van {{ bail_preavis }}, zonder vergoeding.</li>
<li>Daarna, wettelijke uitstap bij het verstrijken van elke driejarige periode. De eventuele vergoeding wordt geregeld door de franchiseovereenkomst.</li>
<li>Ruime bestemming: bakkerij, banketbakkerij, kleine restauratie, afhaalverkoop.</li>
</ul>
<h3>1.2 Huurprijs</h3>
<ul>
<li>Progressieve huurprijs, in trappen over de {{ bail_paliers }}.</li>
<li>Standaard wordt {{ bail_deduction }} van de investeringen van de huurder in het gebouw in mindering gebracht op de huurprijs, gespreid over de eerste twaalf (12) maanden, hoogstens achttien (18), op voorlegging van facturen.</li>
</ul>
<h3>1.3 Clausules die de verhuurder in de huurovereenkomst ondertekent</h3>
<p class="dip-intro">Dit zijn voorwaarden zonder welke de Franchisegever niet contracteert. Een verbintenis van enkel de Franchisenemer volstaat niet: elke clausule wordt in de huurovereenkomst opgenomen en door de verhuurder ondertekend.</p>
<table><thead><tr><td style="width:46mm"><strong>Clausule</strong></td><td><strong>Wat de huurovereenkomst bepaalt</strong></td></tr></thead>
<tr><td><strong>1. Accessoir karakter</strong></td><td>De huurovereenkomst is het accessorium van de franchiseovereenkomst L’ATELIER BY: zij is er rechtstreeks mee verbonden en eraan ondergeschikt, wat de verhuurder erkent. De ruimten dienen uitsluitend voor een Verkooppunt onder het Uithangbord.</td></tr>
<tr><td><strong>2. Indeplaatsstelling en vrije overdracht</strong></td><td>Bij het einde van de franchiseovereenkomst, ongeacht de oorzaak ervan, kan de Franchisegever of elke door hem aangewezen derde de huurovereenkomst kosteloos overnemen, zonder vergoeding of instapvergoeding, om de continuïteit van de uitbating te waarborgen. De huurder kan de huurovereenkomst vrij overdragen aan de Franchisegever of aan de door hem aangewezen vennootschap. De verhuurder ziet er op voorhand van af zich daartegen te verzetten.</td></tr>
<tr><td><strong>3. Onderverhuring</strong></td><td>Op voorhand toegestaan, geheel of gedeeltelijk, aan de Franchisegever, aan elke door hem aangewezen vennootschap of aan een franchisenemer van het Netwerk, zonder nieuw akkoord of verhoging van de huurprijs.</td></tr>
<tr><td><strong>4. Voorkooprecht op het gebouw</strong></td><td>Bij verkoop van het gebouw aan een derde heeft de Franchisegever voorrang bij de aankoop: de verhuurder brengt hem de prijs en de voorwaarden per aangetekende brief ter kennis, en de Franchisegever beschikt over {{ bail_preemption_delai }} om tegen dezelfde voorwaarden te verwerven, zelf of via een door hem aangewezen vennootschap.</td></tr>
<tr><td><strong>5. Opschortende voorwaarde van financiering</strong></td><td>De huurovereenkomst wordt gesloten onder de voorwaarde dat de huurder de investeringskredieten verkrijgt binnen {{ bail_financement_delai }} na de ondertekening ervan. Zo niet, aangetoond door twee schriftelijke weigeringen van banken, wordt de huurovereenkomst als nietig beschouwd, zonder vergoeding: alleen de tot de verbreking verschuldigde huurgelden worden betaald.</td></tr>
<tr><td><strong>6. Socio-economische vergunning en geschiktheid van de ruimten</strong></td><td>De verhuurder waarborgt dat de ruimten een voedingszaak kunnen huisvesten. Indien een vereiste vergunning (handelsvestiging, de zogenaamde “socio-economische” vergunning, stedenbouw of milieu) wordt geweigerd of niet wordt verkregen binnen {{ bail_permis_delai }} na de ondertekening, eindigt de huurovereenkomst zonder vergoeding.</td></tr>
<tr><td><strong>7. Einde van de huurovereenkomst</strong></td><td>Verwijdering van het uithangbord en de merkelementen, behalve bij overname van de huurovereenkomst door de Franchisegever. Het lot van de inrichtingen en het materieel wordt geregeld door de franchiseovereenkomst.</td></tr>
</table>
<h3>1.4 Na te gaan vóór de ondertekening van de huurovereenkomst</h3>
<p class="dip-intro">Vooraleer zich te verbinden, gaat de Kandidaat bij de gemeente na of het pand het Verkooppunt kan huisvesten, en bezorgt hij zijn antwoorden aan de Franchisegever samen met het ontwerp van huurovereenkomst:</p>
<table><thead><tr><td style="width:46mm"><strong>Controle</strong></td><td><strong>Wat wordt nagegaan</strong></td><td style="width:42mm"><strong>Bij</strong></td></tr></thead>
<tr><td><strong>Socio-economische vergunning</strong> (handelsvestiging)</td><td>Of een vergunning voor handelsvestiging vereist is: in de regel boven 400 m² netto handelsoppervlakte, of in een handelsgeheel. Wallonië: vergunning voor handelsvestiging (permis d’implantation commerciale); Brussel: socio-economische vergunning; Vlaanderen: omgevingsvergunning voor kleinhandelsactiviteiten.</td><td>De gemeente (stedenbouw of economische ontwikkeling)</td></tr>
<tr><td><strong>Stedenbouw</strong></td><td>De handelsbestemming van het goed (stedenbouwkundige vergunning, juridische toestand); of de bestemmingswijziging, de gevelwerken, het uithangbord en de afzuiging een vergunning vereisen.</td><td>De gemeente (stedenbouw)</td></tr>
<tr><td><strong>Milieu</strong></td><td>De milieumelding of de milieuvergunning die de installaties vereisen (ovens, koeling, afzuiging).</td><td>De gemeente (milieu)</td></tr>
<tr><td><strong>Voedingszaak</strong></td><td>De geschiktheid van het pand: afvoeren, ventilatie en afzuiging, sanitair voor het personeel, aansluitingen (elektriciteit, water, gas); de registratie of de toelating van het FAVV.</td><td>De verhuurder, de architect, het FAVV</td></tr>
<tr><td><strong>Validatie</strong></td><td>Het ontwerp van huurovereenkomst, clausule per clausule getoetst aan punt 1.3, en de antwoorden van de gemeente.</td><td>De Franchisegever, vóór de ondertekening van de huurovereenkomst</td></tr>
</table>
<h2>2. Verplichte begrippen van de handelshuurovereenkomst</h2>
<p>In België wordt de handelshuur geregeld door de wet van 30 april 1951 op de handelshuurovereenkomsten, die van toepassing is in de drie Gewesten onder voorbehoud van hun wijzigingen. Haar voornaamste regels zijn van dwingend recht: een clausule die ervan afwijkt ten nadele van de huurder is zonder gevolg.</p>
<table><thead><tr><td><strong>Begrip</strong></td><td><strong>Regel</strong></td><td><strong>Wat de Kandidaat nagaat</strong></td></tr></thead>
<tr><td>Toepassingsgebied</td><td>Huur van een onroerend goed dat door de huurder hoofdzakelijk wordt gebruikt voor de kleinhandel of voor de activiteit van een ambachtsman die rechtstreeks in contact staat met het publiek.</td><td>De bestemming “bakkerij-banketbakkerij, kleine restauratie, afhaalverkoop” staat in de huurovereenkomst.</td></tr>
<tr><td>Duur</td><td>Ten minste negen jaar (artikel 3), ook al voorziet de huurovereenkomst in een kortere duur. Een huurovereenkomst van hoogstens één jaar (handelshuur van korte duur) ontsnapt aan deze regels: zij is niet geschikt voor de uitbating van een Verkooppunt onder het Uithangbord.</td><td>De aanvangsdatum en de vervaldagen, afgestemd op die van de Overeenkomst en verenigbaar met de geplande opening (artikel 24 van de Overeenkomst).</td></tr>
<tr><td>Opzegging door de huurder</td><td>Bij het verstrijken van elke driejarige periode, mits een opzegtermijn van zes maanden, bij gerechtsdeurwaardersexploot of aangetekende brief.</td><td>De data van de driejarige periodes en de opzegtermijn.</td></tr>
<tr><td>Opzegging door de verhuurder</td><td>Bij het verstrijken van elke driejarige periode, mits een opzegtermijn van één jaar, enkel om zelf een handel in de ruimten uit te oefenen (of te laten uitoefenen door de verwanten die de wet aanwijst), en enkel indien de huurovereenkomst erin voorziet.</td><td>Dat deze mogelijkheid niet is voorzien, of niet is uitgebreid.</td></tr>
<tr><td>Hernieuwing</td><td>De huurder kan driemaal de hernieuwing van zijn huurovereenkomst verkrijgen, telkens voor negen jaar (artikel 13). De aanvraag gebeurt tussen de achttiende en de vijftiende maand vóór het verstrijken van de huurovereenkomst, bij gerechtsdeurwaardersexploot of aangetekende brief, met opgave van de voorgestelde voorwaarden; het stilzwijgen van de verhuurder gedurende drie maanden geldt als instemming (artikel 14).</td><td>Het tijdvenster van de aanvraag, genoteerd vanaf de ondertekening.</td></tr>
<tr><td>Herziening van de huurprijs</td><td>Bij het verstrijken van elke driejarige periode kan elke partij de vrederechter om herziening van de huurprijs verzoeken indien de normale huurwaarde ten minste 15 % afwijkt van de geldende huurprijs, ingevolge nieuwe omstandigheden (artikel 6).</td><td>De aanvangshuurprijs in verhouding tot de huurprijzen in de buurt.</td></tr>
<tr><td>Indexering</td><td>Eenmaal per jaar, op de verjaardag van de inwerkingtreding, indien de huurovereenkomst erin voorziet.</td><td>De formule en de aanvangsindex.</td></tr>
<tr><td>Overdracht en onderverhuring</td><td>De huurder kan zijn huurovereenkomst overdragen of onderverhuren samen met de overdracht van zijn handelszaak; de verhuurder kan zich daar enkel om wettige redenen tegen verzetten (artikel 10).</td><td>Dat de huurovereenkomst de clausules 2 en 3 van het kader (punt 1.3) bevat: overname en vrije overdracht ten gunste van de Franchisegever, op voorhand toegestane onderverhuring.</td></tr>
<tr><td>Verbouwingen</td><td>De huurder mag de verbouwingen uitvoeren die nuttig zijn voor zijn activiteit, binnen de grenzen en volgens de procedure van de wet (artikel 7).</td><td>Dat de inrichtingswerken volgens het Architecturaal Charter schriftelijk zijn toegestaan.</td></tr>
<tr><td>Plaatsbeschrijving</td><td>Een gedetailleerde, tegensprekelijk opgemaakte plaatsbeschrijving bij intrede legt de staat van het goed vast en beschermt de huurder bij zijn vertrek.</td><td>Dat zij vóór de werken wordt opgemaakt, met foto’s ter staving.</td></tr>
<tr><td>Registratie</td><td>De schriftelijke huurovereenkomst wordt binnen de wettelijke termijn geregistreerd bij de FOD Financiën.</td><td>Het bewijs van registratie, aan de Franchisegever bezorgd samen met de kopie van de huurovereenkomst (artikel 23 van de Overeenkomst).</td></tr>
<tr><td>Huurwaarborg</td><td>Bedrag en vorm vrij te bepalen voor een handelshuurovereenkomst (geblokkeerde rekening, bankgarantie).</td><td>Het bedrag en de voorwaarden voor de vrijgave ervan.</td></tr>
<tr><td>Lasten, belastingen en verzekeringen</td><td>De onroerende voorheffing, de gemeenschappelijke lasten en de verzekeringen worden door de huurovereenkomst verdeeld.</td><td>De volledige lijst van wat ten laste van de huurder valt.</td></tr>
</table>
<h2>3. Voorbeeld van handelshuurovereenkomst</h2>
<p class="dip-intro">Voorbeeld conform het kader (punt 1): de vermeldingen tussen vierkante haken moeten worden aangevuld of onderhandeld.</p>
<p style="text-align:center"><strong>HANDELSHUUROVEREENKOMST</strong></p>
<p><strong>Tussen:</strong> [naam of benaming, adres of maatschappelijke zetel, ondernemingsnummer van de verhuurder], hierna “de Verhuurder”;</p>
<p><strong>En:</strong> [benaming, rechtsvorm, maatschappelijke zetel, ondernemingsnummer van de huurder], vertegenwoordigd door [naam en hoedanigheid], hierna “de Huurder”;</p>
<p><strong>In aanwezigheid van:</strong> de bv ASIMA, franchisegever van het netwerk “L’ATELIER BY”, hierna “de Franchisegever”, die tussenkomt om het voordeel van de artikelen 3, 11, 12 en 16 te aanvaarden.</p>
<p class="dip-l3">Artikel 1: Voorwerp</p>
<p>De Verhuurder geeft in huur aan de Huurder, die aanvaardt, het goed gelegen {{ pdv_adresse }}, met een oppervlakte van ongeveer {{ pdv_surface }} m², bestaande uit [beschrijving: verkoopruimte, atelier, voorraadruimte, sanitair, kelder], zoals beschreven in de plaatsbeschrijving bij intrede.</p>
<p class="dip-l3">Artikel 2: Bestemming</p>
<p>Het goed is bestemd voor de uitbating van een bakkerij, banketbakkerij, kleine restauratie en afhaalverkoop, onder het uithangbord “L’ATELIER BY”. De ruimten dienen uitsluitend voor een verkooppunt onder dit uithangbord; de Huurder mag er elke aanverwante activiteit uitoefenen.</p>
<p class="dip-l3">Artikel 3: Accessoir karakter</p>
<p>Deze huurovereenkomst wordt gesloten met het oog op de franchiseovereenkomst “L’ATELIER BY” die de Huurder met de Franchisegever heeft ondertekend. Zij is er het accessorium van: zij is er rechtstreeks mee verbonden en eraan ondergeschikt, wat de Verhuurder erkent.</p>
<p class="dip-l3">Artikel 4: Duur en uitstap</p>
<p>De huurovereenkomst wordt toegestaan voor negen opeenvolgende jaren, ingaand op [datum], op dezelfde data en met dezelfde vervaldagen als de franchiseovereenkomst. Tijdens de eerste twee jaar kan de Huurder ze op elk ogenblik beëindigen, mits een opzegtermijn van {{ bail_preavis }}, zonder vergoeding. Daarna kan hij ze beëindigen bij het verstrijken van elke driejarige periode, mits een opzegtermijn van zes maanden, bij gerechtsdeurwaardersexploot of aangetekende brief.</p>
<p class="dip-l3">Artikel 5: Hernieuwing</p>
<p>De Huurder geniet het recht op hernieuwing waarin de wet op de handelshuurovereenkomsten voorziet: drie hernieuwingen van negen jaar, aan te vragen tussen de achttiende en de vijftiende maand vóór het verstrijken van de huurovereenkomst. De Huurder brengt de Franchisegever hiervan op de hoogte, die deze kalender opvolgt.</p>
<p class="dip-l3">Artikel 6: Huurprijs</p>
<p>De huurprijs stijgt in trappen over de {{ bail_paliers }}: [bedrag] € per maand het eerste jaar, [bedrag] € het tweede jaar, [bedrag] € het derde jaar, daarna [bedrag] € per maand, exclusief lasten [exclusief btw / inclusief btw], vooraf te betalen op de [eerste] dag van elke maand op rekening [IBAN] van de Verhuurder.</p>
<p>{{ bail_deduction }} van de investeringen die de Huurder in het gebouw heeft gedaan, wordt in mindering gebracht op de huurprijs, op voorlegging van de facturen, gespreid over de eerste twaalf (12) maanden van de huurovereenkomst, hoogstens achttien (18).</p>
<p class="dip-l3">Artikel 7: Indexering</p>
<p>De huurprijs wordt eenmaal per jaar geïndexeerd, op de verjaardag van de aanvang van de huurovereenkomst, volgens de formule: basishuurprijs × nieuw indexcijfer ÷ aanvangsindexcijfer (gezondheidsindex van de maand die aan de ondertekening van de huurovereenkomst voorafgaat).</p>
<p class="dip-l3">Artikel 8: Lasten, belastingen en verzekeringen</p>
<p>Ten laste van de Huurder zijn: [privatieve verbruiken, aandeel in de gemeenschappelijke lasten, belastingen verbonden aan de uitbating]. De onroerende voorheffing is ten laste van de [Verhuurder / Huurder]. Elke partij verzekert haar eigen goederen; de Huurder verzekert zijn huurdersaansprakelijkheid [met wederzijdse afstand van verhaal].</p>
<p class="dip-l3">Artikel 9: Werken en inrichtingen</p>
<p>De Verhuurder staat nu reeds de inrichtingswerken toe die conform zijn aan het architecturaal charter van het uithangbord “L’ATELIER BY”, op vooraf overgelegde plannen.</p>
<p class="dip-l3">Artikel 10: Waarborg</p>
<p>De Huurder stelt een waarborg gelijk aan [aantal] maanden huur, in de vorm van [een geblokkeerde rekening op zijn naam / een bankgarantie].</p>
<p class="dip-l3">Artikel 11: Indeplaatsstelling, overdracht en onderverhuring</p>
<p>Bij het einde van de franchiseovereenkomst, ongeacht de oorzaak ervan, kan de Franchisegever of elke door hem aangewezen derde deze huurovereenkomst kosteloos overnemen, zonder vergoeding of instapvergoeding, tegen dezelfde voorwaarden, om de continuïteit van de uitbating te waarborgen. De Huurder kan de huurovereenkomst vrij overdragen aan de Franchisegever of aan de door hem aangewezen vennootschap, en het goed geheel of gedeeltelijk onderverhuren aan de Franchisegever, aan elke door hem aangewezen vennootschap of aan een franchisenemer van het netwerk “L’ATELIER BY”, zonder nieuw akkoord of verhoging van de huurprijs. De Verhuurder stemt hier nu reeds mee in en ziet ervan af zich daartegen te verzetten. Voor het overige volgen de overdracht en de onderverhuring de wet op de handelshuurovereenkomsten.</p>
<p class="dip-l3">Artikel 12: Voorkooprecht</p>
<p>Bij verkoop van het gebouw aan een derde brengt de Verhuurder de Franchisegever per aangetekende brief de prijs en de voorwaarden van de voorgenomen verkoop ter kennis. De Franchisegever beschikt over {{ bail_preemption_delai }} vanaf de ontvangst om het gebouw tegen dezelfde voorwaarden te verwerven, zelf of via een door hem aangewezen vennootschap. Zonder antwoord binnen deze termijn staat het de Verhuurder vrij aan de derde te verkopen, tegen de ter kennis gebrachte voorwaarden.</p>
<p class="dip-l3">Artikel 13: Opschortende voorwaarde van financiering</p>
<p>Deze huurovereenkomst wordt gesloten onder de voorwaarde dat de Huurder de investeringskredieten verkrijgt die nodig zijn voor de inrichting en de uitbating van het goed, binnen {{ bail_financement_delai }} na de ondertekening ervan. Indien deze kredieten niet binnen deze termijn worden verkregen, wat wordt aangetoond door twee schriftelijke weigeringen van banken, wordt de huurovereenkomst als nietig beschouwd, zonder vergoeding van weerszijden; alleen de tot de verbreking verschuldigde huurgelden worden betaald.</p>
<p class="dip-l3">Artikel 14: Vergunningen en geschiktheid van de ruimten</p>
<p>De Verhuurder waarborgt dat het goed een voedingszaak kan huisvesten en verleent zijn medewerking aan de vergunningsaanvragen. De Huurder vraagt onverwijld de voor zijn uitbating vereiste vergunningen aan: handelsvestiging (de zogenaamde “socio-economische” vergunning), stedenbouw, milieu. Indien een ervan wordt geweigerd of niet wordt verkregen binnen {{ bail_permis_delai }} na de ondertekening van de huurovereenkomst, eindigt de huurovereenkomst zonder vergoeding van weerszijden.</p>
<p class="dip-l3">Artikel 15: Uithangbord</p>
<p>De Huurder mag het uithangbord en de signalisatie van de franchise op de gevel aanbrengen, met naleving van de stedenbouwkundige regels.</p>
<p class="dip-l3">Artikel 16: Einde van de huurovereenkomst</p>
<p>Bij het einde van de huurovereenkomst verwijdert de Huurder het uithangbord en de merkelementen “L’ATELIER BY”, behalve bij overname van de huurovereenkomst door de Franchisegever. Het lot van de inrichtingen en het materieel wordt geregeld door de franchiseovereenkomst; bij gebreke daarvan [blijven zij zonder vergoeding verworven voor de Verhuurder / worden zij door de Huurder verwijderd].</p>
<p class="dip-l3">Artikel 17: Plaatsbeschrijving</p>
<p>Een gedetailleerde plaatsbeschrijving bij intrede wordt tegensprekelijk opgemaakt vóór de ingebruikname van de ruimten en vóór de werken, met foto’s ter staving, op gedeelde kosten.</p>
<p class="dip-l3">Artikel 18: Registratie</p>
<p>De huurovereenkomst wordt binnen de wettelijke termijn geregistreerd, op initiatief en op kosten van de [Huurder / Verhuurder]. Een kopie van de geregistreerde huurovereenkomst wordt aan de Franchisegever bezorgd.</p>
<p class="dip-l3">Artikel 19: Toepasselijk recht</p>
<p>De huurovereenkomst is onderworpen aan het Belgische recht en aan de wet op de handelshuurovereenkomsten. De vrederechter van de plaats waar het goed gelegen is, is bevoegd.</p>
<p>Opgemaakt te ………………………, op ……………, in [vier] originele exemplaren, waarvan één voor de registratie en één voor de Franchisegever.</p>
<table><thead><tr><td style="width:33%"><strong>De Verhuurder</strong></td><td style="width:33%"><strong>De Huurder</strong></td><td><strong>De Franchisegever</strong><br>voor aanvaarding van de artikelen 3, 11, 12 en 16</td></tr></thead><tr><td><br><br><br></td><td><br><br><br></td><td><br><br><br></td></tr></table>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Kandidaat</th></tr><tr><td></td><td></td></tr></table></div>
NLHTML,
    ],
    'dip-annexe-11' => [
        'nom' => 'DIP · Bijlage 11 — Indicatief budget over vijf jaar',
        'defauts' => [],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>BIJLAGE 11: INDICATIEF BUDGET OVER VIJF JAAR</h1>
<p>Sjabloon dat aan de Kandidaat wordt overhandigd om samen met zijn accountant te worden ingevuld. Het past op de omzet van elk jaar de gemiddelde ratio’s van het referentiekader van het Netwerk L’ATELIER BY toe, in procent van de omzet exclusief btw. De omzet van het vijfde jaar, dat van een Verkooppunt op kruissnelheid, is de potentiële omzet die na de voorafgaande marktstudie (bijlage 4) voor dit Verkooppunt werd weerhouden; de voorgaande jaren worden daaruit afgeleid volgens de aangegeven jaarlijkse groei.</p>
<section data-budget="5ans"><p><strong>[De tabel wordt berekend bij het genereren van het document, op basis van het referentiekader van het Netwerk.]</strong></p></section>
<p><strong>Waarschuwing.</strong> Deze bedragen zijn rekenhypothesen en geen prognoses. Zij vormen noch een marktstudie, noch een prognoserekening, noch een verbintenis van de Franchisegever over de omzet of de rentabiliteit van het Verkooppunt. Zij stoppen bij het bruto-exploitatieoverschot: de financiële lasten (krediet, leasing), de afschrijvingen en de belastingen moeten nog worden berekend. De Kandidaat stelt zijn eigen prognoserekeningen op met zijn accountant, onder zijn uitsluitende verantwoordelijkheid.</p>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Kandidaat</th></tr><tr><td></td><td></td></tr></table></div>
NLHTML,
    ],
    'dip-annexe-12' => [
        'nom' => 'DIP · Bijlage 12 — Zoeken naar subsidies en overheidssteun',
        'defauts' => [],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>BIJLAGE 12: ZOEKEN NAAR SUBSIDIES EN OVERHEIDSSTEUN</h1>
<p>De Kandidaat kan overheidssteun aanvragen voor de oprichting van zijn onderneming, de financiering van zijn investeringen of zijn eerste aanwervingen van personeel. De onderstaande lijst is indicatief: de steunmaatregelen, hun voorwaarden en hun bedragen wijzigen regelmatig en hangen af van het Gewest van het Verkooppunt, van de ondernemingsvorm en van de situatie van de Kandidaat. De Kandidaat controleert ze bij elke instelling op het ogenblik van zijn aanvraag, bij voorkeur VÓÓR de ondertekening van de bestelbonnen: investeringssteun moet vaak worden aangevraagd vóór de uitgave. De Franchisegever waarborgt het verkrijgen van geen enkele steun.</p>
<h2>1. Aanpak</h2>
<ul>
<li>Het Gewest van het Verkooppunt bepalen: het bepaalt de meeste steunmaatregelen (Wallonië, Brussels Hoofdstedelijk Gewest, Vlaanderen).</li>
<li>Contact opnemen met het informatieloket van het Gewest (1890 in Wallonië, hub.brussels in Brussel, VLAIO in Vlaanderen) met het financieel plan dat samen met de accountant werd opgesteld.</li>
<li>De bankier erbij betrekken: verschillende steunmaatregelen vullen een bankkrediet aan (achtergestelde lening, overheidswaarborg).</li>
<li>Voor elke steunmaatregel de uiterste datum, de vereiste stukken en de eventuele verplichting om de aanvraag vóór de investering in te dienen noteren.</li>
</ul>
<h2>2. Te verkennen steunmaatregelen</h2>
<table><thead><tr><td><strong>Gewest</strong></td><td><strong>Steunmaatregel</strong></td><td><strong>Waarvoor</strong></td><td><strong>Waar informeren</strong></td></tr></thead>
<tr><td>Wallonië</td><td>Leningen en waarborgen van Wallonie Entreprendre</td><td>Het bankkrediet aanvullen (achtergestelde lening), een deel van het krediet waarborgen</td><td>wallonie-entreprendre.be</td></tr>
<tr><td>Wallonië</td><td>“Coup de pouce”-lening</td><td>Een naaste leent aan de onderneming en geniet een fiscaal voordeel</td><td>1890.be</td></tr>
<tr><td>Wallonië</td><td>Investeringspremies voor kmo’s</td><td>Een deel van de investeringen (inrichting, uitrusting)</td><td>economie.wallonie.be</td></tr>
<tr><td>Wallonië</td><td>Chèques-entreprises (bedrijfscheques)</td><td>Advies, begeleiding en opleiding van de ondernemer, gedeeltelijk ten laste genomen</td><td>cheques-entreprises.be</td></tr>
<tr><td>Wallonië</td><td>Tewerkstellingssteun (Impulsion, Plan Formation-Insertion)</td><td>De kosten van de eerste aangeworven werknemers verlagen</td><td>leforem.be</td></tr>
<tr><td>Brussels Hoofdstedelijk Gewest</td><td>Investeringspremies</td><td>Een deel van de investeringen van een Brusselse kmo</td><td>economie-emploi.brussels</td></tr>
<tr><td>Brussels Hoofdstedelijk Gewest</td><td>Leningen van finance&amp;invest.brussels</td><td>Het bankkrediet aanvullen, buurtlening (prêt de proximité)</td><td>finance.brussels</td></tr>
<tr><td>Brussels Hoofdstedelijk Gewest</td><td>Tewerkstellingssteun (Activa.brussels, First-stage)</td><td>De kosten van de aangeworven werknemers verlagen</td><td>actiris.brussels</td></tr>
<tr><td>Vlaanderen</td><td>KMO-portefeuille</td><td>Opleiding en advies van de ondernemer, gedeeltelijk ten laste genomen</td><td>vlaio.be</td></tr>
<tr><td>Vlaanderen</td><td>Leningen en waarborgen van PMV (Winwinlening, Startlening)</td><td>Lening van een naaste met fiscaal voordeel, achtergestelde lening, waarborg</td><td>pmv.eu</td></tr>
<tr><td>Vlaanderen</td><td>Tewerkstellingssteun (VDAB, IBO)</td><td>Een werkzoekende opleiden en aanwerven</td><td>vdab.be</td></tr>
<tr><td>Federaal</td><td>Vermindering van de werkgeversbijdragen voor de eerste aanwervingen</td><td>De sociale bijdragen voor de eerste werknemers verlagen</td><td>socialsecurity.be</td></tr>
<tr><td>Federaal</td><td>Microkrediet (microStart)</td><td>Klein krediet voor een ondernemer die geen toegang heeft tot bankkrediet</td><td>microstart.be</td></tr>
<tr><td>Alle Gewesten</td><td>Gemeentelijke en provinciale steun</td><td>Premies voor de vestiging van een handelszaak, voor de renovatie van een gevel, voor de handel in het stadscentrum</td><td>Gemeentebestuur van het Verkooppunt</td></tr>
</table>
<h2>3. Opvolging van de aanvragen</h2>
<table><thead><tr><td><strong>Aangevraagde steun</strong></td><td><strong>Instelling</strong></td><td><strong>Datum van de aanvraag</strong></td><td><strong>Aangevraagd bedrag</strong></td><td><strong>Antwoord</strong></td></tr></thead>
<tr><td><br></td><td></td><td></td><td></td><td></td></tr>
<tr><td><br></td><td></td><td></td><td></td><td></td></tr>
<tr><td><br></td><td></td><td></td><td></td><td></td></tr>
<tr><td><br></td><td></td><td></td><td></td><td></td></tr>
</table>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Kandidaat</th></tr><tr><td></td><td></td></tr></table></div>
NLHTML,
    ],
    'dip-annexe-13' => [
        'nom' => 'DIP · Bijlage 13 — Ontvangstbevestiging van het DIP',
        'defauts' => ['mode_remise' => 'persoonlijk overhandigd'],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>BIJLAGE 13: ONTVANGSTBEVESTIGING VAN HET PRECONTRACTUEEL INFORMATIEDOCUMENT</h1>
<table>
<tr><td style="width:46mm"><strong>Document</strong></td><td>Precontractueel informatiedocument (DIP) van het netwerk L’ATELIER BY en zijn bijlagen 1 tot 13</td></tr>
<tr><td><strong>Nummer van het DIP</strong></td><td>{{ dip_numero }}</td></tr>
<tr><td><strong>Kandidaat</strong></td><td>{{ civilite }} {{ nom }}</td></tr>
<tr><td><strong>Woonplaats</strong></td><td>{{ adresse_domicile }}</td></tr>
<tr><td><strong>E-mail · telefoon</strong></td><td>{{ email }} · {{ telephone }}</td></tr>
<tr><td><strong>Project</strong></td><td>Verkooppunt L’ATELIER BY ({{ zone }})</td></tr>
<tr><td><strong>Overhandigd door</strong></td><td>De Franchisegever, de bv ASIMA, vertegenwoordigd door de heer Sam Verheyden</td></tr>
<tr><td><strong>Datum van de overhandiging</strong></td><td>{{ date_signature_dip }}</td></tr>
<tr><td><strong>Plaats van de overhandiging</strong></td><td>{{ lieu_remise }}</td></tr>
<tr><td><strong>Wijze van overhandiging</strong></td><td>{{ mode_remise }}</td></tr>
</table>
<section data-si="deuxieme_personne=oui"><table>
<tr><td style="width:46mm"><strong>Tweede kandidaat</strong></td><td>{{ civilite_2 }} {{ nom_2 }}</td></tr>
<tr><td><strong>Woonplaats</strong></td><td>{{ adresse_domicile_2 }}</td></tr>
<tr><td><strong>E-mail · telefoon</strong></td><td>{{ email_2 }} · {{ telephone_2 }}</td></tr>
</table></section>
<p>Ondergetekende, {{ civilite }} {{ nom }}, erkent heden het Precontractueel informatiedocument nr. {{ dip_numero }} van het netwerk L’ATELIER BY te hebben ontvangen, samen met de hieronder aangekruiste bijlagen en het ontwerp van franchiseovereenkomst (Bijlage 7), met toepassing van de artikelen X.26 tot X.30 van het Wetboek van economisch recht.</p>
<section data-si="deuxieme_personne=oui"><p>Ondergetekende, {{ civilite_2 }} {{ nom_2 }}, erkent heden hetzelfde Precontractueel informatiedocument nr. {{ dip_numero }}, dezelfde bijlagen en hetzelfde ontwerp van franchiseovereenkomst te hebben ontvangen, onder dezelfde voorwaarden; de hiernavolgende verklaringen gelden ook voor mij.</p></section>
<p>Het DIP en zijn bijlagen zullen mij eveneens via DocuSign worden toegestuurd, voor elektronische ondertekening, binnen drie (3) dagen na deze overhandiging.</p>
<p>Ik erken ervan op de hoogte te zijn gebracht dat de franchiseovereenkomst pas kan worden gesloten na het verstrijken van een termijn van eenendertig (31) dagen vanaf deze overhandiging (artikel X.27 van het Wetboek van economisch recht), en dat deze overhandiging noch de Franchisegever noch mijzelf verbindt om die overeenkomst te sluiten.</p>
<p class="dip-intro">Ontvangen bijlagen:</p>
<table>
<tr><td style="width:8mm">☐</td><td>Bijlage 0</td><td>Voorstelling van het project</td></tr>
<tr><td style="width:8mm">☐</td><td>Bijlage 1</td><td>Toegekend grondgebied (verzorgingsgebied)</td></tr>
<tr><td style="width:8mm">☐</td><td>Bijlage 2</td><td>Merkcertificaten</td></tr>
<tr><td style="width:8mm">☐</td><td>Bijlage 3</td><td>Algemene marktsituatie en ontwikkelingsperspectieven</td></tr>
<tr><td style="width:8mm">☐</td><td>Bijlage 4</td><td>Lokale marktsituatie en ontwikkelingsperspectieven</td></tr>
<tr><td style="width:8mm">☐</td><td>Bijlage 5</td><td>Jaarrekeningen van L’Atelier By</td></tr>
<tr><td style="width:8mm">☐</td><td>Bijlage 6</td><td>Lijst van de ondernemingen die tot het Netwerk behoren</td></tr>
<tr><td style="width:8mm">☐</td><td>Bijlage 7</td><td>Ontwerp van franchiseovereenkomst</td></tr>
<tr><td style="width:8mm">☐</td><td>Bijlage 8</td><td>Lijst van de inrichtings- en meubileringskosten</td></tr>
<tr><td style="width:8mm">☐</td><td>Bijlage 9</td><td>Opleidingsprogramma en te verwerven competenties</td></tr>
<tr><td style="width:8mm">☐</td><td>Bijlage 10</td><td>Kader voor de handelshuurovereenkomst en voorbeeld van huurovereenkomst</td></tr>
<tr><td style="width:8mm">☐</td><td>Bijlage 11</td><td>Indicatief budget over vijf jaar</td></tr>
<tr><td style="width:8mm">☐</td><td>Bijlage 12</td><td>Zoeken naar subsidies en overheidssteun</td></tr>
<tr><td style="width:8mm">☐</td><td>Bijlage 13</td><td>Deze ontvangstbevestiging</td></tr>
<tr><td style="width:8mm">☐</td><td>Bijlage 14</td><td>Gecertificeerde marktstudie, aan te vinken bij de ondertekening van de franchiseovereenkomst</td></tr>
<tr><td style="width:8mm">☐</td><td>Bijlage 15</td><td>Verklaring van eigen inbreng, aan te vinken bij de ondertekening van de franchiseovereenkomst</td></tr>
<tr><td style="width:8mm">☐</td><td>Bijlage 16</td><td>Model van boekhoudpraktijk, aan te vinken bij de ondertekening van de franchiseovereenkomst</td></tr>
<tr><td style="width:8mm">☐</td><td>Bijlage 17</td><td>Wat de instapvergoeding en de vergoedingen omvatten</td></tr>
<tr><td style="width:8mm">☐</td><td>Bijlage 18</td><td>Controlerooster van het Verkooppunt</td></tr>
</table>
<p>Opgemaakt te {{ lieu_remise }} op {{ date_signature_dip }}, in evenveel originele exemplaren als er partijen zijn, waarbij elke partij erkent haar exemplaar te hebben ontvangen.</p>
<table><thead><tr><td><strong>De Kandidaat</strong><br>“DIP nr. {{ dip_numero }} en bijlagen ontvangen”</td><td><strong>Voor de Franchisegever</strong></td></tr></thead><tr><td><br><br><br><br></td><td><br><br><br><br></td></tr></table>
<section data-si="deuxieme_personne=oui"><table><thead><tr><td><strong>De tweede Kandidaat</strong>, {{ nom_2 }}<br>“DIP nr. {{ dip_numero }} en bijlagen ontvangen”</td></tr></thead><tr><td><br><br><br><br></td></tr></table></section>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Kandidaat</th></tr><tr><td></td><td></td></tr></table></div>
NLHTML,
    ],
    'dip-annexe-17' => [
        'nom' => 'DIP · Bijlage 17 — Wat de instapvergoeding en de vergoedingen omvatten',
        'defauts' => ['redevance_marque' => '2 % (twee procent) van de maandelijkse Omzet van de Franchisenemer voor de betrokken maand', 'redevance_assistance' => '2 % (twee procent) van de maandelijkse Omzet van de Franchisenemer voor de betrokken maand', 'redevance_marketing' => '2,5 % (tweeënhalf procent) van de maandelijkse Omzet van de Franchisenemer voor de betrokken maand', 'redevance_caisse' => '350 € excl. btw (driehonderdvijftig euro exclusief btw) per maand', 'redevance_cashdro' => '150 € excl. btw (honderdvijftig euro exclusief btw) per maand', 'coach_tarif' => '350 € (driehonderdvijftig euro) per dag', 'bfr_conseille' => '15.000 € (vijftienduizend euro)', 'ligne_credit_conseillee' => '30.000 € (dertigduizend euro)'],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>BIJLAGE 17: WAT DE INSTAPVERGOEDING EN DE VERGOEDINGEN OMVATTEN</h1>
<p>Deze bijlage verduidelijkt, ter informatie, wat de instapvergoeding (forfaitaire initiële vergoeding, artikel 8.1 van de Overeenkomst) en de maandelijkse vergoedingen (artikel 8.2 van de Overeenkomst) dekken, wat zij niet dekken, en de financiële aandachtspunten van het project. Zij wijzigt de Overeenkomst niet: de verbintenissen van de Partijen zijn die van de Overeenkomst.</p>
<h2>1. De maandelijkse vergoedingen</h2>
<p class="dip-intro">De vergoedingen worden berekend op de maandelijkse Omzet van de Franchisenemer en betaald via bankdomiciliëring op de 15de van de maand die volgt op de betrokken maand:</p>
<table><thead><tr><td><strong>Vergoeding</strong></td><td><strong>Bedrag</strong></td><td><strong>Overeenkomst</strong></td><td><strong>Wat zij financiert</strong></td></tr></thead>
<tr><td>Merkvergoeding</td><td>{{ redevance_marque }}</td><td>8.2.1 en 26.2.1</td><td>Het gebruik van het Merk, het Uithangbord en de Knowhow.</td></tr>
<tr><td>Bijstandsvergoeding</td><td>{{ redevance_assistance }}</td><td>8.2.2 en 26.2.2</td><td>De permanente bijstand van de Franchisegever: bezoeken van de consultant, opvolging van de resultaten en voortgezette opleiding (punt 4 hieronder).</td></tr>
<tr><td>Marketingbijdrage</td><td>{{ redevance_marketing }}</td><td>8.2.3 en 26.2.3</td><td>De nationale reclame en communicatie van het Netwerk.</td></tr>
<tr><td>Kassasysteem, webshop en toebehoren</td><td>{{ redevance_caisse }}</td><td>8.2.4 en 26.2.4</td><td>Het kassasysteem, de webshop en hun toebehoren.</td></tr>
<tr><td>CashDro-muntautomaat (verplicht)</td><td>{{ redevance_cashdro }}</td><td>8.2.5 en 26.2.5</td><td>De CashDro-muntautomaat.</td></tr>
</table>
<h2>2. Wat de instapvergoeding en de vergoedingen omvatten</h2>
<ul>
<li>De exclusiviteit van het grondgebied zoals omschreven in de Overeenkomst (bijlage 1).</li>
<li>De technische basisopleiding.</li>
<li>De administratieve opleiding over de exploitatie van het Verkooppunt.</li>
<li style="color:#B42318">Het zoeken naar het pand en de architectenplannen van het Verkooppunt. [TE BEVESTIGEN: de Overeenkomst (artikel 5) voorziet in een beroep op de door de Franchisegever aangewezen architect; verduidelijken wie de erelonen draagt.]</li>
<li>De begeleiding bij de bank van de Franchisenemer om de lening en de leasingcontracten te verkrijgen.</li>
<li style="color:#B42318">De eerste lanceringsreclame van het Verkooppunt. [TE BEVESTIGEN: de Overeenkomst voorziet in een vergoeding voor lanceringscommunicatie die de Franchisenemer betaalt (artikelen 7.1 en 26.4.1, {{ com_lancement }}).]</li>
<li>Het toezicht op en de opvolging van de werf.</li>
<li style="color:#B42318">De marktstudie uitgevoerd door Geo Consulting. [TE BEVESTIGEN: het DIP vermeldt de marktstudie bij de erelonen van adviseurs ten laste van de Kandidaat (hoofdstuk II, II.A.8); verduidelijken over welke studie het gaat (voorafgaande marktstudie, bijlage 4, of gecertificeerde marktstudie, bijlage 14).]</li>
<li style="color:#B42318">De begeleiding van de Franchisenemer vóór de opening en tijdens de eerste zeven (7) openingsdagen. [TE BEVESTIGEN: de Overeenkomst (artikel 4.5) voorziet in een voltijdse openingsbegeleider gedurende de eerste zes (6) weken, inbegrepen in de forfaitaire initiële vergoeding (artikel 8.1).]</li>
</ul>
<h2>3. Wat zij niet omvatten</h2>
<ul>
<li>De verplaatsingen en het verblijf van de Franchisenemer tijdens de opleiding.</li>
<li style="color:#B42318">De begeleiding van de Franchisenemer van de vijfde (5de) tot de vijftiende (15de) openingsdag: een coach wordt sterk aangeraden, tegen een tarief van {{ coach_tarif }}. [TE BEVESTIGEN: in overeenstemming te brengen met punt 2 (eerste zeven dagen inbegrepen) en met artikel 4.5 van de Overeenkomst (zes weken).]</li>
<li>De lokale reclame, indien de Franchisenemer zijn openingscampagne wil versterken (lokale communicatie, artikel 7.2 van de Overeenkomst).</li>
<li>Het financieel plan, op te stellen door de Kandidaat met zijn fiscalist of accountant, op basis van het model van het Netwerk.</li>
</ul>
<h2>4. De voortgezette opleiding</h2>
<p>De initiële opleiding (artikel 4.1.1 van de Overeenkomst) omvat de basisopleidingen; zij is inbegrepen in de instapvergoeding (artikel 8.1). De voortgezette opleiding (artikel 4.1.2) is inbegrepen in de vergoedingen (artikel 26.3.2): zij valt onder de bijstandsvergoeding. Zij wordt verzorgd volgens het ontwikkelingsstadium van het Verkooppunt en de opleiding van de Franchisenemer; zij is doorlopend en aangepast aan zijn noden.</p>
<p class="dip-intro">Voorbeelden van opleidingen:</p>
<ul>
<li>Personeelsbeheer.</li>
<li>Conflictbeheer.</li>
<li>Hoe de juiste medewerker aanwerven.</li>
<li>Hoe prospecteren en een bestand van nieuwe klanten opbouwen.</li>
<li>Tijdsbeheer.</li>
<li>Suggestief verkopen.</li>
<li>Zijn budget opstellen.</li>
<li>Zijn resultaten interpreteren.</li>
<li>Een balans lezen en ernaar handelen.</li>
<li>Zijn thesaurie en liquiditeitsplan beheren.</li>
<li>Zijn uurroosters optimaliseren.</li>
<li>Gemotiveerd blijven.</li>
</ul>
<h2>5. Het businessplan en de investering</h2>
<p>Het businessplan dat de Franchisegever voorstelt, is een berekeningsbasis op grond van een typehuurprijs en van cijfers en uitgaven van de Verkooppunten van het Netwerk, die doorlopend worden bijgewerkt. Het is geen prognose en geen belofte van omzet (hoofdstuk II, II.A.9 van het DIP, en bijlage 11).</p>
<p class="dip-intro">De voorgestelde investering is een voorzichtige basis. Zij houdt geen rekening met de eigen elementen van het project, die vóór elke verbintenis moeten worden onderzocht:</p>
<ul>
<li>het gebouw: de onderhandeling over de huurprijzen vóór de ondertekening van de huurovereenkomst (huur vóór de opening, degressieve huur); een grondig onderzoek van de staat van het gebouw bij de plaatsbeschrijving en van de te voorziene inrichtingen; de verleende vergunningen en hun termijnen (bijlage 10);</li>
<li>de toegekende leasings, die de startinvestering verminderen.</li>
</ul>
<h2>6. De financiën: aanbevelingen van de Franchisegever</h2>
<ul>
<li>Een leasing onderhandelen voor zoveel mogelijk toestellen.</li>
<li>Een behoefte aan bedrijfskapitaal van {{ bfr_conseille }} voorzien.</li>
<li>Van bij de start een kredietlijn van {{ ligne_credit_conseillee }} onderhandelen.</li>
</ul>
<p>Deze bedragen zijn aanbevelingen; de Kandidaat moet ze met zijn bank en zijn accountant valideren.</p>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Kandidaat</th></tr><tr><td></td><td></td></tr></table></div>
NLHTML,
    ],
    'dip-annexe-18' => [
        'nom' => 'DIP · Bijlage 18 — Controlerooster van het verkooppunt',
        'defauts' => [],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>BIJLAGE 18: CONTROLEROOSTER VAN HET VERKOOPPUNT</h1>
<p>De Franchisegever vergewist zich van de naleving van het imago van het Merk, van de Knowhow en van het Operationeel Handboek door aangekondigde of onaangekondigde bezoeken en door de techniek van de mysterieklant (artikel 4.4.3 van de Overeenkomst). Het onderstaande rooster geeft het ritme dat binnen het Netwerk is voorzien.</p>
<h2>1. De controles</h2>
<table><thead><tr><td><strong>Controle</strong></td><td><strong>Ritme</strong></td><td><strong>Aangekondigd</strong></td><td><strong>Uitgevoerd door</strong></td><td><strong>Betreft met name</strong></td><td><strong>Spoor</strong></td></tr></thead>
<tr><td>Zelfcontrole</td><td>Elke dag</td><td>Niet van toepassing</td><td>De Franchisenemer en zijn team</td><td>Hygiëne en voedselveiligheid (temperaturen, traceerbaarheid, data), versheid en presentatie van de producten, netheid, kassa</td><td>Zelfcontrolefiches bewaard in het Verkooppunt en voorgelegd bij de bezoeken</td></tr>
<tr><td>Bezoek van de consultant</td><td>Eén keer per maand</td><td>Aangekondigd</td><td>De consultant van de Franchisegever</td><td>Resultaten, toepassing van de Knowhow, team, actieplan, noden aan voortgezette opleiding (bijlage 17)</td><td>Bezoekformulier (artikel 4.4.3)</td></tr>
<tr><td>Bezoek van het Merk</td><td>Eén keer per kwartaal</td><td>Aangekondigd of niet</td><td>De Franchisegever</td><td>Imago van het Merk, Architecturaal Charter en Grafisch Charter, assortiment, naleving van de Knowhow en van het Operationeel Handboek</td><td>Bezoekformulier (artikel 4.4.3)</td></tr>
<tr><td>Mysterieklant</td><td>Eén keer per kwartaal</td><td>Niet aangekondigd</td><td>Een door de Franchisegever gemachtigde derde</td><td>Klantervaring: onthaal, wachttijd, advies, producten, netheid, afrekening</td><td>Verslag meegedeeld aan de Franchisenemer</td></tr>
<tr><td>Verrassingsbezoek</td><td>Eén keer per semester</td><td>Niet aangekondigd</td><td>De Franchisegever of een gemachtigde derde</td><td>Controle van het hele Verkooppunt, in het bijzonder hygiëne en voedselveiligheid</td><td>Bezoekformulier (artikel 4.4.3)</td></tr>
</table>
<h2>2. Een typejaar</h2>
<table><thead><tr><td><strong>Controle</strong></td><td><strong>Aantal per jaar</strong></td></tr></thead>
<tr><td>Zelfcontrole</td><td>Elke openingsdag</td></tr>
<tr><td>Bezoek van de consultant</td><td>12</td></tr>
<tr><td>Bezoek van het Merk</td><td>4</td></tr>
<tr><td>Mysterieklant</td><td>4</td></tr>
<tr><td>Verrassingsbezoek</td><td>2</td></tr>
</table>
<h2>3. Opvolging van de controles</h2>
<ul>
<li>De Franchisenemer verleent de vertegenwoordiger van de Franchisegever of diens dienstverleners vrije toegang tot het Verkooppunt en al zijn onderdelen (artikel 4.4.3).</li>
<li>Elk bezoek geeft aanleiding tot een bezoekformulier dat door de Franchisenemer wordt ondertekend; hij kan zijn opmerkingen meedelen binnen tien (10) dagen na de Kennisgeving van het verslag (artikel 4.4.3).</li>
<li>De vastgestelde afwijkingen worden opgenomen in het actieplan dat bij de bezoeken van de consultant wordt opgevolgd.</li>
<li>De Franchisegever kan andere bezoeken uitvoeren onder de voorwaarden van artikel 4.4.3 van de Overeenkomst.</li>
<li>De controles van de overheid (FAVV, brandweer, sociale inspectie…) komen bovenop dit rooster en blijven de verantwoordelijkheid van de Franchisenemer.</li>
</ul>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Kandidaat</th></tr><tr><td></td><td></td></tr></table></div>
NLHTML,
    ],
    'guide-pre-ouverture' => [
        'nom' => 'Gids vóór de opening',
        'defauts' => [],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>GIDS VÓÓR DE OPENING</h1>
<p><strong>Franchisenemer:</strong> {{ nom }}<br><strong>Verkooppunt:</strong> {{ zone }}<br><strong>Datum:</strong> {{ date }}</p>
<p>Deze gids wordt na de ondertekening van de Franchiseovereenkomst aan de Franchisenemer overhandigd. Hij begeleidt hem bij de voorbereiding van de opening van zijn Verkooppunt: de stappen tussen de ondertekening en de opening, en daarna de opvolging ter plaatse en de commerciële acties van de lancering.</p>
<p>Deze gids is een begeleidingsdocument. Hij maakt geen deel uit van het Precontractueel informatiedocument (DIP) of van de Franchiseovereenkomst en wijzigt geen enkele van hun verbintenissen: bij een verschil heeft de Overeenkomst voorrang. De data, bedragen en simulaties erin zijn indicatief.</p>
<h2>Inhoud van de gids</h2>
<table><thead><tr><td><strong>Bijlage</strong></td><td><strong>Onderwerp</strong></td></tr></thead>
<tr><td>Bijlage 1</td><td>Retroplanning van de opening vanaf de ondertekening van de overeenkomst</td></tr>
<tr><td>Bijlage 2</td><td>Commerciële begeleiding bij de opening en getrouwheidsprogramma</td></tr>
</table>
<p>De werkelijke data worden opgevolgd in het aftelschema van de opening, dat via een eigen applicatie met de Franchisenemer wordt gedeeld.</p>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Franchisenemer</th></tr><tr><td></td><td></td></tr></table></div>
NLHTML,
    ],
    'guide-pre-ouverture-annexe-1' => [
        'nom' => 'Gids vóór de opening · Bijlage 1 — Retroplanning van de opening',
        'defauts' => ['delai_signature_ouverture' => 'vier (4) tot zes (6) maanden, afhankelijk van het pand, de werken en de vergunningen', 'acompte_droit_entree' => '50 % (vijftig procent)'],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>GIDS VÓÓR DE OPENING · BIJLAGE 1: RETROPLANNING VAN DE OPENING VANAF DE ONDERTEKENING VAN DE OVEREENKOMST</h1>
<p>Deze retroplanning geeft, ter indicatie, de opeenvolging van de stappen tussen de ondertekening van de Franchiseovereenkomst (O) en de opening van het Verkooppunt (D), en daarna de lanceringsperiode. De termijn tussen de ondertekening en de opening wordt geraamd op {{ delai_signature_ouverture }}. De werkelijke data worden met de Franchisegever vastgelegd in het aftelschema van de opening, dat bij de ondertekening van de Overeenkomst wordt aangemaakt en via een eigen applicatie met de Franchisenemer wordt gedeeld.</p>
<h2>1. Herinnering: vóór de ondertekening</h2>
<ul>
<li>Overhandiging van het DIP en zijn bijlagen; ontvangstbevestiging (bijlage 13 van het DIP).</li>
<li>Bedenktijd van ten minste één maand tussen de overhandiging van het DIP en de ondertekening van de Overeenkomst (artikel X.27 van het Wetboek van economisch recht).</li>
<li>Handelshuurovereenkomst conform het kader van het Netwerk (bijlage 10 van het DIP), gevalideerd door de Franchisegever: zij wordt bij de ondertekening bij de Overeenkomst gevoegd.</li>
</ul>
<h2>2. Van de ondertekening tot de opening</h2>
<table><thead><tr><td><strong>Wanneer</strong></td><td><strong>Stap</strong></td><td><strong>Wie</strong></td><td><strong>Verwijzing</strong></td></tr></thead>
<tr><td>O</td><td>Ondertekening van de Overeenkomst; betaling van het voorschot van {{ acompte_droit_entree }} van de instapvergoeding; ondertekende huurovereenkomst bij de Overeenkomst gevoegd; gecertificeerde marktstudie (bijlage 14 van de overeenkomst) en verklaring van persoonlijke inbreng (bijlage 15 van de overeenkomst)</td><td>Samen</td><td>Artikelen 25 en 26.1</td></tr>
<tr><td>O + 1 week</td><td>Aanmaak van het aftelschema van de opening en verzending van de toegang tot de applicatie; aanwijzing van de consultant</td><td>De Franchisegever</td><td></td></tr>
<tr><td>O tot D-120</td><td>Oprichting van de vennootschap indien zij in oprichting is; financiering: bank, leasings, kredietlijn en bedrijfskapitaal (bijlage 17 van het DIP); bankgarantie van {{ garantie_bancaire }}</td><td>De Franchisenemer, begeleid door de Franchisegever</td><td>Artikel 8.3.4, bijlage 17 van het DIP</td></tr>
<tr><td>D-120</td><td>Registratie van de handelshuurovereenkomst; plaatsbeschrijving bij intrede</td><td>Samen</td><td>Bijlage 10 van het DIP</td></tr>
<tr><td>D-90</td><td>Vergunningen: sociaal-economisch, stedenbouw, milieu</td><td>De Franchisenemer</td><td>Bijlage 10 van het DIP</td></tr>
<tr><td>D-90 tot D-60</td><td>Aanpassings- en uitvoeringsplannen; offertes; bestellingen met lange levertermijn (koelcel, keukenmeubilair)</td><td>Samen</td><td>Artikel 5, bijlage 8 van het DIP</td></tr>
<tr><td>D-60 tot D-15</td><td>Initiële opleiding van de Franchisenemer en van de Verantwoordelijke: theoretische opleiding van {{ formation_theorique }}, praktische opleiding van {{ formation_pratique }}</td><td>De Franchisegever</td><td>Artikel 4.1.1, bijlage 9 van het DIP</td></tr>
<tr><td>D-61 tot D-23</td><td>Werken: elektriciteit, schilderwerk en tegels, koelcel, keukenmeubilair, uithangbord, verlichting, kassa en betaalterminal; elke week een werfvergadering</td><td>De Franchisenemer; toezicht op de werf door de Franchisegever</td><td>Bijlage 8 van het DIP</td></tr>
<tr><td>D-55 tot D-15</td><td>Administratieve stappen: FAVV, RSZ-nummer, arbeidsovereenkomsten en arbeidsreglement, dienstverleningscontracten (afval, ongedierte, brandveiligheid)</td><td>De Franchisenemer</td><td></td></tr>
<tr><td>D-52 tot D-7</td><td>Aanwerving van het team, daarna opleiding van de medewerkers</td><td>Samen</td><td></td></tr>
<tr><td>D-30 tot D</td><td>Voorbereiding van de openingscommunicatie en van het getrouwheidsprogramma</td><td>Samen</td><td>Artikel 7.1, bijlage 2 van de gids</td></tr>
<tr><td>D-15 tot D-2</td><td>Test van alle toestellen; testdagen; controle van de conformiteit van het Verkooppunt; eindschoonmaak</td><td>Samen</td><td>Artikel 5</td></tr>
<tr><td>D</td><td>Opening van het Verkooppunt; openingsreceptie</td><td>Samen</td><td></td></tr>
</table>
<h2>3. Na de opening</h2>
<table><thead><tr><td><strong>Wanneer</strong></td><td><strong>Stap</strong></td><td><strong>Verwijzing</strong></td></tr></thead>
<tr><td>D tot D + 6 weken</td><td>Lanceringsperiode, met de openingsbegeleider</td><td>Artikel 4.5</td></tr>
<tr><td>D + 30 en D + 60 dagen</td><td>Evaluaties van het getrouwheidsprogramma</td><td>Bijlage 2 van de gids</td></tr>
<tr><td>Daarna</td><td>Ritme van de controles van het Verkooppunt en voortgezette opleiding</td><td>Bijlagen 17 en 18 van het DIP</td></tr>
</table>
<p>Deze planning is indicatief: de werkelijke termijnen hangen met name af van het pand, de werken, de vergunningen, de financiering en de leveranciers. Zij verbindt de Franchisegever niet tot een openingsdatum.</p>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Franchisenemer</th></tr><tr><td></td><td></td></tr></table></div>
NLHTML,
    ],
    'guide-pre-ouverture-annexe-2' => [
        'nom' => 'Gids vóór de opening · Bijlage 2 — Commerciële begeleiding en getrouwheid',
        'defauts' => [],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>GIDS VÓÓR DE OPENING · BIJLAGE 2: COMMERCIËLE BEGELEIDING BIJ DE OPENING EN GETROUWHEIDSPROGRAMMA</h1>
<p>Deze bijlage beschrijft de opvolging ter plaatse en de commerciële acties die bij de start van het Verkooppunt zijn voorzien, waaronder een ontdekkings- en getrouwheidsprogramma voor de eerste klanten. Zij maakt een onderscheid tussen wat in de Overeenkomst is voorzien, de nadere regels die nog moeten worden verduidelijkt (vermeld als [TE BEVESTIGEN]) en de simulatiehypothesen. Zij bevat geen enkele garantie van omzet, klantenbinding of rendabiliteit.</p>
<h2>1. Opvolging ter plaatse en startacties</h2>
<table><thead><tr><td><strong>Actie</strong></td><td><strong>Wat is voorzien</strong></td><td><strong>Bron</strong></td></tr></thead>
<tr><td>Openingsbegeleider</td><td>Aanwezigheid ter plaatse tijdens de lanceringsperiode, volgens de nadere regels van artikel 4.5 van de Overeenkomst.</td><td>Overeenkomst, artikel 4.5</td></tr>
<tr><td>Lanceringscommunicatie</td><td>Openingscampagne van het Verkooppunt.</td><td>Overeenkomst, artikelen 7.1 en 26.4.1</td></tr>
<tr><td>Lokale communicatie</td><td>Budget voor lokale communicatie van de Franchisenemer.</td><td>Overeenkomst, artikel 7.2</td></tr>
<tr><td>Bezoeken van de consultant</td><td>Aangekondigd maandelijks bezoek, opvolging van de resultaten en actieplan.</td><td>Bijlage 18 van het DIP</td></tr>
<tr><td>Getrouwheidsprogramma</td><td>Ontdekkingstraject in vier bezoeken, hieronder beschreven.</td><td>[TE BEVESTIGEN]: tot op heden niet in de Overeenkomst voorzien</td></tr>
</table>
<h2>2. Doel van het getrouwheidsprogramma</h2>
<p>Bij de opening van het Verkooppunt wil het Netwerk een ontdekkings- en getrouwheidstraject opzetten op basis van gepersonaliseerde vouchers. Het doel is meerdere bezoeken kort na elkaar aan te moedigen, de signatuurproducten te laten ontdekken en een gewoonte van bezoek te creëren.</p>
<p>De beoogde omvang is 300 nieuwe deelnemende klanten per Verkooppunt. Dat aantal is een campagnedoelstelling, en geen garantie van werving of klantenbinding.</p>
<p>Vier geslaagde ervaringen worden beschouwd als een commerciële doelstelling die de klantenbinding bevordert. Het vierde bezoek bewijst noch garandeert dat een klant een vaste klant wordt.</p>
<h2>3. Voorgesteld traject</h2>
<table><thead><tr><td><strong>Bezoek</strong></td><td><strong>Minimale aankoop betaald door de klant</strong></td><td><strong>Voordeel</strong></td></tr></thead>
<tr><td>Eerste bezoek</td><td>3 €</td><td>Overhandiging van de voucher die recht geeft op het geschenk van het tweede bezoek.</td></tr>
<tr><td>Tweede bezoek</td><td>3 €</td><td>Assortiment signatuurproducten met een publieke waarde van 10 € aangeboden, daarna overhandiging van de volgende voucher.</td></tr>
<tr><td>Derde bezoek</td><td>5 €</td><td>Assortiment signatuurproducten met een publieke waarde van 15 € aangeboden, daarna overhandiging van de volgende voucher.</td></tr>
<tr><td>Vierde bezoek</td><td>7 €</td><td>Een volledige taart naar keuze of een assortiment van vier kwarten taart met verschillende smaken, volgens de beschikbare voorraad.</td></tr>
</table>
<ul>
<li>De bedragen voor de consumenten zijn inclusief btw.</li>
<li>De minimale aankopen gelden exclusief de aangeboden producten.</li>
<li>De vouchers geven recht op producten; het zijn geen geldelijke kortingsbonnen.</li>
<li>De assortimenten worden samengesteld op basis van de werkelijke gebruikelijke prijzen en kunnen aan de voorkeuren van de klant worden aangepast.</li>
<li>Uitsluitend voor de simulaties worden de volledige taart of de vier kwarten taart gewaardeerd op 19,90 € inclusief btw.</li>
</ul>
<h2>4. Voorgestelde operationele nadere regels</h2>
<p class="dip-intro">De volgende nadere regels zijn parameters die vóór de lancering moeten worden bevestigd [TE BEVESTIGEN]:</p>
<ul>
<li>één traject per geïdentificeerde klant;</li>
<li>bezoeken op verschillende data;</li>
<li>elke voucher bruikbaar vanaf de dag na de uitgifte, gedurende zeven (7) dagen;</li>
<li>eenmalig gebruik per voucher;</li>
<li>duidelijk meegedeelde voorwaarden voor cumulatie;</li>
<li>traceerbaarheid van de uitgiften en het gebruik in het beheersinstrument van het Verkooppunt, voor zover dat instrument dit toelaat [TE BEVESTIGEN];</li>
<li>zichtbare informatie over de betrokken producten, hun beschikbaarheid en de voorwaarden van het aanbod.</li>
</ul>
<p class="dip-intro">Beoogde operationele taakverdeling:</p>
<table><thead><tr><td><strong>Het Netwerk</strong></td><td><strong>Het Verkooppunt</strong></td></tr></thead>
<tr><td>Ontwerp en instelling van de campagne: regels van het traject, vouchers, informatiedragers.</td><td>Onthaal van de klanten, voorstelling van de aanbiedingen, beschikbaarheid van de betrokken producten, validering van de vouchers.</td></tr>
</table>
<h2>5. Financiering en verantwoordelijkheden</h2>
<p>De werkhypothese is dat het productieatelier van het Netwerk (“de fabriek”) de aangeboden producten ten laste neemt. Die tenlasteneming moet vóór de lancering worden geformaliseerd.</p>
<table><thead><tr><td><strong>Element</strong></td><td><strong>Stand van zaken</strong></td></tr></thead>
<tr><td>Verantwoordelijke entiteit voor de tenlasteneming</td><td>[TE BEVESTIGEN]</td></tr>
<tr><td>In aanmerking komende producten</td><td>[TE BEVESTIGEN]</td></tr>
<tr><td>Plafond van de tenlasteneming</td><td>[TE BEVESTIGEN]</td></tr>
<tr><td>Duur van de campagne</td><td>[TE BEVESTIGEN]</td></tr>
<tr><td>Door de Franchisenemer voor te leggen bewijsstukken</td><td>[TE BEVESTIGEN]</td></tr>
<tr><td>Wijze van compensatie van de Franchisenemer (gratis levering van de producten of uitgifte van creditnota’s)</td><td>[TE BEVESTIGEN]</td></tr>
</table>
<p>Voor 300 klanten die alle geschenken gebruiken, zou de totale publieke waarde ervan bedragen: 300 × (10 € + 15 € + 19,90 €) = 13 470 € inclusief btw. Het gaat om de publieke waarde van de aangeboden producten, en niet om een bedrag dat aan de Franchisenemer wordt betaald.</p>
<table><thead><tr><td><strong>Andere kosten van de campagne</strong></td><td><strong>Tenlasteneming</strong></td></tr></thead>
<tr><td>Reclamedragers</td><td>[TE BEVESTIGEN]</td></tr>
<tr><td>Lokale verspreiding</td><td>[TE BEVESTIGEN]</td></tr>
<tr><td>Verpakkingen</td><td>[TE BEVESTIGEN]</td></tr>
<tr><td>Logistiek</td><td>[TE BEVESTIGEN]</td></tr>
<tr><td>Werk in de winkel</td><td>[TE BEVESTIGEN]</td></tr>
</table>
<p>Er wordt geen enkele kosteloosheid toegestaan buiten wat schriftelijk zal worden bevestigd.</p>
<h2>6. Illustratie van het commerciële potentieel</h2>
<p class="dip-intro">De volgende simulatie berust op de hypothesen:</p>
<ul>
<li>twee bezoeken per week per klant die een vaste klant is geworden;</li>
<li>een gemiddeld ticket van 12,50 € inclusief btw;</li>
<li>een gemiddelde maand berekend op 52 weken gedeeld door 12.</li>
</ul>
<p>Een vaste klant vertegenwoordigt dus 2 × 12,50 € × 52 ÷ 12 = 108,33 € inclusief btw gemiddelde maandelijkse omzet.</p>
<table><thead><tr><td><strong>Vaste klanten geworden onder de 300 deelnemers</strong></td><td><strong>Theoretische maandelijkse omzet incl. btw</strong></td></tr></thead>
<tr><td>75 klanten (25 %)</td><td>8 125 €</td></tr>
<tr><td>150 klanten (50 %)</td><td>16 250 €</td></tr>
<tr><td>225 klanten (75 %)</td><td>24 375 €</td></tr>
<tr><td>300 klanten (100 %)</td><td>32 500 €</td></tr>
</table>
<p>Deze percentages zijn illustratieve scenario’s, en geen waargenomen conversiepercentages. Het scenario van 300 vaste klanten vertegenwoordigt 390 000 € inclusief btw over twaalf volledige maanden bezoek aan dit ritme; het is niet de omzet die in het eerste openingsjaar wordt verwacht.</p>
<p>Deze bedragen zijn omzet, vóór elke kost. Zij zijn alleen bijkomend als de aankopen werkelijk bijkomend zijn. Zij hangen met name af van de conversie, het behoud van het bezoek, het werkelijke winkelmandje, de seizoensgebondenheid en de lokale context. Zij vormen noch een prognose noch een belofte van omzet (hoofdstuk II, II.A.9 van het DIP).</p>
<h2>7. Opvolging en klantenreviews</h2>
<ul>
<li>De opvolging betreft de inschrijvingen, de overgang van het ene bezoek naar het volgende, de gebruikte vouchers, de kosten van de geschenken en de reacties van de deelnemers 30 en 60 dagen na het einde van het traject.</li>
<li>Na het vierde bezoek kan aan de deelnemers een verzoek om een oprechte Google-review worden gericht volgens een objectieve regel, zonder selectie op basis van hun tevredenheid.</li>
<li>Geen enkel geschenk hangt af van het plaatsen van een review of van de score ervan. Er wordt geen aantal of score van reviews beloofd.</li>
</ul>
<h2 style="color:#B42318">8. Te bevestigen vóór de overhandiging van deze gids</h2>
<ul style="color:#B42318">
<li>De parameters van het traject (punt 4) en het instrument dat de traceerbaarheid ervan verzekert.</li>
<li>De entiteit die de aangeboden producten ten laste neemt, het plafond, de duur, de bewijsstukken en de wijze van compensatie (gratis levering of creditnota’s).</li>
<li>De tenlasteneming van de reclamedragers, de lokale verspreiding, de verpakkingen, de logistiek en het werk in de winkel.</li>
<li>Het verband van het programma met de Overeenkomst: het staat er tot op heden niet in; zeggen of het een verbintenis van de Franchisegever, een aanhangsel of een louter voorstel is.</li>
<li>De conformiteit van het programma met het consumentenrecht (informatie over gezamenlijke aanbiedingen en de voorwaarden) en met de AVG (identificatie van de klanten, bewaartermijn), juridisch te laten valideren.</li>
</ul>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Franchisenemer</th></tr><tr><td></td><td></td></tr></table></div>
NLHTML,
    ],
    'guide-formations-competences' => [
        'nom' => 'Gids voor opleidingen en competenties',
        'defauts' => ['formateur_1' => '……………………', 'formateur_2' => '……………………', 'formateur_3' => '……………………', 'formateur_4' => '……………………', 'formateur_5' => '……………………', 'formateur_6' => '……………………', 'formateur_7' => '……………………', 'formateur_8' => '……………………', 'formateur_9' => '……………………', 'formateur_10' => '……………………'],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<h1>GIDS VOOR OPLEIDINGEN EN COMPETENTIES</h1>
<p><strong>Franchisenemer:</strong> {{ nom }}<br><strong>Verkooppunt:</strong> {{ zone }}<br><strong>Datum:</strong> {{ date }}</p>
<p>Deze gids beschrijft in detail het opleidingsprogramma bepaald in artikel 4.1.1 van de Franchiseovereenkomst en beschreven in bijlage 9 van het Precontractueel informatiedocument (DIP): de modules van de initiële opleiding, wie wat opleidt en wanneer, wat inbegrepen is in de instapvergoeding en in de vergoedingen, de catalogus van de opleidingen van het netwerk, de te verwerven competenties en de opleidingsplannen per profiel. Hij wordt vóór het begin van de opleiding aan de Franchisenemer overhandigd.</p>
<p>Deze gids is een begeleidingsdocument dat door de Franchisegever wordt bijgehouden op basis van zijn opleidingsreferentiekader (versie 25). Hij wijzigt geen enkele verbintenis van de Overeenkomst: bij een verschil heeft de Overeenkomst voorrang.</p>
<h2>Opvolgingstabel van de opleiding</h2>
<p>De opleiding is opgebouwd uit tien blokken, elk toevertrouwd aan een opleider. Aan het einde van een blok bevestigt de opleider de verworven competenties en ondertekent hij samen met de Franchisenemer het validatieformulier van het blok (§ 8), op papier of in de opleidingsapp (link en QR-code bezorgd door de Franchisegever).</p>
<table><thead><tr><td><strong>Blok</strong></td><td><strong>Opleidingen</strong></td><td><strong>Opleider</strong></td><td><strong>Te valideren punten</strong></td><td><strong>Gevalideerd op</strong></td></tr></thead>
<tr><td><strong>1.</strong> Het netwerk en de franchise</td><td>FO-31, FO-32, FO-35</td><td>{{ formateur_1 }}<br><span style="color:#86868B">Franchisegever</span></td><td>3</td><td>……………</td></tr>
<tr><td><strong>2.</strong> Vestigingsplaats en openingsstrategie</td><td>FO-33, FO-38</td><td>{{ formateur_2 }}<br><span style="color:#86868B">Ontwikkelingsconsultant</span></td><td>2</td><td>……………</td></tr>
<tr><td><strong>3.</strong> Businessplan en financiële sturing</td><td>FO-34</td><td>{{ formateur_3 }}<br><span style="color:#86868B">Financieel consultant</span></td><td>2</td><td>……………</td></tr>
<tr><td><strong>4.</strong> Digitale tools</td><td>FO-36</td><td>{{ formateur_4 }}<br><span style="color:#86868B">Digitaal consultant</span></td><td>1</td><td>……………</td></tr>
<tr><td><strong>5.</strong> Rekrutering en onthaal</td><td>FO-29, FO-30</td><td>{{ formateur_5 }}<br><span style="color:#86868B">HR-consultant</span></td><td>2</td><td>……………</td></tr>
<tr><td><strong>6.</strong> Hygiëne, veiligheid, allergenen</td><td>FO-02, FO-16</td><td>{{ formateur_6 }}<br><span style="color:#86868B">Kwaliteitsverantwoordelijke</span></td><td>4</td><td>……………</td></tr>
<tr><td><strong>7.</strong> Technische productie</td><td>FO-03, FO-07, FO-08, FO-09, FO-12, modules van § 2</td><td>{{ formateur_7 }}<br><span style="color:#86868B">Vakopleider</span></td><td>9</td><td>……………</td></tr>
<tr><td><strong>8.</strong> Verkoop, kassa, etalage</td><td>FO-01, FO-14, FO-20</td><td>{{ formateur_8 }}<br><span style="color:#86868B">Businesscoach</span></td><td>8</td><td>……………</td></tr>
<tr><td><strong>9.</strong> Praktijkstage</td><td>FO-37</td><td>{{ formateur_9 }}<br><span style="color:#86868B">Opleidingswinkel van het netwerk</span></td><td>1</td><td>……………</td></tr>
<tr><td><strong>10.</strong> Opstart van de winkel</td><td>FO-24, FO-27</td><td>{{ formateur_10 }}<br><span style="color:#86868B">Openingsbegeleider (artikel 4.5 van de Overeenkomst)</span></td><td>3</td><td>……………</td></tr>
</table>
<h2>1. Organisatie van de initiële opleiding</h2>
<ul>
<li>een theoretische opleiding van {{ formation_theorique }};</li>
<li>een praktische opleiding van {{ formation_pratique }} in een Verkooppunt L’ATELIER BY dat door de Franchisegever wordt aangewezen.</li>
</ul>
<p>Elke module en elke competentie worden gevalideerd door de opleider, de kwaliteitsconsultant en de Franchisegever.</p>
<h2>2. Opleidingsmodules</h2>
<table><thead><tr><td><strong>Domein</strong></td><td><strong>Module</strong></td><td><strong>Inhoud</strong></td><td><strong>Indicatieve duur</strong></td></tr></thead>
<tr><td>Bakkerij</td><td>Viennoiserie doreren</td><td>De viennoiserie doreren zonder te hard op het deeg te drukken.</td><td>1 u</td></tr>
<tr><td>Bakkerij</td><td>Bakken van cakes</td><td>Zacht en gelijkmatig bakken (oven voorverwarmd op 160-170 °C) zodat de cake niet uitdroogt.</td><td>2 u</td></tr>
<tr><td>Bakkerij</td><td>Bakken van cookies</td><td>De cookies vormen en 10 tot 12 minuten bakken op 170-180 °C voor zachte cookies.</td><td>2 u</td></tr>
<tr><td>Bakkerij</td><td>Bakken van sandwiches en brioches</td><td>Oven voorverwarmen op 170-180 °C (hetelucht), baktijd volgens het product.</td><td>36 u</td></tr>
<tr><td>Bakkerij</td><td>Bakken van viennoiserie</td><td>Oven voorverwarmen op 170-180 °C (hetelucht), baktijd volgens het type viennoiserie.</td><td>36 u</td></tr>
<tr><td>Bakkerij</td><td>Brood en kleine bakkerijproducten</td><td>Brood en kleine bakkerijproducten bakken en presenteren volgens de technische fiches van de franchise.</td><td>2 u</td></tr>
<tr><td>Beheer</td><td>Functionele organisatie</td><td>Mise en place, lezen van de productielijsten.</td><td>6 u</td></tr>
<tr><td>Patisserie</td><td>Flanbeslag</td><td>Een evenwichtig mengsel van eieren, suiker, melk en room bereiden voor een smeuïge flan met de juiste textuur na het bakken.</td><td>4 u</td></tr>
<tr><td>Patisserie</td><td>Soezen, eclairs, chouquettes</td><td>Soezendeeg, eclairs en chouquettes maken volgens de technische fiches.</td><td>5 u</td></tr>
<tr><td>Patisserie</td><td>Bakken van fruittaarten</td><td>Gelijkmatig bakken (oven voorverwarmd op 180 °C) gedurende 30 tot 40 minuten, afhankelijk van het fruit en de vulling.</td><td>6 u</td></tr>
<tr><td>Patisserie</td><td>Bakken van rauwe taarten</td><td>Taarten bereid met een deegbodem en gevuld voordat ze in de oven gaan.</td><td>2 u</td></tr>
<tr><td>Patisserie</td><td>Spuiten met de spuitzak</td><td>De bereidingen nauwkeurig opspuiten met de spuitzak voor een esthetisch resultaat.</td><td>2 u</td></tr>
<tr><td>Patisserie</td><td>Ganache</td><td>Een ganache voor de desserts maken volgens het recept.</td><td>2 u</td></tr>
<tr><td>Patisserie</td><td>Verjaardagstaarten</td><td>Verjaardagstaarten maken en decoreren volgens de technische fiches.</td><td>2 u</td></tr>
<tr><td>Patisserie</td><td>Een taart glaceren (nappage)</td><td>De taarten zorgvuldig glaceren zonder het fruit te beschadigen.</td><td>1 u</td></tr>
<tr><td>Patisserie</td><td>Fruitcroûtes</td><td>De fruitcroûtes bereiden met naleving van het recept.</td><td>4 u</td></tr>
<tr><td>Patisserie</td><td>Taarten met vers fruit</td><td>Aardbeien, tutti frutti, bananen, frambozen.</td><td>4 u</td></tr>
<tr><td>Patisserie</td><td>Tartissière</td><td>Afwerking.</td><td>4 u</td></tr>
<tr><td>Recept &amp; samenstelling</td><td>Traiteursamenstelling</td><td>De bereidingsstappen van de traiteursamenstellingen volgen volgens het recept.</td><td>40 u</td></tr>
<tr><td>Recept &amp; samenstelling</td><td>Crème mousseline</td><td>Technieken om voor elk type crème de gewenste textuur te verkrijgen.</td><td>1 u</td></tr>
<tr><td>Recept &amp; samenstelling</td><td>Banketbakkersroom (crème pâtissière)</td><td>Het koken en het indikken beheersen om een gladde room zonder klonters te verkrijgen.</td><td>1 u</td></tr>
<tr><td>Traiteur</td><td>Lasagne en cannelloni</td><td>De bechamelsaus bereiden, deeg en vulling laag per laag opbouwen, 30 tot 40 minuten bakken in de oven op 180 °C.</td><td>4 u</td></tr>
<tr><td>Traiteur</td><td>Bakken van quiches</td><td>25 tot 35 minuten bakken op 180 °C, tot het deeg goudbruin en de vulling gaar is.</td><td>1 u</td></tr>
<tr><td>Traiteur</td><td>Poké</td><td>De pokés bereiden volgens het recept.</td><td>4 u</td></tr>
<tr><td>Traiteur</td><td>Koude salades</td><td>De koude salades bereiden met naleving van het recept van de franchise.</td><td>12 u</td></tr>
<tr><td></td><td><strong>Totaal</strong></td><td></td><td><strong>184 u</strong></td></tr></table>
<h2>3. Wie leidt wat op, en wanneer</h2>
<p>De codes verwijzen naar de catalogus van de opleidingen (§ 4).</p>
<table><thead><tr><td><strong>Wanneer</strong></td><td><strong>Opleiding</strong></td><td><strong>Wie leidt op</strong></td><td><strong>Inbegrepen in</strong></td></tr></thead>
<tr><td rowspan="9"><strong>Vóór de opening</strong></td><td>Identiteit, franchisemodel, Operationeel handboek (FO-31, FO-32, FO-35)</td><td>Franchisegever</td><td>Instapvergoeding</td></tr>
<tr><td>Vestigingsplaats, openingsstrategie vanaf D-90 (FO-33, FO-38)</td><td>Ontwikkelingsconsultant</td><td>Instapvergoeding</td></tr>
<tr><td>Businessplan en financiële afronding (FO-34)</td><td>Financieel consultant</td><td>Instapvergoeding (het financieel plan wordt opgesteld met uw fiscalist, niet inbegrepen)</td></tr>
<tr><td>Digitale tools: kassa, TF Buddy (FO-36)</td><td>Digitaal consultant</td><td>Instapvergoeding</td></tr>
<tr><td>Rekrutering, onthaal van nieuwe medewerkers (FO-29, FO-30)</td><td>HR-consultant</td><td>Instapvergoeding</td></tr>
<tr><td>Hygiëne, HACCP, allergenen (FO-02, FO-16)</td><td>Kwaliteitsverantwoordelijke</td><td>Instapvergoeding</td></tr>
<tr><td>Technische productie (FO-03, FO-07 tot FO-09, FO-12 en de modules van § 2)</td><td>Vakopleider</td><td>Instapvergoeding</td></tr>
<tr><td>Verkoop, kassa, etalage (FO-01, FO-14, FO-20)</td><td>Businesscoach</td><td>Instapvergoeding</td></tr>
<tr><td>Praktijkstage (FO-37)</td><td>Opleidingswinkel van het netwerk</td><td>Instapvergoeding</td></tr>
<tr><td rowspan="1"><strong>Opening</strong></td><td>Opstart: planning, breuk en onverkochte producten (FO-24, FO-27)</td><td>Openingsbegeleider (artikel 4.5 van de Overeenkomst)</td><td>Instapvergoeding</td></tr>
<tr><td rowspan="1"><strong>Team</strong></td><td>Verkopers, operatoren, afdelingshoofden (opleidingsplannen van § 6)</td><td>De franchisenemer of zijn verantwoordelijke, met het materiaal van het netwerk; controle door de businesscoach</td><td>Materiaal inbegrepen</td></tr>
<tr><td rowspan="6"><strong>Permanente opleiding</strong></td><td>Personeelsbeheer, conflicten (FO-06, FO-18)</td><td>Businesscoach</td><td rowspan="6">Bijstandsvergoeding (permanente opleiding, artikel 8.2.2 van de Overeenkomst)</td></tr>
<tr><td>De juiste medewerker aanwerven (FO-29)</td><td>HR-consultant</td></tr>
<tr><td>Prospecteren, een klantenbestand opbouwen (FO-43, FO-45)</td><td>Marketingconsultant</td></tr>
<tr><td>Suggestieve verkoop (FO-13, FO-19)</td><td>Businesscoach</td></tr>
<tr><td>Uurroosters (FO-24), tijdsbeheer, motivatie (opleiding nog op te zetten)</td><td>Businesscoach, enkel indien nodig</td></tr>
<tr><td>Budget, resultaten, balans, thesaurie (FO-05, FO-41)</td><td>Financieel consultant <span style="color:#B42318">[TE BEVESTIGEN]</span></td></tr>
</table>
<h2>4. Catalogus van de opleidingen van het netwerk</h2>
<p>Het netwerk biedt 53 opleidingen aan. Elke opleiding wordt gegeven door de vermelde persoon en gevalideerd door een evaluatie die in TF Buddy wordt geregistreerd.</p>
<h3>Initiële opleiding van de franchisenemer</h3>
<table><thead><tr><td><strong>Code</strong></td><td><strong>Opleiding</strong></td><td><strong>Domein</strong></td><td><strong>Frequentie</strong></td><td><strong>Gegeven door</strong></td></tr></thead>
<tr><td>FO-31</td><td>Identiteit en DNA van L’Atelier By</td><td>Beheer</td><td>Eenmalig</td><td>Franchisegever</td></tr>
<tr><td>FO-32</td><td>Franchisemodel en contractueel kader</td><td>Beheer</td><td>Eenmalig</td><td>Franchisegever</td></tr>
<tr><td>FO-33</td><td>Marktstudie en vestigingsplaats</td><td>Beheer</td><td>Eenmalig</td><td>Ontwikkelingsconsultant</td></tr>
<tr><td>FO-34</td><td>Financiële afronding en businessplan</td><td>Beheer</td><td>Eenmalig</td><td>Financieel consultant</td></tr>
<tr><td>FO-35</td><td>Operationeel handboek: volledige lezing en praktijkgevallen</td><td>Beheer</td><td>Eenmalig</td><td>Franchisegever</td></tr>
<tr><td>FO-36</td><td>Digitale tools: TF Buddy en IT-omgeving</td><td>Beheer</td><td>Eenmalig</td><td>Digitaal consultant</td></tr>
<tr><td>FO-37</td><td>Praktijkstage in een opleidingswinkel (4 tot 6 weken)</td><td>Verkoop · Productie</td><td>Eenmalig</td><td>Opleidingswinkel van het netwerk</td></tr>
<tr><td>FO-38</td><td>Openingsstrategie, van D-90 tot D</td><td>Beheer</td><td>Eenmalig</td><td>Ontwikkelingsconsultant</td></tr>
</table>
<h3>Productie en recepten</h3>
<table><thead><tr><td><strong>Code</strong></td><td><strong>Opleiding</strong></td><td><strong>Domein</strong></td><td><strong>Frequentie</strong></td><td><strong>Gegeven door</strong></td></tr></thead>
<tr><td>FO-03</td><td>Productie en signatuurrecepten</td><td>Bakkerij · Patisserie · Traiteur</td><td>Halfjaarlijks</td><td>Vakopleider</td></tr>
<tr><td>FO-07</td><td>Technische bakkerij</td><td>Bakkerij · Patisserie</td><td>Jaarlijks</td><td>Vakopleider</td></tr>
<tr><td>FO-08</td><td>Technische patisserie</td><td>Patisserie</td><td>Jaarlijks</td><td>Vakopleider</td></tr>
<tr><td>FO-09</td><td>Viennoiserie en bladerdeeg</td><td>Bakkerij · Patisserie</td><td>Jaarlijks</td><td>Vakopleider</td></tr>
<tr><td>FO-11</td><td>Barista en warme dranken</td><td>Verkoop</td><td>Halfjaarlijks</td><td>Vakopleider</td></tr>
</table>
<h3>Activiteiten van het verkooppunt</h3>
<table><thead><tr><td><strong>Code</strong></td><td><strong>Opleiding</strong></td><td><strong>Domein</strong></td><td><strong>Frequentie</strong></td><td><strong>Gegeven door</strong></td></tr></thead>
<tr><td>FO-10</td><td>Traiteur: koude en warme bereidingen</td><td>Operationeel</td><td>Jaarlijks</td><td>Businesscoach</td></tr>
<tr><td>FO-46</td><td>Click &amp; Collect en levering: voorbereiding en overhandiging</td><td>Operationeel</td><td>Jaarlijks</td><td>Businesscoach</td></tr>
<tr><td>FO-47</td><td>Webshop: beheer van catalogus en onlinevoorraad</td><td>Beheer</td><td>Jaarlijks</td><td>Businesscoach</td></tr>
<tr><td>FO-51</td><td>Broodjeszaak: brood, beleg en formules</td><td>Operationeel</td><td>Jaarlijks</td><td>Businesscoach</td></tr>
<tr><td>FO-52</td><td>Salades en bowls: signatuurcomposities</td><td>Operationeel</td><td>Jaarlijks</td><td>Businesscoach</td></tr>
<tr><td>FO-53</td><td>Kaastoonbank: selectie, bewaring en advies</td><td>Operationeel</td><td>Jaarlijks</td><td>Businesscoach</td></tr>
</table>
<h3>Verkoop en organisatie</h3>
<table><thead><tr><td><strong>Code</strong></td><td><strong>Opleiding</strong></td><td><strong>Domein</strong></td><td><strong>Frequentie</strong></td><td><strong>Gegeven door</strong></td></tr></thead>
<tr><td>FO-01</td><td>Opleiding verkoper (initieel en bijscholing)</td><td>Verkoop</td><td>Halfjaarlijks</td><td>Businesscoach</td></tr>
<tr><td>FO-04</td><td>Merchandising en klantbeleving</td><td>Verkoop</td><td>Jaarlijks</td><td>Businesscoach</td></tr>
<tr><td>FO-05</td><td>Commerciële sturing (franchisenemer, verantwoordelijke)</td><td>Beheer</td><td>Jaarlijks</td><td>Businesscoach</td></tr>
<tr><td>FO-12</td><td>Bakken en ovenbeheer</td><td>Bakkerij · Patisserie</td><td>Jaarlijks</td><td>Vakopleider</td></tr>
<tr><td>FO-13</td><td>Verdiepte adviesverkoop</td><td>Verkoop</td><td>Halfjaarlijks</td><td>Businesscoach</td></tr>
<tr><td>FO-14</td><td>Afrekenen en kassabeheer</td><td>Verkoop</td><td>Halfjaarlijks</td><td>Businesscoach</td></tr>
<tr><td>FO-15</td><td>Premium klantenservice</td><td>Verkoop</td><td>Jaarlijks</td><td>Businesscoach</td></tr>
<tr><td>FO-17</td><td>Meertalig onthaal (FR, NL, EN)</td><td>Verkoop</td><td>Jaarlijks</td><td>Businesscoach</td></tr>
<tr><td>FO-18</td><td>Omgaan met conflicten met klanten</td><td>Verkoop</td><td>Jaarlijks</td><td>Businesscoach</td></tr>
<tr><td>FO-19</td><td>Bijverkoop en kruisverkoop</td><td>Verkoop</td><td>Halfjaarlijks</td><td>Businesscoach</td></tr>
<tr><td>FO-20</td><td>Etalage en visuele merchandising</td><td>Verkoop</td><td>Driemaandelijks</td><td>Businesscoach</td></tr>
<tr><td>FO-24</td><td>Planning en roosterbeheer</td><td>Beheer</td><td>Jaarlijks</td><td>Businesscoach</td></tr>
<tr><td>FO-25</td><td>Inventaris en voorraadbeheer</td><td>Beheer</td><td>Jaarlijks</td><td>Businesscoach</td></tr>
<tr><td>FO-26</td><td>Ontvangst van goederen en ProdAtelier</td><td>Beheer</td><td>Jaarlijks</td><td>Kwaliteitsverantwoordelijke</td></tr>
<tr><td>FO-27</td><td>Beheer van breuk en onverkochte producten</td><td>Beheer</td><td>Jaarlijks</td><td>Businesscoach</td></tr>
</table>
<h3>Hygiëne, veiligheid en conformiteit</h3>
<table><thead><tr><td><strong>Code</strong></td><td><strong>Opleiding</strong></td><td><strong>Domein</strong></td><td><strong>Frequentie</strong></td><td><strong>Gegeven door</strong></td></tr></thead>
<tr><td>FO-02</td><td>Hygiëne en HACCP (jaarlijks verplicht)</td><td>Bakkerij · Patisserie · Traiteur · Verkoop</td><td>Jaarlijks</td><td>Kwaliteitsverantwoordelijke</td></tr>
<tr><td>FO-16</td><td>Allergenen en FIC-regelgeving</td><td>Verkoop · Productie</td><td>Jaarlijks</td><td>Kwaliteitsverantwoordelijke</td></tr>
<tr><td>FO-44</td><td>Geavanceerde voedingsregelgeving</td><td>Verkoop · Productie</td><td>Jaarlijks</td><td>Kwaliteitsverantwoordelijke</td></tr>
</table>
<h3>Leidinggeven</h3>
<table><thead><tr><td><strong>Code</strong></td><td><strong>Opleiding</strong></td><td><strong>Domein</strong></td><td><strong>Frequentie</strong></td><td><strong>Gegeven door</strong></td></tr></thead>
<tr><td>FO-21</td><td>Afdelingshoofd verkoop</td><td>Verkoop</td><td>Jaarlijks</td><td>Businesscoach</td></tr>
<tr><td>FO-22</td><td>Afdelingshoofd bakkerij-patisserie</td><td>Bakkerij · Patisserie</td><td>Jaarlijks</td><td>Vakopleider</td></tr>
<tr><td>FO-23</td><td>Afdelingshoofd traiteur</td><td>Traiteur</td><td>Jaarlijks</td><td>Vakopleider</td></tr>
<tr><td>FO-28</td><td>Adjunct-manager</td><td>Verkoop · Productie</td><td>Jaarlijks</td><td>Businesscoach</td></tr>
</table>
<h3>Personeelsbeleid</h3>
<table><thead><tr><td><strong>Code</strong></td><td><strong>Opleiding</strong></td><td><strong>Domein</strong></td><td><strong>Frequentie</strong></td><td><strong>Gegeven door</strong></td></tr></thead>
<tr><td>FO-29</td><td>Rekrutering en sourcing</td><td>Beheer</td><td>Jaarlijks</td><td>HR-consultant</td></tr>
<tr><td>FO-30</td><td>Onthaal van een nieuwe medewerker</td><td>Beheer</td><td>Jaarlijks</td><td>HR-consultant</td></tr>
</table>
<h3>Uitwisseling tussen franchisenemers</h3>
<table><thead><tr><td><strong>Code</strong></td><td><strong>Opleiding</strong></td><td><strong>Domein</strong></td><td><strong>Frequentie</strong></td><td><strong>Gegeven door</strong></td></tr></thead>
<tr><td>FO-06</td><td>Teamleiding en HR (franchisenemer, verantwoordelijke)</td><td>Beheer</td><td>Jaarlijks</td><td>Businesscoach</td></tr>
<tr><td>FO-48</td><td>Omnichannel onlineverkoop: strategie en sturing</td><td>Strategisch</td><td>Jaarlijks</td><td>Businesscoach</td></tr>
</table>
<h3>Permanente opleiding</h3>
<table><thead><tr><td><strong>Code</strong></td><td><strong>Opleiding</strong></td><td><strong>Domein</strong></td><td><strong>Frequentie</strong></td><td><strong>Gegeven door</strong></td></tr></thead>
<tr><td>FO-39</td><td>Jaarlijkse vakmasterclass</td><td>Bakkerij · Patisserie · Traiteur</td><td>Jaarlijks</td><td>Vakopleider</td></tr>
<tr><td>FO-40</td><td>Concurrentieanalyse en vergelijking met het netwerk</td><td>Beheer</td><td>Jaarlijks</td><td>Businesscoach</td></tr>
<tr><td>FO-41</td><td>Geavanceerd financieel beheer</td><td>Beheer</td><td>Jaarlijks</td><td>Financieel consultant</td></tr>
<tr><td>FO-42</td><td>Groei naar meerdere winkels</td><td>Beheer</td><td>Eenmalig</td><td>Franchisegever</td></tr>
<tr><td>FO-43</td><td>Lokale communicatie en sociale media</td><td>Beheer</td><td>Jaarlijks</td><td>Marketingconsultant</td></tr>
<tr><td>FO-45</td><td>Commerciële animatie en seizoenen</td><td>Verkoop</td><td>Jaarlijks</td><td>Businesscoach</td></tr>
</table>
<h3>Sturing van meerdere winkels</h3>
<table><thead><tr><td><strong>Code</strong></td><td><strong>Opleiding</strong></td><td><strong>Domein</strong></td><td><strong>Frequentie</strong></td><td><strong>Gegeven door</strong></td></tr></thead>
<tr><td>FO-49</td><td>Uitbater van meerdere winkels: bestuur en sturing</td><td>Strategisch</td><td>Jaarlijks</td><td>Directie van de Franchisegever</td></tr>
<tr><td>FO-50</td><td>Geconsolideerde rapportering en arbitrage tussen winkels</td><td>Strategisch</td><td>Jaarlijks</td><td>Directie van de Franchisegever</td></tr>
</table>
<h2>5. Te verwerven competenties</h2>
<p>56 competenties, verdeeld over 15 families; elke competentie wordt aangeleerd in de vermelde opleiding (§ 4).</p>
<h3>Verkoop</h3>
<table><thead><tr><td><strong>Competentie</strong></td><td><strong>Beschrijving</strong></td><td><strong>Opleiding</strong></td><td><strong>Verwacht niveau</strong></td></tr></thead>
<tr><td>Klantonthaal binnen 3 seconden</td><td>Oogcontact, glimlach en goedendag binnen 3 seconden bij elke klant die binnenkomt.</td><td>FO-01</td><td>Beginner → ervaren</td></tr>
<tr><td>Productadvies</td><td>De klant begeleiden, het assortiment uitleggen, het verhaal van het product vertellen, aanraden wat bij hem past.</td><td>FO-01</td><td>Ervaren</td></tr>
<tr><td>Bijverkoop en kruisverkoop</td><td>Minstens één aanvullend voorstel per klant (drank en gebak, formule).</td><td>FO-01</td><td>Ervaren</td></tr>
<tr><td>Afrekenen en kassa</td><td>Kassaticket overhandigd, kassaverschil onder 0,5 %, betaalmiddelen, dagafsluiting.</td><td>FO-01</td><td>Beginner → ervaren</td></tr>
<tr><td>Klantenbinding en getrouwheidsapp</td><td>Inschrijving in de app, activering van het programma, identificatie via NFC of QR, ambassadeursmand.</td><td>FO-01</td><td>Ervaren</td></tr>
<tr><td>Normen van de klantbeleving</td><td>Onthaal binnen 3 seconden, glimlach, afscheidsformule, altijd een kassaticket: meetbaar met de chronometer.</td><td>FO-04</td><td>Ervaren</td></tr>
<tr><td>B2B-verkoop traiteur</td><td>Bestellingen per telefoon of e-mail, offertes, opvolging van de levering, facturatie aan professionals.</td><td>FO-15</td><td>Expert</td></tr>
<tr><td>Omgaan met conflicten met klanten</td><td>Actief luisteren, de-escalatie, commercieel gebaar, doorverwijzing naar de franchisenemer.</td><td>FO-18</td><td>Ervaren</td></tr>
<tr><td>Etalage en visuele merchandising</td><td>Opbouw ’s ochtends, aanvulling, etikettering volgens de huisstijl, productfoto’s, netheid.</td><td>FO-20</td><td>Ervaren</td></tr>
</table>
<h3>Transversaal</h3>
<table><thead><tr><td><strong>Competentie</strong></td><td><strong>Beschrijving</strong></td><td><strong>Opleiding</strong></td><td><strong>Verwacht niveau</strong></td></tr></thead>
<tr><td>HACCP en hygiëne</td><td>5M, temperaturen, 14 allergenen, handen wassen, HACCP-fiches; jaarlijks verplichte opleiding.</td><td>FO-02</td><td>Basis → gevalideerd</td></tr>
<tr><td>First in, first out en houdbaarheidsdata</td><td>Oudste producten vooraan, voortdurende controle van de houdbaarheidsdata, verlopen producten onmiddellijk verwijderen.</td><td>FO-02</td><td>Ervaren</td></tr>
<tr><td>Merchandising van de toonbank</td><td>Toonbankplan, presentatie naar de klant toe, signalisatie van topproducten, huisstijl van het merk, vernieuwing van de reclame op het verkooppunt.</td><td>FO-04</td><td>Ervaren</td></tr>
<tr><td>Veiligheid op het werk</td><td>Beschermingsmiddelen, houding en bewegingen, risicovolle toestellen (oven, snijmachine), procedures bij een incident.</td><td>FO-02</td><td>Basis</td></tr>
<tr><td>Naleving van de regelgeving</td><td>Verplichte aanplakking, allergenen (FIC), etikettering, rechten en plichten van de werkgever.</td><td>FO-16</td><td>Gevalideerd</td></tr>
<tr><td>Meertalig onthaal</td><td>Onthaal in het Frans, het Nederlands en het Engels, woordenschat van de producten.</td><td>FO-17</td><td>Ervaren</td></tr>
</table>
<h3>Productie</h3>
<table><thead><tr><td><strong>Competentie</strong></td><td><strong>Beschrijving</strong></td><td><strong>Opleiding</strong></td><td><strong>Verwacht niveau</strong></td></tr></thead>
<tr><td>Brood en technische bakkerij</td><td>Kneden, hydratatie, gecontroleerde rijs, vormen, bakken van het signatuurassortiment.</td><td>FO-07</td><td>Basiskennis → ervaren</td></tr>
<tr><td>Viennoiserie en bladerdeeg</td><td>Toeren, basisdeeg, boter inslaan, signatuurcroissants en -koeken.</td><td>FO-09</td><td>Basiskennis → ervaren</td></tr>
<tr><td>Technische patisserie</td><td>Crèmes, ganaches, opbouw, glazuren, afwerking van het signatuurassortiment.</td><td>FO-08</td><td>Basis → ervaren</td></tr>
<tr><td>Salades en koude traiteur</td><td>Samenstelling, bewaring, houdbaarheidsdata, presentatie.</td><td>FO-10</td><td>Basis</td></tr>
<tr><td>Broodjes en wraps</td><td>Beleg, samenstelling, bewaring, verpakking voor de klant.</td><td>FO-10</td><td>Basis</td></tr>
<tr><td>Bakken en ovenbeheer</td><td>Bakgolven, ovenprogramma’s, temperatuur en duur, uit de oven halen, beoordeling van het gebakken product.</td><td>FO-12</td><td>Ervaren</td></tr>
</table>
<h3>Traiteur</h3>
<table><thead><tr><td><strong>Competentie</strong></td><td><strong>Beschrijving</strong></td><td><strong>Opleiding</strong></td><td><strong>Verwacht niveau</strong></td></tr></thead>
<tr><td>Koude traiteur</td><td>Broodjes, salades, koude gerechten volgens de recepten en normen van het merk.</td><td>FO-10</td><td>Ervaren</td></tr>
<tr><td>Warme traiteur</td><td>Bereiden van warme gerechten, presentatie, serveertemperaturen, organisatie van de warme post.</td><td>FO-10</td><td>Ervaren</td></tr>
<tr><td>B2B-traiteur en evenementen</td><td>Bestellingen van bedrijven, offertes, gegroepeerde leveringen, facturatie aan professionals.</td><td>FO-15</td><td>Expert</td></tr>
</table>
<h3>Barista</h3>
<table><thead><tr><td><strong>Competentie</strong></td><td><strong>Beschrijving</strong></td><td><strong>Opleiding</strong></td><td><strong>Verwacht niveau</strong></td></tr></thead>
<tr><td>Extractie van de espresso</td><td>Maling, aandrukken, extractietijd, watertemperatuur: een conforme espresso.</td><td>FO-11</td><td>Basis → ervaren</td></tr>
<tr><td>Latte art en melkdranken</td><td>Textuur van de melk, microschuim, motieven (hart, rosetta), dranken uit het assortiment.</td><td>FO-11</td><td>Ervaren</td></tr>
</table>
<h3>Broodjeszaak</h3>
<table><thead><tr><td><strong>Competentie</strong></td><td><strong>Beschrijving</strong></td><td><strong>Opleiding</strong></td><td><strong>Verwacht niveau</strong></td></tr></thead>
<tr><td>Broodjeszaak en formules</td><td>Keuze van het brood, bereiding van het beleg, nette samenstelling, middagformules (broodje, drank, dessert), bewaring in de toonbank en rotatie.</td><td>FO-51</td><td>Beginner → ervaren</td></tr>
</table>
<h3>Salades en bowls</h3>
<table><thead><tr><td><strong>Competentie</strong></td><td><strong>Beschrijving</strong></td><td><strong>Opleiding</strong></td><td><strong>Verwacht niveau</strong></td></tr></thead>
<tr><td>Signatuursalades en -bowls</td><td>Signatuurrecepten, sauzen en kruiding, presentatie in de toonbank en op bestelling, afhaalverpakking geschikt voor levering.</td><td>FO-52</td><td>Beginner → ervaren</td></tr>
</table>
<h3>Kaas</h3>
<table><thead><tr><td><strong>Competentie</strong></td><td><strong>Beschrijving</strong></td><td><strong>Opleiding</strong></td><td><strong>Verwacht niveau</strong></td></tr></thead>
<tr><td>Kaastoonbank en advies</td><td>Kennis van het assortiment (families, herkomst, smaakprofielen), koudeketen, productvriendelijk snijden, advies en combinaties (brood, wijn, confituur).</td><td>FO-53</td><td>Ervaren</td></tr>
</table>
<h3>Click &amp; Collect en levering</h3>
<table><thead><tr><td><strong>Competentie</strong></td><td><strong>Beschrijving</strong></td><td><strong>Opleiding</strong></td><td><strong>Verwacht niveau</strong></td></tr></thead>
<tr><td>Voorbereiding van afhaal- en leverbestellingen</td><td>Lezen van de bestelling (app of platform), selectie van de producten van oud naar nieuw, gepaste verpakking (droog, vers, warm), etikettering, wachtzone, statusmelding.</td><td>FO-46</td><td>Beginner → ervaren</td></tr>
<tr><td>Overhandiging aan de klant of de koerier</td><td>Controle van de identiteit (naam en QR) of van de koerier, eindcontrole, commercieel gebaar, afsluiting met scan van de QR, vraag om een Google-review.</td><td>FO-46</td><td>Ervaren</td></tr>
<tr><td>Geschillen over onlinebestellingen</td><td>Klacht (ontbrekend of beschadigd product, levering buiten het tijdslot), evenredig commercieel gebaar, doorverwijzing naar het platform, traceerbaarheid in TF Buddy.</td><td>FO-46</td><td>Ervaren → expert</td></tr>
</table>
<h3>Webshop</h3>
<table><thead><tr><td><strong>Competentie</strong></td><td><strong>Beschrijving</strong></td><td><strong>Opleiding</strong></td><td><strong>Verwacht niveau</strong></td></tr></thead>
<tr><td>Beheer van de onlinecatalogus</td><td>Bijwerken van de producten (foto’s, beschrijvingen, prijzen, allergenen), beschikbaarheid, afhaalmomenten, promoties, leveringsplatformen.</td><td>FO-47</td><td>Ervaren → expert</td></tr>
<tr><td>Sturing van de onlineverkoop</td><td>Bezoekers, conversie, gemiddeld onlinemandje vergeleken met de winkel, tekorten, verkeersbronnen, rendement van de campagnes; maandelijks actieplan.</td><td>FO-48</td><td>Expert</td></tr>
</table>
<h3>Voorraad</h3>
<table><thead><tr><td><strong>Competentie</strong></td><td><strong>Beschrijving</strong></td><td><strong>Opleiding</strong></td><td><strong>Verwacht niveau</strong></td></tr></thead>
<tr><td>Inventaris en voorraadbeheer</td><td>Wekelijkse procedure, waardering, afwijkingen, rotatie, waarschuwingen in TF Buddy.</td><td>FO-25</td><td>Ervaren</td></tr>
<tr><td>Ontvangst van goederen</td><td>Leveringen van het productieatelier van het netwerk, conformiteit, koudeketen, afwijkingen.</td><td>FO-26</td><td>Ervaren</td></tr>
<tr><td>Beheer van breuk en onverkochte producten</td><td>Wegen, traceerbaarheid in TF Buddy, oorzakenanalyse, reductieplan, valorisatie van onverkochte producten.</td><td>FO-27</td><td>Ervaren</td></tr>
</table>
<h3>Planning</h3>
<table><thead><tr><td><strong>Competentie</strong></td><td><strong>Beschrijving</strong></td><td><strong>Opleiding</strong></td><td><strong>Verwacht niveau</strong></td></tr></thead>
<tr><td>Planning van de teams</td><td>Prognose van de drukte, bemanning van het team, naleving van het arbeidsrecht, planning in TF Buddy.</td><td>FO-24</td><td>Ervaren</td></tr>
<tr><td>Opening van de winkel</td><td>Toestellen, HACCP-controle ’s ochtends, toonbank, netheid, briefing van vijf minuten.</td><td>FO-01</td><td>Basis</td></tr>
<tr><td>Sluiting van de winkel</td><td>Inventaris, telling van de kassa, grondige schoonmaak, beveiliging.</td><td>FO-01</td><td>Basis</td></tr>
</table>
<h3>Personeelsbeleid</h3>
<table><thead><tr><td><strong>Competentie</strong></td><td><strong>Beschrijving</strong></td><td><strong>Opleiding</strong></td><td><strong>Verwacht niveau</strong></td></tr></thead>
<tr><td>Ochtendbriefing</td><td>Vijf minuten: producten van de dag, commerciële prioriteit, energie van het team, informatie van de Franchisegever.</td><td>FO-06</td><td>Ervaren</td></tr>
<tr><td>Wekelijkse vergadering</td><td>Agenda, leiding, opvolging van de acties, terugblik op de week, planning van de volgende week.</td><td>FO-06</td><td>Ervaren</td></tr>
<tr><td>Evaluatie van medewerkers</td><td>Evaluatie van de competenties in TF Buddy, halfjaarlijks gesprek, individueel ontwikkelingsplan.</td><td>FO-06</td><td>Expert</td></tr>
<tr><td>Onthaal van een nieuwe medewerker</td><td>Contract, eerste vijf dagen, traject na 30, 60 en 90 dagen, evaluatie van de proefperiode.</td><td>FO-30</td><td>Ervaren</td></tr>
<tr><td>Rekrutering en sourcing</td><td>Kandidaten zoeken, gesprekken, selectie op competenties, integratie, werkgeversmerk.</td><td>FO-29</td><td>Ervaren</td></tr>
<tr><td>Conflictbeheer en arbeidsrecht</td><td>Methode om conflicten op te lossen, Belgisch arbeidsrecht (arbeidsduur, verlof, contracten).</td><td>FO-06</td><td>Expert</td></tr>
</table>
<h3>Sturing</h3>
<table><thead><tr><td><strong>Competentie</strong></td><td><strong>Beschrijving</strong></td><td><strong>Opleiding</strong></td><td><strong>Verwacht niveau</strong></td></tr></thead>
<tr><td>Commerciële sturing van de verkoop</td><td>Gemiddeld ticket, artikelen per ticket, aandeel van de formules in de omzet, verkoop van topproducten vergeleken met het netwerk.</td><td>FO-05</td><td>Ervaren</td></tr>
<tr><td>Sturing van de productie</td><td>Productieplan, breuk, marge per product, indicatoren van het atelier.</td><td>FO-05</td><td>Ervaren</td></tr>
<tr><td>Sturing van de traiteur</td><td>B2B-activiteit, traiteurmarge, prognoses, betalingstermijn van professionele klanten.</td><td>FO-05</td><td>Ervaren</td></tr>
<tr><td>Sturing van de franchise</td><td>Rapportering aan de Franchisegever, vergoedingen, dashboard in TF Buddy, maandelijkse resultatenrekening, vergelijking met het netwerk.</td><td>FO-05</td><td>Expert</td></tr>
<tr><td>Lezen van het dashboard</td><td>Omzet, ticket, marge, aandeel van de formules, wekelijkse en maandelijkse indicatoren: beslissen op basis van gegevens.</td><td>FO-05</td><td>Ervaren</td></tr>
<tr><td>Geavanceerd financieel beheer</td><td>Analyse van afwijkingen, optimalisatie van de marge, prijsbeleid, thesaurie.</td><td>FO-41</td><td>Expert</td></tr>
<tr><td>Groei naar meerdere winkels</td><td>Overgang van één naar twee en daarna drie winkels, delegatie, leidinggevende structuur.</td><td>FO-42</td><td>Expert</td></tr>
</table>
<h3>Meerdere winkels</h3>
<table><thead><tr><td><strong>Competentie</strong></td><td><strong>Beschrijving</strong></td><td><strong>Opleiding</strong></td><td><strong>Verwacht niveau</strong></td></tr></thead>
<tr><td>Delegatie over meerdere vestigingen</td><td>Per winkel een manager laten groeien, bepalen wat gedelegeerd wordt, rapporteringsritueel, controle zonder micromanagement, vertrouwen.</td><td>FO-49</td><td>Expert</td></tr>
<tr><td>Geconsolideerde rapportering van meerdere winkels</td><td>Wekelijks en maandelijks samengevoegde indicatoren en resultatenrekeningen, geconsolideerd dashboard, verschillen tussen vestigingen, verdeling van middelen.</td><td>FO-50</td><td>Expert</td></tr>
<tr><td>Mobiliteit van teams tussen winkels</td><td>Vrijwillige rotaties van polyvalente medewerkers, contractueel kader (aanhangsel of mobiliteitsclausule), planning, stimulansen.</td><td>FO-49</td><td>Ervaren → expert</td></tr>
</table>
<h2>6. Opleidingsplannen per profiel</h2>
<h3>Student of flexi-job</h3>
<p><strong>Formaat:</strong> Zelfstandig traject: vijf videocapsules, een miniboekje, een checklist voor de start en een eindquiz.</p>
<table><thead><tr><td><strong>Blok</strong></td><td><strong>Inhoud</strong></td><td><strong>Opleidingen</strong></td></tr></thead>
<tr><td>1. De essentials</td><td>Onthaal van de klant (glimlach, contact)<br>De basis van de verkoop</td><td>FO-01</td></tr>
<tr><td>2. Commerciële reflexen</td><td>Altijd iets extra voorstellen<br>De klant een vraag stellen</td><td>FO-19</td></tr>
<tr><td>3. De sleutelproducten</td><td>De bestsellers kennen<br>De producten om in de kijker te zetten</td><td>FO-13</td></tr>
<tr><td>4. De drukte</td><td>Snel en efficiënt zijn<br>Prioriteiten stellen zonder kwaliteitsverlies</td><td>FO-14</td></tr>
<tr><td>5. Praktijksituaties</td><td>Eenvoudige rollenspellen<br>Concrete gevallen uit de praktijk</td><td>FO-01</td></tr>
</table>
<h3>Verkoper of verkoopster</h3>
<p><strong>Formaat:</strong> Groepssessies per winkel van één of twee dagen; de franchisenemer neemt deel met zijn team en zorgt voor de opvolging in de winkel.</p>
<table><thead><tr><td><strong>Blok</strong></td><td><strong>Inhoud</strong></td><td><strong>Opleidingen</strong></td></tr></thead>
<tr><td>1. De basis van de verkoop</td><td>De vijf stappen van de verkoop<br>Houding, attitude, energie</td><td>FO-01</td></tr>
<tr><td>2. Bijverkoop</td><td>Systematisch voorstellen<br>Eenvoudige en natuurlijke technieken<br>Het gemiddelde mandje verhogen</td><td>FO-19</td></tr>
<tr><td>3. Productkennis</td><td>De producten kunnen voorstellen<br>Ze in de verf zetten (versheid, bereiding)</td><td>FO-13</td></tr>
<tr><td>4. De klantbeleving</td><td>Het onthaal van de klant<br>Het beheer van wachtrijen en drukte<br>Een aangename beleving creëren</td><td>FO-04, FO-15</td></tr>
<tr><td>5. Moeilijke situaties</td><td>Ontevreden klanten<br>Stress en druk</td><td>FO-18</td></tr>
<tr><td>6. In de praktijk</td><td>Rollenspellen<br>Echte scenario’s (gehaaste of twijfelende klant)</td><td>FO-13, FO-19</td></tr>
</table>
<h3>Uitbater (de franchisenemer)</h3>
<p><strong>Formaat:</strong> Eén of twee blokken op elke driemaandelijkse ontmoetingsdag van het netwerk, na een individuele diagnose; de zes blokken worden in ongeveer een jaar behandeld.</p>
<table><thead><tr><td><strong>Blok</strong></td><td><strong>Inhoud</strong></td><td><strong>Opleidingen</strong></td></tr></thead>
<tr><td>1. Sturing van de zaak</td><td>Lezen van de resultatenrekening<br>Dagelijkse opvolging<br>Kernindicatoren</td><td>FO-05</td></tr>
<tr><td>2. Beheer van het verkooppunt</td><td>Organisatie van het team<br>Uurroosters en productiviteit<br>Operationele normen</td><td>FO-24, FO-25</td></tr>
<tr><td>3. Commerciële strategie</td><td>Het aanbod structureren (assortiment, formules, marges)<br>Merchandising<br>In de kijker zetten</td><td>FO-04, FO-20</td></tr>
<tr><td>4. Groei van de omzet</td><td>Gemiddeld mandje<br>Bijverkoop<br>B2B (bedrijven, scholen)</td><td>FO-15, FO-19</td></tr>
<tr><td>5. Management en leiderschap</td><td>Motivatie van het team<br>Opleiding van de verkopers<br>Commerciële cultuur</td><td>FO-06, FO-29, FO-30</td></tr>
<tr><td>6. Lokale marketing</td><td>Aantrekken<br>Klanten binden<br>Lokaal zichtbaar zijn</td><td>FO-43, FO-45</td></tr>
</table>
<h3>Uitbater van meerdere winkels</h3>
<p><strong>Formaat:</strong> Voor de franchisenemer die twee of meer winkels uitbaat, na het plan Uitbater: vier blokken over twee dagen, daarna een individuele begeleiding per kwartaal.</p>
<table><thead><tr><td><strong>Blok</strong></td><td><strong>Inhoud</strong></td><td><strong>Opleidingen</strong></td></tr></thead>
<tr><td>1. Bestuur en delegatie</td><td>Een manager per winkel, opgeleid en zelfstandig<br>Wat gedelegeerd wordt, winkel per winkel<br>De rapportering van de manager aan de franchisenemer<br>Controleren zonder micromanagement</td><td>FO-49</td></tr>
<tr><td>2. Teams over meerdere winkels</td><td>Polyvalente medewerkers<br>Contractueel kader van de mobiliteit<br>Geplande rotaties<br>Gedeelde afwezigheden en verlof</td><td>FO-49</td></tr>
<tr><td>3. Geconsolideerde financiën</td><td>Maandelijks geconsolideerde resultatenrekening<br>Rendement per winkel<br>Ondermaats presterende winkel: actieplan<br>Verdeling van het marketingbudget</td><td>FO-50</td></tr>
<tr><td>4. Praktijkgeval op de eigen winkels</td><td>Geconsolideerd dashboard<br>Drie acties op korte termijn<br>Twee werven op lange termijn</td><td>FO-49, FO-50</td></tr>
</table>
<section data-tfbuddy="formations" data-no="7"><h2>7. Validatie-evaluaties</h2>
<p>De validatie-evaluaties worden in TF Buddy geregistreerd.</p>
</section>
<div style="page-break-before:always;break-before:page"></div>
<h2>8. Validatieformulieren van de blokken</h2>
<table style="margin-top:2mm"><tr><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C"><strong>BLOK 1 · HET NETWERK EN DE FRANCHISE</strong></td><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C;text-align:right;width:38%">FO-31, FO-32, FO-35</td></tr></table>
<table><tr><td style="width:32%"><strong>Opleider</strong></td><td>{{ formateur_1 }}, Franchisegever</td></tr><tr><td><strong>Franchisenemer</strong></td><td>{{ nom }}</td></tr><tr><td><strong>Data van de opleiding</strong></td><td>van ……………… tot ……………… · duur: ……… uur</td></tr><tr><td><strong>Plaats</strong></td><td>……………………………………</td></tr></table>
<h3>Te bevestigen punten</h3>
<table><thead><tr><td><strong>Competentie of opleiding</strong></td><td><strong>Verwacht niveau</strong></td><td><strong>Verworven</strong></td><td><strong>Te herhalen</strong></td><td><strong>Opmerking</strong></td></tr></thead>
<tr><td><strong>Identiteit en DNA van L’Atelier By</strong></td><td>Gevolgd</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Franchisemodel en contractueel kader</strong></td><td>Gevolgd</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Operationeel handboek: volledige lezing en praktijkgevallen</strong></td><td>Gevolgd</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
</table>
<h3>Validatie van het blok</h3>
<p>De opleider bevestigt dat de Franchisenemer de opleiding van het blok heeft gevolgd en dat de punten die als “Verworven” zijn aangevinkt, beheerst worden. Een punt “Te herhalen” wordt opgenomen in de opvolging door de businesscoach. Foto’s van de opleiding worden in de app bij de validatie gevoegd.</p>
<table style="break-inside:avoid;page-break-inside:avoid"><tr><td style="width:50%;height:26mm;vertical-align:top"><strong>De opleider</strong><br>{{ formateur_1 }}<br>Datum : ………………<br>Handtekening :</td><td style="height:26mm;vertical-align:top"><strong>De Franchisenemer</strong><br>{{ nom }}<br>Datum : ………………<br>Handtekening :</td></tr></table>
<div style="page-break-before:always;break-before:page"></div>
<table style="margin-top:2mm"><tr><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C"><strong>BLOK 2 · VESTIGINGSPLAATS EN OPENINGSSTRATEGIE</strong></td><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C;text-align:right;width:38%">FO-33, FO-38</td></tr></table>
<table><tr><td style="width:32%"><strong>Opleider</strong></td><td>{{ formateur_2 }}, Ontwikkelingsconsultant</td></tr><tr><td><strong>Franchisenemer</strong></td><td>{{ nom }}</td></tr><tr><td><strong>Data van de opleiding</strong></td><td>van ……………… tot ……………… · duur: ……… uur</td></tr><tr><td><strong>Plaats</strong></td><td>……………………………………</td></tr></table>
<h3>Te bevestigen punten</h3>
<table><thead><tr><td><strong>Competentie of opleiding</strong></td><td><strong>Verwacht niveau</strong></td><td><strong>Verworven</strong></td><td><strong>Te herhalen</strong></td><td><strong>Opmerking</strong></td></tr></thead>
<tr><td><strong>Marktstudie en vestigingsplaats</strong></td><td>Gevolgd</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Openingsstrategie, van D-90 tot D</strong></td><td>Gevolgd</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
</table>
<h3>Validatie van het blok</h3>
<p>De opleider bevestigt dat de Franchisenemer de opleiding van het blok heeft gevolgd en dat de punten die als “Verworven” zijn aangevinkt, beheerst worden. Een punt “Te herhalen” wordt opgenomen in de opvolging door de businesscoach. Foto’s van de opleiding worden in de app bij de validatie gevoegd.</p>
<table style="break-inside:avoid;page-break-inside:avoid"><tr><td style="width:50%;height:26mm;vertical-align:top"><strong>De opleider</strong><br>{{ formateur_2 }}<br>Datum : ………………<br>Handtekening :</td><td style="height:26mm;vertical-align:top"><strong>De Franchisenemer</strong><br>{{ nom }}<br>Datum : ………………<br>Handtekening :</td></tr></table>
<div style="page-break-before:always;break-before:page"></div>
<table style="margin-top:2mm"><tr><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C"><strong>BLOK 3 · BUSINESSPLAN EN FINANCIËLE STURING</strong></td><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C;text-align:right;width:38%">FO-34</td></tr></table>
<table><tr><td style="width:32%"><strong>Opleider</strong></td><td>{{ formateur_3 }}, Financieel consultant</td></tr><tr><td><strong>Franchisenemer</strong></td><td>{{ nom }}</td></tr><tr><td><strong>Data van de opleiding</strong></td><td>van ……………… tot ……………… · duur: ……… uur</td></tr><tr><td><strong>Plaats</strong></td><td>……………………………………</td></tr></table>
<h3>Te bevestigen punten</h3>
<table><thead><tr><td><strong>Competentie of opleiding</strong></td><td><strong>Verwacht niveau</strong></td><td><strong>Verworven</strong></td><td><strong>Te herhalen</strong></td><td><strong>Opmerking</strong></td></tr></thead>
<tr><td><strong>Lezen van het dashboard</strong><br><span style="color:#5A5A5F">Omzet, ticket, marge, aandeel van de formules, wekelijkse en maandelijkse indicatoren: beslissen op basis van gegevens.</span></td><td>Ervaren</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Sturing van de franchise</strong><br><span style="color:#5A5A5F">Rapportering aan de Franchisegever, vergoedingen, dashboard in TF Buddy, maandelijkse resultatenrekening, vergelijking met het netwerk.</span></td><td>Expert</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
</table>
<h3>Validatie van het blok</h3>
<p>De opleider bevestigt dat de Franchisenemer de opleiding van het blok heeft gevolgd en dat de punten die als “Verworven” zijn aangevinkt, beheerst worden. Een punt “Te herhalen” wordt opgenomen in de opvolging door de businesscoach. Foto’s van de opleiding worden in de app bij de validatie gevoegd.</p>
<table style="break-inside:avoid;page-break-inside:avoid"><tr><td style="width:50%;height:26mm;vertical-align:top"><strong>De opleider</strong><br>{{ formateur_3 }}<br>Datum : ………………<br>Handtekening :</td><td style="height:26mm;vertical-align:top"><strong>De Franchisenemer</strong><br>{{ nom }}<br>Datum : ………………<br>Handtekening :</td></tr></table>
<div style="page-break-before:always;break-before:page"></div>
<table style="margin-top:2mm"><tr><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C"><strong>BLOK 4 · DIGITALE TOOLS</strong></td><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C;text-align:right;width:38%">FO-36</td></tr></table>
<table><tr><td style="width:32%"><strong>Opleider</strong></td><td>{{ formateur_4 }}, Digitaal consultant</td></tr><tr><td><strong>Franchisenemer</strong></td><td>{{ nom }}</td></tr><tr><td><strong>Data van de opleiding</strong></td><td>van ……………… tot ……………… · duur: ……… uur</td></tr><tr><td><strong>Plaats</strong></td><td>……………………………………</td></tr></table>
<h3>Te bevestigen punten</h3>
<table><thead><tr><td><strong>Competentie of opleiding</strong></td><td><strong>Verwacht niveau</strong></td><td><strong>Verworven</strong></td><td><strong>Te herhalen</strong></td><td><strong>Opmerking</strong></td></tr></thead>
<tr><td><strong>Digitale tools: TF Buddy en IT-omgeving</strong></td><td>Gevolgd</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
</table>
<h3>Validatie van het blok</h3>
<p>De opleider bevestigt dat de Franchisenemer de opleiding van het blok heeft gevolgd en dat de punten die als “Verworven” zijn aangevinkt, beheerst worden. Een punt “Te herhalen” wordt opgenomen in de opvolging door de businesscoach. Foto’s van de opleiding worden in de app bij de validatie gevoegd.</p>
<table style="break-inside:avoid;page-break-inside:avoid"><tr><td style="width:50%;height:26mm;vertical-align:top"><strong>De opleider</strong><br>{{ formateur_4 }}<br>Datum : ………………<br>Handtekening :</td><td style="height:26mm;vertical-align:top"><strong>De Franchisenemer</strong><br>{{ nom }}<br>Datum : ………………<br>Handtekening :</td></tr></table>
<div style="page-break-before:always;break-before:page"></div>
<table style="margin-top:2mm"><tr><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C"><strong>BLOK 5 · REKRUTERING EN ONTHAAL</strong></td><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C;text-align:right;width:38%">FO-29, FO-30</td></tr></table>
<table><tr><td style="width:32%"><strong>Opleider</strong></td><td>{{ formateur_5 }}, HR-consultant</td></tr><tr><td><strong>Franchisenemer</strong></td><td>{{ nom }}</td></tr><tr><td><strong>Data van de opleiding</strong></td><td>van ……………… tot ……………… · duur: ……… uur</td></tr><tr><td><strong>Plaats</strong></td><td>……………………………………</td></tr></table>
<h3>Te bevestigen punten</h3>
<table><thead><tr><td><strong>Competentie of opleiding</strong></td><td><strong>Verwacht niveau</strong></td><td><strong>Verworven</strong></td><td><strong>Te herhalen</strong></td><td><strong>Opmerking</strong></td></tr></thead>
<tr><td><strong>Rekrutering en sourcing</strong><br><span style="color:#5A5A5F">Kandidaten zoeken, gesprekken, selectie op competenties, integratie, werkgeversmerk.</span></td><td>Ervaren</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Onthaal van een nieuwe medewerker</strong><br><span style="color:#5A5A5F">Contract, eerste vijf dagen, traject na 30, 60 en 90 dagen, evaluatie van de proefperiode.</span></td><td>Ervaren</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
</table>
<h3>Validatie van het blok</h3>
<p>De opleider bevestigt dat de Franchisenemer de opleiding van het blok heeft gevolgd en dat de punten die als “Verworven” zijn aangevinkt, beheerst worden. Een punt “Te herhalen” wordt opgenomen in de opvolging door de businesscoach. Foto’s van de opleiding worden in de app bij de validatie gevoegd.</p>
<table style="break-inside:avoid;page-break-inside:avoid"><tr><td style="width:50%;height:26mm;vertical-align:top"><strong>De opleider</strong><br>{{ formateur_5 }}<br>Datum : ………………<br>Handtekening :</td><td style="height:26mm;vertical-align:top"><strong>De Franchisenemer</strong><br>{{ nom }}<br>Datum : ………………<br>Handtekening :</td></tr></table>
<div style="page-break-before:always;break-before:page"></div>
<table style="margin-top:2mm"><tr><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C"><strong>BLOK 6 · HYGIËNE, VEILIGHEID, ALLERGENEN</strong></td><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C;text-align:right;width:38%">FO-02, FO-16</td></tr></table>
<table><tr><td style="width:32%"><strong>Opleider</strong></td><td>{{ formateur_6 }}, Kwaliteitsverantwoordelijke</td></tr><tr><td><strong>Franchisenemer</strong></td><td>{{ nom }}</td></tr><tr><td><strong>Data van de opleiding</strong></td><td>van ……………… tot ……………… · duur: ……… uur</td></tr><tr><td><strong>Plaats</strong></td><td>……………………………………</td></tr></table>
<h3>Te bevestigen punten</h3>
<table><thead><tr><td><strong>Competentie of opleiding</strong></td><td><strong>Verwacht niveau</strong></td><td><strong>Verworven</strong></td><td><strong>Te herhalen</strong></td><td><strong>Opmerking</strong></td></tr></thead>
<tr><td><strong>HACCP en hygiëne</strong><br><span style="color:#5A5A5F">5M, temperaturen, 14 allergenen, handen wassen, HACCP-fiches; jaarlijks verplichte opleiding.</span></td><td>Basis → gevalideerd</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>First in, first out en houdbaarheidsdata</strong><br><span style="color:#5A5A5F">Oudste producten vooraan, voortdurende controle van de houdbaarheidsdata, verlopen producten onmiddellijk verwijderen.</span></td><td>Ervaren</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Veiligheid op het werk</strong><br><span style="color:#5A5A5F">Beschermingsmiddelen, houding en bewegingen, risicovolle toestellen (oven, snijmachine), procedures bij een incident.</span></td><td>Basis</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Naleving van de regelgeving</strong><br><span style="color:#5A5A5F">Verplichte aanplakking, allergenen (FIC), etikettering, rechten en plichten van de werkgever.</span></td><td>Gevalideerd</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
</table>
<h3>Validatie van het blok</h3>
<p>De opleider bevestigt dat de Franchisenemer de opleiding van het blok heeft gevolgd en dat de punten die als “Verworven” zijn aangevinkt, beheerst worden. Een punt “Te herhalen” wordt opgenomen in de opvolging door de businesscoach. Foto’s van de opleiding worden in de app bij de validatie gevoegd.</p>
<table style="break-inside:avoid;page-break-inside:avoid"><tr><td style="width:50%;height:26mm;vertical-align:top"><strong>De opleider</strong><br>{{ formateur_6 }}<br>Datum : ………………<br>Handtekening :</td><td style="height:26mm;vertical-align:top"><strong>De Franchisenemer</strong><br>{{ nom }}<br>Datum : ………………<br>Handtekening :</td></tr></table>
<div style="page-break-before:always;break-before:page"></div>
<table style="margin-top:2mm"><tr><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C"><strong>BLOK 7 · TECHNISCHE PRODUCTIE</strong></td><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C;text-align:right;width:38%">FO-03, FO-07, FO-08, FO-09, FO-12, modules van § 2</td></tr></table>
<table><tr><td style="width:32%"><strong>Opleider</strong></td><td>{{ formateur_7 }}, Vakopleider</td></tr><tr><td><strong>Franchisenemer</strong></td><td>{{ nom }}</td></tr><tr><td><strong>Data van de opleiding</strong></td><td>van ……………… tot ……………… · duur: ……… uur</td></tr><tr><td><strong>Plaats</strong></td><td>……………………………………</td></tr></table>
<h3>Te bevestigen punten</h3>
<table><thead><tr><td><strong>Competentie of opleiding</strong></td><td><strong>Verwacht niveau</strong></td><td><strong>Verworven</strong></td><td><strong>Te herhalen</strong></td><td><strong>Opmerking</strong></td></tr></thead>
<tr><td><strong>Brood en technische bakkerij</strong><br><span style="color:#5A5A5F">Kneden, hydratatie, gecontroleerde rijs, vormen, bakken van het signatuurassortiment.</span></td><td>Basiskennis → ervaren</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Viennoiserie en bladerdeeg</strong><br><span style="color:#5A5A5F">Toeren, basisdeeg, boter inslaan, signatuurcroissants en -koeken.</span></td><td>Basiskennis → ervaren</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Technische patisserie</strong><br><span style="color:#5A5A5F">Crèmes, ganaches, opbouw, glazuren, afwerking van het signatuurassortiment.</span></td><td>Basis → ervaren</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Bakken en ovenbeheer</strong><br><span style="color:#5A5A5F">Bakgolven, ovenprogramma’s, temperatuur en duur, uit de oven halen, beoordeling van het gebakken product.</span></td><td>Ervaren</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Koude traiteur</strong><br><span style="color:#5A5A5F">Broodjes, salades, koude gerechten volgens de recepten en normen van het merk.</span></td><td>Ervaren</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Warme traiteur</strong><br><span style="color:#5A5A5F">Bereiden van warme gerechten, presentatie, serveertemperaturen, organisatie van de warme post.</span></td><td>Ervaren</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Extractie van de espresso</strong><br><span style="color:#5A5A5F">Maling, aandrukken, extractietijd, watertemperatuur: een conforme espresso.</span></td><td>Basis → ervaren</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Broodjeszaak en formules</strong><br><span style="color:#5A5A5F">Keuze van het brood, bereiding van het beleg, nette samenstelling, middagformules (broodje, drank, dessert), bewaring in de toonbank en rotatie.</span></td><td>Beginner → ervaren</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Signatuursalades en -bowls</strong><br><span style="color:#5A5A5F">Signatuurrecepten, sauzen en kruiding, presentatie in de toonbank en op bestelling, afhaalverpakking geschikt voor levering.</span></td><td>Beginner → ervaren</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
</table>
<h3>Validatie van het blok</h3>
<p>De opleider bevestigt dat de Franchisenemer de opleiding van het blok heeft gevolgd en dat de punten die als “Verworven” zijn aangevinkt, beheerst worden. Een punt “Te herhalen” wordt opgenomen in de opvolging door de businesscoach. Foto’s van de opleiding worden in de app bij de validatie gevoegd.</p>
<table style="break-inside:avoid;page-break-inside:avoid"><tr><td style="width:50%;height:26mm;vertical-align:top"><strong>De opleider</strong><br>{{ formateur_7 }}<br>Datum : ………………<br>Handtekening :</td><td style="height:26mm;vertical-align:top"><strong>De Franchisenemer</strong><br>{{ nom }}<br>Datum : ………………<br>Handtekening :</td></tr></table>
<div style="page-break-before:always;break-before:page"></div>
<table style="margin-top:2mm"><tr><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C"><strong>BLOK 8 · VERKOOP, KASSA, ETALAGE</strong></td><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C;text-align:right;width:38%">FO-01, FO-14, FO-20</td></tr></table>
<table><tr><td style="width:32%"><strong>Opleider</strong></td><td>{{ formateur_8 }}, Businesscoach</td></tr><tr><td><strong>Franchisenemer</strong></td><td>{{ nom }}</td></tr><tr><td><strong>Data van de opleiding</strong></td><td>van ……………… tot ……………… · duur: ……… uur</td></tr><tr><td><strong>Plaats</strong></td><td>……………………………………</td></tr></table>
<h3>Te bevestigen punten</h3>
<table><thead><tr><td><strong>Competentie of opleiding</strong></td><td><strong>Verwacht niveau</strong></td><td><strong>Verworven</strong></td><td><strong>Te herhalen</strong></td><td><strong>Opmerking</strong></td></tr></thead>
<tr><td><strong>Klantonthaal binnen 3 seconden</strong><br><span style="color:#5A5A5F">Oogcontact, glimlach en goedendag binnen 3 seconden bij elke klant die binnenkomt.</span></td><td>Beginner → ervaren</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Productadvies</strong><br><span style="color:#5A5A5F">De klant begeleiden, het assortiment uitleggen, het verhaal van het product vertellen, aanraden wat bij hem past.</span></td><td>Ervaren</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Bijverkoop en kruisverkoop</strong><br><span style="color:#5A5A5F">Minstens één aanvullend voorstel per klant (drank en gebak, formule).</span></td><td>Ervaren</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Afrekenen en kassa</strong><br><span style="color:#5A5A5F">Kassaticket overhandigd, kassaverschil onder 0,5 %, betaalmiddelen, dagafsluiting.</span></td><td>Beginner → ervaren</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Klantenbinding en getrouwheidsapp</strong><br><span style="color:#5A5A5F">Inschrijving in de app, activering van het programma, identificatie via NFC of QR, ambassadeursmand.</span></td><td>Ervaren</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Etalage en visuele merchandising</strong><br><span style="color:#5A5A5F">Opbouw ’s ochtends, aanvulling, etikettering volgens de huisstijl, productfoto’s, netheid.</span></td><td>Ervaren</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Opening van de winkel</strong><br><span style="color:#5A5A5F">Toestellen, HACCP-controle ’s ochtends, toonbank, netheid, briefing van vijf minuten.</span></td><td>Basis</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Sluiting van de winkel</strong><br><span style="color:#5A5A5F">Inventaris, telling van de kassa, grondige schoonmaak, beveiliging.</span></td><td>Basis</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
</table>
<h3>Validatie van het blok</h3>
<p>De opleider bevestigt dat de Franchisenemer de opleiding van het blok heeft gevolgd en dat de punten die als “Verworven” zijn aangevinkt, beheerst worden. Een punt “Te herhalen” wordt opgenomen in de opvolging door de businesscoach. Foto’s van de opleiding worden in de app bij de validatie gevoegd.</p>
<table style="break-inside:avoid;page-break-inside:avoid"><tr><td style="width:50%;height:26mm;vertical-align:top"><strong>De opleider</strong><br>{{ formateur_8 }}<br>Datum : ………………<br>Handtekening :</td><td style="height:26mm;vertical-align:top"><strong>De Franchisenemer</strong><br>{{ nom }}<br>Datum : ………………<br>Handtekening :</td></tr></table>
<div style="page-break-before:always;break-before:page"></div>
<table style="margin-top:2mm"><tr><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C"><strong>BLOK 9 · PRAKTIJKSTAGE</strong></td><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C;text-align:right;width:38%">FO-37</td></tr></table>
<table><tr><td style="width:32%"><strong>Opleider</strong></td><td>{{ formateur_9 }}, Opleidingswinkel van het netwerk</td></tr><tr><td><strong>Franchisenemer</strong></td><td>{{ nom }}</td></tr><tr><td><strong>Data van de opleiding</strong></td><td>van ……………… tot ……………… · duur: ……… uur</td></tr><tr><td><strong>Plaats</strong></td><td>……………………………………</td></tr></table>
<h3>Te bevestigen punten</h3>
<table><thead><tr><td><strong>Competentie of opleiding</strong></td><td><strong>Verwacht niveau</strong></td><td><strong>Verworven</strong></td><td><strong>Te herhalen</strong></td><td><strong>Opmerking</strong></td></tr></thead>
<tr><td><strong>Praktijkstage in een opleidingswinkel (4 tot 6 weken)</strong></td><td>Gevolgd</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
</table>
<h3>Validatie van het blok</h3>
<p>De opleider bevestigt dat de Franchisenemer de opleiding van het blok heeft gevolgd en dat de punten die als “Verworven” zijn aangevinkt, beheerst worden. Een punt “Te herhalen” wordt opgenomen in de opvolging door de businesscoach. Foto’s van de opleiding worden in de app bij de validatie gevoegd.</p>
<table style="break-inside:avoid;page-break-inside:avoid"><tr><td style="width:50%;height:26mm;vertical-align:top"><strong>De opleider</strong><br>{{ formateur_9 }}<br>Datum : ………………<br>Handtekening :</td><td style="height:26mm;vertical-align:top"><strong>De Franchisenemer</strong><br>{{ nom }}<br>Datum : ………………<br>Handtekening :</td></tr></table>
<div style="page-break-before:always;break-before:page"></div>
<table style="margin-top:2mm"><tr><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C"><strong>BLOK 10 · OPSTART VAN DE WINKEL</strong></td><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C;text-align:right;width:38%">FO-24, FO-27</td></tr></table>
<table><tr><td style="width:32%"><strong>Opleider</strong></td><td>{{ formateur_10 }}, Openingsbegeleider (artikel 4.5 van de Overeenkomst)</td></tr><tr><td><strong>Franchisenemer</strong></td><td>{{ nom }}</td></tr><tr><td><strong>Data van de opleiding</strong></td><td>van ……………… tot ……………… · duur: ……… uur</td></tr><tr><td><strong>Plaats</strong></td><td>……………………………………</td></tr></table>
<h3>Te bevestigen punten</h3>
<table><thead><tr><td><strong>Competentie of opleiding</strong></td><td><strong>Verwacht niveau</strong></td><td><strong>Verworven</strong></td><td><strong>Te herhalen</strong></td><td><strong>Opmerking</strong></td></tr></thead>
<tr><td><strong>Planning van de teams</strong><br><span style="color:#5A5A5F">Prognose van de drukte, bemanning van het team, naleving van het arbeidsrecht, planning in TF Buddy.</span></td><td>Ervaren</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Beheer van breuk en onverkochte producten</strong><br><span style="color:#5A5A5F">Wegen, traceerbaarheid in TF Buddy, oorzakenanalyse, reductieplan, valorisatie van onverkochte producten.</span></td><td>Ervaren</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
<tr><td><strong>Inventaris en voorraadbeheer</strong><br><span style="color:#5A5A5F">Wekelijkse procedure, waardering, afwijkingen, rotatie, waarschuwingen in TF Buddy.</span></td><td>Ervaren</td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="text-align:center"><span style="display:inline-block;width:3mm;height:3mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span></td><td style="width:24%"></td></tr>
</table>
<h3>Validatie van het blok</h3>
<p>De opleider bevestigt dat de Franchisenemer de opleiding van het blok heeft gevolgd en dat de punten die als “Verworven” zijn aangevinkt, beheerst worden. Een punt “Te herhalen” wordt opgenomen in de opvolging door de businesscoach. Foto’s van de opleiding worden in de app bij de validatie gevoegd.</p>
<table style="break-inside:avoid;page-break-inside:avoid"><tr><td style="width:50%;height:26mm;vertical-align:top"><strong>De opleider</strong><br>{{ formateur_10 }}<br>Datum : ………………<br>Handtekening :</td><td style="height:26mm;vertical-align:top"><strong>De Franchisenemer</strong><br>{{ nom }}<br>Datum : ………………<br>Handtekening :</td></tr></table>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Franchisenemer</th></tr><tr><td></td><td></td></tr></table></div>
NLHTML,
    ],
    'contrat-associe' => [
        'nom' => 'Vennotenovereenkomst',
        'defauts' => ['franchise_forme' => 'besloten vennootschap', 'situation_matrimoniale' => '[burgerlijke staat]', 'associe_parts' => '[-] aandelen van de Franchisenemer, genummerd van [-] tot [-], met een nominale waarde van [-] euro elk, die [-] % ([-] procent) vertegenwoordigen'],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<p style="text-align:center"><strong>VENNOTENOVEREENKOMST</strong></p>
<p style="text-align:center">Persoonlijke verbintenis van de Vennoot, netwerk L’ATELIER BY</p>
<p style="text-align:center"><strong>{{ date_contrat }}</strong></p>
<p class="dip-intro"><strong>TUSSEN</strong></p>
<p>De heer Sam Verheyden, vertegenwoordiger van de bv ASIMA,</p>
<p><em>Hierna genoemd de “</em><strong><em>Franchisegever</em></strong><em>” of “</em><strong><em>L’Atelier by </em></strong><em>”</em></p>
<p class="dip-intro"><strong>EN</strong></p>
<p>{{ associe }}, {{ naissance }}, van {{ nationalite }} nationaliteit, wonende te {{ adresse_domicile }}, {{ situation_matrimoniale }},</p>
<p><em>Hierna genoemd “</em><strong><em>de Vennoot</em></strong><em>”,</em></p>
<p class="dip-intro"><strong>IN AANWEZIGHEID VAN</strong></p>
<section data-si="franchise_statut=constituée"><p>de vennootschap {{ franchise_denomination }}, {{ franchise_forme }}, ingeschreven bij de Kruispuntbank van Ondernemingen onder het nummer {{ franchise_bce }}, met maatschappelijke zetel te {{ franchise_siege }}, vertegenwoordigd door {{ franchise_representant }},<strong> de Franchisenemer</strong>,</p></section>
<section data-si="franchise_statut=en formation"><p>{{ associe }}, handelend in naam en voor rekening van de vennootschap {{ franchise_denomination }} in oprichting,<strong> de Franchisenemer</strong>,</p></section>
<p>die bij deze overeenkomst tussenkomt om er akte van te nemen.</p>
<p style="text-align:center">***</p>
<h2>PREAMBULE</h2>
<p>De Franchisegever en de Franchisenemer sluiten heden een franchiseovereenkomst L’ATELIER BY (de “Overeenkomst”) voor de uitbating van het Verkooppunt gelegen te {{ pdv_adresse }}.</p>
<p>De Overeenkomst werd gesloten met het oog op de persoon van de Vennoot (artikel 10 van de Overeenkomst), die {{ associe_parts }} van het maatschappelijk kapitaal en van de stemrechten van de Franchisenemer bezit (artikel 22 van de Overeenkomst) en wiens persoonlijke kwaliteiten doorslaggevend waren voor de Franchisegever.</p>
<p>Deze overeenkomst preciseert de verbintenissen die de Vennoot persoonlijk aangaat ten aanzien van de Franchisegever. Zij vult de Overeenkomst aan en vervangt deze niet. De termen die met een hoofdletter beginnen, hebben de betekenis die de Overeenkomst eraan geeft.</p>
<h3>1 VOORWERP</h3>
<p>De Vennoot verbindt zich persoonlijk ten aanzien van de Franchisegever, naast de Franchisenemer, volgens de bepalingen van deze overeenkomst en van de Overeenkomst.</p>
<h3>2 VERKLARINGEN VAN DE VENNOOT</h3>
<p class="dip-intro">De Vennoot verklaart:</p>
<ul>
<li>het Precontractueel Informatiedocument (DIP) nr. {{ dip_numero }} en zijn bijlagen te hebben ontvangen op {{ date_signature_dip }}, ten minste één maand vóór de ondertekening van de Overeenkomst en van deze overeenkomst (artikel X.27 van het Wetboek van economisch recht);</li>
<li>{{ associe_parts }} van het maatschappelijk kapitaal en van de stemrechten van de Franchisenemer te bezitten en er zowel in rechte als in feite de bestuurder van te zijn;</li>
<li>dat de eigen inbreng die is verklaard in bijlage 15 “Verklaring van eigen inbreng” bij de Overeenkomst juist is;</li>
<li>door geen enkele niet-concurrentie- of exclusiviteitsverbintenis gebonden te zijn die hem zou beletten de Overeenkomst uit te voeren.</li>
</ul>
<h3>3 HOOFDELIJKHEID</h3>
<p>De Vennoot is hoofdelijk met de Franchisenemer gehouden tot de uitvoering van alle verplichtingen van de Overeenkomst (artikel 21 van de Overeenkomst). De Franchisegever kan de uitvoering ervan van de ene of van de andere vorderen.</p>
<h3>4 PERSOONLIJKE BETROKKENHEID</h3>
<p>De Vennoot staat persoonlijk in voor de effectieve leiding van het Verkooppunt. Hij volgt de initiële opleiding bepaald in artikel 4.1.1 van de Overeenkomst en ziet erop toe dat het personeel van het Verkooppunt de Knowhow toepast. Hij oefent geen enkele andere beroepsactiviteit uit die hem zou beletten zich aan de uitbating van het Verkooppunt te wijden, zonder de schriftelijke toestemming van de Franchisegever.</p>
<h3>5 BEHOUD VAN DE CONTROLE OVER DE FRANCHISENEMER</h3>
<p>Gedurende de volledige looptijd van de Overeenkomst draagt de Vennoot zijn aandelen in de Franchisenemer geheel noch gedeeltelijk over, schenkt hij ze niet, brengt hij ze niet in en verpandt hij ze niet, en stemt hij niet in met enige verrichting waardoor hij de controle over de Franchisenemer zou verliezen, zonder de voorafgaande goedkeuring van de Franchisegever, volgens de procedure van de artikelen 10 en 11 van de Overeenkomst.</p>
<h3>6 VERTROUWELIJKHEID</h3>
<p>De Vennoot is persoonlijk gehouden tot de vertrouwelijkheidsverplichting bepaald in artikel 14 van de Overeenkomst, tijdens de looptijd van de Overeenkomst en na de beëindiging ervan, onder de daarin bepaalde voorwaarden.</p>
<h3>7 NIET-CONCURRENTIE EN NIET-HERAANSLUITING</h3>
<p>De Vennoot is persoonlijk gehouden tot de verbintenissen van niet-concurrentie tijdens de looptijd van de Overeenkomst en van niet-heraansluiting na de beëindiging ervan, bepaald in artikel 13 van de Overeenkomst, onder de voorwaarden, voor de duur en binnen het gebied die daarin zijn vastgelegd, ongeacht of hij alleen handelt, via een vennootschap die hij controleert of via een tussenpersoon.</p>
<h3>8 DUUR</h3>
<p>Deze overeenkomst treedt in werking bij de ondertekening van de Overeenkomst en duurt even lang als deze laatste. De artikelen 6 en 7 blijven uitwerking hebben na de beëindiging van de Overeenkomst, voor de daarin bepaalde duur.</p>
<h3>9 PERSOONSGEGEVENS</h3>
<p>De persoonsgegevens van de Vennoot worden verwerkt onder de voorwaarden van artikel 18 van de Overeenkomst.</p>
<h3>10 TOEPASSELIJK RECHT EN BEVOEGDHEID</h3>
<p>Deze overeenkomst is onderworpen aan het Belgische recht. Elk geschil met betrekking tot deze overeenkomst valt onder de bevoegdheid van de rechtsinstanties aangewezen in artikel 19 van de Overeenkomst.</p>
<p>Opgemaakt te ………………………, op {{ date_contrat }}, in drie originele exemplaren, waarbij elke partij erkent haar exemplaar te hebben ontvangen.</p>
<table><thead><tr><td><strong>De Franchisegever</strong></td><td><strong>De Vennoot</strong></td><td><strong>De Franchisenemer (tussenkomende partij)</strong></td></tr></thead><tr><td><br><br><br></td><td><br><br><br></td><td><br><br><br></td></tr></table>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Vennoot</th><th>De Franchisenemer</th></tr><tr><td></td><td></td><td></td></tr></table></div>
NLHTML,
    ],
    'convention-pret' => [
        'nom' => 'Leningsovereenkomst met waarborg',
        'defauts' => ['franchise_forme' => 'besloten vennootschap'],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<p style="text-align:center"><strong>LENINGSOVEREENKOMST MET WAARBORG</strong></p>
<p style="text-align:center"><strong>{{ pret_date }}</strong></p>
<p class="dip-intro"><strong>TUSSEN</strong></p>
<p style="white-space:pre-line">{{ preteur_texte }}</p>
<p><em>Hierna genoemd de “</em><strong><em>Kredietgever</em></strong><em>”,</em></p>
<p>ENERZIJDS,</p>
<p class="dip-intro"><strong>EN</strong></p>
<p>De {{ franchise_forme }} {{ franchise_denomination }}, met zetel te {{ franchise_siege }} en ingeschreven in de Kruispuntbank van Ondernemingen onder het nummer {{ franchise_bce }},</p>
<p><em>Hierna genoemd de “</em><strong><em>Vennootschap</em></strong><em>”,</em></p>
<p>ANDERZIJDS.</p>
<p>De Kredietgever en de Vennootschap worden hierna samen de “Partijen” en afzonderlijk een “Partij” genoemd.</p>
<p class="dip-intro"><strong>VOORAF WORDT HET VOLGENDE UITEENGEZET:</strong></p>
<p>(A) De Vennootschap heeft op {{ date_contrat }} een franchiseovereenkomst gesloten met de bv ASIMA, franchisegever van het netwerk “L’ATELIER BY” (de “Franchisegever”), opgenomen in Bijlage 1, krachtens welke de Vennootschap als franchisenemer een winkel uitbaat die bakkerij-, banketbakkerij- en traiteurproducten verkoopt.</p>
<p>(B) De Franchisegever houdt {{ pret_actions_franchiseur }} aandelen van de Vennootschap aan.</p>
<p>(C) Om de Vennootschap te begeleiden en met het oog op de financiering van {{ pret_objet }}, verbindt de Kredietgever zich ertoe het globale bedrag van {{ pret_montant }} bij wijze van lening ter beschikking van de Vennootschap te stellen.</p>
<p class="dip-intro"><strong>DIT UITEENGEZET ZIJNDE, WORDT OVEREENGEKOMEN HETGEEN VOLGT:</strong></p>
<h3>1 VOORWERP: LENING</h3>
<p>De Kredietgever leent aan de Vennootschap, die aanvaardt, een bedrag van {{ pret_montant }}, bestemd om {{ pret_objet }} te dekken in het kader van de opstart van de franchise, overeenkomstig de overeenkomst opgenomen in Bijlage 1 (de “Lening”).</p>
<h3>2 TERUGBETALINGSMODALITEITEN VAN DE LENING</h3>
<p>De aan de Vennootschap toegestane Lening brengt interest op tegen een jaarlijkse rentevoet van {{ pret_taux }}. In geval van terugbetaling in de loop van het jaar worden de interesten pro rata temporis van de verstreken periode berekend.</p>
<p>De interesten worden betaald overeenkomstig het aflossingsschema opgenomen in Bijlage 2 en via automatische domiciliëring, waarvan de machtiging is opgenomen in Bijlage 3.</p>
<p>Indien de Kredietgever de betaling ervan niet zou vorderen, worden deze interesten bij de verschuldigde hoofdsom gevoegd en brengen zij zelf interest op tegen de hierboven bepaalde rentevoet.</p>
<h3>3 WAARBORG</h3>
<p class="dip-intro">De Kredietgever, met recht van indeplaatsstelling, heeft de mogelijkheid om de nog verschuldigde bedragen om te zetten in aandelen van de Vennootschap die worden aangehouden door de volgende aandeelhouders: {{ pret_actionnaires }}, ondertekenaars van deze leningsovereenkomst:</p>
<ul>
<li>in geval van niet-nakoming van haar verplichtingen door de Vennootschap;</li>
<li>in geval van faillissement of invereffeningstelling van de Vennootschap.</li>
</ul>
<p>De modaliteiten van deze omzetting worden nader bepaald in de aandeelhoudersovereenkomst van de Vennootschap, opgenomen in Bijlage 4. In geval van omzetting wordt de Lening waarvan sprake in deze overeenkomst als terugbetaald beschouwd.</p>
<h3>4 VERVROEGDE TERUGBETALING</h3>
<p class="dip-intro">4.1 De Lening wordt evenwel opeisbaar en wordt door de Vennootschap vervroegd terugbetaald indien een van de volgende gebeurtenissen zich voordoet vóór de vervaldatum opgenomen in Bijlage 2:</p>
<p>(a) de overdracht van alle of een deel van de contractuele banden van de Vennootschap met de Kredietgever, op initiatief van de Vennootschap of van de Kredietgever;</p>
<p>(b) de volledige overdracht door de Kredietgever van zijn deelneming in de Vennootschap;</p>
<p>(c) de overdracht van de controle over de Vennootschap aan een derde;</p>
<p>(d) de toetreding van een nieuwe vennoot tot het kapitaal van de Vennootschap.</p>
<p>4.2 De Lening kan bovendien op elk ogenblik geheel of gedeeltelijk vervroegd worden terugbetaald op initiatief van de Vennootschap. Er is geen vergoeding voor vervroegde terugbetaling verschuldigd.</p>
<h3>5 TOEPASSELIJK RECHT EN BEVOEGDHEID</h3>
<p>5.1 Deze overeenkomst wordt uitsluitend beheerst door het Belgische recht en wordt overeenkomstig dat recht uitgelegd.</p>
<p>5.2 Elk geschil waartoe deze overeenkomst aanleiding zou kunnen geven, met name betreffende haar geldigheid, totstandkoming, sluiting, uitlegging of uitvoering, wordt uitsluitend voorgelegd aan de bevoegde rechtbanken van het arrondissement van de maatschappelijke zetel van de Vennootschap.</p>
<p>Opgemaakt te ………………………, op {{ pret_date }}, in evenveel originele exemplaren als er Partijen zijn, waarbij elke Partij erkent het hare te hebben ontvangen.</p>
<table><thead><tr><td style="width:33%"><strong>De Kredietgever</strong></td><td style="width:33%"><strong>De Vennootschap</strong><br>{{ franchise_denomination }}</td><td><strong>De in artikel 3 bedoelde aandeelhouders</strong></td></tr></thead><tr><td><br><br><br>Naam:<br>Titel / hoedanigheid:</td><td><br><br><br>Naam:<br>Titel / hoedanigheid:</td><td><br><br><br>Naam:<br>Titel / hoedanigheid:</td></tr></table>
<h3>BIJLAGEN</h3>
<p>Bijlage 1: Franchiseovereenkomst</p>
<p>Bijlage 2: Aflossingsschema</p>
<p>Bijlage 3: Domiciliëringsmandaat</p>
<p>Bijlage 4: Aandeelhoudersovereenkomst van de Vennootschap</p>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Kredietgever</th><th>De Vennootschap</th></tr><tr><td></td><td></td></tr></table></div>
NLHTML,
    ],
    'pacte-actionnaires' => [
        'nom' => 'Aandeelhoudersovereenkomst',
        'defauts' => ['franchise_forme' => 'besloten vennootschap', 'franchiseur_representant' => 'De heer Sam Verheyden', 'pacte_seuil_impaye' => '10.000,00 euro', 'pacte_duree' => 'negen (9)'],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<p style="text-align:center"><strong>AANDEELHOUDERSOVEREENKOMST</strong></p>
<p style="text-align:center"><strong>{{ pacte_date }}</strong></p>
<p class="dip-intro"><strong>TUSSEN</strong></p>
<p>(1) De besloten vennootschap ASIMA, met zetel te {{ franchiseur_siege }} en ingeschreven in de Kruispuntbank van Ondernemingen onder het nummer {{ franchiseur_bce }}, vertegenwoordigd door {{ franchiseur_representant }};</p>
<p><em>Hierna genoemd “</em><strong><em>ASIMA</em></strong><em>” of de “</em><strong><em>Aandeelhouder-Franchisegever</em></strong><em>”;</em></p>
<p class="dip-intro"><strong>EN</strong></p>
<p>(2) {{ associe }}, wonende te {{ adresse_domicile }};</p>
<p><em>Hierna genoemd de “</em><strong><em>Aandeelhouder-Franchisenemer</em></strong><em>”;</em></p>
<p class="dip-intro"><strong>IN AANWEZIGHEID VAN</strong></p>
<p>(3) De {{ franchise_forme }} {{ franchise_denomination }}, met zetel te {{ franchise_siege }} en ingeschreven in de Kruispuntbank van Ondernemingen onder het nummer {{ franchise_bce }}, vertegenwoordigd door {{ franchise_representant }};</p>
<p><em>Hierna genoemd de “</em><strong><em>Vennootschap</em></strong><em>”;</em></p>
<section data-si="pacte_pret=oui">
<p class="dip-intro"><strong>EN IN AANWEZIGHEID VAN</strong></p>
<p style="white-space:pre-line">(4) {{ preteur_texte }}</p>
<p><em>Hierna genoemd de “</em><strong><em>Kredietgever</em></strong><em>”;</em></p>
<p>De Partijen sub (1) tot (4) worden gezamenlijk de “Partijen” en afzonderlijk een “Partij” genoemd.</p>
</section>
<section data-si="pacte_pret=non"><p>De Partijen sub (1) tot (3) worden gezamenlijk de “Partijen” en afzonderlijk een “Partij” genoemd.</p></section>
<p class="dip-intro"><strong>WERD VOORAFGAANDELIJK UITEENGEZET HETGEEN VOLGT:</strong></p>
<p>(A) Op {{ date_contrat }} hebben de Vennootschap en de Aandeelhouder-Franchisegever een franchiseovereenkomst gesloten met betrekking tot de uitbating van een verkooppunt onder het uithangbord “L’ATELIER BY” (hierna de “Franchiseovereenkomst”), opgenomen in Bijlage 1.</p>
<p class="dip-intro">(B) {{ associe }} en ASIMA zijn op de dag van de ondertekening van deze aandeelhoudersovereenkomst (hierna de “Aandeelhoudersovereenkomst”) aandeelhouders van de Vennootschap volgens de volgende verdeling:</p>
<ul>
<li>{{ associe }} houdt {{ pacte_actions_franchise }} aandelen aan;</li>
<li>ASIMA houdt {{ pret_actions_franchiseur }} aandelen aan.</li>
</ul>
<p>(C) De minderheidsparticipatie van de Aandeelhouder-Franchisegever in de Vennootschap heeft tot doel de Aandeelhouder-Franchisegever in staat te stellen snel en doeltreffend te reageren, teneinde geen toeschouwer te blijven van een verslechterde en/of risicovolle financiële toestand van de Vennootschap bij de uitbating van de franchise.</p>
<p>(D) Met het oog op het behoud van de stabiliteit van de Vennootschap en van de duurzaamheid van de uitbating van het verkooppunt door deze laatste onder het uithangbord “L’ATELIER BY” (hierna het “Verkooppunt”), wensen de Partijen aldus een stabiel aandeelhouderschap van de Vennootschap en het bestuur ervan vast te leggen door middel van de in de Aandeelhoudersovereenkomst bepaalde afspraken en verbintenissen. De Partijen erkennen en komen overeen dat de in de Aandeelhoudersovereenkomst opgenomen afspraken eveneens in het belang van de Vennootschap worden gemaakt.</p>
<p>(E) De Vennootschap is partij bij de Aandeelhoudersovereenkomst opdat deze haar tegenstelbaar zou zijn en zij in staat zou zijn deze na te leven in de gevallen waarin deze op haar van toepassing zou zijn.</p>
<p class="dip-intro"><strong>DIT UITEENGEZET ZIJNDE, WERD OVEREENGEKOMEN HETGEEN VOLGT:</strong></p>
<h2>TITEL I: ALGEMENE BEPALINGEN</h2>
<h3>ARTIKEL 1: VOORWERP</h3>
<p class="dip-intro">1.1 Teneinde het in de punten (C) en (D) van de Preambule uiteengezette doel te bereiken, komen de Partijen overeen een systeem in te voeren dat rond de volgende drie assen functioneert:</p>
<p>(a) de Aandeelhouder-Franchisegever geniet een voorafgaande informatie over de financiële gegevens van de Vennootschap en over de elementen die haar duurzaamheid of die van de uitbating van het Verkooppunt kunnen aantasten (zie artikel 4);</p>
<p>(b) de Aandeelhouder-Franchisegever moet zijn akkoord geven over de beslissingen die belangrijk zijn voor de Vennootschap, in zoverre zij een strategisch karakter hebben of een invloed kunnen hebben op de continuïteit of de economische leefbaarheid van de Vennootschap en/of van het Verkooppunt (zie artikel 5);</p>
<p>(c) de Aandeelhouder-Franchisegever geniet een verkoopbelofte met betrekking tot de Aandelen van de Aandeelhouder-Franchisenemer in geval van aanzienlijke financiële moeilijkheden van de Vennootschap (zie artikel 6).</p>
<p>1.2 Bovenop wat voorafgaat, komen de Partijen overeen hun samenwerking in het kader van het bestuur en het beheer van de Vennootschap door de Aandeelhoudersovereenkomst te regelen.</p>
<h3>ARTIKEL 2: DEFINITIES EN INTERPRETATIE</h3>
<h4>2.1 Definities</h4>
<table>
<tr><td style="width:32%"><strong>“Toetredingsakte”</strong></td><td>betekent het model van de akte in de vorm vastgelegd in Bijlage 2;</td></tr>
<tr><td><strong>“Aandelen”</strong></td><td>betekent alle door de Vennootschap uitgegeven aandelen die de Aandeelhouders bezitten of later zouden bezitten, evenals alle aandelen die uit voornoemde aandelen zouden voortkomen of ervoor in de plaats zouden komen ten gevolge van verrichtingen van welke aard ook (splitsing, omzetting, inbreng, fusie, gedeeltelijke inbreng van activa, enz.);</td></tr>
<tr><td><strong>“Aandeelhouder”</strong></td><td>duidt elke natuurlijke persoon of rechtspersoon aan die één of meer Aande(e)l(en) aanhoudt en die de Aandeelhoudersovereenkomst heeft ondertekend of er later toe zou toetreden;</td></tr>
<tr><td><strong>“Bestuurder(s)”</strong></td><td>duidt één of meer leden van de raad van bestuur aan;</td></tr>
<tr><td><strong>“Bijlagen”</strong></td><td>betekent de bijlagen bij de Aandeelhoudersovereenkomst;</td></tr>
<tr><td><strong>“Overdracht”</strong></td><td>betekent elke verrichting die rechtstreeks of onrechtstreeks tot voorwerp of tot gevolg heeft de overgang van de eigendom of van het economisch voordeel van één of meer Aande(e)l(en) of van elk ander aan één of meer Aande(e)l(en) verbonden recht (zoals het stemrecht of het recht op dividend), elke vorm van opsplitsing van de eigendom van één of meer Aande(e)l(en), ten bezwarende of ten kosteloze titel, onder levenden of ingevolge overlijden, ongeacht of dit gebeurt, zonder dat deze opsomming beperkend is, door verkoop, schenking, erfopvolging, ruil, certificering, inbreng, inbreng van een algemeenheid, inbreng van een bedrijfstak, fusie, splitsing of elke andere vorm van overgang onder algemene titel; het werkwoord “overdragen” wordt dienovereenkomstig uitgelegd;</td></tr>
<tr><td><strong>“Overnemer”</strong></td><td>duidt één of meer begunstigden van een Overdracht aan, al dan niet in onderling overleg handelend en al dan niet voorafgaandelijk Aandeelhouder van de Vennootschap;</td></tr>
<tr><td><strong>“Belangrijke beslissingen”</strong></td><td>duidt aan (i) elke beslissing van de Aandeelhouders die een wijziging van de Statuten kan meebrengen, (ii) elke beslissing betreffende de uitkering van dividenden, (iii) elke beslissing betreffende de Overdracht van de door de Vennootschap in een derde vennootschap aangehouden Aandelen of betreffende het nemen van een participatie door de Vennootschap in een derde vennootschap en (iv) elke beslissing betreffende de oprichting van een dochtervennootschap door de Vennootschap, het in huur-beheer geven van de handelszaak, de overdracht van de handelszaak, de fusie of nog de stopzetting van de activiteiten van de Vennootschap of van haar dochtervennootschappen;</td></tr>
<tr><td><strong>“Voorkooprecht”</strong></td><td>heeft de betekenis bedoeld in artikel 7.3;</td></tr>
<tr><td><strong>“Dochtervennootschap(pen)”</strong></td><td>betekent een vennootschap en/of de vennootschappen waarin de Vennootschap een controlebevoegdheid heeft in de zin van artikel 1:16 van het Wetboek van vennootschappen en verenigingen;</td></tr>
<tr><td><strong>“Groep”</strong></td><td>betekent de Vennootschap en haar Dochtervennootschappen;</td></tr>
<tr><td><strong>“Kennisgeving van Overdracht”</strong></td><td>betekent de kennisgeving zoals bedoeld in artikel 7.2.3;</td></tr>
<tr><td><strong>“Kennisgeving van het Voorkooprecht”</strong></td><td>heeft de betekenis bepaald in artikel 7.3.2;</td></tr>
<tr><td><strong>“Bieder”</strong></td><td>heeft de betekenis bepaald in artikel 7.2.1;</td></tr>
<tr><td><strong>“Aandeelhoudersovereenkomst”</strong></td><td>betekent deze aandeelhoudersovereenkomst, met inbegrip van haar Bijlagen;</td></tr>
<tr><td><strong>“Participatie”</strong></td><td>duidt de uitgegeven Aandelen aan waarvan elke Aandeelhouder houder is in het kapitaal van de Vennootschap, in verhouding tot het totale aantal uitgegeven Aandelen op het ogenblik van de gebeurtenis en van de berekening van het niveau van die Participatie;</td></tr>
<tr><td><strong>“Overdrachtsprijs”</strong></td><td>heeft de betekenis bepaald in artikel 7.2.3;</td></tr>
<tr><td><strong>“Vennootschap”</strong></td><td>betekent de {{ franchise_forme }} {{ franchise_denomination }} met zetel te {{ franchise_siege }} en ingeschreven in de Kruispuntbank van Ondernemingen onder het nummer {{ franchise_bce }};</td></tr>
<tr><td><strong>“Statuten”</strong></td><td>betekent de statuten van de Vennootschap;</td></tr>
<tr><td><strong>“Derde”</strong></td><td>duidt elke persoon aan die de Aandeelhoudersovereenkomst niet heeft ondertekend;</td></tr>
<tr><td><strong>“Effecten”</strong></td><td>duidt aan (i) de Aandelen, (ii) alle door de Vennootschap uitgegeven effecten die onmiddellijk of op termijn recht geven op een deel van het maatschappelijk kapitaal of van de stemrechten van de Vennootschap, met name en zonder dat deze opsomming beperkend is, door omzetting, terugbetaling, inschrijving, aanbieding of uitoefening van een warrant, en (iii) elk recht van toekenning, van inschrijving of van voorrang met betrekking tot deze Aandelen en effecten.</td></tr>
</table>
<p>2.2 De in de Aandeelhoudersovereenkomst in het meervoud gebruikte termen en uitdrukkingen hebben, behoudens andersluidende bepaling, dezelfde betekenis als wanneer zij in het enkelvoud worden gebruikt, en omgekeerd.</p>
<p>2.3 In de Aandeelhoudersovereenkomst wordt, behoudens andersluidende vermelding, elke verwijzing naar een artikel, sub-artikel of bijlage beschouwd als een verwijzing naar een artikel, sub-artikel of bijlage van de Aandeelhoudersovereenkomst.</p>
<p>2.4 De Bijlagen maken integraal deel uit van de Aandeelhoudersovereenkomst.</p>
<p>2.5 De in de Aandeelhoudersovereenkomst bedoelde termijnen worden berekend van middernacht tot middernacht. Zij worden berekend vanaf de dag na de dag van de akte of van de gebeurtenis die ze doet ingaan. De vervaldag is in de termijn begrepen. Wanneer de vervaldag een zaterdag, een zondag of een wettelijke feestdag in België is, wordt hij verschoven naar de eerstvolgende werkdag. Alle termijnen worden berekend in kalenderdagen, behoudens andersluidende bepaling van de Aandeelhoudersovereenkomst. De in maanden of jaren vastgestelde termijnen worden berekend van de zoveelste tot de dag vóór de zoveelste.</p>
<p>2.6 Door het gebruik van de uitdrukking “zal zijn beste inspanningen leveren” (of elke gelijkwaardige of daarvan afgeleide uitdrukking) in de Aandeelhoudersovereenkomst, beogen de Partijen te verwijzen naar het Belgischrechtelijke begrip “inspanningsverbintenis”.</p>
<p>2.7 Door het gebruik van de uitdrukking “zal ervoor zorgen dat” of “zal erop toezien dat” (of elke gelijkwaardige of daarvan afgeleide uitdrukking) in de Aandeelhoudersovereenkomst, beogen de Partijen te verwijzen naar het Belgischrechtelijke begrip “sterkmaking”.</p>
<p>2.8 De titels van de artikelen en sub-artikelen hebben enkel tot doel het lezen van en het verwijzen naar andere artikelen of sub-artikelen van de Aandeelhoudersovereenkomst te vergemakkelijken. Zij bepalen, beperken of beschrijven op geen enkele wijze de draagwijdte of de inhoud van de artikelen of sub-artikelen waarop zij betrekking hebben.</p>
<p>2.9 De paragrafen in cursief zijn een weergave van de bepalingen van de Statuten waarvan door de Aandeelhoudersovereenkomst niet zou worden afgeweken.</p>
<h2>TITEL II: AANDEELHOUDERSCHAP VAN DE VENNOOTSCHAP</h2>
<h3>ARTIKEL 3: HOUDERS, VORM EN AAN DE AANDELEN VERBONDEN RECHTEN</h3>
<p>3.1 Het aandeelhouderschap van de Vennootschap is op de datum van de Aandeelhoudersovereenkomst als volgt verdeeld:</p>
<table><thead><tr><td><strong>Aandeelhouders</strong></td><td style="width:26%"><strong>Aandelen</strong></td><td style="width:22%"><strong>Percentage</strong></td></tr></thead>
<tr><td>ASIMA</td><td>{{ pret_actions_franchiseur }} aandelen</td><td>{{ pacte_part_franchiseur }}</td></tr>
<tr><td>{{ associe }}</td><td>{{ pacte_actions_franchise }} aandelen</td><td>{{ pacte_part_franchise }}</td></tr>
</table>
<p>3.2 Alle Aandelen genieten identieke rechten, onder voorbehoud van de bepalingen van de Aandeelhoudersovereenkomst of van de Statuten.</p>
<h2>TITEL III: SYSTEEM VAN BESTUUR EN BESCHERMING</h2>
<h3>ARTIKEL 4: VOORAFGAANDE INFORMATIE VAN DE AANDEELHOUDER-FRANCHISEGEVER OVER DE FINANCIËLE GEGEVENS</h3>
<p>4.1 De Aandeelhouder-Franchisenemer verbindt zich ertoe en maakt zich sterk dat de Vennootschap de hierna beschreven informatie en documenten aan de Aandeelhouder-Franchisegever meedeelt volgens de volgende modaliteiten:</p>
<p><u>(a) De financiële documenten</u></p>
<p>De Vennootschap deelt elk jaar, binnen de honderdtwintig (120) dagen na de afsluiting van het boekjaar, het volgende mee: een jaarverslag, de jaarrekening van de Vennootschap en het voorlopige budget van het volgende boekjaar.</p>
<p>Bovendien deelt de Vennootschap, binnen de zestig (60) dagen na het einde van het eerste semester van het boekjaar, aan de Aandeelhouder-Franchisegever een halfjaarlijkse boekhoudkundige staat van de Vennootschap mee, bestaande uit een balans en een gedetailleerde resultatenrekening. Indien deze boekhoudkundige staat een negatief kassaldo en een negatief halfjaarlijks resultaat vertoont, deelt de Vennootschap eveneens een voorlopig kasplan voor het tweede semester van dat boekjaar mee.</p>
<p><u>(b) De strategische informatie</u></p>
<p>De Vennootschap deelt aan de Aandeelhouder-Franchisegever elke informatie en elke beslissing mee die betrekking heeft op elke belangrijke situatie of gebeurtenis die (i) een aanzienlijk nadelig effect kan hebben op de verdeling of de structuur van het aandeelhouderschap van de Vennootschap, (ii) aanzienlijke verliezen voor de Vennootschap kan veroorzaken, (iii) de uitvoering van de Franchiseovereenkomst in het gedrang kan brengen of (iv) de uitbating van het Verkooppunt in gevaar kan brengen.</p>
<p>In het bijzonder moet de Aandeelhouder-Franchisegever door de Vennootschap worden ingelicht over het volledige gebruik van de door één van de banken van de Vennootschap toegestane kaskredietlijn, wanneer dit volledige gebruik samengaat met een onbetaalde schuld van de Vennootschap van meer dan {{ pacte_seuil_impaye }} (met name schulden aan leveranciers, verhuurder, franchisegever, sociale schulden, enz.).</p>
<h3>ARTIKEL 5: NOODZAAK VAN HET AKKOORD VAN DE AANDEELHOUDER-FRANCHISEGEVER OVER DE BELANGRIJKE BESLISSINGEN</h3>
<p>5.1 De Aandeelhouder-Franchisenemer verbindt zich ertoe het akkoord van de Aandeelhouder-Franchisegever te verkrijgen bij het nemen van Belangrijke beslissingen, volgens de modaliteiten bepaald in de sub-artikelen 5.2 en volgende.</p>
<p>5.2 Wanneer het nemen van een Belangrijke beslissing wordt overwogen, moet de Aandeelhouder-Franchisenemer de Aandeelhouder-Franchisegever verplicht raadplegen ten minste vijftien (15) dagen vóór de geplande datum van verwezenlijking van de verrichting, door hem vooraf alle documenten te bezorgen die nodig zijn voor het onderzoek van de kwestie. De documenten worden bezorgd per aangetekende brief met ontvangstbevestiging en per e-mail.</p>
<p>5.3 Het akkoord van de Aandeelhouder-Franchisegever over de Belangrijke beslissingen wordt meegedeeld met elk schriftelijk middel.</p>
<p>5.4 Bij gebrek aan antwoord van de Aandeelhouder-Franchisegever binnen de veertien (14) dagen na ontvangst van de in artikel 5.2 vermelde documenten, wordt de Aandeelhouder-Franchisegever geacht zijn akkoord te hebben gegeven voor het nemen van de Belangrijke beslissing.</p>
<p>5.5 In elk geval verbinden de Partijen zich ertoe niet te vragen dat ontwerpbesluiten betreffende Belangrijke beslissingen die niet vooraf de toestemming van de Aandeelhouder-Franchisegever hebben verkregen, op de agenda van een algemene vergadering worden geplaatst.</p>
<h3>ARTIKEL 6: VERKOOPBELOFTE TEN GUNSTE VAN DE AANDEELHOUDER-FRANCHISEGEVER (OF AANKOOPOPTIE)</h3>
<h4>6.1 De gevallen van uitvoering van de verkoopbelofte</h4>
<p class="dip-intro">6.1.1 De Aandeelhouder-Franchisegever heeft de mogelijkheid om de bepalingen van dit artikel 6 betreffende de verkoopbelofte te zijnen gunste uit te voeren in de volgende gevallen:</p>
<p>(a) in geval van volledig gebruik van de door één van de banken van de Vennootschap toegestane kaskredietlijn en van ten minste één onbetaalde schuld van de Vennootschap van meer dan {{ pacte_seuil_impaye }} (met name schulden aan leveranciers, verhuurder, franchisegever, fiscale en sociale schulden, enz.) (cumulatieve voorwaarden);</p>
<p>(b) in geval van staking van betaling, faillissement of insolventie van de Vennootschap, of indien op het vermogen van de Vennootschap uitvoerend beslag wordt gelegd ten gunste van een derde;</p>
<p class="dip-intro">(c) in geval van beëindiging van de Franchiseovereenkomst om één van de volgende redenen:</p>
<ul>
<li>niet-hernieuwing van de Franchiseovereenkomst;</li>
<li>beëindiging door de Vennootschap om welke beëindigingsgrond ook;</li>
<li>beëindiging door de Aandeelhouder-Franchisegever wegens een tekortkoming van de Vennootschap of van de Aandeelhouder-Franchisenemer aan de Franchiseovereenkomst;</li>
</ul>
<p>(d) de Vennootschap heeft beslist de uitbating van het Verkooppunt stop te zetten;</p>
<p>(e) in geval van overdracht van de Aandelen die een wijziging van de meerderheidsaandeelhouder meebrengt, in geval van ontslag of afzetting van de Aandeelhouder-Franchisenemer in zijn hoedanigheid van bestuurder, en wanneer een derde die niet door de Aandeelhouder-Franchisegever is aanvaard of die de Aandeelhoudersovereenkomst niet heeft ondertekend, tot het kapitaal van de Vennootschap toetreedt;</p>
<section data-si="pacte_pret=oui">
<p>(f) in geval van niet-naleving van de in artikel 4.1 bedoelde mededelingsplicht (mededeling van de financiële gegevens), binnen een termijn van acht (8) dagen na de zonder gevolg gebleven ingebrekestelling die de Aandeelhouder-Franchisegever per aangetekende brief met ontvangstbevestiging heeft verstuurd;</p>
<p>(g) in geval van niet-naleving door de Vennootschap van de modaliteiten en verplichtingen vastgelegd in de Leningsovereenkomst betreffende de door de Kredietgever toegekende lening, opgenomen in Bijlage 3.</p>
</section>
<section data-si="pacte_pret=non">
<p>(f) in geval van niet-naleving van de in artikel 4.1 bedoelde mededelingsplicht (mededeling van de financiële gegevens), binnen een termijn van acht (8) dagen na de zonder gevolg gebleven ingebrekestelling die de Aandeelhouder-Franchisegever per aangetekende brief met ontvangstbevestiging heeft verstuurd.</p>
</section>
<h4>6.2 Modaliteiten van uitoefening van de aankoopoptie door de Aandeelhouder-Franchisegever</h4>
<p>6.2.1 Indien één van de in artikel 6.1.1 uiteengezette gevallen zich voordoet, stemt de Aandeelhouder-Franchisenemer ermee in al zijn Aandelen te koop aan te bieden aan de Aandeelhouder-Franchisegever, zonder dat deze verbintenis voor deze laatste een verplichting inhoudt om die Aandelen te kopen.</p>
<p class="dip-intro">6.2.2 De modaliteiten zijn de volgende:</p>
<p>(a) De Aandeelhouder-Franchisegever geeft kennis van zijn wil om de aankoopoptie op de Aandelen van de Aandeelhouder-Franchisenemer te lichten, op elk ogenblik gedurende een periode van twaalf (12) maanden na het zich voordoen van één van de in artikel 6.1.1 opgesomde gebeurtenissen.</p>
<p>(b) Indien de Aandeelhouder-Franchisegever de aankoopoptie licht, verbindt hij zich er onvoorwaardelijk toe de prijs van de onder verkoopbelofte vallende Aandelen te betalen binnen de vijfenveertig (45) dagen na de kennisgeving van de lichting en, in voorkomend geval, het saldo van de schuldvordering in rekening-courant aan de Aandeelhouder-Franchisenemer, en dit per bankoverschrijving.</p>
<p>(c) De Aandeelhouder-Franchisenemer moet dan aan de Aandeelhouder-Franchisegever een geldig opgestelde en behoorlijk ondertekende overdrachtsopdracht overhandigen betreffende al zijn Aandelen van de Vennootschap, gelijktijdig met de betaling van de prijs van de onder verkoopbelofte vallende Aandelen en, in voorkomend geval, van de prijs van het saldo van de schuldvordering in rekening-courant aan de Aandeelhouder-Franchisenemer.</p>
<p>(d) Voor de berekening van de waardering van de Aandelen worden de Behoefte aan bedrijfskapitaal (BBK) en de Netto kaspositie berekend op basis van de laatste boekhoudkundige staat van de Vennootschap waarover de Aandeelhouder-Franchisegever beschikt. Het gemiddelde van de 3 laatste Bruto Exploitatieoverschotten wordt berekend zonder rekening te houden met de laatste tussentijdse boekhoudkundige staat van de Vennootschap. Indien de Vennootschap op de datum van de waardering geen 3 opeenvolgende jaarrekeningen heeft opgesteld, worden enkel de bestaande rekeningen in aanmerking genomen voor de bepaling van het referentiegemiddelde.</p>
<p>(e) In geval van tekortkoming van de Aandeelhouder-Franchisenemer bij de uitvoering van dit artikel, geven de Aandeelhouder(s)-Franchisenemer(s) een mandaat van gemeenschappelijk belang aan de wettelijke vertegenwoordiger van de Vennootschap om in hun naam de overdrachtsopdracht voor de onder verkoopbelofte vallende Aandelen te ondertekenen ter uitvoering van de belofte, op voorwaarde dat de prijs hun wordt betaald indien zij hun bankrekeningnummer hebben meegedeeld, of te hunnen gunste wordt geconsigneerd bij de Deposito- en Consignatiekas of op de derdenrekening (kwaliteitsrekening) van de advocaat van de Aandeelhouder-Franchisegever.</p>
<p>(f) In geval van overlijden van een Aandeelhouder-Franchisenemer die door de verkoopbelofte gebonden is, zijn zijn erfgenamen of rechthebbenden, ook al zijn zij minderjarig of handelingsonbekwaam, hoofdelijk en ondeelbaar gehouden tot de uitvoering van de verplichtingen van de verkoopbelofte voor rekening van de overleden Aandeelhouder-Franchisenemer, waarbij de Aandeelhouder-Franchisegever nu reeds wordt vrijgesteld van de betekening bedoeld in artikel 877 van het Burgerlijk Wetboek.</p>
<p>6.2.3 De Aandeelhouder-Franchisenemer verbindt zich er onherroepelijk toe de onder verkoopbelofte vallende Aandelen die hij in het kapitaal van de Vennootschap aanhoudt aan de Aandeelhouder-Franchisegever over te dragen, en dit onder de in dit artikel bedoelde voorwaarden.</p>
<p style="color:#B42318">6.2.4 De Aandeelhouder-Franchisegever heeft de mogelijkheid de verkoopprijs te betalen door elke rechtstreekse of onrechtstreekse schuldvordering die hij op de Vennootschap zou hebben, over te dragen aan de Aandeelhouder-Franchisenemer, die dit aanvaardt. Dit bedrag wordt in mindering gebracht van de verkoopprijs en de schuldvordering wordt ten aanzien van de Vennootschap als terugbetaald beschouwd.</p>
<h4>6.3 Verkoopprijs van de onder verkoopbelofte vallende Aandelen</h4>
<p class="dip-intro">6.3.1 De verkoopprijs van de onder verkoopbelofte vallende Aandelen aan de Aandeelhouder-Franchisegever (hierna de “Verkoopprijs van de Aandelen onder belofte”) is gelijk aan:</p>
<p style="text-align:center"><strong>N × Referentiewaardering</strong></p>
<p class="dip-intro">waarbij N de verhouding is van de onder verkoopbelofte vallende Aandelen tot het totale aantal Aandelen:</p>
<p style="text-align:center">N = Aantal onder verkoopbelofte vallende Aandelen ÷ Aantal Aandelen die het maatschappelijk kapitaal van de Vennootschap vormen</p>
<p class="dip-intro">en waarbij de Referentiewaardering wordt bepaald door:</p>
<p style="text-align:center">({{ pacte_multiple_ebe }} × gemiddelde van de 3 laatste Bruto Exploitatieoverschotten van de Vennootschap) + Behoefte aan bedrijfskapitaal (BBK) + Netto kaspositie.</p>
<section data-si="pacte_pret=oui"><p>De Aandeelhouder-Franchisegever heeft eveneens de mogelijkheid de verkoopprijs te betalen door de schuldvordering die de Kredietgever of de Aandeelhouder-Franchisegever krachtens de Leningsovereenkomst (Bijlage 3) op de Vennootschap heeft, over te dragen aan de Aandeelhouder-Franchisenemer, die dit aanvaardt, met dien verstande dat de verkoopprijs in geen geval lager mag zijn dan het bedrag van het nog verschuldigde saldo van de door de Kredietgever of de Aandeelhouder-Franchisegever aan de Vennootschap toegekende lening; de Aandeelhouder-Franchisenemer verbindt zich ertoe, indien nodig, het aan de Aandeelhouder-Franchisegever of aan de Kredietgever verschuldigde bedrag terug te betalen na verrekening tussen het nog verschuldigde saldo van de lening en de verkoopprijs van de Aandelen. <span style="color:#B42318">Wanneer de Kredietgever niet de Aandeelhouder-Franchisegever is, wordt het bedrag van de lening waarvan de schuldvordering aldus wordt overgedragen, geacht door de Vennootschap ten belope van dat bedrag te zijn terugbetaald.</span></p></section>
<p>Op verzoek van de Aandeelhouder-Franchisegever is de Vennootschap verplicht hem een tussentijdse boekhoudkundige staat van minder dan drie maanden oud mee te delen, opgesteld door een accountant.</p>
<p>Bij gebrek aan mededeling van deze staat aan de Aandeelhouder-Franchisegever binnen een termijn van vijftien (15) dagen na zijn verzoek, verbindt de Aandeelhouder-Franchisenemer zich ertoe de overdracht van zijn Aandelen aan de Aandeelhouder-Franchisegever te regulariseren overeenkomstig artikel 6.2.2. Het bedrag van de Verkoopprijs wordt door de Aandeelhouder-Franchisegever gestort op een rubriekrekening bij elke bankinstelling die deze opdracht aanvaardt.</p>
<p style="color:#B42318">Zodra de gevraagde staat aan de Aandeelhouder-Franchisegever is meegedeeld, actualiseert de Aandeelhouder-Franchisegever de waardering van de BBK en van de Netto kaspositie. Het bedrag van de Verkoopprijs wordt aldus herberekend. De Aandeelhouder-Franchisegever verbindt zich ertoe de Verkoopprijs te betalen uiterlijk binnen een termijn van vijfenveertig (45) dagen te rekenen vanaf de ontvangst van de boekhoudkundige staat.</p>
<p class="dip-intro">Indien, na verloop van een termijn van vier (4) maanden te rekenen vanaf het verzoek van de Aandeelhouder-Franchisegever, de boekhoudkundige staat nog steeds niet aan de Aandeelhouder-Franchisegever is meegedeeld, actualiseren de Partijen de Verkoopprijs door ervan uit te gaan dat de som van de BBK en de Netto kaspositie een negatieve waarde vertegenwoordigt, zodanig dat:</p>
<p style="text-align:center">({{ pacte_multiple_ebe }} × gemiddelde van de 3 laatste Bruto Exploitatieoverschotten) + (BBK + Netto kaspositie) = 0.</p>
<p>De Aandeelhouder-Franchisegever kan van de bankinstelling verkrijgen dat de Verkoopprijs hem wordt uitbetaald.</p>
<p class="dip-l3">6.3.2 Onenigheid over de waardering van de onder verkoopbelofte vallende Aandelen</p>
<p>Bij gebrek aan akkoord over de berekening van de elementen die de waardering van de onder verkoopbelofte vallende Aandelen vormen, kan elk van de Partijen een deskundige aanwijzen (hierna de “Deskundige”), belast met de berekening van deze elementen en oordelend onder de voorwaarden van de artikelen 962 en volgende van het Gerechtelijk Wetboek. De Deskundige is gehouden zich te schikken naar de bovenstaande formule; zijn opdracht bestaat erin de onenigheid tussen de Partijen over de berekening van de elementen van de waardering te beslechten, en niet de Verkoopprijs te ramen volgens andere economische criteria dan die van voornoemde formule.</p>
<p>De Deskundige wordt in onderling akkoord aangewezen binnen een termijn van vijftien (15) werkdagen te rekenen vanaf het ontstaan van het geschil over de vaststelling van de Verkoopprijs of, bij gebrek aan aanwijzing binnen die termijn, door de Voorzitter van de Ondernemingsrechtbank van de zetel van de Vennootschap, zetelend zoals in kort geding, op verzoek van de meest gerede Partij.</p>
<p>De Partijen verbinden zich ertoe zich te schikken naar de beslissing van de Deskundige over de Verkoopprijs. De kosten en uitgaven verbonden aan de aanstelling van de Deskundige worden in gelijke delen tussen de Partijen verdeeld.</p>
<h2>TITEL IV: OVERDRACHT VAN AANDELEN</h2>
<h3>ARTIKEL 7: OVERDRACHTEN VAN AANDELEN</h3>
<h4>7.1 Toegelaten overdracht</h4>
<p>7.1.1 De Partijen komen overeen dat zij van rechtswege hun Aandelen mogen overdragen aan een vennootschap waarover zij de controle hebben in de zin van het Wetboek van vennootschappen en verenigingen, mits eenvoudige kennisgeving aan de andere Partijen en toetreding van de overnemende vennootschap tot deze Aandeelhoudersovereenkomst.</p>
<p>7.1.2 Deze overdracht is strikt onderworpen aan het sluiten van een voorafgaand akkoord tussen de vennootschap die de Aandelen overneemt en de andere Partijen dan de overdragende Partij, krachtens hetwelk de overnemende vennootschap gehouden is haar Aandelen op eerste verzoek aan de Partijen terug te verkopen, tegen dezelfde prijsvoorwaarden, indien de overdragende Partij niet langer de controle over de overnemende vennootschap zou hebben. De overdragende Partij verbindt zich ertoe een dergelijk verlies van controle spontaan en onverwijld ter kennis te brengen van de andere Partijen.</p>
<p>7.1.3 De Partijen komen overeen dat zij hun Aandelen eveneens van rechtswege onderling tussen Aandeelhouders mogen overdragen.</p>
<h4>7.2 Goedkeuring</h4>
<p>7.2.1 Elke Overdracht van Effecten door een Aandeelhouder (hierna de “Overdragende Aandeelhouder”) aan een derde (hierna de “Bieder”) is onderworpen aan de eenparige goedkeuring van de Aandeelhouders.</p>
<p>7.2.2 De erfgenamen en legatarissen die krachtens de Statuten niet van rechtswege Aandeelhouder worden, zijn gehouden volgens dezelfde formaliteiten de goedkeuring van de Aandeelhouders te vragen.</p>
<p class="dip-intro">7.2.3 De Overdragende Aandeelhouder moet per aangetekende brief, per gewone brief of per e-mail aan het e-mailadres van de Vennootschap een kennisgeving richten (de “Kennisgeving van Overdracht”) die de volgende elementen bevat:</p>
<p>(a) het aantal aangeboden Effecten;</p>
<p>(b) de naam, de voornaam, het beroep en het adres van de Bieder, evenals de identiteit van de natuurlijke personen die in laatste instantie de controle over de Bieder uitoefenen;</p>
<p>(c) de datum van verwezenlijking van de Overdracht;</p>
<p>(d) de voorgestelde prijs (hierna de “Overdrachtsprijs”) en een gedetailleerde beschrijving van alle andere financiële voorwaarden;</p>
<p>(e) de financiële of andere banden die, in voorkomend geval, tussen de Overdragende Aandeelhouder en de Bieder bestaan;</p>
<p>(f) alle door de Bieder te goeder trouw voorgestelde voorwaarden en modaliteiten van Overdracht;</p>
<p>(g) een vaste en onherroepelijke verbintenis van de Bieder om tot de Aandeelhoudersovereenkomst toe te treden indien de Overdracht te zijnen gunste wordt verwezenlijkt, in bewoordingen die identiek zijn aan het model van Toetredingsakte in Bijlage 2.</p>
<p>7.2.4 De goedkeuring van de Bieder vloeit voort uit een beslissing van de algemene vergadering, die moet plaatsvinden binnen de vijfenveertig (45) dagen na ontvangst van de Kennisgeving van Overdracht, met eenparigheid van stemmen. De raad van bestuur geeft uiterlijk binnen de vijf (5) dagen na het verstrijken van voornoemde termijn van vijfenveertig (45) dagen kennis van de beslissing van de algemene vergadering van de Vennootschap aan de Overdragende Aandeelhouder, per aangetekende brief met ontvangstbevestiging of per persoonlijk overhandigde brief.</p>
<p>7.2.5 Indien de Overdracht wordt goedgekeurd, is zij onderworpen aan het in artikel 7.3 bepaalde Voorkooprecht.</p>
<p>7.2.6 Indien de Overdracht niet wordt goedgekeurd, moet de Overdragende Aandeelhouder binnen een termijn van tien (10) dagen te rekenen vanaf de kennisgeving van de weigering van goedkeuring, aan de Vennootschap per aangetekende brief met ontvangstbevestiging of per persoonlijk overhandigde brief gericht aan de raad van bestuur meedelen of hij van zijn voorgenomen Overdracht afziet. Bij gebrek aan afstand binnen voornoemde termijn wordt de Overdragende Aandeelhouder geacht de verrichting te willen voortzetten.</p>
<p>7.2.7 Indien de Overdragende Aandeelhouder geen afstand doet, is de raad van bestuur gehouden, binnen een termijn van vier (4) maanden te rekenen vanaf de kennisgeving van de weigering, de Aandelen die het voorwerp van de Overdracht uitmaken (de “Aangeboden Aandelen”) te laten verwerven, hetzij door de Vennootschap, hetzij door de Aandeelhouders. Deze door de raad van bestuur besliste overdracht is onderworpen aan de procedure van het Voorkooprecht ten gunste van de andere Aandeelhouders zoals georganiseerd in artikel 7.3 hierna.</p>
<p>7.2.8 Indien de raad van bestuur de Aandelen die het voorwerp van de Overdracht uitmaken niet binnen voornoemde termijn van vier (4) maanden door de Vennootschap of door één of meer Aandeelhouder(s) heeft laten terugkopen, mag de Overdragende Aandeelhouder tot de voorgenomen Overdracht overgaan, evenwel op voorwaarde dat deze Overdracht uiterlijk plaatsvindt binnen een termijn van twintig (20) dagen na het verstrijken van de hierboven bedoelde termijn van vier (4) maanden. De voorgenomen Overdracht mag enkel worden verricht onder de in de Kennisgeving van Overdracht vermelde voorwaarden.</p>
<p>7.2.9 De Overdragende Aandeelhouder moet bovendien de Vennootschap binnen een termijn van twee (2) dagen te rekenen vanaf de verwezenlijking van de Overdracht in kennis stellen van die verwezenlijking en van de voorwaarden van die Overdracht. Indien de Overdracht bij het verstrijken van de hiervoor vermelde termijn van twintig (20) dagen niet is verwezenlijkt, evenals in geval van wijziging van de in de Kennisgeving van Overdracht vermelde voorwaarden, moet de in dit artikel uiteengezette Overdrachtsprocedure volledig worden herhaald, waarbij een nieuwe Kennisgeving van Overdracht dezelfde rechten en verplichtingen doet ontstaan als een nieuw voornemen tot Overdracht.</p>
<h4>7.3 Voorkooprecht</h4>
<p>7.3.1 Wanneer een Overdracht overeenkomstig artikel 7.2 van de Aandeelhoudersovereenkomst door de algemene vergadering wordt goedgekeurd, geldt de door de Overdragende Aandeelhouder gedane Kennisgeving van Overdracht als onherroepelijk aanbod tot Overdracht gedurende een periode van vijfenveertig (45) dagen te rekenen vanaf de kennisgeving van de beslissing tot goedkeuring van de Bieder. Er wordt dan een Voorkooprecht geopend ten gunste van de andere Aandeelhouders van de Vennootschap.</p>
<p>7.3.2 Daartoe stuurt de raad van bestuur, per e-mail met ontvangstbevestiging, binnen een termijn van vijf (5) dagen te rekenen vanaf de kennisgeving van de goedkeuring van de Overdracht door de algemene vergadering, de Kennisgeving van Overdracht naar alle Aandeelhouders en nodigt hij hen uit hun Voorkooprecht uit te oefenen (de “Kennisgeving van het Voorkooprecht”) op alle of een deel van de Aangeboden Aandelen. De uitoefening van het Voorkooprecht gebeurt door het versturen van een aangetekende brief of een e-mail met ontvangstbevestiging aan de raad van bestuur en aan de Overdragende Aandeelhouder (de “Kennisgeving van Voorkoop”) binnen een termijn van maximaal vijfenveertig (45) kalenderdagen te rekenen vanaf de verzending van de Kennisgeving van het Voorkooprecht, met dien verstande dat, indien alle Aandeelhouders vóór het verstrijken van deze termijn van vijfenveertig (45) dagen kennis geven van hun wil om hun Voorkooprecht al dan niet uit te oefenen, deze kortere termijn van toepassing is. De Kennisgeving van Voorkoop vermeldt het aantal Aandelen dat de Aandeelhouder die het Voorkooprecht uitoefent wenst te verwerven. Na het verstrijken van deze termijn van vijfenveertig (45) kalenderdagen wordt elke Aandeelhouder die geen kennis heeft gegeven van zijn wil om de Aandelen te verwerven, geacht afstand te hebben gedaan van zijn Voorkooprecht.</p>
<p>7.3.3 De Aandeelhouder(s) die hun Voorkooprecht hebben uitgeoefend, zijn gehouden de Overdrachtsprijs te betalen binnen een termijn van vijfenveertig (45) dagen, behoudens een rechtstreeks tussen de betrokken Aandeelhouders gesloten akkoord om een ander bedrag vast te stellen. De Overdragende Aandeelhouder is gehouden, tegen betaling van de prijs, de Aandelen aan deze Aandeelhouder(s) over te dragen.</p>
<p>7.3.4 Het Voorkooprecht is enkel van toepassing indien op alle Aangeboden Aandelen is ingeschreven door de Aandeelhouders die hun Voorkooprecht hebben uitgeoefend.</p>
<p>7.3.5 Voor de toepassing van dit artikel geldt dat, indien meerdere Aandeelhouders hun Voorkooprecht wensen uit te oefenen op alle Aangeboden Aandelen of op een totaal aantal Aandelen dat groter is dan het aantal Aangeboden Aandelen, hun Voorkooprecht wordt uitgeoefend in verhouding tot de Aandelen die zij in de Vennootschap aanhouden.</p>
<p>7.3.6 In geval van een overdracht van Aandelen die krachtens de artikelen 7.1 en 7.2 van de goedkeuringsprocedure is vrijgesteld, deelt de Overdragende Aandeelhouder per aangetekende brief aan de raad van bestuur alle gegevens van de in artikel 7.2 bedoelde Kennisgeving van Overdracht mee, zodat de andere Aandeelhouders hun Voorkooprecht kunnen uitoefenen. De raad van bestuur bezorgt deze Kennisgeving van Overdracht binnen de vijf (5) dagen na ontvangst ervan aan alle Aandeelhouders en de in dit artikel uiteengezette voorkoopprocedure is mutatis mutandis van toepassing.</p>
<h3>ARTIKEL 8: NEGATIEVE ZEKERHEID</h3>
<p>8.1 De Aandeelhouders verbinden zich ertoe hun Effecten niet in pand te geven en er geen enkele zekerheid op te vestigen.</p>
<h3>ARTIKEL 9: GEMEENSCHAPPELIJKE BEPALINGEN VOOR DE ARTIKELEN 7.2 EN 7.3</h3>
<h4>9.1 Overdracht van de Aandelen</h4>
<p class="dip-intro">9.1.1 Indien het in artikel 7.3 bedoelde Voorkooprecht niet wordt toegepast, kan de Aandeelhouder die zijn Aandelen wenst over te dragen daartoe slechts overgaan:</p>
<p>(a) ten gunste van de in de Kennisgeving van Overdracht geïdentificeerde Derde; en</p>
<p>(b) tegen de in de Kennisgeving van Overdracht vermelde prijs en voorwaarden.</p>
<p>9.1.2 Het uitblijven van de Overdracht van de bij de voorgenomen overdracht betrokken Aandelen, onder de bovenstaande voorwaarden, binnen een termijn van negentig (90) dagen te rekenen vanaf de uitdrukkelijke of stilzwijgende afstand van de toepassing van het in artikel 7.3 bedoelde Voorkooprecht, brengt van rechtswege, voor de Aandeelhouder die de bij de voorgenomen Overdracht betrokken Aandelen wenst over te dragen, de afstand van de voorgenomen Overdracht mee, evenals de verplichting om, in voorkomend geval, de in artikel 7.2.3 bepaalde procedure opnieuw te doorlopen.</p>
<h4>9.2 Sanctie bij niet-naleving van de goedkeuringsprocedure en van het Voorkooprecht</h4>
<p>9.2.1 Elke Overdracht ten gunste van een Derde die in strijd met de artikelen 7.2 en 7.3 zou plaatsvinden, is van rechtswege nietig en bijgevolg in geen geval tegenstelbaar aan de Vennootschap of aan de Partijen. De Vennootschap weigert elke overdracht die niet in overeenstemming is met de bepalingen van de Aandeelhoudersovereenkomst in het aandelenregister in te schrijven.</p>
<h3>ARTIKEL 10: TOETREDING</h3>
<p>10.1 In geval van Overdracht van Aandelen onder de in de Aandeelhoudersovereenkomst bepaalde voorwaarden, verbindt de Overdrager zich ertoe dat de overnemende Derde, voorafgaand aan de voorgenomen Overdracht, uitdrukkelijk en schriftelijk aanvaardt zich te onderwerpen aan de bepalingen van de Aandeelhoudersovereenkomst (en dit, in geval van Overdracht van de Aandelen, in de plaats van de Overdragende Aandeelhouder), volgens het in Bijlage 2 opgenomen model. Het bewijs van deze toetreding moet vóór de verwezenlijking van de voorgenomen overdracht aan de andere Partijen worden voorgelegd.</p>
<p>10.2 Meer in het algemeen moet elke Derde die, op welke wijze ook, Aandeelhouder van de Vennootschap wordt, vóór zijn toetreding tot de Vennootschap tot de Aandeelhoudersovereenkomst toetreden. Zo mag geen enkele bijkomende inbreng in de Vennootschap ten gunste van Derden of andere uitgifte van Effecten van de Vennootschap ten gunste van Derden worden verwezenlijkt vooraleer de betrokken Derde volgens het in Bijlage 2 opgenomen model tot de Aandeelhoudersovereenkomst is toegetreden.</p>
<h2>TITEL V: OVERIGE VERBINTENISSEN EN DIVERSE BEPALINGEN</h2>
<h3>ARTIKEL 11: VERHOUDING TOT DE STATUTEN</h3>
<p>11.1 In geval van tegenstrijdigheid of verschil tussen de bepalingen van de Aandeelhoudersovereenkomst en die van de Statuten, hebben de bepalingen van de Aandeelhoudersovereenkomst tussen de Partijen voorrang.</p>
<p>11.2 De Partijen verklaren kennis te hebben genomen van de inhoud van de Statuten van de Vennootschap en verbinden zich ertoe alle nuttige maatregelen te nemen, met inbegrip van het uitbrengen van hun stem op de algemene vergadering, om de Statuten te wijzigen teneinde volledige uitwerking te kunnen geven aan de Aandeelhoudersovereenkomst indien een van de bedoelde hypothesen zich zou voordoen.</p>
<h3>ARTIKEL 12: WIJZIGINGEN EN AFSTAND VAN RECHT</h3>
<p>12.1 Elke wijziging van de Aandeelhoudersovereenkomst dient schriftelijk en in onderling akkoord tussen alle Partijen of hun behoorlijk gemachtigde vertegenwoordigers te gebeuren.</p>
<p>12.2 Het verzuim of de vertraging van een van de Partijen om zich te beroepen op een recht of een rechtsmiddel dat uit de Aandeelhoudersovereenkomst voortvloeit, kan in geen geval worden beschouwd als een afstand van dat recht of rechtsmiddel, noch van enig ander recht of rechtsmiddel waarop zij zich krachtens de Aandeelhoudersovereenkomst zou kunnen beroepen.</p>
<p>12.3 Behoudens andersluidende bepaling in de Aandeelhoudersovereenkomst dient elke afstand schriftelijk te gebeuren en te worden ondertekend door de Partij die afstand doet van haar recht of door haar behoorlijk gemachtigde vertegenwoordigers.</p>
<h3>ARTIKEL 13: KENNISGEVINGEN</h3>
<p>13.1 Elke kennisgeving met betrekking tot de Aandeelhoudersovereenkomst tussen de Partijen wordt geldig gedaan op de contactgegevens vermeld in de preambule, waarbij het aan de Partijen toekomt om elke adreswijziging spontaan aan de andere Partijen en aan de Vennootschap mee te delen.</p>
<p class="dip-intro">13.2 Elke kennisgeving wordt geacht uitwerking te hebben vanaf de ontvangst ervan, en wordt geacht door de andere Partij te zijn ontvangen:</p>
<p>(a) op het ogenblik van de ontvangst, in geval van persoonlijke overhandiging of van bezorging per koerier;</p>
<p>(b) op de eerste werkdag volgend op de datum van verzending, in geval van kennisgeving per aangetekende brief, indien de afzender en de bestemmeling beiden in hetzelfde land verblijven; en</p>
<p>(c) op de derde werkdag (in het land van de bestemmeling) volgend op de datum van verzending, in geval van kennisgeving per aangetekende brief, indien de afzender en de bestemmeling niet in hetzelfde land verblijven.</p>
<h3>ARTIKEL 14: DEELBAARHEID VAN DE ARTIKELEN</h3>
<p>14.1 Indien een van de artikelen van de Aandeelhoudersovereenkomst geheel of gedeeltelijk nietig of niet-tegenstelbaar zou worden verklaard krachtens enige toepasselijke rechtsbepaling, wordt dat artikel voor niet geschreven gehouden en tast die nietigheid of niet-tegenstelbaarheid de geldigheid van de overige artikelen van de Aandeelhoudersovereenkomst niet aan.</p>
<p>14.2 Elk van de Partijen zal zich inspannen om onmiddellijk en te goeder trouw een geldig vervangend artikel te onderhandelen, met economische gevolgen die zo dicht mogelijk aansluiten bij die welke met het nietig of niet-tegenstelbaar verklaarde artikel werden beoogd.</p>
<h3>ARTIKEL 15: RECHTSOPVOLGERS EN RECHTVERKRIJGENDEN</h3>
<p>15.1 De Aandeelhoudersovereenkomst bindt de Partijen en de Vennootschap, alsook hun respectieve rechtsopvolgers en rechtverkrijgenden.</p>
<p>15.2 Geen van de Partijen mag haar rechten of verplichtingen uit de Aandeelhoudersovereenkomst geheel of gedeeltelijk, onder bezwarende titel of om niet, overdragen of overmaken aan een Derde zonder de voorafgaande schriftelijke toestemming van de andere Partijen.</p>
<h3>ARTIKEL 16: VERTROUWELIJKHEID</h3>
<p>16.1 Onder voorbehoud van de dwingende wettelijke uitzonderingen of de uitzonderingen van openbare orde, dan wel van een regelmatige beslissing of een regelmatig bevel van een overheid, verbindt elke Partij zich ertoe alle bepalingen van de Aandeelhoudersovereenkomst, alle onderhandelingen gevoerd in het kader van de Aandeelhoudersovereenkomst, alsook alle informatie ontvangen in het kader van die onderhandelingen en van de uitvoering van de Aandeelhoudersovereenkomst vertrouwelijk te houden, en onthoudt zij zich er bijgevolg van deze aan welke derde ook bekend te maken zonder vooraf de schriftelijke toestemming van de andere Partijen te hebben verkregen.</p>
<p>16.2 Daartoe neemt elke Partij alle vereiste maatregelen, in voorkomend geval ten aanzien van haar personeel of van de ondernemingen of entiteiten waarop zij een beroep zou doen, om het vertrouwelijke karakter van die informatie te bewaren. Elke Partij verbindt zich er met name toe de verspreiding ervan te beperken tot de leden van haar personeel die deze nodig hebben bij de uitoefening van hun functie voor de uitvoering van de Aandeelhoudersovereenkomst.</p>
<h3>ARTIKEL 17: VOLLEDIGHEID VAN HET AKKOORD TUSSEN DE PARTIJEN</h3>
<p>17.1 De Aandeelhoudersovereenkomst (alsook de documenten waarnaar zij verwijst) vervangt en vernietigt elk akkoord, elke mededeling, elk aanbod, elk voorstel of elke briefwisseling, mondeling of schriftelijk, die voorheen tussen de Partijen werden uitgewisseld of gesloten en op hetzelfde voorwerp betrekking hebben.</p>
<h3>ARTIKEL 18: INWERKINGTREDING EN DUUR</h3>
<p>18.1 De Aandeelhoudersovereenkomst treedt in werking vanaf de datum van de Aandeelhoudersovereenkomst en wordt gesloten voor een initiële duur van {{ pacte_duree }} jaar. De Aandeelhoudersovereenkomst wordt automatisch hernieuwd voor opeenvolgende periodes van vijf (5) jaar, behoudens andersluidende schriftelijke kennisgeving door een van de Partijen ten minste twaalf (12) maanden vóór het verstrijken van de Aandeelhoudersovereenkomst. De Partijen blijven gebonden door de bepalingen van de Aandeelhoudersovereenkomst zolang zij houder zijn van een of meer Aandelen.</p>
<h3>ARTIKEL 19: MEDEDELINGEN</h3>
<p>19.1 Geen enkele mededeling met betrekking tot de Aandeelhoudersovereenkomst of tot de erin bedoelde verrichtingen mag door een Partij worden gedaan zonder de voorafgaande schriftelijke toestemming van de andere Partijen.</p>
<h3>ARTIKEL 20: TOEPASSELIJK RECHT</h3>
<p>20.1 De Aandeelhoudersovereenkomst wordt beheerst door het Belgische recht.</p>
<h3>ARTIKEL 21: HOVEN EN RECHTBANKEN</h3>
<p>21.1 Alle geschillen die uit de Aandeelhoudersovereenkomst voortvloeien of ermee verband houden, worden definitief beslecht door de hoven en rechtbanken van het gerechtelijk arrondissement Waals-Brabant.</p>
<div style="break-inside:avoid;page-break-inside:avoid">
<h3>BIJLAGEN</h3>
<p>Bijlage 1: Franchiseovereenkomst</p>
<p>Bijlage 2: Toetredingsakte tot de Aandeelhoudersovereenkomst van de Vennootschap</p>
<section data-si="pacte_pret=oui"><p>Bijlage 3: Leningsovereenkomst</p></section>
</div>
<div style="break-inside:avoid;page-break-inside:avoid">
<p>Opgemaakt te ………………………, op {{ pacte_date }}, in evenveel originele exemplaren als er Partijen zijn, waarbij elke Partij erkent haar exemplaar te hebben ontvangen om het te goeder trouw uit te voeren.</p>
<section data-si="pacte_pret=oui"><table><thead><tr><td style="width:25%"><strong>De Aandeelhouder-Franchisegever</strong><br>ASIMA</td><td style="width:25%"><strong>De Aandeelhouder-Franchisenemer</strong><br>{{ associe }}</td><td style="width:25%"><strong>De Vennootschap</strong><br>{{ franchise_denomination }}</td><td><strong>De Kredietgever</strong></td></tr></thead><tr><td><br><br><br>Naam:<br>Titel / hoedanigheid:</td><td><br><br><br>Naam:</td><td><br><br><br>Naam:<br>Titel / hoedanigheid:</td><td><br><br><br>Naam:<br>Titel / hoedanigheid:</td></tr></table></section><section data-si="pacte_pret=non"><table><thead><tr><td style="width:33%"><strong>De Aandeelhouder-Franchisegever</strong><br>ASIMA</td><td style="width:33%"><strong>De Aandeelhouder-Franchisenemer</strong><br>{{ associe }}</td><td><strong>De Vennootschap</strong><br>{{ franchise_denomination }}</td></tr></thead><tr><td><br><br><br>Naam:<br>Titel / hoedanigheid:</td><td><br><br><br>Naam:</td><td><br><br><br>Naam:<br>Titel / hoedanigheid:</td></tr></table></section>
</div>
<h2 style="break-before:page;page-break-before:always">BIJLAGE 2: TOETREDINGSAKTE TOT DE AANDEELHOUDERSOVEREENKOMST VAN DE VENNOOTSCHAP</h2>
<p style="text-align:center"><strong>TOETREDINGSAKTE</strong></p>
<p>DEZE AKTE wordt ondertekend op ………………………</p>
<p class="dip-intro"><strong>TUSSEN:</strong></p>
<p>(1) ……………………………………………… (de “Nieuwe Aandeelhouder”);</p>
<p>(2) ……………………………………………… (de “Voormalige Aandeelhouder”), en</p>
<p>(3) ……………………………………………… (de “Bestaande Aandeelhouders”).</p>
<p class="dip-intro"><strong>OVERWEGENDE HETGEEN VOLGT:</strong></p>
<p>(A) De Voormalige Aandeelhouder en de Bestaande Aandeelhouders zijn partij bij een aandeelhoudersovereenkomst van {{ pacte_date }} (de “Aandeelhoudersovereenkomst”).</p>
<p>(B) De Nieuwe Aandeelhouder stelt voor om ……… aandelen van de {{ franchise_forme }} {{ franchise_denomination }}, met maatschappelijke zetel te {{ franchise_siege }} (KBO {{ franchise_bce }}) (de “Vennootschap”), van de Voormalige Aandeelhouder te kopen.</p>
<p class="dip-intro"><strong>WORDT OVEREENGEKOMEN HETGEEN VOLGT:</strong></p>
<p>1. De Nieuwe Aandeelhouder bevestigt een kopie van de Aandeelhoudersovereenkomst te hebben ontvangen.</p>
<p>2. De Nieuwe Aandeelhouder bevestigt dat hij houder zal worden van ……… aandelen van de Vennootschap en verbindt zich ertoe de aandelen aan te houden overeenkomstig de Statuten van de Vennootschap en de Aandeelhoudersovereenkomst.</p>
<p>3. De Nieuwe Aandeelhouder verbindt zich er ten aanzien van de Bestaande Aandeelhouders toe gebonden te zijn door de Aandeelhoudersovereenkomst alsof de Nieuwe Aandeelhouder partij was bij de Aandeelhoudersovereenkomst en daarin als aandeelhouder was genoemd, en alle bepalingen en verplichtingen van de Aandeelhoudersovereenkomst die op een aandeelhouder van toepassing zijn of hem krachtens de Aandeelhoudersovereenkomst binden, na te leven en uit te voeren, voor zover die bepalingen en verplichtingen op of na de datum van deze akte moeten worden nageleefd of uitgevoerd.</p>
<p>4. De Bestaande Aandeelhouders verbinden zich er ten aanzien van de Nieuwe Aandeelhouder toe alle bepalingen en verplichtingen van de Aandeelhoudersovereenkomst die op een aandeelhouder van toepassing zijn of hem krachtens de Aandeelhoudersovereenkomst binden, na te leven en uit te voeren, en erkennen dat de Nieuwe Aandeelhouder vanaf de datum van deze akte recht heeft op de rechten en voordelen van de Aandeelhoudersovereenkomst alsof de Nieuwe Aandeelhouder in de Aandeelhoudersovereenkomst was genoemd in de plaats van de Voormalige Aandeelhouder.</p>
<p>5. Deze akte wordt gesloten ten voordele van (a) alle partijen bij de Aandeelhoudersovereenkomst en (b) elke andere persoon die, na de datum van de Aandeelhoudersovereenkomst (ongeacht of dit vóór of na de uitvoering van deze akte is), rechten geniet of verplichtingen heeft krachtens de Aandeelhoudersovereenkomst of ertoe is toegetreden.</p>
<p>6. Het adres van de Nieuwe Aandeelhouder voor kennisgevingen is het volgende: ………………………………………………</p>
<p>7. Deze akte wordt beheerst door het Belgische recht en wordt overeenkomstig dat recht uitgelegd.</p>
<div style="break-inside:avoid;page-break-inside:avoid">
<p>Opgemaakt te ………………………, op ………………………, in evenveel originele exemplaren als er partijen zijn.</p>
<table><thead><tr><td style="width:33%"><strong>De Nieuwe Aandeelhouder</strong></td><td style="width:33%"><strong>De Voormalige Aandeelhouder</strong></td><td><strong>De Bestaande Aandeelhouders</strong></td></tr></thead><tr><td><br><br><br>Naam:</td><td><br><br><br>Naam:</td><td><br><br><br>Naam:</td></tr></table>
</div>
</div>
<section data-si="pacte_pret=oui"><div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Aandeelhouder-Franchisegever</th><th>De Aandeelhouder-Franchisenemer</th><th>De Vennootschap</th><th>De Kredietgever</th></tr><tr><td></td><td></td><td></td><td></td></tr></table></div></section>
<section data-si="pacte_pret=non"><div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Aandeelhouder-Franchisegever</th><th>De Aandeelhouder-Franchisenemer</th><th>De Vennootschap</th></tr><tr><td></td><td></td><td></td></tr></table></div></section>
NLHTML,
    ],
    'avenant-contrat' => [
        'nom' => 'Addendum bij de franchiseovereenkomst',
        'defauts' => ['franchise_forme' => 'besloten vennootschap', 'avenant_effet' => 'dag van de ondertekening ervan'],
        'body' => <<<'NLHTML'
<style>.dip{font-size:10.5pt;line-height:1.5;text-align:justify;orphans:3;widows:3}.dip h1{font-size:18pt;line-height:1.2;text-align:left;margin:0 0 5mm}.dip h2{font-size:13pt;line-height:1.3;text-align:left;margin:8mm 0 3mm}.dip h3{font-size:11.5pt;text-align:left;margin:6mm 0 2mm}.dip h4{font-size:10.5pt;text-align:left;margin:4mm 0 1.5mm}.dip p{margin:0 0 2.5mm;break-inside:auto;orphans:3;widows:3}.dip p.dip-l3{margin-top:3mm;font-weight:600}.dip h1,.dip h2,.dip h3,.dip h4,.dip p.dip-l3{break-after:avoid;page-break-after:avoid;break-inside:avoid}.dip p:has(+ul),.dip p:has(+ol),.dip p:has(+table),.dip p.dip-intro,.dip p[style*="center"]:has(> strong:only-child),.dip p:has(> u:only-child){break-after:avoid;page-break-after:avoid}.dip ul{margin:0 0 3mm}.dip li{margin-bottom:1mm;break-inside:avoid}.dip table{width:100%;border-collapse:collapse;margin:0 0 4mm;font-size:10pt}.dip thead{display:table-header-group}.dip tr{break-inside:auto;page-break-inside:auto}.dip td{border:.3mm solid rgba(35,34,32,.24);padding:1.8mm 2.5mm;vertical-align:top;text-align:left;orphans:3;widows:3}</style>
<div class="dip">
<p style="text-align:center"><strong>ADDENDUM NR. {{ avenant_no }} BIJ DE FRANCHISEOVEREENKOMST</strong></p>
<p style="text-align:center">van {{ date_contrat }}</p>
<p class="dip-intro"><strong>TUSSEN</strong></p>
<p>De heer Sam Verheyden, vertegenwoordiger van de bv ASIMA,</p>
<p><em>Hierna genoemd de “</em><strong><em>Franchisegever</em></strong><em>” of “</em><strong><em>L’Atelier by </em></strong><em>”</em></p>
<p class="dip-intro"><strong>EN</strong></p>
<section data-si="franchise_statut=constituée"><p>de vennootschap {{ franchise_denomination }}, {{ franchise_forme }}, ingeschreven bij de Kruispuntbank van Ondernemingen onder het nummer {{ franchise_bce }}, met maatschappelijke zetel te {{ franchise_siege }}, vertegenwoordigd door {{ franchise_representant }},<strong> de Franchisenemer</strong>,</p></section>
<section data-si="franchise_statut=en formation"><p>{{ associe }}, handelend in naam en voor rekening van de vennootschap {{ franchise_denomination }} in oprichting,<strong> de Franchisenemer</strong>,</p></section>
<p>{{ associe }}, wonende te {{ adresse_domicile }},<strong> de Vennoot</strong>,</p>
<p>Samen genoemd “<strong>de Partijen</strong>”,</p>
<p style="text-align:center">***</p>
<h2>VOORAF WORDT UITEENGEZET</h2>
<p>De Partijen hebben op {{ date_contrat }} een franchiseovereenkomst L’ATELIER BY gesloten voor de uitbating van het Verkooppunt gelegen te {{ pdv_adresse }} (de “Overeenkomst”).</p>
<p>Zij zijn overeengekomen deze op het volgende punt te wijzigen: {{ avenant_objet }}.</p>
<h2>WORDT OVEREENGEKOMEN WAT VOLGT</h2>
<h3>ARTIKEL 1: WIJZIGING</h3>
<p class="dip-intro">De volgende bepalingen van de Overeenkomst worden gewijzigd: {{ avenant_articles }}. Zij luiden voortaan als volgt:</p>
<p style="white-space:pre-line;border-left:2px solid #C7C7CC;padding-left:4mm">{{ avenant_texte }}</p>
<h3>ARTIKEL 2: INWERKINGTREDING</h3>
<p>Dit addendum treedt in werking op {{ avenant_effet }}.</p>
<h3>ARTIKEL 3: OVERIGE BEPALINGEN</h3>
<p>Alle bepalingen van de Overeenkomst die door dit addendum niet worden gewijzigd, blijven ongewijzigd en blijven uitwerking hebben. Dit addendum maakt integraal deel uit van de Overeenkomst.</p>
<p>Opgemaakt te ………………………, op {{ avenant_date }}, in drie originele exemplaren, waarbij elke partij erkent haar exemplaar te hebben ontvangen.</p>
<table><thead><tr><td><strong>De Franchisegever</strong></td><td><strong>De Franchisenemer</strong></td><td><strong>De Vennoot</strong></td></tr></thead><tr><td><br><br><br></td><td><br><br><br></td><td><br><br><br></td></tr></table>
</div>
<div class="doc-paraphe"><p>Paraaf van de partijen:</p><table><tr><th>De Franchisegever</th><th>De Franchisenemer</th><th>De Vennoot</th></tr><tr><td></td><td></td><td></td></tr></table></div>
NLHTML,
    ],
];
