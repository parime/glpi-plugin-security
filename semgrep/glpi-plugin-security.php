<?php

// Cas de test des règles de glpi-plugin-security.yml (semgrep --test semgrep/).
// « ruleid: » : la ligne suivante doit être signalée ; « ok: » : elle ne doit pas l'être.

function generatedReports(string $file, int $entity): void
{
    // ruleid: glpi-generated-document-recursive
    (new Document())->add(['name' => 'Rapport', 'entities_id' => $entity, 'is_recursive' => 1, '_filename' => [$file]]);
    // ruleid: glpi-generated-document-recursive
    (new Document())->add(['_filename' => [$file], 'entities_id' => $entity, 'is_recursive' => 1]);
    // ok: glpi-generated-document-recursive
    (new Document())->add(['name' => 'Rapport', 'entities_id' => $entity, 'is_recursive' => 0, '_filename' => [$file]]);
    // ok: glpi-generated-document-recursive
    (new Entity())->update(['id' => $entity, 'is_recursive' => 1]);
}

class PluginDemoNotificationTargetThing extends NotificationTarget
{
    // ruleid: glpi-notification-target-core-id
    public const TARGET_RESPONSIBLE = 1;
    // ok: glpi-notification-target-core-id
    public const TARGET_OWNER = 1140;
    // ok: glpi-notification-target-core-id
    public const MAX_ROWS = 50;
}

class PluginDemoThing extends CommonDBTM
{
    // ok: glpi-notification-target-core-id
    public const TARGET_DAYS = 30;
}

function install($DB, string $query): void
{
    // ruleid: glpi-or-die
    $DB->doQuery($query) or die($DB->error());
    // ok: glpi-or-die
    $DB->doQuery($query);
    // ok: glpi-or-die
    // Plus de « or die($DB->error()) » : doQuery() lève une exception.
    // ruleid: glpi-or-die
    $DB->doQuery($query) || die('Erreur');
}

function messages(array $input): void
{
    // ruleid: glpi-session-message-unescaped-input
    Session::addMessageAfterRedirect(sprintf(__('"%s" is not valid.'), $input['cve_id']), false, ERROR);
    // ruleid: glpi-session-message-unescaped-input
    Session::addMessageAfterRedirect('Unknown: ' . $_POST['name'], false, ERROR);
    // ok: glpi-session-message-unescaped-input
    Session::addMessageAfterRedirect(sprintf(__('"%s" is not valid.'), htmlescape($input['cve_id'])), false, ERROR);
}

function visibility(CommonDBTM $item, int $id): bool
{
    // ruleid: glpi-visibility-from-canviewitem-only
    if ($item->getFromDB($id) && $item->canViewItem()) {
        return true;
    }
    // ok: glpi-visibility-from-canviewitem-only
    return $item->can($id, READ);
}

function vendorAutoload(): void
{
    // ruleid: glpi-unconditional-vendor-autoload
    require_once __DIR__ . '/vendor/autoload.php';
    if (is_readable(__DIR__ . '/vendor/autoload.php')) {
        // ok: glpi-unconditional-vendor-autoload
        require_once __DIR__ . '/vendor/autoload.php';
    }
}

function csvExports($fh, array $row, SplFileObject $file): void
{
    // ruleid: glpi-csv-cell-not-neutralized
    fputcsv($fh, $row, ';');
    // ruleid: glpi-csv-cell-not-neutralized
    fputcsv($fh, ['Nom', $row['comment']], ';', '"', '');
    // ruleid: glpi-csv-cell-not-neutralized
    $file->fputcsv($row);
    // ruleid: glpi-csv-cell-not-neutralized
    fputcsv($fh, array_map('trim', $row));
    // ok: glpi-csv-cell-not-neutralized
    fputcsv($fh, Csv::neutralizeRow($row), ';');
    // ok: glpi-csv-cell-not-neutralized
    fputcsv($fh, Csv::neutralizeRow(['Nom', $row['comment']]), ';', '"', '');
    // ok: glpi-csv-cell-not-neutralized
    $file->fputcsv(\GlpiPlugin\Demo\Csv::neutraliseRow($row));
    // ok: glpi-csv-cell-not-neutralized
    fputcsv($fh, array_map([Csv::class, 'neutralizeCell'], $row));
}

class DemoConnectorWithoutAllowlist
{
    public function fetch(string $url): string
    {
        // ruleid: glpi-outgoing-http-without-url-allowlist
        $client = Toolbox::getGuzzleClient(['timeout' => 5]);

        return (string) $client->request('GET', $url)->getBody();
    }
}

final class DemoCurlWithoutAllowlist
{
    public function fetch(string $url): string
    {
        // ruleid: glpi-outgoing-http-without-url-allowlist
        $ch = curl_init($url);

        return (string) curl_exec($ch);
    }
}

final class DemoConnectorWithAllowlist
{
    public function fetch(string $url): string
    {
        if (method_exists(\Toolbox::class, 'isUrlSafe') && !\Toolbox::isUrlSafe($url)) {
            return '';
        }
        // ok: glpi-outgoing-http-without-url-allowlist
        $client = \Toolbox::getGuzzleClient(['allow_redirects' => false]);
        // ok: glpi-outgoing-http-without-url-allowlist
        $glpi12 = new \Glpi\Toolbox\HttpClient(self::class);

        return (string) $client->request('GET', $url)->getBody() . get_class($glpi12);
    }
}
