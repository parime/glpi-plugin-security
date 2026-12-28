#!/usr/bin/env python3
"""Entrées de CHANGELOG en fragments : changes/unreleased/<issue>-<sujet>.md.

Script commun à tous les plugins (modèle : parime/glpi-plugin-template, tools/build_changelog.py ;
chaque plugin en garde une copie identique). Une PR n'ajoute plus ses lignes sous « ## [Unreleased] »
(ou « ## [Non publié] ») de CHANGELOG.md, que toutes les branches modifient au même endroit
(conflit presque assuré entre deux PR ouvertes en même temps) : elle crée un fichier, par exemple
changes/unreleased/123-certificats-fournisseurs.md :

    ### Added

    - **Certificats des fournisseurs** (#123). Texte de l'entrée...

Un fragment peut contenir plusieurs rubriques. Rubriques reconnues, en anglais ou en français
(les deux noms désignent la même rubrique et sont fusionnés) : Added/Ajouté, Changed/Modifié,
Deprecated/Obsolète, Removed/Supprimé, Fixed/Corrigé, Security/Sécurité, Documentation, Tests.
Elles sont écrites dans la langue des rubriques déjà présentes dans CHANGELOG.md.

À la publication (release_bump.py des outils de coordination, ou à la main), « --release » range
les fragments dans la section datée de la nouvelle version : les lignes déjà écrites sous
[Unreleased] restent en tête et inchangées, puis chaque fragment va à la fin de sa rubrique (créée
au besoin, dans l'ordre ci-dessus), fragments triés par numéro d'issue puis par nom. Les fragments
intégrés sont ensuite supprimés. Si la section de la version existe déjà (montée de version faite
avant), les fragments y sont ajoutés de la même façon. Sans fragment, rien d'autre ne change que
le titre de version inséré (ancien comportement) ; « --release » d'une version déjà présente sans
fragment ne modifie rien.

Usage :
    python3 tools/build_changelog.py --check      vérifie les fragments (CI), n'écrit rien
    python3 tools/build_changelog.py --stdout     affiche la section à publier, n'écrit rien
    python3 tools/build_changelog.py --release <version> [AAAA-MM-JJ]   publication
    --root <dossier> : dépôt à traiter (par défaut : le dossier parent de tools/)
"""
import datetime
import os
import re
import sys

NL = '\n'
# Rubriques de Keep a Changelog (et « Documentation », « Tests », déjà utilisées), dans l'ordre
# d'ajout : (nom anglais, nom français).
SECTIONS = [
    ('Added', 'Ajouté'),
    ('Changed', 'Modifié'),
    ('Deprecated', 'Obsolète'),
    ('Removed', 'Supprimé'),
    ('Fixed', 'Corrigé'),
    ('Security', 'Sécurité'),
    ('Documentation', 'Documentation'),
    ('Tests', 'Tests'),
]
CANON = {}
for _k, (_en, _fr) in enumerate(SECTIONS):
    CANON[_en.lower()] = _k
    CANON[_fr.lower()] = _k
NAME = re.compile(r'^(\d+)-[a-z0-9]+(?:-[a-z0-9]+)*\.md$')
HEAD = re.compile(r'^## \[(?:Unreleased|Non publié)\][ \t]*$', re.M)
VERSION_HEAD = re.compile(r'^## ', re.M)
FRAG_DIR = 'changes/unreleased'


def read(path):
    with open(path, encoding='utf-8') as fh:
        return fh.read().replace('\r\n', NL)


def order(name):
    m = NAME.match(name)
    return (int(m.group(1)) if m else sys.maxsize, name)


def fragments(frag, errors):
    """Fragments valides : ({index de rubrique: [blocs]}, [fichiers])."""
    files = sorted((f for f in os.listdir(frag) if f.endswith('.md') and f != 'README.md'), key=order) \
        if os.path.isdir(frag) else []
    merged = {}
    for f in files:
        where = FRAG_DIR + '/' + f
        text = read(os.path.join(frag, f))
        if not NAME.match(f):
            errors.append('%s : nom attendu <issue>-<mots-en-minuscules>.md' % where)
        if re.search(r'^#{1,2} ', text, flags=re.M):
            errors.append('%s : titres « # » ou « ## » interdits (la version est ajoutée à la publication)' % where)
        parts = re.split(r'^### (.*)$', text, flags=re.M)
        if parts[0].strip():
            errors.append('%s : texte avant la première rubrique « ### Added » (ou Fixed...)' % where)
        if len(parts) == 1:
            errors.append('%s : aucune rubrique « ### Added » (ou Fixed...)' % where)
        for k in range(1, len(parts), 2):
            name, body = parts[k].strip(), parts[k + 1].strip(NL)
            if name.lower() not in CANON:
                errors.append('%s : rubrique « ### %s » inconnue (attendu : %s)'
                              % (where, name, ', '.join(en + '/' + fr if en != fr else en for en, fr in SECTIONS)))
            elif not body.strip():
                errors.append('%s : rubrique « ### %s » vide' % (where, name))
            else:
                merged.setdefault(CANON[name.lower()], []).append(body.rstrip())
    return merged, files


def style(log):
    """Langue des rubriques (0 anglais, 1 français) et séparateur après un titre de rubrique."""
    en = fr = tight = loose = 0
    for m in re.finditer(r'^### (.+?)[ \t]*\n(\n?)', log, flags=re.M):
        name = m.group(1).lower()
        if name in CANON:
            english, french = (n.lower() for n in SECTIONS[CANON[name]])
            if english != french:
                if name == french:
                    fr += 1
                else:
                    en += 1
            if m.group(2):
                loose += 1
            else:
                tight += 1
    return (1 if fr > en else 0), (NL if tight > loose else NL + NL)


def assemble(existing, extra, lang, sep):
    """Section existante + fragments. L'existant n'est ni réordonné ni reformaté : chaque bloc va à
    la fin de sa rubrique si elle existe (sous son nom anglais ou français), sinon dans une nouvelle
    rubrique ajoutée en fin de section, dans l'ordre de SECTIONS."""
    text = existing.strip(NL)
    for k in sorted(extra):
        en, fr = SECTIONS[k]
        add = (NL + NL).join(extra[k])
        names = '|'.join(re.escape(n) for n in {en, fr})
        m = re.search(r'^### (?:' + names + r')[ \t]*$', text, flags=re.M | re.I)
        if m:
            nxt = re.search(r'^#{2,3} ', text[m.end():], flags=re.M)
            cut = m.end() + nxt.start() if nxt else len(text)
            rest = text[cut:]
            text = text[:cut].rstrip(NL) + NL + NL + add + (NL + NL + rest if rest else '')
        else:
            text = (text + NL + NL if text else '') + '### ' + (fr if lang else en) + sep + add
    return text


def bounds(log):
    """(début du corps de la section à publier, fin, titre [Unreleased] présent)."""
    m = HEAD.search(log)
    if m:
        start = m.end() + 1 if log[m.end():m.end() + 1] == NL else m.end()
        nxt = VERSION_HEAD.search(log, start)
        return start, (nxt.start() if nxt else len(log)), True
    # Pas de section [Unreleased] (journal où chaque version est écrite directement) : la section
    # à publier est vide, juste avant le premier titre de version.
    nxt = VERSION_HEAD.search(log)
    pos = nxt.start() if nxt else len(log)
    return pos, pos, False


def title_for(log, version, date):
    """Titre de version au format du journal : « ## [1.2.0] - AAAA-MM-JJ » ou « ## v1.2.0 »."""
    for m in re.finditer(r'^## (.+)$', log, flags=re.M):
        line = m.group(1)
        if line.startswith('[Unreleased]') or line.startswith('[Non publié]'):
            continue
        if re.match(r'v\d', line):
            return '## v' + version.lstrip('v')
        break
    return '## [' + version.lstrip('v') + '] - ' + date


def existing_version(log, version):
    v = re.escape(version.lstrip('v'))
    m = re.search(r'^## (?:\[v?' + v + r'\]|v?' + v + r')(?=[ \t]|$).*$', log, flags=re.M)
    if not m:
        return None
    start = m.end() + 1
    nxt = VERSION_HEAD.search(log, start)
    return start, (nxt.start() if nxt else len(log))


def main(argv):
    sys.stdout.reconfigure(encoding='utf-8')
    root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    if '--root' in argv:
        root = argv[argv.index('--root') + 1]
    frag = os.path.join(root, *FRAG_DIR.split('/'))
    target = os.path.join(root, 'CHANGELOG.md')
    errors = []
    extra, files = fragments(frag, errors)
    if not os.path.exists(target):
        errors.append('CHANGELOG.md introuvable')
    if errors:
        for e in errors:
            print('::error::CHANGELOG : ' + e)
        return 1
    log = read(target)
    lang, sep = style(log)
    start, end, has_head = bounds(log)
    if '--check' in argv:
        print('CHANGELOG : %d fragment(s) valide(s) dans %s/' % (len(files), FRAG_DIR))
        return 0
    if '--stdout' in argv:
        body = assemble(log[start:end], extra, lang, sep)
        sys.stdout.write('## [Unreleased]' + NL + NL + body + NL)
        return 0
    if '--release' in argv:
        i = argv.index('--release')
        version = argv[i + 1]
        date = argv[i + 2] if len(argv) > i + 2 and re.match(r'^\d{4}-\d{2}-\d{2}$', argv[i + 2]) \
            else datetime.date.today().isoformat()
        known = existing_version(log, version)
        if known:
            # Montée de version déjà faite (section présente) : seuls les fragments y sont ajoutés.
            if not files:
                print('CHANGELOG : version %s déjà présente, aucun fragment, rien à faire' % version)
                return 0
            s, e = known
            body = assemble(log[s:e], extra, lang, sep)
            log = log[:s] + NL + body + NL + NL + log[e:].lstrip(NL)
        else:
            title = title_for(log, version, date) + NL
            if files:
                body = assemble(log[start:end], extra, lang, sep)
                section = title + NL + body + NL
                if has_head:
                    log = log[:start] + NL + section + NL + log[end:].lstrip(NL)
                else:
                    log = log[:start] + section + NL + log[end:]
            elif has_head:
                # Sans fragment : exactement l'ancien comportement (titre de version inséré).
                log = log[:start] + NL + title + log[start:]
            else:
                log = log[:start] + title + NL + log[start:]
        with open(target, 'w', encoding='utf-8', newline=NL) as fh:
            fh.write(log)
        for f in files:
            os.remove(os.path.join(frag, f))
        print('CHANGELOG : version %s, %d fragment(s) intégré(s)' % (version, len(files)))
        return 0
    print(__doc__)
    return 2


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
