#!/usr/bin/env bash
set -euo pipefail
root=${1:?overlay directory}
mode=${2:---install}
case "$mode" in --check-only|--install) ;; *) exit 2;; esac
test "$FTP_SERVER" = ns800.seeoux.com
test -n "$FTP_USERNAME" && test -n "$FTP_PASSWORD"
ftp=(curl --fail --silent --show-error --ssl-reqd --ftp-create-dirs --connect-timeout 20 --max-time 90 --user "$FTP_USERNAME:$FTP_PASSWORD")
base="ftp://$FTP_SERVER:21/"
backup=$(mktemp -d)
chmod 700 "$backup"
: > "$backup/existing"
: > "$backup/created"
: > "$backup/touched"
restore() {
  rc=$?
  trap - EXIT
  if [ "$rc" -ne 0 ]; then
    failed=0
    while IFS= read -r f; do
      if grep -Fxq "$f" "$backup/existing"; then
        "${ftp[@]}" --upload-file "$backup/$f" "$base$f" || failed=1
      else
        "${ftp[@]}" --quote "DELE /$f" --output /dev/null "$base" || failed=1
      fi
    done < "$backup/touched"
    if [ "$failed" = 1 ]; then echo "::error::Rollback incomplete; manual recovery required"; fi
  fi
  rm -rf "$backup"
  exit "$rc"
}
trap restore EXIT
check() {
  for p in / /backend/ /fcc/ /fcc/catalog-v1.php /fcc/comuni-fsg-v1.json; do
    code=$(curl -sS --max-time 25 -o /dev/null -w '%{http_code}' "https://staging.fotovoltaicopro.it$p")
    case "$code" in 401|403) ;; *) echo "::error::Unexpected staging protection $p: $code"; return 1;; esac
  done
}
check
"${ftp[@]}" --output "$backup/gate" "${base}fcc/fcc-app.inc.php"
grep -q 'FCC 0.3.33' "$backup/gate"
if [ "$mode" = --check-only ]; then
  echo 'Read-only staging preflight succeeded; no remote files written.'
  exit 0
fi
find "$root/public" -type f -printf '%P\n' | sort > "$backup/all"
awk '/(^|\/)\.htaccess$/ {print}' "$backup/all" > "$backup/order"
awk '!/(^|\/)\.htaccess$/ && !/(^|\/)(index\.(php|html)|fcc-access-core\.php)$/ {print}' "$backup/all" >> "$backup/order"
awk '!/(^|\/)\.htaccess$/ && /(^|\/)(index\.(php|html)|fcc-access-core\.php)$/ {print}' "$backup/all" >> "$backup/order"
while IFS= read -r f; do
  mkdir -p "$backup/$(dirname "$f")"
  if "${ftp[@]}" --output "$backup/$f" "$base$f"; then
    echo "$f" >> "$backup/existing"
  else
    rc=$?
    test "$rc" = 78 || exit "$rc"
    echo "$f" >> "$backup/created"
  fi
done < "$backup/order"
while IFS= read -r f; do
  if grep -Fxq "$f" "$backup/existing" && cmp -s "$root/public/$f" "$backup/$f"; then continue; fi
  echo "$f" >> "$backup/touched"
  "${ftp[@]}" --upload-file "$root/public/$f" "$base$f"
  "${ftp[@]}" --output "$backup/readback" "$base$f"
  cmp "$root/public/$f" "$backup/readback"
done < "$backup/order"
check
echo 'Staging file transfer verified. Authenticated FCC and editor smoke tests still required.'
