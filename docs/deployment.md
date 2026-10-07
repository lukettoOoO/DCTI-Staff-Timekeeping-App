# Universal Deployment Guide

This guide details the deployment procedure for **DCTI Staff Timekeeping App** across all Nextcloud server architectures.

---

## 1. Overview

Deploying or updating the application requires only **3 standard shell commands**:

```text
[1. Extract release tarball into custom_apps/]
                   ↓
[2. Set web server permissions (chown)]
                   ↓
[3. Enable application via OCC (occ app:enable)]
```

> [!NOTE]
> The pre-built release package (`dctistafftimekeepingapp.tar.gz`) is **~2.0 MB** and bundles all compiled assets (`js/`, `css/`) and production PHP dependencies (`vendor/`).
> **Target servers do NOT require Node.js, npm, git, or Composer. Those are only used for development environments of the app.**

---

## 2. Step 0: Download the Release Archive (GitLab UPT)

Before deploying, fetch the pre-built `.tar.gz` package onto your target server into `/tmp`:

```bash
# Option A: Download directly using wget (standalone pre-built package ~2.0 MB)
wget https://gitlab.upt.ro/luca.mihut/dcti-staff-timekeeping-app/-/raw/main/dist/dctistafftimekeepingapp.tar.gz -O /tmp/dctistafftimekeepingapp.tar.gz

# Option B: Download using curl
curl -fsSL "https://gitlab.upt.ro/luca.mihut/dcti-staff-timekeeping-app/-/raw/main/dist/dctistafftimekeepingapp.tar.gz" -o /tmp/dctistafftimekeepingapp.tar.gz
```

> [!NOTE]
> * **Standalone Production Archive (`dist/dctistafftimekeepingapp.tar.gz` - Recommended)**:
>   Bundles all compiled frontend assets (`js/`, `css/`) and production PHP dependencies (`vendor/`). Extract directly and run immediately with **0 build tools**.
> * **Git Archive Source Code (`/-/archive/v1.0.4/dcti-staff-timekeeping-app-v1.0.4.tar.gz`)**:
>   Raw uncompiled source tree. If downloading the git source archive, you must manually run `npm install && npm run build` and `composer install --no-dev` before enabling the app in Nextcloud.

---

## 3. Server Deployment (Copy-Paste Commands)

Run the corresponding 3 commands depending on the server and installed Nextcloud service:

### A. Nextcloud AIO (All-in-One Docker)
*(Default web server user in container is UID `33:33`)*
*(Note: Adjust the path if your Docker volume root is mounted under `/srv/docker-data/...` or `/var/lib/docker/...`)*

```bash
# 1. Extract tarball into custom_apps volume
sudo tar -xzf /tmp/dctistafftimekeepingapp.tar.gz -C /srv/docker-data/volumes/nextcloud_aio_nextcloud/_data/custom_apps/

# 2. Set ownership to UID 33 (container www-data user)
sudo chown -R 33:33 /srv/docker-data/volumes/nextcloud_aio_nextcloud/_data/custom_apps/dctistafftimekeepingapp

# 3. Enable application in container
sudo docker exec --user www-data nextcloud-aio-nextcloud php occ app:enable dctistafftimekeepingapp
```

---

### B. Bare-Metal Ubuntu / Debian (Apache or Nginx + PHP-FPM)

```bash
# 1. Extract tarball into apps or custom_apps directory
sudo tar -xzf /tmp/dctistafftimekeepingapp.tar.gz -C /var/www/nextcloud/apps/

# 2. Set ownership to www-data
sudo chown -R www-data:www-data /var/www/nextcloud/apps/dctistafftimekeepingapp

# 3. Enable application via OCC
sudo -u www-data php /var/www/nextcloud/occ app:enable dctistafftimekeepingapp
```

---

### C. Standard Docker Compose (Official Nextcloud Image)
*(!!! Paths/docker might be at different locations but the nextcloud directory structure should be the same)*

```bash
# 1. Extract tarball into mounted custom_apps folder
tar -xzf dctistafftimekeepingapp.tar.gz -C ./custom_apps/

# 2. Set ownership (UID 33)
sudo chown -R 33:33 ./custom_apps/dctistafftimekeepingapp

# 3. Enable application
docker compose exec --user www-data app php occ app:enable dctistafftimekeepingapp
```

---

### D. Bare-Metal RHEL / Rocky Linux / AlmaLinux (Apache & SELinux)
*(!!! Paths/docker might be at different locations but the nextcloud directory structure should be the same)*

```bash
# 1. Extract tarball into custom_apps directory
sudo tar -xzf dctistafftimekeepingapp.tar.gz -C /var/www/html/nextcloud/custom_apps/

# 2. Set ownership and restore SELinux context
sudo chown -R apache:apache /var/www/html/nextcloud/custom_apps/dctistafftimekeepingapp
sudo restorecon -Rv /var/www/html/nextcloud/custom_apps/dctistafftimekeepingapp

# 3. Enable application
sudo -u apache php /var/www/html/nextcloud/occ app:enable dctistafftimekeepingapp
```

---

### E. Nextcloud Snap
*(!!! Paths/docker might be at different locations but the nextcloud directory structure should be the same)*

```bash
# 1. Extract tarball into snap extra-apps directory
sudo tar -xzf dctistafftimekeepingapp.tar.gz -C /var/snap/nextcloud/current/nextcloud/extra-apps/

# 2. Set ownership
sudo chown -R root:root /var/snap/nextcloud/current/nextcloud/extra-apps/dctistafftimekeepingapp

# 3. Enable application
sudo nextcloud.occ app:enable dctistafftimekeepingapp
```

---

## 3. Upgrades (Updating to a Newer Version)

The upgrade workflow uses the exact same steps, with `app:update` as the final command:

```bash
# 1. Extract new tarball (overwrites existing files cleanly)
sudo tar -xzf dctistafftimekeepingapp.tar.gz -C <path_to_custom_apps>/

# 2. Re-apply permissions
sudo chown -R <web_user>:<web_group> <path_to_custom_apps>/dctistafftimekeepingapp

# 3. Apply updates and run database migrations
<occ_command> app:update dctistafftimekeepingapp
```

---

## 4. Building the Release Archive (Developer Only)

Run the packager script locally or in CI:

```bash
./scripts/package.sh
```

**Actions executed by the script:**
1. Compiles frontend assets: `npm run build` $\rightarrow$ outputs `js/` and `css/`.
2. Installs production PHP dependencies: `composer install --no-dev --no-scripts --optimize-autoloader`.
3. Creates standalone archive: `dist/dctistafftimekeepingapp.tar.gz` (~2 MB).
4. Restores development dependencies in local workspace.

---

## 5. Quick Reference & FAQ

* **Compatibility:** Nextcloud 31 to 40 (not released yet, for higher Nextcloud versions than 40, please update `info.xml` file), PHP 8.1+.
* **Required PHP Extensions:** `php-gd` and `php-zip` (required by `PhpSpreadsheet` for Excel export; pre-installed in Docker/AIO).
* **PHP Memory:** Recommended `memory_limit = 512M` for multi-sheet spreadsheet generation.
* **Database Impact:** Nextcloud provisions a single table automatically via migration: `oc_dctistaff_activities` with 2 indexes. No manual SQL required.
* **Disable Application:**
  ```bash
  <occ_command> app:disable dctistafftimekeepingapp
  ```
* **Uninstall Application:**
  Run `app:disable` above, then remove the folder `<custom_apps>/dctistafftimekeepingapp`.
