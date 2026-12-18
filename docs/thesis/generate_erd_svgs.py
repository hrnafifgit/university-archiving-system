import ast
import math
import re
from html import escape
from pathlib import Path

THESIS_DIR = Path(__file__).resolve().parent
ERD_HTML = THESIS_DIR.parent / "erd_chen_synced.html"


def parse_erd_data():
    text = ERD_HTML.read_text(encoding="utf-8")

    e0_match = re.search(r"const E0=\[(.*?)\];", text, re.S)
    if not e0_match:
        raise RuntimeError("Could not find E0 in erd_chen_synced.html")

    e0_raw = re.sub(r",\s*[^,\[\]]*Math\.PI[^,\]]*", "", e0_match.group(1))
    e0_list = ast.literal_eval("[" + e0_raw + "]")
    entities = {}
    for row in e0_list:
        eid, lbl, x, y = row[0], row[1], float(row[2]), float(row[3])
        w = int(row[5])
        attrs = list(row[7])
        entities[eid] = {
            "id": eid,
            "label": lbl,
            "x": x,
            "y": y,
            "weak": (w == 1),
            "attrs": attrs,
        }

    r_match = re.search(r"const R=\[(.*?)\]\.map", text, re.S)
    if not r_match:
        raise RuntimeError("Could not find R in erd_chen_synced.html")

    r_list = ast.literal_eval("[" + r_match.group(1) + "]")
    rels = []
    for r in r_list:
        lb, a, c1, b, c2 = r[0], r[1], r[2], r[3], r[4]
        w_flag = r[5] if len(r) > 5 else ""
        o_pos = (float(r[7][0]), float(r[7][1])) if len(r) > 7 and r[7] else None
        ra = [item[0] for item in r[8]] if len(r) > 8 and r[8] else []
        rels.append(
            {
                "lb": lb,
                "a": a,
                "c1": c1.replace("!", ""),
                "t1": "!" in c1,
                "b": b,
                "c2": c2.replace("!", ""),
                "t2": "!" in c2,
                "weak": (w_flag == "w"),
                "pos": o_pos,
                "ra": ra,
            }
        )

    return entities, rels


def clean_attr(t: str) -> str:
    return re.sub(r"^[*~+#^@&%?!=$]+", "", t)


def is_key_attr(t: str) -> bool:
    return t.startswith("*") or t.startswith("#")


def is_derived_attr(t: str) -> bool:
    return "~" in t


def is_multivalued_attr(t: str) -> bool:
    return "=" in t


def approx_text_w(txt: str, px: float = 11.0) -> float:
    return max(34.0, len(txt) * (px * 0.56))


def rect_edge(cx: float, cy: float, hw: float, hh: float, px: float, py: float):
    dx, dy = px - cx, py - cy
    if abs(dx) < 1e-6 and abs(dy) < 1e-6:
        return cx, cy
    tx = hw / abs(dx) if abs(dx) > 1e-6 else 1e9
    ty = hh / abs(dy) if abs(dy) > 1e-6 else 1e9
    t = min(tx, ty)
    return cx + dx * t, cy + dy * t


def diamond_edge(cx: float, cy: float, hw: float, hh: float, px: float, py: float):
    dx, dy = px - cx, py - cy
    l = math.hypot(dx, dy) or 1.0
    nx, ny = dx / l, dy / l
    denom = abs(nx) / hw + abs(ny) / hh
    t = 1.0 / (denom or 1.0)
    return cx + nx * t, cy + ny * t


def ellipse_edge(cx: float, cy: float, rx: float, ry: float, px: float, py: float):
    dx, dy = px - cx, py - cy
    l = math.hypot(dx, dy) or 1.0
    nx, ny = dx / l, dy / l
    t = 1.0 / (math.hypot(nx / rx, ny / ry) or 1.0)
    return cx + nx * t, cy + ny * t


def draw_seg(x1, y1, x2, y2, total: bool) -> str:
    if not total:
        return f'<line x1="{x1:.1f}" y1="{y1:.1f}" x2="{x2:.1f}" y2="{y2:.1f}" stroke="#000000" stroke-width="1.2"/>'
    l = math.hypot(x2 - x1, y2 - y1) or 1.0
    nx, ny = -(y2 - y1) / l * 2.2, (x2 - x1) / l * 2.2
    return (
        f'<line x1="{x1+nx:.1f}" y1="{y1+ny:.1f}" x2="{x2+nx:.1f}" y2="{y2+ny:.1f}" stroke="#000000" stroke-width="1.15"/>'
        f'<line x1="{x1-nx:.1f}" y1="{y1-ny:.1f}" x2="{x2-nx:.1f}" y2="{y2-ny:.1f}" stroke="#000000" stroke-width="1.15"/>'
    )


def build_overview_svg(entities, rels) -> str:
    # Explicit generous coordinates for all 33 real entities on a 1380 x 840 canvas
    pos = {
        "qlv": (105, 115),
        "spec": (285, 115),
        "uni": (470, 75),
        "cou": (675, 75),
        "emp_qual": (340, 235),
        "jpos": (105, 255),
        "estatus": (105, 355),
        "emp_rec": (345, 355),
        "jtit": (105, 470),
        "pstat": (105, 590),
        "pay": (345, 550),
        "jgrd": (105, 725),
        "adm": (455, 725),
        "emp": (650, 395),
        "acs": (650, 725),
        "rnk": (650, 810),
        "hrc": (845, 725),
        "contract": (1090, 765),
        "emp_dec": (890, 610),
        "dtype": (1185, 610),
        "docs": (940, 460),
        "dtyp2": (1195, 420),
        "doc_ver": (1195, 515),
        "utyp": (735, 165),
        "org": (870, 240),
        "chg": (940, 70),
        "appr": (1185, 70),
        "usr": (980, 295),
        "role": (1175, 175),
        "perm": (1275, 295),
        "api_tok": (1250, 365),
        "ai_sess": (1065, 225),
        "ai_msg": (1265, 225),
    }
    # Shift slightly for better separation between org, utyp, ai_sess, usr, api_tok, dtyp2
    pos.update(
        {
            "utyp": (680, 175),
            "org": (825, 245),
            "chg": (900, 65),
            "appr": (1160, 65),
            "usr": (985, 285),
            "role": (1175, 165),
            "perm": (1285, 255),
            "api_tok": (1275, 335),
            "ai_sess": (1060, 385),
            "ai_msg": (1265, 415),
            "dtyp2": (1210, 495),
            "docs": (945, 480),
            "doc_ver": (1210, 565),
            "emp_dec": (790, 645),
            "dtype": (1015, 645),
            "hrc": (825, 735),
            "contract": (1150, 760),
            "rnk": (650, 815),
        }
    )

    # Custom diamond midpoints where straight midpoints could crowd
    custom_mid = {
        ("emp", "qlv"): (440, 295),          # مؤهل عند التعيين
        ("emp_qual", "emp_dec"): (555, 465), # بقرار_إيفاد
        ("emp", "pay"): (505, 475),          # له كشف راتب
        ("emp", "emp_rec"): (495, 370),      # له سجل
        ("emp", "org"): (735, 325),          # يعمل_في
        ("emp", "usr"): (815, 335),          # له حساب
        ("emp", "chg"): (785, 230),          # يخص
        ("usr", "chg"): (940, 175),          # يرفعه
        ("usr", "appr"): (1075, 175),        # يوافق
        ("usr", "org"): (905, 265),          # نطاقه
        ("usr", "perm"): (1150, 270),        # صلاحية_استثنائية
        ("usr", "api_tok"): (1145, 315),     # له مفتاح
        ("usr", "ai_sess"): (1022, 335),     # يُجري
        ("ai_sess", "ai_msg"): (1162, 400),  # تحتوي
        ("docs", "emp_qual"): (640, 355),    # تثبت مؤهلاً
        ("docs", "emp_dec"): (868, 560),     # تثبت قراراً
        ("docs", "contract"): (1110, 605),   # تثبت عقداً
        ("docs", "dtyp2"): (1080, 488),      # من نوع
        ("docs", "doc_ver"): (1080, 535),    # له إصدارات
        ("emp_dec", "dtype"): (902, 645),    # من نوع
        ("org", "utyp"): (752, 210),         # من نوع
        ("uni", "cou"): (572, 75),           # في دولة
        ("emp", "spec"): (470, 250),         # تخصصه الدقيق
    }

    W, H = 1380.0, 860.0
    out = [
        f'<svg viewBox="0 0 {int(W)} {int(H)}" width="{int(W)}" height="{int(H)}" xmlns="http://www.w3.org/2000/svg" dir="rtl">',
        f'<rect x="0" y="0" width="{int(W)}" height="{int(H)}" fill="#ffffff"/>',
    ]

    esize = {}
    for eid, e in entities.items():
        ew = max(86.0, approx_text_w(e["label"], 10.5) + 18.0)
        eh = 28.0
        esize[eid] = (ew, eh)

    diamonds_svg = []
    labels_svg = []
    for r in rels:
        ax, ay = pos[r["a"]]
        bx, by = pos[r["b"]]
        rx, ry = custom_mid.get((r["a"], r["b"]), ((ax + bx) / 2.0, (ay + by) / 2.0))

        rw = max(62.0, approx_text_w(r["lb"], 9.0) * 1.15 + 16.0)
        rh = 26.0

        ahw, ahh = esize[r["a"]][0] / 2.0 + (4 if entities[r["a"]]["weak"] else 0), esize[r["a"]][1] / 2.0 + (4 if entities[r["a"]]["weak"] else 0)
        bhw, bhh = esize[r["b"]][0] / 2.0 + (4 if entities[r["b"]]["weak"] else 0), esize[r["b"]][1] / 2.0 + (4 if entities[r["b"]]["weak"] else 0)

        p1x, p1y = rect_edge(ax, ay, ahw, ahh, rx, ry)
        d1x, d1y = diamond_edge(rx, ry, rw / 2.0, rh / 2.0, ax, ay)
        d2x, d2y = diamond_edge(rx, ry, rw / 2.0, rh / 2.0, bx, by)
        p2x, p2y = rect_edge(bx, by, bhw, bhh, rx, ry)

        out.append(draw_seg(p1x, p1y, d1x, d1y, r["t1"]))
        out.append(draw_seg(d2x, d2y, p2x, p2y, r["t2"]))

        c1x = p1x + (d1x - p1x) * 0.25
        c1y = p1y + (d1y - p1y) * 0.25
        c2x = d2x + (p2x - d2x) * 0.75
        c2y = d2y + (p2y - d2y) * 0.75
        labels_svg.append(
            f'<rect x="{c1x-8:.1f}" y="{c1y-6.5:.1f}" width="16" height="13" fill="#ffffff"/>'
            f'<text x="{c1x:.1f}" y="{c1y+3.5:.1f}" fill="#000000" font-size="9.5" font-weight="bold" text-anchor="middle">{escape(r["c1"])}</text>'
        )
        labels_svg.append(
            f'<rect x="{c2x-8:.1f}" y="{c2y-6.5:.1f}" width="16" height="13" fill="#ffffff"/>'
            f'<text x="{c2x:.1f}" y="{c2y+3.5:.1f}" fill="#000000" font-size="9.5" font-weight="bold" text-anchor="middle">{escape(r["c2"])}</text>'
        )

        if r["weak"]:
            k = 4.2
            pts_o = f"{rx:.1f},{ry-rh/2-k:.1f} {rx+rw/2+k*1.3:.1f},{ry:.1f} {rx:.1f},{ry+rh/2+k:.1f} {rx-rw/2-k*1.3:.1f},{ry:.1f}"
            diamonds_svg.append(f'<polygon points="{pts_o}" fill="#ffffff" stroke="#000000" stroke-width="1"/>')
        pts = f"{rx:.1f},{ry-rh/2:.1f} {rx+rw/2:.1f},{ry:.1f} {rx:.1f},{ry+rh/2:.1f} {rx-rw/2:.1f},{ry:.1f}"
        diamonds_svg.append(f'<polygon points="{pts}" fill="#ffffff" stroke="#000000" stroke-width="1.3"/>')
        diamonds_svg.append(
            f'<text x="{rx:.1f}" y="{ry+3.5:.1f}" fill="#000000" font-size="9" font-weight="bold" text-anchor="middle">{escape(r["lb"])}</text>'
        )

    # ISA node
    ix, iy = 650, 560
    ex, ey = pos["emp"]
    epx, epy = rect_edge(ex, ey, esize["emp"][0] / 2.0, esize["emp"][1] / 2.0, ix, iy)
    out.append(f'<line x1="{epx:.1f}" y1="{epy:.1f}" x2="{ix:.1f}" y2="{iy-14:.1f}" stroke="#000000" stroke-width="1.5"/>')
    for sub in ("acs", "adm", "hrc"):
        sx, sy = pos[sub]
        spx, spy = rect_edge(sx, sy, esize[sub][0] / 2.0, esize[sub][1] / 2.0, ix, iy)
        out.append(f'<line x1="{ix:.1f}" y1="{iy+14:.1f}" x2="{spx:.1f}" y2="{spy:.1f}" stroke="#000000" stroke-width="1.3"/>')
    diamonds_svg.append(f'<circle cx="{ix:.1f}" cy="{iy:.1f}" r="14" fill="#ffffff" stroke="#000000" stroke-width="1.6"/>')
    diamonds_svg.append(f'<text x="{ix:.1f}" y="{iy+4.5:.1f}" fill="#000000" font-size="13" font-weight="bold" text-anchor="middle">o</text>')
    diamonds_svg.append(f'<rect x="{ix+18:.1f}" y="{iy-8:.1f}" width="88" height="15" fill="#ffffff"/>')
    diamonds_svg.append(f'<text x="{ix+62:.1f}" y="{iy+3.5:.1f}" fill="#000000" font-size="9" text-anchor="middle">تخصص متداخل (جزئي)</text>')

    # Self-recursive relations
    ox, oy = pos["org"]
    ow, oh = esize["org"]
    out.append(
        f'<path d="M {ox-ow/2:.1f} {oy-8:.1f} C {ox-ow/2-38:.1f} {oy-22:.1f}, {ox-ow/2-38:.1f} {oy+22:.1f}, {ox-ow/2:.1f} {oy+8:.1f}" '
        f'fill="none" stroke="#000000" stroke-width="1.2" stroke-dasharray="3,2"/>'
    )
    labels_svg.append(f'<rect x="{ox-ow/2-82:.1f}" y="{oy-8:.1f}" width="54" height="14" fill="#ffffff"/>')
    labels_svg.append(f'<text x="{ox-ow/2-55:.1f}" y="{oy+3:.1f}" fill="#000000" font-size="8.5" text-anchor="middle">تبعية هرمية (1:N)</text>')

    spx, spy = pos["spec"]
    spw, sph = esize["spec"]
    out.append(
        f'<path d="M {spx-14:.1f} {spy-sph/2:.1f} C {spx-28:.1f} {spy-sph/2-30:.1f}, {spx+28:.1f} {spy-sph/2-30:.1f}, {spx+14:.1f} {spy-sph/2:.1f}" '
        f'fill="none" stroke="#000000" stroke-width="1.2" stroke-dasharray="3,2"/>'
    )
    labels_svg.append(f'<rect x="{spx-32:.1f}" y="{spy-sph/2-38:.1f}" width="64" height="13" fill="#ffffff"/>')
    labels_svg.append(f'<text x="{spx:.1f}" y="{spy-sph/2-28:.1f}" fill="#000000" font-size="8.5" text-anchor="middle">فرعي من (1:N)</text>')

    out.extend(diamonds_svg)
    out.extend(labels_svg)

    for eid, e in entities.items():
        cx, cy = pos[eid]
        ew, eh = esize[eid]
        if e["weak"]:
            out.append(f'<rect x="{cx-ew/2-4:.1f}" y="{cy-eh/2-4:.1f}" width="{ew+8:.1f}" height="{eh+8:.1f}" fill="#ffffff" stroke="#000000" stroke-width="1.1"/>')
        out.append(f'<rect x="{cx-ew/2:.1f}" y="{cy-eh/2:.1f}" width="{ew:.1f}" height="{eh:.1f}" fill="#ffffff" stroke="#000000" stroke-width="1.7"/>')
        out.append(f'<text x="{cx:.1f}" y="{cy+4:.1f}" fill="#000000" font-size="10" font-weight="bold" text-anchor="middle">{escape(e["label"])}</text>')

    out.append("</svg>")
    return "\n".join(out)


def _render_attr_oval(raw: str, clean_s: str, cx: float, cy: float, rx: float, ry: float) -> str:
    k = is_key_attr(raw)
    dv = is_derived_attr(raw)
    mv = is_multivalued_attr(raw)
    parts = []
    if mv:
        parts.append(f'<ellipse cx="{cx:.1f}" cy="{cy:.1f}" rx="{rx+3.5:.1f}" ry="{ry+3.5:.1f}" fill="#ffffff" stroke="#000000" stroke-width="1"/>')
    dash = ' stroke-dasharray="3,2"' if dv else ""
    parts.append(f'<ellipse cx="{cx:.1f}" cy="{cy:.1f}" rx="{rx:.1f}" ry="{ry:.1f}" fill="#ffffff" stroke="#000000" stroke-width="1.1"{dash}/>')
    fw = ' font-weight="bold"' if k else ""
    td = ' text-decoration="underline"' if k else ""
    parts.append(f'<text x="{cx:.1f}" y="{cy+3:.1f}" fill="#000000" font-size="8.8"{fw}{td} text-anchor="middle">{escape(clean_s)}</text>')
    return "\n".join(parts)


def build_sector_svg(
    entities,
    rels,
    sector_layout: dict,
    extra_isa=False,
    isa_y=None,
    recursive_ids=(),
    custom_mid=None,
    width=1200,
    height=820,
) -> str:
    included = set(sector_layout.keys())
    custom_mid = custom_mid or {}
    out = [
        f'<svg viewBox="0 0 {width} {height}" width="{width}" height="{height}" xmlns="http://www.w3.org/2000/svg" dir="rtl">',
        f'<rect x="0" y="0" width="{width}" height="{height}" fill="#ffffff"/>',
    ]

    esize = {}
    for eid in included:
        lbl = entities[eid]["label"]
        ew = max(106.0, approx_text_w(lbl, 11.5) + 22.0)
        eh = 34.0
        esize[eid] = (ew, eh)

    rel_layers = []
    for r in rels:
        if r["a"] not in included or r["b"] not in included:
            continue
        ax, ay = sector_layout[r["a"]][0], sector_layout[r["a"]][1]
        bx, by = sector_layout[r["b"]][0], sector_layout[r["b"]][1]
        rx, ry = custom_mid.get((r["a"], r["b"]), ((ax + bx) / 2.0, (ay + by) / 2.0))

        rw = max(72.0, approx_text_w(r["lb"], 10.0) * 1.2 + 18.0)
        rh = 32.0
        ahw, ahh = esize[r["a"]][0] / 2.0 + (4 if entities[r["a"]]["weak"] else 0), esize[r["a"]][1] / 2.0 + (4 if entities[r["a"]]["weak"] else 0)
        bhw, bhh = esize[r["b"]][0] / 2.0 + (4 if entities[r["b"]]["weak"] else 0), esize[r["b"]][1] / 2.0 + (4 if entities[r["b"]]["weak"] else 0)

        p1x, p1y = rect_edge(ax, ay, ahw, ahh, rx, ry)
        d1x, d1y = diamond_edge(rx, ry, rw / 2.0, rh / 2.0, ax, ay)
        d2x, d2y = diamond_edge(rx, ry, rw / 2.0, rh / 2.0, bx, by)
        p2x, p2y = rect_edge(bx, by, bhw, bhh, rx, ry)

        out.append(draw_seg(p1x, p1y, d1x, d1y, r["t1"]))
        out.append(draw_seg(d2x, d2y, p2x, p2y, r["t2"]))

        c1x = p1x + (d1x - p1x) * 0.28
        c1y = p1y + (d1y - p1y) * 0.28
        c2x = d2x + (p2x - d2x) * 0.72
        c2y = d2y + (p2y - d2y) * 0.72
        rel_layers.append(
            f'<rect x="{c1x-9:.1f}" y="{c1y-7:.1f}" width="18" height="14" fill="#ffffff"/>'
            f'<text x="{c1x:.1f}" y="{c1y+3.5:.1f}" fill="#000000" font-size="10" font-weight="bold" text-anchor="middle">{escape(r["c1"])}</text>'
        )
        rel_layers.append(
            f'<rect x="{c2x-9:.1f}" y="{c2y-7:.1f}" width="18" height="14" fill="#ffffff"/>'
            f'<text x="{c2x:.1f}" y="{c2y+3.5:.1f}" fill="#000000" font-size="10" font-weight="bold" text-anchor="middle">{escape(r["c2"])}</text>'
        )

        # Relationship attributes (placed neatly in a row above or below diamond)
        for idx, ra_lbl in enumerate(r["ra"]):
            offset_x = (idx - (len(r["ra"]) - 1) / 2.0) * 95.0
            apx = rx + offset_x
            apy = ry - 48.0
            clean_s = clean_attr(ra_lbl)
            arx = max(36.0, approx_text_w(clean_s, 9.0) / 2.0 + 9.0)
            ary = 11.0
            dx1, dy1 = diamond_edge(rx, ry, rw / 2.0, rh / 2.0, apx, apy)
            ex1, ey1 = ellipse_edge(apx, apy, arx, ary, rx, ry)
            out.append(f'<line x1="{dx1:.1f}" y1="{dy1:.1f}" x2="{ex1:.1f}" y2="{ey1:.1f}" stroke="#000000" stroke-width="1"/>')
            rel_layers.append(f'<ellipse cx="{apx:.1f}" cy="{apy:.1f}" rx="{arx:.1f}" ry="{ary:.1f}" fill="#ffffff" stroke="#000000" stroke-width="1.1"/>')
            rel_layers.append(f'<text x="{apx:.1f}" y="{apy+3:.1f}" fill="#000000" font-size="8.8" text-anchor="middle">{escape(clean_s)}</text>')

        if r["weak"]:
            k = 4.5
            pts_o = f"{rx:.1f},{ry-rh/2-k:.1f} {rx+rw/2+k*1.3:.1f},{ry:.1f} {rx:.1f},{ry+rh/2+k:.1f} {rx-rw/2-k*1.3:.1f},{ry:.1f}"
            rel_layers.append(f'<polygon points="{pts_o}" fill="#ffffff" stroke="#000000" stroke-width="1.1"/>')
        pts = f"{rx:.1f},{ry-rh/2:.1f} {rx+rw/2:.1f},{ry:.1f} {rx:.1f},{ry+rh/2:.1f} {rx-rw/2:.1f},{ry:.1f}"
        rel_layers.append(f'<polygon points="{pts}" fill="#ffffff" stroke="#000000" stroke-width="1.4"/>')
        rel_layers.append(
            f'<text x="{rx:.1f}" y="{ry+3.5:.1f}" fill="#000000" font-size="9.5" font-weight="bold" text-anchor="middle">{escape(r["lb"])}</text>'
        )

    if extra_isa:
        ex, ey = sector_layout["emp"][0], sector_layout["emp"][1]
        ix, iy = ex, isa_y if isa_y is not None else ey + 86
        epx, epy = rect_edge(ex, ey, esize["emp"][0] / 2.0, esize["emp"][1] / 2.0, ix, iy)
        out.append(f'<line x1="{epx:.1f}" y1="{epy:.1f}" x2="{ix:.1f}" y2="{iy-15:.1f}" stroke="#000000" stroke-width="1.6"/>')
        for sub in ("acs", "adm", "hrc"):
            sx, sy = sector_layout[sub][0], sector_layout[sub][1]
            spx, spy = rect_edge(sx, sy, esize[sub][0] / 2.0, esize[sub][1] / 2.0, ix, iy)
            out.append(f'<line x1="{ix:.1f}" y1="{iy+15:.1f}" x2="{spx:.1f}" y2="{spy:.1f}" stroke="#000000" stroke-width="1.4"/>')
        rel_layers.append(f'<circle cx="{ix:.1f}" cy="{iy:.1f}" r="15" fill="#ffffff" stroke="#000000" stroke-width="1.7"/>')
        rel_layers.append(f'<text x="{ix:.1f}" y="{iy+4.5:.1f}" fill="#000000" font-size="14" font-weight="bold" text-anchor="middle">o</text>')
        rel_layers.append(f'<rect x="{ix+20:.1f}" y="{iy-8:.1f}" width="92" height="15" fill="#ffffff"/>')
        rel_layers.append(f'<text x="{ix+66:.1f}" y="{iy+3.5:.1f}" fill="#000000" font-size="9.5" text-anchor="middle">تخصص متداخل (جزئي)</text>')

    for rid in recursive_ids:
        if rid not in included:
            continue
        cx, cy = sector_layout[rid][0], sector_layout[rid][1]
        ew, eh = esize[rid]
        out.append(
            f'<path d="M {cx-ew/2:.1f} {cy-10:.1f} C {cx-ew/2-42:.1f} {cy-26:.1f}, {cx-ew/2-42:.1f} {cy+26:.1f}, {cx-ew/2:.1f} {cy+10:.1f}" '
            f'fill="none" stroke="#000000" stroke-width="1.2" stroke-dasharray="3,2"/>'
        )
        lbl_rec = "تبعية هرمية (1:N)" if rid == "org" else "فرعي من (1:N)"
        rel_layers.append(f'<rect x="{cx-ew/2-82:.1f}" y="{cy-8:.1f}" width="54" height="14" fill="#ffffff"/>')
        rel_layers.append(f'<text x="{cx-ew/2-55:.1f}" y="{cy+3:.1f}" fill="#000000" font-size="8.5" text-anchor="middle">{lbl_rec}</text>')

    attr_layers = []
    for eid, cfg in sector_layout.items():
        cx, cy, mode, p1, p2, p3 = cfg
        attrs = entities[eid]["attrs"]
        n = len(attrs)
        if n == 0 or mode == "none":
            continue
        ew, eh = esize[eid]
        ehw = ew / 2.0 + (4 if entities[eid]["weak"] else 0)
        ehh = eh / 2.0 + (4 if entities[eid]["weak"] else 0)

        if mode == "cols":
            row_step = p3
            if p1 == "both":
                left_n = (n + 1) // 2
                groups = [(attrs[:left_n], cx - p2), (attrs[left_n:], cx + p2)]
            elif p1 == "left":
                groups = [(attrs, cx - p2)]
            else:
                groups = [(attrs, cx + p2)]

            for grp, gx in groups:
                m = len(grp)
                start_y = cy - (m - 1) * row_step / 2.0
                for i, raw in enumerate(grp):
                    ay = start_y + i * row_step
                    clean_s = clean_attr(raw)
                    rx = max(40.0, approx_text_w(clean_s, 9.0) / 2.0 + 10.0)
                    ry = 10.5
                    ax_pt, ay_pt = rect_edge(cx, cy, ehw, ehh, gx, ay)
                    ex_pt, ey_pt = ellipse_edge(gx, ay, rx, ry, cx, cy)
                    out.append(f'<line x1="{ax_pt:.1f}" y1="{ay_pt:.1f}" x2="{ex_pt:.1f}" y2="{ey_pt:.1f}" stroke="#000000" stroke-width="0.9"/>')
                    attr_layers.append(_render_attr_oval(raw, clean_s, gx, ay, rx, ry))

        elif mode == "tworow":
            # p1 = base y offset (negative for above, positive for below), p2 = col_step, p3 = row_gap
            top_n = (n + 1) // 2
            rows = [(attrs[:top_n], cy + p1), (attrs[top_n:], cy + p1 + p3)]
            for r_attrs, ay in rows:
                m = len(r_attrs)
                start_x = cx - (m - 1) * p2 / 2.0
                for i, raw in enumerate(r_attrs):
                    gx = start_x + i * p2
                    clean_s = clean_attr(raw)
                    rx = max(38.0, approx_text_w(clean_s, 8.8) / 2.0 + 9.0)
                    ry = 10.5
                    ax_pt, ay_pt = rect_edge(cx, cy, ehw, ehh, gx, ay)
                    ex_pt, ey_pt = ellipse_edge(gx, ay, rx, ry, cx, cy)
                    out.append(f'<line x1="{ax_pt:.1f}" y1="{ay_pt:.1f}" x2="{ex_pt:.1f}" y2="{ey_pt:.1f}" stroke="#000000" stroke-width="0.9"/>')
                    attr_layers.append(_render_attr_oval(raw, clean_s, gx, ay, rx, ry))

        elif mode == "row":
            m = n
            start_x = cx - (m - 1) * p2 / 2.0
            ay = cy + p1
            for i, raw in enumerate(attrs):
                gx = start_x + i * p2
                clean_s = clean_attr(raw)
                rx = max(36.0, approx_text_w(clean_s, 8.8) / 2.0 + 9.0)
                ry = 10.5
                ax_pt, ay_pt = rect_edge(cx, cy, ehw, ehh, gx, ay)
                ex_pt, ey_pt = ellipse_edge(gx, ay, rx, ry, cx, cy)
                out.append(f'<line x1="{ax_pt:.1f}" y1="{ay_pt:.1f}" x2="{ex_pt:.1f}" y2="{ey_pt:.1f}" stroke="#000000" stroke-width="0.9"/>')
                attr_layers.append(_render_attr_oval(raw, clean_s, gx, ay, rx, ry))

    out.extend(rel_layers)
    out.extend(attr_layers)

    for eid in included:
        e = entities[eid]
        cx, cy = sector_layout[eid][0], sector_layout[eid][1]
        ew, eh = esize[eid]
        if e["weak"]:
            out.append(f'<rect x="{cx-ew/2-4:.1f}" y="{cy-eh/2-4:.1f}" width="{ew+8:.1f}" height="{eh+8:.1f}" fill="#ffffff" stroke="#000000" stroke-width="1.1"/>')
        out.append(f'<rect x="{cx-ew/2:.1f}" y="{cy-eh/2:.1f}" width="{ew:.1f}" height="{eh:.1f}" fill="#ffffff" stroke="#000000" stroke-width="1.8"/>')
        out.append(f'<text x="{cx:.1f}" y="{cy+4:.1f}" fill="#000000" font-size="11" font-weight="bold" text-anchor="middle">{escape(e["label"])}</text>')

    out.append("</svg>")
    return "\n".join(out)


def draw_activity_notifications_red_overlay(svg_text: str, mode: str) -> str:
    """يرسم كيان إشعارات التحديث وعلاقاتها باللون الأحمر (#dc2626) فقط بينما يبقى باقي المخطط بالأسود (#000000)."""
    RED = "#dc2626"
    parts = []
    if mode == "sec_gov":
        # Expand height slightly to place cleanly below existing Governance sector with zero overlap
        svg_text = svg_text.replace('viewBox="0 0 1260 845" width="1260" height="845"', 'viewBox="0 0 1260 1005" width="1260" height="1005"')
        svg_text = svg_text.replace('<rect x="0" y="0" width="1260" height="845" fill="#ffffff"/>', '<rect x="0" y="0" width="1260" height="1005" fill="#ffffff"/>')

        # Main new entity: إشعار تحديث (activity_notifications)
        nx, ny, nw, nh = 260.0, 895.0, 118.0, 32.0
        # Link to app_users (usr at 615,345 -> route neatly around left/bottom)
        parts.append(f'<polyline points="615,361 615,400 470,400 470,845 319,845" fill="none" stroke="{RED}" stroke-width="1.3"/>')
        # Relationship diamond: قرأ (activity_notification_reads M:N)
        rx, ry, rw, rh = 470.0, 895.0, 74.0, 30.0
        pts_read = f"{rx:.1f},{ry-rh/2:.1f} {rx+rw/2:.1f},{ry:.1f} {rx:.1f},{ry+rh/2:.1f} {rx-rw/2:.1f},{ry:.1f}"
        parts.append(f'<line x1="{nx+nw/2:.1f}" y1="{ny:.1f}" x2="{rx-rw/2:.1f}" y2="{ry:.1f}" stroke="{RED}" stroke-width="1.3"/>')
        parts.append(f'<line x1="{rx+rw/2:.1f}" y1="{ry:.1f}" x2="615" y2="895" stroke="{RED}" stroke-width="1.3"/>')
        parts.append(f'<line x1="615" y1="895" x2="615" y2="780" stroke="{RED}" stroke-width="1.3" stroke-dasharray="4,3"/>')
        parts.append(f'<polygon points="{pts_read}" fill="#ffffff" stroke="{RED}" stroke-width="1.4"/>')
        parts.append(f'<text x="{rx:.1f}" y="{ry+3.5:.1f}" fill="{RED}" font-size="9.5" font-weight="bold" text-anchor="middle">قرأ (N:M)</text>')
        parts.append(f'<text x="415" y="886" fill="{RED}" font-size="9" font-weight="bold" text-anchor="middle">N</text>')
        parts.append(f'<text x="530" y="886" fill="{RED}" font-size="9" font-weight="bold" text-anchor="middle">M</text>')
        # Relationship attribute for read_at
        parts.append(f'<line x1="{rx:.1f}" y1="{ry+rh/2:.1f}" x2="{rx:.1f}" y2="{ry+42:.1f}" stroke="{RED}" stroke-width="1.1"/>')
        parts.append(f'<ellipse cx="{rx:.1f}" cy="{ry+54:.1f}" rx="42" ry="11" fill="#ffffff" stroke="{RED}" stroke-width="1.1"/>')
        parts.append(f'<text x="{rx:.1f}" y="{ry+57:.1f}" fill="{RED}" font-size="8.6" text-anchor="middle">تاريخ القراءة</text>')
        parts.append(f'<text x="565" y="818" fill="{RED}" font-size="8.5" text-anchor="middle">مرتبط بمستخدم النظام</text>')

        # Link to organizational_units (unit_id) dashed reference note
        parts.append(f'<line x1="201" y1="895" x2="105" y2="895" stroke="{RED}" stroke-width="1.2"/>')
        parts.append(f'<ellipse cx="64" cy="895" rx="44" ry="11" fill="#ffffff" stroke="{RED}" stroke-width="1.1"/>')
        parts.append(f'<text x="64" y="898" fill="{RED}" font-size="8.5" text-anchor="middle">معرّف الوحدة</text>')

        # Attributes around إشعار تحديث
        attrs = [
            (110, 845, "معرّف الإشعار", True),
            (205, 840, "التبويب", False),
            (315, 840, "نوع العملية", False),
            (110, 948, "العنوان والملخص", False),
            (215, 956, "الرابط", False),
            (325, 956, "نوع الكادر", False),
            (400, 948, "الصلاحية المطلوبة", False),
            (260, 985, "تاريخ الإنشاء", False),
        ]
        for ax, ay, label, is_pk in attrs:
            parts.append(f'<line x1="{nx:.1f}" y1="{ny:.1f}" x2="{ax:.1f}" y2="{ay:.1f}" stroke="{RED}" stroke-width="1.05"/>')
            rx_a = max(36.0, len(label) * 4.4 + 10.0)
            parts.append(f'<ellipse cx="{ax:.1f}" cy="{ay:.1f}" rx="{rx_a:.1f}" ry="11" fill="#ffffff" stroke="{RED}" stroke-width="1.1"/>')
            fw = ' font-weight="bold" text-decoration="underline"' if is_pk else ""
            parts.append(f'<text x="{ax:.1f}" y="{ay+3:.1f}" fill="{RED}" font-size="8.4"{fw} text-anchor="middle">{escape(label)}</text>')

        # Entity rectangle on top
        parts.append(f'<rect x="{nx-nw/2:.1f}" y="{ny-nh/2:.1f}" width="{nw:.1f}" height="{nh:.1f}" fill="#ffffff" stroke="{RED}" stroke-width="1.9"/>')
        parts.append(f'<text x="{nx:.1f}" y="{ny+4:.1f}" fill="{RED}" font-size="10.5" font-weight="bold" text-anchor="middle">إشعار تحديث</text>')

        # Legend note in red
        parts.append(f'<rect x="770" y="875" width="445" height="62" rx="6" fill="#fff5f5" stroke="{RED}" stroke-width="1.2"/>')
        parts.append(f'<text x="1200" y="897" fill="{RED}" font-size="10" font-weight="bold" text-anchor="end">إضافة جديدة (باللون الأحمر فقط):</text>')
        parts.append(f'<text x="1200" y="914" fill="{RED}" font-size="9" text-anchor="end">activity_notifications (إشعار تحديث) + activity_notification_reads (قرأ N:M)</text>')
        parts.append(f'<text x="1200" y="929" fill="{RED}" font-size="8.6" text-anchor="end">تم ربطها بـ app_users و organizational_units لتصفية الإشعارات حسب الصلاحية والنطاق ونوع الكادر.</text>')
    else:
        # Overview SVG: place cleanly in bottom-right empty band
        svg_text = svg_text.replace('viewBox="0 0 1380 860" width="1380" height="860"', 'viewBox="0 0 1380 950" width="1380" height="950"')
        svg_text = svg_text.replace('<rect x="0" y="0" width="1380" height="860" fill="#ffffff"/>', '<rect x="0" y="0" width="1380" height="950" fill="#ffffff"/>')
        nx, ny, nw, nh = 1090.0, 900.0, 118.0, 30.0
        rx, ry, rw, rh = 925.0, 900.0, 72.0, 28.0
        pts_read = f"{rx:.1f},{ry-rh/2:.1f} {rx+rw/2:.1f},{ry:.1f} {rx:.1f},{ry+rh/2:.1f} {rx-rw/2:.1f},{ry:.1f}"
        parts.append(f'<line x1="{nx-nw/2:.1f}" y1="{ny:.1f}" x2="{rx+rw/2:.1f}" y2="{ry:.1f}" stroke="{RED}" stroke-width="1.3"/>')
        parts.append(f'<polygon points="{pts_read}" fill="#ffffff" stroke="{RED}" stroke-width="1.4"/>')
        parts.append(f'<text x="{rx:.1f}" y="{ry+3.5:.1f}" fill="{RED}" font-size="9" font-weight="bold" text-anchor="middle">قرأ (N:M)</text>')
        parts.append(f'<line x1="{rx-rw/2:.1f}" y1="{ry:.1f}" x2="800" y2="900" stroke="{RED}" stroke-width="1.2" stroke-dasharray="4,3"/>')
        parts.append(f'<text x="792" y="903" fill="{RED}" font-size="9" font-weight="bold" text-anchor="end">مستخدم النظام (app_users)</text>')
        parts.append(f'<rect x="{nx-nw/2:.1f}" y="{ny-nh/2:.1f}" width="{nw:.1f}" height="{nh:.1f}" fill="#ffffff" stroke="{RED}" stroke-width="1.8"/>')
        parts.append(f'<text x="{nx:.1f}" y="{ny+4:.1f}" fill="{RED}" font-size="10" font-weight="bold" text-anchor="middle">إشعار تحديث</text>')
        parts.append(f'<text x="1165" y="903" fill="{RED}" font-size="8.6" text-anchor="start">إضافة جديدة (بالأحمر): activity_notifications</text>')

    return svg_text.replace("</svg>", "\n".join(parts) + "\n</svg>")


def main():
    entities, rels = parse_erd_data()
    print(f"Parsed {len(entities)} entities and {len(rels)} relationships from {ERD_HTML.name}")

    # 1. Overview SVG
    overview_svg = draw_activity_notifications_red_overlay(build_overview_svg(entities, rels), "overview")
    (THESIS_DIR / "erd_overview.svg").write_text(overview_svg, encoding="utf-8")

    # 2. Sector 1: Staff, ISA, Employment Records, Payroll & Career Reference (1340 x 865)
    sec1_layout = {
        "emp": (795, 175, "tworow", -115, 130, 42),
        "acs": (805, 365, "cols", "right", 140, 26),
        "adm": (585, 365, "cols", "left", 125, 26),
        "hrc": (1065, 365, "cols", "right", 145, 26),
        "contract": (1065, 595, "cols", "right", 145, 25),
        "rnk": (805, 630, "tworow", 65, 135, 36),
        "jgrd": (515, 645, "row", 55, 110, 0),
        "emp_rec": (310, 175, "cols", "left", 140, 26),
        "estatus": (165, 295, "cols", "left", 112, 26),
        "jpos": (290, 295, "row", 48, 66, 0),
        "jtit": (195, 515, "cols", "left", 130, 26),
        "pay": (275, 720, "cols", "left", 135, 25),
        "pstat": (575, 785, "row", 46, 105, 0),
    }
    sec1_mid = {
        ("emp", "emp_rec"): (545, 175),
        ("emp_rec", "estatus"): (225, 235),
        ("emp_rec", "jpos"): (318, 235),
        ("emp_rec", "jtit"): (252, 415),
        ("emp", "pay"): (425, 480),
        ("pay", "pstat"): (430, 755),
        ("pay", "jgrd"): (390, 685),
        ("pay", "jtit"): (230, 620),
        ("adm", "jgrd"): (540, 505),
        ("acs", "rnk"): (805, 495),
    }
    (THESIS_DIR / "erd_sec_staff.svg").write_text(
        build_sector_svg(
            entities, rels, sec1_layout, extra_isa=True, isa_y=265, custom_mid=sec1_mid, width=1340, height=865
        ),
        encoding="utf-8",
    )

    # 3. Sector 2: Qualifications, Decisions & Digital Archiving (1220 x 780)
    sec2_layout = {
        "emp": (595, 370, "none", 0, 0, 0),
        "emp_qual": (320, 215, "cols", "left", 160, 25),
        "qlv": (210, 430, "cols", "left", 135, 25),
        "spec": (420, 95, "row", -48, 105, 0),
        "uni": (635, 95, "row", -48, 105, 0),
        "cou": (870, 125, "cols", "right", 135, 25),
        "emp_dec": (595, 595, "tworow", 65, 118, 38),
        "dtype": (210, 625, "cols", "left", 125, 25),
        "docs": (925, 370, "cols", "right", 155, 26),
        "dtyp2": (925, 235, "cols", "right", 145, 25),
        "doc_ver": (925, 575, "cols", "right", 160, 25),
    }
    sec2_mid = {
        ("emp", "qlv"): (420, 405),
        ("emp_qual", "emp_dec"): (445, 465),
        ("emp", "spec"): (515, 240),
        ("emp_qual", "cou"): (580, 175),
        ("docs", "emp_qual"): (640, 290),
        ("docs", "emp_dec"): (755, 485),
        ("emp_dec", "dtype"): (405, 610),
    }
    emp_attrs_backup = entities["emp"]["attrs"]
    entities["emp"]["attrs"] = []
    (THESIS_DIR / "erd_sec_docs.svg").write_text(
        build_sector_svg(
            entities, rels, sec2_layout, recursive_ids=("spec",), custom_mid=sec2_mid, width=1220, height=770
        ),
        encoding="utf-8",
    )
    entities["emp"]["attrs"] = emp_attrs_backup

    # 4. Sector 3: Governance, RBAC, Workflow, Org Structure & AI Chat (1260 x 845)
    sec3_layout = {
        "emp": (215, 345, "none", 0, 0, 0),
        "org": (245, 135, "row", -48, 115, 0),
        "utyp": (615, 85, "row", -44, 110, 0),
        "chg": (235, 545, "cols", "left", 155, 25),
        "appr": (615, 545, "cols", "right", 145, 25),
        "usr": (615, 345, "tworow", -105, 118, 36),
        "role": (985, 125, "cols", "right", 155, 34),
        "perm": (985, 330, "cols", "right", 145, 28),
        "api_tok": (985, 495, "cols", "right", 150, 26),
        "ai_sess": (615, 725, "cols", "left", 145, 25),
        "ai_msg": (985, 725, "cols", "right", 145, 25),
    }
    sec3_mid = {
        ("emp", "org"): (230, 240),
        ("emp", "usr"): (415, 345),
        ("usr", "org"): (375, 200),
        ("usr", "chg"): (425, 445),
        ("usr", "appr"): (615, 445),
        ("chg", "appr"): (425, 545),
        ("usr", "role"): (855, 200),
        ("usr", "perm"): (815, 335),
        ("usr", "api_tok"): (805, 425),
        ("ai_sess", "ai_msg"): (800, 725),
    }
    entities["emp"]["attrs"] = []
    sec_gov_svg = draw_activity_notifications_red_overlay(
        build_sector_svg(
            entities, rels, sec3_layout, recursive_ids=("org",), custom_mid=sec3_mid, width=1260, height=845
        ),
        "sec_gov",
    )
    (THESIS_DIR / "erd_sec_gov.svg").write_text(sec_gov_svg, encoding="utf-8")
    entities["emp"]["attrs"] = emp_attrs_backup
    print("Regenerated all 4 real Chen ERD SVGs cleanly.")


if __name__ == "__main__":
    main()
