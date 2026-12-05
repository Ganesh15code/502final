# Deploy Everest Crate on Vercel

This deployment uses Vercel's Container Runtime with FrankenPHP 8.4 and Caddy. It needs an external MySQL 8 database and a public Vercel Blob store. The regular `docker-compose.yml` remains the local development setup.

Vercel currently documents Container Runtime as a Beta feature. Function containers have ephemeral filesystems, so the app stores sessions and commerce data in MySQL and uploaded product images in Blob. The admin upload limit is 2 MB; PHP's request-body limit is 4 MB, below the Container Runtime's 4.5 MB request limit.

## 1. Prepare an external MySQL database

1. Create a MySQL 8 database and an application user with permission to create and modify tables during import, and normal application read/write permissions afterward.
2. Enable TLS on the database provider. Use a provider hostname, not a raw IP, so certificate hostname verification works. If the provider requires a custom CA certificate, place the PEM file at `certs/mysql-ca.pem` in the project (the Dockerfile copies it into `/app`) and set `DB_SSL_CA=/app/certs/mysql-ca.pem`. Otherwise leave `DB_SSL_CA` empty; PDO verifies the server certificate using the runtime's trust store.
3. From a machine allowed to connect to the database, import the schema, seed data, and migrations in this order:

   ```sh
   mysql --host=DB_HOST --port=3306 --user=DB_USER --password DB_NAME < sql/schema.sql
   mysql --host=DB_HOST --port=3306 --user=DB_USER --password DB_NAME < sql/seed.sql
   mysql --host=DB_HOST --port=3306 --user=DB_USER --password DB_NAME < sql/migrations/001_admin_features.sql
   mysql --host=DB_HOST --port=3306 --user=DB_USER --password DB_NAME < sql/migrations/002_request_rate_limits.sql
   mysql --host=DB_HOST --port=3306 --user=DB_USER --password DB_NAME < sql/005_sessions.sql
   ```

   Replace the uppercase placeholders with the external database values. `sql/005_sessions.sql` is safe to run after `schema.sql`; it creates the session table if missing.
4. Configure the provider's network restrictions so only the deployment's permitted network can connect. Do not expose MySQL to the public internet without access controls.

## 2. Create and configure Vercel Blob

1. In the Vercel dashboard, create a **public** Blob store and connect it to the project.
2. Add a read-write token for server-side uploads. Copy it into the `BLOB_READ_WRITE_TOKEN` Production environment variable; do not put it in Git or a Dockerfile.
3. Set `BLOB_PUBLIC_HOST` to the exact host from a public Blob URL, for example `store-id.public.blob.vercel-storage.com` (hostname only, no scheme or path). The Content-Security-Policy allows only this exact host and `'self'`.

The code uses Vercel Blob's REST API with the token requested above. Vercel recommends OIDC for many deployments; this project follows the requested read-write-token configuration.

## 3. Set Vercel environment variables

In **Project → Settings → Environment Variables**, set the values for **Production**:

| Variable | Value |
|---|---|
| `DB_HOST` | External MySQL hostname |
| `DB_PORT` | Provider's MySQL port, usually `3306` |
| `DB_NAME` | Database name |
| `DB_USER` | Restricted application database user |
| `DB_PASS` | Database password |
| `DB_SSL` | `true` |
| `DB_SSL_CA` | Optional path to the provider CA PEM included in the image; otherwise leave empty |
| `BLOB_READ_WRITE_TOKEN` | Vercel Blob read-write token |
| `BLOB_PUBLIC_HOST` | Exact public Blob hostname |
| `APP_ENV` | `production` |
| `APP_URL` | Public HTTPS URL, such as `https://shop.example.com` |

`PORT` is supplied by Vercel and consumed by Caddy; do not set it unless Vercel's project configuration requires it. Never set real credentials in `.env.example`.

## 4. Deploy

From the project directory:

```sh
npm install --global vercel
vercel login
vercel link
vercel --prod
```

Alternatively, import the Git repository in the Vercel dashboard and deploy the production branch. The project uses `Dockerfile.vercel`, `Caddyfile`, and `vercel.json`; local development continues to use `Dockerfile` and Compose.

## 5. Change the seeded admin password

Before public launch, create a unique password hash using PHP locally:

```sh
docker compose exec web php -r "echo password_hash('REPLACE_WITH_A_UNIQUE_PASSWORD', PASSWORD_DEFAULT), PHP_EOL;"
```

Use the printed hash in a secured MySQL client connected to the external database:

```sql
UPDATE users
SET password_hash = 'PASTE_THE_HASH_HERE'
WHERE email = 'admin@everestcrate.local' AND role = 'admin';
```

Do not reuse the example password or store a plaintext password in SQL, Git, or Vercel settings.

## 6. Logs and redeployment

- View runtime output and errors in the Vercel project **Logs** view. PHP logs are directed to stderr; `display_errors` is disabled.
- Redeploy the latest production commit with `vercel --prod`, or use **Deployments → Redeploy** in the dashboard.
- After changing environment variables, redeploy so the new values are available to the container.

## Pre-launch checklist

| Check | Expected result | Complete |
|---|---|---|
| HTTPS works | Public URL uses HTTPS; secure cookies and HSTS are present. | |
| Login and cart persistence | Sign in and retain the cart across reloads and multiple requests. | |
| Checkout | A test order completes and is saved with correct stock and total changes. | |
| Admin image upload | A valid image uploads to Blob and its public URL displays; replacing it removes the previous Blob. | |
| Admin password | The seeded admin password has been changed. | |
| Secrets | `.env`, `.env.local`, and production credentials are not committed to Git. | |
| Security headers | CSP, HSTS, and the other security headers are present; CSP allows only the configured Blob host. | |
| Database TLS | Database connection succeeds with certificate verification enabled. | |

## References

- [Vercel Container Runtime](https://vercel.com/docs/functions/runtimes/container)
- [Vercel Blob SDK reference and REST-backed operations](https://vercel.com/docs/vercel-blob/using-blob-sdk)
