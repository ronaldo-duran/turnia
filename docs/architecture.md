# Arquitectura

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

## Componentes

| Carpeta | Responsabilidad |
|---|---|
| `backend/` | Dominio, reglas de negocio, API para el agente y panel del personal |
| `agent/` | Conversación, RAG, webhook de Chatwoot y evaluación |
| `infra/` | Docker Compose |

## Límites entre servicios

- El agente **no** se conecta a la base del backend. Tiene su propio rol y su propia base, con los checkpoints de conversación y el índice RAG.
- Toda regla de negocio vive en el backend. El agente propone y el backend valida.
- La API del agente no tiene ninguna ruta que devuelva contenido clínico.

## Recorrido de un mensaje

1. Meta entrega el mensaje a Chatwoot, y Chatwoot llama al webhook del agente con una firma HMAC.
2. El agente comprueba la firma, descarta repetidos, responde de inmediato y procesa en segundo plano, en orden por cliente.
3. El inbox determina el negocio. El agente carga de la API el contexto de ese negocio y de ese número.
4. Las reglas fijas revisan urgencias, preguntas clínicas e intentos de manipulación. Después, el modelo extrae intención y datos, y el código descarta lo que no existe o el cliente no mencionó.
5. Si hay que escribir, el grafo se detiene, muestra los datos y espera un «sí». El estado queda en PostgreSQL y sobrevive a un reinicio.
6. El backend valida otra vez y la base de datos impide solapamientos. Si el horario se ocupó, el agente ofrece otros.
7. Si hace falta una persona, el agente deja una nota privada con el resumen, asigna el equipo y no vuelve a escribir hasta que la conversación se resuelva.

## Dónde se guarda cada cosa

| Dato | Lugar |
|---|---|
| Clientes, citas, historia clínica, bitácora, autorizaciones | Base `turnia`, solo el backend |
| Estado de conversaciones y fragmentos de la base de conocimiento | Base `turnia_agent`, solo el agente |
| Mensajes completos de WhatsApp | Base propia de Chatwoot |

## Más documentación

- [Grafo del agente](agent-graph.md), generado desde el código
- [API del agente](api/openapi.json)
- [Conectar WhatsApp](whatsapp.md)
- [Registro de decisiones](decisions.md)
- [Evaluación](../agent/eval/README.md)
