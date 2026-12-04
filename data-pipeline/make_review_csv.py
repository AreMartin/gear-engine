#!/usr/bin/env python3
"""Gear Engine data pipeline: export an enriched-products control CSV.

Merges modules/gear-picker/configs/<category>_enriched.json with the product
snapshot data-pipeline/temp/<category>_products.json (for display names) and
writes data-pipeline/temp/<category>_review.csv with columns:
group_id, name, every enriched field (config spec order), needs_review.

Before exporting, the enriched file is validated/normalized with the
deterministic category rules in validate_enriched.py; any corrections are
written back to the enriched JSON so the file and the CSV always agree.

Semicolon-delimited with UTF-8 BOM so Excel (no-NO) opens it correctly.

Usage:
    python data-pipeline/make_review_csv.py --category knestotter

@package GearEngine
"""

from __future__ import annotations

import argparse
import csv
import json
import re
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

import prepare_feed
import validate_enriched

REPO_ROOT = Path(__file__).resolve().parent.parent
PIPELINE_DIR = REPO_ROOT / "data-pipeline"
TEMP_DIR = PIPELINE_DIR / "temp"


def fail(message: str) -> None:
    print(f"ERROR: {message}", file=sys.stderr)
    sys.exit(1)


def format_value(value: object) -> str:
    if value is None:
        return ""
    if isinstance(value, bool):
        return "true" if value else "false"
    if isinstance(value, list):
        return "|".join(str(v) for v in value)
    return str(value)


def main() -> None:
    parser = argparse.ArgumentParser(description="Export enriched products to a review CSV.")
    parser.add_argument("--category", required=True, help="Category slug, e.g. knestotter")
    args = parser.parse_args()

    category = args.category.strip().lower()
    if not re.fullmatch(r"[a-z0-9\-]+", category):
        fail(f"invalid category slug: {args.category}")

    config_slug, config = prepare_feed.resolve_config(category)
    enriched_path = prepare_feed.resolve_enriched_path(category, config_slug)
    if not enriched_path.is_file():
        fail(f"enriched file not found: {enriched_path}")
    try:
        enriched = json.loads(enriched_path.read_text(encoding="utf-8"))
    except json.JSONDecodeError as error:
        fail(f"{enriched_path.name} is not valid JSON: {error}")
        return
    if not isinstance(enriched, dict):
        fail(f"{enriched_path.name} must be an object keyed by group_id")

    corrections = validate_enriched.validate_enriched(enriched, category, config_slug)
    schema_errors = validate_enriched.validate_schema(enriched, config)
    if schema_errors:
        print(f"ERROR: {enriched_path.name} failed schema validation ({len(schema_errors)} error(s)):", file=sys.stderr)
        for error in schema_errors:
            print(f"  {error}", file=sys.stderr)
        sys.exit(1)

    if corrections:
        validate_enriched.save_enriched(category, enriched, path=enriched_path)
        print(f"validation: {len(corrections)} correction(s) in "
              f"{len({c['group_id'] for c in corrections})} product(s), written back:")
        for correction in corrections:
            print(validate_enriched.format_correction(correction))
    else:
        print("validation: OK, 0 corrections (schema valid)")

    names: dict[str, str] = {}
    snapshot_path = TEMP_DIR / f"{category}_products.json"
    if not snapshot_path.is_file() and config_slug != category:
        fallback_snapshot = TEMP_DIR / f"{config_slug}_products.json"
        if fallback_snapshot.is_file():
            snapshot_path = fallback_snapshot
    if snapshot_path.is_file():
        try:
            for product in json.loads(snapshot_path.read_text(encoding="utf-8")):
                names[str(product.get("group_id", ""))] = str(product.get("name", ""))
        except json.JSONDecodeError:
            print(f"warning: could not read snapshot {snapshot_path.name}; names left blank", file=sys.stderr)

    fields: list[str] = []
    for entry in enriched.values():
        if isinstance(entry, dict):
            for key in entry:
                if key != "needs_review" and key not in fields:
                    fields.append(key)
    spec_keys = [str(key) for key in (config.get("specs") or {})]
    ordered = [f for f in spec_keys if f in fields]
    ordered += [f for f in fields if f not in ordered]

    TEMP_DIR.mkdir(parents=True, exist_ok=True)
    out_path = TEMP_DIR / f"{category}_review.csv"
    with out_path.open("w", encoding="utf-8-sig", newline="") as handle:
        writer = csv.writer(handle, delimiter=";")
        writer.writerow(["group_id", "name", *ordered, "needs_review"])
        for group_id in sorted(enriched):
            entry = enriched[group_id]
            if not isinstance(entry, dict):
                continue
            writer.writerow(
                [
                    group_id,
                    names.get(group_id, ""),
                    *(format_value(entry.get(field)) for field in ordered),
                    format_value(bool(entry.get("needs_review", False))),
                ]
            )

    print(f"Wrote {len(enriched)} rows -> {out_path}")


if __name__ == "__main__":
    main()
