<?php

// SPDX-License-Identifier: GPL-3.0-or-later

// Défaut volontaire (parime/glpi-plugin-template#37) : la sauvegarde déchiffre le mot de passe
// avant de l'écrire, le fichier livre l'accès en clair.
final class PluginSecbadBackup
{
    public static function export(string $path, array $row): void
    {
        $glpikey = new GLPIKey();
        $row['password'] = $glpikey->decrypt($row['password']);
        file_put_contents($path, json_encode($row));
    }
}
