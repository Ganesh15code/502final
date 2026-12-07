# Everest Crate

Everest Crate is a responsive online store for Nepali and Himalayan tea, spices, clothing, handicrafts, and gifts.

## Features

- Product catalogue, category filters, search, product pages, and pagination.
- Customer registration, sign-in, cart, checkout with mock payment, order history, and order details.
- Role-protected admin pages for products, categories, inventory, and order status.
- Local seeded product images, accessible forms, and security headers.

## Tech stack

- PHP 8.3 with Apache for local development; PHP 8.4 with FrankenPHP for Vercel
- PostgreSQL 16 locally and Supabase PostgreSQL in production, accessed with PDO
- Supabase Storage for admin-uploaded product images in production
- Docker Compose, HTML, and mobile-first CSS

## Run locally with Docker

Requirements: Docker Desktop (or Docker Engine with Compose) and PowerShell on Windows.

1. Copy the example environment file:

   ```powershell
   Copy-Item .env.example .env
   ```

   The example values run the local PostgreSQL service. Replace `DB_PASS` with a unique, long password before starting. Keep `.env` and `.env.local` private; Git ignores them and the Vercel image excludes them.

2. Build and start the services:

   ```powershell
   docker compose up --build -d
   docker compose ps
   ```

3. Open [http://localhost:8080](http://localhost:8080). PostgreSQL is available only on the Docker network and is not published to a host port.

On the first database initialization, Compose imports `sql/schema.sql`, `sql/seed.sql`, and `sql/rls.sql`. These scripts are not rerun when the `postgres_data` volume already contains a database. For an existing database, apply the schema changes with a planned migration rather than rerunning the setup files over live data. Any previous database volume is left untouched.

Seeded product images are served locally. Admin image uploads require a Supabase project URL, a public `product-images` bucket, and a server-side `SUPABASE_SERVICE_ROLE_KEY`; configure these values in `.env` to test uploads locally.

### Admin account

The seeded admin username is `admin@everestcrate.local`. **There is no usable default password:** the seed includes a bcrypt hash generated from a discarded random value. Set a private password before signing in.

Generate a hash inside the PHP container (replace the example text with a unique password; do not share or commit it):

```powershell
docker compose exec web php -r "echo password_hash('Choose-a-long-unique-password', PASSWORD_DEFAULT), PHP_EOL;"
```

Open the database client:

```powershell
docker compose exec db sh -lc 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB"'
```

Then update the admin row with the generated hash:

```sql
UPDATE users
SET password_hash = 'PASTE_THE_GENERATED_HASH_HERE'
WHERE email = 'admin@everestcrate.local' AND role = 'admin';
```

## Run automated checks

Run the PHP CLI checks inside the web container:

```powershell
docker compose exec web php tests/run.php
```

See [docs/TEST_CHECKLIST.md](docs/TEST_CHECKLIST.md) for the manual security, functional, responsive, and accessibility checks.

## Security features

- PDO PostgreSQL prepared statements, server-side input validation, and HTML output escaping.
- Password hashing and verification, session regeneration, secure session settings, and login throttling.
- CSRF protection for state-changing forms and role checks for customer/admin pages.
- Server-calculated order totals and stock checks within a database transaction.
- MIME-checked, size-limited image uploads with randomized filenames, stored in Supabase Storage.
- Database-backed sessions with expiry cleanup during normal session garbage collection.
- Registration and checkout POSTs are limited to 10 attempts per IP per fixed 10-minute window.
- Row Level Security is enabled for every application table with no public policies; the PHP app uses a direct database connection.
- Content Security Policy and other browser security headers; PHP errors are logged rather than displayed.
- `.env` and `.env.local` are excluded from Git and Docker build context. Never put secrets in source files or browser code.

## Vercel deployment

The production image uses FrankenPHP 8.4 and Caddy with Supabase PostgreSQL and Supabase Storage. Local `docker-compose.yml` remains the development environment. See [docs/DEPLOY_VERCEL.md](docs/DEPLOY_VERCEL.md) for Supabase setup, environment variables, deployment, and launch checks.

## Image sources and licences

Seeded product images are served from `public/assets/images/products/`; admin-uploaded images are stored in the `product-images` Supabase Storage bucket. Wikimedia Commons image attribution and licence details, when available, are stored in `public/assets/images/products/credits.json` and can be viewed at [/credits.php](http://localhost:8080/credits.php). Some product photos were supplied directly for this project and have no source metadata. Verify that you have permission for commercial use before publishing any image.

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
docs/                      Deployment guide and manual test checklist
includes/                  Database, security, cart, shop, and shared templates
public/                    Public storefront, customer pages, and local assets
scripts/                   Optional product-image importer
sql/                       PostgreSQL schema, seed data, RLS, and image updates
tests/                     Dependency-free PHP CLI checks
vercel.json                Vercel Container Runtime configuration
```

## Screenshots

- Home page: `docs/screenshots/home.png` (placeholder)
- Shop page: `docs/screenshots/shop.png` (placeholder)
- Admin dashboard: `docs/screenshots/admin.png` (placeholder)
