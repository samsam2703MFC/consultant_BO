#!/usr/bin/env python3
"""Assemble la maquette investisseurs en UN fichier (polices, logo, carte incorporés).
   pip install shapely fonttools brotli pillow ; python3 generer.py"""
import base64, io, json, os
from fontTools import subset
from fontTools.ttLib import TTFont
from PIL import Image
from shapely.geometry import shape
from shapely.ops import unary_union
ICI = os.path.dirname(os.path.abspath(__file__))
WEB = os.path.join(ICI, '../../../app/franchise/web')
GEO = os.path.join(ICI, '../../../app/crm/web/public/geo/codes_postaux.geojson')

def police(f):
    t = TTFont(os.path.join(WEB, 'src/fonts', f))
    o = subset.Options(); o.flavor = 'woff2'; o.layout_features = ['*']
    s = subset.Subsetter(o); s.populate(unicodes=list(range(32, 383)) + [0x2019, 0x2018, 0x201c, 0x201d, 0x2013, 0x2014, 0x2026, 0x20ac, 0xa0, 0x202f, 0x153, 0x152])
    s.subset(t); t.flavor = 'woff2'; b = io.BytesIO(); t.save(b)
    return 'data:font/woff2;base64,' + base64.b64encode(b.getvalue()).decode()

def image(f, w):
    im = Image.open(os.path.join(WEB, 'public/img', f)).convert('RGBA'); im.thumbnail((w, w))
    b = io.BytesIO(); im.save(b, 'PNG', optimize=True)
    return 'data:image/png;base64,' + base64.b64encode(b.getvalue()).decode()

def province(cp):
    n = int(cp)
    for a, b, p in [(1000,1299,'Bruxelles'),(1300,1499,'Brabant wallon'),(1500,1999,'Brabant flamand'),(2000,2999,'Anvers'),(3000,3499,'Brabant flamand'),
                    (3500,3999,'Limbourg'),(4000,4999,'Liège'),(5000,5999,'Namur'),(6000,6599,'Hainaut'),(6600,6999,'Luxembourg'),(7000,7999,'Hainaut'),
                    (8000,8999,'Flandre-Occidentale'),(9000,9999,'Flandre-Orientale')]:
        if a <= n <= b: return p

def xy(lon, lat): return ((lon - 2.5) * 200, (51.55 - lat) * 316)
g = {}
for f in json.load(open(GEO))['features']:
    g.setdefault(province(f['properties']['postcode']), []).append(shape(f['geometry']).buffer(0.0008))
carte = {}
for p, l in g.items():
    u = unary_union(l).simplify(0.006)
    polys = [q for q in (u.geoms if u.geom_type == 'MultiPolygon' else [u]) if q.area > 0.0015]
    carte[p] = ''.join('M' + 'L'.join('%.1f,%.1f' % xy(*c[:2]) for c in q.exterior.coords) + 'Z' for q in polys)

h = open(os.path.join(ICI, 'source.html'), encoding='utf-8').read()
for k, v in {'%%VANK%%': police('GC_Vank.woff2'), '%%G300%%': police('Gotham_Light.otf'), '%%G400%%': police('Gotham_Book.woff2'), '%%G500%%': police('Gotham_Medium.otf'),
             '%%LOGO%%': image('logo.png', 520), '%%LOGOB%%': image('logo-white.png', 520), '%%CARTE%%': json.dumps(carte, ensure_ascii=False)}.items():
    h = h.replace(k, v)
open(os.path.join(ICI, 'index.html'), 'w', encoding='utf-8').write(h)
print(len(h) // 1024, 'Ko')
