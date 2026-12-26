# Medora

Medora is a bilingual healthcare platform for patients, doctors, clinic teams and administrators. The application brings appointment booking, clinic scheduling and visit follow-up into one place.

## Booking and availability

Medora currently includes the bilingual public pages, account access, profiles, doctor verification submissions, the directory and appointment scheduling. Registration is open to patients and doctors. Doctors awaiting approval land on verification. Approved doctors land on their schedule. Patients land on their dashboard after sign-in unless they started a directory search. Staff land on the clinic desk. Administrators currently land on their profiles.

- Patients can open the next available slot from the directory, choose a doctor and clinic, book from tomorrow onward, and reschedule or cancel their own upcoming visits.
- Approved doctors can manage weekly shifts, visit duration, time off and appointment status. The default schedule runs daily from 09:00 to 17:00 in Jerusalem time with 30-minute visits.
- The server rechecks availability on save. A change to the appointment start time invalidates pending changes from older views.

## Doctor dashboard

Approved doctors can filter their own visits by date, clinic, patient name and status. The daily summary separates expected patients, checked-in patients and completed visits. Refreshing the visit list preserves the current filters.

A doctor can confirm arrival once for a scheduled visit on its appointment day in Jerusalem time. The server checks the appointment time again while holding the visit lock. Clinic visits also create a clinic activity entry. After check-in the patient can see the arrival status and can no longer move or cancel the appointment. A checked-in visit stays on the patient dashboard that day until it is closed.

## Patient dashboard and notifications

The dashboard at `/dashboard` shows the next scheduled visit, the three latest notifications and the doctor and visit date from the latest published report. Draft reports and clinical notes stay out of the dashboard response.

Patients and doctors can open their own inbox at `/notifications`. Each page contains up to 15 alerts. Marking all alerts as read includes older pages and leaves other accounts unchanged. The bell checks the unread count every 30 seconds while the tab is visible and refreshes when the user returns.

## Clinical records and visit consent

Patients can view finalized reports, filter visits with prescriptions and print a prescription copy. Doctors can write drafts for their own visits once the appointment starts. Finalizing a report completes the visit, shares all report fields with the patient and locks the report. Report content uses an encrypted Eloquent cast. Preserve the application key for any database you keep.

Doctors retain access to their own reports. Patients can grant or revoke access to the wider record from each appointment. Sharing covers health details and finalized reports. Access starts at the appointment time and ends at completion, cancellation, rescheduling, revocation or 24 hours from the start, whichever comes first. An open view closes when the tab is hidden or within one minute. The patient can review the latest 20 successful full-record views.

Use synthetic data only for this demo. Printed copies do not include a digital signature. Platform administration and deployment automation are planned for later imports.

## Clinic desk

Staff sign in at the usual login page and land on `/desk`. Each active membership gives the user a role in one branch. A staff account without an active assignment sees an empty workspace.

- Receptionists and branch managers can filter the daily schedule, book future slots including later today for registered patients by email, move visits, confirm arrival and cancel upcoming visits. The desk excludes clinical notes, prescriptions and record sharing controls.
- Managers can edit branch contact details, assign existing staff accounts as receptionists, suspend reception access in that branch and review its 30 latest events. An inactive branch stops accepting bookings and rescheduling.
- Creating branches and staff accounts, appointing managers and restoring suspended memberships are reserved for the platform administration stage.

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
