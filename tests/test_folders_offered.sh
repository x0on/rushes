#!/bin/sh
# Folders to describe: the box offers the archive's folders (and a kept drive's) from the search catalogue, each
# with its videos and whether it is on the list; Rushes' own folders are never offered. Choose folder… walks the
# same list by clicking. (0.13.54 dropped the Mac's own folder window, which read every file of a big folder over
# the network before the page heard anything; it took the button with it, which 0.13.58 put back.)
# Run: sh tests/test_folders_offered.sh (PHPBIN=…)
set -u
HERE=$(cd "$(dirname "$0")/.." && pwd)
PHP=${PHPBIN:-php}
R=$(mktemp -d); trap 'kill $(cat "$R/pid" 2>/dev/null) 2>/dev/null; rm -rf "$R"' EXIT
A="$R/Share"; W="$R/web"; D="$R/Volumes/Films"
mkdir -p "$W" "$A/_rushes" "$A/VIDEOS/Meadow Park/2024" "$A/VIDEOS/Harbor Office/2019/Day 1" "$A/VIDEOS/Picnic Shelter" "$A/PROXIES/VIDEOS/Meadow Park" "$D/Gala/Cam A"
cp -r "$HERE/app/." "$W/"
printf '{"name":"Rushes","archive":{"local":"%s","web":"%s","runs_on":"mac"},"helper":{"mode":"built_in"},"sources":[{"label":"Films","path":"%s","how":"in_place"}]}\n' "$A" "$W" "$D" > "$W/settings.json"
printf '[{"source":"%s","name":"Films","id":"UUID-1","path":"%s","connected":true,"seen":1}]\n' "$D" "$D" > "$W/drives.json"
: > "$W/manifest.tsv"
for f in "$A/VIDEOS/Meadow Park/2024/a.mov" "$A/VIDEOS/Meadow Park/2024/b.mov" "$A/VIDEOS/Harbor Office/2019/Day 1/c.mxf" \
         "$A/VIDEOS/Picnic Shelter/d.mp4" "$A/PROXIES/VIDEOS/Meadow Park/a.mp4" "$A/_rushes/e.mov" "$D/Gala/Cam A/C001.mov"; do
  printf 'x' > "$f"; printf '%s\t%s\n' 1 "$f" >> "$W/manifest.tsv"
done
cut -f2 "$W/manifest.tsv" > "$W/index.txt"
(cd "$R" && exec "$PHP" -S 127.0.0.1:18671 -t "$W" "$HERE/app/router.php" > "$R/srv.log" 2>&1 & echo $! > "$R/pid"); sleep 1.5
U=http://127.0.0.1:18671
ok() { echo "PASS $1"; }
no() { echo "FAIL $1"; tail -5 "$R/srv.log" "$W/php-errors.log" 2>/dev/null; exit 1; }
# the archive's switch off (on by default since 0.18.26): this test is about what is offered, not what goes on by itself
printf '{"":{"on":0,"out":[]}}' > "$W/prepare-auto.json"
curl -s "$U/db/import.php?part=web&force=1" > /dev/null
curl -s -d pass=rushes -d action=prepare --data-urlencode "path=VIDEOS/Meadow Park" "$U/db/analyze.php" > /dev/null
F=$(curl -s -G -d pass=rushes -d folders=1 "$U/db/analyze.php")
echo "$F" | D="$D" python3 -c '
import json, os, sys
f = {x["folder"]: x for x in json.load(sys.stdin)["folders"]}
d = os.environ["D"]
assert f["VIDEOS/Meadow Park"]["on"] == "yes" and f["VIDEOS/Meadow Park"]["videos"] == 2, f
assert f["VIDEOS/Meadow Park/2024"]["on"] == "yes", "inside a folder on the list: on it too"
assert f["VIDEOS"]["on"] == "part" and f["VIDEOS"]["videos"] == 4, f["VIDEOS"]
assert f["VIDEOS/Harbor Office"]["on"] == "" and "VIDEOS/Harbor Office/2019/Day 1" not in f, "three deep, no more"
assert f["VIDEOS/Harbor Office/2019"]["videos"] == 1
assert not any(k.startswith(("PROXIES", "_rushes")) for k in f), "Rushes own folders are never offered"
assert f[d + "/Gala"]["videos"] == 1 and f[d + "/Gala/Cam A"]["on"] == "", "a kept drive: by its full path"
' && ok "the folders offered: counted from Search, marked on the list or not, Rushes' own left out" || no "folders: $F"
P=$(cat "$W/db/admin.php")
# A folder is added by clicking, never only by typing (0.13.58), in one window (0.18.29: quick buttons, a chooser and
# a box to type in stood side by side); what went for good is the Mac's own folder window, which read a whole folder first
case "$P" in *webkitdirectory*) no "the Mac's folder window is gone" ;; *'id="prepChoose"'*'data-add="'*) ok "+ Add folder walks the offered folders by clicking, without the Mac's window" ;; *) no "no way to add a folder by clicking" ;; esac
case "$P" in *'id="prepPath"'*|*'id="prepMissing"'*) no "a second way to add a folder" ;; *'id="adFind"'*) ok "and finds one by its name, in the same window" ;; *) no "no Find" ;; esac
# Not now: a folder left alone on purpose is not named among what needs a person, for a month; still offered
curl -s -d pass=rushes -d action=notnow --data-urlencode "path=VIDEOS/Picnic Shelter" "$U/db/analyze.php" | grep -q '"ok":"notnow"' || no "notnow"
curl -s -d pass=rushes -d action=notnow --data-urlencode "path=../etc" "$U/db/analyze.php" | grep -q error || no "notnow takes only a folder it offers"
curl -s -G -d pass=rushes -d folders=1 "$U/db/analyze.php" | python3 -c '
import json, sys
f = {x["folder"]: x for x in json.load(sys.stdin)["folders"]}
assert f["VIDEOS/Picnic Shelter"]["later"] and f["VIDEOS/Picnic Shelter"]["on"] == "" and not f["VIDEOS/Harbor Office"]["later"], f' || no "later"
python3 - "$W/prepare-notnow.json" <<'PY'
import json, sys, time
t = json.load(open(sys.argv[1]))["VIDEOS/Picnic Shelter"]; assert 29 * 86400 < t - time.time() < 31 * 86400
json.dump({"VIDEOS/Picnic Shelter": int(time.time()) - 5}, open(sys.argv[1], "w"))
PY
curl -s -G -d pass=rushes -d folders=1 "$U/db/analyze.php" | grep -q '"later":true' && no "said again after a month" || ok "Not now: left alone for a month, then said again"
# The "not on the list yet" row: the page's own code, run on two layouts (this archive, and one with no VIDEOS level)
cat > "$R/row.js" <<'JS'
const src = require('fs').readFileSync(process.argv[2], 'utf8');
const a = src.indexOf('const upOf ='), b = src.indexOf('\nasync function prepFolders()', a);
const split = new Function(src.slice(a, b) + '; return prepSplit;')();
const row = f => split(f).off.map(x => x.folder).join('|');
const r1 = row(JSON.parse(process.argv[3]).folders);
if (r1 !== 'VIDEOS/Harbor Office|VIDEOS/Picnic Shelter') throw new Error('row: ' + r1);
const flat = [ {folder: 'Harbor', videos: 9, on: 'part'}, {folder: 'Harbor/2023', videos: 4, on: ''}, {folder: 'Harbor/2024', videos: 5, on: 'yes'},
               {folder: 'Parks', videos: 3, on: ''}, {folder: 'Parks/2024', videos: 3, on: ''} ];
if (row(flat) !== 'Harbor/2023|Parks') throw new Error('flat row: ' + row(flat));
if (row(flat.map(x => Object.assign({}, x, { on: 'yes' }))) !== '') throw new Error('all');
console.log('ok');
JS
O=$(node "$R/row.js" "$W/db/admin.php" "$F" 2>&1)
[ "$O" = ok ] && ok "what is not on the list: a partly listed folder looked into, never a row of 2024s, nothing when all are" || no "row: $O"
