#!/usr/bin/env bash
# Run the program on PHP's built-in server with an SQLite database, from a throw-away copy of app/.
# For development and tests only: listens on 127.0.0.1. Usage: tests/serve.sh [port] [work-dir]
set -euo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
port=${1:-8099}
work=${2:-$(mktemp -d)}
if [ ! -f "$root/vendor/autoload.php" ]; then echo "no vendor/ folder: run composer install" >&2; exit 1; fi
# Same layout as an installed site: the program in app/, Composer's libraries beside it in vendor/ (which also
# loads src/). Sessions are kept in the work folder so that a test can look at them, and mail is not sent
# anywhere: each message is added to the file "mail" there.
mkdir -p "$work/app" "$work/sessions"
cp -a "$root/app/." "$work/app/"
if [ ! -e "$work/vendor" ]; then ln -s "$root/vendor" "$work/vendor"; fi
# The site's settings come from the environment, as on a real site. An SQLite file in the site's index folder,
# unless DB_TYPE is "mysql": then the database named by DB_HOST, DB_PORT, DB_NAME, DB_USER and DB_PASSWORD.
# Tests ask for pages far faster than a person, so the limit on that is out of their way. SITE_URL may be
# given empty, for a site that has not been told its address.
export SITE_URL=${SITE_URL-http://127.0.0.1:$port/} MAX_VIEWS=${MAX_VIEWS-100000}
if [ "${DB_TYPE-}" != mysql ]; then export DB_TYPE=sqlite DB_NAME="$work/app/index/test.sqlite"; fi
echo "serving $work/app on http://127.0.0.1:$port" >&2
# A changed file counts from the next request on: tests change a tree's settings and look at once.
exec php -d display_errors=1 -d error_reporting=E_ALL -d opcache.revalidate_freq=0 -d request_order=GP -d session.save_path="$work/sessions" \
  -d sendmail_path="/usr/bin/tee -a $work/mail" -S "127.0.0.1:$port" -t "$work/app" "$root/tests/router.php"
