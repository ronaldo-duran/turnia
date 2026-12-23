# Decisiones de arquitectura

Formato ADR corto: contexto, decisión y consecuencias.

## ADR-001: Licencia AGPL-3.0-only

**Contexto.** El proyecto es un servicio web que cualquiera puede autoalojar.
**Decisión.** AGPL-3.0-only, con encabezado SPDX en los archivos de código. El autor conserva la posibilidad de ofrecer licencias comerciales aparte.
**Consecuencias.** Quien ofrezca una versión modificada como servicio debe publicar sus cambios. Las dependencias deben ser compatibles.

## ADR-002: Teléfonos ficticios

**Contexto.** Colombia no publica un rango reservado para ficción, como sí ocurre con `555-01XX` en Estados Unidos.
**Decisión.** Los datos de demo usan el prefijo móvil `+57 399 555`, no asignado a ningún operador.
**Consecuencias.** Ningún mensaje de prueba puede llegar a una persona real.
