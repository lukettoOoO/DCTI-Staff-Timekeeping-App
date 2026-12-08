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

# 3. Clean previous build artifacts (including stale hashed js/ and css/ bundles)
echo "[INFO] Cleaning previous artifacts..."
rm -rf "${BUILD_DIR}" "${PROJECT_ROOT}/js" "${PROJECT_ROOT}/css"
mkdir -p "${TARGET_DIR}" "${DIST_DIR}"

# 4. Build frontend (Vite production build -> creates js/ and css/)
echo "[INFO] Building frontend assets (npm run build)..."
npm run build

if [ ! -d "js" ] || [ ! -d "css" ]; then
    echo "[ERROR] Frontend build failed: 'js/' or 'css/' directory missing."
    exit 1
fi

# 5. Copy runtime files into release staging directory
echo "[INFO] Staging production files..."
cp -R appinfo "${TARGET_DIR}/"
cp -R css "${TARGET_DIR}/"
cp -R js "${TARGET_DIR}/"
cp -R lib "${TARGET_DIR}/"
cp -R templates "${TARGET_DIR}/"

[ -d "img" ] && cp -R img "${TARGET_DIR}/"
[ -f "CHANGELOG.md" ] && cp CHANGELOG.md "${TARGET_DIR}/"
[ -f "LICENSE" ] && cp LICENSE "${TARGET_DIR}/"
[ -f "README.md" ] && cp README.md "${TARGET_DIR}/"

# Strip frontend source maps and any trailing sourceMappingURL comments from the production release archive
find "${TARGET_DIR}/js" "${TARGET_DIR}/css" -type f -name '*.map' -delete
find "${TARGET_DIR}/js" -type f \( -name '*.js' -o -name '*.mjs' \) -exec sed -i '/\/\/[@#] sourceMappingURL=/d' {} +
find "${TARGET_DIR}/css" -type f -name '*.css' -exec sed -i 's|/\*[@#] sourceMappingURL=[^*]*\*/||g' {} +

# 6. Install production-only PHP dependencies in an isolated staging copy
#    so local workspace dev tools (phpunit, psalm, php-cs-fixer) stay intact.
echo "[INFO] Installing production PHP dependencies in staging directory..."
[ -d "vendor" ] && cp -R vendor "${TARGET_DIR}/"
cp composer.json composer.lock "${TARGET_DIR}/"
composer --working-dir="${TARGET_DIR}" install --no-dev --no-scripts --optimize-autoloader --prefer-dist --no-interaction

# Remove Composer bin shims, dev packages (in case lock metadata lingers), tests, examples, and docs from vendor/
rm -rf "${TARGET_DIR}/vendor/bin" \
       "${TARGET_DIR}/vendor/bamarni" \
       "${TARGET_DIR}/vendor/nextcloud" \
       "${TARGET_DIR}/vendor/roave"
find "${TARGET_DIR}/vendor" -type d \( \
    -iname 'test' -o \
    -iname 'tests' -o \
    -iname 'example' -o \
    -iname 'examples' -o \
    -iname 'doc' -o \
    -iname 'docs' -o \
    -iname 'guides' -o \
    -name '.git' -o \
    -name '.github' -o \
    -name '.phive' -o \
    -name '.phpdoc' \
\) -prune -exec rm -rf {} +
find "${TARGET_DIR}/vendor" -type f \( \
    -name '.gitignore' -o \
    -name '.gitattributes' -o \
    -name 'phpunit.xml*' -o \
    -name 'phpstan*' -o \
    -name 'psalm*' -o \
    -name '.php-cs-fixer*' -o \
    -name 'Makefile' -o \
    -name 'infection.json*' \
\) -delete
composer --working-dir="${TARGET_DIR}" dump-autoload --no-dev --optimize --no-scripts --quiet
rm -f "${TARGET_DIR}/composer.json" "${TARGET_DIR}/composer.lock"

# 7. Create clean release archives
ARCHIVE_VERSIONED="${DIST_DIR}/${APP_ID}-v${VERSION}.tar.gz"
ARCHIVE_LATEST="${DIST_DIR}/${APP_ID}.tar.gz"

echo "[INFO] Creating release archives..."
rm -f "${DIST_DIR}/${APP_ID}"*.tar.gz
(
    cd "${BUILD_DIR}"
    tar -czf "${ARCHIVE_VERSIONED}" "${APP_ID}"
    cp "${ARCHIVE_VERSIONED}" "${ARCHIVE_LATEST}"
)

# 8. Clean staging directory
rm -rf "${BUILD_DIR}"

echo "=========================================================="
echo "[SUCCESS] Package generated successfully!"
echo " Output files:"
echo "   - ${ARCHIVE_VERSIONED}"
echo "   - ${ARCHIVE_LATEST}"
echo " Size: $(du -h "${ARCHIVE_LATEST}" | cut -f1)"
echo " Ready for deployment to any Nextcloud server!"
echo "=========================================================="

