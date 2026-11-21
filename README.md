# PRM Mail

Opsiyonel Blueprint eklentisi — **prmhosting’den ayrı**. Mail istemeyen kurulumlar eklentiyi yüklemez / kapalı bırakır.

## Version

`1.0.0`

## Modlar

| Mode | Ne yapar |
|------|----------|
| `relay` | Dış SMTP (SES / SendGrid / Mailgun…). Outbound + mailbox envanteri + DNS ipuçları |
| `full` | (V2) Inbound + docker-mailserver — şimdilik stub |
| `disabled` | Kapalı |

## Özellikler (V1)

- Admin: relay ayarları, bağlantı / test mail
- Domain listesi + **Hosting’den aktar** (`prmhosting` EdgeRouter soft bridge)
- Mailbox CRUD (şifre bcrypt; plaintext saklanmaz)
- Domain başına DNS checklist (SPF / DKIM / DMARC / MX notları)
- Client API: `/api/client/extensions/prmmail/servers/{server}/mail/...`

## Install

```bash
cd /blueprint_extensions/prmmail
zip -r ../prmmail.blueprint . -x '*.git*'
cp ../prmmail.blueprint /app/prmmail.blueprint
blueprint -install prmmail
```

## Not

Relay modunda mailbox kaydı panel envanteridir. Gerçek gönderim relay SMTP üzerinden; gelen kutu için full stack (V2) gerekir.
