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

## ADR-003: Una instancia de PostgreSQL, dos bases con roles separados

**Contexto.** El agente necesita guardar checkpoints y embeddings, y nunca debe poder leer historias clínicas.
**Decisión.** `turnia` (backend) y `turnia_agent` (agente, con pgvector) son bases distintas con dueños distintos, y se revoca `CONNECT` a `PUBLIC`.
**Consecuencias.** Aunque el agente quede comprometido, sus credenciales de base de datos no llegan a los datos clínicos. A cambio, no hay joins entre ambos mundos: todo pasa por la API.
