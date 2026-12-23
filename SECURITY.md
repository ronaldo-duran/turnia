# Política de seguridad

## Cómo reportar una vulnerabilidad

**No abras un issue público.** Usa el reporte privado de GitHub:

1. Ve a la pestaña **Security** del repositorio.
2. Elige **Report a vulnerability** (*Private vulnerability reporting*).
3. Describe el problema, los pasos para reproducirlo y el impacto.

Nunca incluyas datos personales reales ni historias clínicas en el reporte: usa los datos sintéticos de los seeders.

## Qué esperar

Es un proyecto personal sin acuerdo de nivel de servicio. El objetivo es responder en una semana y publicar la corrección antes de divulgar los detalles.

## Versiones con soporte

Solo la rama `main`.

## Temas de especial interés

- Fugas de datos entre tenants o entre contactos de un mismo tenant.
- Acceso a contenido de historia clínica sin el rol debido, o sin dejar registro en la bitácora.
- Alteración de historias clínicas firmadas.
- Prompt injection que logre ejecutar acciones o revelar datos ajenos.
- Falsificación de webhooks.
