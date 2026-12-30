# Journal des versions

Les versions antérieures à v1.11.0 sont décrites dans les
[publications GitHub](https://github.com/parime/glpi-plugin-security/releases) du dépôt.

## v1.20.0

### Ajouté
- Règle Semgrep `glpi-item-right-without-can`, en avertissement non bloquant : préférer `can($id, droit)` à un
  appel direct de `canViewItem()` ou `canUpdateItem()` (#102).

### Corrigé
- Parcours des pages : une page qui dépasse `--max-ms` est redemandée une fois, et la plus courte des deux
  mesures compte. Une pause passagère de la machine de CI ne fait plus échouer le contrôle ; une page toujours
  lente, si (`tests/crawl-slow-page.py`).

## v1.19.0

### Ajouté
- Parcours des pages : nouvelle anomalie `onglets-defilement`, une barre d'onglets qui défile à 1280 px de
  large et cache des onglets (#97). Avertissement seulement, quel que soit `tabs-mode` : aucun job n'échoue
  dans cette version. Exceptions justifiées et tranches prises en compte ; essai sans GLPI des cas limites
  (`tests/crawl-tab-scroll.py`).

### Corrigé
- Libellés traduits dans les tests : les traductions en attente (`locales/unreleased`) sont lues aussi (#99).
  L'écart est signalé sur la PR qui ajoute le texte, plus au moment de publier.

## v1.18.3

### Corrigé
- Version par défaut des règles et des scripts (`security-ref`) : la v1.18.2 chargeait encore ceux de
  la v1.18.1, sa correction de la règle Semgrep n'était donc pas appliquée. Utiliser la v1.18.3.
- Nouveau contrôle de la CI du dépôt (`tests/default-version.sh`) : la version par défaut des workflows
  et celle des exemples doivent être la dernière version du journal.

## v1.18.2

### Corrigé
- Règle Semgrep `glpi-outgoing-http-without-url-allowlist` : dans un fichier de plus de 12 Ko environ,
  l'expression régulière dépassait une limite interne, ne voyait plus l'appel à `Toolbox::isUrlSafe()`
  et signalait des appels déjà contrôlés. Elle lit maintenant ligne par ligne ; un essai sur une classe
  de 60 Ko (`tests/semgrep-large-class.sh`) vérifie qu'un appel contrôlé passe et qu'un appel non
  contrôlé reste signalé.

## v1.18.1

### Ajouté
- Entrées de CHANGELOG en fragments, commun à tous les plugins : une PR ajoute
  `changes/unreleased/<issue>-<sujet>.md` au lieu de modifier `CHANGELOG.md` (deux PR ouvertes en
  même temps ne se conflictent plus). Script d'assemblage commun `tools/build_changelog.py` (modèle
  dans glpi-plugin-template, avec ses tests) : rubriques anglaises ou françaises fusionnées, ordre
  par numéro, section de version créée ou complétée à la publication. Nouveau contrôle
  `checks/check-changelog-entry.sh` (job `changelog`, entrée `changelog-mode`, `warning` par
  défaut) : un fragment ou une modification de `CHANGELOG.md` (transition), format vérifié ;
  exemptions de la CI officielle GLPI (PR de traductions ou de CI seulement, robots).

### Supprimé
- Fichiers Python compilés `checks/__pycache__/`, ajoutés par erreur au dépôt ; `.gitignore` les écarte.

### Corrigé
- Test de mise à jour : le dossier du plugin est remplacé par renommage, sans moment où il manque. La
  tâche cron de GLPI pouvait passer pendant l'effacement de l'ancien dossier et journaliser « Unable to
  load plugin information », ce qui rendait rouge une PR sans défaut (deux PR de GRC le 28/12/2026).

## v1.18.0

### Ajouté
- Échecs passagers de la CI (images Docker, téléchargements, réseau du parcours), qui coûtaient
  chacun la relance d'un job de 15 à 30 minutes :
  - `checks/docker-pull.sh` : images tirées depuis `mirror.gcr.io` (miroir public de Docker Hub)
    puis depuis leur registre d'origine, jusqu'à 4 essais espacés ; échec franc (code 2) si l'image
    reste introuvable. Branché dans `start-glpi.sh` (MariaDB, GLPI), `check-pages.sh` (Playwright,
    coupures de mcr.microsoft.com) et `check-dependencies.sh` (Trivy) ;
  - action composite `.github/actions/docker-pull` pour les jobs Docker de la CI propre des plugins ;
  - `checks/crawl-pages.py` : relance bornée (3 essais) des seules erreurs réseau passagères
    (« socket hang up », `ECONNRESET`, `net::ERR_CONNECTION_RESET`), signalée dans le journal ; un
    code HTTP, un délai dépassé ou une réponse vide restent des anomalies.

### Modifié
- `start-glpi.sh` : téléchargement de Composer relancé jusqu'à 4 fois et vérifié.

## v1.17.0

### Ajouté
- Cliquet de couverture des tests (issue #62, `checks/coverage-ratchet.py`, job SonarQube Cloud de
  `sonar.yml`) : les rapports clover (tests unitaires et d'intégration, GLPI 11 et 12) sont
  fusionnés ligne par ligne et la couverture globale est comparée au seuil du plugin,
  `.github/coverage-baseline.txt` (entrées `coverage-baseline` et `coverage-tolerance`). Échec
  seulement quand la couverture passe plus de 0,5 point sous le seuil ; sur une PR, le seuil ne peut
  pas descendre sous celui de la branche visée ; quand la couverture le dépasse d'un point, un avis
  donne la valeur à inscrire. Sans fichier de seuil, avec des tests unitaires en échec ou sans
  rapport d'intégration attendu : avis seulement, jamais d'échec. Le cliquet tourne aussi sans jeton
  SonarQube Cloud (PR d'un fork, Dependabot) dès que le seuil existe. Résumé de l'exécution
  (pourcentage, dix fichiers les moins couverts) et artefact `coverage-summary`. Nouvelle entrée
  `security-ref` de `sonar.yml` (version du script).
- OpenSSF Scorecard : `.github/workflows/scorecard.yml`, copie de référence à reprendre telle quelle
  dans chaque dépôt (l'API de Scorecard exige, pour publier le score et le badge, que le workflow
  soit dans le dépôt noté : un workflow réutilisable n'est pas possible).
- Rapport qualité de chaque version : workflow réutilisable `quality-report.yml` et
  `checks/quality-report.py`, appelés par `release.yml` des plugins. Couverture (CI et SonarQube
  Cloud), barrière qualité, notes, vulnérabilités, bogues, points à revoir, code dupliqué, niveau
  PHPStan, nombre de méthodes de test, score Scorecard et état des contrôles du commit publié,
  joints à la release (`rapport-qualite-<étiquette>.md`) et ajoutés à ses notes. Une source
  indisponible est notée « non disponible », sans faire échouer la publication.
- `checks/check-quality-setup.py` (job « Charte commune », avertissements) : Scorecard présent,
  appel de `sonar.yml`, seuil du cliquet lisible, rapport qualité appelé par `release.yml`. L'audit
  hebdomadaire signale aussi les plugins sans Scorecard ou sans seuil de couverture.

### Modifié
- Jeu commun de badges du README (`checks/check-readme-badges.py`) : badge du niveau PHPStan (après
  les téléchargements, obligatoire dès qu'une configuration `phpstan.neon(.dist)` existe, et au
  niveau de cette configuration) et badge OpenSSF Scorecard (en dernier, obligatoire). Toujours des
  avertissements seulement. Le motif du badge PHP minimal ne confond plus PHP et PHPStan.

## v1.16.1

### Corrigé
- Parcours des pages (`checks/check-pages.sh`) : axe-core n'était téléchargé que depuis jsDelivr,
  qui refusait parfois les runners GitHub par un 403 immédiat (« axe-core indisponible », une
  relance suffisait ; quatre plugins touchés le même jour). Nouveau script `checks/fetch-axe.sh` :
  archive du registre npm (`registry.npmjs.org`), puis jsDelivr, puis unpkg, chacune avec relances
  espacées (`--retry 4 --retry-all-errors`) et User-Agent générique. Le contrôle n'est pas affaibli :
  le fichier n'est accepté qu'avec son empreinte SHA-256 épinglée (identique pour les trois
  sources), et le parcours échoue toujours si aucune source ne le fournit. Essais dans
  `self-test.yml` : source indisponible puis source suivante, fichier d'empreinte inattendue écarté,
  échec sans aucune source valable.

## v1.16.0

### Corrigé
- Matrice d'accès commune (`scripts/security/access-matrix-base.sh`, modèle
  `TEMPLATE-access-matrix.sh`) : l'essai CSRF « envoi sans jeton, attendu 403 » ne prouvait rien
  sous GLPI 12, qui n'a plus de jeton et accepte exprès un POST sans en-têtes `Origin` ni
  `Sec-Fetch-Site`. Nouvelle fonction `csrf_post` : sous GLPI 12, envoi avec
  `Origin: https://attaquant.example` et `Sec-Fetch-Site: cross-site` (refusé par
  `Glpi\Http\CsrfChecker`) ; sous GLPI 11, envoi sans jeton. Version détectée par
  `detect_glpi_major` (page centrale, à défaut page de connexion), ou fournie par `GLPI_MAJOR`.
  Vérifié sur GLPI 12.0 et 11.0.13 : 403 dans les deux cas, alors que l'ancien essai obtenait 400
  sous GLPI 12. README : section « Essai CSRF ».
- `access-matrix-base.sh` : les paramètres de `init_access_matrix` étaient déclarés `local`, si
  bien que `login_to_glpi` s'arrêtait sur `BASE: unbound variable` ; ils sont désormais globaux.

### Ajouté
- Règle Semgrep `glpi-decrypted-secret-written-to-file` (bloquante) : un secret déchiffré par
  `GLPIKey::decrypt()` qui atteint `file_put_contents()`, `fwrite()`, `fputs()`, `gzwrite()`,
  `fputcsv()` ou `error_log()` (analyse de flux) est signalé. Une sauvegarde, un export ou un
  journal ne contient jamais un secret en clair : la valeur chiffrée se copie telle qu'en base.
  Contrôle du composant commun « Sauvegarde » du modèle (parime/glpi-plugin-template#37, charte
  section 9 ter), applicable à tous les plugins. Cas de test dans `semgrep/`, défaut volontaire
  `secbad/inc/backup.php` et version correcte `secgood/inc/backup.php` vérifiés par l'auto-test.

## v1.15.6

### Ajouté
- `heavy-paths: '@documentation'` (`checks/heavy-changes.sh`) : liste blanche commune des fichiers
  sans effet sur le code ni sur le paquet, seuls à pouvoir sauter les contrôles lourds d'une pull
  request : `.md` de la racine, `.md` et captures (`.png`, `.jpg`, `.jpeg`, `.gif`, `.webp`) de
  `docs/`, fragments `changes/unreleased/*.md`, `.github/ISSUE_TEMPLATE/`, fiche du catalogue
  `<clé>.xml`. Tout autre fichier, même inconnu, lance tout (`.po` et `.mo`, workflows,
  `.gitattributes`, `phpunit.xml`...). Les motifs qui suivent l'emportent (fichier de `docs/` lu
  par les tests). Nouveau motif `/…` limité à son niveau de dossier (`/*.md` : la racine).
  Les listes à la main (`!*.md !*.png`) exemptaient aussi `src/a.md` ou `pics/logo.png`, et
  laissaient lourde une PR qui ne touchait que la fiche du catalogue.
- Workflow réutilisable `changes.yml` : la même décision pour la CI propre de chaque plugin
  (PHPUnit, installations dans un vrai GLPI, matrice d'accès), sortie `heavy`. README : jobs à
  matrice exigés, job qui en réunit d'autres (« Quality Gate »), SonarQube Cloud.
- `checks/check-marketplace-xml.sh`, dans le job de la charte : fiche du catalogue `<clé>.xml` bien
  formée (xmllint) et d'élément racine `<root>`. Léger, il tourne aussi sur une PR de
  documentation seule.

## v1.15.5

### Modifié
- `checks/check-readme-badges.py` : le badge Weblate (`hosted.weblate.org/widget/…/svg-badge.svg`)
  sort du jeu commun, il s'affiche cassé en tête des README. Il est désormais signalé en
  avertissement où qu'il soit dans le README (ligne des badges ou section des traductions), avec le
  conseil de garder un simple lien texte vers Weblate. Cas couverts par l'auto-test.

## v1.15.4

### Corrigé
- `checks/check-archive.sh` : les consignes destinées aux assistants de code sont des fichiers de
  développement et ne sont plus livrées dans l'archive publiée : `AGENTS.md` et `CLAUDE.md` (quelle
  que soit leur casse), `.cursorrules`, `.claude/` et `.cursor/` (`.github/copilot-instructions.md`
  l'était déjà avec `.github/`). Refusés comme le reste de l'outillage, sans exception possible ;
  le message donne la ligne `/AGENTS.md export-ignore` à ajouter dans `.gitattributes`. Le fichier
  reste exigé dans le dépôt par le contrôle de la charte. Cas couverts par l'auto-test (fixture
  `archive-internal`).

## v1.15.3

### Ajouté
- Contrôle `secured` dans un vrai GLPI (`checks/glpi-runtime-checks.php`, appelé par
  `checks/check-plugin.sh` après le jeu de données, job « Contrôles dans un vrai GLPI ») : un secret
  chiffré par `GLPIKey::encrypt()` doit être déclaré à GLPI (`Hooks::SECURED_FIELDS` pour une
  colonne, `Hooks::SECURED_CONFIGS` pour une clé de configuration `plugin:<clé>`), sinon
  `php bin/console security:change_key` ne le rechiffre pas et il devient illisible après un
  changement de clé. Signalés : valeur des tables ou des configurations du plugin déchiffrable par la
  clé de l'instance mais non déclarée (`secured-field`, `secured-config`), colonne déclarée
  inexistante (`secured-field-unknown`), appel `->encrypt(` du code dont la clé littérale n'est pas
  déclarée ou, à clé non littérale, dans un plugin qui ne déclare rien (`secured-encrypt`).
  Exceptions justifiées dans `.glpi-security-exceptions` comme les autres contrôles. Cas qui
  échouent (secbad) et qui passent (secgood) dans l'auto-test. La ligne `RESULT` de
  `check-plugin.sh` gagne `secured=<0|1>`.

### Corrigé
- `checks/check-archive.sh` : l'archive publiée ne contient plus de documents ou scripts internes
  passés inaperçus jusqu'ici : `composer.lock` dont la section `packages` est vide (seulement des
  dépendances de dev ; un lock avec des paquets de production reste livré), `CHARTE.md`, `tools/`,
  brouillons sous `docs/` (`docs/forum-announcement.md`, `docs/design/`, `docs/drafts/`…). Le
  message donne les lignes `export-ignore` à ajouter dans `.gitattributes`. Ces cas
  s'exceptionnent par `archive <entrée> : raison` dans `.glpi-security-exceptions` (entrée
  `exceptions-file` désormais transmise au job « Archive de release sans fichier de
  développement »). La documentation livrée (README*, CHANGELOG.md, `docs/TUTORIAL.md`,
  `update.sh`, `vendor/`…) n'est pas touchée. Cas qui échouent et qui passent dans l'auto-test
  (`tests/fixtures/archive-internal`).

## v1.15.2

### Corrigé
- Règle `glpi-outgoing-http-without-url-allowlist` (issue #71) : `Toolbox::callCurl()` avec
  `check_url_safeness` à `true` (5e argument littéral) n'est plus signalé. GLPI 11 y appelle
  lui-même `Toolbox::isUrlSafe()` sur l'adresse et sur chaque cible de redirection (suivi des
  redirections désactivé dans cURL). Une valeur `false` ou une variable reste signalée.

## v1.15.1

### Corrigé
- `checks/compile-locales.sh` : un `apt-get update` en échec sur un dépôt tiers du runner
  (packages.microsoft.com en 403 sur Ubuntu 26.04) ne bloque plus l'installation de gettext, donc
  les tests d'intégration et le parcours des pages.
- Règle `glpi-outgoing-http-without-url-allowlist` (issue #68) : appels cherchés par motifs PHP
  structurels, portée (classe ou début du fichier) inchangée. Un appel cité dans un commentaire ou un
  docblock ne déclenche plus l'alerte, et un `Toolbox::isUrlSafe()` cité seulement en commentaire ne
  rassure plus la classe. `new Client(` n'est plus retenu quand le fichier importe `Client` d'une
  autre classe (`use ...\BitwardenPublicClient as Client;`) ; un alias de `GuzzleHttp\Client`
  (`use GuzzleHttp\Client as Http;`) est désormais détecté. Cas ajoutés aux tests Semgrep et aux
  fixtures secbad / secgood (`inc/connector.php`).

## v1.15.0

### Ajouté
- Règle Semgrep bloquante `glpi-outgoing-http-without-url-allowlist` (audit interne, GRC) : appel
  HTTP sortant (Guzzle, `Glpi\Toolbox\HttpClient`, cURL) dans une classe qui ne consulte jamais
  `Toolbox::isUrlSafe()`, donc qui contourne la liste d'adresses autorisées côté serveur de GLPI 11
  (`GLPI_SERVERSIDE_URL_ALLOWLIST`). Contrôle attendu : protocole et hôte ; le port n'est pas
  contrôlé, pour ne pas couper les connecteurs existants (README). Cas secbad / secgood
  (`inc/export.php`) vérifiés par l'auto-test.

### Modifié
- Règle `glpi-csv-cell-from-user-input` (avertissement sur quelques clés) remplacée par la règle
  bloquante `glpi-csv-cell-not-neutralized` : chaque ligne `fputcsv()`, en-têtes compris, passe par
  le neutraliseur de formules du plugin (`neutralizeRow()` / `neutralizeCell()`, nom contenant
  « neutralize »), appelé directement dans l'argument. Contrat du neutraliseur décrit dans le README.
  Les plugins adoptent cette version une fois leurs exports et connecteurs corrigés.

## v1.14.0

### Ajouté
- Workflow réutilisable `sonar.yml` (issue #62) : analyse SonarQube Cloud lancée par la CI, avec la
  couverture des tests unitaires (pcov, rapport clover) et, en option, les rapports clover des tests
  d'intégration fournis en artefact. Action `SonarSource/sonarqube-scan-action` épinglée par SHA.
  Sans secret `SONAR_TOKEN` (avant la configuration, PR d'un fork), le job passe en vert avec un avis.
- Contrôle `checks/check-readme-badges.py` (avertissements, job de la charte) : jeu commun de badges
  du README, sur la ligne qui suit le titre et dans l'ordre de la charte.

### Modifié
- Archive publiée (`check-archive.sh`) : `sonar-project.properties` à la racine est de l'outillage
  d'analyse, refusé dans l'archive comme `phpunit*` ou `phpstan*`. Les plugins qui l'ont ajouté
  pour SonarQube Cloud l'excluent par `/sonar-project.properties export-ignore` dans
  `.gitattributes` avant de passer à cette version (sinon le job de l'archive échoue).

### Corrigé
- Constats SonarQube Cloud (sécurité C vers A) :
  - parcours des pages (`crawl-pages.py`) : données, axe-core, exceptions et rapports de tranche ne
    sont lus ou écrits que dans le dossier de travail (dossier courant : `/work` du conteneur, dossier
    temporaire de `check-pages-merge.sh`), chemin résolu (`realpath`) puis comparé au dossier ; tout
    autre chemin est refusé (S8707). Auto-test : `/etc/...`, `..` et lien symbolique refusés ;
  - téléchargements d'axe-core et d'actionlint limités à HTTPS, redirections comprises
    (`--proto =https --proto-redir =https`, S6506) ;
  - `check-upgrade.sh` : `http://localhost` vise le GLPI de test du conteneur, sans réseau
    extérieur (faux positif S5332 justifié en commentaire).
- Parcours en tranches : les liens du HTML reçu sont lus par deux expressions linéaires (balise,
  puis attribut `href`) au lieu d'une expression au coût super-linéaire sur un long HTML (S8786).
- `check-readme-badges.py` : `main` ne renvoie plus une constante (S3516), code de sortie inchangé.
- `sonar-project.properties` : règle de style shell:S7688 (« [[ » plutôt que « [ ») écartée, avec
  sa justification (scripts déjà contrôlés par shellcheck, réécriture risquée pour tous les plugins).

## v1.13.0

### Ajouté
- Branches `main` et `dev` protégées contre la suppression : `scripts/protect-branches.sh` applique
  la protection (une protection existante est conservée, seuls la suppression et le force push sont
  interdits), et l'audit hebdomadaire signale tout dépôt de plugin dont `main` est absente ou non
  protégée, ou dont `dev` existe sans protection. Cas réel : la fusion d'une PR `main` vers `dev` a
  supprimé `main` de glpi-finops (suppression automatique des branches fusionnées), bloquant toute
  publication.

### Corrigé
- Parcours des pages : les traductions du plugin sont compilées avant l'installation
  (`checks/compile-locales.sh`, déjà utilisé par les tests d'intégration), comme dans l'archive
  publiée. Sans aucun `.mo`, GLPI n'enregistre pas de catalogue pour le domaine du plugin : chaque
  libellé traduit relance le chargement des messages et réécrit une entrée vide dans le cache des
  traductions, un fichier par appel. Cas réel (GRC #1149) : les pages de calcul mettaient 5 à 9 s
  en CI, 0,1 à 0,2 s une fois les `.mo` compilés, à données et image GLPI identiques ; les
  dépassements du seuil de 3 s faisaient échouer au hasard les PR et les publications.
- Parcours des pages : la souris est sortie de la page après chaque clic (connexion, onglets des
  fiches du cœur). Playwright laissait le pointeur au point du dernier clic pour toutes les pages
  suivantes, et l'élément qui tombait dessous était contrôlé par axe-core dans son état survolé.
  Cas réel (GRC #1149) : un lien d'aide de `servermanagement.php` passait de 7,2:1 à 2,4:1 (couleur
  de survol de la palette « auror »), échec `axe:color-contrast` intermittent d'un run à l'autre du
  même code. Le contraste est contrôlé au repos.
- Traductions sans contenu actif : les fragments `locales/unreleased/*.po` sont contrôlés comme les
  catalogues. Une traduction fautive passait la CI de sa PR et ne bloquait qu'à la publication, une
  fois intégrée au catalogue (cas réel : « ATT&CK; » lu comme l'entité `&CK;`, GRC 2.88.0).

## v1.12.2

### Corrigé
- Parcours des pages, éléments du cœur de GLPI reconnus dans la page (#50, PR #54) : l'élément
  signalé par axe est retrouvé et rattaché à son composant du cœur (flatpickr, select2, TinyMCE,
  tableaux de bord, pied de la fiche ITIL, list_limit) ; contraste ignoré pour les couleurs de la
  palette du thème et les classes standard de Tabler, une couleur propre au plugin restant
  signalée. Vérifié sur le parcours réel de GRC : de 453 à 19 (GLPI 12) et 44 (GLPI 11)
  anomalies, surtout des contrastes propres au plugin.

## v1.12.1

### Corrigé
- `security-ref` par défaut : la v1.12.0 gardait `v1.11.3`, si bien que les plugins appelant `@v1.12.0` exécutaient les scripts de v1.11.3 (parcours en tranches sans `check-pages-merge.sh`, code 127 ; filtrage du cœur de #50 absent). Passé à `v1.12.1`.

## v1.12.0

### Ajouté
- Parcours des pages en tranches parallèles (#45) : nouvelle entrée facultative `pages-shards`
  (4 par défaut, de 1 à 16). Les jobs « Parcours des pages (glpi/glpi:X, tranche k) » démarrent
  chacun leur GLPI, suivent toutes les pages pour en découvrir les liens et ne contrôlent dans le
  navigateur que leur part (répartition stable par empreinte de l'adresse, jetons CSRF exclus) ;
  un lien vu par le seul navigateur est parcouru par la tranche qui le trouve. Le job « Parcours de
  toutes les pages (glpi/glpi:X) » garde son nom (contrôle exigé) et réunit les rapports
  (`checks/check-pages-merge.sh`, `crawl-pages.py --merge`) : exceptions, écrans orphelins,
  journaux PHP et SQL et modes appliqués comme avant ; une tranche manquante fait échouer le
  verdict. Sans changement pour les plugins appelants. Auto-test : secbad et secgood en 2 tranches.

### Corrigé
- Parcours des pages, faux positifs venus du cœur de GLPI (issue #50), sans exception à déclarer
  dans les plugins : liens masqués (`bs-invisible`, `visibility: hidden`) de l'en-tête de
  navigation des fiches vers `id=-1` non suivis (`http-403`) ; fil d'Ariane attendu lu après le
  crochet `REDEFINE_MENUS` (`ariane`) ; violations axe-core des composants du cœur reconnues par
  règle et par balisage (flatpickr, select2, envoi de fichiers, `list_limit`, tableaux de bord,
  fiche ITIL, palette par défaut et couleur principale `#fec95c`). Les défauts équivalents du
  plugin restent signalés : cas `lookalike.php` ajouté à l'auto-test.

## v1.11.3

### Ajouté
- Ergonomie, nouvel écart `config-version-premier <gabarit>` (mode `tabs-mode`, comme
  `config-version`) : l'encadré « Version du plugin » doit être le premier bloc de la page de
  configuration, en tête de son premier onglet (glpi-plugin-template#18, charte section 9 bis).
  Analyse statique du gabarit qui inclut `_plugin_version.html.twig` : l'onglet est le
  `<div class="tab-pane">` ou la branche `{% if tab == '...' %}` qui le contient, et il doit être
  le premier de la page ; avant l'encadré, seuls l'aide de page (`_page_help`), la barre d'onglets
  (`_section_nav`) et des conteneurs sont admis (pas de champ, titre, tableau, paragraphe, alerte
  ni autre inclusion). Cas ajoutés à l'auto-test.

## v1.11.2

### Corrigé
- Parcours des pages, écart `onglets-clavier` (depuis v1.10.3) : une barre d'onglets sans onglet
  visible (masquée par un ancêtre, comme le panneau « Recherches enregistrées » du cœur GLPI présent
  sur les listes et certaines fiches) n'est plus comptée ni parcourue au clavier, et une barre dont
  un seul onglet est visible n'a plus à passer au suivant (#46, faux positifs sur AssetSign). Cas
  ajoutés à secgood.

## v1.11.1

### Corrigé
- Ergonomie, écart `module-inactif` (depuis v1.10.3) : un `getTabNameForItem()` ou un
  `getMenuContent()` qui ne renvoie jamais rien (`return false;`, `return '';`, `return [];`) n'a
  rien à masquer quand le module est désactivé ; il n'est plus signalé (faux positifs constatés sur
  GRC, registres de référentiels sans entrée de menu). Cas ajouté à secgood et à l'auto-test.

## v1.11.0

### Ajouté
- Entrée facultative `heavy-paths` du workflow commun : les contrôles qui démarrent un vrai GLPI
  (« Contrôles dans un vrai GLPI », tests d'intégration en français, mise à jour depuis la version
  publiée, parcours de toutes les pages) ne tournent sur une pull request que si elle modifie un
  fichier concerné ; sinon ils sont « skipped ». Nouveau job « Contrôles lourds nécessaires
  (fichiers modifiés) » et script `checks/heavy-changes.sh`. Sans l'entrée, sur un push, une
  étiquette ou un lancement manuel, ou en cas de doute : tout tourne, comme avant.
- Exceptions en fragments : chaque fichier de `.glpi-security-exceptions.d/` est lu en plus de
  `.glpi-security-exceptions`, même syntaxe (`checks/exceptions-cat.sh`), par tous les contrôles
  (Gitleaks, Trivy, Dependency Review, CodeQL, onglets et notifications, mise à jour, parcours des
  pages, ergonomie, couleurs, libellés traduits). Le fichier racine reste accepté.
- README : groupe `concurrency` conseillé dans le workflow appelant (un nouveau commit sur une PR
  annule l'exécution précédente, jamais sur un push).

### Modifié
- Contrôle de l'archive : `.glpi-security-exceptions.d/` est un fichier de développement, à exclure
  avec `export-ignore` comme le fichier racine.
- Auto-test : une seule exécution par commit de PR (push limité à main et aux étiquettes),
  exécutions dépassées d'une PR annulées ; cas de `heavy-changes.sh` (documentation
  seule, code, fichier déplacé, push, entrée absente) et des fragments d'exceptions.

### Corrigé
- Trivy : une panne de téléchargement de l'image est distinguée d'une vulnérabilité (#41).
