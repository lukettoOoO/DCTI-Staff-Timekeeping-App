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
> The pre-built release package (`dctistafftimekeepingapp.tar.gz`) is **~1.5 MB** and bundles all compiled assets (`js/`, `css/`) and production PHP dependencies (`vendor/`).
> **Target servers do NOT require Node.js, npm, git, or Composer. Those are only used for development environments of the app.**

---

## 2. Step 0: Download the Release Archive (GitLab UPT)

Before deploying, fetch the release package onto your target server into `/tmp`:

```bash
# Option A: Download directly using wget
wget https://gitlab.upt.ro/-/project/3650/uploads/3f76b531c67942a5de521baec5210de4/dctistafftimekeepingapp-v1.1.1.tar.gz -O /tmp/dctistafftimekeepingapp.tar.gz

# Option B: Download using curl
curl -fsSL "https://gitlab.upt.ro/-/project/3650/uploads/3f76b531c67942a5de521baec5210de4/dctistafftimekeepingapp-v1.1.1.tar.gz" -o /tmp/dctistafftimekeepingapp.tar.gz
```

---

## 3. Server Deployment (Copy-Paste Commands)

Run the corresponding 3 commands depending on the server and installed Nextcloud service:

### A. Nextcloud AIO (All-in-One Docker)
*(Default web server user in container is UID `33:33`)*
*(Note: Standard Docker volume path is `/var/lib/docker/volumes/...`; adjust if your host mounts volumes elsewhere)*

```bash
# 1. Extract tarball into custom_apps volume
sudo tar -xzf /tmp/dctistafftimekeepingapp.tar.gz -C /var/lib/docker/volumes/nextcloud_aio_nextcloud/_data/custom_apps/

# 2. Set ownership to UID 33 (container www-data user)
sudo chown -R 33:33 /var/lib/docker/volumes/nextcloud_aio_nextcloud/_data/custom_apps/dctistafftimekeepingapp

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

## 4. Upgrades (Updating to a Newer Version)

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

## 5. Building the Release Archive (Developer Only)

Run the packager script locally or in CI:

```bash
./scripts/package.sh
```

**Actions executed by the script:**
1. Cleans previous `build/`, `js/`, and `css/` directories and compiles fresh frontend assets (`npm run build` → outputs `js/` and `css/`, stripping `.map` source maps and `sourceMappingURL` comments from the archive).
2. Installs isolated production PHP dependencies into the staging folder (`composer install --no-dev --no-scripts --optimize-autoloader`) and removes non-runtime `vendor/` tests, examples, and docs.
3. Creates clean standalone archives: `dist/dctistafftimekeepingapp-v<version>.tar.gz` and `dist/dctistafftimekeepingapp.tar.gz`.

---

## 6. Quick Reference & FAQ

* **Compatibility:** Nextcloud 31 to 40 (not released yet, for higher Nextcloud versions than 40, please update `info.xml` file), PHP 8.1 to 8.4 (validated on PHP 8.4).
* **Required PHP Extensions:** `php-gd`, `php-zip`, `php-xml`, `php-mbstring`, and `php-intl` (required by Nextcloud and `PhpSpreadsheet` for Excel parsing/export; pre-installed in Docker/AIO).
* **PHP Memory:** Recommended `memory_limit = 512M` for multi-sheet spreadsheet generation.
* **Recommended File Permissions:** Directories `755` and regular files `644` (with `755` on `scripts/*.sh`), owned by the web server user (`www-data` or UID `33` in AIO). `scripts/deploy.sh` applies this automatically.
* **Database Impact:** Nextcloud provisions a single table automatically via migration: `oc_dctistaff_activities` (`user_id` `VARCHAR(64)` supports 36-char AD/LDAP UUIDs) with primary key `id` and composite index `dctistaff_act_uid_week_index` on `(user_id, week_key)`. No manual SQL required.
* **Disable Application:**
  ```bash
  <occ_command> app:disable dctistafftimekeepingapp
  ```
* **Uninstall Application:**
  Run `app:disable` above, then remove the folder `<custom_apps>/dctistafftimekeepingapp`.
