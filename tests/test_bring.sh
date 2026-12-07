#!/bin/sh
# Bring in (0.18.5; db/tidy.php ?bring=, bring=1, bring_out=): folders of a drive kept where it is, copied into the
# archive, each where a person puts it. Rushes proposes a department and a year; nothing is asked of the helper
# until someone places a folder; a folder may leave the drive only once the helper says it is copied.
# Run: sh tests/test_bring.sh (PHPBIN=…)
set -u
HERE=$(cd "$(dirname "$0")/.." && pwd)
PHP=${PHPBIN:-php}
R=$(mktemp -d); trap 'kill $(cat "$R/pid" 2>/dev/null) 2>/dev/null; rm -rf "$R"' EXIT
A="$R/Archive"; W="$R/web"; D="$R/Volumes/Films"
mkdir -p "$W" "$A/_rushes" "$A/Parks & Recreation" "$A/POLICE" "$D"
cp -r "$HERE/app/." "$W/"
printf '{"name":"Rushes","archive":{"local":"%s","web":"%s"},"helper":{"mode":"built_in"},"sources":[{"label":"Films","path":"%s","how":"in_place"}],"organise":{"shape":"in_place","shelves":"/","departments":[{"name":"Parks & Recreation"},{"name":"Police Department","folder":"POLICE"}]},"access":{"password":"rushes"}}\n' "$A" "$W" "$D" > "$W/settings.json"
printf '[{"source":"%s","name":"Films","id":"UUID-1","path":"%s","connected":true,"seen":1}]\n' "$D" "$D" > "$W/drives.json"
: > "$W/manifest.tsv"; : > "$W/index.txt"
(cd "$R" && exec "$PHP" -d output_buffering=0 -S 127.0.0.1:18673 -t "$W" "$HERE/app/router.php" > "$R/srv.log" 2>&1 & echo $! > "$R/pid"); sleep 1.5
U=http://127.0.0.1:18673
ok() { echo "PASS $1"; }
no() { echo "FAIL $1"; tail -5 "$R/srv.log" "$W/php-errors.log" 2>/dev/null; exit 1; }
curl -s "$U/db/import.php?part=web&force=1" > /dev/null
mkdir -p "$D/PARKS/Kite Fest 2024/day 2" "$D/Gala"
printf e > "$D/Gala/e.mov"; touch -t 201906150000 "$D/Gala/e.mov"      # a clip from a camera whose clock was never set
printf p > "$D/Gala/gala.prproj"; touch -t 202607300000 "$D/Gala/gala.prproj"   # the project, saved when the job was made
python3 - "$W/rushes.sqlite" "$D" "$A" <<'PY' || no "the catalogue is filled"
import sqlite3, sys
db = sqlite3.connect(sys.argv[1]); D = sys.argv[2]
for rel, kind, size, year in (("PARKS/Kite Fest 2024/a.mov", "video", 100, "2024"), ("PARKS/Kite Fest 2024/day 2/b.mov", "video", 200, "2024"), ("PARKS/Kite Fest 2024/notes.txt", "other", 5, None),
                              ("PARKS/Niño & Año/c.mov", "video", 50, "2021"), ("PARKS/Niño & Año/d.mov", "video", 50, "2022"),
                              ("Gala/e.mov", "video", 300, "2023"), ("Gala/gala.prproj", "project", 1, None), ("loose.mov", "video", 7, None), ("_Recently Removed/_brought-in/x.mov", "video", 9, None)):
    db.execute("INSERT INTO files (path, name, ext, kind, bytes, year) VALUES (?, ?, ?, ?, ?, ?)", (D + "/" + rel, rel.rsplit("/", 1)[-1], rel.rsplit(".", 1)[1], kind, size, year))
db.execute("INSERT INTO files (path, name, ext, kind, bytes) VALUES (?, 'f.mov', 'mov', 'video', 1)", (sys.argv[3] + "/Parks & Recreation/2020/Old/f.mov",))
db.commit()
PY
get() { curl -s -d pass=rushes -G --data-urlencode "bring=$1" "$U/db/tidy.php" -X POST; }
T=$(curl -s -d pass=rushes "$U/db/tidy.php?bring=$(python3 -c 'import sys, urllib.parse as u; print(u.quote(sys.argv[1]))' "$D")")
echo "$T" | python3 -c '
import json, sys; d = json.load(sys.stdin); f = {x["name"]: x for x in d["folders"]}
assert set(f) == {"PARKS", "Gala"} and d["loose"] == 1 and d["up"] is None and d["drive"] == "Films", d
assert f["PARKS"]["dept"] == "Parks & Recreation" and f["PARKS"]["isdept"] and f["PARKS"]["n"] == 5 and f["PARKS"]["b"] == 405 and f["PARKS"]["v"] == 4, f["PARKS"]
assert f["Gala"]["dept"] == "" and f["Gala"]["year"] == "2026" and not f["Gala"]["asked"], f["Gala"]     # 0.18.8: the latest its files were worked on, not the oldest clip
assert d["depts"] == ["Parks & Recreation", "Police Department"] and d["was"] == [], d
' && ok "the drive's top: its folders with what is in them; one named as a department says so; Rushes' own folder is not offered" || no "top: $T"
T=$(curl -s -d pass=rushes "$U/db/tidy.php?bring=$(python3 -c 'import sys, urllib.parse as u; print(u.quote(sys.argv[1] + "/PARKS"))' "$D")")
echo "$T" | python3 -c '
import json, sys; d = json.load(sys.stdin); f = {x["name"]: x for x in d["folders"]}
assert set(f) == {"Kite Fest 2024", "Niño & Año"} and d["up"].endswith("/Films"), d
k = f["Kite Fest 2024"]; assert k["dept"] == "Parks & Recreation" and k["sure"] is False and not k["isdept"] and k["year"] == "2024" and k["n"] == 3, k
assert f["Niño & Año"]["year"] == "2022" and f["Niño & Año"]["n"] == 2, f["Niño & Año"]      # no year in the name, no file to date: the latest the catalogue has
' && ok "inside: each folder is proposed the department of the folder it is in, and its year (in its name, or the latest of its files)" || no "inside: $T"
[ "$(curl -s -o /dev/null -w '%{http_code}' "$U/db/tidy.php?bring=x")" = 403 ] && ok "not for someone who is not signed in" || no "unsigned"
ask() { curl -s -d pass=rushes -d bring=1 --data-urlencode "picks=$1" "$U/db/tidy.php"; }
K="$D/PARKS/Kite Fest 2024"
pick() { python3 -c 'import json, sys; print(json.dumps([dict(src=sys.argv[1], dept=sys.argv[2], year=sys.argv[3], name=sys.argv[4])]))' "$@"; }
case "$(ask "$(pick "$K" "Nowhere" 2024 "Kite Fest")")" in *'"error":"Pick a department'*) ok "a place that is not a department is refused" ;; *) no "dept" ;; esac
case "$(ask "$(pick "$K" "Parks & Recreation" 1066 "Kite Fest")")" in *'is not a year'*) ok "a year that is not one is refused" ;; *) no "year" ;; esac
case "$(ask "$(pick "$K" "Parks & Recreation" 2024 " .. ")")" in *'needs a name'*) ok "a name that is nothing is refused" ;; *) no "name" ;; esac
case "$(ask "$(pick "$A/Parks & Recreation/2020/Old" "Parks & Recreation" 2024 "Old")")" in *'is not a folder of a drive in Rushes'*) ok "a folder that is not on a drive in Rushes is refused" ;; *) no "outside" ;; esac
case "$(ask "$(pick "$D" "Parks & Recreation" 2024 "All")")" in *'is not a folder of a drive in Rushes'*) ok "a whole drive is not one folder: refused" ;; *) no "top" ;; esac
case "$(ask "$(pick "$D/PARKS/../Gala" "Parks & Recreation" 2024 "G")")" in *'is not a folder of a drive in Rushes'*) ok "no way round by .." ;; *) no "dotdot" ;; esac
[ ! -s "$W/ingest-queue.tsv" ] && [ ! -e "$W/bring.tsv" ] && ok "nothing was asked of the helper by any of those" || no "something was queued"
Q=$(ask "$(pick "$K" "Parks & Recreation" 2024 "Kite: Fest")")
INTO="$A/Parks & Recreation/2024/Kite Fest"
case "$Q" in *'"queued":1'*) [ "$(cat "$W/ingest-queue.tsv")" = "$(printf 'ingest\t%s\t%s' "$K" "$INTO")" ] && ok "placed: the helper is asked for that folder into that place (a name is made fit for a folder)" || no "queue: $(cat "$W/ingest-queue.tsv")" ;; *) no "ask: $Q" ;; esac
case "$(ask "$(pick "$K" "Police Department" 2024 "Again")")" in *'on the list already'*) ok "a folder waiting its turn is not asked for twice" ;; *) no "twice" ;; esac
case "$(curl -s -d pass=rushes --data-urlencode "bring_out=$K" "$U/db/tidy.php")" in *'not been copied into the archive whole yet'*) [ ! -e "$W/bring-out.tsv" ] && ok "it may not leave the drive before it is copied" || no "list written" ;; *) no "bring_out early" ;; esac
T=$(curl -s -d pass=rushes "$U/db/tidy.php?bring=$(python3 -c 'import sys, urllib.parse as u; print(u.quote(sys.argv[1] + "/PARKS"))' "$D")")
echo "$T" | python3 -c '
import json, sys; d = json.load(sys.stdin); f = {x["name"]: x for x in d["folders"]}
assert f["Kite Fest 2024"]["asked"] and len(d["was"]) == 1 and d["was"][0]["state"] == "waiting" and d["was"][0]["rel"] == "Parks & Recreation/2024/Kite Fest" and d["was"][0]["there"], d
' && ok "the drive's page says what was asked, and that it waits" || no "was: $T"
# the helper's word, as ingest.py writes it (history: when, kind, where it went, files, bytes, seconds, note)
printf '2026-12-07 10:00:00\tcopied\t%s\t3\t305\t2\t\n' "$INTO" >> "$W/ingest-history.tsv"
T=$(curl -s -d pass=rushes "$U/db/tidy.php?bring=$(python3 -c 'import sys, urllib.parse as u; print(u.quote(sys.argv[1]))' "$D")")
echo "$T" | python3 -c 'import json, sys; w = json.load(sys.stdin)["was"][0]; assert w["state"] == "copied" and w["files"] == 3, w' && ok "copied: said, with how many files" || no "copied: $T"
case "$(curl -s -d pass=rushes --data-urlencode "bring_out=$K" "$U/db/tidy.php")" in *'"ok":true'*) [ "$(cat "$W/bring-out.tsv")" = "$(printf '%s\t%s' "$K" "$INTO")" ] && ok "copied whole: it may leave the drive, and the runner is told which folder and where its copy is" || no "bring-out.tsv: $(cat "$W/bring-out.tsv")" ;; *) no "bring_out" ;; esac
# 0.18.11: asked again, it is not listed twice; the page is told it is leaving (the button gives way to that)
curl -s -d pass=rushes --data-urlencode "bring_out=$K" "$U/db/tidy.php" > /dev/null
[ "$(wc -l < "$W/bring-out.tsv")" -eq 1 ] && curl -s -d pass=rushes "$U/db/tidy.php?bring=$(python3 -c 'import sys, urllib.parse as u; print(u.quote(sys.argv[1]))' "$D")" | python3 -c 'import json, sys; w = json.load(sys.stdin)["was"]; assert [x["leaving"] for x in w if x["src"].endswith("Kite Fest 2024")] == [True], w' \
  && ok "asked to leave: listed once however often it is pressed, and the page says it is leaving" || no "leaving: $(cat "$W/bring-out.tsv")"
case "$(ask "$(pick "$D/Gala" "Parks & Recreation" 2024 "Kite Fest")")" in *'has copied into'*) ok "a place the helper has filled is not asked for again: another name" ;; *) no "same place" ;; esac
case "$(ask "$(pick "$D/Gala" "Police Department" 2023 "Gala")")" in *'"queued":1'*) grep -q "$(printf 'ingest\t%s/Gala\t%s/POLICE/2023/Gala' "$D" "$A")" "$W/ingest-queue.tsv" && ok "a department with a folder of its own takes it there" || no "queue 2: $(cat "$W/ingest-queue.tsv")" ;; *) no "gala" ;; esac
grep -q "folders\? of Films to be copied into the archive" "$W/activity.tsv" && ok "who asked is in the record" || no "activity: $(cat "$W/activity.tsv" 2>&1)"
# 0.18.8: a folder still waiting: its year changed, or not copied after all; never the one being copied now
G="$D/Gala"; fix() { curl -s -d pass=rushes --data-urlencode "bring_fix=$G" -d "year=$1" "$U/db/tidy.php"; }
printf 'phase\tcopying\nsource\t%s\n' "$G" > "$W/ingest-status.tsv"
case "$(fix 2026)" in *'being copied now'*) ok "the folder being copied now is not changed" ;; *) no "live: $(fix 2026)" ;; esac
printf 'phase\tidle\n' > "$W/ingest-status.tsv"
case "$(fix 1066)" in *'not a year'*) ok "a year that is not one is refused there too" ;; *) no "year" ;; esac
case "$(fix 2026)" in *'POLICE\/2026\/Gala'*|*'POLICE/2026/Gala'*) grep -q "$(printf 'ingest\t%s\t%s/POLICE/2026/Gala' "$G" "$A")" "$W/ingest-queue.tsv" && ! grep -q "POLICE/2023/Gala" "$W/ingest-queue.tsv" "$W/bring.tsv" && grep -q "POLICE/2026/Gala" "$W/bring.tsv" \
  && ok "a waiting folder's year is changed: the helper is asked for the new place, the old one is gone" || no "fix: $(cat "$W/ingest-queue.tsv" "$W/bring.tsv")" ;; *) no "fix: $(fix 2026)" ;; esac
case "$(curl -s -d pass=rushes --data-urlencode "bring_fix=$K" -d year=2025 "$U/db/tidy.php")" in *'copied already'*) ok "one that is copied is not changed" ;; *) no "copied" ;; esac
case "$(curl -s -d pass=rushes --data-urlencode "bring_drop=$G" "$U/db/tidy.php")" in *'"ok":true'*) ! grep -q "Gala" "$W/ingest-queue.tsv" "$W/bring.tsv" && grep -q "Kite Fest" "$W/bring.tsv" && [ -e "$G/e.mov" ] \
  && ok "Don't copy: off the helper's list and the page's, the others stay, the drive untouched" || no "drop: $(cat "$W/ingest-queue.tsv" "$W/bring.tsv")" ;; *) no "drop" ;; esac
case "$(ask "$(pick "$G" "Police Department" 2026 "Gala")")" in *'"queued":1'*) ok "and it can be asked for again" ;; *) no "again" ;; esac
echo "bring: all checks pass"
