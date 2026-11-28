# PRM Mail

Optional mail extension (separate from `prmhosting`).

| Mode | Behavior |
|------|----------|
| `relay` | External SMTP; mailbox inventory + DNS hints |
| `full` | Inbound stack (stub) |
| `disabled` | Off |

Admin: relay settings, domain import from hosting, mailbox CRUD (bcrypt only). Client API: `/api/client/extensions/prmmail/servers/{server}/mail/...`.

## Install

```bash
blueprint -install prmmail
```
