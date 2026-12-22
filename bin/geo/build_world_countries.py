"""Build assets/src/geo/world-countries.json (the "Views by Location" map).

Usage: python3 -I bin/geo/build_world_countries.py ne_10m_admin_0_countries_ind.geojson world.geojson OUT.json

Inputs (download into an empty directory first):
- ne_10m_admin_0_countries_ind.geojson: Natural Earth 5.1.1, India point of view, public domain,
  https://github.com/nvkelso/natural-earth-vector/raw/master/geojson/ne_10m_admin_0_countries_ind.geojson
  (last changed upstream in commit 9380cca).
- world.geojson: the old holtzy/D3-graph-gallery file, used only for country names, so features keep
  the names the analytics service keys country_views by ("USA", "England", ...):
  https://github.com/holtzy/D3-graph-gallery/raw/master/DATA/world.geojson

ANALYTICS_NAMES names the drawn shapes whose Natural Earth / holtzy name differs from the name the
analytics service sends. It wins over both inputs.

Output: one `name` property per feature, Douglas-Peucker simplified (finer for India and its Kashmir
neighbours), coordinates rounded to 3 decimals, exterior rings clockwise (d3), no Antarctica.
Python standard library only.
"""

import json
import sys

BASE_TOL = 0.15  # degrees, about 0.3 px on the 800 px wide map
KASHMIR_TOL = 0.05  # India, China, Pakistan: keeps Shaksgam/Aksai Chin/PoK edges accurate
KASHMIR_NAMES = ("India", "China", "Pakistan")
MIN_AREA = BASE_TOL * BASE_TOL  # islands smaller than this (square degrees) are dropped
CODE_KEYS = ("ADM0_A3", "ISO_A3", "GU_A3")
NAME_KEYS = ("NAME", "ADMIN", "NAME_LONG")
# Natural Earth ADM0_A3 -> the analytics service's name (see the docstring).
ANALYTICS_NAMES = {
    "ALD": "Åland Islands",  # Natural Earth "Aland"
    "ATF": "French Southern Territories",  # holtzy "French Southern and Antarctic Lands"
    "HKG": "Hong Kong",  # Natural Earth "Hong Kong S.A.R."
    "SGS": "South Georgia and the South Sandwich Islands",  # Natural Earth "South Georgia and the Islands"
}


def area(ring):
    """Signed planar area; negative means clockwise."""
    s = 0.0
    for i in range(len(ring) - 1):
        s += ring[i][0] * ring[i + 1][1] - ring[i + 1][0] * ring[i][1]
    return s / 2


def douglas_peucker(pts, tol):
    n = len(pts)
    if n < 3:
        return pts[:]
    keep = [False] * n
    keep[0] = keep[-1] = True
    stack = [(0, n - 1)]
    t2 = tol * tol
    while stack:
        a, b = stack.pop()
        ax, ay = pts[a]
        bx, by = pts[b]
        dx, dy = bx - ax, by - ay
        length2 = dx * dx + dy * dy
        best, idx = -1.0, -1
        for i in range(a + 1, b):
            px, py = pts[i]
            if length2 == 0:
                d = (px - ax) ** 2 + (py - ay) ** 2
            else:
                c = (px - ax) * dy - (py - ay) * dx
                d = c * c / length2
            if d > best:
                best, idx = d, i
        if best > t2:
            keep[idx] = True
            stack.append((a, idx))
            stack.append((idx, b))
    return [p for p, k in zip(pts, keep, strict=True) if k]


def simplify_ring(ring, tol):
    r = ring[:-1] if ring[0] == ring[-1] else ring[:]
    if len(r) < 3:
        return None
    # Split the closed ring at the point farthest from the first, so DP has two anchors.
    far = max(range(len(r)), key=lambda i: (r[i][0] - r[0][0]) ** 2 + (r[i][1] - r[0][1]) ** 2)
    s = douglas_peucker(r[: far + 1], tol)[:-1] + douglas_peucker([*r[far:], r[0]], tol)[:-1]
    out = []
    for x, y in s:
        p = [round(x, 3), round(y, 3)]
        if not out or p != out[-1]:
            out.append(p)
    if len(out) < 3:
        return None
    out.append(out[0])
    return out


def orient(ring, clockwise):
    return ring if (area(ring) < 0) == clockwise else ring[::-1]


def polygons(geom):
    if geom["type"] == "Polygon":
        return [geom["coordinates"]]
    if geom["type"] == "MultiPolygon":
        return geom["coordinates"]
    return []


def feature_name(props, by_code, known_names):
    if props.get("ADM0_A3") in ANALYTICS_NAMES:
        return ANALYTICS_NAMES[props["ADM0_A3"]]
    for key in CODE_KEYS:
        v = props.get(key)
        if v and v != "-99" and v in by_code:
            return by_code[v]
    for key in NAME_KEYS:
        if props.get(key) in known_names:
            return props[key]
    return props.get("ADMIN") or props.get("NAME")


def simplify_feature(geom, tol):
    raw = polygons(geom)
    if not raw:
        return []
    biggest = max(raw, key=lambda pl: abs(area(pl[0])))
    out = []
    for pl in raw:
        if pl is not biggest and abs(area(pl[0])) < MIN_AREA:
            continue
        ext = simplify_ring(pl[0], tol)
        if not ext:
            continue
        rings = [orient(ext, True)]
        for hole in pl[1:]:
            if abs(area(hole)) < MIN_AREA:
                continue
            h = simplify_ring(hole, tol)
            if h:
                rings.append(orient(h, False))
        out.append(rings)
    return out


def main(src, names_src, out_path):
    with open(names_src) as f:
        names = json.load(f)
    by_code = {f.get("id"): f["properties"]["name"] for f in names["features"]}
    known_names = {f["properties"]["name"] for f in names["features"]}
    with open(src) as f:
        data = json.load(f)

    merged = {}
    for f in data["features"]:
        props = f["properties"]
        if props.get("ADMIN") == "Antarctica":
            continue
        name = feature_name(props, by_code, known_names)
        polys = simplify_feature(f["geometry"], KASHMIR_TOL if name in KASHMIR_NAMES else BASE_TOL)
        if not polys:
            continue
        if name in merged:
            merged[name] += polys
        else:
            merged[name] = polys

    features = []
    for name in sorted(merged):
        polys = merged[name]
        geom = (
            {"type": "Polygon", "coordinates": polys[0]}
            if len(polys) == 1
            else {"type": "MultiPolygon", "coordinates": polys}
        )
        features.append({"type": "Feature", "properties": {"name": name}, "geometry": geom})
    with open(out_path, "w") as f:
        json.dump({"type": "FeatureCollection", "features": features}, f, separators=(",", ":"))
    print(f"{len(features)} features", file=sys.stderr)


if __name__ == "__main__":
    if len(sys.argv) != 4:
        sys.exit(__doc__)
    main(*sys.argv[1:])
