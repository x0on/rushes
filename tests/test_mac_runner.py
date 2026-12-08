"""Rushes on a Mac: the jobs that move files (runner.py with dedupe.sh and
verify.sh), on a pretend drive, with a Mac's stat (BSD: -f, no -c) and the
awk macOS has (original-awk, when installed). Run: python3 -m unittest test_mac_runner
Nothing outside a temporary folder is touched."""
import urllib.parse
import json, os, shutil, stat, sys, tempfile, unittest, unittest.mock

HERE = os.path.dirname(os.path.abspath(__file__))
APP = os.path.join(HERE, "..", "app")
sys.path.insert(0, APP)
import runner

# A Mac's stat: -f with %z (size), %m (date), %N (name); -c is refused, as BSD stat does.
BSD_STAT = r'''#!/usr/bin/env python3
import os, sys
a = sys.argv[1:]
if not a or a[0] != "-f":
    sys.stderr.write("stat: illegal option -- c\n"); sys.exit(1)
fmt, rc = a[1], 0
for p in a[2:]:
    try: st = os.stat(p)
    except OSError: rc = 1; continue
    print(fmt.replace("%z", str(st.st_size)).replace("%m", str(int(st.st_mtime))).replace("%N", p))
sys.exit(rc)
'''


class MacJobs(unittest.TestCase):
    def setUp(self):
        self.t = tempfile.mkdtemp()
        self.web, self.a = os.path.join(self.t, "web"), os.path.join(self.t, "Drive")
        os.makedirs(os.path.join(self.web, "queue"))
        shutil.copy(os.path.join(APP, "rules.json"), self.web)
        json.dump({"archive": {"local": self.a, "web": self.web}}, open(os.path.join(self.web, "settings.json"), "w"))
        b = os.path.join(self.t, "bin"); os.makedirs(b)
        open(os.path.join(b, "stat"), "w").write(BSD_STAT)
        os.chmod(os.path.join(b, "stat"), 0o755)
        if shutil.which("original-awk"):
            os.symlink(shutil.which("original-awk"), os.path.join(b, "awk"))
        self.path = os.environ["PATH"]; os.environ["PATH"] = b + os.pathsep + self.path
        self.r = runner.Runner(self.web, "http://127.0.0.1:9")

    def tearDown(self):
        os.environ["PATH"] = self.path
        shutil.rmtree(self.t)

    def put(self, rel, data):
        p = os.path.join(self.a, rel); os.makedirs(os.path.dirname(p), exist_ok=True)
        open(p, "wb").write(data); return p

    def log(self):
        return open(os.path.join(self.web, "job.log")).read()

    def test_a_dropped_share_is_connected_again_by_macos(self):
        b = os.path.join(self.t, "bin")
        self.r.share_noted({self.t: "smbfs", "/Volumes/Card": "exfat"}, {self.t: "//alex@files.example.org/Media$", "/Volumes/Card": "/dev/disk4s1"})
        self.assertEqual(json.load(open(os.path.join(self.web, "shares.json")))[self.a], "smb://alex@files.example.org/Media$")
        self.assertIn("is on the share smb://alex@files.example.org/Media$", self.log())     # said once, so it can be checked
        # macOS cannot reach it yet: said, and tried again a minute later, not at once
        open(os.path.join(b, "osascript"), "w").write("#!/bin/sh\necho \"$2\" >> \"$0.asked\"\necho 'execution error: There was a problem connecting to the server (-36)' >&2\nexit 1\n")
        os.chmod(os.path.join(b, "osascript"), 0o755)
        self.r.reconnect(); self.r.reconnect()
        st = json.load(open(os.path.join(self.web, "reconnect.json")))
        self.assertEqual((st["tries"], st["url"]), (1, "smb://alex@files.example.org/Media$"))
        self.assertIn("(-36)", st["why"]); self.assertIn("tried again in 1 minute", self.log())
        self.assertEqual(open(os.path.join(b, "osascript.asked")).read(), 'mount volume "smb://alex@files.example.org/Media$"\n')
        # next try: macOS connects it (with the Keychain's password); said, and the note is cleared
        open(os.path.join(b, "osascript"), "w").write(f"#!/bin/sh\nmkdir -p '{self.a}'\n")
        self.r._rc["last"] = 0
        self.r.reconnect()
        self.assertTrue(os.path.isdir(self.a)); self.assertFalse(os.path.exists(os.path.join(self.web, "reconnect.json")))
        self.assertIn("is connected again", self.log())
        self.assertIn("dropped and Rushes connected it again", open(os.path.join(self.web, "activity.tsv")).read())

    def test_duplicates_scan_plan_move_check_put_back(self):
        big = os.urandom(300_000)
        kept = self.put("Parks/2026/A.mov", big)
        copy = self.put("Card dumps/card 1/clip A.mov", big)
        # same size, same first and last 64 KB, one byte different in the middle: not the same file
        other = bytearray(big); other[150_000] ^= 1
        self.put("Card dumps/card 1/B.mov", bytes(other))
        for i in (1, 2):                              # identical frames of a sequence: never moved
            self.put(f"Parks/matte/m_{i:05d}.png", b"same")
        # never compared: the system's sidecars, and Premiere's previews (Cache looks after those)
        for d in ("Parks", "Library"):
            self.put(f"{d}/._clip.mov", b"\0" * 4096); self.put(f"{d}/Audio Previews/x 48000.cfa", b"cfa" * 100)
        self.assertTrue(self.r.build_index())
        self.r.job("scan", {})
        res = open(os.path.join(self.web, "results_duplicates.txt")).read()
        self.assertEqual(res.count("---- Size"), 2, res)            # the clip, and the frames
        self.assertIn(f'"{copy}"', res); self.assertNotIn("B.mov", res)
        self.assertNotIn("._clip", res); self.assertNotIn(".cfa", res)
        self.assertTrue(os.path.getsize(os.path.join(self.web, "dup-hashes.tsv")))
        # the card dump is in another top folder: it goes only because a rule says it passes files through
        open(os.path.join(self.web, "dedupe-rules.tsv"), "w").write("1000\tcontains\t/@Recycle/\n500\tcontains\t/Card dumps/\n")
        self.r.job("plan", {"KEEP_SIDE": "short"})
        plan = open(os.path.join(self.web, "dedupe-plan.tsv")).read().splitlines()
        self.assertEqual(len(plan), 1, plan)
        self.assertEqual(plan[0].split("\t")[1:], [copy, kept])
        self.r.job("apply", {"KEEP_SIDE": "short", "DEST": "/etc"})               # a holding folder outside: refused
        moved = os.path.join(self.a, "_Recently Removed", "Card dumps/card 1/clip A.mov")
        self.assertTrue(os.path.isfile(moved) and not os.path.exists(copy) and os.path.isfile(kept))
        self.assertEqual(open(os.path.join(self.web, "holding-kb.txt")).read().split()[1], "1", "one file in Recently Removed")
        self.assertGreater(int(open(os.path.join(self.web, "removed-at.txt")).read()), 0, "since when: its age is said")
        self.assertNotIn(copy, open(os.path.join(self.web, "index.txt")).read())
        self.r.job("verify", {})
        self.assertIn("VERDICT\tSAFE", open(os.path.join(self.web, "verify-result.tsv")).read(), self.log())
        self.r.job("undo", {})
        self.assertTrue(os.path.isfile(copy) and not os.path.exists(moved))

    def test_mtimes_with_a_macs_stat(self):
        old = self.put("Parks/old.mov", b"x" * 5000); os.utime(old, (1e9, 1e9))
        new = self.put("Parks/A long folder name/new.mov", b"x" * 5000)
        self.r.build_index(); self.r.job("scan", {})
        open(os.path.join(self.web, "dedupe-rules.tsv"), "w").write("1000\tcontains\t/@Recycle/\n")
        self.r.job("plan", {"KEEP_SIDE": "oldest"})
        self.assertEqual(open(os.path.join(self.web, "dedupe-plan.tsv")).read().split("\t")[1:],
                         [new, old + "\n"], self.log())

    def test_different_jobs_left_alone_and_remove_one_kind(self):
        same = os.urandom(200_000)
        a = self.put("Parks Promo/clip.mov", same); b = self.put("Library Opening/clip.mov", same)   # two jobs
        img = os.urandom(5000)
        i1 = self.put("Parks Promo/photos/IMG_1.HEIC", img); i2 = self.put("Parks Promo/photos/IMG_1 2.HEIC", img)
        w = os.urandom(7000)
        w1 = self.put("Parks Promo/AUDIO/steps.wav", w); w2 = self.put("Parks Promo/AUDIO/MATERIAL/steps.wav", w)
        self.r.build_index(); self.r.job("scan", {})
        open(os.path.join(self.web, "dedupe-rules.tsv"), "w").write("1000\tcontains\t/@Recycle/\n")
        self.r.job("plan", {"KEEP_SIDE": "short"})
        plan = [l.split("\t") for l in open(os.path.join(self.web, "dedupe-plan.tsv")).read().splitlines()]
        self.assertEqual(sorted(p[1] for p in plan), sorted([i2, w2]), plan)
        left = open(os.path.join(self.web, "dedupe-left.tsv")).read()
        self.assertIn(a if a in left.split("\t")[1] else b, left); self.assertEqual(len(left.splitlines()), 1, left)
        # Remove for one kind: only the copy written down moves; the other stays planned
        open(os.path.join(self.web, "dedupe-pick.txt"), "w").write(i2 + "\n")
        self.r.job("apply", {"KEEP_SIDE": "short", "PICK": "1"})
        self.assertFalse(os.path.exists(i2)); self.assertTrue(os.path.isfile(w2) and os.path.isfile(a) and os.path.isfile(b))
        rest = open(os.path.join(self.web, "dedupe-plan.tsv")).read()
        self.assertNotIn(i2, rest); self.assertIn(w2, rest)
        self.assertFalse(os.path.exists(os.path.join(self.web, "dedupe-plan.tsv.done")), "not all of it: not shown as done")
        self.assertFalse(os.path.exists(os.path.join(self.web, "dedupe-pick.txt")), "used once")
        open(os.path.join(self.web, "dedupe-pick.txt"), "w").write(w2 + "\n" + a + "\n")     # a copy not in the plan: ignored
        self.r.job("apply", {"KEEP_SIDE": "short", "PICK": "1"})
        self.assertFalse(os.path.exists(w2)); self.assertTrue(os.path.isfile(a) and os.path.isfile(b), "different jobs: never moved")
        self.assertTrue(os.path.exists(os.path.join(self.web, "dedupe-plan.tsv.done")))

    def caches(self):
        files = [self.put("Edit/Media Cache Files/a.cfa", b"c" * 10),
                 self.put("Edit/Adobe Premiere Pro Auto-Save/p.prproj", b"p"),
                 self.put("Photos/CaptureOne/Settings153/IMG.cos", b"edits"),
                 self.put("Photos/CaptureOne/Cache/Proxies/IMG.cop", b"proxy")]
        open(os.path.join(self.web, "cache-files.txt"), "w").write("\n".join(files + ["/etc/passwd"]) + "\n")
        return files

    def test_caches_moved_aside_on_a_shared_archive_and_put_back(self):
        cfa, auto, cos, cop = self.caches()
        self.r.job("cacheclean", {})
        hold = os.path.join(self.a, "_Recently Removed", "_media-cache")
        self.assertTrue(os.path.isfile(os.path.join(hold, "Edit/Media Cache Files/a.cfa")) and not os.path.exists(cfa))
        self.assertTrue(os.path.isfile(auto) and os.path.isfile(cos), "auto-save and Capture One's edits are never touched")
        self.assertFalse(os.path.exists(cop))
        self.r.job("cache-undo", {})
        self.assertTrue(os.path.isfile(cfa) and os.path.isfile(cop))

    def test_caches_are_never_deleted_by_themselves_even_on_own_drives(self):
        s = json.load(open(os.path.join(self.web, "settings.json"))); s["archive"]["own"] = True     # the old switch: no longer read
        json.dump(s, open(os.path.join(self.web, "settings.json"), "w"))
        cfa, auto, cos, cop = self.caches()
        self.r.job("cacheclean", {"WHO": "Ana"})
        hold = os.path.join(self.a, "_Recently Removed", "_media-cache")
        self.assertTrue(os.path.isfile(os.path.join(hold, "Edit/Media Cache Files/a.cfa")), "moved into Recently Removed, not deleted")
        self.assertFalse(os.path.exists(os.path.join(self.web, "cache-deleted.tsv")))
        said = open(os.path.join(self.web, "activity.tsv")).read()
        self.assertIn("\tAna\tRemoved 2 cache files into Recently Removed", said)
        self.assertIn("1 not there now", said)             # /etc/passwd on the list: outside every drive, said, not hidden
        self.assertTrue(os.path.exists(os.path.join(self.web, "manifest.tsv")), "something moved: the archive is read again")

    def test_a_drive_that_refuses_is_said_and_the_removal_still_finishes(self):
        """0.18.2: the first file a server would not let go of ended the whole job: nothing in Activity, the archive not read again."""
        cfa, auto, cos, cop = self.caches()
        real = runner.ts.rename_new
        def refuse(f, d):
            if f.endswith("IMG.cop"): raise PermissionError(13, "Permission denied")
            return real(f, d)
        runner.ts.rename_new = refuse
        try: self.r.job("cacheclean", {"WHO": "Ana"})
        finally: runner.ts.rename_new = real
        said = open(os.path.join(self.web, "activity.tsv")).read()
        self.assertIn("\tAna\tRemoved 1 cache files into Recently Removed", said)
        self.assertIn("1 left on " + os.path.basename(self.a) + ": it would not be written to (Permission denied)", said)
        self.assertTrue(os.path.isfile(cop) and not os.path.exists(cfa))

    def test_where_footage_was_shot_is_read_from_the_file_and_a_file_away_is_passed_by(self):
        """0.18.6: the location a drone or a phone wrote in its file, read a few at a time into gps.tsv; a file with
        none is written down too (not read twice); one that is not there now is passed by, and asked for again later."""
        a = self.put("Parks/DJI_0001.MP4", b"a"); b = self.put("Parks/IMG_0002.MOV", b"b"); c = self.put("Parks/IMG_0003.MOV", b"c")
        gone = os.path.join(self.a, "Parks", "DJI_0000.MP4")
        ff = os.path.join(self.t, "ffmpeg")
        open(ff, "w").write("#!/bin/sh\nfor x; do f=$x; done\ncase \"$f\" in\n*DJI_0001*) echo '    location        : +25.845403-80.378566+93.200' >&2 ;;\n"
                            "*IMG_0002*) echo '  com.apple.quicktime.location.ISO6709: +25.8465-080.3812+001.576/' >&2 ;;\n*) echo '  creation_time : 2024-01-01' >&2 ;;\nesac\nexit 1\n")
        os.chmod(ff, 0o755); asked = []
        def get(path, timeout):
            asked.append(path); return "\n".join([gone, a, b, c]) if path.endswith("after=") else ""
        with unittest.mock.patch.object(self.r, "ffmpeg", return_value=ff), unittest.mock.patch.object(self.r, "get", side_effect=get):
            self.r.places_pass()
            rows = [l.split("\t") for l in open(os.path.join(self.web, "gps.tsv")).read().splitlines()]
            self.assertEqual(rows, [[a, "25.845403", "-80.378566"], [b, "25.8465", "-80.3812"], [c, "", ""]])
            self.assertEqual(self.r.gps_after, c)
            self.r.places_pass()                               # nothing after the last: from the top again the next minute
            self.assertIn(urllib.parse.quote(c), asked[-1]); self.assertEqual(self.r.gps_after, "")
        self.assertEqual(len(open(os.path.join(self.web, "gps.tsv")).read().splitlines()), 3)

    def test_a_removal_with_no_list_says_so_and_never_removed_0(self):
        """0.18.1: the page's list was never written (its sign-in was asked too late), and Activity said "Removed 0 cache files"."""
        self.put("Edit/a.mov", b"v")
        self.r.job("cacheclean", {"WHO": "Ana"})
        said = open(os.path.join(self.web, "activity.tsv")).read()
        self.assertIn("\tAna\tNothing removed: the list of cache files was not made", said)
        self.assertNotIn("Removed 0", said)

    def test_delete_all_deletes_what_a_person_removed_in_tidy_up(self):
        """Tidy up's Move to Recently Removed writes removed-moves.tsv; Delete All deletes those, and keeps a file with no record."""
        held = self.put("_Recently Removed/VIDEOS/Parks/x.mov", b"x"); stray = self.put("_Recently Removed/stray.mov", b"y")
        open(os.path.join(self.web, "removed-moves.tsv"), "w").write(os.path.join(self.a, "VIDEOS/Parks/x.mov") + "\t" + held + "\n")
        self.r.job("empty", {"WHO": "Ana"})
        self.assertFalse(os.path.exists(held), "removed by a person, deleted by Delete All")
        self.assertTrue(os.path.exists(stray), "no record of where it came from: it stays")

    def test_the_old_holding_folder_becomes_recently_removed_and_recover_still_works(self):
        big = os.urandom(5000)
        kept = self.put("Parks/A.mov", big); old = self.put("_duplicates/Cards/A.mov", big)
        open(os.path.join(self.web, "dedupe-moves.tsv"), "w").write(f"{self.a}/Cards/A.mov\t{old}\t5000\n")
        self.r.holding()
        new = os.path.join(self.a, "_Recently Removed", "Cards/A.mov")
        self.assertTrue(os.path.isfile(new) and not os.path.exists(os.path.join(self.a, "_duplicates")), "renamed, on the same drive")
        self.assertIn(new, open(os.path.join(self.web, "dedupe-moves.tsv")).read(), "the record of what moved follows it")
        self.r.job("undo", {})
        self.assertTrue(os.path.isfile(os.path.join(self.a, "Cards/A.mov")), "Recover finds it in its new place")

    def test_delete_all_deletes_only_recently_removed_when_asked(self):
        big = os.urandom(5000)
        kept = self.put("Parks/A.mov", big); copy = self.put("Card dumps/card 1/A.mov", big)    # the longer path goes
        open(os.path.join(self.web, "dedupe-rules.tsv"), "w").write("1000\tcontains\t/@Recycle/\n500\tcontains\t/Card dumps/\n")    # run.php writes them
        self.r.build_index(); self.r.job("find", {})
        self.assertEqual(len(open(os.path.join(self.web, "dedupe-plan.tsv")).read().splitlines()), 1, "Find: scan and plan in one")
        self.r.job("apply", {"WHO": "Ana"})
        gone = os.path.join(self.a, "_Recently Removed", "Card dumps/card 1/A.mov")
        self.assertTrue(os.path.isfile(gone))
        self.r.job("empty", {"WHO": "Ana"})
        self.assertFalse(os.path.exists(gone), "deleted, for good")
        self.assertTrue(os.path.isfile(kept), "the copy kept is never touched")
        self.assertNotIn(gone, open(os.path.join(self.web, "dedupe-moves.tsv")).read(), "Recover forgets what is gone")
        self.assertEqual(open(os.path.join(self.web, "holding-kb.txt")).read().split(), ["0", "0"])
        said = open(os.path.join(self.web, "activity.tsv")).read()
        self.assertIn("\tAna\tRemoved 1 duplicate copy on Drive into Recently Removed", said)
        self.assertIn("\tAna\tDeleted for good from Recently Removed on Drive: 1 file", said)

    def test_delete_all_keeps_a_duplicate_whose_kept_copy_changed(self):
        # Report #2: the copy that stays changed after the scan (same size): the one held may be
        # the last good one. verify says so, and Delete All keeps it.
        big = os.urandom(5000)
        kept = self.put("Parks/A.mov", big); self.put("Card dumps/card 1/A.mov", big)
        open(os.path.join(self.web, "dedupe-rules.tsv"), "w").write("1000\tcontains\t/@Recycle/\n500\tcontains\t/Card dumps/\n")
        self.r.build_index(); self.r.job("find", {}); self.r.job("apply", {})
        held = os.path.join(self.a, "_Recently Removed", "Card dumps/card 1/A.mov")
        open(kept, "wb").write(b"B" * 5000)
        self.r.job("verify", {})
        self.assertIn("VERDICT\tUNSAFE", open(os.path.join(self.web, "verify-result.tsv")).read())
        self.r.job("empty", {"WHO": "Ana"})
        self.assertEqual(open(held, "rb").read(), big, "kept: it may be the last good copy")
        self.assertIn(held, open(os.path.join(self.web, "dedupe-moves.tsv")).read(), "Recover still knows it")
        self.assertIn("no longer the same as the copy that stays", open(os.path.join(self.web, "activity.tsv")).read())

    def test_a_file_delete_all_could_not_delete_keeps_its_record(self):
        # Report #5: one held file cannot be deleted; Recover must still know where it came from.
        a = self.put("_Recently Removed/_media-cache/x.pek", b"1"); b = self.put("_Recently Removed/_media-cache/y.pek", b"2")
        open(os.path.join(self.web, "cache-moves.tsv"), "w").write(f"{self.a}/x.pek\t{a}\n{self.a}/y.pek\t{b}\n")
        self.r.removed_at("", 1000)
        remove = os.remove
        def refuse(p):
            if p == a: raise PermissionError(1, "Operation not permitted")
            remove(p)
        with unittest.mock.patch.object(runner.os, "remove", side_effect=refuse):
            self.r.empty(self.a, "", "Ana")
        moves = open(os.path.join(self.web, "cache-moves.tsv")).read()
        self.assertIn(a, moves); self.assertNotIn(b, moves)
        self.assertEqual(self.r.removed_at(""), 1000, "what is left keeps its age")

    def test_a_stuck_operation_is_not_started_again_beside_itself(self):
        # Report #6: walked away from is not finished.
        stuck, ran = __import__("threading").Event(), []
        self.assertFalse(self.r.v("database copy", stuck.wait, 0.1))
        self.assertFalse(self.r.v("database copy", lambda: ran.append(1)))
        self.assertEqual(ran, [], "not started a second time while the first is still out")
        self.assertIn("has not finished yet", self.log())
        stuck.set(); self.r.pending["database copy"].join(2)
        self.assertTrue(self.r.v("database copy", lambda: ran.append(1)))
        self.assertEqual(ran, [1])

    def test_delete_all_walks_away_from_a_read_that_stalls_and_keeps_the_file(self):
        # Review of 0.12.5 (comment 2): a drive that lists folders but stalls reading a file.
        big = os.urandom(5000)
        self.put("Parks/A.mov", big); self.put("Card dumps/card 1/A.mov", big)
        open(os.path.join(self.web, "dedupe-rules.tsv"), "w").write("1000\tcontains\t/@Recycle/\n500\tcontains\t/Card dumps/\n")
        self.r.build_index(); self.r.job("find", {}); self.r.job("apply", {})
        held = os.path.join(self.a, "_Recently Removed", "Card dumps/card 1/A.mov")
        stuck = __import__("threading").Event()
        self.r.quiet = 0.5
        with unittest.mock.patch.object(runner.ts, "same_bytes", side_effect=lambda a, b, tick=None: stuck.wait()):
            self.r.job("empty", {})
            self.assertTrue(os.path.isfile(held), "not proven a duplicate: it stays")
            self.assertIn(held, open(os.path.join(self.web, "dedupe-moves.tsv")).read())
            self.assertIn("gave no data for 0.5s", self.log())
            self.r.job("empty", {})                     # pressed again while the first read is still stuck
            self.assertIn("not started again until it does", self.log())
        stuck.set()

    def test_pause_stops_a_long_read_between_pieces(self):
        self.put("x.mov", b"1")
        pieces = []
        def endless(tick):
            while True:
                pieces.append(1); tick()
                if len(pieces) == 3:
                    open(os.path.join(self.web, "helper-control.json"), "w").write('{"paused": true}')
                __import__("time").sleep(0.05)
        done, _ = self.r.watched("a long read", endless)
        self.assertFalse(done)
        self.assertLess(len(pieces), 60, "stopped within a second or so of Pause")

    def test_heavy_reading_waits_while_the_helper_copies(self):
        self.put("x.mov", b"1")                      # the archive is there
        st = os.path.join(self.web, "ingest-status.tsv")
        open(st, "w").write("phase\tcopying\n")
        self.assertTrue(self.r.copying())
        waits = []
        def sleep(_):
            waits.append(1); open(st, "w").write("phase\twaiting\n")     # the copy finishes
        with unittest.mock.patch.object(runner.time, "sleep", side_effect=sleep):
            self.r.make_way()
        self.assertEqual(waits, [1])
        self.assertIn("waiting while copying uses the disk", self.log())
        os.utime(st, (0, 0)); open(st, "a").close(); os.utime(st, (0, 0))
        self.assertFalse(self.r.copying(), "a status nobody has renewed for ten minutes is not a copy")

    def test_nothing_moves_while_paused(self):
        p = self.put("a/x.mov", b"1"); self.put("b/x.mov", b"1")
        self.r.build_index()
        open(os.path.join(self.web, "helper-control.json"), "w").write('{"paused": true}')
        self.r.job("scan", {})
        self.assertFalse(os.path.exists(os.path.join(self.web, "results_duplicates.txt")))
        self.assertIn("nothing was done", self.log())


class SoftwareProxies(MacJobs):
    def test_in_software_with_the_encoder_this_ffmpeg_has(self):
        ff = os.path.join(self.t, "ff"); enc = os.path.join(self.t, "enc.txt")
        open(ff, "w").write(f"#!/bin/sh\ncat '{enc}'\n"); os.chmod(ff, 0o755)
        open(enc, "w").write(" V....D libx264              H.264\n V....D libopenh264          OpenH264\n")
        self.assertEqual(self.r.soft_encoder(ff, 720)[:2], ["-c:v", "libx264"], "x264 where the ffmpeg has it")
        self.r._soft = None; open(enc, "w").write(" V....D libopenh264          OpenH264\n V....D h264_videotoolbox    VideoToolbox\n")
        self.assertEqual(self.r.soft_encoder(ff, 720), ["-c:v", "libopenh264", "-b:v", "6M"], "OpenH264 with the FFmpeg Rushes downloads (no GPL part), at a rate")
        self.assertEqual(self.r.soft_encoder(ff, 1080)[-1], "10M")


class JobFile(unittest.TestCase):
    def test_the_first_line_that_names_a_field_counts(self):
        f = runner.Runner.job_fields(["ACTION=transfer\n", "DEST=/a/x\n", "ACTION=pull-copy\n", "TO=/tmp/anywhere\n", "no equals\n"])
        self.assertEqual(f, {"ACTION": "transfer", "DEST": "/a/x", "TO": "/tmp/anywhere"}, "a line smuggled in below never replaces what Rushes wrote")


class TheViewer(MacJobs):
    """runner.py viewer(): Search for people without Rushes, written onto the archive after the catalogue's daily copy."""
    def test_written_once_for_each_copy_and_never_half(self):
        import sqlite3, glob
        os.makedirs(os.path.join(self.a, "VIDEOS"))
        db = sqlite3.connect(os.path.join(self.web, "db-copy.sqlite"))
        db.executescript("""CREATE TABLE files (id INTEGER PRIMARY KEY, path TEXT, name TEXT, ext TEXT, kind TEXT, bytes INTEGER, dept TEXT, year TEXT, event TEXT);
            CREATE TABLE media (file_id INTEGER PRIMARY KEY, width, height, fps, codec, duration, proxy_at, recorded, timecode, reel, camera, asis);
            CREATE TABLE labels (path TEXT PRIMARY KEY, label TEXT, why TEXT, vkey TEXT, vrank INTEGER);
            CREATE TABLE moments (fp, path, kind, shot, start_s, end_s, what, on_screen, themes, tags, shot_size, people, ages, light, part_of_day, mood, language, model, hay, comp);""")
        db.execute("INSERT INTO files (path, name, kind, bytes) VALUES (?, 'a.mov', 'video', 9)", (self.a + "/VIDEOS/a.mov",))
        db.execute("INSERT INTO moments (fp, path, kind, shot, start_s, end_s, what, hay) VALUES ('ab', ?, 'shot', 0, 0, 1, 'A kite', 'a kite')", (self.a + "/VIDEOS/a.mov",))
        db.commit(); db.close()
        asked = []
        self.r.get = lambda path, timeout: asked.append(path) or '<html class="vw">RUSHES_LIST</html>'
        self.r.viewer()
        self.assertEqual(asked, ["/db/find.php?viewer=1"])
        self.assertEqual(open(os.path.join(self.a, "Rushes Viewer.html")).read(), '<html class="vw">RUSHES_LIST</html>')
        self.assertEqual(sorted(os.listdir(os.path.join(self.a, "_rushes", "viewer"))), ["files.js", "info.js", "moments.js", "words.js"], "the lists, and nothing half written")
        self.assertFalse(glob.glob(os.path.join(self.web, "*viewer-lists*")) or glob.glob(os.path.join(self.web, "*.js")), "the catalogue's words are never left in the web folder")
        self.r.viewer(); self.assertEqual(len(asked), 1, "the same copy, the same Rushes, the same settings: not made again")
        os.utime(os.path.join(self.web, "db-copy.sqlite"), (1, 1)); self.r.viewer(); self.assertEqual(len(asked), 2, "a new copy of the catalogue: made again")
        self.r.get = lambda path, timeout: "Sign in"
        os.utime(os.path.join(self.web, "db-copy.sqlite"), (2, 2)); self.r.viewer()
        self.assertIn("RUSHES_LIST", open(os.path.join(self.a, "Rushes Viewer.html")).read(), "a page that is not the Viewer never takes its place")


class Rescue(unittest.TestCase):
    """Rescue: broken copies in the archive found (empty, too small, another file's data inside) and, ticked,
    replaced by their good copy, read back byte for byte; the broken one goes to Recently Removed."""
    setUp, tearDown, put = MacJobs.setUp, MacJobs.tearDown, MacJobs.put

    def test_a_sidecar_or_a_camera_name_is_not_sure_by_its_name_and_size(self):
        import sqlite3
        xml = b"<?xml version='1.0'?><NonRealTimeMeta/>"
        other = os.path.join(self.t, "OldServer", "FEB", "SHOOT 3", "data", "CAM3", "C0051M01.XML")
        card = os.path.join(self.t, "OldServer", "MAR", "Kite", "CLIP", "C0052M01.XML")
        fx = os.path.join(self.t, "OldServer", "AUG", "Bike", "FX30.0944.MP4")
        for f, b in ((other, xml), (card, xml), (fx, b"\x00\x00\x00\x18ftypmp42" + b"x" * 70000)):
            os.makedirs(os.path.dirname(f), exist_ok=True); open(f, "wb").write(b)
        db = sqlite3.connect(os.path.join(self.web, "rushes.sqlite"))
        db.execute("CREATE TABLE IF NOT EXISTS files (path TEXT, name TEXT, bytes INTEGER)")
        db.executemany("INSERT INTO files VALUES (?, ?, ?)", [(x, os.path.basename(x), os.path.getsize(x)) for x in (other, card, fx)])
        db.commit(); db.close()
        b1 = self.put("VIDEOS/APR/PENSIONS/CLIPS/C0051M01.XML", b"\x00" * 50)      # another month's sidecar
        b2 = self.put("VIDEOS/APR/Garden/CLIP/C0052M01.XML", b"\x00" * 50)        # only a card's own CLIP in common
        b3 = self.put("VIDEOS/SEP/Walk/FX30.0944.MP4", b"")                      # a camera's counter
        self.r.job("rescue-scan", {})
        rows = {l.split("\t")[0]: l.rstrip("\n").split("\t") for l in open(os.path.join(self.web, "rescue-found.tsv"))}
        for b in (b1, b2, b3):
            self.assertEqual((rows[b][4] != "", rows[b][7]), (True, "0"), f"{b}: offered, but as same name only")

    def test_a_job_cut_short_by_a_restart_is_said_and_cleared(self):
        open(os.path.join(self.web, "job-status.txt"), "w").write("running: rescue-scan\n")
        open(os.path.join(self.web, "job-pid.txt"), "w").write(f"{os.getpid()}\n")
        self.r.interrupted()
        self.assertIn("running", open(os.path.join(self.web, "job-status.txt")).read(), "its process is still there: left alone")
        open(os.path.join(self.web, "job-pid.txt"), "w").write("999999\n")
        self.r.interrupted()
        self.assertEqual(open(os.path.join(self.web, "job-status.txt")).read(), "idle\n", "its process is gone: no longer said to run")
        self.assertFalse(os.path.exists(os.path.join(self.web, "job-pid.txt")))

    def test_stop_stops_only_the_job_it_was_pressed_for(self):
        self.r.now_job = "rescue-apply"
        open(os.path.join(self.web, "job-stop.txt"), "w").write("rescue-scan\n")
        self.assertFalse(self.r.stop_asked(), "a Stop pressed for another job is not this one's")
        open(os.path.join(self.web, "job-stop.txt"), "w").write("rescue-apply\n")
        self.assertTrue(self.r.stop_asked() and not self.r.may_v(), "Stop: this job stops at its next safe point")
        self.r.now_job = None
        self.assertFalse(self.r.stop_asked(), "and nothing else does")

    def test_small_real_files_and_code_are_not_called_broken(self):
        self.put("VIDEOS/FX/Thud.mp4", b"\x00\x00\x00\x18ftypmp42" + b"x" * 49000)        # a real 49 KB sound effect
        self.put("VIDEOS/App/node_modules/jiti/index.d.mts", b"\x47" + b"x" * 100)          # in an app's code: never looked at
        self.put("VIDEOS/App/src/types.d.mts", b"export type X = string;\n")               # TypeScript, not a clip
        bad = self.put("VIDEOS/FX/overlay.mov", b"x" * 110)
        self.r.job("rescue-scan", {})
        rows = [l.split("\t")[0] for l in open(os.path.join(self.web, "rescue-found.tsv"))]
        self.assertEqual(rows, [bad], "only the 110-byte .mov is broken")

    def test_a_server_whose_files_could_not_be_read_is_said(self):
        fake = os.path.join(self.t, "bin", "ssh")              # the server answers nothing (as a failing command would)
        open(fake, "w").write('#!/bin/sh\necho "sh: od: unrecognized option" >&2\n')
        os.chmod(fake, 0o755)
        os.makedirs(os.path.join(self.web, "ssh"), exist_ok=True)
        s = json.load(open(os.path.join(self.web, "settings.json")))
        s["ssh_sources"] = [{"name": "QNAP", "host": "admin@nas.local", "path": "/share/VIDEO"}]
        json.dump(s, open(os.path.join(self.web, "settings.json"), "w"))
        key = [x["key"] for x in self.r.ssh_servers()][0]
        open(os.path.join(self.web, "ssh", key + ".tsv"), "w").write("120000\t/share/VIDEO/Kite/Clip0007.MXF\n")
        self.put("VIDEOS/Kite/Clip0007.MXF", b"")
        self.r.job("rescue-scan", {})
        said = json.load(open(os.path.join(self.web, "rescue-ssh.json")))
        self.assertEqual((said["QNAP"]["want"], said["QNAP"]["read"]), (1, 0))
        self.assertIn("od", said["QNAP"]["why"], "what ssh said is kept, for the page")

    def test_broken_files_are_found_and_rescued_from_their_source(self):
        mp4 = b"\x00\x00\x00\x18ftypmp42" + os.urandom(200000)
        src = os.path.join(self.t, "OldServer", "Card"); os.makedirs(src)
        for n, b in (("C0153.MP4", mp4), ("C0155M01.XML", b"<?xml version='1.0'?><x/>"), ("C0163.MP4", mp4[::-1][:100] + mp4)):
            open(os.path.join(src, n), "wb").write(b)
        empty = self.put("VIDEOS/Card/C0153.MP4", b"")
        swapped = self.put("VIDEOS/Card/C0155M01.XML", mp4)                 # a video's bytes in a sidecar
        fine = self.put("VIDEOS/Card/C0154.MP4", mp4)
        self.put("VIDEOS/Card/C0156.MP4", b"\x00" * 70000)                  # not a clip inside, no copy anywhere
        os.makedirs(os.path.join(self.a, "_rushes", "origin"))
        open(os.path.join(self.a, "_rushes", "origin", "1 old copied.tsv"), "w").write(
            "".join(f"copied\t{src}/{n}\t{self.a}/VIDEOS/Card/{n}\t1\n" for n in ("C0153.MP4", "C0155M01.XML")))
        self.r.job("rescue-scan", {})
        rows = {l.split("\t")[0]: l.rstrip("\n").split("\t") for l in open(os.path.join(self.web, "rescue-found.tsv"))}
        self.assertEqual(set(rows), {empty, swapped, os.path.join(self.a, "VIDEOS/Card/C0156.MP4")}, "only the broken ones")
        self.assertTrue(rows[empty][2].startswith("empty") and rows[empty][4] == os.path.join(src, "C0153.MP4"), "its good copy: where it came from")
        self.assertEqual(rows[os.path.join(self.a, "VIDEOS/Card/C0156.MP4")][4], "", "no good copy anywhere: said, nothing invented")
        self.assertEqual(rows[empty][7], "1", "its own source: sure")
        open(os.path.join(self.web, "rescue-pick.tsv"), "w").write(f"{empty}\t{src}/C0153.MP4\n{swapped}\t{src}/C0155M01.XML\n")
        self.r.job("rescue-apply", {"WHO": "Ana"})
        self.assertEqual(open(empty, "rb").read(), mp4, "the good one in its place")
        self.assertTrue(open(swapped, "rb").read().startswith(b"<?xml"))
        self.assertEqual(os.path.getsize(os.path.join(self.a, "_Recently Removed", "VIDEOS/Card/C0153.MP4")), 0, "the broken one kept in Recently Removed")
        self.assertIn(empty + "\t", open(os.path.join(self.web, "removed-moves.tsv")).read())
        self.assertEqual(open(fine, "rb").read(), mp4, "a good file is never touched")
        self.assertNotIn(empty, open(os.path.join(self.web, "rescue-found.tsv")).read(), "rescued: off the list")


class RescueByName(unittest.TestCase):
    """A file of the same name is a good copy for sure only with more than the name: cameras number clips the same
    on every card. Read from Search (rushes.sqlite) as Rushes keeps it."""
    setUp, tearDown, put = MacJobs.setUp, MacJobs.tearDown, MacJobs.put

    def test_a_counter_name_from_another_card_is_never_sure(self):
        import sqlite3
        mp4 = b"\x00\x00\x00\x18ftypmp42" + os.urandom(100000)
        bad = self.put("VIDEOS/2021/CASA LINDA/Clip0004.MXF", b"")
        other = self.put("VIDEOS/2020/AUGUST/Clip/Clip0004.MXF", b"\x06\x0e\x2b\x34" + os.urandom(90000))
        same = self.put("OLD/2021/CASA LINDA/Clip0005.MXF", b"\x06\x0e\x2b\x34" + os.urandom(90000))
        bad5 = self.put("VIDEOS/2021/CASA LINDA/Clip0005.MXF", b"")
        named = self.put("OLD/AMAZON/Meadow Park.mov", mp4); bad_named = self.put("VIDEOS/AMAZON2/Meadow Park.mov", b"")
        db = sqlite3.connect(os.path.join(self.web, "rushes.sqlite"))
        db.execute("CREATE TABLE files (path TEXT, name TEXT, bytes INTEGER)")
        for p in (other, same, named): db.execute("INSERT INTO files VALUES (?, ?, ?)", (p, os.path.basename(p), os.path.getsize(p)))
        db.commit(); db.close()
        self.r.job("rescue-scan", {})
        rows = {l.split("\t")[0]: l.rstrip("\n").split("\t") for l in open(os.path.join(self.web, "rescue-found.tsv"))}
        self.assertEqual((rows[bad][4], rows[bad][7]), (other, "0"), "Clip0004 from another card: offered as same name only")
        self.assertEqual((rows[bad5][4], rows[bad5][7]), (same, "1"), "the same name in a folder of the same name: sure")
        self.assertEqual((rows[bad_named][4], rows[bad_named][7]), (named, "1"), "a name no camera gives, one size everywhere: sure")


class RescueOverSSH(unittest.TestCase):
    """A server only SSH reaches (a NAS whose sharing is off): listed, looked in, copied from with a fingerprint taken
    on both ends; never written to. ssh here is a stand-in that runs the command on this computer."""
    setUp, tearDown, put = MacJobs.setUp, MacJobs.tearDown, MacJobs.put

    def test_a_broken_file_is_rescued_from_the_server(self):
        fake = os.path.join(self.t, "bin", "ssh")
        open(fake, "w").write('#!/bin/sh\nwhile [ "$1" != "--" ]; do shift; done; shift; shift; exec sh -c "$1"\n')
        os.chmod(fake, 0o755)
        nas = os.path.join(self.t, "nas", "VIDEO"); os.makedirs(os.path.join(nas, "001 ALL CARD", "Kite"))
        mxf = b"\x06\x0e\x2b\x34" + os.urandom(120000)
        open(os.path.join(nas, "001 ALL CARD", "Kite", "Clip0007.MXF"), "wb").write(mxf)
        os.makedirs(os.path.join(nas, ".@__thumb")); open(os.path.join(nas, ".@__thumb", "x.MXF"), "wb").write(b"t")
        bad = self.put("VIDEOS/Parks/Kite/Clip0007.MXF", b"")
        s = json.load(open(os.path.join(self.web, "settings.json")))
        s["ssh_sources"] = [{"name": "QNAP", "host": "admin@nas.local", "path": nas}]
        json.dump(s, open(os.path.join(self.web, "settings.json"), "w"))
        self.r.job("ssh-list", {"NAME": "QNAP"})
        listed = open(os.path.join(self.web, "ssh", [f for f in os.listdir(os.path.join(self.web, "ssh"))][0])).read()
        self.assertIn("Clip0007.MXF", listed); self.assertNotIn(".@__thumb", listed, "the NAS's own folders are not listed")
        self.r.job("rescue-scan", {})
        row = open(os.path.join(self.web, "rescue-found.tsv")).read().rstrip("\n").split("\t")
        self.assertEqual((row[4], row[7]), (f"ssh:QNAP:{nas}/001 ALL CARD/Kite/Clip0007.MXF", "1"), "on the server, in a folder of the same name: sure")
        open(os.path.join(self.web, "rescue-pick.tsv"), "w").write(f"{bad}\t{row[4]}\n")
        self.r.job("rescue-apply", {"WHO": "Ana"})
        self.assertEqual(open(bad, "rb").read(), mxf, "copied from the server, fingerprints agreeing")
        self.assertEqual(open(os.path.join(nas, "001 ALL CARD", "Kite", "Clip0007.MXF"), "rb").read(), mxf, "the server's copy untouched")

    def test_an_address_a_shell_or_ssh_would_misread_is_refused(self):
        self.assertFalse(runner.ssh_ok("-oProxyCommand=x", "/share/VIDEO"))
        self.assertFalse(runner.ssh_ok("admin@nas", "/share/$(rm -rf x)"))
        self.assertTrue(runner.ssh_ok("admin@192.168.1.20", "/share/VIDEO"))


class Drives(MacJobs):
    """Drives that come and go: known by their ID, listed where they are, their
    last list kept while away, found again under another name, duplicates only
    within a drive, the same file on two drives left alone."""
    def setUp(self):
        super().setUp()
        self.vol = os.path.join(self.t, "Volumes"); os.makedirs(self.vol)
        self.ids = {"Films 1": "UUID-ONE", "Films 1 1": "UUID-ONE", "Other": "UUID-OTHER"}
        self.patch = [(runner, n, getattr(runner, n)) for n in ("mounts", "mount_of", "volume_id")]
        runner.mounts = lambda: [os.path.join(self.vol, n) for n in sorted(os.listdir(self.vol))]
        runner.mount_of = lambda p: os.path.join(self.vol, p[len(self.vol) + 1:].split("/")[0]) if p.startswith(self.vol + "/") else "/"
        runner.volume_id = lambda p: self.ids.get(runner.mount_of(p)[len(self.vol) + 1:], "")
        s = json.load(open(os.path.join(self.web, "settings.json")))
        s["organise"] = {"shape": "in_place"}
        s["sources"] = [{"label": "Films 1", "path": os.path.join(self.vol, "Films 1")}]
        json.dump(s, open(os.path.join(self.web, "settings.json"), "w"))

    def tearDown(self):
        for mod, n, f in self.patch:
            setattr(mod, n, f)
        super().tearDown()

    def drive(self, rel, data, name="Films 1"):
        p = os.path.join(self.vol, name, rel); os.makedirs(os.path.dirname(p), exist_ok=True)
        open(p, "wb").write(data); return p

    def minute(self):
        self.r.minute(); self.r.busy["jobs"].join(); self.r.busy["upkeep"].join(60)
        return {d["name"]: d for d in json.load(open(os.path.join(self.web, "drives.json")))}

    def test_a_folder_brought_in_leaves_its_drive_only_file_by_file_as_it_is_in_the_archive(self):
        """0.18.5: Remove from the drive, after a folder was copied into the archive. A file goes into the drive's own
        Recently Removed only when its copy is there, of the same size and time; the rest stay, and are said. Put back undoes it."""
        os.makedirs(self.a); os.makedirs(os.path.join(self.vol, "Films 1")); self.minute()
        src = os.path.join(self.vol, "Films 1", "Jobs", "Kite Fest"); into = os.path.join(self.a, "Parks", "2024", "Kite Fest")
        a = self.drive("Jobs/Kite Fest/a.mov", b"aaaa"); b = self.drive("Jobs/Kite Fest/day 2/b.mov", b"bbbbbb")
        c = self.drive("Jobs/Kite Fest/changed.mov", b"new on the drive"); d = self.drive("Jobs/Kite Fest/never copied.mov", b"x")
        keep = self.drive("Jobs/Other/k.mov", b"k")
        for f, data in ((a, b"aaaa"), (b, b"bbbbbb"), (c, b"older")):          # the helper's copies: the same time as their originals
            t = os.path.join(into, os.path.relpath(f, src)); os.makedirs(os.path.dirname(t), exist_ok=True)
            open(t, "wb").write(data); shutil.copystat(f, t)
        open(os.path.join(self.web, "bring-out.tsv"), "w").write(f"{src}\t{into}\n")
        self.r.job("bring-out", {"WHO": "Ana"})
        hold = os.path.join(self.vol, "Films 1", runner.HOLD, "_brought-in", "Jobs", "Kite Fest")
        self.assertTrue(os.path.isfile(os.path.join(hold, "a.mov")) and os.path.isfile(os.path.join(hold, "day 2", "b.mov")), "in the drive's own Recently Removed")
        self.assertFalse(os.path.exists(a) or os.path.exists(b) or os.path.exists(os.path.dirname(b)), "gone from the drive, and the folder they emptied")
        self.assertTrue(os.path.isfile(c) and os.path.isfile(d) and os.path.isfile(keep), "a file not in the archive as it is on the drive stays; another folder is not touched")
        self.assertEqual(open(os.path.join(into, "a.mov"), "rb").read(), b"aaaa", "the archive's copy is not touched")
        said = open(os.path.join(self.web, "activity.tsv")).read()
        self.assertIn("\tAna\tTook Kite Fest of Films 1 off its drive: 2 files", said); self.assertIn("2 left on the drive", said)
        self.r.job("bring-back", {"WHO": "Ana"})
        self.assertEqual(open(a, "rb").read(), b"aaaa"); self.assertEqual(open(b, "rb").read(), b"bbbbbb")
        self.assertIn("\tAna\tPut 2 files back on their drive", open(os.path.join(self.web, "activity.tsv")).read())

    def test_several_folders_asked_one_after_another_all_leave_and_only_the_drive_is_read_again(self):
        """0.18.11: each ask is added to the list (it replaced it: only the last asked was done); the archive is not
        walked again after it (minutes, after every folder); a second ask of the job with nothing listed says nothing."""
        os.makedirs(self.a); os.makedirs(os.path.join(self.vol, "Films 1")); self.minute()
        pairs = []
        for name in ("One", "Two"):
            f = self.drive(f"Jobs/{name}/a.mov", b"aaaa"); into = os.path.join(self.a, "Parks", "2026", name)
            os.makedirs(into); shutil.copy2(f, os.path.join(into, "a.mov")); pairs.append((os.path.dirname(f), into, f))
        open(os.path.join(self.web, "bring-out.tsv"), "w").write("".join(f"{s}\t{i}\n" for s, i, _ in pairs))
        real = runner.walk; walked = []
        def walk(top, *a, **k): walked.append(top); return real(top, *a, **k)
        with unittest.mock.patch.object(runner, "walk", side_effect=walk):
            self.r.job("bring-out", {"WHO": "Ana"})
        self.assertEqual(walked, [os.path.join(self.vol, "Films 1")], "the drive is read again, and only the drive: not the whole archive")
        self.assertFalse(any(os.path.exists(f) for _, _, f in pairs), "both left the drive")
        listed = open(os.path.join(self.web, "manifest.tsv")).read()
        self.assertNotIn("/Films 1/Jobs/One/a.mov", listed, "the drive is read again: what left is not listed where it was (0.18.13)")
        self.assertIn(runner.HOLD + "/_brought-in/Jobs/One/a.mov", listed)
        self.assertFalse(os.path.exists(os.path.join(self.web, "bring-out.tsv")) or os.path.exists(os.path.join(self.web, "bring-out.doing")))
        said = open(os.path.join(self.web, "activity.tsv")).read()
        self.assertIn("Took One, Two of Films 1 off its drive: 2 files", said)
        self.r.job("bring-out", {"WHO": "Ana"})
        self.assertEqual(open(os.path.join(self.web, "activity.tsv")).read(), said, "nothing asked: nothing said")

    def test_delete_all_frees_what_was_brought_in_and_taken_off_its_drive(self):
        """0.18.12: Delete All on the drive kept every such file ("no record of where they came from") and freed
        nothing. One whose copy is in the archive goes; one whose copy is gone or of another size stays."""
        os.makedirs(self.a); os.makedirs(os.path.join(self.vol, "Films 1")); self.minute()
        src = os.path.join(self.vol, "Films 1", "Jobs", "Kite"); into = os.path.join(self.a, "Parks", "2026", "Kite")
        fs = [self.drive(f"Jobs/Kite/{n}.mov", n.encode() * 4) for n in ("a", "b", "c")]
        os.makedirs(into)
        for f in fs: shutil.copy2(f, os.path.join(into, os.path.basename(f)))
        open(os.path.join(self.web, "bring.tsv"), "w").write(f"1\tAna\t{src}\tParks/2026/Kite\n")
        open(os.path.join(self.web, "bring-out.tsv"), "w").write(f"{src}\t{into}\n")
        self.r.job("bring-out", {"WHO": "Ana"})
        hold = os.path.join(self.vol, "Films 1", runner.HOLD, "_brought-in", "Jobs", "Kite")
        self.assertEqual(sorted(os.listdir(hold)), ["a.mov", "b.mov", "c.mov"])
        os.remove(os.path.join(into, "b.mov")); open(os.path.join(into, "c.mov"), "wb").write(b"changed")
        real = runner.walk; walked = []
        def walk(top, *a, **k): walked.append(top); return real(top, *a, **k)
        with unittest.mock.patch.object(runner, "walk", side_effect=walk):
            self.r.job("empty", {"WHO": "Ana", "DRIVE": os.path.join(self.vol, "Films 1")})
        self.assertEqual(walked, [os.path.join(self.vol, "Films 1")], "after Delete All on a drive, that drive is read again and nothing else")
        self.assertEqual(sorted(os.listdir(hold)), ["b.mov", "c.mov"], "only the one whose copy is in the archive as it was is deleted")
        said = open(os.path.join(self.web, "activity.tsv")).read()
        self.assertIn("Deleted for good from Recently Removed on Films 1: 1 file; 2 kept, 2 whose copy in the archive is not there as it was", said)
        self.assertNotIn("a.mov", open(os.path.join(self.web, "bring-moves.tsv")).read(), "Put back forgets what is gone")
        self.assertIn("b.mov", open(os.path.join(self.web, "bring-moves.tsv")).read())

    def test_delete_all_that_empties_the_folder_takes_it_and_finders_leftovers_and_says_what_is_free(self):
        """0.18.13: nothing left in Recently Removed: the folder itself goes (it stayed, empty, and looked as if
        nothing had been deleted), with the ._ and .DS_Store files Finder leaves; Activity says the room there is now."""
        os.makedirs(self.a); os.makedirs(os.path.join(self.vol, "Films 1")); self.minute()
        src = os.path.join(self.vol, "Films 1", "Jobs", "Kite"); into = os.path.join(self.a, "Parks", "2026", "Kite")
        f = self.drive("Jobs/Kite/a.mov", b"aaaa"); os.makedirs(into); shutil.copy2(f, os.path.join(into, "a.mov"))
        for i in range(3): self.drive(f"Other/stays{i}.mov", b"s")          # the rest of the drive: a list that halves is not believed
        open(os.path.join(self.web, "bring.tsv"), "w").write(f"1\tAna\t{src}\tParks/2026/Kite\n")
        open(os.path.join(self.web, "bring-out.tsv"), "w").write(f"{src}\t{into}\n")
        self.r.job("bring-out", {"WHO": "Ana"})
        hold = os.path.join(self.vol, "Films 1", runner.HOLD)
        open(os.path.join(hold, ".DS_Store"), "w").write("x"); open(os.path.join(hold, "_brought-in", "Jobs", "Kite", "._a.mov"), "w").write("x")
        self.r.job("empty", {"WHO": "Ana", "DRIVE": os.path.join(self.vol, "Films 1")})
        self.assertFalse(os.path.exists(hold), "the empty folder does not stay on the drive")
        self.assertNotIn(runner.HOLD, open(os.path.join(self.web, "manifest.tsv")).read(), "and the drive is read again: nothing of it is listed any more")
        self.assertRegex(open(os.path.join(self.web, "activity.tsv")).read(), r"Deleted for good from Recently Removed on Films 1: 3 files; Films 1 now has [\d,]+ GB free")

    def test_nothing_leaves_a_drive_for_a_folder_outside_it_or_a_copy_outside_the_archive(self):
        os.makedirs(self.a); os.makedirs(os.path.join(self.vol, "Films 1")); self.minute()
        a = self.drive("Jobs/Kite/a.mov", b"aaaa"); src = os.path.dirname(a)
        out = os.path.join(self.t, "elsewhere"); os.makedirs(out); open(os.path.join(out, "a.mov"), "wb").write(b"aaaa"); shutil.copystat(a, os.path.join(out, "a.mov"))
        arch = self.put("Parks/2024/x.mov", b"xxxx")
        open(os.path.join(self.web, "bring-out.tsv"), "w").write(f"{src}\t{out}\n{os.path.dirname(arch)}\t{os.path.dirname(arch)}\n{src}/../Kite\t{self.a}/Parks\n")
        self.r.job("bring-out", {"WHO": "Ana"})
        self.assertTrue(os.path.isfile(a) and os.path.isfile(arch))
        self.assertIn("Nothing taken off the drive", open(os.path.join(self.web, "activity.tsv")).read())

    def test_previews_of_a_kept_drive_live_on_the_archive(self):
        """Its previews are made on the archive, under the drive's own ID, never on the drive."""
        import subprocess, time
        os.makedirs(self.a); os.makedirs(os.path.join(self.vol, "Films 1")); self.minute()
        clip = self.drive("Gala/A001.mov", b"")
        subprocess.run(["ffmpeg", "-y", "-loglevel", "error", "-f", "lavfi", "-i", "testsrc=s=1280x720:d=1", "-c:v", "mpeg4", clip], check=True)
        old = time.time() - 3 * 3600; os.utime(clip, (old, old))
        folder = os.path.join(self.vol, "Films 1", "Gala")
        with unittest.mock.patch.object(self.r, "ffmpeg", return_value=shutil.which("ffmpeg")):
            self.r.job("proxy-build", {"QUERY": folder}); self.r.busy["proxies"].join(60)
        home = os.path.join(self.a, "_rushes", "previews", "UUID-ONE")
        self.assertTrue(os.path.getsize(os.path.join(home, "Gala", "A001.mp4")) > 0, "on the archive, under the drive's ID")
        self.assertEqual(open(os.path.join(home, ".from")).read().strip(), os.path.join(self.vol, "Films 1"))
        self.assertEqual(sorted(os.listdir(folder)), ["A001.mov"], "nothing written on the drive")
        self.assertIn(clip + "\t", open(os.path.join(self.web, "proxy-made.tsv")).read())
        # only a kept drive's folder: anywhere else is refused, and nothing is made
        self.assertEqual(self.r.prep_folder("/etc"), "")
        self.assertEqual(self.r.prep_folder(folder + "/../.."), "")
        self.assertEqual(self.r.prep_folder(folder + "/"), folder)
        # a folder of the archive is asked for by its own name, whatever marks are in it (it was once stripped of them)
        for name in ("VIDEOS/Harbor Master's Office", "VIDEOS/Parks & Rec #2 [final]!", "VIDEOS/Año 2024 @home"):
            self.assertEqual(self.r.prep_folder(name + "/"), name)
        for bad in ("VIDEOS/../..", "..", "VIDEOS/a\tb", "VIDEOS/a\nACTION=apply"):
            self.assertEqual(self.r.prep_folder(bad), "", bad)

    def test_each_drive_says_how_it_is_kept(self):
        # asked per drive (Overview): its own answer wins over Setup 01's
        os.makedirs(os.path.join(self.vol, "Films 1")); os.makedirs(os.path.join(self.vol, "Other"))
        s = json.load(open(os.path.join(self.web, "settings.json")))
        s["organise"] = {"shape": "one_place"}
        s["sources"] = [{"label": "Films 1", "path": os.path.join(self.vol, "Films 1"), "how": "in_place"},
                        {"label": "Other", "path": os.path.join(self.vol, "Other"), "how": "copy"},
                        {"label": "Old", "path": os.path.join(self.vol, "Old")}]          # before it was asked: Setup 01
        json.dump(s, open(os.path.join(self.web, "settings.json"), "w"))
        self.assertEqual([d["name"] for d in self.r.drives()], ["Films 1"])

    def test_a_new_archive_is_not_held_against_the_old_list(self):
        for i in range(1200): self.put(f"Parks/{i}.mov", b"a")
        self.assertTrue(self.r.build_index())
        new = os.path.join(self.t, "New"); os.makedirs(new); open(os.path.join(new, "x.mov"), "wb").write(b"x")
        s = json.load(open(os.path.join(self.web, "settings.json"))); s["archive"]["local"] = new; s["sources"] = []
        json.dump(s, open(os.path.join(self.web, "settings.json"), "w"))
        self.assertFalse(self.r.build_index(), "an ordinary list a tenth the size is still refused")
        self.assertTrue(self.r.build_index(moved=True))
        self.assertEqual(open(os.path.join(self.web, "index.txt")).read().count("\n"), 1)
        # Make this the archive leaves a mark until the new archive's first list is in: a retry, an empty drive
        empty = os.path.join(self.t, "Empty"); os.makedirs(empty)
        s["archive"]["local"] = empty; json.dump(s, open(os.path.join(self.web, "settings.json"), "w"))
        open(os.path.join(self.web, "archive-moved.txt"), "w").write(empty + "\n")
        self.assertTrue(self.r.build_index(), "the new archive's first list, though empty")
        self.assertFalse(os.path.exists(os.path.join(self.web, "archive-moved.txt")))

    def test_a_share_that_came_back_is_the_same_place(self):
        """0.17.2: a network share has no ID of its own, and its stand-in ("dev-…") changes at every mount. A place
        on one is known by where it is, its list keeps one name, and the list kept under the old name is taken over."""
        self.put("Parks/a.mov", b"a")
        g = os.path.join(self.vol, "Gallery"); os.makedirs(g); open(os.path.join(g, "one.jpg"), "wb").write(b"1")
        s = json.load(open(os.path.join(self.web, "settings.json")))
        s["sources"] = [x for x in s.get("sources", []) if x.get("path") != self.vol] + [{"label": "Gallery", "path": g, "how": "in_place", "photos": True}]
        json.dump(s, open(os.path.join(self.web, "settings.json"), "w"))
        was = {"source": g, "name": "Gallery", "id": "dev-111", "path": g, "connected": True, "seen": 1, "rel": "Gallery", "photos": True}
        json.dump([was], open(os.path.join(self.web, "drives.json"), "w"))
        d = {x["source"]: x for x in self.r.drives()}[g]
        os.makedirs(os.path.join(self.web, "drives"), exist_ok=True)
        old = os.path.join(self.web, "drives", runner.drive_key_was(d) + ".tsv"); open(old, "w").write("1\t" + g + "/one.jpg\n")
        self.assertIn("dev-111", old)
        self.assertTrue(d["connected"], "mounted again under another number: still the same place")
        self.assertNotIn("dev-", runner.drive_key(d)); self.assertEqual(runner.drive_key(d), runner.drive_key({**d, "id": "dev-999"}))
        keep = self.r.drive_list(d)
        self.assertTrue(os.path.exists(keep) and not os.path.exists(old), "its list is taken over, not made again")
        self.assertEqual(runner.drive_key({"source": "/x", "id": "ABC-1"}), "ABC-1", "a drive with an ID of its own keeps its key")

    def test_a_folder_of_photos_is_looked_at_again_by_itself(self):
        """0.17.0: one folder of a volume, read where it is. Listed by itself (the archive is not walked for it),
        looked at again once a day, and what changed is said."""
        import time
        self.put("Parks/a.mov", b"a")
        self.drive("Shoots/b.mov", b"bb")
        g = os.path.join(self.vol, "Other", "Gallery"); os.makedirs(os.path.join(g, "Events"))
        open(os.path.join(g, "Events", "one.jpg"), "wb").write(b"1")
        self.minute(); self.minute()                            # Films 1 listed, with the archive
        s = json.load(open(os.path.join(self.web, "settings.json")))
        s["sources"].append({"label": "Gallery", "path": g, "how": "in_place", "photos": True})
        json.dump(s, open(os.path.join(self.web, "settings.json"), "w"))
        self.put("Parks/later.mov", b"z")                       # on the archive, after its last walk
        d = self.minute()["Gallery"]; self.minute()
        self.assertTrue(d["photos"] and d["connected"]); self.assertEqual(d["rel"], "Gallery")
        self.assertNotEqual(runner.drive_key(d), runner.drive_key({**d, "rel": "Another"}), "two folders of one volume keep two lists")
        idx = lambda: open(os.path.join(self.web, "index.txt")).read()
        self.assertIn(os.path.join(g, "Events", "one.jpg"), idx())
        self.assertIn("Shoots/b.mov", idx()); self.assertIn("Parks/a.mov", idx())
        self.assertNotIn("later.mov", idx(), "only the folder was walked: the archive's list is its last one")
        self.assertEqual(open(os.path.join(self.web, "manifest-only.txt")).read().strip(), g)
        # the next day: someone saved a photo into it, and deleted one
        open(os.path.join(g, "Events", "two.jpg"), "wb").write(b"22"); open(os.path.join(g, "three.jpg"), "wb").write(b"3")
        json.dump({g: "20000101"}, open(os.path.join(self.web, "photos-looked.json"), "w"))
        with unittest.mock.patch.object(runner.time, "localtime", return_value=time.struct_time((2026, 12, 2, 3, 0, 0, 2, 336, 0))):
            self.minute()
        self.minute()
        self.assertIn("two.jpg", idx()); self.assertIn("three.jpg", idx())
        act = open(os.path.join(self.web, "activity.tsv")).read() if os.path.exists(os.path.join(self.web, "activity.tsv")) else ""
        self.assertIn("2 more than before", act + open(os.path.join(self.web, "runner.log")).read() if os.path.exists(os.path.join(self.web, "runner.log")) else act)
        keep = self.r.drive_list(d); m0 = os.path.getmtime(keep)
        os.utime(keep, (m0 - 100, m0 - 100))
        self.r.job("reindex", {"ONLY": g})
        self.assertEqual(os.path.getmtime(keep), m0 - 100, "nothing new: the list keeps its date, so nothing is described again")
        self.r.build_index()                                    # a whole walk again
        self.assertIn("later.mov", idx()); self.assertFalse(os.path.exists(os.path.join(self.web, "manifest-only.txt")))

    def test_a_drive_is_listed_kept_while_away_and_found_under_another_name(self):
        self.put("Parks/a.mov", b"a")
        clip = self.drive("Shoots/2019/b.mov", b"bb")
        d = self.minute()["Films 1"]                            # plugged in: listed by itself
        self.assertTrue(d["connected"]); self.assertEqual(d["id"], "UUID-ONE")
        self.minute()
        self.assertIn(clip, open(os.path.join(self.web, "index.txt")).read())
        os.rename(os.path.join(self.vol, "Films 1"), os.path.join(self.t, "away"))            # unplugged
        self.assertFalse(self.minute()["Films 1"]["connected"])
        self.r.build_index()
        self.assertIn(clip, open(os.path.join(self.web, "index.txt")).read(), "an unplugged drive stays searchable")
        os.rename(os.path.join(self.t, "away"), os.path.join(self.vol, "Films 1 1"))           # back, as "Films 1 1"
        d = self.minute()["Films 1"]
        self.assertTrue(d["connected"]); self.assertEqual(d["path"], os.path.join(self.vol, "Films 1 1"))
        self.minute()
        idx = open(os.path.join(self.web, "index.txt")).read()
        self.assertIn(os.path.join(self.vol, "Films 1 1", "Shoots/2019/b.mov"), idx); self.assertNotIn(clip, idx)
        said = [l.split("\t")[1:] for l in open(os.path.join(self.web, "activity.tsv")).read().splitlines()]
        self.assertEqual([t for _, _, t in said if "Films 1" in t], [
            "Films 1 was plugged in: its list of files is made again",
            "Listed Films 1: 1 file, found in Search by name",
            "Films 1 was unplugged: Search keeps showing its files, marked not plugged in",
            "Films 1 was plugged in again: its list of files is made again",
            "Listed Films 1: 1 file, found in Search by name"], "Activity says when a drive comes and goes, and when it is listed")
        self.ids["Films 1"] = "UUID-SOMEONE-ELSES"
        self.drive("x.mov", b"x", name="Films 1")               # another drive takes the old name: not it
        self.assertEqual(self.minute()["Films 1"]["path"], os.path.join(self.vol, "Films 1 1"))

    def test_duplicates_within_a_drive_move_aside_there_and_across_drives_stay(self):
        both = os.urandom(5000)
        self.put("Parks/same.mov", both); on_drive = self.drive("Card/same.mov", both)
        twice = os.urandom(7000)
        a = self.drive("A/clip.mov", twice); b = self.drive("A/A long folder/clip.mov", twice)
        self.minute(); self.minute()
        self.r.job("scan", {})
        summary = json.load(open(os.path.join(self.web, "dup-summary.json")))
        self.assertEqual(summary["across"]["sets"], 1)
        self.assertEqual(open(os.path.join(self.web, "results_duplicates.txt")).read(), "", "nothing within the archive")
        open(os.path.join(self.web, "dedupe-rules.tsv"), "w").write("1000\tcontains\t/@Recycle/\n")
        src = os.path.join(self.vol, "Films 1")
        self.r.job("plan", {"KEEP_SIDE": "short", "DRIVE": src})
        self.r.job("apply", {"KEEP_SIDE": "short", "DRIVE": src})
        self.assertTrue(os.path.isfile(os.path.join(src, "_Recently Removed", "A/A long folder/clip.mov")) and os.path.isfile(a))
        self.assertTrue(os.path.isfile(on_drive), "the copy on another drive than the archive's stays")
        self.assertEqual(open(os.path.join(self.web, "holding-kb-UUID-ONE.txt")).read().split()[1], "1", "the drive's own Recently Removed")
        self.r.job("verify", {"DRIVE": src})
        self.assertIn("VERDICT\tSAFE", open(os.path.join(self.web, "verify-result-UUID-ONE.tsv")).read())
        self.r.job("undo", {"DRIVE": src})
        self.assertTrue(os.path.isfile(b))


if __name__ == "__main__":
    unittest.main()


@unittest.skipUnless(shutil.which("ffmpeg"), "needs ffmpeg")
class MacProxies(MacJobs):
    """Proxies made on a Mac for a folder on the list (runner.py), with the records proxy.sh keeps on a NAS."""
    def test_a_file_ffmpeg_says_much_about_is_made_and_a_stuck_chip_falls_back_to_software(self):
        """ffmpeg's words go to a file (a pipe read only at the end filled and stopped it for ever); a media
        engine that makes nothing is followed by software, not by giving up."""
        import subprocess, time
        c = os.path.join(self.a, "Talky", "C.mov"); os.makedirs(os.path.dirname(c))
        subprocess.run(["ffmpeg", "-loglevel", "error", "-f", "lavfi", "-i", "testsrc=s=640x360:d=1", "-c:v", "mpeg4", c], check=True)
        old = time.time() - 3 * 3600; os.utime(c, (old, old))
        fake = os.path.join(self.t, "bin", "ffmpeg-talky")
        open(fake, "w").write('#!/bin/sh\ncase "$*" in *videotoolbox*) sleep 600 ;; esac\n'
                              'head -c 300000 /dev/zero | tr "\\0" "x" >&2\nexec ffmpeg "$@"\n'); os.chmod(fake, 0o755)
        with unittest.mock.patch.object(runner, "STALL", 2), unittest.mock.patch.object(runner, "PROBE_WAIT", 20), \
             unittest.mock.patch.object(self.r, "ffmpeg", return_value=fake), unittest.mock.patch.object(self.r, "media_engine", return_value=(True, "")), \
             unittest.mock.patch.object(self.r, "proxy_setting", return_value=(720, "4")):
            self.r.job("proxy-build", {"QUERY": "Talky"}); self.r.busy["proxies"].join(120)
        st = dict(l.rstrip("\n").split("\t", 1) for l in open(os.path.join(self.web, "proxy-status.txt")))
        self.assertEqual((st["state"], st["ok"], st["failed"]), ("done", "1", "0"), "made in software after the chip made nothing")
        self.assertTrue(os.path.getsize(os.path.join(self.a, "PROXIES", "Talky", "C.mp4")) > 0)
        self.assertIn("trying software", open(os.path.join(self.web, "proxy.log")).read())

    def test_a_file_that_makes_nothing_is_given_up_and_the_next_is_made(self):
        """A file whose reading is stuck (the proxy grows by nothing) is given up after STALL; the build goes on."""
        import subprocess, time
        clips = [os.path.join(self.a, "Stuck", n) for n in ("A.mov", "B.mov")]; os.makedirs(os.path.dirname(clips[0]))
        for c in clips:
            subprocess.run(["ffmpeg", "-loglevel", "error", "-f", "lavfi", "-i", "testsrc=s=640x360:d=1", "-c:v", "mpeg4", c], check=True)
            old = time.time() - 3 * 3600; os.utime(c, (old, old))
        hang = os.path.join(self.t, "bin", "ffmpeg-hangs-on-A")       # A.mov: nothing written, for ever; B: the real one
        open(hang, "w").write('#!/bin/sh\ncase "$*" in *A.mov*) sleep 600 ;; *) exec ffmpeg "$@" ;; esac\n'); os.chmod(hang, 0o755)
        with unittest.mock.patch.object(runner, "STALL", 2), unittest.mock.patch.object(runner, "PROBE_WAIT", 3), \
             unittest.mock.patch.object(self.r, "ffmpeg", return_value=hang), unittest.mock.patch.object(self.r, "media_engine", return_value=(False, "test")):
            self.r.job("proxy-build", {"QUERY": "Stuck"}); self.r.busy["proxies"].join(120)
        st = dict(l.rstrip("\n").split("\t", 1) for l in open(os.path.join(self.web, "proxy-status.txt")))
        self.assertEqual((st["state"], st["ok"], st["failed"]), ("done", "1", "1"), "A given up, B made")
        self.assertIn("nothing was made for", open(os.path.join(self.web, "proxy-failed.tsv")).read())
        self.assertIn("could not make Stuck/A.mov: nothing was made for", open(os.path.join(self.web, "proxy.log")).read(), "said by name, where the page shows it")

    def test_what_is_not_footage_is_passed_by_and_a_broken_file_is_tried_once(self):
        """Caches, a code project's .d.mts files and empty files get no preview and are not counted; a file that is
        itself broken is tried once and then left until it changes; a very wide graphic is made at its own size."""
        import subprocess, time
        d = os.path.join(self.a, "Waste"); mk = lambda *x: (os.makedirs(os.path.dirname(os.path.join(d, *x)), exist_ok=True), os.path.join(d, *x))[1]
        clip = lambda path, size="640x360", codec="mpeg4": subprocess.run(
            ["ffmpeg", "-loglevel", "error", "-f", "lavfi", "-i", f"testsrc=s={size}:d=1", "-c:v", codec, path], check=True)
        clip(mk("A.mov")); clip(mk("thin.mov"), "1287x51", "qtrle")
        clip(mk("Adobe Premiere Pro Video Previews", "P.PRV", "Rendered.mov")); clip(mk("Cache", "c.mov"))
        open(mk("app", "node_modules", "pkg", "index.d.mts"), "w").write("export declare const x: number;\n" * 400)
        open(mk("empty.mp4"), "wb").write(b"\0" * 24)
        open(mk("broken.mp4"), "wb").write(b"\0\0\0\x18ftypmp42" + b"\x07" * 9000)
        old = time.time() - 3 * 3600
        for top, _, fs in os.walk(d):
            for f in fs: os.utime(os.path.join(top, f), (old, old))
        status = lambda: dict(l.rstrip("\n").split("\t", 1) for l in open(os.path.join(self.web, "proxy-status.txt")))
        with unittest.mock.patch.object(self.r, "ffmpeg", return_value=shutil.which("ffmpeg")), \
             unittest.mock.patch.object(self.r, "media_engine", return_value=(False, "test")):
            self.r.job("proxy-build", {"QUERY": "Waste"}); self.r.busy["proxies"].join(120)
            st = status()
            self.assertEqual((st["state"], st["total"], st["ok"], st["failed"]), ("done", "3", "2", "1"), "A and the graphic made, the broken one said")
            made = sorted(os.path.relpath(os.path.join(t, f), self.a) for t, _, fs in os.walk(os.path.join(self.a, "PROXIES")) for f in fs)
            self.assertEqual(made, ["PROXIES/Waste/A.mp4", "PROXIES/Waste/thin.mp4"], "nothing made of a cache or of code")
            fails = open(os.path.join(self.web, "proxy-failed.tsv")).read()
            self.assertEqual(fails.count("\n"), 1); self.assertIn("broken.mp4", fails)
            self.r.job("proxy-build", {"QUERY": "Waste"}); self.r.busy["proxies"].join(120)
            st = status()
            self.assertEqual((st["state"], st["total"], st["failed"]), ("done", "0", "1"), "still counted as one that could not, not tried again")
            self.assertEqual(open(os.path.join(self.web, "proxy-failed.tsv")).read(), fails)
            self.assertIn("1 broken files not tried again", open(os.path.join(self.web, "proxy.log")).read())

    def test_an_archive_that_goes_away_is_waited_for_and_never_called_done(self):
        """A share that drops mid-run: the build waits for it and carries on; one that stays away stops the build,
        saying why. Never thousands of files counted failed in a second each, and the folder called done."""
        import subprocess, time, threading
        clips = [os.path.join(self.a, "Drop", n) for n in ("A.mov", "B.mov", "C.mov")]; os.makedirs(os.path.dirname(clips[0]))
        for c in clips:
            subprocess.run(["ffmpeg", "-loglevel", "error", "-f", "lavfi", "-i", "testsrc=s=640x360:d=1", "-c:v", "mpeg4", c], check=True)
            old = time.time() - 3 * 3600; os.utime(c, (old, old))
        status = lambda: dict(l.rstrip("\n").split("\t", 1) for l in open(os.path.join(self.web, "proxy-status.txt")))
        real, away = self.r.probe, self.a + ".away"
        def drop(back_after):
            def probe(ff, src):
                if src.endswith("B.mov") and os.path.isdir(self.a):          # the share drops as B is opened
                    os.rename(self.a, away)
                    if back_after is not None: threading.Timer(back_after, lambda: os.rename(away, self.a)).start()
                return real(ff, src)
            return probe
        with unittest.mock.patch.object(self.r, "ffmpeg", return_value=shutil.which("ffmpeg")), \
             unittest.mock.patch.object(self.r, "media_engine", return_value=(False, "test")), \
             unittest.mock.patch.object(runner, "AWAY_POLL", 0.2), unittest.mock.patch.object(runner, "AWAY_WAIT", 1.5):
            with unittest.mock.patch.object(self.r, "probe", drop(None)):      # it stays away
                self.r.job("proxy-build", {"QUERY": "Drop"}); self.r.busy["proxies"].join(60)
            st = status()
            self.assertEqual((st["state"], st["ok"], st["failed"]), ("stopped", "1", "0"), "stopped, nothing called failed")
            self.assertIn("went away", st["why"])
            self.assertFalse(os.path.exists(os.path.join(self.web, "proxy-failed.tsv")), "not the files' fault: none listed")
            os.rename(away, self.a)
            with unittest.mock.patch.object(self.r, "probe", drop(0.6)):       # it comes back in a moment
                self.r.job("proxy-build", {"QUERY": "Drop"}); self.r.busy["proxies"].join(60)
            st = status()
            self.assertEqual((st["state"], st["ok"], st["failed"], st["later"]), ("done", "1", "0", "1"), "C made after the wait; B left for the next run")
            self.r.job("proxy-build", {"QUERY": "Drop"}); self.r.busy["proxies"].join(60)
            self.assertEqual(sorted(os.listdir(os.path.join(self.a, "PROXIES", "Drop"))), ["A.mp4", "B.mp4", "C.mp4"])

    def test_a_pull_is_copied_to_work_on_and_the_originals_are_only_read(self):
        """Copy the clips to work on (0.14): beside each other in <place>/Rushes pulls/<name>/, two of one name told
        apart, one missing said by name, the originals untouched; asked again, what is there is passed by; Stop stops."""
        import json
        s1, s2 = os.path.join(self.a, "Shoot1", "DJI_0003.MOV"), os.path.join(self.a, "Shoot2", "DJI_0003.MOV")
        s3, gone = os.path.join(self.a, "Shoot2", "wide.mov"), os.path.join(self.a, "Shoot2", "gone.mov")
        for p_, body in ((s1, b"one" * 5000), (s2, b"two!" * 5000), (s3, b"w" * 9_000_000)):
            os.makedirs(os.path.dirname(p_), exist_ok=True); open(p_, "wb").write(body)
        before = {p_: (os.path.getsize(p_), os.path.getmtime(p_)) for p_ in (s1, s2, s3)}
        open(os.path.join(self.web, "pull-copy-school-1a.txt"), "w").write("\n".join([s1, s2, s3, gone]) + "\n")
        desk = tempfile.mkdtemp(); state = lambda: json.load(open(os.path.join(self.web, "pull-copy-school-1a.json")))
        with unittest.mock.patch.object(runner.os.path, "expanduser", return_value=desk):
            self.r.pull_copy("school-1a", "desktop", "School")
            d = os.path.join(desk, "Rushes pulls", "School"); st = state()
            self.assertEqual(sorted(os.listdir(d)), ["DJI_0003 (Shoot2).MOV", "DJI_0003.MOV", "wide.mov"], "beside each other, two of one name told apart, no .part left")
            self.assertEqual(open(os.path.join(d, "DJI_0003 (Shoot2).MOV"), "rb").read(), b"two!" * 5000)
            self.assertEqual((st["state"], st["n"], st["total"], st["failed"]), ("done", 4, 4, [["gone.mov", "not in the archive now"]]))
            self.assertEqual(st["files"], [[s1, os.path.join(d, "DJI_0003.MOV")], [s2, os.path.join(d, "DJI_0003 (Shoot2).MOV")], [s3, os.path.join(d, "wide.mov")]], "each original and its copy, for the Premiere panel to import")
            self.assertEqual(st["bytes"], st["total_bytes"]); self.assertEqual(before, {p_: (os.path.getsize(p_), os.path.getmtime(p_)) for p_ in (s1, s2, s3)}, "the originals are only read")
            made = os.path.getmtime(os.path.join(d, "wide.mov")); os.utime(os.path.join(d, "wide.mov"), (1, 1))
            self.r.pull_copy("school-1a", "desktop", "School")
            self.assertEqual((state()["state"], state()["skipped"]), ("done", 3), "asked again: what is there in full is passed by")
            self.assertEqual(len(state()["files"]), 3, "and those passed by are still told, so they can be imported")
            self.assertEqual(os.path.getmtime(os.path.join(d, "wide.mov")), 1, "and not written again")
            os.remove(os.path.join(d, "wide.mov")); self.r.pull_halt.set()
            self.r.pull_copy("school-1a", "desktop", "School"); self.r.pull_halt.clear()
            self.assertEqual(state()["state"], "stopped"); self.assertFalse(os.path.exists(os.path.join(d, "wide.mov")))
        self.r.pull_copy("school-1a", os.path.join(self.a, "Shoot1"), "School")
        self.assertEqual(state()["state"], "failed", "never into the archive, nor anywhere that is not a drive of this Mac")

    def test_one_file_that_breaks_never_stops_the_build(self):
        """A file whose report cannot be read (metadata in another encoding) is said and skipped; the next is made."""
        import subprocess, time
        clips = [os.path.join(self.a, "Bldg", n) for n in ("A.mov", "B.mov")]; os.makedirs(os.path.dirname(clips[0]))
        for c in clips:
            subprocess.run(["ffmpeg", "-loglevel", "error", "-f", "lavfi", "-i", "testsrc=s=640x360:d=1", "-c:v", "mpeg4", c], check=True)
            old = time.time() - 3 * 3600; os.utime(c, (old, old))
        real = self.r.probe
        def probe(ff, src):
            if src.endswith("A.mov"): raise UnicodeDecodeError("utf-8", b"\xff", 0, 1, "invalid start byte")
            return real(ff, src)
        with unittest.mock.patch.object(self.r, "ffmpeg", return_value=shutil.which("ffmpeg")), unittest.mock.patch.object(self.r, "probe", probe):
            self.r.job("proxy-build", {"QUERY": "Bldg"}); self.r.busy["proxies"].join(60)
        st = dict(l.rstrip("\n").split("\t", 1) for l in open(os.path.join(self.web, "proxy-status.txt")))
        self.assertEqual((st["state"], st["ok"], st["failed"]), ("done", "1", "1"), "B is made, A is said and skipped")
        self.assertIn("could not make Bldg/A.mov: UnicodeDecodeError", open(os.path.join(self.web, "proxy.log")).read())
        self.assertIn("A.mov", open(os.path.join(self.web, "proxy-failed.tsv")).read())

    def test_a_folder_on_the_list_gets_its_proxies_and_its_records(self):
        import subprocess, time
        clip = os.path.join(self.a, "Parks", "2026", "A001C002.mov"); os.makedirs(os.path.dirname(clip))
        subprocess.run(["ffmpeg", "-loglevel", "error", "-f", "lavfi", "-i", "testsrc=s=1280x720:d=1", "-f", "lavfi", "-i", "sine=d=1",
                        "-shortest", "-c:v", "mpeg4", "-c:a", "aac", clip], check=True)
        old = time.time() - 3 * 3600; os.utime(clip, (old, old))                 # not still arriving
        self.put("Parks/2026/notes.txt", b"not a video")
        self.put("Parks/2026/._A001C002.mov", b"macOS leftover")
        open(os.path.join(self.web, "proxy-next.txt"), "w").write("Parks\n")
        with unittest.mock.patch.object(self.r, "ffmpeg", return_value=shutil.which("ffmpeg")):
            self.r.minute(); self.r.busy["proxies"].join(60)
        out = os.path.join(self.a, "PROXIES", "Parks", "2026", "A001C002.mp4")
        st = dict(l.rstrip("\n").split("\t", 1) for l in open(os.path.join(self.web, "proxy-status.txt")))
        self.assertTrue(os.path.getsize(out) > 0, "the proxy is made, beside nothing of the footage")
        self.assertEqual((st["state"], st["ok"], st["failed"]), ("done", "1", "0"))
        self.assertEqual(open(os.path.join(self.web, "proxy-folders.tsv")).read().split("\t")[:3], ["Parks", "done", "1"])
        self.assertIn("Duration:", open(os.path.join(self.web, "proxy-made.tsv")).read())          # the media ledger
        self.assertFalse(os.path.exists(os.path.join(self.web, "proxy-next.txt")))
        self.assertFalse([f for f in os.listdir(os.path.dirname(out)) if f.endswith(".part.mp4")])
        # asked again: nothing is made twice
        self.r.job("proxy-build", {"QUERY": "Parks"}); self.r.busy["proxies"].join(60)
        self.assertIn("1 already made", open(os.path.join(self.web, "proxy.log")).read())

    def test_a_light_video_is_used_as_it_is(self):
        """An AI or stock download (H.264, 720p, a few Mbit/s, AAC) needs no copy: it plays as it is."""
        import subprocess, time
        light = os.path.join(self.a, "AI", "openart-video_1.mp4"); os.makedirs(os.path.dirname(light))
        subprocess.run(["ffmpeg", "-loglevel", "error", "-f", "lavfi", "-i", "testsrc=s=1280x720:d=1", "-f", "lavfi", "-i", "sine=d=1",
                        "-shortest", "-c:v", "libx264", "-pix_fmt", "yuv420p", "-b:v", "2M", "-c:a", "aac", light], check=True)
        old = time.time() - 3 * 3600; os.utime(light, (old, old))
        with unittest.mock.patch.object(self.r, "ffmpeg", return_value=shutil.which("ffmpeg")):
            self.r.job("proxy-build", {"QUERY": "AI"}); self.r.busy["proxies"].join(60)
            st = dict(l.rstrip("\n").split("\t", 1) for l in open(os.path.join(self.web, "proxy-status.txt")))
            self.assertEqual((st["state"], st["ok"], st["asis"]), ("done", "1", "1"))
            self.assertFalse(os.path.exists(os.path.join(self.a, "PROXIES", "AI", "openart-video_1.mp4")), "no copy of a light file")
            made = open(os.path.join(self.web, "proxy-made.tsv")).read()
            self.assertTrue(made.startswith(light + "\t") and made.rstrip("\n").endswith("\t1") and "h264" in made)
            self.r.job("proxy-build", {"QUERY": "AI"}); self.r.busy["proxies"].join(60)     # not looked at again
            self.assertEqual(open(os.path.join(self.web, "proxy-made.tsv")).read(), made)
            self.r.job("proxy-build", {"QUERY": "AI/openart-video_1.mp4"}); self.r.busy["proxies"].join(60)   # Search's "Make its proxy now": one file
            st = dict(l.rstrip("\n").split("\t", 1) for l in open(os.path.join(self.web, "proxy-status.txt")))
            self.assertEqual(st["state"], "done", "one video can be asked for alone, not only its folder")
        # what is not light: HEVC, 4K, a heavy bitrate, sound a browser cannot play
        for report in ("Video: hevc (Main), yuv420p(tv), 1920x1080 bitrate: 3000 kb/s Audio: aac",
                       "Video: h264 (High), yuv420p(tv), 3840x2160 bitrate: 9000 kb/s Audio: aac",
                       "Video: h264 (High), yuv420p(tv), 1920x1080 bitrate: 45000 kb/s Audio: aac",
                       "Video: h264 (High), yuv420p(tv), 1920x1080 bitrate: 8000 kb/s Audio: pcm_s16le",
                       "Video: h264 (High 10), yuv420p10le(tv), 1920x1080 bitrate: 8000 kb/s"):
            self.assertFalse(runner.Runner.light(report, "x.mp4"), report)
        self.assertFalse(runner.Runner.light("Video: h264 (High), yuv420p(tv), 1280x720 bitrate: 4000 kb/s", "x.mxf"))
        # a phone's vertical HD is HD: the short side is what counts; vertical 4K is not light
        self.assertTrue(runner.Runner.light("Video: h264 (High), yuv420p(tv), 1080x1920 bitrate: 8000 kb/s Audio: aac", "x.mp4"))
        self.assertFalse(runner.Runner.light("Video: h264 (High), yuv420p(tv), 2160x3840 bitrate: 9000 kb/s Audio: aac", "x.mp4"))
