#!/bin/sh
# Nothing waits behind something else, and nothing opens empty (0.18.31). Tidy up stood blank for seconds: PHP keeps a
# session locked until a page is done, so every request of one browser waited for the slowest; and the page said nothing.
# Run: sh tests/test_no_waiting.sh (PHPBIN=…)
set -u
HERE=$(cd "$(dirname "$0")/.." && pwd); PHP=${PHPBIN:-php}; FAILED=0
R=$(mktemp -d); trap 'kill $(cat "$R/pid" 2>/dev/null) 2>/dev/null; rm -rf "$R"' EXIT
ok() { echo "PASS $1"; }; no() { echo "FAIL $1"; FAILED=1; }
W="$R/web"; mkdir -p "$W" "$R/A/_rushes"; cp -r "$HERE/app/." "$W/"
printf '{"name":"Rushes","archive":{"local":"%s","web":"%s"},"helper":{"mode":"built_in"}}\n' "$R/A" "$W" > "$W/settings.json"
printf '%s' "<?php require __DIR__ . '/db/auth.php'; session_begin(); \$_SESSION['rushes_in'] = true; \$_SESSION['rushes_gen'] = pass_gen();" > "$W/in.php"
printf '%s' "<?php require __DIR__ . '/db/auth.php'; echo signed_in() ? 'in' : 'out'; sleep(4); echo signed_in() ? ' in' : ' out';" > "$W/slow.php"
PORT=$((20000 + $$ % 20000)); U="http://127.0.0.1:$PORT"
(cd "$W" && PHP_CLI_SERVER_WORKERS=4 exec "$PHP" -S "127.0.0.1:$PORT" > /dev/null 2>&1) & echo $! > "$R/pid"
for i in 1 2 3 4 5 6 7 8 9 10; do curl -s "$U/in.php" > /dev/null && break; sleep 0.3; done
curl -s -c "$R/jar" "$U/in.php" > /dev/null
curl -s -b "$R/jar" "$U/slow.php" > "$R/slow" & S=$!
sleep 0.5; t0=$(date +%s); curl -s -b "$R/jar" "$U/db/browse.php?roots=1" > "$R/roots"; t1=$(date +%s); wait $S
grep -q '"roots"' "$R/roots" && [ $((t1 - t0)) -le 2 ] && ok "a slow request does not make the next one of the same browser wait" || no "it waited $((t1 - t0)) s: $(head -c 100 "$R/roots")"
[ "$(cat "$R/slow")" = "in in" ] && ok "and who is signed in stays known to the end of the page" || no "signed in: $(cat "$R/slow")"
curl -s -b "$R/jar" -c "$R/jar" -d _signout=1 "$U/db/admin.php" > /dev/null; curl -s -b "$R/jar" "$U/db/browse.php?roots=1" | grep -q "sign in" && ok "signing out still signs out" || no "still signed in after signing out"

# what a page fills later is grey lines until then: the box is really empty, and carries .load
D="$HERE/app"
has() { grep -q "class=\"[^\"]*load\"[^>]*id=\"$2\"[^>]*></div>\|id=\"$2\"[^>]*class=\"[^\"]*load\"[^>]*></div>" "$D/$1" || { no "$1: #$2 opens empty, with nothing said"; }; }
for id in pgLoad todo landed events anTools anTiles anLatest plSpots ppList dvHealth; do has db/admin.php $id; done
has structure.php fWins; has structure.php fqCard; has rescue.php rOut; has db/rail.php railDrives
grep -q '^\.load:empty::before' "$D/tokens.css" && grep -q '^\.load:empty::after { content: .Still waiting' "$D/tokens.css" && ok "a page still loading shows it, the same way everywhere, and says so after three seconds" || no "no loading look"
grep -q "if (!S) {.*Looking for cards" "$D/ingest.php" && ok "what is not known yet is not said to be missing" || no "Ingest says the helper is not running before it knows"
awk '/function show\(v\)/,/show\(v\);/' "$D/structure.php" | grep -q "v === 'drag' && !dragRead.*load()" && ! grep -q "show(v); load();" "$D/structure.php" && ok "Tidy up does not start File in's reading" || no "File in is read on every opening"
exit $FAILED
