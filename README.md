# Everest Crate

Everest Crate is a responsive online store for Nepali and Himalayan tea, spices, clothing, handicrafts, and gifts.

## Features

- Product catalogue, category filters, search, product pages, and pagination.
- Customer registration, sign-in, cart, checkout with mock payment, order history, and order details.
- Role-protected admin pages for products, categories, inventory, and order status.
- Local seeded product images, accessible forms, and security headers.

## Tech stack

- PHP 8.3 with Apache for local development; PHP 8.4 with FrankenPHP for Vercel
- MySQL 8 and PDO
- Docker Compose
- HTML and mobile-first CSS

## Run locally with Docker

Requirements: Docker Desktop (or Docker Engine with Compose) and PowerShell on Windows.

1. Copy the example environment file and replace the example values with unique, long secrets:

   ```powershell
   Copy-Item .env.example .env
   ```

   Keep `.env` and `.env.local` private; both are ignored by Git and excluded from the Docker build context.

2. Build and start the services:

   ```powershell
   docker compose up --build -d
   docker compose ps
   ```

3. Open [http://localhost:8080](http://localhost:8080). MySQL is available only on the Docker network and is not published to a host port.

Admin image uploads require a configured Vercel Blob store (`BLOB_READ_WRITE_TOKEN` and `BLOB_PUBLIC_HOST`). The seeded local product images work without Blob credentials.

On the first database initialization, Compose imports `sql/schema.sql`, `sql/seed.sql`, `sql/migrations/001_admin_features.sql`, `sql/migrations/002_request_rate_limits.sql`, and `sql/005_sessions.sql`. MySQL initialization scripts do not run again when the data volume already exists. Use the applicable migration or update SQL manually for an existing database; do not remove a data volume unless you intend to erase its contents.

For an already initialized database, apply migrations that were not run yet:

```powershell
Get-Content .\sql\migrations\002_request_rate_limits.sql | docker compose exec -T db sh -lc 'mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"'
Get-Content .\sql\005_sessions.sql | docker compose exec -T db sh -lc 'mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"'
```

### HTTPS reverse proxy

When TLS terminates at a reverse proxy, set `TRUSTED_PROXY_IPS` in `.env` to the exact IP address(es) from which the web container receives proxy traffic, comma-separated. Configure that proxy to overwrite `X-Forwarded-Proto` with the single value `https` and `X-Forwarded-For` with the single canonical client IP. The application ignores these forwarded values from all unlisted addresses. Leave this setting empty when no trusted TLS proxy is used.

### Admin account

The seeded admin username is `admin@everestcrate.local`. **There is no usable default password:** the seed contains a bcrypt hash generated from a discarded random value. Set a private password before signing in.

Generate a hash inside the PHP container (replace the example text with a unique password; do not share or commit it):

```powershell
docker compose exec web php -r "echo password_hash('Choose-a-long-unique-password', PASSWORD_DEFAULT), PHP_EOL;"
```

For a fresh database, replace the hash for the admin row in `sql/seed.sql` before the first database initialization. For an existing database, open the MySQL client:

```powershell
docker compose exec db sh -lc 'mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"'
```

Then update the admin row with the generated hash:

```sql
UPDATE users
SET password_hash = 'PASTE_THE_GENERATED_HASH_HERE'
WHERE email = 'admin@everestcrate.local' AND role = 'admin';
```

## Run automated checks

Run the dependency-free PHP CLI checks inside the web container:

```powershell
docker compose exec web php tests/run.php
```

See [docs/TEST_CHECKLIST.md](docs/TEST_CHECKLIST.md) for the manual security, functional, responsive, and accessibility checks.

## Security features

- PDO prepared statements, server-side input validation, and HTML output escaping.
- Password hashing and verification, session regeneration, secure session settings, and login throttling.
- CSRF protection for state-changing forms and role checks for customer/admin pages.
- Server-calculated order totals and stock checks within a database transaction.
- MIME-checked, size-limited image uploads with randomized filenames, stored in Vercel Blob in production.
- Database-backed sessions with expiry cleanup during normal session garbage collection.
- Registration and checkout POSTs are limited to 10 attempts per IP per fixed 10-minute window.
- Content Security Policy and other browser security headers; PHP errors are logged rather than displayed.
- `.env` and `.env.local` are excluded from Git and Docker build context. Never put secrets in source files.

## Vercel deployment

The production image uses FrankenPHP 8.4, Caddy, an external TLS-enabled MySQL database, database-backed sessions, and Vercel Blob for admin image uploads. Local `docker-compose.yml` remains the development environment. See [docs/DEPLOY_VERCEL.md](docs/DEPLOY_VERCEL.md) for database imports, environment variables, deployment, and launch checks.

## Image sources and licences

Seeded product images are served from the local `public/assets/images/products/` folder; admin-uploaded production images are stored in Vercel Blob, not hotlinked from an unrelated image source. Wikimedia Commons image attribution and licence details, when available, are stored in `public/assets/images/products/credits.json` and can be viewed at [/credits.php](http://localhost:8080/credits.php). Some product photos were supplied directly for this project and have no source metadata. Verify that you have permission for commercial use before publishing any image.

To run the optional importer, create a Python virtual environment, install its requirement, then run the script from the project root:

```powershell
python -m venv .venv
.\.venv\Scripts\python.exe -m pip install -r scripts\requirements.txt
.\.venv\Scripts\python.exe scripts\download_images.py
```

It uses Wikimedia Commons without an API key, filters out non-commercial and no-derivatives licences, saves eligible images locally under 500 KB, and updates the SQL image mappings and credits file. Review attribution and licence terms before publishing.

## Folder structure

```text
Caddyfile                  Vercel PHP and static-file routing
Dockerfile.vercel          FrankenPHP production image
admin/                     Admin dashboard and management pages
docker/                    Apache virtual host and PHP configuration
docs/                      Manual test checklist
includes/                  Database, security, cart, shop, and shared templates
public/                    Public storefront, customer pages, and local assets
scripts/                   Optional product-image importer
sql/                       Schema, seed data, image updates, and migrations
tests/                     Dependency-free PHP CLI checks
vercel.json                Vercel Container Runtime configuration
```

## Screenshots

- Home page: `docs/screenshots/home.png` (placeholder)
- Shop page: `docs/screenshots/shop.png` (placeholder)
- Admin dashboard: `docs/screenshots/admin.png` (placeholder)
