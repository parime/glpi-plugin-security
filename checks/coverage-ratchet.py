#!/usr/bin/env python3
# Cliquet de couverture des tests (issue #62) : couverture globale des lignes du plugin, tous tests
# confondus (unitaires et intégration, rapports clover de pcov), comparée au seuil du dépôt.
#
# - Les rapports sont fusionnés ligne par ligne : une ligne est couverte si un rapport au moins la
#   couvre (tests unitaires, tests d'intégration sous GLPI 11 et 12...). Seules les lignes
#   exécutables (type « stmt » de PHPUnit) comptent ; vendor/ et tests/ sont écartés.
# - Seuil : fichier du dépôt (par défaut .github/coverage-baseline.txt), un nombre en %, lignes « # »
#   ignorées. Échec seulement si la couverture mesurée passe sous « seuil - tolérance » (0,5 point
#   par défaut) : les petites variations d'une exécution à l'autre ne rendent pas la CI rouge.
# - Le seuil ne fait que monter : sur une PR, un seuil plus bas que celui de la branche visée
#   (--previous-baseline) est refusé. Quand la couverture dépasse le seuil d'un point, un avis
#   propose de le relever.
# - Sans fichier de seuil, ou avec des rapports incomplets (--incomplete : tests en échec, rapports
#   d'intégration absents), le contrôle informe sans jamais échouer.
#
# Le résumé (couverture, fichiers les moins couverts) va dans $GITHUB_STEP_SUMMARY s'il existe, et
# la valeur mesurée dans --output-json (pour le rapport qualité des versions).
#
# Usage : coverage-ratchet.py [--root .] [--baseline .github/coverage-baseline.txt]
#           [--previous-baseline FICHIER] [--tolerance 0.5] [--incomplete] [--output-json F]
#           rapport-clover.xml...
import argparse
import json
import math
import os
import sys
import xml.etree.ElementTree as ET

EXCLUDED_DIRS = ('vendor/', 'tests/', '.glpi-plugin-security/', 'node_modules/')


def note(level, msg, file=None):
    where = f' file={file}' if file else ''
    print(f'::{level}{where} title=Cliquet de couverture::{msg}')


def confined(path):
    """Chemin réel d'un fichier du dossier de travail (dépôt), ou None s'il en sort.

    Seuils, rapports et résultat restent dans le dossier courant (le dépôt dans la CI) : un chemin qui
    en sort (.., lien symbolique, chemin absolu ailleurs) est refusé (SonarQube Cloud
    pythonsecurity:S8707).
    """
    base = os.path.realpath(os.getcwd())
    full = os.path.realpath(path)
    if full.startswith(base + os.sep):
        return full
    note('warning', f'fichier hors du dossier de travail ignoré : {path}')
    return None


def read_baseline(path):
    """Seuil lu dans le fichier : le premier nombre hors commentaires, ou None."""
    full = confined(path) if path else None
    if not full or not os.path.isfile(full):
        return None
    with open(full, encoding='utf-8') as fh:
        for line in fh:
            line = line.strip()
            if not line or line.startswith('#'):
                continue
            try:
                return float(line.replace(',', '.').rstrip('%').strip())
            except ValueError:
                note('error', f'seuil illisible : « {line} » (un nombre attendu, par exemple 91.4)', path)
                return float('nan')
    return None


def relative(name, root):
    name = os.path.normpath(name)
    if os.path.isabs(name):
        try:
            rel = os.path.relpath(name, root)
        except ValueError:
            return None
    else:
        rel = name
    rel = rel.replace(os.sep, '/')
    if rel.startswith('../') or rel == '..':
        return None
    if any(rel.startswith(d) for d in EXCLUDED_DIRS):
        return None
    return rel


def merge(reports, root):
    """{fichier relatif: {ligne: couverte}} fusionné sur tous les rapports lisibles."""
    files = {}
    read = 0
    for report in reports:
        full = confined(report)
        if full is None:
            continue
        try:
            tree = ET.parse(full)
        except (ET.ParseError, OSError) as exc:
            note('warning', f'rapport clover illisible ignoré ({report}) : {exc}')
            continue
        read += 1
        for fnode in tree.iter('file'):
            rel = relative(fnode.get('name') or fnode.get('path') or '', root)
            if rel is None:
                continue
            lines = files.setdefault(rel, {})
            for lnode in fnode.iter('line'):
                if lnode.get('type') != 'stmt':
                    continue
                try:
                    num = int(lnode.get('num', '0'))
                    count = int(lnode.get('count', '0'))
                except ValueError:
                    continue
                lines[num] = lines.get(num, False) or count > 0
    return files, read


def main():
    parser = argparse.ArgumentParser(description='Cliquet de couverture des tests (clover).')
    parser.add_argument('reports', nargs='*')
    parser.add_argument('--root', default='.')
    parser.add_argument('--baseline', default='.github/coverage-baseline.txt')
    parser.add_argument('--previous-baseline', default='')
    parser.add_argument('--tolerance', type=float, default=0.5)
    parser.add_argument('--incomplete', action='store_true')
    parser.add_argument('--output-json', default='')
    parser.add_argument('--top', type=int, default=10)
    args = parser.parse_args()

    root = os.path.realpath(args.root)
    files, read = merge(args.reports, root)
    total = sum(len(lines) for lines in files.values())
    covered = sum(sum(1 for c in lines.values() if c) for lines in files.values())
    summary = ['## Couverture des tests', '']
    status = 0

    if read == 0 or total == 0:
        note('warning', 'aucun rapport clover exploitable : couverture non mesurée, cliquet non appliqué.')
        summary.append('Aucun rapport de couverture exploitable : cliquet non appliqué.')
        write_summary(summary)
        return 0

    pct = round(100.0 * covered / total, 2)
    print(f'Couverture des lignes : {pct:.2f} % ({covered}/{total} lignes, {len(files)} fichiers,'
          f' {read} rapport(s)).')
    summary.append(f'**{pct:.2f} %** des lignes exécutables couvertes ({covered}/{total}, '
                   f'{len(files)} fichiers, {read} rapport(s) fusionné(s)).')
    output = confined(args.output_json) if args.output_json else None
    if output:
        with open(output, 'w', encoding='utf-8') as fh:
            json.dump({'coverage': pct, 'covered': covered, 'lines': total, 'files': len(files),
                       'reports': read, 'complete': not args.incomplete}, fh)

    baseline = read_baseline(args.baseline)
    previous = read_baseline(args.previous_baseline) if args.previous_baseline else None
    summary.append('')
    if baseline is not None and math.isnan(baseline):  # seuil illisible
        status = 1
    elif baseline is None:
        note('notice', f'pas de seuil ({args.baseline}) : couverture mesurée {pct:.2f} %. Créer ce fichier'
             f' avec la valeur {floor1(pct)} pour activer le cliquet.')
        summary.append(f'Pas de seuil (`{args.baseline}`) : cliquet non appliqué. Valeur à y inscrire : '
                       f'`{floor1(pct)}`.')
    else:
        floor = baseline - args.tolerance
        summary.append(f'Seuil : {baseline:.2f} % (tolérance {args.tolerance:.2f} point).')
        if previous is not None and not math.isnan(previous) and baseline < previous:
            note('error', f'le seuil de couverture ne fait que monter : {baseline:.2f} % ici, '
                 f'{previous:.2f} % sur la branche visée.', args.baseline)
            summary.append(f'Seuil abaissé ({previous:.2f} % sur la branche visée) : refusé.')
            status = 1
        if pct < floor:
            if args.incomplete:
                note('warning', f'couverture {pct:.2f} % sous le seuil {baseline:.2f} %, mais les rapports'
                     ' sont incomplets (tests en échec ou rapports absents) : cliquet non appliqué.')
                summary.append('Rapports incomplets : baisse signalée sans échec.')
            else:
                note('error', f'couverture en baisse : {pct:.2f} % pour un seuil de {baseline:.2f} %'
                     f' (tolérance {args.tolerance:.2f} point). Ajouter des tests pour le code nouveau'
                     ' ou modifié (fichiers les moins couverts dans le résumé de la CI).')
                summary.append(f'**Échec** : {pct:.2f} % < {floor:.2f} %.')
                status = 1
        elif pct >= baseline + 1.0:
            note('notice', f'couverture {pct:.2f} %, au-dessus du seuil {baseline:.2f} % : relever le seuil'
                 f' à {floor1(pct)} dans {args.baseline} (il ne fait que monter).')
            summary.append(f'Au-dessus du seuil : le relever à `{floor1(pct)}`.')
        else:
            summary.append('Cliquet respecté.')

    worst = sorted(((sum(1 for c in l.values() if not c), f, l) for f, l in files.items() if l),
                   key=lambda t: (-t[0], t[1]))
    worst = [w for w in worst if w[0] > 0][:args.top]
    if worst:
        summary += ['', '### Fichiers les moins couverts (lignes non couvertes)', '',
                    '| Fichier | Non couvertes | Couverture |', '|---|---:|---:|']
        for missed, name, lines in worst:
            summary.append(f'| `{name}` | {missed} | {100.0 * (len(lines) - missed) / len(lines):.1f} % |')
    write_summary(summary)
    return status


def floor1(value):
    """Valeur arrondie au dixième inférieur, pour un seuil atteignable."""
    return f'{int(value * 10) / 10:.1f}'


def write_summary(lines):
    path = os.environ.get('GITHUB_STEP_SUMMARY')
    text = '\n'.join(lines) + '\n'
    if path:
        with open(path, 'a', encoding='utf-8') as fh:
            fh.write(text)
    else:
        print(text)


if __name__ == '__main__':
    sys.exit(main())
