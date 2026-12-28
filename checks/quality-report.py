#!/usr/bin/env python3
# Rapport qualité d'une version publiée (issue #62), en Markdown : joint à la release GitHub par le
# workflow commun quality-report.yml.
#
# Contenu : couverture et notes SonarQube Cloud (API publique), score OpenSSF Scorecard (API
# publique), niveau PHPStan (configuration du dépôt), nombre de tests (méthodes de test de tests/),
# état des contrôles de la CI sur le commit publié (check-runs, par « gh api »), couverture globale
# mesurée par la CI (artefact coverage-summary du job SonarQube Cloud) si elle est déjà disponible.
# Une source indisponible donne « non disponible » : le rapport ne fait jamais échouer la version.
#
# Usage : REPO=<owner/dépôt> TAG=<étiquette> SHA=<commit> [SONAR_BRANCH=main] quality-report.py > rapport.md
#   (dans le dossier du dépôt extrait à l'étiquette ; GH_TOKEN pour gh api). Paramètres lus dans
#   l'environnement et vérifiés (forme owner/dépôt, étiquette vX.Y.Z, SHA de 40 caractères) avant
#   d'arriver dans les arguments de gh ou dans une adresse.
import json
import os
import re
import shutil
import subprocess
import sys
import urllib.parse
import urllib.request

UA = {'User-Agent': 'Mozilla/5.0 (compatible; quality-report)'}
SONAR_METRICS = ['alert_status', 'coverage', 'security_rating', 'reliability_rating', 'sqale_rating',
                 'vulnerabilities', 'bugs', 'code_smells', 'security_hotspots',
                 'duplicated_lines_density', 'ncloc']
RATING = {'1.0': 'A', '2.0': 'B', '3.0': 'C', '4.0': 'D', '5.0': 'E'}
NA = 'non disponible'
# Chemin absolu de gh (pas de recherche dans le PATH à chaque appel).
GH = shutil.which('gh') or '/usr/bin/gh'


def fetch_json(url):
    try:
        with urllib.request.urlopen(urllib.request.Request(url, headers=UA), timeout=30) as resp:
            return json.load(resp)
    except Exception:  # réseau, HTTP, JSON : la source est simplement indisponible
        return None


def gh_json(path):
    try:
        out = subprocess.run([GH, 'api', '--paginate', '--slurp', path], capture_output=True, text=True,
                             timeout=120, check=True).stdout
        return json.loads(out)
    except Exception:
        return None


def sonar(repo, branch):
    key = 'parime_' + repo.split('/', 1)[1] if repo.startswith('parime/') else repo.replace('/', '_')
    base = 'https://sonarcloud.io/api/measures/component?'
    for params in ({'component': key, 'branch': branch, 'metricKeys': ','.join(SONAR_METRICS)},
                   {'component': key, 'metricKeys': ','.join(SONAR_METRICS)}):
        if not params.get('branch', 'x'):
            continue
        data = fetch_json(base + urllib.parse.urlencode(params))
        if data and 'component' in data:
            return key, {m['metric']: m.get('value') for m in data['component'].get('measures', [])}
    return key, {}


def scorecard(repo):
    data = fetch_json(f'https://api.scorecard.dev/projects/github.com/{repo}')
    return data.get('score') if isinstance(data, dict) else None


def phpstan_level():
    levels = []
    for name in sorted(os.listdir('.')):
        if re.fullmatch(r'phpstan.*\.neon(\.dist)?', name):
            with open(name, encoding='utf-8') as fh:
                match = re.search(r'^\s*level:\s*(\w+)', fh.read(), re.M)
            if match:
                levels.append(f'{match.group(1)} (`{name}`)')
    return ', '.join(levels) if levels else NA


def count_tests():
    total = 0
    for folder, dirs, files in os.walk('tests'):
        dirs[:] = [d for d in dirs if d not in ('fixtures', 'vendor')]
        for name in files:
            if not name.endswith('.php'):
                continue
            with open(os.path.join(folder, name), encoding='utf-8', errors='replace') as fh:
                text = fh.read()
            total += len(re.findall(r'\bfunction\s+test\w*\s*\(', text))
            total += len(re.findall(r'#\[(?:\\?PHPUnit\\Framework\\Attributes\\)?Test\]\s*(?:#\[[^\]]*\]\s*)*'
                                    r'public\s+function\s+(?!test)\w+', text))
    return total


def checks(repo, sha):
    pages = gh_json(f'repos/{repo}/commits/{sha}/check-runs?per_page=100')
    if not pages:
        return None
    runs = [r for page in pages for r in page.get('check_runs', [])]
    state = {'success': [], 'failure': [], 'pending': [], 'other': []}
    for run in runs:
        if run.get('status') != 'completed':
            state['pending'].append(run['name'])
        elif run.get('conclusion') in ('success', 'skipped', 'neutral'):
            state['success'].append(run['name'])
        elif run.get('conclusion') in ('failure', 'timed_out', 'action_required', 'startup_failure'):
            state['failure'].append(run['name'])
        else:
            state['other'].append(run['name'])
    return state


def ci_coverage(repo, sha):
    pages = gh_json(f'repos/{repo}/actions/artifacts?name=coverage-summary&per_page=100')
    if not pages:
        return None
    for page in pages:
        for art in page.get('artifacts', []):
            if (art.get('workflow_run') or {}).get('head_sha') == sha and not art.get('expired'):
                try:
                    folder = 'coverage-summary-ci'
                    subprocess.run([GH, 'run', 'download', str(art['workflow_run']['id']), '-R', repo,
                                    '-n', 'coverage-summary', '-D', folder], capture_output=True,
                                   timeout=120, check=True)
                    with open(os.path.join(folder, 'coverage.json'), encoding='utf-8') as fh:
                        return json.load(fh)
                except Exception:
                    return None
    return None


def rating(value):
    return RATING.get(value or '', value or NA)


PARAMS = {
    'REPO': r'[A-Za-z0-9][A-Za-z0-9_.-]*/[A-Za-z0-9][A-Za-z0-9_.-]*',
    'TAG': r'v[0-9][A-Za-z0-9._-]*',
    'SHA': r'[0-9a-f]{40}',
    'SONAR_BRANCH': r'[A-Za-z0-9][A-Za-z0-9._/-]*',
}


def param(name, default=None):
    value = os.environ.get(name, default)
    if value is None or not re.fullmatch(PARAMS[name], value):
        sys.exit(f'::error::quality-report : {name} absent ou invalide')
    return value


def main():
    repo, tag, sha = param('REPO'), param('TAG'), param('SHA')
    branch = param('SONAR_BRANCH', 'main')
    key, m = sonar(repo, branch)
    score = scorecard(repo)
    state = checks(repo, sha)
    cov = ci_coverage(repo, sha)
    gate = {'OK': 'réussie', 'ERROR': 'échouée'}.get(m.get('alert_status') or '', NA)

    out = [f'# Rapport qualité de {tag}', '',
           f'Dépôt `{repo}`, commit `{sha[:12]}`. Généré par le workflow commun `quality-report.yml` de '
           '[glpi-plugin-security](https://github.com/parime/glpi-plugin-security).', '',
           '| Indicateur | Valeur |', '|---|---|']
    if cov:
        out.append(f'| Couverture des lignes (CI, tous tests, pcov) | {cov["coverage"]:.2f} % '
                   f'({cov["covered"]}/{cov["lines"]} lignes) |')
    out += [
        f'| Couverture SonarQube Cloud (branche {branch}) | '
        f'{m["coverage"] + " %" if m.get("coverage") else NA} |',
        f'| Barrière qualité SonarQube Cloud | {gate} |',
        f'| Sécurité / fiabilité / maintenabilité | {rating(m.get("security_rating"))} / '
        f'{rating(m.get("reliability_rating"))} / {rating(m.get("sqale_rating"))} |',
        f'| Vulnérabilités / bogues / points à revoir (hotspots) | {m.get("vulnerabilities", NA)} / '
        f'{m.get("bugs", NA)} / {m.get("security_hotspots", NA)} |',
        f'| Code dupliqué | {m["duplicated_lines_density"] + " %" if m.get("duplicated_lines_density") else NA} |',
        f'| Lignes de code | {m.get("ncloc", NA)} |',
        f'| Niveau PHPStan | {phpstan_level()} |',
        f'| Méthodes de test (tests/) | {count_tests()} |',
        f'| OpenSSF Scorecard | {str(score) + " / 10" if score is not None else NA} |',
    ]
    if state is None:
        out.append(f'| Contrôles de la CI sur ce commit | {NA} |')
    else:
        out.append(f'| Contrôles de la CI sur ce commit | {len(state["success"])} réussis, '
                   f'{len(state["failure"])} en échec, {len(state["pending"])} en cours |')
    out += ['', f'Détails : [SonarQube Cloud](https://sonarcloud.io/summary/overall?id={key}&branch={branch}), '
            f'[OpenSSF Scorecard](https://scorecard.dev/viewer/?uri=github.com/{repo}), '
            f'[contrôles du commit](https://github.com/{repo}/commit/{sha}).']
    if state and state['failure']:
        out += ['', '**Contrôles en échec :** ' + ', '.join(sorted(set(state['failure'])))]
    if state and state['pending']:
        out += ['', 'Contrôles encore en cours à la publication : ' + ', '.join(sorted(set(state['pending'])))]
    print('\n'.join(out))
    return 0


if __name__ == '__main__':
    sys.exit(main())
