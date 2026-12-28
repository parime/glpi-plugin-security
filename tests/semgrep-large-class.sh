#!/bin/sh
# Règle glpi-outgoing-http-without-url-allowlist sur une classe de 60 Ko : un appel contrôlé par
# Toolbox::isUrlSafe() n'est pas signalé, le même appel sans contrôle l'est.
set -eu
rules="$(cd "$(dirname "$0")/.." && pwd)/semgrep/glpi-plugin-security.yml"
dir=$(mktemp -d)
trap 'rm -rf "$dir"' EXIT

big_class() {
    printf '<?php\n\nclass BigClient\n{\n    public static function get(string $url): string\n    {\n'
    printf '        if (!\\Toolbox::%s($url)) {\n            return "";\n        }\n\n' "$1"
    printf '        return (string) \\Toolbox::getGuzzleClient()->request("GET", $url)->getBody();\n    }\n'
    i=0
    while [ "$i" -lt 1000 ]; do
        printf '\n    // Ligne de remplissage numéro %04d, sans effet sur la règle.\n' "$i"
        i=$((i + 1))
    done
    printf '}\n'
}

count() {
    semgrep --metrics=off --disable-version-check --quiet --json --config "$rules" "$1" \
        | grep -o '"check_id": *"[^"]*glpi-outgoing-http-without-url-allowlist"' | wc -l | tr -d ' '
}

mkdir "$dir/safe" "$dir/unsafe"
big_class isUrlSafe > "$dir/safe/BigClient.php"
big_class isValidWebUrl > "$dir/unsafe/BigClient.php"
safe=$(count "$dir/safe")
unsafe=$(count "$dir/unsafe")
if [ "$safe" != 0 ] || [ "$unsafe" != 1 ]; then
    echo "::error::grande classe : $safe signalement(s) avec contrôle (0 attendu), $unsafe sans contrôle (1 attendu)"
    exit 1
fi
echo "Grande classe : appel contrôlé accepté, appel non contrôlé signalé."
