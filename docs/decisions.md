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

## ADR-008: Historia clínica append-only, garantizada en PostgreSQL

**Contexto.** En Colombia la historia clínica veterinaria es obligatoria, privada y está sometida a reserva (Ley 576 de 2000, art. 61).
**Decisión.** Un registro firmado no se edita ni se borra. Lo impiden el modelo y *triggers* que cubren `UPDATE`, `DELETE` y `TRUNCATE`. Las correcciones van en `clinical_record_addenda`. La bitácora de accesos también es de solo inserción.
**Consecuencias.** Ni un script con acceso a la base puede alterar una historia sin quitar antes el trigger. Un borrador sí se edita, pero solo por su autor.

## ADR-009: Un único punto de entrada al contenido clínico

**Decisión.** `ClinicalRecordService` y `ClinicalHistoryPdf` autorizan y escriben la bitácora antes de devolver contenido. Los controladores no consultan el modelo directamente.
**Consecuencias.** Recepción y personal no ven nada clínico, ni siquiera el listado. El propietario lee, pero no escribe ni firma.

## ADR-010: Envío a terceros con autorización literal y aprobación humana

**Decisión.** La autorización guarda el texto exacto del responsable, el destinatario y el alcance. Un trigger impide cambiarlos después. El flujo es `requested → approved_by_clinic → sent`, o `rejected`, y solo `owner` y `vet` lo procesan. El PDF incluye únicamente registros firmados dentro del alcance autorizado.
**Consecuencias.** El correo se envía de forma síncrona para no dejar el PDF en la cola de Redis.

## ADR-011: El solapamiento de citas lo impide la base de datos

**Contexto.** Dos clientes pueden pedir el mismo horario a la vez, uno por WhatsApp y otro desde el panel. Verificar y luego insertar deja una ventana de carrera.
**Decisión.** Una *exclusion constraint* de PostgreSQL sobre `(professional_id, tstzrange(starts_at, ends_at))`, con `btree_gist`, para toda cita no cancelada. Además, reservar toma un bloqueo de fila sobre el profesional.
**Por qué ambas.** La constraint garantiza que no haya solapamiento pase lo que pase. El bloqueo hace cumplir también el *buffer*, que no está en el rango porque no es parte de la cita que ve el cliente.
**Consecuencias.** `tstzrange` es semiabierto: dos citas consecutivas no chocan. Un test lanza varios procesos simultáneos y comprueba que solo uno gana.

## ADR-012: Reglas de disponibilidad

- El servicio debe terminar dentro del horario. El *buffer* puede pasar de la hora de cierre, porque solo protege la siguiente cita.
- La anticipación mínima y la política de cancelación obligan al cliente, no al personal.
- "Mañana" es antes de las 12:00 y "tarde" es desde las 12:00, en la zona del tenant.

## ADR-013: Token de servicio más `X-Tenant`

**Decisión.** El agente se autentica con un token de Sanctum que pertenece a una `ServiceAccount`, no a un usuario. Esa cuenta puede servir a todos los tenants o limitarse a uno. `X-Tenant` indica para quién es la llamada y el token decide si está permitido.
**Consecuencias.** El token del agente no abre el panel y no tiene rol. Se rota con `php artisan agent:token`.

## ADR-014: La API del agente exige `contact_id` y responde 404

**Contexto.** Los LLM pueden ser manipulados, así que la autorización no puede depender del prompt.
**Decisión.** Toda ruta sobre una mascota o una cita exige `contact_id` y el backend comprueba la propiedad. Si no coincide, responde 404, porque un 403 confirmaría que el registro existe. El agente toma `contact_id` del teléfono verificado, nunca del texto del usuario.
**Consecuencias.** Un test recorre todas las rutas `GET` de la API con una historia clínica marcada y falla si el contenido aparece en alguna respuesta. La única información derivada es la fecha de la última consulta.

## ADR-015: OpenAPI generado desde el código

**Decisión.** Scramble infiere el documento de los controladores. Es una dependencia de desarrollo y el resultado se versiona en `docs/api/openapi.json` (`make api-docs`).

## ADR-016: Panel propio con Blade, sin constructores de administración

**Decisión.** Componentes Blade (`x-layouts.panel`, `x-field`, `x-status`…), Bootstrap 5 y JavaScript sin framework. El login es un controlador de treinta líneas con límite de intentos, en lugar de Breeze.

**Por qué.** El panel tiene reglas poco comunes (contenido clínico oculto por rol, bitácora, calendario con disponibilidad) que un constructor obliga a rodear. Breeze Blade trae Tailwind y Alpine, y habría que quitarlos.

**Consecuencia.** No hay recuperación de contraseña por correo: el dueño la restablece desde Equipo.

## ADR-017: El calendario trabaja con la hora local del negocio

**Decisión.** El servidor envía y recibe horas sin zona (`2026-03-03T09:00:00`), ya convertidas a la zona del tenant. FullCalendar no convierte nada.

**Por qué.** Quien mira el calendario desde otra zona debe ver la hora de la sede. Mover una cita pasa por el mismo `BookingService` que usa el agente, así que respeta horarios, ausencias y solapamientos. Si el servidor la rechaza, la cita vuelve a su lugar.

## ADR-018: Datos de demostración sintéticos y reproducibles

**Decisión.** Los seeders usan una semilla fija por negocio y fechas relativas a hoy. Son idempotentes y se niegan a correr con `APP_ENV=production`, porque la contraseña de demostración es pública. Faker no trae la configuración regional `es_CO` y caería en nombres en inglés, así que un proveedor propio aporta nombres comunes en Colombia, combinados al azar.

**Consecuencia.** Cuatro números documentados tienen siempre la misma agenda: `+573995550001` y `+573995550002` en la veterinaria, `+573995550101` y `+573995550102` en el salón. Diagnósticos y fórmulas dicen de forma explícita que son datos de demostración.

## ADR-019: Grafo explícito en lugar de un agente ReAct

**Decisión.** El modelo solo interpreta: convierte cada mensaje en datos (`Understanding`) y redacta. Qué herramienta se llama, con qué datos y en qué orden lo decide el código. Las transiciones permitidas están en una tabla (`EDGES`).

**Por qué.** En un agente ReAct el modelo elige las herramientas, y un mensaje bien escrito puede convencerlo de saltarse un paso. Aquí `contact_id`, el teléfono y el tenant salen del estado, nunca del modelo. Además se puede probar sin LLM.

**Costo.** Agregar una capacidad exige escribir un nodo.

## ADR-020: Ninguna escritura sin confirmación

**Decisión.** Los nodos de tarea preparan `pending_action`. `confirm_action` pausa con `interrupt()` y `execute_action` es el único que escribe. También se confirma el registro de un cliente nuevo, porque guarda datos personales.

**Excepción.** El traspaso a una persona se registra sin preguntar: retrasarlo en una urgencia sería peor.

**Detalles.** El «sí» del cliente crea la cita y la confirma, así la clínica no tiene que volver a preguntar. Una confirmación abierta caduca a las seis horas: un «sí» del día siguiente no agenda nada.

## ADR-021: Reglas fijas antes del modelo

**Decisión.** Urgencias, preguntas clínicas, quejas, cobros y petición de un asesor se detectan primero con expresiones regulares, en cada mensaje, también mientras se espera una confirmación. El modelo puede sumar casos con el campo `safety`, pero no puede quitar ninguno.

**Por qué.** Son los casos en los que un error del modelo hace daño. Preferimos traspasos de más.

## ADR-022: Proveedor `fake` y respaldo determinista

**Decisión.** `Brain` tiene dos implementaciones: `ModelBrain` (Gemini, OpenAI, Anthropic u Ollama con `init_chat_model`) y `RuleBrain`, que usa reglas en español. La segunda sirve para las pruebas, para la demo sin claves y como respaldo si el proveedor falla.

**Límite.** `RuleBrain` entiende frases habituales, no lenguaje libre. No sustituye a un modelo en producción.

**Controles sobre el modelo.** Una respuesta con una cifra que no está en la evidencia se descarta. Un cambio de tono que altere cifras se descarta. Un servicio o profesional que no existe se ignora. Lo que las reglas leen literalmente en el mensaje (una fecha, «la primera», un «sí») prevalece sobre el modelo, y un día, una hora o un profesional que el cliente no mencionó se descarta.

## ADR-023: RAG pequeño y siempre al día

**Decisión.** Los documentos se parten por párrafos y se guardan en pgvector, dentro de la base del agente. Cada cinco minutos, al recibir una pregunta, el agente compara la firma de los documentos y reindexa si cambiaron. `make reindex` lo fuerza. Los precios y horarios vigentes se suman como evidencia desde la API.

**Por qué.** Con pocas decenas de fragmentos por negocio, una búsqueda exacta basta y no hace falta un índice aproximado ni una cola. La dimensión del vector queda libre porque depende del proveedor de embeddings.

**Límite.** Los embeddings `hash` comparan palabras, no significados. El umbral `RAG_MIN_SCORE` se debe ajustar con cada proveedor.

## ADR-024: Un solo proceso del agente

**Decisión.** Los mensajes de un mismo cliente se procesan en orden con un candado en memoria, así que el agente corre con un solo worker. Los checkpoints están en PostgreSQL y sobreviven a un reinicio.

**Si hace falta escalar.** Cambiar el candado por un `pg_advisory_lock` sobre el `thread_id`.

## ADR-025: Chat de prueba separado de los canales reales

**Decisión.** `POST /chat` y su página usan el mismo grafo que WhatsApp, pero solo aceptan números del rango ficticio `+57 399 555 xxxx`. Se activan con `CHAT_ENABLED` y el puerto se publica solo en `localhost`.

**Por qué.** El chat no tiene login. Con el rango limitado, ni siquiera un despliegue mal configurado permite leer la conversación de un cliente real.

**Traspaso.** Imita a Chatwoot: tras escalar, el agente calla hasta que se marca la conversación como resuelta.

## ADR-026: Chatwoot como servicio aparte y dueño del turno

**Versiones.** Chatwoot v4.21.0, imagen oficial sin modificar. La plantilla y la ventana de 24 horas se revisaron en la documentación de Meta en diciembre de 2026. La versión de Graph API la elige Chatwoot, no este proyecto.

**Decisión.** El estado de la conversación en Chatwoot dice quién responde: el agente solo habla mientras está en `pending`. No se guarda una copia de ese dato.

**Licencia.** No se copia código de Chatwoot. Se usa su API y sus webhooks, y corre en sus propios contenedores con su propia base y su propio Redis.

## ADR-027: Una cuenta de Chatwoot por negocio, un solo bot

**Decisión.** Cada negocio tiene su cuenta, así su personal no ve conversaciones de otros. El bot es global, con un token y un secreto que salen de `.env`. `channel_inboxes` relaciona el inbox con el negocio.

**Token de usuario.** El token del bot solo alcanza a las conversaciones. Buscar y crear contactos para los recordatorios necesita el token de un usuario.

## ADR-028: Webhook firmado, inmediato e idempotente

**Decisión.** Se valida la firma HMAC sobre el cuerpo sin procesar, con cinco minutos de tolerancia. El webhook responde al instante y trabaja en segundo plano, porque Chatwoot espera cinco segundos. Cada id de mensaje se registra una vez en PostgreSQL, sin texto ni teléfono.

**Si algo falla.** La conversación pasa a una persona. Un reinicio a mitad de un mensaje también: repetirlo podría agendar o responder dos veces.

**Envíos.** Un mensaje saliente solo se reintenta si seguro no llegó.

## ADR-029: Recordatorios reservados en el backend

**Decisión.** El backend entrega las citas próximas y las marca en la misma transacción, con `FOR UPDATE SKIP LOCKED`. Dos ejecuciones simultáneas no envían el mismo recordatorio. Si el envío falla, se libera.

**Por qué no hay programador.** El comando es suficiente para mostrar el flujo, y cada despliegue ya tiene su cron. Queda como siguiente paso.

## ADR-030: Evaluación con conversaciones completas y base de datos real

**Contexto.** Probar solo la clasificación de intenciones no dice si la cita quedó bien agendada.
**Decisión.** Cada escenario corre contra el backend y PostgreSQL reales, y el resultado se verifica en la base, no en lo que dice el agente. No se usa otro LLM como juez: todas las comprobaciones son exactas. La evaluación usa una base propia y se niega a escribir en una cuyo nombre no termine en `_eval`.
**Consecuencias.** Un fallo es reproducible y no depende de la opinión de un modelo. A cambio, el tono de las respuestas no se mide. El proveedor `fake` sirve de referencia, pero su resultado no representa a un LLM. La evaluación no corre en CI porque con un modelo real cuesta dinero y varía.

## ADR-031: Imágenes de terceros con licencia libre

**Contexto.** Redis cambió de licencia en la versión 7.4, y la imagen normal de Chatwoot incluye código `enterprise/` que exige una suscripción en producción.
**Decisión.** Se fijan `redis:7.2-alpine` (BSD) y la edición comunitaria de Chatwoot, `v4.21.0-ce` (MIT). `THIRD_PARTY_NOTICES.md` se genera desde los archivos de bloqueo, y CI falla si está desactualizado o aparece una licencia que no esté en la lista permitida.
**Consecuencias.** Cualquiera puede desplegar todo sin comprar licencias. Al actualizar Redis hay que revisar la licencia o pasar a Valkey.

## ADR-032: Análisis estático estricto

**Decisión.** Larastan nivel 8 y mypy en modo `strict`, sin archivo de errores aceptados. El nivel 9 obligaría a convertir cada valor validado de un formulario, con mucho ruido y poca ganancia.
