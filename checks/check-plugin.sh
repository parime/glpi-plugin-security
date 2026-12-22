#!/usr/bin/env bash
# Contrôle un plugin dans le GLPI démarré par start-glpi.sh : installation, onglets sans droit,
# droits du plugin attribuables depuis les profils,
# cibles de notification, entrées de menu (une seule au plus), jeu de données facultatif,
# secrets chiffrés déclarés (SECURED_FIELDS, SECURED_CONFIGS),
# désinstallation, restes dans le cœur.
#
# Usage : check-plugin.sh <dossier du plugin> <clé du plugin> [fichier d'exceptions] [commande de jeu de données]
#   La commande de jeu de données s'exécute dans le conteneur (dossier de GLPI, utilisateur www-data)
#   avant la désinstallation, pour que le contrôle des restes porte sur de vraies données.
#
# Sortie : une ligne « RESULT tabs=<0|1> rights=<0|1> notifications=<0|1> leftovers=<0|1> menus=<0|1>
# secured=<0|1> », code 1 si un contrôle échoue.
set -uo pipefail
DIR=$1 KEY=$2 EXCEPTIONS=${3:-} SEED=${4:-}
C=${GLPI_CONTAINER:-glpisec}
HERE=$(cd "$(dirname "$0")" && pwd)
P=/var/www/glpi/plugins/$KEY

docker exec -u root "$C" rm -rf "$P"
docker cp "$DIR/." "$C:$P"
docker cp "$HERE/glpi-runtime-checks.php" "$C":/tmp/glpi-runtime-checks.php
EXC_ARG=()
# Fichier d'exceptions et ses fragments (.glpi-security-exceptions.d/*), réunis en un seul fichier.
if [ -n "$EXCEPTIONS" ] && { [ -f "$DIR/$EXCEPTIONS" ] || [ -d "$DIR/$EXCEPTIONS.d" ]; }; then
  EXC_ALL=$(mktemp) && chmod 644 "$EXC_ALL"
  bash "$HERE/exceptions-cat.sh" "$DIR/$EXCEPTIONS" > "$EXC_ALL"
  docker cp "$EXC_ALL" "$C":/tmp/glpi-security-exceptions
  EXC_ARG=(/tmp/glpi-security-exceptions)
fi
# docker cp crée les fichiers au nom de root : les rendre à www-data avant composer et GLPI.
docker exec -u root "$C" chown -R www-data:www-data "$P" /var/glpi/files
if [ -f "$DIR/composer.json" ]; then
  docker exec -u www-data "$C" sh -c "cd $P && COMPOSER_HOME=/tmp/composer-home php /tmp/composer.phar install --no-dev --no-interaction --quiet" \
    || { echo "::error::composer install a échoué"; exit 1; }
fi
docker exec -u www-data "$C" sh -c "cd /var/www/glpi && php bin/console plugin:install $KEY --force -n && php bin/console plugin:activate $KEY -n" \
  || { echo "::error::installation ou activation du plugin impossible"; exit 1; }

run() { docker exec -u www-data "$C" php /tmp/glpi-runtime-checks.php "$KEY" "$1" "${EXC_ARG[@]}"; }
run tabs; TABS=$?
run rights; RIGHTS=$?
run notifications; NOTIF=$?
# Entrées de menu ajoutées : une seule au plus (charte commune), bloquant depuis v1.9.0.
run menus; MENUS=$?

if [ -n "$SEED" ]; then
  docker exec -u www-data "$C" sh -c "cd /var/www/glpi && $SEED" \
    || { echo "::error::la commande de jeu de données a échoué : contrôle des restes annulé"; exit 1; }
fi
# Secrets chiffrés par GLPIKey déclarés à GLPI (security:change_key), après le jeu de données.
run secured; SECURED=$?
docker exec -u www-data "$C" sh -c "cd /var/www/glpi && php bin/console plugin:deactivate $KEY -n && php bin/console plugin:uninstall $KEY -n" \
  || { echo "::error::désinstallation impossible"; exit 1; }
run leftovers; LEFT=$?

TABS=$([ $TABS -eq 0 ] && echo 0 || echo 1)
RIGHTS=$([ $RIGHTS -eq 0 ] && echo 0 || echo 1)
NOTIF=$([ $NOTIF -eq 0 ] && echo 0 || echo 1)
LEFT=$([ $LEFT -eq 0 ] && echo 0 || echo 1)
MENUS=$([ $MENUS -eq 0 ] && echo 0 || echo 1)
SECURED=$([ $SECURED -eq 0 ] && echo 0 || echo 1)
echo "RESULT tabs=$TABS rights=$RIGHTS notifications=$NOTIF leftovers=$LEFT menus=$MENUS secured=$SECURED"
[ "$TABS$RIGHTS$NOTIF$LEFT$MENUS$SECURED" = "000000" ]
