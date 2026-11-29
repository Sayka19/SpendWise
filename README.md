# SpendWise

An AI-assisted personal finance manager for Bangladesh. Users record income and expenses, set monthly budgets and savings goals, and see dashboards, reports, a next-month spending forecast and personalised insights. All amounts are in Bangladeshi Taka (BDT). Built for East West University, CSE479 Web Programming (group *Reactors*).

## Features

| Role | What they can do |
|---|---|
| **Guest** | View the home, features, about, privacy and terms pages; register; log in |
| **Registered user** | Manage profile, income, expenses, custom categories, monthly budgets (with 80%/100% alerts) and savings goals (with progress alerts); dashboard; weekly/monthly/custom reports (PDF, print, CSV); AI category suggestion while typing an expense; next-month expense forecast; spending insights; download all their data; delete their account |
| **Administrator** | System statistics; activate/deactivate users; manage default categories; system settings (alert threshold, registrations on/off); ML monitoring; printable usage report; activity log. Admins **cannot** see individual users' financial records |

## Technology

PHP 8 + MariaDB/MySQL (PDO), Bootstrap 5 (self-hosted), Python 3 + scikit-learn for the ML features. No external services are called at run time: fonts, icons and scripts are served from `assets/vendor`.

## Requirements

- XAMPP (Apache + MariaDB + PHP 8.x) on Windows
- Optional but recommended: Python 3.10+ for the AI features. Without it the app still works (keyword suggestions, average-based forecast).

## Install (new machine)

1. Copy this folder to `C:\xampp\htdocs\spendwise` and start **Apache** and **MySQL** in the XAMPP control panel.
2. Create the database: open phpMyAdmin → **Import** → choose `database/install.sql`.
   (Or: `C:\xampp\mysql\bin\mysql.exe -u root < database\install.sql`)
3. Create the first administrator (no default login exists):
   `C:\xampp\php\php.exe database\create_admin.php`
4. Open <http://localhost/spendwise/> and log in with that admin account.

### AI features (optional)

```
python -m pip install -r ml/requirements.txt
python ml/training/train_category.py        # only needed if ml/models is missing or you changed the data
```

Double-click `ml/start_ml_service.bat` to start the fast prediction service (replies in milliseconds). If it is not running the app starts Python per request instead, which takes a few seconds. The admin page **ML monitoring** shows whether the service is running and has a button to test the engine.

If Python is not on the PATH, set `ML_PYTHON` in `includes/ml.php` to the full path of `python.exe`. The saved model was built with scikit-learn 1.9; if it fails to load on another version, run the training script again.

## Configuration

| Setting | Where | Default |
|---|---|---|
| Database host / name / user / password | environment variables `SPENDWISE_DB_HOST`, `SPENDWISE_DB_NAME`, `SPENDWISE_DB_USER`, `SPENDWISE_DB_PASS` (read by `config/db.php`) | `localhost` / `spendwise` / `root` / empty (XAMPP) |
| URL path of the app | `BASE_URL` in `includes/auth_check.php` and the `ErrorDocument` lines in `.htaccess` | `/spendwise` |
| Show PHP errors while developing | environment variable `SPENDWISE_DEBUG=1` | off (errors are logged, never shown) |
| Password-reset code by e-mail (Gmail) | copy `config/mail.example.php` to `config/mail.local.php` and fill it in (needs a Google App Password); check it with `php tests\send_test_mail.php` | not configured |
| Support e-mail shown in the legal pages | `CONTACT_EMAIL` in `config/app.php` | placeholder, **replace it** |
| Alert threshold, registrations open | Admin → Settings | 80%, open |

## Testing

With Apache and MySQL running:

```
C:\xampp\php\php.exe tests\smoke_test.php
```

It registers a temporary user, runs about 60 checks (pages load, access control, CSRF, validation, escaping, brute-force lock, logout, data export and deletion, blocked folders, security headers) and deletes the user afterwards.

## Backups

Double-click `database/backup.bat` (or schedule it in Windows Task Scheduler). It writes a dated `.sql` file to `database/backups/` (not reachable from the web) and keeps the newest 14.

## Security overview

Password hashing (bcrypt), CSRF tokens on every form, prepared statements everywhere, output escaping, role-based access with per-request account checks, login lock-out after repeated failures, 30-minute idle session timeout, POST-only logout, security headers including a strict Content-Security-Policy, no third-party requests, admin cannot read user finance data, folders with code/config/models blocked from the web, errors logged but never shown.

## Machine learning notes

- **Category suggestion:** calibrated linear SVM on word and character n-grams (English, Banglish, Bangla). Suggestions appear only when the model is at least 65% confident. Measured on held-out *synthetic* items it scores about 56% accuracy overall, and about 75% of the suggestions it chooses to show are correct. This is **not** real-world accuracy.
- **Forecast:** ridge regression on the last 3-6 full monthly totals, blended with the recent average. It needs at least 3 full months.
- **Insights:** rule-based calculations on the user's own records.
- Training data: `ml/datasets/expense_categories.csv` (synthetic) and `ml/datasets/extra_items.csv` (hand-written item list). No third-party datasets are used.
- Descriptions are never sent to outside services. The feedback log stores only suggested/final category names and confidence, never the description.

## Before running this for real users

- Serve it over **HTTPS** (the session cookie becomes `Secure` and HSTS is sent automatically).
- Create a dedicated MySQL user with a strong password and set the `SPENDWISE_DB_*` variables. Do not use `root`.
- Replace the placeholder support e-mail in the privacy policy and terms, and have them reviewed for your jurisdiction.
- Run `database/backup.bat` on a schedule and test a restore.
- XAMPP is a development bundle; use a hardened Apache/PHP/MariaDB setup for production.
- Not yet included: e-mail verification and self-service password reset (both need an outgoing mail service).

## Design system

One palette and one type stack are shared by the public site, the user area and the admin area: `assets/css/theme.css` holds the colour variables (brand green `#087c58`, dark `#062a1e`, accent `#34d399`, status colours) and re-points Bootstrap's theme to them. Text colours were checked against WCAG AA (4.5:1). Poppins covers Latin text; Noto Sans Bengali (both self-hosted) covers Bangla and the taka sign. On phones the data tables turn into one card per row.

## Project layout

```
admin/      administrator pages          auth/      login, register, logout
user/       registered-user pages        includes/  shared PHP (auth, ML bridge, insights, layouts)
ml/         Python models, training, service   database/  install + upgrade SQL, admin tool, backup
assets/     css, js, images, vendor (self-hosted libraries)   tests/  smoke test
```

## Licences

See `THIRD_PARTY_NOTICES.md`. Copyright of SpendWise itself belongs to its authors (see the group details in the project proposal); decide and add a project licence before sharing the code publicly.
