# Frontend development with Vite

PHP and MySQL continue to run through XAMPP. Vite provides the frontend development server and production JavaScript build.

## Development

1. Install Node.js 20.19 or newer and npm.
2. Start Apache and MySQL in XAMPP.
3. In this project folder, run `npm install` once.
4. Run `npm run dev` and leave the terminal open.
5. Open `http://127.0.0.1:5173/` in your browser. Vite will reload frontend changes as you save them. The Vite development server forwards PHP API requests to `http://localhost/ServiceStore`, so Apache and MySQL must stay running too.

## Production build

Run `npm run build`. The optimized frontend and Vite manifest are written to `assets/dist/`. The PHP page automatically uses the build when the manifest is present. PHP API calls and uploaded images remain served by Apache.
