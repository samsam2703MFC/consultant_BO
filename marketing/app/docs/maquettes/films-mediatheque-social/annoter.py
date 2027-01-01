from PIL import Image, ImageDraw, ImageFont
import pathlib, textwrap
A = pathlib.Path('/home/user/consultant_BO/docs/maquettes/cm-films/a')
D = pathlib.Path('/home/user/consultant_BO/marketing/app/docs/maquettes/films-mediatheque-social')
VERT, CREME, TERRE = (46, 110, 78), (245, 239, 228), (110, 74, 43)
goth = lambda n: ImageFont.truetype(str(A / 'Gotham_Medium.otf'), n)
light = lambda n: ImageFont.truetype(str(A / 'Gotham_Light.otf'), n)

def annoter(src, dst, titre, points, legende, r=30, taille=24):
    im = Image.open(src).convert('RGB')
    f = light(taille); fg = goth(taille)
    lignes = []
    larg = max(20, int((im.width - 130) / (taille * 0.52)))
    for n, t in enumerate(legende, 1):
        w = textwrap.wrap(t, larg)
        lignes.append((n, w))
    bas = 90 + sum((len(w) * (taille + 10) + 14) for _, w in lignes)
    out = Image.new('RGB', (im.width, im.height + bas), CREME)
    out.paste(im, (0, 0)); d = ImageDraw.Draw(out)
    for n, (x, y) in enumerate(points, 1):
        d.ellipse((x - r, y - r, x + r, y + r), fill=VERT, outline=(255, 255, 255), width=4)
        d.text((x, y - r + 6), str(n), font=goth(int(r * 1.05)), fill=(255, 255, 255), anchor='ma')
    y = im.height + 30
    d.text((46, y), titre, font=goth(int(taille * 1.25)), fill=TERRE); y += int(taille * 2.0)
    for n, w in lignes:
        d.ellipse((46, y + 1, 46 + 25, y + 26), fill=VERT)
        d.text((59, y + 3), str(n), font=goth(int(taille * 0.78)), fill=(255, 255, 255), anchor='ma')
        for k, ligne in enumerate(w):
            d.text((90, y + 1 + k * (taille + 10)), ligne, font=f, fill=(40, 38, 35))
        y += len(w) * (taille + 10) + 14
    out.save(dst); print(dst.name, out.size)

annoter(D / '3-mediatheque-apres.png', D / '4-mediatheque-apres-annote.png',
        "La médiathèque du Marketing — ce que la maquette ajoute (liseré vert)",
        [(1010, 390), (1790, 1600), (1040, 1700), (2520, 1845), (2520, 2090)],
        ["Le filtre du mouvement : Mini-films · Illustrations animées · Morceaux. Aujourd'hui : 0 mini-film (aucun ne peut être généré : 0,08 crédit Higgsfield), 4 illustrations animées, 1 morceau.",
         "La durée, sur le badge de chaque vidéo. Elle se lit au dépôt ; la médiathèque ne la connaît pas encore.",
         "L'étiquette du mouvement, sur la tuile. Un film fini (texte, logo, produit) n'en porte pas : ce n'est pas un décor.",
         "Format : la taille et la durée d'une vidéo, à la place de « taille inconnue ».",
         "Mouvement : une ligne d'étiquettes de plus. Elle sort aussi vers « Écrans » et « Réseaux »."],
        r=38, taille=30)

annoter(D / '7-carte-post-apres.png', D / '8-carte-post-apres-annote.png',
        "Créer un post › Trooper — ce que la maquette ajoute (liseré vert)",
        [(690, 1056), (690, 1290), (690, 1718), (1390, 1156)],
        ["« Film », une troisième source à côté de Photo et Animation.",
         "Le film : les mini-films, les illustrations animées et les morceaux de la médiathèque, avec leur durée.",
         "L'instant : un instant du film devient le fond du visuel ; l'image est déposée dans la médiathèque, étiquetée « image-de-film ».",
         "Sur un post animé, le film devient le DÉCOR : il passe sous le dessin animé. Facebook reçoit la vidéo, Instagram garde la photo."],
        r=30, taille=24)
