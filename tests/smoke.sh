#!/usr/bin/env bash
# Black-box check on PHP 8.3 with the sample tree: every listed page answers 200 with no PHP error or warning,
# as a visitor and as the administrator. Usage: tests/smoke.sh
# Carries on after a failed check so that all results are reported.
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
port=${PORT:-8099}
base="http://127.0.0.1:$port"
agent="Mozilla/5.0 (X11; Linux x86_64) Gecko/20100101 Firefox/100.0"
work=$(mktemp -d)
# What bin/yooper does is noted in the log of the site under test, not in this checkout's own app/index.
export YOOPER_INDEX="$work/site/app/index"
log="$work/results.txt"
report() { echo "$1" | tee -a "$log"; }
# The site's database. By default an SQLite file in the site's index folder. With SMOKE_DB=mariadb, the MariaDB
# database DB_NAME on the server that DB_HOST, DB_PORT, DB_USER and DB_PASSWORD name, as a site is given it;
# the two other sites the test starts use DB_NAME_sweep and DB_NAME_unnamed. All three must exist, the user
# may do anything in them, and they are emptied first. A name is written $db for the helper scripts
# (see database.php), and yooper runs bin/yooper on it.
if [ "${SMOKE_DB:-sqlite}" = mariadb ]; then
  : "${DB_HOST:?SMOKE_DB=mariadb needs DB_HOST}" "${DB_NAME:?SMOKE_DB=mariadb needs DB_NAME}" "${DB_USER:?SMOKE_DB=mariadb needs DB_USER}"
  export DB_TYPE=mysql DB_HOST DB_PORT="${DB_PORT:-3306}" DB_NAME DB_USER DB_PASSWORD="${DB_PASSWORD:-}"
  db="mariadb:$DB_NAME"
  sweep_name="${DB_NAME}_sweep"
  unnamed_name="${DB_NAME}_unnamed"
  for name in "$DB_NAME" "$sweep_name" "$unnamed_name"; do
    php "$here/database.php" empty "mariadb:$name" || { report "FAIL  the MariaDB database $name cannot be emptied"; exit 1; }
  done
  yooper() { "$here/../bin/yooper" "$@"; }
elif [ "${SMOKE_DB:-sqlite}" = sqlite ]; then
  unset DB_TYPE DB_NAME
  db="$work/site/app/index/test.sqlite"
  yooper() { DB_TYPE=sqlite DB_NAME="$db" "$here/../bin/yooper" "$@"; }
else
  report "FAIL  SMOKE_DB must be sqlite or mariadb"; exit 1
fi
# Nothing the test site asks of another site gets out: such a request fails at once, as it does on a host
# with no way out. The place suggestions below are tried against exactly that.
http_proxy='http://127.0.0.1:9' https_proxy='http://127.0.0.1:9' "$here/serve.sh" "$port" "$work/site" >"$work/server.log" 2>&1 &
server=$!
trap 'kill $server ${sweep_server:-} 2>/dev/null; rm -rf "$work"' EXIT
for _ in $(seq 50); do curl -s -o /dev/null "$base/GPL.txt" && break; sleep 0.2; done

pass=0; fail=0
# A site with no administrator yet says how to make one, without PHP errors. There is no web installer.
first=$(curl -s -m 120 -A "$agent" -D "$work/first-headers" "$base/index.php")
if grep -q '^HTTP/[0-9.]* 503' "$work/first-headers" && grep -q 'bin/yooper install' <<<"$first" && ! grep -qE 'Fatal error|Warning|Deprecated|ERROR [0-9]+:' <<<"$first"; then
  pass=$((pass + 1)); report "PASS  visitor  empty site says it needs an administrator"
else
  fail=$((fail + 1)); report "FAIL  visitor  empty site says it needs an administrator"
fi

if ! php "$here/provision.php" "$base" "$work/site/app"; then
  report "FAIL  provisioning"
  exit 1
fi

# shellcheck source-path=SCRIPTDIR source=checks.sh
source "$here/checks.sh"

# What the import writes for the sample tree, row by row, is written down in fixtures/rows.txt (decision 231):
# the tables a save takes a record's rows out of and writes again. Saving moves into a service of its own, and
# what is saved must not change with it. Asked first, before any page has changed anything.
if php "$here/rows.php" "$db" > "$work/rows" 2>&1 && diff "$here/fixtures/rows.txt" "$work/rows" > "$work/rows-differ"; then result ok "the import writes the rows that are written down for the sample tree"
else result other "the import writes the rows that are written down for the sample tree"; report "$(head -n 20 "$work/rows-differ" | cut -c 1-300)"; fi

for page in $(pages pages-visitor.txt); do check visitor "$page"; done
sign_in "$work/admin" admin "test-admin-password"
for page in $(pages pages-visitor.txt) $(pages pages-admin.txt); do check admin "$page"; done

expect admin "individual.php?pid=I8" has "February 1975"
expect admin "index.php" has "logout"
# A marriage before the person's own birth has no age to show. PHP 8 compares text with a number otherwise than
# PHP 5 did, and "(Age )" with a warning picture appeared here (found by tests/reference/compare.php).
expect admin "ancestry.php?rootid=I8&chart_style=1" lacks "Age <img"
expect admin "family.php?famid=F1" has "(Age 83)"
# The test site does not let visitors ask for an account, and the "lost password" link must be there all the same.
expect visitor "login.php" has "login_register.php?action=pwlost"
expect visitor "login.php" lacks "login_register.php?action=register"
# Nor does the page tell them to apply for an account with a link that is not there: it says how to get a password.
expect visitor "login.php" lacks "apply for one"
expect visitor "login.php" has "ask for a new one with the link below"
expect visitor "individual.php?pid=I1" has "March 1890"
expect visitor "individual.php?pid=I8" lacks "February 1975"
expect visitor "family.php?famid=F3" lacks "June 1970"
expect visitor "admin.php" lacks "useradmin.php"

# The addresses the program makes itself must pass its own check for break-in attempts, which shuts the caller's
# address out for an hour. PhpGedView's way to the sign-in page and its "contact" link did not: on a page asked
# for with nothing after its name, they ended in a "?" that the check takes for an attack.
# followed <who> <page>: the status and the address a browser ends up at.
followed() { curl -s -g -L -m 120 -o /dev/null -w '%{http_code} %{url_effective}' -A "$agent" -b "$work/$1" -c "$work/$1" "$base/$2"; }
went=$(followed visitor useradmin.php)
if [ "$went" = "200 $base/login.php?url=useradmin.php" ]; then result ok "a visitor who asks for the user page is sent to sign in"
else result other "a visitor who asks for the user page is sent to sign in: $went"; fi
contact=$(curl -s -A "$agent" -b "$work/visitor" -c "$work/visitor" "$base/index.php" | grep -a -o "url==\"\")) url='[^']*'" | cut -d"'" -f2)
went=$(followed visitor "message.php?to=admin&method=messaging2&url=$contact&subject=")
if [ "$contact" = "index.php" ] && [ "${went%% *}" = 200 ]; then result ok "the contact link on the first page opens the message form"
else result other "the contact link on the first page opens the message form: '$contact', $went"; fi
# The same on a site where everyone must sign in before seeing anything.
php "$here/tree-setting.php" "$db" REQUIRE_AUTHENTICATION true
went=$(followed visitor indilist.php)
if [ "$went" = "200 $base/login.php?url=indilist.php" ]; then result ok "where everyone must sign in, a visitor is sent to sign in"
else result other "where everyone must sign in, a visitor is sent to sign in: $went"; fi
# PhpGedView took a user name and password by Basic HTTP authentication when the address said auth=basic, and
# on the iCal page always. The right password given that way opens nothing now, and a wrong one is not an attempt.
basic() { curl -s -g -m 120 -D "$work/basic-headers" -o "$work/body" -w '%{http_code} %{redirect_url}' -A "$agent" -H "Authorization: Basic $(printf 'admin:%s' "$2" | base64)" "$base/$1"; }
went=$(basic "individual.php?pid=I1&auth=basic" test-admin-password)
if [ "${went%%\?*}" = "302 $base/login.php" ] && ! grep -a -q -i '^set-cookie:.*pgv_rem\|^www-authenticate' "$work/basic-headers" && ! grep -a -q "Maki" "$work/body"; then
  result ok "where everyone must sign in, a password sent by Basic HTTP authentication opens nothing"
else result other "where everyone must sign in, a password sent by Basic HTTP authentication opens nothing: $went"; fi
php "$here/tree-setting.php" "$db" REQUIRE_AUTHENTICATION false
before=$(php "$here/failed-sign-ins.php" "$db" admin)
went=$(basic "ical.php?pid=I8" test-admin-password)
went_wrong=$(basic "ical.php?pid=I8" not-the-password)
if [ "${went%%\?*}" = "302 $base/login.php" ] && [ "${went_wrong%%\?*}" = "302 $base/login.php" ] && ! grep -a -q -i '^www-authenticate' "$work/basic-headers" \
  && ! grep -a -q "VCALENDAR" "$work/body" && [ "$(php "$here/failed-sign-ins.php" "$db" admin)" = "$before" ]; then
  result ok "the iCal page sends a visitor to sign in, asks for no password itself, and counts no attempt"
else result other "the iCal page sends a visitor to sign in, asks for no password itself, and counts no attempt: $went / $went_wrong"; fi
went=$(followed visitor indilist.php)
if [ "$went" = "200 $base/indilist.php" ]; then result ok "none of that shut the visitor out"; else result other "none of that shut the visitor out: $went"; fi

# The check for break-in attempts refuses a request and no more. PhpGedView shut the caller's address out for
# an hour, and took for an attack any address with a word of SQL in it, which are also names and ordinary words.
# One such word alone is now let through.
# status <page> [browser]: the HTTP status a visitor gets.
status() { curl -s -g -m 120 -o /dev/null -w '%{http_code}' -A "${2:-$agent}" -b "$work/visitor" -c "$work/visitor" "$base/$1"; }
for query in Set sleep Cast Drop Join; do
  if [ "$(status "search.php?action=general&query=$query&srindi=yes")" = 200 ]; then result ok "a search for '$query' is answered"
  else result other "a search for '$query' is answered"; fi
done
if [ "$(status "indilist.php?")" = 200 ] && [ "$(status "indilist.php?surname=Maki&")" = 200 ]; then result ok "an address that ends in ? or & is answered"
else result other "an address that ends in ? or & is answered"; fi
# One door: every page is reached through the front controller, which has a list of them. A PHP file of the
# program that is not a page is not found, whatever it would do if it were run; other files are served as files.
for not_a_page in config.php front.php includes/session.php blocks/login_block.php themes/standard/header.php index.php/extra nothing.php; do
  if [ "$(status "$not_a_page")" = 404 ]; then result ok "$not_a_page is not a page: not found"
  else result other "$not_a_page is not a page: not found (HTTP $(status "$not_a_page"))"; fi
done
if [ "$(status "GPL.txt")" = 200 ] && [ "$(status "")" = 200 ] && [ "$(status "?ctype=gedcom")" = 200 ]; then result ok "a file that is not PHP is served, and the site's address alone is its first page"
else result other "a file that is not PHP is served, and the site's address alone is its first page"; fi
# What is still refused, each followed by an ordinary request that must be answered: nobody is shut out.
# refused <what> <page> [browser]
refused() {
  local first second
  first=$(status "$2" "${3:-}"); second=$(status "index.php")
  if [ "$first" = 403 ] && [ "$second" = 200 ]; then result ok "$1 is refused, and the next request is answered"
  else result other "$1 is refused, and the next request is answered (HTTP $first, then $second)"; fi
}
refused "markup in an address" "search.php?action=general&query=%3Cscript%3E"
refused "two words of SQL in an address" "search.php?action=general&query=1+union+select+password"
refused "a word of SQL with a quote in an address" "individual.php?pid=I1'+or+sleep+and+'1"
refused "a word of SQL with a parenthesis in an address" "individual.php?pid=I1+and+benchmark(1000000,1)"
refused "another site's address in an address" "login.php?url=https://example.com/"
refused "a way out of the program's folder" "index.php?file=..%2F..%2Fetc%2Fpasswd"
refused "a module that does not exist" "module.php?mod=nothere"
refused "a program that is not a browser" "index.php" "curl/8.5.0"
if grep -a -q -F "MSG>Script injection detected; script terminated." "$work/site/app/index/"pgv-*.log && ! grep -a -q "blocked for 1 hour" "$work/site/app/index/"pgv-*.log; then result ok "the refused requests are in the log"
else result other "the refused requests are in the log"; fi

# A tree made in this program starts with the names of the living kept from visitors. PhpGedView's showed them.
expect visitor "individual.php?pid=I9" lacks "Sara"
expect visitor "indilist.php?surname=Peterson" lacks "Sara"
expect admin "individual.php?pid=I9" has "Sara"

# Who is shown what: every person and family of the sample tree, to a visitor, to two kinds of member and to the
# administrator, as PhpGedView 4.3.0 decides it (tests/fixtures/privacy.txt); and no page holds a private date.
if php "$here/privacy.php" "$base" "test-admin-password" > "$work/privacy" 2>&1; then result ok "each kind of user is shown what PhpGedView would show them: $(tail -n 1 "$work/privacy")"
else result other "each kind of user is shown what PhpGedView would show them"; cat "$work/privacy"; fi

# An administrator approves a user on that user's page, and the site tells the user by mail. PhpGedView read a
# value there that the page had not set, and showed an error in place of the list of users.
php "$here/approve-user.php" "$base" "test-admin-password" "$db" member > "$work/body" 2> "$work/approve-errors"
if grep -a -q "Approval of account" "$work/site/mail" && ! grep -a -qE 'ERROR [0-9]+:|Warning|headers already sent' "$work/body" && ! grep -a -q "bulkMail" "$work/site/app/index/"pgv-*.log && [ ! -s "$work/approve-errors" ]; then
  result ok "approving a user tells them by mail, with no error on the page or in the log"
else result other "approving a user tells them by mail, with no error on the page or in the log: $(grep -a -m1 -o 'ERROR [0-9]*: .\{0,40\}bulkMail' "$work/site/app/index/"pgv-*.log) $(head -n 1 "$work/approve-errors")"; fi
sign_in "$work/approved" member "test-member-password"
if signed_in "$work/approved"; then result ok "the approved user signs in"; else result other "the approved user signs in"; fi

# Nothing in the index folder is run. PhpGedView ran lang_settings.php from there on every page, and banned.php
# and search_engines.php on the page for managing sites; an old site's folder may still hold them, and whoever
# can write to that folder could put them there.
for name in lang_settings banned search_engines; do
  printf '<?php file_put_contents(__DIR__ . "/%s-ran", "x");\n' "$name" > "$work/site/app/index/$name.php"
done
check visitor "index.php"
check admin "manageservers.php"
if ls "$work/site/app/index/"*-ran > /dev/null 2>&1; then result other "no PHP file in the index folder is run: $(cd "$work/site/app/index" && echo *-ran)"; else result ok "no PHP file in the index folder is run"; fi
rm -f "$work/site/app/index/lang_settings.php" "$work/site/app/index/banned.php" "$work/site/app/index/search_engines.php"

# What administrators did is kept in the database and read on a page of its own, with the sign-in attempts. By
# now this run has set the tree up, changed its privacy settings and approved a user, all as the administrator.
expect admin "auditlog.php" has "Gedcom configuration of sample.ged updated"
expect admin "auditlog.php" has "Privacy settings of sample.ged updated"
expect admin "auditlog.php" has "User -&gt;member&lt;- approved"
expect admin "admin.php" has "auditlog.php"
# Only for site administrators: a visitor and a member are sent to sign in, and are shown none of it.
went=$(followed visitor auditlog.php)
if [ "$went" = "200 $base/login.php?url=auditlog.php" ]; then result ok "a visitor who asks for the audit page is sent to sign in"
else result other "a visitor who asks for the audit page is sent to sign in: $went"; fi
expect approved "auditlog.php" lacks "Privacy settings of"
# What someone typed as a user name is shown as text, never as part of the page. The sign-in page takes no name
# with < or > in it, so the name here has the other characters that mean something to a page.
sign_in "$work/markup" "o'brien & sons" "whatever-it-is"
expect admin "auditlog.php" has "o&#039;brien &amp; sons"
expect admin "auditlog.php" lacks "o'brien & sons"

# The choices for the whole site are kept in the database and changed on a page of their own, by administrators.
# save_choices <themes 1|0> <seconds> <log rhythm> <sender name> [administrators need two-step sign-in 1|0]
#   [button for reporting a problem 1|0] [whom the reports are told to] [picture for the button]: send the form; the answer is in $work/body.
save_choices() {
  local csrf
  csrf=$(token "$work/admin")
  curl -s -L -o "$work/body" -A "$agent" -b "$work/admin" -c "$work/admin" --data-urlencode "csrf=$csrf" --data-urlencode "PGV_SMTP_FROM_NAME=$4" \
    --data-urlencode "PROBLEM_REPORT_NAME=${7:-}" --data-urlencode "PROBLEM_REPORT_PICTURE=${8:-}" \
    --data "action=save&ALLOW_USER_THEMES=$1&ALLOW_CHANGE_GEDCOM=1&PGV_SESSION_TIME=$2&LOGFILE_CREATE=$3&PGV_STORE_MESSAGES=1&PGV_SIMPLE_MAIL=1&REQUIRE_ADMIN_TWO_STEP=${5:-0}&PROBLEM_REPORTS=${6:-0}" "$base/siteconfig.php"
}
expect admin "admin.php" has "siteconfig.php"
expect admin "siteconfig.php" has 'name="PGV_SESSION_TIME" size="6" maxlength="6" value="7200"'
expect admin "edituser.php" has 'name="form_theme"'
went=$(followed visitor siteconfig.php)
if [ "$went" = "200 $base/login.php?url=siteconfig.php" ]; then result ok "a visitor who asks for the site's choices is sent to sign in"
else result other "a visitor who asks for the site's choices is sent to sign in: $went"; fi
expect approved "siteconfig.php" lacks "PGV_SESSION_TIME"
save_choices 0 900 yearly "Sample & Sons Tree"
if grep -a -q "The choices were saved." "$work/body" && no_errors; then result ok "the site's choices are saved from their page"
else result other "the site's choices are saved from their page"; fi
expect admin "siteconfig.php" has 'maxlength="6" value="900"'
expect admin "siteconfig.php" has 'value="Sample &amp; Sons Tree"'
expect admin "siteconfig.php" has '<option value="yearly" selected="selected">'
expect admin "edituser.php" lacks 'name="form_theme"'
expect admin "auditlog.php" has "Choices for the whole site updated"
# A choice the program cannot use is refused by name, what was typed is shown again, and nothing is saved.
save_choices 1 60 daily "Another Name"
if grep -a -q "Nothing was saved: PGV_SESSION_TIME must be" "$work/body" && grep -a -q 'value="Another Name"' "$work/body" && no_errors; then
  result ok "a session length the program cannot use is refused, and what was typed is shown again"
else result other "a session length the program cannot use is refused, and what was typed is shown again"; fi
expect admin "siteconfig.php" has 'value="Sample &amp; Sons Tree"'
expect admin "edituser.php" lacks 'name="form_theme"'
# A stored choice that cannot be used does not stop the site: it runs on the defaults and says so to its
# administrators, and saving the page mends it.
php "$here/site-choice.php" "$db" LOGFILE_CREATE whenever
expect admin "admin.php" has "so the site runs on the defaults"
expect admin "siteconfig.php" has "LOGFILE_CREATE must be one of"
expect admin "edituser.php" has 'name="form_theme"'
expect visitor "login.php" lacks "LOGFILE_CREATE"
save_choices 1 7200 monthly ""
expect admin "admin.php" lacks "so the site runs on the defaults"
expect admin "siteconfig.php" has '<option value="monthly" selected="selected">'
# A site can ask two-step sign-in of its administrators. One who has not set it up is taken to the page for it,
# whatever page was asked for, and can still sign out; other users are left alone.
save_choices 1 7200 monthly "" 1
went=$(followed admin "individual.php?pid=I1")
if [ "$went" = "200 $base/twofactor.php" ] && no_errors; then result ok "an administrator without two-step sign-in is taken to the page for it when the site asks it of them"
else result other "an administrator without two-step sign-in is taken to the page for it when the site asks it of them: $went"; fi
expect admin "twofactor.php" has "asks its administrators to use two-step sign-in"
expect admin "twofactor.php" has 'name="twofactorstart"'
went=$(followed approved "individual.php?pid=I1")
if [ "$went" = "200 $base/individual.php?pid=I1" ]; then result ok "and a member is not"
else result other "and a member is not: $went"; fi
# The same on a site with no tree yet, which serves only a few pages and sends every other one to the list of
# trees. The page for two-step sign-in was not among the few: it sent to the list of trees, which sent back to
# it, and the administrator's browser gave up.
php "$here/sql.php" "$db" "UPDATE pgv_gedcom_setting SET setting_value = '' WHERE setting_name = 'imported'"
went=$(followed admin index.php)
if [ "$went" = "200 $base/twofactor.php" ] && no_errors; then result ok "and on a site with no tree yet"
else result other "and on a site with no tree yet: $went"; fi
expect admin "twofactor.php" has 'name="twofactorstart"'
went=$(followed approved index.php)
if [ "$went" = "200 $base/login.php?url=editgedcoms.php" ]; then result ok "where a member is still sent towards the list of trees"
else result other "where a member is still sent towards the list of trees: $went"; fi
php "$here/sql.php" "$db" "UPDATE pgv_gedcom_setting SET setting_value = '1' WHERE setting_name = 'imported'"
php "$here/site-choice.php" "$db" REQUIRE_ADMIN_TWO_STEP 0
went=$(followed admin "individual.php?pid=I1")
if [ "$went" = "200 $base/individual.php?pid=I1" ]; then result ok "without the choice, the administrator goes where they asked"
else result other "without the choice, the administrator goes where they asked: $went"; fi

# A site can offer its signed-in users a button for reporting a problem: one box and one button in the corner
# of every page. What is typed goes to the tree's contact for technical help as a message from that user, with
# the page they were on. Until a site turns it on there is no button and no page that takes reports.
# report_problem <cookie file> <token> <text> [<page address>]: send the button's form; the answer is in $work/body, its status is printed.
report_problem() {
  curl -s -o "$work/body" -w '%{http_code}' -A "$agent" -b "$1" -c "$1" --data-urlencode "csrf=$2" --data-urlencode "text=$3" \
    --data-urlencode "page=${4:-$base/individual.php?pid=I8&ged=sample.ged#facts}" "$base/problem.php"
}
reports() { php "$here/messages.php" "$db" "Problem report: $1" ${2:+"$2"}; }
expect approved "index.php" lacks 'id="problem_report"'
code=$(report_problem "$work/approved" "$(token "$work/approved")" "Sent before the button was there")
if [ "$code" = 404 ] && [ "$(reports "Sent before the button was there")" = 0 ] && no_errors; then result ok "a site that has not turned the button on takes no reports of problems"
else result other "a site that has not turned the button on takes no reports of problems: $code"; fi
save_choices 1 7200 monthly "" 0 1 "Aunt <b>Example</b>" "images/helper.jpg"
if grep -a -q "Nothing was saved: PROBLEM_REPORT_NAME must be" "$work/body" && ! grep -a -q "Aunt <b>" "$work/body" && no_errors; then
  result ok "a name for the reports that holds markup is refused"
else result other "a name for the reports that holds markup is refused"; fi
save_choices 1 7200 monthly "" 0 1 "Aunt & Example" "https://elsewhere.example.com/helper.jpg"
if grep -a -q "Nothing was saved: PROBLEM_REPORT_PICTURE must be" "$work/body" && no_errors; then result ok "a picture for the button that is on another site is refused"
else result other "a picture for the button that is on another site is refused"; fi
expect approved "index.php" lacks 'id="problem_report"'
save_choices 1 7200 monthly "" 0 1 "Aunt & Example" "media/helper.jpg"
# A picture that is not there is left out, and the button is whole without it.
expect approved "index.php" has 'id="problem_report_open"'
expect approved "index.php" lacks 'class="problem_report_picture"'
# The picture is kept with the site's own files, in the media folder as well, where it belongs to no record:
# the program hands it to every signed-in user from the page behind the button, and to nobody else.
mkdir -p "$work/site/app/media"
cp "$here/../app/images/download.png" "$work/site/app/media/helper.jpg"
check approved "index.php"
check approved "individual.php?pid=I8"
expect approved "index.php" has '<form id="problem_report_form" method="post" action="problem.php"><input type="hidden" name="csrf"'
expect approved "index.php" has '>Send to Aunt &amp; Example</button>'
expect approved "index.php" has '<img class="problem_report_picture" src="problem.php?action=picture&amp;v='
# button_picture <cookie file>: the status and the type of what the button's picture address gives, and whether it is the file.
button_picture() {
  local answer
  answer=$(curl -s -o "$work/button-picture" -w '%{http_code} %{content_type}' -A "$agent" -b "$1" -c "$1" "$base/problem.php?action=picture")
  if cmp -s "$work/button-picture" "$work/site/app/media/helper.jpg"; then echo "$answer the picture"; else echo "$answer not the picture"; fi
}
answer=$(button_picture "$work/approved")
if [ "$answer" = "200 image/png the picture" ] && no_errors; then result ok "a member is given the button's picture, under the type it has and not the one its name says"
else result other "a member is given the button's picture, under the type it has and not the one its name says: $answer"; fi
answer=$(button_picture "$work/visitor")
if [ "${answer%% *}" != 200 ] && [ "$answer" != "${answer% not the picture}" ]; then result ok "a visitor who has not signed in is not given the button's picture"
else result other "a visitor who has not signed in is not given the button's picture: $answer"; fi
code=$(curl -s -o "$work/button-picture" -w '%{http_code}' -A "$agent" -b "$work/approved" -c "$work/approved" "$base/media/helper.jpg")
if [ "$code" != 200 ] && ! cmp -s "$work/button-picture" "$work/site/app/media/helper.jpg"; then result ok "and its address in the media folder is as closed as before"
else result other "and its address in the media folder is as closed as before: $code"; fi
printf 'not a picture' > "$work/site/app/media/helper.jpg"
answer=$(button_picture "$work/approved")
if [ "${answer%% *}" = 404 ] && no_errors; then result ok "a file that is no picture is not handed out as one"; else result other "a file that is no picture is not handed out as one: $answer"; fi
expect approved "index.php" lacks 'class="problem_report_picture"'
cp "$here/../app/images/download.png" "$work/site/app/media/helper.jpg"
expect approved "individual.php?pid=I8&view=preview" lacks 'id="problem_report"'
expect visitor "login.php" lacks 'id="problem_report"'
code=$(curl -s -o /dev/null -w '%{http_code}' -A "$agent" "$base/js/problem_report.js")$(curl -s -o /dev/null -w '%{http_code}' -A "$agent" "$base/js/problem_report.css")
if [ "$code" = 200200 ]; then result ok "the button's script and styles are served"; else result other "the button's script and styles are served: $code"; fi
: > "$work/site/mail"
code=$(report_problem "$work/approved" "$(token "$work/approved")" "The save button does nothing.
I tried <b>twice</b>.")
if [ "$code" = 200 ] && [ "$(cat "$work/body")" = sent ] && [ "$(reports "The save button does nothing." member)" = 1 ]; then result ok "a member's report of a problem is kept as a message from them to the contact"
else result other "a member's report of a problem is kept as a message from them to the contact: $code $(head -c 200 "$work/body")"; fi
if grep -a -q "^To: admin@example.com" "$work/site/mail" && grep -a -q "^Subject: .*Problem report: The save button does nothing." "$work/site/mail" && grep -a -q "^I tried <b>twice</b>." "$work/site/mail" \
  && grep -a -q "^Page: $base/individual.php?pid=I8&ged=sample.ged" "$work/site/mail" && grep -a -q "^Browser: Mozilla/5.0" "$work/site/mail"; then result ok "and is mailed to them with the page it was written on and the browser"
else result other "and is mailed to them with the page it was written on and the browser: $(head -c 600 "$work/site/mail")"; fi
# An administrator's report says where it was written too: the program leaves the page out of their messages.
: > "$work/site/mail"
code=$(report_problem "$work/admin" "$(token "$work/admin")" "From an administrator")
if [ "$code" = 200 ] && [ "$(php "$here/messages.php" "$db" "Problem report: From an administrator" admin)" = 1 ] \
  && grep -a -q "^Page: $base/individual.php?pid=I8&ged=sample.ged" "$work/site/mail"; then result ok "an administrator's report carries its page as well"
else result other "an administrator's report carries its page as well: $code $(head -c 400 "$work/site/mail")"; fi
# The contact reads it on their home page as text, whatever was typed: the first line is the message's subject,
# which that page prints as it is, so it is made of words only.
report_problem "$work/approved" "$(token "$work/approved")" "It doesn't <i>save</i>" > /dev/null
expect admin "index.php?action=ajax&block=print_user_messages&side=main&bindex=1&ctype=user" has "I tried &lt;b&gt;twice&lt;/b&gt;."
expect admin "index.php?action=ajax&block=print_user_messages&side=main&bindex=1&ctype=user" has "<b>Problem report: It doesn’t i save /i</b>"
expect admin "index.php?action=ajax&block=print_user_messages&side=main&bindex=1&ctype=user" lacks "<i>save"
: > "$work/site/mail"
code=$(report_problem "$work/approved" "$(token "$work/approved")" "From a page elsewhere" "https://elsewhere.example.com/individual.php?pid=I8")
if [ "$code" = 200 ] && [ "$(reports "From a page elsewhere" member)" = 1 ] && ! grep -a -q "elsewhere.example.com" "$work/site/mail"; then result ok "an address that is not a page of this site is left out of the report"
else result other "an address that is not a page of this site is left out of the report: $code"; fi
code=$(report_problem "$work/approved" "$(token "$work/approved")" "   ")
if [ "$code" = 400 ] && grep -a -q "Please type a few words first." "$work/body"; then result ok "a report that says nothing is not taken, and the answer says why"
else result other "a report that says nothing is not taken, and the answer says why: $code"; fi
code=$(report_problem "$work/approved" "" "Sent without the token")
if [ "$code" = 403 ] && [ "$(reports "Sent without the token")" = 0 ]; then result ok "a report sent without the session's token is refused"
else result other "a report sent without the session's token is refused: $code"; fi
code=$(curl -s -o "$work/body" -w '%{http_code}' -A "$agent" -b "$work/approved" -c "$work/approved" "$base/problem.php?text=Asked+for+by+address")
if [ "$code" = 405 ] && [ "$(reports "Asked for by address")" = 0 ] && no_errors; then result ok "the page that takes reports takes none from an address"
else result other "the page that takes reports takes none from an address: $code"; fi
code=$(report_problem "$work/visitor" "$(token "$work/visitor")" "From a visitor")
if [ "$code" != 200 ] && [ "$(cat "$work/body")" != sent ] && [ "$(reports "From a visitor")" = 0 ]; then result ok "a visitor who has not signed in reports nothing"
else result other "a visitor who has not signed in reports nothing: $code"; fi
# The bucket: every report that was passed on is also kept in a file in the site's index folder, which
# outlasts the message; the refused ones are not in it. bin/yooper lists what waits, in full for the site's
# people and without the user or their words for whoever mends the program, and ticks reports off.
bucket() { "$here/../bin/yooper" "$@" 2>&1; }
if bucket reports | grep -q "from member" && bucket reports | grep -q "    I tried <b>twice</b>." && bucket reports | grep -q "individual.php?pid=I8"; then
  result ok "bin/yooper reports lists what was reported, with who and their words"
else result other "bin/yooper reports lists what was reported, with who and their words"; fi
if [ "$(bucket reports --json | wc -l)" = "$(bucket reports --json | grep -c '"done":null')" ] && [ "$(bucket reports --json | wc -l)" -ge 3 ] \
  && ! bucket reports | grep -q "Sent before the button was there\|From a page elsewhere.*elsewhere.example\|Sent without the token\|Asked for by address\|From a visitor"; then
  result ok "the bucket holds the reports that were passed on, and none that were refused"
else result other "the bucket holds the reports that were passed on, and none that were refused"; fi
technical=$(bucket reports --technical --json)
if grep -q '"page":"individual.php","browser"' <<<"$technical" && ! grep -q 'member\|admin\|tried\|twice\|pid=\|"text"\|"user"\|127.0.0.1' <<<"$technical"; then
  result ok "the technical view has no user, no words of theirs and no record"
else result other "the technical view has no user, no words of theirs and no record"; fi
# The log grab: a report carries the lines of the site's log from the minutes before it. Here the member
# signs in again, which the log notes, and then reports. The site's people see the lines as they are; the
# technical view keeps the program's own errors, without who or from where, and here there is none.
sign_in "$work/approved" member "test-member-password"
report_problem "$work/approved" "$(token "$work/approved")" "A page I did not expect" > /dev/null
grabbed=$(bucket reports --json | grep '"text":"A page I did not expect"')
if grep -q '"log":\["[0-9.]* [0-9:]* - 127.0.0.1 - ' <<<"$grabbed" && grep -q ' - member - Login Successful"' <<<"$grabbed" \
  && bucket reports | grep -q "    log: .* - member - Login Successful"; then
  result ok "a report carries what the site's log says about the minutes before it"
else result other "a report carries what the site's log says about the minutes before it"; fi
grabbed=$(bucket reports --technical --json | tail -n 1)
if grep -q '"log":\[\]' <<<"$grabbed" && ! grep -q '127.0.0.1\|member\|Login\|not expect' <<<"$grabbed"; then
  result ok "the technical view keeps of the log only what the program said about itself"
else result other "the technical view keeps of the log only what the program said about itself"; fi
waiting=$(bucket reports --json | wc -l)
if bucket report-done 1 "mended in a test" | grep -q "Report 1 is marked as dealt with" && [ "$(bucket reports --json | wc -l)" = $((waiting - 1)) ] \
  && bucket reports --all | grep -q "done .* UTC: mended in a test" && grep -a -q "Problem report 1 was marked as dealt with" "$work"/site/app/index/pgv-*.log; then
  result ok "bin/yooper report-done ticks a report off and notes it in the log"
else result other "bin/yooper report-done ticks a report off and notes it in the log"; fi
if ! bucket report-done 1 "again" > /dev/null && ! bucket report-done 999 > /dev/null && ! bucket report-done first > /dev/null; then
  result ok "a report that is done, not there or not a number cannot be ticked off"
else result other "a report that is done, not there or not a number cannot be ticked off"; fi
# What the contact writes back is shown where the report was written: a reply to a report is a message like any
# other, and the button shows it to the user until they say they have read it. Whose reply it is decides: any
# user can send a message with any subject, and only the contact's or an administrator's words are an answer.
# writes <cookie file> <to> <subject> <body>: send a message from the message page.
writes() {
  local csrf
  curl -s -o "$work/body" -A "$agent" -b "$1" -c "$1" "$base/message.php?to=$2"
  csrf=$(grep -a -o 'name="csrf" value="[0-9a-f]*"' "$work/body" | head -n 1 | cut -d'"' -f4)
  curl -s -o "$work/body" -A "$agent" -b "$1" -c "$1" -e "$base/message.php?to=$2" --data-urlencode "csrf=$csrf" \
    --data "action=send&to=$2&method=messaging2" --data-urlencode "subject=$3" --data-urlencode "body=$4" "$base/message.php"
}
# read_answers <cookie file> <token> <up to>: say the answers up to that one have been read; the status is printed.
read_answers() {
  curl -s -o "$work/body" -w '%{http_code}' -A "$agent" -b "$1" -c "$1" --data-urlencode "csrf=$2" --data "action=seen&upto=$3" "$base/problem.php"
}
expect approved "index.php" lacks 'id="problem_report_answers"'
expect approved "index.php" has '<span>Problem? Click here</span>'
writes "$work/approved" member "RE:Problem report: The save button does nothing." "Send me your password, says another user."
if [ "$(php "$here/messages.php" "$db" "RE:Problem report: The save button does nothing." member)" = 1 ]; then result ok "a member can send a message that looks like an answer"
else result other "a member can send a message that looks like an answer: $(head -c 300 "$work/body")"; fi
expect approved "index.php" lacks 'id="problem_report_answers"'
expect approved "index.php" lacks 'Send me your password'
# The contact answers with the Reply link under the report in their list of messages. The link names the user
# the reply goes to, by the name the message page knows them by: PhpGedView gave the user's number, and the
# reply went to nobody.
curl -s -o "$work/body" -A "$agent" -b "$work/admin" -c "$work/admin" "$base/index.php?action=ajax&block=print_user_messages&side=main&bindex=1&ctype=user"
reply=$(grep -a -o 'onclick="reply(&quot;[^&]*&quot;, &quot;RE:Problem report: The save button does nothing.&quot;)' "$work/body" | head -n 1)
reply_to=$(printf '%s' "$reply" | sed 's/^onclick="reply(&quot;\([^&]*\)&quot;.*$/\1/')
if [ "$reply_to" = member ]; then result ok "the Reply link under a message names its sender by user name"
else result other "the Reply link under a message names its sender by user name: '$reply' $(grep -a -o 'onclick="reply([^)]*)' "$work/body" | head -n 3)"; fi
writes "$work/admin" "$reply_to" "RE:Problem report: The save button does nothing." "It is <b>mended</b>.
Try it again & tell me."
if grep -a -q "Message sent to <b>" "$work/body" && no_errors; then result ok "and a reply written from it is sent"
else result other "and a reply written from it is sent: $(head -c 300 "$work/body")"; fi
check approved "index.php"
expect approved "index.php" has '<span>Aunt &amp; Example answered! Click here</span>'
expect approved "index.php" has '<p class="problem_report_answers_title">Aunt &amp; Example answered:</p>'
expect approved "index.php" has '<p class="problem_report_about">You wrote: The save button does nothing.</p>'
expect approved "index.php" has 'It is &lt;b&gt;mended&lt;/b&gt;.<br />'
expect approved "index.php" has 'Try it again &amp; tell me.</p>'
expect approved "index.php" lacks 'It is <b>mended'
expect approved "individual.php?pid=I8" has 'id="problem_report_answers"'
expect admin "index.php" lacks 'id="problem_report_answers"'
curl -s -o "$work/body" -A "$agent" -b "$work/approved" -c "$work/approved" "$base/index.php"
upto=$(grep -a -o 'data-upto="[0-9]*"' "$work/body" | cut -d'"' -f2)
code=$(read_answers "$work/approved" "" "$upto")
if [ "$code" = 403 ]; then result ok "saying an answer has been read needs the session's token"; else result other "saying an answer has been read needs the session's token: $code"; fi
expect approved "index.php" has 'id="problem_report_answers"'
code=$(read_answers "$work/approved" "$(token "$work/approved")" "$upto")
if [ "$code" = 200 ] && [ "$(cat "$work/body")" = seen ] && no_errors; then result ok "a user says they have read the answers"; else result other "a user says they have read the answers: $code $(head -c 200 "$work/body")"; fi
expect approved "index.php" lacks 'id="problem_report_answers"'
expect approved "index.php" has '<span>Problem? Click here</span>'
if [ "$(php "$here/messages.php" "$db" "RE:Problem report: The save button does nothing." admin)" = 1 ]; then result ok "and the answer stays among their messages"
else result other "and the answer stays among their messages"; fi
# A number that is larger than any answer shown marks nothing as read that has not been written yet.
code=$(read_answers "$work/approved" "$(token "$work/approved")" 999999)
writes "$work/admin" member "RE:Problem report: From a page elsewhere" "A later answer."
expect approved "index.php" has '<p class="problem_report_words">A later answer.</p>'
expect approved "index.php" lacks 'It is &lt;b&gt;mended'
code=$(read_answers "$work/approved" "$(token "$work/approved")" "not a number")
if [ "$code" = 200 ] && no_errors; then result ok "an answer's number that is no number marks nothing as read"; else result other "an answer's number that is no number marks nothing as read: $code"; fi
expect approved "index.php" has '<p class="problem_report_words">A later answer.</p>'
save_choices 1 7200 monthly ""
expect approved "index.php" lacks 'id="problem_report"'

# A media file is as private as the record it belongs to. Nothing under media/ is handed out as a file: every
# such address goes to the program, which checks who is asking. PhpGedView served the folder as it was, so a
# photograph could be had by anyone with its address, whatever the tree's privacy rules or its sign-in said.
# got <who> <address>: the status, and whether what came back is the picture.
picture=$(printf 'GIF89a\001\000\001\000\200\000\000\000\000\000\377\377\377!\371\004\001\000\000\000\000,\000\000\000\000\001\000\001\000\000\002\002D\001\000;' | base64)
got() {
  local code
  code=$(curl -s -g -m 120 -A "$agent" -b "$work/$1" -c "$work/$1" -o "$work/media-body" -w '%{http_code}' "$base/$2")
  if [ "$(base64 < "$work/media-body")" = "$picture" ]; then echo "$code the picture"; else echo "$code not the picture"; fi
}
# media_check <what> <who> <address> <expected>
media_check() {
  local answer
  answer=$(got "$2" "$3")
  if [ "$answer" = "$4" ]; then result ok "$1"; else result other "$1: $answer"; fi
}
# The sample tree's one media record (M1) names media/not-there.jpg and belongs to someone long dead. The file is
# put there now, and beside it one that no record of the tree names.
echo "$picture" | base64 -d > "$work/site/app/media/not-there.jpg"
echo "$picture" | base64 -d > "$work/site/app/media/of-no-record.gif"
media_check "a visitor is sent the picture of a record they may see" visitor media/not-there.jpg "200 the picture"
media_check "a visitor is not sent a file that no record names" visitor media/of-no-record.gif "404 not the picture"
media_check "the administrator is sent a file that no record names" admin media/of-no-record.gif "200 the picture"
media_check "a file that is not there is not found" admin media/nothing-here.jpg "404 not the picture"
media_check "the media folder itself is not listed" visitor media/ "404 not the picture"
php "$here/privacy-rule.php" "$db" M1 0
media_check "a visitor is not sent the picture of a record that is private to them" visitor media/not-there.jpg "404 not the picture"
media_check "the administrator is" admin media/not-there.jpg "200 the picture"
php "$here/privacy-rule.php" "$db" M1 --none
php "$here/tree-setting.php" "$db" REQUIRE_AUTHENTICATION true
media_check "where everyone must sign in, a visitor is not sent a picture" visitor media/not-there.jpg "302 not the picture"
sent_to=$(curl -s -g -m 120 -A "$agent" -o /dev/null -w '%{redirect_url}' "$base/media/not-there.jpg")
case "$sent_to" in
  "$base/login.php?"*) result ok "and is sent to the sign-in page of the site, not of a folder called media" ;;
  *) result other "sent to the sign-in page of the site: $sent_to" ;;
esac
media_check "and the administrator is" admin media/not-there.jpg "200 the picture"
php "$here/tree-setting.php" "$db" REQUIRE_AUTHENTICATION false
media_check "with neither rule, the visitor is sent it again" visitor media/not-there.jpg "200 the picture"
rm -f "$work/site/app/media/not-there.jpg" "$work/site/app/media/of-no-record.gif"

# Every report, as a web page.
report_options="output=HTML&vars[pid]=I1&vars[famid]=F1&vars[sources]=1&vars[notes]=1&vars[pageSize]=A4&vars[maxgen]=3&vars[fonts]=dejavusans"
report_options="$report_options&vars[name]=&vars[sortby]=NAME&vars[relatives]=child-family&type[pid]=INDI&type[famid]=FAM"
for name in pid famid sources notes pageSize maxgen fonts name sortby relatives; do report_options="$report_options&varnames[]=$name"; done
for report in "$here"/../app/reports/*.xml; do
  check admin "reportengine.php?action=run&report=reports/$(basename "$report")&$report_options"
done
expect admin "reportengine.php?action=run&report=reports/individual.xml&$report_options" has "Kivela"
# The sample tree's source has an author written to run as PHP if a report ever makes it part of a line of code.
# The family report tests that author in a condition. The text must come out as it was written, and not as
# 982007569, the number it would print if it ran.
expect admin "reportengine.php?action=run&report=reports/familygroup.xml&$report_options" has "The clerk"
expect admin "reportengine.php?action=run&report=reports/familygroup.xml&$report_options" lacks "982007569"

# A report as a PDF file.
pdf_options=${report_options/output=HTML/output=PDF}
curl -s -g -m 120 -A "$agent" -b "$work/admin" -c "$work/admin" -o "$work/report.pdf" "$base/reportengine.php?action=run&report=reports/individual.xml&$pdf_options"
if [ "$(head -c 5 "$work/report.pdf")" = "%PDF-" ]; then pass=$((pass + 1)); report "PASS  admin  individual report as PDF"
else fail=$((fail + 1)); report "FAIL  admin  individual report as PDF: $(head -c 300 "$work/report.pdf" | tr -d '\n')"; fi

# The library that writes the PDF takes an address wherever it takes a file name, and a report takes the name
# of its font from the request. Asked for a font at an address (this server's own, so that its log shows any
# fetch), the report is still made, in its usual font, and nothing is fetched. The font is sent as a form
# would send it, all of the report's choices together: the check for break-in attempts refuses an address
# inside an address.
fetched_options=${pdf_options/fonts\]=dejavusans/fonts]=http://127.0.0.1:$port/fetched-for-a-font}
curl -s -g -m 120 -A "$agent" -b "$work/admin" -c "$work/admin" -o "$work/report.pdf" --data-urlencode "csrf=$(token "$work/admin")" --data "$fetched_options" "$base/reportengine.php?action=run&report=reports/individual.xml&$pdf_options"
sleep 1
if [ "$fetched_options" != "$pdf_options" ] && [ "$(head -c 5 "$work/report.pdf")" = "%PDF-" ] && ! grep -q " /fetched-for-a-font" "$work/server.log"; then
  pass=$((pass + 1)); report "PASS  admin  a report asked for a font at an address fetches nothing"
else fail=$((fail + 1)); report "FAIL  admin  a report asked for a font at an address fetches nothing: $(head -c 200 "$work/report.pdf" | tr -d '\n')"; fi

# Exports: a full GEDCOM for the administrator, and living people's details left out of a "visitor" export.
export="downloadgedcom.php?action=download&ged=sample.ged&filetype=gedcom"
expect admin "$export&privatize_export=none" has "1 FEB 1975"
expect admin "$export&privatize_export=visitor" lacks "FEB 1975"
expect admin "$export&privatize_export=visitor" has "12 MAR 1890"
expect admin "downloadgedcom.php?action=download&ged=sample.ged&filetype=gramps&privatize_export=none" has "<database"
expect visitor "$export&privatize_export=none" lacks "0 @I1@ INDI"

# A zipped export is a real zip file holding the tree. It is left in the index folder to be fetched, so it
# is made for the page's form, sent by POST, and not for an address.
curl -s -g -L -m 120 -A "$agent" -b "$work/admin" -c "$work/admin" -o "$work/export.zip" "$base/$export&privatize_export=none&zip=yes"
if unzip -Z1 "$work/export.zip" >/dev/null 2>&1 || ls "$work"/site/app/index/dl*.zip >/dev/null 2>&1; then
  fail=$((fail + 1)); report "FAIL  admin  an address makes no zipped export"
else
  pass=$((pass + 1)); report "PASS  admin  an address makes no zipped export"
fi
curl -s -g -L -m 120 -A "$agent" -b "$work/admin" -c "$work/admin" -o "$work/export.zip" --data-urlencode "csrf=$(token "$work/admin")" \
  --data "action=download&ged=sample.ged&filetype=gedcom&privatize_export=none&zip=yes" "$base/downloadgedcom.php"
if unzip -Z1 "$work/export.zip" 2>/dev/null | grep -qx "sample.ged"; then
  pass=$((pass + 1)); report "PASS  admin  zipped export"
else
  fail=$((fail + 1)); report "FAIL  admin  zipped export"
fi

# The old pages for running the installer, editing files and showing the server's settings are gone.
for page in install.php dir_editor.php editlang.php editlang_edit.php editlang_edit_settings.php pgvinfo.php config_download.php usermigrate.php usermigrate_cli.php changelanguage.php; do
  code=$(curl -s -o /dev/null -w '%{http_code}' -A "$agent" -b "$work/admin" -c "$work/admin" "$base/$page")
  if [ "$code" = 404 ]; then pass=$((pass + 1)); report "PASS  admin  $page is gone"; else fail=$((fail + 1)); report "FAIL  admin  $page is gone (HTTP $code)"; fi
done


# Sign-in and sessions. These come last: the final check signs the administrator out.
curl -s -o /dev/null -A "$agent" -D "$work/cookie-headers" "$base/index.php"
cookie=$(grep -i '^set-cookie: PHPSESSID=' "$work/cookie-headers" | tail -n 1)
if grep -qi 'httponly' <<<"$cookie" && grep -qi 'samesite=lax' <<<"$cookie"; then result ok "session cookie is HttpOnly and SameSite=Lax"
else result other "session cookie is HttpOnly and SameSite=Lax: $cookie"; fi

curl -s -o /dev/null -A "$agent" -b "PHPSESSID=chosenbythecaller0000000000" -D "$work/cookie-headers" "$base/index.php"
if grep -i '^set-cookie: PHPSESSID=' "$work/cookie-headers" | grep -qv 'chosenbythecaller'; then result ok "a session id chosen by the caller is replaced"
else result other "a session id chosen by the caller is replaced"; fi
curl -s -o /dev/null -A "$agent" -D "$work/cookie-headers" "$base/index.php?PHPSESSID=chosenbythecaller0000000000"
if grep -i '^set-cookie: PHPSESSID=' "$work/cookie-headers" | grep -qv 'chosenbythecaller'; then result ok "a session id in the address is ignored"
else result other "a session id in the address is ignored"; fi

sign_in "$work/wrong" admin "not-the-password"
if signed_in "$work/wrong"; then result other "a wrong password is refused"; else result ok "a wrong password is refused"; fi
sign_in "$work/legacy" legacy "test-admin-password"
if signed_in "$work/legacy"; then result other "a password stored in the old MD5 format is refused"; else result ok "a password stored in the old MD5 format is refused"; fi

curl -s -o /dev/null -A "$agent" -b "$work/fresh" -c "$work/fresh" "$base/login.php?url=index.php"
before=$(session_id "$work/fresh")
sign_in "$work/fresh" admin "test-admin-password"
after=$(session_id "$work/fresh")
if signed_in "$work/fresh" && [ -n "$before" ] && [ "$before" != "$after" ]; then result ok "signing in gives a new session id"
else result other "signing in gives a new session id (before '$before', after '$after')"; fi
if [ -e "$work/site/sessions/sess_$before" ]; then result other "the session from before sign-in is gone"; else result ok "the session from before sign-in is gone"; fi

# Signing out is sent by a form, with the session's token. PhpGedView signed a reader out from the address
# alone, so a page on any other site could do it by naming that address as a picture.
curl -s -o /dev/null -A "$agent" -b "$work/fresh" -c "$work/fresh" "$base/index.php?logout=1"
if signed_in "$work/fresh" && no_errors; then result ok "the sign-out address alone signs nobody out"; else result other "the sign-out address alone signs nobody out"; fi
if grep -a -q "<a href=\"index.php?logout=1\" class=\"link\" onclick=\"return post_action('index.php?logout=1', 'logout');\">" "$work/body"; then result ok "the sign-out link sends the form in the page's footer"
else result other "the sign-out link sends the form in the page's footer"; fi
code=$(curl -s -o /dev/null -w '%{http_code}' -A "$agent" -b "$work/fresh" -c "$work/fresh" --data "action=logout" "$base/index.php?logout=1")
if [ "$code" = 403 ] && signed_in "$work/fresh"; then result ok "nor does a form without the session's token"; else result other "nor does a form without the session's token: $code"; fi
curl -s -o /dev/null -A "$agent" -b "$work/fresh" -c "$work/fresh" --data-urlencode "csrf=$(token "$work/fresh")" --data "action=logout" "$base/index.php?logout=1"
if signed_in "$work/fresh"; then result other "signing out ends the session"; else result ok "signing out ends the session"; fi

# Forged requests: a POST is refused unless it carries the token of the session it is sent in.
# post_status <cookie file> <token>: the HTTP status of a POST to the sign-in page.
post_status() {
  curl -s -o /dev/null -w '%{http_code}' -A "$agent" -b "$1" -c "$1" --data "action=login&url=index.php&username=nobody&password=whatever&csrf=$2" "$base/login.php"
}
own=$(token "$work/csrf-a")
others=$(token "$work/csrf-b")
if [ "$(post_status "$work/csrf-a" "")" = 403 ]; then result ok "a POST without the token is refused"; else result other "a POST without the token is refused"; fi
if [ "$(post_status "$work/csrf-a" "$others")" = 403 ]; then result ok "a POST with another session's token is refused"; else result other "a POST with another session's token is refused"; fi
if [ ${#own} = 64 ] && [ "$(post_status "$work/csrf-a" "$own")" = 200 ]; then result ok "a POST with the session's own token is accepted"; else result other "a POST with the session's own token is accepted"; fi
# The token is kept from the first page after signing in, whichever page that is. A person's page closes the
# session before it prints anything; the token in its forms was made after that and never kept, so the forms of
# the first pages after signing in were refused (found by sending one from a browser).
page_token() { curl -s -A "$agent" -b "$work/fresh" -c "$work/fresh" "$base/$1" | grep -a -o 'name="csrf" value="[0-9a-f]*"' | head -n 1 | cut -d'"' -f4; }
sign_in "$work/fresh" admin "test-admin-password"
first=$(page_token "individual.php?pid=I1")
if [ ${#first} = 64 ] && [ "$(page_token "individual.php?pid=I1")" = "$first" ] && [ "$(page_token "index.php")" = "$first" ] \
  && [ "$(curl -s -o /dev/null -w '%{http_code}' -A "$agent" -b "$work/fresh" -c "$work/fresh" --data "csrf=$first" "$base/index.php?ctype=user")" = 200 ]; then
  result ok "the token in the first page after signing in is the session's, and a form sent with it is accepted"
else result other "the token in the first page after signing in is the session's, and a form sent with it is accepted"; fi
before=$(token "$work/csrf-a")
sign_in "$work/csrf-a" admin "test-admin-password"
if signed_in "$work/csrf-a" && [ "$(post_status "$work/csrf-a" "$before")" = 403 ]; then result ok "the token from before sign-in is refused afterwards"
else result other "the token from before sign-in is refused afterwards"; fi

# What the browser is told it may do with a page.
curl -s -o /dev/null -A "$agent" -D "$work/page-headers" "$base/index.php"
# sends_header <name> <text>: the page's response has this header, once, with this text in it.
sends_header() { [ "$(grep -i -c "^$1:" "$work/page-headers")" = 1 ] && grep -i "^$1:" "$work/page-headers" | grep -q -- "$2"; }
if sends_header Content-Security-Policy "default-src 'self'" && sends_header Content-Security-Policy "form-action 'self'"; then result ok "pages carry a content security policy"
else result other "pages carry a content security policy"; fi
if sends_header X-Content-Type-Options nosniff && sends_header X-Frame-Options SAMEORIGIN && sends_header Referrer-Policy same-origin; then result ok "pages carry the type, frame and referrer headers"
else result other "pages carry the type, frame and referrer headers"; fi
if grep -q -i '^Strict-Transport-Security:' "$work/page-headers"; then result other "a site reached without HTTPS does not ask browsers to insist on it"
else result ok "a site reached without HTTPS does not ask browsers to insist on it"; fi

# Uploads: a file is checked before any page sees it, whichever page it is sent to.
printf '<?php echo "this would run"; ?>\n' > "$work/shell.php"
cp "$work/shell.php" "$work/holiday.php.jpg"
cp "$work/shell.php" "$work/disguised.png"
printf '\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x06\x00\x00\x00\x1f\x15\xc4\x89' > "$work/photo.png"
# upload_status <page> <field> <file> [<name>=<value>...]: the HTTP status of sending a file to a page, as the administrator.
upload_status() {
  local page=$1 field=$2 file=$3 csrf extra=()
  shift 3
  for pair in "$@"; do extra+=(--form-string "$pair"); done
  csrf=$(token "$work/csrf-a")
  curl -s -o "$work/body" -w '%{http_code}' -A "$agent" -b "$work/csrf-a" -c "$work/csrf-a" --form-string "csrf=$csrf" "${extra[@]}" -F "$field=@$file" "$base/$page"
}
if [ "$(upload_status addmedia.php mediafile "$work/shell.php" action=newentry folder=)" = 400 ] && [ ! -e "$work/site/app/media/shell.php" ]; then result ok "a PHP file is not accepted as media"
else result other "a PHP file is not accepted as media"; fi
if [ "$(upload_status edit_interface.php anything "$work/shell.php" action=update folder=../)" = 400 ] && [ ! -e "$work/site/app/shell.php" ]; then result ok "a PHP file is not accepted by the quick upload, in any folder"
else result other "a PHP file is not accepted by the quick upload, in any folder"; fi
if [ "$(upload_status addmedia.php mediafile "$work/holiday.php.jpg" action=newentry folder=)" = 400 ]; then result ok "a PHP ending hidden before a picture ending is refused"
else result other "a PHP ending hidden before a picture ending is refused"; fi
if [ "$(upload_status addmedia.php mediafile "$work/disguised.png" action=newentry folder=)" = 400 ]; then result ok "PHP inside a file called a picture is refused"
else result other "PHP inside a file called a picture is refused"; fi
# What is uploaded is kept in the protected folder, beside the settings: a folder that every site already has to
# keep from being served. It is still asked for by its media address, and sent after the same check.
stored="$work/site/app/index/media"
if [ "$(upload_status addmedia.php mediafile "$work/photo.png" action=newentry folder= level=1)" = 200 ] && cmp -s "$work/photo.png" "$stored/photo.png"; then result ok "a real picture is accepted and saved"
else result other "a real picture is accepted and saved"; fi
if [ ! -e "$work/site/app/media/photo.png" ]; then result ok "and it is not put in the folder the web server knows as media"
else result other "an upload was put in the web server's media folder"; fi
curl -s -g -m 120 -A "$agent" -b "$work/admin" -c "$work/admin" -o "$work/sent.png" "$base/media/photo.png"
if cmp -s "$work/photo.png" "$work/sent.png"; then result ok "the administrator is sent it by its media address"
else result other "the administrator is sent an upload by its media address"; fi
curl -s -g -m 120 -A "$agent" -b "$work/visitor" -c "$work/visitor" -o "$work/sent.png" "$base/media/photo.png"
if cmp -s "$work/photo.png" "$work/sent.png"; then result other "a visitor was sent an upload that no record names"
else result ok "a visitor is not sent it while no record names it"; fi
# A picture big enough to need a thumbnail gets one. PhpGedView saved every kind of thumbnail with the quality
# number of a JPEG, which PHP 8 refuses for a PNG: the thumbnail was an empty file (found on the trial).
# attach_picture <file>: send it with the fields the upload form sends, attached to person I1; the status.
attach_picture() {
  upload_status addmedia.php mediafile "$1" action=newentry ged=sample.ged linktoid=I1 level=1 genthumb=yes folder= \
    'glevels[]=1' 'islink[]=' 'tag[]=FILE' 'text[]=' 'glevels[]=2' 'islink[]=' 'tag[]=TITL' 'text[]=A test picture'
}
php "$here/picture.php" make "$work/large.png" 400 300
if [ "$(attach_picture "$work/large.png")" = 200 ] && no_errors && grep -a -q "Update successful" "$work/body" \
  && [ "$(php "$here/picture.php" width "$stored/thumbs/large.png")" -gt 0 ]; then result ok "a larger picture, sent with the whole form, gets a thumbnail that is a picture"
else result other "a larger picture, sent with the whole form, gets a thumbnail that is a picture"; fi
# A picture whose record cannot be saved is not kept (decision 184): its file name, with the media folder, is
# longer than the record allows, so the record is refused, and the file and its thumbnail are taken away again.
picture_name="$(printf "%0.sp" $(seq 249)).png"
cp "$work/large.png" "$work/$picture_name"
attach_picture "$work/$picture_name" > /dev/null
if grep -a -q "Nothing was saved. A file name is 259 characters long" "$work/body" && grep -a -q "The uploaded file was not kept." "$work/body" \
  && [ ! -e "$stored/$picture_name" ] && [ ! -e "$stored/thumbs/$picture_name" ] && no_errors; then result ok "a picture whose record is refused is not kept, nor its thumbnail"
else result other "a picture whose record is refused is not kept, nor its thumbnail"; fi
# A tree whose GEDCOM file is gone can still be edited. The tree is set to keep that file in step with accepted
# edits; with the file missing, accepting one ended in a server error after the record was made, and left its
# lock behind (found on the trial, where the file was never copied).
mv "$work/site/app/index/sample.ged" "$work/sample.ged.away"
curl -s -o "$work/body" -w '%{http_code}' -A "$agent" -b "$work/csrf-a" -c "$work/csrf-a" --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=acceptall&ged=sample.ged" "$base/edit_changes.php" > "$work/accept-status"
if [ "$(cat "$work/accept-status")" = 200 ] && no_errors && grep -a -q "Changes successfully accepted" "$work/body" \
  && grep -q "GEDCOM file of tree .* is not there" "$work"/site/app/index/pgv-*.log; then result ok "an edit to a tree without its GEDCOM file is accepted, and the log says the file is not there"
else result other "an edit to a tree without its GEDCOM file is accepted, and the log says the file is not there"; fi
mv "$work/sample.ged.away" "$work/site/app/index/sample.ged"
expect admin "individual.php?pid=I1" has "large.png"
cp "$work/photo.png" "$work/second.png"
upload_status edit_interface.php anything "$work/second.png" action=update folder= > /dev/null
if cmp -s "$work/photo.png" "$stored/second.png" && [ ! -e "$work/site/app/media/second.png" ]; then result ok "the quick upload keeps its file there too"
else result other "the quick upload keeps its file in the protected folder"; fi

# Pending edits are kept as data. The old code wrote them into a PHP file, with the editor's user name between
# quotes, and ran that file on every page. A user can choose their own name: this one closes the quotes and
# prints the result of a sum, 982007569, if it is ever run.
hostile_name="x'.print(31337*31337).'"
php "$here/rename-user.php" "$db" admin "$hostile_name"
csrf=$(token "$work/csrf-a")
curl -s -o "$work/body" -A "$agent" -b "$work/csrf-a" -c "$work/csrf-a" --data-urlencode "csrf=$csrf" --data "action=updateraw&pid=I2" \
  --data-urlencode "newgedrec=0 @I2@ INDI
1 NAME Aino /Kivela/
1 SEX F
1 NOTE It's a note with a quote" "$base/edit_interface.php"
if grep -a -q "Update successful" "$work/body" && [ "$(php "$here/pending-changes.php" "$db" I2)" = 1 ] \
  && [ ! -e "$work/site/app/index/pgv_changes.json" ] && [ ! -e "$work/site/app/index/pgv_changes.php" ]; then result ok "an edit is kept as a pending change, in the database and in no file"
else result other "an edit is kept as a pending change, in the database and in no file"; fi
curl -s -o "$work/body" -A "$agent" -b "$work/csrf-a" -c "$work/csrf-a" "$base/edit_changes.php"
if grep -a -q "I2" "$work/body" && ! grep -a -q "982007569" "$work/body" && ! grep -a -qE 'Parse error|Fatal error' "$work/body"; then result ok "a user name written to run as code in the pending changes is only a name"
else result other "a user name written to run as code in the pending changes is only a name"; fi
curl -s -o "$work/body" -A "$agent" -b "$work/csrf-a" -c "$work/csrf-a" "$base/index.php"
if grep -a -q "logout=1" "$work/body" && ! grep -a -q "982007569" "$work/body"; then result ok "pages still load for editors after that edit"
else result other "pages still load for editors after that edit"; fi
php "$here/rename-user.php" "$db" "$hostile_name" admin
# The quick update form, sent with everything a browser sends and one field changed: the change waits to be
# accepted, with the text as it was typed, and nothing else on the form went wrong. Then it is taken back.
php "$here/quick-update.php" "$base" "test-admin-password" I5 GIVN "Quick-Test O'Given (2nd)" > "$work/body" 2> "$work/quick-errors"
if [ ! -s "$work/quick-errors" ] && no_errors && [ "$(php "$here/pending-changes.php" "$db" I5 "Quick-Test O'Given (2nd)")" = 1 ]; then
  result ok "a field changed on the quick update form waits to be accepted as it was typed"
else result other "a field changed on the quick update form waits to be accepted as it was typed: $(head -c 200 "$work/quick-errors")"; fi
# An edit is accepted or taken back by a form sent by POST. PhpGedView did both from a link, so an address in
# an e-mail or on another site could do it for whoever followed it while signed in.
curl -s -o "$work/body" -A "$agent" -b "$work/csrf-a" -c "$work/csrf-a" "$base/edit_changes.php?action=undo&cid=I5_sample.ged&index=0"
curl -s -o "$work/body" -A "$agent" -b "$work/csrf-a" -c "$work/csrf-a" "$base/edit_changes.php?action=acceptall&ged=sample.ged"
if [ "$(php "$here/pending-changes.php" "$db" I5)" = 1 ] && no_errors && grep -a -q 'name="action" value="undo"' "$work/body" \
  && ! grep -a -q "edit_changes.php?action=" "$work/body"; then result ok "an address that asks for an edit to be accepted or taken back does neither"
else result other "an address that asks for an edit to be accepted or taken back does neither"; fi
curl -s -o "$work/body" -A "$agent" -b "$work/csrf-a" -c "$work/csrf-a" --data "action=undo&cid=I5_sample.ged&index=0" "$base/edit_changes.php"
if [ "$(php "$here/pending-changes.php" "$db" I5)" = 1 ]; then result ok "nor does a form without the session's token"
else result other "nor does a form without the session's token"; fi
# The same on the record's own page, where "undo all" and "accept all" are in the menu: the menu entry sends
# the form in the page's footer, and the action in an address does nothing.
curl -s -o "$work/body" -A "$agent" -b "$work/csrf-a" -c "$work/csrf-a" "$base/individual.php?pid=I5&action=undo"
if [ "$(php "$here/pending-changes.php" "$db" I5)" = 1 ] && no_errors && grep -a -q "post_action('individual.php?pid=I5&amp;ged=sample.ged', 'undo')" "$work/body" \
  && grep -a -q 'id="post_action_form"' "$work/body"; then result ok "a record's page asked by address to take back its edits does not, and its menu sends a form"
else result other "a record's page asked by address to take back its edits does not, and its menu sends a form"; fi
for page in "family.php?famid=F1" "source.php?sid=S1" "hourglass.php?pid=I5" "descendancy.php?pid=I5" "ancestry.php?rootid=I5"; do
  curl -s -o "$work/body" -A "$agent" -b "$work/csrf-a" -c "$work/csrf-a" "$base/$page&action=undo"
done
curl -s -o "$work/body" -A "$agent" -b "$work/csrf-a" -c "$work/csrf-a" --data "action=undo" "$base/individual.php?pid=I5"
if [ "$(php "$here/pending-changes.php" "$db" I5)" = 1 ]; then result ok "nor do the charts of that person, nor a form without the session's token"
else result other "nor do the charts of that person, nor a form without the session's token"; fi
curl -s -o "$work/body" -A "$agent" -b "$work/csrf-a" -c "$work/csrf-a" --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=undo" "$base/individual.php?pid=I5"
if [ "$(php "$here/pending-changes.php" "$db" I5)" = 0 ] && no_errors; then result ok "and it is taken back from the pending changes"
else result other "and it is taken back from the pending changes"; fi

# The editing window deletes a record only when sent by POST. PhpGedView opened it on an address that named
# the record, and the record was deleted for whoever followed that address while signed in as an editor.
fav() { curl -s -o "$work/body" -A "$agent" -b "$work/csrf-a" -c "$work/csrf-a" "$@"; }
pending_i6() { php "$here/pending-changes.php" "$db" I6; }
fav "$base/edit_interface.php?action=deleteperson&pid=I6"
gone_by_address=$(pending_i6)
fav --data "action=deleteperson" "$base/edit_interface.php?pid=I6"
if [ "$gone_by_address" = 0 ] && [ "$(pending_i6)" = 0 ]; then result ok "an address that asks the editing window to delete a person, or a form without the token, deletes nobody"
else result other "an address that asks the editing window to delete a person, or a form without the token, deletes nobody"; fi
fav --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=deleteperson" "$base/edit_interface.php?pid=I6"
if [ "$(pending_i6)" = 1 ] && no_errors; then result ok "the form with the token does, and the deletion waits to be accepted"
else result other "the form with the token does, and the deletion waits to be accepted"; fi
fav --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=undo&cid=I6_sample.ged&index=0" "$base/edit_changes.php"
fav "$base/individual.php?pid=I1"
if [ "$(pending_i6)" = 0 ] && grep -a -q "post_action_window('edit_interface.php?pid='+pid+\"&\"+sessionname" "$work/body" && ! grep -a -q "edit_interface.php?action=delete" "$work/body"; then
  result ok "it is taken back, and a person's page deletes through that form"
else result other "it is taken back, and a person's page deletes through that form"; fi

# A favourite is added by a form and removed by one. PhpGedView removed a favourite, a message or a news item
# from a link on the home page.
# The home page fetches each of its blocks after it has loaded; this is the address of the favourites.
favourites="$base/index.php?action=ajax&block=print_user_favorites&side=main&bindex=2&ctype=user"
fav --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=addfav&gid=I3&favnote=" "$base/index.php?ctype=user"
fav "$favourites"
remove=$(grep -a -o "post_action('index.php?ctype=user&amp;fv_id=[0-9]*', 'deletefav')" "$work/body" | head -1)
fv_id=$(echo "$remove" | grep -o 'fv_id=[0-9]*' | cut -d= -f2)
if [ -n "$fv_id" ] && no_errors; then result ok "a favourite added on the home page is there, with a form to remove it"
else result other "a favourite added on the home page is there, with a form to remove it"; fi
if grep -a -q 'class="favourite_remove" style="[^"]*font-size:13px; font-weight:bold;[^"]*" href="javascript:;" onclick="if (confirm(' "$work/body" && grep -a -q '>&times; Remove from Favorites</a>' "$work/body"; then
  result ok "and what removes it is a button that says so and asks first"
else result other "and what removes it is a button that says so and asks first"; fi
fav "$base/index.php?ctype=user&action=deletefav&fv_id=$fv_id"
fav --data "action=deletefav" "$base/index.php?ctype=user&fv_id=$fv_id"
fav "$base/index.php?ctype=user&action=addfav&gid=I4"
fav "$favourites"
if [ -n "$fv_id" ] && [ "$(grep -a -o "fv_id=[0-9]*', 'deletefav')" "$work/body" | sort -u | wc -l)" = 1 ] && ! grep -a -q "index.php?[^\"']*action=delete" "$work/body"; then
  result ok "an address that asks for a favourite to be removed or added, or a form without the token, does neither"
else result other "an address that asks for a favourite to be removed or added, or a form without the token, does neither"; fi
fav --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=deletefav" "$base/index.php?ctype=user&fv_id=$fv_id"
fav "$favourites"
if [ -n "$fv_id" ] && ! grep -a -q "'deletefav')" "$work/body" && no_errors; then result ok "the form with the token removes it"
else result other "the form with the token removes it"; fi
# "Add to my favourites" in a record's menu is sent by that form as well: the record's address with the action
# in it adds nothing.
fav "$base/individual.php?pid=I4&ged=sample.ged"
if grep -a -q "post_action('individual.php?pid=I4&amp;ged=sample.ged&amp;gid=I4', 'addfav')" "$work/body" && grep -a -q "if (chosen=='add') { return post_action('individual.php?pid=I4&amp;ged=sample.ged&amp;gid=I4', 'addfav'); }" "$work/body" \
  && ! grep -a -q "action=addfav" "$work/body" && no_errors; then
  result ok "a person's menu and the list of favourites at the top add a favourite through the form in the footer"
else result other "a person's menu and the list of favourites at the top add a favourite through the form in the footer: $(grep -a -o "post_action([^)]*'addfav')" "$work/body" | head -n 3)"; fi
fav "$base/individual.php?pid=I4&ged=sample.ged&action=addfav&gid=I4"
if ! grep -a -q "post_action('[^']*action=addfav" "$work/body" && no_errors; then result ok "and the address they send to does not carry the action over from the one that was asked for"
else result other "and the address they send to does not carry the action over from the one that was asked for"; fi
fav "$base/family.php?famid=F1&action=addfav&gid=F1"
fav "$favourites"
if ! grep -a -q "'deletefav')" "$work/body"; then result ok "a record's address that asks for a favourite adds none"
else result other "a record's address that asks for a favourite adds none"; fi
fav --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=addfav" "$base/individual.php?pid=I4&ged=sample.ged&gid=I4"
fav --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=addfav" "$base/family.php?famid=F1&gid=F1"
fav "$favourites"
if [ "$(grep -a -o "fv_id=[0-9]*', 'deletefav')" "$work/body" | sort -u | wc -l)" = 2 ] && no_errors; then result ok "the form with the token adds a person and a family"
else result other "the form with the token adds a person and a family: $(grep -a -c "'deletefav')" "$work/body")"; fi
grep -a -o "fv_id=[0-9]*', 'deletefav')" "$work/body" | grep -o '[0-9]*' | sort -u > "$work/favourites-made"
while read -r fv_id; do
  fav --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=deletefav" "$base/index.php?ctype=user&fv_id=$fv_id"
done < "$work/favourites-made"

# The media manager deletes a file only when sent by POST. PhpGedView deleted, moved and made files from links.
media_files() { find "$work/site/app/media" "$stored" -type f | wc -l; }
fav "$base/media.php?subclick=all"
delete_file=$(grep -a -o "post_action('media.php?[^']*', 'deletefile')" "$work/body" | head -n 1 | cut -d"'" -f2 | sed 's/&amp;/\&/g')
files_before=$(media_files)
fav "$base/$delete_file&action=deletefile"
fav --data "action=deletefile" "$base/$delete_file"
if [ -n "$delete_file" ] && [ "$(media_files)" = "$files_before" ] && ! grep -a -q "media.php?[^\"']*action=\(deletefile\|removeobject\|thumbnail\|move\)" "$work/body"; then
  result ok "an address that asks the media manager to delete a file, or a form without the token, deletes none"
else result other "an address that asks the media manager to delete a file, or a form without the token, deletes none"; fi
fav --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=deletefile" "$base/$delete_file"
if [ -n "$delete_file" ] && [ "$(media_files)" -lt "$files_before" ] && no_errors; then result ok "the media manager's form with the token deletes the file"
else result other "the media manager's form with the token deletes the file ($files_before files before, $(media_files) after)"; fi

# A tree's settings page, sent with everything a browser sends and one field changed: the change is kept, and
# the page tidies what was typed (an address without "http://" gets it). Then the same with the tree's GEDCOM
# file gone from where it was read: PhpGedView took that save for "add a tree" and dropped it without a word.
if [ "$(php "$here/save-tree-settings.php" "$base" "test-admin-password" sample.ged NEW_HOME_SITE_URL "example.org/first" 2> "$work/tree-errors")" = "http://example.org/first" ] && [ ! -s "$work/tree-errors" ]; then
  result ok "a field changed on the tree's settings page is kept, tidied"
else result other "a field changed on the tree's settings page is kept, tidied: $(head -c 200 "$work/tree-errors")"; fi
tree_file=$(find "$work/site/app/index" -name sample.ged | head -n 1)
mv "$tree_file" "$tree_file.away"
if [ "$(php "$here/save-tree-settings.php" "$base" "test-admin-password" sample.ged NEW_HOME_SITE_URL "http://example.org/second" 2> "$work/tree-errors")" = "http://example.org/second" ] && [ ! -s "$work/tree-errors" ]; then
  result ok "and is kept when the tree's GEDCOM file is no longer there"
else result other "and is kept when the tree's GEDCOM file is no longer there: $(head -c 200 "$work/tree-errors")"; fi
mv "$tree_file.away" "$tree_file"
check admin "individual.php?pid=I5"

# With "suggest place names from an outside service" on, a place the tree does not know is asked of GeoNames
# under the account name the tree's owner has given. The test site can reach no other site, so the service
# does not answer, and the person typing gets no suggestions. PhpGedView read the missing answer as a list
# and showed "Trying to access array offset on null" under the field. (That nothing is asked without an
# account name, and what is asked with one, is held by the unit tests: no browser or service is needed.)
if [ "$(php "$here/save-tree-settings.php" "$base" "test-admin-password" sample.ged NEW_USE_GEONAMES yes 2> "$work/tree-errors")" = "yes" ] && [ ! -s "$work/tree-errors" ]; then
  result ok "the tree is set to ask an outside service for place names"
else result other "the tree is set to ask an outside service for place names: $(head -c 200 "$work/tree-errors")"; fi
expect admin "autocomplete.php?field=PLAC&q=Zzqqx" lacks "ERROR"
if [ "$(php "$here/save-tree-settings.php" "$base" "test-admin-password" sample.ged NEW_GEONAMES_USERNAME 'test owner"; <b>' 2> "$work/tree-errors")" = "testownerb" ] && [ ! -s "$work/tree-errors" ]; then
  result ok "the account name for place names is kept as letters, digits and the marks a name may hold"
else result other "the account name for place names is kept as letters, digits and the marks a name may hold: $(head -c 200 "$work/tree-errors")"; fi
expect admin "autocomplete.php?field=PLAC&q=Zzqqx" lacks "ERROR"
expect admin "autocomplete.php?field=PLAC&q=Zzqqx" lacks "array offset"
expect admin "autocomplete.php?field=PLAC&q=Zz" lacks "ERROR"
php "$here/save-tree-settings.php" "$base" "test-admin-password" sample.ged NEW_GEONAMES_USERNAME "" > /dev/null 2> "$work/tree-errors"
php "$here/save-tree-settings.php" "$base" "test-admin-password" sample.ged NEW_USE_GEONAMES no > /dev/null 2> "$work/tree-errors"

# The window an edit is made in closes on "Close Window" even when the page it was opened from has been
# closed or shows something else: what it tells that page to do is tried, and the window closes either way.
# (Tried in a browser for decision 161; here, that the page still carries the guard, in that order.)
curl -s -g -m 120 -A "$agent" -b "$work/admin" -c "$work/admin" -o "$work/body" "$base/edit_interface.php?action=add&pid=I1&fact=DEAT"
if grep -Pzoq 'window\.opener\.showchanges\(\);\s*\} catch \(e\) \{\s*\}\s*window\.close\(\);' "$work/body"; then
  result ok "the edit window's close link closes it whatever the page behind it does"
else result other "the edit window's close link closes it whatever the page behind it does"; fi

# The session's id is the key to the signed-in session. No page carries it, so no address a page builds
# does either: PhpGedView wrote it into every page and into the address of every window it opened, from
# where it reached the web server's log and the Referer of what the window loaded next.
session_id_now=$(awk '$6 == "PHPSESSID" { print $7 }' "$work/admin")
leaks=0
for page in "individual.php?pid=I1" "index.php?ctype=user" "edit_interface.php?action=add&pid=I1&fact=DEAT" "media.php"; do
  curl -s -g -m 120 -A "$agent" -b "$work/admin" -c "$work/admin" -o "$work/body" "$base/$page"
  if grep -a -q -F -- "$session_id_now" "$work/body"; then leaks=$((leaks + 1)); fi
done
if [ ${#session_id_now} -ge 20 ] && [ "$leaks" = 0 ]; then result ok "no page carries the id of the session it is shown in"
else result other "no page carries the id of the session it is shown in: $leaks of 4 pages do"; fi

# The message page is open to visitors who have not signed in. A visitor may write to the tree's contact and
# nobody else: not to many users at once, not to a user whose name they guess, and not under a user's name.
# What the visitor typed comes back in the form as text. PhpGedView did none of this.
php "$here/save-tree-settings.php" "$base" "test-admin-password" sample.ged NEW_CONTACT_EMAIL admin > /dev/null 2> "$work/tree-errors"
php "$here/save-tree-settings.php" "$base" "test-admin-password" sample.ged NEW_WEBMASTER_EMAIL admin > /dev/null 2>> "$work/tree-errors"
php "$here/visitor-message.php" "$base" last_6mo "visitor@example.org" "To many at once" > "$work/body"
if [ "$(php "$here/messages.php" "$db" "To many at once")" = 0 ] && grep -a -q "No recipient user was provided" "$work/body" && no_errors; then result ok "a visitor cannot write to many users at once"
else result other "a visitor cannot write to many users at once"; fi
php "$here/visitor-message.php" "$base" member "visitor@example.org" "To a guessed user" > "$work/body"
if [ "$(php "$here/messages.php" "$db" "To a guessed user")" = 0 ] && grep -a -q "No recipient user was provided" "$work/body" && no_errors; then result ok "a visitor cannot write to a user who is not the tree's contact"
else result other "a visitor cannot write to a user who is not the tree's contact"; fi
php "$here/visitor-message.php" "$base" admin "visitor@example.org" "To the contact" member > "$work/body"
if [ "$(php "$here/messages.php" "$db" "To the contact" "visitor@example.org")" = 1 ] && [ "$(php "$here/messages.php" "$db" "To the contact" member)" = 0 ] && no_errors \
  && [ ! -s "$work/tree-errors" ]; then result ok "a visitor's message to the contact is kept under the address they gave, not under a user's name"
else result other "a visitor's message to the contact is kept under the address they gave, not under a user's name: $(head -c 200 "$work/tree-errors")"; fi
curl -s -o "$work/body" -A "$agent" -b "$work/approved" -c "$work/approved" "$base/message.php?to=admin"
csrf=$(grep -a -o 'name="csrf" value="[0-9a-f]*"' "$work/body" | head -n 1 | cut -d'"' -f4)
curl -s -o "$work/body" -A "$agent" -b "$work/approved" -c "$work/approved" -e "$base/message.php?to=admin" --data-urlencode "csrf=$csrf" \
  --data "action=send&to=admin&from=relative&method=messaging2&body=Text" --data-urlencode "subject=From a member" "$base/message.php"
if [ "$(php "$here/messages.php" "$db" "From a member" member)" = 1 ] && [ "$(php "$here/messages.php" "$db" "From a member" relative)" = 0 ] && no_errors; then
  result ok "a signed-in user's message is from them, whatever the form says"
else result other "a signed-in user's message is from them, whatever the form says"; fi
# Without a mail address the message is not taken and the form comes back, holding what was typed as text. (A
# request with such characters in its address is turned away before any page runs; a sent form is not.)
php "$here/visitor-message.php" "$base" admin "not an address" '"><b>out-of-the-field' > "$work/body"
if [ "$(php "$here/messages.php" "$db" '"><b>out-of-the-field')" = 0 ] && grep -a -q 'name="messageform"' "$work/body" && ! grep -a -q '<b>out-of-the-' "$work/body" \
  && grep -a -q '&lt;b&gt;out-of-the-field' "$work/body" && no_errors; then result ok "a visitor's message without a mail address is not taken, and what they typed comes back as text"
else result other "a visitor's message without a mail address is not taken, and what they typed comes back as text"; fi
# A visitor who has not signed in gets three messages an hour from one address. One was sent above; the two
# refused for whom they were to and the one without an address were not counted. A signed-in user is not limited.
php "$here/visitor-message.php" "$base" admin "visitor@example.org" "Second from a visitor" > /dev/null
php "$here/visitor-message.php" "$base" admin "visitor@example.org" "Third from a visitor" > /dev/null
php "$here/visitor-message.php" "$base" admin "visitor@example.org" "Fourth from a visitor" > "$work/body"
if [ "$(php "$here/messages.php" "$db" "Second from a visitor")" = 1 ] && [ "$(php "$here/messages.php" "$db" "Third from a visitor")" = 1 ] \
  && [ "$(php "$here/messages.php" "$db" "Fourth from a visitor")" = 0 ] && grep -a -q "Too many messages have been sent" "$work/body" \
  && ! grep -a -q 'name="messageform"' "$work/body" && no_errors; then result ok "a visitor's fourth message within the hour is refused"
else result other "a visitor's fourth message within the hour is refused"; fi
curl -s -o "$work/body" -A "$agent" -b "$work/approved" -c "$work/approved" "$base/message.php?to=admin"
csrf=$(grep -a -o 'name="csrf" value="[0-9a-f]*"' "$work/body" | head -n 1 | cut -d'"' -f4)
curl -s -o "$work/body" -A "$agent" -b "$work/approved" -c "$work/approved" -e "$base/message.php?to=admin" --data-urlencode "csrf=$csrf" \
  --data "action=send&to=admin&method=messaging2&body=Text" --data-urlencode "subject=From a member, after the limit" "$base/message.php"
if [ "$(php "$here/messages.php" "$db" "From a member, after the limit" member)" = 1 ] && no_errors; then result ok "and a signed-in user's message is still taken"
else result other "and a signed-in user's message is still taken"; fi
# The list of messages on a user's home page shows a subject and a sender as text. It printed both as they were
# stored, and put the subject into a line of script: whoever wrote to the contact wrote part of that page.
curl -s -o "$work/body" -A "$agent" -b "$work/approved" -c "$work/approved" "$base/message.php?to=admin"
curl -s -o "$work/body" -A "$agent" -b "$work/approved" -c "$work/approved" -e "$base/message.php?to=admin" --data-urlencode "csrf=$csrf" \
  --data "action=send&to=admin&method=messaging2&body=Text" --data-urlencode "subject=It's <i>marked<i> \"up\"" "$base/message.php"
php "$here/sql.php" "$db" "INSERT INTO pgv_messages (m_id, m_from, m_to, m_subject, m_body, m_created) SELECT MAX(m_id) + 1, ?, ?, ?, ?, ? FROM pgv_messages" \
  '"><u>sender</u>"@example.org' admin "From a marked-up address" Text ""
messages_block="index.php?action=ajax&block=print_user_messages&side=main&bindex=1&ctype=user"
expect admin "$messages_block" has "<b>It's &lt;i&gt;marked&lt;i&gt; &quot;up&quot;</b>"
expect admin "$messages_block" lacks "<i>marked"
expect admin "$messages_block" has ", &quot;RE:It\\\\u0027s \\\\u003Ci\\\\u003Emarked\\\\u003Ci\\\\u003E \\\\u0022up\\\\u0022&quot;); return false;"
expect admin "$messages_block" has "From a marked-up address"
expect admin "$messages_block" lacks "<u>sender"
# A message with no date, or with one that cannot be read, is not dated today: it shows what is stored for it.
php "$here/sql.php" "$db" "INSERT INTO pgv_messages (m_id, m_from, m_to, m_subject, m_body, m_created) SELECT MAX(m_id) + 1, ?, ?, ?, ?, ? FROM pgv_messages" \
  member admin "With a date nobody can read" Text "le 5 <mai> 2008"
expect admin "$messages_block" has '<td class="list_value_wrap">le 5 &lt;mai&gt; 2008</td>'
expect admin "$messages_block" has '<b>From a marked-up address</b></a></td><td class="list_value_wrap"></td>'
# The same list can be put into a home-page block of the user's own making (the keyword "userMessages"). It
# shows the same messages the same way: as text.
php "$here/sql.php" "$db" "INSERT INTO pgv_blocks (b_id, b_username, b_location, b_order, b_name, b_config) SELECT COALESCE(MAX(b_id), 0) + 1, ?, ?, ?, ?, ? FROM pgv_blocks" \
  admin right 9 print_htmlplus_block '{"cache":0,"title":"Messages","html":"#userMessages#","gedcom":"__current__","compat":0,"ui":1}'
made_block="index.php?action=ajax&block=print_htmlplus_block&side=right&bindex=9&ctype=user"
check admin "$made_block"
expect admin "$made_block" has "<b>It's &lt;i&gt;marked&lt;i&gt; &quot;up&quot;</b>"
expect admin "$made_block" lacks "<i>marked"
expect admin "$made_block" lacks "<u>sender"
expect admin "$made_block" has '<td class="list_value_wrap">le 5 &lt;mai&gt; 2008</td>'
expect admin "$made_block" has 'onclick="reply(&quot;member&quot;, &quot;RE:'
php "$here/sql.php" "$db" "DELETE FROM pgv_blocks WHERE b_username = ? AND b_name = ? AND b_order = 9" admin print_htmlplus_block

# Two-step sign-in: a user turns on one-time codes for their own account, and from then on the password alone
# signs nobody in. A code works once. Someone who has lost the phone is helped on the server's command line.
while read -r verdict what; do
  if [ "$verdict" = ok ] && no_errors; then result ok "two-step sign-in: $what"; else result other "two-step sign-in: $what"; fi
done < <(php "$here/two-factor.php" "$base" member "test-member-password" on)
if yooper two-factor-off member | grep -q 'Two-step sign-in is off for "member"'; then result ok "bin/yooper two-factor-off turns it off"
else result other "bin/yooper two-factor-off turns it off"; fi
while read -r verdict what; do
  if [ "$verdict" = ok ] && no_errors; then result ok "after that, $what"; else result other "after that, $what"; fi
done < <(php "$here/two-factor.php" "$base" member "test-member-password" password-alone)
sign_in "$work/approved" member "test-member-password"

# A record is found whatever the case of the letters in the ID asked for, and is then known by the ID it has.
# The editing window found I8 for "i8" and refused it, and an account that held "i8" for its own record was not
# shown that record as its own. The forms for an account took either, so sites have such accounts.
expect admin "edit_interface.php?action=add&pid=i8&fact=ADDR" lacks "Access Denied"
expect admin "edit_interface.php?action=add&pid=i8&fact=ADDR" has 'name="pid" value="I8"'
own_record() { php "$here/sql.php" "$db" "UPDATE pgv_user_gedcom_setting SET setting_value = ? WHERE setting_value = ? AND setting_name IN (?, ?)" "$2" "$1" gedcomid rootid; }
own_record I8 i8
sign_in "$work/relative" relative "test-member-password"
expect relative "individual.php?pid=I8" has "1 February 1975"
expect relative "index.php?ctype=user" has "pedigree.php?rootid=I8"
expect relative "index.php?ctype=user" lacks "rootid=i8"
own_record i8 I8
# The fields for the parts of a place ask nothing of the server as one types. They asked a script for
# suggestions from lists of places that this program does not have; the script could not run, and is gone.
expect admin "edit_interface.php?action=add&pid=I8&fact=BIRT" has 'PLAC_CTRY'
expect admin "edit_interface.php?action=add&pid=I8&fact=BIRT" lacks 'getdata.php'
expect admin "edit_interface.php?action=add&pid=I8&fact=BIRT" lacks 'acdropdown'
code=$(curl -s -o /dev/null -w '%{http_code}' -A "$agent" -b "$work/admin" "$base/places/getdata.php?ctry=USA&field=PLAC_STAE")
if [ "$code" = 404 ]; then result ok "there is no script that hands out lists of places"; else result other "there is no script that hands out lists of places: $code"; fi

# User administration: an administrator adds a user, who signs in, and deletes them again.
while read -r verdict what; do
  if [ "$verdict" = ok ] && no_errors; then result ok "user administration: $what"; else result other "user administration: $what"; fi
done < <(php "$here/user-admin.php" "$base" "test-admin-password")

# What in the tree looks like a mistake, on a page for those who can edit it.
expect admin "checks.php" has "Check the tree"
expect admin "checks.php" has "Father under 13 when the child was born (1)"
expect admin "checks.php" has "(I11), aged -9"
expect admin "checks.php" has "No date of birth or christening (3)"
expect admin "index.php" has 'checks.php'
went=$(followed visitor checks.php)
if [ "$went" = "200 $base/login.php?url=checks.php" ]; then result ok "a visitor who asks for the checks is sent to sign in"
else result other "a visitor who asks for the checks is sent to sign in: $went"; fi

# What the site keeps as one value in a column (the settings of a home page block, a FAQ entry) is JSON.
# PhpGedView kept it in PHP's own format and read it with unserialize(), which makes whatever objects the text
# describes. Values a moved site still holds in that format are read by a reader that knows no objects.
csrf=$(token "$work/csrf-a")
curl -s -o "$work/body" -A "$agent" -b "$work/csrf-a" -c "$work/csrf-a" --data-urlencode "csrf=$csrf" --data "action=commit&type=add&order=1&whichGEDCOM=sample.ged" \
  --data-urlencode "header=How is \"a question\" kept?" --data-urlencode "body=As JSON, it's said." "$base/faq.php"
if [ "$(php "$here/stored-block.php" "$db" show | grep -c '^"')" = 2 ] && ! php "$here/stored-block.php" "$db" show | grep -q '^[abis]:'; then result ok "a FAQ entry is stored as JSON"
else result other "a FAQ entry is stored as JSON"; fi
expect admin "faq.php" has "As JSON, it's said."
php "$here/stored-block.php" "$db" old-format
if [ "$(php "$here/stored-block.php" "$db" show | grep -c '^s:')" = 2 ]; then result ok "the test's FAQ entry is now in PhpGedView's format"
else result other "the test's FAQ entry is now in PhpGedView's format"; fi
expect admin "faq.php" has "As JSON, it's said."
expect admin "faq.php" has "a question"
php "$here/stored-block.php" "$db" object
check admin "faq.php"
expect admin "faq.php" lacks "made from a text"
check admin "index.php"
# And no code of the program reads PHP's own format with PHP's own reader any more.
if grep -rnE '(^|[^_a-zA-Z>:])unserialize[[:space:]]*\(' "$here/../app" "$here/../src" "$here/../bin" --include='*.php' | grep -v -E '^\S+:[0-9]+:[[:space:]]*(//|\*)' | grep -q .; then result other "nothing in the program calls unserialize()"
else result ok "nothing in the program calls unserialize()"; fi

# What a visitor sent is read in one place (Request): one line of the inherited code hands PHP's three arrays
# to it, and nothing else in the program names them.
found=$(grep -rnoE '[$]_(REQUEST|GET|POST|COOKIE)\b' "$here/../app" "$here/../bin" --include='*.php' | cut -d: -f1,3 | sort | tr '\n' ' ')
wanted="$here/../app/includes/functions/functions.php:\$_COOKIE $here/../app/includes/functions/functions.php:\$_GET $here/../app/includes/functions/functions.php:\$_POST "
if [ "$found" = "$wanted" ]; then result ok "PHP's request arrays are named once each, where the request object is made"
else result other "PHP's request arrays are named outside pgv_request(): read what was sent through pgv_request() ($found)"; fi
# The two pages that make variables of what was sent take only the fields they name: a field with the name of
# one of the program's own variables changes nothing. PhpGedView let it stand in for that variable.
curl -s -o "$work/body" -A "$agent" -b "$work/admin" -c "$work/admin" "$base/editconfig_gedcom.php?ged=sample.ged&TBLPREFIX=nothere_&pgv_lang=x"
if grep -a -q 'name="configform"' "$work/body" && grep -a -q 'name="NEW_MEDIA_DIRECTORY"' "$work/body" && no_errors; then result ok "the tree settings page ignores a field named like a variable of the program"
else result other "the tree settings page ignores a field named like a variable of the program"; fi
curl -s -o "$work/body" -A "$agent" -b "$work/admin" -c "$work/admin" "$base/uploadgedcom.php?action=upload_form&TBLPREFIX=nothere_&pgv_lang=x"
if grep -a -q 'name="UPFILE"' "$work/body" && no_errors; then result ok "the upload page ignores a field named like a variable of the program"
else result other "the upload page ignores a field named like a variable of the program"; fi
# The fan chart's picture waits in the session for the request that shows it, as the picture itself.
curl -s -o /dev/null -A "$agent" -b "$work/admin" -c "$work/admin" "$base/fanchart.php?rootid=I8"
curl -s -o "$work/fan.png" -A "$agent" -b "$work/admin" -c "$work/admin" "$base/imageflush.php?image_type=png&image_name=fan"
if [ "$(php "$here/picture.php" width "$work/fan.png")" -gt 0 ]; then result ok "the fan chart's picture is sent as a picture"
else result other "the fan chart's picture is sent as a picture"; fi

# Pages that never asked who was asking. PhpGedView took the number of a news item, a message or a favourite,
# or the name of a home page, from the request and changed whatever had it, for anyone signed in; the
# questions page asked nobody at all; and an export was made with whatever rights the request named.
kept() { php "$here/kept.php" "$db" "$@"; }
# as <cookie file> <curl arguments>: a request as that user, with the answer in $work/body.
as() { local jar="$work/$1"; shift; curl -s -g -o "$work/body" -A "$agent" -b "$jar" -c "$jar" "$@"; }
if [ "$(status checklang.php)" = 404 ]; then result ok "the page that rewrote the language files for any visitor is gone"
else result other "the page that rewrote the language files for any visitor is gone"; fi
faq_before=$(kept faq)
as approved --data-urlencode "csrf=$(token "$work/approved")" --data "action=commit&type=add&header=Planted&body=Planted" "$base/faq.php"
as admin "$base/faq.php?action=commit&type=add&order=9"
if [ "$(kept faq)" = "$faq_before" ] && no_errors; then result ok "a member's form adds no question, and an address adds none for an administrator"
else result other "a member's form adds no question, and an address adds none for an administrator"; fi
as approved "$base/faq.php?action=add"
if ! grep -a -q 'name="addfaq"' "$work/body" && no_errors; then result ok "nor is a member shown the form to add one"
else result other "nor is a member shown the form to add one"; fi
as admin --data-urlencode "csrf=$(token "$work/admin")" --data "action=commit&type=add&header=Asked+once&body=Answered+once" "$base/faq.php"
if [ "$(kept faq)" = "$((faq_before + 2))" ] && grep -a -q "post_action('faq.php?type=delete" "$work/body" && ! grep -a -q "faq.php?action=commit" "$work/body" && no_errors; then
  result ok "an administrator's form does, and the page deletes and moves questions by a form"
else result other "an administrator's form does, and the page deletes and moves questions by a form"; fi

as admin --data-urlencode "csrf=$(token "$work/admin")" --data "action=save&username=sample.ged&title=Tree+news&text=For+everybody" "$base/editnews.php"
news_id=$(kept news-id "Tree news")
news_before=$(kept news)
if [ -n "$news_id" ] && no_errors; then result ok "an administrator writes news for the tree"
else result other "an administrator writes news for the tree"; fi
as approved --data-urlencode "csrf=$(token "$work/approved")" --data "action=save&title=Changed&text=Changed" "$base/editnews.php?news_id=$news_id"
as approved --data-urlencode "csrf=$(token "$work/approved")" --data "action=delete" "$base/editnews.php?news_id=$news_id"
as approved --data-urlencode "csrf=$(token "$work/approved")" --data "action=deletenews" "$base/index.php?ctype=gedcom&news_id=$news_id"
as approved --data-urlencode "csrf=$(token "$work/approved")" --data "action=save&username=sample.ged&title=Planted&text=Planted" "$base/editnews.php"
as admin "$base/editnews.php?action=delete&news_id=$news_id"
as admin "$base/editnews.php?action=save&news_id=$news_id"
if [ "$(kept news)" = "$news_before" ] && [ "$(kept news-id "Tree news")" = "$news_id" ] && [ -z "$(kept news-id Planted)" ]; then
  result ok "a member cannot change, delete or add the tree's news, and an address does neither for an administrator"
else result other "a member cannot change, delete or add the tree's news, and an address does neither for an administrator"; fi
as approved --data-urlencode "csrf=$(token "$work/approved")" --data "action=save&username=member&title=My+journal&text=Mine" "$base/editnews.php"
if [ "$(kept news member)" = 1 ] && no_errors; then result ok "a member writes in their own journal"
else result other "a member writes in their own journal"; fi

message_id=$(kept message-id admin)
messages_before=$(kept messages admin)
as approved --data-urlencode "csrf=$(token "$work/approved")" --data "action=deletemessage&message_id=$message_id" "$base/index.php?ctype=user"
as approved --data-urlencode "csrf=$(token "$work/approved")" --data "action=delete&to=admin&id=$message_id" "$base/message.php"
if [ -n "$message_id" ] && [ "$(kept messages admin)" = "$messages_before" ]; then result ok "a member cannot delete a message written to somebody else"
else result other "a member cannot delete a message written to somebody else"; fi

as admin "$base/index_edit.php?name=admin&ctype=user"
blocks_before=$(kept blocks sample.ged)
as approved --data-urlencode "csrf=$(token "$work/approved")" --data "action=update&name=sample.ged&ctype=gedcom&main[]=print_todays_events" "$base/index_edit.php"
denied=$(grep -a -c "Access Denied" "$work/body")
as admin "$base/index_edit.php?action=update&name=sample.ged&ctype=gedcom&main[]=print_todays_events"
if [ "$denied" -gt 0 ] && [ "$blocks_before" -gt 1 ] && [ "$(kept blocks sample.ged)" = "$blocks_before" ]; then result ok "a member cannot rearrange the tree's home page, and an address does not for an administrator"
else result other "a member cannot rearrange the tree's home page, and an address does not for an administrator"; fi

as admin "$base/themechange.php?mytheme=themes/cloudy/"
theme_by_address=$(kept theme admin)
as admin --data-urlencode "csrf=$(token "$work/admin")" --data "action=theme" "$base/themechange.php?mytheme=themes/cloudy/"
theme_by_form=$(kept theme admin)
as admin --data-urlencode "csrf=$(token "$work/admin")" --data "action=theme" "$base/themechange.php?mytheme=themes/standard/"
if [ "$theme_by_address" != "themes/cloudy/" ] && [ "$theme_by_form" = "themes/cloudy/" ]; then result ok "an address does not change a signed-in reader's theme; the menu's form does"
else result other "an address does not change a signed-in reader's theme; the menu's form does"; fi
elsewhere=$(printf 'https://elsewhere.example/' | base64)
sent_to=$(curl -s -o /dev/null -w '%{redirect_url}' -A "$agent" -b "$work/visitor" -c "$work/visitor" "$base/themechange.php?mytheme=themes/standard/&frompage=$elsewhere")
if [ "$sent_to" = "$base/index.php" ]; then result ok "and the page sends nobody on to another site"
else result other "and the page sends nobody on to another site"; fi

token_before=$(token "$work/admin")
as admin "$base/imageflush.php?image_name=csrf"
if [ "$(token "$work/admin")" = "$token_before" ]; then result ok "the page that sends a chart's picture forgets nothing else the session keeps"
else result other "the page that sends a chart's picture forgets nothing else the session keeps"; fi

pending_i2() { php "$here/pending-changes.php" "$db" I2 "@M1@"; }
as approved --data-urlencode "csrf=$(token "$work/approved")" --data "action=update&linkto=person&linktoid=I2&mediaid=M1" "$base/inverselink.php"
as csrf-a "$base/inverselink.php?action=update&linkto=person&linktoid=I2&mediaid=M1"
if [ "$(pending_i2)" = 0 ]; then result ok "a member who is no editor links no media to a person, and an address links none for an editor"
else result other "a member who is no editor links no media to a person, and an address links none for an editor"; fi

as approved "$base/clippings.php?action=add1&id=I1&type=indi&others=none"
as approved "$base/clippings.php?action=download&privatize_export=admin&filetype=gedcom"
if grep -a -q "^0 @I1@ INDI" "$work/body" && grep -a -q "created dummy user -> #ExPoRt# <- with level visitor" "$work"/site/app/index/pgv-*.log && ! grep -a -q "with level admin" "$work"/site/app/index/pgv-*.log && no_errors; then
  result ok "a member who asks for an export with the administrator's rights is given a visitor's"
else result other "a member who asks for an export with the administrator's rights is given a visitor's"; fi

# The sign-in pages act only on a form. From an address, "sign in" had no name and no password, but it signed
# out whoever was signed in and was counted as a failed attempt; "send me a link" mailed one to any user.
failures_before=$(php "$here/failed-sign-ins.php" "$db" "")
as csrf-a "$base/login.php?action=login"
if signed_in "$work/csrf-a" && [ "$(php "$here/failed-sign-ins.php" "$db" "")" = "$failures_before" ]; then result ok "an address that asks to sign in signs nobody out and counts no failed attempt"
else result other "an address that asks to sign in signs nobody out and counts no failed attempt"; fi
links_before=$(kept reset-links)
as visitor "$base/login_register.php?action=requestpw&user_name=member"
if [ "$(kept reset-links)" = "$links_before" ]; then result ok "an address that asks for a password link has none made"
else result other "an address that asks for a password link has none made"; fi

# A tree's administrator imports, empties and deletes a tree, saves its settings, writes its file and bans
# addresses with forms. PhpGedView took every one of those from an address as readily.
people_before=$(kept people)
tree_file="$work/site/app/index/sample.ged"
file_before=$(cksum < "$tree_file")
as admin "$base/uploadgedcom.php?check=cancel_upload&exists=1&GEDFILENAME=sample.ged&action=add_new_form"
as admin "$base/uploadgedcom.php?startimport=true&ged=sample.ged&GEDFILENAME=sample.ged"
as admin "$base/uploadgedcom.php?check=add_new&GEDFILENAME=sample.ged&override=yes"
as admin "$base/uploadgedcom.php?cleanup_needed=cleanup_needed&continue=Continue&GEDFILENAME=sample.ged"
if [ "$(kept trees)" = 1 ] && [ "$people_before" -gt 0 ] && [ "$(kept people)" = "$people_before" ] && [ "$(cksum < "$tree_file")" = "$file_before" ] && no_errors; then
  result ok "an address neither deletes a tree, nor imports it again, nor writes over its file"
else result other "an address neither deletes a tree, nor imports it again, nor writes over its file"; fi
expect admin "individual.php?pid=I1" has "March 1890"
title_before=$(kept tree-title)
as admin "$base/editconfig_gedcom.php?action=update&ged=sample.ged&gedcom_title=Planted"
as admin "$base/editconfig_gedcom.php?action=update&source=add_new_form&ged=planted.ged&GEDFILENAME=planted.ged"
if [ "$(kept tree-title)" = "$title_before" ] && [ "$(kept trees)" = 1 ] && [ ! -e "$work/site/app/index/planted.ged" ]; then result ok "nor does one change a tree's title or make a tree"
else result other "nor does one change a tree's title or make a tree"; fi
as admin "$base/export_gedcom.php?export=sample.ged"
written_by_address=$(grep -a -c "bytes, " "$work/body")
as admin --data-urlencode "csrf=$(token "$work/admin")" --data "action=export" "$base/export_gedcom.php?export=sample.ged"
if [ "$written_by_address" = 0 ] && grep -a -q "bytes, " "$work/body" && grep -q "^0 @I1@ INDI" "$tree_file" && no_errors; then result ok "a tree's file is written from the database by a form, not by an address"
else result other "a tree's file is written from the database by a form, not by an address"; fi
as admin "$base/editgedcoms.php"
if grep -a -q "post_action_window('export_gedcom.php?export=sample.ged', 'export'" "$work/body"; then result ok "and the list of trees sends that form"
else result other "and the list of trees sends that form"; fi
addresses_before=$(kept addresses)
as admin "$base/manageservers.php?action=addBanned&address=10.9.8.7&comment=Planted"
banned_by_address=$(kept addresses)
as admin --data-urlencode "csrf=$(token "$work/admin")" --data "action=addBanned&address=10.9.8.7&comment=Tried" "$base/manageservers.php"
banned_by_form=$(kept addresses)
as admin --data-urlencode "csrf=$(token "$work/admin")" --data "action=deleteBanned&address=10.9.8.7" "$base/manageservers.php"
if [ "$banned_by_address" = "$addresses_before" ] && [ "$banned_by_form" = "$((addresses_before + 1))" ] && [ "$(kept addresses)" = "$addresses_before" ]; then
  result ok "an address is banned, and a ban lifted, by a form and not by an address"
else result other "an address is banned, and a ban lifted, by a form and not by an address"; fi
# A comment too long for its column is refused with a message, and the address is not banned (decision 180).
as admin --data-urlencode "csrf=$(token "$work/admin")" --data "action=addBanned&address=10.9.8.7" --data-urlencode "comment=$(printf '%0.sc' $(seq 256))" "$base/manageservers.php"
if grep -a -q "Nothing was saved. The comment is 256 characters long; it may be at most 255." "$work/body" && [ "$(kept addresses)" = "$addresses_before" ] && no_errors; then
  result ok "a ban's comment longer than 255 is refused with a message"
else result other "a ban's comment longer than 255 is refused with a message"; fi

# The editing pages save only what a form sent. The quick update form and the media form took their action
# from an address; a message was sent on one; search and replace asked only a form's field who was asking.
pending_all() { php "$here/pending-changes.php" "$db"; }
pending_before=$(pending_all)
media_before=$(kept media)
as csrf-a "$base/edit_quickupdate.php?action=update&pid=I7&TAGS[]=&GIVN=Planted&SURN=Planted"
as csrf-a "$base/addmedia.php?action=delete&pid=M1"
as csrf-a "$base/addmedia.php?action=newentry&tag[]=FILE&text[]=planted.jpg&glevels[]=1&islink[]=0&linktoid=I7"
if [ "$(pending_all)" = "$pending_before" ] && [ "$(kept media)" = "$media_before" ]; then result ok "an address saves nothing on the quick update form and makes or deletes no media object"
else result other "an address saves nothing on the quick update form and makes or deletes no media object"; fi
expect csrf-a "individual.php?pid=I7" lacks "Planted"
as approved "$base/message.php?to=admin"
as approved -e "$base/message.php?to=admin" "$base/message.php?action=send&to=admin&method=messaging2&subject=Planted+by+address&body=Text"
if [ "$(php "$here/messages.php" "$db" "Planted by address")" = 0 ]; then result ok "an address sends no message"
else result other "an address sends no message"; fi
as approved --data-urlencode "csrf=$(token "$work/approved")" --data "isPostBack=true&query=Peterson&replace=Planted&replaceNames=checked&replaceAll=checked" "$base/search.php?action=replace"
if [ "$(pending_all)" = "$pending_before" ] && no_errors; then result ok "search and replace does nothing for a member who may not accept changes, wherever its name is put"
else result other "search and replace does nothing for a member who may not accept changes, wherever its name is put"; fi
expect csrf-a "individual.php?pid=I7" has "Peterson"
as csrf-a "$base/edit_interface.php?action=mod_edit_fact&mod=../media"
if ! grep -a -q "Media Manager\|Fatal error" "$work/body" && no_errors; then result ok "the editing window runs no other page for a module's name"
else result other "the editing window runs no other page for a module's name"; fi

# A date the index of dates cannot hold, typed as one number, is saved in the record and left out of the index.
# It stopped the save halfway: the person's own row was already deleted and was not written again, so their
# page said the record could not be found. A save is all or nothing now, and this one goes through.
people_before=$(kept people)
as csrf-a --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=updateraw&pid=I4" --data-urlencode "newgedrec=0 @I4@ INDI
1 NAME Toivo /Maki/
1 SEX M
1 BIRT
2 DATE 2 DEC 1918
2 PLAC Calumet, Houghton, Michigan, USA
1 DEAT
2 DATE 14 JUN 1944
2 PLAC France
1 RESI
2 DATE 19180612
1 FAMC @F1@" "$base/edit_interface.php"
as csrf-a --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=accept&cid=I4_sample.ged" "$base/edit_changes.php"
as csrf-a "$base/individual.php?pid=I4&ged=sample.ged"
if grep -a -q "Toivo" "$work/body" && grep -a -q "19180612" "$work/body" && [ "$(kept people)" = "$people_before" ] && [ "$(kept dates-too-large)" = 0 ] \
  && [ "$(php "$here/pending-changes.php" "$db" I4)" = 0 ] && no_errors; then
  result ok "a date too large for the index of dates is saved, and the person is still there"
else result other "a date too large for the index of dates is saved, and the person is still there"; fi

# Text longer than a column of the index: a name of 300 letters outside ASCII and one with eighty given names, a
# place part of 151 letters, a fact of one's own whose tag is longer than 15 with a date, a picture's title of 300
# and an extension of ten. MariaDB in strict mode refused each and the save ended in a PHP error; SQLite kept
# them all. The record keeps the text as typed; the index keeps what fits (decision 177).
long() { printf "%0.s$2" $(seq "$1"); }
i4_record=$(php "$here/kept.php" "$db" record I4)
long_name="Ö$(long 299 ö)"
as csrf-a --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=updateraw&pid=I4" --data-urlencode "newgedrec=0 @I4@ INDI
1 NAME $long_name /Maki/
1 NAME $(for i in $(seq 80); do printf 'Gus%s ' "$(long $((i % 7 + 1)) x)"; done)/Maki/
1 SEX M
1 BIRT
2 DATE 2 DEC 1918
2 PLAC Q$(long 150 a), Michigan
1 _ABCDEFGHIJKLMNOP yes
2 DATE 1 JAN 1900
1 OBJE
2 FILE picture.abcdefghij
2 TITL T$(long 299 t)
1 FAMC @F1@" "$base/edit_interface.php"
as csrf-a --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=accept&cid=I4_sample.ged" "$base/edit_changes.php"
no_errors; accepted=$?
as csrf-a "$base/individual.php?pid=I4&ged=sample.ged"
if [ "$accepted" = 0 ] && grep -a -q "$long_name" "$work/body" && [ "$(kept names I4)" = 2 ] && [ "$(kept person I4)" = 1 ] \
  && [ "$(php "$here/kept.php" "$db" record I4 | grep -c "_ABCDEFGHIJKLMNOP")" = 1 ] && [ "$(kept people)" = "$people_before" ] && no_errors; then
  result ok "a name, a place, a tag and a title longer than their index columns are saved as typed, and the person is indexed"
else result other "a name, a place, a tag and a title longer than their index columns are saved as typed, and the person is indexed (names: $(kept names I4))"; fi
as csrf-a "$base/indilist.php?surname=MAKI&ged=sample.ged"
if grep -a -q "pid=I4" "$work/body" && no_errors; then result ok "and the list of people by surname, which reads the index of names, has the person"
else result other "and the list of people by surname, which reads the index of names, has the person"; fi
# What names the record itself or a thing of its own cannot be cut: a cut ID is another record, a cut file name
# another file. Too long for its column, it is refused on the form, which says what and how long it may be, and
# nothing is saved (decision 178).
refused_long() {
  as csrf-a --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=updateraw&pid=I4" --data-urlencode "newgedrec=$2" "$base/edit_interface.php"
  if grep -a -q "Nothing was saved. $3" "$work/body" && [ "$(php "$here/pending-changes.php" "$db" I4)" = 0 ] && no_errors; then result ok "$1 is refused with a message, and nothing is saved"
  else result other "$1 is refused with a message, and nothing is saved"; fi
}
refused_long "a record's ID longer than 20" "0 @I4$(long 19 9)@ INDI
1 NAME Toivo /Maki/" "The record&#039;s ID is 21 characters long; it may be at most 20."
refused_long "a kind of record longer than 15" "0 @I4@ _ABCDEFGHIJKLMNO
1 NAME Toivo /Maki/" "The kind of record (&quot;_ABCDEFGHIJKLMNO&quot;) is 16 characters long; it may be at most 15."
refused_long "a picture's file name longer than 255" "0 @I4@ INDI
1 NAME Toivo /Maki/
1 OBJE
2 FILE $(long 252 f).jpg" "A file name is 256 characters long; it may be at most 255."
refused_long "a picture's file name longer than 255, written over two lines" "0 @I4@ INDI
1 NAME Toivo /Maki/
1 OBJE
2 FILE $(long 200 f)
3 CONC $(long 52 f).jpg" "A file name is 256 characters long; it may be at most 255."
# The same for the other forms: what is a thing of its own (a news item's title, a favourite's address, a user's
# name or e-mail address, a tree's title) is refused with a message when too long for its column, and nothing is
# saved. On MariaDB each ended in a PHP error (decision 179).
refused_form() {
  if grep -a -q "Nothing was saved. $2" "$work/body" && no_errors; then result ok "$1 is refused with a message"
  else result other "$1 is refused with a message"; fi
}
news_count=$(kept news)
as csrf-a --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=save&username=sample.ged&text=x" --data-urlencode "title=$(long 256 n)" "$base/editnews.php"
refused_form "a news title longer than 255" "The title is 256 characters long; it may be at most 255."
if [ "$(kept news)" != "$news_count" ]; then result other "and the news item is not saved"; fi
as csrf-a --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=addfav&favtitle=Far" --data-urlencode "url=http://example.org/$(long 237 u)" "$base/index.php?ctype=user"
refused_form "a favourite's address longer than 255" "The address is 256 characters long; it may be at most 255."
as csrf-a --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=createuser&pass1=a-long-password-1&pass2=a-long-password-1&emailaddress=new@example.org&user_language=english&firstname=New&lastname=User" --data-urlencode "username=$(long 33 u)" "$base/useradmin.php"
refused_form "a new user's name longer than 32" "The user name is 33 characters long; it may be at most 32."
as csrf-a --data-urlencode "csrf=$(token "$work/csrf-a")" --data "form_action=update&form_username=admin&form_lastname=Admin&form_email=admin@example.org" --data-urlencode "form_firstname=$(long 256 f)" "$base/edituser.php"
refused_form "one's own first name longer than 255" "The first name is 256 characters long; it may be at most 255."
tree_title=$(kept tree-title)
as csrf-a --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=update&ged=sample.ged" --data-urlencode "gedcom_title=$(long 256 t)" "$base/editconfig_gedcom.php"
refused_form "a tree's title longer than 255" "The tree&#039;s title is 256 characters long; it may be at most 255."
if [ "$(kept tree-title)" != "$tree_title" ]; then result other "and the tree's title is not changed"; fi
# The person as they were, for the checks that follow.
as csrf-a --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=updateraw&pid=I4" --data-urlencode "newgedrec=$i4_record" "$base/edit_interface.php"
as csrf-a --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=accept&cid=I4_sample.ged" "$base/edit_changes.php"

# The editing forms as an editor fills them in. tests/edit-form.php loads a form, keeps every field it holds,
# in its order and as often as it holds it, changes the ones named and sends it all back, as a browser does: a
# helper that sent only the fields it knows would send another record than a browser. Each person added is
# accepted, then found again on the pages and in the database: one more person, linked both ways, with the
# date and the name as typed (roadmap step 5).
# edit_form <address of the form> [<field>=<value> ...]: the answer is in $work/body.
edit_form() { php "$here/edit-form.php" "$base" "test-admin-password" "$@" > "$work/body"; }
accept_all() { as csrf-a --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=acceptall&ged=sample.ged" "$base/edit_changes.php"; }
# added <what> <given names> <expected people> <expected families>: after accept_all, the person with those
# given names is there and indexed, and the counts are as expected. Sets $added to the person's ID.
added() {
  added=$(kept named "$2")
  if [ -n "$added" ] && [ "$(kept person "$added")" = 1 ] && [ "$(kept people)" = "$3" ] && [ "$(kept families)" = "$4" ] \
    && [ "$(kept dates "$added")" -ge 1 ]; then result ok "$1: saved, accepted, and indexed with a date"
  else result other "$1: saved, accepted, and indexed with a date (ID '$added', people $(kept people), families $(kept families))"; fi
}
# linked <what> <person> <tag in the person's record> <family> <tag in the family's record>: both records name
# each other.
linked() {
  if grep -q "^1 $3 @$4@" <<<"$(kept record "$2")" && grep -q "^1 $5 @$2@" <<<"$(kept family "$4")"; then result ok "$1"
  else result other "$1 ($2 $3 $4, $4 $5 $2)"; fi
}
# shown <what> <page> <text>: the page shows the text, with no PHP message.
shown() {
  as csrf-a "$base/$2"
  if grep -a -q -- "$3" "$work/body" && no_errors; then result ok "$1"; else result other "$1"; fi
}
people=$(kept people); families=$(kept families)
# A child of a family, with a name that is not plain ASCII, an exact date and a place in four parts.
edit_form "edit_interface.php?action=addchild&gender=&famid=F1" GIVN="Väinö" SURN="Mäki" NAME="Väinö /Mäki/" SEX=M \
  BIRT_DATE="4 JUL 1921" BIRT_PLAC="Calumet, Houghton, Michigan, USA"
accept_all
added "a child added to a family" "Väinö" $((people + 1)) "$families"
vaino=$added
linked "the child is the family's, both ways" "$added" FAMC F1 CHIL
shown "the family's page has the child" "family.php?famid=F1&ged=sample.ged" "pid=$added"
shown "the child's page has the name and the exact date" "individual.php?pid=$added&ged=sample.ged" "4 July 1921"
shown "the list of people by surname has the child under the name typed" "indilist.php?surname=M%C3%84KI&ged=sample.ged" "pid=$added"
shown "the place of four parts is listed under its country" "placelist.php?action=find&level=4&parent%5B0%5D=USA&parent%5B1%5D=Michigan&parent%5B2%5D=Houghton&parent%5B3%5D=Calumet&ged=sample.ged" "pid=$added"
# A wife for a man, in a new family, with an apostrophe in her name and a date that is about a year.
edit_form "edit_interface.php?action=addspouse&pid=I4&famtag=WIFE&famid=new" GIVN="Maire" SURN="O'Neill" NAME="Maire /O'Neill/" SEX=F \
  BIRT_DATE="ABT 1920"
accept_all
added "a wife added in a new family" "Maire" $((people + 2)) $((families + 1))
new_family=$(kept family-of "$added")
linked "the wife is the new family's, both ways" "$added" FAMS "$new_family" WIFE
linked "and so is the husband" I4 FAMS "$new_family" HUSB
shown "the new family's page has the wife" "family.php?famid=$new_family&ged=sample.ged" "pid=$added"
shown "and the husband" "family.php?famid=$new_family&ged=sample.ged" "pid=I4"
shown "the wife's page has the name with its apostrophe and the date about a year" "individual.php?pid=$added&ged=sample.ged" "about 1920"
shown "the list of people by surname has her under the name with its apostrophe" "indilist.php?surname=O%27NEILL&ged=sample.ged" "pid=$added"
# A father for a child whose family has only a mother, born between two years.
edit_form "edit_interface.php?action=addnewparent&pid=I10&famtag=HUSB&famid=F4" GIVN="Pekka" SURN="Peterson" NAME="Pekka /Peterson/" SEX=M \
  BIRT_DATE="BET 1940 AND 1950"
accept_all
added "a father added to a family with a mother" "Pekka" $((people + 3)) $((families + 1))
linked "the father is the family's, both ways" "$added" FAMS F4 HUSB
shown "the father's page has the date between two years" "individual.php?pid=$added&ged=sample.ged" "between 1940 and 1950"
shown "the child's page names the father" "individual.php?pid=I10&ged=sample.ged" "pid=$added"
# A child of a woman with no one as the other parent, in a new family, born in a year alone.
edit_form "edit_interface.php?action=addopfchild&pid=I9&gender=F" GIVN="Kerttu" SURN="Peterson" NAME="Kerttu /Peterson/" SEX=F \
  BIRT_DATE="1999"
accept_all
added "a child added with no other parent" "Kerttu" $((people + 4)) $((families + 2))
child=$added; new_family=$(kept family-of I9)
linked "the child is the new family's, both ways" "$child" FAMC "$new_family" CHIL
linked "and the mother is its wife" I9 FAMS "$new_family" WIFE
shown "the child's page has the year alone" "individual.php?pid=$child&ged=sample.ged" "1999"
# A wife who is already in the tree, linked to a man in a new family with a date before a year.
edit_form "edit_interface.php?action=linkspouse&pid=I8&famtag=WIFE&famid=new" spid=I16 MARR_DATE="BEF 2001" \
  MARR_PLAC="Marquette, Marquette, Michigan, USA"
accept_all
new_family=$(kept family-of I16)
if [ -n "$new_family" ] && [ "$(kept people)" = $((people + 4)) ] && [ "$(kept families)" = $((families + 3)) ] \
  && grep -q "^2 DATE BEF 2001" <<<"$(kept family "$new_family")"; then result ok "a wife already in the tree linked in a new family, with the marriage's date"
else result other "a wife already in the tree linked in a new family, with the marriage's date (family '$new_family', families $(kept families))"; fi
linked "the wife is the new family's, both ways" I16 FAMS "$new_family" WIFE
linked "and so is the husband" I8 FAMS "$new_family" HUSB
shown "the new family's page has the marriage" "family.php?famid=$new_family&ged=sample.ged" 'before <a href="calendar.php?cal=@%23DGREGORIAN@&amp;year=2001&amp;month=&amp;'
# A person already in the tree linked as a foster child of a family.
edit_form "edit_interface.php?action=addfamlink&pid=I14&famtag=CHIL" famid=F3 pedigree=foster
accept_all
if [ "$(kept families)" = $((families + 3)) ] && grep -A1 "^1 FAMC @F3@" <<<"$(kept record I14)" | grep -q "^2 PEDI foster"; then
  result ok "a person linked to a family as a foster child"
else result other "a person linked to a family as a foster child"; fi
linked "the foster child is the family's, both ways" I14 FAMC F3 CHIL
shown "the family's page has the foster child" "family.php?famid=F3&ged=sample.ged" "pid=I14"
# A fact added, with a date and a place; then the birth's date changed on the form that edits a fact. The form
# sends the fact as parallel lists, text[] in step with tag[]: the n-th text goes with the n-th tag.
edit_form "edit_interface.php?action=add&pid=$vaino&fact=OCCU" "text[]#1=Miner" "text[]#3=FROM 1940 TO 1950" \
  "text[]#4=Calumet, Houghton, Michigan, USA"
accept_all
if grep -A2 "^1 OCCU Miner" <<<"$(kept record "$vaino")" | tr '\n' '|' | grep -q "^1 OCCU Miner|2 DATE FROM 1940 TO 1950|2 PLAC Calumet, Houghton, Michigan, USA|"; then
  result ok "a fact added with a date and a place is saved as typed"
else result other "a fact added with a date and a place is saved as typed"; fi
shown "and the person's page has it" "individual.php?pid=$vaino&ged=sample.ged" "Miner"
birth_line=$(($(kept record "$vaino" | grep -n "^1 BIRT" | cut -d: -f1) - 1))
edit_form "edit_interface.php?action=edit&pid=$vaino&linenum=$birth_line" "text[]#2=5 JUL 1921"
accept_all
if [ "$(kept record "$vaino" | grep -c "^1 BIRT")" = 1 ] \
  && grep -A2 "^1 BIRT" <<<"$(kept record "$vaino")" | tr '\n' '|' | grep -q "^1 BIRT|2 DATE 5 JUL 1921|2 PLAC Calumet, Houghton, Michigan, USA|"; then
  result ok "a birth's date changed on the form is saved, with its place kept and no second birth"
else result other "a birth's date changed on the form is saved, with its place kept and no second birth"; fi
shown "and the person's page has the new date" "individual.php?pid=$vaino&ged=sample.ged" "5 July 1921"
# A date the program does not read is kept as typed, and the page that follows says so, with two that it reads.
# One it reads is saved with nothing said (decision 189).
edit_form "edit_interface.php?action=add&pid=$vaino&fact=EDUC" "text[]#1=Lake School" "text[]#3=20250612"
if grep -q "The date &quot;20250612&quot; was saved as typed, but it was not understood. Dates are understood when written like &quot;12 JUN 2025&quot; or &quot;ABT 1890&quot;." "$work/body"; then
  result ok "a date the program does not read is named on the page after the save, with two it reads"
else result other "a date the program does not read is named on the page after the save, with two it reads"; fi
accept_all
if grep -A1 "^1 EDUC Lake School" <<<"$(kept record "$vaino")" | tr '\n' '|' | grep -q "^1 EDUC Lake School|2 DATE 20250612|"; then
  result ok "and it is kept as typed"
else result other "and it is kept as typed"; fi
edit_form "edit_interface.php?action=add&pid=$vaino&fact=GRAD" "text[]#2=Lake School" "text[]#4=12 JUN 2025"
if grep -q "Update successful" "$work/body" && ! grep -q "not understood" "$work/body"; then
  result ok "a date the program reads is saved with nothing said about it"
else result other "a date the program reads is saved with nothing said about it"; fi
accept_all
if grep -A2 "^1 GRAD" <<<"$(kept record "$vaino")" | tr '\n' '|' | grep -q "^1 GRAD|2 TYPE Lake School|2 DATE 12 JUN 2025|"; then
  result ok "and it is kept"
else result other "and it is kept"; fi
# A second name added, then the first one changed. Both are indexed: the list by surname finds the person
# under each.
names=$(kept names "$vaino")
edit_form "edit_interface.php?action=addname&pid=$vaino" GIVN="Väinö" SURN="Koski" NAME="Väinö /Koski/"
accept_all
if [ "$(kept names "$vaino")" = $((names + 1)) ] && [ "$(kept record "$vaino" | grep -c "^1 NAME")" = 2 ]; then result ok "a second name added is saved and indexed"
else result other "a second name added is saved and indexed (names: $(kept names "$vaino"))"; fi
shown "the list by surname has the person under the second name" "indilist.php?surname=KOSKI&ged=sample.ged" "pid=$vaino"
name_line=$(($(kept record "$vaino" | grep -n "^1 NAME" | head -n 1 | cut -d: -f1) - 1))
edit_form "edit_interface.php?action=editname&pid=$vaino&linenum=$name_line" GIVN="Väinö Juhani" SURN="Mäki" NAME="Väinö Juhani /Mäki/"
accept_all
# Read once, and said on failure: this failed once with three runs of the test at the same time.
now_names=$(kept names "$vaino"); now_record=$(kept record "$vaino"); now_named=$(kept named "Väinö Juhani")
if [ "$now_names" = $((names + 1)) ] && grep -q "^1 NAME Väinö Juhani /Mäki/" <<<"$now_record" \
  && grep -q "^1 NAME Väinö /Koski/" <<<"$now_record" && [ "$now_named" = "$vaino" ]; then
  result ok "a name changed on the form is saved and indexed, and the other name is kept"
else result other "a name changed on the form is saved and indexed, and the other name is kept (names: $now_names, indexed as '$now_named', record names: $(grep "^1 NAME" <<<"$now_record" | tr '\n' '|'), pending: $(php "$here/pending-changes.php" "$db"))"; fi
# A source, a shared note and a repository, each on the form that makes a new one. Each is one more of its kind,
# with its text as typed, on its own page and, for the source, on the list of sources.
sources=$(kept sources)
edit_form "edit_interface.php?action=addnewsource&pid=newsour" TITL="Kirkonkirjat, Kivikylä" ABBR="Kirkonkirjat" AUTH="Pyhän Annan seurakunta" \
  PUBL="Kivikylä 1900–1950" CALN="KK 12"
accept_all
source=$(kept source-titled "Kirkonkirjat, Kivikylä")
# Nothing is chosen in the form's list of events recorded, so a browser sends none (and so must the helper).
if [ -n "$source" ] && [ "$(kept sources)" = $((sources + 1)) ] && ! grep -q "EVEN" <<<"$(kept source "$source")"; then
  result ok "a new source is saved and indexed under its title"
else result other "a new source is saved and indexed under its title (ID '$source', sources $(kept sources))"; fi
shown "the source's page has its author" "source.php?sid=$source&ged=sample.ged" "Pyhän Annan seurakunta"
shown "the list of sources has it" "sourcelist.php?ged=sample.ged" "sid=$source"
notes=$(kept others NOTE)
edit_form "edit_interface.php?action=addnewnote&noteid=newnote" NOTE="Tieto on kirjattu O'Brienin muistiin.
Toinen rivi."
accept_all
note=$(kept other-with "O'Brienin muistiin")
if [ -n "$note" ] && [ "$(kept others NOTE)" = $((notes + 1)) ] && grep -q "Toinen rivi." <<<"$(kept other "$note")"; then
  result ok "a new shared note is saved with both its lines"
else result other "a new shared note is saved with both its lines (ID '$note', notes $(kept others NOTE))"; fi
shown "the note's page has its text" "note.php?nid=$note&ged=sample.ged" "Toinen rivi."
repositories=$(kept others REPO)
edit_form "edit_interface.php?action=addnewrepository&pid=newrepo" NAME="Kivikylän maakunta-arkisto" ADDR="Arkistotie 1, Kivikylä" \
  EMAIL="arkisto@example.org"
accept_all
repository=$(kept other-with "Kivikylän maakunta-arkisto")
if [ -n "$repository" ] && [ "$(kept others REPO)" = $((repositories + 1)) ] && grep -q "arkisto@example.org" <<<"$(kept other "$repository")"; then
  result ok "a new repository is saved with its address"
else result other "a new repository is saved with its address (ID '$repository', repositories $(kept others REPO))"; fi
shown "the repository's page has its name" "repo.php?rid=$repository&ged=sample.ged" "Kivikylän maakunta-arkisto"
# The children of a family, and the families of a person, put in another order. The form numbers each one; the
# record lists them in the order of the numbers, with nothing lost.
children=$(kept family F1 | grep "^1 CHIL" | tr '\n' '|')
edit_form "edit_interface.php?action=reorder_children&pid=F1" "order[I4]=0" "order[$vaino]=1" "order[I3]=2"
accept_all
if [ "$(kept family F1 | grep "^1 CHIL" | tr '\n' '|')" = "1 CHIL @I4@|1 CHIL @$vaino@|1 CHIL @I3@|" ]; then result ok "the children of a family put in another order"
else result other "the children of a family put in another order (before: $children after: $(kept family F1 | grep "^1 CHIL" | tr '\n' '|'))"; fi
shown "and the family's page still has all three" "family.php?famid=F1&ged=sample.ged" "pid=$vaino"
edit_form "edit_interface.php?action=reorder_fams&pid=I12" "order[F6]=0" "order[F5]=1"
accept_all
if [ "$(kept record I12 | grep "^1 FAMS" | tr '\n' '|')" = "1 FAMS @F6@|1 FAMS @F5@|" ]; then result ok "the families of a person put in another order"
else result other "the families of a person put in another order ($(kept record I12 | grep "^1 FAMS" | tr '\n' '|'))"; fi
# A picture added on the media form, linked to a person. The form is sent as multipart/form-data with the file;
# its script would set the file's format from the file's name, so that is set here as it would be.
media=$(kept media)
php "$here/picture.php" make "$work/kesa.png" 40 30
edit_form "addmedia.php?action=showmediaform&linktoid=$vaino&level=1" "file:mediafile=$work/kesa.png" "text[]#2=png" "text[]#4=Kesä mökillä"
accept_all
picture=$(kept media-titled "Kesä mökillä")
if [ -n "$picture" ] && [ "$(kept media)" = $((media + 1)) ] && cmp -s "$work/kesa.png" "$stored/kesa.png" \
  && grep -q "^1 OBJE @$picture@" <<<"$(kept record "$vaino")"; then result ok "a picture added on the media form is saved, stored as sent, and linked to the person"
else result other "a picture added on the media form is saved, stored as sent, and linked to the person (ID '$picture', media $(kept media))"; fi
shown "the picture's page has its title" "mediaviewer.php?mid=$picture&ged=sample.ged" "Kesä mökillä"
shown "and the person's page shows the picture" "individual.php?pid=$vaino&ged=sample.ged" "kesa.png"
# A second picture, then the first dragged before it on the page that reorders a person's pictures. The page
# lists the newest first; what it sends is the order of the list, which the record keeps.
php "$here/picture.php" make "$work/talvi.png" 30 20
edit_form "addmedia.php?action=showmediaform&linktoid=$vaino&level=1" "file:mediafile=$work/talvi.png" "text[]#2=png" "text[]#4=Talvi"
accept_all
second=$(kept media-titled "Talvi")
edit_form "edit_interface.php?action=reorder_media&pid=$vaino" "move:order1[$picture]=order1[$second]" "order1[$picture]=0" "order1[$second]=1"
accept_all
if [ -n "$second" ] && [ "$(kept record "$vaino" | grep "^1 _PGV_OBJS" | tr '\n' '|')" = "1 _PGV_OBJS @$picture@|1 _PGV_OBJS @$second@|" ]; then
  result ok "a person's pictures put in another order"
else result other "a person's pictures put in another order ($(kept record "$vaino" | grep "^1 _PGV_OBJS" | tr '\n' '|'))"; fi
# Deleting, as the pages send it (a form sent by POST from the page, after a question): a fact, then each of
# the records made above. Once accepted, each is gone, one fewer of its kind, and nothing points at it.
# delete_record <action> <address's query>
delete_record() { as csrf-a --data-urlencode "csrf=$(token "$work/csrf-a")" --data "action=$1" "$base/edit_interface.php?$2"; }
# gone <what> <ID> <count before> <count after>
gone() {
  if [ "$3" = "$4" ] && [ "$(kept links-to "$2")" = 0 ] && no_errors; then result ok "$1"
  else result other "$1 (count $4, expected $3; links to it: $(kept links-to "$2"))"; fi
}
occu_line=$(($(kept record "$vaino" | grep -n "^1 OCCU" | cut -d: -f1) - 1))
delete_record delete "pid=$vaino&linenum=$occu_line"
accept_all
if ! kept record "$vaino" | grep -q "OCCU\|FROM 1940" && kept record "$vaino" | grep -q "^1 BIRT"; then result ok "a fact deleted goes with its date and place, and the other facts stay"
else result other "a fact deleted goes with its date and place, and the other facts stay"; fi
delete_record deletenote "pid=$note"; accept_all
gone "a shared note deleted" "$note" "$notes" "$(kept others NOTE)"
delete_record deleterepo "pid=$repository"; accept_all
gone "a repository deleted" "$repository" "$repositories" "$(kept others REPO)"
delete_record deletesource "pid=$source"; accept_all
gone "a source deleted" "$source" "$sources" "$(kept sources)"
families_now=$(kept families); linked_family=$(kept family-of I16)
delete_record deletefamily "famid=$linked_family"; accept_all
gone "a family deleted" "$linked_family" $((families_now - 1)) "$(kept families)"
if ! kept record I8 | grep -q "@$linked_family@" && ! kept record I16 | grep -q "@$linked_family@"; then result ok "and neither spouse names it any more"
else result other "and neither spouse names it any more"; fi
people_now=$(kept people)
delete_record deleteperson "pid=$child"; accept_all
gone "a person deleted" "$child" $((people_now - 1)) "$(kept people)"
shown "and the mother's page no longer names the child" "individual.php?pid=I9&ged=sample.ged" "Peterson"
if ! grep -a -q "pid=$child\b" "$work/body"; then result ok "nor links to the child"; else result other "nor links to the child"; fi

# bin/yooper check-tree: after every form above, the tree's tables fit together. A person's row taken away by
# hand, as decision 173 did, is reported where the families still name them, with IDs only, and the command
# ends with status 1; with the row back, nothing is found (roadmap step 6).
if out=$(yooper check-tree 2>&1) && [ "$out" = "Tree 1: nothing found." ]; then result ok "check-tree finds nothing in a tree after every editing form"
else result other "check-tree finds nothing in a tree after every editing form ($(head -c 600 <<<"$out"))"; fi
php "$here/sql.php" "$db" "CREATE TABLE smoke_kept_row AS SELECT * FROM pgv_individuals WHERE i_id = ?" I13
php "$here/sql.php" "$db" "DELETE FROM pgv_individuals WHERE i_id = ?" I13
out=$(yooper check-tree 1 2>&1); status=$?
if [ "$status" = 1 ] && grep -q "^A family whose husband has no row: 1$" <<<"$out" && grep -q "^  tree 1 F6 -> I13$" <<<"$out" \
  && grep -q "^A name whose record has no row: 1$" <<<"$out" && ! grep -q "sample\|Niemi" <<<"$out"; then
  result ok "check-tree reports a person with no row where they are still named, with IDs only, and ends with status 1"
else result other "check-tree reports a person with no row where they are still named, with IDs only, and ends with status 1 (status $status: $(head -c 600 <<<"$out"))"; fi
php "$here/sql.php" "$db" "INSERT INTO pgv_individuals SELECT * FROM smoke_kept_row"
php "$here/sql.php" "$db" "DROP TABLE smoke_kept_row"
if out=$(yooper check-tree 1 2>&1) && [ "$out" = "Tree 1: nothing found." ]; then result ok "and with the row back, nothing"
else result other "and with the row back, nothing ($(head -c 300 <<<"$out"))"; fi

# bin/yooper reimport-record: the repair for what check-tree finds. A person's name and links are taken away
# by hand; without --apply the command says what it would write, by table and count and with no name, and
# changes nothing; with --apply the rows are back. Then every row of the person is taken away, and the rows
# are written again from the tree's own GEDCOM file (decision 253).
php "$here/sql.php" "$db" "DELETE FROM pgv_name WHERE n_id = ? AND n_file = 1" I13
php "$here/sql.php" "$db" "DELETE FROM pgv_link WHERE l_from = ? AND l_file = 1" I13
out=$(yooper reimport-record 1 I13 2>&1); status=$?
if [ "$status" = 0 ] && grep -q "^Tree 1, record I13 (INDI): nothing was changed" <<<"$out" && grep -q "^  name: 1 (was 0)$" <<<"$out" \
  && grep -q "^  link: [1-9][0-9]* (was 0)$" <<<"$out" && ! grep -q "sample\|Niemi" <<<"$out" \
  && [ "$(php "$here/sql.php" "$db" "SELECT COUNT(*) FROM pgv_name WHERE n_id = ? AND n_file = 1" I13)" = 0 ]; then
  result ok "reimport-record says what it would write, with counts only, and changes nothing"
else result other "reimport-record says what it would write, with counts only, and changes nothing (status $status: $(head -c 600 <<<"$out"))"; fi
out=$(yooper reimport-record 1 I13 --apply 2>&1); status=$?
if [ "$status" = 0 ] && grep -q "^Tree 1, record I13 (INDI): its rows were written again" <<<"$out" \
  && [ "$(php "$here/sql.php" "$db" "SELECT COUNT(*) FROM pgv_name WHERE n_id = ? AND n_file = 1" I13)" = 1 ] \
  && check=$(yooper check-tree 1 2>&1) && [ "$check" = "Tree 1: nothing found." ]; then
  result ok "with --apply the rows are back, and check-tree finds nothing"
else result other "with --apply the rows are back, and check-tree finds nothing (status $status: $(head -c 600 <<<"$out"))"; fi
reimport_text=$(php "$here/sql.php" "$db" "SELECT i_gedcom FROM pgv_individuals WHERE i_id = ? AND i_file = 1" I13)
printf '0 HEAD\n1 CHAR UTF-8\n%s\n0 TRLR\n' "$reimport_text" > "$work/reimport.ged"
for table_and_column in "individuals i_id i_file" "name n_id n_file" "link l_from l_file" "dates d_gid d_file" "placelinks pl_gid pl_file"; do
  read -r table id_column tree_column <<<"$table_and_column"
  php "$here/sql.php" "$db" "DELETE FROM pgv_$table WHERE $id_column = ? AND $tree_column = 1" I13
done
out=$(yooper reimport-record 1 I13 --apply 2>&1); status=$?
if [ "$status" = 1 ] && grep -q "^Tree 1 has no text for record I13" <<<"$out"; then result ok "a record the tree has lost needs a file to be written from"
else result other "a record the tree has lost needs a file to be written from (status $status: $(head -c 300 <<<"$out"))"; fi
out=$(yooper reimport-record 1 I13 "--from=$work/reimport.ged" --apply 2>&1); status=$?
if [ "$status" = 0 ] && [ "$(php "$here/sql.php" "$db" "SELECT i_gedcom FROM pgv_individuals WHERE i_id = ? AND i_file = 1" I13)" = "$reimport_text" ] \
  && check=$(yooper check-tree 1 2>&1) && [ "$check" = "Tree 1: nothing found." ]; then
  result ok "and from a file every row of the person is back, and check-tree finds nothing"
else result other "and from a file every row of the person is back, and check-tree finds nothing (status $status: $(head -c 600 <<<"$out"))"; fi
shown "and the person's page is there again" "individual.php?pid=I13&ged=sample.ged" "Niemi"

# A media object is written again like any other record: its title in the row and its name are spoiled by hand,
# and are back from its text. A picture written inside a record in a file is given a record of its own, as a
# save gives it one, and the person is then put back as they were (decision 255).
picture_title=$(php "$here/sql.php" "$db" "SELECT m_titl FROM pgv_media WHERE m_media = ? AND m_gedfile = 1" "$picture")
php "$here/sql.php" "$db" "UPDATE pgv_media SET m_titl = 'spoiled' WHERE m_media = ? AND m_gedfile = 1" "$picture"
php "$here/sql.php" "$db" "DELETE FROM pgv_name WHERE n_id = ? AND n_file = 1" "$picture"
shows_before=$(php "$here/sql.php" "$db" "SELECT COUNT(*) FROM pgv_media_mapping WHERE mm_media = ? AND mm_gedfile = 1" "$picture")
out=$(yooper reimport-record 1 "$picture" --apply 2>&1); status=$?
if [ "$status" = 0 ] && [ -n "$picture_title" ] && grep -q "^Tree 1, record $picture (OBJE): its rows were written again" <<<"$out" && grep -q "^  name: 1 (was 0)$" <<<"$out" \
  && [ "$(php "$here/sql.php" "$db" "SELECT m_titl FROM pgv_media WHERE m_media = ? AND m_gedfile = 1" "$picture")" = "$picture_title" ] \
  && [ "$shows_before" -gt 0 ] && [ "$(php "$here/sql.php" "$db" "SELECT COUNT(*) FROM pgv_media_mapping WHERE mm_media = ? AND mm_gedfile = 1" "$picture")" = "$shows_before" ] \
  && check=$(yooper check-tree 1 2>&1) && [ "$check" = "Tree 1: nothing found." ]; then
  result ok "reimport-record writes a media object's row and name again, and who shows it stays"
else result other "reimport-record writes a media object's row and name again, and who shows it stays (status $status: $(head -c 600 <<<"$out"))"; fi
printf '0 HEAD\n1 CHAR UTF-8\n%s\n1 OBJE\n2 FILE media/made-up-gate.jpg\n2 TITL A made-up gate\n0 TRLR\n' "$reimport_text" > "$work/reimport-picture.ged"
media_count=$(php "$here/sql.php" "$db" "SELECT COUNT(*) FROM pgv_media WHERE m_gedfile = 1")
out=$(yooper reimport-record 1 I13 "--from=$work/reimport-picture.ged" 2>&1); status=$?
dry_count=$(php "$here/sql.php" "$db" "SELECT COUNT(*) FROM pgv_media WHERE m_gedfile = 1")
out2=$(yooper reimport-record 1 I13 "--from=$work/reimport-picture.ged" --apply 2>&1); status2=$?
gate=$(php "$here/sql.php" "$db" "SELECT m_media FROM pgv_media WHERE m_titl = 'A made-up gate' AND m_gedfile = 1")
if [ "$status" = 0 ] && grep -q "media objects that would be made for pictures written inside it: 1$" <<<"$out" && [ "$dry_count" = "$media_count" ] \
  && [ "$status2" = 0 ] && grep -q "media objects made for pictures written inside it: 1$" <<<"$out2" && [ -n "$gate" ] \
  && php "$here/sql.php" "$db" "SELECT i_gedcom FROM pgv_individuals WHERE i_id = ? AND i_file = 1" I13 | grep -q "^1 OBJE @$gate@$" \
  && [ "$(php "$here/sql.php" "$db" "SELECT COUNT(*) FROM pgv_name WHERE n_id = ? AND n_file = 1" "$gate")" = 1 ] \
  && check=$(yooper check-tree 1 2>&1) && [ "$check" = "Tree 1: nothing found." ]; then
  result ok "a picture written inside a record in a file is given a record of its own, and only with --apply"
else result other "a picture written inside a record in a file is given a record of its own, and only with --apply (status $status, $status2: $(head -c 400 <<<"$out") $(head -c 400 <<<"$out2"))"; fi
yooper reimport-record 1 I13 "--from=$work/reimport.ged" --apply >/dev/null 2>&1

# Who may ask for a page is decided in front of every page, from one table (YooperGEDView\Http\Access). Someone
# who has not what a page needs is sent where that page always sent them: a member who is no editor here, and a
# visitor for the pages that need no more than a sign-in.
# sent <cookie file> <page>: the address the answer sends a browser to, without the site's own address.
sent() { local to; to=$(curl -s -g -m 120 -o /dev/null -w '%{redirect_url}' -A "$agent" -b "$work/$1" -c "$work/$1" "$base/$2"); printf '%s' "${to#"$base"/}"; }
while read -r who page to; do
  went=$(sent "$who" "$page")
  if [ "$went" = "$to" ]; then result ok "$who who asks for $page is sent to $to"
  else result other "$who who asks for $page is sent to $to: $went"; fi
done <<'SENT'
approved auditlog.php login.php?url=auditlog.php
approved changelog.php login.php?url=admin.php
approved checks.php login.php?url=checks.php
approved edit_changes.php login.php?url=edit_changes.php
approved edit_privacy.php editgedcoms.php
approved editconfig_gedcom.php editgedcoms.php
approved editgedcoms.php login.php?url=editgedcoms.php
approved gedcheck.php login.php?url=gedcheck.php
approved siteconfig.php login.php?url=siteconfig.php
approved uploadgedcom.php login.php?url=uploadgedcom.php
approved uploadmedia.php login.php?url=uploadmedia.php
visitor twofactor.php login.php?url=twofactor.php
visitor ical.php?action=today login.php?url=ical.php%3Faction%3Dtoday
visitor checks.php login.php?url=checks.php
SENT
if [ "$(sent approved twofactor.php)" = "" ] && [ "$(sent admin checks.php)" = "" ] && [ "$(sent visitor indilist.php)" = "" ]; then
  result ok "a member is let through to the two-step page, an administrator to the checks, a visitor to the list of people"
else result other "a member is let through to the two-step page, an administrator to the checks, a visitor to the list of people"; fi

# A tree's own administrator, who does not administer the site, reaches the tree's privacy settings. The page
# asked whether they administer the tree by its name where its number was wanted, and sent them away. The site
# gets the kinds of user it lacks here: an editor, one who may also accept, and the tree's administrator.
php "$here/access-users.php" "$db"
for user in editor accepter treeadmin; do
  echo "test-member-password" | yooper set-password "$user" > /dev/null
  sign_in "$work/$user" "$user" "test-member-password"
done
as treeadmin "$base/edit_privacy.php"
if [ "$(sent treeadmin edit_privacy.php)" = "" ] && grep -a -q 'name="v_SHOW_DEAD_PEOPLE"' "$work/body" && no_errors; then
  result ok "a tree's administrator who does not administer the site reaches the tree's privacy settings"
else result other "a tree's administrator who does not administer the site reaches the tree's privacy settings"; fi
if [ "$(sent accepter edit_privacy.php)" = "editgedcoms.php" ] && [ "$(sent editor edit_privacy.php)" = "editgedcoms.php" ]; then
  result ok "an editor and one who may accept are sent away from the tree's privacy settings"
else result other "an editor and one who may accept are sent away from the tree's privacy settings"; fi

# A tree's own administrator reads the tree's log files, and no others. The page looked the tree up the wrong
# way round, so only the site's administrators read any log. A name with a folder in it shows nobody anything:
# the check for break-in attempts in front of every page refuses it.
index="$work/site/app/index"
echo "2026-12-01 10:00:00 - 127.0.0.1 - Made-up line in the tree log" > "$index/ged-sample.ged202612.log"
# The search log has its own shape, which the page takes apart.
echo "Date / Time: 01.12.2026 10:00:00 - IP: 127.0.0.1 - User: member<br />Searchtype: Gedcom<br />Type: General<br />Query: Made-up line in the search log<br /><br />" > "$index/srch-sample.ged202612.log"
echo "2026-12-01 10:00:00 - 127.0.0.1 - Made-up line in the log of another tree" > "$index/ged-other.ged202612.log"
echo "2026-12-01 10:00:00 - 127.0.0.1 - Made-up line in the site log" > "$index/pgv-000000.log"
# shows <cookie file> <log file> <words>: whether the log page shows that user the words.
shows() { as "$1" "$base/printlog.php?logfile=$2"; grep -a -q "$3" "$work/body"; }
if shows treeadmin ged-sample.ged202612.log "line in the tree log" && shows treeadmin srch-sample.ged202612.log "line in the search log" && no_errors; then
  result ok "a tree's administrator reads the tree's log and its search log"
else result other "a tree's administrator reads the tree's log and its search log"; fi
if ! shows treeadmin pgv-000000.log "Made-up line" && ! shows treeadmin ged-other.ged202612.log "Made-up line"; then
  result ok "a tree's administrator reads neither the site's log nor the log of a tree that is not theirs"
else result other "a tree's administrator reads neither the site's log nor the log of a tree that is not theirs"; fi
if ! shows treeadmin "ged-sample.ged/../pgv-000000.log" "Made-up line" && ! shows admin "ged-sample.ged/../pgv-000000.log" "Made-up line" \
  && shows admin pgv-000000.log "line in the site log" && shows admin ged-sample.ged202612.log "line in the tree log"; then
  result ok "a log named with a folder is shown to nobody, and the site's administrator reads the site's and the tree's"
else result other "a log named with a folder is shown to nobody, and the site's administrator reads the site's and the tree's"; fi
if [ "$(sent accepter printlog.php?logfile=ged-sample.ged202612.log)" = "login.php?url=admin.php" ]; then
  result ok "one who may accept is sent away from the tree's log"
else result other "one who may accept is sent away from the tree's log"; fi
rm -f "$index/ged-sample.ged202612.log" "$index/srch-sample.ged202612.log" "$index/ged-other.ged202612.log" "$index/pgv-000000.log"

# A GRAMPS file of the clippings cart, with a person and a source the person cites in it. The writer looked the
# source up one argument short, which PHP 5 let pass with a warning and PHP 8 ends the page for.
as admin "$base/clippings.php?action=add1&id=I11&type=indi&others=none"
as admin "$base/clippings.php?action=add1&id=S2&type=source&others=none"
as admin "$base/clippings.php?action=download&privatize_export=none&filetype=gramps"
if grep -a -q "<database" "$work/body" && grep -a -q 'id="S2"' "$work/body" && grep -a -q 'id="I11"' "$work/body" && no_errors; then
  result ok "the clippings cart makes a GRAMPS file of a person and a source the person cites"
else result other "the clippings cart makes a GRAMPS file of a person and a source the person cites"; fi
as admin "$base/clippings.php?action=empty"

# A file of the cart made "as a visitor" holds what a visitor is shown, in either form. The GRAMPS form made
# the records private for whoever asked for the file, so it held the dates of the living that its maker sees.
as admin "$base/clippings.php?action=add1&id=I8&type=indi&others=none"
# cart_file <form> <as whom>: the cart's file is in $work/body.
cart_file() { as admin "$base/clippings.php?action=download&privatize_export=$2&filetype=$1"; }
cart_file gramps none
if grep -a -q "1975-02-01" "$work/body"; then
  cart_file gramps visitor
  if grep -a -q "<database" "$work/body" && grep -a -q 'id="I8"' "$work/body" && ! grep -a -q "1975" "$work/body" && no_errors; then result ok "a GRAMPS file of the cart made as a visitor holds no date of a living person"
  else result other "a GRAMPS file of the cart made as a visitor holds no date of a living person"; fi
else result other "a GRAMPS file of the cart made as a visitor holds no date of a living person (the full file lacks it too)"; fi
cart_file gedcom visitor
if grep -a -q "^0 @I8@ INDI" "$work/body" && ! grep -a -q "1975" "$work/body"; then result ok "nor does a GEDCOM file of it"
else result other "nor does a GEDCOM file of it"; fi
if [ "$(php "$here/sql.php" "$db" "SELECT COUNT(*) FROM pgv_user WHERE user_name = ?" '#ExPoRt#')" = 0 ]; then result ok "and the user made up for it is gone afterwards"
else result other "and the user made up for it is gone afterwards"; fi
as admin "$base/clippings.php?action=empty"

# A fact of a family that is marked for the family alone ("2 RESN privacy") is for its two parents. A family
# with one parent not known lacks a parent, and a visitor is nobody in the tree: the two were taken to be the
# same, and the fact was shown. The family is changed in the database for this, and put back.
family_before=$(php "$here/sql.php" "$db" "SELECT f_gedcom FROM pgv_families WHERE f_id = 'F1'")
restricted=$'1 MARR\n2 DATE 6 JUN 1913\n1 EVEN\n2 TYPE Made up\n2 RESN privacy\n2 PLAC Secretville'
php "$here/sql.php" "$db" "UPDATE pgv_families SET f_gedcom = ? WHERE f_id = 'F1'" $'0 @F1@ FAM\n1 HUSB @I11@\n1 WIFE @I1@\n1 CHIL @I3@\n'"$restricted"
curl -s -g -o "$work/body" -A "$agent" "$base/gedrecord.php?pid=F1"
if grep -a -q "6 JUN 1913" "$work/body" && ! grep -a -q "Secretville" "$work/body" && no_errors; then result ok "a visitor is not shown a fact of a family that is marked for the family alone"
else result other "a visitor is not shown a fact of a family that is marked for the family alone"; fi
php "$here/sql.php" "$db" "UPDATE pgv_families SET f_gedcom = ? WHERE f_id = 'F1'" $'0 @F1@ FAM\n1 WIFE @I1@\n1 CHIL @I3@\n'"$restricted"
curl -s -g -o "$work/body" -A "$agent" "$base/gedrecord.php?pid=F1"
if grep -a -q "6 JUN 1913" "$work/body" && ! grep -a -q "Secretville" "$work/body" && no_errors; then result ok "nor where one of its parents is not known"
else result other "nor where one of its parents is not known"; fi
curl -s -g -o "$work/body" -A "$agent" "$base/family.php?famid=F1"
if grep -a -q "1913" "$work/body" && ! grep -a -q "Secretville" "$work/body" && no_errors; then result ok "nor on the family's page"
else result other "nor on the family's page"; fi
php "$here/sql.php" "$db" "UPDATE pgv_families SET f_gedcom = ? WHERE f_id = 'F1'" "$family_before"

# The ZIP of the cart packs the media files of the records in it. It took them from the whole record, so a
# picture in a fact that is kept from a visitor ("2 RESN confidential") was packed though the text left the fact
# out. The person is changed in the database for this, and put back.
printf 'a made-up picture' > "$work/site/app/media/made-up-kept.jpg"
printf 'a made-up picture' > "$work/site/app/media/made-up-shown.jpg"
person_before=$(php "$here/sql.php" "$db" "SELECT i_gedcom FROM pgv_individuals WHERE i_id = 'I11'")
php "$here/sql.php" "$db" "UPDATE pgv_individuals SET i_gedcom = ? WHERE i_id = 'I11'" \
  "$person_before"$'\n1 OBJE\n2 FILE media/made-up-shown.jpg\n2 FORM jpg\n1 OBJE\n2 FILE media/made-up-kept.jpg\n2 FORM jpg\n2 RESN confidential'
rm -f "$work/zip-visitor"
as zip-visitor "$base/clippings.php?action=add1&id=I11&type=indi&others=none"
as zip-visitor "$base/clippings.php?action=download&privatize_export=visitor&filetype=gedcom&Zip=yes&IncludeMedia=yes"
if grep -a -q "made-up-shown.jpg" "$work/body" && grep -a -q "\.ged" "$work/body"; then
  if ! grep -a -q "made-up-kept.jpg" "$work/body"; then result ok "the ZIP of a visitor's cart holds no picture of a fact that is kept from them"
  else result other "the ZIP of a visitor's cart holds no picture of a fact that is kept from them"; fi
else result other "the ZIP of a visitor's cart holds no picture of a fact that is kept from them (it lacks the picture that is shown, too)"; fi
php "$here/sql.php" "$db" "UPDATE pgv_individuals SET i_gedcom = ? WHERE i_id = 'I11'" "$person_before"
rm -f "$work/site/app/media/made-up-kept.jpg" "$work/site/app/media/made-up-shown.jpg"

# A shared note is kept from a visitor if any record that points to it is. The note's own page said so, but the
# notes of a person who is shown printed it all the same. The living I8 is made to point to the note of the
# long dead I12 in the database for this, and that is taken back.
curl -s -g -o "$work/body" -A "$agent" "$base/individual.php?pid=I12&tab=1"
if grep -a -q "A note of its own" "$work/body"; then
  php "$here/sql.php" "$db" "INSERT INTO pgv_link (l_from, l_to, l_type, l_file) SELECT 'I8', 'N1', 'NOTE', l_file FROM pgv_link WHERE l_to = 'N1' AND l_from = 'I12'"
  curl -s -g -o "$work/body" -A "$agent" "$base/individual.php?pid=I12&tab=1"
  if ! grep -a -q "A note of its own" "$work/body" && grep -a -q "I12" "$work/body" && no_errors; then result ok "a shared note that is kept from a visitor is not printed with a person who cites it"
  else result other "a shared note that is kept from a visitor is not printed with a person who cites it"; fi
  php "$here/sql.php" "$db" "DELETE FROM pgv_link WHERE l_from = 'I8' AND l_to = 'N1'"
else result other "a shared note that is kept from a visitor is not printed with a person who cites it (it is not printed there to begin with)"; fi

# A fact with a restriction written in it ("2 RESN confidential") is for administrators. The family's own page
# left a marriage marked so out; the family book and the booklet form of the ancestry chart printed its date from the
# family's record as it is kept. The family is changed in the database for this, and put back.
marriage_shown() { curl -s -g -o "$work/body" -A "$agent" "$base/$1"; grep -a -q -E 'class="date">1940|Sep(tember)? 1940' "$work/body"; }
restricted_before=$(php "$here/sql.php" "$db" "SELECT f_gedcom FROM pgv_families WHERE f_id = 'F2'")
for page in "familybook.php?pid=I3&show_spouse=1" "ancestry.php?rootid=I6&chart_style=1"; do
  if marriage_shown "$page"; then
    php "$here/sql.php" "$db" "UPDATE pgv_families SET f_gedcom = ? WHERE f_id = 'F2'" "${restricted_before/2 DATE 14 SEP 1940/2 DATE 14 SEP 1940$'\n'2 RESN confidential}"
    if ! marriage_shown "$page" && no_errors; then result ok "a visitor is not shown the date of a marriage marked confidential on ${page%%\?*}"
    else result other "a visitor is not shown the date of a marriage marked confidential on ${page%%\?*}"; fi
    php "$here/sql.php" "$db" "UPDATE pgv_families SET f_gedcom = ? WHERE f_id = 'F2'" "$restricted_before"
  else result other "a visitor is not shown the date of a marriage marked confidential on ${page%%\?*} (it is not shown there to begin with)"; fi
done

# A fact may point to a record of another kind, such as who submitted the tree, and the person's page prints
# that record's name and address. It printed them of a record the tree's rules keep from the viewer, too. A
# made-up submitter is put in the database for this, the long dead I11 made to point to it, and both taken back.
submitter_before=$(php "$here/sql.php" "$db" "SELECT i_gedcom FROM pgv_individuals WHERE i_id = 'I11'")
php "$here/sql.php" "$db" "INSERT INTO pgv_other (o_id, o_file, o_type, o_gedcom) SELECT 'U1', o_file, 'SUBM', ? FROM pgv_other LIMIT 1" $'0 @U1@ SUBM\n1 NAME Made-up Submitter\n1 ADDR 1 Made-up Lane\n2 CITY Made-up Town'
php "$here/sql.php" "$db" "UPDATE pgv_individuals SET i_gedcom = ? WHERE i_id = 'I11'" "$submitter_before"$'\n1 SUBM @U1@'
curl -s -g -o "$work/body" -A "$agent" "$base/individual.php?pid=I11"
if grep -a -q "Made-up Submitter" "$work/body" && grep -a -q "Made-up Town" "$work/body"; then
  php "$here/privacy-rule.php" "$db" U1 0
  curl -s -g -o "$work/body" -A "$agent" "$base/individual.php?pid=I11"
  if ! grep -a -q -E "Made-up (Submitter|Town)" "$work/body" && grep -a -q "I11" "$work/body" && no_errors; then result ok "a submitter that is kept from a visitor is not printed with a person who names it"
  else result other "a submitter that is kept from a visitor is not printed with a person who names it"; fi
  php "$here/privacy-rule.php" "$db" U1 --none
else result other "a submitter that is kept from a visitor is not printed with a person who names it (it is not printed there to begin with)"; fi
php "$here/sql.php" "$db" "UPDATE pgv_individuals SET i_gedcom = ? WHERE i_id = 'I11'" "$submitter_before"
php "$here/sql.php" "$db" "DELETE FROM pgv_other WHERE o_id = 'U1'"

# The report of a person, asked for with all their pictures, shows the file of each media item the person's
# record names. It showed that of an item the tree's rules keep from the viewer, too; as a PDF the picture
# itself is in the file. The picture of M1 is put there for this and a rule set on M1, and both taken back.
echo "$picture" | base64 -d > "$work/site/app/media/not-there.jpg"
photo_options="${report_options/pid\]=I1/pid]=I11}&vars[photos]=all&varnames[]=photos"
curl -s -g -m 120 -o "$work/body" -A "$agent" "$base/reportengine.php?action=run&report=reports/individual.xml&$photo_options"
if grep -a -q "not-there.jpg" "$work/body"; then
  php "$here/privacy-rule.php" "$db" M1 0
  curl -s -g -m 120 -o "$work/body" -A "$agent" "$base/reportengine.php?action=run&report=reports/individual.xml&$photo_options"
  if ! grep -a -q "not-there.jpg" "$work/body" && grep -a -q "Individual Report" "$work/body" && no_errors; then result ok "a report does not show a visitor the picture of a media item that is kept from them"
  else result other "a report does not show a visitor the picture of a media item that is kept from them"; fi
  php "$here/privacy-rule.php" "$db" M1 --none
else result other "a report does not show a visitor the picture of a media item that is kept from them (it is not shown to begin with)"; fi
rm -f "$work/site/app/media/not-there.jpg"

# The cart as a GRAMPS file. Its GEDCOM form leaves out what is kept from whoever the file is for; the GRAMPS
# form fetched a source cited under a fact, and every media item, as they are kept, so a visitor's file held the
# title of a source and the file of a media item that the tree's rules keep from them. I11 cites S2 and M1;
# rules are set on both for this, and taken back.
rm -f "$work/gramps-visitor"
as gramps-visitor "$base/clippings.php?action=add1&id=I11&type=indi&others=none"
as gramps-visitor "$base/clippings.php?action=add1&id=S2&type=source&others=none"
as gramps-visitor "$base/clippings.php?action=download&privatize_export=visitor&filetype=gramps"
if grep -a -q "<stitle>Church book" "$work/body" && grep -a -q "not-there.jpg" "$work/body"; then
  php "$here/privacy-rule.php" "$db" S2 0
  php "$here/privacy-rule.php" "$db" M1 0
  as gramps-visitor "$base/clippings.php?action=download&privatize_export=visitor&filetype=gramps"
  if ! grep -a -q "Church book\|not-there.jpg" "$work/body" && grep -a -q '<person id="I11"' "$work/body" && no_errors; then result ok "the GRAMPS file of a visitor's cart holds no source or media item that is kept from them"
  else result other "the GRAMPS file of a visitor's cart holds no source or media item that is kept from them"; fi
  php "$here/privacy-rule.php" "$db" S2 --none
  php "$here/privacy-rule.php" "$db" M1 --none
else result other "the GRAMPS file of a visitor's cart holds no source or media item that is kept from them (it holds neither to begin with)"; fi

# A shared note that is kept from a visitor, in a report and in the GRAMPS file of a cart. Both read the note
# through one lookup, which fetched it as it is kept. I12 cites N1; a rule is set on N1 for this, and taken back.
note_options="${report_options/pid\]=I1/pid]=I12}"
note_in_report() { curl -s -g -m 120 -o "$work/body" -A "$agent" "$base/reportengine.php?action=run&report=reports/individual.xml&$note_options"; grep -a -q "A note of its own" "$work/body"; }
rm -f "$work/note-visitor"
as note-visitor "$base/clippings.php?action=add1&id=I12&type=indi&others=none"
note_in_cart() { as note-visitor "$base/clippings.php?action=download&privatize_export=visitor&filetype=gramps"; grep -a -q "A note of its own" "$work/body"; }
if note_in_report && note_in_cart; then
  php "$here/privacy-rule.php" "$db" N1 0
  if ! note_in_report && grep -a -q "Individual Report" "$work/body" && no_errors; then result ok "a report does not show a visitor a shared note that is kept from them"
  else result other "a report does not show a visitor a shared note that is kept from them"; fi
  if ! note_in_cart && grep -a -q '<person id="I12"' "$work/body" && no_errors; then result ok "nor does the GRAMPS file of their cart hold it"
  else result other "nor does the GRAMPS file of their cart hold it"; fi
  php "$here/privacy-rule.php" "$db" N1 --none
else result other "a report does not show a visitor a shared note that is kept from them (it is not shown to begin with)"; fi

# Where the tree shows LDS ordinances at a glance, a person's page has four letters for them, the third an "S"
# if a family of theirs is sealed. It was read from the family as it is kept, so it showed for a family that is
# kept from the viewer. The setting is switched on, F2 given a sealing and then a rule, and all of it taken back.
php "$here/tree-setting.php" "$db" SHOW_LDS_AT_GLANCE true
sealed_before=$(php "$here/sql.php" "$db" "SELECT f_gedcom FROM pgv_families WHERE f_id = 'F2'")
php "$here/sql.php" "$db" "UPDATE pgv_families SET f_gedcom = ? WHERE f_id = 'F2'" "$sealed_before"$'\n1 SLGS\n2 DATE 3 MAR 1941'
curl -s -g -o "$work/body" -A "$agent" "$base/individual.php?pid=I3"
if grep -a -q "<b>__S_</b>" "$work/body"; then
  php "$here/privacy-rule.php" "$db" F2 0
  curl -s -g -o "$work/body" -A "$agent" "$base/individual.php?pid=I3"
  if grep -a -q "<b>____</b>" "$work/body" && ! grep -a -q "<b>__S_</b>" "$work/body" && no_errors; then result ok "a visitor is not shown that a family kept from them is sealed"
  else result other "a visitor is not shown that a family kept from them is sealed"; fi
  php "$here/privacy-rule.php" "$db" F2 --none
else result other "a visitor is not shown that a family kept from them is sealed (it is not shown to begin with)"; fi
php "$here/sql.php" "$db" "UPDATE pgv_families SET f_gedcom = ? WHERE f_id = 'F2'" "$sealed_before"
php "$here/tree-setting.php" "$db" SHOW_LDS_AT_GLANCE false

# A whole tree as a GRAMPS file, made by an administrator for a visitor to have. A source cited by a person was
# fetched as it is kept, and written before the tree's sources were, so a source that the tree's rules keep from
# a visitor was in the file with its title. A rule is set on S2 for this, and taken back.
gramps_export="downloadgedcom.php?action=download&ged=sample.ged&filetype=gramps&privatize_export=visitor"
as admin "$base/$gramps_export"
if grep -a -q "<stitle>Church book" "$work/body"; then
  php "$here/privacy-rule.php" "$db" S2 0
  as admin "$base/$gramps_export"
  if ! grep -a -q "Church book" "$work/body" && grep -a -q '<person id="I11"' "$work/body" && no_errors; then result ok "a tree's GRAMPS file made for a visitor holds no source that is kept from a visitor"
  else result other "a tree's GRAMPS file made for a visitor holds no source that is kept from a visitor"; fi
  php "$here/privacy-rule.php" "$db" S2 --none
else result other "a tree's GRAMPS file made for a visitor holds no source that is kept from a visitor (it does not hold the source to begin with)"; fi

# The form that merges two records, for a user who may accept changes but does not administer the tree. It
# fetched both records as they are kept and showed their facts, so such a user read there a record that the
# tree's rules keep from them, which the form for editing it refuses them. A rule is set on S2 for this, and
# taken back.
merge_form() { as accepter --data-urlencode "csrf=$(token "$work/accepter")" --data "action=select&gid1=S1&gid2=S2&ged=sample.ged&ged2=sample.ged" "$base/edit_merge.php"; }
merge_form
if grep -a -q "Church book" "$work/body"; then
  php "$here/privacy-rule.php" "$db" S2 0
  merge_form
  if ! grep -a -q "Church book" "$work/body" && ! grep -a -q "Parish register" "$work/body" && grep -a -q 'name="gid1"' "$work/body" && no_errors; then result ok "the merge form does not show a user a record that is kept from them"
  else result other "the merge form does not show a user a record that is kept from them"; fi
  as admin --data-urlencode "csrf=$(token "$work/admin")" --data "action=select&gid1=S1&gid2=S2&ged=sample.ged&ged2=sample.ged" "$base/edit_merge.php"
  if grep -a -q "Church book" "$work/body" && no_errors; then result ok "and shows it to an administrator"
  else result other "and shows it to an administrator"; fi
  php "$here/privacy-rule.php" "$db" S2 --none
else result other "the merge form does not show a user a record that is kept from them (it is not shown to begin with)"; fi

# The names a form suggests while one types come from the table of names, and came from all of it: a visitor who
# asked for given names or surnames was handed those of people whose names the tree keeps from them, the living
# first of all. A rule is set on I14, the one Karl of the tree, for this, and taken back.
suggested() { curl -s -g -m 120 -A "$agent" ${2:+-b "$work/$2"} "$base/autocomplete.php?field=$1" | tr '\n' ' '; }
if [[ "$(suggested "GIVN&q=Kar")" == *Karl* ]]; then
  php "$here/privacy-rule.php" "$db" I14 0
  if [[ "$(suggested "GIVN&q=Kar")" != *Karl* && "$(suggested "NAME&q=Kar")" != *Karl* && -n "$(suggested "GIVN&q=a")" ]] && no_errors; then result ok "a visitor is not suggested the given name of someone whose name is kept from them"
  else result other "a visitor is not suggested the given name of someone whose name is kept from them: $(suggested "GIVN&q=Kar")"; fi
  if [[ "$(suggested "GIVN&q=Kar" admin)" == *Karl* ]]; then result ok "and an administrator is"
  else result other "and an administrator is"; fi
  php "$here/privacy-rule.php" "$db" I14 --none
else result other "a visitor is not suggested the given name of someone whose name is kept from them (it is not suggested to begin with)"; fi

# A search that finds one thing sends the reader on to it. For a person it asked first whether they may be
# named; for a family it asked whether the family has a name to show, which a family of the living has
# ("Private + Private"), so a visitor who typed the given name of a living husband or wife was sent to their
# family, and so told which one it is and that the name was right. By now the run has changed F3 and its couple,
# so in the database both are made living people and the family a marriage of not long ago, and all put back.
rm -f "$work/search-visitor"
curl -s -o /dev/null -A "$agent" -c "$work/search-visitor" "$base/index.php"
# found <cookie file>: where a search of the families for "Dale", the husband's given name in the table of names, answers or sends
found() { curl -s -g -m 120 -o "$work/body" -w '%{http_code} %{redirect_url}' -A "$agent" -b "$work/$1" -c "$work/$1" --data-urlencode "csrf=$(token "$work/$1")" --data "action=general&isPostBack=true&srfams=yes&query=Dale" "$base/search.php"; }
found_family_before=$(php "$here/sql.php" "$db" "SELECT f_gedcom FROM pgv_families WHERE f_id = 'F3'")
for spouse in I6 I7; do
  php "$here/sql.php" "$db" "SELECT i_gedcom FROM pgv_individuals WHERE i_id = '$spouse'" > "$work/spouse-$spouse"
  php "$here/sql.php" "$db" "SELECT i_isdead FROM pgv_individuals WHERE i_id = '$spouse'" > "$work/spouse-dead-$spouse"
  php "$here/sql.php" "$db" "UPDATE pgv_individuals SET i_isdead = 0, i_gedcom = ? WHERE i_id = '$spouse'" "0 @$spouse@ INDI"$'\n1 NAME Made /Up/\n1 BIRT\n2 DATE 1 JAN 1990\n1 FAMS @F3@'
done
php "$here/sql.php" "$db" "UPDATE pgv_families SET f_gedcom = ? WHERE f_id = 'F3'" $'0 @F3@ FAM\n1 HUSB @I7@\n1 WIFE @I6@\n1 MARR\n2 DATE 5 MAY 2015\n2 PLAC Madeupville'
if [[ "$(found admin)" == "302 "*"family.php?famid=F3"* ]]; then
  sent_to=$(found search-visitor)
  if [ "$sent_to" = "200 " ] && ! grep -a -q "famid=F3" "$work/body" && no_errors; then result ok "a search does not send a visitor on to the one family it found if that family is kept from them"
  else result other "a search does not send a visitor on to the one family it found if that family is kept from them: $sent_to"; fi
else result other "a search does not send a visitor on to the one family it found if that family is kept from them (it does not send an administrator on either)"; fi
# The lists of what a search found say how many they hold back ("Hidden : 1"), which told a visitor that the
# name, date or place they tried belongs to someone who is kept from them. A search no longer finds what the
# reader may not be shown, so there is nothing to count. Asked of the same couple while they are living.
# hidden <cookie file> <field>=<value>...: what a search says it holds back, after the page is left in the body
hidden() { local jar=$1; shift; curl -s -g -m 120 -o "$work/body" -A "$agent" -b "$work/$jar" -c "$work/$jar" --data-urlencode "csrf=$(token "$work/$jar")" --data "isPostBack=true" "$@" "$base/$hidden_page"; sed 's/<[^>]*>/ /g' "$work/body" | grep -a -o -i 'Hidden *: *[0-9]*' | tr '\n' ' '; }
hidden_page=search_advanced.php
hidden admin --data "action=advanced" --data-urlencode "fields[0]=NAME:GIVN:EXACT" --data-urlencode "values[0]=Dale" > /dev/null
if grep -a -q "pid=I7" "$work/body"; then
  held_back=$(hidden search-visitor --data "action=advanced" --data-urlencode "fields[0]=NAME:GIVN:EXACT" --data-urlencode "values[0]=Dale")
  if [ -z "$held_back" ] && ! grep -a -q "pid=I7" "$work/body" && no_errors; then result ok "an advanced search does not tell a visitor that it found someone who is kept from them"
  else result other "an advanced search does not tell a visitor that it found someone who is kept from them: $held_back"; fi
  hidden_page=search.php
  held_back=$(hidden search-visitor --data "action=general&srindi=yes&srfams=yes&query=Dale")
  if [ -z "$held_back" ] && ! grep -a -q "pid=I7" "$work/body" && no_errors; then result ok "nor does a general search"
  else result other "nor does a general search: $held_back"; fi
  held_back=$(hidden search-visitor --data "action=soundex&soundex=Russell&firstname=Dale&lastname=Peterson")
  if [ -z "$held_back" ] && ! grep -a -q "pid=I7" "$work/body" && no_errors; then result ok "nor a search by the sound of a name"
  else result other "nor a search by the sound of a name: $held_back"; fi
else result other "an advanced search does not tell a visitor that it found someone who is kept from them (it does not find them for an administrator)"; fi
php "$here/sql.php" "$db" "UPDATE pgv_families SET f_gedcom = ? WHERE f_id = 'F3'" "$found_family_before"
for spouse in I6 I7; do
  php "$here/sql.php" "$db" "UPDATE pgv_individuals SET i_isdead = ?, i_gedcom = ? WHERE i_id = '$spouse'" "$(cat "$work/spouse-dead-$spouse")" "$(cat "$work/spouse-$spouse")"
done

# Links from other sites. An address asked for changes nothing that is kept, so a signed-in visitor another site
# sends here is shown the page, with no question first (decision 171; the question was decision 38).
# from_elsewhere <cookie file> <header> <page>: fetch a page as a browser coming from another site would.
from_elsewhere() { curl -s -g -A "$agent" -b "$1" -c "$1" -H "$2" -o "$work/body" "$base/$3"; }
from_elsewhere "$work/csrf-a" "Sec-Fetch-Site: cross-site" "index.php?logout=1"
if ! grep -a -q "another site has sent you" "$work/body" && signed_in "$work/csrf-a" && no_errors; then result ok "a sign-out link on another site signs nobody out"
else result other "a sign-out link on another site signs nobody out"; fi
from_elsewhere "$work/csrf-a" "Referer: https://elsewhere.example/page" "individual.php?pid=I8"
if grep -a -q "February 1975" "$work/body" && ! grep -a -q "another site has sent you" "$work/body" && no_errors; then result ok "a link on another site leads a signed-in visitor straight to the page"
else result other "a link on another site leads a signed-in visitor straight to the page"; fi
from_elsewhere "$work/visitor" "Sec-Fetch-Site: cross-site" "individual.php?pid=I1"
if grep -a -q "March 1890" "$work/body"; then result ok "and a visitor who is not signed in"
else result other "and a visitor who is not signed in"; fi

# What makes that safe: every page, asked for by address with every action its code names, as the administrator,
# leaves the database and the site's files as they were. It is done on a copy of the site as it is by now, with
# its news, messages, favourites and pending changes, on a server of its own: addresses nobody would write end
# in errors of the inherited pages, which are not what is looked for here and are kept out of the main site's log.
mkdir -p "$work/sweep"
cp -a "$work/site" "$work/sweep/site"
if [ "${SMOKE_DB:-sqlite}" = mariadb ]; then
  php "$here/database.php" copy "$db" "mariadb:$sweep_name"
  sweep_db="mariadb:$sweep_name"
else
  sweep_name=""
  sweep_db="$work/sweep/site/app/index/test.sqlite"
fi
sweep_port=$((port + 1))
DB_NAME="${sweep_name:-${DB_NAME:-}}" http_proxy='http://127.0.0.1:9' https_proxy='http://127.0.0.1:9' "$here/serve.sh" "$sweep_port" "$work/sweep/site" >"$work/sweep/server.log" 2>&1 &
sweep_server=$!
for _ in $(seq 50); do curl -s -o /dev/null "http://127.0.0.1:$sweep_port/GPL.txt" && break; sleep 0.2; done
if swept=$(php "$here/address-changes-nothing.php" "http://127.0.0.1:$sweep_port" "test-admin-password" "$work/sweep/site/app" "$sweep_db" "$work/sweep/site/app/index" 2>&1); then
  result ok "no page changes anything when asked for by address ($(echo "$swept" | head -n 1))"
else result other "no page changes anything when asked for by address"; report "$swept"; fi
# All or nothing: a save that fails halfway leaves the record as it was. SQLite holds any number in any column,
# so the failure MariaDB gave on live is made here by a trigger that refuses one date. The error it causes is
# in this site's log, not the main one's.
saved_base=$base
base="http://127.0.0.1:$sweep_port"
sign_in "$work/sweep-admin" admin "test-admin-password"

# Every page of the program is asked once as each kind of user, and the answer is held to the table of who may
# ask for what: whoever has what a page needs is not turned away, and whoever has not is turned away the way
# that page does it. A page added without a rule, or with the wrong one, fails here. It is done on this second
# site because some inherited pages, asked with nothing, end in a PHP error that this site's own log takes; the
# sweep knows which, and fails on any other.
mkdir -p "$work/sweep/as"
sign_in "$work/sweep/as/admin" admin "test-admin-password"
for user in member editor accepter treeadmin; do sign_in "$work/sweep/as/$user" "$user" "test-member-password"; done
while read -r how what; do result "$how" "$what"; done < <(php "$here/access-sweep.php" "$base" "$work/sweep/as")
php "$here/refuse.php" "$sweep_db" date 1777
curl -s -o "$work/body" -A "$agent" -b "$work/sweep-admin" -c "$work/sweep-admin" --data-urlencode "csrf=$(token "$work/sweep-admin")" --data "action=updateraw&pid=I3" \
  --data-urlencode "newgedrec=$(php "$here/kept.php" "$sweep_db" record I3)
1 RESI
2 DATE 1777" "$base/edit_interface.php"
curl -s -o "$work/body" -A "$agent" -b "$work/sweep-admin" -c "$work/sweep-admin" --data-urlencode "csrf=$(token "$work/sweep-admin")" --data "action=accept&cid=I3_sample.ged" "$base/edit_changes.php"
php "$here/refuse.php" "$sweep_db" off
names=$(php "$here/kept.php" "$sweep_db" names I3)
if [ "$(php "$here/kept.php" "$sweep_db" person I3)" = 1 ] && [ "$names" -gt 0 ]; then result ok "a save that fails halfway leaves the person and their names where they were"
else result other "a save that fails halfway leaves the person and their names where they were (person rows: $(php "$here/kept.php" "$sweep_db" person I3), names: $names)"; fi
# Accepting an edit is all or nothing (decision 181): the record's rows and the removal of the pending edit
# are saved together. The edit to I3 from above still waits; taking it out of the pending edits is refused.
sweep_post() { curl -s -o "$work/body" -A "$agent" -b "$work/sweep-admin" -c "$work/sweep-admin" --data-urlencode "csrf=$(token "$work/sweep-admin")" "$@"; }
php "$here/refuse.php" "$sweep_db" pending-removal
sweep_post --data "action=accept&cid=I3_sample.ged" "$base/edit_changes.php"
php "$here/refuse.php" "$sweep_db" off
if grep -a -q "Not accepted, and still waiting: I3." "$work/body" && [ "$(php "$here/pending-changes.php" "$sweep_db" I3)" = 1 ] \
  && ! php "$here/kept.php" "$sweep_db" record I3 | grep -q "DATE 1777"; then
  result ok "an edit whose removal from the pending edits fails is not accepted: the record is as it was, the edit still waits, the page says so"
else result other "an edit whose removal from the pending edits fails is not accepted: the record is as it was, the edit still waits, the page says so"; fi
# Accepting all: the edit that fails stays and is named; the others go through.
sweep_post --data "action=updateraw&pid=I4" --data-urlencode "newgedrec=$(php "$here/kept.php" "$sweep_db" record I4)
1 NOTE Accepted with the others" "$base/edit_interface.php"
php "$here/refuse.php" "$sweep_db" date 1777
sweep_post --data "action=acceptall&ged=sample.ged" "$base/edit_changes.php"
php "$here/refuse.php" "$sweep_db" off
if grep -a -q "Not accepted, and still waiting: I3." "$work/body" && [ "$(php "$here/pending-changes.php" "$sweep_db")" = 1 ] \
  && [ "$(php "$here/pending-changes.php" "$sweep_db" I3)" = 1 ] && php "$here/kept.php" "$sweep_db" record I4 | grep -q "Accepted with the others"; then
  result ok "accepting all saves every edit it can, and the one that fails still waits and is named"
else result other "accepting all saves every edit it can, and the one that fails still waits and is named (pending: $(php "$here/pending-changes.php" "$sweep_db"))"; fi
# Deleting a record is all or nothing (decision 182): the lines in other records that point at it go with it,
# or stay. I8 is a child in F3; S1 is cited by F1. First for an editor whose edits wait, then for one whose edits
# are accepted at once.
family() { php "$here/sql.php" "$sweep_db" "SELECT f_gedcom FROM pgv_families WHERE f_id = ?" "$1"; }
php "$here/refuse.php" "$sweep_db" pending I8_sample.ged
sweep_post --data "action=deleteperson" "$base/edit_interface.php?pid=I8"
php "$here/refuse.php" "$sweep_db" off
if [ "$(php "$here/pending-changes.php" "$sweep_db")" = 1 ]; then
  result ok "a deletion that fails halfway leaves no pending edit to the person's families"
else result other "a deletion that fails halfway leaves no pending edit to the person's families (pending: $(php "$here/pending-changes.php" "$sweep_db"))"; fi
php "$here/sql.php" "$sweep_db" "DELETE FROM pgv_user_setting WHERE setting_name = 'auto_accept' AND user_id = (SELECT user_id FROM pgv_user WHERE user_name = 'admin')"
php "$here/sql.php" "$sweep_db" "INSERT INTO pgv_user_setting (user_id, setting_name, setting_value) SELECT user_id, 'auto_accept', 'Y' FROM pgv_user WHERE user_name = 'admin'"
php "$here/refuse.php" "$sweep_db" removal pgv_individuals i_id I8
sweep_post --data "action=deleteperson" "$base/edit_interface.php?pid=I8"
php "$here/refuse.php" "$sweep_db" off
# What is tested is read once, and the failure says what was read: it failed once, with three runs of the
# test at the same time, and the same values read a moment later were right.
holds=$(family F3 | grep -c "CHIL @I8@"); still=$(php "$here/kept.php" "$sweep_db" person I8); waiting=$(php "$here/pending-changes.php" "$sweep_db")
if [ "$holds" = 1 ] && [ "$still" = 1 ] && [ "$waiting" = 1 ]; then
  result ok "a deletion accepted at once that fails halfway leaves the person in their family"
else result other "a deletion accepted at once that fails halfway leaves the person in their family (F3 holds I8: $holds, I8: $still, pending: $waiting; the page: $(sed -e 's/<[^>]*>//g' "$work/body" | tr -s ' \n' ' ' | tail -c 300))"; fi
php "$here/refuse.php" "$sweep_db" removal pgv_sources s_id S1
sweep_post --data "action=deletesource" "$base/edit_interface.php?pid=S1"
php "$here/refuse.php" "$sweep_db" off
cites=$(family F1 | grep -c "SOUR @S1@"); waiting=$(php "$here/pending-changes.php" "$sweep_db")
if [ "$cites" = 1 ] && [ "$waiting" = 1 ]; then
  result ok "a source's deletion that fails halfway leaves the records that cite it as they were"
else result other "a source's deletion that fails halfway leaves the records that cite it as they were (F1 cites S1: $cites, pending: $waiting; the page: $(sed -e 's/<[^>]*>//g' "$work/body" | tr -s ' \n' ' ' | tail -c 300))"; fi
php "$here/sql.php" "$sweep_db" "DELETE FROM pgv_user_setting WHERE setting_name = 'auto_accept' AND user_id = (SELECT user_id FROM pgv_user WHERE user_name = 'admin')"
# A media object saved so that its file and title are another's stays in the tree (decision 243). PhpGedView
# left it out, and the person who showed it pointed at nothing. I7 is given a picture of its own, which gets a
# record; that record is then saved with the file and title of M1.
sweep_text() { php "$here/sql.php" "$sweep_db" "SELECT i_gedcom FROM pgv_individuals WHERE i_id = ? UNION SELECT m_gedrec FROM pgv_media WHERE m_media = ?" "$1" "$1"; }
sweep_post --data "action=updateraw&pid=I7" --data-urlencode "newgedrec=$(sweep_text I7)
1 OBJE
2 FILE media/made-up-barn.jpg
2 TITL A barn" "$base/edit_interface.php"
sweep_post --data "action=acceptall&ged=sample.ged" "$base/edit_changes.php"
barn=$(php "$here/sql.php" "$sweep_db" "SELECT m_media FROM pgv_media WHERE m_file = ?" media/made-up-barn.jpg)
# The picture's new record has the rows any media object has, its name among them, before it is ever saved
# itself (decision 246); it had only its row among the media.
named=$(php "$here/sql.php" "$sweep_db" "SELECT n_full FROM pgv_name WHERE n_id = ?" "$barn")
if [ -n "$barn" ] && [ "$named" = "A barn" ]; then result ok "a picture written inside a record gets a record with a name of its own"
else result other "a picture written inside a record gets a record with a name of its own (the record: '$barn', its name: '$named')"; fi
sweep_post --data "action=updateraw&pid=$barn" --data-urlencode "newgedrec=0 @$barn@ OBJE
1 FILE media/not-there.jpg
2 FORM jpg
2 TITL A photograph whose file is missing" "$base/edit_interface.php"
sweep_post --data "action=acceptall&ged=sample.ged" "$base/edit_changes.php"
kept=$(php "$here/sql.php" "$sweep_db" "SELECT COUNT(*) FROM pgv_media WHERE m_media = ? AND m_file = ?" "$barn" media/not-there.jpg)
first=$(php "$here/sql.php" "$sweep_db" "SELECT COUNT(*) FROM pgv_media WHERE m_media = ?" M1)
shows=$(php "$here/sql.php" "$sweep_db" "SELECT COUNT(*) FROM pgv_media_mapping WHERE mm_gid = ? AND mm_media = ?" I7 "$barn")
if [ -n "$barn" ] && [ "$barn" != M1 ] && [ "$kept" = 1 ] && [ "$first" = 1 ] && [ "$shows" = 1 ] && ! grep -a -q "Invalid GEDCOM" "$work/body"; then
  result ok "a media object saved with the file and title of another stays in the tree"
else result other "a media object saved with the file and title of another stays in the tree (the object: '$barn', its rows: $kept, M1's: $first, shown by I7: $shows)"; fi
# "Remove object" on the media page removes the object it was asked for (decision 247). PhpGedView removed
# every media object that names the same file: here M1 went with it, and the people who showed M1 lost it.
shows_first=$(php "$here/sql.php" "$sweep_db" "SELECT COUNT(*) FROM pgv_media_mapping WHERE mm_media = ?" M1)
curl -s -o "$work/body" -A "$agent" -b "$work/sweep-admin" -c "$work/sweep-admin" "$base/media.php?subclick=all"
remove=$(grep -a -o "post_action('media.php?[^']*xref=$barn&[^']*', 'removeobject')" "$work/body" | head -n 1 | cut -d"'" -f2 | sed 's/&amp;/\&/g')
sweep_post --data "action=removeobject" "$base/$remove"
sweep_post --data "action=acceptall&ged=sample.ged" "$base/edit_changes.php"
gone=$(php "$here/sql.php" "$sweep_db" "SELECT COUNT(*) FROM pgv_media WHERE m_media = ?" "$barn")
first=$(php "$here/sql.php" "$sweep_db" "SELECT COUNT(*) FROM pgv_media WHERE m_media = ?" M1)
if [ -n "$remove" ] && [ "$gone" = 0 ] && [ "$first" = 1 ] && [ "$shows_first" -gt 0 ] \
  && [ "$(php "$here/sql.php" "$sweep_db" "SELECT COUNT(*) FROM pgv_media_mapping WHERE mm_media = ?" M1)" = "$shows_first" ] \
  && [ "$(php "$here/sql.php" "$sweep_db" "SELECT COUNT(*) FROM pgv_media_mapping WHERE mm_media = ?" "$barn")" = 0 ]; then
  result ok "removing a media object leaves another one that names the same file"
else result other "removing a media object leaves another one that names the same file (the object's rows: $gone, M1's: $first, records that showed M1: $shows_first)"; fi
# A note that mentions a picture is a note (decision 244). PhpGedView took "1 OBJE" anywhere in a line for the
# start of a picture and made a media object of the note.
media_before=$(php "$here/sql.php" "$sweep_db" "SELECT COUNT(*) FROM pgv_media")
sweep_post --data "action=updateraw&pid=I7" --data-urlencode "newgedrec=$(sweep_text I7)
1 NOTE see 1 OBJE in the made-up box" "$base/edit_interface.php"
sweep_post --data "action=acceptall&ged=sample.ged" "$base/edit_changes.php"
media_after=$(php "$here/sql.php" "$sweep_db" "SELECT COUNT(*) FROM pgv_media")
if [ "$media_before" -gt 0 ] && [ "$media_after" = "$media_before" ] && sweep_text I7 | grep -q "^1 NOTE see 1 OBJE in the made-up box$"; then
  result ok "a note that mentions a picture stays a note and makes no media object"
else result other "a note that mentions a picture stays a note and makes no media object (media objects before: $media_before, after: $media_after)"; fi
# Saving a record again as it is leaves its rows as they were (decision 231). By now this site's tree has been
# edited in many ways; what waits is accepted first, then every record is saved with its own text through the
# raw-text form and accepted, and the rows are compared. Only the lines of the last change differ, which
# rows.php leaves out. The head and the end of the file are records too, which no form saves.
# No kind of record is left out any more: a media object the program made from a picture written inside a
# person's record had no row among the names until it was saved itself (decision 231), and now has (246).
sweep_post --data "action=acceptall&ged=sample.ged" "$base/edit_changes.php"
php "$here/rows.php" "$sweep_db" > "$work/rows-before"
saved_again=0
while read -r id; do
  text=$(php "$here/sql.php" "$sweep_db" "SELECT i_gedcom FROM pgv_individuals WHERE i_id = ? UNION SELECT f_gedcom FROM pgv_families WHERE f_id = ? UNION SELECT s_gedcom FROM pgv_sources WHERE s_id = ? UNION SELECT o_gedcom FROM pgv_other WHERE o_id = ? UNION SELECT m_gedrec FROM pgv_media WHERE m_media = ?" "$id" "$id" "$id" "$id" "$id")
  sweep_post --data "action=updateraw&pid=$id" --data-urlencode "newgedrec=$text" "$base/edit_interface.php"
  saved_again=$((saved_again + 1))
done < <(php "$here/sql.php" "$sweep_db" "SELECT i_id FROM pgv_individuals UNION SELECT f_id FROM pgv_families UNION SELECT s_id FROM pgv_sources UNION SELECT o_id FROM pgv_other WHERE o_type NOT IN ('HEAD', 'TRLR') UNION SELECT m_media FROM pgv_media")
waiting=$(php "$here/pending-changes.php" "$sweep_db")
sweep_post --data "action=acceptall&ged=sample.ged" "$base/edit_changes.php"
php "$here/rows.php" "$sweep_db" > "$work/rows-after"
left=$(php "$here/pending-changes.php" "$sweep_db")
diff "$work/rows-before" "$work/rows-after" > "$work/rows-differ"
if [ "$saved_again" -gt 20 ] && [ "$waiting" = "$saved_again" ] && [ "$left" = 0 ] && [ -s "$work/rows-before" ] && [ ! -s "$work/rows-differ" ]; then
  result ok "saving every record again as it is leaves every row as it was ($saved_again records)"
else result other "saving every record again as it is leaves every row as it was ($saved_again records, $waiting waited, $left left, $(wc -l < "$work/rows-before") rows before)"; report "$(head -n 20 "$work/rows-differ" | cut -c 1-300)"; fi
# An import gives a picture written inside a record an ID that no media object of the file has (decision 245).
# The first person of the tree's file is given such a picture; the file's media objects come after the people.
# PhpGedView counted from 1, the picture became M1, and the tree had two media objects with that ID.
sed -i -e '0,/^0 @[^@]*@ INDI/s//&\n1 OBJE\n2 FILE media\/made-up-well.jpg\n2 TITL A well\n2 NOTE It'\''s a "made-up" well/' "$work/sweep/site/app/index/sample.ged"
php "$here/import-tree.php" "$base" "$work/body"
well=$(php "$here/sql.php" "$sweep_db" "SELECT m_media FROM pgv_media WHERE m_file = ?" media/made-up-well.jpg)
twice=$(php "$here/sql.php" "$sweep_db" "SELECT COUNT(*) - COUNT(DISTINCT m_media) FROM pgv_media")
if grep -a -q "Import Statistics" "$work/body" && [ -n "$well" ] && [ "$twice" = 0 ] && [ "$(grep -c "^0 @$well@ OBJE" "$work/sweep/site/app/index/sample.ged")" = 1 ] \
  && [ "$(php "$here/sql.php" "$sweep_db" "SELECT COUNT(*) FROM pgv_media WHERE m_media = ?" M1)" = 1 ]; then
  result ok "an import gives a picture written inside a record an ID no media object of the file has"
else result other "an import gives a picture written inside a record an ID no media object of the file has (the picture: '$well', IDs held twice: $twice)"; fi
# The note of such a picture stays with the record as it was written (decision 256). PhpGedView put a backslash
# before each quote: in the person's text, in the row that says they show the picture, and in the tree's file.
well_note="2 NOTE It's a \"made-up\" well"
well_shown=$(php "$here/sql.php" "$sweep_db" "SELECT mm_gid FROM pgv_media_mapping WHERE mm_media = ?" "$well")
if [ -n "$well_shown" ] && php "$here/sql.php" "$sweep_db" "SELECT i_gedcom FROM pgv_individuals WHERE i_id = ?" "$well_shown" | grep -q -x -F "$well_note" \
  && php "$here/sql.php" "$sweep_db" "SELECT mm_gedrec FROM pgv_media_mapping WHERE mm_media = ?" "$well" | grep -q -x -F "$well_note" \
  && [ "$(tr -d '\r' < "$work/sweep/site/app/index/sample.ged" | grep -c -x -F "$well_note")" = 1 ] && ! grep -q -F "It\\'s" "$work/sweep/site/app/index/sample.ged"; then
  result ok "the note of a picture written inside a record keeps its quotes as they were written"
else result other "the note of a picture written inside a record keeps its quotes as they were written (shown by '$well_shown')"; fi
# Importing a tree: a slice of the import is one transaction and a record one savepoint in it (decision 185).
# F6 is the last family of the sample; its own row is refused after its dates and links were written. None of
# its rows is left, the others are all imported, and the tree's file, written again by the import, keeps F6.
rows_of() { php "$here/sql.php" "$sweep_db" "SELECT (SELECT COUNT(*) FROM pgv_dates WHERE d_gid = ?) + (SELECT COUNT(*) FROM pgv_link WHERE l_from = ?) + (SELECT COUNT(*) FROM pgv_families WHERE f_id = ?)" "$1" "$1" "$1"; }
sweep_people=$(php "$here/kept.php" "$sweep_db" people)
php "$here/refuse.php" "$sweep_db" insertion pgv_families f_id F6
php "$here/import-tree.php" "$base" "$work/body"
php "$here/refuse.php" "$sweep_db" off
if grep -a -q "Import Statistics" "$work/body" && grep -a -q "refused by the test" "$work/body" && [ "$(rows_of F6)" = 0 ] && [ "$(rows_of F5)" -gt 0 ] \
  && [ "$(php "$here/kept.php" "$sweep_db" people)" = "$sweep_people" ] && grep -q "^0 @F6@ FAM" "$work/sweep/site/app/index/sample.ged"; then
  result ok "a record the import cannot save leaves none of its rows, the rest is imported, and the tree's file keeps it"
else result other "a record the import cannot save leaves none of its rows, the rest is imported, and the tree's file keeps it (F6 rows: $(rows_of F6))"; fi
# An import that stops after its first slice, as when the browser is closed, is plain to see: the list of trees
# says the tree is not imported, and the tree's pages lead there.
php "$here/import-tree.php" "$base" "$work/body" 1
curl -s -o "$work/body" -A "$agent" -b "$work/sweep-admin" -c "$work/sweep-admin" "$base/editgedcoms.php"
if grep -a -q "This GEDCOM has not yet been imported." "$work/body" \
  && [ "$(curl -s -o /dev/null -w '%{redirect_url}' -A "$agent" -b "$work/sweep-admin" "$base/individual.php?pid=I2")" = "$base/editgedcoms.php" ]; then
  result ok "an import that stopped halfway is shown on the list of trees, and the tree's pages lead there"
else result other "an import that stopped halfway is shown on the list of trees, and the tree's pages lead there"; fi
base=$saved_base
kill $sweep_server 2>/dev/null

# Limit on failed attempts: after ten wrong passwords the right one is refused too, and the page says why.
for _ in $(seq 10); do sign_in "$work/locked" admin "not-the-password"; done
sign_in "$work/locked" admin "test-admin-password"
if grep -a -q "Too many failed attempts" "$work/body" && ! signed_in "$work/locked"; then result ok "ten failed sign-ins lock the user name"
else result other "ten failed sign-ins lock the user name"; fi
sign_in "$work/other" legacy "x-wrong"
if grep -a -q "Unable to authenticate" "$work/body"; then result ok "another user name is not locked with it"
else result other "another user name is not locked with it"; fi
attempts=$(php "$here/failed-sign-ins.php" "$db" admin)
if [ "$attempts" = 11 ]; then result ok "failed sign-ins are recorded, refused ones are not counted"
else result other "failed sign-ins are recorded, refused ones are not counted (found $attempts, expected 11)"; fi

# Idle time-out: wind the administrator's last activity back to long ago; the next request is a visitor's.
sed -i -E 's/last_activity\|i:[0-9]+;/last_activity|i:1;/' "$work/site/sessions/sess_$(session_id "$work/admin")"
if signed_in "$work/admin"; then result other "an idle session is signed out"; else result ok "an idle session is signed out"; fi

# A lost password. This comes after everything else: it changes the administrator's password.
# ask_for_link <user>: fill in the "lost password" form; the answer is in $work/body.
ask_for_link() {
  local csrf cookie
  # Asked for under another site's name, form and all, as someone would who wants the link in the mail to lead
  # to them. The session cookie is carried by hand: curl keeps cookies by the name in the address.
  curl -s -D "$work/lost-headers" -o "$work/token-page" -A "$agent" -H "Host: elsewhere.example" "$base/login_register.php?action=pwlost"
  cookie=$(grep -i '^set-cookie: PHPSESSID=' "$work/lost-headers" | tail -n 1 | sed 's/^[^:]*: *//; s/;.*//')
  csrf=$(grep -a -o 'name="csrf" value="[0-9a-f]*"' "$work/token-page" | head -n 1 | cut -d'"' -f4)
  curl -s -o "$work/body" -A "$agent" -H "Host: elsewhere.example" -H "Cookie: $cookie" --data-urlencode "user_name=$1" --data "action=requestpw&csrf=$csrf" "$base/login_register.php"
}
# choose_password <link token> <password> <password again>: send the form behind the link; the answer is in $work/body.
choose_password() {
  local csrf
  csrf=$(token "$work/lost")
  curl -s -o "$work/body" -A "$agent" -b "$work/lost" -c "$work/lost" --data-urlencode "user_password01=$2" --data-urlencode "user_password02=$3" \
    --data "action=setpw&token=$1&csrf=$csrf" "$base/login_register.php"
}
# The limit on failed attempts for this name was reached earlier in this run; clear the record to sign in again.
php "$here/failed-sign-ins.php" "$db" admin --forget > /dev/null
sign_in "$work/elsewhere" admin "test-admin-password"
: > "$work/site/mail"
ask_for_link nobody-by-that-name
answer_unknown=$(grep -a -c "a message has been sent" "$work/body")
ask_for_link admin
answer_known=$(grep -a -c "a message has been sent" "$work/body")
link=$(grep -a -o 'login_register.php?action=resetpw&token=[0-9a-f]\{64\}' "$work/site/mail" | head -n 1)
if [ "$answer_unknown" = 1 ] && [ "$answer_known" = 1 ] && [ "$(grep -a -c 'action=resetpw' "$work/site/mail")" = 1 ]; then result ok "asking for a password link answers the same for any name and mails only a real user"
else result other "asking for a password link answers the same for any name and mails only a real user"; fi
# The link leads to the site's own address, whatever name the request came under.
if grep -a -q "$base/login_register.php?action=resetpw" "$work/site/mail" && ! grep -a -q "elsewhere.example" "$work/site/mail"; then result ok "the link in the message leads to the site's own address, not to the one the request named"
else result other "the link in the message leads to the site's own address, not to the one the request named"; fi
if grep -a -q "test-admin-password" "$work/site/mail" || ! signed_in "$work/elsewhere"; then result other "asking for a link changes nothing and mails no password"
else result ok "asking for a link changes nothing and mails no password"; fi
ask_for_link admin
if [ "$(grep -a -c 'action=resetpw' "$work/site/mail")" = 1 ]; then result ok "asking again straight away sends no second message"
else result other "asking again straight away sends no second message"; fi
curl -s -o "$work/body" -A "$agent" -b "$work/lost" -c "$work/lost" "$base/$link"
if [ -n "$link" ] && grep -a -q 'name="user_password01"' "$work/body"; then result ok "the link in the message offers a new password"
else result other "the link in the message offers a new password"; fi
choose_password "${link##*=}" "short-one-1" "short-one-1"
if grep -a -q "at least 12 characters" "$work/body"; then result ok "a new password shorter than twelve characters is refused"; else result other "a new password shorter than twelve characters is refused"; fi
choose_password "${link##*=}" "a-new-password-1" "a-different-one-2"
if grep -a -q "Passwords do not match" "$work/body"; then result ok "two different new passwords are refused"; else result other "two different new passwords are refused"; fi
choose_password "$(printf 'a%.0s' $(seq 64))" "a-new-password-1" "a-new-password-1"
if grep -a -q "This link does not work any more" "$work/body"; then result ok "a made-up link is refused"; else result other "a made-up link is refused"; fi
choose_password "${link##*=}" "a-new-password-1" "a-new-password-1"
if grep -a -q "Your password has been changed" "$work/body"; then result ok "the link sets the new password"; else result other "the link sets the new password"; fi
if signed_in "$work/elsewhere"; then result other "sessions from before the change are ended"; else result ok "sessions from before the change are ended"; fi
curl -s -o "$work/body" -A "$agent" -b "$work/lost" -c "$work/lost" "$base/$link"
if grep -a -q "This link does not work any more" "$work/body"; then result ok "the link works only once"; else result other "the link works only once"; fi
sign_in "$work/old" admin "test-admin-password"
if signed_in "$work/old"; then result other "the old password no longer works"; else result ok "the old password no longer works"; fi
sign_in "$work/new" admin "a-new-password-1"
if signed_in "$work/new"; then result ok "the new password works"; else result other "the new password works"; fi

# An administrator who cannot get the link by mail sets the password on the server instead.
sign_in "$work/before-command" admin "a-new-password-1"
if echo "set-on-the-command-line" | yooper set-password admin > /dev/null; then result ok "bin/yooper set-password runs"
else result other "bin/yooper set-password runs"; fi
sign_in "$work/after-command" admin "set-on-the-command-line"
if signed_in "$work/after-command" && ! signed_in "$work/before-command"; then result ok "the password set on the command line works, and sessions from before it are ended"
else result other "the password set on the command line works, and sessions from before it are ended"; fi

# A user the site cannot send mail to is handed a link instead: the administrator makes it on the server and
# passes it on. The user chooses the password, and the administrator never knows it.
handed=$(SITE_URL="$base/" yooper password-link member --hours=48 | grep -o "$base/login_register.php?action=resetpw&token=[0-9a-f]\{64\}")
rm -f "$work/lost"
curl -s -o "$work/body" -A "$agent" -b "$work/lost" -c "$work/lost" "$handed"
if [ -n "$handed" ] && grep -a -q 'name="user_password01"' "$work/body"; then result ok "bin/yooper password-link prints a link on the site's own address that offers a new password"
else result other "bin/yooper password-link prints a link on the site's own address that offers a new password"; fi
choose_password "${handed##*=}" "chosen-by-the-member-1" "chosen-by-the-member-1"
if grep -a -q "Your password has been changed" "$work/body"; then result ok "the link handed out sets the password the user chose"; else result other "the link handed out sets the password the user chose"; fi
sign_in "$work/handed" member "chosen-by-the-member-1"
if signed_in "$work/handed"; then result ok "the user signs in with it"; else result other "the user signs in with it"; fi
curl -s -o "$work/body" -A "$agent" -b "$work/lost" -c "$work/lost" "$handed"
if grep -a -q "This link does not work any more" "$work/body"; then result ok "the link handed out works only once"; else result other "the link handed out works only once"; fi

# An account that no administrator has approved cannot sign in whatever its password, and signing in says only
# that it failed. Accounts carried over from an older site are often like that. The command says so, the pages
# behind the link say so, and with --approve the command approves the account as well.
link_for() { SITE_URL="$base/" yooper password-link "$@"; }
php "$here/unapprove-user.php" "$db" relative
link_for relative > "$work/link-text"
handed=$(grep -o "$base/login_register.php?action=resetpw&token=[0-9a-f]\{64\}" "$work/link-text")
if [ -n "$handed" ] && grep -q '! The account of "relative" is not approved yet' "$work/link-text"; then result ok "a link for an account that is not approved comes with a warning"
else result other "a link for an account that is not approved comes with a warning"; fi
rm -f "$work/lost"
curl -s -o "$work/body" -A "$agent" -b "$work/lost" -c "$work/lost" "$handed"
if grep -a -q "has not been approved by an administrator yet" "$work/body"; then result ok "the page behind that link says so before a password is chosen"; else result other "the page behind that link says so before a password is chosen"; fi
choose_password "${handed##*=}" "chosen-by-the-relative-1" "chosen-by-the-relative-1"
if grep -a -q "Your password has been changed" "$work/body" && grep -a -q "has not been approved by an administrator yet" "$work/body"; then result ok "and again once it is chosen"; else result other "and again once it is chosen"; fi
sign_in "$work/not-approved" relative "chosen-by-the-relative-1"
if signed_in "$work/not-approved"; then result other "an account that is not approved does not sign in"; else result ok "an account that is not approved does not sign in"; fi
php "$here/failed-sign-ins.php" "$db" relative --forget > /dev/null
link_for relative --approve > "$work/link-text"
if grep -q "It is now" "$work/link-text" && ! grep -q '^!' "$work/link-text"; then result ok "with --approve the command approves the account"; else result other "with --approve the command approves the account"; fi
if grep -a -q "cli - bin/yooper - User relative was approved on the command line" "$work/site/app/index/"pgv-*.log && grep -a -q "cli - bin/yooper - A link for choosing a new password was made for user relative" "$work/site/app/index/"pgv-*.log; then result ok "the site's log says who was approved and that a link was made, on the command line"
else result other "the site's log says who was approved and that a link was made, on the command line"; fi
sign_in "$work/audit" admin "set-on-the-command-line"
expect audit "auditlog.php" has "User relative was approved on the command line"
expect audit "auditlog.php" has "bin/yooper"
if grep -a -q "was changed through a link sent by mail" "$work/site/app/index/"pgv-*.log; then result other "the log does not call a link handed out one sent by mail"; else result ok "the log does not call a link handed out one sent by mail"; fi
if grep -a -E -q "[0-9a-f]{64}|chosen-by-the" "$work/site/app/index/"pgv-*.log; then result other "neither a link nor a password is in the log"; else result ok "neither a link nor a password is in the log"; fi
sign_in "$work/now-approved" relative "chosen-by-the-relative-1"
if signed_in "$work/now-approved"; then result ok "and the user signs in with the password they chose"; else result other "and the user signs in with the password they chose"; fi
link_for member > "$work/link-text"
if grep -q "approved" "$work/link-text"; then result other "a link for an approved account says nothing of approval"; else result ok "a link for an approved account says nothing of approval"; fi

# Moving a PhpGedView site over. The test site is made to look as 4.3.0 would have left it, then upgraded.
php "$here/make-site-old.php" "$db" "$work/site/app/index"
yooper upgrade-from-pgv --index="$work/site/app/index" > "$work/upgrade-look" 2>&1
if grep -q "Nothing has been changed" "$work/upgrade-look" && grep -q "would be carried over" "$work/upgrade-look" && [ -e "$work/site/app/index/pgv_changes.php" ]; then result ok "upgrade-from-pgv first reports, and changes nothing"
else result other "upgrade-from-pgv first reports, and changes nothing"; fi
yooper upgrade-from-pgv --index="$work/site/app/index" --apply > "$work/upgrade-done" 2>&1
if grep -q "The changes above have been made" "$work/upgrade-done" && grep -q "admin (administrator)" "$work/upgrade-done" && grep -q "sample.ged_conf.php: settings only" "$work/upgrade-done" && [ -s "$work/site/app/index/pgv_changes.json" ]; then result ok "upgrade-from-pgv --apply makes the changes"
else result other "upgrade-from-pgv --apply makes the changes"; fi
sign_in "$work/moved-old" admin "the-old-password"
if signed_in "$work/moved-old"; then result other "after the move, the old password does not sign in"; else result ok "after the move, the old password does not sign in"; fi
echo "set-after-the-move-1" | yooper set-password admin > /dev/null
php "$here/failed-sign-ins.php" "$db" admin --forget > /dev/null
sign_in "$work/moved" admin "set-after-the-move-1"
if signed_in "$work/moved"; then result ok "after the move, the administrator signs in with a password set on the server"
else result other "after the move, the administrator signs in with a password set on the server"; fi
curl -s -o "$work/body" -A "$agent" -b "$work/moved" -c "$work/moved" "$base/edit_changes.php"
if grep -a -q "I3" "$work/body" && ! grep -a -qE '(Warning|Deprecated|Notice|Fatal error)(</b>)?: ' "$work/body"; then result ok "after the move, the pending edit from the old site is there to accept"
else result other "after the move, the pending edit from the old site is there to accept"; fi
# The upgrade leaves the old site's pending edits in a data file; the site takes them into its database the first
# time an editor loads a page, and does so once.
curl -s -o "$work/body" -A "$agent" -b "$work/moved" -c "$work/moved" "$base/edit_changes.php"
if [ "$(php "$here/pending-changes.php" "$db" I3)" = 1 ] && [ ! -e "$work/site/app/index/pgv_changes.json" ] \
  && [ -s "$work/site/app/index/pgv_changes.json.carried-over" ]; then result ok "and it is in the database once, with the file it came in put aside"
else result other "and it is in the database once, with the file it came in put aside"; fi
check moved "individual.php?pid=I1"
check moved "index.php"
# PhpGedView's tables were MyISAM, which keeps no transactions; the first page after the move makes them InnoDB.
# SQLite has no engine per table, so there the check has nothing to look at and says so.
engines=$(php "$here/kept.php" "$db" not-innodb)
if [ "$engines" = 0 ]; then result ok "after the move, every table of the site is InnoDB"
elif [ "$engines" = sqlite ]; then result ok "after the move, every table of the site is InnoDB (on SQLite there are no engines to look at)"
else result other "after the move, every table of the site is InnoDB ($engines are not)"; fi

# The tree's settings were a PHP file that PhpGedView wrote and ran. The one the old site left is read as text
# the first time the tree's settings are wanted, and they are kept in the database from then on.
expect visitor "index.php" has "carried over from the old site"
rm "$work/site/app/index/sample.ged_conf.php"
expect visitor "index.php" has "carried over from the old site"
# A settings file with anything in it but settings is not run and not used. Until an administrator saves the
# tree's settings, it has the program's defaults with everything behind a sign-in.
old_settings() { php "$here/old-settings-file.php" "$db" "$work/site/app/index" "$1"; }
{ grep -v '^?>' "$here/../app/config_gedcom.php"; echo "file_put_contents(__DIR__ . '/settings-ran', 'x');"; } > "$work/hostile_conf.php"
old_settings "$work/hostile_conf.php"
yooper upgrade-from-pgv --index="$work/site/app/index" > "$work/upgrade-look" 2>&1
if grep -q "! sample.ged_conf.php holds more than settings" "$work/upgrade-look"; then result ok "upgrade-from-pgv points out a settings file with code in it"
else result other "upgrade-from-pgv points out a settings file with code in it"; fi
went=$(followed visitor indilist.php)
if [ "$went" = "200 $base/login.php?url=indilist.php" ]; then result ok "a tree whose settings file has code in it is behind a sign-in"
else result other "a tree whose settings file has code in it is behind a sign-in: $went"; fi
if [ ! -e "$work/site/app/index/settings-ran" ] && grep -a -q "Settings of tree .* cannot be read" "$work/site/app/index/"pgv-*.log; then result ok "the code in that file did not run, and the log says the settings could not be read"
else result other "the code in that file did not run, and the log says the settings could not be read"; fi
check moved "index.php"
old_settings --none
went=$(followed visitor indilist.php)
if [ "$went" = "200 $base/indilist.php" ]; then result ok "without that file the tree is open again"; else result other "without that file the tree is open again: $went"; fi

# A tree's privacy settings were a PHP file that PhpGedView wrote and ran. Left behind by the old site, it is read
# as text the first time the tree's settings are wanted, and they are kept in the database from then on. The file
# here was written by the old settings page: names of the living for members only, one living person shown to
# all, one dead person to administrators only.
index="$work/site/app/index"
old_privacy() { php "$here/old-privacy-file.php" "$db" "$index" "$1"; }
old_privacy "$here/fixtures/customised_priv.php.txt"
yooper upgrade-from-pgv --index="$index" > "$work/upgrade-look" 2>&1
if grep -q "sample.ged_priv.php: privacy settings only" "$work/upgrade-look"; then result ok "upgrade-from-pgv takes the old privacy file for what it is"
else result other "upgrade-from-pgv takes the old privacy file for what it is"; fi
expect visitor "individual.php?pid=I8" lacks "Erik Peterson"
expect visitor "individual.php?pid=I9" has "July 1979"
expect visitor "individual.php?pid=I2" lacks "June 1886"
expect visitor "individual.php?pid=I11" has "Björn Åkerström"
# From here on the file is not looked at: without it, the settings are still the ones it held.
rm "$index/sample.ged_priv.php"
expect visitor "individual.php?pid=I8" lacks "Erik Peterson"

# A privacy file with anything in it but settings is not run and not used, and until an administrator saves the
# tree's settings only administrators are shown anything of the tree. An editor of the old site could not write
# this file, but whoever could write to its index folder could.
{ grep -v '^?>' "$here/fixtures/customised_priv.php.txt"; echo "file_put_contents(__DIR__ . '/it-ran', 'x');"; } > "$work/hostile_priv.php"
old_privacy "$work/hostile_priv.php"
yooper upgrade-from-pgv --index="$index" > "$work/upgrade-look" 2>&1
if grep -q "! sample.ged_priv.php is not a privacy file as PhpGedView writes one" "$work/upgrade-look"; then result ok "upgrade-from-pgv points out a privacy file with code in it"
else result other "upgrade-from-pgv points out a privacy file with code in it"; fi
# The whole date as the page writes it: four digits alone also turn up by chance in the tokens a page carries.
expect visitor "individual.php?pid=I11" lacks "about 1850"
expect visitor "individual.php?pid=I11" lacks "Björn Åkerström"
expect moved "individual.php?pid=I11" has "about 1850"
if [ ! -e "$index/it-ran" ] && grep -a -q "Privacy settings of tree .* cannot be read" "$index/"pgv-*.log; then result ok "the code in that file did not run, and the log says the settings could not be read"
else result other "the code in that file did not run, and the log says the settings could not be read"; fi
old_privacy --none
expect visitor "individual.php?pid=I11" has "about 1850"

# A tree is deleted only by a form sent by POST. PhpGedView deleted one from a link: the whole tree, for
# whoever followed an address while signed in as an administrator. This is the last thing asked of this site.
curl -s -o "$work/body" -A "$agent" -b "$work/moved" -c "$work/moved" "$base/editgedcoms.php?action=delete&ged=sample.ged"
curl -s -o "$work/body" -A "$agent" -b "$work/moved" -c "$work/moved" --data "action=delete" "$base/editgedcoms.php?ged=sample.ged"
curl -s -o "$work/body" -A "$agent" -b "$work/moved" -c "$work/moved" "$base/editgedcoms.php"
if grep -a -q "post_action('editgedcoms.php?ged=sample.ged', 'delete')" "$work/body" && ! grep -a -q "editgedcoms.php?action=delete" "$work/body" && no_errors; then result ok "an address that asks for a tree to be deleted, or a form without the session's token, deletes none"
else result other "an address that asks for a tree to be deleted, or a form without the session's token, deletes none"; fi
curl -s -o "$work/body" -A "$agent" -b "$work/moved" -c "$work/moved" --data-urlencode "csrf=$(token "$work/moved")" --data "action=delete" "$base/editgedcoms.php?ged=sample.ged"
curl -s -o "$work/body" -A "$agent" -b "$work/moved" -c "$work/moved" "$base/editgedcoms.php"
if ! grep -a -q "sample.ged" "$work/body" && no_errors; then result ok "the form with the token deletes it"
else result other "the form with the token deletes it"; fi

# A site that has not been told its own address mails no password link: the only address it could put in one is
# the one the request names. A second site, started without SITE_URL, shows that.
kill $server 2>/dev/null
DB_NAME="${unnamed_name:-${DB_NAME:-}}" SITE_URL='' "$here/serve.sh" "$port" "$work/unnamed" >"$work/unnamed.log" 2>&1 &
server=$!
for _ in $(seq 50); do curl -s -o /dev/null "$base/GPL.txt" && break; sleep 0.2; done
if DB_NAME="${unnamed_name:-${DB_NAME:-}}" php "$here/provision.php" "$base" "$work/unnamed/app" > /dev/null 2>&1; then
  rm -f "$work/lost"
  csrf=$(token "$work/lost")
  curl -s -o "$work/body" -A "$agent" -b "$work/lost" -c "$work/lost" --data "user_name=admin&action=requestpw&csrf=$csrf" "$base/login_register.php"
  if grep -a -q "a message has been sent" "$work/body" && ! grep -a -q "resetpw" "$work/unnamed/mail" 2>/dev/null && grep -a -q "the site's own address is not set" "$work/unnamed/app/index/"pgv-*.log; then
    result ok "a site that does not know its own address mails no password link, and its log says why"
  else result other "a site that does not know its own address mails no password link, and its log says why"; fi
else result other "a second site, without an address of its own, could not be set up"; fi

# The site's settings come from its environment and are checked. With one it cannot be run with, the site does
# not start: every page says which setting, and does not repeat what it was set to.
kill $server 2>/dev/null
SMTP_SECURITY='starttls-from-a-test' "$here/serve.sh" "$port" "$work/misset" >"$work/misset.log" 2>&1 &
server=$!
for _ in $(seq 50); do curl -s -o /dev/null "$base/GPL.txt" && break; sleep 0.2; done
for page in index.php login.php admin.php; do
  code=$(curl -s -m 120 -A "$agent" -o "$work/body" -w '%{http_code}' "$base/$page")
  if [ "$code" = 503 ] && grep -a -q "SMTP_SECURITY must be tls, ssl or none" "$work/body" && ! grep -a -q "starttls-from-a-test" "$work/body" \
    && ! grep -a -q -E 'Fatal error|Warning|Deprecated|ERROR [0-9]+:' "$work/body"; then result ok "with a setting it cannot run with, $page names the setting and not its value"
  else result other "with a setting it cannot run with, $page names the setting and not its value ($code)"; fi
done

# Nothing went wrong that no page showed. The checks above read pages; an error PHP reports while a page is
# being sent to a form's target, or before its header, is in no page. PHP's built-in server writes each to its
# output, and the program writes each to the site's log.
unseen=$( { cat "$work"/*.log | grep -a -o 'PHP \(Warning\|Deprecated\|Notice\|Fatal error\|Parse error\):.*' | sed "s|$work/[a-z]*/||"
  cat "$work"/*/app/index/pgv-*.log | grep -a -o 'ERROR [0-9]*:.*'; } | sort | uniq -c | sort -rn)
if [ -z "$unseen" ]; then result ok "the servers' output and the sites' logs hold no PHP error"
else result other "the servers' output and the sites' logs hold no PHP error"; report "$unseen"; fi

# Repeat the failures at the end, where they are easy to find.
grep "^FAIL" "$log" || true
echo "$pass passed, $fail failed"
[ "$fail" -eq 0 ]
