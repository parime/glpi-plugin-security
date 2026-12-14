#!/usr/bin/env bash
# Compile les traductions du plugin (.mo) quand elles ne sont pas versionnées, comme dans l'archive
# publiée : par tools/build_locales.py s'il existe (catalogues et fragments locales/unreleased),
# sinon par msgfmt pour chaque locales/*.po sans .mo. Sans dossier locales/ : rien à faire.
#
# Usage : compile-locales.sh <dossier du plugin>
#
# Sans aucun .mo, GLPI n'enregistre aucun catalogue pour le domaine du plugin : chaque appel à
# __(…, '<clé>') relance alors le chargement des messages (Laminas) et réécrit l'entrée vide dans le
# cache des traductions (un fichier par appel), soit plusieurs secondes sur une page qui traduit
# beaucoup de libellés (GRC #1149 : 5 à 9 s au lieu de 0,1 à 0,2 s). Le parcours des pages mesure
# donc le plugin tel qu'il est livré.
set -uo pipefail
DIR=$1
[ -d "$DIR/locales" ] || exit 0
ls "$DIR"/locales/*.po >/dev/null 2>&1 || exit 0
# gettext (msgfmt, msgcat) sert aux deux chemins : build_locales.py l'appelle aussi (GRC, v1.10.0).
# apt-get update peut échouer sur un dépôt tiers du runner (packages.microsoft.com en 403 sur
# Ubuntu 26.04) : les autres dépôts sont quand même rafraîchis, l'installation est tentée.
command -v msgfmt >/dev/null || {
  sudo apt-get update -qq || echo "::warning::apt-get update incomplet (dépôt tiers du runner), installation de gettext tentée"
  sudo apt-get install -y -qq --no-install-recommends gettext >/dev/null
}
if [ -f "$DIR/tools/build_locales.py" ]; then
  (cd "$DIR" && python3 tools/build_locales.py) || { echo "::error::tools/build_locales.py a échoué"; exit 1; }
fi
for po in "$DIR"/locales/*.po; do
  [ -f "$po" ] && [ ! -f "${po%.po}.mo" ] || continue
  msgfmt -o "${po%.po}.mo" "$po" || { echo "::error::compilation de $po impossible"; exit 1; }
done
