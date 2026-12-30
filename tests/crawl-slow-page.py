#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-3.0-or-later
"""Page lente du parcours : seconde demande avant l'échec, sans GLPI ni navigateur."""
import importlib.util
import sys
import time
from pathlib import Path

SCRIPT = Path(__file__).resolve().parent.parent / 'checks' / 'crawl-pages.py'
spec = importlib.util.spec_from_file_location('crawl_pages', SCRIPT)
crawl = importlib.util.module_from_spec(spec)
spec.loader.exec_module(crawl)


class Fake:
    """Seulement ce que confirmed_ms() lit du parcours."""
    base = 'http://glpi'
    max_ms = 200

    def page_id(self, name):
        return name


calls = []


def answer(delay, fail=False):
    def get(pg, url, **kwargs):
        calls.append(url)
        time.sleep(delay)
        if fail:
            raise RuntimeError('réseau')
    return get


# Nom, première mesure, délai de la seconde, échec de la seconde, demandes attendues, verdict lent attendu.
CASES = [
    ('page rapide, jamais redemandée', 50, 0, False, 0, False),
    ('pause passagère', 3641, 0, False, 1, False),
    ('page toujours lente', 900, 0.4, False, 1, True),
    ('seconde demande impossible', 900, 0, True, 1, True),
]
errors = 0
for label, first, delay, fail, expected, slow in CASES:
    calls.clear()
    crawl.req_get = answer(delay, fail)
    ms = crawl.Crawler.confirmed_ms(Fake(), None, 'front/x.php', first)
    good = len(calls) == expected and (ms > Fake.max_ms) == slow
    errors += not good
    print('%s %s : %d ms, %d demande(s)' % ('ok   ' if good else 'ÉCHEC', label, ms, len(calls)))
sys.exit(1 if errors else 0)
