# Deployment Guide — GLRS Quotation System

This app is PHP 8 + MySQL. It runs unchanged on XAMPP/LAMP. It can also be
deployed to **Vercel** using a Docker container, or to any PHP-capable host.

---

## Option A — Vercel (Docker container)

Vercel has no native PHP or MySQL, so the app runs inside a container
(FrankenPHP + Caddy) and connects to an **external MySQL** database.

The following files make this work and are already included:

| File               | Purpose                                                             |
| ------------------ | ------------------------------------------------------------------- |
| `Dockerfile.vercel` | FrankenPHP image (PHP 8.4) with the `pdo_mysql` extension          |
| `Caddyfile`         | Web server, document root and blocks access to sensitive folders    |
| `.vercelignore`     | Keeps local-only files out of the upload                            |

Two features were stored in the database so they survive Vercel's ephemeral
filesystem: **PHP sessions** (`SESSION_DRIVER=database`, automatic on Vercel)
and the **uploaded logo** (served back through `logo.php`).

### Steps

1. **Create an external MySQL** and import `database/glrs_quotation.sql`.
   Works with TiDB Cloud, PlanetScale, Aiven, Railway MySQL, or any MySQL 8.
   (The `sessions` and `app_assets` tables are also created automatically on
   first use, so re-importing is only needed to reset the data.)

2. **Push the project to a GitHub repo.**

3. In Vercel: **Add New → Project → import the repo.** Vercel detects the
   Container preset from `Dockerfile.vercel` — no build settings to change.

4. **Add environment variables** (Settings → Environment Variables) for the
   Production and Preview environments:
   - `GLRS_DB_HOST`
   - `GLRS_DB_PORT`
   - `GLRS_DB_NAME`
   - `GLRS_DB_USER`
   - `GLRS_DB_PASS`
   - `GLRS_APP_DEBUG=false`
   - Optional TLS: `GLRS_DB_SSL_CA` (path to the provider CA bundle) and
     `GLRS_DB_SSL_VERIFY`

5. **Deploy.** Open the deployment URL — you should land on the sign-in page.

6. **Change the admin password** (default: `admin` / `admin123`).

### Notes and limits on Vercel

- Logins use MySQL-backed sessions because container files are not shared
  between instances.
- The logo is stored in MySQL and served by `logo.php`.
- There is no persistent local filesystem — do not rely on files written at
  runtime (`storage/`, uploads, etc.).
- Long-running background jobs and cron are not supported by the container.

### Test the image locally

```powershell
docker build -f Dockerfile.vercel -t glrs-quotation .
docker run -p 8080:80 `
  -e GLRS_DB_HOST=host.docker.internal `
  -e GLRS_DB_PORT=3306 `
  -e GLRS_DB_NAME=glrs_quotation `
  -e GLRS_DB_USER=root `
  -e GLRS_DB_PASS= glrs-quotation
```

Then open http://localhost:8080.

---

## Option B — a PHP host (no code changes)

Simplest if you do not need Vercel. Deploy to Railway, Render, Fly.io, or any
shared host with PHP 8 + MySQL (Hostinger, Bluehost, ...). Sessions and the
logo use the local filesystem there (`SESSION_DRIVER` defaults to `files`).

1. Push the project to a GitHub repo.
2. Create a service that runs Apache/PHP 8 with the project root as the
   document root. (e.g. on Railway: "Deploy from GitHub repo".)
3. Add a MySQL service and set the `GLRS_DB_*` environment variables.
4. Import `database/glrs_quotation.sql`.
5. Change the admin password from Settings → Change Password.
6. Serve over HTTPS (most hosts provide this automatically).

---

## Production checklist

- [ ] `GLRS_APP_DEBUG=false`
- [ ] Admin password changed from the default
- [ ] Database imported, `GLRS_DB_*` set
- [ ] HTTPS enabled
- [ ] Back up the database regularly (Settings → Database Backup)
