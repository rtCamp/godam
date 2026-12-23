"""Build assets/src/geo/world-countries.json (the "Views by Location" map).

Usage: python3 -I bin/geo/build_world_countries.py ne_10m_admin_0_countries_ind.geojson \
           ne_10m_admin_0_disputed_areas.geojson world.geojson OUT.json

Inputs (download into an empty directory first):
- ne_10m_admin_0_countries_ind.geojson: Natural Earth 5.1.1, India point of view, public domain,
  https://github.com/nvkelso/natural-earth-vector/raw/master/geojson/ne_10m_admin_0_countries_ind.geojson
  (last changed upstream in commit 9380cca).
- ne_10m_admin_0_disputed_areas.geojson: Natural Earth, public domain, same folder. Gives the boundary of
  East Jerusalem, see MOVED_LAND.
- world.geojson: the old holtzy/D3-graph-gallery file, used only for country names, so features keep
  the names the analytics service keys country_views by ("USA", "England", ...):
  https://github.com/holtzy/D3-graph-gallery/raw/master/DATA/world.geojson

ANALYTICS_NAMES names the drawn shapes whose Natural Earth / holtzy name differs from the name the
analytics service sends. It wins over both inputs.

Output: one `name` property per feature, coordinates rounded to 3 decimals, exterior rings clockwise
(d3), no Antarctica. Borders are Douglas-Peucker simplified. A border two countries share is
simplified once, at the finer of their tolerances, so neighbours always meet without gaps or overlaps.

Islands too small to see are dropped. Land that touches another country is always kept. The build
stops if a dropped polygon would end up drawn as part of another country, and lists the tiny ones that do.
Python standard library only.
"""

import json
import sys

BASE_TOL = 0.15  # degrees, about 0.3 px on the 800 px wide map
FINE_TOL = 0.05
# India, China, Pakistan: keeps Shaksgam/Aksai Chin/PoK edges accurate.
# Malaysia: keeps its coast clear of Singapore.
# Israel: keeps the coast next to Gaza accurate.
FINE_NAMES = ("India", "China", "Pakistan", "Israel", "Malaysia")
# West Bank (the service's name for Palestine, Gaza included): keeps East and West Jerusalem, about 2 km
# apart, on their own sides, and Gaza accurate.
CLOSE_TOL = 0.01
MIN_AREA = BASE_TOL * BASE_TOL  # islands smaller than this (square degrees) are dropped
# Islands kept although they are small: without its own shape, over a third of Singapore is drawn as Malaysia.
KEPT_ISLANDS = ("Singapore",)
# Land the India point of view gives to another country than the map GoDAM used before: (areas, from, to).
# The India file has East Jerusalem in Israel. These two areas move it to Palestine along the same line as
# Natural Earth's Palestine point of view (ne_10m_admin_0_countries_pse.geojson).
MOVED_LAND = ((("East Jerusalem", "No Man's Land (Jerusalem)"), "Israel", "West Bank"),)
# Places the analytics service has no name for. They are left blank.
NOT_DRAWN = (
    "Akrotiri Sovereign Base Area",
    "Brazilian Island",
    "Dhekelia Sovereign Base Area",
    "US Naval Base Guantanamo Bay",
)
MAX_ELSEWHERE = 0.2  # share of a dropped polygon that may be drawn as another country
MAX_ELSEWHERE_AREA = 0.005  # square degrees, about 60 km2: smaller ones are only listed
CODE_KEYS = ("ADM0_A3", "ISO_A3", "GU_A3")
NAME_KEYS = ("NAME", "ADMIN", "NAME_LONG")
# Natural Earth ADM0_A3 -> the analytics service's name (see the docstring).
ANALYTICS_NAMES = {
    "ALD": "Åland Islands",  # Natural Earth "Aland"
    "MAC": "Macao",  # Natural Earth "Macao S.A.R"
    "VAT": "Vatican City",  # Natural Earth "Vatican"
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


def edge(p, q):
    """A border segment, the same whichever way round it is walked."""
    a, b = tuple(p[:2]), tuple(q[:2])
    return (a, b) if a < b else (b, a)


def simplify_line(pts, tol):
    """Simplify in one fixed direction, so both sides of a shared border get the same points."""
    if tuple(pts[0]) <= tuple(pts[-1]):
        return douglas_peucker(pts, tol)
    return douglas_peucker(pts[::-1], tol)[::-1]


def simplify_ring(ring, edge_users, tols):
    """Simplify a closed ring. `edge_users` maps each segment to the polygons using it, `tols` those to tolerances."""
    r = ring[:-1] if ring[0] == ring[-1] else ring[:]
    n = len(r)
    if n < 3:
        return None
    users = [edge_users[edge(r[i], r[(i + 1) % n])] for i in range(n)]
    # Cut the ring where the neighbour on the other side changes.
    cuts = [i for i in range(n) if users[i] != users[i - 1]]
    if len(cuts) < 2:
        # An island, or one neighbour all the way round (an enclave): cut at two far apart points. For an
        # enclave they must be points its neighbour's hole, which may start elsewhere, picks as well.
        first = 0 if len(users[0]) == 1 else min(range(n), key=lambda i: tuple(r[i]))
        far = max(range(n), key=lambda i: ((r[i][0] - r[first][0]) ** 2 + (r[i][1] - r[first][1]) ** 2, tuple(r[i])))
        cuts = sorted({*cuts, first, far})
    s = []
    for k, start in enumerate(cuts):
        end = cuts[(k + 1) % len(cuts)]
        line = [r[i % n] for i in range(start, (end if end > start else end + n) + 1)]
        s += simplify_line(line, min(tols[u] for u in users[start]))[:-1]
    out = []
    for x, y in s:
        p = [round(x, 3), round(y, 3)]
        if not out or p != out[-1]:
            out.append(p)
    if out[0] == out[-1]:
        out.pop()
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


def inside(polygon, x, y):
    """Even-odd test over all rings, so a point in a hole is outside."""
    hit = False
    for ring in polygon:
        for (xi, yi), (xj, yj) in zip(ring, ring[1:], strict=False):
            if (yi > y) != (yj > y) and x < (xj - xi) * (y - yi) / (yj - yi) + xi:
                hit = not hit
    return hit


def bounds(ring):
    xs, ys = [p[0] for p in ring], [p[1] for p in ring]
    return min(xs), min(ys), max(xs), max(ys)


def sample_points(polygon, n=10):
    x0, y0, x1, y1 = bounds(polygon[0])
    grid = [(x0 + (x1 - x0) * (i + 0.5) / n, y0 + (y1 - y0) * (j + 0.5) / n) for i in range(n) for j in range(n)]
    return [p for p in grid if inside(polygon, *p)]


def drawn_elsewhere(name, polygon, drawn):
    """How much of a source polygon ends up in another country's shape: {country: share}."""
    x0, y0, x1, y1 = bounds(polygon[0])
    near = [(n, p) for n, p, b in drawn if n != name and b[0] <= x1 and b[2] >= x0 and b[1] <= y1 and b[3] >= y0]
    points = sample_points(polygon) if near else []
    counts = {}
    for x, y in points:
        for other in {n for n, p in near if inside(p, x, y)}:
            counts[other] = counts.get(other, 0) + 1
    return {n: c / len(points) for n, c in counts.items()}


def rings_from_edges(edges):
    """Join loose segments into closed rings."""
    nexts = {}
    for p, q in edges:
        nexts.setdefault(p, []).append(q)
        nexts.setdefault(q, []).append(p)
    if any(len(n) != 2 for n in nexts.values()):
        sys.exit("Moved land does not line up with the borders around it")
    rings = []
    while nexts:
        start = min(nexts)
        ring, p = [start], nexts[start][0]
        while p != start:
            a, b = nexts[p]
            ring.append(p)
            p = b if a == ring[-2] else a
        for p in ring:
            del nexts[p]
        rings.append([list(p) for p in [*ring, start]])
    return rings


def move_land(source, areas, giver, taker):
    """Give `areas` (polygons) from one country to another. Segments used twice cancel out, so no point moves."""
    moved = set()
    for pl in areas:
        for ring in pl:
            moved ^= {edge(p, q) for p, q in zip(ring, ring[1:], strict=False)}
    out = []
    for name, pl in source:
        edges = {edge(p, q) for ring in pl for p, q in zip(ring, ring[1:], strict=False)}
        # Only the two polygons the land lies between share segments with it.
        if name not in (giver, taker) or not edges & moved:
            out.append((name, pl))
            continue
        rings = sorted(rings_from_edges(edges ^ moved), key=lambda ring: -abs(area(ring)))
        polys = []
        for ring in rings:
            x, y = ((ring[0][k] + ring[1][k]) / 2 for k in (0, 1))
            around = next((p for p in polys if inside(p, x, y)), None)
            if around:
                around.append(ring)
            else:
                polys.append([ring])
        out += [(name, p) for p in polys]
    return out


def main(src, disputed_src, names_src, out_path):
    with open(names_src) as f:
        names = json.load(f)
    by_code = {f.get("id"): f["properties"]["name"] for f in names["features"]}
    known_names = {f["properties"]["name"] for f in names["features"]}
    with open(src) as f:
        data = json.load(f)

    source = []  # (name, polygon)
    for f in data["features"]:
        if f["properties"].get("ADMIN") != "Antarctica":
            name = feature_name(f["properties"], by_code, known_names)
            source += [(name, pl) for pl in polygons(f["geometry"])]

    with open(disputed_src) as f:
        disputed = {f["properties"]["NAME"]: polygons(f["geometry"]) for f in json.load(f)["features"]}
    for names, giver, taker in MOVED_LAND:
        source = move_land(source, [pl for n in names for pl in disputed[n]], giver, taker)

    edge_users = {}
    for i, (_, pl) in enumerate(source):
        for ring in pl:
            for p, q in zip(ring, ring[1:], strict=False):
                edge_users[edge(p, q)] = edge_users.get(edge(p, q), frozenset()) | {i}

    biggest = {}
    for name, pl in source:
        biggest[name] = max(biggest.get(name, 0), abs(area(pl[0])))
    tols, has_neighbour = [], []
    for i, (name, pl) in enumerate(source):
        tol = CLOSE_TOL if name == "West Bank" else FINE_TOL if name in FINE_NAMES else BASE_TOL
        users = frozenset().union(*(edge_users[edge(p, q)] for ring in pl for p, q in zip(ring, ring[1:], strict=False)))
        has_neighbour.append(any(source[u][0] != name for u in users))
        # A small territory between its neighbours gets a tolerance it can survive.
        small = has_neighbour[i] or name in KEPT_ISLANDS
        tols.append(min(tol, abs(area(pl[0])) ** 0.5 / 8) if small else tol)

    merged, dropped = {}, []
    for i, (name, pl) in enumerate(source):
        size = abs(area(pl[0]))
        keep = has_neighbour[i] or size == biggest[name] or size >= MIN_AREA
        ext = simplify_ring(pl[0], edge_users, tols) if keep and name not in NOT_DRAWN else None
        if not ext:
            dropped.append((name, pl))
            continue
        holes = [simplify_ring(hole, edge_users, tols) for hole in pl[1:]]
        merged.setdefault(name, []).append([orient(ext, True)] + [orient(h, False) for h in holes if h])

    drawn = [(name, pl, bounds(pl[0])) for name, polys in merged.items() for pl in polys]
    wrong = []
    for name, pl in dropped:
        shares = {} if name in NOT_DRAWN else drawn_elsewhere(name, pl, drawn)
        if sum(shares.values()) >= MAX_ELSEWHERE:
            where = f"{name} at {pl[0][0]}: " + ", ".join(f"{s:.0%} in {n}" for n, s in shares.items())
            if abs(area(pl[0])) >= MAX_ELSEWHERE_AREA:
                wrong.append(where)
            else:
                print(f"Tiny, drawn as another country: {where}", file=sys.stderr)
    print(f"{len(dropped)} small polygons dropped", file=sys.stderr)
    print("No shape: " + ", ".join(sorted({n for n, _ in dropped} - set(merged))), file=sys.stderr)
    if wrong:
        sys.exit("Dropped land drawn as part of another country:\n" + "\n".join(wrong))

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
    if len(sys.argv) != 5:
        sys.exit(__doc__)
    main(*sys.argv[1:])
