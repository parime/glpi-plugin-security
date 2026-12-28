#!/usr/bin/env bash
# Entrée de CHANGELOG d'une pull request : un fragment changes/unreleased/<issue>-<sujet>.md OU une
# modification de CHANGELOG.md (transition : les PR ouvertes avant les fragments continuent de
# passer). Les fragments évitent le conflit presque assuré entre deux PR qui écrivent toutes deux
# sous « ## [Unreleased] » ; ils sont rangés dans la section de la version à la publication par
# tools/build_changelog.py (script commun, modèle parime/glpi-plugin-template).
#
# Remplace le contrôle « Check CHANGELOG update » de la CI officielle GLPI
# (glpi-project/plugin-ci-workflows, entrée skip-changelog-check: true), qui ne cherche que
# « CHANGELOG » dans le nom des fichiers et refuserait une PR qui n'ajoute qu'un fragment. Mêmes
# exemptions que lui : PR ne touchant que locales/ ou .github/, auteur robot (« [bot] »).
#
# Si tools/build_changelog.py existe, le format des fragments est aussi vérifié (--check).
#
# Usage : check-changelog-entry.sh <dossier du plugin> <commit de base> [warning|error] [auteur]
#   commit de base vide (push, lancement manuel) : seul le format des fragments est vérifié.
set -u
dir=${1:-.}
base=${2:-}
mode=${3:-warning}
author=${4:-}
cd "$dir" || exit 2

case "$mode" in
  warning | error) ;;
  *) echo "Mode inconnu : $mode (warning ou error)"; exit 2 ;;
esac

status=0
fail() {
  echo "::$mode::$1"
  [ "$mode" = error ] && status=1
}

if [ -f tools/build_changelog.py ]; then
  python3 tools/build_changelog.py --check || fail "fragments de CHANGELOG invalides (python3 tools/build_changelog.py --check)"
fi

if [ -z "$base" ]; then
  echo "CHANGELOG : pas de pull request, seul le format des fragments est vérifié."
  exit $status
fi
case "$author" in
  *\[bot\]) echo "CHANGELOG : PR d'un robot ($author), pas d'entrée exigée."; exit $status ;;
esac

if ! files=$(git diff --name-only "$base...HEAD" 2>/dev/null); then
  files=$(git diff --name-only "$base" HEAD) || { echo "::error::commit de base $base introuvable (fetch-depth: 0 ?)"; exit 2; }
fi
if [ -z "$files" ]; then
  echo "CHANGELOG : aucun fichier modifié."
  exit $status
fi
if ! grep -qvE '^(locales|\.github)/' <<< "$files"; then
  echo "CHANGELOG : PR de traductions ou de CI seulement, pas d'entrée exigée."
  exit $status
fi
if grep -qE '^CHANGELOG\.md$' <<< "$files" \
   || grep -E '^changes/unreleased/[^/]+\.md$' <<< "$files" | grep -qv '/README\.md$'; then
  echo "CHANGELOG : entrée présente."
  exit $status
fi
fail "ajouter une entrée de CHANGELOG : un fragment changes/unreleased/<issue>-<sujet>.md (voir changes/unreleased/README.md), pas CHANGELOG.md"
exit $status
