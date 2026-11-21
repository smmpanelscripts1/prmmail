<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Middleware\AdminAuthenticate;

$prmMailLoad = static function (): void {
    $base = '/blueprint_extensions/prmmail/lib';
    foreach (['Settings.php', 'MailboxStore.php', 'DnsHints.php', 'HostingBridge.php', 'RelayTester.php'] as $file) {
        $path = $base . '/' . $file;
        if (is_file($path)) {
            require_once $path;
        }
    }
};

$prmMailLoad();

Route::middleware(['auth', AdminAuthenticate::class])->group(function () use ($prmMailLoad) {
    Route::get('/status', function () use ($prmMailLoad) {
        $prmMailLoad();

        return response()->json([
            'config' => \PrmMail\Settings::publicConfig(),
            'mailboxes' => \PrmMail\MailboxStore::listPublic(),
            'hosting' => [
                'available' => \PrmMail\HostingBridge::available(),
                'domains' => \PrmMail\HostingBridge::hostingDomains(),
            ],
            'mailbox_count' => count(\PrmMail\MailboxStore::all()),
        ]);
    });

    Route::get('/config', function () use ($prmMailLoad) {
        $prmMailLoad();

        return response()->json(\PrmMail\Settings::publicConfig());
    });

    Route::post('/config', function (Request $request) use ($prmMailLoad) {
        $prmMailLoad();
        $data = $request->all();
        if (!is_array($data)) {
            return response()->json(['message' => 'Invalid'], 422);
        }
        $cfg = \PrmMail\Settings::put($data);

        return response()->json(['ok' => true, 'config' => \PrmMail\Settings::publicConfig()]);
    });

    Route::post('/domains/import-hosting', function () use ($prmMailLoad) {
        $prmMailLoad();

        return response()->json(\PrmMail\HostingBridge::importDomains() + [
            'config' => \PrmMail\Settings::publicConfig(),
        ]);
    });

    Route::get('/dns/{domain}', function (string $domain) use ($prmMailLoad) {
        $prmMailLoad();
        $domain = strtolower(trim($domain));
        if (!preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', $domain)) {
            return response()->json(['error' => 'geçersiz domain'], 422);
        }

        return response()->json([
            'domain' => $domain,
            'records' => \PrmMail\DnsHints::forDomain($domain),
        ]);
    })->where('domain', '.+');

    Route::get('/mailboxes', function (Request $request) use ($prmMailLoad) {
        $prmMailLoad();
        $domain = $request->query('domain');
        $domain = is_string($domain) && $domain !== '' ? $domain : null;

        return response()->json([
            'mailboxes' => \PrmMail\MailboxStore::listPublic($domain),
        ]);
    });

    Route::post('/mailboxes', function (Request $request) use ($prmMailLoad) {
        $prmMailLoad();
        $result = \PrmMail\MailboxStore::create($request->all());
        if (empty($result['ok'])) {
            return response()->json(['error' => $result['error'] ?? 'hata'], 422);
        }

        return response()->json($result);
    });

    Route::post('/mailboxes/{id}', function (Request $request, string $id) use ($prmMailLoad) {
        $prmMailLoad();
        $result = \PrmMail\MailboxStore::update($id, $request->all());
        if (empty($result['ok'])) {
            return response()->json(['error' => $result['error'] ?? 'hata'], 422);
        }

        return response()->json($result);
    });

    Route::delete('/mailboxes/{id}', function (string $id) use ($prmMailLoad) {
        $prmMailLoad();
        $result = \PrmMail\MailboxStore::delete($id);
        if (empty($result['ok'])) {
            return response()->json(['error' => $result['error'] ?? 'hata'], 404);
        }

        return response()->json($result);
    });

    Route::post('/relay/test', function () use ($prmMailLoad) {
        $prmMailLoad();

        return response()->json(\PrmMail\RelayTester::testConnection());
    });

    Route::post('/relay/send-test', function (Request $request) use ($prmMailLoad) {
        $prmMailLoad();
        $to = (string) $request->input('to', '');

        return response()->json(\PrmMail\RelayTester::sendTest($to));
    });
});
