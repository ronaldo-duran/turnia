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

## ADR-004: Multi-tenant en una sola base, con tres barreras

**Contexto.** Un error de aislamiento expondría datos personales de otro negocio.
**Decisión.** Todas las tablas llevan `tenant_id` y hay tres barreras independientes:

1. *Global scope* en Eloquent. Si no hay tenant resuelto, la consulta **falla** en lugar de devolver todo.
2. Policies que verifican rol y tenant.
3. Llaves foráneas compuestas `(id, tenant_id)`: PostgreSQL rechaza una mascota de un tenant asociada a un contacto de otro.

**Consecuencias.** Más verboso en las migraciones, a cambio de que un descuido en el código no baste para mezclar datos. Un test recorre todas las tablas con `tenant_id` y exige que tengan un modelo con scope.

## ADR-005: El superadmin no ve datos de los negocios

**Contexto.** El superadmin administra la plataforma, y las historias clínicas están sometidas a reserva.
**Decisión.** El superadmin crea y configura tenants, pero no pertenece a ninguno y no puede entrar a su panel.
**Consecuencias.** El soporte a un negocio requiere que el propietario cree un usuario temporal.

## ADR-006: Fechas en UTC con zona del tenant en los bordes

**Decisión.** Las columnas son `timestamptz`, la sesión de PostgreSQL usa UTC y los modelos guardan el desfase explícito. La conversión a la zona del tenant ocurre solo al calcular horarios y al mostrar.

## ADR-007: Dependencias mínimas en la imagen de PHP

**Decisión.** El backend usa `serversideup/php:8.4-fpm-nginx`, que ya trae Nginx, PHP-FPM, `pdo_pgsql` y `redis`, corre sin root y ejecuta las migraciones al iniciar.
