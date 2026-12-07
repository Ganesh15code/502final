# Deploy Everest Crate to Vercel with Supabase

The production image uses Vercel's Container Runtime with FrankenPHP 8.4 and Caddy. It connects to Supabase PostgreSQL and stores admin-uploaded images in Supabase Storage. Local development continues to use `docker-compose.yml` and PostgreSQL 16.

Vercel's function filesystem is ephemeral, so the app stores sessions and commerce data in PostgreSQL and uploaded product images in Supabase Storage. Seeded images remain local assets in the container.

## 1. Create a Supabase project and database

1. Create a Supabase project and save its database password in a password manager.
2. In **Project Settings → Database → Connection string**, choose the **Session pooler** connection details or a direct connection supported by your network. Use the host and port shown by Supabase. For the pooler, the username normally includes the project reference, such as `postgres.<project-ref>`.
3. Keep the database SSL mode set to `require`. Do not put database credentials in Git, project source, or a browser variable.
4. Open **SQL Editor** and run the contents of these files in this order:
   1. `sql/schema.sql` — creates all application tables and indexes.
   2. `sql/seed.sql` — adds the initial admin, four categories, and product catalogue.
   3. `sql/rls.sql` — enables Row Level Security on every application table without adding public policies.

   The old migration files have been merged into `schema.sql`; there are no separate database migrations to run for a new project.

RLS with no policies blocks access to these tables through Supabase's public `anon` and `authenticated` API roles. The PHP app uses its server-side PostgreSQL connection. The Storage service-role key is used only by PHP and must never be exposed to a browser.

## 2. Create the product image bucket

1. In **Storage**, create a bucket named `product-images`.
2. Mark it **Public** so product images can be displayed to shoppers. Public access is for reading objects only; do not add anonymous upload or delete policies.
3. Set the bucket's file-size limit to 2 MB and, if the dashboard allows MIME restrictions, allow only `image/jpeg`, `image/png`, and `image/webp`.
4. Copy the project URL from **Project Settings → API** and create/copy the server-side `service_role` key. Store both only in Vercel's server environment variables (and in a private local `.env` only when testing uploads).

The application rechecks the uploaded file using `finfo` and image decoding, limits it to 2 MB, and uses a random filename. It uploads through the Storage REST API and saves the public object URL in `products.image`. Replacing or deleting an uploaded image asks Supabase Storage to remove the previous object. The CSP allows images from only that exact Supabase project host, in addition to same-origin images.

## 3. Set Vercel environment variables

In **Project → Settings → Environment Variables**, set the following for **Production** (and Preview if required):

| Variable | Value |
|---|---|
| `DB_HOST` | Supabase database or session-pooler hostname |
| `DB_PORT` | Port shown for the selected connection |
| `DB_NAME` | `postgres` for the standard Supabase database |
| `DB_USER` | Supabase database username, including project reference if shown |
| `DB_PASS` | The database password |
| `DB_SSLMODE` | `require` |
| `DB_EMULATE_PREPARES` | `false` |
| `SUPABASE_URL` | Project URL, e.g. `https://<project-ref>.supabase.co` |
| `SUPABASE_SERVICE_ROLE_KEY` | Server-side service-role key; never prefix it with a browser/public variable name |
| `APP_ENV` | `production` |
| `APP_URL` | Public HTTPS URL, such as `https://shop.example.com` |

`PORT` is supplied by Vercel and consumed by Caddy; do not set it unless Vercel's project configuration requires it. Never copy real values into `.env.example`.

## 4. Deploy

From the project directory:

```sh
npm install --global vercel
vercel login
vercel link
vercel --prod
```

Alternatively, import the Git repository in the Vercel dashboard and deploy the production branch. Vercel uses `Dockerfile.vercel`, `Caddyfile`, and `vercel.json`; local development continues to use `Dockerfile` and Compose.

## 5. Change the seeded admin password

The seed contains a bcrypt hash generated from a discarded random value, so there is no usable default password. Generate a hash with PHP locally:

```powershell
docker compose exec web php -r "echo password_hash('REPLACE_WITH_A_UNIQUE_PASSWORD', PASSWORD_DEFAULT), PHP_EOL;"
```

Paste the printed hash into the Supabase SQL Editor and run:

```sql
UPDATE users
SET password_hash = 'PASTE_THE_HASH_HERE'
WHERE email = 'admin@everestcrate.local' AND role = 'admin';
```

Do not store a plaintext password in SQL, Git, or Vercel settings.

## 6. Logs and redeployment

- View runtime output and errors in the Vercel project **Logs** view. PHP errors are sent to stderr; `display_errors` is disabled.
- Redeploy the latest production commit with `vercel --prod`, or use **Deployments → Redeploy** in the dashboard.
- After changing environment variables, redeploy so the new values are available to the container.

## Pre-launch checklist

| Check | Expected result | Complete |
|---|---|---|
| HTTPS works | Public URL uses HTTPS; secure cookies and HSTS are present. | |
| Login and cart persistence | Sign in and retain the cart across reloads and multiple requests. | |
| Checkout | A test order completes and is saved with correct stock and total changes. | |
| Admin image upload | A valid image uploads to `product-images`, its public URL displays, and replacing it removes the previous object. | |
| Admin password | The unusable seeded hash has been replaced with a unique password hash. | |
| Secrets | `.env`, `.env.local`, database credentials, and the service-role key are not committed or exposed to the browser. | |
| Security headers | CSP and other headers are present; CSP permits only the configured Supabase project host for external images. | |
| Database access | RLS is enabled on all application tables with no public policies, and the PHP connection works with SSL. | |

## References

- [Vercel Container Runtime](https://vercel.com/docs/functions/runtimes/container)
- [Supabase Storage uploads](https://supabase.com/docs/guides/storage/uploads/standard-uploads)
- [Supabase Storage access control](https://supabase.com/docs/guides/storage/security/access-control)
- [Supabase database connection strings](https://supabase.com/docs/guides/database/connecting-to-postgres)
