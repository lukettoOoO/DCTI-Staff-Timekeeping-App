# DCTI Staff Timekeeping App

A fully integrated Nextcloud application designed for the staff of the Department of Computer and Information Technology (DCTI) at Universitatea Politehnica Timișoara. It automates the extraction of individual teaching timetables, provides an interactive calendar to log additional activities, and generates official monthly timesheets and annexes.

---

1. **Timetable Upload Screen**: `docs/screenshots/timetable_upload.png` (displays the Excel upload drag-and-drop area and the claimed courses table).
2. **Interactive Calendar View**: `docs/screenshots/calendar_view.png` (displays the weekly calendar with logged activities, showing resize handles or drag operations).
3. **Document Download Settings**: `docs/screenshots/document_download.png` (displays the settings form, leave periods, and Excel download cards).
4. **Generated Documents** (already included in `docs/`):
    * *Timesheet Annex*: `docs/annex_result_example.png` (shows the detailed daily log of course slots and activities).
    * *Monthly Timekeeping Grid*: `docs/monthly_timesheet_timekeeping_example.png` (shows the overall month hours and signatures block).
    * *Monthly Summary Sheet*: `docs/monthly_timesheet_month_example.png` (shows the calendar day grid matching log entries).
    * *Leave Periods and Holidays Sheet*: `docs/monthly_timesheet_holidays_and_leaves_example.png` (shows calculated legal leaves and holidays).

---

## How to use:

Logging your activities and generating official documents is a simple 3-step process:

### 1. Import Your Timetable
1. Navigate to the **Import Timetable** tab (`Timetable file upload` in the sidebar).
2. Click **See ideal timetable format** if you need to review the expected Excel structure.
3. Drag and drop or browse to upload your official `.xlsx` timetable file.
4. The system parses the file and automatically identifies the courses associated with your **Nextcloud** account's name.
5. In the interactive table below, review the courses:
   * **Claim**: Assign any additional courses to yourself.
   * **Edit/Delete**: Manually adjust hours, locations, or names.
   * **Add Course**: Insert custom hours directly.
6. When done, click **Next: Timetable View**.

### 2. Manage the Calendar
1. You will be redirected to the **Calendar view** showing the current week.
2. The extracted timetable is automatically imported into your calendar and populated across the relevant weeks.
3. **Interactive Adjustments**:
   * **Drag-and-Drop**: Drag any activity card to move it to a different day or time slot.
   * **Resize**: Hover over the top or bottom of a card and drag the handles to expand or shrink the duration (computes in 1-hour increments).
   * **Edit Scope**: Moving, resizing, or deleting a card triggers the scope modal. Choose **Apply to current week only** (decouples this instance) or **Apply to all weeks** (updates the recurring series).
   * **Manual Add**: Click on any empty cell or the **Add Activity** button to manually log an activity (ex. research, administrative duties).
4. To wipe the calendar and start fresh, click **Reset**.

### 3. Customize & Download Documents
1. Click **Next: Generate Documents** in the calendar header or select the **Document download** tab.
2. Pre-fill your document metadata, if needed:
   * **Name on Document** and **Nr. Crt.**
   * **Academic Rank** (select a predefined degree or write a custom one under *Other*).
   * **Month** and **Year** (defaults to the currently selected calendar date).
3. **Leave Periods**: Add dates for your vacation or sick leaves. These days are automatically marked as non-working days on the generated timesheet.
4. **Observations**: Add text comments (e.g., delegations or special projects) to be appended at the bottom of the annex.
5. Click **Download Excel** on the respective cards:
   * **Timesheet Annex**: Generates weekly sheets detailing day-by-day activities.
   * **Monthly Timesheet**: Generates a monthly summary sheet, calendar day grid ("Luna"), and holidays overview ("Zile Libere").

---

## Tech Stack:

* **Frontend**: Vue 3 (Composition API / `<script setup>`), TypeScript, Vite, CSS Modules, and `@nextcloud/vue` for a native look.
* **Backend**: Nextcloud AppFramework (PHP), Database Migrations (Nextcloud uses Postgres internally), QueryBuilder, and `PhpSpreadsheet` for Excel parsing and generation.

---

## Codebase Structure:

```bash
dctistafftimekeepingapp/
├── appinfo/          # app metadata and route definitions (info.xml, routes.php)
├── docs/             # documentation markdown files and asset examples
├── js/               # compiled production frontend scripts
├── css/              # compiled production frontend styles
├── lib/              # backend PHP code
│   ├── AppInfo/      # bootstrapping and registration (Application.php)
│   ├── Controller/   # controllers handling requests (ActivityController.php, DocumentController.php)
│   ├── Db/           # database layer (ActivityMapper.php, Activity.php Entity)
│   ├── Migration/    # versioned database schema upgrades
│   └── Service/      # core business logic (ActivityService.php, excel parsers)
├── src/              # frontend Vue 3 application source code
└── templates/        # entry HTML/PHP template (index.php)
```

---

## App Setup:

### Prerequisites:
* Node.js (LTS version, e.g., v24)
* npm (v11+)
* A running Nextcloud instance (e.g., Nextcloud AIO docker container)

### Step-by-Step Installation
1. Clone the repository into your Nextcloud's `custom_apps` directory:
   ```bash
   cd /path/to/nextcloud/custom_apps/
   git clone https://gitlab.upt.ro/luca.mihut/dcti-staff-timekeeping-app.git
   cd dctistafftimekeepingapp
   ```
2. Install frontend dependencies and run the build:
   ```bash
   npm install
   npm run dev       # for development build
   npm run watch     # to rebuild automatically on save
   npm run build     # for production compression
   ```
3. Enable the application inside Nextcloud via OCC:
   ```bash
   sudo docker exec --user www-data nextcloud-aio-nextcloud php occ app:enable dctistafftimekeepingapp
   ```
4. If you perform database updates or change the version in `appinfo/info.xml`, run:
   ```bash
   sudo docker exec --user www-data nextcloud-aio-nextcloud php occ app:update dctistafftimekeepingapp
   ```

---

## Documentation Links:
Detailed architectural documentation can be found in the `docs/` directory:
* [Backend Database Architecture](docs/backend-db.md)
* [Backend PHP & Nextcloud APIs](docs/backend-api.md)
* [Frontend Vue 3 & Interaction Logic](docs/frontend-vue.md)

---

## Contact:

Mihuț Luca-Adrian - [luca.mihut@student.upt.ro]

