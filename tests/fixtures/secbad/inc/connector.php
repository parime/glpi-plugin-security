<?php

// SPDX-License-Identifier: GPL-3.0-or-later

// Défaut volontaire (issue #68) : client Guzzle importé, appelé sous son nom court sans consulter
// la liste d'adresses autorisées de l'administrateur (GLPI_SERVERSIDE_URL_ALLOWLIST).
use GuzzleHttp\Client;

final class PluginSecbadImportedClient
{
    public static function fetch(string $url): string
    {
        $client = new Client(['timeout' => 5]);

        return (string) $client->request('GET', $url)->getBody();
    }
}
