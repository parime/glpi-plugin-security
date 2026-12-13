<?php

// SPDX-License-Identifier: GPL-3.0-or-later

// Défauts volontaires : export CSV sans neutralisation des formules, appel HTTP sortant qui ignore
// la liste d'adresses autorisées de l'administrateur (GLPI_SERVERSIDE_URL_ALLOWLIST).
function plugin_secbad_export_csv($fh, array $rows): void
{
    fputcsv($fh, ['Nom', 'Commentaire'], ';');
    foreach ($rows as $row) {
        fputcsv($fh, [$row['name'], $row['comment']], ';');
    }
}

final class PluginSecbadConnector
{
    public static function fetch(string $url): string
    {
        $client = Toolbox::getGuzzleClient(['timeout' => 5]);

        return (string) $client->request('GET', $url)->getBody();
    }
}
