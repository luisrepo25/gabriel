# CLAUDE.md: Asistente de Riesgo Académico (Parcial Final, Agente IA)

Este archivo guía a Claude (u otro agente de código) para implementar el proyecto fase por fase.
Responde y comenta en **español**. Código, nombres de clases, tablas y columnas en **inglés**.

## 1. Qué es el proyecto

Una aplicación web en Laravel con dos partes:

1. **Proyecto raíz (equivale al "primer parcial")**: un modelo de clasificación que predice si un estudiante **aprueba o reprueba** a partir de 5 variables, expuesto como servicio REST y con un formulario web.
2. **Agente IA (parcial final)**: un chat dentro de la misma app. Un LLM decide la ruta, usa el servicio de predicción como herramienta, consulta el reglamento académico y responde con una recomendación verificable que cita la sección usada.

Patrones agénticos obligatorios (mínimo dos, ya elegidos):

- **Router y especialistas**: un LLM clasifica la intención y deriva a `risk_assessment`, `regulation_query`, `ask_info` u `out_of_scope`.
- **Prompt chaining**: en la ruta de riesgo, llamada 1 extrae variables → herramienta de predicción → llamada 2 formula la consulta al reglamento con el resultado → búsqueda de fragmentos → llamada 3 redacta la respuesta citando la sección.
- **Tool use** aparece como soporte (predicción y búsqueda), pero no se cuenta como uno de los dos patrones.

## 2. Stack y reglas técnicas

- **Docker** (Docker Compose v2): todo el entorno corre en contenedores, ver §6.
- **Laravel 13** (PHP **8.3** en el contenedor), **PostgreSQL 16** (`DB_CONNECTION=pgsql`), vistas **Blade** con CSS simple (sin Livewire, Inertia, React ni Vue). "Laravel puro" significa no agregar frameworks de frontend ni microservicios en otro lenguaje.
- **ML en PHP**: `rubix/ml` (v3.x) con `LogisticRegression` (o `ClassificationTree` si se prefiere interpretabilidad). El modelo serializado se guarda en `storage/app/models/`.
- **LLM**: llamadas hechas a mano con el cliente `Http` de Laravel dentro de `App\Services\Llm\LlmClient`. Proveedor y modelo vienen de `.env` (`LLM_PROVIDER`, `LLM_MODEL`, `LLM_API_KEY`, `LLM_BASE_URL`). No se usa el SDK `laravel/ai` para que el flujo del agente quede explícito y se pueda explicar en la defensa.
- **RAG**: búsqueda de texto completo de PostgreSQL (`search_vector @@ websearch_to_tsquery('spanish', ...)`, orden por `ts_rank`) sobre `document_chunks`. Sin base vectorial.
- **Pruebas**: PHPUnit (o Pest) con `Http::fake()` para simular el LLM y el servicio de predicción.
- El diseño de base de datos está en `docs/base-de-datos.md` y el esquema exacto en `database/sql/schema-postgres.sql`. Respétalos; si un cambio es necesario, actualiza ambos en el mismo commit.

### Reglas que nunca se rompen

- El agente **siempre** usa el resultado **real** del servicio de predicción en la ruta de riesgo. Nunca inventa la predicción.
- Toda llamada al LLM y a herramientas se registra en `agent_steps` (sin guardar claves de API).
- Tope de llamadas a herramientas por ejecución: `AGENT_MAX_TOOL_CALLS` (default 3). Al superarlo, `agent_runs.status = limit_reached` y respuesta clara al usuario.
- Las variables de entrada se validan antes de llamar al modelo: `study_time` 1 a 4, `failures` 0 a 4, `absences` 0 a 93, `grade_1` y `grade_2` 0 a 20.
- Las salidas del LLM que alimentan código (intención, variables) se piden en **JSON** y se validan con el `Validator` de Laravel. Si el JSON no es válido, se reintenta una vez y luego se registra el error.
- Nada de secretos en el repositorio. `.env.example` lleva todas las variables sin valores reales.

## 3. Estructura de carpetas esperada

```
app/
  Console/Commands/        TrainModel.php, IngestDocuments.php, RunTestCases.php
  Http/Controllers/        PredictionController.php, Api/PredictionApiController.php,
                           ChatController.php, AgentRunController.php
  Http/Requests/           PredictRequest.php, ChatMessageRequest.php
  Models/                  (uno por tabla de docs/base-de-datos.md)
  Services/
    Ml/                    RiskModelTrainer.php, RiskPredictor.php
    Llm/                   LlmClient.php, Prompts.php
    Agent/
      AgentOrchestrator.php     punto de entrada: recibe el mensaje y devuelve la respuesta
      IntentRouter.php          patrón Router
      Specialists/
        RiskAssessmentFlow.php  patrón Prompt chaining + herramientas
        RegulationQueryFlow.php
        OutOfScopeFlow.php
      Tools/
        PredictRiskTool.php     llama a POST /api/v1/predict por HTTP
        SearchDocsTool.php
      AgentLogger.php           escribe agent_runs y agent_steps
      AgentLimits.php
resources/views/            layouts/, predictions/, chat/, runs/
storage/app/docs/           reglamento y guías en Markdown
database/data/student-mat.csv   dataset UCI Student Performance
docker/entrypoint.sh        arranque del contenedor app
Dockerfile, docker-compose.yml, .dockerignore
database/sql/schema-postgres.sql   esquema de referencia (no se ejecuta en producción; las migraciones mandan)
docs/                       base-de-datos.md, informe.md, diagrama-flujo.md
```

## 4. Flujo del agente

```
Mensaje del usuario
  → validar (longitud 1 a 1000, no vacío)
  → IntentRouter (LLM, JSON: {intent, confidence, reason})
      ├─ out_of_scope       → respuesta fija explicando el alcance
      ├─ regulation_query   → LLM formula consulta → SearchDocsTool → LLM redacta y cita sección
      └─ risk_assessment
           → LLM extrae variables (JSON) + fusiona con conversations.pending_slots
           → ¿faltan variables? sí → ruta ask_info: guarda pending_slots, status awaiting_info, pide los datos
           → PredictRiskTool (HTTP al servicio)  ── falla → ruta service_error, mensaje claro, registro
           → LLM formula consulta al reglamento usando etiqueta y probabilidad
           → SearchDocsTool
           → LLM redacta recomendación: resultado del modelo + 2 o 3 acciones + sección citada
```

## 5. Fases de implementación

Trabaja **una fase a la vez**. Al terminar cada fase: corre las pruebas, actualiza el README si corresponde y haz un commit con el formato `fase N: descripción`. No avances de fase sin que Luis lo confirme.

### Fase 0: Arranque con Docker
Todo se corre dentro de Docker para que Luis y su colaborador tengan el mismo PHP, extensiones, Composer y PostgreSQL. No se instala PHP ni Postgres en la máquina.
- [ ] Copiar al repo `Dockerfile`, `docker-compose.yml`, `.dockerignore`, `docker/entrypoint.sh` y `database/sql/schema-postgres.sql`.
- [ ] `docker compose up -d --build` (la primera vez el contenedor `app` queda esperando porque aún no hay Laravel).
- [ ] Instalar Laravel 13 dentro del contenedor, sin pisar los archivos de Docker:
      `docker compose exec app bash -c "composer create-project laravel/laravel:^13.0 /tmp/laravel && cp -rn /tmp/laravel/. ."`
- [ ] En `.env` y `.env.example`: `DB_CONNECTION=pgsql`, `DB_HOST=db`, `DB_PORT=5432`, `DB_DATABASE=riesgo_academico`, `DB_USERNAME=riesgo`, `DB_PASSWORD=riesgo`, más las variables del punto 2.
- [ ] `docker compose restart app` y abrir http://localhost:8000.
- [ ] Commitear `composer.lock`: es lo que fija la versión exacta de Laravel y de cada paquete para todo el equipo.
- [ ] Layout Blade base y autenticación simple (login, logout, registro) con controladores propios.
- [ ] Commit `fase 0: proyecto base dockerizado`.

### Fase 1: Base de datos
- [ ] Migraciones que reproduzcan exactamente `database/sql/schema-postgres.sql` (orden de `docs/base-de-datos.md` §4). Lo que Blueprint no cubre va con `DB::statement`: la columna generada `search_vector`, el índice GIN, el índice único parcial de `ml_models` y el `CHECK` de `predictions`.
- [ ] Ajustar las migraciones por defecto de Laravel (users, sessions, password_reset_tokens) para que coincidan con el script; dejar `cache` y `jobs` como vienen.
- [ ] Comprobar: `php artisan migrate:fresh --seed` debe dejar el mismo esquema que el script (comparar con `pg_dump --schema-only`).
- [ ] Modelos Eloquent con `$fillable`, `$casts` (JSON → array, enums → enums de PHP en `app/Enums`) y relaciones.
- [ ] Seeders y factories de §5 (el CSV de UCI usa `;` como separador).
- [ ] `php artisan migrate:fresh --seed` funciona sin errores.

### Fase 2: Proyecto raíz (modelo y servicio de predicción)
- [ ] `php artisan ml:train`: entrena con `split = train`, evalúa con `split = test`, guarda modelo y métricas en `ml_models`, marca la versión activa.
- [ ] `RiskPredictor`: carga el modelo activo y devuelve `{label, probability, model_version}`.
- [ ] `POST /api/v1/predict` con `PredictRequest`, protegido con un token simple (`PREDICTION_API_TOKEN`). Registra en `predictions`.
- [ ] Formulario web `/predictions` (la "app del primer parcial") que usa el mismo servicio.
- [ ] Variable `PREDICTION_FORCE_FAIL=true` que hace responder 503 al endpoint (para el caso de prueba de fallo).
- [ ] Pruebas de la API (válido, inválido, falla forzada).
- [ ] Commit y **tag `base-v1.0`**: esta es la "versión del proyecto base" que pide el enunciado.

### Fase 3: Infraestructura del agente
- [ ] `LlmClient::json(string $system, string $user, array $schemaHint)` y `LlmClient::text(...)`, con timeout, un reintento y conteo de tokens.
- [ ] `AgentLogger`: abre `agent_runs`, agrega `agent_steps` con `pattern`, `type`, `name`, `input`, `output`, `duration_ms`, y cierra la ejecución.
- [ ] `AgentLimits`: cuenta llamadas a herramientas y lanza `ToolLimitExceeded`.
- [ ] Prompts centralizados en `Prompts.php`, en español, con ejemplos de salida JSON.

### Fase 4: Patrón Router y especialistas
- [ ] `IntentRouter` con las 4 intenciones; si `confidence < 0.6`, pide aclaración (`ask_info`).
- [ ] `OutOfScopeFlow` y el despacho en `AgentOrchestrator`.
- [ ] Pruebas con `Http::fake()` para cada intención.

### Fase 5: Patrón Prompt chaining (ruta de riesgo y ruta documental)
- [ ] `IngestDocuments` (`php artisan docs:ingest`) y al menos un reglamento de ejemplo en `storage/app/docs/` con secciones `##` (asistencia, recuperación, tutorías, hábitos de estudio).
- [ ] `PredictRiskTool` llama al endpoint por HTTP (no a la clase directamente), para que el servicio sea una herramienta real y su falla sea visible.
- [ ] `RiskAssessmentFlow` completo, incluido `pending_slots` para solicitudes incompletas.
- [ ] `RegulationQueryFlow`.
- [ ] Manejo de error del servicio → ruta `service_error` con mensaje claro.

### Fase 6: Interfaz web
- [ ] `/chat`: lista de conversaciones y chat (formulario POST simple, sin JavaScript obligatorio).
- [ ] `/runs` y `/runs/{id}`: tabla con ruta, estado y herramientas, y detalle paso a paso de `agent_steps`. Esta vista se usa en la defensa.
- [ ] Mostrar en cada respuesta del agente un enlace "ver registro".

### Fase 7: Pruebas y evidencias
- [ ] `php artisan agent:test-cases`: ejecuta los 5 casos de `test_cases`, guarda resultado observado, `agent_run_id` y `passed`.
- [ ] Los cinco escenarios: (1) válido con modelo, (2) consulta de reglamento (otra ruta), (3) incompleto, (4) fuera de alcance, (5) fallo del servicio (`PREDICTION_FORCE_FAIL=true`).
- [ ] Exportar la matriz a `docs/matriz-pruebas.md`.

### Fase 8: Entrega
- [ ] README: requisito único Docker Desktop; pasos `docker compose up -d --build`, `migrate:fresh --seed`, `ml:train`, `docs:ingest`; cómo correr pruebas y casos (todo con `docker compose exec app`).
- [ ] `docs/diagrama-flujo.md` (Mermaid) y `docs/informe.md`: justificación de patrones, dónde actúa cada uno, matriz de pruebas, declaración de uso de asistentes de IA.
- [ ] Guion de defensa de 2 minutos: 1 caso de riesgo en vivo + vista de registro + 1 frase por patrón.

## 6. Entorno Docker y comandos

| Servicio | Imagen | Puerto en el host | Notas |
| --- | --- | --- | --- |
| `app` | PHP 8.3 CLI + pdo_pgsql, intl, zip, bcmath + Composer 2 | 8000 | código montado en `/var/www/html`, corre como el UID del host |
| `db` | postgres:16-alpine | 5433 | usuario/clave/base: `riesgo` / `riesgo` / `riesgo_academico`; datos en el volumen `pgdata` |

- El script `database/sql/schema-postgres.sql` es solo referencia: ya no se monta en el contenedor `db` (desde la fase 1 mandan las migraciones). Con la base vacía, `migrate:fresh --seed` crea todo. Nota: en Laravel 13 `migrate:fresh` solo borra tablas si ya existe la tabla `migrations`, por eso el script no debe cargarse automáticamente.
- Para empezar la base desde cero: `docker compose down -v && docker compose up -d`.
- Las variables `DB_*` del `docker-compose.yml` tienen prioridad sobre las del `.env`.
- Ejecuta **todos** los comandos de PHP, Composer y Artisan dentro del contenedor, nunca en el host.

```bash
docker compose up -d --build                     # levantar (primera vez o tras cambiar el Dockerfile)
docker compose exec app php artisan migrate:fresh --seed
docker compose exec app php artisan ml:train
docker compose exec app php artisan docs:ingest
docker compose exec app php artisan test
docker compose exec app php artisan agent:test-cases
docker compose exec app composer require rubix/ml
docker compose exec db psql -U riesgo -d riesgo_academico   # consola SQL
docker compose logs -f app
docker compose down                              # apagar (los datos quedan en el volumen)
```

## 7. Cómo trabajar conmigo (Claude)

- Antes de escribir código de una fase, resume en 3 a 5 líneas qué vas a crear.
- Cambios pequeños y verificables; no reescribas archivos que no son de la fase.
- Si algo del enunciado o de este archivo es ambiguo, pregunta en vez de suponer.
- Historial de autoría: commits pequeños y descriptivos; no reescribir historia.
