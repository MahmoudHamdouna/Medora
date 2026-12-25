# Medora

Medora is a bilingual healthcare platform for patients, doctors, clinic teams and administrators. The application brings appointment booking, clinic scheduling and visit follow-up into one place.

## Database foundation

This stage imports the Laravel 13 bootstrap, schema, Eloquent models, appointment scheduling service, role checks and factories. It includes the session-free health endpoint at `/up`. Public pages, sign-in, dashboards and deployment workflows are scheduled for later batches. The site root does not serve a page yet.

## Verify a fresh checkout

Use PHP 8.4 with Intl, Zip and PDO SQLite, and Composer 2. Run the following commands from the root of a new checkout with no external database variables set. Keep local credentials, database exports and uploaded documents out of Git.

```sh
composer install --no-interaction --prefer-dist
php -r "if (!file_exists('.env')) copy('.env.example', '.env');"
php artisan key:generate
php -r "if (!file_exists('database/database.sqlite')) touch('database/database.sqlite');"
php artisan migrate
composer test
```

Generate the application key only on initial setup. The example environment uses SQLite. Migrations create an empty schema, and the tests use synthetic records in a separate in-memory SQLite database.

To check the HTTP bootstrap, run `php artisan serve` and open [the health endpoint](http://127.0.0.1:8000/up). It returns the application status and release revision. Use the tests to verify the database rules.

## Branches

Open feature pull requests against `develop`. Promote a tested release from `develop` to `main` after review. Production deployment will require separate manual approval once the delivery workflow is enabled.
