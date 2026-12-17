"""One word for one thing, in what a person reads (0.18.21). Reads every page, leaves out comments and names in
code, and lists each line that uses a word Rushes does not."""
import re, sys, pathlib
HERE = pathlib.Path(__file__).resolve().parent.parent / "app"
FILES = sorted(list(HERE.glob("*.php")) + list(HERE.glob("db/*.php")))      # ponytail: the pages; what the Python parts write in their logs is read by the pages and keeps its words
PROSE = r"(?:(?<=[\s>(“\"·])|(?<=')(?![\w ]*'\s*(?:=>|\]|,|\))))"          # where a word in a sentence can start; not 'a key'
END = r"(?=[\s,:;!?<)…]|\.(?![a-z])|'(?!\s*(?:=>|\])))"                 # not a file's name (proxy.log)
CODE = ("=== 'proxies'", "const proxy =", "&& proxy,", "let asking", "if (asking)", "asking = new")                   # names in code that read like a word
BANNED = {
    "preview, not proxy": re.compile(PROSE + r"[Pp]rox(?:y|ies)\b" + END),
    "Rushes (or the helper), not the archive machine": re.compile(r"archive machine", re.I),
    "light copy is a preview": re.compile(r"light cop(?:y|ies)", re.I),
    "organize, not organise": re.compile(PROSE + r"(?:[Rr]e)?[Oo]rganis(?:e|ed|es|ing|ation)\b" + END),
    "catalog, not catalogue": re.compile(PROSE + r"[Cc]atalogues?\b" + END),
    # 0.18.22: "asking" as what Rushes is doing (who is asking whom?): what it does is said, checking, connecting
    "not asking": re.compile(PROSE + r"[Aa]sking\b" + END),
}
def shown(line, py):
    """the line without its comment"""
    if py: return re.sub(r"(^|\s)#.*$", "", line)
    s = line.strip()
    if s.startswith(("//", "*", "/*", "<!--", "#")): return ""
    return re.sub(r"(?<![:'\"])//.*$", "", line)
def found():
    out = []
    for f in FILES:
        doc = False
        for n, line in enumerate(f.read_text(encoding="utf-8").splitlines(), 1):
            if f.suffix == ".py":
                if line.strip().startswith(('"""', "'''")) or doc:
                    if line.count('"""') % 2 or line.count("'''") % 2: doc = not doc
                    continue
            t = shown(line, f.suffix == ".py")
            if any(c in t for c in CODE): continue
            for why, rx in BANNED.items():
                for m in rx.finditer(t): out.append((str(f.relative_to(HERE)), n, why, t[max(0, m.start() - 40):m.end() + 30].strip()))
    return out
if __name__ == "__main__":
    for x in found(): print("%s:%d  [%s]  …%s…" % x)
    print(len(found()), "found")
