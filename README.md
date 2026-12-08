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

## Deploy to Railway

The repository includes a Dockerfile. Railway detects it automatically and builds the Vite frontend plus the PHP/Apache app. See [Railway's Dockerfile guide](https://docs.railway.com/builds/dockerfiles).

1. In Railway, create a project and deploy this GitHub repository as a service.
2. Add a MySQL database to the same Railway project.
3. In the PHP service's Variables, add these references to the MySQL service (use the dashboard autocomplete to select the MySQL service name):

   ```text
   DB_HOST=${{MySQL.MYSQLHOST}}
   DB_PORT=${{MySQL.MYSQLPORT}}
   DB_NAME=${{MySQL.MYSQLDATABASE}}
   DB_USER=${{MySQL.MYSQLUSER}}
   DB_PASS=${{MySQL.MYSQLPASSWORD}}
   ```

   Railway documents these MySQL variables in its [MySQL guide](https://docs.railway.com/databases/mysql). Set the mail variables from `.env.example` in Railway Variables too. Keep credentials there; do not commit `.env`.
4. Add one Railway Volume to the Webproject PHP service and set its mount path to `/var/www/html/assets/uploads`. Product, category, banner, payment QR images, and private payment proofs are stored on this volume; payment proofs are blocked from direct web access. Railway's MySQL volume belongs to the MySQL service and does not persist app uploads. Back up any files still accessible before changing mount settings, then re-upload images already missing. Files on this volume persist across service restarts and deployments. Existing local uploads are not included in Git.
5. Deploy once and generate a Railway public domain. Set `APP_BASE_URL` to `https://` plus that domain, then redeploy.
6. Initialize the database: set `SETUP_ENABLED=true`, redeploy, open `https://YOUR-DOMAIN/setup.php`, and save the one-time Owner password. Immediately set `SETUP_ENABLED=false` and redeploy again.
7. Sign in, configure store/payment settings, and confirm upload and email features after entering your rotated SMTP credentials.

The container listens on Railway's injected `PORT`, and Apache is configured to serve the PHP application from it.
