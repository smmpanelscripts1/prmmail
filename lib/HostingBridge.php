<?php

namespace PrmMail;

use Throwable;

/**
 * Soft link to prmhosting — optional, never hard-depends.
 */
class HostingBridge
{
    public static function available(): bool
    {
        try {
            $path = '/blueprint_extensions/prmhosting/lib/EdgeRouter.php';
            if (!class_exists(\PrmHosting\EdgeRouter::class) && is_file($path)) {
                require_once '/blueprint_extensions/prmhosting/lib/Settings.php';
                require_once $path;
                require_once '/blueprint_extensions/prmhosting/lib/HostingService.php';
            }

            return class_exists(\PrmHosting\EdgeRouter::class);
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Domains currently routed on edge (hosting sites).
     *
     * @return list<array{domain:string,uuid_short:?string,server_names:string}>
     */
    public static function hostingDomains(): array
    {
        if (!self::available()) {
            return [];
        }
        try {
            $out = [];
            foreach (\PrmHosting\EdgeRouter::listVhosts() as $row) {
                $domain = strtolower((string) ($row['domain'] ?? ''));
                if ($domain === '') {
                    continue;
                }
                $out[] = [
                    'domain' => $domain,
                    'uuid_short' => $row['uuid_short'] ?? null,
                    'server_names' => (string) ($row['server_names'] ?? ''),
                    'aliases' => $row['aliases'] ?? [],
                ];
            }

            return $out;
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Import hosting primary domains into prmmail domain list (merge).
     *
     * @return array{ok:bool,added:int,domains:array}
     */
    public static function importDomains(): array
    {
        $cfg = Settings::get();
        $existing = Settings::normalizeDomains($cfg['domains'] ?? []);
        $have = [];
        foreach ($existing as $row) {
            $have[$row['domain']] = true;
        }
        $added = 0;
        foreach (self::hostingDomains() as $h) {
            $d = $h['domain'];
            if (isset($have[$d])) {
                continue;
            }
            $existing[] = [
                'domain' => $d,
                'server_uuid' => $h['uuid_short'] ?? null,
                'note' => 'hosting import',
            ];
            $have[$d] = true;
            $added++;
        }
        $cfg['domains'] = $existing;
        Settings::put($cfg);

        return ['ok' => true, 'added' => $added, 'domains' => Settings::get()['domains']];
    }
}
