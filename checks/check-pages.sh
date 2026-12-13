#!/usr/bin/env bash
# Parcours de toutes les pages du plugin dans le GLPI démarré par start-glpi.sh (issue #23) :
# traductions compilées (compile-locales.sh), installation, jeu de données facultatif, données lues
# dans GLPI (crawl-data.php), parcours dans Chromium par chaque compte (crawl-pages.py, image
# Playwright), puis journaux PHP et SQL de GLPI.
#
# Usage : check-pages.sh <dossier du plugin> <clé> [fichier d'exceptions] [commande de jeu de données]
#                        [mode error|warning] [seuil en ms] [comptes « identifiant:mot-de-passe » séparés par des espaces]
#                        [mode des barres d'onglets : error|warning, issue #34]
#   Comptes par défaut : « glpi:glpi tech:tech » (administrateur, puis technicien sans droit
#   d'administration). Dossier de travail : CRAWL_WORK (défaut : dossier temporaire).
#   Tranche (issue #45) : CRAWL_SHARD=k/N ne parcourt en profondeur que la tranche k et écrit dans
#   CRAWL_WORK le rapport report.json et les journaux retenus (*.kept), sans rien juger : le verdict
#   (exceptions comprises) est rendu par check-pages-merge.sh sur les N rapports.
#
# Sortie : les anomalies, puis « RESULT crawl pages=<n> anomalies=<n> » et « RESULT logs=<0|1> » ;
# code 1 s'il reste une anomalie en mode error.
set -uo pipefail
DIR=$1 KEY=$2 EXCEPTIONS=${3:-} SEED=${4:-} MODE=${5:-error} MAX_MS=${6:-3000} ACCOUNTS=${7:-glpi:glpi tech:tech} TABS_MODE=${8:-error}
C=${GLPI_CONTAINER:-glpisec}
P=/var/www/glpi/plugins/$KEY
LOGS=/var/glpi/logs
W=${CRAWL_WORK:-$(mktemp -d)}
mkdir -p "$W"
LEVEL=$([ "$MODE" = warning ] && echo warning || echo error)
SHARD=${CRAWL_SHARD:-}
# Image Playwright de la CI de GRC (tests/security/js-errors.py) ; playwright Python, même version,
# installé au lancement. axe-core épinglé par son empreinte.
PLAYWRIGHT_IMAGE=mcr.microsoft.com/playwright/python:v1.57.0-noble@sha256:3de745b23fc4b33fccbcb3f592ee52dd5c80ce79f19f839c825ce23364e403c1
AXE_URL=https://cdn.jsdelivr.net/npm/axe-core@4.10.3/axe.min.js
AXE_SHA256=880970c081707360e64f34cea25ff91892f5bc95675b0776925b9709dd8a68bb
# Chemin d'un dossier pour docker run -v (Git Bash sous Windows : F:/...).
hostpath() { (cd "$1" && { pwd -W 2>/dev/null || pwd; }); }
HERE=$(hostpath "$(dirname "$0")")

# Traductions compilées comme dans l'archive publiée : sans .mo, chaque libellé traduit réécrit le
# cache des traductions de GLPI et les pages qui en affichent beaucoup dépassent le seuil (GRC #1149).
bash "$(dirname "$0")/compile-locales.sh" "$DIR" || exit 1
docker exec -u root "$C" rm -rf "$P"
docker cp "$DIR/." "$C:$P"
docker exec -u root "$C" chown -R www-data:www-data "$P" /var/glpi/files
if [ -f "$DIR/composer.json" ]; then
  docker exec -u www-data "$C" sh -c "cd $P && COMPOSER_HOME=/tmp/composer-home php /tmp/composer.phar install --no-dev --no-interaction --quiet" \
    || { echo "::error::composer install a échoué"; exit 1; }
fi
docker exec -u www-data "$C" sh -c "cd /var/www/glpi && php bin/console plugin:install $KEY --force -n && php bin/console plugin:activate $KEY -n" \
  || { echo "::error::installation ou activation du plugin impossible"; exit 1; }
if [ -n "$SEED" ]; then
  docker exec -u www-data "$C" sh -c "cd /var/www/glpi && $SEED" \
    || echo "::warning::la commande de jeu de données a échoué : parcours sur les données existantes"
fi
for log in php-errors sql-errors; do docker exec -u root "$C" sh -c ": > $LOGS/$log.log" 2>/dev/null || true; done

ADMIN=${ACCOUNTS%% *}
docker cp "$HERE/crawl-data.php" "$C":/tmp/crawl-data.php
docker exec -u www-data "$C" php /tmp/crawl-data.php "$KEY" "${ADMIN%%:*}" "${ADMIN#*:}" > "$W/data.json" \
  || { echo "::error::données du parcours illisibles (crawl-data.php)"; cat "$W/data.json"; exit 1; }
echo "Données : $(tail -1 "$W/data.json" | head -c 2000)"
if [ "$(sha256sum "$W/axe.min.js" 2>/dev/null | cut -d' ' -f1)" != "$AXE_SHA256" ]; then
  curl -fsSL --proto =https --proto-redir =https "$AXE_URL" -o "$W/axe.min.js" || { echo "::error::axe-core indisponible"; exit 1; }
  [ "$(sha256sum "$W/axe.min.js" | cut -d' ' -f1)" = "$AXE_SHA256" ] || { echo "::error::empreinte d'axe-core inattendue"; exit 1; }
fi
EXC_ARG=()
# Fichier d'exceptions et ses fragments (.glpi-security-exceptions.d/*), réunis en un seul fichier.
if [ -n "$EXCEPTIONS" ] && { [ -f "$DIR/$EXCEPTIONS" ] || [ -d "$DIR/$EXCEPTIONS.d" ]; }; then
  bash "$(dirname "$0")/exceptions-cat.sh" "$DIR/$EXCEPTIONS" > "$W/exceptions"
  EXC_ARG=(--exceptions /work/exceptions)
fi
ACC_ARG=()
for a in $ACCOUNTS; do ACC_ARG+=(--account "$a"); done
SHARD_ARG=()
if [ -n "$SHARD" ]; then
  rm -f "$W/report.json"
  SHARD_ARG=(--shard "$SHARD" --report /work/report.json)
  EXC_ARG=()  # exceptions appliquées au rapport agrégé (check-pages-merge.sh)
fi

# Le navigateur partage le réseau du conteneur GLPI : http://localhost est GLPI lui-même.
# Dossier courant /work : crawl-pages.py ne lit et n'écrit que dans son dossier de travail.
MSYS_NO_PATHCONV=1 docker run --rm --network "container:$C" \
  -v "$HERE:/checks:ro" -v "$(hostpath "$W"):/work" -w /work "$PLAYWRIGHT_IMAGE" \
  sh -c 'pip install --quiet --disable-pip-version-check --root-user-action=ignore playwright==1.57.0 && exec python -u /checks/crawl-pages.py "$@"' sh \
  http://localhost --key "$KEY" --data /work/data.json --axe /work/axe.min.js --max-ms "$MAX_MS" --mode "$MODE" --tabs-mode "$TABS_MODE" \
  "${EXC_ARG[@]}" "${ACC_ARG[@]}" "${SHARD_ARG[@]}" | tee "$W/crawl.log"
CRAWL=${PIPESTATUS[0]}
grep -q '^RESULT crawl' "$W/crawl.log" || { echo "::error::le parcours n'a pas abouti"; CRAWL=1; }

echo "== Journaux PHP et SQL de GLPI pendant le parcours"
LOGERR=0
export BENIGN='[*][*][*] Test logger$'
for log in php-errors sql-errors; do
  docker exec "$C" cat "$LOGS/$log.log" > "$W/$log.log" 2>/dev/null || true
  awk '/^\[[0-9][0-9][0-9][0-9]-/ { keep = ($0 !~ ENVIRON["BENIGN"]) } keep' "$W/$log.log" > "$W/$log.kept"
  if [ -s "$W/$log.kept" ]; then
    [ -n "$SHARD" ] && { echo "crawl $log (tranche $SHARD, jugé à l'agrégation) :"; head -40 "$W/$log.kept"; continue; }
    echo "::$LEVEL::crawl $log : erreurs écrites dans $log.log pendant le parcours :"
    head -40 "$W/$log.kept"
    LOGERR=1
  fi
done
if [ -n "$SHARD" ]; then
  if [ "$CRAWL" = 0 ] && [ -s "$W/report.json" ]; then
    echo "Rapport de la tranche $SHARD : $W/report.json"
    exit 0
  fi
  echo "::$LEVEL::tranche $SHARD : le parcours n'a pas produit de rapport"
  [ "$MODE" = warning ] && exit 0
  exit 1
fi
echo "RESULT logs=$LOGERR"
[ "$MODE" = warning ] && exit 0
[ "$CRAWL" = 0 ] && [ "$LOGERR" = 0 ]
