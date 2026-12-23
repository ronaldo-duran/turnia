# SPDX-License-Identifier: AGPL-3.0-only
"""Writes THIRD_PARTY_NOTICES.md from the lock files and fails on a license that AGPL-3.0 does not accept.

Run it with the environment of the agent, because Python packages only declare their license once installed:
    cd agent && uv run python ../infra/scripts/third_party_notices.py [--check]
"""

import json
import re
import sys
import tomllib
from importlib.metadata import PackageNotFoundError, metadata
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
TARGET = ROOT / "THIRD_PARTY_NOTICES.md"
COMPATIBLE = {
    "MIT", "MIT-0", "ISC", "0BSD", "BSD-2-Clause", "BSD-3-Clause", "Apache-2.0", "MPL-2.0", "PSF-2.0", "Zlib",
    "LGPL-2.1", "LGPL-2.1-only", "LGPL-2.1-or-later", "LGPL-3.0-only", "LGPL-3.0-or-later", "CNRI-Python",
}  # fmt: skip
# Long names used by packages that do not declare an SPDX expression.
ALIASES = {
    "MIT License": "MIT",
    "Apache Software License": "Apache-2.0",
    "BSD License": "BSD-3-Clause",
    "Mozilla Public License 2.0 (MPL 2.0)": "MPL-2.0",
    "Python Software Foundation License": "PSF-2.0",
    "ISC License (ISCL)": "ISC",
}
Package = tuple[str, str, str]


def composer() -> tuple[list[Package], list[Package]]:
    lock = json.loads((ROOT / "backend/composer.lock").read_text(encoding="utf-8"))

    def read(key: str) -> list[Package]:
        # Several licenses in a Composer package are alternatives.
        return [(p["name"], p["version"], " OR ".join(p.get("license") or ["?"])) for p in lock[key]]

    return read("packages"), read("packages-dev")


def npm() -> list[Package]:
    lock = json.loads((ROOT / "backend/package-lock.json").read_text(encoding="utf-8"))
    found = {}
    for path, package in lock["packages"].items():
        if path:
            name = path.rpartition("node_modules/")[2]
            found[name] = (name, package["version"], package.get("license", "?"))
    return list(found.values())


def _python_license(name: str) -> str:
    try:
        data = metadata(name)
    except PackageNotFoundError:
        return ""
    if expression := data.get("License-Expression"):
        return str(expression)
    classifiers = [c.split(" :: ")[-1] for c in data.get_all("Classifier") or [] if c.startswith("License ::")]
    names = [ALIASES.get(c, c) for c in classifiers if c != "OSI Approved"]
    declared = str(data.get("License") or "?").splitlines()[0]
    return " OR ".join(names) or ALIASES.get(declared, declared)


def python() -> tuple[list[Package], list[Package], list[str]]:
    packages = tomllib.loads((ROOT / "agent/uv.lock").read_text(encoding="utf-8"))["package"]
    by_name = {p["name"]: p for p in packages}
    root = by_name["turnia-agent"]

    def closure(names: list[str]) -> set[str]:
        seen: set[str] = set()
        pending = list(names)
        while pending:
            name = pending.pop()
            if name not in seen:
                seen.add(name)
                package = by_name[name]
                extras = [d for group in package.get("optional-dependencies", {}).values() for d in group]
                pending += [d["name"] for d in [*package.get("dependencies", []), *extras]]
        return seen

    runtime = closure([d["name"] for d in root["dependencies"]])
    dev = closure([d["name"] for d in root["dev-dependencies"]["dev"]]) - runtime
    missing: list[str] = []

    def read(names: set[str]) -> list[Package]:
        found = []
        for name in names:
            if license_ := _python_license(name):
                found.append((name, by_name[name]["version"], license_))
            else:
                missing.append(name)
        return found

    return read(runtime), read(dev), missing


def is_compatible(expression: str) -> bool:
    """One acceptable alternative is enough; every part of an AND must be acceptable."""
    return any(
        all(part.strip(" ()") in COMPATIBLE for part in re.split(r"\s+AND\s+", option))
        for option in re.split(r"\s+OR\s+(?![^(]*\))", expression)
    ) or all(name in COMPATIBLE for name in re.findall(r"[\w.+-]+", re.sub(r"\b(?:AND|OR)\b", " ", expression)))


def table(packages: list[Package]) -> str:
    rows = [f"| {name} | {version} | {license_} |" for name, version, license_ in sorted(packages)]
    return "\n".join(["| Paquete | Versión | Licencia |", "|---|---|---|", *rows])


HEADER = """# Avisos de terceros

Generado con `make notices`. No lo edites a mano.

Turnia se distribuye bajo AGPL-3.0-only. Usa los componentes de esta lista, cada uno bajo su propia licencia. Todas son compatibles con AGPL-3.0: el script falla si aparece una que no lo sea. Donde un paquete ofrece varias licencias separadas por `OR`, Turnia usa la compatible.

El texto completo de cada licencia viene dentro de su paquete. El repositorio no incluye copias de estos paquetes, salvo los archivos de `backend/config/` y `backend/public/index.php`, que parten del esqueleto de Laravel (MIT, © Taylor Otwell).

## Componentes principales

- **Laravel**, **Bootstrap**, **Bootstrap Icons**, **FullCalendar** (solo complementos estándar, MIT) y **Chart.js**: panel y API.
- **LangGraph**, **LangChain** y **FastAPI**: agente.
- **dompdf** (LGPL-2.1): PDF de historia clínica, usado como biblioteca sin modificar.
- **psycopg** (LGPL-3.0): conexión del agente con PostgreSQL, usado como biblioteca sin modificar.

## Servicios que corren aparte

No se copia ni se modifica su código. Se usan sus imágenes oficiales y se habla con ellos por red.

| Servicio | Imagen | Licencia |
|---|---|---|
| Chatwoot, edición comunitaria | `chatwoot/chatwoot:*-ce` | MIT. Las etiquetas sin `-ce` incluyen además la carpeta `enterprise/`, con otra licencia |
| PostgreSQL con pgvector | `pgvector/pgvector` | PostgreSQL License |
| Redis | `redis:7.2-alpine` | BSD-3-Clause. Desde la 7.4 cambió a una licencia que no es de código abierto, por eso se fija la 7.2 |
| PHP con nginx | `serversideup/php` | GPL-3.0 (imagen), PHP License, BSD-2-Clause (nginx) |
"""


def main() -> int:
    composer_runtime, composer_dev = composer()
    python_runtime, python_dev, missing = python()
    sections = {
        "Backend (Composer)": composer_runtime,
        "Panel (npm)": npm(),
        "Agente (Python)": python_runtime,
        "Desarrollo del backend (Composer)": composer_dev,
        "Desarrollo del agente (Python)": python_dev,
    }
    bad = [f"{n} {v}: {name}" for packages in sections.values() for n, v, name in packages if not is_compatible(name)]
    if bad:
        print("Licenses to review:", *bad, sep="\n  ")
        return 1
    if missing:
        print("Not installed here (other platforms):", ", ".join(sorted(missing)))
    text = HEADER + "".join(f"\n## {title}\n\n{table(packages)}\n" for title, packages in sections.items())
    if "--check" in sys.argv:
        if not TARGET.exists() or TARGET.read_text(encoding="utf-8") != text:
            print("THIRD_PARTY_NOTICES.md is outdated: run `make notices`")
            return 1
        return 0
    TARGET.write_text(text, encoding="utf-8")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
