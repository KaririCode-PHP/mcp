#!/usr/bin/env python3
"""Check draft traceability and JSON-RPC fixture structure, without an MCP runtime."""
import csv
import json
from pathlib import Path
import re

ROOT = Path(__file__).resolve().parent.parent


def unique_object(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise ValueError(f"Duplicate JSON key: {key}")
        result[key] = value
    return result


def reject_constant(value):
    raise ValueError(f"Invalid JSON constant: {value}")


def main():
    with (ROOT / "tests/traceability.csv").open(encoding="utf-8") as file:
        rows = list(csv.DictReader(file))
    specification = (ROOT / "docs/specifications/KC-AI-007.md").read_text(encoding="utf-8")
    requirements = set(re.findall(r"KC-AI-007-R\d+", specification))
    assert len(rows) == len({row["test"] for row in rows})
    assert {row["requirement"] for row in rows} == requirements
    assert all(row["status"] == "NOT_RUN" for row in rows)
    fixtures = json.loads(
        (ROOT / "tests/fixtures/modern-requests.json").read_text(encoding="utf-8"),
        object_pairs_hook=unique_object, parse_constant=reject_constant,
    )
    assert len({fixture["request"]["id"] for fixture in fixtures}) == len(fixtures)
    for fixture in fixtures:
        assert fixture["test"] in {row["test"] for row in rows}
        assert fixture["status"] == "NOT_RUN"
        request = fixture["request"]
        assert request["jsonrpc"] == "2.0"
        assert request["method"] in {"server/discover", "tools/call", "tools/list"}
        metadata = request["params"]["_meta"]
        assert isinstance(metadata["io.modelcontextprotocol/protocolVersion"], str)
        assert isinstance(metadata["io.modelcontextprotocol/clientCapabilities"], dict)
    print(f"PASS: {len(rows)} requirement mappings and {len(fixtures)} fixture structures. Runtime NOT_RUN.")


if __name__ == "__main__":
    main()
