"""La planche des 8 onglets de l'Excel d'exemple : chaque onglet tel qu'il s'ouvre (ses premières lignes), lu dans le
vrai fichier produit par generer_excel.py. Écrit excel.html ; la capture : capturer.cjs excel.

    python3 panel/docs/maquettes/export-ventes-jour/planche_excel.py
"""
import html
from pathlib import Path

from openpyxl import load_workbook

ICI = Path(__file__).resolve().parent
wb = load_workbook(next(ICI.glob('Ventes-*.xlsx')))
LIGNES = {'Résumé': 10, 'Tickets': 12, 'Lignes': 12, 'Par vendeuse': 6, 'Par heure': 14, 'Par produit': 17, 'Par client': 13, 'Mouvements de caisse': 15}


def valeur(c):
    v = c.value
    if v is None:
        return ''
    f = c.number_format or ''
    if isinstance(v, (int, float)) and '€' in f:
        return f'{v:,.2f} €'.replace(',', ' ').replace('.', ',')
    if isinstance(v, (int, float)) and '%' in f:
        return (f'{v * 100:.1f} %' if '.0' in f else f'{v * 100:.0f} %').replace('.', ',')
    return str(v)


def onglet(ws):
    n = LIGNES[ws.title]
    rangs = list(ws.iter_rows(min_row=3, max_row=3 + n))
    if ws.title not in ('Résumé', 'Mouvements de caisse') and ws.max_row > 3 + n:
        rangs.append(None)
        rangs.append(list(ws.iter_rows(min_row=ws.max_row, max_row=ws.max_row))[0])
    tete = ''.join(f'<th>{chr(65 + i)}</th>' for i in range(ws.max_column))
    corps = []
    for k, r in enumerate(rangs):
        if r is None:
            corps.append(f'<tr class="saut"><td class="no">⋮</td><td colspan="{ws.max_column}">… {ws.max_row - 4 - n} lignes de plus …</td></tr>')
            continue
        cl = 'en' if k == 0 else ('tot' if r[0].value and str(r[0].value).startswith('Total') else '')
        if r[0].font and r[0].font.color is not None and r[0].font.color.rgb == '008D1D2C':
            cl = 'sec'
        if ws.title == 'Mouvements de caisse' and r[0].value in ('Heure',):
            cl = 'en'
        if r[0].value and all(c.value is None for c in r[1:]) and len(str(r[0].value)) > 30:
            corps.append(f'<tr class="{cl}"><td class="no">{r[0].row}</td><td colspan="{ws.max_column}" style="max-width:none;color:#777;font-style:italic">{html.escape(valeur(r[0]))}</td></tr>')
            continue
        cel = ''.join(f'<td class="{"n" if isinstance(c.value, (int, float)) and k else ""}">{html.escape(valeur(c))}</td>' for c in r)
        corps.append(f'<tr class="{cl}"><td class="no">{r[0].row}</td>{cel}</tr>')
    onglets = ''.join(f'<span class="{"on" if w.title == ws.title else ""}">{html.escape(w.title)}</span>' for w in wb.worksheets)
    titre, note = ws['A1'].value, ws['A2'].value or ''
    return f'''<section class="xl"><div class="bar"><b>{html.escape(wb_nom)}</b></div>
      <div class="t1">{html.escape(titre)}</div><div class="t2">{html.escape(note)}</div>
      <div class="grid"><table><thead><tr><th class="no"></th>{tete}</tr></thead><tbody>{"".join(corps)}</tbody></table></div>
      <div class="tabs">{onglets}</div></section>'''


wb_nom = next(ICI.glob('Ventes-*.xlsx')).name
pages = ''.join(onglet(ws) for ws in wb.worksheets)
(ICI / 'excel.html').write_text(f'''<!doctype html><html lang="fr"><meta charset="utf-8"><title>Excel d'exemple</title><style>
body {{ margin: 0; padding: 28px; background: #F7F3EC; font: 13px/1.35 "Segoe UI", Calibri, Arial, sans-serif; color: #222; }}
h1 {{ font: 600 20px Arial; margin: 0 0 4px; }} p.s {{ margin: 0 0 20px; color: #666; }}
.planche {{ display: grid; grid-template-columns: 1fr 1fr; gap: 22px; align-items: start; }}
.xl {{ background: #fff; border: 1px solid #cfcfcf; border-radius: 6px; overflow: hidden; }}
.bar {{ background: #1F6E43; color: #fff; padding: 6px 12px; font-size: 12px; }}
.t1 {{ padding: 8px 12px 0; font-weight: 700; font-size: 14px; }} .t2 {{ padding: 2px 12px 8px; color: #777; font-style: italic; font-size: 12px; min-height: 15px; }}
.grid {{ overflow: hidden; border-top: 1px solid #ddd; }}
table {{ border-collapse: collapse; width: 100%; font-size: 12px; }}
th {{ background: #f2f2f2; color: #666; font-weight: 400; border: 1px solid #e0e0e0; padding: 2px 6px; }}
td {{ border: 1px solid #ececec; padding: 3px 6px; white-space: nowrap; max-width: 190px; overflow: hidden; text-overflow: ellipsis; }}
td.no, th.no {{ background: #f2f2f2; color: #888; text-align: center; width: 24px; }}
td.n {{ text-align: right; font-variant-numeric: tabular-nums; }}
tr.en td:not(.no) {{ background: #F5EFE4; font-weight: 700; border-bottom: 1px solid #8D1D2C; white-space: normal; }}
tr.tot td:not(.no) {{ font-weight: 700; border-top: 1px solid #222; }}
tr.sec td:not(.no) {{ color: #8D1D2C; font-weight: 700; }}
tr.saut td {{ color: #999; font-style: italic; text-align: center; }}
.tabs {{ display: flex; gap: 2px; padding: 4px 6px; background: #f2f2f2; border-top: 1px solid #ddd; font-size: 11px; flex-wrap: wrap; }}
.tabs span {{ padding: 3px 8px; color: #555; }} .tabs span.on {{ background: #fff; color: #1F6E43; font-weight: 700; border-bottom: 2px solid #1F6E43; }}
</style><body><h1>Le fichier joint : {html.escape(wb_nom)}</h1>
<p class="s">Un fichier Excel, huit onglets. Chaque onglet tel qu'il s'ouvre (ses premières lignes). Données de démonstration, fictives.</p>
<div class="planche">{pages}</div></body></html>''')
print('✓ excel.html')
