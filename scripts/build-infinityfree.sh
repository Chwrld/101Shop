#!/usr/bin/env bash
#
# Build a deploy tree for InfinityFree (Method B — flattened root).
#
# InfinityFree serves htdocs/ as the document root. This app expects
# public/ to be the document root with app/ one level above it, so the
# contents of public/ are flattened to the top of the output tree.
#
# Usage:
#   bash scripts/build-infinityfree.sh
#   Verify using Apache with AllowOverride AuthConfig enabled.
#
# Then upload the CONTENTS of dist-infinityfree/ into htdocs/.
#
set -euo pipefail

cd "$(dirname "$0")/.."

OUT=dist-infinityfree

# 0. vendor/ is gitignored, so a fresh clone has none. Fail with the fix
#    instead of a cryptic `cp: cannot stat 'vendor'` later.
if [ ! -f vendor/autoload.php ]; then
    echo "build-infinityfree: vendor/autoload.php is missing." >&2
    echo "  Run: composer install --no-dev --optimize-autoloader" >&2
    exit 1
fi

rm -rf "$OUT"
mkdir -p "$OUT"

# 1. Flatten public/ into the document root
cp -r public/. "$OUT/"

# 2. Copy the application and dependencies. Runtime storage starts empty.
cp -r app vendor "$OUT/"
mkdir -p "$OUT/storage"

# 3. Protect internal directories and leave local configuration and logs out.
rm -f "$OUT/app/config/database.local.php" "$OUT/app/config/mail.local.php" "$OUT/app/config/mail.php"
find "$OUT" -type f \( -name '*.log' -o -name 'error_log' -o -name '.env' -o -name '.env.*' \) -delete
for internal in app vendor storage; do
    printf 'Require all denied\n' > "$OUT/$internal/.htaccess"
done

# 4. Shift ONLY the references that point at app/, vendor/ or storage/.
#    Files inside public/ moved together, so their relative paths must stay
#    unchanged — a blanket sed breaks every `require bootstrap.php`.
#    See scripts/flatten-infinityfree.php for the exact rule.
php scripts/flatten-infinityfree.php "$OUT"

echo "Built $OUT/ - upload its contents into htdocs/"
