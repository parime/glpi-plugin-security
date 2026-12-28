#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-3.0-or-later
"""Barre d'onglets qui défile (issue #97) : mesure de crawl-pages.py sur des pages simples, sans GLPI,
puis verdict (avertissement jamais bloquant, tranches réunies, exception justifiée)."""
import contextlib
import importlib.util
import io
import json
import os
import sys
import tempfile
from pathlib import Path

SCRIPT = Path(__file__).resolve().parent.parent / 'checks' / 'crawl-pages.py'
spec = importlib.util.spec_from_file_location('crawl_pages', SCRIPT)
crawl = importlib.util.module_from_spec(spec)
spec.loader.exec_module(crawl)

STYLE = '''<style>body{margin:0;font:14px sans-serif} ul{display:flex;list-style:none;margin:0;padding:0}
li{flex:none} a{display:block;width:150px;height:30px} .scroll{overflow-x:auto}</style>'''


def bar(count, attrs='', link=''):
    tabs = ''.join('<li><a class="nav-link" role="tab" href="#%d" %s>Onglet %d</a></li>' % (i, link, i)
                   for i in range(count))
    return '<ul class="nav-tabs" role="tablist" %s>%s</ul>' % (attrs, tabs)


# Nom, contenu de la page (main#page large de 1000 px), largeur de la fenêtre, onglets hors de vue.
CASES = [
    ('barre qui tient', bar(6), 1280, [0]),
    ('barre qui défile', bar(7, 'style="overflow-x:auto"'), 1280, [1]),
    ('barre qui déborde sans défiler', bar(7), 1280, [1]),
    ('conteneur qui défile', '<div class="scroll">' + bar(7, 'style="width:max-content"') + '</div>', 1280, [1]),
    ('barre déjà défilée jusqu\'au bout', bar(7, 'id="end" style="overflow-x:auto"')
     + '<script>document.getElementById("end").scrollLeft = 9999</script>', 1280, [1]),
    ('écart d\'arrondi', bar(6, 'style="overflow-x:auto;width:898.5px"'), 1280, [0]),
    ('texte masqué qui élargit la barre', bar(6, 'style="overflow-x:auto;position:relative"').replace(
        '</ul>', '<li style="position:absolute;left:1200px;width:1px;height:1px;overflow:hidden">x</li></ul>'), 1280, [0]),
    ('barre masquée', '<div style="display:none">' + bar(7, 'style="overflow-x:auto"') + '</div>', 1280, []),
    ('barre repliée', '<div style="height:0;overflow:hidden">' + bar(7) + '</div>', 1280, [0]),
    ('onglets d\'une fiche de GLPI', bar(7, 'style="overflow-x:auto"', 'data-glpi-ajax-content="x"'), 1280, []),
    ('onglets verticaux', bar(7, 'style="flex-direction:column;width:200px;overflow-x:auto"'), 1280, [0]),
    ('fenêtre plus étroite que prévu', bar(7, 'style="overflow-x:auto"'), 900, [0]),
]


def measure():
    from playwright.sync_api import sync_playwright
    failed = 0
    with sync_playwright() as p:
        # PLAYWRIGHT_CHANNEL=chrome : navigateur du poste, pour un lancement local sans image.
        browser = p.chromium.launch(channel=os.environ.get('PLAYWRIGHT_CHANNEL') or None)
        for name, body, width, expected in CASES:
            pg = browser.new_page(viewport={'width': width, 'height': 800})
            pg.set_content('<!DOCTYPE html>%s<main id="page" style="width:1000px">%s</main>' % (STYLE, body))
            bars = pg.evaluate(crawl.TAB_BARS_JS, {'width': crawl.TABS_WIDTH, 'tolerance': crawl.TABS_TOLERANCE})
            got = [b['hidden'] for b in bars]
            print('%s %s : %s' % ('ok   ' if got == expected else 'ÉCHEC', name, got))
            failed += got != expected
            pg.close()
        browser.close()
    return failed


def run(*argv):
    out = io.StringIO()
    sys.argv = ['crawl-pages.py', *argv]
    with contextlib.redirect_stdout(out):
        code = crawl.main()
    return code, out.getvalue()


def check(name, ok, out):
    print('%s %s' % ('ok   ' if ok else 'ÉCHEC', name))
    if not ok:
        print(out)
    return not ok


def verdict():
    scroll = ['onglets-defilement', 'front/x.php', 'barre']
    rows = ['onglets-lignes', 'front/y.php', 'barre']

    def write(path, k, bad):
        account = {'login': 'glpi', 'bad': bad, 'timings': [], 'menu': [], 'outlinks': {}, 'light': {},
                   'screens': [], 'done': [], 'visited': []}
        Path(path).write_text(json.dumps({'shard': [k, 2], 'prefix': 'plugins/x/', 'accounts': [account]}),
                              encoding='utf-8')

    failed = 0
    back = os.getcwd()
    with tempfile.TemporaryDirectory() as work:
        os.chdir(work)  # crawl-pages.py ne lit que dans son dossier courant
        try:
            write('1.json', 1, [])
            write('2.json', 2, [scroll])
            write('3.json', 2, [scroll, rows])
            Path('exceptions').write_text('crawl onglets-defilement front/x.php : barre large voulue\n',
                                          encoding='utf-8')
            line = '::warning::crawl onglets-defilement front/x.php'
            code, out = run('--merge', '1.json', '2.json', '--shards', '2')
            failed += check('tranches réunies : avertissement, le job passe', code == 0 and line in out
                            and 'anomalies=0' in out, out)
            code, out = run('--merge', '1.json', '3.json', '--shards', '2')
            failed += check('les autres anomalies bloquent toujours', code == 1 and line in out
                            and '::error::crawl onglets-lignes' in out and 'anomalies=1' in out, out)
            code, out = run('--merge', '1.json', '2.json', '--shards', '2', '--exceptions', 'exceptions')
            failed += check('exception justifiée : plus d\'avertissement', code == 0 and '::warning::' not in out
                            and 'exception crawl onglets-defilement' in out, out)
        finally:
            os.chdir(back)
    return failed


if __name__ == '__main__':
    failures = measure() + verdict()
    print('RESULT tab-scroll échecs=%d' % failures)
    sys.exit(1 if failures else 0)
