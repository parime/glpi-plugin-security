### Ajouté
- Entrées de CHANGELOG en fragments, commun à tous les plugins : une PR ajoute
  `changes/unreleased/<issue>-<sujet>.md` au lieu de modifier `CHANGELOG.md` (deux PR ouvertes en
  même temps ne se conflictent plus). Script d'assemblage commun `tools/build_changelog.py` (modèle
  dans glpi-plugin-template, avec ses tests) : rubriques anglaises ou françaises fusionnées, ordre
  par numéro, section de version créée ou complétée à la publication. Nouveau contrôle
  `checks/check-changelog-entry.sh` (job `changelog`, entrée `changelog-mode`, `warning` par
  défaut) : un fragment ou une modification de `CHANGELOG.md` (transition), format vérifié ;
  exemptions de la CI officielle GLPI (PR de traductions ou de CI seulement, robots).
