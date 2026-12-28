#!/bin/sh
# La version par défaut des workflows (security-ref) et celle des exemples d'appel sont la dernière
# version du journal : sinon une nouvelle version charge les règles et les scripts de la précédente.
set -eu
cd "$(dirname "$0")/.."
version=$(sed -n 's/^## \(v[0-9][0-9.]*\)$/\1/p' CHANGELOG.md | head -n 1)
[ -n "$version" ] || { echo "::error::aucune version dans CHANGELOG.md"; exit 1; }
found=$(grep -rnE 'default: v[0-9]+\.[0-9]+\.[0-9]+|parime/glpi-plugin-security/[^ ]*@v[0-9]+\.[0-9]+\.[0-9]+' \
    .github/workflows README.md || true)
[ -n "$found" ] || { echo "::error::aucune version par défaut trouvée dans les workflows"; exit 1; }
wrong=$(printf '%s\n' "$found" | grep -vF "$version" || true)
if [ -n "$wrong" ]; then
    printf '%s\n' "$wrong"
    echo "::error::version par défaut différente de $version (dernière version du journal)"
    exit 1
fi
echo "Version par défaut : $version partout."
