<?php

namespace PrmMail;

class DnsHints
{
    /**
     * @return list<array{type:string,name:string,value:string,note:string}>
     */
    public static function forDomain(string $domain): array
    {
        $domain = strtolower(trim($domain));
        $cfg = Settings::get();
        $mode = (string) ($cfg['mode'] ?? 'relay');
        $spfInclude = trim((string) ($cfg['dns']['spf_include'] ?? ''));
        $dmarcRua = trim((string) ($cfg['dns']['dmarc_rua'] ?? ''));
        if ($dmarcRua === '') {
            $dmarcRua = 'mailto:dmarc@' . $domain;
        }

        $rows = [];

        if ($mode === 'full' && !empty($cfg['full']['mx_host'])) {
            $rows[] = [
                'type' => 'MX',
                'name' => '@',
                'value' => '10 ' . $cfg['full']['mx_host'],
                'note' => 'Inbound mail (full mode)',
            ];
        } else {
            $rows[] = [
                'type' => 'MX',
                'name' => '@',
                'value' => '(relay modunda genelde gerekmez — sağlayıcıya göre)',
                'note' => 'Outbound-only relay: MX şart değil. Gelen kutu için full mode + MX.',
            ];
        }

        $spf = 'v=spf1';
        if ($spfInclude !== '') {
            $spf .= ' include:' . $spfInclude;
        } else {
            $spf .= ' ~all';
            // Soft hint when include empty
        }
        if ($spfInclude !== '' && !str_contains($spf, 'all')) {
            $spf .= ' ~all';
        }
        $rows[] = [
            'type' => 'TXT',
            'name' => '@',
            'value' => $spf,
            'note' => 'SPF — relay sağlayıcı include ekle (örn. _spf.google.com / amazonses.com)',
        ];

        $rows[] = [
            'type' => 'TXT',
            'name' => '_dmarc',
            'value' => 'v=DMARC1; p=none; rua=' . $dmarcRua,
            'note' => 'DMARC — önce p=none ile izle, sonra quarantine/reject',
        ];

        $rows[] = [
            'type' => 'TXT',
            'name' => 'default._domainkey',
            'value' => '(DKIM public key — relay panelinden kopyala)',
            'note' => 'DKIM — SES/SendGrid/Mailgun domain verify ekranı',
        ];

        return $rows;
    }
}
