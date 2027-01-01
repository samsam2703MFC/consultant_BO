#!/usr/bin/env bash
# Prépare les médias du film de démonstration : les illustrations et les polices du design system
# (prises dans le dépôt, jamais recopiées ici) et Playwrite NZ (paquet npm, hors du dépôt).
#
#   bash preparer.sh && python3 -m http.server 8899 &
#   NODE_PATH=/opt/node-tools/node_modules node rendre.cjs film.html 1080 1920 galette_trait.mp4
set -euo pipefail
cd "$(dirname "$0")"
DS="../../../marketing/app/api/social/public"

mkdir -p a
cp "$DS/img/illus/seasonal/epiphany-galette-des-rois.png" a/couronne.png
convert "$DS/img/demo-tart.png" -resize 2000x2000 a/galette.png
cp "$DS/img/logo.png" a/logo.png
cp "$DS/fonts/GC_Vank.ttf" "$DS/fonts/Gotham_Medium.otf" "$DS/fonts/Gotham_Light.otf" a/

# Playwrite NZ — la manuscrite choisie par Sam le 28/12/2026 à la place de Playwrite DE VA.
if [ ! -f a/PlaywriteNZ-400.woff2 ]; then
  TGZ=$(curl -s https://registry.npmjs.org/@fontsource/playwrite-nz \
    | python3 -c "import json,sys; d=json.load(sys.stdin); print(d['versions'][d['dist-tags']['latest']]['dist']['tarball'])")
  curl -s -o /tmp/pwnz.tgz "$TGZ"
  tar xzf /tmp/pwnz.tgz -C /tmp package/files/playwrite-nz-latin-400-normal.woff2
  cp /tmp/package/files/playwrite-nz-latin-400-normal.woff2 a/PlaywriteNZ-400.woff2
fi

# La version légère pour Facebook (720 × 1280, H.264 Main 3.1, piste AAC) :
#   ffmpeg -y -i galette_trait.mp4 -f lavfi -i anullsrc=channel_layout=stereo:sample_rate=44100 \
#     -vf "scale=720:1280:flags=lanczos,format=yuv420p" -c:v libx264 -profile:v main -level 3.1 \
#     -preset slow -crf 23 -r 30 -c:a aac -b:a 96k -shortest -movflags +faststart galette_trait_leger.mp4
echo "médias prêts dans a/"
