#!/usr/bin/env python3
"""Gear Engine data pipeline: prepare feed products for enrichment.

Generic across categories. For a category slug (e.g. "knestotter") the script:

1. Resolves the gear-picker config (modules/gear-picker/configs/<slug>.json,
   with de-pluralization and include_category fallback) and reads its "match"
   rules (include/exclude/exclude_title/exclude_patterns/min_price).
2. Resolves feed URLs: --feed-url CLI args > .env FEED_URL_<CATEGORY> >
   config "feed_url"/"feed_urls" key > .env FEED_URLS (comma separated).
   Downloads are cached under data-pipeline/temp/ (use --refresh to re-fetch,
   --input <file> to parse a local XML instead).
3. Parses Google-Shopping RSS <item> feeds (Addrevenue/Adtraction/TradeTracker)
   and TradeDoubler <product> feeds, filters out-of-stock, missing/low price
   and mis-categorized noise per the config match rules.
4. Groups size/side variants into one product per deterministic group_id,
   always derived from the title with size (XS-XXXXL, str. 1-99) and side
   (Hoyre/Venstre) suffixes stripped and slugified (same normalization as
   Gear_Engine_Gear_Picker::compute_group_id).
5. Writes every unique product to data-pipeline/temp/<category>_products.json
   and only the products NOT already present in the resolved enriched file
   (modules/gear-picker/configs/<config_id>_enriched.json, or legacy plural)
   to data-pipeline/temp/<category>_to_enrich.json.

Usage:
    python data-pipeline/prepare_feed.py --category knestotter [--refresh]

@package GearEngine
"""

from __future__ import annotations

import argparse
import html
import json
import re
import sys
import unicodedata
import urllib.request
import xml.etree.ElementTree as ET
from pathlib import Path
from urllib.parse import urlparse

REPO_ROOT = Path(__file__).resolve().parent.parent
PIPELINE_DIR = REPO_ROOT / "data-pipeline"
TEMP_DIR = PIPELINE_DIR / "temp"
CONFIGS_DIR = REPO_ROOT / "modules" / "gear-picker" / "configs"
ENV_FILE = PIPELINE_DIR / ".env"

DOWNLOAD_TIMEOUT = 300
DESCRIPTION_MAX_CHARS = 1800
USER_AGENT = "Mozilla/5.0 (GearEngine-DataPipeline; +https://fysionett.no)"

G_NS = "http://base.google.com/ns/1.0"
TD_NS = "urn:com:tradedoubler:pf:model:xml:output"
TD_NS2 = "urn:com:tradedoubler:pf:model:xml:common"

# Mirrors Gear_Engine_Gear_Picker::strip_size_variant() token lists.
SIZE_TOKENS = (
    "XXXXL|4XL|3XL|2XL|XXXL|XXXXS|XXXS|2XS|XXS|XXL|XS|XL"
    "|S/M|M/L|L/XL|XL/XXL|S-M|M-L|L-XL|S|M|L|ONE\\s*SIZE"
)
SIDE_TOKENS = "Venstre|Høyre|Left|Right"

VARIANT_SUFFIX_PATTERNS = [
    re.compile(
        r"(?:\s*[-–—,|/]|\s)\s*(?:str\.?|størrelse|size)\s*:?\s*"
        r"(" + SIZE_TOKENS + r"|\d{1,2}(?:\s*[-–]\s*\d{1,2})?)\s*$",
        re.IGNORECASE | re.UNICODE,
    ),
    re.compile(
        r"(?:\s*[-–—,|/]\s*|\s*\()(" + SIZE_TOKENS + r")\)?\s*$",
        re.IGNORECASE | re.UNICODE,
    ),
    re.compile(
        r"(?:\s*[-–—,|/]\s*|\s*\()(" + SIDE_TOKENS + r")\)?\s*$",
        re.IGNORECASE | re.UNICODE,
    ),
]

# Mirrors Gear_Engine_Gear_Picker::dedupe_variants() size preference.
SIZE_RANK = {
    "": 0, "M": 1, "L": 2, "M/L": 3, "M-L": 3, "S/M": 4, "S-M": 4,
    "ONE SIZE": 5, "L/XL": 6, "L-XL": 6, "XL": 7, "S": 8, "XXL": 9,
    "2XL": 9, "XL/XXL": 10, "XS": 11, "XXXL": 12, "3XL": 12,
    "XXXXL": 13, "4XL": 13, "XXS": 14, "2XS": 14, "XXXS": 15, "XXXXS": 16,
}


def fail(message: str) -> None:
    print(f"ERROR: {message}", file=sys.stderr)
    sys.exit(1)


def load_env(path: Path) -> dict[str, str]:
    """Minimal KEY=VALUE .env parser (no external dependencies)."""
    values: dict[str, str] = {}
    if not path.is_file():
        return values
    for raw_line in path.read_text(encoding="utf-8").splitlines():
        line = raw_line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, _, value = line.partition("=")
        values[key.strip()] = value.strip().strip('"').strip("'")
    return values


def normalize_slug(text: str) -> str:
    """Lowercase, ASCII-folded (æ/ø/å like WP remove_accents), letters+digits only."""
    text = text.replace("æ", "ae").replace("Æ", "ae").replace("ø", "o").replace("Ø", "o")
    text = unicodedata.normalize("NFKD", text)
    text = "".join(ch for ch in text if not unicodedata.combining(ch))
    return re.sub(r"[^a-z0-9]+", "", text.lower())


def resolve_config(category: str) -> tuple[str, dict]:
    """Map a category slug to a gear-picker config file."""
    candidates = [category]
    if category.endswith("er"):
        candidates.append(category[:-2])
    elif category.endswith("r"):
        candidates.append(category[:-1])
    for candidate in candidates:
        path = CONFIGS_DIR / f"{candidate}.json"
        if path.is_file():
            return candidate, json.loads(path.read_text(encoding="utf-8"))

    target = normalize_slug(category)
    for path in sorted(CONFIGS_DIR.glob("*.json")):
        if path.name.endswith("_enriched.json"):
            continue
        try:
            config = json.loads(path.read_text(encoding="utf-8"))
        except json.JSONDecodeError:
            continue
        match = config.get("match") or {}
        names = [str(config.get("id", ""))]
        names += [str(v) for v in match.get("include_category", [])]
        if target and any(normalize_slug(name) == target for name in names):
            return path.stem, config
    fail(
        f"no gear-picker config found for category '{category}' "
        f"(looked in {CONFIGS_DIR})"
    )
    raise AssertionError("unreachable")


def resolve_enriched_path(category: str, config_slug: str) -> Path:
    """Resolve enriched JSON path, preferring an existing file and defaulting to <config_slug>_enriched.json."""
    candidates: list[Path] = [CONFIGS_DIR / f"{config_slug}_enriched.json"]
    if category and category != config_slug:
        candidates.append(CONFIGS_DIR / f"{category}_enriched.json")
    for suffix in ("r", "er", "e"):
        candidates.append(CONFIGS_DIR / f"{config_slug}{suffix}_enriched.json")

    for candidate in candidates:
        if candidate.is_file():
            return candidate
    return candidates[0]


def php_pattern_to_python(pattern: str) -> re.Pattern | None:
    """Convert config regexes like /.../iu (with \\p{L}) to Python patterns."""
    match = re.match(r"^/(.*)/([a-zA-Z]*)$", pattern, re.DOTALL)
    if not match:
        return None
    body, flags = match.group(1), match.group(2)
    body = body.replace("\\p{L}", "[^\\W\\d_]").replace("\\p{N}", "\\d")
    py_flags = re.UNICODE
    if "i" in flags.lower():
        py_flags |= re.IGNORECASE
    try:
        return re.compile(body, py_flags)
    except re.error:
        return None


def strip_tags(markup: str) -> str:
    """HTML description -> plain text (also removes Gutenberg block comments)."""
    text = re.sub(r"<!--.*?-->", " ", markup, flags=re.DOTALL)
    text = re.sub(r"<(script|style|table)\b.*?</\1>", " ", text, flags=re.DOTALL | re.IGNORECASE)
    text = re.sub(r"<br\s*/?>", "\n", text, flags=re.IGNORECASE)
    text = re.sub(r"</(p|div|li|ul|ol|h[1-6])>", "\n", text, flags=re.IGNORECASE)
    text = re.sub(r"<[^>]+>", " ", text)
    text = html.unescape(text)
    text = re.sub(r"[ \t\r\f\v]+", " ", text)
    text = re.sub(r"\s*\n\s*", "\n", text)
    return text.strip()


def parse_price(raw: str) -> tuple[float, str]:
    """'799 NOK' / '1 299,00 kr' -> (float, currency)."""
    text = html.unescape(str(raw or "")).strip()
    match = re.search(r"(\d[\d\s.,]*)", text)
    if not match:
        return 0.0, ""
    number = match.group(1).replace(" ", "").replace("\u00a0", "")
    if "," in number and "." in number:
        number = number.replace(",", "")
    else:
        number = number.replace(",", ".")
    try:
        value = float(number)
    except ValueError:
        return 0.0, ""
    currency = "kr" if re.search(r"(nok|kr)", text, re.IGNORECASE) else ""
    return value, currency


def merchant_from_url(url: str) -> str:
    host = (urlparse(url or "").hostname or "").lower()
    if host.startswith("www."):
        host = host[4:]
    return host.split(".")[0].capitalize() if host else ""


def strip_size_variant(title: str) -> tuple[str, str]:
    """Port of Gear_Engine_Gear_Picker::strip_size_variant()."""
    base = title.strip()
    size = ""
    for _ in range(3):
        matched = False
        for idx, pattern in enumerate(VARIANT_SUFFIX_PATTERNS):
            match = pattern.search(base)
            if not match:
                continue
            if not size and idx < 2:
                size = re.sub(r"\s+", " ", match.group(1).strip()).upper()
            nxt = re.sub(r"[\s\-–—,|/]+$", "", base[: match.start()])
            if nxt and nxt != base:
                base = nxt
                matched = True
                break
        if not matched:
            break
    return (base if base else title.strip()), size


def slugify(text: str) -> str:
    text = text.replace("æ", "ae").replace("Æ", "AE").replace("ø", "o").replace("Ø", "O")
    text = unicodedata.normalize("NFKD", text)
    text = "".join(ch for ch in text if not unicodedata.combining(ch))
    text = re.sub(r"[^a-z0-9]+", "-", text.lower())
    return text.strip("-")


def find_text(node: ET.Element, *names: str) -> str:
    """First non-empty text among tag names (plain or g:/ns2: namespaced)."""
    for name in names:
        for prefix in ("", f"{{{G_NS}}}", f"{{{TD_NS2}}}"):
            child = node.find(f"{prefix}{name}")
            if child is not None and (child.text or "").strip():
                return child.text.strip()
    return ""


def parse_rss_items(root: ET.Element, source: str) -> list[dict]:
    products = []
    for item in root.iter("item"):
        title = html.unescape(find_text(item, "title"))
        link = find_text(item, "link")
        original = find_text(item, "original_link")
        description = find_text(item, "description")
        price_raw = find_text(item, "sale_price", "price")
        regular_raw = find_text(item, "price")
        availability = find_text(item, "availability").lower()
        price, currency = parse_price(price_raw)
        regular, _ = parse_price(regular_raw)
        products.append(
            {
                "source_feed": source,
                "id": find_text(item, "id"),
                "title": title,
                "description": strip_tags(description),
                "price": price,
                "regular_price": regular if regular > price else 0.0,
                "currency": currency or "kr",
                "in_stock": availability in ("in stock", "in_stock", "instock", "yes", "1", "true"),
                "availability": availability,
                "url": link or original,
                "original_url": original or link,
                "image": find_text(item, "image_link"),
                "brand": find_text(item, "brand"),
                "category": find_text(item, "product_type"),
                "gtin": find_text(item, "gtin"),
                "mpn": find_text(item, "mpn"),
                "item_group_id": find_text(item, "item_group_id"),
            }
        )
    return products


def parse_tradedoubler(root: ET.Element, source: str) -> list[dict]:
    products = []
    for node in root.iter(f"{{{TD_NS}}}product"):
        name = html.unescape(find_text(node, "name"))
        description = find_text(node, "description")
        image = find_text(node, "productImage")
        brand = find_text(node, "brand")
        categories = [
            (c.get("name") or "").strip()
            for c in node.iter(f"{{{TD_NS2}}}category")
        ]
        fields = {
            f.get("name", ""): (f.text or "").strip()
            for f in node.iter(f"{{{TD_NS2}}}field")
        }
        best_offer: dict | None = None
        for offer in node.iter("offer"):
            price_node = offer.find(f"{{{TD_NS2}}}price")
            price, currency = parse_price(price_node.text if price_node is not None else "")
            availability = (find_text(offer, "availability") or "").lower()
            in_stock = availability in ("in stock", "in_stock", "instock")
            candidate = {
                "price": price,
                "currency": currency or "kr",
                "in_stock": in_stock,
                "url": find_text(offer, "productUrl"),
                "merchant": find_text(offer, "programName"),
            }
            if not in_stock:
                continue
            if best_offer is None or (price and price < best_offer["price"]):
                best_offer = candidate
        offer = best_offer or {}
        products.append(
            {
                "source_feed": source,
                "id": fields.get("gtin") or name,
                "title": name,
                "description": strip_tags(description),
                "price": float(offer.get("price") or 0.0),
                "regular_price": 0.0,
                "currency": offer.get("currency") or "kr",
                "in_stock": bool(offer.get("in_stock")),
                "availability": "in_stock" if offer.get("in_stock") else "out_of_stock",
                "url": offer.get("url") or "",
                "original_url": offer.get("url") or "",
                "image": image,
                "brand": brand,
                "category": " > ".join(c for c in categories if c),
                "gtin": fields.get("gtin", ""),
                "mpn": "",
                "item_group_id": fields.get("item_group_id", ""),
                "merchant": offer.get("merchant") or "",
            }
        )
    return products


def parse_feed(path: Path, source: str) -> list[dict]:
    root = ET.parse(path).getroot()
    if root.tag == f"{{{TD_NS}}}products" or root.tag.endswith("}product"):
        return parse_tradedoubler(root, source)
    if any(node.tag == f"{{{TD_NS}}}product" for node in root.iter()):
        return parse_tradedoubler(root, source)
    return parse_rss_items(root, source)


def download_feed(url: str, cache_path: Path, refresh: bool) -> Path:
    if cache_path.is_file() and not refresh:
        print(f"  using cached feed: {cache_path.name}")
        return cache_path
    print(f"  downloading {url[:90]}...")
    request = urllib.request.Request(url, headers={"User-Agent": USER_AGENT})
    with urllib.request.urlopen(request, timeout=DOWNLOAD_TIMEOUT) as response:
        data = response.read()
    cache_path.write_bytes(data)
    print(f"  saved {len(data)} bytes -> {cache_path.name}")
    return cache_path


def match_reason(product: dict, match: dict) -> str:
    """Port of Gear_Engine_Gear_Picker::match_reason() (has_scope=False)."""
    title = product["title"]
    title_lower = title.lower()
    categories = product.get("category") or ""
    haystack = f"{title} {categories}".lower()

    include = [str(k).lower() for k in match.get("include", [])]
    if include and not any(word and word in haystack for word in include):
        return "other_type"

    exclude = [str(k).lower() for k in match.get("exclude", [])]
    if any(word and word in haystack for word in exclude):
        return "excluded"
    exclude_title = [str(k).lower() for k in match.get("exclude_title", [])]
    if any(word and word in title_lower for word in exclude_title):
        return "excluded"
    for pattern in match.get("exclude_patterns", []):
        compiled = php_pattern_to_python(str(pattern))
        if compiled and compiled.search(title_lower):
            return "excluded"
    return ""


def resolve_feed_urls(category: str, config: dict, env: dict[str, str], cli_urls: list[str]) -> list[str]:
    if cli_urls:
        return cli_urls
    env_key = f"FEED_URL_{category.upper().replace('-', '_')}"
    if env.get(env_key):
        return [u.strip() for u in env[env_key].split(",") if u.strip()]
    config_urls = config.get("feed_url") or config.get("feed_urls") or []
    if isinstance(config_urls, str):
        config_urls = [config_urls]
    if config_urls:
        return [str(u) for u in config_urls if u]
    if env.get("FEED_URLS"):
        return [u.strip() for u in env["FEED_URLS"].split(",") if u.strip()]
    fail(
        "no feed URL found. Provide --feed-url, set FEED_URLS (or "
        f"{env_key}) in data-pipeline/.env, or add a 'feed_url' key to the config."
    )
    raise AssertionError("unreachable")


def group_products(products: list[dict]) -> list[dict]:
    """Group size/side variants into one product per group_id."""
    groups: dict[str, list[tuple[dict, str, str]]] = {}
    for product in products:
        base, size = strip_size_variant(product["title"])
        group_id = slugify(base)
        if not group_id:
            continue
        product["_base_name"] = base
        groups.setdefault(group_id, []).append((product, base, size))

    result = []
    for group_id in sorted(groups):
        entries = groups[group_id]
        entries.sort(
            key=lambda entry: (
                SIZE_RANK.get(entry[2], 99),
                entry[0]["price"] if entry[0]["price"] > 0 else float("inf"),
            )
        )
        representative = entries[0][0]
        sizes = sorted({entry[2] for entry in entries if entry[2]})
        prices = [entry[0]["price"] for entry in entries if entry[0]["price"] > 0]
        description = representative["description"]
        if len(description) > DESCRIPTION_MAX_CHARS:
            description = description[:DESCRIPTION_MAX_CHARS].rsplit(" ", 1)[0] + " …"
        result.append(
            {
                "group_id": group_id,
                "name": representative["_base_name"],
                "title": representative["title"],
                "description": description,
                "brand": representative.get("brand") or "",
                "merchant": representative.get("merchant")
                or merchant_from_url(representative.get("original_url") or representative["url"]),
                "price": representative["price"],
                "price_range": [min(prices), max(prices)] if prices else [],
                "regular_price": representative["regular_price"],
                "currency": representative["currency"],
                "url": representative["url"],
                "image": representative["image"],
                "gtin": representative.get("gtin") or "",
                "mpn": representative.get("mpn") or "",
                "item_group_id": representative.get("item_group_id") or None,
                "category": representative.get("category") or "",
                "source_feed": representative["source_feed"],
                "variant_count": len(entries),
                "sizes": sizes,
            }
        )
    return result


def main() -> None:
    parser = argparse.ArgumentParser(description="Prepare feed products for enrichment.")
    parser.add_argument("--category", required=True, help="Category slug, e.g. knestotter")
    parser.add_argument("--feed-url", action="append", default=[], help="Override feed URL (repeatable)")
    parser.add_argument("--input", action="append", default=[], help="Parse local XML file(s) instead of downloading")
    parser.add_argument("--refresh", action="store_true", help="Re-download feeds even when cached")
    args = parser.parse_args()

    category = args.category.strip().lower()
    if not re.fullmatch(r"[a-z0-9\-]+", category):
        fail(f"invalid category slug: {args.category}")

    config_slug, config = resolve_config(category)
    match = config.get("match") or {}
    min_price = float(match.get("min_price") or 0)
    enriched_path = resolve_enriched_path(category, config_slug)
    TEMP_DIR.mkdir(parents=True, exist_ok=True)

    print(f"Category: {category} (config: {config_slug}.json)")
    print(f"Enriched file: {enriched_path}")

    raw_products: list[dict] = []
    if args.input:
        sources = [(Path(p), Path(p).name) for p in args.input]
    else:
        env = load_env(ENV_FILE)
        urls = resolve_feed_urls(category, config, env, args.feed_url)
        sources = []
        for index, url in enumerate(urls):
            cache_path = TEMP_DIR / f"{category}_feed_{index}.xml"
            sources.append((download_feed(url, cache_path, args.refresh), url))

    for path, source in sources:
        if not path.is_file():
            fail(f"feed file not found: {path}")
        parsed = parse_feed(path, str(source))
        print(f"  {path.name}: {len(parsed)} items")
        raw_products.extend(parsed)

    stats = {"feed_items": len(raw_products), "out_of_stock": 0, "no_price": 0,
             "below_min_price": 0, "no_link": 0, "not_matching": 0}
    kept: list[dict] = []
    for product in raw_products:
        if not product["in_stock"]:
            stats["out_of_stock"] += 1
            continue
        if product["price"] <= 0:
            stats["no_price"] += 1
            continue
        if product["price"] < min_price:
            stats["below_min_price"] += 1
            continue
        if not product["url"]:
            stats["no_link"] += 1
            continue
        if match_reason(product, match):
            stats["not_matching"] += 1
            continue
        kept.append(product)

    groups = group_products(kept)

    existing: dict = {}
    if enriched_path.is_file():
        try:
            existing = json.loads(enriched_path.read_text(encoding="utf-8"))
        except json.JSONDecodeError as error:
            fail(f"{enriched_path.name} exists but is invalid JSON: {error}")
    if not isinstance(existing, dict):
        fail(f"{enriched_path.name} must be a JSON object keyed by group_id")

    to_enrich = [group for group in groups if group["group_id"] not in existing]

    snapshot_path = TEMP_DIR / f"{category}_products.json"
    to_enrich_path = TEMP_DIR / f"{category}_to_enrich.json"
    snapshot_path.write_text(
        json.dumps(groups, ensure_ascii=False, indent=1), encoding="utf-8"
    )
    to_enrich_path.write_text(
        json.dumps(to_enrich, ensure_ascii=False, indent=1), encoding="utf-8"
    )

    print("\n--- Summary ---")
    print(f"Feed items:            {stats['feed_items']}")
    print(f"Filtered out of stock: {stats['out_of_stock']}")
    print(f"Filtered no price:     {stats['no_price']}")
    print(f"Filtered < min_price:  {stats['below_min_price']} (min_price={min_price:g})")
    print(f"Filtered no link:      {stats['no_link']}")
    print(f"Filtered not matching: {stats['not_matching']}")
    print(f"Kept (in stock):       {len(kept)}")
    print(f"Unique products:       {len(groups)}")
    print(f"Already enriched:      {len(groups) - len(to_enrich)}")
    print(f"To enrich (new):       {len(to_enrich)} -> {to_enrich_path}")
    print(f"Snapshot (all groups): {snapshot_path}")


if __name__ == "__main__":
    main()
