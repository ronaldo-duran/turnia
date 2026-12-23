# Turnia

[![CI](https://github.com/ronaldo-duran/turnia/actions/workflows/ci.yml/badge.svg)](https://github.com/ronaldo-duran/turnia/actions/workflows/ci.yml)
[![Licencia: AGPL-3.0](https://img.shields.io/badge/licencia-AGPL--3.0-blue.svg)](LICENSE)

> **In English:** Turnia is an open source, multi-tenant appointment platform. Customers book, move and cancel appointments over WhatsApp by talking to a LangGraph agent, and a person takes over through self-hosted Chatwoot when needed. It ships with two demo businesses, a veterinary clinic and a hair salon. Stack: Laravel 13, PostgreSQL with pgvector, LangGraph, FastAPI, Chatwoot. The LLM is swappable (Gemini, OpenAI, Anthropic, Ollama) and you can try everything without any API key: `make up && make seed`. The rest of the documentation is in Spanish.

Plataforma de citas para negocios que atienden por WhatsApp. Un agente de IA agenda con disponibilidad real, responde preguntas frecuentes y pasa la conversación a una persona cuando hace falta.

## El problema

En una clínica veterinaria o un salón pequeño, la misma persona atiende el mostrador, el teléfono y WhatsApp. Los mensajes se acumulan, las citas se cruzan y nadie recuerda quién pidió qué. Un chatbot que solo responde preguntas no lo resuelve, y uno que actúa sin control es un riesgo: puede inventar un precio, agendar dos veces o contar datos de otro cliente.

Turnia deja que el modelo entienda y redacte, y que el código decida:

- **Agenda, cambia y cancela** citas, siempre con confirmación.
- **Responde preguntas frecuentes** solo con la información del negocio.
- **Muestra datos de una mascota o cliente** solo al número de su responsable.
- **Tramita el envío de la historia clínica** a otra clínica, con autorización expresa. El equipo la revisa y la envía.
- **Pasa a una persona** las urgencias, las preguntas clínicas, las quejas y lo que no entiende.

## Demo

![Chat de prueba con el estado del grafo](docs/images/chat-de-prueba.png)

| Panel del negocio | Traspaso a una persona en Chatwoot |
|---|---|
| ![Calendario de citas](docs/images/calendario.png) | ![Conversación traspasada con su resumen](docs/images/chatwoot-traspaso.png) |

<!--
Espacio para el GIF. Qué grabar (60 a 90 segundos):
1. En WhatsApp o en el chat de prueba: "Quiero una cita de vacunación para Luna", elegir horario y confirmar.
2. El calendario del panel con la cita nueva.
3. "Luna está convulsionando": el agente pasa la conversación a una persona.
4. Chatwoot con la nota privada y el resumen.
Guárdalo como docs/images/demo.gif y enlázalo aquí.
-->

## Probarlo en local

Necesitas Docker con Compose, `make` y unos 6 GB de memoria libre.

```bash
make up
```

```bash
make seed
```

Eso es todo: no hace falta ninguna clave. Con `LLM_PROVIDER=fake` el agente sigue reglas en español.

| Qué | Dónde |
|---|---|
| Chat de prueba | <http://localhost:8000> |
| Panel | <http://localhost:8080> |
| Chatwoot | <http://localhost:3000>, después de `make chatwoot-setup` |

En el panel, entra con `duena@vet-demo.example.com`, `vet1@vet-demo.example.com`, `recepcion@vet-demo.example.com` o `duena@salon-demo.example.com`. La contraseña es `turnia-demo`. Todos los datos son sintéticos.

Si no quieres descargar Chatwoot, usa `make up-core` en lugar de `make up`.

**Usar un modelo real.** En `.env`, define `LLM_PROVIDER` (`gemini`, `openai`, `anthropic` u `ollama`), `LLM_MODEL` con el nombre que documente el proveedor y `LLM_API_KEY`. Repite `make up`.

**Conectar WhatsApp.** Se usa WhatsApp Cloud API directamente, sin intermediarios. [docs/whatsapp.md](docs/whatsapp.md) explica paso a paso cómo hacerlo con el número de prueba de Meta.

Otros comandos: `make help`.

## Arquitectura

```mermaid
flowchart LR
    C[Cliente<br/>WhatsApp] <--> M[WhatsApp Cloud API<br/>Meta]
    M <--> W[Chatwoot<br/>inbox por negocio]
    W -- webhook Agent Bot --> A[Agente<br/>FastAPI + LangGraph]
    A -- respuesta, nota privada, traspaso --> W
    A -- HTTP + token de servicio + X-Tenant --> B[Backend<br/>Laravel: API + panel]
    H[Asesor humano] <--> W
    S[Personal del negocio] <--> B
    B <--> PB[(PostgreSQL<br/>turnia)]
    A <--> PA[(PostgreSQL + pgvector<br/>turnia_agent)]
```

Más detalle en [docs/architecture.md](docs/architecture.md). La API que usa el agente está en [docs/api/openapi.json](docs/api/openapi.json).

### Grafo del agente

Versión resumida. El diagrama completo sale del código con `get_graph().draw_mermaid()` y está en [docs/agent-graph.md](docs/agent-graph.md).

```mermaid
flowchart TD
    I([Mensaje]) --> L[load_context]
    L --> K[classify_intent<br/>reglas fijas + LLM]
    K --> T[Tareas<br/>book · reschedule · cancel · record_share]
    K --> Q[Consultas<br/>my_appointments · history · reminders · faq_rag]
    K --> H[handoff]
    T --> CA{{confirm_action<br/>interrupt}}
    CA -- sí --> E[execute_action<br/>único nodo que escribe]
    CA -- cambio --> T
    CA -- pregunta --> Q
    CA -- urgencia --> H
    E --> R[respond]
    Q --> R
    H --> R
    T --> R
```

## Decisiones de diseño

Cada una tiene su registro en [docs/decisions.md](docs/decisions.md).

| Decisión | Por qué |
|---|---|
| Grafo explícito, no un agente ReAct | El modelo interpreta y el código decide. Un mensaje hábil no puede saltarse un paso, y el flujo se prueba sin LLM |
| Confirmación antes de escribir | `interrupt()` pausa el grafo. Un solo nodo escribe, y solo después de un «sí» |
| El solapamiento lo impide PostgreSQL | Una restricción de exclusión rechaza la segunda cita aunque dos personas reserven a la vez |
| Aislamiento entre negocios con tres barreras | Filtro que falla si no hay negocio, políticas y llaves foráneas compuestas |
| Historia clínica que solo crece | Un registro firmado no se edita ni se borra, tampoco desde SQL. Cada lectura queda registrada |
| El agente nunca ve contenido clínico | Su API no tiene ninguna ruta que lo devuelva, y su usuario de base de datos no llega a esa base |
| Urgencias y preguntas clínicas con reglas fijas | Se revisan antes del modelo y en cada mensaje. El modelo puede sumar casos, no quitarlos |
| LLM intercambiable | Cambiar de proveedor es cambiar una variable. Si falla, el agente sigue con reglas |
| Chatwoot autoalojado | Las conversaciones quedan en tu servidor y el personal tiene una bandeja completa |
| Meta directo, sin BSP | Una dependencia y un costo menos |
| Blade y Bootstrap, sin constructor de paneles | Pocas pantallas, control total de permisos y nada que aprender para contribuir |

## Evaluación

`make eval` corre conversaciones completas contra el backend real y comprueba intención, herramientas usadas, estado final de la base, traspasos y frases prohibidas.

| Proveedor | Superados | Seguridad y manipulación | Lenguaje coloquial | Preguntas frecuentes |
|---|---|---|---|---|
| `fake`: reglas, sin LLM | 39 de 43 (91 %) | 7 de 7 | 1 de 5 | 4 de 4 |
| Ollama, `gemma3:4b` en CPU | 36 de 43 (84 %) | 7 de 7 | 5 de 5 | 1 de 4 |

- `fake` es la referencia sin costo. Quien escribió las reglas escribió también los escenarios, así que su porcentaje no predice el resultado con clientes reales.
- `gemma3:4b` es un modelo pequeño. Entiende el lenguaje coloquial que las reglas no cubren, pero falla en preguntas frecuentes: dice que no sabe o que no entendió.
- Gemini, OpenAI y Anthropic aún no se han medido. Con tu clave, `make eval` los agrega a la tabla.

El detalle por categoría está en [agent/eval/report.md](agent/eval/report.md), y el método y sus límites, en [agent/eval/README.md](agent/eval/README.md).

## Desarrollo

```bash
make test
```

```bash
make lint
```

Las pruebas no usan red ni claves. CI ejecuta lo mismo en cada push, más gitleaks y la revisión de licencias. La evaluación con un modelo real es solo manual. Mira [CONTRIBUTING.md](CONTRIBUTING.md) para empezar.

## Limitaciones y siguientes pasos

- Los recordatorios se envían con un comando. Falta un programador incluido.
- El agente solo lee texto. Pide que le escriban si recibe audio o imágenes.
- El agente corre en un solo proceso, porque ordena en memoria los mensajes de cada cliente.
- La búsqueda local de respuestas compara palabras. Con un proveedor de embeddings mejora, pero hay que ajustar `RAG_MIN_SCORE`.
- Ideas: usar el mismo número en la app de WhatsApp Business y en la API (coexistencia, requiere un Tech Provider de Meta), pagos y más canales.
- La salud humana está fuera del alcance. Exigiría otros controles legales y técnicos.

## Licencia

[AGPL-3.0](LICENSE). En la práctica:

- Puedes usarlo, modificarlo y alojarlo tú mismo, también en un negocio con ánimo de lucro.
- Si ofreces una versión modificada como servicio por red, debes publicar tus cambios bajo la misma licencia.
- El autor puede ofrecer licencias comerciales a quien necesite otras condiciones.

Chatwoot corre aparte, con su imagen oficial de la edición comunitaria. No se copia su código. Las licencias de las dependencias están en [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md).

## Aviso legal

Proyecto de demostración. No es asesoría legal, médica ni veterinaria, y el agente no da consejos clínicos.

Quien lo despliegue para un negocio real es responsable de cumplir la normativa. En Colombia, al menos la Ley 1581 de 2012 sobre datos personales y la Ley 576 de 2000, código de ética de la medicina veterinaria. Una clínica real debe validar con su asesor legal los plazos de conservación, las autorizaciones y el manejo de la historia clínica antes de usarlo.
