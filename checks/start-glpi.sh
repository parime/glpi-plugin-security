#!/usr/bin/env bash
# Démarre MariaDB et un GLPI officiel auto-installé (conteneurs « glpisec-db » et « glpisec »).
# Usage : start-glpi.sh [image GLPI]   (défaut : glpi/glpi:11.0.11)
# Noms des conteneurs (lancement local à côté d'autres instances) : GLPI_CONTAINER, GLPI_DB_CONTAINER.
set -euo pipefail
IMAGE=${1:-glpi/glpi:11.0.11}
C=${GLPI_CONTAINER:-glpisec} DB=${GLPI_DB_CONTAINER:-glpisec-db}

# Images tirées d'abord, par mirror.gcr.io puis Docker Hub, avec relances (docker-pull.sh) : une
# réponse 502 ou une limite de débit de Docker Hub ne fait plus échouer le job.
bash "$(dirname "$0")/docker-pull.sh" mariadb:11 "$IMAGE" || exit 1
docker network create "$C" >/dev/null
docker run -d --name "$DB" --network "$C" \
  -e MARIADB_ROOT_PASSWORD=glpi -e MARIADB_DATABASE=glpidb -e MARIADB_USER=glpi -e MARIADB_PASSWORD=glpi \
  mariadb:11 >/dev/null
for _ in $(seq 1 30); do
  docker exec "$DB" mariadb-admin ping -h 127.0.0.1 -uroot -pglpi --silent && break
  sleep 2
done

docker run -d --name "$C" --network "$C" \
  -e TIMEZONE=Europe/Paris -e GLPI_DB_HOST="$DB" -e GLPI_DB_PORT=3306 \
  -e GLPI_DB_NAME=glpidb -e GLPI_DB_USER=glpi -e GLPI_DB_PASSWORD=glpi \
  "$IMAGE" >/dev/null
for _ in $(seq 1 60); do
  docker exec "$C" test -f /var/glpi/config/config_db.php && break
  sleep 5
done
docker exec "$C" test -f /var/glpi/config/config_db.php || {
  echo "::error::GLPI n'a pas terminé son auto-installation"; docker logs "$C" --tail 100; exit 1;
}
# database:update absorbe la fin de l'auto-installation (peut échouer tant qu'elle n'est pas finie).
for _ in $(seq 1 12); do
  docker exec "$C" php bin/console database:update --force --no-interaction >/dev/null 2>&1 && break
  sleep 5
done
# Composer : jusqu'à 4 essais espacés (getcomposer.org indisponible quelques secondes), fichier
# vérifié par « php composer.phar --version » ; échec franc si aucun essai n'aboutit.
composer_ok=0
for delay in 5 15 30 0; do
  if docker exec "$C" sh -c 'cd /tmp && rm -f composer.phar && php -r "copy(\"https://getcomposer.org/download/latest-stable/composer.phar\", \"composer.phar\");" && php composer.phar --version >/dev/null'; then
    composer_ok=1; break
  fi
  [ "$delay" = 0 ] && break
  echo "::warning::téléchargement de Composer en échec, nouvel essai dans ${delay} s"
  sleep "$delay"
done
[ "$composer_ok" = 1 ] || { echo "::error::Composer indisponible (getcomposer.org) après 4 essais : relancer le job"; exit 1; }
echo "GLPI prêt ($IMAGE)"
