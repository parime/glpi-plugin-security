<?php

// SPDX-License-Identifier: GPL-3.0-or-later

// Version correcte de secbad/inc/connector.php (issue #68) : un docblock qui cite l'appel ne compte
// pas, et Client désigne ici une autre classe, sans appel HTTP direct.
use GlpiPlugin\Secgood\UnAutreClient as Client;

/**
 * Enveloppe HTTP : en GLPI 11, Toolbox::getGuzzleClient() ; l'adresse est d'abord confrontée à la
 * liste du cœur, redirections refusées.
 */
final class PluginSecgoodHttp
{
    public static function fetch(string $url): string
    {
        $parts = parse_url($url);
        $checked = ($parts['scheme'] ?? '') . '://' . ($parts['host'] ?? '') . ($parts['path'] ?? '');
        if (method_exists(\Toolbox::class, 'isUrlSafe') && !\Toolbox::isUrlSafe($checked)) {
            return '';
        }
        $client = \Toolbox::getGuzzleClient(['timeout' => 5, 'allow_redirects' => false]);

        return (string) $client->request('GET', $url)->getBody();
    }
}

final class PluginSecgoodVault
{
    public static function open(string $token): object
    {
        return new Client($token);
    }
}
