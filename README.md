# Core Components Store & Service

PHP and MySQL storefront with a Vite-built frontend.

## Requirements

- PHP 8.1+ with PDO MySQL and OpenSSL extensions
- MySQL 5.7+ or MariaDB 10.4+
- Node.js 20.19+ and npm (to build the frontend)
- Apache with `.htaccess` support, or equivalent web server rules

## Configure locally

1. Copy `.env.example` to `.env` and enter database and mail settings. `.env` is ignored by Git.
2. Create a MySQL database/user, or use the XAMPP defaults in your local `.env`.
3. Install frontend dependencies and create the production assets:

   ```sh
   npm ci
   npm run build
   ```

4. Point Apache at this directory. Set `SETUP_ENABLED=true` in `.env` briefly, visit `setup.php` once to initialize the database and create the first Owner account, save the generated password, then set it back to `false`.
5. Configure outgoing mail with a newly rotated SMTP app password.

For local Vite development, see [VITE.md](VITE.md).

## Deploy from GitHub

1. Push this repository to a private GitHub repository. Never add `.env`, database dumps, or customer uploads to Git.
2. On the PHP hosting provider, configure the same variables from `.env.example` in its secret/environment settings. Set `APP_BASE_URL` to the public HTTPS site URL.
3. Provision MySQL and a least-privilege database user. Upload/deploy the PHP source and run `npm ci && npm run build` in the build step; deploy the generated `assets/dist/` directory with the site.
4. Make `assets/uploads/` writable by PHP and use persistent storage for it. It is intentionally excluded from Git because payment proofs and other uploads may contain private data.
5. Temporarily set `SETUP_ENABLED=true` in the hosting environment, run `setup.php` using a protected deployment path, capture the generated Owner password, and set it back to `false` immediately.
6. Enable HTTPS and verify `.htaccess` protections are honored (or configure equivalent rules in the host web server).

GitHub Pages cannot run this PHP/MySQL application; use a host that supports PHP, MySQL/MariaDB, and persistent uploads.
