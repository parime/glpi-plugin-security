#!/usr/bin/env python3
# Badges du README (charte de glpi-plugin-template, section 10, issue #62) : même jeu, même ordre,
# sur la ligne qui suit le titre, dans tous les dépôts de parime. Avertissements seulement : le
# contrôle ne fait jamais échouer le job (main ne renvoie rien : code de sortie 0), il annote les écarts.
#
# Ordre : licence, PHP minimal, GLPI (plugins), CI, version, téléchargements, puis SonarQube Cloud
# (barrière qualité, couverture, sécurité, fiabilité, maintenabilité).
# Obligatoires : licence, CI et les cinq badges SonarQube Cloud ; PHP et GLPI pour un plugin
# (setup.php présent). Version et téléchargements : facultatifs, mais à leur place. Badges
# retirés du jeu (UNWANTED, ex. Weblate, qui s'affiche cassé) : avertissement s'ils reviennent.
#
# Usage : check-readme-badges.py <dossier du dépôt>
import os
import re
import sys

ORDER = ['licence', 'php', 'glpi', 'ci', 'version', 'downloads',
         'quality-gate', 'coverage', 'security', 'reliability', 'maintainability']
LABELS = {
    'licence': 'licence', 'php': 'PHP minimal', 'glpi': 'versions GLPI', 'ci': 'CI',
    'version': 'dernière version', 'downloads': 'téléchargements',
    'quality-gate': 'barrière qualité SonarQube Cloud', 'coverage': 'couverture SonarQube Cloud',
    'security': 'sécurité SonarQube Cloud', 'reliability': 'fiabilité SonarQube Cloud',
    'maintainability': 'maintenabilité SonarQube Cloud',
}
PATTERNS = [
    ('licence', r'img\.shields\.io/badge/licen[cs]e'),
    ('php', r'img\.shields\.io/badge/PHP'),
    ('glpi', r'img\.shields\.io/badge/GLPI'),
    ('ci', r'(img\.shields\.io/github/actions/workflow/status/|/actions/workflows/[^)]*/badge\.svg)'),
    ('version', r'img\.shields\.io/github/v/release/'),
    ('downloads', r'img\.shields\.io/github/downloads/'),
    ('quality-gate', r'metric=alert_status|sonar/quality_gate'),
    ('coverage', r'metric=coverage|sonar/coverage'),
    ('security', r'metric=security_rating'),
    ('reliability', r'metric=reliability_rating'),
    ('maintainability', r'metric=sqale_rating'),
]
# Badges retirés du jeu commun : signalés où qu'ils soient dans le README (ligne des badges ou
# plus bas), pour qu'ils ne reviennent pas.
UNWANTED = [
    ('traduction Weblate', r'hosted\.weblate\.org/widget/',
     'retiré du jeu commun (s\'affiche cassé), garder un simple lien texte vers Weblate'),
]
BADGE = re.compile(r'\[!\[[^\]]*\]\(([^)\s]+)\)\]\([^)]*\)')


def warn(msg):
    print(f'::warning file=README.md::badges du README : {msg}')


def main():
    # Dossier contrôlé : celui du dépôt ou un de ses sous-dossiers (fixtures), jamais au-dessus.
    base = os.path.realpath(os.getcwd())
    root = os.path.realpath(sys.argv[1] if len(sys.argv) > 1 else '.')
    if root != base and not root.startswith(base + os.sep):
        warn(f'dossier hors du dépôt refusé : {root}')
        return
    path = os.path.realpath(os.path.join(root, 'README.md'))
    if not path.startswith(base + os.sep):
        warn(f'fichier hors du dépôt refusé : {path}')
        return
    if not os.path.isfile(path):
        warn('README.md absent')
        return
    lines = open(path, encoding='utf-8').read().split('\n')
    title = next((i for i, l in enumerate(lines) if l.startswith('# ')), None)
    if title is None:
        warn('pas de titre « # » dans README.md')
        return
    # Ligne de badges : première ligne non vide après le titre.
    badge_line = next((l for l in lines[title + 1:] if l.strip()), '')
    unwanted = False
    for label, pattern, advice in UNWANTED:
        if any(re.search(pattern, url) for url in BADGE.findall('\n'.join(lines))):
            warn(f'badge {label} : {advice}')
            unwanted = True
    found = []
    for url in BADGE.findall(badge_line):
        if any(re.search(p, url) for _, p, _ in UNWANTED):
            continue
        kind = next((k for k, p in PATTERNS if re.search(p, url)), None)
        if kind is None:
            warn(f'badge hors du jeu commun : {url}')
        elif kind in found:
            warn(f'badge en double : {LABELS[kind]}')
        else:
            found.append(kind)
    required = ['licence', 'ci', 'quality-gate', 'coverage', 'security', 'reliability', 'maintainability']
    if os.path.isfile(os.path.join(root, 'setup.php')):
        required[1:1] = ['php', 'glpi']
    missing = [LABELS[k] for k in required if k not in found]
    if missing:
        warn('absents de la ligne qui suit le titre : ' + ', '.join(missing))
    ranks = [ORDER.index(k) for k in found]
    if ranks != sorted(ranks):
        expected = ', '.join(LABELS[k] for k in sorted(found, key=ORDER.index))
        warn(f'ordre attendu : {expected}')
    if not unwanted and not missing and ranks == sorted(ranks):
        print('Badges du README conformes au jeu commun.')


if __name__ == '__main__':
    main()
