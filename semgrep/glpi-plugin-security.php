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

// Issue #68 : un appel cité dans un commentaire ou un docblock ne compte pas, ni pour signaler ni
// pour rassurer ; un vrai appel qui suit un commentaire reste signalé.
final class DemoCommentsWithoutAllowlist
{
    public function fetch(string $url): string
    {
        // Toolbox::isUrlSafe() cité en commentaire ne protège pas la classe.
        /* curl_init( et Toolbox::getGuzzleClient( dans un commentaire : rien à signaler ici. */
        // ruleid: glpi-outgoing-http-without-url-allowlist
        $multi = curl_multi_init();
        // ruleid: glpi-outgoing-http-without-url-allowlist
        $raw = \Toolbox::callCurl($url);
        // ruleid: glpi-outgoing-http-without-url-allowlist
        $guzzle = new \GuzzleHttp\Client(['base_uri' => $url]);
        // ruleid: glpi-outgoing-http-without-url-allowlist
        $glpi12 = new HttpClient(self::class);
        // ruleid: glpi-outgoing-http-without-url-allowlist
        $unknown = new Client(['base_uri' => $url]);

        return $raw . get_class($guzzle) . get_class($glpi12) . get_class($unknown) . (string) $multi;
    }
}

/**
 * Enveloppe HTTP : en GLPI 11 (Toolbox::getGuzzleClient()), sinon curl_init() ; la phrase précède
 * une classe sûre et ne doit pas être signalée.
 */
final class DemoDocblockWithAllowlist
{
    public function fetch(string $url): string
    {
        if (method_exists(\Toolbox::class, 'isUrlSafe') && !\Toolbox::isUrlSafe($url)) {
            return '';
        }
        // ok: glpi-outgoing-http-without-url-allowlist
        $client = \Toolbox::getGuzzleClient(['allow_redirects' => false]);

        return (string) $client->request('GET', $url)->getBody();
    }
}

use GuzzleHttp\Client as GuzzleAlias;

final class DemoGuzzleAliasWithoutAllowlist
{
    public function fetch(string $url): string
    {
        // ruleid: glpi-outgoing-http-without-url-allowlist
        $client = new GuzzleAlias(['timeout' => 5]);

        return (string) $client->request('GET', $url)->getBody();
    }
}

use Vendor\Vault\UnAutreClient as Client;

// Client désigne ici une autre classe, dont les appels passent par une enveloppe sûre.
final class DemoOtherClientAlias
{
    public function vault(string $token): object
    {
        // ok: glpi-outgoing-http-without-url-allowlist
        return new Client($token);
    }
}

// Issue #71 : Toolbox::callCurl() avec check_url_safeness à true (5e argument littéral) : GLPI 11
// appelle lui-même Toolbox::isUrlSafe() sur l'adresse et sur chaque cible de redirection.
final class DemoCallCurlCheckedByGlpi
{
    public function fetch(string $url, bool $check): string
    {
        $msg = '';
        $err = '';
        // ok: glpi-outgoing-http-without-url-allowlist
        $checked = \Toolbox::callCurl($url, [], $msg, $err, true);
        // ok: glpi-outgoing-http-without-url-allowlist
        $checkedShort = Toolbox::callCurl($url, [], $msg, $err, true, $info);
        // ruleid: glpi-outgoing-http-without-url-allowlist
        $unchecked = \Toolbox::callCurl($url, [], $msg, $err, false);
        // ruleid: glpi-outgoing-http-without-url-allowlist
        $variable = \Toolbox::callCurl($url, [], $msg, $err, $check);

        return $checked . $checkedShort . $unchecked . $variable;
    }
}

// parime/glpi-plugin-template#37 : une sauvegarde ou un export ne contient jamais un secret en
// clair ; la valeur chiffrée par la clé GLPI est copiée telle quelle.
final class DemoBackupSecrets
{
    public function export(string $path, array $row, $handle): void
    {
        $glpikey = new GLPIKey();
        $clear = $glpikey->decrypt($row['password']);
        // ruleid: glpi-decrypted-secret-written-to-file
        file_put_contents($path, json_encode(['password' => $clear]));
        // ruleid: glpi-decrypted-secret-written-to-file
        fwrite($handle, (new GLPIKey())->decrypt($row['api_key']) . "\n");
        // ruleid: glpi-decrypted-secret-written-to-file
        gzwrite($handle, 'token=' . $glpikey->decrypt($row['token']));
        // ruleid: glpi-decrypted-secret-written-to-file, glpi-csv-cell-not-neutralized
        fputcsv($handle, ['secret', $clear]);
        // ok: glpi-decrypted-secret-written-to-file
        file_put_contents($path, json_encode(['password' => $row['password']]));
        // ok: glpi-decrypted-secret-written-to-file
        fwrite($handle, $row['name'] . "\n");
    }

    public function restore(array $values): void
    {
        $glpikey = new \GLPIKey();
        // ok: glpi-decrypted-secret-written-to-file
        Config::setConfigurationValues('plugin:demo', ['smtp_password' => $glpikey->decrypt($values['smtp_password'])]);
    }
}

// can($id, droit) applique le droit du profil et celui de l'élément.
final class DemoItemRights extends CommonDBTM
{
    public function actions(CommonDBTM $item, ?Ticket $ticket): array
    {
        return [
            // ruleid: glpi-item-right-without-can
            'edit'   => $item->canUpdateItem(),
            // ruleid: glpi-item-right-without-can
            'ticket' => $ticket !== null && $ticket->canViewItem(),
            // ok: glpi-item-right-without-can
            'view'   => $item->can($item->getID(), READ),
            // ok: glpi-item-right-without-can
            'both'   => $item::canUpdate() && $item->canUpdateItem(),
        ];
    }

    public function refuse(CommonDBTM $item): bool
    {
        // ruleid: glpi-item-right-without-can
        if (!$item->canUpdateItem()) {
            return true;
        }
        // ok: glpi-item-right-without-can
        return !$this->canUpdateItem();
    }

    public function guarded(CommonDBTM $item): bool
    {
        if (!$item::canView()) {
            return false;
        }
        // ok: glpi-item-right-without-can
        return $item->canViewItem();
    }

    public function canViewItem(): bool
    {
        // ok: glpi-item-right-without-can
        return $this->parentItem()->canViewItem();
    }

    public function canUpdateItem(): bool
    {
        // ok: glpi-item-right-without-can
        return parent::canUpdateItem() && $this->parentItem()->canUpdateItem();
    }
}
