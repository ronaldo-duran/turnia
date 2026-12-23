# Avisos de terceros

Generado con `make notices`. No lo edites a mano.

Turnia se distribuye bajo AGPL-3.0-only. Usa los componentes de esta lista, cada uno bajo su propia licencia. Todas son compatibles con AGPL-3.0: el script falla si aparece una que no lo sea. Donde un paquete ofrece varias licencias separadas por `OR`, Turnia usa la compatible.

El texto completo de cada licencia viene dentro de su paquete. El repositorio no incluye copias de estos paquetes, salvo los archivos de `backend/config/` y `backend/public/index.php`, que parten del esqueleto de Laravel (MIT, © Taylor Otwell).

## Componentes principales

- **Laravel**, **Bootstrap**, **Bootstrap Icons**, **FullCalendar** (solo complementos estándar, MIT) y **Chart.js**: panel y API.
- **LangGraph**, **LangChain** y **FastAPI**: agente.
- **dompdf** (LGPL-2.1): PDF de historia clínica, usado como biblioteca sin modificar.
- **psycopg** (LGPL-3.0): conexión del agente con PostgreSQL, usado como biblioteca sin modificar.

## Servicios que corren aparte

No se copia ni se modifica su código. Se usan sus imágenes oficiales y se habla con ellos por red.

| Servicio | Imagen | Licencia |
|---|---|---|
| Chatwoot, edición comunitaria | `chatwoot/chatwoot:*-ce` | MIT. Las etiquetas sin `-ce` incluyen además la carpeta `enterprise/`, con otra licencia |
| PostgreSQL con pgvector | `pgvector/pgvector` | PostgreSQL License |
| Redis | `redis:7.2-alpine` | BSD-3-Clause. Desde la 7.4 cambió a una licencia que no es de código abierto, por eso se fija la 7.2 |
| PHP con nginx | `serversideup/php` | GPL-3.0 (imagen), PHP License, BSD-2-Clause (nginx) |

## Backend (Composer)

| Paquete | Versión | Licencia |
|---|---|---|
| barryvdh/laravel-dompdf | v3.1.2 | MIT |
| brick/math | 1.0.0 | MIT |
| carbonphp/carbon-doctrine-types | 3.2.1 | MIT |
| dflydev/dot-access-data | v3.0.3 | MIT |
| doctrine/inflector | 2.1.1 | MIT |
| doctrine/lexer | 3.0.3 | MIT |
| dompdf/dompdf | v3.1.6 | LGPL-2.1 |
| dompdf/php-font-lib | 1.0.2 | LGPL-2.1-or-later |
| dompdf/php-svg-lib | 1.0.2 | LGPL-3.0-or-later |
| dragonmantank/cron-expression | v3.6.1 | MIT |
| egulias/email-validator | 4.0.5 | MIT |
| fruitcake/php-cors | v1.4.0 | MIT |
| graham-campbell/result-type | v1.2.0 | MIT |
| guzzlehttp/guzzle | 8.8.1 | MIT |
| guzzlehttp/promises | 3.2.0 | MIT |
| guzzlehttp/psr7 | 3.7.0 | MIT |
| guzzlehttp/uri-template | v2.0.1 | MIT |
| laravel/framework | v13.49.0 | MIT |
| laravel/prompts | v0.3.29 | MIT |
| laravel/sanctum | v4.5.0 | MIT |
| laravel/serializable-closure | v2.2.0 | MIT |
| laravel/tinker | v3.2.0 | MIT |
| league/commonmark | 2.11.1 | BSD-3-Clause |
| league/config | v1.2.0 | BSD-3-Clause |
| league/flysystem | 3.36.0 | MIT |
| league/flysystem-local | 3.35.3 | MIT |
| league/mime-type-detection | 1.17.0 | MIT |
| league/uri | 7.10.1 | MIT |
| league/uri-interfaces | 7.10.1 | MIT |
| masterminds/html5 | 2.13.0 | MIT |
| monolog/monolog | 3.14.0 | MIT |
| nesbot/carbon | 3.16.1 | MIT |
| nette/schema | v1.4.0 | BSD-3-Clause OR GPL-2.0-only OR GPL-3.0-only |
| nette/utils | v4.1.6 | BSD-3-Clause OR GPL-2.0-only OR GPL-3.0-only |
| nikic/php-parser | v5.10.0 | BSD-3-Clause |
| nunomaduro/termwind | v2.4.1 | MIT |
| phpoption/phpoption | 1.10.0 | Apache-2.0 |
| psr/clock | 1.0.0 | MIT |
| psr/container | 2.0.2 | MIT |
| psr/event-dispatcher | 1.0.0 | MIT |
| psr/http-client | 1.0.3 | MIT |
| psr/http-factory | 1.1.0 | MIT |
| psr/http-message | 2.0 | MIT |
| psr/log | 3.0.2 | MIT |
| psr/simple-cache | 3.0.0 | MIT |
| psy/psysh | v0.12.24 | MIT |
| ramsey/collection | 2.1.1 | MIT |
| ramsey/uuid | 4.10.0 | MIT |
| sabberworm/php-css-parser | v9.5.0 | MIT |
| symfony/clock | v8.2.0 | MIT |
| symfony/console | v8.2.2 | MIT |
| symfony/css-selector | v8.2.1 | MIT |
| symfony/deprecation-contracts | v3.8.1 | MIT |
| symfony/error-handler | v8.2.2 | MIT |
| symfony/event-dispatcher | v8.2.1 | MIT |
| symfony/event-dispatcher-contracts | v3.8.1 | MIT |
| symfony/finder | v8.2.2 | MIT |
| symfony/http-foundation | v8.2.2 | MIT |
| symfony/http-kernel | v8.2.2 | MIT |
| symfony/mailer | v8.2.2 | MIT |
| symfony/mime | v8.2.2 | MIT |
| symfony/polyfill-ctype | v1.37.0 | MIT |
| symfony/polyfill-deepclone | v1.44.1 | MIT |
| symfony/polyfill-intl-grapheme | v1.44.1 | MIT |
| symfony/polyfill-intl-idn | v1.43.0 | MIT |
| symfony/polyfill-intl-normalizer | v1.43.0 | MIT |
| symfony/polyfill-mbstring | v1.44.1 | MIT |
| symfony/polyfill-php80 | v1.43.0 | MIT |
| symfony/polyfill-php82 | v1.43.0 | MIT |
| symfony/polyfill-php84 | v1.43.0 | MIT |
| symfony/polyfill-php85 | v1.44.0 | MIT |
| symfony/polyfill-php86 | v1.44.1 | MIT |
| symfony/polyfill-time | v1.42.0 | MIT |
| symfony/process | v8.2.2 | MIT |
| symfony/routing | v8.2.2 | MIT |
| symfony/service-contracts | v3.8.1 | MIT |
| symfony/string | v8.2.2 | MIT |
| symfony/translation | v8.2.2 | MIT |
| symfony/translation-contracts | v3.8.1 | MIT |
| symfony/uid | v8.2.1 | MIT |
| symfony/var-dumper | v8.2.1 | MIT |
| tijsverkoyen/css-to-inline-styles | v2.4.0 | BSD-3-Clause |
| vlucas/phpdotenv | v5.8.1 | BSD-3-Clause |
| voku/portable-ascii | 2.1.1 | MIT |

## Panel (npm)

| Paquete | Versión | Licencia |
|---|---|---|
| @fullcalendar/core | 6.1.22 | MIT |
| @fullcalendar/daygrid | 6.1.22 | MIT |
| @fullcalendar/interaction | 6.1.22 | MIT |
| @fullcalendar/list | 6.1.22 | MIT |
| @fullcalendar/timegrid | 6.1.22 | MIT |
| @kurkle/color | 0.6.6 | MIT |
| @oxc-project/types | 0.163.0 | MIT |
| @popperjs/core | 2.11.8 | MIT |
| @rolldown/binding-android-arm-eabi | 1.5.1 | MIT |
| @rolldown/binding-android-arm64 | 1.5.1 | MIT |
| @rolldown/binding-darwin-arm64 | 1.5.1 | MIT |
| @rolldown/binding-darwin-x64 | 1.5.1 | MIT |
| @rolldown/binding-freebsd-x64 | 1.5.1 | MIT |
| @rolldown/binding-linux-arm-gnueabihf | 1.5.1 | MIT |
| @rolldown/binding-linux-arm64-gnu | 1.5.1 | MIT |
| @rolldown/binding-linux-arm64-musl | 1.5.1 | MIT |
| @rolldown/binding-linux-ppc64-gnu | 1.5.1 | MIT |
| @rolldown/binding-linux-s390x-gnu | 1.5.1 | MIT |
| @rolldown/binding-linux-x64-gnu | 1.5.1 | MIT |
| @rolldown/binding-linux-x64-musl | 1.5.1 | MIT |
| @rolldown/binding-openharmony-arm64 | 1.5.1 | MIT |
| @rolldown/binding-wasm32-wasi | 1.5.1 | MIT |
| @rolldown/binding-win32-arm64-msvc | 1.5.1 | MIT |
| @rolldown/binding-win32-x64-msvc | 1.5.1 | MIT |
| @rolldown/pluginutils | 1.1.2 | MIT |
| bootstrap | 5.3.9 | MIT |
| bootstrap-icons | 1.13.2 | MIT |
| chart.js | 4.6.3 | MIT |
| detect-libc | 2.1.2 | Apache-2.0 |
| fdir | 6.5.0 | MIT |
| fsevents | 2.3.3 | MIT |
| laravel-vite-plugin | 3.2.2 | MIT |
| lightningcss | 1.33.0 | MPL-2.0 |
| lightningcss-android-arm64 | 1.33.0 | MPL-2.0 |
| lightningcss-darwin-arm64 | 1.33.0 | MPL-2.0 |
| lightningcss-darwin-x64 | 1.33.0 | MPL-2.0 |
| lightningcss-freebsd-x64 | 1.33.0 | MPL-2.0 |
| lightningcss-linux-arm-gnueabihf | 1.33.0 | MPL-2.0 |
| lightningcss-linux-arm64-gnu | 1.33.0 | MPL-2.0 |
| lightningcss-linux-arm64-musl | 1.33.0 | MPL-2.0 |
| lightningcss-linux-x64-gnu | 1.33.0 | MPL-2.0 |
| lightningcss-linux-x64-musl | 1.33.0 | MPL-2.0 |
| lightningcss-win32-arm64-msvc | 1.33.0 | MPL-2.0 |
| lightningcss-win32-x64-msvc | 1.33.0 | MPL-2.0 |
| nanoid | 3.3.20 | MIT |
| napi-windows-process-start-time | 0.1.0 | MIT |
| picocolors | 1.1.1 | ISC |
| picomatch | 2.3.2 | MIT |
| postcss | 8.5.35 | MIT |
| preact | 10.12.1 | MIT |
| rolldown | 1.5.1 | MIT |
| source-map-js | 1.3.0 | BSD-3-Clause |
| tinyglobby | 0.2.17 | MIT |
| vite | 8.4.5 | MIT |
| vite-plugin-full-reload | 1.2.0 | MIT |

## Agente (Python)

| Paquete | Versión | Licencia |
|---|---|---|
| annotated-doc | 0.0.7 | MIT |
| annotated-types | 0.8.0 | MIT |
| anthropic | 2.25.0 | Apache-2.0 |
| anyio | 4.16.0 | MIT |
| certifi | 2026.11.20 | MPL-2.0 |
| cffi | 2.1.1 | MIT-0 |
| charset-normalizer | 3.5.3 | MIT |
| click | 8.5.1 | BSD-3-Clause |
| cryptography | 51.0.1 | Apache-2.0 OR BSD-3-Clause |
| distro | 1.9.0 | Apache-2.0 |
| docstring-parser | 0.18.0 | MIT |
| fastapi | 0.168.4 | MIT |
| filetype | 1.2.0 | MIT |
| google-auth | 2.63.7 | Apache-2.0 |
| google-genai | 3.12.0 | Apache-2.0 |
| h11 | 0.16.0 | MIT |
| httpcore | 1.0.9 | BSD-3-Clause |
| httpcore2 | 2.18.1 | BSD-3-Clause |
| httptools | 0.9.0 | MIT |
| httpx | 0.29.0 | BSD-3-Clause |
| httpx2 | 2.18.1 | BSD-3-Clause |
| idna | 3.22 | BSD-3-Clause |
| jiter | 0.21.0 | MIT |
| jsonpatch | 1.49 | BSD-3-Clause |
| jsonpointer | 3.13 | BSD-3-Clause |
| langchain | 1.7.1 | MIT |
| langchain-anthropic | 1.9.3 | MIT |
| langchain-core | 1.9.6 | MIT |
| langchain-google-genai | 4.6.1 | MIT |
| langchain-ollama | 1.2.0 | MIT |
| langchain-openai | 1.8.11 | MIT |
| langchain-protocol | 0.0.22 | MIT |
| langgraph | 1.3.6 | MIT |
| langgraph-checkpoint | 4.4.2 | MIT |
| langgraph-checkpoint-postgres | 3.3.0 | MIT |
| langgraph-prebuilt | 1.2.0 | MIT |
| langgraph-sdk | 0.4.17 | MIT |
| langsmith | 0.18.2 | MIT |
| meteorjson | 3.13.0 | MPL-2.0 AND (Apache-2.0 OR MIT) |
| ollama | 0.6.5 | MIT |
| openai | 3.76.1 | Apache-2.0 |
| opentelemetry-api | 1.46.2 | Apache-2.0 |
| ormsgpack | 1.13.1 | Apache-2.0 OR MIT |
| packaging | 26.4 | Apache-2.0 OR BSD-2-Clause |
| pgvector | 0.5.1 | MIT |
| psycopg | 3.3.11 | LGPL-3.0-only |
| psycopg-binary | 3.3.11 | LGPL-3.0-only |
| psycopg-pool | 3.3.4 | LGPL-3.0-only |
| pyasn1 | 0.6.5 | BSD-2-Clause |
| pyasn1-modules | 0.4.2 | BSD-3-Clause |
| pycparser | 3.12 | BSD-3-Clause |
| pydantic | 2.14.4 | MIT |
| pydantic-core | 2.50.5 | MIT |
| pydantic-settings | 2.16.4 | MIT |
| python-dotenv | 1.2.4 | BSD-3-Clause |
| pyyaml | 6.0.5 | MIT |
| regex | 2026.12.23 | Apache-2.0 AND CNRI-Python |
| requests | 2.34.2 | Apache-2.0 |
| requests-toolbelt | 1.0.0 | Apache-2.0 |
| sniffio | 1.3.1 | MIT OR Apache-2.0 |
| starlette | 1.11.2 | BSD-3-Clause |
| tenacity | 9.1.4 | Apache-2.0 |
| tiktoken | 0.14.0 | MIT |
| truststore | 0.10.5 | MIT |
| typing-extensions | 4.16.0 | PSF-2.0 |
| typing-inspection | 0.4.5 | MIT |
| urllib3 | 2.8.1 | MIT |
| uuid-utils | 1.3.0 | BSD-3-Clause |
| uvicorn | 0.58.0 | BSD-3-Clause |
| uvloop | 0.24.0 | Apache-2.0 OR MIT |
| watchfiles | 1.3.0 | MIT |
| websockets | 17.4 | BSD-3-Clause |
| xxhash | 4.1.0 | BSD-2-Clause |
| zstandard | 0.26.0 | BSD-3-Clause |

## Desarrollo del backend (Composer)

| Paquete | Versión | Licencia |
|---|---|---|
| dedoc/scramble | v0.13.55 | MIT |
| fakerphp/faker | v1.24.1 | MIT |
| filp/whoops | 2.19.5 | MIT |
| hamcrest/hamcrest-php | v3.0.0 | BSD-3-Clause |
| iamcal/sql-parser | v0.7 | MIT |
| larastan/larastan | v3.16.0 | MIT |
| laravel/pint | v1.33.0 | MIT |
| mockery/mockery | 1.6.15 | BSD-3-Clause |
| myclabs/deep-copy | 1.14.0 | MIT |
| nunomaduro/collision | v8.10.0 | MIT |
| phar-io/manifest | 2.0.4 | BSD-3-Clause |
| phar-io/version | 3.2.1 | BSD-3-Clause |
| phpstan/phpdoc-parser | 2.6.1 | MIT |
| phpstan/phpstan | 2.4.1 | MIT |
| phpunit/php-code-coverage | 12.5.10 | BSD-3-Clause |
| phpunit/php-file-iterator | 6.0.2 | BSD-3-Clause |
| phpunit/php-invoker | 6.0.0 | BSD-3-Clause |
| phpunit/php-text-template | 5.0.1 | BSD-3-Clause |
| phpunit/php-timer | 8.0.0 | BSD-3-Clause |
| phpunit/phpunit | 12.5.50 | BSD-3-Clause |
| sebastian/cli-parser | 4.2.1 | BSD-3-Clause |
| sebastian/comparator | 7.1.9 | BSD-3-Clause |
| sebastian/complexity | 5.0.1 | BSD-3-Clause |
| sebastian/diff | 7.0.2 | BSD-3-Clause |
| sebastian/environment | 8.1.2 | BSD-3-Clause |
| sebastian/exporter | 7.0.3 | BSD-3-Clause |
| sebastian/global-state | 8.0.3 | BSD-3-Clause |
| sebastian/lines-of-code | 4.0.1 | BSD-3-Clause |
| sebastian/object-enumerator | 7.0.0 | BSD-3-Clause |
| sebastian/object-reflector | 5.0.0 | BSD-3-Clause |
| sebastian/recursion-context | 7.0.1 | BSD-3-Clause |
| sebastian/type | 6.0.4 | BSD-3-Clause |
| sebastian/version | 6.0.2 | BSD-3-Clause |
| spatie/laravel-package-tools | 1.93.3 | MIT |
| staabm/side-effects-detector | 1.0.6 | MIT |
| theseer/tokenizer | 2.0.1 | BSD-3-Clause |

## Desarrollo del agente (Python)

| Paquete | Versión | Licencia |
|---|---|---|
| ast-serialize | 0.13.1 | MIT |
| iniconfig | 2.3.1 | MIT |
| librt | 0.17.0 | MIT |
| mypy | 2.5.0 | MIT |
| mypy-extensions | 1.2.0 | MIT |
| pathspec | 1.1.1 | MPL-2.0 |
| pluggy | 1.7.0 | MIT |
| pygments | 2.21.1 | BSD-2-Clause |
| pytest | 9.2.0 | MIT |
| pytest-asyncio | 1.5.0 | Apache-2.0 |
| respx | 0.23.1 | BSD-3-Clause |
| ruff | 0.17.8 | MIT |
| types-pyyaml | 6.0.12.20261223 | Apache-2.0 |
