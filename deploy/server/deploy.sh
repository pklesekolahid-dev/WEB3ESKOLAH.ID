#!/bin/bash
# Runs from cron on the cPanel account every minute. It installs the newest
# release package that GitHub Actions uploaded to ~/web3-deploy/incoming and
# reports the result in ~/web3-deploy/status/<sha>.
#
# It never runs database migrations: the production database was imported by
# hand and its migrations table does not match this repository. Schema changes
# stay a deliberate, manual step.
set -euo pipefail
umask 022

BASE="$HOME/web3-deploy"
APP="$HOME/web3-app"
PHP="/opt/cpanel/ea-php83/root/usr/bin/php"
KEEP_RELEASES=3
UPLOAD_DIRS=(
    banner berita_folder dana_bantuan_folder gallery informasi_umum_folder
    kepsek_folder keunggulan_folder organisasi_sekolah_folder produk_folder
    sejarah_folder
)

mkdir -p "$BASE/incoming" "$BASE/status"
exec 9>"$BASE/deploy.lock"
flock -n 9 || exit 0

shopt -s nullglob
packages=("$BASE"/incoming/*.tar.gz)
[ "${#packages[@]}" -eq 0 ] && exit 0

package="$(ls -1t "${packages[@]}" | head -n 1)"
sha="$(basename "$package" .tar.gz)"

for other in "${packages[@]}"; do
    if [ "$other" != "$package" ]; then
        other_sha="$(basename "$other" .tar.gz)"
        rm -f "$other"
        [[ "$other_sha" =~ ^[0-9a-f]{40}$ ]] && echo skipped > "$BASE/status/$other_sha"
    fi
done

if ! [[ "$sha" =~ ^[0-9a-f]{40}$ ]]; then
    mv -f "$package" "$package.rejected"
    exit 0
fi

install_release() {
    local release="$APP/releases/$sha"
    local shared="$APP/shared"

    echo "[$(date '+%F %T')] installing $sha"
    [ -f "$shared/.env" ] || { echo "missing $shared/.env"; return 1; }

    mkdir -p "$shared/storage/app/public" "$shared/storage/framework/cache/data" \
        "$shared/storage/framework/sessions" "$shared/storage/framework/views" \
        "$shared/storage/logs" "$APP/releases"
    for dir in "${UPLOAD_DIRS[@]}"; do
        mkdir -p "$shared/public/$dir"
    done

    rm -rf "$release"
    mkdir -p "$release"
    tar -xzf "$package" -C "$release"

    rm -rf "$release/storage" "$release/.env"
    ln -s "$shared/storage" "$release/storage"
    ln -s "$shared/.env" "$release/.env"
    for dir in "${UPLOAD_DIRS[@]}"; do
        # Demo images shipped in the repo fill the shared folder; files already there are kept.
        if [ -d "$release/public/$dir" ]; then
            cp -Rn "$release/public/$dir/." "$shared/public/$dir/"
        fi
        rm -rf "${release:?}/public/$dir"
        ln -s "$shared/public/$dir" "$release/public/$dir"
    done
    mkdir -p "$release/bootstrap/cache"

    cd "$release"
    if grep -qE '^APP_KEY=\s*$' "$shared/.env"; then
        "$PHP" artisan key:generate --force --no-interaction
    fi
    "$PHP" artisan storage:link --force --no-interaction
    "$PHP" artisan config:cache --no-interaction
    "$PHP" artisan view:clear --no-interaction
    "$PHP" artisan view:cache --no-interaction
    # Read-only database check. (db:show needs the intl extension, which this host lacks.)
    "$PHP" artisan migrate:status --no-interaction 2>&1 | tail -n 5
    [ "${PIPESTATUS[0]}" -eq 0 ]

    ln -sfn "$release" "$APP/current.next"
    mv -Tf "$APP/current.next" "$APP/current"
    echo "[$(date '+%F %T')] live: $sha"

    ls -1dt "$APP"/releases/*/ | tail -n +"$((KEEP_RELEASES + 1))" | while read -r old; do
        [ "$(readlink -f "$old")" = "$(readlink -f "$APP/current")" ] || rm -rf "$old"
    done
}

# errexit is ignored inside an `if` condition, so capture the status instead.
set +e
(set -e; install_release) > "$BASE/status/$sha.log" 2>&1
result=$?
set -e

if [ "$result" -eq 0 ]; then
    echo ok > "$BASE/status/$sha"
else
    echo fail > "$BASE/status/$sha"
fi
rm -f "$package"
find "$BASE/status" -type f -mtime +14 -delete
