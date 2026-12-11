#!/usr/bin/env bash
# Sonde d'audit : tâches cron, journaux, MySQL, bases et tables (10/12/2026, Sam : « problèmes de cron, de lecture
# des tables et des bases, fais un audit complet »).
#
# LECTURE SEULE : rien n'est écrit, rien n'est relancé, aucune table n'est modifiée. Le journal GitHub étant public,
# rien de nominatif ni de secret n'en sort : pas de contenu de .env ni de config, pas de lignes de données ; les
# messages d'erreur sont normalisés (nombres → N) et masqués (e-mails, jetons, adresses, mots de passe).
#
# Lancé par .github/workflows/sonde-audit-cron-bases.yml : ssh root@serveur 'bash -s' < ce fichier.
# 11/12/2026 : passage de contrôle après la correction des droits de App/Log et du verrou de la prévision.

set -u
export LC_ALL=C

masque() {
  sed -E \
    -e 's/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/<e-mail>/g' \
    -e 's#(https?://)[^/@ ]+@#\1<identifiants>@#g' \
    -e 's#(discord(app)?\.com/api/webhooks/)[^ "]+#\1<masqué>#g' \
    -e 's/((pass(word|wd)?|pwd|secret|token|api[_-]?key|apikey|authorization|bearer|webhook|credentials?)["'"'"' ]*[:=>]+ *["'"'"']?)[^"'"'"' ,;&)]+/\1<masqué>/Ig' \
    -e 's/\b[0-9a-fA-F]{24,}\b/<hex>/g' \
    -e 's/[A-Za-z0-9+_-]{40,}={0,2}/<jeton>/g' \
    -e 's/\b([0-9]{1,3}\.){3}[0-9]{1,3}\b/<ip>/g' \
    -e 's/\+?[0-9]{2,3}[ -]?[0-9]{3}[ -]?[0-9]{3}[ -]?[0-9]{3}\b/<tél>/g' \
    | cut -c1-220
}
# Message d'erreur « type » : nombres, dates et chaînes citées remplacés, pour compter les occurrences ; un nom de
# table ou de colonne cité (lettres, chiffres, _ et . seulement, avec un _ ou un .) reste lisible : ‹erp.n_x›.
normalise() {
  sed -E \
    -e 's/^\[[^]]*\] ?//' \
    -e 's/^[0-9]{4}-[0-9]{2}-[0-9]{2}[ T][0-9:.+Z-]+ ?//' \
    -e "s/'([A-Za-z0-9]*[_.][A-Za-z0-9_.]*)'/‹\1›/g" \
    -e 's/"([A-Za-z0-9]*[_.][A-Za-z0-9_.]*)"/‹\1›/g' \
    -e "s/'[^']{0,200}'/'…'/g" \
    -e 's/"[^"]{0,200}"/"…"/g' \
    -e 's/[0-9]+/N/g' \
    | masque | sort | uniq -c | sort -rn
}
titre() { printf '\n==================== %s ====================\n' "$1"; }
sous()  { printf '\n--- %s\n' "$1"; }

ERREURS='PHP (Fatal|Parse|Warning|Notice|Deprecated)|Fatal error|Uncaught|SQLSTATE|Exception|gone away|Too many connections|Deadlock|Lock wait|Access denied|denied|doesn.t exist|Unknown (column|table|database)|Table .* is marked as crashed|Out of memory|Allowed memory|Maximum execution time|No such file|Permission denied|Connection refused|timed out|Killed|Segmentation'

# =====================================================================================================================
titre "1. Serveur"
date '+%Y-%m-%d %H:%M:%S %Z'; echo "fuseau : $(cat /etc/timezone 2>/dev/null || timedatectl show -p Timezone --value 2>/dev/null)"
uptime
sous "Disque (place et inodes)"; df -h -x tmpfs -x devtmpfs -x overlay 2>/dev/null; df -i -x tmpfs -x devtmpfs -x overlay 2>/dev/null | awk 'NR==1 || $5+0 >= 50'
sous "Plus gros dossiers"; du -sh /var/log /var/lib/mysql /var/www /tmp /root /var/backups /var/cache 2>/dev/null | sort -rh
sous "Plus gros fichiers de /var/log"; find /var/log -type f -size +50M -printf '%s\t%TY-%Tm-%Td\t%p\n' 2>/dev/null | sort -rn | head -10 | awk -F'\t' '{printf "%8.0f Mo  %s  %s\n", $1/1048576, $2, $3}'
sous "Mémoire"; free -m; swapon --show 2>/dev/null
sous "Processus tués faute de mémoire (7 jours)"
(journalctl -k --since '7 days ago' --no-pager 2>/dev/null || dmesg 2>/dev/null) | grep -iE 'out of memory|oom-kill|killed process' | sed -E 's/.*(Killed process [0-9]+ \(([^)]+)\)).*/oom : \2/; s/.*oom-kill:.*task=([^,]+).*/oom : \1/' | sort | uniq -c | head -20
echo "(rien au-dessus = aucun)"
sous "Charge : processus les plus gourmands"; ps -eo pid,etimes,pcpu,pmem,comm --sort=-pmem | head -12

# =====================================================================================================================
titre "2. Service cron"
for s in cron crond; do systemctl is-active "$s" >/dev/null 2>&1 && { echo "$s : $(systemctl is-active $s), depuis $(systemctl show $s -p ActiveEnterTimestamp --value)"; }; done
systemctl is-active cron >/dev/null 2>&1 || systemctl is-active crond >/dev/null 2>&1 || echo "!! AUCUN service cron actif"
sous "Fichiers /etc/cron.d (propriétaire, droits, nom valide, fin de ligne)"
for f in /etc/cron.d/*; do
  [ -f "$f" ] || continue
  b=$(basename "$f"); flags=""
  [[ "$b" =~ ^[A-Za-z0-9_-]+$ ]] || flags="$flags NOM-IGNORÉ-PAR-CRON(point/caractère)"
  [ "$(stat -c %U "$f")" = root ] || flags="$flags PAS-ROOT"
  perm=$(stat -c %a "$f"); [[ "$perm" =~ ^6[04][04]$ ]] || flags="$flags DROITS-$perm"
  grep -q $'\r' "$f" && flags="$flags FINS-DE-LIGNE-WINDOWS"
  [ -n "$(tail -c1 "$f")" ] && flags="$flags SANS-RETOUR-FINAL(dernière ligne ignorée)"
  printf '%-34s %s  %s %s\n' "$b" "$(stat -c '%U %a %y' "$f" | cut -c1-30)" "$(grep -cvE '^\s*(#|$|[A-Z_]+=)' "$f") tâche(s)" "$flags"
done
sous "Contenu de /etc/cron.d (masqué)"
for f in /etc/cron.d/*; do [ -f "$f" ] || continue; echo "# $(basename "$f")"; grep -vE '^\s*(#|$)' "$f" | masque; done
sous "crontab root / www-data / /etc/crontab"
for u in root www-data; do echo "# crontab $u"; crontab -l -u "$u" 2>&1 | grep -vE '^\s*(#|$)' | masque; done
echo "# /etc/crontab"; grep -vE '^\s*(#|$)' /etc/crontab 2>/dev/null | masque

sous "Scripts appelés par les crons : existent-ils ?"
grep -hvE '^\s*(#|$|[A-Z_]+=)' /etc/cron.d/* 2>/dev/null | grep -oE '(cd [^ &;]+ *&& *[^ ]+ +[^ >;&]+|/[^ >;&]+\.(php|sh))' | sort -u | while read -r l; do
  if [[ "$l" == cd* ]]; then d=$(echo "$l" | awk '{print $2}'); s=$(echo "$l" | awk '{print $NF}'); p="$d/$s"; else p="$l"; fi
  [[ "$p" == *.php || "$p" == *.sh ]] || continue
  if [ -e "$p" ]; then echo "ok        $p"; else echo "!! ABSENT $p"; fi
done
sous "Binaires PHP des crons"
grep -hoE '(/usr/(local/)?bin/)?php[0-9.]*(-erp)?\b' /etc/cron.d/* 2>/dev/null | sort -u | while read -r b; do echo "$b → $(command -v "$b" 2>/dev/null || echo '!! introuvable') $("$b" -r 'echo PHP_VERSION;' 2>/dev/null)"; done

sous "Exécutions cron des 24 dernières heures (journal système)"
# Une seule source (le journal systemd, sinon syslog) : les deux ensemble comptaient chaque lancement deux fois.
CRONLOG=$(journalctl -u cron --since '24 hours ago' --no-pager 2>/dev/null)
[ -n "$CRONLOG" ] || CRONLOG=$(grep -h ' CRON\[' /var/log/syslog /var/log/cron.log 2>/dev/null | tail -n 200000)
echo "$CRONLOG" | grep -c 'CMD' | sed 's/^/lancements vus : /'
echo "$CRONLOG" | grep -oE 'CMD \(.*\)' | sed -E 's/CMD \(//; s/\)$//; s/>>.*//; s/>\/dev\/null.*//' | sed -E 's#^.*/((Bin|bin)/[A-Za-z_]+\.(php|sh))( +[a-z]+)?.*#\1\4#' | sort | uniq -c | sort -rn | masque | head -45
sous "Messages d'erreur de cron lui-même"
echo "$CRONLOG" | grep -iE 'error|failed|no mta|bad|orphan|too many|grandchild|pam' | grep -v CMD | normalise | head -15
sous "Tâches PHP/cron en cours depuis plus de 10 minutes (chevauchement, blocage)"
ps -eo pid,etimes,user,args --sort=-etimes | awk 'NR>1 && $2>600' | grep -E 'Bin/|_cron\.sh|cron|worker|poller|sync' | grep -v -E 'awk|grep|cron -f|/usr/sbin/cron' | awk '{ $1=$1; print }' | masque | head -20
echo "(rien au-dessus = aucune)"

# =====================================================================================================================
titre "3. Journaux des crons"
LOGS=$(grep -hoE '>>? *[^ ]+\.log' /etc/cron.d/* 2>/dev/null | sed -E 's/>>? *//' | sort -u)
for l in $LOGS /var/log/production-erp-mail.log; do echo "$l"; done | sort -u | while read -r l; do
  sous "$l"
  if [ ! -f "$l" ]; then echo "!! fichier absent"; continue; fi
  echo "taille $(du -h "$l" | cut -f1), dernière écriture $(stat -c %y "$l" | cut -c1-19), propriétaire $(stat -c '%U %a' "$l")"
  echo "erreurs dans les 20 000 dernières lignes : $(tail -n 20000 "$l" | grep -cE "$ERREURS")"
  tail -n 20000 "$l" | grep -E "$ERREURS" | normalise | head -15
done

# =====================================================================================================================
titre "4. MySQL / MariaDB"
MYSQL=$(command -v mysql || command -v mariadb)
M=()
if "$MYSQL" -e 'SELECT 1' >/dev/null 2>&1; then M=("$MYSQL"); echo "accès : root (socket)"
elif [ -r /etc/mysql/debian.cnf ] && "$MYSQL" --defaults-file=/etc/mysql/debian.cnf -e 'SELECT 1' >/dev/null 2>&1; then M=("$MYSQL" --defaults-file=/etc/mysql/debian.cnf); echo "accès : debian-sys-maint"
else
  CFG=/var/www/consulant_bo/shared/config/config.php
  if [ -r "$CFG" ]; then
    cdb() { php -r '$c = require $argv[1]; echo $c["db"][$argv[2]] ?? "";' "$CFG" "$1"; }
    M=(env MYSQL_PWD="$(cdb password)" "$MYSQL" -h "$(cdb host)" -P "$(cdb port)" -u "$(cdb user)")
    "${M[@]}" -e 'SELECT 1' >/dev/null 2>&1 && echo "accès : compte du cockpit (droits limités)" || M=()
  fi
fi
q() { "${M[@]}" -N -B -e "$1" 2>&1 | masque; }
qt() { "${M[@]}" -t -e "$1" 2>&1 | masque; }
for s in mariadb mysql; do systemctl is-active "$s" >/dev/null 2>&1 && echo "service $s actif depuis $(systemctl show $s -p ActiveEnterTimestamp --value)"; done
if [ ${#M[@]} -eq 0 ]; then
  echo "!! AUCUN accès MySQL"
else
  qt "SELECT VERSION() version, @@hostname hote, ROUND(@@innodb_buffer_pool_size/1048576) buffer_pool_mo, @@max_connections max_conn, @@wait_timeout wait_timeout, @@max_allowed_packet/1048576 packet_mo, @@table_open_cache table_cache, @@open_files_limit files_limit, @@sql_mode sql_mode"
  qt "SELECT @@character_set_server cs_serveur, @@collation_server coll_serveur, @@time_zone tz, @@system_time_zone tz_sys, @@lower_case_table_names lctn, @@datadir datadir, @@log_error log_error"
  sous "Compteurs (depuis le démarrage)"
  qt "SHOW GLOBAL STATUS WHERE Variable_name IN ('Uptime','Threads_connected','Threads_running','Max_used_connections','Max_used_connections_time','Aborted_clients','Aborted_connects','Connection_errors_max_connections','Connection_errors_internal','Connection_errors_select','Slow_queries','Innodb_row_lock_waits','Innodb_row_lock_time_max','Innodb_deadlocks','Open_tables','Opened_tables','Open_files','Created_tmp_disk_tables','Table_locks_waited','Innodb_buffer_pool_wait_free')"
  sous "Connexions par base / utilisateur / état"
  qt "SELECT COALESCE(db,'-') base, user, command, COUNT(*) n, MAX(time) max_s FROM information_schema.processlist GROUP BY 1,2,3 ORDER BY n DESC LIMIT 25"
  sous "Requêtes en cours depuis plus de 20 s"
  qt "SELECT id, COALESCE(db,'-') base, user, time s, state, LEFT(REGEXP_REPLACE(COALESCE(info,''),'[0-9]+','N'),140) requete FROM information_schema.processlist WHERE command <> 'Sleep' AND time > 20 ORDER BY time DESC LIMIT 15"
  sous "Bases : tables, taille, moteurs"
  qt "SELECT table_schema base, COUNT(*) tables, SUM(table_type='VIEW') vues, ROUND(SUM(data_length+index_length)/1048576) mo, GROUP_CONCAT(DISTINCT engine) moteurs, SUM(engine IS NULL AND table_type='BASE TABLE') sans_moteur FROM information_schema.tables WHERE table_schema NOT IN ('mysql','information_schema','performance_schema','sys') GROUP BY table_schema ORDER BY mo DESC"
  sous "Tables illisibles (moteur absent, marquées en erreur)"
  qt "SELECT table_schema base, table_name tbl, engine, LEFT(table_comment,120) commentaire FROM information_schema.tables WHERE table_type='BASE TABLE' AND table_schema NOT IN ('mysql','information_schema','performance_schema','sys') AND (engine IS NULL OR table_comment LIKE '%crash%' OR table_comment LIKE '%doesn%' OR table_comment LIKE '%error%' OR table_comment LIKE '%Incorrect%') LIMIT 40"
  sous "Vues cassées (définisseur inexistant ou erreur de lecture)"
  qt "SELECT v.table_schema base, v.table_name vue, v.definer FROM information_schema.views v LEFT JOIN mysql.user u ON CONCAT(u.user,'@',u.host) = v.definer WHERE v.table_schema NOT IN ('sys') AND u.user IS NULL LIMIT 30"
  for v in $(q "SELECT CONCAT('\`',table_schema,'\`.\`',table_name,'\`') FROM information_schema.views WHERE table_schema NOT IN ('sys') LIMIT 200"); do
    r=$("${M[@]}" -N -B -e "SELECT 1 FROM $v LIMIT 0" 2>&1 | head -1); [ -z "$r" ] || echo "!! $v : $r" | masque
  done
  sous "Déclencheurs et procédures au définisseur inexistant"
  qt "SELECT 'trigger' quoi, trigger_schema base, trigger_name nom, definer FROM information_schema.triggers t LEFT JOIN mysql.user u ON CONCAT(u.user,'@',u.host)=t.definer WHERE u.user IS NULL UNION ALL SELECT 'routine', routine_schema, routine_name, definer FROM information_schema.routines r LEFT JOIN mysql.user u ON CONCAT(u.user,'@',u.host)=r.definer WHERE u.user IS NULL AND routine_schema NOT IN ('sys','mysql') LIMIT 30"
  sous "Tables MyISAM/Aria (à risque après un arrêt brutal)"
  qt "SELECT table_schema base, engine, COUNT(*) n FROM information_schema.tables WHERE engine IN ('MyISAM','Aria') AND table_schema NOT IN ('mysql','information_schema','performance_schema','sys') GROUP BY 1,2"
  # Pas de CHECK TABLE : il peut marquer une table « crashed » et la rendre illisible ; le journal d'erreurs suffit.
  sous "Collations mélangées (cause d'« Illegal mix of collations » dans les jointures)"
  qt "SELECT table_schema base, table_collation, COUNT(*) n FROM information_schema.tables WHERE table_type='BASE TABLE' AND table_schema NOT IN ('mysql','information_schema','performance_schema','sys') GROUP BY 1,2 ORDER BY 1, n DESC"
  sous "Comptes MySQL applicatifs et bases accessibles (comptes personnels comptés, pas nommés)"
  qt "SELECT CONCAT(user,'@',IF(host IN ('localhost','127.0.0.1','::1'), host, 'distant')) compte, GROUP_CONCAT(DISTINCT db ORDER BY db) bases FROM mysql.db WHERE user IN ('erp_production','msc','tfb_landing','phpmyadmin') GROUP BY 1"
  echo "comptes à droits globaux (hors système) : $(q "SELECT COUNT(*) FROM mysql.user WHERE Select_priv='Y' AND user NOT IN ('root','mariadb.sys','mysql.sys','debian-sys-maint','mysql.session','mysql.infoschema')")"
  sous "Journal d'erreurs MySQL (types, 7 derniers jours approximativement)"
  ELOG=$(q "SELECT @@log_error"); [ -f "$ELOG" ] || ELOG=/var/log/mysql/error.log
  if [ -f "$ELOG" ]; then echo "$ELOG ($(du -h "$ELOG" | cut -f1))"; tail -n 20000 "$ELOG" | grep -iE 'error|warn|crash|corrupt|abort|denied|too many' | normalise | head -25
  else journalctl -u mariadb -u mysql --since '7 days ago' --no-pager 2>/dev/null | grep -iE 'error|warn|crash|corrupt|abort|denied|too many' | normalise | head -25; fi
  sous "Redémarrages de MySQL (7 jours)"
  journalctl -u mariadb -u mysql --since '7 days ago' --no-pager 2>/dev/null | grep -iE 'Started|Stopped|start|shutdown|killed|failed' | cut -c1-120 | tail -15
fi

# =====================================================================================================================
titre "5. Applications : configuration de base et connexion"
for env in /var/www/production/app/.env /var/www/*/app/.env /var/www/*/.env /var/www/html/*/.env /var/www/html/*/api/.env; do
  [ -f "$env" ] || continue
  sous "$env"
  # Seulement les NOMS de clés DB_* et la base visée, jamais une valeur secrète.
  grep -oE '^(DB_[A-Z_]+|DATABASE_[A-Z_]+|MYSQL_[A-Z_]+)=' "$env" | tr -d '=' | tr '\n' ' '; echo
  for k in DB_HOST DB_NAME DB_DATABASE DB_PORT DB_SQL_MODE DB_CHARSET; do
    v=$(grep -E "^$k=" "$env" | head -1 | cut -d= -f2- | tr -d '"'"'"); [ -z "$v" ] || echo "  $k = $v" | masque
  done
done
sous "Connexion de l'ERP /production avec son propre compte"
if [ -f /var/www/production/app/public/vendor/autoload.php ]; then
  cd /var/www/production/app && runuser -u www-data -- php -r '
    require "public/vendor/autoload.php";
    Dotenv\Dotenv::createImmutable(getcwd())->safeLoad();
    try { $pdo = (new App\Core\Database())->getConnection();
      echo "connexion OK : base ", $pdo->query("SELECT DATABASE()")->fetchColumn(), ", ", $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()")->fetchColumn(), " tables, sql_mode ", $pdo->query("SELECT @@SESSION.sql_mode")->fetchColumn(), PHP_EOL;
    } catch (Throwable $e) { echo "!! connexion en échec : ", get_class($e), " ", $e->getMessage(), PHP_EOL; }' 2>&1 | masque
  sous "Migrations de l'ERP (Bin/tfb_migrate.php status : lecture seule) — tout ce qui n'est pas « applied »"
  runuser -u www-data -- timeout 120 php Bin/tfb_migrate.php status 2>&1 | grep -vE '^applied ' | masque | head -40
  echo "code de sortie : ${PIPESTATUS[0]} (0 = tout appliqué ; 2 = fichier modifié après application)"
  cd / >/dev/null
fi

# =====================================================================================================================
titre "6. ERP : suivi des crons en base (cron_runs, tâches, routines)"
if [ ${#M[@]} -gt 0 ]; then
  EDB=$(grep -E '^DB_NAME=' /var/www/production/app/.env 2>/dev/null | head -1 | cut -d= -f2- | tr -d '"'"'")
  EDB=${EDB:-erp}; echo "base de l'ERP : $EDB"
  has() { [ "$(q "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$EDB' AND table_name='$1'")" = "1" ]; }
  if has cron_runs; then
    sous "cron_runs : 48 h par tâche et statut"
    qt "SELECT job_name tache, status, COUNT(*) n, MAX(started_at) dernier, ROUND(AVG(duration_ms)) ms_moy, MAX(duration_ms) ms_max FROM \`$EDB\`.cron_runs WHERE started_at > NOW() - INTERVAL 48 HOUR GROUP BY 1,2 ORDER BY 1,2"
    sous "cron_runs : dernière réussite de chaque tâche (toutes périodes)"
    qt "SELECT job_name tache, MAX(CASE WHEN status='success' THEN started_at END) derniere_reussite, MAX(started_at) dernier_lancement, SUM(status='running' AND started_at < NOW() - INTERVAL 1 HOUR) bloques_running FROM \`$EDB\`.cron_runs GROUP BY 1 ORDER BY 2"
    sous "cron_runs : erreurs des 7 derniers jours (types)"
    q "SELECT CONCAT(job_name, ' : ', COALESCE(error_message,'(sans message)')) FROM \`$EDB\`.cron_runs WHERE status='failed' AND started_at > NOW() - INTERVAL 7 DAY" | normalise | head -25
  else echo "table cron_runs absente"; fi
  for t in n_task_cron_run n_ai_routine_run n_forecast_run n_hr_clock_reminder tfb_margin_recalc_run cron_notification_outbox; do
    has "$t" || { echo "table $t absente"; continue; }
    col=$(q "SELECT column_name FROM information_schema.columns WHERE table_schema='$EDB' AND table_name='$t' AND data_type IN ('datetime','timestamp') ORDER BY (column_name IN ('created_at','started_at','ran_at','run_at','sent_at')) DESC, ordinal_position LIMIT 1")
    [ -n "$col" ] && echo "$t : $(q "SELECT CONCAT(COUNT(*), ' lignes, dernière ', COALESCE(MAX(\`$col\`),'—'), ' (', '$col', ')') FROM \`$EDB\`.\`$t\`")"
    st=$(q "SELECT column_name FROM information_schema.columns WHERE table_schema='$EDB' AND table_name='$t' AND column_name IN ('status','state','result') LIMIT 1")
    [ -n "$st" ] && qt "SELECT \`$st\` statut, COUNT(*) n FROM \`$EDB\`.\`$t\` GROUP BY 1"
  done
fi

# =====================================================================================================================
titre "7. Erreurs PHP / Apache (types, 24 h)"
for l in /var/log/apache2/error.log /var/log/apache2/*error*.log /var/log/php*-fpm.log /var/log/nginx/error.log; do
  [ -f "$l" ] || continue
  sous "$l ($(du -h "$l" | cut -f1), modifié $(stat -c %y "$l" | cut -c1-16))"
  echo "lignes d'erreur (20 000 dernières lignes) : $(tail -n 20000 "$l" | grep -cE "$ERREURS")"
  tail -n 20000 "$l" | grep -E "$ERREURS" | sed -E 's/^\[[^]]*\] \[[^]]*\] \[pid [0-9]+(:tid [0-9]+)?\] (\[client [^]]*\] )?//' | normalise | head -20
done
for d in /var/www/production/app /var/www/consulant_bo; do
  for l in $(find "$d" -maxdepth 4 -name '*.log' -size +0 -mmin -2880 2>/dev/null | head -10); do
    sous "$l ($(du -h "$l" | cut -f1))"
    tail -n 20000 "$l" | grep -E "$ERREURS" | normalise | head -12
  done
done

# =====================================================================================================================
titre "8. Compléments"
sous "Processeur, mémoire virtuelle (si/so = échanges avec le swap, wa = attente disque)"
echo "processeurs : $(nproc)"; vmstat 2 4
sous "Plus gros utilisateurs du swap"
for p in /proc/[0-9]*; do s=$(awk '/VmSwap/ {print $2}' "$p/status" 2>/dev/null); [ -n "$s" ] && [ "$s" -gt 10000 ] && echo "$s $(cat "$p/comm" 2>/dev/null)"; done | sort -rn | awk '{a[$2]+=$1; n[$2]++} END {for (k in a) printf "%6.0f Mo  %s (%d)\n", a[k]/1024, k, n[k]}' | sort -rn | head -10
sous "Manque de mémoire et arrêts de MySQL (30 jours, journaux tournés compris)"
zgrep -hiE 'out of memory|oom-kill|killed process' /var/log/kern.log* /var/log/syslog* 2>/dev/null | awk '{print $1, $2}' | sort | uniq -c | tail -20
zgrep -hiE 'killed process [0-9]+ \(' /var/log/kern.log* /var/log/syslog* 2>/dev/null | grep -oE 'Killed process [0-9]+ \([^)]+\)' | sed -E 's/[0-9]+ //' | sort | uniq -c
journalctl -u mysql -u mariadb --since '30 days ago' --no-pager 2>/dev/null | grep -iE 'Started|Stopped|exited|killed|failed|Consumed' | cut -c1-140 | tail -20
sous "Requêtes lentes"
if [ ${#M[@]} -gt 0 ]; then
  qt "SELECT @@slow_query_log slow_log, @@slow_query_log_file fichier, @@long_query_time seuil_s, @@log_queries_not_using_indexes sans_index"
  SL=$(q "SELECT @@slow_query_log_file")
  if [ -f "$SL" ]; then echo "$SL ($(du -h "$SL" | cut -f1))"
    grep -vE '^(#|SET timestamp|use |/usr)' "$SL" | tail -n 3000 | sed -E "s/'[^']*'/'…'/g; s/[0-9]+/N/g" | cut -c1-160 | sort | uniq -c | sort -rn | head -12 | masque
  fi
  sous "Base erp : tables hors utf8mb4_general_ci (jointures texte « Illegal mix of collations »)"
  qt "SELECT table_name tbl, table_collation FROM information_schema.tables WHERE table_schema='erp' AND table_type='BASE TABLE' AND table_collation <> 'utf8mb4_general_ci' ORDER BY 2,1"
  sous "Base erp : colonnes texte par collation"
  qt "SELECT collation_name, COUNT(*) colonnes, COUNT(DISTINCT table_name) tables FROM information_schema.columns WHERE table_schema='erp' AND collation_name IS NOT NULL GROUP BY 1"
  sous "Base erp : colonne complaint.complaint_reason (import des réclamations en échec)"
  qt "SELECT column_type, is_nullable, column_default, collation_name FROM information_schema.columns WHERE table_schema='erp' AND table_name='complaint' AND column_name IN ('complaint_reason','complaint_type','requested_action','compensation_method')"
fi
sous "ERP : dossier des journaux (App/Log) — www-data doit pouvoir y écrire"
for d in /var/www/production/app/App/Log /var/www/production/app/Log /var/www/production/app/storage /var/www/production/app/var; do
  [ -e "$d" ] && { echo "$d : $(stat -c '%U:%G %a' "$d")"; ls -la "$d" 2>/dev/null | awk 'NR>1 {print "   " $1, $3":"$4, $5, $6, $7, $8, $9}' | head -12; }
done
runuser -u www-data -- test -w /var/www/production/app/App/Log && echo "www-data peut écrire dans App/Log" || echo "!! www-data NE PEUT PAS écrire dans App/Log"
sous "Verrous /tmp des crons (propriétaire)"
ls -la /tmp/*.lock /tmp/erp_* 2>/dev/null | awk '{print $1, $3":"$4, $6, $7, $8, $9}' | head -20
sous "ERP : première et dernière erreur de chaque type (production-erp-mail.log)"
L=/var/log/production-erp-mail.log
for pat in 'complaint_collector\] import failed' 'mysql_error.log\): Failed to open stream' 'erp_forecast_panel_read_[0-9]+\.lock' 'order_collector\] pull failed' 'InvalidPathException'; do
  f=$(grep -E "$pat" "$L" 2>/dev/null | head -1 | grep -oE '^[0-9]{4}-[0-9]{2}-[0-9]{2}[ T][0-9:]{8}|^\[[^]]+\]' ); l=$(grep -E "$pat" "$L" 2>/dev/null | tail -1 | grep -oE '^[0-9]{4}-[0-9]{2}-[0-9]{2}[ T][0-9:]{8}|^\[[^]]+\]')
  echo "$pat : $(grep -cE "$pat" "$L" 2>/dev/null) fois ; première ${f:-?} ; dernière ${l:-?}"
done
sous "Cockpit : santé des crons vue par Apache (appels locaux 127.0.0.1, 24 h)"
for al in /var/log/apache2/access.log /var/log/apache2/other_vhosts_access.log /var/log/apache2/ip-catchall-ssl-access.log; do
  [ -f "$al" ] || continue
  echo "# $al"
  grep -E '^(127\.0\.0\.1|::1|[^ ]+:[0-9]+ 127\.0\.0\.1) ' "$al" | tail -n 100000 \
    | awk '{ for (i=1;i<=NF;i++) if ($i ~ /^"(GET|POST|PUT)$/) { u=$(i+1); c=$(i+3); sub(/\?.*/, "", u); print c, u } }' \
    | sed -E 's#/[0-9]+(/|$)#/N\1#g' | sort | uniq -c | sort -rn | head -30
done
sous "Social / marketing : dates des pertes de connexion MySQL"
grep -E 'gone away|Too many connections|Connection refused' /var/log/social-cron.log 2>/dev/null | grep -oE '^\[?[0-9]{4}-[0-9]{2}-[0-9]{2}[ T][0-9]{2}' | sort | uniq -c | tail -10

titre "Fin de la sonde (lecture seule)"
