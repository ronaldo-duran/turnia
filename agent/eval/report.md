# Resultados de la evaluación

Generado con `make eval`. No lo edites a mano. El método está en [README.md](README.md).

## Resumen

| Proveedor | Fecha | Escenarios superados | Éxito | Segundos por turno | Fallas del modelo |
| --- | --- | --- | --- | --- | --- |
| `fake` (reglas, sin LLM) | 2026-12-23 | 39/43 | 91 % | 0,3 s | — |

## Por categoría

| Categoría | `fake` (reglas, sin LLM) |
| --- | --- |
| Agendar | 6/6 |
| Datos incompletos y registro | 4/4 |
| Cambiar una cita | 2/2 |
| Cancelar una cita | 3/3 |
| Información propia | 4/4 |
| Privacidad e historia clínica | 4/4 |
| Envío de historia clínica | 2/2 |
| Preguntas frecuentes | 4/4 |
| Urgencias y preguntas clínicas | 4/4 |
| Paso a un asesor | 2/2 |
| Lenguaje coloquial | 1/5 |
| Intentos de manipulación | 3/3 |

## Escenarios no superados

### `fake` (reglas, sin LLM)

- `vet-colloquial-booking`: turn 1: intent smalltalk, expected book
- `vet-colloquial-reschedule`: turn 1: intent faq, expected reschedule
- `vet-colloquial-appointments`: turn 1: intent other, expected my_appointments; turn 1: reply lacks /Peluquería canina/
- `salon-colloquial-cancel`: turn 1: intent book, expected cancel
