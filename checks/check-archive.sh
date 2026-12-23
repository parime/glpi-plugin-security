#!/usr/bin/env bash
# Archive de release propre : aucun fichier de développement dans ce que `git archive` produit,
# c'est-à-dire dans l'archive publiée (les workflows de release des plugins la construisent avec
# git archive, en appliquant les export-ignore de .gitattributes).
#
# Usage : check-archive.sh [dossier du dépôt du plugin] [fichier d'exceptions]
#   (par défaut : dossier courant et .glpi-security-exceptions, relatif au dossier du plugin)
#
# Deux familles :
#   - outillage de test, de CI ou d'analyse : toujours refusé ;
#   - documents et scripts internes (charte de contribution, tools/, brouillons sous docs/,
#     composer.lock sans paquet de production) : refusés, sauf exception justifiée
#     « archive <entrée affichée> : <raison> » dans le fichier d'exceptions.
#
# Sortie : la liste des fichiers en trop, les lignes à ajouter dans .gitattributes et un code 1,
# ou un code 0.
set -euo pipefail
DIR=${1:-.} exceptions=${2:-.glpi-security-exceptions}
here=$(cd "$(dirname "$0")" && pwd)

# Racine du dépôt : outillage de développement, de test, d'analyse ou de CI.
# Dossiers (tout leur contenu) puis fichiers. Les consignes destinées aux assistants de code
# (AGENTS.md, CLAUDE.md, quelle que soit leur casse, .cursorrules, .claude/, .cursor/) sont des
# fichiers de développement : refusées comme le reste de l'outillage.
FORBIDDEN='^(tests|\.github|\.claude|\.cursor|\.glpi-security-exceptions\.d|\.semgrep|\.phpstan[^/]*|node_modules|\.vscode|\.idea|\.devcontainer)/'
FORBIDDEN+='|^(phpstan[^/]*|\.phpstan-bootstrap\.php|phpunit[^/]*|\.phpunit[^/]*|\.php-cs-fixer[^/]*|\.php_cs[^/]*'
FORBIDDEN+='|phpcs\.xml[^/]*|psalm\.xml[^/]*|rector\.php|infection\.json[^/]*|\.editorconfig|\.yamllint[^/]*'
FORBIDDEN+='|\.gitignore|\.gitattributes|\.glpi-security-exceptions|docker-compose[^/]*|Dockerfile|\.dockerignore'
FORBIDDEN+='|package\.json|package-lock\.json|\.eslintrc[^/]*|\.stylelintrc[^/]*|sonar-project\.properties'
FORBIDDEN+='|[Aa][Gg][Ee][Nn][Tt][Ss]\.md|[Cc][Ll][Aa][Uu][Dd][Ee]\.md|\.cursorrules)$'

# Documents et scripts internes, sans utilité pour qui installe le plugin : scripts de
# développement (tools/), charte de contribution interne (CHARTE.md), brouillons et notes de
# conception sous docs/ (annonces de forum, design/, drafts/…). La documentation utilisateur de
# docs/ (TUTORIAL.md, captures d'écran, guides) reste livrée.
INTERNAL_DIRS='^tools/|^docs/(design|drafts?|brouillons?|internal|interne|notes|adr|rfcs?|specs?|wip)/'
INTERNAL_FILES='^(CHARTE\.md|docs/[^/]*(announcement|annonce)[^/]*)$'

files=$(git -C "$DIR" archive HEAD | tar -t)

# Entrée affichée : dossier de premier niveau pour l'outillage, sous-dossier de docs/ ou fichier
# pour les documents internes.
extra=$(printf '%s\n' "$files" | grep -E "$FORBIDDEN" | awk -F/ '{print ($2 == "" ? $0 : $1 "/")}' | sort -u || true)
internal=$( {
  printf '%s\n' "$files" | grep -E "$INTERNAL_DIRS" | grep -v '/$' \
    | awk -F/ '{print ($1 == "docs" ? $1 "/" $2 "/" : $1 "/")}' || true
  printf '%s\n' "$files" | grep -E "$INTERNAL_FILES" || true
  # composer.lock sans paquet de production : il ne décrit que des dépendances de dev (vendor/
  # de production absent ou vide), inutile dans l'archive. Un lock avec des paquets reste livré.
  if printf '%s\n' "$files" | grep -x 'composer\.lock' > /dev/null \
    && git -C "$DIR" show HEAD:composer.lock | tr -d ' \t\r\n' | grep '"packages":\[\]' > /dev/null; then
    echo composer.lock
  fi
} | sort -u || true)

# Exceptions justifiées : « archive <entrée> : raison » (chemin relatif au dossier du plugin, ou
# chemin quelconque ; fragments .d/ compris).
if [ -n "$internal" ]; then
  { [ -f "$DIR/$exceptions" ] || [ -d "$DIR/$exceptions.d" ]; } && exceptions="$DIR/$exceptions"
  allowed=$(bash "$here/security-exceptions.sh" "$exceptions" archive) || exit 1
  if [ -n "$allowed" ]; then
    kept=$(printf '%s\n' "$internal" | grep -vxF -f <(printf '%s\n' "$allowed") || true)
    printf '%s\n' "$internal" | grep -xF -f <(printf '%s\n' "$allowed") | sed 's/^/Exception justifiée : /' || true
    internal=$kept
  fi
fi

status=0
if [ -n "$extra" ]; then
  echo "::error::fichiers de développement dans l'archive publiée (à ajouter en export-ignore dans .gitattributes) :"
  printf '%s\n' "$extra" | sed 's/^/  /'
  status=1
fi
if [ -n "$internal" ]; then
  echo "::error::documents ou scripts internes dans l'archive publiée (à ajouter en export-ignore dans .gitattributes, ou exception « archive <entrée> : raison ») :"
  printf '%s\n' "$internal" | while IFS= read -r e; do
    case "$e" in
      composer.lock) echo "  composer.lock (section packages vide : seulement des dépendances de dev)" ;;
      *) echo "  $e" ;;
    esac
  done
  status=1
fi
if [ "$status" -ne 0 ]; then
  echo "Lignes à ajouter dans .gitattributes :"
  printf '%s\n' "$extra" "$internal" | grep -v '^$' | sed -E 's#/$##; s#^#  /#; s#$# export-ignore#'
  exit 1
fi
echo "Archive propre : $(printf '%s\n' "$files" | grep -vc '/$') fichiers, aucun fichier de développement."
