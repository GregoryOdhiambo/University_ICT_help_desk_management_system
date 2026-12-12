#!/usr/bin/env bash
# =====================================================================
# UHMS API test script (cURL).  Usage:
#   BASE=http://localhost/UHMS_RegistrationNumber bash testing/api_tests.sh | tee testing/api_test_output.txt
# =====================================================================
BASE="${BASE:-http://localhost/UHMS_RegistrationNumber}"
ADMIN_JAR=$(mktemp); STUDENT_JAR=$(mktemp)

token_from_login_page() {  # $1 = cookie jar
  curl -s -c "$1" "$BASE/login.php" \
    | sed -n 's/.*name="csrf_token" value="\([^"]*\)".*/\1/p' | head -1
}
login() {  # $1 = jar, $2 = email, $3 = password
  local tok; tok=$(token_from_login_page "$1")
  curl -s -o /dev/null -b "$1" -c "$1" \
    --data-urlencode "csrf_token=$tok" --data-urlencode "email=$2" --data-urlencode "password=$3" \
    "$BASE/login.php"
}
show() { echo; echo "### $1"; shift; "$@"; echo; }

login "$ADMIN_JAR"   "admin@example.com"   "Admin123!"
login "$STUDENT_JAR" "student@example.com" "Student123!"

# CSRF token for the admin session is returned in the X-CSRF-Token response header
CSRF=$(curl -s -D - -o /dev/null -b "$ADMIN_JAR" "$BASE/api/tickets.php" \
  | tr -d '\r' | awk -F': ' 'tolower($1)=="x-csrf-token"{print $2}')

c() { curl -s -w '\nHTTP %{http_code}\n' "$@"; }

show "1. No session -> 401"                       c "$BASE/api/tickets.php"
show "2. Student session -> 403"                  c -b "$STUDENT_JAR" "$BASE/api/tickets.php"
show "3. Admin: GET all tickets -> 200"           c -b "$ADMIN_JAR" "$BASE/api/tickets.php"
show "4. Admin: GET ticket 1 -> 200"              c -b "$ADMIN_JAR" "$BASE/api/tickets.php?id=1"
show "5. Admin: GET ticket 9999 -> 404"           c -b "$ADMIN_JAR" "$BASE/api/tickets.php?id=9999"
show "6. Admin: GET id=abc -> 400"                c -b "$ADMIN_JAR" "$BASE/api/tickets.php?id=abc"
show "7. Admin: PATCH without CSRF -> 403"        c -X PATCH -b "$ADMIN_JAR" -H "Content-Type: application/json" -d '{"status":"Resolved"}' "$BASE/api/tickets.php?id=1"
show "8. Admin: PATCH invalid status -> 400"      c -X PATCH -b "$ADMIN_JAR" -H "Content-Type: application/json" -H "X-CSRF-Token: $CSRF" -d '{"status":"Closed"}' "$BASE/api/tickets.php?id=1"
show "9. Admin: PATCH ticket 1 -> Resolved (200)" c -X PATCH -b "$ADMIN_JAR" -H "Content-Type: application/json" -H "X-CSRF-Token: $CSRF" -d '{"status":"Resolved"}' "$BASE/api/tickets.php?id=1"
show "10. Admin: verify ticket 1 changed"         c -b "$ADMIN_JAR" "$BASE/api/tickets.php?id=1"
show "11. Admin: PATCH ticket 9999 -> 404"        c -X PATCH -b "$ADMIN_JAR" -H "Content-Type: application/json" -H "X-CSRF-Token: $CSRF" -d '{"status":"Open"}' "$BASE/api/tickets.php?id=9999"
show "12. Admin: DELETE method -> 405"            c -X DELETE -b "$ADMIN_JAR" -H "X-CSRF-Token: $CSRF" "$BASE/api/tickets.php?id=1"

# restore ticket 1 to its original state
curl -s -o /dev/null -X PATCH -b "$ADMIN_JAR" -H "Content-Type: application/json" -H "X-CSRF-Token: $CSRF" -d '{"status":"Open"}' "$BASE/api/tickets.php?id=1"
rm -f "$ADMIN_JAR" "$STUDENT_JAR"
