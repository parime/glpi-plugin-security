# Entrées de CHANGELOG à publier

Une PR ajoute son entrée de CHANGELOG ici, dans un **nouveau fichier** `<issue>-<sujet>.md`
(exemple : `123-certificats-fournisseurs.md`), au lieu de modifier `CHANGELOG.md` : deux PR ouvertes
en même temps ne se conflictent plus.

```markdown
### Ajouté

- **Certificats des fournisseurs** (#123). Ce que voit l'utilisateur...
```

- Nom : numéro de l'issue (ou de la PR), un tiret, des mots en minuscules sans accent séparés par
  des tirets, `.md`.
- Rubriques : `Added`, `Changed`, `Deprecated`, `Removed`, `Fixed`, `Security`, `Documentation`,
  `Tests`, ou leurs noms français (`Ajouté`, `Modifié`, `Obsolète`, `Supprimé`, `Corrigé`,
  `Sécurité`) : les deux noms désignent la même rubrique, écrite dans la langue de `CHANGELOG.md`.
  Plusieurs rubriques dans un même fichier si besoin. Pas de titre `#` ni `##`, pas de texte avant
  la première rubrique. Texte au format des entrées de `CHANGELOG.md` (même langue, même style).
- Relire le résultat : `python3 tools/build_changelog.py --stdout`. Vérifier le format :
  `python3 tools/build_changelog.py --check` (la CI le fait aussi).
- Pour corriger une entrée pas encore publiée : modifier son fragment.
- À la publication, `python3 tools/build_changelog.py --release <version> [AAAA-MM-JJ]` (appelé par
  les outils de publication) range les fragments sous la nouvelle version, rubrique par rubrique,
  dans l'ordre des numéros, puis les supprime. Sans fragment, seul le titre de version est ajouté.
