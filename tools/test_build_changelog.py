#!/usr/bin/env python3
"""Tests de tools/build_changelog.py : python3 -m unittest discover -s tools -p 'test_*.py'."""
import os
import shutil
import subprocess
import sys
import tempfile
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))
SCRIPT = os.path.join(HERE, 'build_changelog.py')

LOG_EN = """# Changelog

Intro.

## [Unreleased]

### Added

- Already written under Unreleased.

## [1.0.0] - 2026-01-01

### Fixed

- Old fix.
"""

LOG_FR = """# Changelog

## [Unreleased]

### Ajouté

- Entrée existante.

## [1.0.0] - 2026-01-01

### Corrigé
- Ancien correctif.
"""

LOG_V = """# Journal des versions

Intro.

## v1.16.1

### Corrigé
- Ancien correctif.
"""


class BuildChangelogTest(unittest.TestCase):
    def setUp(self):
        self.root = tempfile.mkdtemp()
        self.frag = os.path.join(self.root, 'changes', 'unreleased')
        os.makedirs(self.frag)
        with open(os.path.join(self.frag, 'README.md'), 'w', encoding='utf-8') as fh:
            fh.write('# Not a fragment\n')

    def tearDown(self):
        shutil.rmtree(self.root)

    def write(self, name, text, where=None):
        with open(os.path.join(where or self.frag, name), 'w', encoding='utf-8', newline='\n') as fh:
            fh.write(text)

    def log(self, text=None):
        path = os.path.join(self.root, 'CHANGELOG.md')
        if text is not None:
            self.write('CHANGELOG.md', text, self.root)
        with open(path, encoding='utf-8') as fh:
            return fh.read()

    def run_tool(self, *args):
        proc = subprocess.run([sys.executable, '-X', 'utf8', SCRIPT, '--root', self.root] + list(args),
                              capture_output=True, text=True, encoding='utf-8')
        return proc.returncode, proc.stdout

    def remaining(self):
        return sorted(f for f in os.listdir(self.frag) if f != 'README.md')

    def test_release_without_fragment_keeps_old_behaviour(self):
        self.log(LOG_EN)
        code, _ = self.run_tool('--release', '1.1.0', '2026-02-02')
        self.assertEqual(0, code)
        self.assertEqual(LOG_EN.replace('## [Unreleased]\n', '## [Unreleased]\n\n## [1.1.0] - 2026-02-02\n', 1),
                         self.log())

    def test_existing_version_without_fragment_changes_nothing(self):
        self.log(LOG_EN)
        code, out = self.run_tool('--release', '1.0.0', '2026-02-02')
        self.assertEqual(0, code)
        self.assertIn('rien à faire', out)
        self.assertEqual(LOG_EN, self.log())

    def test_fragments_are_merged_by_section_in_issue_order(self):
        self.log(LOG_EN)
        self.write('10-second.md', '### Added\n\n- Second (#10).\n')
        self.write('9-first.md', '### Fixed\n\n- First fix (#9).\n\n### Added\n\n- First (#9).\n')
        code, _ = self.run_tool('--release', '1.1.0', '2026-02-02')
        self.assertEqual(0, code)
        expected = """# Changelog

Intro.

## [Unreleased]

## [1.1.0] - 2026-02-02

### Added

- Already written under Unreleased.

- First (#9).

- Second (#10).

### Fixed

- First fix (#9).

## [1.0.0] - 2026-01-01

### Fixed

- Old fix.
"""
        self.assertEqual(expected, self.log())
        self.assertEqual([], self.remaining())
        self.assertTrue(os.path.exists(os.path.join(self.frag, 'README.md')))

    def test_english_and_french_names_are_the_same_section(self):
        self.log(LOG_FR)
        self.write('3-a.md', '### Added\n\n- Ajout A.\n')
        self.write('4-b.md', '### Fixed\n\n- Correctif B.\n')
        self.assertEqual(0, self.run_tool('--release', '1.1.0', '2026-02-02')[0])
        log = self.log()
        self.assertIn('### Ajouté\n\n- Entrée existante.\n\n- Ajout A.\n', log)
        # Nouvelle rubrique dans la langue du journal.
        self.assertIn('### Corrigé\n\n- Correctif B.\n\n## [1.0.0]', log)
        self.assertNotIn('### Added', log)

    def test_journal_without_unreleased_and_v_titles(self):
        self.log(LOG_V)
        self.write('87-x.md', '### Ajouté\n- Nouveau contrôle.\n')
        self.assertEqual(0, self.run_tool('--release', 'v1.17.0')[0])
        self.assertEqual(LOG_V.replace('## v1.16.1', '## v1.17.0\n\n### Ajouté\n- Nouveau contrôle.\n\n## v1.16.1'),
                         self.log())

    def test_non_publie_heading_is_the_unreleased_section(self):
        self.log(LOG_V.replace('## v1.16.1', '## [Non publié]\n\n### Corrigé\n- Déjà écrit.\n\n## v1.16.1'))
        self.write('88-y.md', '### Fixed\n- Autre correctif.\n')
        self.assertEqual(0, self.run_tool('--release', '1.17.0')[0])
        self.assertIn('## [Non publié]\n\n## v1.17.0\n\n### Corrigé\n- Déjà écrit.\n\n- Autre correctif.\n\n## v1.16.1',
                      self.log())

    def test_fragments_added_to_an_existing_version_section(self):
        self.log(LOG_EN.replace('## [Unreleased]\n', '## [Unreleased]\n\n## [1.1.0] - 2026-02-02\n\n'
                                '- Published in the catalogue.\n', 1))
        self.write('12-late.md', '### Fixed\n\n- Late fix.\n')
        self.assertEqual(0, self.run_tool('--release', '1.1.0', '2026-02-03')[0])
        log = self.log()
        self.assertIn('## [1.1.0] - 2026-02-02\n\n- Published in the catalogue.\n', log)
        self.assertIn('- Late fix.\n\n## [1.0.0] - 2026-01-01\n\n### Fixed\n\n- Old fix.\n', log)
        self.assertEqual(1, log.count('## [1.1.0]'))
        self.assertEqual([], self.remaining())

    def test_invalid_fragments_are_refused_and_nothing_is_written(self):
        self.log(LOG_EN)
        self.write('Bad_Name.md', '### Added\n\n- x\n')
        self.write('5-unknown.md', '### Bonus\n\n- x\n')
        self.write('6-text.md', 'Text first\n\n### Added\n\n- x\n')
        self.write('7-title.md', '## [2.0.0]\n\n### Added\n\n- x\n')
        self.write('8-empty.md', '### Added\n\n')
        code, out = self.run_tool('--release', '1.1.0', '2026-02-02')
        self.assertEqual(1, code)
        for name in ('Bad_Name.md', '5-unknown.md', '6-text.md', '7-title.md', '8-empty.md'):
            self.assertIn(name, out)
        self.assertEqual(LOG_EN, self.log())
        self.assertEqual(5, len(self.remaining()))
        self.assertEqual(1, self.run_tool('--check')[0])

    def test_check_and_stdout_write_nothing(self):
        self.log(LOG_EN)
        self.write('2-a.md', '### Security\n\n- Hardened.\n')
        code, out = self.run_tool('--check')
        self.assertEqual(0, code)
        self.assertIn('1 fragment(s)', out)
        code, out = self.run_tool('--stdout')
        self.assertEqual(0, code)
        self.assertIn('### Security\n\n- Hardened.', out)
        self.assertEqual(LOG_EN, self.log())
        self.assertEqual(['2-a.md'], self.remaining())

    def test_crlf_fragment_is_normalised(self):
        self.log(LOG_EN)
        with open(os.path.join(self.frag, '1-crlf.md'), 'wb') as fh:
            fh.write(b'### Fixed\r\n\r\n- Windows.\r\n')
        self.assertEqual(0, self.run_tool('--release', '1.1.0', '2026-02-02')[0])
        with open(os.path.join(self.root, 'CHANGELOG.md'), 'rb') as fh:
            self.assertNotIn(b'\r', fh.read())


if __name__ == '__main__':
    unittest.main()
