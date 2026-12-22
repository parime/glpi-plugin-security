<?php

function plugin_secbad_install(): bool
{
    global $DB;

    $migration = new Migration(PLUGIN_SECBAD_VERSION);
    if (!$DB->tableExists('glpi_plugin_secbad_things')) {
        $DB->doQuery('CREATE TABLE glpi_plugin_secbad_things (id int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, name varchar(255))');
    }
    if (countElementsInTable('glpi_profilerights', ['name' => 'plugin_secbad']) === 0) {
        ProfileRight::addProfileRights(['plugin_secbad']);
        // Droit du Super-Admin : entrées de menu visibles pour le parcours des pages (issue #23).
        ProfileRight::updateProfileRights(4, ['plugin_secbad' => ALLSTANDARDRIGHT]);
    }
    // Donnée du plugin dans une table du cœur (comme un suivi ou une note sur ses objets).
    $DB->insert('glpi_notepads', ['itemtype' => 'PluginSecbadThing', 'items_id' => 1, 'content' => 'note']);
    // Secrets chiffrés par GLPIKey sans déclaration valide (contrôle « secured ») : colonne et
    // configuration absentes de Hooks::SECURED_FIELDS et Hooks::SECURED_CONFIGS, appel non littéral.
    if (!$DB->tableExists('glpi_plugin_secbad_connections')) {
        $DB->doQuery('CREATE TABLE glpi_plugin_secbad_connections (id int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, api_key text)');
    }
    $DB->insert('glpi_plugin_secbad_connections', ['api_key' => (new GLPIKey())->encrypt('valeur-de-test')]);
    Config::setConfigurationValues('plugin:secbad', ['token' => (new GLPIKey())->encrypt('valeur-de-test')]);
    plugin_secbad_seal('valeur-de-test');

    return true;
}

function plugin_secbad_uninstall(): bool
{
    global $DB;

    $migration = new Migration(PLUGIN_SECBAD_VERSION);
    $migration->dropTable("glpi_plugin_secbad_things");
    $migration->dropTable("glpi_plugin_secbad_connections");
    $migration->executeMigration();

    return true;
}

function plugin_secbad_seal(string $value): string
{
    return (new GLPIKey())->encrypt($value);
}
