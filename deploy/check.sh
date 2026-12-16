#!/usr/bin/env bash
# Quick check of a running demo: bash deploy/check.sh https://your-site.onrender.com
set -euo pipefail
site=${1%/}
json=(-H 'Content-Type: application/json' -H 'Accept: application/json')
field() { sed -n "s/.*\"$1\":\"\([^\"]*\)\".*/\1/p"; }

curl -sf "$site/" | grep -q '<div id="root">' && echo "app: ok"
# The built app must call /api on its own address (Git Bash on Windows can turn "/api" into a folder path).
script=$(curl -sf "$site/" | grep -o "assets/index-[^\"]*\.js" | head -1)
curl -sf "$site/$script" | grep -E "[\"'\`]/api[\"'\`]\.replace" >/dev/null && echo "app calls its own API: ok" || { echo "app calls the wrong API address"; exit 1; }
curl -sf "$site/manifest.webmanifest" | grep -q '"standalone"' && echo "manifest: ok"
curl -sf "$site/sw.js" | grep -q 'fitsync-shell' && echo "service worker: ok"

for who in athlete@example.test trainer@example.test nutritionist@example.test owner@example.test admin@fitsync.test; do
  code=$(curl -sf "$site/api/login" "${json[@]}" -d "{\"login\":\"$who\",\"password\":\"DemoPassword!123\"}" | field dev_code)
  token=$(curl -sf "$site/api/otp/verify" "${json[@]}" -d "{\"email\":\"$who\",\"purpose\":\"login\",\"code\":\"$code\"}" | field token)
  curl -sf "$site/api/dashboard" "${json[@]}" -H "Authorization: Bearer $token" >/dev/null && echo "$who: ok"
  if [ "$who" = athlete@example.test ]; then
    curl -sf "$site/api/workouts/stats" "${json[@]}" -H "Authorization: Bearer $token" | grep -q '"goal":3' && echo "workouts: ok"
    status=$(curl -s -o /dev/null -w '%{http_code}' -X PUT "$site/api/me/password" "${json[@]}" -H "Authorization: Bearer $token" -d '{}')
    [ "$status" = 403 ] && echo "demo accounts are protected: ok"
  fi
done
