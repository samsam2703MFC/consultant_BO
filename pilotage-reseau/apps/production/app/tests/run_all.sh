#!/usr/bin/env bash
# Tous les tests du dossier, 4 à la fois : php (*_test.php), navigateur (*_test.cjs) et shell (*_test.sh).
#
#   bash tests/run_all.sh                    tout
#   bash tests/run_all.sh mail tfb_unit      seulement les tests dont le nom contient un de ces mots
#   bash tests/run_all.sh -j 2               2 à la fois
#
# Réglages : TFB_TEST_DSN, TFB_TEST_USER, TFB_TEST_PASS (serveur MySQL), TFB_TEST_SOURCE_DB (base dont la structure est
# recopiée, défaut erp, jamais modifiée), TFB_TEST_TIMEOUT (secondes par test, défaut 240), TFB_TEST_LOCKS (verrous).
# Sortie : une ligne par échec, puis le résumé. Code 0 = tout est bon, 1 = au moins un échec, 2 = rien lancé.
set -uo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.." || exit 2

# Verrous d'un test : son nom (deux lancements en même temps se partageraient sa base), puis ce qu'il partage avec d'autres
# tests sur le même serveur MySQL — une base de test de même nom, ou un GET_LOCK de l'application (commun au serveur entier).
locks_of() {
  local f="tests/$1" name
  echo "$1"
  {
    grep -qE 'OrderCollectIssueRepository|tryCollectorLock' "$f" && echo import
    grep -qE 'ShipmentOutboxRepository|ShipmentOutboxDispatcher|worker_outbox' "$f" && echo outbox
    grep -qE 'FranchiseApplicationService|FranchisePriceScheduleService|FranchisePriceSchedule' "$f" && echo franchise
    grep -qE 'CronRunService|cron_monitor' "$f" && echo cron
    for name in $(grep -oE '\berp_[a-z0-9_]+_test\b' "$f" | sort -u); do
      [ "$(grep -lwE "$name" tests/*_test.php | wc -l)" -gt 1 ] && echo "$name"
    done
  } | sort -u
}

run_one() {
  local t=$1 log="$TFB_RUN_DIR/$1.log" cmd=() lock code start=$SECONDS state
  while read -r lock; do cmd+=(flock -o -w 900 -E 99 "$TFB_TEST_LOCKS/$lock"); done < <(locks_of "$t")
  # -o : un serveur lancé par un test et resté ouvert ne garde pas le verrou.
  case "$t" in *.php) cmd+=(timeout -k 5 "$TFB_TEST_TIMEOUT" php) ;; *.cjs) cmd+=(timeout -k 5 "$TFB_TEST_TIMEOUT" node) ;; *.sh) cmd+=(timeout -k 5 "$TFB_TEST_TIMEOUT" bash) ;; esac
  "${cmd[@]}" "tests/$t" > "$log" 2>&1 < /dev/null; code=$?
  if [ "$code" -ne 0 ] || grep -qE '^FAIL' "$log"; then state=KO
  elif [ ! -s "$log" ]; then state=KO; code=muet
  elif grep -qE '\b(SKIPPED|PARTIAL)\b' "$log"; then state=SKIP
  else state=OK; fi
  printf '%s\t%s\t%s\t%s\n' "$state" "$t" "$code" "$((SECONDS - start))" >> "$TFB_RUN_DIR/results"
  if [ "$state" = KO ]; then
    case "$code" in 124|137) code="$code, trop long" ;; 99) code="99, verrou occupé" ;; esac
    { echo "KO   $t (code $code)"; grep -hE '^FAIL|Uncaught|^(PHP )?(Fatal|Parse) error|^Error' "$log" | awk '!s[$0]++' | head -3 | cut -c1-260 | sed 's/^/       /'; }
  fi
  return 0
}
export -f locks_of run_one

jobs=4; filters=()
while [ $# -gt 0 ]; do case "$1" in -j) jobs="${2:-4}"; shift ;; -h|--help) sed -n '2,11p' "tests/run_all.sh"; exit 0 ;; *) filters+=("$1") ;; esac; shift; done
[[ "$jobs" =~ ^[1-9][0-9]?$ ]] || { echo "run_all : -j attend un nombre (1 à 99)."; exit 2; }

export TFB_TEST_SOURCE_DB="${TFB_TEST_SOURCE_DB:-erp}" TFB_TEST_TIMEOUT="${TFB_TEST_TIMEOUT:-240}" TFB_TEST_LOCKS="${TFB_TEST_LOCKS:-${TMPDIR:-/tmp}/erp_tests_locks}"
export NODE_PATH="${NODE_PATH:-$(npm root -g 2>/dev/null)}"
TFB_RUN_DIR="$(mktemp -d)"; export TFB_RUN_DIR
mkdir -p "$TFB_TEST_LOCKS" && : > "$TFB_RUN_DIR/results" || exit 2

# Sans serveur ou sans base source, les tests à base se disent « SKIPPED » : tout aurait l'air bon.
php -r 'try { $p = new PDO(getenv("TFB_TEST_DSN") ?: "mysql:unix_socket=/run/mysqld/mysqld.sock", getenv("TFB_TEST_USER") ?: "root", getenv("TFB_TEST_PASS") ?: "", [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
  $s = $p->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?"); $s->execute([getenv("TFB_TEST_SOURCE_DB")]);
  if (!$s->fetchColumn()) { echo "run_all : la base source « " . getenv("TFB_TEST_SOURCE_DB") . " » est vide ou absente (TFB_TEST_SOURCE_DB).\n"; exit(1); }
} catch (PDOException $e) { echo "run_all : pas de serveur MySQL (TFB_TEST_DSN) : " . $e->getMessage() . "\n"; exit(1); }' || { rm -rf "$TFB_RUN_DIR"; exit 2; }

list=()
for f in tests/*_test.php tests/*_test.cjs tests/*_test.sh; do
  [ -f "$f" ] || continue
  t="$(basename "$f")"; keep=$([ ${#filters[@]} -eq 0 ] && echo 1 || echo 0)
  for w in "${filters[@]}"; do [[ "$t" == *"$w"* ]] && keep=1; done
  [ "$keep" = 1 ] && list+=("$t")
done
[ ${#list[@]} -gt 0 ] || { echo "run_all : aucun test de ce nom."; rm -rf "$TFB_RUN_DIR"; exit 2; }

echo "${#list[@]} tests, $jobs à la fois, structure de « $TFB_TEST_SOURCE_DB »"
SECONDS=0
printf '%s\0' "${list[@]}" | xargs -0 -n 1 -P "$jobs" bash -c 'run_one "$1"' _

count() { grep -c "^$1"$'\t' "$TFB_RUN_DIR/results"; }
ok=$(count OK); ko=$(count KO); skip=$(count SKIP); lost=$((${#list[@]} - ok - ko - skip))
[ "$skip" -gt 0 ] && awk -F'\t' '$1 == "SKIP" { print "SKIP " $2 " (partie non jouée ici, voir le journal)" }' "$TFB_RUN_DIR/results" | sort
echo "Résultat : $ok bons, $ko en échec, $skip incomplets$([ "$lost" -gt 0 ] && echo ", $lost interrompus"), en $((SECONDS / 60)) min $((SECONDS % 60)) s"
echo "Les plus longs : $(sort -t$'\t' -k4,4nr "$TFB_RUN_DIR/results" | head -3 | awk -F'\t' '{ printf "%s%s %s s", (NR > 1 ? ", " : ""), $2, $4 }')"
if [ "$ko" -gt 0 ] || [ "$lost" -gt 0 ]; then echo "Journaux : $TFB_RUN_DIR"; exit 1; fi
[ "$skip" -gt 0 ] && echo "Journaux : $TFB_RUN_DIR" || rm -rf "$TFB_RUN_DIR"
exit 0
