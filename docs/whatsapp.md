# Conectar WhatsApp y Chatwoot

Revisado en diciembre de 2026 con Chatwoot v4.21.0 y la documentación vigente de [Chatwoot](https://www.chatwoot.com/hc/user-guide/articles/1756799850-how-to-setup-a-whats_app-channel-manual-flow) y [WhatsApp Cloud API](https://developers.facebook.com/documentation/business-messaging/whatsapp/get-started). Meta cambia su consola con frecuencia: si un nombre no coincide, manda su documentación.

## 1. Chatwoot, sin WhatsApp todavía

```bash
make up
```

```bash
make seed
```

```bash
make chatwoot-setup
```

`chatwoot-setup` crea en Chatwoot una cuenta por negocio, un equipo «recepción», un inbox «Simulador» y el bot del agente. Luego registra en el backend a qué negocio pertenece cada inbox. Se puede repetir sin riesgo.

Entra en `http://localhost:3000` con `CHATWOOT_ADMIN_EMAIL` y `CHATWOOT_ADMIN_PASSWORD` de tu `.env`. Para comprobar todo el recorrido sin WhatsApp:

```bash
make chatwoot-smoke
```

## 2. Publicar Chatwoot

Meta entrega los mensajes por HTTPS, así que Chatwoot necesita una URL pública. En local sirve un túnel hacia el puerto 3000. Pon esa URL en `CHATWOOT_URL` y ejecuta `make up`.

Publica solo Chatwoot y, si lo necesitas, el panel. El agente no tiene que ser accesible desde internet: Chatwoot lo llama por la red interna de Docker. Con `CHAT_ENABLED=false` se apaga el chat de prueba.

## 3. Meta for Developers

1. Crea una app en [developers.facebook.com](https://developers.facebook.com) y añade el producto WhatsApp.
2. En la configuración de la API, Meta te da un número de prueba. Agrega tu teléfono como destinatario autorizado.
3. Copia el *Phone number ID*, el *WhatsApp Business Account ID* y, en la configuración básica de la app, el *App secret*. Los dos primeros son números distintos.
4. El token temporal de la consola caduca pronto. Crea un usuario del sistema en Meta Business, asígnale la app y la cuenta de WhatsApp, y genera un token con `whatsapp_business_management` y `whatsapp_business_messaging`.

## 4. Inbox de WhatsApp en Chatwoot

1. Abre la cuenta del negocio (por ejemplo `vet-demo`) y crea un inbox de WhatsApp con el proveedor *WhatsApp Cloud*, en modo manual.
2. Pega el número, los identificadores, el token y el *App secret*.
3. Chatwoot intenta registrar el webhook en Meta. Si no puede, copia la URL y el token de verificación que muestra, pégalos en Meta y suscribe el campo `messages`.
4. Conecta el inbox nuevo con el agente:

```bash
make chatwoot-setup
```

Escribe al número de prueba. La conversación aparece en Chatwoot en estado «pendiente», que es el del agente.

## Quién responde

| Estado en Chatwoot | Responde |
|---|---|
| Pendiente | El agente |
| Abierta o pospuesta | Una persona |
| Resuelta | El siguiente mensaje del cliente la devuelve al agente |

Al traspasar, el agente avisa al cliente, deja una nota privada con el resumen, asigna el equipo y abre la conversación. También la traspasa si algo falla, para que nadie quede esperando.

## Recordatorios de citas

Fuera de las 24 horas siguientes al último mensaje del cliente, WhatsApp solo acepta plantillas aprobadas. Crea esta en el administrador de WhatsApp:

| Campo | Valor |
|---|---|
| Nombre | `appointment_reminder` |
| Categoría | Utilidad |
| Idioma | Español (Colombia), `es_CO` |
| Cuerpo | `Hola, {{1}}. Te esperamos el {{2}} para {{3}} en {{4}}. Si necesitas cambiarla o cancelarla, responde a este mensaje.` |
| Ejemplos | `Ana`, `lunes 4 de mayo, 9:00 a. m.`, `Vacunación de Toby`, `Clínica Demo` |

Cuando Meta la apruebe, sincroniza las plantillas del inbox en Chatwoot y prueba:

```bash
make reminders TENANTS=vet-demo HOURS=24
```

Cada cita se recuerda una sola vez. No hay un programador incluido: llama a ese comando con cron cada hora. Si el negocio tiene varios inboxes, se usa el último que se vinculó. Envía recordatorios solo a quien los aceptó.

## Problemas frecuentes

- **El agente no responde.** Comprueba que la conversación esté «pendiente» y que el inbox tenga el bot «Turnia». `docker compose logs agent` muestra si llegó el webhook.
- **401 en el webhook.** El secreto de `.env` cambió. Repite `make chatwoot-setup`. También ocurre si los relojes difieren en más de cinco minutos.
- **«El inbox no está vinculado».** Falta repetir `make chatwoot-setup`, o añadir el slug del negocio a `CHATWOOT_TENANTS`.
