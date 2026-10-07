#!/usr/bin/env bash
# ==============================================================================
# DCTI Staff Timekeeping App - Production Release Packaging Script
# ==============================================================================
# This script bundles the application into a standalone, lightweight (~2 MB)
# archive (dist/dctistafftimekeepingapp.tar.gz) ready for deployment on any
# Nextcloud server without requiring Node.js or Composer on the target machine.
# ==============================================================================

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"
cd "${PROJECT_ROOT}"

APP_ID="dctistafftimekeepingapp"
BUILD_DIR="${PROJECT_ROOT}/build"
TARGET_DIR="${BUILD_DIR}/${APP_ID}"
DIST_DIR="${PROJECT_ROOT}/dist"

echo "=========================================================="
echo " Packaging: ${APP_ID}"
echo " Root:      ${PROJECT_ROOT}"
echo "=========================================================="

# 1. Dependency checks
command -v npm >/dev/null 2>&1 || { echo "[ERROR] npm is required but not installed."; exit 1; }
command -v composer >/dev/null 2>&1 || { echo "[ERROR] composer is required but not installed."; exit 1; }
command -v tar >/dev/null 2>&1 || { echo "[ERROR] tar is required but not installed."; exit 1; }

# 2. Extract version from appinfo/info.xml
VERSION="latest"
if [ -f "appinfo/info.xml" ]; then
    VERSION=$(grep -oPm1 "(?<=<version>)[^<]+" appinfo/info.xml || echo "latest")
fi
echo "[INFO] Detected version: v${VERSION}"

# 3. Clean previous build artifacts
echo "[INFO] Cleaning previous artifacts..."
rm -rf "${BUILD_DIR}"
mkdir -p "${TARGET_DIR}" "${DIST_DIR}"

# 4. Build frontend (Vite production build -> creates js/ and css/)
echo "[INFO] Building frontend assets (npm run build)..."
npm run build

if [ ! -d "js" ] || [ ! -d "css" ]; then
    echo "[ERROR] Frontend build failed: 'js/' or 'css/' directory missing."
    exit 1
fi

# 5. Install production-only backend PHP dependencies
echo "[INFO] Installing production PHP dependencies (composer --no-dev)..."
composer install --no-dev --no-scripts --optimize-autoloader --prefer-dist

# 6. Copy only runtime files into release staging directory
echo "[INFO] Staging production files..."
cp -R appinfo "${TARGET_DIR}/"
cp -R css "${TARGET_DIR}/"
cp -R js "${TARGET_DIR}/"
cp -R lib "${TARGET_DIR}/"
cp -R templates "${TARGET_DIR}/"
cp -R vendor "${TARGET_DIR}/"

[ -d "img" ] && cp -R img "${TARGET_DIR}/"
[ -f "CHANGELOG.md" ] && cp CHANGELOG.md "${TARGET_DIR}/"
[ -f "LICENSE" ] && cp LICENSE "${TARGET_DIR}/"
[ -f "README.md" ] && cp README.md "${TARGET_DIR}/"

# 7. Create the release archives
ARCHIVE_VERSIONED="${DIST_DIR}/${APP_ID}-v${VERSION}.tar.gz"
ARCHIVE_LATEST="${DIST_DIR}/${APP_ID}.tar.gz"

echo "[INFO] Creating release archives..."
(
    cd "${BUILD_DIR}"
    tar -czf "${ARCHIVE_VERSIONED}" "${APP_ID}"
    cp "${ARCHIVE_VERSIONED}" "${ARCHIVE_LATEST}"
)

# 8. Restore local dev dependencies (composer)
echo "[INFO] Restoring local dev dependencies (composer install)..."
composer install --quiet || true

# 9. Clean staging directory
rm -rf "${BUILD_DIR}"

echo "=========================================================="
echo "[SUCCESS] Package generated successfully!"
echo " Output files:"
echo "   - ${ARCHIVE_VERSIONED}"
echo "   - ${ARCHIVE_LATEST}"
echo " Size: $(du -h "${ARCHIVE_LATEST}" | cut -f1)"
echo " Ready for deployment to any Nextcloud server!"
echo "=========================================================="

