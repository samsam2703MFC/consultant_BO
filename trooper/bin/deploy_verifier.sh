#!/usr/bin/env bash
# Trooper — les vérifications de fin de livraison (29/11/2026, Sam : « recentrer tout ce qui est Trooper dans le
# dossier trooper/ »). Lu par shared/bin/deploy.sh (`source`), après la recette : il y trouve log, warn et TARGET_DIR.
# Rien n'y échoue la livraison : il écrit ce qu'il voit dans le journal.
# Trooper : la page s'ouvre, l'API demande le mot de passe du siège (401), le worker se charge sous www-data.
tr_page=$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "http://127.0.0.1/trooper/" 2>/dev/null || echo 000)
tr_https=$(curl -sk -o /dev/null -w '%{http_code}' --max-time 10 "https://127.0.0.1/trooper/" 2>/dev/null || echo 000)
tr_api=$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "http://127.0.0.1/trooper/api/etat.php" 2>/dev/null || echo 000)
log "Trooper : /trooper/ → HTTP ${tr_page} (https ${tr_https}) ; API /trooper/api/etat.php → HTTP ${tr_api} (401 attendu : mot de passe du siège)"
[[ "$tr_page" == "200" ]] || warn "Trooper : la page /trooper/ ne répond pas 200 — alias Apache à vérifier."
tr_cli=$(runuser -u www-data -- php "$TARGET_DIR/trooper/bin/worker.php" 0 2>&1 | tail -n 3 || true)
log "Trooper : worker sous www-data → ${tr_cli:-OK}"
# Les noms du cockpit pour la dictée Scribe (magasins, franchisés, consultants, catégories, fournisseurs, produits),
# relus à chaque déploiement en plus de la relecture quotidienne (28/11/2026, Sam : « relis le cockpit maintenant »).
tr_mots=$(timeout 420 runuser -u www-data -- php "$TARGET_DIR/trooper/bin/worker.php" mots 2>&1 | tail -n 2 || true)
log "Trooper : ${tr_mots:-mots du cockpit : pas de réponse}"
# L'état que lit la page (28/11/2026 : « hors ligne » sur le téléphone alors que l'API répondait 200) : un JSON lisible ?
# Seuls la taille et, s'il est illisible, ce qui précède le JSON (un avertissement PHP) sont écrits — jamais son contenu.
tr_etat=$(curl -s --max-time 20 "http://127.0.0.1/trooper/api/etat.php" 2>/dev/null | php -r '$b = stream_get_contents(STDIN); $j = json_decode($b, true);
  if (is_array($j) && isset($j["cle"])) { echo "JSON lisible (" . strlen($b) . " octets)"; exit; }
  $p = strpos($b, "{"); echo "ILLISIBLE (" . strlen($b) . " octets, " . json_last_error_msg() . ") : " . substr(preg_replace("/\s+/", " ", strip_tags($p === false ? $b : substr($b, 0, $p))), 0, 300);' 2>&1 || true)
log "Trooper : état de la page → ${tr_etat:-pas de réponse}"
# Les visuels des posts : le design system du module Social lu, les polices de la marque, un rendu d'essai.
tr_vis=$(timeout 90 runuser -u www-data -- php "$TARGET_DIR/trooper/bin/worker.php" visuel 2>&1 | tail -n 2 || true)
log "Trooper : ${tr_vis:-visuels : pas de réponse}"
tr_diag=$(timeout 60 runuser -u www-data -- php "$TARGET_DIR/trooper/bin/worker.php" diag 2>&1 | tail -n 3 || true)
log "Trooper : diagnostic → ${tr_diag:-rien}"
# Le back office (29/11/2026) : la page s'ouvre, son API exige une vraie connexion (401 sans).
tr_bo=$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "http://127.0.0.1/trooper/admin/" 2>/dev/null || echo 000)
tr_bo_api=$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "http://127.0.0.1/trooper/api/admin.php" 2>/dev/null || echo 000)
log "Trooper : back office /trooper/admin/ → HTTP ${tr_bo} ; API admin.php → HTTP ${tr_bo_api} (401 attendu : connexion)"
[[ "$tr_bo_api" == "401" ]] || warn "Trooper : l'API du back office ne demande pas de connexion (HTTP ${tr_bo_api}) — à vérifier."
# Le community manager des boutiques (04/12/2026) : l'entrée du module Social exige le jeton de service (401 sans).
tr_btq=$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 -X POST -H 'X-Trooper: 1' -H 'Content-Type: application/json' -d '{"op":"etat"}' "http://127.0.0.1/trooper/api/boutique.php" 2>/dev/null || echo 000)
log "Trooper : entrée des boutiques /trooper/api/boutique.php → HTTP ${tr_btq} (401 attendu : jeton de service)"
[[ "$tr_btq" == "401" ]] || warn "Trooper : l'entrée des boutiques ne demande pas le jeton de service (HTTP ${tr_btq}) — à vérifier."
# Les rapports des postes (29/11/2026, Sam : « une fois par semaine le community manager, l'assistant tous les jours ») :
# l'horloge, toutes les 5 minutes, sous www-data ; elle ne lance que les créneaux échus (src/rapports.php).
{
  echo "# Trooper — l'horloge des rapports des postes (écrite par trooper/bin/deploy_verifier.sh, ne pas éditer)."
  echo "SHELL=/bin/sh"
  echo "PATH=/usr/local/sbin:/usr/local/bin:/sbin:/bin:/usr/sbin:/usr/bin"
  echo "*/5 * * * * www-data php ${TARGET_DIR}/trooper/bin/worker.php rapports >/dev/null 2>&1"
} > /etc/cron.d/trooper-rapports
chown root:root /etc/cron.d/trooper-rapports
chmod 644 /etc/cron.d/trooper-rapports
systemctl reload cron 2>/dev/null || service cron reload 2>/dev/null || true
tr_rap=$(timeout 60 runuser -u www-data -- php "$TARGET_DIR/trooper/bin/worker.php" rapports 2>&1 | tail -n 2 || true)
log "Trooper : horloge des rapports posée (/etc/cron.d/trooper-rapports, toutes les 5 min) → ${tr_rap:-rien}"
