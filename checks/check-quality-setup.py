#!/usr/bin/env python3
# Indicateurs de qualité en place (charte de glpi-plugin-template, section 7, issue #62).
# Avertissements seulement : le contrôle ne fait jamais échouer le job, il annote les manques.
#
# Tous les dépôts :
#   - .github/workflows/scorecard.yml : OpenSSF Scorecard (ossf/scorecard-action épinglé par SHA,
#     publish_results: true pour le badge), copie de celui de glpi-plugin-security.
# Plugins (setup.php présent) :
#   - analyse SonarQube Cloud par le workflow commun sonar.yml (couverture des tests) ;
#   - seuil du cliquet de couverture (.github/coverage-baseline.txt), un nombre en % ;
#   - rapport qualité joint à chaque version : release.yml appelle le workflow commun
#     quality-report.yml.
#
# Usage : check-quality-setup.py <dossier du dépôt>
import os
import re
import sys

COMMON = 'parime/glpi-plugin-security/.github/workflows/'
BASELINE = '.github/coverage-baseline.txt'


def warn(msg, file=None):
    where = f' file={file}' if file else ''
    print(f'::warning{where}::indicateurs de qualité : {msg}')


def read(path):
    try:
        with open(path, encoding='utf-8') as fh:
            return fh.read()
    except (OSError, UnicodeDecodeError):
        return ''


def workflows(root):
    folder = os.path.join(root, '.github', 'workflows')
    if not os.path.isdir(folder):
        return {}
    return {name: read(os.path.join(folder, name)) for name in sorted(os.listdir(folder))
            if name.endswith(('.yml', '.yaml'))}


def main():
    base = os.path.realpath(os.getcwd())
    root = os.path.realpath(sys.argv[1] if len(sys.argv) > 1 else '.')
    if root != base and not root.startswith(base + os.sep):
        warn(f'dossier hors du dépôt refusé : {root}')
        return 0
    flows = workflows(root)
    problems = 0

    scorecard = flows.get('scorecard.yml', '')
    if not re.search(r'ossf/scorecard-action@[0-9a-f]{40}\b', scorecard):
        warn('OpenSSF Scorecard absent : copier .github/workflows/scorecard.yml de glpi-plugin-security'
             ' (ossf/scorecard-action épinglé par SHA)', '.github/workflows/scorecard.yml')
        problems += 1
    elif not re.search(r'^\s*publish_results:\s*true\b', scorecard, re.M):
        warn('OpenSSF Scorecard sans publish_results: true : pas de badge', '.github/workflows/scorecard.yml')
        problems += 1

    if os.path.isfile(os.path.join(root, 'setup.php')):
        if not any(COMMON + 'sonar.yml@' in text for text in flows.values()):
            warn('pas d\'appel au workflow commun sonar.yml : couverture des tests non mesurée')
            problems += 1
        baseline = read(os.path.join(root, BASELINE))
        values = [l.strip() for l in baseline.splitlines() if l.strip() and not l.strip().startswith('#')]
        if not values:
            warn(f'seuil du cliquet de couverture absent : créer {BASELINE} avec la couverture mesurée'
                 ' (valeur donnée par le job SonarQube Cloud, étape « Cliquet de couverture »)', BASELINE)
            problems += 1
        elif not re.fullmatch(r'\d{1,3}([.,]\d+)?', values[0]):
            warn(f'seuil du cliquet de couverture illisible : « {values[0]} »', BASELINE)
            problems += 1
        release = ''.join(text for name, text in flows.items() if name.startswith('release'))
        if release and COMMON + 'quality-report.yml@' not in release:
            warn('rapport qualité non joint aux versions : appeler le workflow commun quality-report.yml'
                 ' depuis release.yml', '.github/workflows/release.yml')
            problems += 1

    if problems == 0:
        print('Indicateurs de qualité en place (Scorecard, couverture, cliquet, rapport des versions).')
    return 0


if __name__ == '__main__':
    sys.exit(main())
