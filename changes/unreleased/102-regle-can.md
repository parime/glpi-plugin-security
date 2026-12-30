### Ajouté
- Règle Semgrep `glpi-item-right-without-can`, en avertissement non bloquant : préférer `can($id, droit)`, qui
  applique aussi le droit du profil, à un appel direct de `canViewItem()` ou `canUpdateItem()`.
