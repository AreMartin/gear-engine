#!/usr/bin/env python3
"""Gear Engine data pipeline: validate and normalize enriched product data.

Deterministic per-category consistency rules applied to
modules/gear-picker/configs/<category>_enriched.json. Runs standalone
(after enrichment) and is invoked automatically by make_review_csv.py
before the CSV export.

Rule semantics:
- "when"/"when_any": condition on exact field values (strings compared
  case-insensitively). A rule fires only on entries that actually have
  the referenced fields.
- "set": force these fields to the given values when the rule fires
  (missing config fields are added).
- "minimums": raise a numeric field to the minimum only when the field
  already exists. Fields outside the picker config schema (e.g.
  support_level) are never invented.

Usage:
    python data-pipeline/validate_enriched.py --category knestotter          # fix + write back
    python data-pipeline/validate_enriched.py --category knestotter --check  # report only, exit 1 on violations

@package GearEngine
"""

from __future__ import annotations

import argparse
import json
import re
import sys
from pathlib import Path

REPO_ROOT = Path(__file__).resolve().parent.parent
CONFIGS_DIR = REPO_ROOT / "modules" / "gear-picker" / "configs"

# Deterministic consistency rules, keyed by category slug.
CATEGORY_RULES: dict[str, list[dict]] = {
    "knestotter": [
        {
            # A hinged knee brace by definition has lateral support.
            "name": "hinged_implies_side_support",
            "when": {"hinged": True},
            "set": {"side_support": True},
            "minimums": {"support_level": 3},
        },
        {
            # A pure patella strap has no hinges and no lateral stays.
            "name": "patellastropp_no_rigid_support",
            "when_any": [
                {"construction": "patellastropp"},
                {"konstruksjon": "patellastropp"},
            ],
            "set": {"hinged": False, "side_support": False},
        },
    ],
}


def _values_equal(entry_value: object, rule_value: object) -> bool:
    if isinstance(rule_value, str) and isinstance(entry_value, str):
        return entry_value.strip().lower() == rule_value.strip().lower()
    return entry_value == rule_value


def _rule_fires(entry: dict, rule: dict) -> bool:
    conditions = rule.get("when_any")
    if conditions:
        return any(_rule_fires(entry, {"when": cond}) for cond in conditions)
    for field, expected in (rule.get("when") or {}).items():
        if field not in entry or not _values_equal(entry[field], expected):
            return False
    return bool(rule.get("when"))


def validate_entry(entry: dict, rules: list[dict], group_id: str) -> list[dict]:
    """Apply rules to one enriched entry in place; return corrections."""
    corrections: list[dict] = []
    for rule in rules:
        if not isinstance(entry, dict) or not _rule_fires(entry, rule):
            continue
        for field, value in (rule.get("set") or {}).items():
            if entry.get(field) != value:
                corrections.append(
                    {
                        "group_id": group_id,
                        "field": field,
                        "old": entry.get(field),
                        "new": value,
                        "rule": rule["name"],
                    }
                )
                entry[field] = value
        for field, minimum in (rule.get("minimums") or {}).items():
            current = entry.get(field)
            if isinstance(current, bool) or not isinstance(current, (int, float)):
                continue  # field absent or non-numeric: never invent it
            if current < minimum:
                corrections.append(
                    {
                        "group_id": group_id,
                        "field": field,
                        "old": current,
                        "new": minimum,
                        "rule": rule["name"],
                    }
                )
                entry[field] = minimum
    return corrections


def validate_enriched(enriched: dict, category: str) -> list[dict]:
    """Normalize every entry in place; return the list of corrections."""
    rules = CATEGORY_RULES.get(category, [])
    corrections: list[dict] = []
    for group_id, entry in enriched.items():
        corrections.extend(validate_entry(entry, rules, str(group_id)))
    return corrections


def enriched_path(category: str) -> Path:
    return CONFIGS_DIR / f"{category}_enriched.json"


def load_enriched(category: str) -> dict:
    path = enriched_path(category)
    if not path.is_file():
        raise FileNotFoundError(f"enriched file not found: {path}")
    data = json.loads(path.read_text(encoding="utf-8"))
    if not isinstance(data, dict):
        raise ValueError(f"{path.name} must be a JSON object keyed by group_id")
    return data


def save_enriched(category: str, enriched: dict) -> None:
    path = enriched_path(category)
    path.write_text(
        json.dumps(enriched, ensure_ascii=False, indent="\t") + "\n",
        encoding="utf-8",
    )
    json.loads(path.read_text(encoding="utf-8"))  # verify 100% valid JSON


def format_correction(correction: dict) -> str:
    return (
        f"  {correction['group_id']}: {correction['field']} "
        f"{json.dumps(correction['old'])} -> {json.dumps(correction['new'])} "
        f"[{correction['rule']}]"
    )


def main() -> None:
    parser = argparse.ArgumentParser(description="Validate/normalize an enriched products file.")
    parser.add_argument("--category", required=True, help="Category slug, e.g. knestotter")
    parser.add_argument("--check", action="store_true", help="Report only; exit 1 when corrections are needed")
    args = parser.parse_args()

    category = args.category.strip().lower()
    if not re.fullmatch(r"[a-z0-9\-]+", category):
        print(f"ERROR: invalid category slug: {args.category}", file=sys.stderr)
        sys.exit(2)
    if category not in CATEGORY_RULES:
        print(f"note: no rules defined for category '{category}'; nothing to do")
        return

    try:
        enriched = load_enriched(category)
    except (FileNotFoundError, ValueError, json.JSONDecodeError) as error:
        print(f"ERROR: {error}", file=sys.stderr)
        sys.exit(2)

    corrections = validate_enriched(enriched, category)

    if not corrections:
        print(f"{category}_enriched.json: OK ({len(enriched)} entries, 0 corrections)")
        return

    print(f"{category}_enriched.json: {len(corrections)} correction(s) in "
          f"{len({c['group_id'] for c in corrections})} product(s):")
    for correction in corrections:
        print(format_correction(correction))

    if args.check:
        sys.exit(1)

    save_enriched(category, enriched)
    print("Enriched file updated and re-validated as valid JSON.")


if __name__ == "__main__":
    main()
