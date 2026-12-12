#!/bin/sh
# The helper's buttons and its install script, on a fixture — never the real archive.
#   PHPBIN=php sh tests/test_helper.sh      (any PHP 8 command line)
set -e; [ -n "${DEBUG:-}" ] && set -x
PHPBIN=${PHPBIN:-php}
HERE=$(cd "$(dirname "$0")" && pwd)
ROOT=${RUSHES_TEST_TMP:-/tmp}/rushes-helper-$$
rm -rf "$ROOT"; trap 'rm -rf "$ROOT"' EXIT     # a fixture left by an earlier run is never reused
mkdir -p "$ROOT/app/db" "$ROOT/archive/_rushes/scripts"
cp "$HERE"/../app/*.php "$HERE"/../app/*.json "$ROOT/app/" 2>/dev/null || true
cp "$HERE"/../app/db/*.php "$ROOT/app/db/"
cp "$HERE/../app/ingest.py" "$ROOT/archive/_rushes/ingest.py"
printf '#!/bin/sh\necho new\n' > "$ROOT/archive/_rushes/scripts/runner.sh"
printf '#!/bin/sh\necho old\n' > "$ROOT/app/runner.sh"
cat > "$ROOT/app/settings.json" <<J
{"name":"Rushes","archive":{"web":"$ROOT/app","local":"$ROOT/archive","as_seen_from_helper":"/Volumes/VIDEO","url":"http://nas.test"},
 "helper":{"mode":"external","label":"workstation"},"limits":{"inbox_free_min":0},"projects":{"aside_days":90},"organise":{"departments":[],"shelves":"Library"}}
J
call() { $PHPBIN "$HERE/helper_call.php" "$ROOT/app" "$@" 2>&1; }
check() { if eval "$1"; then echo "PASS $2"; else echo "FAIL $2"; [ -n "${KEEP:-}" ] && trap - EXIT && echo "$ROOT"; exit 1; fi; }

out=$(call GET '{"install":""}')
check 'echo "$out" | grep -q "URL='"'"'http://nas.test'"'"'" && echo "$out" | grep -q "helper.php?app" && echo "$out" | grep -q "open \"\$APP\""' \
      'install script carries this archive, fetches the app and opens it'
check 'call GET "{\"install\":\"\"}" | grep -q "^CERT=[0-9a-f]\{64\}$" && call GET "{\"install\":\"\"}" | grep -q "extract-certificates"' \
      'and opens it only if it is signed with the Rushes author'"'"'s certificate'
check 'call GET "{\"app\":\"\"}" | grep -q "not on the archive yet"' 'no app on the archive: says so'
check 'call GET "{\"app\":\"watcher\"}" | grep -q "Rushes Watcher for Mac is not on the archive yet"' 'and Rushes Watcher, for editors'"'"' computers, the same way'
printf 'PK-fake' > "$ROOT/archive/_rushes/Rushes Helper.zip"
check 'call GET "{\"app\":\"\"}" | grep -q "PK-fake"' 'the app is served from the archive'
check 'call GET "{\"remove\":\"\"}" | grep -q "launchctl bootout"' 'remove script takes it off again'
check 'call GET "{\"where\":\"\"}" | grep -q "\"url\":\"http://nas.test\""' 'helpers can ask where Rushes is'
want=$(sha256sum "$ROOT/archive/_rushes/ingest.py" | cut -d" " -f1)
printf 'helperfile\tingest.py\t%s\n' "$want" > "$ROOT/app/waiting.tsv"     # as the runner lists it
check 'call GET "{\"hash\":\"\"}" | grep -q "$want"' 'the helper can compare itself with the archive copy (from the runner list, not VIDEO)'
check 'call POST "{}" "{\"action\":\"scripts\"}" | grep -q "sign in"' 'installing needs the admin password or a session (Pause and the like do not: the helper window presses them)'
call POST '{}' '{"action":"pause","pass":"rushes"}' >/dev/null
check 'call GET "{\"control\":\"\"}" | grep -q "\"paused\":true"' 'Pause is saved for the helper to read'
call POST '{}' '{"action":"resume","pass":"rushes"}' >/dev/null
call POST '{}' '{"action":"nudge","pass":"rushes"}' >/dev/null
check 'call GET "{\"control\":\"\"}" | grep -q "\"paused\":false,\"nudge\":[1-9]"' 'Resume and "Try again now" are saved'
check 'call POST "{}" "{\"action\":\"skip\",\"path\":\"/nope\",\"pass\":\"rushes\"}" | grep -q "not waiting"' 'Skip refuses a folder that is not in the transfer'
call SEED '["/src/A","/src/B"]' >/dev/null
call POST '{}' '{"action":"skip","path":"/src/A","pass":"rushes"}' >/dev/null
check '[ "$(cat "$ROOT/app/ingest-queue.tsv")" = "$(printf "copy\t/src/B")" ]' 'Skip takes the folder out of the queue'
check 'call ITEMS | grep -q "\"/src/A\":\"removed\"" && ! call ITEMS | grep -q "\"/src/B\":\"removed\""' 'and out of the transfer, leaving the rest'
check 'call GET "{\"control\":\"\"}" | grep -q "\"skip\":\[\"/src/A\"\]"' 'a copy already running on it is told to stop'
check 'call POST "{}" "{\"action\":\"check-updates\"}" | grep -q "sign in" && [ ! -e "$ROOT/app/survey-now" ]' 'Check for updates needs sign-in'
call POST '{}' '{"action":"check-updates","pass":"rushes"}' >/dev/null
check '[ -e "$ROOT/app/survey-now" ]' 'Check for updates asks the runner to look'
check 'call POST "{}" "{\"action\":\"stop-runner\"}" | grep -q "sign in" && [ ! -e "$ROOT/app/STOP" ]' 'Stopping the runner needs sign-in'
check 'call POST "{}" "{\"action\":\"stop-runner\",\"pass\":\"rushes\"}" | grep -q "\"stopped\":true" && [ -e "$ROOT/app/STOP" ]' 'Stop writes the same STOP file File Station would'
check 'call POST "{}" "{\"action\":\"start-runner\",\"pass\":\"rushes\"}" | grep -q "\"stopped\":false" && [ ! -e "$ROOT/app/STOP" ]' 'and Start removes it'
# Ingest: the server checks the date again, whatever the page let through
printf 'at\t%s\nvol\t/Volumes/CARD\tCARD\t1\t1\t1\t0\t1\t1\n' "$(date +%s)" > "$ROOT/app/helper-volumes.tsv"
S2=$(sed 's/"departments":\[\]/"departments":[{"name":"News","folder":"NEWS"}]/' "$ROOT/app/settings.json"); echo "$S2" > "$ROOT/app/settings.json"
check 'call POST "{}" "{\"ingest_src\":\"/Volumes/CARD\",\"dept\":\"News\",\"date\":\"1999-05-01\",\"event\":\"x\"}" queue.php | grep -q "cannot be right"' \
      'Ingest: a date before 2005 is refused by the server too'
check 'call POST "{}" "{\"ingest_src\":\"/Volumes/CARD\",\"dept\":\"News\",\"date\":\"2099-05-01\",\"event\":\"x\"}" queue.php | grep -q "cannot be right"' \
      'Ingest: a date in the future is refused by the server too'
check 'call POST "{}" "{\"ingest_src\":\"/Volumes/CARD\",\"dept\":\"News\",\"date\":\"2024-05-01\",\"event\":\"x\"}" queue.php | grep -q "\"queued\"\|ok\|into"' \
      'Ingest: a real date goes through'
# Manage's job buttons (run.php): a job file, and for duplicates the rules it follows
check 'call POST "{}" "{\"action\":\"plan\",\"pass\":\"rushes\",\"keep_side\":\"card\"}" run.php | grep -q "\"queued\":\"plan\"" && grep -q "KEEP_SIDE=card" "$ROOT"/app/queue/*.job && grep -q "contains	/@Recycle/" "$ROOT/app/dedupe-rules.tsv"' \
      'a job button writes its job, and duplicates get their rules'
check 'call POST "{}" "{\"action\":\"plan\"}" run.php | grep -q "not signed in"' 'job buttons need the password or a session'
check 'call POST "{}" "{\"action\":\"plan\",\"pass\":\"rushes\",\"dest\":\"/etc\"}" run.php >/dev/null; grep -h "^DEST=" "$ROOT"/app/queue/*.job | grep -qv "^DEST=/etc"' \
      'a holding folder outside the archive is replaced by the archive'"'"'s own'
rm -f "$ROOT"/app/queue/*.job
check 'call POST "{}" "{\"action\":\"plan\",\"pass\":\"rushes\",\"dest\":\"$ROOT/archive/x\\nACTION=pull-copy\\nTO=/tmp/anywhere\"}" run.php >/dev/null; [ "$(grep -c "^ACTION=" "$ROOT"/app/queue/*.job)" = 1 ] && ! grep -q "^TO=" "$ROOT"/app/queue/*.job' \
      'a line break in a job'"'"'s folder never adds lines to the job'

# taking everything with you: whole lists, behind the password, in open formats
check 'call GET "{\"what\":\"files\"}" "{}" db/export.php | grep -q "Sign in"' 'the export needs signing in'
check 'SIGNED=1 call GET "{\"what\":\"files\"}" "{}" db/export.php | head -1 | grep -q "path,name,kind,bytes"' 'the catalogue comes out as CSV'
check 'SIGNED=1 call GET "{\"what\":\"pulls\"}" "{}" db/export.php | python3 -c "import json,sys; d=json.load(sys.stdin); assert \"pulls\" in d"' 'pulls come out as JSON'
check 'SIGNED=1 call GET "{\"what\":\"moments\"}" "{}" db/export.php | head -1 | grep -q "path,kind,shot,start_s"' 'what describing found comes out as CSV'
# one folder's descriptions, as JSON: clips under it (folders inside too), seconds first, exact rate, timecode marked
A="$ROOT/archive"
cat > "$ROOT/q.sql" <<SQL
INSERT INTO files (id,path,name,kind) VALUES (901,'$A/Meadow Park/a.mov','a.mov','video'),(902,'$A/Meadow Park/Shoot 1/b.mp4','b.mp4','video'),
  (903,'$A/Meadow Park/notes.txt','notes.txt','other'),(904,'$A/Meadow Park_2/c.mov','c.mov','video'),(905,'$A/Meadow Park/d.mov','d.mov','video');
INSERT INTO media (file_id,fps,duration,timecode) VALUES (901,59.94,180.0,'01:00:00;00'),(902,25,10.0,NULL);
SQL
call SQL "$(cat "$ROOT/q.sql")" >/dev/null
SIGNED=1 call GET '{"what":"moments"}' "{}" db/export.php >/dev/null     # makes the moments table
call SQL "INSERT INTO moments (fp,path,kind,shot,start_s,end_s,what,tags,themes,comp) VALUES ('f1','$A/Meadow Park/a.mov','shot',0,0,60,'a picnic shelter','people · table','Parks','{\"tags\":[\"centered\"]}'),
  ('f1','$A/Meadow Park/a.mov','shot',1,60,180,'a field',NULL,NULL,NULL),('f2','$A/Meadow Park/Shoot 1/b.mp4','speech',NULL,1.5,3,'hello',NULL,NULL,NULL),
  ('f3','$A/Meadow Park/new.jpg','shot',0,0,0,'a kite',NULL,NULL,NULL)" >/dev/null
SIGNED=1 call GET "{\"what\":\"folder\",\"path\":\"$A/Meadow Park\"}" "{}" db/export.php > "$ROOT/x.json"
check 'python3 - "$ROOT/x.json" "$A" <<PY
import json,sys; d=json.load(open(sys.argv[1])); A=sys.argv[2]; f={x["path"]:x for x in d["files"]}
assert d["clips"]==4 and sorted(f)==[A+"/Meadow Park/Shoot 1/b.mp4",A+"/Meadow Park/a.mov",A+"/Meadow Park/d.mov",A+"/Meadow Park/new.jpg"], sorted(f)
n=f[A+"/Meadow Park/new.jpg"]; assert n["kind"]=="image" and n["described"] and n["shots"][0]["description"]=="a kite", n
a=f[A+"/Meadow Park/a.mov"]; s=a["shots"]
assert a["fps"]=="60000/1001" and a["timecode_mode"]=="DF" and a["described"] and s[0]["tags"]==["people","table"], a
assert s[0]["composition"]=={"tags":["centered"]} and "composition" not in s[1], s
assert s[1]["start_s"]==60 and s[1]["start_tc"]=="01:00:59;56" and s[0]["start_tc"]=="01:00:00;00", s
b=f[A+"/Meadow Park/Shoot 1/b.mp4"]; assert b["fps"]=="25/1" and b["timecode_mode"]=="NDF" and b["speech"][0]["start_tc"]=="00:00:01:13"
assert f[A+"/Meadow Park/d.mov"]["described"] is False
PY' 'a folder exports as JSON: its clips and folders inside, not the folder beside it; seconds, exact rate, DF timecode, not described yet marked; a described file Search has not listed yet too'
check 'SIGNED=1 call GET "{\"what\":\"folder\",\"path\":\"/etc\"}" "{}" db/export.php | grep -q "Pick a folder"' 'and only a folder Rushes knows'
call SQL "DELETE FROM media WHERE file_id > 900; DELETE FROM files WHERE id > 900; DELETE FROM moments" >/dev/null

# Search plays a file's proxy, in pieces; nothing but a known file's proxy can be asked for
mkdir -p "$ROOT/archive/PROXIES/Library/K"; printf '0123456789' > "$ROOT/archive/PROXIES/Library/K/a.mp4"; echo secret > "$ROOT/archive/x.txt"
call SQL "INSERT INTO files (path,name) VALUES ('$ROOT/archive/Library/K/a.MXF','a.MXF'), ('$ROOT/archive/x.txt','x.txt');
          INSERT INTO media (file_id, proxy_at) SELECT id, 1 FROM files" >/dev/null
check '[ "$(call GET "{\"p\":\"$ROOT/archive/Library/K/a.MXF\"}" "{}" db/play.php)" = 0123456789 ]' 'a file plays from its proxy'
check '[ "$(RANGE=bytes=3-5 call GET "{\"p\":\"$ROOT/archive/Library/K/a.MXF\"}" "{}" db/play.php)" = 345 ]' 'in pieces, as the player asks (a jump reads from there)'
check 'call GET "{\"p\":\"$ROOT/archive/x.txt\"}" "{}" db/play.php | grep -q "not on the archive" && ! call GET "{\"p\":\"$ROOT/archive/x.txt\"}" "{}" db/play.php | grep -q secret' \
      'only a proxy can be played, never another file'
check 'call GET "{\"p\":\"/etc/passwd\"}" "{}" db/play.php | grep -q "No preview"' 'a path the catalogue does not know plays nothing'

# editors' computers: a Watcher pairs with its own code, named in Setup, and can only send its own projects' files
check 'SIGNED=1 call POST "{}" "{\"action\":\"start\",\"role\":\"watcher\"}" db/pair.php | grep -q "Give the editor"' 'an editor'"'"'s computer is named before its code is made'
code=$(SIGNED=1 call POST "{}" "{\"action\":\"start\",\"role\":\"watcher\",\"name\":\"Maria\"}" db/pair.php | sed 's/.*"code":"\([0-9]*\)".*/\1/')
check 'call POST "{}" "{\"code\":\"$code\",\"host\":\"Maria Mac\"}" db/pair.php | grep -q "enter it in Rushes Watcher"' 'a Watcher'"'"'s code given to a helper does not make it the helper'
wid=$(call POST "{}" "{\"code\":\"$code\",\"host\":\"Maria Mac\",\"role\":\"watcher\"}" db/pair.php | sed 's/.*"id":"\([0-9a-f]*\)".*/\1/')
check '[ ${#wid} = 32 ] && ! grep -q "$wid" "$ROOT/app/watchers.php"' 'an editor'"'"'s computer pairs as a Watcher; Rushes keeps only the fingerprint of its ID'
check 'call GET "{\"watchers\":\"\"}" "{}" db/pair.php | grep -q "sign in" && SIGNED=1 call GET "{\"watchers\":\"\"}" "{}" db/pair.php | grep -q "\"name\":\"Maria\",\"host\":\"Maria Mac\",\"folder\":\"Maria ("' 'Setup lists the editors'"'"' computers, signed in only, so a new one shows the moment it pairs'
check 'WATCHER=$wid call GET "{\"hello\":\"\"}" "{}" db/watcher.php | grep -q "\"folder\":\"Maria ([0-9a-f]\{4\})\""' 'it learns its own folder in Projects: its name, and the start of its key'
check 'WATCHER=nope call GET "{\"hello\":\"\"}" "{}" db/watcher.php | grep -q "not a paired Watcher"' 'an unpaired one is refused'
check 'WATCHER=$wid call GET "{\"queue\":\"\"}" "{}" db/helper.php | grep -q "not the paired helper" || [ ! -s "$ROOT/app/helper-id.php" ]' 'a Watcher is not the helper'
key=$(WATCHER=$wid call GET "{\"hello\":\"\"}" "{}" db/watcher.php | sed 's/.*"key":"\([0-9a-f]*\)".*/\1/')
folder=$(WATCHER=$wid call GET "{\"hello\":\"\"}" "{}" db/watcher.php | sed 's/.*"folder":"\([^"]*\)".*/\1/')
# a file, sent in two pieces, carried on from where it stopped, kept only whole and with its fingerprint
printf 'hello ' > "$ROOT/p1"; printf 'world' > "$ROOT/p2"; fp=sha256:$(printf 'hello world' | sha256sum | cut -d' ' -f1)
BODY="$ROOT/p1" WATCHER=$wid call POST "{\"upload\":\"\",\"batch\":\"b1\",\"name\":\"song.wav\",\"offset\":\"0\",\"size\":\"11\",\"fp\":\"$fp\"}" "{}" db/watcher.php >/dev/null
check 'WATCHER=$wid call GET "{\"upload\":\"\",\"batch\":\"b1\",\"name\":\"song.wav\"}" "{}" db/watcher.php | grep -q "\"have\":6,\"done\":false"' 'Rushes says how much of a file has arrived, so it carries on from there'
check 'BODY="$ROOT/p2" WATCHER=$wid call POST "{\"upload\":\"\",\"batch\":\"b1\",\"name\":\"song.wav\",\"offset\":\"0\",\"size\":\"11\",\"fp\":\"$fp\"}" "{}" db/watcher.php | grep -q "not the next piece"' 'a piece out of order is refused'
check 'BODY="$ROOT/p2" WATCHER=$wid call POST "{\"upload\":\"\",\"batch\":\"b1\",\"name\":\"song.wav\",\"offset\":\"6\",\"size\":\"11\",\"fp\":\"$fp\"}" "{}" db/watcher.php | grep -q "\"done\":true" && [ "$(cat "$ROOT/app/inbox/$key/b1/files/song.wav")" = "hello world" ]' 'the last piece completes it, checked against its fingerprint'
printf 'xx' > "$ROOT/p3"
check 'BODY="$ROOT/p3" WATCHER=$wid call POST "{\"upload\":\"\",\"batch\":\"b1\",\"name\":\"bad.wav\",\"offset\":\"0\",\"size\":\"2\",\"fp\":\"$fp\"}" "{}" db/watcher.php | grep -q "arrived different" && [ ! -e "$ROOT/app/inbox/$key/b1/files/bad.wav" ] && [ ! -e "$ROOT/app/inbox/$key/b1/files/bad.wav.part" ]' 'a file that arrives different is not kept'
check 'BODY="$ROOT/p3" WATCHER=$wid call POST "{\"upload\":\"\",\"batch\":\"../x\",\"name\":\"a\",\"offset\":\"0\",\"size\":\"2\",\"fp\":\"$fp\"}" "{}" db/watcher.php | grep -q "not a batch"' 'and only in its own inbox'
check '[ -f "$ROOT/app/inbox/.htaccess" ]' 'the inbox is never handed out by the web server'
check 'WATCHER=$wid call POST "{}" "{\"action\":\"delivered\",\"batch\":\"b1\",\"name\":\"Kite\",\"lines\":\"file\tmissing.wav\t$fp\t11\tmusic\t/Users/m/missing.wav\"}" db/watcher.php | grep -q "not arrived whole"' 'a batch listing a file that has not arrived is refused'
WATCHER=$wid call POST "{}" "{\"action\":\"delivered\",\"batch\":\"b1\",\"name\":\"Kite\",\"lines\":\"file\tsong.wav\t$fp\t11\tmusic\t/Users/m/song.wav\"}" db/watcher.php >/dev/null
check 'grep -qx "deliver	$key/b1" "$ROOT/app/ingest-queue.tsv" && grep -qx "folder	$folder" "$ROOT/app/inbox/$key/b1/batch.tsv" && grep -qx "project	$folder/Kite" "$ROOT/app/inbox/$key/b1/batch.tsv"' 'a complete batch is listed by Rushes (with the computer'"'"'s folder) and queued for the helper'
check 'call GET "{\"inbox\":\"$key/b1/files/song.wav\"}" | grep -qx "hello world"' 'the helper is given the files from the inbox'
check 'call GET "{\"inbox\":\"$key/b1/../../settings.json\"}" | grep -q "not in the inbox"' 'and nothing else'
WATCHER=$wid call POST "{}" "{\"action\":\"project\",\"name\":\"Kite\",\"saved\":\"100\",\"files\":\"12\",\"outside\":\"2\"}" db/watcher.php >/dev/null
check 'WATCHER=$wid call GET "{\"where\":\"\",\"project\":\"Kite\"}" "{}" db/watcher.php | grep -q "\"files\":\[\]\|\"files\":{}"' 'a project is known; nothing placed for it yet'
mkdir -p "$ROOT/archive/Stock Library/Music"; printf 'lala' > "$ROOT/archive/Stock Library/Music/song.wav"
check 'call POST "{}" "{\"batch\":\"$key/b1\",\"files\":\"/Users/m/song.wav\tStock Library/Music/song.wav\tsha256:ab\tmusic\t$folder/Kite\t4\n/x\t../../etc/passwd\tx\tmusic\tP\t1\"}" db/delivered.php | grep -q "\"recorded\":1,\"refused\":\[\"../../etc/passwd\"\]"' \
      'the helper says where a delivered file is now; only a file really inside the archive is taken'
check 'call POST "{}" "{\"action\":\"inbox-done\",\"batch\":\"$key/b1\"}" | grep -q "\"ok\":true" && [ ! -e "$ROOT/app/inbox/$key/b1" ]' 'placed and recorded: the inbox copy goes'
check 'WATCHER=$wid call GET "{\"where\":\"\",\"project\":\"Kite\"}" "{}" db/watcher.php | grep -q "\"/Users/m/song.wav\":{\"rel\":\"Stock Library/Music/song.wav\""' \
      'and the Watcher learns it, to point the project there'
# resting and moving aside: Rushes decides which project folders, the runner moves them
old=$(( $(date +%s) - 100 * 86400 ))
call SQL "INSERT INTO projects (path, name, saved, archived, missing, state, aside_at) VALUES
  ('PARKS/Old/Old.prproj', 'Old', $old, 'PARKS/Finished/Old/Old 1.prproj', '', 'active', 0),
  ('PARKS/Mixed/A.prproj', 'A', $old, 'x', '', 'active', 0), ('PARKS/Mixed/B.prproj', 'B', $(date +%s), 'x', '', 'active', 0),
  ('PARKS/NotKept/C.prproj', 'C', $old, '', '', 'active', 0), ('PARKS/Missing/D.prproj', 'D', $old, 'x', 'a.wav', 'active', 0)" >/dev/null
plan() { LOCAL=1 call GET "{\"plan\":\"\"}" "{}" db/projects.php; }
check '[ "$(plan)" = "aside	PARKS/Old" ]' 'only a folder asleep 90 days, kept in the archive and missing nothing, is planned to move aside'
check 'FROM=10.0.0.9 call GET "{\"plan\":\"\"}" "{}" db/projects.php | grep -q "Only the runner"' 'only the runner asks for the plan'
check 'FROM=10.0.0.9 call POST "{}" "{\"action\":\"moved\",\"lines\":\"aside\tPARKS/Mixed\tok\"}" db/projects.php | grep -q "only the runner"' 'and only the runner says what it moved'
LOCAL=1 call POST "{}" "{\"action\":\"moved\",\"lines\":\"aside\tPARKS/Old\tok\"}" db/projects.php >/dev/null
check '[ -z "$(plan)" ] && grep -q "	aside	PARKS/Old	ok" "$ROOT/app/projects-moves.tsv"' 'moved aside: recorded, and not planned again'
check 'call POST "{}" "{\"action\":\"back\",\"folder\":\"PARKS/Old\"}" db/projects.php | grep -q "Sign in"' 'Bring it back needs Manage'
check 'SIGNED=1 call POST "{}" "{\"action\":\"back\",\"folder\":\"PARKS/Mixed\"}" db/projects.php | grep -q "not moved aside"' 'and only for a folder moved aside'
SIGNED=1 call POST "{}" "{\"action\":\"back\",\"folder\":\"PARKS/Old\"}" db/projects.php >/dev/null
check '[ "$(plan)" = "back	PARKS/Old" ]' 'Bring it back is handed to the runner'
LOCAL=1 call POST "{}" "{\"action\":\"moved\",\"lines\":\"back\tPARKS/Old\tok\"}" db/projects.php >/dev/null
check '[ -z "$(plan)" ] && [ ! -s "$ROOT/app/projects-back.txt" ]' 'brought back: not asked again, and left in its place for another 90 days'

k16=$(php_key=$(grep -o "'[0-9a-f]\{64\}'" "$ROOT/app/watchers.php" | head -1 | tr -d "'"); echo "$php_key" | cut -c1-16)
SIGNED=1 call POST "{}" "{\"action\":\"forget\",\"key\":\"$k16\"}" db/pair.php >/dev/null
check 'WATCHER=$wid call GET "{\"hello\":\"\"}" "{}" db/watcher.php | grep -q "not a paired Watcher"' 'a removed computer can no longer deliver'

# another website cannot make a browser press Rushes' buttons; Rushes' own pages can
check 'ORIGIN=http://evil.example call POST "{}" "{\"action\":\"pause\",\"pass\":\"rushes\"}" | grep -q "another website"' \
      'a button pressed from another website is refused, even with the password'
check 'ORIGIN=http://nas.test call POST "{}" "{\"action\":\"pause\",\"pass\":\"rushes\"}" | grep -q "\"paused\"\|ok\|true"' \
      'the same button from Rushes itself works'
# Upload from a phone (db/upload.php): whole files, in checked pieces, into a shoot folder like a card
mkdir -p "$ROOT/archive/Library/PARKS"   # a linked folder is used only while it is on the shelf
python3 -c "import json,sys; p=sys.argv[1]; s=json.load(open(p)); s['organise']['departments']=[{'name':'Parks','folder':'PARKS'}]; json.dump(s,open(p,'w'))" "$ROOT/app/settings.json"
U='db/upload.php'
check 'call POST "{}" "{\"action\":\"start\",\"dept\":\"Parks\",\"event\":\"Kite\",\"date\":\"2026-10-02\",\"files\":\"[{\\\"name\\\":\\\"a.mov\\\",\\\"size\\\":11}]\"}" $U | grep -q "Say who you are"' 'an upload says who brings it'
check 'call POST "{}" "{\"action\":\"start\",\"uploader\":\"Maria\",\"dept\":\"Nowhere\",\"event\":\"Kite\",\"date\":\"2026-10-02\",\"files\":\"[{\\\"name\\\":\\\"a.mov\\\",\\\"size\\\":11}]\"}" $U | grep -q "from the list"' 'only into a department of the plan'
out=$(call POST "{}" "{\"action\":\"start\",\"uploader\":\"Maria\",\"dept\":\"Parks\",\"event\":\"Kite / Fest\",\"date\":\"2026-10-02\",\"files\":\"[{\\\"name\\\":\\\"IMG_1.MOV\\\",\\\"size\\\":11,\\\"mtime\\\":1790000000}]\"}" $U)
ub=$(echo "$out" | sed 's/.*"batch":"\([^"]*\)".*/\1/')
check 'echo "$out" | grep -q "\"into\":\"Library/PARKS/2026/20261002 Kite Fest\"" && [ -f "$ROOT/app/inbox/phone/$ub/meta.json" ]' 'it is given the shoot folder Rushes works out, the way a card is'
printf 'hello ' > "$ROOT/q1"; printf 'world' > "$ROOT/q2"
h1=$(sha256sum "$ROOT/q1" | cut -d" " -f1); h2=$(sha256sum "$ROOT/q2" | cut -d" " -f1)
check 'BODY="$ROOT/q1" PIECE=$h2 call POST "{\"piece\":\"\",\"batch\":\"$ub\",\"name\":\"IMG_1.MOV\",\"offset\":\"0\"}" "{}" $U | grep -q "arrived different"' 'a piece that arrives different from the one sent is not kept'
check 'BODY="$ROOT/q2" PIECE=$h2 call POST "{\"piece\":\"\",\"batch\":\"$ub\",\"name\":\"IMG_1.MOV\",\"offset\":\"6\"}" "{}" $U | grep -q "not the next piece"' 'pieces go in order'
check 'BODY="$ROOT/q1" PIECE=$h1 call POST "{\"piece\":\"\",\"batch\":\"$ub\",\"name\":\"IMG_1.MOV\",\"offset\":\"0\"}" "{}" $U | grep -q "\"have\":6,\"done\":false" && call GET "{\"have\":\"\",\"batch\":\"$ub\",\"name\":\"IMG_1.MOV\"}" "{}" $U | grep -q "\"have\":6"' 'a stopped upload carries on from what arrived'
check 'call POST "{}" "{\"action\":\"finish\",\"batch\":\"$ub\"}" $U | grep -q "Not every file"' 'it is not listed for the helper before every file is whole'
check 'BODY="$ROOT/q2" PIECE=$h2 call POST "{\"piece\":\"\",\"batch\":\"$ub\",\"name\":\"IMG_1.MOV\",\"offset\":\"6\"}" "{}" $U | grep -q "\"done\":true" && [ "$(cat "$ROOT/app/inbox/phone/$ub/files/IMG_1.MOV")" = "hello world" ] && [ "$(cat "$ROOT/app/inbox/phone/$ub/fp/IMG_1.MOV")" = "sha256:$(printf "hello world" | sha256sum | cut -d" " -f1)" ]' 'the last piece makes it whole, with its own fingerprint beside it'
check '[ "$(stat -c %Y "$ROOT/app/inbox/phone/$ub/files/IMG_1.MOV")" = 1790000000 ]' 'and the time it was shot'
check 'call POST "{}" "{\"action\":\"finish\",\"batch\":\"$ub\"}" $U | grep -q "\"queued\":true" && grep -qx "upload	phone/$ub" "$ROOT/app/ingest-queue.tsv" && grep -qx "uploader	Maria" "$ROOT/app/inbox/phone/$ub/batch.tsv" && grep -q "^into	/Volumes/VIDEO/Library/PARKS/2026/20261002 Kite Fest$" "$ROOT/app/inbox/phone/$ub/batch.tsv"' 'whole: listed, with who and where, and queued for the helper'
check 'call GET "{\"inbox\":\"phone/$ub/files/IMG_1.MOV\"}" | grep -qx "hello world"' 'the helper is given the uploaded files'
check 'call GET "{\"state\":\"\",\"batch\":\"$ub\"}" "{}" $U | grep -q "\"state\":\"\(waiting\|paused\)\""' 'the receipt can ask where it is'
printf '2026-10-02 20:00\tuploaded\tphone/%s\t1\t11\t3\tby Maria into Library/PARKS/2026/20261002 Kite Fest\n' "$ub" >> "$ROOT/app/ingest-history.tsv"
check 'call GET "{\"state\":\"\",\"batch\":\"$ub\"}" "{}" $U | grep -q "\"state\":\"placed\""' 'and hears when it is in the archive'
check 'call POST "{}" "{\"action\":\"inbox-done\",\"batch\":\"phone/$ub\"}" | grep -q "\"ok\":true" && [ ! -e "$ROOT/app/inbox/phone/$ub" ]' 'once placed, its inbox copy goes'
# The archive itself as the shelf ("/"): departments, and Projects, straight at its top
python3 -c "import json,sys; p=sys.argv[1]; s=json.load(open(p)); s['organise']['shelves']='/'; json.dump(s,open(p,'w'))" "$ROOT/app/settings.json"
check 'call POST "{}" "{\"action\":\"start\",\"uploader\":\"Maria\",\"dept\":\"Parks\",\"event\":\"Kite\",\"date\":\"2026-10-02\",\"files\":\"[{\\\"name\\\":\\\"a.mov\\\",\\\"size\\\":11}]\"}" $U | grep -q "\"into\":\"Parks/2026/20261002 Kite\""' 'with the archive itself as the shelf, a shoot goes straight into its department at the top, named properly (PARKS from the old shelf is not up there)'
python3 -c "import json,sys; p=sys.argv[1]; s=json.load(open(p)); s['organise']['shelves']='Library'; json.dump(s,open(p,'w'))" "$ROOT/app/settings.json"

# Manage → Duplicates: where the copies are, by top folder, and what each folder is (one press)
A="$ROOT/archive"
printf '100\t%s\t%s\n200\t%s\t%s\n50\t%s\t%s\n7\t%s\t%s\n' \
  "$A/ALL CARD/2022/a.mov" "$A/Library/PARKS/a.mov" "$A/ALL CARD/2023/b.mov" "$A/Library/PARKS/b.mov" \
  "$A/TO SORT/c.mov" "$A/ALL CARD/c.mov" "$A/@Recycle/d.mov" "$A/Library/d.mov" > "$ROOT/app/dedupe-plan.tsv"
check 'call GET "{}" "{}" db/dupfolders.php | grep -q "sign in"' 'where the copies are: signed in only'
out=$(SIGNED=1 call GET "{}" "{}" db/dupfolders.php)
check 'echo "$out" | grep -q "{\"name\":\"ALL CARD\",\"move\":2,\"bytes\":300,\"stay\":1,\"kind\":\"normal\"}" && echo "$out" | grep -q "\"name\":\"Library\",\"move\":0,\"bytes\":0,\"stay\":3,\"kind\":\"shelf\"" && ! echo "$out" | grep -q "@Recycle"' \
      'it counts, for each top folder, the copies that would move from it and stay in it; the shelf is marked; the recycle bin is not listed'
SIGNED=1 call POST "{}" "{\"folder\":\"ALL CARD\",\"kind\":\"cards\"}" db/dupfolders.php >/dev/null
SIGNED=1 call POST "{}" "{\"folder\":\"TO SORT\",\"kind\":\"stopover\"}" db/dupfolders.php >/dev/null
check 'python3 -c "import json,sys; d=json.load(open(sys.argv[1]))[\"duplicates\"]; sys.exit(d!={\"never_keep\":[\"TO SORT\"],\"card_dumps\":[\"ALL CARD\"]})" "$ROOT/app/settings.json" && grep -q "card	/ALL CARD/" "$ROOT/app/dedupe-rules.tsv" && grep -q "contains	/TO SORT/" "$ROOT/app/dedupe-rules.tsv"' \
      'one press says what a folder is: saved, and the duplicate rules written again'
check 'SIGNED=1 call POST "{}" "{\"folder\":\"Library\",\"kind\":\"stopover\"}" db/dupfolders.php | grep -q "your shelf"' 'the shelf cannot be made a stopover'
SIGNED=1 call POST "{}" "{\"folder\":\"ALL CARD\",\"kind\":\"normal\"}" db/dupfolders.php >/dev/null
check '! grep -q "ALL CARD" "$ROOT/app/settings.json"' 'and Normal takes it off again'
# The top bar never says "Describing" while it is switched off: what is waiting, and how to switch it on
printf 'analyze\t/Volumes/VIDEO/Meadow Park\t1\n' > "$ROOT/app/ingest-queue.tsv"
echo '{"describe_paused":true}' > "$ROOT/app/helper-control.json"
check 'call GET "{}" "{}" db/state.php | python3 -c "import json,sys; d=[x for x in json.load(sys.stdin)[\"happening\"] if \"escrib\" in json.dumps(x)]; assert d and \"Describing is off\" in json.dumps(d[0]) and \"starts beside\" not in json.dumps(d[0]), d"' \
      'paused, the top bar says describing is off, never that it starts'
rm -f "$ROOT/app/ingest-queue.tsv" "$ROOT/app/helper-control.json"
# The fingerprint test: the top bar says it is running (never "Describing"), and Activity keeps its result
printf 'ts\t%s\nphase\tmeasuring\nnote\tfingerprinted 64 of 500 stills\n' "$(date +%s)" > "$ROOT/app/describe-status.tsv"
check 'call GET "{}" "{}" db/state.php | python3 -c "import json,sys; d=[x for x in json.load(sys.stdin)[\"happening\"] if x[\"lane\"]==\"describe\"]; assert d and d[0][\"what\"]==\"Fingerprint test\" and \"64 of 500\" in d[0][\"detail\"], d"' \
      'the fingerprint test running: the top bar says so, not describing'
printf 'ts\t%s\nphase\tcomposing\nn\t3\nof\t12\nnote\tadding the composition: 3 of 12 files\n' "$(date +%s)" > "$ROOT/app/describe-status.tsv"
check 'call GET "{}" "{}" db/state.php | python3 -c "import json,sys; d=[x for x in json.load(sys.stdin)[\"happening\"] if x[\"lane\"]==\"describe\"]; assert d and d[0][\"what\"]==\"Composition\" and \"3 of 12\" in d[0][\"detail\"], d"' \
      'the composition pass running: the top bar says so'
printf 'ts\t%s\nphase\tanalysing\nsource\t/x\n' "$(date +%s)" > "$ROOT/app/describe-status.tsv"
check 'call GET "{}" "{}" db/state.php | python3 -c "import json,sys; d=[x for x in json.load(sys.stdin)[\"happening\"] if x[\"lane\"]==\"describe\"]; assert d and d[0][\"what\"]==\"Describing\", d"' \
      'and describing again once it is done'
rm -f "$ROOT/app/describe-status.tsv"
# The top bar counts folders really waiting, not the queue's old lines for folders already described
printf 'analyze\t/Volumes/VIDEO/Meadow Park\t5\nanalyze\t/Volumes/VIDEO/Picnic Shelter\t6\nanalyze\t/Volumes/VIDEO/Picnic Shelter\t6\n' > "$ROOT/app/ingest-queue.tsv"
printf '2026-11-04 10:00\tanalysed\t/Volumes/VIDEO/Meadow Park\t40\t0\t60\tasked=5\n' >> "$ROOT/app/ingest-history.tsv"
check 'call GET "{}" "{}" db/state.php | python3 -c "import json,sys; d=[x for x in json.load(sys.stdin)[\"happening\"] if x[\"lane\"]==\"describe\"]; assert d and d[0][\"detail\"].startswith(\"1 folder \"), d"' \
      'the top bar counts the folders really waiting: one described already, one waiting (listed twice) is one'
rm -f "$ROOT/app/ingest-queue.tsv"
# which fingerprint the helper proves its copies with: said, never assumed (xxHash was once missing from the app, unseen)
rep() { ORIGIN=http://nas.test call POST "{}" "{\"volumes\":\"\",\"proof\":\"$1\"}" db/report.php >/dev/null; }
rep blake2b
check 'grep -q "BLAKE2, not XXH3" "$ROOT/app/activity.tsv" && call GET "{}" "{}" db/state.php | grep -q "\"proof\":\"blake2b\""' 'a helper without XXH3 is said: in Activity once, and to Overview'
rep blake2b; check '[ "$(grep -c "BLAKE2, not XXH3" "$ROOT/app/activity.tsv")" = 1 ]' 'said once, not every minute'
rep xxh128
check 'grep -q "\"check_paused\":true" "$ROOT/app/helper-control.json" && grep -q "ready and switched off" "$ROOT/app/activity.tsv" && call GET "{}" "{}" db/state.php | grep -q "\"proof\":\"xxh128\""' \
      'the first time XXH3 is there, Check copies is ready and switched off: reading the archive again starts when the owner says'
python3 -c "import json,sys; f=sys.argv[1]; c=json.load(open(f)); c['check_paused']=False; json.dump(c,open(f,'w'))" "$ROOT/app/helper-control.json"
rep blake2b; rep xxh128
check 'python3 -c "import json,sys; assert json.load(open(sys.argv[1]))[\"check_paused\"] is False" "$ROOT/app/helper-control.json"' 'switched on, it is never switched off again by itself'
echo "Helper tests complete."
