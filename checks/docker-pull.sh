#!/usr/bin/env bash
# Téléchargement des images Docker des contrôles, avec miroir et relances bornées.
#
# Usage : docker-pull.sh <image>...
#
# Les tirages depuis Docker Hub échouaient régulièrement dans la CI (réponses 502 de
# registry-1.docker.io, coupures de cloudfront, limite de débit des runners partagés), et chaque
# échec coûtait une relance complète du job (15 à 30 min). Pour chaque image :
#   1. image déjà présente localement : rien à faire ;
#   2. image de Docker Hub (sans nom de registre) : d'abord mirror.gcr.io, le miroir public de
#      Docker Hub tenu par Google (mêmes images, mêmes empreintes, sans limite de débit), puis
#      étiquetée sous son nom d'origine pour que « docker run <image> » la trouve sans retirer ;
#   3. sinon, ou si le miroir ne l'a pas (image peu demandée) : le registre d'origine ;
#   4. le tout jusqu'à 4 essais espacés (5, 15 puis 30 s).
# Une image épinglée par empreinte (@sha256:…) est toujours tirée sous son nom d'origine : Docker
# vérifie l'empreinte, et l'étiquetage ne la rendrait pas visible sous ce nom.
#
# Ne masque rien : si aucune source ne fournit l'image, le script échoue (code 2) avec un message
# qui désigne une panne de registre. DOCKER_PULL_MIRROR (défaut : mirror.gcr.io, vide pour
# désactiver) et DOCKER_PULL_DELAYS (délais en secondes entre essais) servent aux essais.
set -uo pipefail
[ $# -ge 1 ] || { echo "usage : docker-pull.sh <image>..." >&2; exit 64; }
MIRROR=${DOCKER_PULL_MIRROR-mirror.gcr.io}
DELAYS=${DOCKER_PULL_DELAYS:-5 15 30}

# Image de Docker Hub : aucun nom de registre (premier segment sans point ni deux-points, hors localhost).
from_docker_hub() {
  local first=${1%%/*}
  [ "$first" = "$1" ] && return 0
  case $first in docker.io|index.docker.io) return 0 ;; localhost|*.*|*:*) return 1 ;; *) return 0 ;; esac
}
# Nom dans le miroir : docker.io/ retiré, library/ ajouté aux images officielles (mariadb:11).
mirror_name() {
  local name=${1#docker.io/}
  name=${name#index.docker.io/}
  case $name in */*) ;; *) name=library/$name ;; esac
  echo "$MIRROR/$name"
}
pull_once() {
  local image=$1
  if [ -n "$MIRROR" ] && from_docker_hub "$image" && [ "${image#*@}" = "$image" ]; then
    local m
    m=$(mirror_name "$image")
    if docker pull -q "$m" >/dev/null 2>&1 && docker tag "$m" "$image"; then
      echo "image $image tirée depuis $MIRROR"
      return 0
    fi
  fi
  if docker pull -q "$image" >/dev/null; then
    echo "image $image tirée depuis son registre d'origine"
    return 0
  fi
  return 1
}

status=0
for image in "$@"; do
  if docker image inspect "$image" >/dev/null 2>&1; then
    echo "image $image déjà présente"
    continue
  fi
  ok=0
  for delay in $DELAYS ""; do
    if pull_once "$image"; then ok=1; break; fi
    [ -n "$delay" ] || break
    echo "::warning::image $image indisponible, nouvel essai dans ${delay} s"
    sleep "$delay"
  done
  if [ "$ok" != 1 ]; then
    echo "::error::image $image indisponible après plusieurs essais (registre en panne, ou image introuvable : vérifier son nom avant de relancer le job)"
    status=2
  fi
done
exit $status
