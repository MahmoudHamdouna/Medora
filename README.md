<h1 align="center"><img src="public/favicon/mark.svg" width="34" height="34" alt=""> Medora</h1>

<p align="center">
  Appointment scheduling and clinic management in Arabic and English<br>
  <strong><a href="https://medora-care.onrender.com/">Open Medora</a></strong> ·
  <a href="#run-locally">Run locally</a> ·
  <a href="docs/workflows.md">Role guide</a> ·
  <a href="README.ar.md" lang="ar">العربية</a>
</p>

[![Medora home page with links to specialties, booking and the Arabic interface](docs/images/home-en.jpg)](https://medora-care.onrender.com/)

A patient finds the next available appointment. Reception checks them in. The doctor publishes a report and prescription, and the patient decides whether to share their wider medical history at the next visit. Medora connects those steps across multiple clinic branches.

**Visiting the [live site](https://medora-care.onrender.com/)?** Registration sends a real email code and saves account data. Use a pseudonym and fictional medical details only. Appointments stay inside Medora and do not reserve time at a real clinic.

## One visit, three views

| Patient · Arabic | Reception · English | Doctor · English |
|:---:|:---:|:---:|
| ![Patient dashboard with arrival status and a previous report](docs/images/patient.jpg) | ![Reception schedule showing checked-in and expected patients](docs/images/reception.jpg) | ![Doctor schedule with visit totals and controls for shifts and leave](docs/images/doctor.jpg) |
| Review arrivals, reports and notifications. | Check patients in without access to clinical notes. | Manage availability and document visits. |

Branch managers control staff access and review activity for their own locations. Platform administrators review doctor applications and manage organizations through Filament. The [role guide](docs/workflows.md) covers all five workspaces.

## Engineering decisions

| Question | How Medora handles it | Tests |
| --- | --- | --- |
| What if a slot disappears while a patient is booking? | [DoctorSchedule](app/Services/DoctorSchedule.php) computes openings from shifts, leave and existing bookings. The [appointment model](app/Models/Appointment.php) locks the doctor row and checks availability again on save. | [Availability](tests/Feature/DoctorScheduleTest.php) |
| How long can a doctor see the wider record? | [Consent](app/Http/Controllers/ClinicalController.php) applies to one visit. Access begins at the scheduled start and ends on revocation, rescheduling, cancellation, completion or after 24 hours, whichever comes first. | [Clinical records](tests/Feature/ClinicalRecordTest.php) |
| Can a receptionist work across branches? | The [clinic desk](app/Http/Controllers/DeskController.php) checks active membership for each branch. Staff may have different roles at different locations. | [Clinic permissions](tests/Feature/ClinicDeskTest.php) |

**Application** · Laravel 13, PHP 8.4 and Filament 5 serve a Vue 3 and TypeScript interface through Inertia 3. Vite builds the frontend with Tailwind CSS 4.

**Hosting** · Render runs the Docker image with PostgreSQL on Neon. Brevo delivers verification codes, password recovery codes and staff invitations. Local development defaults to SQLite.

## Run locally

Start from a fresh checkout with PHP 8.4 (Intl, Zip, Mbstring and PDO SQLite), Composer 2, Node.js 24 and npm. Use a shell without external database settings. On Windows PowerShell, use `npm.cmd` if script execution is restricted.

```sh
git clone https://github.com/MahmoudHamdouna/Medora.git
cd Medora
composer install --no-interaction --prefer-dist
php -r "if (!file_exists('.env')) copy('.env.example', '.env');"
php artisan key:generate
php -r "if (!file_exists('database/database.sqlite')) touch('database/database.sqlite');"
php artisan migrate
npm ci
npm run build
php artisan db:seed
php artisan serve
```

Open [local sign-in](http://127.0.0.1:8000/login). The local seeder creates 45 fictional accounts, four clinics and 216 appointments. It prints the path to a private file under `storage/app/private/medora-demo-*.txt` containing a different password for each account. Keep that file out of Git. The seeded patient and doctor accounts work without an external mail provider.

**Try a handoff** · Sign in as `patient@demo.medora.test` and book a visit. Open a second browser session as the corresponding doctor. Reschedule the visit as the patient, then refresh the doctor's schedule to see the change. See the [Arabic walkthrough](docs/demo-ar.md) for more scenarios.

<details>
<summary>Empty database, local email and development tools</summary>

- For an empty installation, replace `php artisan db:seed` with `php artisan medora:init-admin`. The seeder already creates an administrator and skips databases that contain users or organizations.
- Generate `APP_KEY` only during initial setup. Keep the original key with your backups because clinical reports use encrypted fields.
- For local signup and recovery, run a local SMTP inbox on `127.0.0.1:1025` and leave `BREVO_API_KEY` empty. See the [email guide in Arabic](docs/account-mail-ar.md).
- For live frontend updates, run `npm run dev` in a second terminal while the PHP server is running.

</details>

## Tests and delivery

| Command | Coverage |
| --- | --- |
| `composer test` | Laravel feature tests against an isolated in-memory SQLite database. |
| `npm run test:browser` | Playwright checks sign-in, redirects, language direction and layout across five roles using temporary data. Stop Vite and run `npm run build` first. Use Edge on Windows, Chrome elsewhere, or set `BROWSER_PATH`. |
| `composer audit --locked` and `npm audit` | Dependency advisories for the installed toolchain. |

[GitHub Actions](.github/workflows/medora.yml) builds the frontend, runs the test suites and starts the Docker image against a temporary PostgreSQL database. Staging follows successful checks on `develop`. Publishing the portfolio site from `main` requires a manual deployment. The [health endpoint](https://medora-care.onrender.com/up) reports the deployed revision.

[Deployment guide (Arabic)](deploy/README.md) · [Visual assets](docs/visual-assets.md) · [Browser checks](tests/browser/smoke.mjs) · [Feature tests](tests/Feature) · [Mahmoud Hamdouna](https://github.com/MahmoudHamdouna)
