# -*- coding: utf-8 -*-
"""Audit A4 des réseaux sociaux et des budgets — 1er septembre → 31 décembre 2026.

Toutes les valeurs viennent de sources nommées dans le document : le bilan de Collectif
Marketing (1er août → 14 décembre, données au 21/12 ; sources Meta Ads, Google Ads, Metricool,
factures) et le fil de courriels Atelier by / Collectif Marketing. Rien n'est estimé ni inventé.
"""
import io

E = "\u00a0"   # espace insécable (milliers) — U+202F ne sort pas dans Gotham
NB = "\u00a0"  # espace insécable


def n(v, dec=0):
    return f"{v:,.{dec}f}".replace(",", "#").replace(".", ",").replace("#", E)


def eur(v, dec=2):
    return n(v, dec) + NB + "€"


# ───────────────────────────────────────────────────────────────────── données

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

MOIS = ["Septembre", "Octobre", "Novembre", "Déc. (1–14)"]
PAR_MOIS = {
    "Réseau / marque — Atelier by (FB + IG)": [33, 40, 27, 3],
    "Halle — Atelier by Halle (FB, NL)": [2, 16, 19, 5],
}

PUB = [("Octobre", 945.43, 316.48), ("Novembre", 648.91, 1055.62), ("Déc. (1–14)", 391.69, 540.69)]

PRELEV = [("02/11", 132), ("09/11", 200), ("25/11", 350), ("02/12", 498), ("14/12", 500)]

COUPURES = [
    ("Meta", "Octobre", "9 oct. · 12 → 16 oct. (4,3 j) · 28 oct.", 4.7, 15),
    ("Meta", "Novembre", "3–4 nov. · 8–9 nov. · 11 → 15 nov. (4,2 j) · 17 → 28 nov. (11,1 j)", 17.3, 58),
    ("Meta", "Déc. (1–14)", "à l’arrêt depuis le 12 décembre, 21 h", 2.1, 15),
    ("Google", "Octobre", "2 → 20 oct. : carte refusée, puis revérification", 19, 61),
    ("Google", "Novembre", "7–8 nov. · 23–24 nov.", 4, 13),
    ("Google", "Déc. (1–14)", "aucune ; mais coupé de nouveau depuis le 20 décembre", 0, 0),
]

CHRONO = [
    ("2 oct.", "Google Ads est coupé : carte de paiement refusée, puis revérification du compte, enregistré au nom d’une société polonaise et non belge."),
    ("15 oct.", "Un nouveau moyen de paiement est validé. Les annonces Google reprennent le 21 octobre, après 19 jours d’arrêt."),
    ("novembre", "À la suite d’un call, les budgets publicitaires sont doublés. L’agence comprend que cela vaut pour Meta <em>et</em> pour Google Ads, et adapte les deux."),
    ("2 nov. → 14 déc.", f"Prélèvements Google constatés sur le compte : 1{E}680{NB}€ au total, dont 682{NB}€ en novembre et 998{NB}€ du 1<sup>er</sup> au 14 décembre."),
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

AUTEURS = [
    ("Collectif Marketing", 145, "Les 145 contenus mesurés : la page et le compte de la marque, et la page néerlandophone de Halle."),
    ("Les magasins eux-mêmes", None, "Sombreffe (Harmonie) et Gosselies (Max &amp; Sandra) publient leurs propres contenus — horaires, recrutement, événements. Le bilan de l’agence ne les compte pas."),
    ("Atelier by en direct", None, "Campagnes Meta lancées en direct par Atelier by : explicitement exclues du bilan de l’agence."),
]

# ───────────────────────────────────────────────────────────────────── fragments

def bar(valeur, maxi, libelle, suffixe=""):
    pct = 0 if not maxi else round(100.0 * valeur / maxi, 2)
    return (f'<div class="bar-row"><span class="bar-lab">{libelle}</span>'
            f'<span class="bar-track"><span class="bar-fill" style="width:{pct}%"></span></span>'
            f'<span class="bar-val">{n(valeur)}{suffixe}</span></div>')


def barres_mois():
    tot = [sum(PAR_MOIS[k][i] for k in PAR_MOIS) for i in range(4)]
    m = max(tot)
    return "".join(bar(tot[i], m, MOIS[i]) for i in range(4))


def barres_pub():
    tot = [round(fb + gg) for _, fb, gg in PUB]
    m = max(tot)
    return "".join(bar(tot[i], m, PUB[i][0], NB + "€") for i in range(len(PUB)))


def tableau_par_mois():
    out = []
    for k, v in PAR_MOIS.items():
        out.append(f"<tr><th scope=row>{k}</th>" + "".join(f"<td class=num>{n(x)}</td>" for x in v)
                   + f"<td class='num fort'>{n(sum(v))}</td></tr>")
    for nom in ("Sombreffe — Harmonie (FB)", "Gosselies — Max &amp; Sandra (FB)"):
        out.append(f"<tr class=absent><th scope=row>{nom}</th>" + "<td class='num nd'>n.d.</td>" * 4
                   + "<td class='num nd'>non compté</td></tr>")
    tot = [sum(PAR_MOIS[k][i] for k in PAR_MOIS) for i in range(4)]
    out.append("<tr class=total><th scope=row>Total mesuré</th>"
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
    out.append(f"<tr class=total><th scope=row colspan=2>Les 4 pages Facebook ensemble</th>"
               f"<td class=num>{n(td)}</td><td class=num>{n(tf)}</td>"
               f"<td class='num fort'>+{n(g)}</td><td class=num>+{n(100.0*g/td,0)}{NB}%</td></tr>")
    return "".join(out)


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
    out.append(f"<tr class=total><th scope=row>Total 1<sup>er</sup> août → 14 décembre</th><td class=num>{eur(a)}</td>"
               f"<td class=num>{eur(b)}</td><td class='num fort'>{eur(a+b)}</td></tr>")
    return "".join(out)


def tableau_auteurs():
    out = []
    for qui, nb, quoi in AUTEURS:
        v = f"{n(nb)}" if nb else "non mesuré"
        cls = "num fort" if nb else "num nd"
        out.append(f"<tr><th scope=row>{qui}</th><td class='{cls}'>{v}</td><td class=fine>{quoi}</td></tr>")
    return "".join(out)


def chrono():
    return "".join(f"<li><span class=date>{d}</span><span class=txt>{t}</span></li>" for d, t in CHRONO)


def prelev():
    t = sum(v for _, v in PRELEV)
    r = "".join(f"<tr><td>{d}</td><td class=num>{n(v)}{NB}€</td></tr>" for d, v in PRELEV)
    return r + f"<tr class=total><td>Total</td><td class='num fort'>{n(t)}{NB}€</td></tr>"


# ───────────────────────────────────────────────────────────────────── document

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
.cover-top{flex:0 0 auto;margin-bottom:5mm}
.kicker{font-size:8pt;text-transform:uppercase;letter-spacing:.16em;color:var(--accent);font-weight:700;margin-bottom:5mm}
.sub{font-size:9pt;color:var(--muted);margin-top:3mm}
.rule{height:2px;background:var(--accent);width:26mm;margin:6mm 0}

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
    return (f'<div class="foot"><span>Audit réseaux sociaux &amp; budgets · 1<sup>er</sup> septembre → 31 décembre 2026</span>'
            f'<span>{num}</span></div>')


def document():
    o = io.StringIO()
    w = o.write
    w(f"<!DOCTYPE html><html lang=fr><head><meta charset=utf-8>"
      f"<title>Audit réseaux sociaux et budgets — septembre à décembre 2026</title>"
      f"<style>{CSS}</style></head><body>")

    # ───────────────────────────── page 1 — couverture et synthèse
    w('<section class="page">')
    w('<div class="cover-top">')
    w('<div class="kicker">Conclusion du travail avec Collectif Marketing</div>')
    w("<h1>Audit des réseaux<br>sociaux et des budgets</h1>")
    w('<div class="rule"></div>')
    w('<p class="lede">Ce que le réseau a publié sur Facebook et Instagram du 1<sup>er</sup> septembre au '
      '31 décembre 2026, qui l’a publié, ce que les pages ont gagné en abonnés, et ce que la publicité '
      'et l’agence ont coûté sur les trois derniers mois.</p>')
    w('<p class="sub">Établi le 1<sup>er</sup> janvier 2027 · montants HTVA</p>')
    w("</div>")

    w('<div class="sec"><h3>Les chiffres de la période</h3><div class="kpis">')
    for v, l in [
        ("145", "contenus publiés par l’agence sur les comptes qu’elle gère — 38 Facebook marque, 65 Instagram, 42 Halle"),
        ("+776", f"abonnés gagnés sur les 4 pages Facebook du réseau, de 7{E}071 à 7{E}847 (+11{NB}%)"),
        (f"3{E}899{NB}<small>€</small>", "de publicité sur octobre, novembre et décembre (1–14) : Meta et Google"),
        (f"3{E}150{NB}<small>€</small>", "de forfait agence par mois, ramené à 1 110 € à partir de janvier 2027"),
        ("24,1 j", "de campagnes Meta à l’arrêt sur octobre → 14 décembre, faute de paiement"),
        ("23 j", "de campagnes Google à l’arrêt sur la même période, dont 19 en octobre"),
    ]:
        w(f'<div class="kpi"><div class="v">{v}</div><div class="l">{l}</div></div>')
    w("</div></div>")

    w('<div class="sec two-a">')
    w('<div class="box"><h3>Ce que couvre cet audit</h3>'
      '<p>Cinq pages : la page Facebook et le compte Instagram de la marque, la page néerlandophone '
      'de Halle, la page d’Harmonie à Sombreffe et celle de Max &amp; Sandra à Gosselies.</p>'
      '<p>Les sources sont nommées à chaque tableau : le bilan remis par Collectif Marketing '
      '(données Metricool, Meta Ads, Google Ads et factures, arrêtées au 14 décembre) et le fil '
      'de courriels entre Atelier by et l’agence.</p></div>')
    w('<div class="box warn"><h3>Trois réserves à lire d’abord</h3>'
      '<p><em>Le 15 au 31 décembre manque.</em> Le bilan de l’agence s’arrête au 14 décembre.</p>'
      '<p><em>Deux magasins ne sont pas comptés.</em> Sombreffe et Gosselies publient eux-mêmes ; '
      'l’agence ne mesure pas leurs contenus.</p>'
      '<p><em>Les abonnés ne sont pas connus mois par mois</em>, seulement sur toute la période.</p></div>')
    w("</div>")

    w('<div class="sec"><h3>Ce qu’il faut retenir</h3><ul class="puces">'
      '<li>Le rythme de publication tient jusqu’en novembre, puis s’effondre en décembre : '
      '3 contenus sur la marque du 1<sup>er</sup> au 14, contre 40 en octobre.</li>'
      '<li>La page Facebook de la marque est celle qui progresse le plus vite (+54 %), mais elle part '
      'de loin : 612 abonnés, contre 4 622 à Gosselies.</li>'
      '<li>Le budget Google a dérapé : 1 680 € prélevés entre le 2 novembre et le 14 décembre pour '
      '350 € mensuels prévus. Il est depuis plafonné à 300 €.</li>'
      '<li>Un quart de la période, les campagnes ne tournaient pas : défauts de paiement, dont 11 jours '
      'd’affilée en plein novembre.</li>'
      '</ul></div>')
    w(foot("1 / 6") + "</section>")

    # ───────────────────────────── page 2 — publications
    w('<section class="page">' + head("Les publications · 1 / 2"))
    w('<div class="sec"><h2>Combien de posts, par magasin et par mois</h2>'
      '<p class="lede" style="font-size:9pt">Contenus publiés : posts du fil, reels et stories confondus.</p></div>')

    w('<div class="sec"><table><caption>Contenus publiés par mois</caption><thead><tr>'
      "<th>Magasin et page</th>" + "".join(f"<th class=num>{m}</th>" for m in MOIS)
      + "<th class=num>Total</th></tr></thead><tbody>" + tableau_par_mois() + "</tbody></table>"
      '<p class="note">Le bilan de l’agence ne sépare pas Facebook et Instagram mois par mois pour les '
      'comptes de la marque : les 33, 40, 27 et 3 contenus additionnent les deux. Décembre s’arrête '
      'au 14. Les pages de Sombreffe et de Gosselies publient leurs propres contenus — horaires, '
      'recrutement, événements — que l’agence ne compte pas.</p></div>')

    w('<div class="sec"><h3>Le rythme, mois par mois (total mesuré)</h3><div class="bars">'
      + barres_mois() + "</div>"
      '<p class="note">Octobre est le mois le plus actif. Décembre n’est compté que sur 14 jours, '
      'mais même ramené au mois entier il reste loin derrière : les contenus prévus attendaient une '
      'validation d’Atelier by.</p></div>')

    w('<div class="sec"><table><caption>Le détail, page par page (1<sup>er</sup> août → 14 décembre)</caption><thead><tr>'
      "<th>Magasin</th><th>Page ou compte</th><th>Publié par</th><th class=num>Contenus</th>"
      "<th>Dont</th><th class=num>Portée moy.</th><th class=num>Réactions moy.</th>"
      "</tr></thead><tbody>" + tableau_pages() + "</tbody></table>"
      '<p class="note">Portée et réactions : posts du fil uniquement, chiffres organiques — les vues '
      'venues de la publicité sont retirées. Réactions = réactions, commentaires et partages.</p></div>')
    w(foot("2 / 6") + "</section>")

    # ───────────────────────────── page 3 — qui a posté
    w('<section class="page">' + head("Les publications · 2 / 2"))
    w('<div class="sec"><h2>Qui a posté quoi</h2>'
      '<p class="lede" style="font-size:9pt">Depuis le 1<sup>er</sup> septembre 2026, la règle du réseau est '
      'la même pour tous : une demande de post d’un franchisé passe par l’application, puis Collectif '
      'Marketing publie. Un post publié en direct, hors application, est un « post sauvage ».</p></div>')

    w('<div class="sec"><table><caption>Le nombre de contenus porté par chacun</caption><thead><tr>'
      "<th>Qui publie</th><th class=num>Contenus</th><th>Ce que cela recouvre</th>"
      "</tr></thead><tbody>" + tableau_auteurs() + "</tbody></table></div>")

    w('<div class="sec"><table><caption>Magasin par magasin</caption><thead><tr>'
      "<th>Magasin</th><th>Page</th><th>Qui tient la page</th><th class=num>Contenus mesurés</th>"
      "</tr></thead><tbody>"
      "<tr><th scope=row>Réseau / marque</th><td>Atelier by · Facebook</td>"
      "<td>Collectif Marketing</td><td class='num fort'>38</td></tr>"
      "<tr><th scope=row>Réseau / marque</th><td>atelierby_be · Instagram</td>"
      "<td>Collectif Marketing</td><td class='num fort'>65</td></tr>"
      "<tr><th scope=row>Halle</th><td>Atelier by Halle · Facebook</td>"
      "<td>Collectif Marketing, en néerlandais</td><td class='num fort'>42</td></tr>"
      "<tr class=absent><th scope=row>Sombreffe</th><td>Harmonie · Facebook</td>"
      "<td>Le magasin</td><td class='num nd'>non compté</td></tr>"
      "<tr class=absent><th scope=row>Gosselies</th><td>Max &amp; Sandra · Facebook</td>"
      "<td>Le magasin, et l’agence pour les horaires de fêtes, à la demande de Max</td>"
      "<td class='num nd'>non compté</td></tr>"
      "<tr class=total><th scope=row colspan=3>Total mesuré, tous portés par l’agence</th>"
      "<td class='num fort'>145</td></tr>"
      "</tbody></table></div>")

    w('<div class="sec two">')
    w('<div class="box"><h3>Deux faits d’attribution, sur décembre</h3>'
      '<p>Les <em>horaires de fin d’année</em> n’ont été publiés que sur la page de Gosselies, à la '
      'demande de Max. L’agence écrit n’avoir reçu ni les horaires des autres points de vente, ni de '
      'demande à ce sujet : Corbais, Sombreffe et Halle n’ont pas eu de publication d’horaires par '
      'l’agence.</p>'
      '<p>Le <em>contenu galette</em> publié par l’agence le 23 décembre, tourné chez Harmonie, a été '
      'supprimé par Atelier by le lendemain. Un second format, centré sur le produit, était prévu '
      'après le 26 décembre.</p></div>')
    w('<div class="box creme"><h3>Ce qui manque pour compléter ce tableau</h3>'
      '<p>Le nombre de posts publiés par Sombreffe et Gosselies sur leurs propres pages, et l’auteur '
      'de chaque post, se lisent chez Meta : le champ <em>admin_creator</em> de chaque publication dit '
      'quelle personne ou quelle application l’a créée.</p>'
      '<p>Le cockpit sait déjà le faire — c’est le rôle de Brand Guard, qui relit les pages Facebook '
      'et marque « sauvage » tout post qu’aucune demande ne porte. Il lui faut l’accès à Meta.</p></div>')
    w("</div>")
    w(foot("3 / 6") + "</section>")

    # ───────────────────────────── page 4 — abonnés
    w('<section class="page">' + head("Les abonnés"))
    w('<div class="sec"><h2>Les abonnés gagnés</h2>'
      '<p class="lede" style="font-size:9pt">Du 1<sup>er</sup> août au 14 décembre 2026, page par page.</p></div>')

    w('<div class="sec"><table><caption>Abonnés au début et à la fin de la période</caption><thead><tr>'
      "<th>Magasin</th><th>Page ou compte</th><th class=num>Au 1<sup>er</sup> août</th>"
      "<th class=num>Au 14 déc.</th><th class=num>Gagnés</th><th class=num>Progression</th>"
      "</tr></thead><tbody>" + tableau_abonnes() + "</tbody></table>"
      '<p class="note">Instagram : le suivi des abonnés commence le 30 août. Le total ne retient que '
      'les quatre pages Facebook, pour ne pas additionner deux réseaux différents.</p></div>')

    w('<div class="sec"><h3>Abonnés gagnés sur la période</h3><div class="bars">')
    gains = [(p["magasin"] + " · " + ("IG" if p["reseau"] == "Instagram" else "FB"), p["fin"] - p["deb"]) for p in PAGES]
    mx = max(g for _, g in gains)
    for lab, g in gains:
        w(bar(g, mx, lab))
    w("</div></div>")

    w('<div class="sec two">')
    w('<div class="box"><h3>Ce que cela dit</h3>'
      '<p>La page de la marque progresse le plus vite en pourcentage (+54 %) parce qu’elle part de '
      '398 abonnés. En volume, c’est Gosselies qui en gagne le plus : +382, soit la moitié des 776 '
      'abonnés Facebook gagnés par le réseau.</p>'
      '<p>Sombreffe est la page la plus à l’arrêt : +53 abonnés en quatre mois et demi, pour une '
      'communauté de 1 276 personnes au départ.</p></div>')
    w('<div class="box warn"><h3>Le mois par mois n’est pas disponible</h3>'
      '<p>Vous demandez les abonnés gagnés <em>par mois</em>. Le bilan de l’agence ne donne que le '
      'début et la fin de la période.</p>'
      '<p>Le détail jour par jour existe chez Meta — les mesures '
      '<em>page_daily_follows_unique</em> et <em>page_daily_unfollows_unique</em> de chaque page — et '
      'le module Social du cockpit sait déjà les lire. Il lui faut l’accès à Meta.</p></div>')
    w("</div>")
    w(foot("4 / 6") + "</section>")

    # ───────────────────────────── page 5 — budgets
    w('<section class="page">' + head("Les budgets · 1 / 2"))
    w('<div class="sec"><h2>Les budgets des trois derniers mois</h2>'
      '<p class="lede" style="font-size:9pt">Octobre, novembre et décembre 2026. Montants HTVA.</p></div>')

    w('<div class="sec two-a">')
    w('<div><table><caption>Publicité dépensée</caption><thead><tr>'
      "<th>Mois</th><th class=num>Facebook &amp; Instagram</th><th class=num>Google Ads</th>"
      "<th class=num>Total</th></tr></thead><tbody>" + tableau_pub() + "</tbody></table>"
      '<p class="note">Décembre s’arrête au 14. Le compte Meta est facturé en zlotys : chaque mois est '
      'converti en euros. Les campagnes lancées par Atelier by en direct ne sont pas comptées.</p></div>')
    w('<div><table><caption>Prélèvements Google constatés</caption><thead><tr>'
      "<th>Date</th><th class=num>Montant</th></tr></thead><tbody>" + prelev() + "</tbody></table>"
      '<p class="note">Relevés par Atelier by le 14 décembre. Google prélève au seuil atteint, pas en '
      'fin de mois : ces dates décalent la dépense, elles ne la contredisent pas. Novembre et décembre '
      'réunis : 1 596 € dépensés, 1 680 € prélevés, reliquat d’octobre compris.</p></div>')
    w("</div>")

    w('<div class="sec"><table><caption>Ce que chaque service a coûté, sur tout le contrat</caption><thead><tr>'
      "<th>Service</th><th class=num>Publicité</th><th class=num>Agence</th><th class=num>Total</th>"
      "</tr></thead><tbody>" + tableau_services() + "</tbody></table>"
      '<p class="note">Les honoraires sont les 10 factures de juin à novembre 2026, setup et tournages '
      'de juin et juillet compris. Forfait mensuel : 3 150 € HTVA. Décembre n’y est pas encore.</p></div>')

    w('<div class="sec"><table><caption>Jours de campagne à l’arrêt</caption><thead><tr>'
      "<th>Plateforme</th><th>Mois</th><th>Détail</th><th class=num>Jours</th><th class=num>Du mois</th>"
      "</tr></thead><tbody>" + tableau_coupures() + "</tbody></table>"
      '<p class="note">Paiement refusé : les deux plateformes suspendent tout jusqu’au règlement, et la '
      'reprise coûte encore quelques jours d’apprentissage.</p></div>')

    w(foot("5 / 6") + "</section>")

    # ───────────────────────────── page 6 — décisions, coupures, suite
    w('<section class="page">' + head("Les budgets · 2 / 2"))
    w('<div class="sec"><h2>Les décisions de budget</h2></div>')

    w('<div class="sec"><h3>Ce qui a été décidé, d’octobre à fin décembre</h3>'
      '<ul class="chrono">' + chrono() + "</ul></div>")

    w('<div class="sec two">')
    w('<div class="box creme"><h3>Pour clore l’audit : ce qui reste à lire chez Meta</h3>'
      '<p>Trois chiffres manquent, et tous les trois sont chez Meta :</p>'
      '<p>① les publications du 15 au 31 décembre, sur les cinq pages ; ② les posts de Sombreffe et '
      'de Gosselies, avec l’auteur de chacun ; ③ les abonnés gagnés mois par mois.</p>'
      '<p>Le module Social du cockpit lit déjà tout cela en direct chez Meta. Son jeton vit dans la '
      'table <em>erp_cles</em> de la base de production, sur un serveur qui ne répond plus depuis le '
      '19 décembre.</p></div>')
    w('<div class="box"><h3>Ce que devient le contrat en 2027</h3>'
      '<p>Le forfait mensuel passe de 3 150 € à 1 110 € HTVA : 520 € pour la gestion des campagnes '
      'Meta Ads et le suivi des prospects, 590 € pour le forfait de tournage trimestriel.</p>'
      '<p>Le community management et la gestion Google Ads sortent du forfait — le réseau les reprend '
      'en interne. Un forfait de post-production vidéo sera ajouté après concertation en janvier.</p>'
      '<p>Économie : 2 040 € par mois, soit 24 480 € sur l’année.</p></div>')
    w("</div>")
    w(foot("6 / 6") + "</section>")

    w("</body></html>")
    return o.getvalue()


if __name__ == "__main__":
    import pathlib
    p = pathlib.Path(__file__).parent / "audit.html"
    p.write_text(document(), encoding="utf-8")
    print("écrit :", p, len(document()), "octets")
