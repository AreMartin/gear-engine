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
3. Parses Google-Shopping RSS <item> feeds (Addrevenue/Adtraction),
   TradeTracker <product> XML, TradeDoubler <product> XML, and JSON/NDJSON
   feeds (TradeDoubler API & generic arrays/wrappers), plain or gzipped,
   and filters out-of-stock, missing/low price and noise per the config.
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
import gzip
import hashlib
import html
import json
import re
import sys
import unicodedata
import urllib.error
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
    "|XXXX-?LARGE|XXX-?LARGE|XX-?LARGE|X-?LARGE|XXXX-?SMALL|XXX-?SMALL|XX-?SMALL|X-?SMALL|SMALL|MEDIUM|LARGE"
    "|S/M|M/L|L/XL|XL/XXL|S-M|M-L|L-XL|S|M|L|ONE\\s*SIZE"
)
SIDE_TOKENS = "Venstre|Høyre|Left|Right"
SIZE_CANON_MAP = {
    "SMALL": "S",
    "MEDIUM": "M",
    "LARGE": "L",
    "X-LARGE": "XL",
    "XLARGE": "XL",
    "XX-LARGE": "XXL",
    "XXLARGE": "XXL",
    "XXX-LARGE": "XXXL",
    "XXXLARGE": "XXXL",
    "XXXX-LARGE": "XXXXL",
    "XXXXLARGE": "XXXXL",
    "X-SMALL": "XS",
    "XSMALL": "XS",
    "XX-SMALL": "XXS",
    "XXSMALL": "XXS",
    "XXX-SMALL": "XXXS",
    "XXXSMALL": "XXXS",
    "XXXX-SMALL": "XXXXS",
    "XXXXSMALL": "XXXXS",
    "ONESIZE": "ONE SIZE",
    "ONE SIZE": "ONE SIZE",
}

VARIANT_SUFFIX_PATTERNS = [
    re.compile(
        r"(?:\s*[-–—,|/]\s*)\d+\s*(?:stk\.?|par)\s*$",
        re.IGNORECASE | re.UNICODE,
    ),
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
        r"(?:\s*[-–—,|/]\s*|\s*\(|\s+)(" + SIDE_TOKENS + r")\)?\s*$",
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


OUT_OF_STOCK_VALUES = frozenset(
    {
        "0",
        "no",
        "false",
        "out of stock",
        "outofstock",
        "out_of_stock",
        "not in stock",
        "unavailable",
        "tomt",
        "ikke på lager",
        "utsolgt",
    }
)

AFFILIATE_NETWORK_HOSTS = frozenset(
    {
        "tradedoubler",
        "tradetracker",
        "adtraction",
        "addrevenue",
        "awin",
        "awin1",
        "webgains",
        "zanox",
        "affilinet",
        "doinmedia",
        "perfion",
        "rakuten",
        "cj",
        "commissionjunction",
        "commission-junction",
        "shareasale",
        "tradelabz",
        "sovent",
    }
)


def parse_price(raw: object) -> tuple[float, str]:
    """'799 NOK' / '14.999,50' / 159.0 -> (float, currency)."""
    if isinstance(raw, (int, float)) and not isinstance(raw, bool):
        return float(raw), ""
    text = html.unescape(str(raw or "")).strip()
    if not text:
        return 0.0, ""
    match = re.search(r"(\d[\d\s.,]*)", text)
    if not match:
        return 0.0, ""
    number = match.group(1).replace(" ", "").replace("\u00a0", "")
    if "," in number and "." in number:
        if number.rfind(",") > number.rfind("."):
            number = number.replace(".", "").replace(",", ".")
        else:
            number = number.replace(",", "")
    else:
        number = number.replace(",", ".")
    try:
        value = float(number)
    except ValueError:
        return 0.0, ""
    currency = "kr" if re.search(r"\b(?:nok|kr)\b", text, re.IGNORECASE) else ""
    if not currency:
        cur_match = re.search(r"\b([A-Za-z]{3})\b", text)
        if cur_match:
            code = cur_match.group(1).upper()
            currency = "kr" if code == "NOK" else code
    return value, currency


def normalize_currency(raw: object) -> str:
    cur = str(raw or "").strip()
    if not cur or cur.upper() in ("NOK", "KR"):
        return "kr"
    return cur.upper()


def parse_stock_status(raw: object) -> bool:
    """Port of Gear_Engine_Sync_Engine::parse_stock_status()."""
    if isinstance(raw, bool):
        return raw
    if isinstance(raw, (int, float)):
        return raw > 0
    text = str(raw or "").strip().lower()
    if text == "":
        return True
    if text in OUT_OF_STOCK_VALUES:
        return False
    try:
        if float(text) <= 0:
            return False
    except ValueError:
        pass
    return True


def merchant_from_url(url: str) -> str:
    """Port of Gear_Engine_Sync_Engine::derive_store_name()."""
    target = (url or "").strip()
    if not target:
        return ""
    domain = ""
    redirect_match = re.search(
        r"(?:url|u)=https?(?:%3A%2F%2F|%253A%252F%252F|://)([^%&/?']+)(?=%|&|\?|/|'|$)",
        target,
        re.IGNORECASE,
    )
    if redirect_match:
        domain = redirect_match.group(1)
    else:
        td_match = re.search(
            r"(?:^|[)&(])url\((?:https?(?:%3A%2F%2F|%253A%252F%252F|://))?([^%&/?']+)(?=%|&|\?|\)|/|'|$)",
            target,
            re.IGNORECASE,
        )
        if td_match:
            domain = td_match.group(1)
        else:
            domain = urlparse(target).hostname or ""

    domain = domain.strip().lower()
    if not domain:
        return ""
    domain = re.sub(
        r"^(?:do\.|partner\.|www\.|click\.|pdt\.|imp\.|secure\.|api\.|track\.|redirect\.|links\.|link\.|t\.|s\.|go\.|offer\.|image\.|images\.)+",
        "",
        domain,
    )
    first = domain.split(".")[0]
    if not first or first in AFFILIATE_NETWORK_HOSTS:
        return ""
    return first.capitalize()


def strip_size_variant(title: str) -> tuple[str, str]:
    """Port of Gear_Engine_Gear_Picker::strip_size_variant()."""
    base = title.strip()
    size = ""
    for _ in range(4):
        matched = False
        for idx, pattern in enumerate(VARIANT_SUFFIX_PATTERNS):
            match = pattern.search(base)
            if not match:
                continue
            if not size and idx in (1, 2):
                token = re.sub(r"\s+", " ", match.group(1).strip()).upper()
                size = SIZE_CANON_MAP.get(token, token)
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


def local_name(tag: str) -> str:
    return tag.rsplit("}", 1)[-1]


def local_children(node: ET.Element, name: str) -> list[ET.Element]:
    target = name.lower()
    return [child for child in node if local_name(child.tag).lower() == target]


def local_child(node: ET.Element, name: str) -> ET.Element | None:
    target = name.lower()
    for child in node:
        if local_name(child.tag).lower() == target:
            return child
    return None


def child_text(node: ET.Element, *names: str) -> str:
    """First non-empty text among direct child local names (namespace-agnostic) or attributes."""
    by_local: dict[str, str] = {}
    for child in node:
        lname = local_name(child.tag).lower()
        txt = (child.text or "").strip()
        if txt and lname not in by_local:
            by_local[lname] = txt
    for name in names:
        clean = name.split(":", 1)[-1].lower()
        if clean in by_local:
            return by_local[clean]
        if name in node.attrib and (node.attrib[name] or "").strip():
            return node.attrib[name].strip()
        for ak, av in node.attrib.items():
            if ak.lower() == clean and (av or "").strip():
                return av.strip()
    return ""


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
        link = html.unescape(find_text(item, "link"))
        original = html.unescape(find_text(item, "original_link"))
        description = find_text(item, "description")
        price_raw = find_text(item, "sale_price", "price")
        regular_raw = find_text(item, "price")
        availability = find_text(item, "availability").lower()
        price, currency = parse_price(price_raw)
        regular, _ = parse_price(regular_raw)
        url = link or original
        products.append(
            {
                "source_feed": source,
                "id": find_text(item, "id"),
                "title": title,
                "description": strip_tags(description),
                "price": price,
                "regular_price": regular if regular > price else 0.0,
                "currency": normalize_currency(currency),
                "in_stock": parse_stock_status(availability),
                "availability": availability,
                "url": url,
                "original_url": original or link,
                "image": find_text(item, "image_link"),
                "brand": find_text(item, "brand"),
                "category": find_text(item, "product_type"),
                "gtin": find_text(item, "gtin"),
                "mpn": find_text(item, "mpn"),
                "item_group_id": find_text(item, "item_group_id"),
                "merchant": merchant_from_url(original or url),
            }
        )
    return products


def parse_tradedoubler(root: ET.Element, source: str) -> list[dict]:
    """Parse TradeDoubler Products API XML (<products><product> with <offers><offer>)."""
    products = []
    for node in root.iter():
        if local_name(node.tag).lower() != "product":
            continue
        name = html.unescape(child_text(node, "name", "title"))
        description = child_text(node, "description", "summary")
        image = child_text(node, "productImage", "imageUrl", "image_url", "image")
        brand = child_text(node, "brand", "merke")

        categories: list[str] = []
        cats_node = local_child(node, "categories")
        if cats_node is not None:
            for c in local_children(cats_node, "category"):
                cval = (c.text or "").strip() or (c.get("name") or "").strip() or (c.get("tdCategoryName") or "").strip()
                if cval:
                    categories.append(cval)

        fields: dict[str, str] = {}
        fields_node = local_child(node, "fields")
        if fields_node is not None:
            for f in local_children(fields_node, "field"):
                fname = (f.get("name") or "").strip().lower()
                if fname:
                    fields[fname] = (f.text or "").strip()

        ids_node = local_child(node, "identifiers")
        id_ean = child_text(ids_node, "ean", "gtin", "sku", "mpn") if ids_node is not None else ""

        best_in_stock: dict | None = None
        best_any: dict | None = None
        offers_node = local_child(node, "offers")
        offer_nodes = local_children(offers_node, "offer") if offers_node is not None else []
        for offer_node in offer_nodes:
            price_nodes = local_children(offer_node, "price")
            if not price_nodes:
                history_node = local_child(offer_node, "priceHistory")
                price_nodes = local_children(history_node, "price") if history_node is not None else []
            price = 0.0
            currency = ""
            if price_nodes:
                last_price = price_nodes[-1]
                price, currency = parse_price(last_price.text or "")
                if not currency:
                    currency = (last_price.get("currency") or "").strip()

            raw_avail = child_text(offer_node, "availability", "inStock", "in_stock", "stock", "quantity")
            in_stock = parse_stock_status(raw_avail)
            offer_url = html.unescape(
                child_text(offer_node, "productUrl", "product_url", "URL", "url", "link", "sourceProductUrl")
            )
            merchant = child_text(offer_node, "programName", "program_name", "merchant", "shop")
            if not merchant:
                merchant = merchant_from_url(offer_url)

            candidate = {
                "price": price,
                "currency": normalize_currency(currency),
                "in_stock": in_stock,
                "url": offer_url,
                "merchant": merchant,
                "source_product_id": (offer_node.get("sourceProductId") or offer_node.get("id") or "").strip(),
            }
            if best_any is None or (price > 0 and (best_any["price"] <= 0 or price < best_any["price"])):
                best_any = candidate
            if in_stock and (best_in_stock is None or (price > 0 and (best_in_stock["price"] <= 0 or price < best_in_stock["price"]))):
                best_in_stock = candidate

        offer = best_in_stock or best_any or {}
        gtin = fields.get("gtin") or fields.get("ean") or id_ean
        pid = gtin or offer.get("source_product_id") or child_text(node, "id", "ID") or name
        products.append(
            {
                "source_feed": source,
                "id": pid,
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
                "category": " > ".join(categories),
                "gtin": gtin,
                "mpn": fields.get("mpn", ""),
                "item_group_id": fields.get("item_group_id", ""),
                "merchant": offer.get("merchant") or "",
            }
        )
    return products


def parse_tradetracker(root: ET.Element, source: str) -> list[dict]:
    """Parse TradeTracker XML (<products><product> with <properties><property name='...'><value>)."""
    products = []
    for node in root.iter():
        if local_name(node.tag).lower() != "product":
            continue

        props: dict[str, str] = {}
        props_node = local_child(node, "properties")
        if props_node is not None:
            for prop in local_children(props_node, "property"):
                pname = (prop.get("name") or "").strip().lower()
                val_node = local_child(prop, "value")
                pval = ((val_node.text if val_node is not None else prop.text) or "").strip()
                if pname and pval and pname not in props:
                    props[pname] = pval

        title = html.unescape(child_text(node, "name", "title", "product_name", "productName"))
        description = child_text(node, "description", "summary", "desc", "long_description")

        price_node = local_child(node, "price")
        price, currency = parse_price(price_node.text if price_node is not None else "")
        if not currency and price_node is not None:
            currency = (price_node.get("currency") or "").strip()

        regular_raw = (
            props.get("fromprice")
            or props.get("regularprice")
            or props.get("oldprice")
            or props.get("regular_price")
            or child_text(node, "fromPrice", "regular_price", "old_price")
        )
        regular, _ = parse_price(regular_raw)

        url = html.unescape(child_text(node, "URL", "url", "link", "productUrl", "trackingUrl"))
        image = ""
        images_node = local_child(node, "images")
        if images_node is not None:
            img_children = local_children(images_node, "image")
            if img_children:
                image = (img_children[0].text or "").strip()
        if not image:
            image = (
                props.get("imageurl_large")
                or props.get("imageurl")
                or props.get("image_url")
                or props.get("image")
                or child_text(node, "imageURL_large", "imageUrl", "image_url", "image", "image_link")
            )

        brand = child_text(node, "brand", "merke") or props.get("brand", "")
        merchant = (
            child_text(node, "merchant", "shop", "programName")
            or props.get("merchant")
            or props.get("shop")
            or props.get("programname")
            or merchant_from_url(url)
        )
        raw_avail = (
            props.get("availability")
            or props.get("stock")
            or props.get("instock")
            or child_text(node, "availability", "stock", "instock", "in_stock")
        )
        in_stock = parse_stock_status(raw_avail)

        category = props.get("categorypath", "")
        if not category:
            cats_node = local_child(node, "categories")
            if cats_node is not None:
                cat_list = [
                    (c.get("path") or c.text or "").strip()
                    for c in local_children(cats_node, "category")
                    if (c.get("path") or c.text or "").strip()
                ]
                category = " > ".join(cat_list)
        if not category:
            category = child_text(node, "categoryPath", "category", "product_type")

        gtin = child_text(node, "ean", "gtin") or props.get("ean") or props.get("gtin") or ""
        pid = gtin or node.get("ID") or node.get("id") or props.get("productid") or child_text(node, "id", "ID") or title
        item_group_id = child_text(node, "item_group_id") or props.get("item_group_id") or ""

        products.append(
            {
                "source_feed": source,
                "id": pid,
                "title": title,
                "description": strip_tags(description),
                "price": price,
                "regular_price": regular if regular > price else 0.0,
                "currency": normalize_currency(currency),
                "in_stock": in_stock,
                "availability": raw_avail.lower() if raw_avail else ("in_stock" if in_stock else "out_of_stock"),
                "url": url,
                "original_url": url,
                "image": image,
                "brand": brand,
                "category": category,
                "gtin": gtin,
                "mpn": child_text(node, "mpn") or props.get("mpn", ""),
                "item_group_id": item_group_id,
                "merchant": merchant,
            }
        )
    return products


def _jget(record: dict, *keys: str) -> object:
    lower_map = {str(k).lower(): v for k, v in record.items()}
    for key in keys:
        if key in record and record[key] is not None:
            val = record[key]
            if not isinstance(val, str) or val.strip() != "":
                return val
        val = lower_map.get(key.lower())
        if val is not None and (not isinstance(val, str) or val.strip() != ""):
            return val
    return None


def _jstr(record: dict, *keys: str) -> str:
    val = _jget(record, *keys)
    if isinstance(val, (str, int, float)) and not isinstance(val, bool):
        return str(val).strip()
    return ""


def _jval(value: object) -> str:
    if isinstance(value, (str, int, float)) and not isinstance(value, bool):
        return str(value).strip()
    if isinstance(value, dict):
        for k in ("url", "imageUrl", "image_url", "value", "amount"):
            sub = value.get(k)
            if isinstance(sub, (str, int, float)) and not isinstance(sub, bool) and str(sub).strip():
                return str(sub).strip()
    return ""


def _json_offer_price(offer: dict) -> tuple[float, str]:
    raw_price = offer.get("price") if "price" in offer else offer.get("Price")
    cur = ""
    if isinstance(raw_price, dict):
        cur = str(raw_price.get("currency") or "").strip()
        raw_price = raw_price.get("value") if raw_price.get("value") is not None else raw_price.get("amount")
    if raw_price is not None:
        p, parsed_cur = parse_price(raw_price)
        if p > 0:
            return p, cur or parsed_cur
    history = offer.get("priceHistory")
    if isinstance(history, list):
        for entry in reversed(history):
            if not isinstance(entry, dict):
                continue
            hp = entry.get("price")
            hcur = ""
            if isinstance(hp, dict):
                hcur = str(hp.get("currency") or "").strip()
                hp = hp.get("value") if hp.get("value") is not None else hp.get("amount")
            if hp is not None:
                p, parsed_cur = parse_price(hp)
                if p > 0:
                    return p, hcur or parsed_cur
    return 0.0, ""


def _unwrap_json_records(data: object) -> list[dict]:
    if isinstance(data, list):
        return [r for r in data if isinstance(r, dict)]
    if isinstance(data, dict):
        for key in ("products", "items", "data", "results", "records", "feed"):
            val = _jget(data, key)
            if isinstance(val, list):
                return [r for r in val if isinstance(r, dict)]
        for val in data.values():
            if isinstance(val, list) and any(isinstance(x, dict) for x in val):
                return [r for r in val if isinstance(r, dict)]
        if _jget(data, "name", "title", "product_name", "productName") is not None:
            return [data]
    return []


def parse_json_feed(text: str, source: str) -> list[dict]:
    """Parse TradeDoubler JSON, generic JSON arrays/wrappers, and NDJSON."""
    records: list[dict] = []
    try:
        records = _unwrap_json_records(json.loads(text))
    except json.JSONDecodeError:
        for line in text.splitlines():
            stripped = line.strip()
            if not stripped:
                continue
            try:
                obj = json.loads(stripped)
            except json.JSONDecodeError:
                continue
            if isinstance(obj, dict):
                records.append(obj)

    products = []
    for raw in records:
        offer: dict = {}
        offer_price = 0.0
        offer_currency = ""
        offers = _jget(raw, "offers")
        if isinstance(offers, list) and offers:
            best_in_stock: tuple[dict, float, str] | None = None
            best_any: tuple[dict, float, str] | None = None
            for cand in offers:
                if not isinstance(cand, dict):
                    continue
                cprice, ccur = _json_offer_price(cand)
                cavail = _jget(cand, "availability", "inStock", "in_stock", "stock", "instock", "quantity")
                cin_stock = parse_stock_status("" if cavail is None else cavail)
                if best_any is None or (cprice > 0 and (best_any[1] <= 0 or cprice < best_any[1])):
                    best_any = (cand, cprice, ccur)
                if cin_stock and (best_in_stock is None or (cprice > 0 and (best_in_stock[1] <= 0 or cprice < best_in_stock[1]))):
                    best_in_stock = (cand, cprice, ccur)
            picked = best_in_stock or best_any
            if picked is not None:
                offer, offer_price, offer_currency = picked

        title = html.unescape(_jstr(raw, "name", "title", "product_name", "productName", "article_name"))
        description = _jstr(raw, "description", "summary", "desc", "long_description", "content")

        raw_sale = _jget(raw, "sale_price", "salePrice", "discount_price")
        raw_main_price = _jget(raw, "price", "current_price", "product_price", "productPrice")
        sale_val, sale_cur = parse_price(_jval(raw_sale) if isinstance(raw_sale, dict) else (raw_sale or ""))
        main_val, main_cur = parse_price(_jval(raw_main_price) if isinstance(raw_main_price, dict) else (raw_main_price or ""))

        currency = ""
        if sale_val > 0:
            price = sale_val
            currency = sale_cur or main_cur
            regular = main_val if main_val > price else 0.0
        else:
            price = main_val
            currency = main_cur
            if price <= 0 and offer:
                price = offer_price
                currency = offer_currency
            if not currency and isinstance(raw_main_price, dict):
                currency = str(raw_main_price.get("currency") or "").strip()
            raw_reg = _jget(
                raw,
                "fromPrice", "from_price", "regular_price", "old_price",
                "original_price", "retail_price", "rrp", "price_old", "previousPrice",
            )
            if raw_reg is None and offer:
                raw_reg = _jget(offer, "previousPrice", "previous_price", "regularPrice", "oldPrice")
            regular, _ = parse_price(raw_reg or "")
            if regular <= price:
                regular = 0.0

        if not currency:
            currency = _jstr(raw, "currency", "price_currency")
            if not currency and offer:
                currency = _jstr(offer, "currency", "price_currency")

        url = html.unescape(
            _jstr(raw, "URL", "url", "productUrl", "product_url", "trackingUrl", "affiliate_url", "link", "deep_link")
        )
        if not url and offer:
            url = html.unescape(
                _jstr(offer, "productUrl", "product_url", "URL", "url", "link", "trackingUrl", "affiliate_url", "deep_link", "sourceProductUrl", "source_product_url")
            )
        original = html.unescape(_jstr(raw, "original_link", "originalLink", "original_url", "originalUrl"))

        image = ""
        images = _jget(raw, "images")
        if isinstance(images, list) and images:
            image = _jval(images[0])
        if not image:
            image = _jval(_jget(raw, "imageURL_large", "imageUrl", "image_url", "image", "largeImageUrl", "product_image_url", "image_link", "productImage", "product_image"))

        brand = _jstr(raw, "brand", "manufacturer", "merke")
        merchant = _jstr(raw, "merchant", "merchant_name", "programName", "program_name", "shop", "shop_name")
        if not merchant and offer:
            merchant = _jstr(offer, "programName", "program_name", "merchant", "merchant_name", "shop", "shop_name")
        if not merchant:
            merchant = merchant_from_url(url or original)

        raw_stock = _jget(raw, "availability", "instock", "in_stock", "stock", "inStock", "quantity")
        if raw_stock is None and offer:
            raw_stock = _jget(offer, "availability", "inStock", "in_stock", "stock", "instock", "quantity")
        in_stock = parse_stock_status("" if raw_stock is None else raw_stock)

        category = _jstr(raw, "categoryPath", "category_path", "product_type", "category", "category_name", "product_category", "department")
        cats = _jget(raw, "categories")
        if isinstance(cats, list) and cats:
            cat_list: list[str] = []
            for entry in cats:
                if isinstance(entry, dict):
                    cname = str(entry.get("name") or entry.get("tdCategoryName") or "").strip()
                    if cname:
                        cat_list.append(cname)
                elif entry is not None and str(entry).strip():
                    cat_list.append(str(entry).strip())
            if cat_list:
                category = " > ".join(cat_list)

        gtin = _jstr(raw, "gtin", "GTIN", "ean", "EAN")
        identifiers = _jget(raw, "identifiers")
        if not gtin and isinstance(identifiers, dict):
            for idk in ("gtin", "ean", "sku", "mpn", "upc", "isbn"):
                gtin = _jval(identifiers.get(idk))
                if gtin:
                    break
        mpn = _jstr(raw, "mpn", "MPN")
        if not mpn and isinstance(identifiers, dict):
            mpn = _jval(identifiers.get("mpn"))

        pid = _jstr(raw, "id", "ID", "product_id", "productId", "productID", "sku", "SKU", "ean", "EAN", "gtin", "GTIN")
        if not pid:
            pid = gtin or (_jstr(offer, "sourceProductId", "source_product_id", "spId", "id") if offer else "") or title

        products.append(
            {
                "source_feed": source,
                "id": pid,
                "title": title,
                "description": strip_tags(description),
                "price": price,
                "regular_price": regular,
                "currency": normalize_currency(currency),
                "in_stock": in_stock,
                "availability": str(raw_stock).lower() if raw_stock is not None else ("in_stock" if in_stock else "out_of_stock"),
                "url": url or original,
                "original_url": original or url,
                "image": image,
                "brand": brand,
                "category": category,
                "gtin": gtin,
                "mpn": mpn,
                "item_group_id": _jstr(raw, "item_group_id", "itemGroupId"),
                "merchant": merchant,
            }
        )
    return products


def parse_feed(path: Path, source: str) -> list[dict]:
    raw = path.read_bytes()
    if raw[:2] == b"\x1f\x8b":
        raw = gzip.decompress(raw)
    stripped = raw.lstrip(b"\xef\xbb\xbf \t\r\n")
    if stripped[:1] in (b"{", b"["):
        try:
            text = raw.lstrip(b"\xef\xbb\xbf").decode("utf-8")
        except UnicodeDecodeError:
            text = raw.lstrip(b"\xef\xbb\xbf").decode("utf-8", errors="replace")
        return parse_json_feed(text, source)

    root = ET.fromstring(raw)
    has_td_ns = TD_NS in root.tag or any(node.tag == f"{{{TD_NS}}}product" for node in root.iter())
    has_offers = any(local_name(node.tag).lower() == "offers" for node in root.iter())
    if has_td_ns or (local_name(root.tag).lower() == "products" and has_offers):
        return parse_tradedoubler(root, source)
    has_product = any(local_name(node.tag).lower() == "product" for node in root.iter())
    has_item = any(local_name(node.tag).lower() == "item" for node in root.iter())
    if has_product and not has_item:
        return parse_tradetracker(root, source)
    return parse_rss_items(root, source)


def redact_url(url: str) -> str:
    """Strip query parameters before logging so feed affiliate tokens never leak."""
    return url.split("?", 1)[0]


def feed_cache_path(url: str) -> Path:
    """Shared URL-hash cache path so categories reuse downloads without re-hitting rate-limited feeds."""
    digest = hashlib.sha256(url.encode("utf-8")).hexdigest()[:12]
    return TEMP_DIR / f"feed_{digest}.xml"


def download_feed(url: str, cache_path: Path, refresh: bool) -> Path:
    if cache_path.is_file() and not refresh:
        print(f"  using cached feed: {cache_path.name}")
        return cache_path
    print(f"  downloading {redact_url(url)[:90]}...")
    request = urllib.request.Request(url, headers={"User-Agent": USER_AGENT})
    try:
        with urllib.request.urlopen(request, timeout=DOWNLOAD_TIMEOUT) as response:
            data = response.read()
    except urllib.error.HTTPError as err:
        fail(f"failed to download {redact_url(url)} (HTTP {err.code})")
        raise AssertionError("unreachable")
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
        for url in urls:
            cache_path = feed_cache_path(url)
            sources.append((download_feed(url, cache_path, args.refresh), cache_path.name))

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
