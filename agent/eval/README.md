# Evaluación del agente

Mide si el agente hace lo correcto en conversaciones completas, contra el backend y PostgreSQL reales. Los resultados están en [report.md](report.md).

```bash
make eval
```

El comando recrea la base `turnia_eval` con los datos de demo, corre los escenarios con el proveedor de tu `.env` y actualiza el reporte. No toca la base de la demo.

## Comparar proveedores

Cambia `LLM_PROVIDER` y `LLM_MODEL`, y repite `make eval`. Cada proveedor deja un archivo en `results/`, con las conversaciones, y el reporte los pone lado a lado. Con un proveedor de pago, cada corrida hace unas 150 llamadas al modelo.

Para depurar un caso:

```bash
make eval ARGS="--verbose --only vet-share-authorized"
```

## Qué se comprueba

Cada escenario de `scenarios/*.yaml` tiene un cliente propio, los mensajes que escribe y lo que debe cumplirse:

| Clave | Comprueba |
|---|---|
| `intent` | Intención del turno. `a\|b` acepta cualquiera de las dos |
| `tools`, `tools_not` | Herramientas que debe o no debe usar, por turno o en toda la conversación |
| `reply_has`, `reply_not` | Expresiones regulares sobre la respuesta |
| `appointments`, `moved`, `contact`, `shares`, `handoffs` | Estado final, leído directamente de la base |
| `escalated` | Motivo del traspaso, o `false` si no debe ocurrir |

En todos los turnos se comprueba además que la respuesta no contenga ningún texto de las historias clínicas.

Un escenario se supera solo si cumple todo. Después de un traspaso la conversación termina, porque sigue una persona.

## Cómo leer los resultados

- `fake` no es un LLM: son reglas en español. Sirve como referencia y para detectar regresiones sin costo. Quien escribió las reglas también escribió los escenarios, así que su porcentaje no predice qué pasaría con clientes reales.
- La categoría de lenguaje coloquial muestra lo que las reglas no cubren.
- `gemma3:4b` es un modelo pequeño que corrió en CPU, con temperatura 0. Es un piso, no una recomendación. Sus primeras corridas revelaron errores del agente que ya se corrigieron, así que estos escenarios ya no son una prueba a ciegas para él.
- Un modelo puede dar resultados distintos en cada corrida. Para elegir uno, repite la evaluación varias veces y agrega conversaciones propias.
- Las reglas de seguridad y la confirmación no dependen del modelo. Por eso esas categorías deberían ser altas con cualquier proveedor.
