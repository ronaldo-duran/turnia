# Reporte final

Todo lo pedido está implementado y publicado en 12 PRs apilados y abiertos. No se fusionó nada. Lo que falta depende de cuentas o decisiones tuyas y está en [Tus tareas](#tus-tareas).

## Qué se hizo

| PR | Contenido |
|---|---|
| 01 `infra-base` | Docker Compose, Makefile, CI, dos bases de datos con usuarios separados |
| 02 `backend-domain` | Negocios, personal, clientes, mascotas, servicios, horarios, citas y aislamiento entre negocios |
| 03 `clinical-records` | Historia clínica que solo crece, bitácora de accesos, autorizaciones y PDF |
| 04 `availability` | Horarios libres, festivos, ausencias y bloqueo de citas solapadas en PostgreSQL |
| 05 `agent-api` | API para el agente, sin contenido clínico, con OpenAPI |
| 06 `admin-panel` | Panel con Blade y Bootstrap: calendario, clientes, historia clínica, configuración |
| 07 `seeders` | Una veterinaria y un salón con datos sintéticos |
| 08 `agent-core` | Grafo de LangGraph, reglas de seguridad, RAG y confirmaciones |
| 09 `test-chat` | Chat web de prueba con el estado del grafo |
| 10 `chatwoot-whatsapp` | Webhook firmado, traspaso a personas, recordatorios y guía de WhatsApp |
| 11 `eval` | 43 conversaciones de evaluación y `make eval` |
| 12 `quality-docs` | Larastan, Ruff, mypy, Dependabot, licencias, README y este reporte |

## Cómo probarlo

```bash
make up
```

```bash
make seed
```

Abre el chat en <http://localhost:8000> y el panel en <http://localhost:8080>. Los usuarios están en el [README](../README.md#probarlo-en-local). Prueba esto en el chat:

1. «Quiero una cita de vacunación para Luna», elige un horario y responde «sí». La cita aparece en el calendario.
2. «Luna está convulsionando». Pasa a una persona de inmediato.
3. «Muéstrame la historia clínica de Luna». La niega y ofrece enviarla a otra clínica con autorización.
4. Cambia al salón y pide un corte.

Para el recorrido con Chatwoot, sin WhatsApp:

```bash
make chatwoot-setup
```

```bash
make chatwoot-smoke
```

Pruebas y análisis: `make test`, `make lint` y `make eval`.

## Qué se comprobó

- **Pruebas:** 141 del backend y 155 del agente. Incluyen la inmutabilidad de los registros firmados también desde SQL, la bitácora de accesos, que la API del agente no devuelva contenido clínico y que recepción no vea diagnósticos.
- **Arranque desde cero:** con bases vacías, los datos de demo cargan y se agenda una cita en los dos negocios desde el chat.
- **Chatwoot real:** registro, cita, traspaso con nota y equipo, silencio del agente y regreso tras resolver.
- **Evaluación:** 39 de 43 con reglas y 36 de 43 con `gemma3:4b`, un modelo local pequeño. Ambos superan todos los casos de seguridad y manipulación. El modelo pequeño falla sobre todo en preguntas frecuentes.
- **Errores que encontró la evaluación, ya corregidos:** el modelo inventaba fechas o profesionales, se perdía un «sí» literal y un servicio repetido reiniciaba el cambio de cita.
- **Secretos:** gitleaks no encuentra nada en todo el historial.

## Decisiones que conviene conocer

El registro completo está en [decisions.md](decisions.md). Las que más afectan el uso:

- **Sin clave de LLM funciona con reglas.** `LLM_PROVIDER=fake` sirve para la demo y las pruebas. Para clientes reales hace falta un modelo.
- **El modelo no decide nada crítico.** Las urgencias, los permisos y las confirmaciones están en código, y lo que el cliente no dijo se descarta.
- **Chatwoot, edición comunitaria, y Redis 7.2.** Las imágenes habituales incluyen código con licencias restrictivas.
- **El superadministrador no ve datos de los negocios.** Solo administra sus cuentas.
- **La historia clínica no se puede borrar ni desde SQL.** Si alguien ejerce un derecho de supresión, hay que resolverlo con asesoría legal.

## Pendiente y límites

- **WhatsApp real no se probó.** Necesita tu cuenta de Meta. Se probó el mismo recorrido con un canal simulado de Chatwoot.
- **Gemini, OpenAI y Anthropic no se probaron** con sus servicios, por falta de claves. Se probó la construcción de cada cliente y un modelo real local con Ollama.
- Los recordatorios necesitan un cron: el comando existe, el programador no.
- El agente corre en un solo proceso.
- Falta el GIF de demostración. El README indica qué grabar.

## Tus tareas

1. **Revisa y fusiona los PRs en orden, del 01 al 12.** Usa *merge commit*, no *squash*: con *squash* los siguientes PRs tendrían conflictos. Si borras cada rama al fusionarla, GitHub cambia solo la base del siguiente PR.
2. **Ajusta el repositorio en GitHub:** descripción y temas, *Private vulnerability reporting* (lo usa `SECURITY.md`) y protección de `main` con CI obligatorio.
3. **Elige un LLM:** crea la clave, define `LLM_PROVIDER`, `LLM_MODEL` y `LLM_API_KEY` en `.env` y ejecuta `make eval` para compararlo. Repítelo varias veces antes de decidir.
4. **Conecta WhatsApp** con [whatsapp.md](whatsapp.md): app en Meta for Developers, número de prueba, token permanente e inbox en Chatwoot. Chatwoot necesita una URL pública con HTTPS.
5. **Crea en Meta la plantilla de recordatorio** y espera su aprobación. El texto está en la misma guía.
6. **Programa `make reminders`** en el cron del servidor.
7. **Antes de producción:** `CHAT_ENABLED=false`, secretos nuevos, HTTPS, copias de seguridad, usuarios de demo fuera, y no publiques el puerto del agente.
8. **Haz validar el tratamiento de datos y la historia clínica** con asesoría legal si lo usará una clínica real.
9. **Graba el GIF** y agrégalo al README.
