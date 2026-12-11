#!/bin/sh
# Activity: what happened and who did it (db/activity.php). The copier's record
# said in plain sentences, a pull made and downloaded with the name this browser
# was given, a switch turned, and names only for someone signed in.
# Run: sh tests/test_activity.sh (PHPBIN=… for another PHP)
set -u
HERE=$(cd "$(dirname "$0")/.." && pwd)
PHP=${PHPBIN:-php}
R=$(mktemp -d); trap 'kill $(cat "$R/pid" 2>/dev/null) 2>/dev/null; rm -rf "$R"' EXIT
A="$R/Drive"; W="$R/web"
mkdir -p "$W" "$A/_rushes" "$A/Parks"
cp -r "$HERE/app/." "$W/"
printf '{"name":"Rushes","archive":{"local":"%s","web":"%s"},"helper":{"mode":"built_in"}}\n' "$A" "$W" > "$W/settings.json"
printf 'clip' > "$A/Parks/a.mov"
mkdir -p "$A/Events"; printf 'clip' > "$A/Events/b.mov"
printf '4\t%s\n' "$A/Parks/a.mov" "$A/Events/b.mov" > "$W/manifest.tsv"; printf '%s\n' "$A/Parks/a.mov" "$A/Events/b.mov" > "$W/index.txt"
cat > "$W/ingest-history.tsv" <<'EOF'
2026-10-05 09:00	copied	/Volumes/CARD A014	12	64000000000	600
2026-10-05 09:30	copied	/Volumes/EMPTY	0	0	2
2026-10-05 10:00	checked	/Volumes/Drive/Parks	300	1000	60	2 differ from their fingerprint (a.mov …)
2026-10-05 11:00	uploaded	phone/x1	3	3000000	9	by Sam into Parks/2026
EOF
(cd "$R" && exec "$PHP" -d output_buffering=0 -S 127.0.0.1:18670 -t "$W" "$HERE/app/router.php" > /dev/null 2>&1 & echo $! > "$R/pid"); sleep 1.5
U=http://127.0.0.1:18670
ok() { echo "PASS $1"; }
no() { echo "FAIL $1"; exit 1; }
curl -s "$U/db/import.php?part=web&force=1" > /dev/null

[ "$(curl -s -o /dev/null -w '%{http_code}' "$U/db/activity.php")" = 403 ] && ok "names are not handed to anyone who is not signed in" || no "unsigned read"
curl -s -c "$R/cj" -d _pass=rushes "$U/db/admin.php" > /dev/null
# head.php: the name is said first, then kept in the browser
curl -s -b "$R/cj" -d action=hello -d "name=Ana M" "$U/db/activity.php" > /dev/null
printf '127.0.0.1\tFALSE\t/\tFALSE\t0\trushes_who\tAna%%20M\n' >> "$R/cj"     # the name head.php keeps in this browser
S=$(curl -s -b "$R/cj" -d action=create -d "name=Council promo" "$U/db/pulls.php")
slug=$(echo "$S" | python3 -c 'import json,sys; print(json.load(sys.stdin)["slug"])') || no "pull: $S"
curl -s -b "$R/cj" -d action=add -d "p=$slug" --data-urlencode "path=$A/Parks/a.mov" "$U/db/pulls.php" > /dev/null
# the pull's page reads this: its clips, where it could be copied to work on (a Mac's Rushes: none here), how a copy goes
P=$(curl -s -b "$R/cj" "$U/db/pulls.php?p=$slug")
echo "$P" | python3 -c 'import json,sys; d=json.load(sys.stdin); assert len(d["items"]) == 1 and d["places"] == [] and d["copy"] is None, d' && ok "a pull's page: its clips, and nowhere to copy them to where no Mac's Rushes runs" || no "pull page: $P"
# 0.18.16: Search shows what is in a pull (search.php?pull=), in the pull's order; a pull that is gone says so
curl -s -b "$R/cj" -d action=add -d "p=$slug" --data-urlencode "path=$A/Events/b.mov" "$U/db/pulls.php" > /dev/null
curl -s -b "$R/cj" -d action=move -d "p=$slug" -d "rel=Events/b.mov" -d dir=up "$U/db/pulls.php" > /dev/null
curl -s -b "$R/cj" "$U/db/search.php?q=&pull=$slug" | python3 -c 'import json,sys; d=json.load(sys.stdin); assert [r["name"] for r in d["rows"]] == ["b.mov", "a.mov"] and d["total"] == 2, d' \
  && case "$(curl -s -b "$R/cj" "$U/db/search.php?q=&pull=nope")" in *'not here any more'*) ok "Search shows a pull's clips, in the pull's order; a pull that is gone says so" ;; *) no "pull gone" ;; esac || no "pull view: $(curl -s -b "$R/cj" "$U/db/search.php?q=&pull=$slug" | head -c 300)"
curl -s -b "$R/cj" -d action=remove -d "p=$slug" -d "rel=Events/b.mov" "$U/db/pulls.php" > /dev/null
# 0.18.18: a file on a drive Rushes reads where it is (a photo in a folder of photos) goes into a pull too, kept by its
# whole path: listed with its drive, shown by Search with the pull, and written as it is in the list of where clips are
mkdir -p "$R/Gallery/Events"; printf 'photo' > "$R/Gallery/Events/p.jpg"
"$PHP" -r '$d = new SQLite3($argv[1]); $d->exec("INSERT INTO files (path, name, ext, kind, bytes) VALUES (\x27" . $argv[2] . "\x27, \x27p.jpg\x27, \x27jpg\x27, \x27image\x27, 5)");' "$W/rushes.sqlite" "$R/Gallery/Events/p.jpg" || no "the test could not add a drive file"
G=$(curl -s -b "$R/cj" -d action=add -d "p=$slug" --data-urlencode "path=$R/Gallery/Events/p.jpg" "$U/db/pulls.php")
B=$(curl -s -b "$R/cj" -d action=add -d "p=$slug" --data-urlencode "path=$R/Gallery/Events/nothing.jpg" "$U/db/pulls.php")
curl -s -b "$R/cj" "$U/db/pulls.php?p=$slug" | python3 -c 'import json,sys; d=json.load(sys.stdin); i=d["items"]; assert [x["rel"] for x in i] == ["Parks/a.mov", sys.argv[1]] and i[1]["here"] and i[1]["drive"] and "drive" not in i[0], d' "$R/Gallery/Events/p.jpg" \
  && curl -s -b "$R/cj" "$U/db/search.php?q=&pull=$slug" | python3 -c 'import json,sys; d=json.load(sys.stdin); assert [r["name"] for r in d["rows"]] == ["a.mov", "p.jpg"], d' \
  && case "$G|$B" in *'"ok"'*'|'*'does not know'*) ok "a file on a drive goes into a pull, kept by its whole path; one Search does not know is refused" ;; *) no "drive file in a pull: $G | $B" ;; esac || no "drive file in a pull: $(curl -s -b "$R/cj" "$U/db/pulls.php?p=$slug" | head -c 400)"
L=$(curl -s -b "$R/cj" "$U/db/pull-export.php?p=$slug&fmt=list&base=/Volumes/X")
case "$L" in *"/Volumes/X/Parks/a.mov"*"$R/Gallery/Events/p.jpg"*) ok "the list of where a pull's clips are: the archive's under where this computer sees it, a drive's as it is" ;; *) no "list: $L" ;; esac
curl -s -b "$R/cj" -d action=remove -d "p=$slug" --data-urlencode "rel=$R/Gallery/Events/p.jpg" "$U/db/pulls.php" > /dev/null
C=$(curl -s -b "$R/cj" -d action=copy -d "p=$slug" -d to=desktop "$U/db/pulls.php")
case "$C" in *"done by the Rushes app on a Mac"*) ok "Copy to work on is refused where there is no Mac's Rushes to do it" ;; *) no "copy: $C" ;; esac
curl -s -b "$R/cj" "$U/db/pull-export.php?p=$slug&fmt=list&base=/Volumes/VIDEO" > /dev/null
curl -s -b "$R/cj" -d action=pause "$U/db/helper.php" > /dev/null
curl -s -b "$R/cj" "$U/db/activity.php" | python3 -c '
import json, sys
e = json.load(sys.stdin)["events"]; t = [(x["kind"], x["who"], x["text"]) for x in e]
say = lambda k, w, s: any(a == k and b == w and s in c for a, b, c in t) or sys.exit(f"missing {k} {w} {s}: {t}")
say("people", "Ana M", "Started using Rushes on a")
say("out", "Ana M", "Started the pull “Council promo”")
say("out", "Ana M", "Downloaded the pull “Council promo” as a list of where its clips are: 1 clip")
say("changed", "Ana M", "Paused copying")
say("in", "", "Copied 12 files (64.0 GB) from CARD A014 into the archive")
say("problem", "", "Checked 300 files in Parks against their fingerprints · 2 differ")
say("in", "Sam", "Uploaded 3 files (3 MB) into Parks/2026")
assert not any("EMPTY" in c for _, _, c in t), "a card with nothing new is not an event"
assert [x["at"] for x in e] == sorted((x["at"] for x in e), reverse=True), "newest first"
' && ok "the copier, a person and a switch: each said plainly, with who, newest first" || no "activity"
curl -s -b "$R/cj" "$U/db/state.php" | python3 -c 'import json,sys; r = json.load(sys.stdin)["recent"]; assert r and r[0]["who"] == "Ana M", r[:2]' \
  && ok "Manage tells the same story" || no "state.php recent"
[ "$(curl -s -o /dev/null -w '%{http_code}' "$U/activity.tsv")" = 403 ] && ok "the record itself is never handed out" || no "activity.tsv served"
# 0.18.0: a person says what a file is (Search → This is…); it answers, and it is in the record with who
L=$(curl -s -b "$R/cj" -d label=deliverable --data-urlencode "paths=[\"$A/Parks/a.mov\"]" "$U/db/label.php")
case "$L" in *'"ok":true'*) ok "This is…: a person's word is taken, and answered" ;; *) no "label.php: $L" ;; esac
curl -s -b "$R/cj" "$U/db/activity.php" | python3 -c 'import json,sys; e = [x for x in json.load(sys.stdin)["events"] if "a.mov" in x["text"] and "Deliverable" in x["text"]]; assert e and e[0]["who"] == "Ana M", e' \
  && ok "and it is in the record, with who said it" || no "label not in the record"
[ "$(curl -s -o /dev/null -w '%{http_code}' -d label=camera --data-urlencode "paths=[\"$A/Parks/a.mov\"]" "$U/db/label.php")" = 403 ] && ok "not for someone who is not signed in" || no "unsigned label"
# 0.18.1: Manage → Cache → Remove first has the list written (junk.php?write=1). Its sign-in was asked after the page
# had begun to answer, so nobody was ever signed in, the answer still said 200, and no list was written. (The server
# here runs with output_buffering=0, as the PHP inside the Mac app does: with a buffer the fault does not show.)
mkdir -p "$A/Parks/Media Cache Files"; printf 'peak' > "$A/Parks/Media Cache Files/a.cfa"
printf '4\t%s\n4\t%s\n' "$A/Parks/a.mov" "$A/Parks/Media Cache Files/a.cfa" > "$W/manifest.tsv"
curl -s "$U/db/import.php?part=web&force=1" > /dev/null
[ "$(curl -s -o /dev/null -w '%{http_code}' "$U/db/junk.php?write=1")" = 403 ] && [ ! -e "$W/cache-files.txt" ] && ok "the list of cache files is not written for someone not signed in, and the answer says so (403)" || no "unsigned junk.php?write=1"
J=$(curl -s -b "$R/cj" "$U/db/junk.php?write=1")
case "$J" in *"wrote 1 paths"*) grep -q "Media Cache Files/a.cfa" "$W/cache-files.txt" && ok "signed in: the list is written, with the cache file on it" || no "list: $(cat "$W/cache-files.txt" 2>&1)" ;; *) no "junk.php?write=1 signed in: $J" ;; esac
[ "$(curl -s -o /dev/null -w '%{http_code}' -b "$R/cj" -d action=cacheclean "$U/run.php")" = 200 ] && ok "Remove is asked for" || no "cacheclean not queued"
[ "$(curl -s -o /dev/null -w '%{http_code}' -b "$R/cj" -d action=cacheclean "$U/run.php")" = 409 ] && ok "and not a second time while the first waits or runs" || no "a second cacheclean was queued"
