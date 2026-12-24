#!/usr/bin/env bash
# Fiche du catalogue des plugins GLPI (<clé>.xml à la racine du dépôt) bien formée : une fiche
# illisible n'est plus mise à jour par le catalogue. Contrôle léger, lancé sur toute pull request,
# y compris de documentation seule (heavy-paths @documentation), où il remplace les contrôles lourds
# pour ce fichier.
#
# Usage : check-marketplace-xml.sh <dossier du dépôt> <clé du plugin>
# Pas de fiche : rien à contrôler (modèle de plugin, plugin pas encore au catalogue).
set -u
DIR=${1:?dossier du dépôt attendu} KEY=${2:?clé du plugin attendue}
case "$KEY" in *[!a-z0-9_]*|'') echo "::error::clé de plugin invalide : $KEY"; exit 1 ;; esac
f="$DIR/$KEY.xml"
if [ ! -f "$f" ]; then
  echo "Pas de fiche du catalogue ($KEY.xml) : rien à contrôler."
  exit 0
fi
if command -v xmllint >/dev/null 2>&1; then
  out=$(xmllint --noout --nonet "$f" 2>&1) || { echo "$out"; echo "::error file=$KEY.xml::fiche du catalogue mal formée (xmllint)"; exit 1; }
else
  out=$(python3 -c 'import sys, xml.etree.ElementTree as E; E.parse(sys.argv[1])' "$f" 2>&1) \
    || { echo "$out"; echo "::error file=$KEY.xml::fiche du catalogue mal formée"; exit 1; }
fi
root=$(grep -m1 -oE '<[A-Za-z_][A-Za-z0-9_-]*' "$f" | head -1)
if [ "$root" != "<root" ]; then
  echo "::error file=$KEY.xml::élément racine <root> attendu dans la fiche du catalogue (trouvé : ${root:-aucun})"
  exit 1
fi
echo "Fiche du catalogue $KEY.xml bien formée."
