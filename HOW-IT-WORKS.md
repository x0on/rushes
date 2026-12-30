# How Rushes works

This is the one document that says everything Rushes does. It covers every
page and button, everything that runs by itself, every file it reads, writes
or deletes, everything it sends over the network, and every check that keeps
footage safe. It is written in plain words, so you do not need to be a
programmer to read it.

Each section ends with **In the code**, which names the files and functions
that do what the section describes. A reader holding this document and the
code should find a match both ways: nothing in the code that is not here, and
nothing here that is not in the code. If you find a difference, it is a bug in
one of the two. Please open an issue.

Where Rushes falls short of what it should do, this document says so, and the
[roadmap](ROADMAP.md#known-problems) tracks the fix.

**Contents**

1. [The three parts](#the-three-parts)
2. [Where things are kept](#where-things-are-kept)
3. [Settings](#settings)
4. [Finding footage](#finding-footage)
5. [Bringing footage in](#bringing-footage-in)
6. [How a file is copied](#how-a-file-is-copied)
7. [Checking copies later](#checking-copies-later)
8. [Making footage findable](#making-footage-findable)
9. [Projects in and out](#projects-in-and-out)
10. [Keeping the archive tidy](#keeping-the-archive-tidy)
11. [Manage](#manage)
12. [The Mac app: Rushes](#the-mac-app-rushes)
13. [What runs by itself](#what-runs-by-itself)
14. [Stopping things](#stopping-things)
15. [Updates](#updates)
16. [Pairing: one helper only](#pairing-one-helper-only)
17. [Who can do what](#who-can-do-what)
18. [What crosses the network](#what-crosses-the-network)
19. [What Rushes deletes or moves](#what-rushes-deletes-or-moves)
20. [Rushes' own backups](#rushes-own-backups)
21. [What could go wrong](#what-could-go-wrong)

---

## The three parts

Rushes is three programs that talk to each other.

**1. Rushes itself: the pages and the catalogue.** These are web pages served
by the machine that holds the archive (today a NAS). They are written in PHP
and keep a catalogue of every file in a SQLite database. People use them in a
browser:

- **Search** finds footage.
- **Ingest** brings in a camera card.
- **Pulls** are clip lists to hand to an editor.
- **Manage** is where the person looking after the archive works. It is behind
  a password.

The pages never copy, move or delete footage themselves. They write down what
was asked, as a job file or a line in the helper's work list, and the other
two parts do the work.

**2. The runner.** A small script on the archive machine (`runner.sh`). The
machine's scheduler (cron) starts it once a minute, and it runs with full
rights (as root). It does the jobs the pages ask for, such as making proxies,
looking for duplicates, measuring space and installing approved updates. It
also keeps the catalogue up to date and copies the database every day. When
the archive is a drive on a Mac, Rushes Helper does the runner's everyday part
itself (`runner.py`; see [Rushes on this Mac](#rushes-on-this-mac)).

**3. The helper.** The program that copies footage (`ingest.py`). It runs
where it can see both the footage and the archive. That is usually a Mac,
inside the **Rushes Helper** app. It can also run on the archive machine itself
("built in"). It asks Rushes what to do, copies, proves each copy, checks
older copies, describes footage with a vision model, and says what it is doing
as it goes.

```text
 browser ──► Rushes pages ──► catalogue (SQLite)
                 │  writes what was asked
                 ▼
     job files + the helper's work list (in the web folder)
        │                         │
        ▼                         ▼
     runner (archive machine)   helper (Mac, or built in)
        │                         │
        └──── archive share ◄─────┘  (copies, proxies, records)
```

**In the code:** `app/` holds the pages (`*.php`, `db/*.php`), the runner
(`runner.sh`) and the scripts it calls (`proxy.sh`, `dedupe.sh`, `verify.sh`,
`organize.sh`). The helper is `ingest.py` with `transfer_state.py`, and
describing is `analyze.py`. The Mac app is `mac/`: `rushes_helper.py` is its
window and service, `launcher.c` its program, and `build.py` builds it.

---

## Where things are kept

**The web folder** (`settings → archive.web`, by default `/share/Web`). This
is the folder the archive machine's web server serves.

- **Rushes' own files:**
  - the pages;
  - `settings.json` (this installation) and `rules.json` (media rules);
  - `adminpass.php` (the password);
  - `helper-id.php` (the pairing ID);
  - `rushes.sqlite` (the catalogue, unless `archive.database` puts it
    elsewhere).
- **Work waiting:**
  - `queue/*.job` (jobs for the runner);
  - `ingest-queue.tsv` (the helper's work list);
  - `prepare.tsv` (folders to prepare);
  - `tidy-<id>.tsv` (a tidy-up plan);
  - `cache-files.txt` (caches to move).
- **What the runner and helper report:**
  - `job.log`, the one log: the runner's jobs and the helper's work (its lines start with the time and `helper ·`), when the helper runs on the same machine; and `job-status.txt` (the runner);
  - `runner-alive.txt` (the runner's heartbeat);
  - `disk.txt` and `tmp-disk.txt` (free space);
  - `helper-volumes.tsv` (drives the helper sees);
  - `ingest-status.tsv` and `describe-status.tsv` (the helper's two lanes);
  - `ingest-history.tsv` and `ingest-sections.tsv` (sent by the helper);
  - `helper-control.json` (Pause and the other switches);
  - `waiting.tsv` (updates waiting);
  - `manifest.tsv` and `index.txt` (every file in the archive);
  - `copies-summary.json`;
  - the proxy files (`proxy-*.txt`, `proxy-*.tsv`, `proxy.log`, `proxy-test/`);
  - the duplicate files (`results_duplicates.txt`, `dedupe-*.tsv` including
    `dedupe-rules.tsv`,
    `verify-result.tsv`, `cache-moves.tsv`);
  - `video-stalls.txt` and `video-tripped.txt` (the breaker);
  - `exposed.txt` (the daily private-file check);
  - `archive-path.txt` (where the archive is, for the runner);
  - `release.py` (installed like the runner's scripts) and, for the built-in
    helper, `helper-code/` (the checked copy it runs from);
  - `db-copy.sqlite` and `db-copied` (the daily database copy; the copy is
    written beside the catalogue, wherever `archive.database` puts it);
  - `db-damaged.txt`;
  - `helper-refused.tsv`;
  - `gpu-test.txt`;
  - built-in helper only: `helper.pid` and `helper-builtin.txt`.

**The archive share** (`settings → archive.local`, by default `/share/VIDEO`):

- your footage;
- `ARCHIVE/` (where copied folders land, until a tidy-up moves them);
- your departments' folders on the shelf (`organise.shelves`);
- `PROXIES/` (proxies, with the same paths as the originals);
- `_Recently Removed/` (what Remove put out of the way; `_duplicates/` before 0.12.4, and on a NAS);
- `_rushes/`, holding Rushes' records:
  - `origin/` (a record of every copy, move and check);
  - `analysis/` (one description per file, with its stills);
  - `ingest-history.tsv` and `ingest-sections.tsv`;
  - `proof-roots.txt` (folders with copy proofs);
  - `ascmhl-moved/` (proof records whose footage all moved);
  - `db-copies/` (a week of database copies);
  - `proxy-test/` (the last proxy test);
  - `gpu-test.txt`;
  - `scripts/` and `deploy/` (updates waiting for approval);
  - the helper's own code (`ingest.py`, `transfer_state.py`, `analyze.py`,
    `release.py`), its signature `release.sig`, and `Rushes Helper.zip`.
- Inside every copied folder:
  - an `ascmhl/` folder (the copy proof);
  - `Where this came from.txt`.

**The helper's computer**, in `~/archive-pilot/`:

- `transfer-*.sqlite`: progress, files still to add to search, everything it
  copied;
- `ingest-done.txt`: what it finished;
- `ingest-listed.txt`: folders it already split;
- `nas-manifest.tsv`: its copy of the archive's file list;
- `hash-cache.json`: fingerprints it already read (saved once per run; one not used
  for 180 days, or whose file has changed since, is dropped);
- `ingest-plan.tsv` and `ingest-copied.tsv`: the last run's plan and log;
- `trace-originals-*.tsv`: originals it listed;
- `proof.json`: checking progress (saved at most every 30 seconds while checking,
  and whenever it stops: after a crash, a few files are read again);
- `where.json`: addresses for Rushes;
- `shares.json`: where network shares live;
- `helper-id`: the pairing ID;
- `stopped.txt`: present when it stopped by itself;
- `helper.lock`: one helper per computer;
- `describe-tries.json`: folders describing will try again, and when;
- `tidy-<id>-late.txt`: moves a stopped tidy-up gave up on, checked when it
  carries on.

**On a Mac**, Rushes Helper also uses:

- `~/Applications/Rushes Helper.app`;
- `~/Library/Application Support/Rushes`: the helper's code (with its
  `release.sig`) and the Rushes
  address;
- `~/Library/Logs/Rushes`: `setup.log`, and `helper.log` when Rushes is not on this Mac (with Rushes on this Mac the helper writes into Rushes' one log, `job.log`);
- `~/Library/LaunchAgents/org.rushes.helper.plist`: the background service.

The runner and its scripts find the web folder as the folder `runner.sh` is
in (when it holds `settings.json` and its path has no spaces), and the archive
from `archive-path.txt`, one line Rushes writes there whenever settings are
saved, and every minute if it is missing. The runner, which acts on that folder
with full rights, checks the line again before using it:

- plain letters, digits, dots, dashes and underscores, no spaces and no `..`;
- under a place where data volumes live: `/share/…` (QNAP), `/volume1/…`
  (Synology), `/srv/…`, `/mnt/…`, `/media/…` or `/data/…`;
- not a hidden folder, not a QNAP system folder, not the web folder;
- a folder that exists.

Otherwise it uses the QNAP's places, `/share/Web` and `/share/VIDEO`.

**In the code:**

- `db/config.php`: `settings()`, `web_dir()`, `archive_dir()`, `shelf_dir()`;
- `db/schema.php`: `DB_PATH`;
- `ingest.py`: `HOME`, `STATUS`, `NAS_MOUNT` and `ARCHIVE`;
- `mac/rushes_helper.py`: the constants at the top.

---

## Settings

`settings.json` describes one installation. **Setup** in Manage writes most of
it. `rules.json` holds what is the same everywhere: kinds of media, card
folders, caches, limits and the themes for describing. Rushes should never
decide what a file *is* in its code; that belongs in `rules.json`. A few places
still do ([known problem](ROADMAP.md#known-problems)).

| Setting | What it changes |
|---|---|
| `name` | the name shown on the pages. While the password is still the default, the default is this name in lower case, with everything but letters and digits removed. |
| `archive.local`, `archive.web`, `archive.url`, `archive.label` | where the archive and the web folder are on the archive machine, and the address people open Rushes at. The runner reads `archive.local` from `archive-path.txt` (see [Where things are kept](#where-things-are-kept)). |
| `archive.as_seen_from_helper` | where the helper's computer sees the archive (e.g. `/Volumes/VIDEO`) |
| `archive.runs_on`, `archive.own` | `mac` when Rushes runs inside Rushes Helper ([Rushes on this Mac](#rushes-on-this-mac)); `own`: the archive is a person's own drives, so caches that rebuild are deleted ([Editing caches](#editing-caches)) |
| `archive.database` | puts the catalogue outside the web folder |
| `sources` | servers and drives to copy from, with a name for each |
| `helper.mode`, `helper.label` | built in or external, and the helper computer's name |
| `organise.shelves`, `organise.departments`, `organise.kind`, `organise.add_at_ingest` | the folder in the archive the departments live in (the shelf), the departments and their folders, what they are called, and whether Ingest may add one. All set in Setup → Archive structure. The shelf has no default: until it is chosen, Ingest and the tidy-up wait. |
| `duplicates.never_keep`, `duplicates.card_dumps` | this archive's own folders whose copies are never kept, and where whole cards were once copied (chosen in Manage → Duplicates, from the folders the copies are in). What is true for every archive is in `rules.json → duplicates.never_keep`. |
| `organise.shape` | `one_place`, or `in_place`: the drives in `sources` are listed where they are ([Drives that come and go](#drives-that-come-and-go)) |
| `limits.disk_stop_free`, `limits.disk_warn_free` | stop copying below this free space (5 TB), and warn below this (8 TB). They override `rules.json`. |
| `rules.json → conditions` | when Overview warns: runner silent 3 min, a copy stalled 15 min, more than 100 cache files, more than 1 GB in Recently Removed |
| `proof.check_every_days` | how often each folder of the archive is read again (90) |
| `analysis.python`, `analysis.model`, `analysis.whisper` | the Python and the models used for describing. By default, a `venv` and a `qwen3vl8b` folder in `~/archive-pilot` if they exist, otherwise the models by name. |

A few switches are set by environment instead, for testing or unusual setups:

- in the helper: `FLOOR_GB`, `PARANOID`, `NAS_MOUNT`, `ARCHIVE`, `STATUS_DIR`
  and `VOLUMES_DIR`;
- in the runner: `RUSHES_URL`, `VLIMIT` and `IMPORT_LIMIT`.

**In the code:** `settings.example.json`, `rules.json`, `db/config.php`
(`limit()`), `setup.php`, `structure.php`, and in `ingest.py` `setting()` and
`rule()`.

---

## Finding footage

### Search

Type words into Search (the first tab). Every word must appear in the file's
path, its camera or its reel. Results are grouped by shoot (the folder that
names the event), not by folder or filename, because that is how people
remember footage.

- Narrow by kind: video, photos, audio, projects, sidecar files, other.
- **Show 200 more** loads the next results.
- **Cache files are never part of Search.** What an editing app makes for itself and can make again
  (its preview renders, peak files: `labels.php`) is not footage. There is no filter to show them;
  Manage → Cache is where they are looked at.
- **What it is** tells camera footage from finished videos (`labels.php`, rules 6; 0.18.0). The first rule that fits:
  a person's word (right-click → **This is…**, for the files chosen or their whole folder; never changed by
  Rushes; `label.php`, table `label_said`); a folder or name for finished work (Output, Final, Finales, Export,
  Entrega, Entregables, Deliverables; "final" in the name); proof of a camera (a name given by Ingest, a
  camera's own name or folder); then how it looks: 5 cuts or more with one at least every 15 seconds is a
  Deliverable (a phone's or chat app's video too), and with no such cuts the camera written in the file says
  camera footage. The rest is **Not sure**, a group of its own. The cut rule needs a description. A file's
  panel says which rule gave its label.
- Files sitting in Recently Removed show as "moved aside".
- Links work: `?q=` opens a search, and `?pull=` makes a pull the current one.

When footage has been described, a panel called **In the footage** shows the
matching moments: shots whose description, on-screen text, themes or tags
match, with the still the model looked at, and lines that were spoken, with
their time. Click one and its file's proxy plays from that moment, in a window
over the page.

**Everything found is counted and can be reached, by scrolling** (0.18.27; numbered pages from 0.13.60).
Results are fetched 120 at a time, and the next 120 are added under them when the foot of the list is about a
screen away, so with small pictures the window fills by itself (`find.php` `nextPage()`, `foot()`). First come the
videos found by what they show, best match first (or in the order chosen; `search.php?only=videos&voffset=N`);
then what was found by its name or folder alone (`only=files&byname=1`), and a line says so. A result is shown
once. The foot says how many are there, of how many; if the next ones do not come it says why and waits for Try
again. What plays keeps playing and what is picked stays picked. Search never keeps part of what it found to
itself: the order is only an order.

**Search looks words up; it does not read everything** (`db/fast.php`, 0.18.27). Until then every search read
every description and every file's path from the first to the last: with 250,000 descriptions and 930,000 files,
one to two and a half seconds each. Two indexes, made and kept by SQLite itself (FTS5), work like the one at the
back of a book. `moments_fast` has the words of each description; `files_fast` has each path by its runs of three
letters, because a file name is searched by any part of it ("swim" is in it where "swi" and "wim" both are; LIKE
then has the last word). They hold no text of their own, about 170 MB for an archive of that size.

- **Kept right** by triggers: every row added, changed, replaced or removed is told to the index in the same
  moment. When the file list is read again (`sync.php`) only what left and what is new is told to it.
- **Filled** by the runner's minute (`import.php` → `fast_build()`), 20,000 rows at a time, at most twenty seconds
  a minute. Until an index is whole Search reads everything as before, so nothing is ever missing from a search.
- **From the rarest word.** `name_hits()` counts how many files each word has and starts from the fewest; the
  others are asked of those alone. A word of one or two letters, or one that a fifth of the archive has, is read
  for as before.
- **The route is written out** (`CROSS JOIN`, and a `+` before a column): left to choose, SQLite once took 84
  seconds over a search it can do in a tenth of one.
- **Only what is shown is described.** The rows are chosen and put in order first; who is in a file, its still and its
  versions are then worked out for those alone, each looked up by the file (0.18.28).
- A PHP whose SQLite has no FTS5 (an old NAS) searches as it always did.

Tests: `tests/test_fast.php` asks the same searches with the indexes and without, and fails if an answer differs or
if the index does not at least halve the time.

**Photos are found by what they show too** (0.18.2), as photos: the Images tab asks the descriptions as Videos does and
shows only photos; Videos only videos; Everything both, each kind in its own best-match order and dealt out evenly
through the results (`search.php`, `moments.kinds`; `viewer.js` the same), so photos are not after every video.

**A click plays a video in its tile**, from the moment found; one at a time. ⌘ or Shift only picks.
Double-click opens it large. **Properties** (the description, the shots, the versions, the file) is a
panel beside that is shut until asked for: right-click → Properties, or the **i** on a tile.
Made pieces in one folder of exactly the same length (renders of one piece) are one tile, with how many. Above them, **Narrow it:** offers the tags
and themes those videos have most, as single words ("parks & recreation" offers *parks* and *recreation*;
not a word every one of them has, nor one only a single video has);
a click adds the word to the box, and taking it out widens the search again.

How it stays quick on a large catalogue (measured on 885,000 files, 300,000 described shots; a search
that took 25 to 80 seconds answers in 1 to 3): whether a file is a cache file is asked per file by its
path, not as a list made again for every video found; the camera and reel are looked up in the media
ledger once; the counts read the catalogue in its own order; and the page lets go of the search before
when a new one starts.

Click a file to see what it is:

- resolution, frame rate, codec and length;
- when it was recorded, the camera, timecode and reel (read when its proxy is
  made);
- how many copies of it exist and where;
- whether it has a proxy, and if so a player with it;
- the shoot and year;
- where it lives.

**Playing** is always the proxy, never the original. Only a file the catalogue
knows can be played, and only its own proxy (`PROXIES/<its path>.mp4`): nothing
else on the archive can be asked for this way. It is sent in pieces as the
player asks, so a jump reads only from there, and the archive is read only while
someone plays.

Buttons: **Add to pull**, and **Copy path**, which copies the file's path
written the way your computer sees it.

**Open folder** (the third button, and in the right-click menu) shows the folder a file is in, here in Search,
as Finder would: the files directly in it as the usual tiles, each with its Add to pull, and the folders in it
as folders to open, each with how many files it holds. A line on top says where you are, as steps to click
(the drive or the archive, then each folder down to this one), so one click goes up to the event and across to
its other camera. **Back to …** returns to the search it was opened from, on the page it was on. The tabs
(Videos, Images …), Sort and the Filters work inside a folder; typing in the search box leaves it and looks
everywhere again. A folder lists every file, versions too, by name. There is no "add all": a folder is looked
through and picked from. In the code: `search.php?dir=<folder>` (the files by the range of paths under it,
`dirs` for its folders), `find.php` `openFolder`, `dirBar`. The Viewer has it too since 0.15.12: `viewer.js` answers
`dir` from its own lists, and `tests/test_viewer.sh` asks both the same folders.

**Sound.** A clip starts muted, in the grid and in the large view: most footage is looked at, not listened to.
The player's own speaker turns the sound on, and that choice is remembered in the browser until it is turned off.

**Downloading from the Viewer** (0.15.13; `find.php`, `DLV`). A page opened from a folder may not read a file:
a link to it plays it, and the page cannot fetch it. So a real copy needs the person's leave, which the browser
gives for a folder they choose (Chrome and Edge; the File System Access API). It is asked by the first Download
button pressed on a computer, in a window titled **Allow downloads**, never before: they choose the archive's
folder, the Viewer checks it holds `_rushes/viewer` and says so plainly when it does not, and the folder is
remembered in that browser (on another day the browser asks its own one-click question). Then **Download
preview** and **Download original** save one clip where the person says, and **Download all** on a pull saves
its previews or its originals into one folder, each file's progress said, never over a file already there. The
archive is opened to read only. Where the browser has no such thing, the older instructions stay (right-click,
Save video as…).

**Deleting a pull in the Viewer.** The Pulls menu there has a ✕ on each pull: one click asks, the second deletes.
A Viewer's pull is only a list kept in that browser; no file is touched.

The left column has shortcuts (Everything, Archive, Projects, Library). Each one
adds a word to the search; it does not filter by folder. It also shows your
last five pulls and recent searches.

Your browser keeps a few things for itself, on your computer only:

- recent searches;
- the current pull;
- your name for pulls;
- how your computer sees the archive;
- light or dark (the button in the top bar).

**In the code:** `db/find.php` (the page), `db/search.php` (the search),
`db/analysis.php` (`analysis_search()`), `db/thumb.php` (the stills), `db/play.php` (playing),
`head.php` (the top bar).

### Pulls

A pull is a named list of clips, made for handing to an editor.

- **Start one** from Search ("Add to a pull" → its name, your name). Every pull
  has its own link to send. **All pulls** lists them.
- **Order** the clips with ↑ ↓, **remove** them with ✕, and
  **rename** the pull in place.
- A clip that is no longer in the archive is struck through and left out of
  downloads.
- **Download**, written for the computer doing the downloading. First choose
  "This is a Mac", "This is a PC" or "Something else", so the paths match how
  that computer sees the archive.
  - **For Premiere (XML):** a Premiere bin with every clip. Each described shot
    and each line spoken becomes a marker at its frame. The first shot's
    description goes into the clip's Description, and the themes of all its
    shots into its notes.
    Markers need the clip's frame rate, which is known once it has a proxy.
  - **For Final Cut or Resolve (FCPXML):** an event of clips in FCPXML 1.8,
    which Final Cut Pro and DaVinci Resolve both open. Each clip carries the
    same markers, its first shot's description as a note, and its themes as a
    keyword. FCPXML needs each clip's length and frame rate, so clips without a
    proxy yet are left out, and named in a note at the top of the file.
  - **List of paths:** a text file.
  - **The files (zip):** up to 1 GB and 1,000 files, stored without compression.
- **Copy the clips to work on** (0.14, where the Rushes app runs on a Mac): the clips themselves, copied
  beside each other into `Rushes pulls/<the pull's name>/` on a drive that Mac sees, or on its Desktop,
  to edit from a faster drive than the archive. The runner does it (`runner.py`, `pull_copy`): each file
  under a `.part` name, its size compared with the original's, then named. Copies only; the originals are
  read. It can be stopped, and asked again it passes by what is there. The copies are the editor's to delete.
    It is built in the web folder under a hidden name, and deleted once sent.

Everyone who can open Rushes can see and change every pull. They are the team's
lists. No password is needed.

**In the code:** `pull.php` (the page), `db/pulls.php` (create, add, remove,
move, rename), `db/pull-export.php` (the four downloads).

---

A clip inside the archive is kept by its place in it (`pull_items.rel`), so the pull follows the archive wherever a computer sees it; a file on a drive Rushes reads where it is (0.18.18) is kept by its whole path, which starts with a slash (`PULL_PATH` in `pulls.php`; `relOf` in `find.php`). `pulls.php` says which drive it is on and whether this Mac sees it now.

Choosing a pull shows its clips in Search (0.18.16): the page asks `search.php?pull=<slug>`, which keeps only the files in `pull_items` and lists them by `pos`; the Viewer answers the same from the pull kept in its browser (`viewer.js`). **Clips** in the pull's bar shows them again, and typing in the search box goes back to searching.

### The Viewer

Search for the people who have no Rushes: the rest of a team, on any computer that reaches the archive. It is a
page on the archive itself, `Rushes Viewer.html` at its top, opened by a double click. Nothing is installed, nothing
runs, nothing is asked, and it works when the Mac with Rushes is off.

- **All that Search has** (0.18.4): the lists carry every video and picture of the catalogue, the archive's by their
  path inside it and those of any other place (a folder of photos, another server, a drive) by their whole path;
  `info.js` names those places (`places`: root, the key their previews are under, and `near`, the way to one that is
  on the archive's own server). A video there plays from `_rushes/previews/<key>/…`, a picture opens from `near` or
  shows by its still. `tests/test_viewer.sh` asks Rushes and the Viewer the same questions, a drive's files among them.
- **People, by name only** (0.18.3): `files.js` carries who is in each file (`person_files`, the names with `\x1e`
  between), so the Viewer has Search's With and Without filters, a name typed among the words, and "Who is in it".
  No faces and no groups leave the catalogue. Named today, in the Viewer when it is next written (daily).
- **Places, by name only** (0.18.6): `files.js` carries the places each file was shot at (`place_files`), for the
  Place filter, a place typed among the words and "Where it was shot". No coordinates leave the catalogue.
- **It is Search itself.** `db/find.php?viewer=1` is the same page in another dress (as `?premiere=1` is), saved
  whole: its looks and its script inside it. What only Rushes can do is left out (Ingest, Manage, making a proxy,
  copying a path). A change to Search is a change to the Viewer the next time it is written.
- **What answers it.** Nothing is running behind the page, so `db/viewer.js` answers the questions the page asks
  (`search.php`, `pulls.php`) from three lists beside it, in `_rushes/viewer`: `files.js` (every video and picture
  in Search), `moments.js` (what was described in them) and `words.js` (each moment's searchable words, a
  byte a letter, so a word is found in the whole text in one pass). They are scripts because a page opened from a
  folder may load scripts from beside it without asking, and nothing else. Sounds and project files are not
  in them: not footage.
- **It must agree with Rushes.** `tests/test_viewer.sh` asks `search.php` and `viewer.js` the same questions over the
  same catalogue and compares every value. A rule changed in one and not the other fails there.
- **Stills and previews** are read from where Rushes keeps them on the archive (`_rushes/analysis`, `PROXIES`), by
  their place beside the page. So the Viewer must be opened from the archive, not from a copy of the page.
- **Who writes it.** The Rushes app on a Mac (`runner.py` `viewer()`), after the catalogue's daily copy, after an
  update, and when Setup changes. The lists are made on the Mac first and put on the archive whole. The page says
  the date of the catalogue it shows.
- **Pulls and requests.** The Viewer cannot write to the archive, so a pull made there is kept in that browser.
  *Send to an editor…* writes it as a request in an email: plain words, between `===== RUSHES REQUEST =====` and
  `===== END OF REQUEST =====`, each clip by its name and its number in the catalogue. The editors (name and
  address) are set in Setup → The Viewer. In Rushes, *Pulls → Paste a request…* takes the whole email
  (`pulls.php` `action=request`), reads only between the two lines, and makes an ordinary pull. A clip whose
  number and name do not both agree is named as missing.

## Bringing footage in

The helper works through its list in this order: cards, then tidy-ups, then
folder copies, then describing. One thing at a time. Describing has a lane of
its own, but **copying goes first at the disk**: both read and write the same
archive, and a copy competing with the vision model would be slower, and longer
at risk of a drive dropping mid-file. While the helper copies (a card, a
folder, a tidy-up, a delivery), describing starts no folder, and a folder
already being described is held still (its process stopped, the model kept in
memory) and carries on where it was once the copy is done. Its status says
"waiting while copying uses the disk". On a Mac, **Find duplicates** and
**Delete All**, which read every byte of many files, wait the same way, and say
so in the job's log (`make_way()` in `runner.py`).

### A camera card: Ingest

1. **Plug the card into the helper's computer.** Rushes shows it in Ingest
   within a minute or less: the helper looks every 20 s, reports every 20 s, and
   the page asks every 5 s. The first time, the helper counts the card's files.
   A card is a drive with a camera's folder at the top: `DCIM`, `PRIVATE`,
   `CLIPS`, `XDROOT`, `AVCHD`, `CONTENTS` or `M4ROOT`. Other drives are copied
   through Copying instead.
2. **Choose the department** (or client, or project) and, for each day on the
   card, what was shot. A card's days come from its files' modification times.
   Rushes builds the destination; nobody types a path:

   `<shelf>/<department folder>/<YYYY>/<YYYYMMDD> <what it was>`

   A card holding several days becomes one folder per day. "What it was" loses
   characters a folder name cannot hold and is cut to 80 characters.
3. **Check the date.** A date before 2005, in the future, or on 1 January (a
   clock never set) must be corrected before starting. For a shoot more than a
   year old, a date field is offered.
4. **Press Start ingest.** Then follow it in "Moving now". When it has
   landed, "Find it" opens Search on it. **Queue another source** starts over.
5. **Safe to format?** When every folder a card went into has landed, Ingest
   says so for the card, plainly: **safe to format** (every file is on the
   archive, read back from its disk and checked against the card) or **do not
   format it yet** (how many files could not be copied; they are in the record,
   and queueing the card again tries them). It never says safe while anything is
   still copying or any file failed.

If no departments have been set up yet, or the folder they live in has not
been chosen, Ingest says so and points to Setup → Archive structure. Anyone who can open Rushes can ingest a card, without a password.
A new department can be added here too, if Setup → Archive structure allows it.

`queue.php` checks the request again: it accepts only a card the helper really
reports, a real date, and not one before 2005 or in the future (the 1 January
warning is the page's only). The helper checks a third time: it refuses a card it cannot see itself,
and records "refused".

**In the code:** `ingest.php` (the page), `queue.php` (the `ingest_src`
branch), and in `ingest.py`, `watch()`, `main()` (with `--into` and `--day`)
and `card_size()`.

### Upload from a phone

Photos and video from a phone (or any computer), without a card: **Upload**
(the phone menu, or **Upload files instead** on Ingest). Open like Ingest, to
anyone who can reach Rushes; on the office network, or from elsewhere through a
VPN (INSTALL.md).

- **Two things to say, as for a card in Ingest:** the department and what
  the shoot was. Who is the name that phone's browser was given (Activity →
  Who; "Uploading as Ana · not you?"), never an account; the day comes from the
  files, shown in words ("Shot on Tue, Oct 6, 2026"), with **change** for a day
  that is wrong. Rushes works out the folder, as for a card:
  `<shelf>/<department>/<year>/<date> <what it was>`.
- **On the phone's Home Screen** (Safari → Share → Add to Home Screen), Upload
  opens like an app. Away from the office it needs the VPN, like all of Rushes.
- **Nothing is changed or made smaller.** The files go up exactly as the
  browser hands them over, 4K and ProRes included. The page says to choose
  them from **Files**: from the Photo Library an iPhone may convert or shrink a
  file before it leaves the phone, which a web page cannot prevent. A video the
  iPhone re-encoded (its name starts with `trim.`) is pointed out in yellow.
- **Checked piece by piece.** Each file goes up in pieces of 4 MB, each with
  its SHA-256 taken on the phone (`db/upload.php`), and is kept only if it
  arrives the same; a dropped connection carries on from what arrived. Whole
  files wait in Rushes' inbox (`inbox/phone/<batch>`, never handed out), with
  their own fingerprint and the time they were shot.
- **Into the archive like a card.** The helper fetches each file, checks it
  again against that fingerprint, gives it back the time it was shot, and puts
  it in with the card copy: the same check, origin record (“a phone, uploaded by
  Maria”) and copy proof. Only when every file is in its place does the inbox
  copy go; otherwise it stays, and Activity says why. Paused is paused: it waits.
- **The receipt:** who, the shoot, how many files and how big, where they are,
  when, and whether they are in the archive yet, with **Send to myself** (the
  phone's own share sheet: Mail, Messages, Notes) and **Open in Search**. The
  link opens Rushes, so it works where Rushes does.
- **If Safari restarts the page** (an iPhone short of memory does this, often
  while it prepares a big video from Photos), the form comes back filled in and
  says the upload was cut off. A page cannot keep the files chosen: choosing
  the same ones again carries on from what arrived.

### Copying: a whole server in, or the archive out (the backup)

**Manage → Copying** starts with **From → To**, chosen from lists, never typed:

- **A source → the archive:** a whole server or drive brought in, folder by
  folder, once (below).
- **The archive → another drive:** the backup, every night or only when asked
  ([The backup](#the-backup)).
- Anything else (a drive straight onto another drive) is not something Copying
  does: bring it in, and back the archive up. With drives kept where they are
  (Setup 01), nothing is brought in, so only the backup is offered.

With nothing chosen, the page says what it is for. Cards and new shoots come
in through Ingest, not here.

#### Folders of a drive kept where it is: Bring in (0.18.5)

**Bring in** is one page (0.18.25; three boxes from 0.18.7 to 0.18.24). Where Setup says drives are left on
their own it is the line **Bring in** under Across all drives, and each drive's own line; where drives are copied
in whole that line stays **Copying** (From → To, above) and Bring in is a kept drive's own line.

- **From** lists every drive, server and folder of photos Rushes sees, whatever Setup says of it (`state.php`
  `drives_in`, `drives_other`); a card is listed greyed, pointing to Ingest. Before 0.18.25, where drives are left
  on their own, From → To offered only the archive, and **Bring in…** on a drive Rushes only saw opened a page
  that could not show it.
- A drive that is not in Search yet cannot show its folders (they are read from Search, not from the drive): the
  page says so and offers **Add to Search** (`backup.php action=source how=in_place`: kept where it is, nothing
  copied or moved); its folders appear once Rushes has read it.
- Under From, one level of the drive from the catalogue (`db/tidy.php ?bring=<folder>`), a row a folder: a tick,
  its name, files and size, **Open** (to bring only some of what is in it), and where it will go: the department
  Rushes proposes (`bring_dept()`; "choose…" when its name says none) and the year (the year in its name, or the
  latest its files were worked on: project files first, read from the drive; 0.18.8, before it was the earliest,
  which a camera with no clock set sent years back). Both can be changed, and choosing either ticks the row.
  Each row has its own department, so folders for several departments go in one Copy.
- Amber only where a ticked row still needs a department or a year; the status line counts the ticked folders,
  their size and the room the archive has, and Copy stays grey until nothing is missing.
- Folders asked for before are folded into one green line, so nothing is brought in twice by mistake.
- Ticks are kept while folders are opened; choosing another drive under From starts again.

A folder keeps its own name in the archive. **Copy** (`POST bring=1 picks=…`)
checks each again (a folder of a drive in Rushes, a department of the plan, a year, a name fit for a folder) and
asks the helper with the line a card's Ingest uses: `ingest <folder> <archive>/<department>/<year>/<name>`
(`ingest.py --source --into`: the careful copy, layout kept, a file already there and the same passed by, a
different one left untouched). `bring.tsv` keeps what was asked and by whom; `ingest-history.tsv` says what became
of it. A place the helper has filled before is refused (its record of what is done is by where a copy went).

While a folder waits its turn, its year can be changed (`POST bring_fix=<src> year=`) or it can be taken off the list
(`POST bring_drop=<src>`): the queue's line and `bring.tsv` are rewritten under the queue's lock; never the folder
the helper is on now (`ingest-status.tsv` source), nor one copied or stopped part-way.

The page shows it in three parts (0.18.9): a card over everything (what is copied now, percent of all that was
asked by the sizes the catalogue has, and about how long is left), **Waiting** (each folder's year in a box in its
place in the path; × takes it off) and **Copied** (folded; Remove from the drive is inside). The helper says how
far it is in a folder (`state.php` copy `done_bytes`, per file landed) but no speed for this copy, so the page
measures one: bytes copied between the oldest look of the last 15 minutes and now (`brRate()`, kept in the
browser's localStorage so a reload does not start again).

**Remove from the drive** is offered when the helper says copied (`POST bring_out=<folder>` adds a line to
`bring-out.tsv`: several can be asked one after another, the runner takes the list whole (`bring-out.doing`) and
reads only the drives again after it, not the archive; the row says "removing from <the drive>…" meanwhile; 0.18.11;
the runner's `bring-out` job, `runner.py bring_out()`): a file goes into the drive's Recently Removed
(`_brought-in`) only when its copy is in the archive with the same size and time; the rest stay and are counted.
`bring-moves.tsv` records each, and **Put back** (`bring-back`) returns them. `tests/test_bring.sh`, and
`test_mac_runner.py` for the runner.

#### Folders from an old server

For bringing over a whole server, folder by folder:

1. Choose it under **From**: every drive and network share the helper sees is
   there (with how much is on it), and the ones copied from before, even
   unplugged. A card is shown greyed out: cards come in through Ingest.
2. The archive under To, and press **Continue**. A drive not copied
   from before becomes a source by itself (`db/backup.php`, `action=source`:
   only one the helper reported, never a card or the archive), as Setup → 03
   Where footage comes from would make it; that is where it is renamed or
   removed later. The helper lists its folders ("sections"), shown beside what
   is already in the archive. Listing adds to the list, it never takes anything
   off it.
3. Tick folders, then press **Copy** (it says how many and how big: "Copy 12
   folders · 3.4 TB") and confirm. Beside it, the archive's free space; when
   what is ticked is more than that, it says so in red before anything starts
   (it may need less: what the archive already has is not copied again).
   - **Tick all** ticks them all.
   - Unticking folders that were waiting turns the button into **Clear the
     list**: those come off the transfer.
   - Ticking a folder that was skipped un-skips it.
   - Folders over 1 TB can be **split** into their subfolders.
4. Overview shows the transfer: a percentage, bytes copied and already there,
   folders done, and the folder being copied now. Progress is saved, so it
   survives restarts on both sides.

A folder lands at `ARCHIVE/<source name>/<its path on the server>`, keeping the
server's layout exactly.

#### The backup

The archive, copied into a folder on another drive (`<drive>/Rushes backup` by
default), keeping its layout. Set under Copying: the drive (only one the helper
reports, never the archive's own), the folder's name, and **Every night** or
**Only when I press Back up now**.

- **When:** from 10 pm to 7 am, once a night, after anything else the helper has
  to copy (a card someone is standing there with comes first). **Back up now**
  asks for one run at once, besides. A run is named for its night (or its
  press), so it is done once; one that stops part-way carries on the next time.
- **How:** the same careful copy as everything else ([How a file is
  copied](#how-a-file-is-copied)), with `--backup` (`ingest.py`): written under
  a temporary name, read back from the backup drive and compared, and only then
  given its name.
- **Only adds.** A file already there with the same name is read in full, both
  copies (remembered fingerprints: a second night reads only what changed), and
  counts as backed up only if every byte matches. A *different* file with that
  name is never replaced: it is reported as could not be copied, and stays as
  it was. **Nothing on the backup drive is ever deleted**, even what has gone
  from the archive: a backup that followed deletions would lose a file twice.
- **Left out:** Recently Removed; Rushes' own records (`_rushes`: they change
  every day, and a backup never replaces a file, so they would be reported
  every night); and what the copy always leaves out (names starting with a dot,
  the system's own folders).
- **The drive must be mounted,** not only a folder of that name: a Mac can
  leave an empty folder where a drive was, and that folder is on the system
  disk. A run that stops (drive full, unplugged, refused) is tried again five
  minutes later, never at once; one where the archive shows no files is not
  counted as a backup.
- **Refused:** a folder on the same disk as the archive (that is not a second
  copy), one inside the archive, or a backup drive the archive is inside. Said in
  the record, nothing copied.
- **Kept apart:** not in Search, and its record of every file goes to
  `_rushes/backup/`, not with the records of where footage came from (Relink and
  Reorganize read those).
- **Seen:** each run in the helper's history (backed up, stopped part-way, waited
  because the drive was not plugged in); on Copying, the last good run and the
  last few; on Overview, a **Backed up** tile, red when a nightly backup has not
  succeeded for two days; and a line in What runs by itself.

#### A drive onto another

The same copy, from any drive or share the helper sees onto another: an
editor's drive cloned, an old drive given a second copy before it fails, a
server copied to a NAS. From that drive, To the other, a folder there
(`<drive> copy` by default), and **Once, now** or **Every night**. One job per
pair of drives (`copies` in settings), each with its own box on Copying: the
last good run, the last runs, **Copy again now** and **Take off the list**
(which deletes nothing anywhere).

Everything above holds: only adds, never replaces or deletes, read back and
compared, refused onto the same disk, inside the source, or into the archive.
Not in Search: it is not the archive. Its runs are named `…~<id>`, so two jobs on
the same night are never taken for one. A drive that is not plugged in makes
that job wait, and never holds up the rest. Before it starts, Copying says when
what is on From is more than what is free on To.

**In the code:** `db/backup.php` (the choice, `backup_due()`, `backup_line()`
added to the helper's queue by `db/helper.php`), `ingest.py` (`--backup`,
`backup_refused()`, the `backup` line in `watch()`), `db/admin.php` (`drawCopy`).

**In the code (bringing in):** `db/admin.php` (`drawMove`, `drawTransfer`), `queue.php` (the
folder branch), `db/transfers.php` (the saved transfer), `db/transfer.php` (the
helper reports progress), and in `ingest.py`, `watch()`, `sections()`
(`--sections`) and `source_root()`. `transfer_state.py` keeps progress on the
helper's computer.

### Matching earlier copies (trace)

An archive often holds copies made before Rushes existed. If `ARCHIVE` has any
top folder that is not named after a source, the helper assumes it might. So
the first time it copies from a source, it first matches what is there:

1. **It lists the originals** on the source, folder by folder. That list is
   kept for 7 days, so a stop part-way costs only the folder it was in.
2. **It reads each file already in the archive** and looks for an original of the
   same size whose first and last megabyte match.

Each match is written to a record ("copied before the record existed; matched
by size and both ends"). That record only says where to look: before a file
counts as already here because of it, every byte is compared (below). Nothing is moved. A Pause
stops it, and it carries on later. Once a source's match has finished, it is not
run again. The page shows "step 1 of 2" or "step 2 of 2" and how much is left.

**In the code:** `ingest.py`: `needs_trace()`, `trace()`, `trace_paused()`.

---

## How a file is copied

This is the core of Rushes. Cards and folders are copied the same way, except
where this section says otherwise.

**What is not copied:**

- names starting with a dot;
- `Thumbs.db` and `desktop.ini`;
- recycle-bin and system folders (`@Recycle`, `$RECYCLE.BIN`,
  `System Volume Information`).

**Before copying:**

- **Are the source and the archive both there?** If either has gone, the folder
  is marked "blocked" and nothing is marked done.
- **A source that suddenly looks empty is not believed** (folders only). If a
  folder that held files now shows none, the copy stops, rather than marking it
  done.
- **Is it already in the archive?** This check is for folders only. A card is
  copied whole into its new folder.
  1. First the records: a file Rushes copied before, still there at the same
     size **and the same in every byte**, is not copied again.
  2. Then the archive's file list, by size. The helper downloads it from Rushes
     and keeps a copy, fetched again when it is more than 7 days old (or with
     `--refresh-manifest`). If Rushes cannot be reached, the old copy is used
     and it says so. What the helper copied since comes from its own records,
     and is forgotten there once a new list has it. A file whose size appears
     nowhere is new, and nothing needs to be read.
  3. When the sizes match, Rushes reads the first and last megabyte of both
     files: that only finds which files to look at. When those match too, it
     reads **every byte** of both, and only then is the file "already here".
     Two clips can share their size and both ends and differ in the middle; the
     ends alone would leave footage out of the archive. This costs what reading
     the file to copy it would; the writing is what is saved. Fingerprints are
     remembered with each file's size, the time it last changed to the
     nanosecond and its own number on the drive, so a second look reads only
     what changed. (`--paranoid` is no longer needed: this is what always happens.)
  4. When the copy starts, each "already here" is checked again, the same way:
     the archive copy may have changed since the look.
- **Is there room?** Before starting a folder or a card, and again before each
  file, the helper checks free space against a floor (5 TB by default; on a
  Mac, a share of the drive). An external helper asks Rushes for the free space,
  because a Mac misreads very large network volumes (once a minute while
  copying, taking off what it copied meanwhile). If there is not enough, it
  stops, and looks again every 5 minutes.

**Copying one file:**

1. It is written under a temporary name of its own (`….<random>.part`), in 8 MB
   pieces, while its fingerprint is taken. That file is new: one already there
   with a similar name is never opened, nor written through a shortcut. The fingerprint is XXH3-128, or BLAKE2 on a computer
   without the `xxhash` library.
2. It is flushed to disk (fsync), and the date and permissions are copied.
3. If the original changed while it was being read (size or modification time),
   the copy is thrown away.
4. **It is read back from the archive and compared with the original's
   fingerprint.** On a Mac this read skips the computer's cache, so it really
   comes from the disk. Only if they match does the file get its real name,
   and only if nothing has that name by then: a file put there meanwhile (by
   Finder, an editor, another copy) is never replaced. The operating system's
   own "rename, but never over a file" is used (macOS `renamex_np`, Linux
   `renameat2`); on a drive without it, a hard link; on one without either, a
   look just before. The folder is then flushed too, so the name survives a
   power cut as well as the bytes.
5. **Every copy lands in the archive, where it really leads:** a folder in the
   archive that is a shortcut (symlink) to somewhere else does not count as
   inside, and nothing is copied through it. Tidy-ups move only where the path
   really leads into the shelf.
6. A file already there, with the same name, size and content, counts as
   "already here". Its content is **read in full**, both copies, before it
   counts: it may not be Rushes' own copy, and one dragged over in Finder can
   match at both ends and be broken in the middle. A *different* file with the
   same name is never overwritten: it is reported as a problem and left alone.
7. Names are matched whichever way their accents are written (NFC or NFD).

**After each file,** it is added to the search catalogue within seconds and to
the transfer's progress. The list of files still to add survives restarts, and
is retried every 10 seconds, up to every 5 minutes.

**If something goes wrong:**

- **A file that fails** is tried once more at the end of its folder. If it fails
  again, it is recorded as "could not be copied", and the rest of the folder
  carries on.
- **If the source or the archive disconnects,** or someone presses Pause or Skip,
  the folder stops part-way. It resumes later: files already in place match and
  are not copied again, and a cut-off file was only a `.part` and is redone.
  (The `.part` file is that copy's own; it is the only file a failed copy removes.)
- **A full archive** stops the folder at once.
- **A read or write that stops getting data.** A file can hang in the middle on
  a dying disk, and nothing can cut that short. So the helper watches: after 2
  minutes with no data, the pages say which file and for how long; after 10, it
  stops by itself, as after three stalls (see [What runs by
  itself](#what-runs-by-itself)). Restarting the helper's computer, or
  reconnecting the drive, frees the stuck file.
- **A network share that drops** is reconnected by the helper (on a Mac).
  - It first checks that the file server answers on its file-sharing port (445).
    Only then does it ask macOS to mount the share again, using the password
    saved in the keychain.
  - It tries every 2 minutes, and after 4 tries every 15.
  - After 5 tries it says to connect the share in Finder, and to tick
    "Remember this password".
  - This can be turned off in Manage and in Rushes Helper.

**What every copy leaves behind:**

- **An origin record** in `_rushes/origin/`, one line per file (copied, already
  here, failed), with where it came from and its size. It is never edited.
  Rushes reads these records to know what it has done, even after files move.
- **An ASC MHL generation** in the `ascmhl/` folder of the copied folder. This is
  the film industry's standard copy proof, which Hedge, Silverstack or the ASC's
  own tool can check. A stopped copy writes one too, for what landed. It is
  written only when the fingerprint is XXH3 (the `xxhash` library is present).
- **`Where this came from.txt`** in the copied folder.
- A line in `ingest-history.tsv`, which the helper sends to Rushes whole.

**Undo from the command line:** `ingest.py --undo` moves the files the helper's
*last* run copied into `ARCHIVE` to `ARCHIVE/_rollback/`. Files it copied
elsewhere, such as a card's, are left where they are. It is not in the pages.

**In the code:** `ingest.py`:

- deciding: `main()`, `walk()`, `load_manifest()`, `load_origins()`,
  `already_here()`, `digest()`;
- copying: `bring()` (inside `main()`), `read_back()`;
- recording: `mhl_copied()`, `mhl_write()`, `Origin`, `leave_a_note()`,
  `history()`, `send_file()`;
- space and drives: `free_bytes()`, `Dropped`, `reachable()`, `reconnect()`;
- a file that stops getting data: `fed()`, `watch_feeding()`;
- undo: `undo()`.

`transfer_state.py` keeps the list of files still to add to search. On the
server, `db/landed.php` takes the new files into search.

---

## Checking copies later

When the helper has nothing to copy, it checks, a few minutes at a time. It
never repairs or moves footage. All it writes are its own records: copy proofs,
"check" records, history lines, and the counts it sends to Rushes. Checking needs the `xxhash`
library, and does nothing without it. Manage and Rushes Helper each have a
**Pause checking** switch.

1. **Older copies.** Copies made before read-back existed, which no copy proof
   covers yet, are read again beside their originals.
   - Those that match get an ASC MHL record.
   - Those that differ are written in a "check" record and shown in Activity.
   - Originals that cannot be reached now are tried when the list is next
     rebuilt, at most once a week.
2. **How many copies exist, weekly.** For every file, it asks whether the original
   it came from is still there at the same size. It compares names and sizes
   only, and skips sources that are not connected. Overview then shows how
   much is kept twice, warns when files exist only in the archive, and each file
   shows its copies.
3. **The whole archive, every 90 days per folder.** Every file with a copy proof
   is read again and compared with its fingerprint, the way backup tools do.
   Damaged, unreadable or missing files go into a "check" record. When nothing
   is due, the helper does not look again for six hours.

The helper decides whether anything is due from its own notes, without looking
at the archive.

**In the code:** `ingest.py`: `check_due()`, `check_some()`, `_older_todo()`.
On the server, `db/copies.php` (the counts), `db/state.php` (the card) and
`db/admin.php` (`drawTiles`, the "kept twice" tile).

---

## Making footage findable

### The catalogue

The runner keeps a list of every file in the archive with its size
(`manifest.tsv`), and Rushes turns that list into the search catalogue.

A new list is refused if it is empty, or, once the catalogue holds more than
1,000 files, if it is less than half the size of the last. The old catalogue
then stays. (`manifest.tsv` itself is already replaced by then; [known
problem](ROADMAP.md#known-problems).)

Files the helper copies are added at once, without waiting for the next list.
The helper's reports are checked first: a path must be inside the archive, on
disk, at exactly the size it says.

The full list is rebuilt:

- when you ask: Manage → Setup → Jobs and tools → **Rebuild the file list**;
- by itself, after the runner's jobs that move files: moving duplicates or
  caches aside or back, and the old layout's undo. A tidy-up is done by the
  helper, which tells search about each move as it goes.

**Rebuild search** turns the current list into the catalogue again, even if
search already has it.

**In the code:** `runner.sh` (`build_manifest`, `build_index`, `refresh_state`),
`db/sync.php` (`sync_search()`), `db/import.php`, `db/landed.php`.

### Proxies

A proxy is a small H.264 copy of a video, with AAC sound. It is used for
describing and, later, for playing in search. Proxies are made on the archive
machine, for `mxf`, `mov`, `mp4`, `avi`, `mts`, `m4v`, `braw` and `r3d` files.
They are saved in `PROXIES/` with the same paths as the originals, and owned by
the same user as their original. A drive kept where it is has its own on the archive too, under
`_rushes/previews/<its ID>/` (Drives → Previews of a drive kept where it is); `config.php preview_of()`
says where any original's proxy is.

- **Settings** (Manage → Describe → Proxy settings): 720p or 1080p, at 4 or 6
  Mbit/s on the video chip, or made in software (higher quality, slower).
  Nothing below 4 Mbit/s is offered. The default is 720p at 4 Mbit/s.
- **Test before choosing.** "Test proxy settings…" lets you pick a clip. Rushes
  makes a 20-second sample with each setting and shows stills side by side.
  - The samples stay in `_rushes/proxy-test` on the archive, and the stills in
    the web folder, until the next test.
  - The test runs in an ffmpeg container, which can see the archive. Docker
    downloads the container the first time.
- **The video chip.** Rushes uses it through the ffmpeg container, when that is
  already on the machine. Otherwise it uses the NAS's own ffmpeg, which works
  in software only.
  - Kinds of file the chip cannot read are learnt, and go straight to the
    processor next time.
  - Proxies are made at low priority, and written under a temporary name first.
  - Files changed in the last two hours are left for later (they may still be
    arriving). For a folder on the prepare list, they are made by themselves when
    the goal asks for the folder again (below); otherwise, the next time proxies
    are made. A date in the future (a camera's clock set wrong) is not "still
    arriving" (0.18.26: such a file was left for later on every run, for ever).
  - What is not footage gets no proxy and no description: editing caches (the
    rule of the *cache* label), the packages of a code project, and files of a
    few bytes.
  - A file that is itself broken (an export never finished, a copy cut off) is
    tried once, stays listed under "could not", and is tried again only when it
    changes.
  - A proxy is never bigger than its original.
  - If the archive goes away while proxies are made (a share that dropped), the
    run waits up to 15 minutes for it and carries on. If it stays away, the run
    stops and says why; nothing is counted as failed, and the folder is not
    called done. Try again carries on from there.
  - Before starting, Rushes checks there is room for 5% of the originals plus
    2 GB.
  - A build stops at once on "Permission denied" or "No space left".
- **Stop proxies** stops at once. The proxy being made is thrown away, and
  finished ones are kept.
- **Remake proxies** deletes that folder's proxies and makes them again. It is
  refused while proxies are being made, or while the folder is being described.
- **Test the video chip** (Jobs and tools) measures what the chip can do, with
  test encodes and one real clip from the archive.
  - It writes a report (`gpu-test.txt`) to the web folder and to `_rushes`.
  - It makes no video files.
  - It asks Docker for the latest public ffmpeg container each time it runs.

When a proxy is made, the original's details are read and kept: resolution,
frame rate, codec, length, the camera's clock, timecode, reel, and make and
model.

**In the code:**

- `proxy.sh` (planning and making);
- `runner.sh`:
  - the `proxy-test`, `proxy-plan`, `proxy-build`, `proxy-remake`,
    `proxy-stop` and `gpu-test` jobs;
  - the automatic start;
- `db/analyze.php` (the buttons);
- `db/prepare.php`: `media_import()`, `media_probe()`, `prepare_advance()`.

### Rescue

Broken copies in the archive, found, and good ones brought back (`rescue.php`, `db/rescue.php`,
`runner.py rescue_scan / rescue_apply`, `tests/test_rescue.sh`, `test_mac_runner.py Rescue`).

**Look for broken files** (a job for the runner; the top bar says how far): every clip (`mxf mov mp4 avi mts
m2ts m4v braw r3d`) and XML sidecar in the archive, read on the drive, the first 16 bytes only (`runner.py
broken()`). Broken: empty; not starting the way its kind must (an MP4 or MOV with
`ftyp`, `moov`, `mdat`…; an MXF with its key `06 0E 2B 34`; an AVI with `RIFF`; an MTS with `0x47`; an XML
with `<`), as a damaged disk or a broken copy leaves them; or small (under 64 KB) when it does not start right,
is under 4 KB, or is of a kind whose start is not checked. A small file that starts right is a real one (a
49 KB sound effect). An `.mts` that is plain text is a TypeScript module, not a clip; `node_modules` folders
(an app's code) are not looked in. Rushes' own folders and Recently Removed are not looked at. For each
broken file:
- **where it came from**, from the copy records (`_rushes/origin`, followed through every move);
- **a good copy**: its source first, then a file of the same name elsewhere in Search (the archive or a
  drive kept where it is), the one in the most similar folders; only one that is there now and not broken
  itself; or "none anywhere Rushes can see". It is **sure** only with more than the name, because cameras
  number clips the same on every card: where the file was copied from; or the only one (or all one size) in a
  folder of the same name (a card's own folders, `CLIP`, `PRIVATE`, `CAM 2`, are passed over: they are on every
  card; `same_folders`); or, for a clip only, a name no camera gives (`camera_name`: no counter of three digits,
  or words with spaces) with every copy the same size. A sidecar is never sure by name and size: they are all
  nearly one size. Any other is shown as **same name only**, with a warning, and never ticked for you.

Nothing is changed by looking (`rescue-found.tsv`).

**A server over SSH** (Rescue → Also look on a server over SSH; `settings.ssh_sources`: name, host, folder),
for a NAS Finder cannot open but SSH can. Only with this Mac's own SSH login (`ssh -o BatchMode=yes`: a key it
already has; never a password, which Rushes neither asks for nor keeps). `runner.py ssh_list`: one
`find … -exec ls -ln` over SSH, names and sizes only, the NAS's own folders left out, into `web/ssh/<key>.tsv`.
Its files are candidates in the scan like any (`ssh:<name>:<path>`), their first 16 bytes read over SSH in one
connection (`ssh_heads`, with only `dd`, `wc` and `printf` there: a NAS's cut-down commands, BusyBox, may not
take the options a Mac's `od` does). How many were read is kept (`rescue-ssh.json`) and said on the page and in
Activity when it is not all of them: a server that could not be read is never a silent "no copy there". Rescuing from it: `cat` over SSH into the temporary file, and the swap only when the
`md5sum` taken on the server equals the one taken here. Nothing on the server is written, moved or deleted.
The address and folder are checked so neither ssh nor a shell can read them as anything else (`ssh_ok`).

**The page** shows three groups, one open at a time: **Ready to rescue** (sure), **Check first** (same name
only; no Tick all there) and **No copy found**. Each is a tree of folders, as in Reorganize: a chain of folders
that each hold only one folder is one line, and a folder's box ticks everything under it. **Remove…** on a
folder (or a right click) offers each folder on its line, and moves the whole folder, broken files or not,
to Recently Removed; in No copy found, **Remove** moves the ticked files. Both are Tidy up's own Remove
(`db/browse.php op=remove`: Undo there, or the Undo the page offers, brings it back; space comes back only with
Delete All). What was removed leaves the list at once (`db/rescue.php` drops rows whose file is not there).

**While it rescues**, each picked file says its state on its own row (`rescue-pick.tsv` asked, `rescue-at.txt`
the one now, `rescue-done.tsv` and `rescue-failed.tsv` with why), a strip above says asked / how far / how it
ended (`rescue-run.json`), and **Stop** (on the strip, and in the top bar on every page: `db/stop.php` writes
`job-stop.txt` with the job's name; `runner.py stop_asked` honours it only for that job, between two files;
`STOPPABLE` in config.php lists the jobs that can) leaves the rest as they were.

**Rescue** the ticked ones (only those the scan found, with the good copy it found; never a path sent by the
page): the good copy is copied in beside the broken one under a temporary name and read back byte for byte;
the broken one goes to Recently Removed (`removed-moves.tsv`, so Delete All may take it); the good one takes
its name, never over another file. Written down in `_rushes/origin` (`<time> archive rescued.tsv`, a
"copied" line, so the file's origin is its good source); Search takes its new size.

### The goal: a list that finishes what it started (0.18.26)

Until 0.18.26 the Describe list was a to-do list: a folder was done when its one run ended, whatever the run left
behind. Two departments closed that way with thousands of videos unmade (a share that dropped mid-run, before
0.13.58 learned to wait for it), footage filed into a department afterwards was never looked at again, and the
page said "now" beside them for two months. Now each folder on the list has a goal, and Rushes closes the gap:

- **The goal:** every video in the folder plays (its preview, or as it is), and what is in it is described.
- **Once a minute** (`prepare.php` `prepare_advance()` → `prepare_goal_fill()`), each folder whose run and
  description are finished is measured again from what is on the disk (`prepare_plan()`): videos with no preview,
  or more files than when it was last asked for. With a gap it is asked for again, exactly as **Try again** does:
  previews for what lacks one, then describing, which walks past what is described.
- **With patience** (`prepare_goal_of()`, `GOAL_WAITS`): after a run that made some, ten minutes later; after one
  that made nothing new, an hour later, then a day, then a week. After that the folder is **left**: its row says
  **needs you** in amber, with how many videos have no preview, and the reasons are under the folder. Try again,
  or new footage in the folder, starts it afresh. `prepare-goal.json` keeps, for each folder, when it was last
  asked by the goal, how many runs in a row made nothing, and what was missing then.
- **Never** a folder on its way through the list, stopped by someone, away or unplugged, or not yet read on the
  disk: the goal concludes nothing from those. A folder of photos has its own nightly look.
- **The archive's switch is on until someone turns it off** (`prepare_auto()`): every department on the shelf
  goes on the list by itself, so one nobody added is not forgotten. A drive kept where it is stays off until its
  switch is turned on. Footage waiting to be filed is still passed by, and named on Overview instead.
- **What the page says** (`admin.php`): "now" only while previews are being made or footage described; "next"
  for the first in line; "waits" for a folder whose next try has a date (said in its notes); "needs you" for one
  that was left. The top bar says "Waiting to describe", not "Describing", when nothing is being described.
- **The side menu** marks Describe with the distance to the goal (`state.php` `goal`): a tick at it, a percentage
  on the way, an amber number for folders that were left.
- **Not finished**, on top of Overview: what was started and left part-way, each with the button that carries it
  on: a server brought in and not filed yet (by name, with how many files wait), folders the list left, a late
  backup. Amber, so it is not mistaken for what is fine.

Tests: `tests/test_server.php` (“the goal: …”), `tests/test_one_menu.js`, `tests/test_agree.py` `TheGoal`.

### Describing footage

The helper describes footage with two models that run on its own computer:

- **a vision model** (default Qwen3-VL 8B, 4-bit, through MLX on Apple chips),
  for the picture;
- **Whisper** (default large-v3-turbo), for speech: **parked, off by default** (`settings.analysis.speech` turns it
  on). What is said is meant to become its own kind of search, apart from what is seen.

It describes videos, photos and audio, including HEIC, DNG, MP3 and M4A. It
skips `_rushes`, `_duplicates`, the recycle bin, NAS thumbnail folders and
`_media-cache`. A photo gets one look. An audio file gets only speech. For a
video, the cuts and the sound come from its proxy when there is one.

**What happens to a video:**

1. It is cut into shots (PySceneDetect). Shots shorter than a second are joined
   to their neighbour.
2. For each shot, two stills are taken at 768 px from the **original**. If the
   original cannot be read, the proxy is used instead.
   - Stills are never taken from the first second of a shot (the first two
     seconds of a recording, while the camera settles), or its last half second.
   - A very short shot gets one still from its middle.
3. The model gets both stills together and is asked for:
   - one factual sentence;
   - the text on screen, copied exactly, one entry per line;
   - the shot size (extreme wide to extreme close-up);
   - how many people (none, one, two, few, crowd) and their broad ages;
   - indoor or outdoor;
   - the light;
   - the mood;
   - up to three themes, only from the list Rushes gives (from `rules.json`,
     or a list in `analyze.py` if Rushes cannot be reached);
   - a few tags.

   It is told to be literal, and not to guess who people are or where this is
   unless it is written in the picture.
4. An answer that is not valid JSON is repaired if possible, or asked for once
   more. If it still fails, the shot is counted as "could not be read" and the
   raw answer is kept.
5. (Only with speech on.) Speech is transcribed in whatever language was spoken. Stretches Whisper
   itself rates as probably not speech are dropped. If transcription fails, the
   file is kept without speech and marked, and the next time the folder is
   described only its speech is tried again. Choosing a different speech model
   transcribes again, the same way, every file that had speech.
6. Morning, afternoon, evening or night come from the camera's clock, not from
   the model (midnight to 5 am is night).
7. A shot longer than 8 seconds is also looked at about every 5 seconds: each moment is its own
   entry, with its start and end, `take` (the shot it is part of), `moment` and `of`, one still
   each (`moments()` in analyze.py). Description version 3. **A moment that shows the same picture as
   the last one described** (a locked-off camera on an empty street; under 15% of a small grey copy of
   the still changed, `same_picture()`) is not described again: the moment before it just lasts longer
   ("1:55 → 2:15"), so Search does not list one picture twelve times, and the AI's time goes to the
   moments where something happens. Measured on a street corner: an empty street or a car far off
   changed 3–9% of the frame, people walking in 29–81%. The description says how many were joined
   (`moments_unchanged`). Descriptions made before 0.13.43 keep their repeated moments.
9. **Still images are not described** (0.13.45; except in a folder of photos added to Rushes, 0.17.0): photos, graphics and the frames of renders (thousands
   of JPG and PNG files, often black or a lens flare) took hours of the AI for nothing worth finding.
   Image sequences described once as one clip by 0.13.44 keep their single entry, and the frames they
   stand for stay out of Search (`analysis_hide_frames()`). Descriptions of still images made before
   stay searchable.
8. **Composition** (version 4). Each shot's still is asked a second, separate question
   (`COMPOSE`): where the main subject is (a box), the eyes, which way the subject faces, the horizon,
   and up to three strong straight lines. Nothing is judged by the model (silhouette, symmetry,
   leading lines, a low angle…): in two runs on 20 stills it said them on most frames, differently each
   time; descriptions of 0.13.35–0.13.36 keep them in their file, unused. The model only marks where things
   are; the tags are worked out in code (`lens()`), by the same rules as the Composition Lens page:
   the marks against the guides (thirds, phi grid, centre, diagonals, the 45° method, golden
   triangles, dynamic symmetry), within 5% of the frame's short side. A subject's centre counts left
   to right only; eyes against the points first; horizon and lines against guides of the same angle.
   Golden counts only when closer than the thirds. Horizon: level within 2°; no Dutch angle (the model drew tilted lines on level
   frames; it comes back measured from the pixels). Rule of space or short-sided from the way the subject faces and the room on
   each side, when the two differ by more than 5% of the width (a centred subject gets neither); negative space when
   the subject is under a tenth of the frame and the rest is at least 75% plain (no edges); fill the
   frame above 60%. Kept per shot as `composition`: `marks`, `tags` and `lit` (which mark
   fell on which guide, and how far), so every tag can be checked. Searchable in words ("rule of
   thirds", "level horizon"), shown in a shot's Details, and in Export descriptions. A second question
   per shot: describing takes longer. The separate question leaves the description's question
   unchanged, so nothing is described again by itself.
10. **Piles** (description version 5, 0.13.48). A video is looked at every 5 seconds (from its preview when
   there is one: small, quick to read; `look_times()`), from 2 s in; a clip under 4 s, at its middle. Each
   look is made a fingerprint (SigLIP on the graphics chip, 32 at a time: about 66 a second on an M1 Max).
   Looks alike in a row (0.85, as the first look of the pile) make a pile (`pile_groups()`); each pile is
   one entry in Search, from halfway to the pile before to halfway to the pile after, described once by
   the vision model from its middle look (and its first, when it has 3 looks or more), read at full
   quality from the original. Its fingerprint (the mean of its looks, half precision, about 2 KB) is
   kept with it (`look_vector`), for searching by look and grouping takes later. This replaces the shot
   detector, the moments inside long takes and joining unchanged moments: a 2-hour meeting at one table
   is 1,440 looks in seconds and a handful of descriptions, and shaky night footage is no longer cut into
   1-second "shots". When the fingerprint model cannot be had (not installed, not downloaded), a file is
   described the older way, and the log says why; describing never stops for it. Settings
   `analysis.piles: false` describes the older way on purpose. Descriptions of version 4 and before are
   kept, said as older on their folder's row; only Describe again redoes them.
   On a 155 s test video of 31 different stills (a street corner, a lens-flare render, gala scenes),
   31 looks made 11 piles, their edges where the picture changed.

**Describe again** (a described folder's row) describes again, in its place on the list, only the
files described with an older version (`--again`, asked through `helper-control.json` "again").
A file of version 3 only gets its composition, from the stills already saved beside its
description: the video is not opened and its description is kept. Older ones are described whole.
Rushes never does it by itself: a folder described before keeps its descriptions, and its row says
how many are of an older version.

**Measure fingerprints (a test)** (Manage → Describe, 0.13.46). A small model (SigLIP, Apache 2.0, run with
PyTorch and transformers, not GPL) turns a still into a fingerprint: 768 numbers, close together for stills
that look alike. The test measures, on up to 500 stills already described on this Mac (long takes first),
how fast this Mac makes them (stacked 32 at a time into one tensor), and how many piles the long takes'
moments fall into (a still joins the pile while it is at least 0.85 alike to the pile's first still,
`piles_of()`). Describing steps aside for it between two files and carries on after. The first time it
installs PyTorch (about 300 MB) and downloads the model (about 800 MB); a download a firewall blocks is said
as such. Its progress is on the Describe card and in the top bar ("Fingerprint test"); the result stays in
Activity. Nothing is changed. On 44 test frames (a street corner, a lens-flare render, gala stills), 24
moments of the two long takes made 8 piles, and searching by words found the right stills for places
and things, less often for actions.

**Compare ways of describing (a test)** (Manage → Describe, 0.13.50). Since piles, Qwen is no longer most of a
file's time: opening it, reading pictures from 4K/5K originals over the share, and a second Qwen call per pile
for the composition add up. The test takes about 10 clips already described on this Mac that still have their
original and preview (5 of 10 s to 1 min, 5 long takes of 3 min or more, from different folders), and for up to
3 piles each describes the same picture three ways, timing every step: **now** (picture from the original, the
full answer, plus the composition call), **preview** (picture from the 720p preview, the full answer) and
**short** (the preview, without ages, setting and mood, 3 to 5 tags: `short_prompt()`). Each way is summed to
what one whole file would cost. The descriptions go side by side in `_rushes/tests/ways-<date>.md` on the archive
(and `.json`), to judge by eye; the result line stays in Activity. It writes nothing beside the descriptions.

**The composition, a pass of its own** (0.13.51). The first run of that test (10 clips): 39 s per file as it was,
24 s with the picture from the preview and no composition; a picture from the original 0.4 s, from the preview
0.1 s, a description about 5 s, the composition 4.3 s per pile. So describing (`describe_piles`) no longer asks
for the composition: it marks the file `composition_later`, and when the describing lane has nothing to do,
`compose_pass()` (analyze.py --compose-pass) adds it to every file so marked, from the still kept beside each pile
(`<fingerprint>/0000.jpg` …, the one the description was made from). It is looked for again an hour after it last
found nothing. It stops for a folder to describe (the queue's own rule), Pause, the night's end or a test, and a
file is written whole, so a stop loses nothing. Pictures stay read from the originals: nearly free, and sharper
for text on screen.

**When describing cannot go on, its row says why** (and the top bar: "Describing waits"), never the
last thing it was doing:

- **The archive is away** (a share that dropped): the descriptions are kept on it, so nothing can be
  written. Describing waits ("VIDEO is not connected, and the descriptions are kept on it") and carries
  on by itself when it is back. Before 0.13.38 it started, failed at once, and the row said "loading
  the model" for half an hour.
- **A run stopped with an error**: the error's own last line is said on the row, and the folder is
  tried again 5 minutes later (not straight away, loading the model every few seconds).

Since 0.13.45 describing is for video and sound only: still images (photos, graphics, the frames of
renders) are left out, and a folder's count of files to describe leaves them out too. A folder with
only sound says how many ("20 sound files"), not "0 videos".

**Only at night** (Manage → Describe): from 10 pm to 7 am. At 7 am a folder being described stops,
like Pause, between two lines of its work (a file part-done is redone; every file finished is kept),
and carries on at 10 pm. Before 0.13.42 it was only looked at between folders, so a large folder
(40,000 files) went on through the day.

With the archive itself not connected, its folders on the list say so ("VIDEOS is not connected") and
wait; nothing on the list changes. "Not here any more" is only for a folder missing from a connected
archive.

**What it writes:** one description per file in `_rushes/analysis/`. It is
named by a fingerprint of the file's content (its size plus first and last 4 MB),
so it survives moves and renames. Next to it is one still per shot.

**Where the descriptions are kept** (0.13.39). On a Mac with Rushes on it (the helper built in),
two copies:

- **This Mac's**, in Rushes' own folder (`analysis`, beside its `web` folder). Describing writes
  here, so a share that drops never stops it, and it always knows what is described already. Search
  reads it first, stills included, so they show while the archive is away.
- **The archive's**, `_rushes/analysis`: the copy that goes with the archive (and its backups), and
  the one a Rushes on another computer starts from.

The first time, the archive's descriptions are copied to the Mac before anything is described, so
nothing is described twice; the folder's row says how far it has got ("copying the descriptions to
this Mac first (once): 12,500 files looked at"). It needs 20 GB free on the Mac (it is a few GB); with
less, describing waits and says so. After that (`store_sync()` in ingest.py): after each folder, and
every 10 minutes while nothing is being described, what was written on the Mac goes to the archive
when it is there; once a day, anything newer on the archive comes to the Mac. Newest wins, both ways;
a file is copied whole beside its place and then put there, never half-written; **nothing is ever
deleted** on either side. A helper on another computer writes straight to the archive's, as before.

- Every place the same footage is seen is added to its description.
- A file already described with the same vision model and question is skipped.
- A file that cannot be read at all, or that fails part-way, is not written.
  A folder where some files could not be described is tried again half an hour
  later, only those files, up to three times in all. After that it counts as
  described; **Try again** on its row (or asking for the folder again) tries once
  more, only the files still missing. A file whose pictures are described but
  whose speech failed counts as described, with "speech failed on N" beside the
  folder; its speech alone is tried next time. The tries are noted in
  `describe-tries.json` on the helper's computer.

**No face recognition exists in Rushes.** People are only counted, with
broad age bands.

**Describing has its own lane.** It runs beside copying, one folder and one
file at a time, with its own **Pause describing** switch (Manage and Rushes
Helper). A folder skipped from Manage is left alone. Rushes takes new
descriptions into search while the helper is describing, and once a day
otherwise.

**Preparing folders** (Manage → Describe) puts the two steps in order:

1. You add folders to a list (or pick one in Finder). Each one is checked on the
   archive.
2. For each folder, the archive machine makes the proxies, then the helper
   describes it. One step after the other, by itself, never twice.
3. You can reorder the list (↑ ↓), **Start now**, **Try again**, **Remake
   proxies**, **Start on this one now** or **Take off the list**.
   **Start on this one now** puts the folder first: proxies being made for another folder stop
   (finished ones kept) and carry on by themselves after (`prepare-resume.json`); describing steps
   aside for it between two files once it is queued (`helper-control.json` "first", read by
   `ingest.py`), and goes back after. A folder whose drive is unplugged is never stepped aside for.
4. **The folder box** offers the archive's folders (three deep: `VIDEOS/Department/2024`) and those of
   drives kept where they are (by their full path) as you type, each with its videos and whether it is on
   the list, and names the departments not on it yet as buttons (`analyze.php?folders`, from Search,
   cached 10 minutes). It replaced **Choose folder…** (0.13.54): the Mac's folder window made the browser
   read every file of the folder over the network before the page heard anything, so a big folder (22,000
   videos) never arrived.

The page shows the time left and why any proxy failed. While a folder's proxies are being made, its
time left comes from its own pace (the runner writes `run_t0`, `run_bytes`, `run_files` in
`proxy-status.txt`), once 3 files and a minute are behind it; before that it says it is working it
out. A folder not started shows a guess from earlier folders' speed, said as a guess: 4K, limited by
encoding rather than reading, goes several times slower.

**What is in a folder** (`db/folders.php`) is read on the disk itself, in the background (its own php
process), when the folder is added to the list, and again when Describe is opened while it is still
being worked on and its last reading is more than half an hour old, one folder at a time. Every
media file under it is kept with its size (`folder_files`), hidden files, `._` leftovers, recycle
bins and Rushes' own folders left out; the row's counts come from that reading, not from Search
(from Search only until a folder has been read once, said so). The row says when it was checked,
how far a reading has got, a reading that has not moved for 10 minutes, and what changed since the
reading before: files missing and new, by name (`folder_changes`, `analyze.php ?changes=`).

**Describe without previews** (a row not described yet) makes no previews for that folder
(`prepare-nopreview.json`); describing reads its originals, using any previews already made.
**Make previews too** undoes it.

**In the code:**

- `analyze.py`: `media_under()`, `shots_of()`, `whole_shots()`,
  `sample_times()`, `frame()`, `Vision`, `PROMPT`, `tidy()`, `transcribe()`,
  `fingerprint()`, `themes_from()`;
- `ingest.py`: `describe_lane()`, `describe_folder()`, `analysis_tools()`;
- the server:
  - `db/prepare.php`: `prepare_table()`, `prepare_advance()`;
  - `db/analyze.php`;
  - `db/analysis.php`: `analysis_import()`.

### People: who is in the footage

Rushes can tell you which footage a person is in, once you have told it who they are. It never names anyone by
itself, and nothing leaves the Mac.

**What the helper does.** When describing has nothing to do (and nothing is being copied), about once an hour, it
looks at the stills kept beside every described file (`analyze.py --faces-pass`, started by ingest.py
`faces_pass()`; the top bar says "Finding faces", Activity keeps it). For each face it finds it keeps where it is
on the still and a list of numbers that says what the face looks like (`<fingerprint>.faces`, beside the
description). Faces that look alike go in a group (`_faces/groups`), every five minutes while it looks and at the
end, so People fills as it goes and says how far the looking is. A group keeps its number for good, so what a
person says about it is never lost when more footage is described.

- A face is kept when the finder is at least 85 % sure it is one and it is at least 48 pixels wide on the still:
  smaller than that, people cannot be told apart.
- Two faces are the same group when they are alike by 0.45 or more (the model's own line is 0.363; higher mixes
  fewer people and splits a person more often, which **Same person** mends).
- Up to 60 stills of a file are looked at.

**The parts** (CREDITS.md, mac/parts.json): OpenCV 5 (Apache-2.0) runs two small models from OpenCV's model zoo,
**YuNet** (finds faces; MIT, © 2020 Shiqi Yu) and **SFace** (tells them apart; Apache-2.0). OpenCV is already
there with the describing tools. The two models (38 MB) are downloaded once from github.com/opencv/opencv_zoo and
checked against their fingerprints before they are used.

**Manage → People** (people.php) is where a person decides. Only someone signed in sees it.

- A group is listed once it is in **more than one video**: a face in one video is a passer-by.
- **Name** it, and Search can find footage with that person. Give the name someone already has and the two groups
  become one person (**Same person**).
- **Discard** it: it never comes back to the list and is never in Search.
- Click a face to see the whole still with the face marked, the video it is from, **Play from here** (the video at
  that shot) and **Find it in Search**. **Not this person** takes a face that does not belong out of the group;
  **Undo** puts it back.
- **Forget the name** / **Bring back** undo a name or a discard.
- **Is this …? Yes** (0.17.1): the helper notes which groups are close to each other though not joined (two
  groups 0.55 alike or more: `faces_near()` in analyze.py, kept in `_faces/groups`). A group close to someone
  named offers that name, one click; after a name is given, the groups close to that person are shown under it.
  Nothing is joined by itself.
- **Separate**, on a named person: the groups joined to them are each on their own again, to name.
- **No children** (0.17.1): a group is left out when most of its faces are from shots described with minors only
  (infant, child, teen; no adult or senior). It is not listed, cannot be named, and is never in Search; the page
  counts them. The face models know no ages: this comes from the descriptions, shot by shot, so a child always
  filmed beside adults is not told apart (Discard is for those).
- Every action changes only its own card (its answer carries the group as it now is and the counts). Each face
  keeps the group it counts in (`face_seen.eg`), so a list is one indexed pass.

**In Search**, Filters has **Who is in it** and **Who is not in it**, with the people who have a name. A name
typed in the box is that person too ("ana ruiz park": the whole name, in any case; search.php `whoq`), and a
clip's panel lists who is in it. A face
nobody named is never in Search. "Not in it" means Rushes did not find them: someone turned away, very small, or
between two stills is not seen, so look before you publish. The Viewer does not have these filters yet.

---

A named person has a page (0.18.19, `people.php?person=`): the group that was named and each group joined to it (`face_seen.gid` under one `eg`), and the groups that may be them (`face_like` under the line, `face_near`). **Remove group** is `action=unjoin`: the group is its own again and goes into `face_unjoin`; the × on a face is `notthis`; **Add** is naming the group the same.

Since 0.18.17 a photo's faces are found on the photo itself (`analyze.py` `photo_read`, no larger than 2,560 pixels), not on its still; a `.faces` file written that way says `"photo": 1`, and photos looked at before are looked at again until `_faces/photos-read` is written. The pages write `_faces/named` beside the groups (`people_named_write`): each named person's groups and the files said not to be them. The helper answers in the groups file with `like`: for each group, the named person whose own faces it is most alike (`faces_like`: the middle one, over the group's faces, of the likeness to that person's three closest faces). On reading it, `people_auto` joins a group at 0.50 or more (`PEOPLE_AUTO`), remembers it in `face_auto`, and says so in Activity; under that it is offered. `face_unjoin` keeps what Separate took apart from being joined again. **Not …** in Search is `person_not` (the person's group, the file): `people_files` leaves that file out however its faces are grouped later.

### Places: where the footage was shot

A drone and a phone write where they filmed in the file itself (0.18.6). Rushes reads it and lets a person name the
spot, as with faces. Nothing is guessed from the picture.

- **Which files.** `places.php?todo=1` lists the videos a drone or a phone made (named `DJI_`, `IMG_`, `VID_`,
  `PXL_`, or with such a camera in their details; not the Osmo Pocket, which has no GPS) that have not been read.
- **Reading.** The Mac's runner, each minute after the upkeep (`places_pass()` in runner.py), reads the header of
  about 40 seconds' worth of them with ffmpeg (`gps_of()`: the `location` tag, ISO 6709) and adds a line to
  `gps.tsv` in the web folder: path, latitude, longitude; both empty when the file has none, so it is not read
  twice. A file that is not there now (a drive that is away) is passed by and asked for again. It needs the tool
  that makes previews, and reads nothing while the archive may not be read.
- **Into the catalogue.** The minute's import (`places_import()`) takes the new lines into the table `gps`.
- **Spots.** Points within `PLACE_NEAR` (300 m) of each other are one spot (`places_spots()`, the busiest first,
  the first 300). **Manage → Places** shows each with a still, its folders and a link to a map (OpenStreetMap,
  opened only on a click).
- **Names.** A name is kept with its point (`place_names`); the files within 300 m of any point of that name are
  that place's (`place_files`, worked out again at each import, so later footage gets the name by itself). The same
  name on two spots is one place. **Take the name off** deletes the name, never a file or a location.
- **In Search.** `place=` (the Place filter), a place's name typed among the words (as a person's is), and
  "Where it was shot" in a file's panel. The Viewer's `files.js` carries the names (a `place` column), so it
  answers the same; `tests/test_viewer.sh` asks both.
- Naming needs a sign-in. The list of files to read is given only to this Mac or someone signed in.
- Not read: photos, finished exports (they keep no location), camera clips. `tests/test_places.sh`.

## Projects in and out

Editors work as usual, wherever they like on their own computer. Rushes keeps
every Premiere project they save, with the files it uses and what they export,
without anyone pressing anything. *Premiere, on a Mac; Final Cut and Resolve
come later ([roadmap](ROADMAP.md)).*

**One folder per computer.** In Setup → Editors' work, **Add an editor's
computer** asks for a name (the editor's, usually), then gives a six-number code
with a Copy button; Rushes Watcher on that computer pastes it (**Paste the code
from Rushes**). The code is the computer's identity. Its folder is made by
Rushes, on the shelf, beside the departments, named by the name and the start of
its key, so two "Maria"s never share one:

```
<shelf>/Projects/
  Maria (a1b2)/                               one folder per editor's computer
    Kite Festival/                            one folder per project (the project file's name)
      Kite Festival 2026-10-02 1530.prproj    a dated copy at each close, pointing at the archive
      Media/                                  the files the project uses, from outside the archive
      Output/                                 what was exported into Output: the deliverables
  Stock Library/                              music, stock footage, sound effects: shared, stored once
    Music/  Stock footage/  Sound effects/
```

Nobody chooses a share, and editors need no share they can write to: the
archive stays read-only for people, and only Rushes writes it. `Projects` cannot
be a department's name, and Duplicates never moves anything in it: archived
projects point at those files.

**Rushes Watcher** runs on each editor's computer. It follows the rules every
Rushes program does:

- **Idle reads nothing.** While no editing program is open, it only asks this
  computer which programs are open, every 20 seconds, and tells Rushes it is
  there every 5 minutes.
- **While Premiere is open,** every 2 minutes it asks Spotlight (the index
  macOS keeps of every file) which Premiere projects were saved, wherever they
  are: Desktop, Documents, a drive. Nothing is walked through. The archive's
  own copies, auto-saves and caches are left out.
- **A project saved, then quiet for 3 minutes,** is read (only read) for the
  files it names: what was imported into it, not the rest of a Downloads
  folder. Files already in the archive are left where they are; caches and
  previews too. The rest are sent to Rushes now, so nothing is lost if the
  laptop is, unless already sent unchanged. Files it cannot find are said in
  its log and in Rushes. It makes an **Output** folder beside the project the
  first time, so exports always have their place.
- **Which kind:** guessed from the file: sound effects (`sfx`, `foley` in its
  path), voiceover (`vo`, `narration`: made for the project), other audio is
  music, video from a stock site's folder is stock, the rest is made for the
  project.
- **When Premiere is quit,** for each project saved: what is new in Output is
  sent, then a dated copy of the project, rewritten in memory to point at the
  archive's copies of what it uses (once the helper has placed them; after an
  hour, as far as they are). **The editor's own project and files are only
  read, never moved or changed**: the Output folder is the one thing it makes.
  If nothing is in Output, the log says so.
- Its log (`~/Library/Logs/Rushes Watcher/watcher.log`) says every step, and its
  last 40 lines go to Rushes with each report. If Rushes does not answer, it
  asks less and less, up to every 15 minutes.

**Sending.** Files go to Rushes over the network, into this computer's inbox
in the web folder (`inbox/<its key>/<batch>/`, never handed out by the web
server), in pieces of 4 MB, each request well under what a web server takes. A
file that stopped part-way carries on from what arrived. The last piece is
checked: kept only if it is the size and the SHA-256 fingerprint taken on the
editor's computer. Rushes refuses a file when the server has less than 20 GB
free beyond it (`limits.inbox_free_min`). When every file of a batch has
arrived, the Watcher sends its list, and Rushes writes the batch's
`batch.tsv` itself (who sent it, and its folder, are Rushes' own words), then
queues `deliver <key>/<batch>` for the helper, after cards and tidy-ups:

```
rushes-delivery 2
watcher     <its key>
host        <the computer's name>
folder      <its folder in Projects>
project     <its folder>/<project name>
shoot       <the shoot the project mostly uses, from the archive's footage it names, or empty>
file        <name>  <sha256:…>  <bytes>  <music|stock|sfx|project|output>  <where it was>
projectfile <name>  <sha256:…>  <bytes>  <project name>
end
```

**Taking it in.** The helper (`ingest.py --deliver`) reads `batch.tsv` from
Rushes, refuses the whole batch if it names another computer, another
computer's folder, or a file it cannot check, then, file by file, fetches it
from the inbox, checks it again against its fingerprint, and puts it in place
[the careful way](#how-a-file-is-copied):

- **Music, stock footage, sound effects** go into the stock library,
  `Projects/Stock Library/Music`, `/Stock footage`, `/Sound effects`, stored once:
  `_rushes/library.tsv` lists every fingerprint, and the same file again,
  under any name, for any project, points at the copy already there.
- **Things made for the project** go into `Projects/<computer>/<project>/Media/`;
  **exports** into its `Output/`; **the project file** beside them, dated, one
  per change (unchanged since the last one kept, nothing new is kept).
- A file of the same name already there gets ` (2)`; nothing is written over.

Every file is in the run's origin record and in a copy proof. Pause stops it at
the next file; it carries on from there. Then the helper tells Rushes where
each file is now (`db/delivered.php`, which takes only files really inside the
archive, at the size said), and **only then** is the batch removed from the
inbox. Otherwise the whole batch stays, and Activity says why.

**Seeing it.** Manage → Editors' projects lists every project the Watchers
report: its computer, last save, files from outside, files missing, what is in
the archive, and its state. Below, each editor's computer: what it is doing,
when it was last heard from, and the end of its log. Search has **Deliverables**
(everything in Output folders) and the **Stock library** as sections of their
own.

**No Finished button.** A project is ongoing until it is not: after some days
without a save (10, Setup → Editors' work) it is *resting*, said in Manage and once in the
editor's Watcher. Nothing moves. *(Moving a workspace folder aside after 90
days, `db/projects.php`, applied to a Projects share editors worked on. Projects
now live on each editor's computer and are kept as copies, so it is off unless
`projects.aside_days` is set.)*

## Keeping the archive tidy

### The archive's structure, and Reorganize

**Manage → Setup → Archive structure** holds the plan the archive follows
(it was Reorganize's part 1 until 0.12.23; Reorganize is now only the tidy-up):

- what your top folders are called (departments, clients, projects, or your own
  word), and which folder at the top of the archive they live in (the shelf),
  picked from the folders that are there, or **the archive itself**, with the
  departments straight at its top;
- the list of them, each linked to the folder it already has. Writing the plan
  renames nothing and breaks no Premiere project. A link counts only while its
  folder is on the shelf: after the shelf moves, a department whose old folder
  is not up there gets a new folder named exactly as the department, never a
  copy of the old folder's name (typos included). The old link stays, so the
  tidy-up still knows where that department's footage came from.

- **folders left as they are**, one per line: a folder at the top of the archive
  (or of the shelf) that is never filed, a photo library say. Its files are in
  Search; Tidy up never offers it, and the drive page does not count it as waiting.

**Whole drives copied onto the shelf.** A named shelf can hold whole drives
copied onto it (`VIDEOS/VIDEO from QNAP`, `VIDEOS/VIDEO from the old server`).
Its own top folders that are not a department wait to be filed, like folders
outside the shelf, and the archive's drive page counts them as waiting. Their
folders are filed under the department without the drive's name:
`VIDEOS/VIDEO from QNAP/001 VIDEO/PARKS/Kite Fest` → `VIDEOS/PARKS/2019/Kite Fest`.
Two drives with the same folder fill one folder, file by file; a file whose name
is already there is left where it was, and said so. The same goes when the
archive itself is the shelf (the archive is the `VIDEOS` folder, say): a folder
at its top that is not a department is a drive copied in, waits, and its
folders are filed without its name.

**File in** (the archive's line in the side menu; **As a list** is the older view, a link under Place yourself). The page has
one shape, the one every section is moving to: where you are, one sentence saying what the page is for, one status
line, then only what needs a person, and the rest folded.

**One question at a time** (0.18.30, `tidy.php ?matches=1`, `file_asks()`; before, a row for each guess and two panes to
drag between). A folder is asked about whole, as high up as its name means something: names that say only where or
when (001 VIDEO, 02-FEB, 2019) are gone through, except that a folder of years or months is one question. **Look
inside** (`in=`) asks about its own folders instead. A folder whose name looks like a department's (`dept_guess()`) is
asked about by itself, wherever it is, and first. The buttons are the department its name says, then the ones where
videos of the same name and size are already (`on_shelf()`), then the ones with the most videos; **Other…** has them all.
Six names from all over it say what is in it (0.18.31; 0.18.30 had pictures: they said less, and were slow). **Remove**
moves it to Recently Removed (`browse.php op=remove`), after saying how many of its videos have no other copy in the
archive (`?alone=`, `only_here()`: name and size); Back undoes exactly that one (`op=undo` with `expect=`). The year is the one in its path, else "its year, from its clips"; one chosen there is the year
everything in the folder is filed under. **Skip** leaves it, also when a folder around it moves. **Back** takes the last
answer back. Answers are kept in this browser; nothing moves before **Review and move**.

**Not questions:** *big groups* near the top (`GROUPS`: motion graphics, fonts and branding, which **Keep together** puts
in `Shared`, beside the departments, whole and with no year, never described by itself; photos; caches); folders whose
every video is on the shelf already ("Probably in your departments already", for Duplicates to look at); folders with
no video. A single video that is on the shelf already stays where it is when its folder moves (`drag_plan()`).

**The same folder in several places** is asked about once: the same name, and every file in it at the same place
with the same size (names and sizes, not contents: `drag_matches()`). The question says where
else it is: the least deep one is filed, and when the move is said yes to the others go to
Recently Removed first (`browse.php op=remove`: recorded, put back with Undo in Tidy up, deleted only by Delete
All). If one cannot be removed nothing is queued.

**Place yourself**, folded under that, is the two panes, for dragging any folder to where it belongs. On the left, **Where it is now**: what is in the archive and not on the shelf, as
folders that open like Finder's (`tidy.php ?tree=`, one level at a time from
the catalogue, never the drive). On the right, **Where it will go**: the
departments, A to Z. A folder dragged onto a department (or given one with
**Move to…**) leaves the left side; dragged back, or with ×, it returns.
Nothing moves until **Move**, which first says how many files, how many year
folders, and one example per folder, and asks again.

- **What is under a department moves there**, and only what a person put there (an answer, Place them,
  a drag, Move to…). **Take out** sends a folder back to the left, and it is not asked about
  again; **Show it** opens the left side down to it.
- **Where it goes:** a folder whose own name is a department gives up its name,
  and what is in it goes in, each folder in it by its own year
  (`PARKS/Kite Fest` → `Parks & Recreation/2019/Kite Fest`; a year folder stays
  the year). Any other folder keeps its name, under its year
  (`COUNCIL EVENTS/Gala` → `Elected Officials/2023/COUNCIL EVENTS/Gala`).
  A folder whose name is nothing but the department's words (PARKS, POLICE
  DEPARTMNET, Public Affairs: `name_is_dept()`) gives up its name; any other
  (Central Park, Bulding Web, DRONE) is **kept as a folder**, under its own name
  or one you type: two folders given the same name become one (`DRONE`). A kept
  folder with folders in it is a collection, each folder in it filed by its own
  year inside it (`Public Affairs Department / DRONE / 2016 / City Hall`); one
  with only files is one shoot, under its year (`… / 2021 / Gala`). Files loose
  in a department's old folder go under that folder's year. The year is the
  same rule as below.
- **The deepest folder placed wins:** a folder dragged elsewhere out of one
  already placed goes where it was dragged. Only files that wait to be filed
  are ever in the plan (`here_files()`): a folder already on the shelf, a way
  out, or a department taken out of Setup counts for nothing.
- Each folder shows its whole path, the drive it came on first and the folder
  that moves last, in bold, and where it will go.
- **The left side shrinks as you go:** a placed folder leaves it, each folder
  above counts only what is still to place, and the top says how many files
  are still to place.
- **What is placed is kept in this browser** until it is moved: a reload does not
  lose it.
- **Move… works the plan out once**, saying how far it is while it reads the
  folders' clip dates (`drag-<token>.json`, read with `?dragsaid=`), and keeps
  it (`tidy-draft-<token>.tsv`, never served, gone after a day). **Yes** queues
  exactly that file, so what was reviewed is what moves.
- The plan is the same as any tidy-up's (`file` lines, `tidy-<id>.tsv`, queued
  for the helper): moved one file at a time, never over another file, written
  down, and put back with **Put back**.

**In the code:** `db/tidy.php` (`drag_tree()`, `drag_matches()`,
`dept_guess()`, `drag_plan()`), `structure.php`; tests:
`tests/test_tidy_drag.sh`, `tests/test_check_guesses.sh`.

**Tidy up** (Reorganize's second tab) works like Finder, because people already know it
(`db/browse.php`, `tests/test_browse.sh`). Finder's column view, in two windows side by side
(**Another window** adds one); each window looks at the archive or at a drive in Search. Click a folder
to open it in the next column; ⌘-click and ⇧-click select several; drag onto a folder (a row, or the
empty part of a column) to move there. Right-click: **Rename**, **New folder**, **Show in Finder** (on
the Mac Rushes runs on). Space plays a clip's preview, when it has one. Sizes, as in Finder: drag the line after a
column to widen or narrow it (double-click it to fit the longest name), a window's bottom edge for the
height, and the line between two windows to share the width; all remembered in this browser.

Each change happens **at once**, as in Finder: a move inside the archive is a rename on the drive, so
nothing is copied and a folder of any size moves in a moment. And unlike Finder:
- **Search follows at once** (`moved.php follow_moves()`), with what describing found;
- **previews move with their clips** (PROXIES);
- **every file's move is written down** in `_rushes/origin` (`<time> archive moved here.tsv`, "moved"
  lines), so Premiere projects can still be relinked;
- **Undo** puts the last changes back, one at a time (the last 50 are kept);
- a folder dropped where one of the **same name** already is asks first: **Merge** puts each file into
  the other, never over a file (a file whose name is taken stays where it was, and is named), its
  preview with it; Undo takes a merge apart again;
- **Rushes' own folders** (`_rushes`, PROXIES, the bin) are not shown and never move; a **drive kept
  where it is** can be looked at, and nothing on it changes (bringing it in is Copying's);
- **nothing changes here while a tidy-up** of the helper's is moving files;
- each change is a line in Activity.
- **an info column**: pick one file or folder and its properties show in a last column, dates first.
  A file: its size (**Zero bytes** in red), **Shot on** (the date the camera wrote inside it, which
  survives copies; Finder's Created is usually the day of the copy), then Modified and Created, length,
  picture, codec, camera, timecode. A folder: how many files and how much (and how many are empty), its
  clips' camera dates, oldest to newest, and the year Rushes would file it under, with why
  (`years.php folder_year()`, shared with File in);
- **Move to Recently Removed** (right-click, ⌘⌫, Delete, or a drop onto a Recently Removed window), as
  Finder's Trash: at once, no question, because nothing is gone. Into `_Recently Removed` on the archive,
  its folders kept; in Search still, marked "in Recently Removed". It comes back with **Undo**, or by
  picking **Recently Removed** in a window's list and dragging it out onto a folder of the archive (and
  Undo of that puts it back in). Space comes back only with **Delete All**, which asks first, and deletes
  what has a record of being put there (`removed-moves.tsv`, as `cache-moves.tsv`). An empty folder is
  simply removed (Undo makes it again).

Tidy up has its own place in the side bar (`/structure.php#tidy`); the three ways of working on the
structure are tabs, each explained by its ⓘ.

The older planned way (`tidy.php ?shelftree`, `refile=1`: changes planned, then the helper moves each
file as a `refile` line) is still there for the helper, `tests/test_tidy_refile.sh`.

**The year.** Between the department and the folder, Tidy up puts the year, from
evidence only (`tidy.php folder_year()`):

1. a year in the folder's own path, the deepest one (`STOC 2025`,
   `20260205BikeLanes`); a folder that *is* a year (`2025`) gets none added;
2. otherwise its clips' dates: for each clip the oldest believable date it
   carries, the camera's own (read with its preview) or the file's modified date
   (every copy keeps it; Finder's "created" is the day of the copy and is never
   used). Before 2005 or in the future is a clock never set. The folder's year is
   the one at least 4 in 5 of its dated clips agree on; up to 200 clips are read
   per folder, and each clip's date is kept (`filedates`), so it is read once.
3. clips that disagree, or none dated: no year. The folder goes straight under
   its department, whole, rather than into a wrong year.

Each row says its year and why ("clips: 2019 × 38"), and every row can still be
left where it is.

Building the list:

- Paste a list of names, and Rushes suggests a folder for each by close
  spelling. It saves nothing until you do.
- Catch-all names (others, misc, general, various, unsorted, …) and names a
  folder cannot have are refused.
- **Folders not in the plan** shows shelf folders no department uses.
- You choose whether new ones may be added at Ingest.

**The tidy-up** moves footage onto the shelf, into its department's folder. Two
kinds of footage are offered, each row saying which:

- **copied in:** what Rushes copied into `ARCHIVE`, grouped by where it came
  from (its record);
- **already in the archive:** every other folder of the archive outside the
  shelf (an old server's layout, a drive's own folders), from the catalogue,
  so press Rebuild the file list first if folders changed outside Rushes.
  Never Rushes' own folders (`ARCHIVE`, `PROXIES`, `_rushes`, `_duplicates`),
  hidden ones, the recycle bin, `Projects`, or loose files at the archive's
  top. These move as they are: the plan names each file the row counted, and
  only those (a file that arrived since is left for the next tidy-up).

Then:

- Rushes groups the files and suggests a department for each group, when a
  name in its path matches closely enough (a misspelt old folder too). You
  confirm.
- The helper then moves each file (a rename on the same disk, so it is instant).
  It never moves a file onto one that exists, and never moves anything from a
  folder still being copied. A plan that points outside the shelf is refused.
- Each file's proxy moves with it, and so does its copy proof (a new ASC MHL
  generation where it lands). A record left with no files is moved to
  `_rushes/ascmhl-moved`, never deleted.
- Search, every pull, and what describing found all follow each file to its new
  place.
- Folders left empty are removed, up to the top of `ARCHIVE` for copies, and
  up to the archive's top for folders already there (an old server's top
  folder goes once everything in it has moved). `.DS_Store` is the only file
  ever removed with them.
- A tidy-up stops at the next file when copying is paused, when the helper has
  stopped by itself, or when a move does not answer within 30 seconds. What it
  moved so far is recorded, and search is told; the rest is moved when work
  resumes.

**Put back** undoes a tidy-up from its record.

**Edit projects after a tidy-up** (Manage → Editors' projects):

1. Choose a Premiere project (`.prproj`), or an FCPXML or XML exported from
   Final Cut Pro or DaVinci Resolve. Your browser opens it and sends only its
   file paths (up to 50,000) to Rushes. The project itself never leaves your
   computer. In FCPXML and XML, files are written as addresses
   (`file:///Volumes/…`); they are turned into paths and back, written the way
   the file wrote them.
2. Rushes answers with where each clip went, and lists clips that are missing.
3. You save a corrected copy (`… (relinked)`), and open or import it. Mac and
   Windows paths both work.

Reorganize's list folds by top folder (`T7 / KITE FEST`): one line each, with one **Goes to**
for all of it and how many folders, files and how much it holds; opened only when its folders need
to go different ways (its line then says "different for each folder"). Beside it, the same Activity
column as Copying, Duplicates and Cache, so each move shows as it happens.

**In the code:** `setup.php` (the plan, its own forms inside Setup's), `structure.php` (Reorganize: the tidy-up), `db/tidy.php` (the proposal and
asking; `here_files()` for folders already in the archive), `ingest.py`
(`tidy()`: `map` lines for copies, `file` lines for folders already there), `db/relink.php` (Premiere paths), `db/moved.php` (search, pulls and
descriptions follow), and in `ingest.py` `tidy()`, `untidy()`, `move_proxy()`,
`mhl_follow()` and `clear_out()`.

### Duplicates

Rushes finds files that are the same file, keeps one, and **Remove** puts the
others in **Recently Removed** (below). The folder structure is kept, so
anything can be recovered.

**Manage → Duplicates** has one button to start: **Find duplicates**. It does
the scan and the plan (1 and 2 below) one after the other, and moves nothing.
Then the page leads with what it found ("7.1 GB in 3 extra copies"), in three
kinds, from the safest, so a person makes three decisions and not one per file
(`db/dupgroups.php`):

- **Extra copies in the same folder:** every other copy is beside the one kept
  ("IMG_3241 2.HEIC"). A few examples, and one **Remove**.
- **Copies in other folders of the same job** (the same top folder), or in
  folders that only pass files through (card dumps, `Copied_…`): a project may
  use one, so each job has **Show** and its own **Remove**.
- **The same file in different jobs:** left alone, never in the plan
  (`dedupe-left.tsv`). Each job's project may point at its own copy, and moving
  it would make that project's media go offline. Shown, so the space is known.
  A copy in a folder that only passes files through is the exception: it goes,
  as before.

**Show the files** opens one kind (or job): each file, the copy Rushes keeps,
marked **Keeps**, with an ⓘ saying why (on the shelf, where it belongs; the
others are in folders that only pass files through; the shortest path; or
your choice), and the copies that would go, with where the paths differ shown
bright. **Keep this one** beside any other copy makes it the one that stays,
in the plan itself; the other copies go instead. Each **Remove** writes down
its copies (`dedupe-pick.txt`) and carries out only those, which must also be
in the plan (3); the rest stay planned. **Recover** undoes it (4), **Find
again** looks again. Nobody has to choose a rule first: Rushes keeps the
shelf's copy over a card dump's.

Never compared: the system's own files (`._` sidecars, `.DS_Store`: rules.json
→ `system_junk`) and editing caches (rules.json → `cache`), which Cache looks
after. Premiere makes the same audio preview in every project that uses a
clip, and a Mac writes nearly identical `._` files on exFAT drives: neither is
a duplicate anyone should decide about.

1. **The scan** compares every file by content. On a NAS it is done by
   Czkawka, a separate duplicate finder running in a container on the archive
   machine. On a Mac, Rushes does it itself (`scan()` in `runner.py`): only
   files that share a size with another (from the file list, so nothing is
   walked), first their first and last 64 KB, then every byte (BLAKE2), so two
   files count as the same only when both were read in full and match. Each
   fingerprint is remembered with the file's size and date
   (`dup-hashes.tsv`): a scan again reads only what changed, and a scan
   stopped by Pause copying, or by the drive going, carries on where it was.
   Files it cannot read are left out and counted. The answer is written in
   Czkawka's form, so everything after it is the same on both.
   - **Find duplicates** (Manage → Duplicates) starts it, after asking twice.
     It takes hours the first time, and other jobs wait meanwhile (the upkeep
     does not).
   - It needs a container called `czkawka` with the archive mounted as
     `/storage`; its results are copied out with `docker cp`. Without the
     container, the job says so and does nothing.
   - The runner's comments show how to schedule it weekly.
2. **The plan** works out which copy to keep (`dedupe.sh`, the second half of
   Find duplicates). It moves nothing.
   - Each copy gets a weight from the rules, and the lightest copy is kept.
     The rules are written for the script when you press the button
     (`dedupe-rules.tsv`), and the plan lists them first:
     - for every archive, from `rules.json`: the recycle bin (1000), `Copied_…`
       folders (400), Premiere's Media Cache (300), doubled extensions in
       capitals such as `.MXF.MXF` (200);
     - for this archive, from `settings.json → duplicates` (set before 0.12.4 in
       Manage, kept): stopovers, whose copies are never kept (500), and folders
       of whole cards (450).
   - **Which copy is kept** is Rushes' own choice: the one on the shelf (card
     dumps lose; `KEEP_SIDE=project`). Between equal weights, the shorter path
     wins. A person changes it per group with **Keep this one**, not with a
     setting (`dedupe.sh` still takes `card`, `short` and `oldest`, unused by
     the pages).
   - Copies in the recycle bin are never kept and never moved.
   - Numbered image-sequence frames are never moved, even when identical,
     because removing one breaks the sequence.
3. **Remove** moves exactly the plan you were shown, as long as
   it was made from the same scan and with the same choice. Otherwise it plans
   again first.
   - If the rules changed since the plan was made, it plans again too.
   - Before moving each file, it checks the file still exists at the size the
     scan saw, and that the copy being kept is there.
   - Every move is written to a log that is added to, never emptied.
4. **Recover** returns every duplicate copy still in Recently Removed.
5. **Check Recently Removed** (Jobs and tools) goes through every file in it.
   - For each, it checks that its twin (the copy kept) is still in the archive
     at the same size. The answer is SAFE only if every file has its twin.
   - It names the files that do not.
   - It ignores editing caches, the recycle bin, and system clutter, and says
     which rule ignored what.

### Recently Removed

Where **Remove** puts duplicate copies and caches, on the same drive (a rename,
so nothing is copied): `_Recently Removed` at the top of the archive, and of
each drive kept where it is. It was called `_duplicates` before 0.12.4; that
folder is renamed by itself the first time the Mac app looks
(`migrate_holding()`), and the records of what moved follow it, so Recover
still finds every file. (A NAS's `runner.sh` still uses `_duplicates`.)

**Rushes never deletes anything by itself; when a person decides to, Rushes
does it.** Duplicates and Cache both end with a **Recently Removed** box, one
line per drive: how much is in it, since when, and **Delete All**. Rushes
suggests keeping things a week, in case something was needed; the line says
"suggested to keep 4 more days", then "ready to delete". Delete All is there
all the time. It asks first, in a box of its own, which says when the week is not
over yet. Once confirmed (`empty()` in `runner.py`, the `empty` job):
what was brought into the archive and then taken off its drive (`bring-moves.tsv`) goes when its copy is in the
archive still, of the same size (found through `bring.tsv`; 0.18.12, before it was kept as unknown);

- **a duplicate is deleted only if every byte of it is still the same as the
  copy that stays.** Waiting a week proves nothing about that copy: if it
  changed or broke since the scan, the one in Recently Removed may be the last
  good one, and it stays, said in the job's log and in Activity. One that
  cannot be read to compare stays too. The comparison is watched, not timed: it
  goes on as long as data keeps coming, however big the file, and a drive that
  gives no data for 2 minutes is walked away from (the file stays, Delete All
  stops, and it counts as the archive not answering). Pause stops it within
  seconds. Find duplicates reads the same way (`watched()` in `runner.py`);
- cache files are deleted (editing software makes them again);
- a file with no record of where it came from stays;
- the space comes back at once, Recover forgets **only the files that were
  deleted** (one that could not be deleted keeps its record, and its age), and
  Activity says who did it, how much, and what was kept and why ("Deleted for
  good from Recently Removed on Drive: 1,280 files (412.0 GB); 2 kept, 2 no
  longer the same as the copy that stays").

Check before deleting (`verify.sh`) answers the same way: safe only when the
copy kept is there and every byte matches (`cmp`), never on size alone. On a NAS, Delete All is not there yet: empty `_duplicates`
in File Station.

**In the code:** `runner.sh` (the `scan`, `plan`, `apply`, `undo` and `verify`
jobs; on a Mac `runner.py`: `job()`, `scan()`), `dedupe.sh`, `verify.sh`, `run.php` and `db/config.php`
(`dedupe_rules_write()`), `setup.php` (05).

### Editing caches

Editing software scatters caches through the archive: Premiere's `.pek`, `.cfa`
and `.ims` files, Capture One's cache folders, and others. They are listed in
`rules.json`, and all of them are rebuilt from the originals on demand.

**Manage → Cache** shows how much there is, with examples. It counts from the
catalogue, so it takes a second rather than a sweep of the archive. Things that
look like clutter but are not (such as Premiere's Auto-Save, an edit's only
rescue after a crash) are shown under "Never touched" and are never on the move list.

The page leads with how much there is ("3.9 GB of cache, in 2,410 files"),
with **Remove** and **Recover**; what is never touched is folded under
**Never touched**, with an ⓘ.

- **Remove** moves them into `_Recently Removed/_media-cache/` on their own
  drive, keeping their paths. Every move is written to `cache-moves.tsv`. It
  never takes anything from the recycle bin (that would undelete it) or from
  Recently Removed itself. Nothing is deleted: that is **Delete All**, pressed
  by a person (Recently Removed, above). (Before 0.12.4, a switch, These are
  my own drives, deleted caches at once; it is gone: one way everywhere.)
- **Recover** returns every cache file still in Recently Removed.
- One at a time (0.18.1): while a removal or a recovery runs or waits, both buttons are greyed and say how far it is,
  and `run.php` refuses a second one (409). The list (`junk.php?write=1`) asks for the sign-in before it prints
  anything, and the page reads its answer ("wrote N paths") before asking for the job. Activity says what was not
  moved and why; while the archive is read again afterwards (`job-reading.txt`), the top bar says that.
- On a Mac, each file is checked against `rules.json` again just before it
  is moved (`cache_rule()` in `runner.py`): the list is only where to look,
  and anything under Never touched is never touched.
- **Left alone** includes Capture One's adjustments (`.cos`, `.coa`,
  `.comask`, `CaptureOne/Settings…`) and Resolve's gallery stills
  (`.gallery`): they are someone's work, not a cache, and nothing makes them
  again.

**In the code:** `db/junk.php` (the list, and the own-drives switch), `runner.sh`
(the `cacheclean` and `cache-undo` jobs; on a Mac `runner.py`: `cache_clean()`,
`cache_undo()`, `cache_rule()`), `db/config.php` (`cache_groups()`,
`cache_sql()`).

### The old date-based layout

An early version could sort the whole archive by date. That was dropped. Only
its undo is left (the `organize-undo` job), so anything it moved can still be
put back. **In the code:** `organize.sh`.

---

## Manage

Manage is behind the password. Its left column: **Overview** (the dashboard:
how things are, and every on/off switch), then **Drives** (each drive Rushes covers, the archive first; a click
opens its page, a right click the same as a menu), then what works between drives or on none: **Copying**,
**Describe**, **Editors' projects** and **Setup**, plus **Sign out**. What works on one drive (Tidy up, File in,
Rescue, Duplicates, Cache, Back up) is under that drive in the column: one drive is open at a time (the one whose
page you are on, else the one opened last, else the archive), and its pages are listed below its name. Every line
Rushes counts carries a mark: a number in amber for what waits for a person (files not in a job folder yet, broken
files, editing cache files, a late backup), a green tick when nothing does; the drive carries the mark of its lines.
A line Rushes does not count (Tidy up, Duplicates) has no mark. The two groups are named **Drives** and **Across
all drives**. On top of a drive's page is where you are (drive › page) and nothing else: until 0.18.23 it was a
second bar of tabs there, on some pages only (`head.php` `driveTabs` feeds the column and the right-click menu;
`tests/test_one_menu.js`). Until 0.15.6 those were in the column without a drive, where they looked as if they
worked without one.

**Show in Finder** is one function for every page (`head.php` `showInFinder`, `browse.php` `op=reveal`): on a
folder opened in Search, on a file's details, on a drive's folders, on a preview that could not be made. It is
drawn only on the Mac Rushes runs on, for the one using Rushes on that Mac, and `browse.php` refuses anyone else. "Copying" was called Transfers until 0.12.24. Each has its own icon.
Search is the top bar's, so the column does not repeat it. Every pane uses the window's width; paragraphs stay a
readable width. On a phone, the menu button lists every page as before.

**Built around the drives.** A drive's page (`db/admin.php#drive=<its folder>`, so a reload or a link comes
back to it) has its three levels (the figure on each box, its explanation behind the ⓘ), a **Health** box that lists only
what needs you, each as a number, a sentence and one button, with what is fine said in one line at the end
(the archive's broken files, files waiting to be filed,
editing cache, Recently Removed; duplicates and Tidy up for any drive; what is running, with Stop), and its
folders. Everything done to a drive opens with the drive's **bar** on top (`head.php driveBar`): its name and
what can be done to it as tabs (Overview, Tidy up, File in, Rescue, Duplicates, Cache, Back up or Copy, only
those that apply), with a count where something wants you. Tidy up opened for a drive (`structure.php?drive=`)
starts there. A right click on a drive (Overview's cards, the left column) offers the same as a menu
(`driveMenu`). The archive is always among the drives, even before the helper has said which drives it sees.

**The Describe list follows moves** (`prepare.php prepare_follow`, from `moved.php follow_moves`, which every
move in Tidy up and File in goes through): a folder on it whose files moved is put where they went, with its
proxies' runs, its helper queue line and what is next. One moved before that is found again from the moves
written down in `_rushes/origin` (`prepare_find_moved`): its files are followed through every move, never
guessed by its name; with no such move its row says it is gone, folders of that name shown only as hints.

**What is happening now is one list** (`state.php happening`): Rushes' own job and what is asked behind it,
previews being made or next, describing (running, or folders with previews ready waiting their turn), and the
helper's copying and checking. The top bar (its line opens the whole list), Overview, Activity, a
drive's Health and the menu bar all read it, so none can say "nothing running" while another lane works.

**The side panels fold away.** The left column folds to its icons (its « button, or ⌘\); what wants you still
shows as a count on the icon, and each says its name on hover; remembered in this browser.

**Activity is a strip on the right edge** (`db/side.php`), with a dot while anything is running. A click opens it
over the page, so it takes no room from the work; its » button, a click outside or Esc closes it. It is never
remembered open. Until 0.15.6 it was a column a fifth of the page wide. In a window too narrow for the strip,
Activity is in the left column instead. **all** opens Activity in full.

### Overview

**What is happening, first:** the helper's work (a tidy-up, a copy) as a box with its bar and numbers, or
Rushes' own job in one line, or "Nothing running · last backup …". The top bar, this and the Rushes app
answer from the same two places, so they never disagree.

**Tiles** (only when there is something; files and sizes are on each drive's card, never one total):

- **Kept twice:** how much has a second copy.
- One tile for each thing that needs you. Pressing it is the button.

**Drives in Rushes:** one card per drive: the archive, each drive kept where it
is, and the backup's. A card shows what matters at a glance: its name and kind, how full it is, how much
is playable and described, and the one thing that needs you (files waiting to be filed), in colour. The rest
(files in Search, what it is for, how many videos) shows under the card on hover; all of it is on the drive's
page too, since a phone has no hover. A click opens the drive; a right click offers what can be done to it.
Until 0.15.7 a card also carried its buttons (**Remove from Rushes**, **Make this the archive…**, **Keep
playable and described**): they are on the drive's page. The three levels (`db/drive.php`):

| Level | Means |
|---|---|
| Searchable | its files are in Search by name |
| Playable | the share of its videos that play in Search: a preview (proxy) was made, or the original is light enough to play as it is |
| Described | the share of its videos the AI described (a row in `moments`) |

They are counted from the search database only, so an unplugged drive still
shows where it was, and kept 15 minutes (a new file list counts again at once).
A percentage is rounded down: 100% means every video.

**A drive's page** opens from its card:

- the three levels for the whole drive, each saying what moves it on;
- its folders, with files, size, playable and described for each; a folder opens
  to its own folders. On the archive, each folder has **Make previews and
  descriptions**, which puts it on Describe's list (previews first, then
  descriptions, one folder at a time, top to bottom);
- **Keep playable and described**, the drive's switch (on its card too). On,
  every folder of the drive that has videos goes on Describe's list by itself,
  a folder made later too; the shelf is taken a department at a time. Off until
  someone turns it on: a whole drive can be days of work.
  A folder on the list has **Do this first**; **Leave out** makes the switch
  pass a folder by, and **Put back** undoes it. Videos and their sound only.
  The switches are kept in `prepare-auto.json`, beside the list;
- in Health, how many previews could not be made (**See why**) and how many are
  not made yet in folders whose run is over (**Try again**: only those);
- on the archive, **N files waiting to be filed** (the switch passes these by until they are filed): what is in `ARCHIVE` (where
  copies land) and in top folders outside the shelf, with **Tidy up**
  (Reorganize). Rushes' own folders (`_rushes`, `PROXIES`, the bin) are not counted;
- its actions: **Find duplicates on this drive**, **Clear editing cache** (the
  archive), **Back up the archive… / Copy this drive…** (Copying, with it chosen),
  **Remove from Rushes** (a drive kept where it is);
- its own **Recently Removed**, with Delete All asking first, as everywhere.

**Previews of a drive kept where it is** are made too, from its page (**Make previews and
descriptions**, on the drive or any folder of it), and kept **on the archive**, the main drive:
`_rushes/previews/<the drive's ID>/<same path as on the drive>.mp4`. Nothing is ever written on the
drive itself. So they play in Search even when the drive is unplugged, with a badge over the player:
"Preview · the original is on <drive>, not plugged in". The drive is known by its volume's own ID, so
two drives with the same name never share previews. A folder of it waits on the Describe list until
the drive is plugged in. Made by the Rushes app on a Mac, where Rushes and its helper run together
(`can_preview_drives`); the helper describes from them as from the archive's (a `.from` note beside
them says where the drive was).

A folder's right-click in Tidy up's Finder columns has **Make previews and descriptions** too (the
archive, or a drive kept where it is): only the folders picked go on the list.

**Export descriptions** (a folder's right-click, and each row of Manage → Describe) writes one JSON
file of the folder and every folder inside it (`db/export.php ?what=folder`), read from the
catalogue, so it takes seconds:

- per clip: `path` (as the Mac sees it), `kind`, `duration_s`, `fps` as an exact fraction
  (`60000/1001`), `start_timecode`, `timecode_mode` (`DF` when its timecode is written with `;` at
  29.97 or 59.94, else `NDF`), `described` (false for a clip not described yet, still listed);
- per shot: `start_s`, `end_s` (the exact values: frame = round(seconds × fps)), `start_tc`, `end_tc`
  (for reading: from the clip's own timecode, or 00:00:00:00), `description`, `tags`, `themes`,
  `text_on_screen`, `shot_size`, `people`, `mood`; per line of speech, its times, text and language.
- a file described but not yet listed by Search (a folder just added) comes out too, from its
  description: its kind from its name, without a duration or frame rate.

The page counts the clips as they arrive ("N of M clips"), then offers a save window where the
browser has one (Chrome, Edge), else saves to Downloads. Nothing is written on the drive.

**Cards** say what is true right now, in plain words, with a button when there
is something to do:

| Card | When |
|---|---|
| The helper machine cannot see the footage any more | a copy is blocked because its source is gone |
| A copy stopped part-way | the helper was copying and has said nothing for 15 minutes |
| The NAS is not picking up jobs | the runner has been silent for 3 minutes |
| The archive is full enough to stop copying, or Running low on space | free space is below the floor, or below the warning |
| Search needs a check, will update again, is updating, or is ready to index | the catalogue's state. The last one has **Build the first file list**. |
| N cache files are taking up … | more than 100 cache files (**Look at them**: Manage → Cache) |
| … is waiting in Recently Removed | more than 1 GB there, as last measured (after a job that moves files, or the `holding` job). **Check it is safe**, or "safe" once checked. |
| Moving the old server over: d of n folders | a server's folders are listed but not all copied |
| The helper is not running | a transfer is waiting and the helper has gone quiet |
| Rushes stopped reaching the VIDEO share by itself | the breaker tripped (**Try again**) |
| Anyone on your network can download … | the daily private-file check found something |
| The database did not pass its daily check | the daily check failed |
| A helper that is not the paired one asked for work | in the last hour |
| N updates are waiting to be installed, or Installing … | updates in `_rushes`, with the start of each fingerprint (**Install it**) |
| The system scratch space is N% full | `/tmp` is 80% full or more |
| N files now exist only in the archive | the weekly copy count found originals gone |
| Everything is in order | nothing else is true |

**Below the cards:**

- **The helper row:** which computer, how it runs, when it was last heard from,
  and its switches (see [Stopping things](#stopping-things)), folded into one line that says which are
  off ("Switches · Off: Check copies", or "all 5 on") and opens.
- **The transfer:** progress, and what is moving now.
- **What runs by itself:** five rows (the runner, reaching VIDEO, looking for
  updates, the database copy, the helper), each with how often it runs, when it
  last ran, and whether it stopped. Updates have **Check now**.

**Activity** (a side column, and its own pane) lists what happened, newest
first, and shows the technical log.

**The sections say less, and keep everything** (0.15.10). On Describe, a folder's row has one button, the one
it needs now; the rest of what it can do is in its menu (⋯). Finished folders fold into one line that opens; a
folder that still needs something is never folded. "Described with an older version" is one line for the page,
with one button for every folder that has such files. The two tests are under Advanced. Copying starts with
From and To, the kind chosen explained under them. Editors' projects says its relinking in one line, the rest
behind the ⓘ.

Since 0.18.29 the top of Describe says what is worked on, how far it is and the day its previews are ready
(`drawTop`), then, in one amber line that opens, what needs a person (`prepNeeds`: one sentence for each kind, over
every folder; what Rushes tries again by itself is not among them). Folders not on the list are one of those
sentences; Not now leaves them out for a month (`prepare-notnow.json`). + Add folder is one window (`drawAdd`). The
list under it is one line a folder, with no marks. Before that:

Since 0.15.11 a folder on Describe is one line: a figure and a bar for each step, and one mark (⚠ and a count)
for what needs a look. A click on the row opens what was written on it before (the sentences, see why, when it
was checked on the disk). A problem is never hidden, only its explanation; "✓ done" is said only when nothing is left.

### Activity

What came in, what went out, what changed, and who did it, in plain sentences,
newest first (`db/activity.php`). Manage → Activity and the Rushes app's
Activity page tell the same story; both can show one kind at a time: **In**,
**Out**, **Changes**, **Checks**, **Problems**. The technical log stays one click
below, for when something is wrong: one log, `job.log`, with Rushes' jobs and the helper's work in the order
they happened (the helper's lines say `helper ·`), the same in Manage and in the Rushes app. A helper on
another computer keeps its own log there, and its progress still reaches every page.

It is two records read together:

- **What the copier did** (`ingest-history.tsv`): cards and drives copied,
  projects taken in from editors' computers, phone uploads, tidy-ups, copies
  checked, describing, a copy that stopped part-way, a share that dropped off.
  A card with nothing new on it is not an event.
- **What people did, and drives coming and going** (`activity.tsv`, appended
  one line at a time, the last 5,000 kept): a pull made, a pull downloaded
  (for Premiere, Final Cut or Resolve, as a list, or as a zip), a project sent
  from an editor's computer, an editor's computer added or removed, a switch
  turned (copying, describing, checking copies, reconnecting), a job asked for
  in Manage that changes something (duplicates or caches moved to holding, put
  back, previews), and, on a Mac, a drive or the archive's own drive unplugged
  or plugged in again.

**Who.** Rushes has one password, not accounts, so a name is asked once in
each browser, before anything else: "Who is using Rushes here?" over the page,
which waits behind it until a name is given (there is no Not now: a record of
who did what needs everyone in it). The name is kept in that browser (the
`rushes_who` cookie, on that computer or phone only) and goes beside what is
done from it; **Who?** (or your name) at the top asks again, with Cancel, and
so does the phone menu. Giving a name is itself a line ("Started using
Rushes on a phone"). The name also fills in "Your name" when making a pull and
uploading from a phone. Editors' computers are known by the name they were
paired with, and the Rushes app on a Mac by the name of whoever is signed in
to that Mac.

A typed name is not proof: anyone can type any name. It is for knowing who did
what in a team that trusts itself, not for keeping anyone out (Who can do
what). Editors' computers, which send work into the archive, are the ones that
are paired; personal sign-ins can come with Watchers on a server (ROADMAP).
Searches and the clips someone only looks at are not recorded.

Names are people's: `activity.php` gives them only to someone signed in, or to
the paired Rushes app, and `activity.tsv` is never handed to a browser
(`.htaccess`, `router.php`, and the daily check of both).

### Jobs and tools

At the end of Setup, folded, with the admin password and **Take everything with
you** above it (until 0.12.23 these were their own pane). Buttons for running
things by hand, each asking twice:

- Rebuild the file list;
- Rebuild search;
- Check Recently Removed;
- Measure free space;
- Plan proxies (counts what is missing, makes nothing);
- Test the video chip.

Below them: **Admin password**, to change it. It needs the current password,
and the new one must be at least 8 characters (a shorter one kept from before
still works).

**Take everything with you** (below the buttons) downloads, to the computer
you are on, what Rushes knows, in open formats:

- every file in the catalogue and what it is: kind, size, department, year,
  event, and from its proxy its size, frame rate, codec, length, camera clock,
  timecode, reel and camera (CSV);
- what describing found: every shot and line spoken, with its time (CSV);
- every pull, with its clips in order (JSON);
- where else each file exists, as last counted (CSV).

Each is read and sent as it goes, signed in only. Text a spreadsheet would read
as a formula is written with a `'` in front. The rest of what Rushes keeps is
already open files on the archive: the descriptions (`_rushes/analysis`, JSON),
the record of every copy and move (`_rushes/origin`), the copy proofs (ASC MHL).

A few jobs exist only for scripts and have no button: `reindex`, `holding`
(measures Recently Removed), `organize-undo`, and checking one folder or file
in Recently Removed. A page can start them only when signed in.

### Setup

Setup is a tree: each section is one line, closed, with how it stands (a green ✓ when it is done,
amber when something waits on it). The first one still to do opens by itself, marked **Start
here**, in this order: how media is organised, this archive, the archive's structure, the helper
(on a server), the admin password. Opening one section closes the others, and Archive structure's
four parts (what the top folders are and where they live, the list, folders not in the plan, how
a shoot is named) open the same way inside it. Each section saves with its own **Save**, and folds
back to its line; the next one still to do then opens. A link to a section (`/setup.php#password`,
`#plan`, `#tools`) opens it. **Tools** at the end: the admin password, Take everything with you,
and Jobs and tools.

- **01 How media is organised:** bring everything to one place, or leave media
  on its own drives: then 03 lists **the drives** Rushes looks after where they
  are ([Drives that come and go](#drives-that-come-and-go); on a Mac).
- **02 This archive:**
  - its name;
  - where it lives on this machine;
  - the address people open Rushes at. This is filled in from the address you
    opened Setup at. If it is a number that can change, Setup says so, tries
    the machine's own name (`<name>.local`) from your browser, and offers
    **Use the name**.
- **03 Where footage comes from** (or **The drives**, when media stays on its
  own drives): add a drive or folder (picked from what the archive machine or
  the helper actually sees, never typed), rename one, or remove one. For a
  drive kept where it is, each line also says whether it is plugged in (or
  since when not), and what is on it: files and size, footage, editing
  caches, copies (from the last duplicates scan) and what waits in its
  Recently Removed.
- **04 Helper:**
  - **built in**, or **external** with its name, and where it sees the archive;
  - whether it is running, and how many drives it sees;
  - for external: pairing (see [Pairing](#pairing-one-helper-only)) and how to
    install Rushes Helper. That means the download button, or a Terminal command
    to paste (`curl … ?install | sh`) and its remove command. For Windows, a
    Command Prompt line.
  - for built in: a warning if the archive machine has no Python.
- **05 Duplicates: which copy is kept:** this archive's own folders whose
  copies are never kept, and its card-dump folders, one name per line (see
  [Duplicates](#duplicates)).

Opening Setup lists the shares on the archive machine.

**In the code:** `db/admin.php`, `db/rail.php`, `db/state.php`, `setup.php`, `db/export.php`.

---

## The Mac app: Rushes

**Its name.** Until 0.12 the Mac app was called **Rushes Helper**: it only
copied footage, for a Rushes on a NAS. Since it can hold Rushes itself, it is
called **Rushes** (`mac/build.py`), with an ID of its own, `org.rushes.app`, so
macOS lists it as Rushes everywhere (Full Disk Access, Login Items). That
means macOS asks for its permissions once more. Opened where an older Rushes
Helper was set up, it takes its place by itself (`was_helper()`, then the usual
Installing): Rushes Helper's background service (`org.rushes.helper`) is
stopped and its plist goes to the Trash (`retire_old_helper()`), `Rushes.app`
goes into Applications with the same settings, and an old `Rushes Helper.app`
there, or in the Mac's own Applications folder, goes to the Trash. Its entry in
Full Disk Access can then be taken out with −. Below, "Rushes Helper" or "the
helper" is the part of this app that copies. **Rushes Watcher** is the
separate small app for editors' computers.

**Its window.** Once set up, the side panel is a menu of pages, like System
Settings: **Overview** (running or not, the archive, three numbers, what it is
doing, the last few things that happened), **Activity** (below), **Work** (its
switches), **Archive** (where the footage lives, Show in Finder, Change…, and
Remove at the bottom), **Other devices** (letting phones and computers in, the
editors' computers with when each was last heard from, and pairing, for a
Rushes on a server) and **Help** (updates, diagnostics, asking for help, no
support access). **Open Rushes** is the one coloured button, at the top of the
side panel, and waits ("Starting Rushes …") until Rushes answers. There is no
row of buttons at the bottom: the window is closed with its red dot. While
setting up, the side panel shows the steps instead. Rushes Watcher's window
has the same shape, with Overview, Activity, Work and Help.

**One copy, one window.** It comes as a disk image (`Rushes 0.12.2.dmg`): drag
Rushes onto Applications. It runs from wherever it was put (Applications, or
Applications in the home folder); opened from somewhere else (the disk image,
Downloads), it puts itself in Applications, or in the home folder's
Applications on a Mac where the person cannot write to Applications
(`_home_app()`). A copy the background service ran before, anywhere else, goes
to the Trash when it is set up (`other_copy()`), so there are never two. Opened
again while its window is open (Finder, the Dock, the menu bar, another copy),
the open window comes to the front instead of a second one
(`window_already_open()` in the launcher).

Rushes Helper is a Mac app with its own Python inside. Opened from Finder, it
shows one window. Started by macOS in the background, it runs the helper, and
shows its icon in the menu bar. Rushes Watcher, for editors' computers, is
built the same way from the same launcher and window (`mac/build.py watcher`),
and carries only its own work (`rushes_watcher.py`); neither app carries the
other.

### Rushes on this Mac

When the archive is a drive this Mac sees (an external drive, a server share,
a folder on one), Rushes itself runs inside Rushes Helper: no NAS, no server.
In **Where Rushes is**, press **Choose the drive…** instead of typing an
address, and pick the drive or folder in the window macOS opens.
A Rushes Helper already set up against a Rushes elsewhere (a NAS) gets there
with **Where Rushes is…**, at the foot of its window: the same step, where
**Cancel** goes back. `pick_local()` in `mac/rushes_helper.py` then:

- refuses a system folder, the whole startup disk, or anything that is not a
  folder (`archive_ok()` in `app/runner.py`);
- puts the pages that came inside the app into
  `~/Library/Application Support/Rushes/web`, the web folder (`pages_in()`:
  only the pages; settings, the database and the lists there are never
  replaced, and the app puts its pages in again each time it starts, so an
  updated app brings its pages with it);
- writes `settings.json` there: the archive, the web folder, the address
  (`http://127.0.0.1:8642`), the helper built in, Recently Removed
  `_duplicates` on the archive;
- pairs the helper with this Rushes (`helper-id.php`): they are the same app;
- writes `local.json` beside it (the archive, the port, other devices on or
  off), and carries on to Installing as usual, without downloading anything:
  the helper's code is inside the app.

**What runs.** The background helper starts Rushes beside itself
(`rushes_helper.py --server`, its output in `~/Library/Logs/Rushes/server.log`)
and Rushes stops with it: Rushes runs while Run in the background is on.
`server()`:

- runs PHP's own web server (a copy of PHP inside the app, one for each kind of
  chip) on the web folder, eight requests at a time. Every request goes
  through `app/router.php` first, because that server does not read
  `.htaccess`: hidden files and the private files `.htaccess` lists are
  refused, and only what a browser needs is handed out (pages, styles,
  scripts, pictures), with the files the helper reads (`settings.json`,
  `rules.json`, the file list `manifest.tsv` and a tidy-up's plan
  `tidy-….tsv`); never the database, the other lists, the logs or code.
  **What people send in is never run or handed out** (0.13.55): everything under `inbox/` (a phone's
  upload, an editor's delivery) and `watchers/` is refused, and PHP runs only where Rushes' own pages are,
  the top and `db/`. Before, a file uploaded with a name ending in `.php` could be opened by its address
  and ran as code on the Mac. The check holds in any case of letters, for a folder (its `index.php`) and
  for a script named in the middle of an address (`tests/test_router.sh`). On a NAS the web server's own
  `.htaccess` in the inbox does this.
  PHP's errors go to `php-errors.log` in the web folder;
- starts it again within 10 s if it stops, and when other devices are turned on
  or off;
- once a minute, does the runner's everyday work (`Runner.minute()` in
  `app/runner.py`): it writes `runner-alive.txt`, the archive's free space
  (`disk.txt`), the load (`load.txt`); asks for the search update
  (`import.php?part=web`, then `?part=video`); copies the database onto the
  archive once a day (`_rushes/db-copies`, one per weekday); once a day asks
  its own web server for the private files (`exposed.txt`); trims logs past
  5 MB; and does the jobs asked for in Manage (below).
  A new archive's first file list is made by itself, so Search has it within
  a few minutes of setting up; after that, as on a NAS, the list is rebuilt
  when asked (Manage → Jobs and tools).
  The jobs: **Rebuild the file list**, **Try again**, the duplicates jobs
  (the scan is done here, in Python: see [Duplicates](#duplicates); the plan,
  the move, putting back and the check are `dedupe.sh` and `verify.sh`, as on
  a NAS, written so they run with a Mac's own tools too), and the editing
  caches ([Editing caches](#editing-caches)). After anything that moves files,
  the file list is made again and Recently Removed measured. Proxies are
  not made on a Mac yet, and the old layout's undo has nothing to undo there:
  each such job is written in the log as not done.
- Every touch of the archive has a time limit (20 s; the search update 2 min,
  the database copy 10 min). Three that do not answer in a row stop it
  touching the archive until **Try again** in Manage, as on a NAS. Walked away
  from is not finished: the operation may still happen when the drive answers.
  So until it does, the same thing is not started again beside it (which would
  pile work onto a stalled drive), and each time it would have been, that
  counts as one more time the archive did not answer (`v()` and `pending` in
  `runner.py`; the helper's own `within()` does the same).
- **The file list** (`manifest.tsv` and `index.txt`) is one walk of the archive.
  macOS's own folders on a drive (`.Trashes`, `.Spotlight-V100`, …) and
  `@Recycle` are left out; symbolic links are not followed; a name with a tab
  or a line break is left out and counted. A folder that cannot be read means
  the list is not replaced, and a list less than half the last one is kept
  aside (`manifest-rejected.tsv`) instead of replacing it.

**When the archive drive is unplugged.** Rushes itself (its pages, the
catalogue, the database) lives on the Mac, in the app's folder, not on the
drive. So Rushes keeps working: Overview says first that the drive is not
plugged in (and stops saying anything about its free space, which is from
before), Search answers from the last list and marks each of its files
**not plugged in**, and the minute's work, the helper, duplicates, caches and
tidy-ups touch nothing on it and wait. Plugged in again, everything carries
on by itself; nothing is lost and nothing half-done is left.

**Opening it.** **Open Rushes**, in the window and in the menu, opens Search in
the browser, at `http://127.0.0.1:8642`. Until Rushes answers there (it is
starting, or Run in the background is off), the button says **Starting Rushes …**
and does nothing (`local_up()`).

**What the pages say on a Mac** (`on_mac()` in `db/config.php`, from
`archive.runs_on` in `settings.json`): Overview names Rushes Helper, not a NAS
or its scheduler, when the minute's work goes quiet; Setup shows this Mac's
address and the helper as Rushes Helper itself, without the NAS's choices;
there is no looking for new versions in `_rushes` (pages and code come with
the app). Free space: a NAS's floor (5 TB) would stop a laptop drive at once,
so Setup writes the drive's own: copying stops below 2% free (20 GB to
500 GB) and Overview warns below 5% (50 GB to 1 TB), each changeable in
`settings.json` → `limits`.

**Other devices** (a phone, another computer, over the office network or
Tailscale) are off at first: Rushes answers this Mac only. **Let other devices
open Rushes**, a switch in the window and in the menu, opens it to the network
at `http://<this Mac's name>.local:8642`, and then:

- while Rushes' password is still the first one, other devices are refused
  and told to set a new one in Manage;
- after that, every page asks them for that password first (the Manage
  password: one password, as in [Who can do what](#who-can-do-what)). Signed in
  stays signed in for a month on that device;
- except the three doors editors' computers use (`db/helper.php`,
  `db/pair.php`, `db/watcher.php`), which check their own: Rushes Watcher's
  paired ID, the six-digit pairing code, or the password. So an editor's
  Rushes Watcher can pair with a Mac's Rushes and deliver to it, while other
  devices are let in. The helper is this Mac's own (paired at setup), so any
  other helper is refused;
- the private files stay private, signed in or not.

`tests/test_router.sh` checks this door.

### Each drive asked on its own

A drive plugged in that Rushes does nothing with yet is listed under
Overview → **Also on this Mac** (one line naming them, which opens), with the three things it can be:

- **Add to Rushes** (kept where it is; called Search it where it is before 0.13.30): its files are listed and found in Search by
  name; nothing on it is moved or changed (a source with `how: in_place`).
- **Copy into the archive…:** Copying opens with it as From.
- **Make it the archive…:** see below.

A drive that is a place to copy from has **Add to Rushes, where it is** on its
card too; Setup 03 shows and changes each drive's answer. A drive added
before it was asked follows Setup 01, which is now only that default
(`source_in_place()` in `db/config.php`, `drives()` in `runner.py`).

### Changing the archive

One action, on the drive's own page (for a drive in Rushes) or its row under **Also on this Mac** (for one
that is not): **Make this the archive…**.
It asks what the archive now becomes, and asks once more, in a box of its own, before it happens:

- **A drive Rushes still reads:** it stays in Search, where it is.
- **Where the archive is backed up:** Copying → Back up is set to copy the
  archive onto it (`Rushes backup`), off until it is started; what is on it
  now stays. It has to be plugged in.
- **Nothing:** its files leave Search; nothing on it is touched.

Every place that knows the archive switches at once: `settings.json`
(`archive.local`, its label, and the helper's view of it), which the pages,
the minute's work and the Mac app's window all read; the helper restarts
itself with it between steps (`follow_archive()` in `ingest.py`, as it
follows a new address). The new archive is listed straight away
(`ACTION=reindex`, `NEW_ARCHIVE=1`, and `archive-moved.txt` until its first
list is in): its list is not refused for being smaller than the old
archive's, or empty, and Search counts the old list only where
it still looks. Nothing on either drive is moved, copied or deleted. The
new drive has to be writable: the archive keeps its records there
(`_rushes`).

Which drive is the archive is Setup's answer, not a guess: a drive that
once was the archive keeps its `_rushes` folder, and the helper reports
that (`rushes` in `helper_volumes()`), but it is an ordinary drive once
another one is the archive. Setup → This archive and the Mac app's Archive
page show the archive and say where to change it; on a Mac neither has a
picker of its own. Only for Rushes on a Mac: a server's archive is set in
Setup. Copies or a backup that went onto the new archive's drive are turned
off, and a backup onto the old one replaces any other (both said).

**In the code:** `db/backup.php` (`make_archive`, `source` with `how`),
`db/admin.php` (`mkPanel()`, `drawDrives()`), `runner.py`
(`build_manifest(moved)`), `db/sync.php`, `ingest.py` (`follow_archive()`).

### A share that dropped is connected again

macOS does not connect a network share again by itself when it drops (the Mac asleep, Wi-Fi or a VPN
changing, the server closing idle connections). While the archive is on a share, Rushes notes which
one, from the list of mounts (the runner every 5 minutes, `share_noted()`; the Rushes app too,
`share_of()`), in `shares.json`.

When the archive is away, **the runner asks macOS to connect it again** (`reconnect()` in runner.py:
AppleScript's `mount volume "smb://…"`, the way Finder does), every minute for ten minutes, then every
five, until it is back. macOS uses the password saved in its Keychain; Rushes never sees a password.
The share it noted is said once in the technical log ("VIDEOS is on the share smb://…"). Each try is in
the technical log; the Rushes app's Overview says "Rushes is connecting it again by
itself: tried 3 times since 23:57 … last at 23:59: <macOS's reason>"; Activity says when it is back
("VIDEOS dropped and Rushes connected it again"). With no password in the Keychain, macOS may ask
for it in its own window. A share disconnected on purpose is connected again too, within a minute:
quit Rushes to keep it off. **Connect again** on Overview asks for the same thing at once.
Rushes never unmounts or ejects anything.

### A folder of photos

For a shared folder people save pictures into, by hand, without Rushes (a photo gallery on a server). Since 0.17.0.

- **Adding it:** Manage → Overview → **Add a folder of photos**: the folder's whole path on a drive or share
  (`/Volumes/…`; in Finder, right-click the folder holding ⌥ → Copy as Pathname). It is kept like a drive
  "where it is" (a source with `how: in_place` and `photos: true`; `db/backup.php` `action=folder`): never the
  archive, a part of it, or a place already in Rushes. Nothing in it is ever written, moved or changed.
- **Its own list:** it is listed by itself, without walking the archive or the other drives (`runner.py`
  `build_manifest(only)`: the rest of the file list is the last one). Its card is on Overview with the drives.
- **Every night**, from 1 am or when the Mac next wakes, the runner looks at it again (`photos-looked.json`
  keeps the day). Activity says what changed. A photo deleted from it leaves Search (`manifest-only.txt` tells
  `db/sync.php` which folder's list is whole and new). **Look now for new photos**, on its page, asks for the
  same at once. "Search updated …" stays the date of the last whole walk.
- **Its photos are described**, the one place still images are (`analyze.py --stills`, given by the helper for
  the folders `helper.php?control` names). It is on the Describe list by itself, read from its originals
  (`prepare_photos()`), and asked for again when a look changed its list: describing walks past what is
  described and takes what is new. Pause and Only at night hold for it as for any folder.
- **Faces** are found in its photos by the same step as everything else (People).
- Two folders on the same volume keep two lists (`drive_key()`: the volume's ID and the folder's place in it).
- On a network share (0.17.2): a share has no volume ID, and its stand-in changes at every mount, so the place
  is known by its path and its key is its place in Setup. When its share drops, the runner asks macOS to connect
  it again (`reconnect_drives()`, the share's address kept in `shares.json` while it is connected); **Not
  connected** on its card asks at once.

### Drives that come and go

For a person whose footage lives on several drives that are not all plugged
in at once (each kept where it is: see above; Setup 03 lists them).
Done by Rushes on a Mac (`runner.py`); a NAS's runner does not list drives
yet.

- **Known by its own ID**, not its name: on a Mac the volume's UUID
  (`diskutil`), kept in `drives.json`. A drive plugged in under another name
  (or as "Films 1 1") is found by its ID, and another drive that takes its
  name is not taken for it (`drives()`).
- **Listed where it is:** each **Rebuild the file list** walks the archive and
  every drive that is plugged in, and keeps each drive's own list
  (`drives/<ID>.tsv`). The file list is the archive's and every drive's
  together, so Search covers all of them at once.
- **While a drive is away,** its last list is used: its files stay in Search,
  marked **on <drive> · not plugged in**, and the file's details say to plug
  it in. Pulls are made of archive files only, for now.
- **When it comes back** (or is just added, or turns up under another name),
  the minute's work notices and lists everything again by itself.
- **Duplicates:** the scan reads only drives that are plugged in. Copies
  within one drive are moved aside within that drive, into its own
  `_duplicates`, never from one drive to another (Manage → Duplicates →
  **Where**: the archive or a drive, each with its own plan, moves, check and
  Recently Removed: `dedupe-plan-<ID>.tsv`, `dedupe-moves-<ID>.tsv`,
  `verify-result-<ID>.tsv`, `holding-kb-<ID>.txt`). The same file on two
  drives is often the only backup: it is counted (`dup-across.txt`,
  `dup-summary.json`), said in Duplicates, and left alone.
- **Caches** on a drive that is plugged in go into that drive's own holding
  folder, or are deleted on a person's own drives, as on the archive.

**In the code:** `runner.py` (`drives()`, `build_manifest()`, `scan()`,
`root()`, `volume_id()`), `db/config.php` (`drives_seen()`,
`catalogue_roots()`, `drive_of()`, `drive_key()`), `db/sync.php`,
`db/search.php` and `db/find.php` (the drive on each result), `setup.php`
(`drive_report()`), `db/dupfolders.php` and `db/admin.php` (Where).

### Always in sight: the menu bar icon

While either app works, its icon is in the menu bar, the way Tailscale's is.
**No icon, nothing running:** if the Mac cannot show the icon, the work is
stopped, and its log says why (it tries again in 10 minutes).

**One icon, however many Rushes apps a Mac runs.** A Mac that is both the
helper and an editor's computer runs Rushes Helper and Rushes Watcher, each
doing its own work, but the menu bar has one Rushes icon: the Helper's, with a
section for each app (RUSHES HELPER, RUSHES WATCHER), each with its own state
and switches, Open Rushes once, and **Quit Rushes Helper and Rushes Watcher**.
The Watcher hides its own icon while the Helper runs, and shows it again if the
Helper stops, so there is always exactly one. (Rushes itself on a Mac, later,
joins the same menu as a third section.)

- **The icon says the state at a glance:** a film strip when idle, turning
  arrows when the helper is working (an eye when the Watcher is watching, an
  arrow up while it sends to Rushes), a pause sign when paused, a warning
  when it needs you (stopped by itself, not paired), and a crossed signal when
  it cannot reach Rushes. Its tooltip says the same in words.
- **The menu** shows what it is doing now (with how far), the last few lines it
  wrote, and **every switch someone changes day to day**: for the helper, Copy
  footage, Describe footage, Check copies, Reconnect network drives (ticked when
  on; they are Rushes' switches, so they wait while Rushes cannot be reached);
  for the Watcher, Watch projects. A switch acts at once and is turned back the
  same way; what it did is said at the top of the menu.
- Then the Rushes it talks to, **Open Rushes**, **Show the log**, **Collect
  diagnostics**, **Ask for help…**, and **Open Rushes Helper…** (or Watcher):
  the window, for anything that cannot be undone. Remove, and pairing, are only
  there, and the window asks twice.
- **Quit** stops it, like turning off Run in the background: it stays off,
  also after a restart, until it is turned on in its window.
- The menu is drawn by the launcher (`launcher.c`) from what a second Python
  process says, on this Mac only (127.0.0.1, behind a random key). It asks that
  process every 3 seconds; that process asks Rushes only when the menu is
  opened, and otherwise every 30 seconds, for the icon. The Watcher's state is
  on the Mac itself (`now.json`), so its icon asks Rushes nothing.
- Opening the app from Finder while it runs opens its window, as an instance of
  its own.

### The window

**The window** is a page served on this Mac only, behind a random key. If the
app cannot open its own window, the page opens in the browser instead. What Rushes
says (pairing, switches, what the helper is doing) is asked in the background
every few seconds (`ask_rushes()`), so the window and the menu never wait on a
Rushes that does not answer; until the first answer they say "Asking Rushes …".

**Setting up**, the first time:

1. **Welcome**, then **Where Rushes is.**
   - It guesses the address from where the app was downloaded from, or from the
     clipboard if it holds one.
   - Its first try at the address makes macOS ask about Local Network. If that
     is refused, a step explains how to allow it.
2. **Installing:**
   - it copies itself into `~/Applications` (replacing an older copy, and removing
     macOS's "downloaded from the internet" mark);
   - it downloads the helper's code from Rushes, and installs it only if every
     file is the one listed in a release signed with the Rushes release key
     (checked with the `release.py` inside the app);
   - it sets up the background service.
3. **Full Disk Access.** It shows where to turn it on, and moves on by itself
   when it is on. **Later** leaves it for another time.
4. **All set.**

**Every day after that**, the window shows:

- **The state:** running, paused, stopped, or stopped by itself (with **Try
  again**).
- **What it is doing,** from Rushes. If an action did not happen, it says why.
- **Pairing,** with a box for the six numbers, when this Mac is not the paired
  one.
- **Switches:**
  - Run in the background. Off stays off, even after a restart.
  - Copy footage.
  - Describe footage.
  - Check copies.
  - Reconnect network drives by itself.
- **Diagnostics:** one text file on your Desktop, shown in Finder. It holds:
  versions, the Rushes address, the switches, whether Full Disk Access is on,
  the names of the drives the Mac sees, the fingerprints of the helper's code,
  what Rushes says the helper is doing, and the recent logs. It holds no footage,
  and no passwords are written to it on purpose; read it before sending it to
  anyone. Nothing is sent.
- **Ask for help:** saves the diagnostics, and opens a new GitHub issue in your
  browser.
- **Support access: None.** There is no way for anyone to connect to this Mac
  through Rushes Helper.
- **Show the log** (opens Console), **Open Rushes**, **What it is made of** (the
  credits) and **Remove…**.

**The background service** starts at login and starts the helper again if it
stops (macOS waits 30 seconds between tries). If the helper's code is missing, it
downloads it from Rushes first, checked as in setup; if Rushes cannot be reached,
it tries again after 1 minute, then 5, then every 15. The Mac is kept awake, though not its
screen, while a copy or describing runs.

Pairing, and Full Disk Access being turned on, restart the background helper at
once, so it picks up the change. A copy in progress stops, and resumes as after
any stop.

**In the code:** `mac/rushes_helper.py` (`Window`, `serve()`, `install_service()`,
`service()`, `guess_url()`, `fetch_files()`, `diagnostics()`, `ask_help()`,
`pair()`, `stop_service()`), `mac/launcher.c`.

---

## What runs by itself

Rushes follows these rules for anything that repeats:

1. **Nothing to do, do nothing new.** An idle minute starts no work, and copies,
   moves and describes nothing. (It still measures free space, says it is alive,
   and the helper glances at the top of each network share every 10 minutes.)
2. **Every step has a time limit.** A step that cannot finish is abandoned and said.
3. **Never two at once.** If the last run is still busy, the next does not start.
4. **Failing slows down, or stops.** There are two cases:
   - **Asking Rushes,** which harms nothing, backs off: 20 s, 1 min, 5 min, then
     every 15 min. It never stops, so a laptop that leaves the office carries on
     when it is back.
   - **Touching a share** that does not answer is abandoned. After three in a row
     it stops, says so, and waits for a person to press **Try again**.
5. **Visible.** Overview → What runs by itself, and Activity.
6. **Pages ask only while someone is looking,** and ask less when the archive is
   slow.

### The runner, every minute

In this order:

1. **STOP:** if a file called `STOP` is in the web folder, it does nothing at
   all.
2. It writes the time to `runner-alive.txt`.
3. If the last minute's run is still busy, it stops here.
4. It reads whether copying is paused, and whether VIDEO has stopped answering.
   Below, "if VIDEO may be read" means neither is true.
5. If VIDEO may be read, it measures free space (`disk.txt`).
6. If the machine's scratch space (`/tmp`) is smaller than 256 MB, it mounts it
   again at 256 MB. It notes how full it is.
7. It asks its own web server whether the helper is built in. If it is, and is
   not running, and VIDEO may be read, it starts it.
8. **Proxies:** if a prepared folder needs proxies, nothing else is being made,
   and VIDEO may be read, it starts making them.
9. **Updates:** if someone pressed **Check now** or **Try again**, an install
   just finished, or there is no list yet, and VIDEO may be read, it looks in
   `_rushes` for waiting updates.
10. **The jobs** you asked for, in order, if no job is running already (one at
    a time).
11. **The upkeep,** whether or not a job is running, so a job that takes hours
    (a duplicate scan) never holds it up. It has its own lock, so it never runs
    twice at once:
    1. logs that only grow are trimmed (see [What Rushes deletes or
       moves](#what-rushes-deletes-or-moves));
    2. **the catalogue update,** from the web folder;
    3. **then, if VIDEO may be read, the look at VIDEO:**
       - new descriptions into search;
       - the prepare list's proxy check (each folder's proxies are looked for at
         most every 10 minutes);
       - queueing the next folder for proxies or describing;
    4. **the database copy** onto VIDEO, if there is a new one;
    5. **once a day,** the private-file check;
    6. **once a day,** editors' project folders moved aside, and any **Bring it
       back** within a minute (see [Projects in and out](#projects-in-and-out)).

A lock left by a run that was killed is taken over, and said in the log.

**The time limit** works like this. Every automatic touch of VIDEO above (free
space, updates, the look at VIDEO, the database copy) is started in the
background and abandoned if it has not answered in time: 20 seconds, two
minutes for the look at VIDEO, ten for the database copy. It is never waited
on, because a process stuck on a dying disk cannot even be killed. After three
in a row (a minute with no stall at all, upkeep included, starts the count
again), the runner stops touching VIDEO by itself. Overview shows "Rushes
stopped reaching the VIDEO share by itself", with **Try again**.

Proxies, once started, and the jobs you ask for (duplicates, tests, rebuilds),
run without this limit, and still run while copying is paused. The one
exception is installing an update: its copies go through the limit.

### Rushes, while someone is looking

- The top bar asks every 5 seconds what is happening. Manage asks every 4
  seconds, plus every 10 seconds about describing. Ingest asks every 5 seconds.
- A hidden tab asks nothing. After a slow or failed answer, the wait doubles,
  up to a minute, and the top bar says "the archive is slow". A question with no
  answer in 20 seconds is given up.
- These repeating questions read only the web folder, never the archive share.
  Some things a person opens or presses do read the archive once:
  - opening Setup or Reorganize;
  - opening the tidy-up;
  - adding a folder to the prepare list, or reordering it;
  - Premiere relinking;
  - a still in search, or playing a proxy;
  - a zip download;
  - downloading the helper's code or Rushes Helper.

  And while the helper copies or tidies, Rushes checks each file it reports is
  really there (every 10 seconds at most), outside the runner's time limit.

### The helper

| What | How often | Touches the archive? |
|---|---|---|
| Asks Rushes for work, and for the transfer's saved progress | every 20 s; if Rushes does not answer, 20 s, 1, 5, then every 15 min | no |
| Asks for Pause, Try again now, skip | at most every 5 s while waiting | no |
| Says what is plugged in (its heartbeat): the computer's name, its system, its version, whether describing is installed, and every drive it sees with its size, free space and top folders | every 20 s | no |
| Looks at local drives and cards | every 20 s, not while paused or stopped | local drives only |
| Looks at network shares (the archive, servers) | every 10 min, within 10 s; never searched for cards | yes, briefly |
| Is the archive there? Are the sources there? | only when there is work, within 30 s | yes |
| Remembers where network shares live (for reconnecting) | only when there is work, at most every 5 min | yes |
| Checking copies | when there is nothing to copy, a few minutes at a time | yes, reading |
| Describing | when a folder is queued | yes |
| Sends its status | when it changes, at most every 2 s while working | no |
| Sends files it copied to search | every 10 s while working, backing off to 5 min | no (Rushes checks each file) |
| When it starts: sends Rushes its copy history and section list (not while paused or stopped) | once | yes, reading, within 30 s |
| Looks for a new version of its own code | when Rushes' answer about the queue says it changed, between jobs | no (asks Rushes) |
| Looks for a new address for Rushes | every 5 min | no |

**A new address:** if Setup gives Rushes a new address and that address answers,
the helper moves to it. It also moves after three failed tries, if another
address it knows answers. It takes its saved progress with it (renaming its
`transfer-*.sqlite` files), saves the new address for Rushes Helper, and
restarts itself.

**Stopped by itself:** if a share does not answer within 30 seconds three times
in a row, or a file being copied or checked gets no data for 10 minutes, the
helper stops touching shares. It says so in Rushes Helper
("Stopped by itself", with **Try again**) and on the pages ("helper stopped ·
press Try again"). **Try again now** in Manage also clears it.

**Rushes Helper's window,** while it is open, asks Rushes three questions 1.5
seconds after each answer: the switches, the state, and pairing.

**In the code:**

- the runner: `runner.sh`, top to bottom (`v()`, `may_v()`, `survey()`,
  `takelock()`, the job loop, `upkeep()`, `importv()`, `dbcopy()`);
- the server: `db/import.php` (its two halves), `db/prepare.php`
  (`prepare_advance()`);
- the pages: `head.php` (`every()`, the wrapped `fetch`);
- the helper, in `ingest.py`:
  - `watch()` (the main loop), `control()`, `wait()`, `backoff()`;
  - `report_forever()`, `look_forever()`, `volumes()`;
  - `within()`, `stall()`, `stopped()`, `check_due()`, `fed()`,
    `watch_feeding()`, `trim_own_log()`;
  - `update_self()`, `learn_where()`, `rushes_elsewhere()`, `move_to()`,
    `remember_shares()`;
- `transfer_state.py` (`flush()`);
- What runs by itself: `db/state.php` (`$repeats`).

---

## Stopping things

| You want to… | Do this | What it stops |
|---|---|---|
| pause copying | Manage → **Pause copying**, or Rushes Helper → Copy footage off | The helper starts nothing new and stops the current folder at its next safe point. While paused, copying touches no share, no drive is looked at, and the runner leaves VIDEO alone. Nothing is lost. |
| pause describing | **Pause describing** (Manage → Describe, the helper row, or Rushes Helper) | The describing lane only. Files already described are kept. |
| pause checking | **Pause checking** (Manage or Rushes Helper) | Checking copies only, after the file it is reading. |
| stop the helper on a Mac | Rushes Helper → **Run in the background** off | It stops now and does not start at the next login. |
| stop everything on the archive machine | Manage → Overview → **Stop Rushes on the server** (beside Pause copying; also on the runner's line in What runs by itself), or put a file called `STOP` in the web folder | The runner does nothing at all, every minute, until **Start** (or the file is removed). What it is in the middle of finishes; the pages keep answering. |
| skip one folder | Overview → **Skip** (offered when a folder has stopped for 3 minutes) | That folder is taken out of the transfer and the work list. |
| (nothing: a restart) | An update or a restart of Rushes while a job runs | The job stops where it is. When Rushes starts again it notices (`job-pid.txt`: the job's process is gone), says in Activity that it did not finish, and the job can be asked for again. |
| stop the job running now | **Stop** in the top bar (any page), on Rescue's strip, or on the drive's Health | Offered for jobs that stop between files (Look for broken files, Rescue, Delete All): it finishes the file it is on and stops; the rest stay as they were. |
| look again now | **Try again now** | The helper stops waiting and looks again. It also clears "stopped by itself". |

**A drive's page (0.18.14).** `#pane-drive` in `db/admin.php`, drawn by `loadDrive()`: a card (`dvSub`, `dvFull`:
how full, red from 90%; `dvNext`: one next step, now only "nearly full → Bring in"), Recently Removed when it holds
something (`rrDrive`), its settings as rows (`dvSet`: a state, a switch or a short button, each with a sentence),
Health, Folders folded (the three levels of the folder open are inside), and the rare actions in the menu under ⋯
(`dvMore`, `dvActs`). A button is one to three words; the sentence beside it explains.
0.18.15: the name is said once (the drive's bar; `.head` is hidden on this pane); Health is a badge on the card
(`dvBadge`) and its box shows only when something needs a person; In Search is a switch (off = `unsource`); the
menu has Read again (`backup.php action=look`, now for any drive: a `reindex` job for that drive alone), and the
card offers it when the list holds more bytes than the drive does. The page counts again when `archive.imported`
moves, and takes the drive's room and counts from each refresh of the page's state.

**Buttons that start a job (0.18.13).** A button marked `data-job="<job>"` is held grey, with its
`data-doing` word, while that job is running or waiting its turn (`lockJobs()`, `jobsOn()` in `head.php`; the
page tells it which jobs are on at every refresh, and `jobsWatch()` applies it again after every redraw).
`tests/test_job_buttons.js` proves the rule and fails when a page starts a job from a button without the mark.

**How buttons ask (0.18.10).** One press does it. Until then every button that
started work or moved files turned into "Sure? …" and wanted a second press:
the row jumped, and the question made a person doubt a press they meant. What
Rushes does can be undone (Recently Removed and its Recover, Put back, a name
taken off, a list changed back), so it needs no question.

Only what cannot be undone asks, in a box of its own in the middle of the page
(`askFirst()` in `head.php`, a `<dialog>`): **Delete All** in Recently Removed,
**Stop proxies**, forgetting an editor's computer, pairing a helper over the
one paired, making another place the archive, and deleting a pull. The box says
what will happen and names the action on its button; Cancel, Escape or a click
outside leaves everything as it was. The button pressed never changes.

**In the code:** `db/helper.php` (the switches), `db/config.php`
(`helper_control()`), `head.php` (`askFirst()`; `sure()` is kept, always yes), `db/admin.php` (`drawHelper`),
`ingest.py` (`control()`, `watch()`, `describe_lane()`, `check_some()`),
`runner.sh` (`STOP`, `PAUSED`), `mac/rushes_helper.py` (`stop_service()`).

---

## Updates

There are four kinds of update, and they work differently.

**Scripts the runner uses** (`runner.sh`, `proxy.sh`, …) run with full rights,
so they always wait for a person:

1. Put the new version in `_rushes/scripts/` on the archive.
2. Manage → What runs by itself → **Check now**. Within a minute, Overview lists
   what is waiting, with the start of each file's fingerprint, so you can check
   it is the file you put there.
3. Press **Install it**. Everything on the card is installed
   together. The runner installs exactly the files listed: it checks the
   fingerprint of each copy it made, and refuses a file changed since.

**Pages** work the same way, through `_rushes/deploy/`.

- Only `.php`, `.html`, `.js`, `.css` and `.json` files are accepted, plus
  `favicon.ico` and `apple-touch-icon.png`.
- They must be at the top level or in `db/`.
- An installed page leaves the drop folder.

Rushes does not look for updates on a timer. They only exist when a person puts
them in `_rushes`, so it looks only after **Check now**, Try again, an install,
or when it has no list yet.

**The helper's own code** (`ingest.py`, `transfer_state.py`, `analyze.py`,
`release.py`) does not wait for a person, because it is **signed** instead:

- A release is the four files plus `release.sig`: their fingerprints and when
  it was signed, signed with the Rushes release key (Ed25519). That key stays on its owner's computer;
  `release.py` holds its public half. A release is signed with
  `python3 release.py sign <folder> <key file>` (DEVELOPING.md).
- Put the four files and `release.sig` in `_rushes`, and press **Check now** so
  Rushes lists their fingerprints.
- When that list changes, between jobs and never while describing, the helper
  asks Rushes for it. It knows without asking: every answer to the question it
  asks anyway (what to do next) carries a mark of the list (`X-Rushes-Code`). If a file differs from its own, it downloads it from Rushes,
  checks it against the fingerprint and that it is valid Python, then fetches
  `release.sig` and checks, with the `release.py` it already has (never the
  one downloaded), that the whole set as it will be is exactly the signed
  release, and not older than the release it has now (it keeps that release's
  `release.sig`). Only then does it replace its files and restart. Otherwise it
  says "not a signed release" (or "an older release") and carries on with the
  version it has.
- It only ever asks your Rushes server, never the internet. The download is
  plain http, but a change made on the way, on the Rushes server or on the
  share, without the key, is refused, and so is putting back an older release.
- A helper without `release.py` beside it takes no update: it says to install
  the new Rushes Helper. That app puts its own `release.py` beside a helper
  installed before signed releases, when it starts it. (A helper older than
  that check, with no check at all, takes one more update unchecked: the one
  that brings the check.)
- **The built-in helper** runs with full rights, so the runner starts it only
  from a signed release: it copies the files from `_rushes` into the web
  folder, checks the copy with the `release.py` installed there (an approved
  script, like `runner.sh`), not older than the copy it ran before, and runs
  that copy. If the check fails, it does
  not start, and Setup and the job log say why.
- When Rushes Helper is first set up, it downloads the same files and checks
  them the same way, with the `release.py` inside the app.

**The apps themselves** (Rushes and Rushes Watcher: the window, Python, the
launcher) update from inside the app, since 0.9.2. Where a newer one is found:

- **Rushes running inside the app, on this Mac** (0.12.7): there is no other
  Rushes to ask, so it looks at the releases of Rushes on GitHub
  (`RELEASES` in `release.py`): the newest release's version, and its
  `Rushes 0.12.8.zip` (the version in its name). Before 0.12.7 it asked itself, and always said it was up to date.
- **A Rushes elsewhere** (a NAS, or the Mac an editor's Watcher reports to):
  Rushes has one version number for everything (`app/VERSION`), so the version
  that Rushes is, is the one offered. The app comes from Rushes
  (`_rushes/Rushes.zip`, `Rushes Watcher.zip` on the archive), or, when Rushes
  does not have it, from that same version's release on GitHub.

Downloaded by the app itself, the new app is not marked as from the internet,
so macOS does not stop it the way it stops a `.dmg` opened from a browser:
nothing to download, open or allow. (The first time an app replaces itself,
macOS may ask to allow it under Privacy & Security → App Management. If it
refuses, the menu says so and the version in place is kept.)

- **Only when the person says so.** An app never updates itself. Once a week
  it asks Rushes whether there is a newer version (remembered on the Mac, so a
  restart does not ask again), or at once with **Check for updates** in its
  menu. When there is one, the menu and the window offer **Update to …**;
  nothing changes until it is pressed.
- **How** (`release.py` → `app_update`): the new app is downloaded from Rushes
  and unpacked aside. It is taken only if it is that version, the same app, its
  signature is intact (`codesign --verify --deep --strict`) and it is signed with
  the Rushes author's certificate (its fingerprint is in `release.py`, inside
  the app already running, so a server cannot change it). Then a small script
  of its own puts it in place of the old one (the old one back if that fails)
  and starts it again. Settings, pairing and the macOS permissions stay: it is
  the same signed app. Each step is in the log, and the window and menu say it;
  after it starts again, the menu says "✓ Updated to …", or why not
  (`update-result.txt`, written by that script).
- Opened from Downloads, a new app is still set up as on the first day.

- The Terminal command in Setup (`curl … ?install | sh`) downloads the new app
  from Rushes and unpacks it aside. It checks that the app's signature is intact
  (`codesign --verify`) and that it was signed with the Rushes author's
  certificate (its fingerprint is written in `db/helper.php`). Only then does it
  delete the old app, put the new one in its place, save the Rushes address, and
  open it. It does not stop the helper already running.
- The Terminal command's check catches an app swapped on the share. It cannot catch a change to
  the command itself: the command comes from your Rushes server over plain
  http, like the pages, so whoever controls that server or your network could
  change it. On a network you do not trust, download the app from Setup in the
  browser instead: macOS checks its signature when it opens.
- An app signed with the same certificate keeps its Full Disk Access and Local
  Network permissions.

**In the code:** `runner.sh` (`survey()`, `page_ok()`, the `update-scripts`
job), `db/helper.php` (`check-updates`, `scripts`, `?hash`, `?code`,
`?install`), `db/config.php` (`waiting_read()`), `db/state.php` (the card),
`ingest.py` (`update_self()`), `mac/rushes_helper.py` (`fetch_files()`),
`release.py` (`check()`, `read_sig()`, `verify()`), `runner.sh` (the built-in
helper's start, `copyhelper()`), `db/helper.php` (`?install`, `APP_CERT_SHA256`).

---

## Pairing: one helper only

Two helpers working from the same list would copy over each other. So one
helper is **paired** with Rushes, and only it is given work.

1. Setup → 04 Helper → **Pair a helper** shows six numbers. They work once, for
   ten minutes. Five wrong tries cancel them.
2. Type them into Rushes Helper on the Mac. No password is needed: the six
   numbers are the secret. Rushes gives that Mac an ID, which
   it sends with every request from then on. The ID is kept on both sides in
   plain text, in a file the web server never hands out (`helper-id.php`).
3. Any other helper that asks for work, or reports anything, is refused, and
   Overview names it by computer name and address.

A refused helper is given no work and copies nothing. It asks less and less
often. It still looks at its own drives, and still asks for updates and
addresses.

Pairing another Mac takes the work away from the one paired before (the button
asks first). Until a helper is paired, every helper is given work, and Setup
says so. When Setup says the helper is built in, it asks from the archive
machine itself, and any request from the machine itself counts as the paired
helper.

Separately, only one helper can run on one computer at a time.

**In the code:** `db/pair.php`, `db/config.php` (`helper_pairing()`,
`helper_gate()`, `helper_refused()`), `setup.php` (the box), the doors that call
`helper_gate()` (`db/report.php`, `db/status.php`, `db/landed.php`,
`db/moved.php`, `db/copies.php`, `db/transfer.php`, `db/helper.php?queue`), `ingest.py` (`HELPER_ID`,
`fetch_queue()`, `only_one()`), `mac/rushes_helper.py` (`pair()`).

---

## Who can do what

Rushes is built for a trusted office network. Here is exactly what each person
can do today.

**Anyone who can open Rushes, without a password, can:**

- search, and read descriptions and stills;
- see everything Overview's data holds: paths, progress, the runner's recent
  log, and the command that starts the helper;
- read every file in the web folder that `.htaccess` does not protect. That
  includes `settings.json`, `rules.json`, `manifest.tsv` and `index.txt` (every
  path in the archive), `job.log`, the built-in helper's log, `proxy.log`, the
  duplicate, cache and proxy lists, `waiting.tsv`, `helper-control.json` and the
  tidy-up plans;
- make, change and download pulls, including a zip of the files (up to 1 GB at a
  time);
- ingest a card, and add a department at Ingest if that is allowed;
- download the helper's code and Rushes Helper;
- while no helper is paired: press the helper's switches (Pause, Try again now,
  …), and act as a helper.

On a Mac running Rushes itself, "anyone who can open Rushes" is whoever uses
this Mac, plus, only when **Let other devices open Rushes** is on, whoever
signs in with the password from another device ([Rushes on this
Mac](#rushes-on-this-mac)).

**Someone signed in to Manage can also:**

- run jobs (duplicates, proxies, tests, rebuilds);
- install updates;
- choose folders to transfer;
- reorganize and relink;
- change settings;
- pair a helper;
- change the password;
- download everything Rushes knows (Take everything with you).

A script can do most of this by sending the password with its request
(`pass`) instead of signing in: jobs, transfers, updates, pairing, tidy-ups and
relinking. Settings, Reorganize's plan and the password itself need a signed-in
session. A wrong password, typed at sign-in or sent by a script, waits a
second. After 10 wrong passwords in a row, from any device, every password is
refused for 15 minutes, the right one too (counted in `signin-tries.php`). The
Mac Rushes runs on is never locked out.

**The paired helper** gets work and reports what it did. Its own window can press
its switches. What it reports is checked:

- a copied file must be in the archive, at the size it says;
- a moved file must have left its old place and be in its new one;
- reports have size limits and a fixed shape.

**How Rushes protects itself:**

- **The password.**
  - It starts as the installation's name in lower case (`rushes`). Until it is
    changed, the sign-in page says so, and Overview shows a warning.
  - A changed password is kept only as a hash, in `adminpass.php`, a file that
    prints nothing if someone asks the web server for it.
  - Signing in starts a new session, and **Sign out** ends it.
- **The pairing ID and the pairing code** are kept in `.php` files the same way.
- **Private files.** The catalogue, its daily copy, the helper's work list, the
  refused-helper list and a zip being built are protected by `.htaccess`, which
  tells the web server never to hand them out.
  - Not every web server obeys `.htaccess`, so once a day the runner asks its
    own web server for the catalogue, its copy, the work list and the
    refused-helper list.
  - If any comes back, Overview says in red which ones, and how to fix it.
- **Only Rushes' own pages can press its buttons.** A browser says which page a
  request comes from. Any POST that says it comes from another website is
  refused before anything reads it, with or without a password, so a page
  elsewhere cannot make your browser pause the helper, ingest a card or change a
  pull. Scripts and the helper, which say nothing, are not affected. Rebuild
  search, the one action a link could start, only answers a POST from a browser.
  Sessions use `SameSite=Lax` cookies.
- **The runner checks every job again,** whatever the page already checked. A
  folder that would climb out of the archive (`..`) is refused. The holding
  folder for duplicates may be any folder inside the archive.
- **Pages never copy, move or delete footage.** They write down what was asked.
  A few read it: stills, a zip download, and checking that a file the helper
  reports is there.

**Known limits:**

- The pages use plain http, not https, so passwords cross the network
  unencrypted.
- On a server, Rushes does not check that the address a browser used is one of
  its own: a website that makes its own name point at the server (DNS
  rebinding) is not stopped by the same-site check above, though it still needs
  the password. On a Mac it is stopped: a request from the Mac itself, which
  needs no password, must be addressed to `127.0.0.1` or `localhost`, or
  `router.php` refuses it.
- Anyone who can write to the web share can change the runner, which runs with
  full rights. Give write access to the web share to the administrator only
  (INSTALL.md).

All of these are on the [roadmap](ROADMAP.md#known-problems). To use Rushes from
outside the office, connect through a VPN. Do not put it on the internet.

**In the code:** `db/auth.php`, `.htaccess`, `runner.sh` (the daily self-check,
job validation), `db/config.php` (the same-site check at the top,
`helper_gate()`), `db/import.php`, `db/landed.php`,
`db/moved.php`, `db/report.php`, `db/status.php`, `db/state.php` (the cards).

---

## What crosses the network

**To the internet:**

- **Nothing about your footage.** Footage, descriptions, transcripts and stills
  stay on your machines.
- **Models, the first time.** If the vision model or Whisper is not already on
  the helper's computer, the libraries download it from Hugging Face the first
  time describing runs. The default Whisper model is always fetched by name. No
  footage is sent.
- **Ask for help** (Rushes Helper) opens a new GitHub issue in your browser. The
  page's address carries the Rushes Helper version, the macOS version and the
  processor type. The diagnostics file is saved on your Desktop and is *not*
  sent. You read it and decide.
- **Docker:** Test the video chip asks Docker for the public ffmpeg container
  each time it runs. The proxy test downloads it if it is not there yet.

**Inside your network, between your machines** (plain http):

- **Rushes and the browsers that open it:** the pages, stills, proxies being
  played, and downloads (pulls, exports).
- **The helper and Rushes:**
  - work, switches, its heartbeat (see the table above), status, history, files
    copied, moves and copy counts;
  - its first look at the archive's file list;
  - the settings, rules, tidy-up plans and its own code.
- **Describing** reads the theme list from Rushes.
- **The runner** asks its own web server (`127.0.0.1`) every minute: whether the
  helper is built in, and the catalogue update.
- **Reconnecting a share** knocks on the file server's file-sharing port (445)
  before asking macOS to mount it.
- **Setup** may try the archive machine's own name (`<name>.local`) from your
  browser.

**Only on the Mac, never sent:** to guess the Rushes address during setup,
Rushes Helper reads the clipboard and where downloaded files came from.

**In the code:** `analyze.py` (`Vision`, `transcribe()`, `themes_from()`),
`ingest.py` (`report_forever()`, `load_manifest()`, `reachable()`),
`mac/rushes_helper.py` (`ask_help()`, `diagnostics()`, `guess_url()`),
`runner.sh` (`gpu-test`, `proxy-test`), `setup.php`.

---

## What Rushes deletes or moves

Rushes never deletes anything by itself. Duplicates and caches are **moved**
to Recently Removed, and deleted only when a person presses **Delete All**
there (it asks first; Rushes suggests waiting a week). Then it deletes them, and
Activity says who did.

### What it moves

- **A file list that looks incomplete** (less than half the last one) is kept
  aside as `manifest-rejected.tsv`; the last list stays.
- **Duplicates and caches** into `_Recently Removed`, and back on **Recover**; deleted only on **Delete All**.
- **A tidy-up** moves copied footage onto the shelf, with its proxies, and back
  on Put back. Copy proofs whose footage all moved go to `_rushes/ascmhl-moved`.
- **`ingest.py --undo`** moves the last run's copies to `ARCHIVE/_rollback`.
- **The old layout's undo** puts back what it once moved.
- **Project folders** on the Projects share into `_Moved aside` on the same
  share, after 90 days without a save, and back on **Bring it back**.
- **Rushes Watcher** changes a project file in one way only: when the editing
  program is quit, the paths of files that are now in the archive, after a
  backup of the project beside it in `Rushes backups`.

### What it deletes, and when

**On the archive share:**

- **Proxies of one folder,** when you press **Remake proxies**. They are made
  again straight after. This is refused while proxies are being made or the
  folder is being described. It is the only folder Rushes deletes as a whole.
- **The previous proxy test,** when you run a new one (`_rushes/proxy-test`, and
  its stills in the web folder).
- **Unfinished pieces:** a `.part` copy that failed or was interrupted, and a
  proxy that failed or was stopped.
- **After a tidy-up:**
  - folders left empty (only `.DS_Store` inside), below `ARCHIVE` or, after a
    Put back, below the department folders;
  - a copied folder's `Where this came from.txt`, when the folder empties, is
    added to the same note where the files went, or moved there.
- **An approved page** in `_rushes/deploy`, once it is installed.

**In the archive:**

- **A database copy** in `_rushes/db-copies` is replaced by the one made a week
  later on the same weekday.

**In the web folder:**

- each job file, when it is picked up;
- the old `.adminpass`, once moved into `adminpass.php`;
- the pairing code once used, and the refused-helper list on pairing;
- a batch an editor's computer sent (`inbox/`), once every file in it is in
  the archive, checked against the fingerprint taken on the editor's computer,
  and recorded by Rushes; a piece of a file that turned out wrong;
- the cached plan, on Remake;
- a zip once sent, and the holding-folder check's scratch folder;
- logs that only grow, once past 5 MB, keep their newest 1 MB: the built-in
  helper's log, `proxy.log`, the proxy lists (`proxy-built.tsv` and its errors,
  `proxy-speed.tsv`, `proxy-failed.tsv`); `proxy-folders.tsv` keeps each
  folder's last run. The job log keeps its newest 500 KB once past 2 MB. Undo
  logs and the media ledger (`proxy-made.tsv`) are never trimmed.

**On the helper's computer:**

- a downloaded file list that looks incomplete;
- its notes of files it copied, once the archive's new file list has them;
- its own log, past 5 MB, down to the newest 1 MB;
- its list of originals after 7 days;
- `stopped.txt` on Try again.

**On a Mac:**

- Rushes Helper's **Remove** deletes its background service.
- Setting up replaces an older copy of the app in `~/Applications`, and removes
  macOS's "downloaded from the internet" mark from it.
- The Terminal install command deletes the old app before putting the new one
  in place. The remove command deletes the app and its service.

**In the code:** `runner.sh` (`proxy-remake`, `proxy-test`, `update-scripts`,
`dbcopy()`), `proxy.sh`, `ingest.py` (`bring()` inside `main()`, `clear_out()`,
`mhl_follow()`, `undo()`, `load_manifest()`), `db/auth.php`, `db/pair.php`,
`db/analyze.php`, `db/pull-export.php`, `verify.sh`, `db/helper.php`
(`?install`, `?remove`), `mac/rushes_helper.py` (`remove_service()`,
`copy_to_applications()`).

---

## Rushes' own backups

Your footage needs its own backup. RAID is not a backup. This is about what
Rushes itself knows, which mostly lives in the catalogue database. Search can
be rebuilt from the archive, but **pulls and the transfer progress exist only
in the database.** So:

- Once a day, Rushes checks the database (SQLite's quick check). If it is good,
  Rushes copies it with SQLite's own backup, which is safe while the database is
  in use.
- The runner puts that copy on the archive as
  `_rushes/db-copies/rushes-<weekday>.sqlite`. That gives a week of copies.
- A database that fails the check is never copied over the good copies.
  Overview says so in red.

The descriptions (`_rushes/analysis`) and the records (`_rushes/origin`,
`ascmhl/`) already live on the archive, beside the footage.

**In the code:** `db/schema.php` (`db_daily_copy()`), `runner.sh` (`dbcopy()`),
`db/state.php` (the card).

---

## What could go wrong

The risks are listed in the [roadmap](ROADMAP.md#risks), each with what was
decided and where it stands:

- a disk stalling;
- two helpers;
- no backup;
- ransomware;
- a mistaken delete;
- running out of space;
- a damaged database;
- the model inventing things;
- public records.

This document describes only what Rushes does about them, in the sections above.
