<?php

namespace PrmMail;

use Throwable;

class RelayTester
{
    /**
     * Lightweight SMTP handshake + AUTH check (no message body required).
     *
     * @return array{ok:bool,detail:string,steps:list<string>}
     */
    public static function testConnection(): array
    {
        $cfg = Settings::get();
        $relay = $cfg['relay'] ?? [];
        $host = trim((string) ($relay['host'] ?? ''));
        $port = (int) ($relay['port'] ?? 587);
        $enc = strtolower((string) ($relay['encryption'] ?? 'tls'));
        $user = (string) ($relay['username'] ?? '');
        $pass = (string) ($relay['password'] ?? '');
        $steps = [];

        if ($host === '' || $port < 1) {
            return ['ok' => false, 'detail' => 'relay host/port boş', 'steps' => $steps];
        }

        $remote = ($enc === 'ssl' ? 'ssl://' : '') . $host;
        $errno = 0;
        $errstr = '';
        $fp = @fsockopen($remote, $port, $errno, $errstr, 8);
        if (!$fp) {
            return ['ok' => false, 'detail' => "bağlantı yok: {$errstr} ({$errno})", 'steps' => $steps];
        }
        stream_set_timeout($fp, 8);
        $banner = self::read($fp);
        $steps[] = 'banner: ' . trim($banner);

        self::write($fp, 'EHLO peto-prmmail.local');
        $ehlo = self::read($fp);
        $steps[] = 'EHLO: ' . strtok($ehlo, "\n");

        if ($enc === 'tls' && stripos($ehlo, 'STARTTLS') !== false) {
            self::write($fp, 'STARTTLS');
            $tls = self::read($fp);
            $steps[] = 'STARTTLS: ' . trim($tls);
            if (!str_starts_with(trim($tls), '220')) {
                fclose($fp);

                return ['ok' => false, 'detail' => 'STARTTLS başarısız', 'steps' => $steps];
            }
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                fclose($fp);

                return ['ok' => false, 'detail' => 'TLS handshake başarısız', 'steps' => $steps];
            }
            self::write($fp, 'EHLO peto-prmmail.local');
            $ehlo2 = self::read($fp);
            $steps[] = 'EHLO(tls): ' . strtok($ehlo2, "\n");
        }

        if ($user !== '') {
            self::write($fp, 'AUTH LOGIN');
            $steps[] = 'AUTH LOGIN: ' . trim(self::read($fp));
            self::write($fp, base64_encode($user));
            $steps[] = 'USER: ' . trim(self::read($fp));
            self::write($fp, base64_encode($pass));
            $auth = trim(self::read($fp));
            $steps[] = 'PASS: ' . $auth;
            if (!str_starts_with($auth, '235')) {
                self::write($fp, 'QUIT');
                fclose($fp);

                return ['ok' => false, 'detail' => 'AUTH başarısız: ' . $auth, 'steps' => $steps];
            }
        }

        self::write($fp, 'QUIT');
        fclose($fp);

        return ['ok' => true, 'detail' => 'SMTP relay erişilebilir' . ($user !== '' ? ' (AUTH OK)' : ''), 'steps' => $steps];
    }

    /**
     * @return array{ok:bool,detail:string}
     */
    public static function sendTest(string $to): array
    {
        $to = trim($to);
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'detail' => 'geçersiz alıcı'];
        }
        $cfg = Settings::get();
        $relay = $cfg['relay'] ?? [];
        $from = trim((string) ($relay['from_email'] ?? ''));
        if ($from === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'detail' => 'from_email ayarla'];
        }

        $conn = self::testConnection();
        if (!$conn['ok']) {
            return ['ok' => false, 'detail' => 'önce bağlantı: ' . $conn['detail']];
        }

        try {
            $host = trim((string) $relay['host']);
            $port = (int) ($relay['port'] ?? 587);
            $enc = strtolower((string) ($relay['encryption'] ?? 'tls'));
            $user = (string) ($relay['username'] ?? '');
            $pass = (string) ($relay['password'] ?? '');
            $fromName = (string) ($relay['from_name'] ?? 'Peto Mail');

            $remote = ($enc === 'ssl' ? 'ssl://' : '') . $host;
            $fp = @fsockopen($remote, $port, $errno, $errstr, 8);
            if (!$fp) {
                return ['ok' => false, 'detail' => $errstr];
            }
            stream_set_timeout($fp, 12);
            self::read($fp);
            self::write($fp, 'EHLO peto-prmmail.local');
            $ehlo = self::read($fp);
            if ($enc === 'tls' && stripos($ehlo, 'STARTTLS') !== false) {
                self::write($fp, 'STARTTLS');
                self::read($fp);
                stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                self::write($fp, 'EHLO peto-prmmail.local');
                self::read($fp);
            }
            if ($user !== '') {
                self::write($fp, 'AUTH LOGIN');
                self::read($fp);
                self::write($fp, base64_encode($user));
                self::read($fp);
                self::write($fp, base64_encode($pass));
                $auth = trim(self::read($fp));
                if (!str_starts_with($auth, '235')) {
                    fclose($fp);

                    return ['ok' => false, 'detail' => 'AUTH: ' . $auth];
                }
            }
            self::write($fp, 'MAIL FROM:<' . $from . '>');
            $mf = trim(self::read($fp));
            if (!str_starts_with($mf, '250')) {
                fclose($fp);

                return ['ok' => false, 'detail' => 'MAIL FROM: ' . $mf];
            }
            self::write($fp, 'RCPT TO:<' . $to . '>');
            $rcpt = trim(self::read($fp));
            if (!str_starts_with($rcpt, '250') && !str_starts_with($rcpt, '251')) {
                fclose($fp);

                return ['ok' => false, 'detail' => 'RCPT TO: ' . $rcpt];
            }
            self::write($fp, 'DATA');
            self::read($fp);
            $subject = 'Peto prmmail test';
            $body = "Subject: {$subject}\r\nFrom: {$fromName} <{$from}>\r\nTo: <{$to}>\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nprmmail relay test @ " . date('c') . "\r\n.\r\n";
            fwrite($fp, $body);
            $data = trim(self::read($fp));
            self::write($fp, 'QUIT');
            fclose($fp);
            if (!str_starts_with($data, '250')) {
                return ['ok' => false, 'detail' => 'DATA: ' . $data];
            }

            return ['ok' => true, 'detail' => 'test mail gönderildi → ' . $to];
        } catch (Throwable $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        }
    }

    private static function write($fp, string $line): void
    {
        fwrite($fp, $line . "\r\n");
    }

    private static function read($fp): string
    {
        $data = '';
        while (!feof($fp)) {
            $line = fgets($fp, 515);
            if ($line === false) {
                break;
            }
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
            if (!isset($line[3])) {
                break;
            }
        }

        return $data;
    }
}
