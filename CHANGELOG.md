# Changelog

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/). El proyecto usa [versionado semántico](https://semver.org/lang/es/).

## [Unreleased]

### Added

- Estructura base del repositorio, licencia AGPL-3.0 y archivos de comunidad.
- Entorno local con Docker Compose y CI.
- Backend multi-tenant en Laravel: negocios, personal, clientes, mascotas, servicios, horarios y citas.
- Disponibilidad con festivos, ausencias, anticipación mínima y protección contra citas solapadas en PostgreSQL.
- Historia clínica veterinaria que solo crece, con bitácora de accesos, autorizaciones de envío y PDF.
- API para el agente, con documentación OpenAPI.
- Panel de administración con calendario, y datos de demostración de una veterinaria y un salón.
- Agente con LangGraph: citas, consultas, preguntas frecuentes con RAG, reglas de seguridad y paso a una persona.
- Chat de prueba con el estado del grafo.
- Integración con WhatsApp mediante Chatwoot autoalojado, y recordatorios con plantilla.
- Evaluación con 43 conversaciones y reporte por categoría.
- Análisis estático, Dependabot, revisión de licencias y avisos de terceros.
