# Asistente de Riesgo Académico

Aplicación web en **Laravel 13** con un modelo de clasificación (aprueba / reprueba) y un **agente de IA** que conversa con el estudiante, usa el modelo como herramienta, consulta el reglamento académico y responde citando la sección utilizada.

**Patrones agénticos:** Router y especialistas (un LLM decide la ruta) y Prompt chaining (en la ruta de riesgo, tres llamadas encadenadas). El uso de herramientas (predicción y búsqueda) es soporte de ambos.

## Requisito único

**Docker Desktop.** No hace falta instalar PHP, Composer ni PostgreSQL: todo corre en contenedores y todos los comandos se ejecutan con `docker compose exec app ...`.

## Puesta en marcha

```bash
# 1. Configuración (una sola vez)
cp .env.example .env          # en Windows PowerShell: Copy-Item .env.example .env
#    Edita .env: PREDICTION_API_TOKEN y los datos del LLM (ver "Configuración del LLM")

# 2. Levantar los contenedores (app en :8000 y PostgreSQL en :5433)
docker compose up -d --build
docker compose exec app php artisan key:generate

# 3. Base de datos, modelo y reglamento
docker compose exec app php artisan migrate:fresh --seed   # esquema + datos de demostración
docker compose exec app php artisan ml:train               # entrena y activa el modelo de riesgo
docker compose exec app php artisan docs:ingest            # carga el reglamento y las guías

# 4. Reiniciar para que tome el .env y abrir la aplicación
docker compose restart app
```

Abre <http://localhost:8000> e inicia sesión con un usuario de demostración (contraseña `password`):

| Usuario | Rol | Qué ve |
| --- | --- | --- |
| `estudiante@demo.test` | student | Su chat y sus propios registros |
| `tutor@demo.test` | tutor | Todos los registros del agente |
| `admin@demo.test` | admin | Todos los registros del agente |

## Configuración del LLM

El proveedor, el modelo y las claves viven solo en tu `.env` (no se versiona). Ejemplo con Groq:

```env
LLM_PROVIDER=groq
LLM_BASE_URL=https://api.groq.com/openai/v1
LLM_MODEL=openai/gpt-oss-120b
LLM_API_KEYS=clave1,clave2,clave3     # varias claves: si una agota su cuota, pasa a la siguiente
PREDICTION_API_TOKEN=un-token-cualquiera
AGENT_MAX_TOOL_CALLS=3
```

Después de cambiar el `.env`: `docker compose restart app`. Las pruebas automáticas no necesitan claves (simulan el LLM).

## Qué hay en la aplicación

| Ruta | Para qué sirve |
| --- | --- |
| `/chat` | Conversación con el agente. Bajo cada respuesta hay un enlace «ver registro». |
| `/runs` y `/runs/{id}` | Registro de cada ejecución: ruta elegida, estado, herramientas y cada paso con su entrada y salida. |
| `/predictions` | Formulario del modelo de predicción (el «proyecto raíz»). |
| `POST /api/v1/predict` | Servicio REST de predicción, protegido con `Authorization: Bearer $PREDICTION_API_TOKEN`. |

Ejemplos para probar en `/chat`:

- *«Estudio 2 horas, no tengo materias reprobadas, 4 faltas, saqué 12 y 13»*: ruta de riesgo con predicción real.
- *«¿Cuántas recuperaciones puedo dar en una materia?»*: consulta del reglamento.
- *«Saqué 8 en el primer parcial, ¿estoy en riesgo?»*: pide los datos que faltan.
- *«Recomiéndame una película»*: fuera de alcance.

## Pruebas

```bash
docker compose exec app php artisan test             # pruebas automáticas (base riesgo_academico_test)
docker compose exec app php artisan agent:test-cases # los 5 casos de la matriz, contra el LLM real
docker compose exec app php artisan agent:test-cases --only=TC-03 --export=docs/evidencias/matriz-pruebas.json
```

`agent:test-cases` usa tu clave real del LLM. Para el escenario TC-05 (falla del servicio) pon `PREDICTION_FORCE_FAIL=true` en `.env` y reinicia con `docker compose restart app`; con la variable en `false` el comando simula el servicio caído. Los resultados quedan en `docs/Matriz-de-pruebas.docx`.

## Documentación

| Documento | Contenido |
| --- | --- |
| [`docs/Informe-tecnico.docx`](docs/Informe-tecnico.docx) | Informe técnico: arquitectura, patrones y dónde actúa cada uno, resultados de pruebas, uso de IA. |
| [`docs/Matriz-de-pruebas.docx`](docs/Matriz-de-pruebas.docx) | Evidencia de los 5 escenarios, paso a paso. |
| [`docs/diagrama-flujo.md`](docs/diagrama-flujo.md) | Diagramas (Mermaid): arquitectura, flujo del agente, secuencia y datos. |
| [`docs/base-de-datos.md`](docs/base-de-datos.md) | Diseño de la base de datos. |
| [`docs/guion-defensa.md`](docs/guion-defensa.md) | Guion de defensa de 2 minutos. |
| [`CLAUDE.md`](CLAUDE.md) | Guía por fases y notas de decisiones para el equipo. |

## Comandos útiles

```bash
docker compose logs -f app                                   # registros del servidor
docker compose exec db psql -U riesgo -d riesgo_academico    # consola SQL
docker compose down                                          # apagar (los datos quedan en el volumen)
docker compose down -v && docker compose up -d               # empezar la base desde cero
```

## Solución de problemas

- **El agente responde que no puede conectarse al modelo de lenguaje:** revisa `LLM_*` en `.env` y reinicia (`docker compose restart app`). El detalle técnico está en `/runs`.
- **«No hay modelo activo» (503):** corre `ml:train`. Los modelos no se versionan; cada integrante entrena el suyo.
- **No encuentra el reglamento:** corre `docs:ingest` (después de `migrate:fresh --seed`).
- **Cambié el `.env` y no pasa nada:** el servidor lo lee al arrancar; reinicia con `docker compose restart app`.

## Stack

Laravel 13 · PHP 8.3 · PostgreSQL 16 (búsqueda de texto completo para el RAG, sin base vectorial) · rubix/ml (regresión logística) · Blade con CSS simple · cliente LLM propio sobre `Http` de Laravel (formato `/chat/completions`, compatible con OpenAI).

Basado en Laravel, con licencia MIT.
