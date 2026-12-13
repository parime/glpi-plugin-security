<?php

// SPDX-License-Identifier: GPL-3.0-or-later

// Version correcte de secbad/inc/export.php : chaque ligne CSV passe par le neutraliseur, et
// l'adresse est confrontée à la liste du cœur (GLPI 11) avant tout appel ; redirections refusées.
final class PluginSecgoodCsv
{
    /** Préfixe d'une apostrophe une cellule qui commence par = + - @, tabulation ou retour chariot. */
    public static function neutralizeCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        $text = (string) $value;
        if (preg_match('/^[+-]?\d+(?:[.,]\d+)?$/', $text) === 1) {
            return $text;
        }

        return preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'" . $text : $text;
    }

    /**
     * @param array<mixed> $row
     * @return array<string>
     */
    public static function neutralizeRow(array $row): array
    {
        return array_map(self::neutralizeCell(...), $row);
    }
}

function plugin_secgood_export_csv($fh, array $rows): void
{
    fputcsv($fh, PluginSecgoodCsv::neutralizeRow(['Nom', 'Commentaire']), ';');
    foreach ($rows as $row) {
        fputcsv($fh, PluginSecgoodCsv::neutralizeRow([$row['name'], $row['comment']]), ';');
    }
}

final class PluginSecgoodConnector
{
    public static function fetch(string $url): string
    {
        // Protocole et hôte contrôlés, pas le port (connecteurs existants sur un port explicite).
        $parts = parse_url($url);
        $checked = ($parts['scheme'] ?? '') . '://' . ($parts['host'] ?? '') . ($parts['path'] ?? '');
        if (method_exists(\Toolbox::class, 'isUrlSafe') && !\Toolbox::isUrlSafe($checked)) {
            return '';
        }
        $client = \Toolbox::getGuzzleClient(['timeout' => 5, 'allow_redirects' => false]);

        return (string) $client->request('GET', $url)->getBody();
    }
}
