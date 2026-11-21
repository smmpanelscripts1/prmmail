<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Middleware\Api\Client\Server\AuthenticateServerAccess;
use Pterodactyl\Models\Server;

$lib = '/blueprint_extensions/prmmail/lib';
foreach (['Settings.php', 'MailboxStore.php', 'DnsHints.php', 'HostingBridge.php', 'RelayTester.php'] as $file) {
    $path = $lib . '/' . $file;
    if (is_file($path)) {
        require_once $path;
    }
}

Route::middleware([AuthenticateServerAccess::class])->group(function () {
    Route::get('/servers/{server}/mail/status', function (Server $server) {
        $cfg = \PrmMail\Settings::publicConfig();

        return response()->json([
            'available' => true,
            'active' => \PrmMail\Settings::isActive(),
            'mode' => $cfg['mode'] ?? 'relay',
            'domains' => $cfg['domains'] ?? [],
            'mailboxes' => \PrmMail\MailboxStore::listPublic(null, $server->uuidShort)
                ?: \PrmMail\MailboxStore::listPublic(null, $server->uuid),
        ]);
    });

    Route::get('/servers/{server}/mail/mailboxes', function (Server $server) {
        if (!\PrmMail\Settings::isActive()) {
            return response()->json(['error' => 'prmmail kapalı'], 403);
        }
        $byShort = \PrmMail\MailboxStore::listPublic(null, $server->uuidShort);
        $byUuid = \PrmMail\MailboxStore::listPublic(null, $server->uuid);

        return response()->json([
            'mailboxes' => $byShort !== [] ? $byShort : $byUuid,
        ]);
    });

    Route::post('/servers/{server}/mail/mailboxes', function (Request $request, Server $server) {
        if (!\PrmMail\Settings::isActive()) {
            return response()->json(['error' => 'prmmail kapalı'], 403);
        }
        $payload = $request->all();
        if (empty($payload['server_uuid'])) {
            $payload['server_uuid'] = $server->uuidShort;
        }
        $result = \PrmMail\MailboxStore::create($payload);
        if (empty($result['ok'])) {
            return response()->json(['error' => $result['error'] ?? 'hata'], 422);
        }

        return response()->json($result);
    });

    Route::get('/servers/{server}/mail/dns/{domain}', function (Server $server, string $domain) {
        $domain = strtolower(trim($domain));
        if (!preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', $domain)) {
            return response()->json(['error' => 'geçersiz domain'], 422);
        }

        return response()->json([
            'domain' => $domain,
            'records' => \PrmMail\DnsHints::forDomain($domain),
        ]);
    })->where('domain', '.+');
});
