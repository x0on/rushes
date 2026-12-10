#!/usr/bin/env python3
# Rushes — Media Management Software, by Alejandro Renteria.
# Source available: https://github.com/x0on/rushes — whoever finds this file on a computer can see what it is and who made it.
"""analyze.py — describe footage so it can be found by what it shows and says.

    analyze.py FOLDER_OR_FILE --store /Volumes/VIDEO/_rushes/analysis [--url RUSHES]

For every video, photo or audio file under the folder:
  1. cut it into shots (PySceneDetect), and take two stills of each shot (one
     of a very short shot), never in its first second or last half second;
  2. ask the vision model what each shot shows: a sentence, text on screen,
     shot size, people, age bands, setting, light, mood, themes, tags;
  3. write down what is said in it (Whisper), in the language it was said;
  4. keep one picture per shot (the first still the model saw, 768 px wide),
     for the search results.

Everything is written to one JSON file per media file, in --store, named by the
file's content fingerprint (not its path), so it survives the file being moved
or renamed by a tidy-up. The search index is rebuilt from these files; they are
the record, the database is only a view of them.

Which models run is a setting (--model, --whisper; Rushes passes its settings
analysis.model and analysis.whisper, and the defaults below are used only when
those are not set): the question and the answer fields are fixed, and every
result says which model and which question produced it. Resumable: a file
already described with the same vision model and question is skipped (a
change of speech model alone does not describe it again).

Network: the theme list is read from Rushes (--url). A model given by name
(as the defaults are) is downloaded from Hugging Face by the MLX libraries the
first time, if it is not already on this computer; no footage is sent.

Progress goes to stdout as lines starting "@@ " followed by JSON, which the
helper turns into the live status in Rushes. Everything else is plain log.

Runs in the analysis Python (mlx-vlm, mlx-whisper, scenedetect installed), not
the helper's own; the helper starts it. --selftest checks the parts that need
no model.
"""
import argparse, hashlib, json, os, random, re, shutil, subprocess, sys, tempfile, time, urllib.request
from pathlib import Path

VERSION = 5          # 5: piles (a look every 5 s, fingerprints, one description per pile of looks alike); 4: composition (the lens: where the subject, eyes, horizon and lines fall); 3: moments inside long takes.
                     # A file described before is kept; Describe again adds what it lacks (a 3 gets only its composition, from its saved stills)
VIDEO = {".mxf", ".mov", ".mp4", ".avi", ".mts", ".m4v", ".mkv", ".m2ts", ".wmv"}
IMAGE = {".jpg", ".jpeg", ".png", ".tif", ".tiff", ".heic", ".webp", ".dng"}
AUDIO = {".wav", ".aif", ".aiff", ".mp3", ".m4a", ".aac", ".flac"}
SKIP_PARTS = ("/_rushes/", "/_duplicates/", "/@Recycle/", "/.@__thumb/", "/_media-cache/", "/_Recently Removed/")
# Not footage, so never described: editing caches, a code project's packages, TypeScript's .d.mts (runner.py's rule)
NOT_FOOTAGE = re.compile(r"/(adobe premiere pro (audio|video) previews|cache|peak files|proxies|node_modules)/|\.prv/|\.d\.mts$")

DEFAULT_MODEL = "mlx-community/Qwen3-VL-8B-Instruct-4bit"
DEFAULT_WHISPER = "mlx-community/whisper-large-v3-turbo"
DEFAULT_THEMES = ["Events", "Sports", "Education", "Health & Fitness", "Parks & Recreation",
                  "Public Safety", "Government & Meetings", "Community", "Infrastructure & Construction",
                  "Arts & Culture", "Business", "Holidays & Celebrations", "Environment",
                  "Transportation", "Technology", "Food & Beverage", "Music", "Friends & Family", "Animals"]
SHOT_SIZES = ["extreme-wide", "wide", "full", "medium", "close-up", "extreme-close-up"]
AGES = ["infant", "child", "teen", "adult", "senior"]
LIGHT = ["sunrise-sunset", "daylight", "dusk", "night", "artificial", "unclear"]

PROMPT = """You are describing one shot from a video archive so it can be found later by search.

Return ONLY valid JSON. Every key in double quotes. No text before or after it.

Keys:
  description     one factual sentence describing what is visible
  text_on_screen  array of the exact text you can read in the frame (titles, lower thirds,
                  signs, banners, jerseys, dates), copied verbatim, each once. One entry
                  per line, read left to right as a whole: a sign reading "I ❤ MY TOWN" is
                  one entry, never split into its words or symbols. [] if none.
  shot_size       one of: {sizes} — extreme-wide: a landscape or a whole
                  building or park from far away; wide: a whole place, or a group; full: a
                  person head to toe; medium: a person from the waist up, or an object
                  filling about half the frame; close-up: a face, or an object filling most
                  of the frame; extreme-close-up: a small detail
  people          one of: none, one, two, few, crowd
  ages            array, any of: {ages} — only for people clearly visible, [] if none
  setting         one of: indoor, outdoor, mixed
  light           one of: {light}
  mood            one or two words, e.g. celebratory, tense, routine, solemn, energetic
  themes          array of 0 to 3, chosen ONLY from: {themes} — only a theme
                  the shot is clearly about; [] when none fits
  tags            array of 3-8 short lowercase words for objects, actions and places you
                  see — not the on-screen text again

Be literal. Describe only what you can see. Do not guess who people are or where this is
unless it is written in the frame.
If the frame looks like two images blended together, it is a dissolve: say so and
describe the clearer one."""


COMPOSE = """Look at this video frame as a camera operator and mark where things are.

Return ONLY valid JSON. Every key in double quotes. No text before or after it.
Coordinates are 0 to 1000 across the frame: x from the left edge, y from the top edge.

Keys:
  subject   the main subject, what the eye goes to first (a person, a group, a podium, a sign,
            a building, the sun): {"what": <who or what it is, in your own words>, "box": [x0, y0, x1, y1]}, or null
            when nothing stands out (a crowd, an empty room)
  eyes      [x, y] between the eyes of the main person, or null when the subject is not a person
            or the eyes cannot be seen
  facing    where the subject looks or moves: left, right, camera, away, or none
  horizon   the horizon, or the main horizontal edge (a tree line, a stage edge, the far edge of a
            field): [[x, y], [x, y]] at its two ends, or null when there is none
  lines     up to 3 strong straight lines (a road, a rail, a roof edge, a table): each
            [[x, y], [x, y]], [] if none

Mark only what you can see."""
# ponytail: nothing is "judged" by the model (silhouette, symmetry, leading lines…): in two runs on 20 stills
# it said them on most frames, and differently each time (0.13.37). Measure them from the pixels later.
ROOM = 0.05          # rule of space or short-sided only when the room ahead and behind differ by more than this


def prompt_text(themes):
    return PROMPT.format(sizes=", ".join(SHOT_SIZES), ages=", ".join(AGES),
                         light=", ".join(LIGHT), themes="; ".join(themes))


def prompt_id(themes):
    """Which question produced a result: re-running with a new one is comparable."""
    return hashlib.sha256(prompt_text(themes).encode()).hexdigest()[:10]


def say(**kw):
    print("@@ " + json.dumps(kw), flush=True)


# ── the file itself ─────────────────────────────────────────────────────────
class Known:
    """Files already fingerprinted on this Mac: path, size and modification time -> fingerprint, in
    <store>/.known.tsv (a dot file: kept here, never copied to the archive). A restart part-way through a big folder
    read 8 MB of every file already described, over the share, to recognise it (8,861 files: about 70 GB, half an
    hour); with this it reads none. A file changed (another size or time) is fingerprinted again."""
    def __init__(self, store):
        self.path, self.m, lines, self.ends_whole = Path(store) / ".known.tsv", {}, 0, True
        try:
            # only whole lines (a crash or a full disk can leave the last one cut short) and only a whole
            # fingerprint: anything else is left out, and that file is simply read again
            raw = self.path.read_text(encoding="utf-8", errors="replace")
            self.ends_whole = raw.endswith("\n") or not raw
            for ln in raw.split("\n")[:-1]:
                p = ln.split("\t"); lines += 1
                if len(p) == 4 and p[1].isdigit() and p[2].isdigit() and re.fullmatch(r"[0-9a-f]{24}", p[3]):
                    self.m[p[0]] = (p[1], p[2], p[3])
        except OSError:
            pass
        if lines > 2 * len(self.m) + 1000:          # files changed or moved since: written again, once, without them
            try:
                tmp = self.path.with_name(".known.tsv.new")
                tmp.write_text("".join(f"{k}\t{a}\t{b}\t{c}\n" for k, (a, b, c) in self.m.items()),
                               encoding="utf-8", errors="replace")
                os.replace(tmp, self.path); self.ends_whole = True
            except (OSError, ValueError):
                pass

    def fingerprint(self, path):
        st, key = os.stat(path), None
        key = (str(st.st_size), str(st.st_mtime_ns))
        got = self.m.get(str(path))
        if got and got[:2] == key:
            return got[2]
        fp = fingerprint(path)
        if not re.search(r"[\t\n\r]", str(path)):
            self.m[str(path)] = key + (fp,)
            try:
                with open(self.path, "a", encoding="utf-8", errors="replace") as f:
                    f.write(("" if self.ends_whole else "\n") + f"{path}\t{key[0]}\t{key[1]}\t{fp}\n")
                self.ends_whole = True              # after a cut line, its own line: never joined onto it
            except (OSError, ValueError):
                pass
        return fp


def fingerprint(path, chunk=4 << 20):
    """Size plus the first and last 4 MB: stable when a file moves or is renamed,
    different for different footage. Read in seconds even over a network."""
    size = os.path.getsize(path)
    h = hashlib.sha256(str(size).encode())
    with open(path, "rb") as f:
        h.update(f.read(chunk))
        if size > chunk:
            f.seek(max(chunk, size - chunk))
            h.update(f.read(chunk))
    return h.hexdigest()[:24]


def tool(name):
    """ffmpeg/ffprobe: a background service has a bare PATH, so look where
    Homebrew puts them too. Also puts them on PATH for Whisper, which calls ffmpeg."""
    for d in (os.path.expanduser("~/archive-pilot/ai/bin"), "/opt/homebrew/bin", "/usr/local/bin"):   # Install the AI's, then Homebrew's
        if os.path.exists(os.path.join(d, name)) and d not in os.environ.get("PATH", ""):
            os.environ["PATH"] = d + os.pathsep + os.environ.get("PATH", "")
    found = shutil.which(name)
    if not found:
        sys.exit(f"{name} is not installed on this computer — the analysis tools need it.")
    return found


def probe(path):
    """-> duration (s), has audio, has video, camera clock (as the file says it)."""
    out = subprocess.run([tool("ffprobe"), "-v", "error", "-show_entries",
                          "format=duration:format_tags=creation_time:stream=codec_type",
                          "-of", "json", str(path)], capture_output=True, text=True).stdout
    try:
        d = json.loads(out or "{}")
    except ValueError:
        d = {}
    kinds = {s.get("codec_type") for s in d.get("streams", [])}
    fmt = d.get("format", {})
    try:
        dur = float(fmt.get("duration") or 0)
    except ValueError:
        dur = 0.0
    return dur, "audio" in kinds, "video" in kinds, (fmt.get("tags") or {}).get("creation_time", "")


def part_of_day(clock):
    """The camera's own clock: morning, afternoon, evening or night. Cameras often
    store local time marked as UTC; the hour is taken as written."""
    m = re.search(r"T?(\d{2}):\d{2}", clock or "")
    if not m:
        return ""
    h = int(m.group(1))
    return "night" if h < 5 else "morning" if h < 12 else "afternoon" if h < 17 else "evening" if h < 21 else "night"


# ── shots and frames ────────────────────────────────────────────────────────
def shots_of(path, duration):
    from scenedetect import detect, ContentDetector
    try:
        found = detect(str(path), ContentDetector(threshold=27.0))
    except Exception as e:
        print(f"    shot detection failed ({e}) — treating it as one shot")
        found = []
    if not found:
        return [(0.0, duration)]
    return whole_shots([(s.get_seconds(), e.get_seconds()) for s, e in found])


def whole_shots(cuts, least=1.0):
    """A "shot" under a second is a flash, a dissolve or a false cut, not a shot
    anyone looks for: it becomes part of the shot before it (the first, of the
    one after)."""
    out = []
    for a, b in cuts:
        if out and b - a < least:
            out[-1] = (out[-1][0], b)
        else:
            out.append((a, b))
    if len(out) > 1 and out[0][1] - out[0][0] < least:
        out[1] = (out[0][0], out[1][1]); out.pop(0)
    return out


def moments(cuts, long=8.0, every=5.0):
    """A long take (a handheld speech, a dance floor, a swing) is one shot to the cut detector, and its best
    moments hide inside it: a shot longer than `long` seconds is looked at every `every` seconds too, each piece
    its own entry, said as part of its take. -> [(start, end, take, moment, of)]; moment 0 is a whole shot."""
    out = []
    for t, (a, b) in enumerate(cuts):
        if b - a <= long:
            out.append((a, b, t, 0, 1)); continue
        n = max(2, round((b - a) / every)); step = (b - a) / n
        out += [(a + k * step, a + (k + 1) * step if k < n - 1 else b, t, k + 1, n) for k in range(n)]
    return out


SAME = 0.15         # a moment whose still differs from the last one described in under 15% of the frame: unchanged


def same_picture(p1, p2, level=25):
    """Two stills of one take show the same thing (a locked-off camera, nothing moving): under SAME of a 32x18
    grey thumbnail differs by more than `level`. Measured on a street corner: an empty street or a car far off
    3-9%, people walking into frame 29-81%. False when either cannot be read, so it is described."""
    try:
        from PIL import Image, ImageChops
        a, b = (Image.open(x).convert("L").resize((32, 18), Image.BILINEAR) for x in (p1, p2))
        d = ImageChops.difference(a, b).histogram()
        return sum(d[level + 1:]) / (32 * 18) < SAME
    except Exception:
        return False


def image_still(path, out, width=768):
    """A still image as the model sees it: 768 wide, and a transparent background on mid grey, not black
    (a render of silhouettes or titles came out as black squares). Pillow first; ffmpeg for what it cannot open."""
    try:
        from PIL import Image
        with Image.open(path) as im:
            im.load()
            if im.mode in ("RGBA", "LA", "PA") or "transparency" in im.info:
                im = im.convert("RGBA")
                bg = Image.new("RGBA", im.size, (128, 128, 128, 255)); bg.alpha_composite(im); im = bg
            im = im.convert("RGB")
            if im.width > width:
                im = im.resize((width, max(2, round(im.height * width / im.width))))
            im.save(out, quality=90)
        return True
    except Exception:
        subprocess.run([tool("ffmpeg"), "-nostdin", "-loglevel", "error", "-i", str(path),
                        "-vf", f"scale={width}:-2", "-y", str(out)], check=False)
        return Path(out).exists()


def sample_times(a, b):
    """Where in a shot to look. Never its first frames: the camera is still
    settling — moving, out of focus, exposure hunting — and a recording's very
    start is the worst of all. Skip the first second of a shot (the first two of
    the file) and its last half second; look at 35% and 70% of what is left.
    A shot too short for that gets one look, in its middle."""
    lo = a + (2.0 if a < 0.01 else 1.0)
    hi = b - 0.5
    if hi - lo < 0.5:
        return [(a + b) / 2]
    return [lo + (hi - lo) * 0.35, lo + (hi - lo) * 0.7]


def frame(path, t, out, width=768):
    subprocess.run([tool("ffmpeg"), "-nostdin", "-loglevel", "error", "-ss", f"{t:.3f}", "-i", str(path),
                    "-frames:v", "1", "-vf", f"scale={width}:-2", "-q:v", "4", "-y", str(out)], check=False)
    return out.exists() and out.stat().st_size > 0


# ── what the model answers, made trustworthy ────────────────────────────────
def parse_json(text):
    """Models answer in near-JSON: unquoted keys, trailing commas, prose around
    it. Repair those rather than lose the answer."""
    s, e = text.find("{"), text.rfind("}")
    if s < 0 or e <= s:
        return None
    blob = text[s:e + 1]
    quoted = re.sub(r'([{,]\s*)([A-Za-z_][A-Za-z0-9_]*)\s*:', r'\1"\2":', blob)
    for attempt in (blob, quoted, re.sub(r',(\s*[}\]])', r'\1', quoted)):
        try:
            v = json.loads(attempt)
            return v if isinstance(v, dict) else None
        except json.JSONDecodeError:
            continue
    return None


def pick(v, allowed, default):
    v = str(v or "").strip().lower()
    return v if v in allowed else default


def people_of(v):
    if isinstance(v, (int, float)):
        n = int(v)
        return "none" if n <= 0 else "one" if n == 1 else "two" if n == 2 else "few" if n < 8 else "crowd"
    return pick(v, ["none", "one", "two", "few", "crowd"], "none")


def uniq(xs, key=lambda x: x.lower()):
    seen, out = set(), []
    for x in xs:
        k = key(x)
        if k and k not in seen:
            seen.add(k); out.append(x)
    return out


def tidy(raw, themes):
    """One consistent record, whatever the model's habits: known values only,
    each list without repeats, tags that do not echo the on-screen text."""
    text = uniq([str(t).strip() for t in (raw.get("text_on_screen") or []) if str(t).strip()])[:12]
    # A lone letter or symbol ("I", "❤") is a piece of a line the model split up,
    # not text anyone searches for: kept only when it is all there is.
    whole = [t for t in text if len(re.sub(r"\W", "", t)) >= 2]
    text = whole or text
    said = {t.lower() for t in text}
    tags = uniq([str(t).strip().lower() for t in (raw.get("tags") or []) if str(t).strip()])
    tags = [t for t in tags if t not in said and not any(t in s or s in t for s in said)][:8]
    by_name = {t.lower(): t for t in themes}
    return {
        "description": str(raw.get("description") or "").strip()[:400],
        "text_on_screen": text,
        "shot_size": pick(raw.get("shot_size"), SHOT_SIZES, ""),
        "people": people_of(raw.get("people")),
        "ages": uniq([a for a in (str(x).strip().lower() for x in (raw.get("ages") or [])) if a in AGES]),
        "setting": pick(raw.get("setting"), ["indoor", "outdoor", "mixed"], ""),
        "light": pick(raw.get("light") or raw.get("time_of_day"), LIGHT, "unclear"),
        "mood": str(raw.get("mood") or "").strip().lower()[:40],
        "themes": uniq([by_name[t.lower()] for t in (str(x).strip() for x in (raw.get("themes") or []))
                        if t.lower() in by_name])[:3],
        "tags": tags,
    }


def merge_text(records):
    """Several frames read the same title; a title caught mid-animation reads
    short. Keep the longest reading of each."""
    out = []
    for t in sorted({x for r in records for x in r}, key=len, reverse=True):
        if not any(t.lower() in o.lower() for o in out):
            out.append(t)
    return out


# ── the models ──────────────────────────────────────────────────────────────
class Vision:
    """Loaded when it is first asked (0.13.53): a run that finds every file already described (a restart part-way
    through a big folder) does not spend minutes loading several GB for nothing."""
    def __init__(self, name, themes, tell=None):
        self.name, self.themes, self.model = name, themes, None
        self.tell = tell or (lambda line: print(line, flush=True))

    def load(self):
        if self.model is None:
            from mlx_vlm import load
            from mlx_vlm.utils import load_config
            self.tell(f"loading the vision model {self.name} …")
            self.model, self.processor = load(self.name)
            self.config = load_config(self.name)

    def ask(self, frames, extra="", question=None, tokens=420):
        self.load()
        from mlx_vlm import generate
        from mlx_vlm.prompt_utils import apply_chat_template
        p = apply_chat_template(self.processor, self.config, (question or prompt_text(self.themes)) + extra,
                                num_images=len(frames))
        try:   # a repetition penalty stops the model looping on one word
            out = generate(self.model, self.processor, p, frames, max_tokens=tokens,
                           repetition_penalty=1.15, verbose=False)
        except TypeError:
            out = generate(self.model, self.processor, p, frames, max_tokens=tokens, verbose=False)
        return out if isinstance(out, str) else getattr(out, "text", str(out))

    def describe(self, frames):
        """-> (record, raw text, ok). Tried twice; a failure keeps the raw answer."""
        raw = self.ask(frames)
        got = parse_json(raw)
        if got is None:
            raw = self.ask(frames, "\n\nYour last answer was not valid JSON. Answer with the JSON only, "
                                   "each key in double quotes, no repeated items.")
            got = parse_json(raw)
        if got is None:
            return {"description": "", "parse_error": True}, raw[:2000], False
        return tidy(got, self.themes), "", True

    def compose(self, frame):
        """Where the subject, eyes, horizon and lines are in one frame (the model's part), and the composition
        that follows from them (the lens: geometry, no model). None when the model's answer cannot be read."""
        q = COMPOSE
        got = parse_json(self.ask([frame], question=q, tokens=300))
        if got is None:
            got = parse_json(self.ask([frame], "\n\nAnswer with the JSON only.", question=q, tokens=300))
        return composition(got, frame) if isinstance(got, dict) else None


# ── composition: the lens (HOW-IT-WORKS.md → Composition) ───────────────────
# The model marks where things are; the tags are worked out here, by geometry, the same way as the
# Composition Lens page, so a tag can always be checked: each lit tag says which mark fell on which guide,
# and how far from it (a fraction of the frame's short side).
PHI = 0.381966
TOL = 0.05


def _anchors_from(got):
    """The model's marks (0 to 1000) as frame fractions, kept inside the frame; anything malformed is left out."""
    def pt(v):
        try:
            x, y = float(v[0]), float(v[1])
        except (TypeError, ValueError, IndexError):
            return None
        return {"x": min(1, max(0, x / 1000)), "y": min(1, max(0, y / 1000))}
    def ln(v):
        try:
            a, b = pt(v[0]), pt(v[1])
        except (TypeError, IndexError):
            return None
        return {"a": a, "b": b} if a and b and (abs(a["x"] - b["x"]) + abs(a["y"] - b["y"])) > 0.02 else None
    m = {}
    sub = got.get("subject")
    if isinstance(sub, dict):
        try:
            x0, y0, x1, y1 = [min(1, max(0, float(v) / 1000)) for v in sub.get("box", [])[:4]]
            if x1 - x0 > 0.01 and y1 - y0 > 0.01:
                m["subject"] = {"x0": x0, "y0": y0, "x1": x1, "y1": y1}
                what = str(sub.get("what", "")).strip()
                m["what"] = "" if what.startswith("<") or what.lower() in ("a few words", "few words") else what[:80]
        except (TypeError, ValueError):
            pass
    if got.get("eyes") is not None:
        e = pt(got["eyes"])
        if e: m["eyes"] = e
    if got.get("horizon"):
        h = ln(got["horizon"])
        if h: m["horizon"] = h
    lines = [ln(v) for v in (got.get("lines") or [])[:3]]
    if any(lines): m["lines"] = [l for l in lines if l]
    f = str(got.get("facing", "none")).lower().strip()
    m["facing"] = f if f in ("left", "right", "camera", "away") else "none"
    return m


def _layer(lid, W, H):
    """One guide of the lens as lines and points, in pixels of a W x H frame."""
    lines, points = [], []
    L = lambda a, b, label: lines.append((a, b, label))
    P = lambda p, label: points.append((p, label))
    def foot(c, a, b):
        vx, vy = b[0] - a[0], b[1] - a[1]; t = ((c[0] - a[0]) * vx + (c[1] - a[1]) * vy) / (vx * vx + vy * vy)
        return (a[0] + t * vx, a[1] + t * vy)
    def to_edge(c, d):
        s = min([v for v in [(W - c[0]) / d[0] if d[0] > 1e-9 else None, -c[0] / d[0] if d[0] < -1e-9 else None,
                             (H - c[1]) / d[1] if d[1] > 1e-9 else None, -c[1] / d[1] if d[1] < -1e-9 else None] if v is not None])
        return (c[0] + d[0] * s, c[1] + d[1] * s)
    def grid(f, name):
        for i, t in enumerate((f, 1 - f)):
            L((W * t, 0), (W * t, H), ("right" if i else "left") + " vertical " + name)
            L((0, H * t), (W, H * t), ("lower" if i else "upper") + " horizontal " + name)
        for i, tx in enumerate((f, 1 - f)):
            for j, ty in enumerate((f, 1 - f)):
                P((W * tx, H * ty), ("lower" if j else "upper") + "-" + ("right" if i else "left") + " " + name + " intersection")
    TL, TR, BL, BR = (0, 0), (W, 0), (0, H), (W, H)
    if lid == "thirds": grid(1 / 3, "third")
    if lid == "phi": grid(PHI, "phi line")
    if lid == "center":
        L((W / 2, 0), (W / 2, H), "vertical centre line"); L((0, H / 2), (W, H / 2), "horizontal centre line"); P((W / 2, H / 2), "centre")
    if lid == "diag":
        L(TL, BR, "descending diagonal (top-left to bottom-right)"); L(BL, TR, "ascending diagonal (bottom-left to top-right)")
    if lid == "diag45":
        for c, d, n in ((TL, (1, 1), "top-left"), (TR, (-1, 1), "top-right"), (BL, (1, -1), "bottom-left"), (BR, (-1, -1), "bottom-right")):
            L(c, to_edge(c, d), "45° line from the " + n + " corner")
    if lid in ("gtri", "gtri2"):
        a, b, c1, c2 = (BL, TR, TL, BR) if lid == "gtri" else (TL, BR, TR, BL)
        L(a, b, "main diagonal")
        for c in (c1, c2):
            f = foot(c, a, b); L(c, f, "perpendicular from a corner"); P(f, "golden triangle point (where the perpendicular meets the diagonal)")
    if lid == "dynsym":
        L(TL, BR, "descending diagonal"); L(BL, TR, "ascending diagonal")
        for c, a, b, n in ((TL, BL, TR, "top-left"), (BR, BL, TR, "bottom-right"), (TR, TL, BR, "top-right"), (BL, TL, BR, "bottom-left")):
            f = foot(c, a, b); L(c, to_edge(c, (f[0] - c[0], f[1] - c[1])), "reciprocal from the " + n + " corner")
            P(f, "eye where the " + n + " reciprocal meets a diagonal")
    return lines, points


LAYERS = ["thirds", "phi", "center", "diag", "diag45", "gtri", "gtri2", "dynsym"]
POINT_ON_LINES = ("thirds", "phi", "center", "diag45")


def _dist(p, q): return ((p[0] - q[0]) ** 2 + (p[1] - q[1]) ** 2) ** 0.5
def _dist_line(p, a, b):
    vx, vy = b[0] - a[0], b[1] - a[1]; return abs(vx * (a[1] - p[1]) - vy * (a[0] - p[0])) / ((vx * vx + vy * vy) ** 0.5)
def _dist_seg(p, a, b):
    vx, vy = b[0] - a[0], b[1] - a[1]; t = max(0, min(1, ((p[0] - a[0]) * vx + (p[1] - a[1]) * vy) / (vx * vx + vy * vy)))
    return _dist(p, (a[0] + t * vx, a[1] + t * vy))
def _angle(a, b):
    import math
    d = math.degrees(math.atan2(b[1] - a[1], b[0] - a[0])) % 180; return d
def _adiff(x, y):
    d = abs(x - y) % 180; return min(d, 180 - d)


def lens(m, W, H, plain=None, tol=TOL):
    """Every mark against every guide -> (tags, lit). The same rules as the Composition Lens page:
    a subject's centre counts left to right only (vertical lines); eyes against points first, then lines,
    for the grids and the 45° method; horizon and lines against lines of the same angle (within 5°);
    golden only when closer than the thirds; the 45° method for a point only when closer than both grids;
    the spiral is never a tag (it is judged). `plain`: how much of the frame outside the subject has no edges."""
    import math
    T, S = tol * min(W, H), min(W, H)
    an = []
    if "subject" in m:
        s = m["subject"]; an.append(("subject", "point", (W * (s["x0"] + s["x1"]) / 2, H * (s["y0"] + s["y1"]) / 2)))
    if "eyes" in m: an.append(("eyes", "point", (W * m["eyes"]["x"], H * m["eyes"]["y"])))
    if "horizon" in m: an.append(("horizon", "line", ((W * m["horizon"]["a"]["x"], H * m["horizon"]["a"]["y"]), (W * m["horizon"]["b"]["x"], H * m["horizon"]["b"]["y"]))))
    for i, l in enumerate(m.get("lines", [])): an.append(("line %d" % (i + 1), "line", ((W * l["a"]["x"], H * l["a"]["y"]), (W * l["b"]["x"], H * l["b"]["y"]))))
    res = {}
    grids = {k: _layer(k, W, H) for k in LAYERS}
    for lid in LAYERS:
        lines, points = grids[lid]; hits = []
        for what, kind, g in an:
            if kind == "point" and what == "subject":
                if lid in POINT_ON_LINES and lid != "diag45":
                    for a, b, label in lines:
                        if abs(a[0] - b[0]) <= 1 and _dist_seg(g, a, b) <= T: hits.append((what, label, _dist_seg(g, a, b) / S))
                continue
            if kind == "point":
                best = min(((_dist(g, p), label) for p, label in points), default=None)
                if best and best[0] <= T * 1.2:
                    hits.append((what, best[1], best[0] / S)); continue
                if lid in POINT_ON_LINES:
                    for a, b, label in lines:
                        d = _dist_seg(g, a, b)
                        if d <= T: hits.append((what, label, d / S))
            else:
                ang = _angle(*g)
                for a, b, label in lines:
                    if _adiff(ang, _angle(a, b)) > 5: continue
                    d = (_dist_line(g[0], a, b) + _dist_line(g[1], a, b)) / 2
                    if d <= T: hits.append((what, label, d / S))
        seen = set(); hits = [h for h in hits if not ((h[0], h[1]) in seen or seen.add((h[0], h[1])))]
        if lid == "phi":
            tl, tp = grids["thirds"]
            def closer(h):
                g = next(x[2] for x in an if x[0] == h[0])
                if isinstance(g[0], tuple):
                    ds = [(_dist_line(g[0], a, b) + _dist_line(g[1], a, b)) / 2 for a, b, _ in tl if _adiff(_angle(*g), _angle(a, b)) <= 5]
                elif "intersection" in h[1]: ds = [_dist(g, p) for p, _ in tp]
                else: ds = [_dist_seg(g, a, b) for a, b, label in tl if ("vertical" in label) == ("vertical" in h[1])]
                return not ds or h[2] < min(ds) / S
            hits = [h for h in hits if closer(h)]
        if lid == "diag45":
            gl = grids["thirds"][0] + grids["phi"][0]
            hits = [h for h in hits if not isinstance(next(x[2] for x in an if x[0] == h[0])[0], (int, float))
                    or h[2] < min(_dist_seg(next(x[2] for x in an if x[0] == h[0]), a, b) for a, b, _ in gl) / S]
        res[lid] = hits
    tags = []
    add = lambda t: t not in tags and tags.append(t)
    lit = lambda k: bool(res[k])
    if lit("thirds"):
        add("rule_of_thirds")
        if any("intersection" in h[1] for h in res["thirds"]): add("thirds_intersection")
        if any(h[0] == "horizon" for h in res["thirds"]): add("horizon_on_third")
    if lit("phi"): add("golden_rectangle")
    if lit("center"):
        if any(h[0] != "horizon" and ("vertical" in h[1] or h[1] == "centre") for h in res["center"]): add("centered")
        if any(h[0] == "horizon" for h in res["center"]): add("horizon_centered")
    if lit("diag"): add("diagonals")
    if lit("diag45"): add("diagonal_method")
    if lit("gtri") or lit("gtri2"): add("golden_triangle")
    if lit("dynsym"): add("dynamic_symmetry")
    if "horizon" in m:
        a, b = m["horizon"]["a"], m["horizon"]["b"]
        t = abs(math.degrees(math.atan2((b["y"] - a["y"]) * H, (b["x"] - a["x"]) * W)))
        t = min(t, 180 - t)
        if t <= 2: add("level_horizon")
        # ponytail: no Dutch angle from the model's line: three runs on 20 stills drew tilted lines on level
        # frames (a cart path, a table edge). Back when the horizon is measured from the pixels.
    for l in m.get("lines", []):
        dx, dy = (l["b"]["x"] - l["a"]["x"]) * W, (l["b"]["y"] - l["a"]["y"]) * H
        deg = abs(math.degrees(math.atan2(dy, dx))) % 180; slope = 180 - deg if deg > 90 else deg
        if 20 <= slope <= 70:
            rising = dx * -dy > 0
            add("ascending_diagonal" if rising else "descending_diagonal"); add("active_diagonal" if rising else "entrance_diagonal")
    if "subject" in m:
        s = m["subject"]; area = abs((s["x1"] - s["x0"]) * (s["y1"] - s["y0"]))
        if area < 0.10 and plain is not None and plain > 0.75: add("negative_space")
        if area > 0.60: add("fill_the_frame")
        f = m.get("facing")
        if f in ("left", "right"):
            ahead = 1 - s["x1"] if f == "right" else s["x0"]; behind = s["x0"] if f == "right" else 1 - s["x1"]
            if abs(ahead - behind) > ROOM:                                     # centred: neither
                add("rule_of_space" if ahead > behind else "short_sided")
    lit_list = [{"layer": k, "anchor": h[0], "on": h[1], "distance": round(h[2], 3)} for k in LAYERS for h in res[k]]
    return tags, lit_list


def plainness(frame, box):
    """How much of the frame outside the subject has no edges (sky, a wall, water, darkness): 0 to 1, or None."""
    try:
        from PIL import Image
        im = Image.open(frame).convert("L"); w = 160; h = max(2, round(160 * im.height / im.width)); im = im.resize((w, h))
        px = im.load(); out = plain = 0
        for y in range(1, h - 1):
            for x in range(1, w - 1):
                if box and box["x0"] <= x / w <= box["x1"] and box["y0"] <= y / h <= box["y1"]: continue
                out += 1
                if abs(px[x + 1, y] - px[x - 1, y]) + abs(px[x, y + 1] - px[x, y - 1]) <= 24: plain += 1
        return plain / out if out else None
    except Exception:
        return None


def composition(got, frame):
    """The model's marks -> the composition record kept on a shot: marks, tags, and what lit."""
    m = _anchors_from(got)
    try:
        from PIL import Image
        with Image.open(frame) as im: W, H = im.size
    except Exception:
        W, H = 1920, 1080
    tags, lit = lens(m, W, H, plainness(frame, m.get("subject")) if "subject" in m else None)
    return {"marks": m, "tags": tags, "lit": lit}


def transcribe(path, model):
    """What is said, with times, in the language it was said. Stretches Whisper
    marks as probably not speech are dropped: that is where it invents words."""
    import mlx_whisper
    tool("ffmpeg")
    r = mlx_whisper.transcribe(str(path), path_or_hf_repo=model, condition_on_previous_text=False,
                               word_timestamps=False, verbose=None)
    segs = [{"start": round(s["start"], 2), "end": round(s["end"], 2), "text": s["text"].strip()}
            for s in r.get("segments", [])
            if s.get("text", "").strip() and s.get("no_speech_prob", 0) < 0.6]
    return {"language": r.get("language", ""), "segments": segs} if segs else None


# ── one file ────────────────────────────────────────────────────────────────
def analyse(path, store, vision, whisper_model, themes, force, n, of, proxy=None, again=False, looker=None, known=None):
    fp = known.fingerprint(path) if known else fingerprint(path)       # always the original: that is what search finds
    out = store / fp[:2] / f"{fp}.json"
    pid = prompt_id(themes)
    if out.exists() and not force:
        try:
            old = json.loads(out.read_text())
            if again and old.get("version", 1) == 3 and old.get("prompt") == pid and old.get("model") == vision.name and looker is None:
                return compose_only(old, out, store / fp[:2] / fp, vision, path, n, of)
            if old.get("prompt") == pid and old.get("model") == vision.name and not (again and old.get("version", 1) < VERSION):
                changed = False
                pod = part_of_day(old.get("camera_clock", ""))
                if old.get("part_of_day", "") != pod:                         # the clock read right (0.13.34: midnight to 5 is night)
                    old["part_of_day"] = pod; changed = True
                if str(path) not in old.get("seen_at", []):          # the same footage, somewhere else too
                    old["seen_at"] = sorted(set(old.get("seen_at", [])) | {str(path)}); changed = True
                # Speech only, again: it failed last time, or a different speech
                # model is chosen now. The picture's description is kept.
                if whisper_model and (old.get("speech_failed") or old.get("whisper") not in ("", whisper_model)):
                    print(f"[{n}/{of}] {path.name} — speech again ({'it failed last time' if old.get('speech_failed') else 'new speech model'})")
                    say(file=path.name, n=n, of=of, step="speech")
                    try:
                        old["speech"] = transcribe(proxy or path, whisper_model)
                        old["whisper"] = whisper_model; old.pop("speech_failed", None)
                        result = "done"
                    except Exception as e:
                        old["speech_failed"] = str(e)[:200]
                        print(f"    could not transcribe ({e}) — its pictures stay described")
                        result = "speech"           # described; only its speech is missing (not "could not be described")
                    tmp = out.with_suffix(".json.new")
                    tmp.write_text(json.dumps(old, indent=1, ensure_ascii=False)); os.replace(tmp, out)
                    return result
                if changed:
                    out.write_text(json.dumps(old, indent=1, ensure_ascii=False))
                if old.get("version", 1) < VERSION:                          # kept: Describe again redoes it
                    print(f"[{n}/{of}] {path.name} — already described (an older version: Describe again adds what it lacks)")
                    return "older"
                print(f"[{n}/{of}] {path.name} — already described")
                return "already"
        except (OSError, ValueError):
            pass
    ext = path.suffix.lower()
    t0 = time.time()
    src = proxy or path                     # cuts and sound from the proxy when there is one; stills from the original
    duration, has_audio, has_video, clock = (0.0, False, True, "") if ext in IMAGE else probe(src)
    if proxy:                               # the camera clock is in the original
        clock = probe(path)[3] or clock
    if ext not in IMAGE and ext not in AUDIO and not has_video and not has_audio:
        # ffprobe could not read it at all: not described, so it is tried again next time
        raise RuntimeError("could not be read (ffprobe found no picture and no sound)")
    thumbs = store / fp[:2] / fp
    thumbs.mkdir(parents=True, exist_ok=True)
    rec = {"version": VERSION, "fingerprint": fp, "file": str(path), "seen_at": [str(path)],
           "kind": "image" if ext in IMAGE else "audio" if ext in AUDIO else "video",
           "duration": round(duration, 2), "camera_clock": clock, "part_of_day": part_of_day(clock),
           "model": vision.name, "prompt": pid, "whisper": "", "analysed": "",
           "shots": [], "speech": None, "failed_shots": 0, "read_from": "proxy" if proxy else "original"}
    print(f"[{n}/{of}] {path.name}", flush=True)

    if ext not in IMAGE and ext not in AUDIO and has_video and looker is not None and duration > 0 and looker.ready():
        describe_piles(path, proxy, duration, rec, thumbs, vision, looker, n, of, t0)
    elif ext in IMAGE or (ext not in AUDIO and has_video):
        cuts = [(0.0, 0.0)] if ext in IMAGE else shots_of(src, duration)
        pics = {"original": 0, "proxy": 0}
        kept, kept_still, joined = None, None, 0        # the last moment described of a long take, and its still
        with tempfile.TemporaryDirectory() as td:
            td = Path(td)
            for i, (a, b, take, k, of_take) in enumerate(moments(cuts)):
                frames = []
                if ext in IMAGE:
                    f = td / "f0.jpg"
                    frames = [str(f)] if image_still(path, f) else []
                else:
                    looks = sample_times(a, b) if not k else [max(a + (2.0 if a < 0.01 else 0.5), (a + b) / 2)]
                    for j, at in enumerate(looks):
                        # The still from the ORIGINAL: full quality for the model, and
                        # one seek reads only a few MB of it. The proxy is where the
                        # cuts were found and the sound is heard; its picture is only
                        # used when the original cannot give one (RAW, unreadable).
                        f = td / f"f{j}.jpg"
                        if frame(path, at, f):
                            pics["original"] += 1; frames.append(str(f))
                        elif proxy and frame(proxy, at, f):
                            pics["proxy"] += 1; frames.append(str(f))
                if not frames:
                    continue
                # A long take where nothing changed since the last moment described (a locked-off camera on an
                # empty street): that moment just lasts longer. Not described again, so Search does not list
                # the same picture twelve times, and the AI's time goes to moments where something happens.
                if k > 1 and kept is not None and kept.get("take") == take and same_picture(kept_still, frames[0]):
                    kept["end"] = round(b, 3); joined += 1
                    say(file=path.name, n=n, of=of, shot=i + 1, shots=len(moments(cuts)),
                        per_shot=round((time.time() - t0) / (i + 1), 1), failed=rec["failed_shots"])
                    continue
                shutil.copyfile(frames[0], thumbs / f"{i:04d}.jpg")          # the picture search shows
                got, raw, ok = vision.describe(frames)
                if not ok:
                    rec["failed_shots"] += 1
                shot = {"shot": i, "start": round(a, 3), "end": round(b, 3), **got}
                shot["composition"] = compose_safe(vision, frames[0])      # the still search shows is the one measured
                if k:
                    shot.update(take=take, moment=k, of=of_take)          # one moment of a long take
                    kept, kept_still = shot, thumbs / f"{i:04d}.jpg"
                else:
                    kept = None
                if raw:
                    shot["raw"] = raw
                rec["shots"].append(shot)
                say(file=path.name, n=n, of=of, shot=i + 1, shots=len(moments(cuts)),
                    per_shot=round((time.time() - t0) / (i + 1), 1), failed=rec["failed_shots"])
        rec["pictures_from"] = {k: v for k, v in pics.items() if v}     # which file each still came from
        if joined:
            rec["moments_unchanged"] = joined                             # joined to the moment before them
        for s in rec["shots"]:        # one title read by two frames, merged
            s["text_on_screen"] = merge_text([s.get("text_on_screen", [])])

    if whisper_model and (ext in AUDIO or has_audio):
        say(file=path.name, n=n, of=of, step="speech")
        try:
            rec["speech"] = transcribe(src, whisper_model)
            rec["whisper"] = whisper_model
        except Exception as e:
            rec["speech_failed"] = str(e)[:200]          # tried again next time, speech only
            print(f"    could not transcribe ({e})")

    rec["analysed"] = time.strftime("%Y-%m-%dT%H:%M:%S")
    tmp = out.with_suffix(".json.new")
    tmp.write_text(json.dumps(rec, indent=1, ensure_ascii=False))
    os.replace(tmp, out)
    per = (time.time() - t0) / max(len(rec["shots"]), 1)
    print(f"    {len(rec['shots'])} shots, {per:.1f}s each"
          + (f", {len(rec['speech']['segments'])} lines of speech ({rec['speech']['language']})" if rec["speech"] else "")
          + (f", {rec['failed_shots']} could not be read" if rec["failed_shots"] else "")
          + (f", {rec['moments_unchanged']} moments of long takes unchanged (joined to the one before, not described again)" if rec.get("moments_unchanged") else ""), flush=True)
    return "done"


def describe_piles(path, proxy, duration, rec, thumbs, vision, looker, n, of, t0):
    """Version 5. A look every 5 seconds (from the preview when there is one: small, quick to read), each made a
    fingerprint; looks alike in a row make a pile; one description per pile, from its middle look, read at full
    quality from the original. A 2-hour meeting at one table: 1,440 looks in seconds, a handful of piles, a
    handful of descriptions. No shot detector, no moments: piles do both (and shaky night footage is not cut
    into 1-second "shots")."""
    src = proxy or path
    pics = {"original": 0, "proxy": 0}
    with tempfile.TemporaryDirectory() as td:
        td = Path(td)
        times, looks = look_times(duration), []
        for j, t in enumerate(times):
            f = td / f"l{j:05d}.jpg"
            if frame(src, t, f, width=384) or (proxy and frame(path, t, f, width=384)):
                looks.append((t, str(f)))
            if j % 20 == 0:
                say(file=path.name, n=n, of=of, step="looking", shot=j + 1, shots=len(times))
        if not looks:
            raise RuntimeError("no picture could be read from it")
        groups = pile_groups(looker.vectors([f for _, f in looks]))
        rec.update(piles=True, looked_every=LOOK_EVERY, looks=len(looks))
        for i, g in enumerate(groups):
            # a pile runs from halfway between it and the pile before to halfway to the pile after
            a = 0.0 if i == 0 else (looks[g[0] - 1][0] + looks[g[0]][0]) / 2
            b = duration if i == len(groups) - 1 else (looks[g[-1]][0] + looks[g[-1] + 1][0]) / 2
            frames = []
            for k, at in enumerate([looks[g[len(g) // 2]][0]] + ([looks[g[0]][0]] if len(g) >= 3 else [])):
                f = td / f"p{i}_{k}.jpg"
                if frame(path, at, f):
                    pics["original"] += 1; frames.append(str(f))
                elif proxy and frame(proxy, at, f):
                    pics["proxy"] += 1; frames.append(str(f))
            if not frames:
                continue
            shutil.copyfile(frames[0], thumbs / f"{i:04d}.jpg")          # the picture search shows
            got, raw, ok = vision.describe(frames)
            if not ok:
                rec["failed_shots"] += 1
            shot = {"shot": i, "start": round(a, 3), "end": round(b, 3), **got, "looks": len(g)}
            # the composition (a second question per pile, nearly half the time: 0.13.50's test) is a pass of its own,
            # after describing, from this same still (compose_pass): findable first, judged after
            rec["composition_later"] = True
            shot["look_vector"] = pack_vector(looker.vectors([looks[x][1] for x in g]) if len(g) <= 64 else
                                              looker.vectors([looks[x][1] for x in g[::max(1, len(g) // 64)]]))
            if raw:
                shot["raw"] = raw
            shot["text_on_screen"] = merge_text([shot.get("text_on_screen", [])])
            rec["shots"].append(shot)
            say(file=path.name, n=n, of=of, shot=i + 1, shots=len(groups),
                per_shot=round((time.time() - t0) / (i + 1), 1), failed=rec["failed_shots"])
    rec["pictures_from"] = {k: v for k, v in pics.items() if v}
    print(f"    {len(looks):,} looks every {LOOK_EVERY:g} s, {len(groups):,} piles", flush=True)


def compose_safe(vision, frame):
    """The composition of one still, or None: a composition that cannot be read never costs the description."""
    try:
        return vision.compose(frame)
    except Exception as e:
        print(f"    composition not read ({e})")
        return None


def compose_only(old, out, thumbs, vision, path, n, of):
    """Describe again on a file described with version 3: only its composition is added, from the stills
    already saved beside its description. The video is not opened and nothing described is changed."""
    shots = old.get("shots") or []
    print(f"[{n}/{of}] {path.name} — composition only ({len(shots)} shots, from the stills already saved)", flush=True)
    t0 = time.time()
    for k, s in enumerate(shots):
        still = thumbs / f"{s.get('shot', k):04d}.jpg"
        if still.exists():
            s["composition"] = compose_safe(vision, str(still))
        say(file=path.name, n=n, of=of, shot=k + 1, shots=len(shots), step="composition",
            per_shot=round((time.time() - t0) / (k + 1), 1), failed=0)
    old["version"] = 4                                    # composition added; piles come only from Describe again
    tmp = out.with_suffix(".json.new")
    tmp.write_text(json.dumps(old, indent=1, ensure_ascii=False)); os.replace(tmp, out)
    return "done"


# ── the composition, a pass of its own (0.13.51) ────────────────────────────
# Describing (piles) leaves it for later: it is a second question per pile and was nearly half of describing's
# time. Once there is nothing to describe, the helper runs this over every file waiting for it, from the still kept
# beside each pile (the same still the description was made from): the video is not opened again.
COMPOSE_TRIES = 3

def compose_pass(store, make_vision):
    """Looks for the files waiting first, and loads the model (several GB) only if there are any. Each pile said
    as it goes, so the helper can stop it mid-file. A pile whose answer failed (the AI erred, out of memory) keeps
    the file waiting, tried again on a later pass, up to COMPOSE_TRIES times; a pile whose still is missing has
    nothing to retry from."""
    todo = []
    for f in Path(store).glob("*/*.json"):
        try:
            if json.loads(f.read_text()).get("composition_later"): todo.append(f)
        except (OSError, ValueError):
            continue
    print(f"{len(todo):,} file(s) waiting for their composition", flush=True)
    if not todo:
        print(f"RESULT {json.dumps({'files': 0})}", flush=True)
        return 0
    vision = make_vision()
    done = 0
    for n, f in enumerate(todo, 1):
        try: r = json.loads(f.read_text())
        except (OSError, ValueError): continue
        if not r.get("composition_later"):
            continue                                              # done meanwhile (a Describe again)
        shots, thumbs = r.get("shots") or [], f.with_suffix("")
        name, tries, failed = Path(r.get("file", f.name)).name, int(r.get("composition_tries", 0)) + 1, 0
        for k, sh in enumerate(shots):
            if sh.get("composition") is not None:
                continue
            print(f"[{n}/{len(todo)}] {name} — pile {k + 1} of {len(shots)}", flush=True)
            still = thumbs / f"{sh.get('shot', k):04d}.jpg"
            if not still.exists():
                sh["composition"] = None; continue
            got = compose_safe(vision, str(still))
            if got is None and tries < COMPOSE_TRIES:
                failed += 1; sh.pop("composition", None)          # left waiting: tried again on a later pass
            else:
                sh["composition"] = got
        if failed:
            r["composition_tries"] = tries
        else:
            r.pop("composition_later", None); r.pop("composition_tries", None)
        tmp = f.with_suffix(".json.new")
        tmp.write_text(json.dumps(r, indent=1, ensure_ascii=False)); os.replace(tmp, f)
        done += 1
        print(f"[{n}/{len(todo)}] {name} — composition of {len(shots)} pile(s)"
              + (f", {failed} to try again later" if failed else ""), flush=True)
    print(f"RESULT {json.dumps({'files': done})}", flush=True)
    return done


# ── faces: who is in the footage (Manage → People) ──────────────────────────
# Every face in the stills already saved is found and given a fingerprint (128 numbers); faces whose fingerprints
# are close are one group, most likely one person. Nobody is named here: a group gets a name, or is discarded, by
# a person in Manage → People, and only a named group ever reaches Search. Nothing leaves this machine.
#   YuNet (finds a face; MIT, © 2020 Shiqi Yu) and SFace (its fingerprint; Apache 2.0), both from OpenCV's own
#   model zoo, run by OpenCV (opencv-python-headless, Apache 2.0). Each model's file is checked against the
#   fingerprint written here before it is used.
FACE_ZOO = "https://github.com/opencv/opencv_zoo/raw/main/models/"
FACE_FIND = ("face_detection_yunet/face_detection_yunet_2023mar.onnx", "8f2383e4dd3cfbb4553ea8718107fc0423210dc964f9f4280604804ed2552fa4")
FACE_TELL = ("face_recognition_sface/face_recognition_sface_2021dec.onnx", "0ba9fbfa01b5270c96627c4ef784da859931e02f04419c829e83484087c34e79")
FACE_SURE = 0.85            # how sure the finder must be that it is a face
FACE_SMALL = 48             # a face narrower than this on the still is too small to tell people apart
FACE_SAME = 0.45            # how alike a face must be to a group to join it (SFace's own line for "the same person" is 0.363)
FACE_PHOTO = 2560           # a photo's faces are found on the photo itself, made no larger than this: on its still (700 wide)
                            # a face at an event is some 22 wide, under FACE_SMALL, and 83% of a folder of photos had no face kept
                            # (0.18.17, measured on a real one: 159 photos, 60 faces from their stills, 484 from the photos)
FACE_LIKE = 0.42            # a group this alike to a named person's own faces is told to the pages (faces_like), which join it
                            # at their own line or offer it
FACES_V = 1
FACES_SHOW = 300                                # seconds between two groupings while faces are looked for
FACE_NEAR = 0.55                                # two groups this alike are offered as one person (measured on a real archive: the same man in two
                                                # groups was 0.88 alike; the twelve people filmed most were under 0.46 to each other)


def faces_ready(models, tell=print):
    """What finding faces needs, said as it goes: OpenCV and numpy in this Python (they come with the describing
    tools: ingest.py AI_PINS; installed here, at the same versions, only into a Python made by hand without them),
    and the two models, fetched once and each checked against its fingerprint."""
    need = [pkg for mod, pkg in (("numpy", "numpy==2.5.3"), ("cv2", "opencv-python-headless==5.0.0.93")) if not _has_module(mod)]
    if need:
        tell(f"installing what finding faces needs: {', '.join(need)} (once, about 60 MB) …")
        r = subprocess.run([sys.executable, "-m", "pip", "install", "--disable-pip-version-check", *need], capture_output=True, text=True)
        if r.returncode:
            raise RuntimeError(f"{', '.join(need)} could not be installed: " + ((r.stderr or r.stdout).strip().splitlines() or ["?"])[-1][:200])
    models = Path(models); models.mkdir(parents=True, exist_ok=True)
    out = []
    for rel, sha in (FACE_FIND, FACE_TELL):
        f = models / rel.split("/")[-1]
        if not f.exists() or hashlib.sha256(f.read_bytes()).hexdigest() != sha:
            tell(f"fetching the face model {f.name} (once) …")
            import urllib.request
            tmp = f.with_suffix(".new")
            try:
                with urllib.request.urlopen(FACE_ZOO + rel, timeout=120) as r, open(tmp, "wb") as o: shutil.copyfileobj(r, o)
            except OSError as e:
                raise RuntimeError(f"{f.name} could not be fetched from github.com ({str(e)[:160]}): the network may block it")
            if hashlib.sha256(tmp.read_bytes()).hexdigest() != sha:
                tmp.unlink(); raise RuntimeError(f"{f.name} is not the file expected (its fingerprint differs): not used")
            os.replace(tmp, f)
        out.append(str(f))
    return out


def face_groups(vectors, quality, cents, counts, same=FACE_SAME):
    """Which group each new face joins: the group it is most alike, when alike enough, else a new one. The clearest
    faces first, so a group starts from a good picture. cents and counts are the groups there already (their middle
    fingerprint and how many faces made it) and are added to in place; returns each face's group, by its place."""
    import numpy as np
    out = [0] * len(vectors)
    if not len(vectors): return out
    d, n = len(vectors[0]), len(cents)
    C = np.zeros((max(64, 2 * n), d), dtype=np.float32)          # room for twice the groups; doubled when full
    if n: C[:n] = np.asarray(cents, dtype=np.float32)
    for i in sorted(range(len(vectors)), key=lambda k: -quality[k]):
        v = np.asarray(vectors[i], dtype=np.float32); j = -1
        if n:
            s = C[:n] @ v; j = int(s.argmax())
            if s[j] < same: j = -1
        if j < 0:
            if n == len(C): C = np.vstack([C, np.zeros_like(C)])
            C[n] = v; counts.append(1); j = n; n += 1
        else:
            m = (C[j] * counts[j] + v) / (counts[j] + 1); C[j] = m / (np.linalg.norm(m) + 1e-9); counts[j] += 1
        out[i] = j
    cents[:] = [[round(float(x), 4) for x in row] for row in C[:n]]
    return out


def faces_pass(store, models):
    """The faces of every described video not looked at yet, from its stills (the video is not opened): written
    beside its description as <fingerprint>.faces, then every new face joins a group (_faces/groups, what Manage →
    People reads). Each file said as it goes, so the helper can stop it; a stop loses at most the file it was on,
    and the grouping is done from what is on disk the next time."""
    store = Path(store); fdir = store / "_faces"
    every = list(store.glob("*/*.json"))
    todo = [f for f in every if not f.with_suffix(".faces").exists()]
    # photos looked at on their still (before 0.18.17) are looked at again, on the photo: found once, by reading what
    # each file is, and marked when none is left (a photo whose drive is away waits, and the mark with it)
    # left: how many of them, by where they are (the first three folders of the path), so a drive's card can say
    # how far its photos' faces are read (0.18.18); kept with the groups, and counted down as the pass goes
    mark, again, waits, left = fdir / "photos-read", [], 0, {}
    top = lambda path: "/".join(str(path).split("/")[:4])
    if not mark.exists():
        for f in every:
            try:
                if "photo" in json.loads(f.with_suffix(".faces").read_text()): continue
                what = json.loads(f.read_text())
                if what.get("kind") != "image": continue
            except (OSError, ValueError): continue
            again.append(f); left[top(what.get("file", ""))] = left.get(top(what.get("file", "")), 0) + 1
        todo += again
    again = set(again)
    print(f"{len(todo):,} described file(s) not looked at for faces yet" + (f" ({len(again):,} of them photos, looked at again on the photo itself)" if again else ""), flush=True)
    done = 0; last = time.time(); ended = not todo
    if todo:
        faces_group(store, len(every), left=left)  # what an earlier, stopped pass found is in People at once
        import base64
        det_f, rec_f = faces_ready(models, lambda line: print(line, flush=True))
        import cv2, numpy as np
        det = cv2.FaceDetectorYN.create(det_f, "", (640, 360), FACE_SURE, 0.3, 200); rec = cv2.FaceRecognizerSF.create(rec_f, "")
        for n, f in enumerate(todo, 1):
            thumbs, faces = f.with_suffix(""), []
            try: what = json.loads(f.read_text())
            except (OSError, ValueError): continue
            name = Path(what.get("file", f.name)).name
            stills = sorted(thumbs.glob("*.jpg"))[:60] if thumbs.is_dir() else []
            photo, src = None, {}
            if what.get("kind") == "image":
                if os.path.isfile(what.get("file", "")):
                    photo = photo_read(what["file"]); src = {"photo": int(photo is not None)}       # 0: a kind OpenCV does not open; its still it is
                else:
                    waits += 1                    # its drive is away: its still for now, the photo when it is back
                    if f in again: continue
            if f in again:                        # said before its faces are written again: a stop between the two loses nothing
                with open(fdir / "again", "a") as o: o.write(f.stem + "\n")
            for still in ([stills[0] if stills else Path("0.jpg")] if photo is not None else stills):
                img = photo if photo is not None else cv2.imread(str(still))
                if img is None: continue
                h, w = img.shape[:2]; det.setInputSize((w, h))
                got = det.detect(img)[1]
                for b in ([] if got is None else got):
                    if b[2] < FACE_SMALL or b[3] < FACE_SMALL: continue
                    e = rec.feature(rec.alignCrop(img, b)).flatten(); e = e / (np.linalg.norm(e) + 1e-9)
                    # where the face is, as parts of the still (so any size of it can show the face), and its fingerprint packed
                    faces.append([int(still.stem), round(float(b[0]) / w, 4), round(float(b[1]) / h, 4), round(float(b[2]) / w, 4), round(float(b[3]) / h, 4),
                                  round(float(b[14]), 3), int(b[2]), base64.b64encode(e.astype(np.float16).tobytes()).decode()])
            tmp = f.with_suffix(".faces.new")
            tmp.write_text(json.dumps({"v": FACES_V, "faces": faces, **src})); os.replace(tmp, f.with_suffix(".faces"))
            done += 1
            if f in again and "photo" in src: left[top(what.get("file", ""))] -= 1
            print(f"[{n}/{len(todo)}] {name} — faces: {len(faces)}", flush=True)
            if time.time() - last > FACES_SHOW:    # People fills as it goes, not only when the whole archive is done
                faces_group(store, len(every), left=left); last = time.time()
        ended = True                               # a stop ends this process before here: the mark is then not written
    if ended and not waits: mark.write_text("")
    if waits and mark.exists(): mark.unlink()      # a new photo whose drive was away: looked for again, with the rest
    grouped = faces_group(store, len(every), like=True, left=left)
    print(f"RESULT {json.dumps({'files': done, **grouped})}", flush=True)
    return done


def photo_read(path):
    """A photo itself, as OpenCV reads it (turned as its camera says), no larger than FACE_PHOTO; None when it cannot
    be read (its drive is away, or a kind OpenCV does not open: its still is used then)."""
    import cv2
    try:
        if not path or not os.path.isfile(path): return None
        img = cv2.imread(path, cv2.IMREAD_REDUCED_COLOR_2)           # half size: a 24-megapixel JPEG opens four times faster
        if img is not None and max(img.shape[:2]) < FACE_PHOTO: img = cv2.imread(path)
        if img is None: return None
        h, w = img.shape[:2]; k = FACE_PHOTO / max(h, w)
        return cv2.resize(img, (int(w * k), int(h * k)), interpolation=cv2.INTER_AREA) if k < 1 else img
    except Exception:
        return None


def faces_like(store, groups, named, least=FACE_LIKE):
    """Which named person each group not yet theirs looks like, by that person's own faces and not their middle one
    (0.18.17): a person named has hundreds of real faces (smiling, side-on, in sunglasses), and a new face far from
    their average is often close to several of those. named: what the pages keep and write beside the groups
    (_faces/named): {"people": {group: [the groups joined to it]}, "not": {group: [files said not to be them]}}.
    A group's score for a person: the middle one, over its faces, of how alike each is to its three closest faces
    of that person. Faces in a file said not to be them count against: a group closer to those is not theirs.
    -> {group: [person's group, score]} for the best person of each group, when at least `least`.
    ponytail: reads every .faces each time (a minute or two on an archive); a kept table of vectors if it gets slow."""
    import base64, numpy as np
    people = {int(k): {int(k), *map(int, v)} for k, v in (named.get("people") or {}).items()}
    if not people: return {}
    owner = {g: r for r, gs in people.items() for g in gs}
    nots = {int(k): set(v) for k, v in (named.get("not") or {}).items()}
    at = {}                                                          # (file, still, x) -> the group it is in
    for g, faces in groups.items():
        for x in faces: at[(x[0], x[1], round(x[2], 4))] = int(g)
    vecs, gid, fps = [], [], []
    for f in sorted(Path(store).glob("*/*.faces")):
        try: got = json.loads(f.read_text()).get("faces", [])
        except (OSError, ValueError): continue
        for x in got:
            g = at.get((f.stem, x[0], round(x[1], 4)))
            if g is None: continue
            vecs.append(np.frombuffer(base64.b64decode(x[7]), dtype=np.float16)); gid.append(g); fps.append(f.stem)
    if not vecs: return {}
    M = np.asarray(vecs, dtype=np.float32); M /= np.linalg.norm(M, axis=1, keepdims=True) + 1e-9
    gid = np.asarray(gid); own = np.asarray([owner.get(int(g), -1) for g in gid])
    bad = np.asarray([own[i] >= 0 and fps[i] in nots.get(int(own[i]), ()) for i in range(len(gid))])
    roots = [r for r in people if int(((own == r) & ~bad).sum()) >= 3]      # three real faces at least to be told by
    loose = np.flatnonzero(own < 0)
    if not roots or not len(loose): return {}
    ref = [M[(own == r) & ~bad] for r in roots]; neg = [M[(own == r) & bad] for r in roots]
    T = np.zeros((len(loose), len(roots)), dtype=np.float32); N = np.zeros_like(T)
    for a in range(0, len(loose), 2048):                                    # in parts: 2,048 faces against a person's at a time
        part = M[loose[a:a + 2048]]
        for j in range(len(roots)):
            T[a:a + 2048, j] = np.sort(part @ ref[j].T, axis=1)[:, -3:].mean(axis=1)
            if len(neg[j]): N[a:a + 2048, j] = (part @ neg[j].T).max(axis=1)
    out, lg = {}, gid[loose]
    order = np.argsort(lg, kind="stable"); cuts = np.flatnonzero(np.diff(lg[order])) + 1
    for rows in np.split(order, cuts):
        sc = np.median(T[rows], axis=0); sc[np.median(N[rows], axis=0) >= sc] = 0     # closer to who they are not
        j = int(sc.argmax())
        if sc[j] >= least: out[str(int(lg[rows[0]]))] = [roots[j], round(float(sc[j]), 3)]
    return out


def faces_near(cents, groups, near=None, most=4):
    """Groups that look like the same person though they were not joined (a person filmed years apart, with and
    without glasses): for each group in more than one video, the few groups closest to it, when close enough.
    People offers these, one click each ("Is this …?"); nothing is joined by itself. -> {group: [[other, alike], …]}"""
    near = FACE_NEAR if near is None else near
    ids = [int(k) for k, f in groups.items() if len({x[0] for x in f}) > 1 and int(k) < len(cents)]
    if len(ids) < 2: return {}
    import numpy as np
    M = np.asarray([cents[i] for i in ids], dtype=np.float32); M /= np.linalg.norm(M, axis=1, keepdims=True) + 1e-9
    out = {}
    for a in range(0, len(ids), 2000):                 # in parts: 2,000 groups against all at a time
        S = M[a:a + 2000] @ M.T
        for r, row in enumerate(S):
            row[a + r] = -1
            best = [j for j in np.argsort(-row)[:most] if row[j] >= near]
            if best: out[str(ids[a + r])] = [[ids[j], round(float(row[j]), 3)] for j in best]
    return out


def faces_group(store, of=0, like=False, left=None):
    """Every face not in a group yet joins one. A group keeps its number for good (a name given to it in Manage
    stays with it), so groups are only ever added to: nothing already grouped is moved. `of`: how many described
    files there are, kept with the groups so People can say how far the looking is. Files looked at again
    (_faces/again: a photo, on the photo itself): the faces its still gave leave their groups, and what the photo
    gave joins as new. like: also which named person each group looks like (faces_like), at the end of a pass; between, the last
    answer is kept."""
    import base64
    store = Path(store); fdir = store / "_faces"; fdir.mkdir(exist_ok=True)
    try: st = json.loads((fdir / "state").read_text())
    except (OSError, ValueError): st = {"cents": [], "counts": [], "done": []}
    try: was_g = json.loads((fdir / "groups").read_text())
    except (OSError, ValueError): was_g = {}
    groups = was_g.get("groups", {})
    try: again = set((fdir / "again").read_text().split())
    except OSError: again = set()
    if again:
        st["done"] = [x for x in st["done"] if x not in again]
        for g in groups: groups[g] = [x for x in groups[g] if x[0] not in again]      # a group left empty keeps its number
    likes = was_g.get("like", {})
    was, new, vecs, qual = set(st["done"]), [], [], []
    for f in sorted(store.glob("*/*.faces")):
        if f.stem in was: continue
        try: got = json.loads(f.read_text()).get("faces", [])
        except (OSError, ValueError): continue
        st["done"].append(f.stem)
        if got:
            import numpy as np
            for x in got:
                new.append([f.stem] + x[:6]); qual.append(x[5] * min(x[6], 160))
                vecs.append(np.frombuffer(base64.b64decode(x[7]), dtype=np.float16).astype(np.float32).tolist())
    if new:
        for face, g in zip(new, face_groups(vecs, qual, st["cents"], st["counts"])):
            groups.setdefault(str(g), []).append(face)
    if like:
        try: named = json.loads((fdir / "named").read_text())
        except (OSError, ValueError): named = {}
        likes = faces_like(store, groups, named)
    for name, what in (("state", st), ("groups", {"v": FACES_V, "made": int(time.time()), "looked": len(st["done"]), "of": max(of, len(st["done"])),
                                                   "groups": groups, "near": faces_near(st["cents"], groups), "like": likes,
                                                   "photos_left": {k: v for k, v in (was_g.get("photos_left", {}) if left is None else left).items() if v > 0}})):
        tmp = fdir / (name + ".new"); tmp.write_text(json.dumps(what)); os.replace(tmp, fdir / name)
    if again:                                      # only now: what was said while this ran stays for the next time
        try: left = [x for x in (fdir / "again").read_text().split() if x not in again]; (fdir / "again").write_text("".join(x + "\n" for x in left))
        except OSError: pass
    return {"faces": len(new), "groups": len(groups)}


# ── fingerprints: a test (Manage → Describe → Measure fingerprints) ─────────
# A small model turns each still into a fingerprint (768 numbers); stills that look alike get fingerprints close
# together, so a long take's moments fall into a few piles, and words can be searched by look. This only measures,
# on stills already described: how fast on this Mac, and how many piles the long takes make. Nothing is changed.
FP_MODEL = "google/siglip-base-patch16-224"     # Apache 2.0; PyTorch (BSD) and transformers (Apache 2.0), not GPL
FP_PILE = 0.85                                  # a still joins the pile when this alike to its first still


def piles_of(vectors, alike=FP_PILE):
    """Stills of one clip in time order, as fingerprints (unit vectors) -> how many piles: a still joins the
    current pile when it is at least `alike` to the pile's first still, else it starts a new one."""
    n, head = 0, None
    for v in vectors:
        if head is None or float(sum(a * b for a, b in zip(head, v))) < alike:
            n, head = n + 1, v
    return n


def _has_module(name):
    import importlib.util
    try:
        return importlib.util.find_spec(name) is not None
    except (ImportError, ValueError):
        return False


LOOK_EVERY = 5.0                                # piles: one look every 5 seconds (enough to find footage; cheap on a 2-hour take)


def fp_ready(tell=print):
    """What fingerprints need, installed once, each piece checked on its own (transformers is already there for
    describing, so checking only it left out protobuf and sentencepiece). Says what it installs."""
    need = [pkg for mod, pkg in (("torch", "torch"), ("transformers", "transformers"), ("sentencepiece", "sentencepiece"),
                                 ("google.protobuf", "protobuf")) if not _has_module(mod)]
    if need:
        tell(f"installing what fingerprints need: {', '.join(need)} (once{', about 300 MB' if 'torch' in need else ''}) …")
        r = subprocess.run([sys.executable, "-m", "pip", "install", "--disable-pip-version-check", *need], capture_output=True, text=True)
        if r.returncode:
            raise RuntimeError(f"{', '.join(need)} could not be installed: " + ((r.stderr or r.stdout).strip().splitlines() or ["?"])[-1][:200])


class Looker:
    """The fingerprint model, loaded once per run. ready() False (said once) when it cannot be: describing then
    goes on the older way (shots and moments), never stops for it."""
    def __init__(self, tell=print):
        self.tell, self.model, self.why = tell, None, ""

    def ready(self):
        if self.model is None and not self.why:
            try:
                fp_ready(self.tell)
                import torch
                from transformers import AutoModel, AutoProcessor
                self.tell(f"loading the fingerprint model {FP_MODEL} (downloaded once, about 800 MB) …")
                self.dev = "mps" if torch.backends.mps.is_available() else "cpu"
                try:
                    self.model = AutoModel.from_pretrained(FP_MODEL).eval().to(self.dev); self.proc = AutoProcessor.from_pretrained(FP_MODEL)
                except OSError as e:
                    raise RuntimeError(f"the model could not be downloaded from huggingface.co ({str(e)[:200]}): the network may block it")
            except Exception as e:
                self.why = str(e)[:240]
                print(f"    piles not available ({self.why}): described the older way, shot by shot", flush=True)
        return self.model is not None

    def vectors(self, paths):
        """Stills -> fingerprints (unit vectors, a list per still), 32 stacked into one tensor at a time."""
        import torch
        from PIL import Image
        out = []
        with torch.no_grad():
            for i in range(0, len(paths), 32):
                v = self.model.get_image_features(**self.proc(images=[Image.open(x).convert("RGB") for x in paths[i:i + 32]],
                                                            return_tensors="pt").to(self.dev))
                out += torch.nn.functional.normalize(getattr(v, "pooler_output", v), dim=-1).cpu().tolist()
        return out


def look_times(duration, every=LOOK_EVERY):
    """When to look: from 2 s in (never the start of a recording), then every 5 s; a clip under 4 s, its middle."""
    if duration < 4:
        return [round(max(duration, 0) / 2, 3)]
    t, out = min(2.0, duration / 4), []
    while t < duration:
        out.append(round(t, 3)); t += every
    return out


def pile_groups(vectors, alike=FP_PILE):
    """Looks in time order -> piles (lists of their indexes): a look joins the current pile when it is at least
    `alike` to the pile's first look, else it starts a new pile."""
    groups, head = [], None
    for i, v in enumerate(vectors):
        if head is None or float(sum(a * b for a, b in zip(head, v))) < alike:
            groups.append([i]); head = v
        else:
            groups[-1].append(i)
    return groups


def pack_vector(vectors):
    """A pile's fingerprint, kept with its description: the mean of its looks, as half-precision floats in base64
    (about 2 KB), for searching by look and grouping takes later."""
    import base64, struct
    n = len(vectors); m = [sum(v[k] for v in vectors) / n for k in range(len(vectors[0]))]
    norm = sum(x * x for x in m) ** 0.5 or 1.0
    return base64.b64encode(struct.pack(f"<{len(m)}e", *[x / norm for x in m])).decode()


def unpack_vector(text):
    import base64, struct
    b = base64.b64decode(text); return list(struct.unpack(f"<{len(b) // 2}e", b))


def measure_fingerprints(store, limit=500):
    t0 = time.time()
    fp_ready(lambda line: print(line, flush=True))
    import torch
    from transformers import AutoModel, AutoProcessor
    from PIL import Image
    dev = "mps" if torch.backends.mps.is_available() else "cpu"
    print(f"loading the fingerprint model {FP_MODEL} (downloaded once, about 800 MB) …", flush=True)
    try:
        model = AutoModel.from_pretrained(FP_MODEL).eval().to(dev); proc = AutoProcessor.from_pretrained(FP_MODEL)
    except OSError as e:                    # what transformers raises when it cannot reach huggingface.co or find the files
        raise RuntimeError(f"the model could not be downloaded from huggingface.co ({str(e)[:200]}): the network may block it")
    except Exception as e:                  # anything else is said as it is, never blamed on the network
        raise RuntimeError(f"the model could not be loaded: {type(e).__name__}: {str(e)[:200]}")
    clips = {}
    for d in Path(store).glob("*/*"):
        if d.is_dir():
            st = sorted(d.glob("[0-9][0-9][0-9][0-9].jpg"))
            if st: clips[d.name] = st
    picked, n = [], 0
    for fp, st in sorted(clips.items(), key=lambda x: -len(x[1])):      # long takes first: where piles matter
        if n >= limit: break
        st = st[:limit - n]; picked.append((fp, st)); n += len(st)
    if not n:
        raise RuntimeError("no stills to measure on: nothing is described on this Mac yet")
    # every still in one line, stacked 32 at a time into one tensor (32 x 3 x 224 x 224): one pass of the model each
    flat = [(fp, x) for fp, st in picked for x in st]
    vecs, t1 = {}, time.time()
    with torch.no_grad():
        for i in range(0, len(flat), 32):
            part = flat[i:i + 32]
            v = model.get_image_features(**proc(images=[Image.open(x).convert("RGB") for _, x in part], return_tensors="pt").to(dev))
            v = torch.nn.functional.normalize(getattr(v, "pooler_output", v), dim=-1).cpu().tolist()
            for (fp, _), vec in zip(part, v):
                vecs.setdefault(fp, []).append(vec)
            print(f"fingerprinted {i + len(part)} of {n} stills", flush=True)
    secs = time.time() - t1
    long = {fp: v for fp, v in vecs.items() if len(v) >= 3}
    res = {"model": FP_MODEL, "device": "the graphics chip" if dev == "mps" else "the processor", "stills": n,
           "seconds": round(secs, 1), "per_second": round(n / secs, 1) if secs else 0, "clips": len(vecs),
           "long_takes": len(long), "moments": sum(len(v) for v in long.values()), "piles": sum(piles_of(v) for v in long.values()),
           "total_seconds": round(time.time() - t0)}
    print("RESULT " + json.dumps(res), flush=True)
    return res


# ── ways of describing: a test (Manage → Describe → Compare ways of describing) ─────────────────────────
# The same clips described three ways, each step timed, and the descriptions kept side by side to judge by eye:
#   now       pictures from the original (5K/4K over the network), the full answer, plus the composition (a 2nd call)
#   preview   pictures from the 720p preview, the full answer, no composition
#   short     pictures from the preview, a shorter answer (no ages, setting, mood; fewer tags), no composition
# Written to a folder of its own (tests/ on the archive), never to the descriptions: nothing is changed.
SHORT_DROP = ("  ages ", "  setting ", "  mood ")

def short_prompt(themes):
    lines, skip = [], False
    for ln in prompt_text(themes).split("\n"):
        if ln.startswith("  ") and not ln.startswith("    "):          # a key's first line
            skip = ln.startswith(SHORT_DROP)
        elif not ln.startswith("    "):
            skip = False
        if not skip:
            lines.append(ln.replace("array of 3-8 short", "array of 3-5 short"))
    return "\n".join(lines)


def _timed(fn, *a, **k):
    t = time.time(); r = fn(*a, **k); return r, time.time() - t


def test_clips(store, archive, proxies, short=5, long=5):
    """Clips already described on this Mac that still have their original and preview: short ones (10 s to 1 min)
    and long takes (3 min or more), picked from different folders."""
    got = {"short": [], "long": []}; folders = set()
    recs = list(Path(store).glob("*/*.json")); random.Random(7).shuffle(recs)
    for f in recs:
        if len(got["short"]) >= short and len(got["long"]) >= long: break
        try: r = json.loads(f.read_text())
        except (OSError, ValueError): continue
        if r.get("kind") != "video": continue
        d, path = float(r.get("duration") or 0), Path(r.get("file") or "")
        kind = "short" if 10 <= d <= 60 else "long" if d >= 180 else ""
        if not kind or len(got[kind]) >= (short if kind == "short" else long) or path.parent in folders: continue
        px = proxy_of(path, archive, proxies)
        if px is None or not path.exists(): continue
        folders.add(path.parent); got[kind].append((path, px, d))
    return got["short"] + got["long"]


def compare_ways(store, out_dir, model, archive, proxies, themes, per_clip=3):
    t_all = time.time()
    clips = test_clips(store, archive, proxies)
    if not clips:
        raise RuntimeError("no clips to test on: none described here still has its original and its preview")
    print(f"testing on {len(clips)} clips ({sum(1 for c in clips if c[2] <= 60)} short, {sum(1 for c in clips if c[2] > 60)} long)", flush=True)
    vision = Vision(model, themes); looker = Looker(lambda line: print(line, flush=True))
    vision.load()                     # before the clock starts: loading is not describing
    if not looker.ready():
        raise RuntimeError("the fingerprint model is not ready, so piles cannot be made")
    full_q, short_q = prompt_text(themes), short_prompt(themes)
    ways = {w: {"seconds": 0.0, "calls": 0, "answer_chars": 0} for w in ("now", "preview", "short")}
    clips_out = []
    for n, (path, px, dur) in enumerate(clips, 1):
        print(f"clip {n} of {len(clips)}: {path.name} ({dur:.0f} s)", flush=True)
        c = {"file": str(path), "duration": round(dur, 1), "steps": {}, "piles": []}
        with tempfile.TemporaryDirectory() as td:
            td = Path(td)
            _, c["steps"]["open"] = _timed(lambda: (fingerprint(path), probe(px), probe(path)))     # what every file costs first
            looks, t0 = [], time.time()
            for j, t in enumerate(look_times(dur)):
                f = td / f"l{j:05d}.jpg"
                if frame(px, t, f, width=384): looks.append((t, str(f)))
            c["steps"]["looks"] = time.time() - t0
            if not looks:
                print("  no picture could be read from its preview: left out", flush=True); continue
            groups, c["steps"]["fingerprints"] = _timed(lambda: pile_groups(looker.vectors([f for _, f in looks])))
            c["looks"], c["pile_count"] = len(looks), len(groups)
            picked = groups if len(groups) <= per_clip else [groups[round(i * (len(groups) - 1) / max(1, per_clip - 1))] for i in range(per_clip)]
            for i, g in enumerate(picked):
                at = looks[g[len(g) // 2]][0]; pile = {"at": round(at, 1)}
                fo, fp_ = td / f"o{i}.jpg", td / f"p{i}.jpg"
                _, pile["picture_original"] = _timed(frame, path, at, fo)
                _, pile["picture_preview"] = _timed(frame, px, at, fp_)
                for way, pic, q, toks in (("now", fo, full_q, 420), ("preview", fp_, full_q, 420), ("short", fp_, short_q, 260)):
                    if not pic.exists(): continue
                    raw, secs = _timed(vision.ask, [str(pic)], question=q, tokens=toks)
                    got = parse_json(raw)
                    pile[way] = {"seconds": round(secs, 1), "answer_chars": len(raw),
                                 "description": (got or {}).get("description", "") if isinstance(got, dict) else "",
                                 "text_on_screen": (got or {}).get("text_on_screen", []) if isinstance(got, dict) else [],
                                 "read": isinstance(got, dict)}
                if fo.exists():
                    _, pile["composition"] = _timed(compose_safe, vision, str(fo))
                c["piles"].append(pile)
                print(f"  pile {i + 1} of {len(picked)} at {at:.0f} s: now {pile.get('now', {}).get('seconds', '?')} s, "
                      f"preview {pile.get('preview', {}).get('seconds', '?')} s, short {pile.get('short', {}).get('seconds', '?')} s", flush=True)
        # one file, each way, as describing would really do it: opening, looks and fingerprints once, then every pile
        k = c["pile_count"] / max(1, len(c["piles"]))
        avg = lambda key: sum(p.get(key, 0) for p in c["piles"]) * k
        avgw = lambda way: sum(p.get(way, {}).get("seconds", 0) for p in c["piles"]) * k
        base = c["steps"]["open"] + c["steps"]["looks"] + c["steps"]["fingerprints"]
        c["per_way"] = {"now": base + avg("picture_original") + avgw("now") + avg("composition"),
                        "preview": base + avg("picture_preview") + avgw("preview"),
                        "short": base + avg("picture_preview") + avgw("short")}
        c["steps"] = {k_: round(v, 1) for k_, v in c["steps"].items()}
        c["per_way"] = {k_: round(v, 1) for k_, v in c["per_way"].items()}
        for w in ways:
            ways[w]["seconds"] += c["per_way"][w]
            for p in c["piles"]:
                if w in p: ways[w]["calls"] += 1; ways[w]["answer_chars"] += p[w]["answer_chars"]
        clips_out.append(c)
    n = len(clips_out)
    if not n:
        raise RuntimeError("no picture could be read from the previews of the clips picked")
    per = {w: round(v["seconds"] / n, 1) for w, v in ways.items()}
    part = lambda key: round(sum(p.get(key, 0) for c in clips_out for p in c["piles"]) / max(1, sum(len(c["piles"]) for c in clips_out)), 1)
    res = {"clips": n, "per_file": per, "picture_original": part("picture_original"), "picture_preview": part("picture_preview"),
           "composition": part("composition"), "open": round(sum(c["steps"]["open"] for c in clips_out) / n, 1),
           "minutes": round((time.time() - t_all) / 60)}
    res["note"] = (f"Describing test on {n} clips, seconds per file: now {per['now']}, from the preview {per['preview']}, "
                   f"preview + shorter answer {per['short']}. A picture from the original takes {res['picture_original']} s, "
                   f"from the preview {res['picture_preview']} s; the composition call {res['composition']} s per pile.")
    out_dir = Path(out_dir)
    if not out_dir.parent.is_dir():           # the archive dropped: never make a folder where the share mounts
        raise RuntimeError(f"{out_dir.parent} cannot be reached, so the result could not be written")
    out_dir.mkdir(exist_ok=True)
    stamp = time.strftime("%Y%m%d-%H%M")
    (out_dir / f"ways-{stamp}.json").write_text(json.dumps({"result": res, "clips": clips_out}, indent=1, ensure_ascii=False))
    md = [f"# Describing test, {time.strftime('%Y-%m-%d %H:%M')}", "", res["note"], ""]
    for c in clips_out:
        md += [f"## {Path(c['file']).name} ({c['duration']:.0f} s, {c['pile_count']} piles)", "",
               f"Seconds for the whole file: now {c['per_way']['now']} · preview {c['per_way']['preview']} · short {c['per_way']['short']}", ""]
        for p in c["piles"]:
            md.append(f"**At {p['at']:.0f} s**")
            for w in ("now", "preview", "short"):
                if w in p:
                    md.append(f"- {w} ({p[w]['seconds']} s): {p[w]['description'] or '(not read)'}"
                              + (f" · on screen: {' / '.join(p[w]['text_on_screen'])}" if p[w]['text_on_screen'] else ""))
            md.append("")
    (out_dir / f"ways-{stamp}.md").write_text("\n".join(md))
    res["report"] = str(out_dir / f"ways-{stamp}.md")
    print("RESULT " + json.dumps(res), flush=True)
    return res


def proxy_of(path, archive, proxies):
    """The proxy made for an original, if there is one: same path under the
    proxies folder, as .mp4. Reading it is several times faster than reading
    4K MXF over the network, and describes the same pictures and sound."""
    if not archive or not proxies:
        return None
    p, a = str(path), str(archive).rstrip("/")
    if not p.startswith(a + "/"):
        return None
    cand = Path(proxies) / Path(p[len(a) + 1:]).with_suffix(".mp4")
    return cand if cand.exists() and cand.stat().st_size > 0 else None


def media_under(target, tell=None):
    """Every video, sound and picture under target. A big folder over the share takes minutes to list: tell
    (if given) hears how many so far, every 500."""
    t = Path(target)
    if t.is_file():
        return [t]
    out = []
    for p in t.rglob("*"):
        if p.suffix.lower() in VIDEO | IMAGE | AUDIO and not p.name.startswith(("._", ".")) \
                and not any(s in str(p) + "/" for s in SKIP_PARTS) and not NOT_FOOTAGE.search(str(p).lower()):
            out.append(p)
            if tell and len(out) % 500 == 0:
                tell(len(out))
    return sorted(out)


def themes_from(url):
    """The theme list lives in rules.json, so it can be changed without code."""
    if url:
        try:
            with urllib.request.urlopen(url.rstrip("/") + "/rules.json", timeout=15) as r:
                t = (json.loads(r.read().decode()).get("analysis") or {}).get("themes")
                if t:
                    return [str(x) for x in t]
        except Exception:
            pass
    return DEFAULT_THEMES


def main():
    ap = argparse.ArgumentParser(description=__doc__.split("\n\n")[0])
    ap.add_argument("target", nargs="?", help="a folder or one file")
    ap.add_argument("--store", help="where the descriptions go, e.g. /Volumes/VIDEO/_rushes/analysis")
    ap.add_argument("--url", default="", help="Rushes, for the theme list")
    ap.add_argument("--model", default=DEFAULT_MODEL)
    ap.add_argument("--whisper", default=DEFAULT_WHISPER, help="'' to skip speech")
    ap.add_argument("--force", action="store_true", help="describe again even if already done")
    ap.add_argument("--again", action="store_true", help="describe again the files described with an older version (Describe again)")
    ap.add_argument("--archive", default="", help="the archive root, to find each file's proxy")
    ap.add_argument("--proxies", default="", help="where the proxies are (same paths, as .mp4)")
    ap.add_argument("--selftest", action="store_true")
    ap.add_argument("--measure-fingerprints", action="store_true", help="a test: fingerprint stills already described (--store)")
    ap.add_argument("--stills", action="store_true", help="describe still images too: a folder of photos added to Rushes (0.17.0)")
    ap.add_argument("--no-piles", action="store_true", help="describe the older way: shots and moments, no fingerprints")
    ap.add_argument("--compose-pass", action="store_true", help="add the composition to files described without it (--store)")
    ap.add_argument("--faces-pass", action="store_true", help="find the faces in the stills of described files, and group them (--store)")
    ap.add_argument("--models", default="", help="where the face models are kept (fetched there once)")
    ap.add_argument("--compare-ways", default="", help="a test: describe a few clips three ways, timed, written to this folder")
    a = ap.parse_args()
    if a.selftest:
        return selftest()
    if a.measure_fingerprints:
        try:
            measure_fingerprints(a.store)
            return 0
        except Exception as e:
            print(f"FAILED {e}", flush=True)
            return 1
    if a.compose_pass:
        compose_pass(a.store, lambda: Vision(a.model, themes_from(a.url)))
        return 0
    if a.faces_pass:
        try:
            faces_pass(a.store, a.models or str(Path(a.store).parent / "models"))
            return 0
        except Exception as e:
            print(f"FAILED {e}", flush=True)
            return 1
    if a.compare_ways:
        try:
            compare_ways(a.store, a.compare_ways, a.model, a.archive, a.proxies, themes_from(a.url))
            return 0
        except Exception as e:
            print(f"FAILED {e}", flush=True)
            return 1
    if not a.target or not a.store:
        ap.error("a folder or file, and --store, are needed")
    say(step="listing the folder …")
    files = media_under(a.target, lambda k: say(step=f"listing the folder: {k:,} files so far …"))
    if not files:
        print(f"nothing to describe under {a.target}")
        return 0
    themes = themes_from(a.url)
    store = Path(a.store); store.mkdir(parents=True, exist_ok=True)
    print(f"{len(files)} file(s) · model {a.model} · speech {a.whisper or 'off'} · question {prompt_id(themes)}")
    vision = Vision(a.model, themes, lambda line: (print(line, flush=True), say(step=line)))     # loaded when first needed
    looker = None if a.no_piles else Looker(lambda line: (print(line, flush=True), say(step=line)))
    known = Known(store)
    counts = {"done": 0, "already": 0, "older": 0, "speech": 0, "failed": 0}
    # Video and sound only (0.13.45): photos, graphics and the frames of renders (thousands of JPG and PNG
    # files, often black or a lens flare) took hours of the AI for nothing worth finding.
    # A folder of photos added to Rushes (--stills, 0.17.0) is the one place they are described.
    stills = [] if a.stills else [f for f in files if f.suffix.lower() in IMAGE]
    files = [f for f in files if a.stills or f.suffix.lower() not in IMAGE]
    if stills:
        print(f"{len(stills):,} still image(s) left out (photos, graphics, frames of renders): describing is for video and sound")
    said = 0.0
    for n, f in enumerate(files, 1):
        try:
            got = analyse(f, store, vision, a.whisper, themes, a.force, n, len(files),
                          proxy_of(f, a.archive, a.proxies), a.again, looker, known)
            counts[got] += 1
            if got in ("already", "older") and time.time() - said > 2:      # walking past what is done: said, not silent
                said = time.time(); say(n=n, of=len(files), step="checking the files already described")
        except Exception as e:                       # one bad file never stops the folder
            counts["failed"] += 1
            print(f"    could not describe {f.name}: {e}", flush=True)
    say(finished=True, **counts)
    print(f"\ndescribed {counts['done']}, already described {counts['already']}, could not {counts['failed']}"
          + (f", speech failed on {counts['speech']} (their pictures are described)" if counts["speech"] else "")
          + (f", {counts['older']} described with an older version (kept)" if counts["older"] else ""))
    return 0


def selftest():
    # faces: alike ones join a group, a different one starts its own, and a group already there keeps its number
    if _has_module("numpy"):
        a1, a2, b1 = [1.0, 0.0, 0.0], [0.96, 0.28, 0.0], [0.0, 0.0, 1.0]
        cents, counts = [], []
        assert face_groups([a1, b1, a2], [3, 2, 1], cents, counts) == [0, 1, 0] and counts == [2, 1], "two alike are one group, the third its own"
        assert face_groups([b1, [0.0, 1.0, 0.0]], [1, 1], cents, counts) == [1, 2] and counts == [2, 2, 1], "a later face joins the group it is like; numbers never change"
        nr = faces_near([[1.0, 0.0, 0.0], [0.9, 0.44, 0.0], [0.0, 0.0, 1.0], [0.95, 0.31, 0.0]],
                        {"0": [["a"], ["b"]], "1": [["a"], ["c"]], "2": [["a"], ["b"]], "3": [["a"], ["a"]]})
        assert nr == {"0": [[1, 0.898]], "1": [[0, 0.898]]}, f"close groups are offered to each other; one far off, or in one video only, is not: {nr}"
        # 0.18.17: a group is told by a named person's own faces; a file said not to be them counts against; and a
        # file looked at again (a photo, on the photo itself) leaves its groups and joins as new
        import base64, numpy as np
        with tempfile.TemporaryDirectory() as td:
            st = Path(td); (st / "aa").mkdir()
            pack = lambda v: base64.b64encode((np.asarray(v, dtype=np.float32) / np.linalg.norm(v)).astype(np.float16).tobytes()).decode()
            def put(fp, vs): (st / "aa" / (fp + ".faces")).write_text(json.dumps({"v": 1, "faces": [[0, round(0.1 * i, 4), 0.1, 0.1, 0.1, 0.9, 100, pack(v)] for i, v in enumerate(vs)]}))
            A = [[1, 0.02 * k, 0, 0] for k in range(4)]
            put("a" * 24, A); put("b" * 24, [[1, 0.9, 0, 0], [1, 1.0, 0, 0]]); put("c" * 24, [[0, 0, 1, 0]]); put("d" * 24, [[1, 1.3, 0, 0], [1, 1.4, 0, 0], [1, 1.5, 0, 0]])
            gr = {"0": [["a" * 24, 0, round(0.1 * i, 4)] for i in range(4)], "1": [["b" * 24, 0, 0.0], ["b" * 24, 0, 0.1]], "2": [["c" * 24, 0, 0.0]],
                  "3": [["d" * 24, 0, round(0.1 * i, 4)] for i in range(3)]}
            lk = faces_like(st, gr, {"people": {"0": []}})
            assert set(lk) == {"1", "3"} and lk["1"][0] == 0 and 0.6 < lk["3"][1] < lk["1"][1] < 0.8, f"a group like a named person's own faces is told, one unlike is not: {lk}"
            assert faces_like(st, gr, {}) == {} and faces_like(st, gr, {"people": {"2": []}}) == {}, "nobody named, or one with under three faces: nothing told"
            lk = faces_like(st, gr, {"people": {"0": [3]}, "not": {"0": ["d" * 24]}})
            assert lk == {}, f"a group closer to the faces said not to be them is not theirs: {lk}"
            (st / "_faces").mkdir(); g0 = faces_group(st)
            g = json.loads((st / "_faces" / "groups").read_text())
            assert g0["faces"] == 10 and g["like"] == {}, g0
            (st / "_faces" / "named").write_text(json.dumps({"people": {next(k for k, v in g["groups"].items() if v[0][0] == "c" * 24): []}}))
            put("c" * 24, [[0, 0, 1, 0.1], [0, 0, 1, 0.2], [0, 0.1, 1, 0]]); (st / "_faces" / "again").write_text("c" * 24 + "\n")
            g1 = faces_group(st, like=True); g = json.loads((st / "_faces" / "groups").read_text())
            assert g1["faces"] == 3 and sum(1 for v in g["groups"].values() for x in v if x[0] == "c" * 24) == 3 and (st / "_faces" / "again").read_text() == "", (g1, g["groups"])
            # 0.18.18: how many photos still wait to be read on the photo itself is kept with the groups, by where they are
            faces_group(st, left={"/Volumes/a/b": 2, "/Volumes/a/c": 0}); faces_group(st)
            assert json.loads((st / "_faces" / "groups").read_text())["photos_left"] == {"/Volumes/a/b": 2}, "kept until a pass says again"
    th = DEFAULT_THEMES
    assert parse_json('Sure! {description: "a", tags: ["x",],}') == {"description": "a", "tags": ["x"]}
    assert parse_json('"ARC", "ARC", "AR') is None
    r = tidy({"description": "Aerial", "text_on_screen": ["RIVERTON", "Riverton", "CENTRAL PARK"],
              "people": 0, "shot_size": "WIDE", "time_of_day": "day", "themes": ["parks & recreation", "Space"],
              "tags": ["Aerial", "riverton", "aerial", "water park"], "ages": ["adult", "elder"]}, th)
    assert r["text_on_screen"] == ["RIVERTON", "CENTRAL PARK"], r
    assert r["tags"] == ["aerial", "water park"], r
    assert r["people"] == "none" and r["shot_size"] == "wide" and r["light"] == "unclear"
    assert r["themes"] == ["Parks & Recreation"] and r["ages"] == ["adult"]
    assert [people_of(x) for x in (1, 2, 5, 40, "Crowd")] == ["one", "two", "few", "crowd", "crowd"]
    assert merge_text([["CENTRAL PAR", "CENTRAL PARK", "RIVERTON"]]) == ["CENTRAL PARK", "RIVERTON"]
    assert tidy({"text_on_screen": ["RIVERTON", "❤️", "I"]}, th)["text_on_screen"] == ["RIVERTON"]   # the pieces of a split line
    assert tidy({"text_on_screen": ["❤️"]}, th)["text_on_screen"] == ["❤️"]                    # unless that is all there is
    assert tidy({"themes": []}, th)["themes"] == []                                             # no theme is an answer
    assert whole_shots([(0, 5), (5, 5.2), (5.2, 9), (9, 9.5)]) == [(0, 5.2), (5.2, 9.5)]
    assert whole_shots([(0, 0.4), (0.4, 6)]) == [(0, 6)] and whole_shots([(0, 0.4)]) == [(0, 0.4)]
    assert part_of_day("2025-12-03T15:20:11.000000Z") == "afternoon" and part_of_day("") == ""
    assert part_of_day("2026-10-17T02:19:04.000000Z") == "night" and part_of_day("2026-10-17T00:15:05Z") == "night", "after midnight is night"
    m = moments([(0.0, 6.0), (6.0, 216.0), (216.0, 226.0)])
    assert m[0] == (0.0, 6.0, 0, 0, 1) and all(x[2] == 1 for x in m[1:43]) and m[-1][2] == 2, m
    assert len([x for x in m if x[2] == 1]) == 42 and m[1][0] == 6.0 and m[42][1] == 216.0, "a 3.5-minute take: a moment every 5 s"
    assert [x[4] for x in m if x[2] == 2] == [2, 2], "10 s: two moments" 
    with tempfile.TemporaryDirectory() as td:
        p = Path(td) / "a.mov"; p.write_bytes(b"x" * 100)
        q = Path(td) / "b.mov"; q.write_bytes(b"x" * 100)
        assert fingerprint(p) == fingerprint(q) and len(fingerprint(p)) == 24
        q.write_bytes(b"y" * 100)
        assert fingerprint(p) != fingerprint(q)
        (Path(td) / "_rushes").mkdir(); (Path(td) / "_rushes" / "c.mov").write_bytes(b"z")
        for junk in ("Adobe Premiere Pro Video Previews/P.PRV/r.mov", "app/node_modules/pkg/index.d.mts", "Cache/c.mov", "_Recently Removed/d.mov"):
            (Path(td) / junk).parent.mkdir(parents=True); (Path(td) / junk).write_bytes(b"z")
        assert [x.name for x in media_under(td)] == ["a.mov", "b.mov"]
    assert prompt_id(th) == prompt_id(list(th)) and prompt_id(th) != prompt_id(th[:3])
    assert all(t >= 2.0 for t in sample_times(0.0, 10.0))          # never the start of a recording
    assert all(t >= 21.0 for t in sample_times(20.0, 30.0))        # never the first second of a shot
    assert sample_times(5.0, 6.0) == [5.5]                         # a short shot: its middle
    with tempfile.TemporaryDirectory() as td:
        arch, prox = Path(td) / "VIDEO", Path(td) / "VIDEO" / "PROXIES"
        (arch / "PARKS").mkdir(parents=True); (prox / "PARKS").mkdir(parents=True)
        (arch / "PARKS" / "A001.MXF").write_bytes(b"o"); (prox / "PARKS" / "A001.mp4").write_bytes(b"p")
        assert proxy_of(arch / "PARKS" / "A001.MXF", arch, prox) == prox / "PARKS" / "A001.mp4"
        assert proxy_of(arch / "PARKS" / "B.MXF", arch, prox) is None
    # the lens: the same tags as the Composition Lens page, on 20 stills marked by hand (768x432, frame fractions)
    B = lambda a, b, c, d: {"x0": a, "y0": b, "x1": c, "y1": d}
    P = lambda x, y: {"x": x, "y": y}
    H = lambda a, b, c, d: {"a": P(a, b), "b": P(c, d)}
    for m, want in [
        (dict(subject=B(.79, .30, .98, 1), eyes=P(.86, .39), facing="left", horizon=H(0, .55, .6, .55)), "golden_rectangle level_horizon rule_of_space"),
        (dict(subject=B(0, .24, .26, 1), lines=[H(.13, .12, .68, .42)]), ""),
        (dict(subject=B(.22, .24, .56, 1), eyes=P(.39, .42), horizon=H(.6, .5, 1, .5)), "golden_rectangle horizon_centered level_horizon"),
        (dict(subject=B(.53, .24, .62, .9), eyes=P(.565, .30), facing="left"), "rule_of_thirds rule_of_space"),
        (dict(subject=B(.49, .27, .76, .68), horizon=H(0, .6, 1, .6)), "golden_rectangle level_horizon"),
        (dict(subject=B(.42, .62, .58, .76), horizon=H(.12, .68, .55, .66)), "rule_of_thirds horizon_on_third centered level_horizon"),
        (dict(subject=B(.12, .36, .27, .84), eyes=P(.205, .39)), "golden_rectangle"),
        (dict(subject=B(.48, .20, .66, .85), horizon=H(0, .665, 1, .665)), "rule_of_thirds horizon_on_third level_horizon"),
        (dict(subject=B(.12, .20, .55, .95), eyes=P(.32, .47)), "rule_of_thirds"),
        (dict(subject=B(.13, .37, .27, .9), eyes=P(.18, .46), facing="right"), "rule_of_space"),
        (dict(subject=B(.13, .25, .42, .55), eyes=P(.35, .38)), "rule_of_thirds thirds_intersection diagonal_method"),
        (dict(subject=B(.6, .35, .8, .6)), ""),
        (dict(subject=B(.2, .05, .5, 1), eyes=P(.32, .16), facing="right"), "rule_of_thirds rule_of_space"),
        (dict(subject=B(.36, .25, .55, .75), eyes=P(.46, .37)), "rule_of_thirds golden_rectangle"),
        (dict(subject=B(.07, .15, .33, 1), eyes=P(.2, .27), facing="right"), "rule_of_space"),
        (dict(subject=B(.40, .20, .58, 1), eyes=P(.505, .29), facing="right"), "rule_of_thirds centered"),
        (dict(subject=B(.43, .43, .53, .60)), "centered"),
        (dict(subject=B(.42, .33, .58, .62), eyes=P(.45, .38), horizon=H(0, .64, 1, .64)), "rule_of_thirds horizon_on_third golden_rectangle centered level_horizon"),
        (dict(subject=B(.33, .12, .62, 1), eyes=P(.44, .25)), "centered diagonal_method"),
        ({}, "")]:
        assert sorted(lens(m, 768, 432)[0]) == sorted(want.split()), (m, lens(m, 768, 432))
    assert not {"dutch_angle", "level_horizon"} & set(lens({"horizon": H(0, .4, 1, .6)}, 768, 432)[0]), "a tilted line: no Dutch angle from the model"
    assert not {"rule_of_space", "short_sided"} & set(lens({"subject": B(.418, .2, .593, 1), "facing": "right"}, 768, 432)[0]), "centred: no space tag"
    assert _anchors_from({"subject": {"what": "a few words", "box": [0, 0, 500, 500]}})["what"] == ""
    assert "{{" not in COMPOSE and "judged" not in COMPOSE, "the composition question is sent as written"
    assert "negative_space" in lens({"subject": B(.1, .1, .2, .3)}, 768, 432, plain=.9)[0]
    assert "negative_space" not in lens({"subject": B(.1, .1, .2, .3)}, 768, 432, plain=.5)[0], "a busy frame is not negative space"
    m = _anchors_from({"subject": {"what": "a kite flyer", "box": [490, 270, 760, 680]}, "eyes": "no", "facing": "Left",
                       "horizon": [[0, 600], [1000, 600]], "lines": [[[1, 2]], "x"], "judged": ["silhouette"]})
    assert m["subject"]["x0"] == .49 and "eyes" not in m and m["facing"] == "left" and "lines" not in m and m["what"] == "a kite flyer"
    # a long take's moment that shows the same picture is not described again; one where people walked in is
    with tempfile.TemporaryDirectory() as td:
        from PIL import Image, ImageDraw
        street = Image.new("RGB", (768, 432), (120, 130, 140)); ImageDraw.Draw(street).rectangle((500, 150, 700, 380), fill=(220, 210, 160))
        car = street.copy(); ImageDraw.Draw(car).rectangle((60, 220, 110, 250), fill=(40, 40, 40))           # a car far off
        people = street.copy(); ImageDraw.Draw(people).rectangle((150, 40, 450, 432), fill=(30, 30, 30))      # people in front
        for name, im in (("a", street), ("b", car), ("c", people)): im.save(f"{td}/{name}.jpg")
        assert same_picture(f"{td}/a.jpg", f"{td}/b.jpg"), "a car far off: unchanged"
        assert not same_picture(f"{td}/a.jpg", f"{td}/c.jpg"), "people walking in: described"
        assert not same_picture(f"{td}/a.jpg", f"{td}/missing.jpg"), "a still that cannot be read: described"
    # speech that failed is tried again, speech only; the picture's description is kept
    global transcribe, say
    real, real_say = transcribe, say
    try:
        say = lambda **k: None
        with tempfile.TemporaryDirectory() as td:
            f = Path(td) / "a.mov"; f.write_bytes(b"x" * 100); store = Path(td) / "store"
            fp = fingerprint(f); out = store / fp[:2] / f"{fp}.json"; out.parent.mkdir(parents=True)
            vis = type("V", (), {"name": "m"})()
            out.write_text(json.dumps({"version": 2, "prompt": prompt_id(th), "model": "m", "whisper": "", "seen_at": [str(f)],
                                       "camera_clock": "2026-10-17T02:19:04Z", "part_of_day": "afternoon"}))
            assert analyse(f, store, vis, "", th, False, 1, 1) == "older", "described before moments in long takes: kept, said older"
            assert json.loads(out.read_text())["part_of_day"] == "night", "its part of day put right from its clock, nothing described again"
            out.write_text(json.dumps({"version": VERSION, "prompt": prompt_id(th), "model": "m", "whisper": "", "seen_at": [str(f)],
                                       "shots": [{"description": "kept"}], "speech_failed": "boom"}))
            transcribe = lambda p, m: {"language": "en", "segments": [{"start": 0, "end": 1, "text": "hi"}]}
            assert analyse(f, store, vis, "w", th, False, 1, 1) == "done"
            r = json.loads(out.read_text())
            assert r["speech"]["segments"][0]["text"] == "hi" and "speech_failed" not in r and r["shots"][0]["description"] == "kept"
            assert analyse(f, store, vis, "w", th, False, 1, 1) == "already"            # nothing left to do
            def boom(p, m): raise RuntimeError("no")
            transcribe = boom
            assert analyse(f, store, vis, "w2", th, False, 1, 1) == "speech"           # new speech model, failed: described, speech said apart
            assert json.loads(out.read_text())["speech_failed"] == "no"
            # version 3, Describe again: only the composition is added, from the stills already saved
            out.write_text(json.dumps({"version": 3, "prompt": prompt_id(th), "model": "m", "whisper": "", "seen_at": [str(f)],
                                       "shots": [{"shot": 0, "description": "kept"}, {"shot": 1, "description": "no still"}]}))
            (store / fp[:2] / fp).mkdir(); (store / fp[:2] / fp / "0000.jpg").write_bytes(b"jpg")
            vis.compose = lambda fr: {"tags": ["centered"], "seen": Path(fr).name}
            assert analyse(f, store, vis, "", th, False, 1, 1) == "older", "not asked: kept, said older"
            assert analyse(f, store, vis, "", th, False, 1, 1, again=True) == "done"
            r = json.loads(out.read_text())
            assert r["version"] == 4 and r["shots"][0] == {"shot": 0, "description": "kept", "composition": {"tags": ["centered"], "seen": "0000.jpg"}}
            assert "composition" not in r["shots"][1], r
            assert analyse(f, store, vis, "", th, False, 1, 1) == "older", "composition added; still older than piles"
    finally:
        transcribe, say = real, real_say
    with tempfile.TemporaryDirectory() as td:                   # a transparent render: on grey, not black
        from PIL import Image
        Image.new("RGBA", (40, 20), (0, 0, 0, 0)).save(f"{td}/t.png")
        assert image_still(f"{td}/t.png", f"{td}/t.jpg") and Image.open(f"{td}/t.jpg").convert("L").getpixel((5, 5)) > 100
    # piles: a still joins the pile while it is alike to the pile's first still
    assert piles_of([[1, 0], [0.99, 0.141], [0, 1], [0.1, 0.995], [1, 0]]) == 3 and piles_of([]) == 0
    assert _has_module("json") and not _has_module("no_such_module_here") and not _has_module("google.no_such")
    # piles: when to look, how looks pile, and a pile's fingerprint kept small
    assert look_times(2.0) == [1.0] and look_times(10.0) == [2.0, 7.0], "a 10 s clip: two looks, never the first frame"
    assert len(look_times(7200.0)) == 1440, "a 2-hour take: 1,440 looks"
    assert pile_groups([[1, 0], [0.99, 0.141], [0, 1], [0.1, 0.995], [1, 0]]) == [[0, 1], [2, 3], [4]]
    v = unpack_vector(pack_vector([[1.0, 0.0, 0.0], [0.8, 0.6, 0.0]]))
    assert len(v) == 3 and abs(sum(x * x for x in v) - 1) < 1e-3 and len(pack_vector([[0.5] * 768])) < 2100
    # through the whole loop: a 30 s take, empty street for 15 s, then people: 2 moments described, 4 joined
    global probe, shots_of, frame
    with tempfile.TemporaryDirectory() as td:
        from PIL import Image, ImageDraw
        street = Image.new("RGB", (768, 432), (120, 130, 140)); street.save(f"{td}/a.jpg")
        people = street.copy(); ImageDraw.Draw(people).rectangle((150, 40, 450, 432), fill=(30, 30, 30)); people.save(f"{td}/c.jpg")
        keep = probe, shots_of, frame, say
        try:
            probe = lambda p: (30.0, False, True, "")
            shots_of = lambda p, d: [(0.0, 30.0)]
            frame = lambda p, at, out: shutil.copyfile(f"{td}/{'a' if at < 15 else 'c'}.jpg", out) or True
            say = lambda **k: None
            asked = []
            vis = type("V", (), {"name": "m", "describe": lambda self, fr: (asked.append(1) or ({"description": "x"}, "", True)),
                                 "compose": lambda self, fr: None})()
            f = Path(td) / "take.mov"; f.write_bytes(b"v" * 100); store = Path(td) / "store"
            assert analyse(f, store, vis, "", th, False, 1, 1) == "done"
            r = json.loads((store / fingerprint(f)[:2] / f"{fingerprint(f)}.json").read_text())
            assert [(s["start"], s["end"]) for s in r["shots"]] == [(0.0, 15.0), (15.0, 30.0)] and len(asked) == 2, r["shots"]
            assert r["moments_unchanged"] == 4, r.get("moments_unchanged")
        finally:
            probe, shots_of, frame, say = keep
    # piles through the whole loop: 30 s, empty street then people; looks every 5 s pile into 2, one question each
    with tempfile.TemporaryDirectory() as td:
        from PIL import Image, ImageDraw
        Image.new("RGB", (768, 432), (120, 130, 140)).save(f"{td}/a.jpg")
        Image.new("RGB", (768, 432), (30, 30, 30)).save(f"{td}/c.jpg")
        keep = probe, frame, say
        try:
            probe = lambda p: (30.0, False, True, "")
            frame = lambda p, at, out, width=768: shutil.copyfile(f"{td}/{'a' if at < 15 else 'c'}.jpg", out) or True
            say = lambda **k: None
            asked = []
            vis = type("V", (), {"name": "m", "describe": lambda self, fr: (asked.append(len(fr)) or ({"description": "x"}, "", True)),
                                 "compose": lambda self, fr: None})()
            class FakeLooker:
                def ready(self): return True
                def vectors(self, paths): return [[1.0, 0.0] if Image.open(p).getpixel((0, 0))[0] > 100 else [0.0, 1.0] for p in paths]
            f = Path(td) / "meeting.mov"; f.write_bytes(b"m" * 100); store = Path(td) / "store"
            assert analyse(f, store, vis, "", th, False, 1, 1, looker=FakeLooker()) == "done"
            r = json.loads((store / fingerprint(f)[:2] / f"{fingerprint(f)}.json").read_text())
            assert r["version"] == VERSION and r["piles"] and r["looks"] == 6, r
            assert [(s["start"], s["end"], s["looks"]) for s in r["shots"]] == [(0.0, 14.5, 3), (14.5, 30.0, 3)], r["shots"]
            assert asked == [2, 2], "one question per pile, about its middle look and its first"
            assert unpack_vector(r["shots"][1]["look_vector"])[1] > 0.99
            assert r["composition_later"] and "composition" not in r["shots"][0], "describing leaves the composition for its own pass"
            seen = []
            rp = store / fingerprint(f)[:2] / f"{fingerprint(f)}.json"
            # an answer that fails keeps the file waiting, tried again later, given up after COMPOSE_TRIES
            def boom(self, fr): raise RuntimeError("out of memory")
            type(vis).compose = boom
            for t in range(1, COMPOSE_TRIES):
                assert compose_pass(store, lambda: vis) == 1
                r = json.loads(rp.read_text())
                assert r["composition_later"] and r["composition_tries"] == t and "composition" not in r["shots"][0], r
            type(vis).compose = lambda self, fr: seen.append(fr) or {"tags": ["rule of thirds"]}
            assert compose_pass(store, lambda: vis) == 1 and len(seen) == 2 and all(x.endswith((".jpg")) for x in seen)
            r = json.loads(rp.read_text())
            assert not r.get("composition_later") and not r.get("composition_tries") and r["shots"][1]["composition"] == {"tags": ["rule of thirds"]}
            loaded = []
            assert compose_pass(store, lambda: loaded.append(1) or vis) == 0 and not loaded, "nothing waiting: the model is not loaded"
            # given up after the last try: said as none, not tried forever
            r["composition_later"], r["composition_tries"] = True, COMPOSE_TRIES - 1
            for sh in r["shots"]: sh.pop("composition", None)
            rp.write_text(json.dumps(r)); type(vis).compose = boom
            assert compose_pass(store, lambda: vis) == 1
            r = json.loads(rp.read_text())
            assert not r.get("composition_later") and r["shots"][0]["composition"] is None
            class NoLooker:
                def ready(self): return False
            f2 = Path(td) / "old.mov"; f2.write_bytes(b"o" * 100)
            keep2 = shots_of
            shots_of = lambda p, d: [(0.0, 30.0)]
            try:
                assert analyse(f2, store, vis, "", th, False, 1, 1, looker=NoLooker()) == "done"
                r = json.loads((store / fingerprint(f2)[:2] / f"{fingerprint(f2)}.json").read_text())
                assert not r.get("piles") and r["shots"], "no fingerprint model: described the older way, never stopped"
            finally:
                shots_of = keep2
        finally:
            probe, frame, say = keep
    # a restart walks past the files already described without reading them again (0.13.53)
    with tempfile.TemporaryDirectory() as td:
        v = Path(td) / "clip.mov"; v.write_bytes(b"a" * 100)
        reads, real = [], fingerprint
        globals()["fingerprint"] = lambda p: reads.append(p) or real(p)
        try:
            k = Known(td); one = k.fingerprint(v)
            assert one == real(v) and len(reads) == 1
            assert k.fingerprint(v) == one and len(reads) == 1, "known: not read again"
            assert Known(td).fingerprint(v) == one and len(reads) == 1, "remembered across a restart"
            v.write_bytes(b"b" * 120)
            assert Known(td).fingerprint(v) == real(v) != one and len(reads) == 2, "a changed file is read again"
            odd = Path(td) / "a\tb.mov"; odd.write_bytes(b"c")
            Known(td).fingerprint(odd); assert all(len(l.split("\t")) == 4 for l in (Path(td) / ".known.tsv").read_text().splitlines())
        finally:
            globals()["fingerprint"] = real
        kt = Path(td) / ".known.tsv"; good = kt.read_text()
        kt.write_text(good + f"{v}\t120\t1\t0a74a8a")                     # a crash cut the last line short
        assert Known(td).m[str(v)][2] != "0a74a8a", "a cut line is not believed"
        kt.write_text(good + f"{v}\t120\t1\t0a74a8a\n")                   # a whole line, a cut fingerprint
        assert Known(td).m[str(v)][2] != "0a74a8a"
        kt.write_text(good + f"{v}\t1\t1\t0a7")                           # a cut line, then a new file
        nw = Path(td) / "new.mov"; nw.write_bytes(b"n"); Known(td).fingerprint(nw)
        assert str(nw) in Known(td).m, "the entry after a cut line is kept"
        kt.write_text(good * 2000); Known(td)
        assert len(kt.read_text().splitlines()) == len(Known(td).m), "written again without the repeats"
        heard = []
        for i in range(1001): (Path(td) / f"f{i}.mp4").write_bytes(b"")
        assert len(media_under(td, heard.append)) == 1004 and heard == [500, 1000], heard
    assert globals()["Vision"]("not-a-model", th).model is None, "the model loads only when first asked"
    # end to end: a restart over a folder already described lists it, walks past, never loads a model
    with tempfile.TemporaryDirectory() as td:
        src, store = Path(td) / "src", Path(td) / "store"; src.mkdir()
        for i in range(3):
            v = src / f"c{i}.mov"; v.write_bytes(bytes([i]) * 50)
            fp = fingerprint(v); (store / fp[:2]).mkdir(parents=True, exist_ok=True)
            (store / fp[:2] / f"{fp}.json").write_text(json.dumps({"version": VERSION, "prompt": prompt_id(themes_from("")),
                "model": "m", "file": str(v), "seen_at": [str(v)], "camera_clock": "", "part_of_day": part_of_day("")}))
        import io, contextlib
        out, argv = io.StringIO(), sys.argv
        sys.argv = ["analyze.py", str(src), "--store", str(store), "--model", "m", "--whisper", "", "--no-piles"]
        try:
            with contextlib.redirect_stdout(out): main()
        finally:
            sys.argv = argv
        o = out.getvalue()
        assert '"step": "listing the folder' in o and '"checking the files already described"' in o, o
        assert "loading the vision model" not in o and '"already": 3' in o, o
        assert len((store / ".known.tsv").read_text().splitlines()) == 3

    # the test of ways of describing: short question, clips picked, every way timed, a report beside, nothing described
    q = short_prompt(th)
    assert "  ages " not in q and "  mood " not in q and "  setting " not in q and "  description " in q and "3-5 short" in q and "  themes " in q
    global Vision, Looker
    with tempfile.TemporaryDirectory() as td:
        from PIL import Image
        Image.new("RGB", (64, 36), (120, 130, 140)).save(f"{td}/a.jpg")
        arch, pxs, store = Path(td) / "arch", Path(td) / "px", Path(td) / "store"
        for name, dur in (("Park/a.mov", 30), ("Hall/b.mov", 400), ("Pool/c.mov", 5)):
            o = arch / name; o.parent.mkdir(parents=True, exist_ok=True); o.write_bytes(b"x" * 10)
            pp = (pxs / name).with_suffix(".mp4"); pp.parent.mkdir(parents=True, exist_ok=True); pp.write_bytes(b"p")
            (store / "ab").mkdir(parents=True, exist_ok=True)
            (store / "ab" / f"{o.stem}.json").write_text(json.dumps({"kind": "video", "duration": dur, "file": str(o)}))
        keep = probe, frame, Vision, Looker
        try:
            probe = lambda p: (30.0, False, True, "")
            frame = lambda p, at, out, width=768: shutil.copyfile(f"{td}/a.jpg", out) or True
            class V:
                def __init__(self, *a): self.name = "m"
                def load(self): pass
                def ask(self, frames, extra="", question=None, tokens=420): return '{"description": "a park", "text_on_screen": ["OPEN"]}'
                def compose(self, f): return None
            class L:
                def __init__(self, tell): pass
                def ready(self): return True
                def vectors(self, paths): return [[1.0, 0.0] for _ in paths]
            Vision, Looker = V, L
            res = compare_ways(store, Path(td) / "tests", "m", arch, pxs, th)
            assert res["clips"] == 2 and set(res["per_file"]) == {"now", "preview", "short"}, res      # the 5 s clip is left out
            md = Path(res["report"]).read_text()
            assert "a park" in md and "on screen: OPEN" in md and "## b.mov" in md
            assert not list(store.glob("*/*/*.jpg")), "nothing written beside the descriptions"
        finally:
            probe, frame, Vision, Looker = keep
    print("analyze: all checks pass")
    return 0


if __name__ == "__main__":
    sys.exit(main())
