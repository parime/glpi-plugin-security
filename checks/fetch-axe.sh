#!/usr/bin/env bash
# Téléchargement d'axe-core pour le parcours des pages (check-pages.sh), version épinglée et vérifiée
# par son empreinte SHA-256.
#
# Usage : fetch-axe.sh <fichier de destination>
#
# Sources officielles essayées dans l'ordre, chacune avec relances espacées :
#   1. archive du registre npm (registry.npmjs.org), dont on extrait package/axe.min.js ;
#   2. jsDelivr (cdn.jsdelivr.net), qui sert le même fichier du même paquet npm ;
#   3. unpkg (unpkg.com), idem.
# jsDelivr répondait parfois 403 aux runners GitHub en moins de 50 ms (refus de la périphérie du CDN
# pour certaines adresses, sans rapport avec le fichier) : une seule source rendait le parcours
# des pages aléatoire. Les trois sources servent un fichier identique (même empreinte).
#
# Contrôle intact : le fichier n'est accepté que s'il a l'empreinte attendue, quelle que soit sa
# source ; si aucune source ne le fournit, le script échoue (code 1). Un fichier déjà présent avec la
# bonne empreinte est gardé sans téléchargement (relance d'un job, tranches du même dossier).
# AXE_SOURCES (adresses séparées par des espaces, « .tgz » = archive npm) remplace la liste par défaut
# pour les essais de self-test.yml ; elle ne contourne jamais la vérification d'empreinte.
set -uo pipefail
DEST=${1:?usage : fetch-axe.sh <fichier de destination>}
AXE_VERSION=4.10.3
AXE_SHA256=880970c081707360e64f34cea25ff91892f5bc95675b0776925b9709dd8a68bb
AXE_SOURCES=${AXE_SOURCES:-https://registry.npmjs.org/axe-core/-/axe-core-$AXE_VERSION.tgz https://cdn.jsdelivr.net/npm/axe-core@$AXE_VERSION/axe.min.js https://unpkg.com/axe-core@$AXE_VERSION/axe.min.js}

sha() { sha256sum "$1" 2>/dev/null | cut -d' ' -f1; }
[ "$(sha "$DEST")" = "$AXE_SHA256" ] && { echo "axe-core $AXE_VERSION déjà présent (empreinte vérifiée)"; exit 0; }

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
# Relances sur toute erreur (403 et 429 compris), 5 s entre deux essais ; User-Agent générique.
fetch() {
  curl -fsSL --proto =https --proto-redir =https --retry 4 --retry-all-errors --retry-delay 5 \
    --connect-timeout 20 --max-time 180 -A 'glpi-plugin-security-ci' -o "$2" "$1"
}
for src in $AXE_SOURCES; do
  rm -f "$TMP/axe.min.js" "$TMP/axe.tgz"
  case $src in
    *.tgz) fetch "$src" "$TMP/axe.tgz" && tar -xzOf "$TMP/axe.tgz" package/axe.min.js > "$TMP/axe.min.js" 2>/dev/null ;;
    *) fetch "$src" "$TMP/axe.min.js" ;;
  esac
  if [ "$(sha "$TMP/axe.min.js")" = "$AXE_SHA256" ]; then
    if ! { mkdir -p "$(dirname "$DEST")" && cp "$TMP/axe.min.js" "$DEST"; }; then
      echo "::error::axe-core : écriture de $DEST impossible"; exit 1
    fi
    echo "axe-core $AXE_VERSION téléchargé depuis $src (empreinte vérifiée)"
    exit 0
  fi
  if [ -s "$TMP/axe.min.js" ]; then
    echo "::warning::axe-core : empreinte inattendue pour $src, source écartée"
  else
    echo "::warning::axe-core : $src indisponible, source suivante"
  fi
done
echo "::error::axe-core indisponible : aucune source n'a fourni axe-core $AXE_VERSION avec l'empreinte attendue ($AXE_SOURCES)"
exit 1
