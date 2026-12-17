# Maquette « après » : le revenu N face à N-1 de Gosselies, au Z, à date égale (données : donnees-gosselies.json,
# lues le 17/12/2026 par GET /shops/3/statistics/monthly-summary, lecture seule).
import json
D = json.load(open('donnees-gosselies.json'))
MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
def e(v, d=2): return f"{v:,.{d}f}".replace(',', ' ').replace('.', ',').replace(' ', '\u202f') + '\u00a0€'
def p(v): return f"{v:+.1f}".replace('.', ',') + '\u00a0%'
clos = D[:11]
s26, s25 = sum(o['z26'] for o in clos), sum(o['z25'] for o in clos)
t26, t25 = sum(o['tx26'] for o in clos), sum(o['tx25'] for o in clos)
haut = max(max(o['z26'], o['z25']) for o in D)
barres = ''
for i, o in enumerate(D):
    h26 = o['z26'] / haut * 150; h25 = o['z25'] / haut * 150
    enc = o['m'] == '12'
    barres += f'''<div class="bm"><div class="bb"><i class="n1" style="height:{h25:.0f}px" title="{MOIS[i]} 2025 : {e(o['z25'])}"></i><i class="n{' encb' if enc else ''}" style="height:{h26:.0f}px" title="{MOIS[i]} 2026 : {e(o['z26'])}"></i></div><span>{MOIS[i]}</span></div>'''
lignes = ''
for i, o in enumerate(D):
    enc = o['m'] == '12'
    d = (o['z26'] / o['z25'] - 1) * 100
    cl = 'ok' if d >= 0 else 'ko'
    pers = o['emp'] / o['ht'] * 100; frais = o['shop'] / o['ht'] * 100
    sc = o['sanscout'] / o['lignes'] * 100
    corr = f'<small>{e(o["corr"])} corrigés ensuite</small>' if o['corr'] else ''
    lignes += f'''<tr{' class="enc"' if enc else ''}><td>{MOIS[i]}{' <small>en cours</small>' if enc else ''}</td>
<td class="r"><b>{e(o['z26'])}</b>{corr}</td><td class="r g">{e(o['z25'])}</td>
<td class="r {'' if enc else cl}">{'—' if enc else p(d)}</td>
<td class="r">{o['tx26']:,}</td><td class="r">{e(o['z26'] / o['tx26'])}</td>
<td class="r">{e(o['b2b'], 0) if o['b2b'] else '—'}</td>
<td class="r">{f"{pers:.1f}".replace('.', ',')}&nbsp;%</td>
<td class="r {'ko' if frais > 30 else ''}">{f"{frais:.1f}".replace('.', ',')}&nbsp;%<small>{e(o['shop'], 0)}</small></td>
<td class="r g">non lu<small>{o['sanscout']} lignes sans coût ({sc:.0f}&nbsp;%)</small></td></tr>'''
html = f'''<!doctype html><html lang="fr"><meta charset="utf-8"><title>Revenu N / N-1 — après</title>
<style>
body{{margin:0;background:#F4F0EA;font:13px/1.4 "Gotham","Helvetica Neue",Arial,sans-serif;color:#1d1d1b}}
.w{{width:1180px;margin:0 auto;padding:22px}}
h1{{font-size:18px;margin:0 0 2px}} .sous{{color:#7a7368;margin:0 0 16px}}
.card{{background:#fff;border:1px solid #e6dfd4;border-radius:10px;padding:16px 18px;margin-bottom:14px}}
.lab{{font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:#7a7368;margin-bottom:10px}}
.kp{{display:grid;grid-template-columns:repeat(4,1fr);gap:14px}} .kp div b{{display:block;font-size:22px;margin:2px 0}}
.kp small,.g{{color:#8a8378}} .ok{{color:#3F7A52}} .ko{{color:#8D1D2C}}
.ch{{display:flex;gap:10px;align-items:flex-end;height:180px;padding-top:6px}} .bm{{flex:1;text-align:center;color:#7a7368;font-size:11px}}
.bb{{display:flex;gap:3px;justify-content:center;align-items:flex-end;height:155px}} .bb i{{display:block;width:26px;border-radius:3px 3px 0 0}}
.n{{background:#8D1D2C}} .n1{{background:#d8cfc2}} .encb{{background:repeating-linear-gradient(45deg,#8D1D2C 0 4px,#b9606b 4px 8px)}}
.leg{{color:#7a7368;font-size:11.5px;margin-top:8px}} .leg i{{display:inline-block;width:10px;height:10px;border-radius:2px;margin:0 4px 0 12px;vertical-align:-1px}}
table{{width:100%;border-collapse:collapse}} th{{font-size:11px;font-weight:500;color:#7a7368;text-align:left;padding:6px 8px;border-bottom:1px solid #e6dfd4}}
td{{padding:7px 8px;border-bottom:1px solid #f0ebe3;vertical-align:top}} .r{{text-align:right}} td small{{display:block;color:#8a8378;font-size:11px}}
tr.enc td{{color:#7a7368}} tr.tot td{{font-weight:600;border-top:2px solid #e6dfd4}}
.note{{color:#7a7368;font-size:12px;margin-top:10px;line-height:1.5}}
</style><div class="w">
<h1>Gosselies — le revenu 2026 face à 2025</h1><p class="sous">Chiffre au rapport de caisse (Z), comme au dashboard · mois clos face aux mêmes mois · lu dans TF Buddy le 17/12/2026</p>
<div class="card"><div class="lab">À date égale · janvier → novembre</div><div class="kp">
<div>CA 2026<b>{e(s26, 0)}</b><small>2025 : {e(s25, 0)}</small></div>
<div>Évolution<b class="ok">{p((s26 / s25 - 1) * 100)}</b><small>{e(s26 - s25, 0)}</small></div>
<div>Tickets<b>{t26:,}</b><small>2025 : {t25:,} · {p((t26 / t25 - 1) * 100)}</small></div>
<div>Panier moyen<b>{e(s26 / t26)}</b><small>2025 : {e(s25 / t25)}</small></div></div>
<p class="note">Décembre est en cours : il n'entre ni dans le total ni dans l'évolution (au 16/12, +20,5&nbsp;% sur les lignes de vente).</p></div>
<div class="card"><div class="lab">Revenu mensuel · 2026 face à 2025</div><div class="ch">{barres}</div>
<div class="leg"><i class="n"></i>2026 <i class="n1"></i>2025 <i class="encb"></i>mois en cours (pas comparé)</div></div>
<div class="card"><div class="lab">Détail par mois</div><table><tr><th>Mois</th><th class="r">CA 2026 (Z)</th><th class="r">CA 2025 (Z)</th><th class="r">Δ N-1</th><th class="r">Tickets</th><th class="r">Panier</th><th class="r">dont B2B</th><th class="r">Personnel / HT</th><th class="r">Frais / HT</th><th class="r">Matière</th></tr>
{lignes}
<tr class="tot"><td>Σ janv. → nov.</td><td class="r">{e(s26)}</td><td class="r g">{e(s25)}</td><td class="r ok">{p((s26 / s25 - 1) * 100)}</td><td class="r">{t26:,}</td><td class="r">{e(s26 / t26)}</td><td></td><td></td><td></td><td></td></tr></table>
<p class="note">Personnel et frais rapportés au CA hors TVA (pas au TTC). Les frais en bordeaux dépassent 30&nbsp;% : 25&nbsp;000&nbsp;€ par mois depuis juin et 36&nbsp;000&nbsp;€ en novembre, saisis dans les frais du magasin — à vérifier avec Max.
La matière n'est pas lue : TF Buddy rend « coût incomplet » chaque mois ; pas de food cost ni de marge nette tant que les recettes sans coût ne sont pas corrigées. Pas de colonne Déchets : TF Buddy ne rend pas ce chiffre.</p></div>
</div></html>'''
import re
open('apres.html', 'w').write(re.sub(r'(\d),(\d{3})', '\\1\u202f\\2', html))  # milliers à la française
