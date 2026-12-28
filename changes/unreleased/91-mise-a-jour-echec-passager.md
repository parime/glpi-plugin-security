### Corrigé

- Test de mise à jour : le dossier du plugin est remplacé par renommage, sans moment où il manque. La
  tâche cron de GLPI pouvait passer pendant l'effacement de l'ancien dossier et journaliser « Unable to
  load plugin information », ce qui rendait rouge une PR sans défaut (deux PR de GRC le 28/12/2026).
