<?php

namespace PrmMail;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class MailboxStore
{
    public const KEY = 'prmmail::mailboxes';

    /**
     * @return list<array<string,mixed>>
     */
    public static function all(): array
    {
        try {
            $row = DB::table('settings')->where('key', self::KEY)->first();
            if (!$row) {
                return [];
            }
            try {
                $parsed = unserialize($row->value);
            } catch (Throwable $e) {
                $parsed = json_decode((string) $row->value, true);
            }

            return is_array($parsed) ? array_values($parsed) : [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * @param list<array<string,mixed>> $rows
     */
    public static function putAll(array $rows): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => self::KEY],
            ['value' => serialize(array_values($rows))]
        );
    }

    /**
     * Public rows (no password hash).
     *
     * @return list<array<string,mixed>>
     */
    public static function listPublic(?string $domain = null, ?string $serverUuid = null): array
    {
        $out = [];
        foreach (self::all() as $row) {
            if ($domain !== null && strtolower((string) ($row['domain'] ?? '')) !== strtolower($domain)) {
                continue;
            }
            if ($serverUuid !== null && (string) ($row['server_uuid'] ?? '') !== $serverUuid) {
                continue;
            }
            $out[] = self::publicRow($row);
        }

        return $out;
    }

    /**
     * @return array{ok:bool,mailbox?:array,error?:string}
     */
    public static function create(array $input): array
    {
        $cfg = Settings::get();
        if (!Settings::isActive()) {
            return ['ok' => false, 'error' => 'prmmail kapalı'];
        }

        $local = strtolower(trim((string) ($input['local_part'] ?? '')));
        $domain = strtolower(trim((string) ($input['domain'] ?? '')));
        $password = (string) ($input['password'] ?? '');
        $serverUuid = isset($input['server_uuid']) && $input['server_uuid'] !== ''
            ? (string) $input['server_uuid']
            : null;
        $quotaMb = (int) ($input['quota_mb'] ?? ($cfg['limits']['default_quota_mb'] ?? 1024));
        $quotaMb = max(50, min(51200, $quotaMb));

        if (!preg_match('/^[a-z0-9._+-]{1,64}$/', $local)) {
            return ['ok' => false, 'error' => 'geçersiz local_part'];
        }
        if (!self::domainAllowed($domain)) {
            return ['ok' => false, 'error' => 'domain prmmail listesinde değil'];
        }
        if (strlen($password) < 8) {
            return ['ok' => false, 'error' => 'şifre en az 8 karakter'];
        }

        $email = $local . '@' . $domain;
        $rows = self::all();
        foreach ($rows as $row) {
            if (strtolower((string) ($row['email'] ?? '')) === $email) {
                return ['ok' => false, 'error' => 'mailbox zaten var'];
            }
        }

        $perDomain = (int) ($cfg['limits']['mailboxes_per_domain'] ?? 50);
        $countDomain = count(array_filter($rows, static fn ($r) => strtolower((string) ($r['domain'] ?? '')) === $domain));
        if ($countDomain >= $perDomain) {
            return ['ok' => false, 'error' => 'domain mailbox limiti dolu'];
        }

        $row = [
            'id' => (string) Str::uuid(),
            'email' => $email,
            'local_part' => $local,
            'domain' => $domain,
            'password_hash' => password_hash($password, PASSWORD_BCRYPT),
            'quota_mb' => $quotaMb,
            'server_uuid' => $serverUuid,
            'enabled' => true,
            'created_at' => time(),
            'updated_at' => time(),
            'note' => trim((string) ($input['note'] ?? '')),
        ];
        $rows[] = $row;
        self::putAll($rows);

        return ['ok' => true, 'mailbox' => self::publicRow($row)];
    }

    /**
     * @return array{ok:bool,mailbox?:array,error?:string}
     */
    public static function update(string $id, array $input): array
    {
        $rows = self::all();
        $found = null;
        foreach ($rows as $i => $row) {
            if ((string) ($row['id'] ?? '') !== $id) {
                continue;
            }
            if (array_key_exists('enabled', $input)) {
                $rows[$i]['enabled'] = (bool) $input['enabled'];
            }
            if (isset($input['quota_mb'])) {
                $rows[$i]['quota_mb'] = max(50, min(51200, (int) $input['quota_mb']));
            }
            if (array_key_exists('note', $input)) {
                $rows[$i]['note'] = trim((string) $input['note']);
            }
            if (array_key_exists('server_uuid', $input)) {
                $rows[$i]['server_uuid'] = $input['server_uuid'] !== '' && $input['server_uuid'] !== null
                    ? (string) $input['server_uuid']
                    : null;
            }
            if (!empty($input['password'])) {
                $pass = (string) $input['password'];
                if (strlen($pass) < 8) {
                    return ['ok' => false, 'error' => 'şifre en az 8 karakter'];
                }
                $rows[$i]['password_hash'] = password_hash($pass, PASSWORD_BCRYPT);
            }
            $rows[$i]['updated_at'] = time();
            $found = $rows[$i];
            break;
        }
        if (!$found) {
            return ['ok' => false, 'error' => 'mailbox yok'];
        }
        self::putAll($rows);

        return ['ok' => true, 'mailbox' => self::publicRow($found)];
    }

    /**
     * @return array{ok:bool,error?:string}
     */
    public static function delete(string $id): array
    {
        $rows = self::all();
        $next = array_values(array_filter($rows, static fn ($r) => (string) ($r['id'] ?? '') !== $id));
        if (count($next) === count($rows)) {
            return ['ok' => false, 'error' => 'mailbox yok'];
        }
        self::putAll($next);

        return ['ok' => true];
    }

    public static function domainAllowed(string $domain): bool
    {
        $domain = strtolower(trim($domain));
        foreach (Settings::get()['domains'] ?? [] as $row) {
            if (strtolower((string) ($row['domain'] ?? '')) === $domain) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public static function publicRow(array $row): array
    {
        return [
            'id' => $row['id'] ?? null,
            'email' => $row['email'] ?? null,
            'local_part' => $row['local_part'] ?? null,
            'domain' => $row['domain'] ?? null,
            'quota_mb' => (int) ($row['quota_mb'] ?? 0),
            'server_uuid' => $row['server_uuid'] ?? null,
            'enabled' => !empty($row['enabled']),
            'created_at' => (int) ($row['created_at'] ?? 0),
            'updated_at' => (int) ($row['updated_at'] ?? 0),
            'note' => $row['note'] ?? '',
        ];
    }
}
