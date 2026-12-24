# Medora

Medora is a bilingual healthcare platform for patients, doctors, clinic teams and administrators. The application brings appointment booking, clinic scheduling and visit follow-up into one place.

## Repository status

This repository is being populated in stages from an existing application. The first batch contains the repository settings, local environment template, package manifests, lockfiles and frontend build configuration. The application source will follow in later batches.

## Check the dependency setup

Use PHP 8.4 with Intl, Zip and PDO SQLite, Composer 2, and Node.js 24 with npm. Run these commands from the repository root.

```sh
composer validate --strict --no-check-publish
composer install --no-scripts --no-interaction --prefer-dist
npm ci --ignore-scripts
```

Composer's application hooks need Laravel's `artisan` entry point. Keep scripts disabled for this batch. The dev server, migrations, frontend build and application tests require the remaining source files.

Keep local credentials, database exports and uploaded documents out of Git. The included `.env.example` contains development defaults only.
