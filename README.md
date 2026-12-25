# FitSync

FitSync is a fitness platform built as a junior project at Al-Sham Private University. It connects four groups of people:

- **Athletes**, who use it to find trainers, nutritionists and gyms.
- **Trainers** and **nutritionists**, who manage clients, plans and paid sessions.
- **Gym owners**, who manage members, staff, equipment and QR check-ins.
- **Admins**, who verify providers' certificates and run the supplement registry.

| Part | Stack |
|------|-------|
| `backend/` | Laravel 12 REST API (PHP 8.2+), Sanctum bearer tokens, MySQL |
| `frontend/` | React 19 + Vite web app (Arabic/English with RTL, dark/light theme, works offline) |
| `Diagrams/` | Project diagrams |

## Features

- **Accounts and security**
  - Sign-up and sign-in with an email OTP code: 10-minute expiry, 5 attempts.
  - Everyone can add a profile photo. It is cropped and made small on the device, which also removes hidden data such as the location.
  - Role-based access control. Providers must be certificate-verified before they appear in search.
  - Strict password policy: at least 8 characters with mixed case, a number and a symbol. Passwords expire after 180 days.
  - Medical conditions are encrypted at rest (AES-256 via Laravel's `encrypted` cast).
- **Discovery and booking**
  - Search and filter trainers, nutritionists and gyms. Profiles, reviews and ratings.
  - **Gyms near me:** a map of real gyms around the user (or around a chosen Syrian city), from OpenStreetMap, together with the FitSync gyms that can be booked online.
  - Time slots and booking with an online card or cash payment.
  - **Classes:** gyms and trainers publish group classes (name, type, level, coach, room, what to bring), and athletes see them on a weekly timetable.
  - Cancellation rule for card payments: free until 12 hours before the session, half back after that. The athlete gets everything back when the provider cancels or has moved the session.
  - Attendance: trainers, nutritionists and gyms mark who came (a gym check-in does it automatically, and a trainer can scan the QR code on the athlete's booking) and see who often misses their sessions.
  - Two sessions at the same time cannot be booked. Athletes get a reminder the day before and one hour before, and can add a session to their phone's calendar.
  - When a slot is full, FitSync suggests other slots, and athletes can join a waiting list. A free seat is held for the first in line (VIP members of the gym come first) for up to 2 hours, then goes to the next.
  - Online sessions take place in Jitsi video rooms, with chat as a fallback.
- **Payments**
  - A simulated card gateway (test cards below).
  - Invoices that can be printed or downloaded.
- **Plans and progress**
  - Training programs built from a library of 106 exercises.
  - **Workout logger:** log each set (weight, reps, time or distance) next to last time's values, with a rest timer, warm-up/drop/failure sets, supersets, saved routines, personal records, a progress chart for each exercise and a body map of the muscles trained, live during the workout and for today, the last workout, 7 or 30 days. Every built-in exercise has steps, a moving picture (two have no drawing yet) and a video link. Weight hints say when to go up or stay, based on the reps planned in a routine or plan, and a weekly goal (1 to 7 training days) keeps a streak of weeks that reached it. The rest timer runs on every page and ends with a sound, a vibration and the next set to do, and a plate calculator shows what to load on the bar. A workout in progress survives a refresh.
  - Diet plans, a food diary with macros, and hydration tracking saved to the account.
  - Scan the barcode of packaged food to add it to a meal (values from Open Food Facts), or type the label's values once and reuse them.
  - **Weekly summary:** workouts, records, meals, water and weight next to the week before.
  - Trainers see their trainees' workouts and records, and can comment on them. Athletes choose who: a trainer who adds them by email sees nothing until they accept, booking a trainer shares the data too, and sharing can be stopped in Settings. Nutritionists work the same way: no health data or food diary without the athlete's yes.
- **Gyms**
  - Memberships in two levels. Standard includes gym visits and lower member prices on classes (the gym sets them, per class). VIP, which a gym can offer, makes all its group classes free and puts the member first on waiting lists. Members can move up to VIP at any time and pay only the difference for the days that are left.
  - A rotating QR check-in code (HMAC-signed, changes every 30 seconds).
  - Member, trainer and equipment management, plus reports.
- **Supplement verification**
  - Scan a product's FitSync QR code to check that it is authentic, that it has not expired and that its distributor is approved.
  - Each package can carry its own code. The buyer registers it, and anyone who later scans a copy of that label gets a warning; the admins are told too.
  - Take a photo of the barcode on any real supplement (or use the live camera). The photo is read on the device; only the barcode number is looked up, in [Open Food Facts](https://world.openfoodfacts.org) (ODbL, pictures CC BY-SA) and the US [Dietary Supplement Label Database](https://dsld.od.nih.gov). The athlete then compares the product with the package and checks the seal, batch number and expiry date. A barcode can be copied, so this never reports a product as authentic.
- **Communication**
  - Reminders for meals, workouts and supplements, sent every minute by the scheduler.
  - In-app notifications and messaging.
  - Notifications on the phone or computer while FitSync is closed (Web Push, standard encryption, no account or key needed). Each device is turned on in Settings; signing out stops them. On iPhone, FitSync must be on the home screen. They are sent by the scheduler below, which must be running.
- **Admin**
  - Review certificates, manage users, handle account-deletion requests and run the supplement registry (with printable QR labels).

## Requirements

- PHP 8.2 or newer (with the `pdo_mysql`, `mbstring`, `openssl` and `fileinfo` extensions) and Composer.
- MySQL or MariaDB. XAMPP works; the default `.env.example` uses port **3307**.
- Node.js 20 or newer and npm.

## Setup

### Backend

```bash
cd backend
composer install
cp .env.example .env          # then edit DB_* to match your MySQL
php artisan key:generate
php artisan migrate --seed    # creates the schema, exercise library and demo data
php artisan storage:link      # serves uploaded progress photos
php artisan serve             # http://127.0.0.1:8000
```

Before a presentation, `php artisan demo:reset` gives the two demo athletes fresh sample workouts, routines, meals and weights, dated up to today, and restores the demo trainer's plan. It deletes whatever was logged on those two accounts and changes nothing else.

Run the scheduler (reminders, and notifications for closed apps) in a second terminal:

```bash
php artisan schedule:work
```

In production, use a cron entry that runs `php artisan schedule:run` every minute instead.

FitSync settings in `.env`:

| Variable | Default | Meaning |
|----------|---------|---------|
| `FITSYNC_TIMEZONE` | `Asia/Damascus` | The platform's day boundaries: what counts as "today", and when reminders and slots fall |
| `FITSYNC_CURRENCY` | `SYP` | Currency for prices and invoices |
| `FITSYNC_OTP_LOGIN` | `true` | Require an OTP code on every login |
| `FITSYNC_OTP_EXPOSE` | `false` | **Development only.** Returns the OTP code in the API response, so the demo runs without a mail server. It only works when `APP_ENV` is `local`. `.env.example` turns it on for the demo. |
| `FITSYNC_PASSWORD_MAX_AGE_DAYS` | `180` | Password expiry |
| `FITSYNC_VIDEO_BASE_URL` | `https://meet.jit.si` | Video room host |
| `FITSYNC_FREE_CANCEL_HOURS` | `12` | Until how many hours before a session an athlete can cancel for free |
| `FITSYNC_LATE_REFUND_PERCENT` | `50` | How much of a card payment goes back after that |
| `FITSYNC_NOMINATIM_URL` | `https://nominatim.openstreetmap.org/search` | Main source for "Gyms near me" |
| `FITSYNC_OVERPASS_URLS` | two public Overpass servers | Backup sources, comma-separated, tried in order |

"Gyms near me" needs the server to make HTTPS requests. If PHP reports *cURL error 60 (SSL certificate)*, point `curl.cainfo` and `openssl.cafile` in `php.ini` at a CA bundle, for example `C:\Program Files\Git\mingw64\etc\ssl\certs\ca-bundle.crt`. XAMPP's PHP already ships one.

Without `FITSYNC_OTP_EXPOSE`, configure `MAIL_*` so that codes are emailed. With the default `MAIL_MAILER=log`, codes are written to `storage/logs/laravel.log`.

### Frontend

```bash
cd frontend
npm install
npm run dev                   # http://localhost:5173
```

The app calls `http://127.0.0.1:8000/api` by default. To use another API, create `frontend/.env.local` containing:

```
VITE_API_URL=https://your-api.example.com/api
```

`npm run build` produces a static site in `frontend/dist`. Its service worker caches the app shell, so it keeps working offline.

## Online demo

[![Deploy to Render](https://render.com/images/deploy-to-render-button.svg)](https://render.com/deploy?repo=https://github.com/iQ-coder/FitSync)

The `Dockerfile` packs the app and the API into one container on one https address, and `render.yaml` sets it up on Render's free plan (no payment card). What to expect:

- It runs with `APP_ENV=demo`: sample data dated today, login codes shown on the screen instead of emailed, and shared demo accounts whose password cannot be changed. **Do not put real personal data on it.**
- Everything visitors add is erased when the free server sleeps (after 15 minutes without visits) and every night. Waking up takes a minute or more, so open the site before a presentation.
- `bash deploy/check.sh https://your-site.onrender.com` checks the site and signs in with every role.

On a phone, use **Settings > Install the app** to put FitSync on the home screen.

### Tests

```bash
cd backend
php artisan test              # 188 feature tests, in-memory SQLite
```

## Demo data

Every demo account uses the password **`DemoPassword!123`**.

| Role | Email |
|------|-------|
| Admin | `admin@fitsync.test` |
| Athlete | `athlete@example.test` (also `other@example.test` and `sami@example.test`) |
| Trainer | `trainer@example.test` (also `rania.trainer@example.test`) |
| Trainer awaiting verification | `new.trainer@example.test` |
| Nutritionist | `nutritionist@example.test` |
| Gym owner | `owner@example.test` |

**Test cards** for the simulated gateway (any future expiry date and any 3-digit CVC):

| Card number | Result |
|-------------|--------|
| `4242 4242 4242 4242` | Approved |
| `4000 0000 0000 0002` | Declined |
| `4000 0000 0000 9995` | Insufficient funds |

**Supplement QR codes**: type these on the *Supplement Check* page, or scan a printed label.

| Code | Result |
|------|--------|
| `FS-TUB-DEMOWHEYUNUSED00` | Genuine package that nobody has registered yet |
| `FS-TUB-DEMOWHEYCLAIMED0` | Copied-label warning (the package belongs to `other@example.test`) |
| `FS-SUP-DEMOWHEYAUTHENTI` | Registered product (same code on every package) |
| `FS-SUP-DEMOOMEGAEXPIRED` | Expired |
| `FS-SUP-DEMOGAINERUNVERI` | Distributor not approved |
| Any other code | Unknown product (possible counterfeit) |

## Differences from the original ERD

- The notifications table is called `user_notifications`, so that it does not clash with Laravel's built-in `notifications` table.
- `gyms.latitude` and `gyms.longitude` were added, so gyms can be shown on the map.
- `foods.brand` was added for packaged products such as Hawa Al Sham and New Park.
- `payment.membership_id` was added, so that gym membership fees go through the same payments and invoices as bookings.
- The existing `progress_*` tables, which hold body measurements and goals, were kept alongside the new workout-logging tables.

## Credits

Exercise drawings: [Everkinetic](https://github.com/everkinetic/data) and [Workout Guide](https://github.com/bryllim/workout-guide) by Bryl Lim, [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/), changed for FitSync. Details: [frontend/public/exercises/LICENSE.md](frontend/public/exercises/LICENSE.md).
