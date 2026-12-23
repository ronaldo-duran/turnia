# SPDX-License-Identifier: AGPL-3.0-only
"""Writes docs/agent-graph.md from the compiled graph. With --check, fails if it is outdated."""

import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "agent"))

from app.graph.build import build_graph  # noqa: E402

TARGET = ROOT / "docs" / "agent-graph.md"


def main() -> int:
    diagram = build_graph().get_graph().draw_mermaid()
    text = (
        "# Grafo del agente\n\n"
        "Generado con `python scripts/draw_graph.py` desde `agent/`. No lo edites a mano.\n\n"
        f"```mermaid\n{diagram.strip()}\n```\n"
    )
    if "--check" in sys.argv:
        return 0 if TARGET.read_text(encoding="utf-8") == text else 1
    TARGET.write_text(text, encoding="utf-8")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
