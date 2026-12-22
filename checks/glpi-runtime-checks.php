<?php

/**
 * Contrôles de sécurité exécutés dans un vrai GLPI, communs à tous les plugins.
 *
 * Usage (dans le conteneur GLPI, utilisateur www-data, plugin installé et activé sauf pour
 * « leftovers ») :
 *   php glpi-runtime-checks.php <clé du plugin> <tabs|rights|notifications|leftovers|menus|secured> [fichier d'exceptions]
 *
 * - tabs : chaque onglet que le plugin ajoute à un objet du cœur est demandé comme le fait
 *   ajax/common.tabs.php (qui ne consulte jamais getTabNameForItem()), par un profil qui a tous les
 *   droits du cœur mais aucun droit du plugin. Le contenu doit être refusé.
 * - rights : chaque droit du plugin (plugin_<clé>…, rule_<clé>…) peut être donné à un profil
 *   depuis un onglet du plugin sur les profils (matrice Profile::displayRightsChoiceMatrix()).
 * - notifications : aucune cible de notification du plugin n'utilise un identifiant de cible du
 *   cœur (1 = administrateur global…), et chaque cible déclarée est une constante du cœur ou de
 *   la classe (jamais un identifiant calculé, comme un id d'utilisateur).
 * - leftovers : après désinstallation, plus aucune ligne des tables du cœur ne porte un type
 *   d'objet, un droit, une règle ou une configuration du plugin.
 * - menus (bloquant depuis v1.9.0) : entrées que le plugin ajoute aux menus de GLPI (hook
 *   menu_toadd). Charte commune : une seule entrée de menu d'usage au plus, les réglages dans la
 *   page de configuration du plugin (Configuration > Plugins). Exceptions justifiées :
 *   « menus-secteur-metier » et « menus-entree-native <secteur> > <classe> ».
 * - secured : secrets chiffrés par GLPIKey déclarés à GLPI (Hooks::SECURED_FIELDS,
 *   Hooks::SECURED_CONFIGS), sinon « security:change_key » ne les rechiffre pas et ils deviennent
 *   illisibles. Valeurs déchiffrables par la clé de l'instance dans les tables du plugin et ses
 *   configurations (après le jeu de données), colonnes déclarées existantes, et appels
 *   GLPIKey::encrypt() du code dont la clé littérale doit être déclarée.
 *
 * Fichier d'exceptions : une ligne par exception justifiée, « <contrôle> <identifiant> : <raison> »,
 * l'identifiant étant celui qu'affiche le contrôle en échec. Lignes vides et « # » ignorées.
 *
 * Code de sortie : 0 si tout passe, 1 sinon. Aucune donnée n'est modifiée par « tabs » et
 * « notifications » hors de l'élément de test créé au besoin dans l'entité racine.
 */

declare(strict_types=1);

[$script, $key, $mode, $exceptionsFile] = $argv + [null, '', '', ''];
if ($key === '' || !in_array($mode, ['tabs', 'rights', 'notifications', 'leftovers', 'menus', 'secured'], true)) {
    fwrite(STDERR, "Usage : php {$script} <clé du plugin> <tabs|rights|notifications|leftovers|menus|secured> [exceptions]\n");
    exit(2);
}

require '/var/www/glpi/vendor/autoload.php';
$kernel = new \Glpi\Kernel\Kernel();
$kernel->boot();
Session::start();
if (!(new Auth())->login('glpi', 'glpi', false)) {
    fwrite(STDERR, "Connexion glpi/glpi impossible\n");
    exit(2);
}

$exceptions = [];
if ($exceptionsFile !== '' && is_readable($exceptionsFile)) {
    foreach (file($exceptionsFile, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        [$id] = explode(' : ', $line, 2);
        $exceptions[trim($id)] = true;
    }
}

$failures = 0;
$report = static function (string $check, string $id, string $message) use (&$failures, $exceptions): void {
    $full = $check . ' ' . $id;
    if (isset($exceptions[$full])) {
        echo "EXCEPTION  {$full} (justifiée dans le fichier d'exceptions)\n";
        return;
    }
    echo "::error::{$full} : {$message}\n";
    $failures++;
};

$legacyPrefix = 'Plugin' . ucfirst($key);
$namespacePrefix = 'GlpiPlugin\\' . ucfirst($key) . '\\';
$isPluginClass = static fn (string $class): bool => stripos($class, $legacyPrefix) === 0
    || stripos(ltrim($class, '\\'), $namespacePrefix) === 0;

/**
 * Classes du plugin, chargées par l'autoloader de GLPI : inc/*.class.php (convention historique)
 * et src/**.php (PSR-4).
 *
 * @return list<class-string>
 */
$pluginClasses = static function () use ($key): array {
    $dir = GLPI_ROOT . '/plugins/' . $key;
    $classes = [];
    $files = glob($dir . '/inc/*.php') ?: [];
    if (is_dir($dir . '/src')) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir . '/src'));
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
    }
    foreach ($files as $file) {
        $code = (string) file_get_contents($file);
        $namespace = preg_match('/^namespace\s+([^;]+);/m', $code, $m) === 1 ? $m[1] . '\\' : '';
        if (preg_match_all('/^(?:final\s+|abstract\s+)?class\s+(\w+)/m', $code, $matches) > 0) {
            foreach ($matches[1] as $class) {
                $fqcn = $namespace . $class;
                try {
                    if (class_exists($fqcn)) {
                        $classes[] = $fqcn;
                    }
                } catch (Throwable) {
                    // Classe qui ne se charge pas hors de son contexte : ignorée.
                }
            }
        }
    }

    return $classes;
};

if ($mode === 'tabs') {
    $property = new ReflectionProperty(CommonGLPI::class, 'othertabs');
    $registered = (array) $property->getValue();

    // Profil de contrôle : tous les droits du super-administrateur, sauf ceux du plugin.
    $adminProfile = $_SESSION['glpiactiveprofile'];
    $restricted = $adminProfile;
    foreach (array_keys($restricted) as $right) {
        if (is_string($right) && str_starts_with(strtolower($right), 'plugin_' . strtolower($key))) {
            $restricted[$right] = 0;
        }
    }
    $sample = static function (string $itemtype): ?CommonDBTM {
        global $DB;
        $item = new $itemtype();
        $table = $item::getTable();
        $where = [];
        foreach (['is_deleted', 'is_template'] as $flag) {
            if ($DB->fieldExists($table, $flag)) {
                $where[$flag] = 0;
            }
        }
        $row = $DB->request(['SELECT' => 'id', 'FROM' => $table, 'WHERE' => $where, 'LIMIT' => 1])->current();
        if ($row !== null && $item->getFromDB((int) $row['id'])) {
            return $item;
        }
        $id = $item->add([
            'name' => 'glpi-plugin-security', 'content' => 'glpi-plugin-security', 'entities_id' => 0,
        ]);

        return $id && $item->getFromDB((int) $id) ? $item : null;
    };

    $checked = 0;
    foreach ($registered as $host => $tabs) {
        if (!is_string($host) || $isPluginClass($host) || !is_a($host, CommonDBTM::class, true)) {
            // Un objet du plugin n'est lu qu'avec le droit du plugin : GLPI refuse déjà l'onglet.
            continue;
        }
        foreach (array_keys((array) $tabs) as $tab) {
            if (!is_string($tab) || !$isPluginClass($tab) || !method_exists($tab, 'displayTabContentForItem')) {
                continue;
            }
            $item = $sample($host);
            if ($item === null) {
                echo "SKIP  {$host} / {$tab} : aucun élément {$host} disponible pour le test\n";
                continue;
            }
            $names = (new $tab())->getTabNameForItem($item, 0);
            $tabNums = is_array($names) && $names !== [] ? array_keys($names) : [1];

            $_SESSION['glpiactiveprofile'] = $restricted;
            foreach ($tabNums as $num) {
                $checked++;
                ob_start();
                try {
                    $shown = $tab::displayTabContentForItem($item, $num, 0);
                } catch (\Glpi\Exception\Http\AccessDeniedHttpException | \Glpi\Exception\Http\NotFoundHttpException) {
                    $shown = false;
                } catch (Throwable $e) {
                    $shown = 'exception ' . $e::class . ' : ' . $e->getMessage();
                }
                $output = trim(strip_tags((string) ob_get_clean()));
                if (is_string($shown)) {
                    echo "WARN  tab-content {$host}/{$tab}\${$num} : {$shown}\n";
                } elseif ($shown !== false && $output !== '') {
                    $report(
                        'tab-content',
                        "{$host}/{$tab}\${$num}",
                        'contenu affiché sans aucun droit du plugin (ajax/common.tabs.php sert ce contenu sans '
                            . 'consulter getTabNameForItem()) : contrôler le droit dans displayTabContentForItem()'
                    );
                } else {
                    echo "OK  tab-content {$host}/{$tab}\${$num}\n";
                }
            }
            $_SESSION['glpiactiveprofile'] = $adminProfile;
        }
    }
    echo "{$checked} onglet(s) du plugin contrôlé(s) sur des objets du cœur.\n";
}

if ($mode === 'rights') {
    global $DB;
    // Droits du plugin déclarés dans le cœur : plugin_<clé>… et rule_<clé>… (règles du plugin).
    $rights = [];
    foreach ($DB->request([
        'SELECT'   => 'name',
        'DISTINCT' => true,
        'FROM'     => 'glpi_profilerights',
        'WHERE'    => ['OR' => [['name' => ['LIKE', 'plugin\_' . $key . '%']], ['name' => ['LIKE', 'rule\_' . $key . '%']]]],
    ]) as $row) {
        $rights[] = (string) $row['name'];
    }

    // Onglets du plugin sur un profil en interface standard, rendus avec les droits du super-administrateur
    // et tous ceux du plugin (un onglet peut exiger l'accès au plugin pour en déléguer les droits).
    foreach ($rights as $right) {
        $_SESSION['glpiactiveprofile'][$right] = 0x7FFFFFFF;
    }
    $profileId = (int) ($DB->request([
        'SELECT' => 'id', 'FROM' => 'glpi_profiles', 'WHERE' => ['interface' => 'central'], 'ORDER' => 'id', 'LIMIT' => 1,
    ])->current()['id'] ?? 0);
    $profile = new Profile();
    $html = '';
    if ($profileId > 0 && $profile->getFromDB($profileId)) {
        $registered = (array) (new ReflectionProperty(CommonGLPI::class, 'othertabs'))->getValue();
        foreach (array_keys((array) ($registered[Profile::class] ?? [])) as $tab) {
            if (!is_string($tab) || !$isPluginClass($tab) || !method_exists($tab, 'displayTabContentForItem')) {
                continue;
            }
            $names = (new $tab())->getTabNameForItem($profile, 0);
            foreach (is_array($names) && $names !== [] ? array_keys($names) : [1] as $num) {
                ob_start();
                try {
                    $tab::displayTabContentForItem($profile, $num, 0);
                } catch (Throwable $e) {
                    echo "WARN  profile-right {$tab}\${$num} : {$e->getMessage()}\n";
                }
                $html .= (string) ob_get_clean();
            }
        }
    }
    foreach ($rights as $right) {
        // Nom des cases de Profile::displayRightsChoiceMatrix(), enregistrées par front/profile.form.php.
        if (str_contains($html, 'name="_' . $right . '[') || str_contains($html, "name='_" . $right . '[')) {
            echo "OK  profile-right {$right}\n";
            continue;
        }
        $report(
            'profile-right',
            $right,
            'droit du plugin absent des onglets des profils : un administrateur ne peut le donner qu\'en écrivant '
                . 'en base. Ajouter un onglet sur Profile (addtabon) affichant Profile::displayRightsChoiceMatrix()'
        );
    }
    echo count($rights) . " droit(s) du plugin contrôlé(s) dans les onglets des profils.\n";
}

if ($mode === 'notifications') {
    $core = array_values(array_filter((new ReflectionClass(Notification::class))->getConstants(), 'is_int'));
    $checked = 0;
    foreach ($pluginClasses() as $class) {
        $reflection = new ReflectionClass($class);
        if (!$reflection->isSubclassOf(NotificationTarget::class) || $reflection->isAbstract()) {
            continue;
        }
        $class = $reflection->getName();
        $checked++;
        $own = [];
        foreach ($reflection->getReflectionConstants() as $constant) {
            if ($constant->getDeclaringClass()->getName() !== $class || !is_int($constant->getValue())) {
                continue;
            }
            if (stripos($constant->getName(), 'TARGET') === false) {
                continue;
            }
            $own[] = $constant->getValue();
            if ($constant->getValue() < 1000) {
                $report(
                    'notification-target',
                    "{$class}::{$constant->getName()}",
                    "identifiant {$constant->getValue()} dans la plage des cibles du cœur : GLPI le traite comme "
                        . 'la cible du cœur et n\'appelle pas addSpecificTargets(). Utiliser un identifiant ≥ 1000'
                );
            }
        }
        $itemtype = str_replace('NotificationTarget', '', $class);
        try {
            $item = is_a($itemtype, CommonDBTM::class, true) ? new $itemtype() : null;
            $target = new $class(0, '', $item);
            $target->notification_targets = [];
            $target->addAdditionalTargets();
        } catch (Throwable $e) {
            echo "WARN  notification-target {$class} : cibles non énumérables ({$e->getMessage()})\n";
            continue;
        }
        foreach (array_keys($target->notification_targets) as $targetKey) {
            [$type, $id] = array_map('intval', explode('_', (string) $targetKey) + [1 => 0]);
            if ($type === Notification::USER_TYPE && !in_array($id, array_merge($core, $own), true)) {
                $report(
                    'notification-target',
                    "{$class}#{$id}",
                    "cible {$id} déclarée sans constante : identifiant calculé (id d'utilisateur ?), jamais résolu "
                        . 'par addSpecificTargets() et confondu avec une cible du cœur s\'il est petit'
                );
            }
        }
        echo "OK  notification-target {$class}\n";
    }
    echo "{$checked} classe(s) de cibles de notification contrôlée(s).\n";
}

if ($mode === 'leftovers') {
    global $DB;
    $likes = [$legacyPrefix . '%', addcslashes($namespacePrefix, '\\') . '%'];
    $columns = $DB->request([
        'SELECT' => ['TABLE_NAME', 'COLUMN_NAME'],
        'FROM'   => 'information_schema.COLUMNS',
        'WHERE'  => [
            'TABLE_SCHEMA' => $DB->dbdefault,
            'COLUMN_NAME'  => ['itemtype', 'itemtype_link', 'sub_type'],
            ['NOT' => ['TABLE_NAME' => ['LIKE', 'glpi\_plugin\_%']]],
        ],
    ]);
    $checks = [];
    foreach ($columns as $column) {
        $prefixes = $column['COLUMN_NAME'] === 'sub_type'
            ? ['Rule' . $legacyPrefix . '%', 'Rule' . ucfirst($key) . '%', addcslashes($namespacePrefix, '\\') . '%']
            : $likes;
        $checks[] = [$column['TABLE_NAME'], $column['COLUMN_NAME'], $prefixes];
    }
    $checks[] = ['glpi_profilerights', 'name', ['plugin\_' . $key . '%']];
    $checks[] = ['glpi_configs', 'context', ['plugin:' . $key . '%']];
    foreach ($checks as [$table, $column, $prefixes]) {
        $count = countElementsInTable($table, ['OR' => array_map(
            static fn (string $like): array => [$column => ['LIKE', $like]],
            $prefixes
        )]);
        if ($count > 0) {
            $report(
                'uninstall-leftover',
                "{$table}.{$column}",
                "{$count} ligne(s) du plugin restent après désinstallation : les retirer dans la désinstallation "
                    . '(par la classe du cœur quand elle existe, pour que ses propres nettoyages s\'exécutent)'
            );
        }
    }
    echo count($checks) . " colonne(s) des tables du cœur contrôlée(s) après désinstallation.\n";
}

if ($mode === 'secured') {
    global $DB, $PLUGIN_HOOKS;
    // Secrets chiffrés par GLPIKey : seules les colonnes de GLPIKey::getFields() et les clés de
    // GLPIKey::getConfigs() sont rechiffrées par « php bin/console security:change_key ». Un secret
    // chiffré mais non déclaré (Hooks::SECURED_FIELDS, Hooks::SECURED_CONFIGS) devient illisible
    // après un changement de clé.
    $glpikey = new GLPIKey();
    $securedFields = $glpikey->getFields();
    $securedConfigs = $glpikey->getConfigs();
    $declaredFields = array_values((array) ($PLUGIN_HOOKS[\Glpi\Plugin\Hooks::SECURED_FIELDS][$key] ?? []));
    $declaredConfigs = array_values((array) ($PLUGIN_HOOKS[\Glpi\Plugin\Hooks::SECURED_CONFIGS][$key] ?? []));

    // 1. Colonnes déclarées qui n'existent pas : faute de frappe, rien n'est rechiffré.
    $validColumns = [];
    foreach ($declaredFields as $field) {
        [$table, $column] = explode('.', (string) $field, 2) + [1 => ''];
        if ($column !== '' && $DB->tableExists($table) && $DB->fieldExists($table, $column)) {
            $validColumns[] = $column;
            echo "OK  secured-field-declared {$field}\n";
            continue;
        }
        $report(
            'secured-field-unknown',
            (string) $field,
            'colonne déclarée dans Hooks::SECURED_FIELDS absente de la base après installation : '
                . 'GLPI ne rechiffre rien (forme attendue « <table>.<colonne> »)'
        );
    }

    // 2. Valeurs réellement chiffrées par GLPIKey (installation et jeu de données) : déchiffrables
    // par la clé de l'instance, donc chiffrées par elle (chiffrement authentifié, aucun faux positif).
    $sodiumKey = $glpikey->get();
    $isEncrypted = static function (string $value) use ($sodiumKey): bool {
        $raw = base64_decode($value, true);
        $min = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES + SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_ABYTES;
        if ($sodiumKey === null || $raw === false || strlen($raw) < $min) {
            return false;
        }
        $nonce = substr($raw, 0, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $cipher = substr($raw, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        try {
            return sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($cipher, $nonce, $nonce, $sodiumKey) !== false;
        } catch (SodiumException) {
            return false;
        }
    };
    $minLength = (int) ceil((SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES
        + SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_ABYTES) / 3) * 4;
    $columns = $DB->request([
        'SELECT' => ['TABLE_NAME', 'COLUMN_NAME'],
        'FROM'   => 'information_schema.COLUMNS',
        'WHERE'  => [
            'TABLE_SCHEMA' => $DB->dbdefault,
            'TABLE_NAME'   => ['LIKE', 'glpi\_plugin\_' . addcslashes(strtolower($key), '_%') . '\_%'],
            'DATA_TYPE'    => ['char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext'],
        ],
    ]);
    $scanned = 0;
    foreach ($columns as $column) {
        $field = $column['TABLE_NAME'] . '.' . $column['COLUMN_NAME'];
        $scanned++;
        $result = $DB->doQuery(sprintf(
            'SELECT %1$s FROM %2$s WHERE %1$s IS NOT NULL AND CHAR_LENGTH(%1$s) >= %3$d LIMIT 200',
            $DB->quoteName($column['COLUMN_NAME']),
            $DB->quoteName($column['TABLE_NAME']),
            $minLength
        ));
        $found = false;
        while (!$found && ($row = $result->fetch_row())) {
            $found = $isEncrypted((string) $row[0]);
        }
        if (!$found) {
            continue;
        }
        if (in_array($field, $securedFields, true)) {
            echo "OK  secured-field {$field} (valeur chiffrée, colonne déclarée)\n";
            continue;
        }
        $report(
            'secured-field',
            $field,
            'valeur chiffrée par GLPIKey dans une colonne absente de GLPIKey::getFields() : '
                . 'security:change_key ne la rechiffre pas et le secret devient illisible. Déclarer '
                . "\$PLUGIN_HOOKS[Hooks::SECURED_FIELDS]['{$key}'][] = '{$field}' dans setup.php"
        );
    }
    $configs = 0;
    foreach ($DB->request([
        'SELECT' => ['context', 'name', 'value'],
        'FROM'   => 'glpi_configs',
        'WHERE'  => ['context' => ['LIKE', 'plugin:' . addcslashes($key, '_%') . '%']],
    ]) as $row) {
        $configs++;
        if (!$isEncrypted((string) $row['value'])) {
            continue;
        }
        $id = $row['context'] . '.' . $row['name'];
        if (in_array($row['name'], (array) ($securedConfigs[$row['context']] ?? []), true)) {
            echo "OK  secured-config {$id} (valeur chiffrée, clé déclarée)\n";
            continue;
        }
        $report(
            'secured-config',
            $id,
            'valeur chiffrée par GLPIKey dans une configuration absente de GLPIKey::getConfigs() : '
                . 'security:change_key ne la rechiffre pas. Déclarer la clé dans '
                . "\$PLUGIN_HOOKS[Hooks::SECURED_CONFIGS]['{$key}'] (contexte « plugin:{$key} » seulement)"
        );
    }

    // 3. Appels GLPIKey::encrypt() du code (le jeu de données ne remplit pas toujours les secrets).
    // Clé littérale (« ['colonne'] = …->encrypt( » ou « 'colonne' => …->encrypt( ») : elle doit
    // être une colonne déclarée ou une clé de configuration déclarée. Clé non littérale : le plugin
    // doit au moins déclarer une colonne existante ou une clé de configuration.
    $dir = GLPI_ROOT . '/plugins/' . $key;
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        $relative = substr($file->getPathname(), strlen($dir) + 1);
        if ($file->isFile() && $file->getExtension() === 'php'
            && preg_match('#^(vendor|node_modules|tests?|lib)/#', str_replace('\\', '/', $relative)) !== 1) {
            $files[$relative] = $file->getPathname();
        }
    }
    ksort($files);
    $calls = 0;
    $reportedFiles = [];
    $allowed = array_merge($validColumns, array_map('strval', $declaredConfigs));
    foreach ($files as $relative => $path) {
        $source = (string) file_get_contents($path);
        if (stripos($source, 'GLPIKey') === false) {
            continue;
        }
        $code = '';
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $code .= is_array($token) ? $token[1] : $token;
        }
        if (preg_match_all('/->\s*encrypt\s*\(/', $code, $matches, PREG_OFFSET_CAPTURE) === 0) {
            continue;
        }
        foreach ($matches[0] as [, $offset]) {
            $calls++;
            $before = substr($code, 0, $offset);
            $start = max(strrpos($before, ';') ?: 0, strrpos($before, '{') ?: 0, strrpos($before, '}') ?: 0);
            $statement = substr($before, $start);
            $literal = preg_match_all(
                '/\[\s*([\'"])(\w+)\1\s*\]\s*=(?![=>])|([\'"])(\w+)\3\s*=>/',
                $statement,
                $keys,
                PREG_SET_ORDER
            ) > 0 ? end($keys) : null;
            $name = $literal === null ? '' : (($literal[2] ?? '') !== '' ? $literal[2] : (string) $literal[4]);
            if ($name !== '') {
                if (in_array($name, $allowed, true)) {
                    echo "OK  secured-encrypt {$relative}:{$name}\n";
                    continue;
                }
                $report(
                    'secured-encrypt',
                    "{$relative}:{$name}",
                    "« {$name} » chiffré par GLPIKey::encrypt() mais absent des colonnes déclarées "
                        . '(Hooks::SECURED_FIELDS) et des clés de configuration déclarées (Hooks::SECURED_CONFIGS)'
                );
                continue;
            }
            if ($allowed === [] && !isset($reportedFiles[$relative])) {
                $reportedFiles[$relative] = true;
                $report(
                    'secured-encrypt',
                    $relative,
                    'GLPIKey::encrypt() appelé alors que le plugin ne déclare aucune colonne existante '
                        . '(Hooks::SECURED_FIELDS) ni aucune clé de configuration (Hooks::SECURED_CONFIGS)'
                );
            }
        }
    }
    echo "{$scanned} colonne(s) des tables du plugin, {$configs} configuration(s) et {$calls} appel(s) "
        . "à GLPIKey::encrypt() contrôlé(s).\n";
}


if ($mode === 'menus') {
    global $PLUGIN_HOOKS;
    // Format du cœur : secteur => classe ou liste de classes (Html::generateMenuSession()).
    $entries = [];
    foreach ((array) ($PLUGIN_HOOKS[\Glpi\Plugin\Hooks::MENU_TOADD][$key] ?? []) as $sector => $classes) {
        foreach ((array) $classes as $class) {
            $entries[] = $sector . ' > ' . (is_string($class) ? $class : get_debug_type($class));
        }
    }
    echo 'MENUS ' . count($entries) . " entrée(s) de menu\n";
    foreach ($entries as $entry) {
        echo "  {$entry}\n";
    }
    // Exception « outil métier complet » (charte, section 9) : le secteur propre du plugin compte
    // pour une seule entrée ; les entrées dans les secteurs natifs restent comptées une à une.
    $counted = count($entries);
    if (isset($exceptions['menus-secteur-metier'])) {
        $native = ['assets', 'helpdesk', 'management', 'tools', 'plugins', 'admin', 'config', 'preference'];
        $sectorOf = static fn (string $entry): string => explode(' > ', $entry, 2)[0];
        $own = array_filter($entries, static fn (string $e): bool => !in_array($sectorOf($e), $native, true));
        $counted = count($entries) - count($own) + count(array_unique(array_map($sectorOf, $own)));
        echo "Exception « outil métier complet » déclarée : {$counted} entrée(s) comptée(s).\n";
    }
    // Entrée justifiée dans un secteur natif (objet ITIL à côté des tickets, par exemple) :
    // ligne « menus-entree-native <secteur> > <classe> : <justification> » ; elle n'est plus comptée.
    foreach ($entries as $entry) {
        if (isset($exceptions['menus-entree-native ' . $entry])) {
            $counted--;
            echo "Entrée justifiée, non comptée : {$entry}\n";
        }
    }
    if ($counted > 1) {
        echo '::error::menus : ' . count($entries) . ' entrées de menu ajoutées par le plugin ('
            . implode(', ', $entries) . "). Charte commune : une seule entrée de menu d'usage au plus, "
            . "avec des onglets ou sous-pages, et les réglages dans la page de configuration du plugin. "
            . "Exception justifiée possible dans le fichier d'exceptions (menus-secteur-metier, "
            . "menus-entree-native <secteur> > <classe>), voir le README de glpi-plugin-security\n";
        exit(1);
    }
    exit(0);
}

exit($failures > 0 ? 1 : 0);
