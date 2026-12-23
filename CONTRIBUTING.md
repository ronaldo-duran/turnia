# Cómo contribuir

Gracias por tu interés. Al contribuir aceptas que tu aporte se publique bajo [AGPL-3.0-only](LICENSE) y seguir el [código de conducta](CODE_OF_CONDUCT.md).

## Levantar el entorno

Necesitas Docker con Compose v2, `make` y Git.

```bash
make up
```

La primera vez crea `.env` a partir de `.env.example`, con secretos locales aleatorios.

## Tests

```bash
make test
```

```bash
make lint
```

Las pruebas no necesitan red ni claves. Si cambias dependencias, ejecuta `make notices`. Si cambias el grafo, los prompts o las reglas, ejecuta `make eval`.

## Convenciones

- **Idioma:** código, tablas, variables y commits en inglés; documentación de usuario en español.
- **Commits:** [Conventional Commits](https://www.conventionalcommits.org/): `feat:`, `fix:`, `test:`, `docs:`, `chore:`.
- **Ramas:** `feat/descripcion-corta`, `fix/descripcion-corta`. El desarrollo inicial usa ramas apiladas `stack/NN-tema`.
- **Licencia:** cada archivo de código nuevo empieza con `SPDX-License-Identifier: AGPL-3.0-only`.
- **Decisiones:** si cambias la arquitectura, agrega una entrada en `docs/decisions.md`.

## Secretos y datos

- Instala el hook de gitleaks: `pip install pre-commit && pre-commit install`.
- No subas `.env` ni credenciales.
- Todos los datos de demo deben ser sintéticos. Para teléfonos usa el prefijo `+57 399 555`, que no está asignado, y para correos `example.com`.

## Pull requests

Usa la plantilla, mantén el diff enfocado y asegúrate de que los tests pasen.
