# WordPress Automation MVP

Two local MVPs on one Docker Compose stack:

1. **MainWP central management** — apply general settings to several WordPress sites from one MainWP Dashboard (Free), with a custom Dashboard extension and a companion plugin on each child site.
2. **Wayback recovery** — a Python CLI that recovers authorised articles from the Wayback Machine and imports them as WordPress drafts.

The plan and its stages are in [docs/MVP-Implementation-Plan-v3.md](docs/MVP-Implementation-Plan-v3.md).

## Status

- Infrastructure: MySQL 8.4, Nginx proxy, MainWP Dashboard and three child sites (site01-03), installed and connected by `setup.ps1`.
- Stage 1, MainWP spike: passed. The Dashboard extension changes a child site's tagline through the companion plugin and reads it back.
- Stage 3, Site settings page: shows what each child site holds and changes it on one site or several, across General, Writing, Reading, Discussion, Media and Permalinks. Tested end to end on three sites with `scripts\test-settings-page.ps1` (about 5 minutes; it stops and starts site01 and site03). Open http://mainwp.test/wp-admin/admin.php?page=Extensions-Company-Mainwp-Extension. Still to do: deploying the companion plugin through MainWP's ZIP upload, and a look at the page in a real browser.
- Stage 1, Wayback spike: waiting for a source domain.

## Requirements

- Docker Desktop with Compose
- Windows PowerShell 5.1 or PowerShell 7

## Start

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\setup.ps1
```

The script creates `.env` with random passwords on the first run, starts the containers and installs WordPress, MainWP and the theme. It is safe to run again.

Then add this line to `C:\Windows\System32\drivers\etc\hosts` as Administrator:

```text
127.0.0.1 mainwp.test site01.test site02.test site03.test
```

| URL | Role |
|---|---|
| http://mainwp.test/wp-admin/ | MainWP Dashboard |
| http://site01.test/wp-admin/ | Child site 01 |

Sign in with `WP_ADMIN_USER` and `WP_ADMIN_PASSWORD` from `.env`.

## Stop and reset

```powershell
docker compose stop        # keep data
docker compose down        # remove containers, keep data
docker compose down -v     # remove everything, including databases
```

The MySQL init script only runs on an empty data volume.

## WP-CLI

```powershell
docker compose run --rm wpcli-site01 wp plugin list
docker compose run --rm wpcli-mainwp wp plugin list
```
