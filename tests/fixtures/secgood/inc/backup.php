<?php

// SPDX-License-Identifier: GPL-3.0-or-later

// Version correcte de secbad/inc/backup.php : la valeur chiffrée par la clé GLPI est copiée telle
// quelle ; seule l'instance qui a la clé la relit.
final class PluginSecgoodBackup
{
    public static function export(string $path, array $row): void
    {
        file_put_contents($path, json_encode($row));
    }

    /** Restauration : déchiffrée en mémoire, rechiffrée par Config du cœur, jamais écrite en clair. */
    public static function restore(array $values): void
    {
        $glpikey = new GLPIKey();
        Config::setConfigurationValues('plugin:secgood', ['smtp_password' => $glpikey->decrypt($values['smtp_password'])]);
    }
}
