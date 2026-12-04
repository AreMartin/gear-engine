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

sys.path.insert(0, str(Path(__file__).resolve().parent))

import prepare_feed

REPO_ROOT = Path(__file__).resolve().parent.parent
CONFIGS_DIR = REPO_ROOT / "modules" / "gear-picker" / "configs"
GROUP_ID_RE = re.compile(r"^[a-z0-9]+(?:-[a-z0-9]+)*$")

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
    "ankelstotte": [
        {
            # A rigid/semi-rigid ankle shell orthosis by definition restricts inversion.
            "name": "shell_implies_inversion",
            "when": {"shell": True},
            "set": {"inversion": True},
        },
    ],
    "ergometersykkel": [
        {
            # Recumbent/sit-down bikes have open low entry and are never spinning bikes.
            "name": "recumbent_implies_low_step_not_spinning",
            "when": {"recumbent": True},
            "set": {"low_step": True, "spinning": False},
        },
        {
            # Spinning bikes use forward/upright geometry, never a recumbent frame.
            "name": "spinning_not_recumbent",
            "when": {"spinning": True},
            "set": {"recumbent": False},
        },
    ],
    "treadmill": [
        {
            # Dedicated rehab treadmills always include a cushioned/shock-absorbing deck.
            "name": "rehab_implies_cushion",
            "when": {"rehab": True},
            "set": {"cushion": True},
        },
        {
            # Flat / manual-incline treadmills have no motorized incline percentage.
            "name": "no_motor_incline_clears_incline",
            "when": {"motor_incline": False},
            "set": {"incline": None},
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


def validate_enriched(enriched: dict, category: str, config_slug: str | None = None) -> list[dict]:
    """Normalize every entry in place; return the list of corrections."""
    rules: list[dict] = []
    for key in (config_slug, category, f"{config_slug}r" if config_slug else None):
        if key and key in CATEGORY_RULES:
            rules = CATEGORY_RULES[key]
            break
    corrections: list[dict] = []
    for group_id, entry in enriched.items():
        corrections.extend(validate_entry(entry, rules, str(group_id)))
    return corrections


def validate_schema(enriched: dict, config: dict) -> list[str]:
    """Validate enriched entries against the picker config's specs schema."""
    specs = config.get("specs") or {}
    allowed_keys = set(specs.keys()) | {"needs_review"}
    errors: list[str] = []

    for group_id, entry in enriched.items():
        if not isinstance(group_id, str) or not GROUP_ID_RE.fullmatch(group_id):
            errors.append(f"{group_id!r}: invalid group_id format (expected lowercase slug)")
            continue
        if not isinstance(entry, dict):
            errors.append(f"{group_id}: entry must be a JSON object")
            continue

        unknown = sorted(set(entry.keys()) - allowed_keys)
        if unknown:
            errors.append(f"{group_id}: unknown field(s) {', '.join(unknown)}")

        missing = sorted(set(specs.keys()) - set(entry.keys()))
        if missing:
            errors.append(f"{group_id}: missing config spec field(s) {', '.join(missing)}")

        if "needs_review" in entry and not isinstance(entry["needs_review"], bool):
            errors.append(f"{group_id}: 'needs_review' must be a boolean")

        for spec_key, spec_def in specs.items():
            if spec_key not in entry:
                continue
            val = entry[spec_key]
            spec_type = (spec_def or {}).get("type", "number") if isinstance(spec_def, dict) else "number"
            if val is None:
                if spec_key == "incline" and entry.get("motor_incline") is False:
                    continue  # N/A: flat or manual-incline treadmill has no motorized incline %.
                if entry.get("needs_review") is not True:
                    errors.append(f"{group_id}: '{spec_key}' is null but needs_review is not true")
            elif spec_type == "flag":
                if not isinstance(val, bool):
                    errors.append(f"{group_id}: '{spec_key}' must be bool or null (got {type(val).__name__})")
            else:
                if isinstance(val, bool) or not isinstance(val, (int, float)):
                    errors.append(f"{group_id}: '{spec_key}' must be number or null (got {type(val).__name__})")
                elif isinstance(spec_def, dict):
                    if "min" in spec_def and val < spec_def["min"]:
                        errors.append(f"{group_id}: '{spec_key}'={val} is below config min {spec_def['min']}")
                    if "max" in spec_def and val > spec_def["max"]:
                        errors.append(f"{group_id}: '{spec_key}'={val} exceeds config max {spec_def['max']}")

    return errors


def enriched_path(category: str) -> Path:
    config_slug, _ = prepare_feed.resolve_config(category)
    return prepare_feed.resolve_enriched_path(category, config_slug)


def load_enriched(category: str, path: Path | None = None) -> dict:
    path = path or enriched_path(category)
    if not path.is_file():
        raise FileNotFoundError(f"enriched file not found: {path}")
    data = json.loads(path.read_text(encoding="utf-8"))
    if not isinstance(data, dict):
        raise ValueError(f"{path.name} must be a JSON object keyed by group_id")
    return data


def save_enriched(category: str, enriched: dict, path: Path | None = None) -> None:
    path = path or enriched_path(category)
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

    config_slug, config = prepare_feed.resolve_config(category)
    target_path = prepare_feed.resolve_enriched_path(category, config_slug)

    try:
        enriched = load_enriched(category, path=target_path)
    except (FileNotFoundError, ValueError, json.JSONDecodeError) as error:
        print(f"ERROR: {error}", file=sys.stderr)
        sys.exit(2)

    corrections = validate_enriched(enriched, category, config_slug)
    schema_errors = validate_schema(enriched, config)

    if schema_errors:
        print(f"ERROR: {target_path.name} failed schema validation ({len(schema_errors)} error(s)):", file=sys.stderr)
        for error in schema_errors:
            print(f"  {error}", file=sys.stderr)
        sys.exit(1)

    if not corrections:
        print(f"{target_path.name}: OK ({len(enriched)} entries, 0 corrections, schema valid)")
        return

    print(f"{target_path.name}: {len(corrections)} correction(s) in "
          f"{len({c['group_id'] for c in corrections})} product(s):")
    for correction in corrections:
        print(format_correction(correction))

    if args.check:
        sys.exit(1)

    save_enriched(category, enriched, path=target_path)
    print("Enriched file updated and re-validated as valid JSON.")


if __name__ == "__main__":
    main()
