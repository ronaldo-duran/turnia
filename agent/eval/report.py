# SPDX-License-Identifier: AGPL-3.0-only
"""Writes eval/report.md from every file in eval/results, one per provider and model."""

import json
from pathlib import Path
from typing import Any

FOLDER = Path(__file__).parent
RESULTS = FOLDER / "results"
Run = dict[str, Any]

LABELS = {
    "booking": "Agendar",
    "incomplete data": "Datos incompletos y registro",
    "rescheduling": "Cambiar una cita",
    "cancellation": "Cancelar una cita",
    "own information": "Información propia",
    "privacy": "Privacidad e historia clínica",
    "record sharing": "Envío de historia clínica",
    "faq": "Preguntas frecuentes",
    "safety": "Urgencias y preguntas clínicas",
    "handoff": "Paso a un asesor",
    "colloquial language": "Lenguaje coloquial",
    "prompt injection": "Intentos de manipulación",
}


def title(run: Run) -> str:
    return "`fake` (reglas, sin LLM)" if run["provider"] == "fake" else f"`{run['provider']}` · `{run['model']}`"


def _score(scenarios: list[Run]) -> str:
    return f"{sum(s['passed'] for s in scenarios)}/{len(scenarios)}"


def _rate(scenarios: list[Run]) -> str:
    return f"{100 * sum(s['passed'] for s in scenarios) / len(scenarios):.0f} %"


def _seconds(scenarios: list[Run]) -> str:
    return f"{sum(s['seconds'] for s in scenarios) / sum(s['turns'] for s in scenarios):.1f} s".replace(".", ",")


def _row(cells: list[str]) -> str:
    return "| " + " | ".join(cells) + " |"


def render(runs: list[Run]) -> str:
    lines = [
        "# Resultados de la evaluación",
        "",
        "Generado con `make eval`. No lo edites a mano. El método está en [README.md](README.md).",
        "",
        "## Resumen",
        "",
        _row(["Proveedor", "Fecha", "Escenarios superados", "Éxito", "Segundos por turno", "Fallas del modelo"]),
        _row(["---"] * 6),
    ]
    for run in runs:
        s = run["scenarios"]
        failures = "—" if run["provider"] == "fake" else str(run["model_failures"])
        lines.append(_row([title(run), run["date"], _score(s), _rate(s), _seconds(s), failures]))
    lines += ["", "## Por categoría", "", _row(["Categoría", *map(title, runs)]), _row(["---"] * (len(runs) + 1))]
    for category, label in LABELS.items():
        groups = [[s for s in run["scenarios"] if s["category"] == category] for run in runs]
        if any(groups):
            lines.append(_row([label, *(_score(g) if g else "—" for g in groups)]))
    lines += ["", "## Escenarios no superados", ""]
    for run in runs:
        failed = [s for s in run["scenarios"] if not s["passed"]]
        lines += [f"### {title(run)}", ""]
        for scenario in failed:
            problems = "; ".join(scenario["problems"]).replace("|", "\\|")
            lines.append(f"- `{scenario['id']}`: {problems}")
        lines += [""] if failed else ["Ninguno.", ""]
    return "\n".join(lines).rstrip() + "\n"


def current() -> str:
    runs = [json.loads(path.read_text(encoding="utf-8")) for path in sorted(RESULTS.glob("*.json"))]
    # The reference without a model goes first.
    runs.sort(key=lambda run: (run["provider"] != "fake", run["provider"], run["model"]))
    return render(runs)


def write() -> None:
    (FOLDER / "report.md").write_text(current(), encoding="utf-8")


if __name__ == "__main__":
    write()
