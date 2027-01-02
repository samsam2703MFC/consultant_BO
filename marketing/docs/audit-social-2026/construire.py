# -*- coding: utf-8 -*-
"""Audit A4 des réseaux sociaux et des budgets — 1er septembre – 31 décembre 2026.

Deux sources, nommées à chaque tableau, et rien d'estimé ni d'inventé :

  1. LECTURE DIRECTE DES PAGES FACEBOOK chez Meta (champ published_posts, auteur par admin_creator),
     du 1er septembre au 31 décembre 2026, faite le 1er janvier 2027 par la sonde
     marketing/app/api/social/bin/sonde_posts_periode.php ;
  2. LE BILAN DE COLLECTIF MARKETING (1er août – 14 décembre, données au 21/12 ; sources Meta Ads,
     Google Ads, Metricool, factures) et le fil de courriels Atelier by / Collectif Marketing,
     pour Instagram, les abonnés, la portée et les budgets.
"""
import io

E = "\u00a0"   # espace insécable (milliers) — U+202F ne sort pas dans Gotham
NB = "\u00a0"  # espace insécable


def n(v, dec=0):
    return f"{v:,.{dec}f}".replace(",", "#").replace(".", ",").replace("#", E)


def eur(v, dec=2):
    return n(v, dec) + NB + "€"


# ──────────────────────────────────────── 1. mesuré chez Meta, 1er sept. – 31 déc. 2026

MOIS = ["Septembre", "Octobre", "Novembre", "Décembre"]
MAIN, AGENCE, APP = "À la main", "Metricool (l’agence)", "Application du réseau"
ORDRE = [MAIN, AGENCE, APP]

# magasin, page, posts par mois, {auteur: posts par mois}
MESURE = [
    ("Gosselies", "Atelier by Max &amp; Sandra", [9, 16, 11, 41],
     {MAIN: [8, 14, 10, 35], APP: [0, 1, 1, 4], AGENCE: [1, 1, 0, 2]}),
    ("Halle", "Atelier by - Halle", [2, 14, 10, 23],
     {AGENCE: [2, 11, 9, 1], MAIN: [0, 2, 0, 18], APP: [0, 1, 1, 4]}),
    ("Sombreffe", "Atelier by Harmonie", [2, 9, 5, 31],
     {MAIN: [1, 7, 5, 27], APP: [0, 1, 0, 4], AGENCE: [1, 1, 0, 0]}),
    ("Réseau / marque", "Atelier by", [10, 13, 11, 4],
     {AGENCE: [7, 12, 10, 3], MAIN: [3, 1, 1, 0], APP: [0, 0, 0, 1]}),
    ("Berlo", "Atelier By Berlo", [0, 4, 2, 18],
     {MAIN: [0, 2, 1, 13], APP: [0, 2, 1, 5]}),
    ("Gembloux", "Atelier by - Gembloux", [0, 5, 0, 0],
     {APP: [0, 5, 0, 0]}),
]


def par_mois_total():
    return [sum(p[2][i] for p in MESURE) for i in range(4)]


def auteur_mois():
    return {a: [sum(p[3].get(a, [0, 0, 0, 0])[i] for p in MESURE) for i in range(4)] for a in ORDRE}


TOTAL_POSTS = sum(sum(p[2]) for p in MESURE)

# ── publicité Meta, mesurée chez Meta le 01/01/2027 (compte act_508623128491241 « Atelier by »).
# Le compte est facturé en ZLOTYS : aucune conversion n'est faite ici, un taux inventé fausserait le total.
META_DEVISE = "PLN"
META_MOIS = [
    ("Septembre", 2284.31, 582175, 193151, 2701),
    ("Octobre", 4320.91, 531104, 212060, 5576),
    ("Novembre", 3264.65, 530575, 204584, 3213),
    ("Décembre", 2664.80, 644894, 176064, 2175),
]
META_CAMPAGNES = [
    ("FRANCHISE_BE_NL", 2824.44, "franchise"),
    ("NOTRIETE_FRANCHISE_HALLE", 2733.88, "notoriete"),
    ("NOTORIETE_GENERAL", 2493.61, "notoriete"),
    ("FRANCHISE_BE_FR", 974.45, "franchise"),
    ("PROMO_TARTES", 815.10, "promo"),
    ("PROMO_COUGNOUS", 630.42, "promo"),
    ("PROMO_WEBSHOP", 451.14, "promo"),
    ("PROMO_MENU_LUNCH", 450.39, "promo"),
    ("PROMO_QUICHES", 267.45, "promo"),
    ("Campagne · trafic", 262.65, "autre"),
    ("RECRUTEMENT_B2B_HALLE_FR_NL", 202.41, "autre"),
    ("Cougnous cuits sur place · dark post", 163.21, "autre"),
    ("Campagne · trafic", 145.88, "autre"),
    ("Publication « Vergeet je favorieten… »", 119.64, "autre"),
]
META_FAMILLES = [
    ("notoriete", "Notoriété"),
    ("franchise", "Recherche de franchisés"),
    ("promo", "Promotions produits"),
    ("autre", "Trafic et posts sponsorisés"),
]
META_TOTAL = sum(x[1] for x in META_MOIS)


# ──────────────────────────────────────── 2. bilan de l'agence (1er août – 14 déc.)

PAGES = [
    dict(magasin="Réseau / marque", page="Atelier by", reseau="Facebook", par="Collectif Marketing",
         contenus=38, posts=24, reels=12, stories=2, deb=398, fin=612, portee=2195, reac=14.6),
    dict(magasin="Réseau / marque", page="atelierby_be", reseau="Instagram", par="Collectif Marketing",
         contenus=65, posts=20, reels=16, stories=29, deb=489, fin=636, portee=213, reac=14.8),
    dict(magasin="Halle", page="Atelier by Halle", reseau="Facebook", par="Collectif Marketing (NL)",
         contenus=42, posts=23, reels=11, stories=8, deb=1157, fin=1284, portee=1458, reac=6.7),
    dict(magasin="Sombreffe", page="Harmonie", reseau="Facebook", par="Le magasin",
         contenus=None, posts=None, reels=None, stories=None, deb=1276, fin=1329, portee=470, reac=8.7),
    dict(magasin="Gosselies", page="Max &amp; Sandra", reseau="Facebook", par="Le magasin",
         contenus=None, posts=None, reels=None, stories=None, deb=4240, fin=4622, portee=2428, reac=16.3),
]

PUB = [("Octobre", 945.43, 316.48), ("Novembre", 648.91, 1055.62), ("Déc. (1–14)", 391.69, 540.69)]

PRELEV = [("02/11", 132), ("09/11", 200), ("25/11", 350), ("02/12", 498), ("14/12", 500)]

COUPURES = [
    ("Meta", "Octobre", "9 oct. · 12 – 16 oct. (4,3 j) · 28 oct.", 4.7, 15),
    ("Meta", "Novembre", "3–4 nov. · 8–9 nov. · 11 – 15 nov. (4,2 j) · 17 – 28 nov. (11,1 j)", 17.3, 58),
    ("Meta", "Déc. (1–14)", "à l’arrêt depuis le 12 décembre, 21 h", 2.1, 15),
    ("Google", "Octobre", "2 – 20 oct. : carte refusée, puis revérification", 19, 61),
    ("Google", "Novembre", "7–8 nov. · 23–24 nov.", 4, 13),
    ("Google", "Déc. (1–14)", "aucune ; mais coupé de nouveau depuis le 20 décembre", 0, 0),
]

CHRONO = [
    ("2 oct.", "Google Ads est coupé : carte de paiement refusée, puis revérification du compte, enregistré au nom d’une société polonaise et non belge."),
    ("15 oct.", "Un nouveau moyen de paiement est validé. Les annonces Google reprennent le 21 octobre, après 19 jours d’arrêt."),
    ("novembre", "À la suite d’un call, les budgets publicitaires sont doublés. L’agence comprend que cela vaut pour Meta <em>et</em> pour Google Ads, et adapte les deux."),
    ("2 nov. – 14 déc.", f"Prélèvements Google constatés sur le compte : 1{E}680{NB}€ au total, dont 682{NB}€ en novembre et 998{NB}€ du 1<sup>er</sup> au 14 décembre."),
    ("14 déc.", f"Atelier by demande de couper Google Ads : « on est largement en dehors du budget prévu », un budget multiplié par quatre qui ne se reflète pas dans la fréquentation. L’agence ramène Google à 350{NB}€/mois."),
    ("14 déc.", "Les campagnes de recrutement de franchisés sont reportées au début 2027. Les autres campagnes Meta continuent."),
    ("15 déc.", f"Google Ads est plafonné à 300{NB}€/mois, priorité au référencement général, fin des campagnes spécifiques. Le même jour : erreur de paiement sur Meta <em>et</em> sur Google — les deux plateformes sont à l’arrêt."),
    ("20 déc.", "Google Ads est coupé de nouveau. Meta est à l’arrêt depuis le 12 décembre."),
    ("24 déc.", f"Proposition 2027 : le forfait mensuel passe de 3{E}150{NB}€ à 1{E}110{NB}€ HTVA (520{NB}€ gestion Meta Ads et suivi des prospects, 590{NB}€ forfait de tournage trimestriel), soit 2{E}040{NB}€ de moins par mois. Le community management et la gestion SEA sortent du forfait."),
]

SERVICES = [
    ("Facebook &amp; Instagram + production vidéo", 3138.75, 11025.0),
    ("Google Ads", 2508.07, 2600.0),
    ("Community management", None, 6080.0),
]

# ──────────────────────────────────────── fragments

def bar(valeur, maxi, libelle, suffixe=""):
    pct = 0 if not maxi else round(100.0 * valeur / maxi, 2)
    return (f'<div class="bar-row"><span class="bar-lab">{libelle}</span>'
            f'<span class="bar-track"><span class="bar-fill" style="width:{pct}%"></span></span>'
            f'<span class="bar-val">{n(valeur)}{suffixe}</span></div>')


def barres_mois():
    tot = par_mois_total()
    m = max(tot)
    return "".join(bar(tot[i], m, MOIS[i]) for i in range(4))


def tableau_par_mois():
    out = []
    for magasin, page, mois, _ in MESURE:
        out.append(f"<tr><th scope=row>{magasin}</th><td>{page}</td>"
                   + "".join(f"<td class=num>{n(x)}</td>" for x in mois)
                   + f"<td class='num fort'>{n(sum(mois))}</td></tr>")
    tot = par_mois_total()
    out.append("<tr class=total><th scope=row colspan=2>Les six Pages ensemble</th>"
               + "".join(f"<td class=num>{n(x)}</td>" for x in tot)
               + f"<td class='num fort'>{n(sum(tot))}</td></tr>")
    return "".join(out)


def tableau_auteur_mois():
    am, out = auteur_mois(), []
    for a in ORDRE:
        v = am[a]
        out.append(f"<tr><th scope=row>{a}</th>" + "".join(f"<td class=num>{n(x)}</td>" for x in v)
                   + f"<td class='num fort'>{n(sum(v))}</td>"
                   + f"<td class=num>{n(100.0*sum(v)/TOTAL_POSTS,0)}{NB}%</td></tr>")
    tot = par_mois_total()
    out.append("<tr class=total><th scope=row>Tous</th>"
               + "".join(f"<td class=num>{n(x)}</td>" for x in tot)
               + f"<td class='num fort'>{n(sum(tot))}</td><td class=num>100{NB}%</td></tr>")
    return "".join(out)


def tableau_auteur_page():
    out = []
    for magasin, page, mois, par in MESURE:
        cells = ""
        for a in ORDRE:
            v = sum(par.get(a, [0, 0, 0, 0]))
            cells += f"<td class=num>{n(v)}</td>" if v else "<td class='num nd'>—</td>"
        out.append(f"<tr><th scope=row>{magasin}</th><td>{page}</td>{cells}"
                   f"<td class='num fort'>{n(sum(mois))}</td></tr>")
    tot = [sum(sum(p[3].get(a, [0, 0, 0, 0])) for p in MESURE) for a in ORDRE]
    out.append("<tr class=total><th scope=row colspan=2>Les six Pages ensemble</th>"
               + "".join(f"<td class=num>{n(x)}</td>" for x in tot)
               + f"<td class='num fort'>{n(sum(tot))}</td></tr>")
    return "".join(out)


def tableau_pages():
    out = []
    for p in PAGES:
        c = "—" if p["contenus"] is None else n(p["contenus"])
        det = "—" if p["posts"] is None else f"{p['posts']} posts · {p['reels']} reels · {p['stories']} stories"
        cls = " class=absent" if p["contenus"] is None else ""
        out.append(f"<tr{cls}><th scope=row>{p['magasin']}</th><td>{p['page']}<span class=res> · {p['reseau']}</span></td>"
                   f"<td>{p['par']}</td><td class='num fort'>{c}</td><td class=fine>{det}</td>"
                   f"<td class=num>{n(p['portee'])}</td><td class=num>{n(p['reac'],1)}</td></tr>")
    return "".join(out)


def tableau_abonnes():
    out, td, tf = [], 0, 0
    for p in PAGES:
        g = p["fin"] - p["deb"]
        if p["reseau"] == "Facebook":
            td += p["deb"]; tf += p["fin"]
        out.append(f"<tr><th scope=row>{p['magasin']}</th><td>{p['page']}<span class=res> · {p['reseau']}</span></td>"
                   f"<td class=num>{n(p['deb'])}</td><td class=num>{n(p['fin'])}</td>"
                   f"<td class='num fort'>+{n(g)}</td><td class=num>+{n(100.0*g/p['deb'],0)}{NB}%</td></tr>")
    g = tf - td
    out.append(f"<tr class=total><th scope=row colspan=2>Les 4 pages Facebook suivies par l’agence</th>"
               f"<td class=num>{n(td)}</td><td class=num>{n(tf)}</td>"
               f"<td class='num fort'>+{n(g)}</td><td class=num>+{n(100.0*g/td,0)}{NB}%</td></tr>")
    return "".join(out)


def zl(v, dec=2):
    return n(v, dec) + NB + META_DEVISE


def tableau_meta_mois():
    out, s1, s2, s3, s4 = [], 0.0, 0, 0, 0
    for m, dep, imp, por, cli in META_MOIS:
        s1 += dep; s2 += imp; s3 += por; s4 += cli
        out.append(f"<tr><th scope=row class=nw>{m}</th><td class='num fort'>{zl(dep)}</td>"
                   f"<td class=num>{n(imp)}</td><td class=num>{n(por)}</td><td class=num>{n(cli)}</td></tr>")
    out.append(f"<tr class=total><th scope=row class=nw>Les quatre mois</th><td class='num fort'>{zl(s1)}</td>"
               f"<td class=num>{n(s2)}</td><td class=num>{n(s3)}</td><td class=num>{n(s4)}</td></tr>")
    return "".join(out)


SEUIL = 400.0


def tableau_meta_campagnes():
    out, reste, nreste = [], 0.0, 0
    for nom, dep, _ in META_CAMPAGNES:
        if dep < SEUIL:
            reste += dep; nreste += 1
            continue
        out.append(f"<tr><th scope=row>{nom}</th><td class='num fort'>{zl(dep)}</td>"
                   f"<td class=num>{n(100.0*dep/META_TOTAL,1)}{NB}%</td></tr>")
    out.append(f"<tr><th scope=row class=fine>{nreste} campagnes sous 400{NB}{META_DEVISE} — quiches, trafic, "
               f"recrutement B2B, posts sponsorisés</th><td class='num fort'>{zl(reste)}</td>"
               f"<td class=num>{n(100.0*reste/META_TOTAL,1)}{NB}%</td></tr>")
    out.append(f"<tr class=total><th scope=row>Les {len(META_CAMPAGNES)} campagnes</th>"
               f"<td class='num fort'>{zl(META_TOTAL)}</td><td class=num>100{NB}%</td></tr>")
    return "".join(out)


def barres_familles():
    tot = {k: sum(x[1] for x in META_CAMPAGNES if x[2] == k) for k, _ in META_FAMILLES}
    m = max(tot.values())
    return "".join(bar(round(tot[k]), m, lib, NB + META_DEVISE) for k, lib in META_FAMILLES)


def tableau_pub():
    out, t1, t2 = [], 0.0, 0.0
    for m, fb, gg in PUB:
        t1 += fb; t2 += gg
        out.append(f"<tr><th scope=row class=nw>{m}</th><td class=num>{eur(fb)}</td><td class=num>{eur(gg)}</td>"
                   f"<td class='num fort'>{eur(fb+gg)}</td></tr>")
    out.append(f"<tr class=total><th scope=row class=nw>Total des 3 mois</th><td class=num>{eur(t1)}</td>"
               f"<td class=num>{eur(t2)}</td><td class='num fort'>{eur(t1+t2)}</td></tr>")
    return "".join(out)


def tableau_coupures():
    out, vu = [], set()
    for plat, mois, detail, j, pct in COUPURES:
        cell = ""
        if plat not in vu:
            vu.add(plat)
            cell = f"<th scope=row rowspan=3 class=plat>{plat}</th>"
        out.append(f"<tr>{cell}<td class=nw>{mois}</td><td class=fine>{detail}</td>"
                   f"<td class='num fort'>{n(j,1)}{NB}j</td><td class=num>{n(pct)}{NB}%</td></tr>")
    return "".join(out)


def tableau_services():
    out, a, b = [], 0.0, 0.0
    for s, pub, ag in SERVICES:
        a += pub or 0; b += ag
        out.append(f"<tr><th scope=row>{s}</th><td class=num>{eur(pub) if pub else '—'}</td>"
                   f"<td class=num>{eur(ag)}</td><td class='num fort'>{eur((pub or 0)+ag)}</td></tr>")
    out.append(f"<tr class=total><th scope=row>Total 1<sup>er</sup> août – 14 décembre</th><td class=num>{eur(a)}</td>"
               f"<td class=num>{eur(b)}</td><td class='num fort'>{eur(a+b)}</td></tr>")
    return "".join(out)


def chrono():
    return "".join(f"<li><span class=date>{d}</span><span class=txt>{t}</span></li>" for d, t in CHRONO)


def prelev():
    t = sum(v for _, v in PRELEV)
    r = "".join(f"<tr><td>{d}</td><td class=num>{n(v)}{NB}€</td></tr>" for d, v in PRELEV)
    return r + f"<tr class=total><td>Total</td><td class='num fort'>{n(t)}{NB}€</td></tr>"


# ──────────────────────────────────────── document

CSS = """
@font-face{font-family:'Gotham';src:url('../../app/public/fonts/Gotham_Medium.otf') format('opentype');font-weight:400;}
@font-face{font-family:'Gotham';src:url('../../app/public/fonts/Gotham_Black.otf') format('opentype');font-weight:700;}
@font-face{font-family:'Vank';src:url('../../app/public/fonts/GC_Vank.ttf') format('truetype');font-weight:400;}
:root{
  --ink:#1c1a17; --muted-2:#5c5852; --muted:#7a736a; --faint:#B8B2A8;
  --paper:#faf7f2; --table-head:#FBF9F5; --total-line:#F8F4EE; --chip:#EDE7DE;
  --line:#e6e0d8; --accent:#8D1D2C; --chart-real:#B03048; --creme:#F5EFE4;
  --prize-soft:#F6E7CE; --prize-ink:#7A5207; --green:#3f7a52;
}
*{box-sizing:border-box;margin:0;padding:0}
html{-webkit-print-color-adjust:exact;print-color-adjust:exact}
body{font-family:'Gotham',system-ui,sans-serif;color:var(--ink);font-size:9pt;line-height:1.42;background:#fff}
@page{size:A4;margin:0}
.page{width:210mm;height:297mm;padding:13mm 14mm 10mm;background:#fff;position:relative;
      page-break-after:always;overflow:hidden;display:flex;flex-direction:column}
.page:last-child{page-break-after:auto}

/* en-tête courant */
.head{display:flex;justify-content:space-between;align-items:baseline;
      border-bottom:1px solid var(--line);padding-bottom:3mm;margin-bottom:4.5mm}
.head .mark{font-family:'Vank',serif;font-size:12pt;letter-spacing:.02em;color:var(--accent)}
.head .ctx{font-size:7.4pt;color:var(--muted);text-transform:uppercase;letter-spacing:.09em}

h1{font-family:'Vank',serif;font-size:31pt;line-height:1.05;font-weight:400;margin:0 0 4mm}
h2{font-size:13pt;font-weight:700;margin:0 0 1.5mm;letter-spacing:-.01em}
h3{font-size:8pt;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:var(--muted);margin:0 0 2.5mm}
.lede{font-size:10pt;line-height:1.5;color:var(--muted-2);max-width:150mm}
p{margin:0 0 2.5mm}
.sec{margin-bottom:4.5mm}
.sec:last-child{margin-bottom:0}
.note{font-size:7.6pt;color:var(--muted);line-height:1.45;margin-top:2mm}
em{font-style:normal;font-weight:700}

/* couverture */
.cover-top{flex:0 0 auto;margin-bottom:4mm}
.kicker{font-size:8pt;text-transform:uppercase;letter-spacing:.16em;color:var(--accent);font-weight:700;margin-bottom:5mm}
.sub{font-size:9pt;color:var(--muted);margin-top:3mm}
.rule{height:2px;background:var(--accent);width:26mm;margin:5mm 0}

/* chiffres clés */
.kpis{display:grid;grid-template-columns:repeat(3,1fr);gap:0;border:1px solid var(--line);
      border-radius:3px;overflow:hidden;background:var(--table-head)}
.kpi{padding:4mm 3.6mm;border-right:1px solid var(--line);border-bottom:1px solid var(--line);background:#fff}
.kpi:nth-child(3n){border-right:0}
.kpi:nth-last-child(-n+3){border-bottom:0}
.kpi .v{font-size:19pt;font-weight:700;line-height:1;letter-spacing:-.02em}
.kpi .v small{font-size:10pt;font-weight:700}
.kpi .l{font-size:7.6pt;color:var(--muted);margin-top:1.8mm;line-height:1.35}

/* tableaux */
table{width:100%;border-collapse:collapse;font-size:8.6pt}
caption{text-align:left;font-size:8pt;font-weight:700;text-transform:uppercase;letter-spacing:.1em;
        color:var(--muted);padding-bottom:2mm}
th,td{text-align:left;padding:1.65mm 2.3mm;border-bottom:1px solid var(--line);vertical-align:top}
thead th{background:var(--table-head);font-size:7.4pt;text-transform:uppercase;letter-spacing:.07em;
         color:var(--muted);font-weight:700;border-bottom:1px solid var(--line)}
tbody th{font-weight:400;color:var(--ink)}
td.num,th.num{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}
.fort{font-weight:700}
.nd{color:var(--faint)}
tr.absent th,tr.absent td{color:var(--muted)}
tr.total th,tr.total td{background:var(--total-line);font-weight:700;border-bottom:0}
.res{color:var(--muted);font-size:7.8pt}
.fine{font-size:7.8pt;color:var(--muted-2);line-height:1.35}
.nw{white-space:nowrap}
th.plat{background:var(--chip);font-weight:700;vertical-align:middle;text-align:center;width:18mm}

/* barres */
.bars{margin-top:3mm}
.bar-row{display:grid;grid-template-columns:30mm 1fr 18mm;align-items:center;gap:3mm;margin-bottom:1.8mm}
.bar-lab{font-size:8pt;color:var(--muted-2)}
.bar-track{height:9px;background:var(--chip);border-radius:2px;overflow:hidden}
.bar-fill{display:block;height:9px;background:var(--chart-real);border-radius:0 4px 4px 0}
.bar-val{font-size:8.4pt;font-weight:700;text-align:right;font-variant-numeric:tabular-nums}

/* encadrés */
.box{border:1px solid var(--line);border-radius:3px;padding:3.5mm 4mm;background:var(--table-head)}
.box.warn{background:var(--prize-soft);border-color:#E6D2A8}
.box.warn h3{color:var(--prize-ink)}
.box.creme{background:var(--creme);border-color:#E7DCC8}
.box h3{margin-bottom:2mm}
.box p:last-child{margin-bottom:0}
.two{display:grid;grid-template-columns:1fr 1fr;gap:5mm}
.two-a{display:grid;grid-template-columns:1.55fr 1fr;gap:5mm}

/* chronologie */
ul.chrono{list-style:none}
ul.chrono li{display:grid;grid-template-columns:24mm 1fr;gap:3mm;padding:1.6mm 0;
             border-bottom:1px solid var(--line);font-size:8.5pt;line-height:1.4}
ul.chrono li:last-child{border-bottom:0}
ul.chrono .date{font-weight:700;color:var(--accent);font-size:8pt}

ul.puces{list-style:none;font-size:8.8pt;line-height:1.5}
ul.puces li{padding-left:5mm;position:relative;margin-bottom:1.5mm}
ul.puces li:before{content:"";position:absolute;left:0;top:1.9mm;width:2mm;height:2mm;
                   border-radius:50%;background:var(--accent)}
ul.puces li:last-child{margin-bottom:0}

/* pied */
.foot{margin-top:auto;padding-top:4mm;border-top:1px solid var(--line);
      display:flex;justify-content:space-between;font-size:7pt;color:var(--faint);letter-spacing:.04em}
"""


def head(ctx):
    return (f'<div class="head"><span class="mark">L\'Atelier By</span>'
            f'<span class="ctx">{ctx}</span></div>')


def foot(num):
    return (f'<div class="foot"><span>Audit réseaux sociaux &amp; budgets · 1<sup>er</sup> septembre – 31 décembre 2026</span>'
            f'<span>{num}</span></div>')


def document():
    o = io.StringIO()
    w = o.write
    am = auteur_mois()
    w(f"<!DOCTYPE html><html lang=fr><head><meta charset=utf-8>"
      f"<title>Audit réseaux sociaux et budgets — septembre à décembre 2026</title>"
      f"<style>{CSS}</style></head><body>")

    # ───────────────────────────── page 1 — couverture et synthèse
    w('<section class="page">')
    w('<div class="cover-top">')
    w('<div class="kicker">Conclusion du travail avec Collectif Marketing</div>')
    w("<h1>Audit des réseaux<br>sociaux et des budgets</h1>")
    w('<div class="rule"></div>')
    w('<p class="lede">Ce que le réseau a publié sur Facebook du 1<sup>er</sup> septembre au 31 décembre 2026, '
      'qui l’a publié, ce que les pages ont gagné en abonnés, et ce qu’ont coûté la publicité et l’agence.</p>')
    w('<p class="sub">Établi le 1<sup>er</sup> janvier 2027 · montants HTVA · publications lues chez Meta</p>')
    w("</div>")

    w('<div class="sec"><h3>Les chiffres de la période</h3><div class="kpis">')
    for v, l in [
        (n(TOTAL_POSTS), "posts publiés sur les 6 pages Facebook du réseau, du 1<sup>er</sup> sept. au 31 déc."),
        (f"62{NB}%", f"publiés à la main par les magasins ({n(sum(am[MAIN]))} posts) ; 25{NB}% par l’outil de l’agence"),
        ("6", "posts de l’agence sur les 4 pages de magasins qu’elle ne gère pas"),
        ("+776", f"abonnés gagnés sur les 4 pages Facebook suivies, de 7{E}071 à 7{E}847 (+11{NB}%)"),
        (f"12{E}535{NB}<small>PLN</small>", "de publicité Meta sur les quatre mois, lus chez Meta — le compte est facturé en zlotys"),
        (f"3{E}150{NB}<small>€</small>", f"de forfait agence par mois, ramené à 1{E}110{NB}€ en janvier 2027"),
    ]:
        w(f'<div class="kpi"><div class="v">{v}</div><div class="l">{l}</div></div>')
    w("</div></div>")

    w('<div class="sec two-a">')
    w('<div class="box"><h3>Deux sources, et ce que chacune couvre</h3>'
      '<p><em>Les publications Facebook</em> sont lues chez Meta, post par post, du 1<sup>er</sup> septembre '
      'au 31 décembre : six pages, 240 posts. Relevé du 1<sup>er</sup> janvier 2027.</p>'
      '<p><em>Instagram, les abonnés, la portée et les budgets</em> viennent du bilan de Collectif Marketing '
      '(Metricool, Meta Ads, Google Ads, factures) et du fil de courriels. Il s’arrête au 14 décembre.</p></div>')
    w('<div class="box warn"><h3>Trois réserves à lire d’abord</h3>'
      '<p><em>« Qui » est une application, pas une personne.</em> Meta nomme l’outil qui a publié, jamais '
      'l’individu. « À la main » veut dire qu’aucune application n’est en cause.</p>'
      '<p><em>Seul Facebook va jusqu’au 31 décembre.</em> Instagram, les abonnés et les budgets s’arrêtent '
      'au 14.</p>'
      '<p><em>Les abonnés ne sont pas connus mois par mois</em>, seulement sur toute la période.</p></div>')
    w("</div>")

    w('<div class="sec"><h3>Ce qu’il faut retenir</h3><ul class="puces">'
      '<li>Le réseau a publié <em>240 posts sur six pages</em> Facebook. L’agence en annonçait 145, sur quatre '
      'comptes seulement : Gembloux et Berlo n’y figuraient pas.</li>'
      '<li>L’agence tient deux pages : la marque (32 posts sur 38) et Halle (23 sur 49). Sur les quatre '
      'autres, elle a publié <em>6 posts en quatre mois</em>.</li>'
      '<li>Décembre est le mois du réseau : 117 posts sur 240, dont 93 faits à la main, quand l’agence tombe '
      'à 6.</li>'
      '<li>Gembloux n’a plus rien publié depuis le 16 octobre.</li>'
      '<li>72 % du budget Meta est allé à la notoriété et à la recherche de franchisés, 21 % aux promotions '
      'produits. Côté Google, 1 680 € prélevés du 2 novembre au 14 décembre pour 350 € prévus.</li>'
      '</ul></div>')
    w(foot("1 / 7") + "</section>")

    # ───────────────────────────── page 2 — combien
    w('<section class="page">' + head("Les publications · 1 / 2"))
    w('<div class="sec"><h2>Combien de posts, par magasin et par mois</h2>'
      '<p class="lede" style="font-size:9pt">Posts publiés et visibles sur chaque page, lus chez Meta. '
      'Brouillons, posts programmés et posts masqués exclus.</p></div>')

    w('<div class="sec"><table><caption>Posts Facebook publiés, 1<sup>er</sup> septembre – 31 décembre 2026</caption><thead><tr>'
      "<th>Magasin</th><th>Page Facebook</th>" + "".join(f"<th class=num>{m}</th>" for m in MOIS)
      + "<th class=num>Total</th></tr></thead><tbody>" + tableau_par_mois() + "</tbody></table>"
      '<p class="note">Facebook seulement. L’agence comptait de son côté 65 contenus Instagram sur le compte '
      'de la marque (1<sup>er</sup> août – 14 décembre).</p></div>')

    w('<div class="sec"><h3>Le rythme, mois par mois</h3><div class="bars">'
      + barres_mois() + "</div>"
      '<p class="note">Décembre pèse près de la moitié de la période — et c’est le mois où l’outil de '
      'l’agence ne signe plus que 6 posts.</p></div>')

    w('<div class="sec"><table><caption>Ce que l’agence mesurait de son côté (1<sup>er</sup> août – 14 décembre)</caption><thead><tr>'
      "<th>Magasin</th><th>Page ou compte</th><th>Publié par</th><th class=num>Contenus</th>"
      "<th>Dont</th><th class=num>Portée moy.</th><th class=num>Réactions moy.</th>"
      "</tr></thead><tbody>" + tableau_pages() + "</tbody></table>"
      '<p class="note">Portée et réactions : posts du fil, chiffres organiques. Ce tableau compte aussi les '
      'stories, que le relevé Meta n’inclut pas.</p></div>')
    w(foot("2 / 7") + "</section>")

    # ───────────────────────────── page 3 — qui a posté
    w('<section class="page">' + head("Les publications · 2 / 2"))
    w('<div class="sec"><h2>Qui a posté quoi</h2>'
      '<p class="lede" style="font-size:9pt">Pour chaque post, Meta dit quelle application l’a créé. Trois '
      'auteurs se partagent les 240 posts de la période.</p></div>')

    w('<div class="sec"><table><caption>Qui a posté, mois par mois, sur tout le réseau</caption><thead><tr>'
      "<th>Qui publie</th>" + "".join(f"<th class=num>{m}</th>" for m in MOIS)
      + "<th class=num>Total</th><th class=num>Part</th></tr></thead><tbody>"
      + tableau_auteur_mois() + "</tbody></table>"
      '<p class="note">De septembre à novembre, l’agence et les magasins font jeu égal. En décembre, l’agence '
      'tombe à 6 posts quand les magasins en publient 93.</p></div>')

    w('<div class="sec"><table><caption>Qui tient chaque page</caption><thead><tr>'
      "<th>Magasin</th><th>Page Facebook</th>"
      + "".join(f"<th class=num>{a}</th>" for a in ORDRE)
      + "<th class=num>Total</th></tr></thead><tbody>" + tableau_auteur_page() + "</tbody></table>"
      '<p class="note">L’agence est chez elle sur deux pages : la marque et Halle. Ailleurs, les magasins '
      'publient eux-mêmes.</p></div>')

    w('<div class="sec two">')
    w('<div class="box creme"><h3>Comment lire « qui »</h3>'
      '<p><em>Metricool</em> est l’outil de programmation de Collectif Marketing : ces posts sont les siens.</p>'
      '<p><em>L’application du réseau</em> est l’application Meta d’Atelier by, celle du module Social.</p>'
      '<p><em>À la main</em> signifie qu’aucune application n’a publié : quelqu’un ayant les droits sur la page '
      'a posté depuis Facebook. Meta ne dit jamais qui. Si l’agence a posté une fois sans passer par son outil, '
      'ce post compte ici.</p></div>')
    w('<div class="box"><h3>Deux faits d’attribution, sur décembre</h3>'
      '<p>Les <em>horaires de fin d’année</em> n’ont été publiés que sur la page de Gosselies, à la demande de '
      'Max. L’agence écrit n’avoir reçu ni les horaires des autres points de vente, ni de demande à ce sujet.</p>'
      '<p>Le <em>contenu galette</em> publié par l’agence le 23 décembre, tourné chez Harmonie, a été supprimé '
      'par Atelier by le lendemain.</p></div>')
    w("</div>")
    w(foot("3 / 7") + "</section>")

    # ───────────────────────────── page 4 — abonnés
    w('<section class="page">' + head("Les abonnés"))
    w('<div class="sec"><h2>Les abonnés gagnés</h2>'
      '<p class="lede" style="font-size:9pt">Du 1<sup>er</sup> août au 14 décembre 2026, page par page, '
      'd’après le bilan de l’agence.</p></div>')

    w('<div class="sec"><table><caption>Abonnés au début et à la fin de la période</caption><thead><tr>'
      "<th>Magasin</th><th>Page ou compte</th><th class=num>Au 1<sup>er</sup> août</th>"
      "<th class=num>Au 14 déc.</th><th class=num>Gagnés</th><th class=num>Progression</th>"
      "</tr></thead><tbody>" + tableau_abonnes() + "</tbody></table>"
      '<p class="note">Instagram : le suivi des abonnés commence le 30 août. Le total ne retient que les quatre '
      'pages Facebook, pour ne pas additionner deux réseaux. Les pages de Berlo et de Gembloux ne sont pas '
      'suivies par l’agence : leurs abonnés ne sont pas connus.</p></div>')

    w('<div class="sec"><h3>Abonnés gagnés sur la période</h3><div class="bars">')
    gains = [(p["magasin"] + " · " + ("IG" if p["reseau"] == "Instagram" else "FB"), p["fin"] - p["deb"]) for p in PAGES]
    mx = max(g for _, g in gains)
    for lab, g in gains:
        w(bar(g, mx, lab))
    w("</div></div>")

    w('<div class="sec two">')
    w('<div class="box"><h3>Ce que cela dit</h3>'
      '<p>La page de la marque progresse le plus vite en pourcentage (+54 %) parce qu’elle part de 398 abonnés. '
      'En volume, c’est Gosselies qui en gagne le plus : +382, soit la moitié des 776 abonnés Facebook gagnés '
      'par le réseau — et c’est aussi la page qui publie le plus, 77 posts.</p>'
      '<p>Sombreffe est la plus à l’arrêt : +53 abonnés en quatre mois et demi, pour 1 276 personnes au départ, '
      'malgré 47 posts.</p></div>')
    w('<div class="box warn"><h3>Le mois par mois n’est pas disponible</h3>'
      '<p>Vous demandez les abonnés gagnés <em>par mois</em>. Le bilan de l’agence ne donne que le début et la '
      'fin de la période.</p>'
      '<p>Le détail jour par jour existe chez Meta — les mesures <em>page_daily_follows_unique</em> et '
      '<em>page_daily_unfollows_unique</em> de chaque page — et le module Social du cockpit sait déjà les lire. '
      'La même sonde qui a compté les 240 posts peut les relever.</p></div>')
    w("</div>")
    w(foot("4 / 7") + "</section>")

    # ───────────────────────────── page 5 — la publicité mesurée chez Meta
    w('<section class="page">' + head("Les budgets · 1 / 3"))
    w('<div class="sec"><h2>Ce que la publicité a réellement coûté</h2>'
      '<p class="lede" style="font-size:9pt">Compte publicitaire Meta du réseau, lu le 1<sup>er</sup> janvier '
      '2027. Le compte est facturé en zlotys : les montants sont donnés tels que Meta les rend.</p></div>')

    w('<div class="sec"><table><caption>Dépense Meta, mois par mois</caption><thead><tr>'
      "<th>Mois</th><th class=num>Dépense</th><th class=num>Impressions</th><th class=num>Portée</th>"
      "<th class=num>Clics</th></tr></thead><tbody>" + tableau_meta_mois() + "</tbody></table>"
      '<p class="note">Décembre est ici le mois <em>entier</em> — la seule source qui aille au-delà du 14. '
      'Octobre coûte le plus et clique le plus ; décembre achète le plus d’impressions pour le moins de '
      'clics.</p></div>')

    w('<div class="sec"><table><caption>Où est allé l’argent, campagne par campagne</caption><thead><tr>'
      "<th>Campagne</th><th class=num>Dépense</th><th class=num>Part</th>"
      "</tr></thead><tbody>" + tableau_meta_campagnes() + "</tbody></table></div>")

    w('<div class="sec"><h3>Regroupées par objet</h3><div class="bars">' + barres_familles() + "</div>"
      '<p class="note">Notoriété et recherche de franchisés pèsent ensemble 72 % du budget Meta ; les '
      'promotions produits, 21 %.</p></div>')
    w(foot("5 / 7") + "</section>")

    # ───────────────────────────── page 6 — ce que l'agence a facturé
    w('<section class="page">' + head("Les budgets · 2 / 3"))
    w('<div class="sec"><h2>Ce que l’agence a facturé</h2>'
      '<p class="lede" style="font-size:9pt">Chiffres du bilan de Collectif Marketing et du fil de courriels. '
      'Montants HTVA, en euros.</p></div>')

    w('<div class="sec two-a">')
    w('<div><table><caption>Publicité, d’après l’agence</caption><thead><tr>'
      "<th>Mois</th><th class=num>Facebook &amp; Instagram</th><th class=num>Google Ads</th>"
      "<th class=num>Total</th></tr></thead><tbody>" + tableau_pub() + "</tbody></table>"
      '<p class="note">Décembre s’arrête au 14. Ces euros ne sont pas la conversion des zlotys de la page '
      'précédente : les taux qu’ils impliquent varient d’un mois à l’autre (4,6 puis 5,0 zlotys par euro). '
      'Le périmètre diffère — l’agence ne compte pas les campagnes lancées par Atelier by en direct.</p></div>')
    w('<div><table><caption>Prélèvements Google constatés</caption><thead><tr>'
      "<th>Date</th><th class=num>Montant</th></tr></thead><tbody>" + prelev() + "</tbody></table>"
      '<p class="note">Relevés par Atelier by le 14 décembre. Google prélève au seuil atteint, pas en fin de '
      'mois. Novembre et décembre réunis : 1 596 € dépensés, 1 680 € prélevés.</p></div>')
    w("</div>")

    w('<div class="sec"><table><caption>Ce que chaque service a coûté, sur tout le contrat</caption><thead><tr>'
      "<th>Service</th><th class=num>Publicité</th><th class=num>Agence</th><th class=num>Total</th>"
      "</tr></thead><tbody>" + tableau_services() + "</tbody></table>"
      '<p class="note">Les honoraires sont les 10 factures de juin à novembre 2026, setup et tournages de juin '
      'et juillet compris. Forfait mensuel : 3 150 € HTVA. Décembre n’y est pas encore.</p></div>')

    w('<div class="sec"><table><caption>Jours de campagne à l’arrêt</caption><thead><tr>'
      "<th>Plateforme</th><th>Mois</th><th>Détail</th><th class=num>Jours</th><th class=num>Du mois</th>"
      "</tr></thead><tbody>" + tableau_coupures() + "</tbody></table>"
      '<p class="note">Paiement refusé : les deux plateformes suspendent tout jusqu’au règlement, et la reprise '
      'coûte encore quelques jours d’apprentissage.</p></div>')
    w(foot("6 / 7") + "</section>")

    # ───────────────────────────── page 7 — décisions et suite
    w('<section class="page">' + head("Les budgets · 3 / 3"))
    w('<div class="sec"><h2>Les décisions de budget</h2></div>')

    w('<div class="sec"><h3>Ce qui a été décidé, d’octobre à fin décembre</h3>'
      '<ul class="chrono">' + chrono() + "</ul></div>")

    w('<div class="sec two">')
    w('<div class="box warn"><h3>À regarder tout de suite : le compte est en défaut</h3>'
      '<p>Meta donne au compte publicitaire du réseau le statut 3, qui désigne un compte <em>non réglé</em> — '
      'une somme due. Cela concorde avec les arrêts répétés pour défaut de paiement, et avec les campagnes '
      'Meta à l’arrêt depuis le 12 décembre.</p>'
      '<p>Deux campagnes sont encore <em>actives</em> alors que leur fenêtre est passée : « horaire de '
      'vacances » (416 zlotys au total) et une publication néerlandophone du 4 au 6 décembre (60 zlotys par '
      'jour). À vérifier dans l’interface Meta.</p></div>')
    w('<div class="box"><h3>Ce que devient le contrat en 2027</h3>'
      '<p>Le forfait mensuel passe de 3 150 € à 1 110 € HTVA : 520 € pour la gestion des campagnes Meta Ads et '
      'le suivi des prospects, 590 € pour le forfait de tournage trimestriel.</p>'
      '<p>Le community management et la gestion Google Ads sortent du forfait — le réseau les reprend en '
      'interne. Économie : 2 040 € par mois, soit 24 480 € sur l’année.</p></div>')
    w("</div>")

    w('<div class="sec"><div class="box creme"><h3>Ce qui reste à relever</h3>'
      '<p>Les publications Facebook, leurs auteurs et la dépense publicitaire Meta sont désormais mesurés '
      'jusqu’au 31 décembre. Deux choses manquent encore : les contenus <em>Instagram</em> du 15 au '
      '31 décembre, et les <em>abonnés gagnés mois par mois</em>, que Meta donne jour par jour.</p>'
      '<p>La dépense <em>Google Ads</em> reste celle de l’agence : le module n’a plus de jeton développeur '
      'Google depuis le 9 septembre 2026, et le compte Google n’est pas reconnecté.</p></div></div>')
    w(foot("7 / 7") + "</section>")

    w("</body></html>")
    return o.getvalue()


if __name__ == "__main__":
    import pathlib
    p = pathlib.Path(__file__).parent / "audit.html"
    html = document()
    p.write_text(html, encoding="utf-8")
    print("écrit :", p, len(html), "octets")
