<?php

namespace PrmMail;

use Illuminate\Support\Facades\DB;
use Throwable;

class Settings
{
    public const KEY = 'prmmail::config';

    public static function defaults(): array
    {
        return [
            'enabled' => false,
            // relay = dış SMTP (SES/SendGrid/Mailgun…); full = ileride docker-mailserver
            'mode' => 'relay',
            'relay' => [
                'host' => '',
                'port' => 587,
                'encryption' => 'tls', // tls|ssl|none
                'username' => '',
                'password' => '',
                'from_email' => '',
                'from_name' => 'Peto Mail',
            ],
            'full' => [
                'note' => 'Inbound/full stack V2 — docker-mailserver compose ayrı.',
                'mx_host' => '',
                'imap_host' => '',
                'smtp_host' => '',
            ],
            'domains' => [],
            'limits' => [
                'mailboxes_per_domain' => 50,
                'default_quota_mb' => 1024,
            ],
            'dns' => [
                'spf_include' => '',
                'dmarc_rua' => '',
            ],
        ];
    }

    public static function get(): array
    {
        $defaults = self::defaults();
        try {
            $row = DB::table('settings')->where('key', self::KEY)->first();
            if (!$row) {
                return $defaults;
            }
            try {
                $parsed = unserialize($row->value);
            } catch (Throwable $e) {
                $parsed = json_decode((string) $row->value, true);
            }
            if (!is_array($parsed)) {
                return $defaults;
            }

            return self::merge($defaults, $parsed);
        } catch (Throwable $e) {
            return $defaults;
        }
    }

    public static function put(array $config): array
    {
        $current = self::get();
        // Don't wipe relay password if blank on save.
        if (isset($config['relay']) && is_array($config['relay'])) {
            $pass = (string) ($config['relay']['password'] ?? '');
            if ($pass === '' && !empty($current['relay']['password'])) {
                $config['relay']['password'] = $current['relay']['password'];
            }
        }
        $merged = self::merge(self::defaults(), $config);
        $merged['mode'] = in_array($merged['mode'] ?? '', ['relay', 'full', 'disabled'], true)
            ? $merged['mode']
            : 'relay';
        $merged['domains'] = self::normalizeDomains($merged['domains'] ?? []);
        DB::table('settings')->updateOrInsert(
            ['key' => self::KEY],
            ['value' => serialize($merged)]
        );

        return self::get();
    }

    public static function isActive(): bool
    {
        $cfg = self::get();

        return !empty($cfg['enabled']) && ($cfg['mode'] ?? '') !== 'disabled';
    }

    /**
     * @param mixed $raw
     * @return list<array{domain:string,server_uuid:?string,note:string}>
     */
    public static function normalizeDomains($raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        $seen = [];
        foreach ($raw as $row) {
            if (is_string($row)) {
                $domain = strtolower(trim($row));
                $serverUuid = null;
                $note = '';
            } else {
                $domain = strtolower(trim((string) ($row['domain'] ?? '')));
                $serverUuid = isset($row['server_uuid']) && $row['server_uuid'] !== ''
                    ? (string) $row['server_uuid']
                    : null;
                $note = trim((string) ($row['note'] ?? ''));
            }
            if ($domain === '' || !preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', $domain)) {
                continue;
            }
            if (isset($seen[$domain])) {
                continue;
            }
            $seen[$domain] = true;
            $out[] = [
                'domain' => $domain,
                'server_uuid' => $serverUuid,
                'note' => $note,
            ];
        }

        return $out;
    }

    public static function publicConfig(): array
    {
        $cfg = self::get();
        $relay = $cfg['relay'] ?? [];
        unset($relay['password']);
        $relay['password_set'] = !empty($cfg['relay']['password']);

        return [
            'enabled' => !empty($cfg['enabled']),
            'mode' => $cfg['mode'] ?? 'relay',
            'relay' => $relay,
            'full' => $cfg['full'] ?? [],
            'domains' => $cfg['domains'] ?? [],
            'limits' => $cfg['limits'] ?? [],
            'dns' => $cfg['dns'] ?? [],
            'active' => self::isActive(),
        ];
    }

    private static function merge(array $base, array $over): array
    {
        foreach ($over as $key => $value) {
            if (is_array($value) && isset($base[$key]) && is_array($base[$key]) && self::isAssoc($base[$key])) {
                $base[$key] = self::merge($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }

        return $base;
    }

    private static function isAssoc(array $arr): bool
    {
        if ($arr === []) {
            return true;
        }

        return array_keys($arr) !== range(0, count($arr) - 1);
    }
}
