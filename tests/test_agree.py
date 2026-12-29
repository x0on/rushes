"""One rule, said the same everywhere; and every promise has a check.

Rushes says some rules in more than one language (the pages in PHP, the runner and the helper in Python, the NAS
scripts in shell). They have drifted before: the runner stopped trying code files while the page still listed
them (100 "could not" on one line, 35 on another). These fail the moment two copies differ.

    python3 -m unittest test_agree
"""
import json, os, re, subprocess, sys, unittest

HERE = os.path.dirname(os.path.abspath(__file__)); APP = os.path.join(HERE, "..", "app")
sys.path.insert(0, APP)
import runner, analyze

read = lambda *p: open(os.path.join(APP, *p), encoding="utf-8").read()
SAMPLES = ["/a/b.mov", "/a/cam/00001.MTS", "/a/Adobe Premiere Pro Video Previews/x.PRV/Rendered - 1.mov",
           "/a/Adobe Premiere Pro Audio Previews/a.cfa", "/a/app/node_modules/pkg/index.d.mts", "/a/types.d.mts",
           "/a/Cache/c.mov", "/a/Peak Files/p.pek", "/a/Proxies/x.mp4", "/a/caches/keep.mov", "/a/my proxies.mov",
           "/a/Node_Modules/x/y.mp4", "/a/x.prv/z.mov", "/a/x.prv.mov"]


class OneRule(unittest.TestCase):
    def test_what_is_not_footage_is_the_same_rule_everywhere(self):
        rule = runner.NOT_FOOTAGE.pattern
        self.assertEqual(analyze.NOT_FOOTAGE.pattern, rule, "analyze.py (describing) and runner.py (previews)")
        php = re.search(r"const NOT_FOOTAGE = '#(.*)#';", read("db", "config.php")).group(1)
        self.assertEqual(php.replace("\\\\", "\\"), rule, "config.php (the pages) and runner.py")
        names = re.search(r"/\((.*)\)/", rule).group(1)           # adobe premiere … | node_modules
        self.assertIn(names, read("proxy.sh"), "proxy.sh (previews on a NAS) names the same folders")
        self.assertIn(r"\.d\.mts$", read("proxy.sh"))
        # and they answer the same, file by file
        code = 'require $argv[1]; echo json_encode(array_map("not_footage", json_decode($argv[2])));'
        out = subprocess.run(["php", "-r", code, os.path.join(APP, "db", "config.php"), json.dumps(SAMPLES)],
                             capture_output=True, text=True, check=True).stdout
        self.assertEqual(json.loads(out), [bool(runner.NOT_FOOTAGE.search(s.lower())) for s in SAMPLES])
        self.assertEqual(sum(json.loads(out)), 9, "the samples that are not footage")

    def test_an_empty_video_is_the_same_size_everywhere(self):
        self.assertEqual(int(re.search(r"const EMPTY_VIDEO = (\d+);", read("db", "config.php")).group(1)), runner.EMPTY)

    def test_the_videos_that_get_a_preview_are_the_same_list_everywhere(self):
        mac = {e.lstrip(".") for e in runner.VIDEO_EXT}
        nas = set(re.search(r"rel !~ /\\\.\(([^)]*)\)\$/", read("proxy.sh")).group(1).lower().split("|"))
        page = set(re.search(r"preg_match\('/\\\.\(([a-z0-9|]+)\)\$/i', \$x\[0\]\)\) continue;\s+// the same list", read("db", "prepare.php")).group(1).split("|"))
        self.assertEqual(mac, nas, "runner.py and proxy.sh"); self.assertEqual(mac, page, "runner.py and prepare.php (the page's count)")


class OpenFolder(unittest.TestCase):
    """Open folder shows a folder as Finder does, in Search: the page asks for it by the same name the server reads,
    and never offers to add a whole folder to a pull (the point is to look, and pick)."""
    def test_the_page_and_the_server_use_the_same_name(self):
        js = read("db", "find.php"); php = read("db", "search.php")
        self.assertIn("p.set('dir', DIR)", js); self.assertIn("$_GET['dir']", php); self.assertIn("'dirs' => $dirs", php)
        self.assertIn('data-do="folder"', js); self.assertIn("openFolder(dirOf(r.path))", js)
        self.assertNotIn("Add all", js, "a folder is looked through and picked from, never added whole")

    def test_the_viewer_has_it_too(self):
        js = read("db", "find.php"); vw = read("db", "viewer.js")
        self.assertIn("g.dir", vw); self.assertIn("dirs: dirs", vw)
        self.assertNotIn('.vw [data-do="folder"]', js, "Open folder is not hidden in the Viewer")


class Sound(unittest.TestCase):
    """A clip starts muted wherever it plays, and the choice made in the player is remembered."""
    def test_every_player_starts_muted_and_remembers(self):
        js = read("db", "find.php")
        self.assertEqual(js.count("keepSound(v)"), 2, "the grid's player and the large view's")
        self.assertIn("v.muted = !soundOn()", js); self.assertIn("localStorage.setItem('rushes-sound'", js)


class ViewerDownloads(unittest.TestCase):
    """The Viewer saves real copies once the person allows it: asked by a Download button, never before; the
    archive is only ever opened to read; a file already in the folder chosen is never written over."""
    def test_asked_only_by_a_download_and_read_only(self):
        js = read("db", "find.php"); m = js[js.index("const DLV = (function () {"):js.index("// The Viewer's Download: the player is started")]
        self.assertIn("showDirectoryPicker({ id: 'rushes-archive', mode: 'read' })", m)
        self.assertEqual(m.count("mode: 'readwrite'"), 1, "only the folder the person saves into is opened to write")
        self.assertIn("getDirectoryHandle('_rushes')).getDirectoryHandle('viewer')", m, "the folder chosen is checked to be the archive")
        self.assertIn("That is not the archive", m); self.assertIn("Allow downloads", m)
        self.assertEqual(js.count("allowed()"), 3, "its definition, and the two downloads: nothing else asks")
        self.assertIn("' (' + n + ')$1'", m, "a name already there gets a number, never written over")
        self.assertIn("Download preview", js); self.assertIn("Download original", js); self.assertIn("howToDownload(box, r)", js)


class ViewerPulls(unittest.TestCase):
    """A pull made in the Viewer can be deleted there: asked first, and said when done."""
    def test_delete_asks_first(self):
        js = read("db", "find.php"); vw = read("db", "viewer.js")
        self.assertIn("data-pdel", js); self.assertIn("askFirst({ title: 'Delete the pull '", js); self.assertIn("action: 'delete'", js)
        self.assertIn("post.action === 'delete'", vw)


class PullView(unittest.TestCase):
    """A pull chosen shows its clips where a search shows what it found (0.18.16); typing goes back to searching."""
    def test_a_pull_chosen_is_shown(self):
        js = read("db", "find.php")
        self.assertIn("showPull(true);", js, "choosing a pull shows it"); self.assertIn("p.set('pull', PULL.slug)", js)
        self.assertIn("SHOWPULL = false;", js, "typing leaves it"); self.assertIn("'Back to search' : 'Clips'", js, "a button of one to three words")
        self.assertIn("pull_items WHERE pull_id", read("db", "search.php")); self.assertIn("g.pull", read("db", "viewer.js"))


class NotThisPerson(unittest.TestCase):
    """Search takes a wrong file out of a named person's results where it is seen (0.18.17), and puts it back."""
    def test_the_button_on_the_picture(self):
        js = read("db", "find.php"); ph = read("db", "people.php")
        self.assertIn('data-act="notwho"', js); self.assertIn("action: back ? 'isfile' : 'notfile'", js); self.assertIn("'Put back'", js)
        self.assertIn("a.disabled = true;", js, "grey while it is done")
        self.assertIn("RUSHES.viewer ? ''", js, "the Viewer cannot change People: no button there")
        self.assertIn("person_not", ph); self.assertIn("const PEOPLE_AUTO = 0.5;", ph)


class PullFromDrives(unittest.TestCase):
    """Any file Search shows goes into a pull, a drive's too (0.18.18); the drive's card says how far faces are read."""
    def test_a_drives_file_can_be_pulled(self):
        js = read("db", "find.php")
        self.assertIn("const pullable = function (p) { return !RUSHES.viewer ||", js, "in Rushes: every file; the Viewer keeps to the archive's")
        self.assertIn("function inPull(path) { return IN.has(relOf(path)); }", js); self.assertNotIn("replace(ROOT, '') })", js)
        self.assertIn("is not connected: left out of copies until it is back", read("pull.php"))
        self.assertIn("lvHas('Faces read'", read("db", "admin.php"))


class PersonPage(unittest.TestCase):
    """A named person opens as one page (0.18.19): what is not them is taken out there; the unnamed list is compact."""
    def test_the_page_and_its_actions(self):
        js = read("db", "admin.php")
        for need in ('data-act="open"', "people.php?person=", "data-act=\"unjoin\"", "data-act=\"notface\"", "data-act=\"add\"", "function ppShut()"):
            self.assertIn(need, js)
        self.assertIn("b.disabled = true; b.dataset.was = b.textContent;", js, "a button on the page is grey while it is done")
        self.assertIn("new: 'Unnamed '", js); self.assertNotIn("'To name '", js, "not a list of things to do")
        self.assertIn(".pp.small:not(.all) .face:nth-child(n+9) { display: none }", js)


class SameLook(unittest.TestCase):
    """One look for every drive, and buttons of one to three words (0.18.20)."""
    def test_every_card_has_the_same_lines(self):
        js = read("db", "admin.php")
        self.assertIn("lvHas('Videos playable', L.p, L.v) + lvHas('Videos described', L.d, L.v) + lvHas('Photos described', L.id, L.i)", js)
        self.assertNotIn("x.kind === 'photos' ? lvRow(", js, "no card has lines of its own")
        self.assertNotIn("waiting to be filed", js); self.assertIn("files not in a job folder yet", js)
        self.assertIn("'photos' => icon('project', 1.6)", read("head.php"), "the menu shows a folder of photos as its card does")

    def test_no_button_is_a_sentence(self):
        """A button is one to three words; what it does is said beside it or in its title. Every button written
        out in Manage is read; the few that carry a name or a number are made in script and are not."""
        import re, glob, os
        long = []                                     # every page (0.18.21; Manage only, before)
        for f in sorted(glob.glob(os.path.join(APP, "*.php")) + glob.glob(os.path.join(APP, "db", "*.php"))):
            long += [os.path.basename(f) + ": " + t for t in re.findall(r"<button\b[^>]*>([^<>{}$'+]{3,80})</button>", open(f, encoding="utf-8").read())
                     if len(re.sub(r"&\w+;|[→›‹▸▶…]", " ", t).split()) > 3]
        self.assertEqual(long, [], "a button is not an explanation")


class FolderPath(unittest.TestCase):
    """A folder opened in Search gives its path to copy (0.18.22), to go to it in Finder."""
    def test_the_folder_bar_copies_its_path(self):
        js = read("db", "find.php")
        self.assertIn('data-dircopy="1"', js); self.assertIn("copyText(localPath(DIR)", js)
        self.assertIn("b.innerHTML = ok ? '✓ Copied'", js, "it says it was copied")


class BringIn(unittest.TestCase):
    """Bring in is one page (0.18.25): From is any drive Rushes sees, and each row carries its own department.
    Before, where drives are left on their own, From offered only the archive, so a server could not be chosen."""
    def test_from_lists_every_drive_and_each_row_has_its_own_department(self):
        js = read("db", "admin.php")
        self.assertIn('id="brFrom"', js); self.assertNotIn("br-three", js, "the three boxes are gone")
        self.assertIn("(s.drives_in || []).concat(s.drives_other || [])", js, "a drive Rushes only sees is under From too")
        self.assertIn("to: x.dept", js, "Copy sends each folder with its own department")
        self.assertNotIn("brDept", js, "no one department for all"); self.assertNotIn("Another department", js)
        self.assertIn("action: 'source', drive: x.path, how: 'in_place'", js, "a drive not in Search is added where it is, nothing copied")
        self.assertIn("$('brGo').disabled = brAsking || !all.length || !!need;", js, "Copy is grey while a ticked row lacks a department or a year")

    def test_only_one_line_of_the_menu_is_lit(self):
        self.assertIn("b.dataset.go === which && !(dctx && ['transfers', 'duplicates', 'cache'].includes(which))", read("db", "admin.php"))


class TheGoal(unittest.TestCase):
    """The Describe page says what is true (0.18.26). "now" stood beside the first folder in line whether or not
    anything ran: for two months beside 4,570 videos nobody was making."""
    def test_now_only_while_something_is_made_or_described(self):
        js = read("db", "admin.php")
        self.assertNotIn("busy(r) || place === 1 ? '<span class=\"busy\">now</span>'", js, "the first in line is not 'now' by its place")
        self.assertIn("r.proxies.step === 'making' || r.describe.step === 'describing' ? '<span class=\"busy\">now</span>'", js)
        self.assertIn("g.state === 'stuck' ? '<span class=\"goal-need\">needs you</span>'", js, "a folder Rushes has left stands out")
        self.assertIn("goal-stuck", js)

    def test_the_top_bar_does_not_say_describing_when_nothing_is(self):
        self.assertNotIn("$one('describe', 'Describing', $q", read("db", "state.php"))

    def test_a_date_in_the_future_is_not_still_arriving(self):
        self.assertIn("if 0 <= time.time() - os.path.getmtime(src) < RECENT:", read("runner.py"))


class Players(unittest.TestCase):
    """Search plays one video at a time. A player taken off the page still playing plays on unseen: sound over
    sound, and its shots written into the description of whatever is shown (0.13.58 and before)."""
    def test_a_player_is_stopped_before_it_leaves_the_page(self):
        js = read("db", "find.php")
        self.assertIn("v.pause(); v.removeAttribute('src'); v.load();", js, "quiet(): stopped and emptied")
        lines = js.splitlines()                            # the panel is never emptied or hidden with a player still in it
        for i, line in enumerate(lines):
            if re.search(r"\$\('inspect'\)\.(hidden = true|innerHTML = )", line) or "box.innerHTML = html" in line:
                self.assertIn("quiet(", lines[i - 1] + line, f"a player may be left playing here: {line.strip()[:90]}")
        self.assertIn("quiet(pv); pv.onclick = null;", js, "the picture starts the player once: a click on Pause is not Play")
        self.assertIn("quiet($('out')); $('out').innerHTML = html;", js, "a new page of results: a tile that was playing is stopped first")

    def test_search_plays_in_the_grid_and_keeps_properties_shut_until_asked(self):
        js = read("db", "find.php")
        self.assertIn("if (e.target.closest('video')) return;", js, "a click on the player's controls picks nothing and starts nothing")
        self.assertIn("function playTile(el)", js); self.assertIn("let PROPS = false;", js, "the panel is shut until Properties is asked for")
        self.assertIn('data-do="props"', js, "right-click offers Properties"); self.assertIn('data-act="info"', js, "and so does the i on a tile")
        # 0.18.27: the results go on as they are scrolled (numbered pages before); the next part is added under what is
        # there, so nothing playing stops and nothing picked is lost, and a failure waits for Try again
        body = js[js.index("async function nextPage()"):js.index("let footSeen")]
        self.assertNotIn("function pager()", js); self.assertNotIn("draw()", body); self.assertNotIn("clearSel()", body)
        self.assertIn("new IntersectionObserver", js); self.assertIn("if (bad) { f.querySelector('button').onclick", js, "after a failure nothing is asked again by itself")


class PremierePanel(unittest.TestCase):
    """The panel inside Premiere shows Rushes' own Search and the two speak in short notes; a name changed on one
    side only is caught here."""
    def test_the_panel_is_whole_and_asks_for_what_rushes_answers(self):
        import json, tempfile, zipfile, subprocess, sys
        root = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..")
        rd = lambda *p_: open(os.path.join(root, *p_)).read()
        m = json.loads(rd("premiere", "manifest.json")); js = rd("premiere", "index.js"); html = rd("premiere", "index.html")
        page = rd("app", "db", "find.php"); php = rd("app", "db", "pulls.php")
        self.assertEqual((m["host"]["app"], m["manifestVersion"], m["main"]), ("premierepro", 5, "index.html"))
        self.assertEqual(m["requiredPermissions"]["webview"]["enableMessageBridge"], "localAndRemote", "the page and the panel can speak")
        for i in m["icons"] + m["entrypoints"][0]["icons"]:
            self.assertTrue(os.path.exists(os.path.join(root, "premiere", i["path"])), i["path"])
        # the panel opens the page dressed for Premiere, and the page knows that dress
        self.assertIn("/db/find.php?premiere=1", js); self.assertIn("isset($_GET['premiere'])", page)
        self.assertIn("wv.src = PAGE + '&t=' + Date.now()", js, "asked for afresh: never a page kept from an older Rushes")
        self.assertNotIn("src=", html.split("<webview")[1].split(">")[0]); self.assertIn("if ($PP) header('Cache-Control: no-store')", page)
        # the notes: each is sent by one side and read by the other
        for note in ("hello", "import"):
            self.assertIn("rushes: '%s'" % note, page); self.assertIn("d.rushes === '%s'" % note, js)
        for note in ("project", "imported"):
            self.assertIn("rushes: '%s'" % note, js); self.assertIn("d.rushes === '%s'" % note, page)
        # the page asks pulls.php for what pulls.php answers, and imports the copies the runner says it made
        for asked, answered in (("?places=1", "isset($_GET['places'])"), ("action: 'copy'", "'copy'"), ("action: 'copy-stop'", "'copy-stop'"), ("action: 'remove'", "'remove'")):
            self.assertIn(asked, page); self.assertIn(answered, php)
        self.assertIn("c.files", page); self.assertIn('state["files"].append([src, out])', rd("app", "runner.py"))
        out = os.path.join(tempfile.mkdtemp(), "p.ccx")
        subprocess.run([sys.executable, os.path.join(root, "premiere", "pack.py"), out], check=True, capture_output=True)
        z = zipfile.ZipFile(out); self.assertEqual(sorted(n for n in z.namelist() if "/" not in n), ["index.html", "index.js", "manifest.json"])
        self.assertEqual(json.loads(z.read("manifest.json"))["version"], rd("app", "VERSION").strip(), "the panel carries Rushes' version")

    def test_search_outside_premiere_is_as_it_was(self):
        page = open(os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "app", "db", "find.php")).read()
        self.assertIn("if (RUSHES.premiere) (function () {", page, "what is Premiere's runs only there")
        self.assertIn("""<?= $PP ? ' class="pp" data-theme="dark"' : ($VW ? ' class="vw"' : '') ?>""", page, "and its dress is put on only there")
        self.assertIn("if (RUSHES.viewer) (function () {", page, "what is the Viewer's runs only there")
        self.assertIn("if (!RUSHES.viewer) run();", page)


class Parts(unittest.TestCase):
    """mac/parts.json: every part Rushes for Mac ships or downloads, at its exact version. The parts list given
    with each release (SBOM) is made from it, so it must say what the code really fetches, and what CREDITS.md says."""
    def setUp(self):
        self.root = os.path.join(HERE, "..")
        self.parts = {x["name"]: x for x in json.load(open(os.path.join(self.root, "mac", "parts.json"), encoding="utf-8"))["parts"]}
        self.rd = lambda *p_: open(os.path.join(self.root, *p_), encoding="utf-8").read()

    def test_the_list_says_what_the_code_fetches(self):
        build, ingest, run = self.rd("mac", "build.py"), self.rd("app", "ingest.py"), self.rd("app", "runner.py")
        py, pbs, php, ff = (self.parts[k] for k in ("CPython", "python-build-standalone", "PHP", "FFmpeg"))
        self.assertIn(f'PBS = "cpython-{py["version"]}+{pbs["version"]}-', build, "the Python the app is built with")
        self.assertIn(f'PHP = "php-{php["version"]}-cli-macos-', build, "the PHP the app is built with")
        self.assertIn(f'cpython-{py["version"]}%2B{pbs["version"]}-aarch64-apple-darwin', ingest, "the Python Install the AI downloads")
        self.assertIn(pbs["sha256"]["aarch64"], ingest)
        for f, h in ff["sha256"].items(): self.assertIn(f'"{ff["url"]}{f}",\n' + " " * 16 + f'"{h}"', ingest, "FFmpeg, by its address and its fingerprint")
        one = next(f for f in ff["sha256"] if f.startswith("ffmpeg-"))
        self.assertIn(ff["url"] + one, run, "the runner downloads the same FFmpeg"); self.assertIn(ff["sha256"][one], run)
        self.assertEqual(ff["license"], "LGPL-2.1-or-later", "no GPL part: the FFmpeg rushes-parts compiles")
        self.assertIn("x0on/rushes-parts", ff["url"]); self.assertIn("x0on/rushes-parts", php["url"], "FFmpeg and PHP are the ones compiled from source, in the open")
        self.assertEqual(sorted(php["sha256"]), [f"php-{php['version']}-cli-macos-{c}.tar.gz" for c in ("aarch64", "x86_64")], "PHP for each chip, each with its fingerprint")
        self.assertIn("is not the one parts.json names", build)
        self.assertFalse([n for n in self.parts if n in ("GMP", "libiconv")], "GMP and libiconv are not inside PHP")
        # 0.15.6: mbstring is built in, and it carries libmbfl (LGPL). It was inside the app and on no list.
        self.assertEqual(self.parts["libmbfl"].get("license_file"), "libmbfl.txt", "libmbfl is inside PHP's mbstring: listed, with its license text")
        asked = re.search(r"AI_PACKAGES = \[(.*)\]\n", ingest).group(1)
        for k in ("mlx-vlm", "mlx-whisper", "scenedetect", "huggingface_hub"):
            self.assertRegex(asked, re.escape(k) + r"(\[[^\]]*\])?==" + re.escape(self.parts[k]["version"]) + '"', f"{k} is asked for at the version listed")
        for one in re.findall(r'"([^"]+)"', asked): self.assertIn("==", one, "no describing tool without a version")
        self.assertIn(f'mlx=={self.parts["MLX"]["version"]} ', ingest)
        # 0.16.0, faces: OpenCV and NumPy are what the describing tools already bring, at one version everywhere;
        # the two models are fetched by their fingerprints
        an = self.rd("app", "analyze.py")
        for k, pip in (("OpenCV", "opencv-python-headless"), ("NumPy", "numpy")):
            self.assertIn(f'{pip}=={self.parts[k]["version"]}', ingest); self.assertIn(f'"{pip}=={self.parts[k]["version"]}"', an)
        for k in ("face_detection_yunet_2023mar", "face_recognition_sface_2021dec"):
            (f, h), = self.parts[k]["sha256"].items()
            self.assertIn(f'{f}", "{h}"', an, f"{k}: the file and the fingerprint the code checks")

    def test_every_part_is_credited_and_every_shipped_part_has_a_license_text_named(self):
        credits = self.rd("CREDITS.md")
        for n, x in self.parts.items():
            self.assertIn(f"| {x['credits']} |", credits, f"{n} is in the parts list, so CREDITS.md names it ({x['credits']})")
            self.assertIn(x["where"], ("in the app", "downloaded at setup", "model, downloaded at setup"))
            if x["where"] == "in the app" and x["license"] != "blessing":
                self.assertTrue(x.get("license_file"), f"{n} is shipped inside the app: its license text goes with it")
        build = self.rd("mac", "build.py")
        self.assertIn('sys.exit(f"build.py: no license text for', build, "the build stops without one")
        self.assertIn('.cdx.json")', build, "and writes the parts list beside the app")

    def test_a_build_without_xxhash_is_refused_and_a_release_without_it_shows(self):
        # the part that went missing once (October–November 2026): the build stops, the app that lacks it fails its check
        import io, zipfile, tempfile
        sys.path.insert(0, os.path.join(self.root, "mac")); import check_app
        build = self.rd("mac", "build.py")
        self.assertIn("xxh", self.parts["python-xxhash"]["name"]); self.assertEqual(self.parts["python-xxhash"]["where"], "in the app")
        self.assertEqual(len(self.parts["python-xxhash"]["sha256"]), 2, "a wheel for each chip, each with its fingerprint")
        self.assertIn('is not beside build.py', build); self.assertIn('"check_app.py"), z,', build, "what was built is looked into before it is handed over")
        self.assertIn("mac/check_app.py", self.rd(".github", "workflows", "release-check.yml"), "and every published release is, on GitHub")
        self.assertIn("xxhash==" + self.parts["python-xxhash"]["version"], self.rd(".github", "workflows", "tests.yml"), "the checks run with the same xxHash, so with the fingerprint the app uses")
        import ingest; self.assertEqual(ingest.new_fingerprint()[1], "xxh128", "and these checks are running with it now")
        def app(with_xx):
            f = os.path.join(tempfile.mkdtemp(), "Rushes.zip"); R = "Rushes.app/Contents/Resources/"
            with zipfile.ZipFile(f, "w") as z:
                z.writestr("Rushes.app/Contents/Info.plist", "x")
                for n in ["rushes_helper.py", "CREDITS.md", "pages/VERSION", "pages/db/find.php", "pages/db/viewer.js", "runner.py", "ingest.py", "analyze.py", "release.py",
                          "php-arm64", "php-x86_64", "python-arm64/bin/python3", "python-x86_64/bin/python3"]: z.writestr(R + n, "0.0.0")
                z.writestr(R + "release.sig", "rushes-release 1\n")
                for x in self.parts.values():
                    if x["where"] == "in the app" and x.get("license_file"): z.writestr(R + "LICENSES/" + x["license_file"], "L" * 300)
                if with_xx:
                    for c in ("arm64", "x86_64"): z.writestr(R + f"python-{c}/lib/python3.12/site-packages/xxhash/_xxhash.cpython-312-darwin.so", "so")
            return check_app.check(f)
        self.assertFalse([l for l in app(True) if l.startswith("FAIL")], "an app with every part passes")
        self.assertEqual([l[:21] for l in app(False) if l.startswith("FAIL")], ["FAIL xxHash for arm64", "FAIL xxHash for x86_6"], "one without xxHash fails, and says which part")

    def test_what_credits_says_ships_in_the_app_is_in_the_list(self):
        rows = [l.split("|") for l in self.rd("CREDITS.md").splitlines() if "| Inside Rushes Helper |" in l]
        self.assertGreater(len(rows), 3)
        named = {x["credits"] for x in self.parts.values()}
        for r in rows: self.assertIn(r[1].strip(), named, "shipped inside the app, so it is in the parts list")


class Promises(unittest.TestCase):
    """PROMISES.md: what Rushes always does, or never does. Each line names the check that holds it to it."""
    def test_every_promise_names_a_check_that_exists(self):
        text = open(os.path.join(HERE, "..", "PROMISES.md"), encoding="utf-8").read()
        lines = [l for l in text.splitlines() if l.startswith("- ")]
        self.assertGreater(len(lines), 5)
        for l in lines:
            m = re.search(r"`(tests/[\w.]+)`: “(.+?)”\s*$", l)
            self.assertTrue(m, f"a promise with no check named: {l}")
            body = open(os.path.join(HERE, "..", m.group(1)), encoding="utf-8").read()
            self.assertIn(m.group(2), body, f"{m.group(1)} has no check called “{m.group(2)}”")


if __name__ == "__main__":
    unittest.main()
