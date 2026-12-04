# DCTI Staff Timekeeping App

## [See deployment procedure](docs/deployment.md)

A fully integrated Nextcloud application designed for the staff of the Department of Computer and Information Technology (DCTI) at Universitatea Politehnica Timișoara. It automates the extraction of individual teaching timetables, provides an interactive calendar to log additional activities, and generates official monthly timesheets and annexes.

---

## Screenshots:

### 1. Timetable Upload Screen
![Timetable Upload Screen](docs/screenshots/timetable_upload.png)

### 2. Interactive Calendar View
![Interactive Calendar View](docs/screenshots/calendar_view.png)

### 3. Document Download Settings
![Document Download Settings](docs/screenshots/document_download.png)

### 4. Generated Documents
* **Timesheet Annex**:
  ![Timesheet Annex](docs/screenshots/annex_result_example.png)
* **Monthly Timekeeping Grid**:
  ![Monthly Timekeeping Grid](docs/screenshots/monthly_timesheet_timekeeping_example.png)
* **Monthly Summary Sheet**:
  ![Monthly Summary Sheet](docs/screenshots/monthly_timesheet_month_example.png)
* **Leave Periods and Holidays Sheet**:
  ![Leave Periods and Holidays Sheet](docs/screenshots/monthly_timesheet_holidays_and_leaves_example.png)

---

## How to use:

Logging your activities and generating official documents is a simple 3-step process:

### 1. Import Your Timetable
1. Navigate to the **Import Timetable** tab (`Timetable file upload` in the sidebar).
2. Click **See ideal timetable format** if you need to review the expected Excel structure, or **See how to download the timetable** for step-by-step instructions on downloading the official file from UPT SharePoint.
3. Drag and drop or browse to upload your official `.xlsx` timetable file.
4. The system parses the file and automatically identifies the courses associated with your **Nextcloud** account's display name (`claimed` courses are highlighted across the entire row).
5. In the interactive table below, review the courses:
   * **Filter by Staff or Search**: Use the staff dropdown filter, the *Show only my courses* toggle, or the keyword search bar to quickly locate entries.
   * **Claim / Unclaim**: Assign additional courses to yourself or release wrongly claimed ones (`original_staff` is preserved so unclaiming restores the original instructor).
   * **Edit / Delete**: Manually adjust hours, locations, or names.
   * **Add Course**: Insert custom hours directly.
6. When done, click **Next: Timetable View** (the button displays the count of currently claimed activities).

### 2. Manage the Calendar
1. You will be redirected to the **Calendar view** showing your active period (your selected month/year persists across tab switches).
2. The extracted claimed timetable entries are automatically imported into your calendar and populated across the relevant weeks.
3. **Interactive Adjustments**:
   * **Navigation & Hours Summary**: Use the **Month**/**Year**/**Week** selectors, **Prev week** / **Next week** (continuous across month and year boundaries), **Today** shortcut button, and live **Week / Month hours** pills (`worked / normed h`) in the compact period bar.
   * **Drag-and-Drop**: Drag any activity card to move it to a different day or time slot.
   * **Resize**: Hover over the top or bottom of a card and drag the handles to expand or shrink the duration (computes in 1-hour increments).
   * **Edit Scope**: Moving, resizing, or deleting a card triggers the scope modal. Choose **Apply to current week only** (decouples this instance) or **Apply to all weeks** (updates the recurring series across 6 consecutive months starting from the selected calendar month).
   * **Manual Add**: Click on any empty cell or the **Add Activity** button to manually log an activity (ex. research, administrative duties).
4. To wipe the calendar and start fresh, click **Reset**.

### 3. Customize & Download Documents
1. Click **Next: Generate Documents** in the calendar header or select the **Document download** tab.
2. Pre-fill your document metadata, if needed (preferences such as document name, academic rank, CRT number, Catholic holiday toggle, leave periods, and observations are saved per account in browser `localStorage`):
   * **Name on Document** and **Nr. Crt.**
   * **Academic Rank** (select a predefined degree or write a custom one under *Other*).
   * **Month** and **Year** (defaults to the currently selected calendar date).
   * **Include Catholic Easter & Pentecost public holidays**: Optional checkbox (unchecked by default; legal fixed holidays and Orthodox Easter/Pentecost are always included).
3. **Leave Periods**: Add dates for your vacation or sick leaves. These intervals show live validation and automatic working-day counts in the UI, and populate the `Concedii Cd` summary table on the `Zile_libere+CO` sheet of the generated Monthly Timesheet workbook, without altering the daily cells on `Anexa_Pontaj` or `Pontaj`.
4. **Observations**: Add text comments (e.g., delegations or special projects) to be appended at the bottom of the annex.
5. Click **Download Excel** on the respective cards:
   * **Timesheet Annex**: Generates weekly sheets detailing day-by-day activities.
   * **Monthly Timesheet**: Generates a monthly summary sheet ("Pontaj"), calendar day grid ("Luna"), and holidays/leave overview ("Zile_libere+CO"). The generated workbook preserves the reference document's functional Excel formulas and named ranges, so dates and totals can be recalculated after editing.

---

## Tech Stack:

* **Frontend**: Vue 3 (Composition API / `<script setup>`), TypeScript, Vite, CSS Modules, and `@nextcloud/vue` for a native look.
* **Backend**: Nextcloud AppFramework (PHP 8.1–8.4), Database Migrations (supports MariaDB/MySQL and PostgreSQL via Nextcloud QueryBuilder), `ILockingProvider` per-user concurrency locking, and `PhpSpreadsheet` for Excel parsing and generation.

---

## Codebase Structure:

```bash
dctistafftimekeepingapp/
├── appinfo/          # app metadata and route definitions (info.xml)
├── docs/             # documentation markdown files and asset examples
├── img/              # app icons and static images (e.g., timetable download guide)
├── js/               # compiled production frontend scripts
├── css/              # compiled production frontend styles
├── lib/              # backend PHP code
│   ├── AppInfo/      # bootstrapping and service registration (Application.php)
│   ├── Controller/   # controllers handling requests (PageController.php, ActivityController.php, DocumentController.php)
│   ├── Data/         # Excel parsing & generation services (TimetableDataService.php, DocumentDataService.php)
│   ├── Db/           # database layer (ActivityMapper.php, Activity.php Entity)
│   ├── Migration/    # versioned database schema upgrades
│   ├── Service/      # core business logic & validation (ActivityService.php)
│   └── Util/         # identity & timezone helpers (UserIdentityHelper.php)
├── src/              # frontend Vue 3 application source code
└── templates/        # entry HTML/PHP template (index.php)
```

---

## App Setup & Deployment

> [!TIP]
> For the complete, uniform deployment guide covering all architectures (**Nextcloud AIO, Docker Compose, Bare-Metal Ubuntu/Debian, RHEL/Rocky with SELinux, Snap, and Kubernetes**) as well as zero-downtime updates and automated scripts, refer to the **[Universal Deployment Guide](docs/deployment.md)**.

### Prerequisites:

#### On the Nextcloud Server (Runtime Environment):
* **Nextcloud Version:** Compatible with **Nextcloud 31** up to **Nextcloud 40** (as defined in `appinfo/info.xml`).
* **PHP Version:** Compatible with **PHP 8.1 or higher** (as defined in `composer.json`).
* **PHP Extensions:** The app uses `PhpSpreadsheet` for Excel parsing and generation. The PHP runtime running Nextcloud **must** have these extensions enabled:
  * `php-gd` (for chart and image processing. **Pre-installed in Nextcloud AIO / Docker**; must be installed manually on Bare Metal via `apt install php-gd`).
  * `php-zip` (required to read/write compressed `.xlsx` files. **Pre-installed in Nextcloud AIO / Docker**; must be installed manually on Bare Metal via `apt install php-zip`).
  * `php-xml`, `php-mbstring`, and `php-json` (already active, as they are standard requirements for Nextcloud itself).
* **PHP Memory Limit:** Recommended `512M` or higher for generating multi-sheet timesheet workbooks.

#### On the Build / Installation Machine (only required during packaging/development, NOT on production servers):
* **Composer:** Required to install PHP backend dependencies (like `PhpSpreadsheet`).
* **PHP CLI & Extensions:** PHP 8.1+ with CLI tools and the `php-mbstring`, `php-xml`, `php-zip`, `php-gd` extensions (needed by Composer and dev tools).
* **Node.js & npm:** Required to compile the frontend assets (Node.js v20+ or v24+, npm v10+ or v11+).

##### Installing Build Tools on Debian / Ubuntu:
```bash
# 1. Install PHP CLI, Composer, and required extensions
sudo apt update
sudo apt install -y php-cli php-mbstring php-xml php-zip php-gd composer

# 2. Install Node.js & npm (Node 20+ LTS via NodeSource recommended)
curl -fsSL https://deb.nodesource.com/setup_20.x | sudo -E bash -
sudo apt install -y nodejs
```

### Production Deployment (Pre-built Release Archive)

Production servers do **not** need Node.js or Composer installed.

1. **Download the latest release archive from GitLab UPT:**
   ```bash
   wget https://gitlab.upt.ro/-/project/3650/uploads/b42465a3ac14feaf973ec1221bbed845/dctistafftimekeepingapp.tar.gz -O /tmp/dctistafftimekeepingapp.tar.gz
   ```

2. **Extract to your Nextcloud server's `apps` (or `custom_apps`) directory:**
   ```bash
   # On Bare-Metal:
   sudo tar -xzf /tmp/dctistafftimekeepingapp.tar.gz -C /var/www/nextcloud/apps/

   # On Nextcloud AIO (Docker):
   sudo tar -xzf /tmp/dctistafftimekeepingapp.tar.gz -C /var/lib/docker/volumes/nextcloud_aio_nextcloud/_data/custom_apps/
   ```

3. **Set permissions:**
   ```bash
   # On Bare-Metal Debian/Ubuntu:
   sudo chown -R www-data:www-data /var/www/nextcloud/apps/dctistafftimekeepingapp

   # On Nextcloud AIO (Docker):
   sudo chown -R 33:33 /var/lib/docker/volumes/nextcloud_aio_nextcloud/_data/custom_apps/dctistafftimekeepingapp
   ```

4. **Enable the application via OCC:**
   ```bash
   # On Bare-Metal Debian/Ubuntu:
   sudo -u www-data php /var/www/nextcloud/occ app:enable dctistafftimekeepingapp

   # On Nextcloud AIO (Docker):
   sudo docker exec --user www-data nextcloud-aio-nextcloud php occ app:enable dctistafftimekeepingapp
   ```

---

### Alternative: Development Setup (Build from Git)
If developing locally or contributing to the codebase:

### 2. Build & Install Dependencies
Run these commands in the `dctistafftimekeepingapp` project root (either on your server if using Option A, or on your local machine if using Option B):

```bash
# 1. Install frontend dependencies
npm install

# 2. Compile the production assets (creates js/ and css/ directories)
npm run build

# 3. Install backend dependencies (Composer)
# Production install (skips dev tools like phpunit, psalm, etc.):
composer install --no-dev

# OR development install (includes phpunit, requires php-mbstring):
composer install
```

> [!TIP]
> **Composer Platform Requirement Issues:**
> If `composer install` fails because your host PHP CLI is missing certain extensions (such as `ext-mbstring` or `ext-gd`), but the app will run inside Docker/Nextcloud where those extensions are present:
> - Recommended: Use `composer install --no-dev` for production deployments.
> - Or bypass platform checks on the host: `composer install --ignore-platform-reqs`
> - Or install the missing extension on your host: `sudo apt install php-mbstring`

---

#### Important note on Permissions (Bare Metal only):
Ensure the web server user (usually `www-data` or `apache`) has proper ownership of the folder:
```bash
sudo chown -R www-data:www-data /var/www/nextcloud/custom_apps/dctistafftimekeepingapp
```

---

### 3. Enable the Application via OCC

Run the app enable command using the web server user:

#### For Nextcloud AIO (Docker):
```bash
sudo docker exec --user www-data nextcloud-aio-nextcloud php occ app:enable dctistafftimekeepingapp
```

#### For Nextcloud Bare Metal:
```bash
# On Debian/Ubuntu (using www-data):
sudo -u www-data php /var/www/nextcloud/occ app:enable dctistafftimekeepingapp

# On CentOS/RHEL/Fedora (using apache):
sudo -u apache php /var/www/html/nextcloud/occ app:enable dctistafftimekeepingapp
```

---

### 4. Database Schema and Version Updates
If you perform database updates, edit `appinfo/info.xml`, or upgrade the app version, run the update command:

#### For Nextcloud AIO (Docker):
```bash
sudo docker exec --user www-data nextcloud-aio-nextcloud php occ app:update dctistafftimekeepingapp
```

#### For Nextcloud Bare Metal:
```bash
# On Debian/Ubuntu (using www-data):
sudo -u www-data php /var/www/nextcloud/occ app:update dctistafftimekeepingapp

# On CentOS/RHEL/Fedora (using apache):
sudo -u apache php /var/www/html/nextcloud/occ app:update dctistafftimekeepingapp
```

---

### 5. Troubleshooting Common Installation Issues

* **`zsh: command not found: npm` or `bash: npm: command not found`:**
  Node.js and npm are not installed on the host. Follow the setup steps under [Prerequisites](#installing-build-tools-on-debian--ubuntu) to install Node.js 20+ and npm.
* **`phpunit/phpunit ... requires ext-mbstring * -> it is missing from your system`:**
  Composer failed during post-install hooks because host PHP CLI lacks the `mbstring` extension. Either install it (`sudo apt install php-mbstring` or `sudo apt install php8.4-mbstring`) or run a production install (`composer install --no-dev`).
* **Blank screen or 403/404 errors inside Nextcloud:**
  1. Confirm that frontend assets were built: verify that `js/` and `css/` exist (run `npm run build`).
  2. Confirm file permissions: ensure the app folder is owned by the web server user (UID `33` for Nextcloud AIO: `sudo chown -R 33:33 .`).

---

## Documentation Links:
Detailed architectural and operational documentation can be found in the `docs/` directory:
* [Universal Deployment Guide](docs/deployment.md) - Full deployment matrix across all server flavors, updates & troubleshooting
* [Backend Database Architecture](docs/backend-db.md)
* [Backend PHP & Nextcloud APIs](docs/backend-api.md)
* [Frontend Vue 3 & Interaction Logic](docs/frontend-vue.md)

---

## [See Notes](notes.md)

---

## Contact:

Mihuț Luca-Adrian - luca.mihut@student.upt.ro
Project Coordinators: Răzvan Cioargă, Valentin Stângaciu
