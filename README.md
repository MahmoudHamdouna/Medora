# Medora

Medora is a bilingual healthcare platform for patients, doctors, clinic teams and administrators. The application brings appointment booking, clinic scheduling and visit follow-up into one place.

## Public pages and accounts

This staged import includes the Laravel 13 data model, scheduling rules, Arabic and English public pages, registration, sessions, profiles, doctor verification and the doctor directory. The directory shows approved doctors and their next available slots.

Public registration supports patient and doctor accounts. Patients land in the directory after sign-in. Doctors awaiting approval land on verification. Approved doctors, staff and administrators land on their profiles until the role-specific dashboards arrive. Booking actions, administrative review, notifications and clinical workspaces are planned for the next batch.

## Verify a fresh checkout

Use PHP 8.4 with Intl, Zip and PDO SQLite, Composer 2 and Node.js 24 with npm. Run the following commands from the root of a new checkout with no external database variables set. Keep local credentials, database exports and uploaded documents out of Git.

```sh
composer install --no-interaction --prefer-dist
php -r "if (!file_exists('.env')) copy('.env.example', '.env');"
php artisan key:generate
php -r "if (!file_exists('database/database.sqlite')) touch('database/database.sqlite');"
php artisan migrate
npm ci
npm run build
composer test
```

Generate the application key only on initial setup. The example environment uses SQLite. Migrations create an empty schema, and the tests use synthetic records in a separate in-memory SQLite database.

To browse the [home page](http://127.0.0.1:8000), run `php artisan serve` and visit the local URL. Verify the release at [the health endpoint](http://127.0.0.1:8000/up). It returns the application status and release revision. Use the tests to verify the database rules.

## Branches

Open feature pull requests against `develop`. Promote a tested release from `develop` to `main` after review. Production deployment will require separate manual approval once the delivery workflow is enabled.
