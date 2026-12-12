#!/usr/bin/env python3
"""Verify the pinned Master and exact source groups in the adoption inventory."""
import hashlib
import json
from pathlib import Path
import subprocess
import sys


def git_blob(path):
    data = path.read_bytes()
    header = f"blob {len(data)}".encode() + b"\0"
    return hashlib.sha1(header + data).hexdigest()


master = Path(sys.argv[1])
root = Path(__file__).resolve().parents[1]
inventory = json.loads((root / "docs/tps-adoption/core-inventory.json").read_text())
master_commit = subprocess.check_output(
    ["git", "-C", str(master), "rev-parse", "HEAD"], text=True
).strip()
if master_commit != inventory["master"]:
    raise SystemExit(f"Master inatteso: {master_commit}")

counts = {"identical": 0, "different": 0, "missing": 0}
for row in inventory["files"]:
    path = row["path"]
    if git_blob(master / path) != row["master"]:
        raise SystemExit(f"Impronta del Master inattesa: {path}")
    target = root / path
    status = "missing" if not target.is_file() else (
        "identical" if git_blob(target) == row["master"] else "different"
    )
    counts[status] += 1
    if status != "identical":
        if any(path == group or path.startswith(group + "/") for group in inventory["exact_paths"]):
            raise SystemExit(f"Sorgente adottata non identica: {path}")
        print(status, path)

print(json.dumps(counts))
