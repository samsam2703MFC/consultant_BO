# La planche de la maquette : avant | après (captures de capturer.cjs), puis les trois places du texte et les quatre animations.
#   python3 banc/planche.py marketing/app/docs/maquettes/carte-post-textes-animation marketing/app/api/social/public/fonts
import sys
from PIL import Image, ImageDraw, ImageFont
D=sys.argv[1]; F=sys.argv[2]
f1=ImageFont.truetype(F+'/Gotham_Medium.otf',34); f2=ImageFont.truetype(F+'/Gotham_Light.otf',26)
H=2300
def carte(n):
    i=Image.open(f'{D}/{n}.png').convert('RGB'); return i.crop((0,0,i.width,min(i.height,H)))
cols=[('Avant · en ligne','avant-2-carte'),('Après · les textes, le texte en haut','apres-1-textes'),('Après · animation « Le prix apparaît »','apres-4-animation')]
W=3*696+4*60
top=Image.new('RGB',(W,H+120),'#faf7f2'); d=ImageDraw.Draw(top)
for k,(t,n) in enumerate(cols):
    x=60+k*(696+60); d.text((x,40),t,font=f1,fill='#7a1f2b' if k else '#555'); top.paste(carte(n),(x,110))
# Les trois places du texte, puis les quatre animations (un instant chacune).
vw=420; vh=525
pos=[('En haut','texte-haut.jpg'),('À gauche','texte-gauche.jpg'),('En bas','texte-bas.jpg')]
an=[('Le texte entre','instant-entree-1.jpg'),('Zoom sur le produit','instant-zoom-0.jpg'),('Le prix apparaît','instant-prix-1.jpg'),('Les produits défilent','instant-defile-1.jpg')]
RW=60+7*(vw+30)+60+30; row=Image.new('RGB',(max(W,RW),vh+140),'#faf7f2'); d=ImageDraw.Draw(row)
d.text((60,20),'Le texte : trois places, la photo garde sa taille',font=f1,fill='#7a1f2b')
d.text((60+3*(vw+30)+60,20),'Animation : quatre modèles (vidéos 6 à 8 s)',font=f1,fill='#7a1f2b')
x=60
for i,(t,f) in enumerate(pos+an):
    if i==3: x+=60
    im=Image.open(f'{D}/img/{f}').convert('RGB').resize((vw,vh)); row.paste(im,(x,80)); d.text((x,80+vh+14),t,font=f2,fill='#333'); x+=vw+30
W2=max(W,RW)
s=Image.new('RGB',(W2,top.height+row.height),'#faf7f2'); s.paste(top,(0,0)); s.paste(row,(0,top.height))
s.save(f'{D}/planche.png'); print(s.size)
