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
assert d["content/2017/Parks and rec"]["stills"] == [] and "sig" not in d["content/2017/Parks and rec"], d
p = d["Police dept talk"]
assert [s.split("/", 1)[1] for s in p["same"]] == ["copy/Police dept talk"] and p["year"] == "", d
assert "copy/Police dept talk" not in d, d
assert "other/Police dept talk" in d and "same" not in d["other/Police dept talk"], d
' && ok "a guess carries the year in its path; the same folder in two places is asked about once; one file of another size makes it another folder" || no "matches: $M"
J=$(python3 -c 'import json,sys; q=sys.argv[1]; print(json.dumps({q+"/content/2017/Parks and rec": {"dept": "Parks & Recreation", "keep": True, "year": "2016"},
  q+"/Police dept talk": {"dept": "Police Department", "keep": True, "year": "1066"}}))' "$Q")
D=$(curl -s -d pass=rushes -d drag=1 -d token=review0002 --data-urlencode "drops=$J" "$U/db/tidy.php")
plan=$(cat "$W/tidy-draft-review0002.tsv")
printf '%s\n' "$plan" | grep -qxF "file	$A/$Q/content/2017/Parks and rec/a.mov	$A/Parks & Recreation/2016/Parks and rec/a.mov" \
  && ok "a year a person chose is the year it is filed under, whatever its clips say (2021)" || no "year: $D
$plan"
printf '%s\n' "$plan" | grep -q "1066" && no "a year that is no year was taken: $plan" || ok "a year that is no year is not taken"
# the page: nothing is in the plan unless a person said so, and what an older page placed by itself is asked about again
P="$HERE/app/structure.php"
! grep -q "by: 'rushes'" "$P" && grep -q "if (plan\[r\].by === 'rushes') delete plan\[r\]" "$P" \
  && ok "the page places nothing by itself; a plan an older page filled in is not moved unasked" || no "the page still places guesses by itself"
grep -q "data-cgyes" "$P" && grep -q "data-cgno" "$P" && grep -q "data-cgall" "$P" && grep -q "op: 'remove'" "$P" \
  && ok "each guess has Yes and Skip, the sure ones one press, and the other copies go to Recently Removed" || no "buttons"
