#!/bin/sh
# File in → Check guesses (0.18.24, db/tidy.php ?matches, drag=1): a folder whose name looks like a department's is
# proposed, not placed; it carries the year written in its path; the same folder kept in several places is asked
# about once; a year a person chose wins over the clips' dates. And the page moves only what was said yes to:
# before, a guess was placed at once and moved with the rest. Run: sh tests/test_check_guesses.sh (PHPBIN=…)
set -u
HERE=$(cd "$(dirname "$0")/.." && pwd)
PHP=${PHPBIN:-php}
R=$(mktemp -d); trap 'kill $(cat "$R/pid" 2>/dev/null) 2>/dev/null; rm -rf "$R"' EXIT
A="$R/Drive"; W="$R/web"
mkdir -p "$W" "$A/_rushes"
cp -r "$HERE/app/." "$W/"
printf '{"name":"Rushes","archive":{"local":"%s","web":"%s"},"helper":{"mode":"built_in"},"organise":{"shelves":"/","departments":[{"name":"Parks & Recreation"},{"name":"Police Department","folder":"POLICE"},{"name":"Elected Officials"}]}}\n' "$A" "$W" > "$W/settings.json"
f() { mkdir -p "$(dirname "$A/$1")"; printf '%s' "$2" > "$A/$1"; }
Q="Old server"
f "$Q/content/2017/Parks and rec/a.mov" aaaa
f "$Q/Police dept talk/m1.mov" mmmmmmmm
f "$Q/Police dept talk/sub/m2.mov" mm
f "$Q/copy/Police dept talk/m1.mov" mmmmmmmm
f "$Q/copy/Police dept talk/sub/m2.mov" mm
f "$Q/other/Police dept talk/m1.mov" mmmmmmmm
f "$Q/other/Police dept talk/sub/m2.mov" mXX
touch -t 202106150000 "$A/$Q/content/2017/Parks and rec/a.mov"
find "$A" -type f | while IFS= read -r p; do printf '%s\t%s\n' "$(wc -c < "$p" | tr -d ' ')" "$p"; done > "$W/manifest.tsv"
cut -f2 "$W/manifest.tsv" > "$W/index.txt"
(cd "$R" && exec "$PHP" -S 127.0.0.1:18667 -t "$W" "$HERE/app/router.php" > /dev/null 2>&1 & echo $! > "$R/pid"); sleep 1.5
U=http://127.0.0.1:18667
ok() { echo "PASS $1"; }
no() { echo "FAIL $1"; exit 1; }
curl -s "$U/db/import.php?part=web&force=1" > /dev/null
M=$(curl -s -d pass=rushes -d matches=1 "$U/db/tidy.php")
echo "$M" | python3 -c '
import json, sys; d = {x["rel"].split("/", 1)[1]: x for x in json.load(sys.stdin)["matches"]}
assert d["content/2017/Parks and rec"]["year"] == "2017" and not d["content/2017/Parks and rec"]["sure"], d
assert d["content/2017/Parks and rec"]["eg"] == [sys.argv[1] + "/content/2017/Parks and rec/a.mov"] and d["content/2017/Parks and rec"]["sg"][0] == "Parks & Recreation", d
assert "content" not in d, "nothing is left to ask about it once the folder in it is asked about"
p = d["Police dept talk"]
assert [s.split("/", 1)[1] for s in p["same"]] == ["copy/Police dept talk"] and p["year"] == "", d
assert "copy/Police dept talk" not in d, d
assert "other/Police dept talk" in d and d["other/Police dept talk"]["same"] == [], d
' "$Q" && ok "a guess carries the year in its path; the same folder in two places is asked about once; one file of another size makes it another folder" || no "matches: $M"
J=$(python3 -c 'import json,sys; q=sys.argv[1]; print(json.dumps({q+"/content/2017/Parks and rec": {"dept": "Parks & Recreation", "keep": True, "year": "2016"},
  q+"/Police dept talk": {"dept": "Police Department", "keep": True, "year": "1066"}}))' "$Q")
D=$(curl -s -d pass=rushes -d drag=1 -d token=review0002 --data-urlencode "drops=$J" "$U/db/tidy.php")
plan=$(cat "$W/tidy-draft-review0002.tsv")
printf '%s\n' "$plan" | grep -qxF "file	$A/$Q/content/2017/Parks and rec/a.mov	$A/Parks & Recreation/2016/Parks and rec/a.mov" \
  && ok "a year a person chose is the year it is filed under, whatever its clips say (2021)" || no "year: $D
$plan"
printf '%s\n' "$plan" | grep -q "1066" && no "a year that is no year was taken: $plan" || ok "a year that is no year is not taken"
# ── as few questions as say everything (0.18.30): an old server as they really are ──
N="Big server"
f "PARKS & RECREATION-x/z.mov" z; rm -r "$A/PARKS & RECREATION-x"
f "POLICE/2019/Parade/p1.mov" 111111; f "POLICE/2019/Parade/p2.mov" 222222; f "Elected Officials/2020/Talk/t.mov" 33
f "$N/video/ARCHIVE/2019/02-FEB/Gala/g.mov" gala; f "$N/video/ARCHIVE/2019/03 - MAR/n.mov" n1; f "$N/video/ARCHIVE/2020/Fair/f1.mov" f1; f "$N/video/ARCHIVE/2020/Fair/note.txt" t
f "$N/video/ARCHIVE/2019/02-FEB/Parade/p1.mov" 111111
f "$N/video/ARCHIVE/2020/11 NOV/POLICE AWARD/w.mov" w
f "$N/002 MOTION GRAPHICS/logo/l.mov" l; f "$N/FONTS/a.ttf" a; f "$N/006 STILL/Ana/1.jpg" 1; f "$N/006 STILL/Ben/2.jpg" 2; f "$N/video/CACHE/c.mov" c
f "$N/Old parade/p1.mov" 111111; f "$N/Old parade/p2.mov" 222222; f "$N/Permits/x.pdf" x; f "$N/video/Fair 2021/photos/3.jpg" 3; f "$N/video/Fair 2021/a.mov" fa
find "$A" -type f | while IFS= read -r p; do printf '%s\t%s\n' "$(wc -c < "$p" | tr -d ' ')" "$p"; done > "$W/manifest.tsv"; cut -f2 "$W/manifest.tsv" > "$W/index.txt"
curl -s "$U/db/import.php?part=web&force=1" > /dev/null
M=$(curl -s -d pass=rushes -d matches=1 "$U/db/tidy.php")
echo "$M" | python3 -c '
import json, sys; j = json.load(sys.stdin); d = {x["rel"][len("Big server/"):]: x for x in j["matches"] if x["rel"].startswith("Big server/")}
assert sorted(d) == ["video/ARCHIVE", "video/ARCHIVE/2020/11 NOV/POLICE AWARD", "video/Fair 2021"], sorted(d)
a = d["video/ARCHIVE"]; assert a["named"] and a["v"] == 4 and a["c"] == 1 and a["sg"] == ["Police Department"] and a["there"] == 1, a
g = {k: sorted(x["rel"] for x in v) for k, v in j["groups"].items()}
assert g == {"graphics": ["Big server/002 MOTION GRAPHICS", "Big server/FONTS"], "photos": ["Big server/006 STILL"], "cache": ["Big server/video/CACHE"]}, g
assert j["copies"] == {"n": 2, "b": 12, "folders": 1} and j["rest"] == 1 and j["tops"][0] == "Police Department", j' \
  && ok "years and months are one question, not one each; graphics, photos and caches are answered once; a folder whose videos are all filed already is not asked about" || no "asks: $M"
I=$(curl -s -d pass=rushes -d matches=1 --data-urlencode "in=$N/006 STILL" "$U/db/tidy.php"); J2=$(curl -s -d pass=rushes -d matches=1 --data-urlencode "in=$N/video/ARCHIVE" "$U/db/tidy.php")
python3 -c '
import json, sys; a, b = (json.loads(x)["matches"] for x in sys.argv[1:])
assert sorted(x["rel"].split("/")[-1] for x in a) == ["Ana", "Ben"] and a[0]["eg"] and a[0]["eg"][0].endswith(".jpg"), a
assert sorted(x["rel"].split("/")[-1] for x in b) == ["2019", "2020"], b' "$I" "$J2" && ok "Look inside: its own folders, one question each, photos too" || no "in: $I $J2"
J=$(python3 -c 'import json,sys; q=sys.argv[1]; print(json.dumps({q+"/video/ARCHIVE": {"dept": "Elected Officials", "keep": False}, q+"/video/ARCHIVE/2020/11 NOV/POLICE AWARD": {"skip": 1},
  q+"/002 MOTION GRAPHICS": {"dept": "Shared", "keep": True}, q+"/FONTS": {"dept": "Nowhere", "keep": True}}))' "$N")
D=$(curl -s -d pass=rushes -d drag=1 -d token=review0003 --data-urlencode "drops=$J" "$U/db/tidy.php"); cut -f2,3 "$W/tidy-draft-review0003.tsv" | sed "s|$A/||g" | sort > "$R/got"
{ printf '%s\t%s\n' "$N/002 MOTION GRAPHICS/logo/l.mov" "Shared/002 MOTION GRAPHICS/logo/l.mov"
  printf '%s\t%s\n' "$N/video/ARCHIVE/2019/02-FEB/Gala/g.mov" "Elected Officials/2019/02-FEB/Gala/g.mov" "$N/video/ARCHIVE/2019/03 - MAR/n.mov" "Elected Officials/2019/03 - MAR/n.mov" \
    "$N/video/ARCHIVE/2020/Fair/f1.mov" "Elected Officials/2020/Fair/f1.mov" "$N/video/ARCHIVE/2020/Fair/note.txt" "Elected Officials/2020/Fair/note.txt"; } | sort > "$R/want"
diff "$R/want" "$R/got" && echo "$D" | grep -q '"stay":1' && ok "the years stay the years; what was skipped inside it, and a video a department has already, stay where they are; graphics go to Shared, whole" || no "plan: $D"
J=$(python3 -c 'import json,sys; q=sys.argv[1]; print(json.dumps({q+"/video/ARCHIVE/2019/02-FEB": {"dept": "Elected Officials", "keep": True}, q+"/video/ARCHIVE/2020": {"dept": "Elected Officials", "keep": False}}))' "$N")
curl -s -d pass=rushes -d drag=1 -d token=review0004 --data-urlencode "drops=$J" "$U/db/tidy.php" > /dev/null; got=$(cut -f3 "$W/tidy-draft-review0004.tsv" | sed "s|$A/Elected Officials/||" | sort | tr '\n' ' ')
[ "$got" = "2019/02-FEB/Gala/g.mov 2020/11 NOV/POLICE AWARD/w.mov 2020/Fair/f1.mov 2020/Fair/note.txt " ] && ok "a month goes under its year, a year stays the year" || no "months: $got"
# Remove (0.18.31): said first, how many of its videos have no other copy in the archive, and where else one is
K=$(curl -s -d pass=rushes --data-urlencode "alone=$N/video/ARCHIVE" "$U/db/tidy.php"); K2=$(curl -s -d pass=rushes --data-urlencode "alone=$N/Old parade" "$U/db/tidy.php"); K3=$(curl -s -d pass=rushes --data-urlencode "alone=../x" "$U/db/tidy.php")
python3 -c '
import json, sys; a, b, c = map(json.loads, sys.argv[1:])
assert a["v"] == 5 and a["n"] == 4 and "p1.mov" not in a["eg"], a
assert b == {"v": 2, "n": 0, "else": {}, "eg": []} and c["v"] == 0, (b, c)' "$K" "$K2" "$K3" && ok "before a folder is removed: how many of its videos have no other copy in the archive" || no "alone: $K $K2 $K3"
rmv() { curl -s -d pass=rushes "$@" "$U/db/browse.php"; }
rmv -d op=remove --data-urlencode "items=[\"$A/$N/Old parade\"]" > /dev/null; [ ! -e "$A/$N/Old parade" ] || no "not removed"
rmv -d op=undo --data-urlencode "expect=$A/$N/FONTS" | grep -q error && [ ! -e "$A/$N/Old parade" ] || no "Back undid something else"
rmv -d op=undo --data-urlencode "expect=$A/$N/Old parade" | grep -q '"ok":"undo"' && [ -f "$A/$N/Old parade/p2.mov" ] && ok "Back brings back what Remove took, and never undoes something else" || no "Back"
# the page: nothing is in the plan unless a person said so, and what an older page placed by itself is asked about again
P="$HERE/app/structure.php"
! grep -q "by: 'rushes'" "$P" && grep -q "if (plan\[r\].by === 'rushes') delete plan\[r\]" "$P" \
  && ok "the page places nothing by itself; a plan an older page filled in is not moved unasked" || no "the page still places guesses by itself"
for w in data-fqto data-fqrm data-fqno data-fqin data-fqback data-fqother data-fgkeep "op: 'remove'" "Nothing has moved yet"; do grep -q "$w" "$P" || no "the page lacks $w"; done
ok "a question has its departments, Other, Look inside, Skip and Back; the other copies go to Recently Removed; nothing moves before Review and move"
grep -B4 "f.append('undo', b.dataset.undo)" "$P" | grep -q "askFirst" && ok "Put back asks first, and says how many files go" || no "Put back starts on one press"
