#!/bin/sh
# Places (0.18.6; db/places.php, search.php place=, runner.py places_pass): where footage was shot, from the
# location a drone or a phone wrote in its file. The runner reads it; Rushes gathers the spots; a person names
# them; a named place is a filter in Search and a name among the words. Run: sh tests/test_places.sh (PHPBIN=…)
set -u
HERE=$(cd "$(dirname "$0")/.." && pwd)
PHP=${PHPBIN:-php}
R=$(mktemp -d); trap 'kill $(cat "$R/pid" 2>/dev/null) 2>/dev/null; rm -rf "$R"' EXIT
A="$R/Archive"; W="$R/web"
mkdir -p "$W" "$A/_rushes"
cp -r "$HERE/app/." "$W/"
printf '{"name":"Rushes","archive":{"local":"%s","web":"%s"},"helper":{"mode":"built_in"},"access":{"password":"rushes"}}\n' "$A" "$W" > "$W/settings.json"
f() { mkdir -p "$(dirname "$A/$1")"; printf '%s' "$1" > "$A/$1"; }
f "Parks/2024/Central Park Drone/DJI_0001.MP4"; f "Parks/2024/Central Park Drone/DJI_0002.MP4"; f "Parks/2025/Opening/IMG_1000.MOV"
f "Parks/2023/Legacy/DJI_0009.MP4"; f "Parks/2024/Central Park Drone/A001C001.MXF"; f "Parks/2024/Pocket/DJI_20250101_0001_D.MP4"; f "Parks/2024/No GPS/IMG_2000.MOV"
find "$A" -type f | sort | while IFS= read -r p; do printf '%s\t%s\n' "$(wc -c < "$p" | tr -d ' ')" "$p"; done > "$W/manifest.tsv"
cut -f2 "$W/manifest.tsv" > "$W/index.txt"
(cd "$R" && exec "$PHP" -d output_buffering=0 -S 127.0.0.1:18674 -t "$W" "$HERE/app/router.php" > "$R/srv.log" 2>&1 & echo $! > "$R/pid"); sleep 1.5
U=http://127.0.0.1:18674
ok() { echo "PASS $1"; }
no() { echo "FAIL $1"; tail -5 "$R/srv.log" "$W/php-errors.log" "$R/web/php-errors.log" 2>/dev/null | cut -c1-400; exit 1; }
curl -s "$U/db/import.php?part=web&force=1" > /dev/null
# the Osmo Pocket says what it is in the file (the media ledger has it): a DJI with no GPS
python3 - "$W/rushes.sqlite" "$A" <<'PY' || no "the catalogue is filled"
import sqlite3, sys
db = sqlite3.connect(sys.argv[1])
db.execute("INSERT INTO media (file_id, camera) VALUES ((SELECT id FROM files WHERE path = ?), 'DJI OsmoPocket3')", (sys.argv[2] + "/Parks/2024/Pocket/DJI_20250101_0001_D.MP4",))
db.commit()
PY
curl -s -c "$R/cj" -d _pass=rushes "$U/db/admin.php" > /dev/null
SIGN() { curl -s -b "$R/cj" "$@"; }
[ "$(curl -s -o /dev/null -w '%{http_code}' "$U/db/places.php")" = 403 ] && ok "the places are for someone signed in" || no "unsigned list"
T=$(SIGN "$U/db/places.php?todo=1")
[ "$(echo "$T" | sed "s#$A/##" | tr '\n' '|')" = "Parks/2023/Legacy/DJI_0009.MP4|Parks/2024/Central Park Drone/DJI_0001.MP4|Parks/2024/Central Park Drone/DJI_0002.MP4|Parks/2024/No GPS/IMG_2000.MOV|Parks/2025/Opening/IMG_1000.MOV|" ] \
  && ok "what the runner is asked to read: what a drone or a phone made; not a camera's clip, not an Osmo Pocket's" || no "todo: $T"
T=$(SIGN "$U/db/places.php?todo=1&after=$(python3 -c 'import sys, urllib.parse as u; print(u.quote(sys.argv[1]))' "$A/Parks/2024/Central Park Drone/DJI_0002.MP4")")
[ "$(echo "$T" | wc -l | tr -d ' ')" = 2 ] && ok "from where the last look stopped" || no "after: $T"
# what the runner writes (runner.py places_pass): path, latitude, longitude; both empty when the file has none
{ printf '%s\t25.8100\t-80.3400\n' "$A/Parks/2024/Central Park Drone/DJI_0001.MP4"; printf '%s\t25.8105\t-80.3410\n' "$A/Parks/2024/Central Park Drone/DJI_0002.MP4"
  printf '%s\t25.8112\t-80.3395\n' "$A/Parks/2025/Opening/IMG_1000.MOV"; printf '%s\t25.8450\t-80.3780\n' "$A/Parks/2023/Legacy/DJI_0009.MP4"
  printf '%s\t\t\n' "$A/Parks/2024/No GPS/IMG_2000.MOV"; } > "$W/gps.tsv"
L=$(SIGN "$U/db/places.php");
echo "$L" | python3 -c '
import json, sys; d = json.load(sys.stdin)
assert d["read"] == 5 and d["with"] == 4 and d["todo"] == 0 and d["named"] == [], d
s = d["spots"]; assert [x["n"] for x in s] == [3, 1], s                       # three within 300 m of each other; one 4 km away
assert s[0]["folders"][0] == "Central Park Drone" and abs(s[0]["lat"] - 25.81) < 0.01 and s[1]["folders"] == ["Legacy"], s
' && ok "read in: files shot close together are one spot, the biggest first, each with the folders it is known by" || no "spots: $L"
[ -z "$(SIGN "$U/db/places.php?todo=1")" ] && ok "a file read once is not asked for again, one with no location too" || no "asked again"
N=$(SIGN -d "name=Central,  Park" -d lat=25.81 -d lon=-80.34 "$U/db/places.php")
case "$N" in *'"ok":true'*'3 files shot there'*) ok "a spot is named, and says how much footage that is" ;; *) no "name: $N" ;; esac
case "$(SIGN -d name=Nowhere -d lat=10 -d lon=10 "$U/db/places.php")" in *'No footage was shot there'*) ok "a point where nothing was shot is not a place" ;; *) no "nowhere" ;; esac
case "$(SIGN -d name= -d lat=25.81 -d lon=-80.34 "$U/db/places.php")" in *'needs a name'*) ok "a place needs a name" ;; *) no "empty name" ;; esac
[ "$(curl -s -o /dev/null -w '%{http_code}' -d name=X -d lat=25.81 -d lon=-80.34 "$U/db/places.php")" = 403 ] && ok "not named by someone who is not signed in" || no "unsigned name"
L=$(SIGN "$U/db/places.php");
echo "$L" | python3 -c '
import json, sys; d = json.load(sys.stdin)
assert [(x["name"], x["n"]) for x in d["named"]] == [("Central Park", 3)] and [x["n"] for x in d["spots"]] == [1], d
' && ok "named: it leaves the spots to name" || no "after naming: $L"
S=$(curl -s "$U/db/search.php?facets=1")
echo "$S" | python3 -c 'import json, sys; assert json.load(sys.stdin)["places"] == [{"name": "Central Park", "n": 3}]' && ok "Search offers it as a Place" || no "facets: $S"
q() { curl -s "$U/db/search.php?$1" | python3 -c 'import json, sys; d = json.load(sys.stdin); print(d["total"], ",".join(sorted(r["name"] for r in d["rows"])), "|".join(d.get("placeq", [])), "|".join(sorted({r["place"] or "-" for r in d["rows"]})))'; }
[ "$(q 'q=&place=Central+Park')" = "3 DJI_0001.MP4,DJI_0002.MP4,IMG_1000.MOV  Central Park" ] && ok "the Place filter: the footage shot there, each saying so" || no "filter: $(q 'q=&place=Central+Park')"
for i in 1 2 3; do [ "$(q 'q=central+park+img')" = "1 IMG_1000.MOV Central Park Central Park" ] && break; sleep 1; done    # the words' index may be a moment behind on a busy machine
[ "$(q 'q=central+park+img')" = "1 IMG_1000.MOV Central Park Central Park" ] && ok "a place typed among the words is that place; the rest is searched as ever" || no "typed: $(q 'q=central+park+img')"
[ "$(q 'q=&place=Central+Park&kind=image')" = "0   " ] && ok "with the other filters" || no "with kind"
# footage that arrives later from the same spot has the name at once
printf '%s\t25.8102\t-80.3402\n' "$A/Parks/2024/Central Park Drone/A001C001.MXF" >> "$W/gps.tsv"
curl -s "$U/db/import.php?part=web" > /dev/null
[ "$(q 'q=&place=Central+Park' | cut -d' ' -f1)" = 4 ] && ok "footage read later from the same spot has the name at once" || no "later"
N=$(SIGN -d "name=central park" -d lat=25.845 -d lon=-80.378 "$U/db/places.php")
[ "$(q 'q=&place=Central+Park' | cut -d' ' -f1)" = 5 ] && ok "two spots given one name are one place, in the letters it was first given" || no "joined: $N"
F=$(SIGN -d "forget=Central Park" "$U/db/places.php")
case "$F" in *'"ok":true'*) [ "$(curl -s "$U/db/search.php?facets=1" | python3 -c 'import json,sys; print(len(json.load(sys.stdin)["places"]))')" = 0 ] && [ "$(SIGN "$U/db/places.php" | python3 -c 'import json,sys; d = json.load(sys.stdin); print(len(d["named"]), sum(x["n"] for x in d["spots"]))')" = "0 5" ] && ok "a name taken off: gone from Search, the spots are back to be named" || no "forget left it" ;; *) no "forget: $F" ;; esac
grep -q "Named a place: Central Park" "$W/activity.tsv" && ok "naming is in the record" || no "activity"
echo "places: all checks pass"
