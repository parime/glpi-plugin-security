<?php

// SPDX-License-Identifier: GPL-3.0-or-later

function plugin_secgood_install(): bool
{
    global $DB;

    $migration = new Migration(PLUGIN_SECGOOD_VERSION);
    if (!$DB->tableExists('glpi_plugin_secgood_things')) {
        $DB->doQuery('CREATE TABLE glpi_plugin_secgood_things (id int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, name varchar(255))');
    }
    if (countElementsInTable('glpi_profilerights', ['name' => 'plugin_secgood']) === 0) {
        ProfileRight::addProfileRights(['plugin_secgood']);
        // Droit donné au profil Super-Admin : l'entrée de menu et les pages s'ouvrent pour lui (issue #23).
        ProfileRight::updateProfileRights(4, ['plugin_secgood' => ALLSTANDARDRIGHT]);
    }
    // Donnée du plugin dans une table du cœur (comme un suivi ou une note sur ses objets).
    $DB->insert('glpi_notepads', ['itemtype' => 'PluginSecgoodThing', 'items_id' => 1, 'content' => 'note']);
    // Secrets chiffrés par GLPIKey, déclarés dans setup.php (contrôle « secured ») : rechiffrés par
    // security:change_key. La configuration déclarée est chiffrée par GLPI à l'enregistrement.
    if (!$DB->tableExists('glpi_plugin_secgood_connections')) {
        $DB->doQuery('CREATE TABLE glpi_plugin_secgood_connections (id int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, api_key text)');
    }
    $DB->insert('glpi_plugin_secgood_connections', ['api_key' => (new GLPIKey())->encrypt('valeur-de-test')]);
    $DB->insert('glpi_plugin_secgood_connections', ['api_key' => plugin_secgood_seal('valeur-de-test')]);
    Config::setConfigurationValues('plugin:secgood', ['token' => 'valeur-de-test']);

    return true;
}

function plugin_secgood_uninstall(): bool
{
    global $DB;

    $migration = new Migration(PLUGIN_SECGOOD_VERSION);
    ProfileRight::deleteProfileRights(["plugin_secgood"]);
    $DB->delete("glpi_notepads", ["itemtype" => ["LIKE", "PluginSecgood%"]]);
    $migration->dropTable("glpi_plugin_secgood_things");
    $migration->dropTable("glpi_plugin_secgood_connections");
    Config::deleteConfigurationValues('plugin:secgood', ['token']);
    $migration->executeMigration();

    return true;
}

function plugin_secgood_seal(string $value): string
{
    return (new GLPIKey())->encrypt($value);
}
