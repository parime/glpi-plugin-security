<?php

// SPDX-License-Identifier: GPL-3.0-or-later

// Plugin de test de glpi-plugin-security (version correcte).
define('PLUGIN_SECGOOD_VERSION', '1.0.0');

function plugin_version_secgood(): array
{
    return [
        'name'         => 'secgood',
        'version'      => PLUGIN_SECGOOD_VERSION,
        'author'       => 'glpi-plugin-security',
        'license'      => 'GPL-3.0-or-later',
        'requirements' => ['glpi' => ['min' => '11.0.0', 'max' => '12.99.99']],
    ];
}

function plugin_secgood_check_prerequisites(): bool
{
    return true;
}

function plugin_secgood_check_config($verbose = false): bool
{
    return true;
}

function plugin_init_secgood(): void
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS['csrf_compliant']['secgood'] = true;
    Plugin::registerClass(PluginSecgoodThing::class, ['addtabon' => ['Computer']]);
    Plugin::registerClass(PluginSecgoodProfile::class, ['addtabon' => ['Profile']]);
    // Une seule entrée de menu d'usage (charte commune).
    $PLUGIN_HOOKS['menu_toadd']['secgood'] = ['tools' => [PluginSecgoodThing::class]];
    // Réglages dans la page de configuration (Configuration > Plugins), sans exploitation (issue #22).
    $PLUGIN_HOOKS['config_page']['secgood'] = 'front/config.php';
    // Secrets chiffrés par GLPIKey : rechiffrés par « php bin/console security:change_key ».
    $PLUGIN_HOOKS[\Glpi\Plugin\Hooks::SECURED_FIELDS]['secgood'] = ['glpi_plugin_secgood_connections.api_key'];
    $PLUGIN_HOOKS[\Glpi\Plugin\Hooks::SECURED_CONFIGS]['secgood'] = ['token'];
}
