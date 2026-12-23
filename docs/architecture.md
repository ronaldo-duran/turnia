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
