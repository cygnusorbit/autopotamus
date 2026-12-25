"""Build languages/<domain>-th.po and .mo from scripts/i18n/th.json. Run: python3 scripts/i18n.py"""
import json, pathlib, struct

ROOT = pathlib.Path(__file__).resolve().parent.parent
DOMAIN = ROOT.name if ROOT.name.startswith("autopotamus") else "autopotamus"
HEADER = "Content-Type: text/plain; charset=UTF-8\nLanguage: th\nPlural-Forms: nplurals=1; plural=0;\n"


def q(s):
    return json.dumps(s, ensure_ascii=False)


rows = json.loads((ROOT / "scripts/i18n/th.json").read_text(encoding="utf-8"))
(ROOT / "languages").mkdir(exist_ok=True)

po = ['msgid ""', "msgstr " + q(HEADER), ""]
mo = {"": HEADER}
for r in rows:
    po.append("msgid " + q(r["id"]))
    if r["plural"]:
        po += ["msgid_plural " + q(r["plural"]), "msgstr[0] " + q(r["str"]), ""]
        mo[r["id"] + "\0" + r["plural"]] = r["str"]
    else:
        po += ["msgstr " + q(r["str"]), ""]
        mo[r["id"]] = r["str"]
(ROOT / f"languages/{DOMAIN}-th.po").write_text("\n".join(po), encoding="utf-8")

keys = sorted(mo, key=lambda k: k.encode())
ids = [k.encode() for k in keys]
strs = [mo[k].encode() for k in keys]
n = len(keys)
otab, ttab = 28, 28 + 8 * n
offset = 28 + 16 * n
tables = []
blob = b""
for group in (ids, strs):
    for item in group:
        tables.append(struct.pack("<II", len(item), offset + len(blob)))
        blob += item + b"\0"
head = struct.pack("<7I", 0x950412DE, 0, n, otab, ttab, 0, 0)
(ROOT / f"languages/{DOMAIN}-th.mo").write_bytes(head + b"".join(tables) + blob)
print(f"{DOMAIN}-th: {n - 1} strings")
