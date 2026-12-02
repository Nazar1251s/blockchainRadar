# blockchainRadar


### REQUIREMENTS ###
```bash
 back    PHP 8.4, Symfony 8.1, API Platform, Doctrine, JWT
 front   Vue 3, Vite, Pinia, TypeScript
 db
 server  FrankenPHP (Caddy + PHP)
```

## dev
```bash

# start
docker compose -f compose.dev.yaml up -d --build
# stop
docker compose -f compose.dev.yaml down
# restart
 docker compose -f compose.dev.yaml restart

# Стан і логи
docker compose ps -a
docker compose logs -f app
docker compose logs init



export COMPOSE_FILE=compose.dev.yaml

# Symfony
docker compose exec app php bin/console
docker compose exec app composer require <пакет>
docker compose exec app php bin/console debug:router

# База даних
docker compose exec app php bin/console make:migration
docker compose exec app php bin/console doctrine:migrations:migrate
docker compose exec app php bin/console doctrine:migrations:status
docker compose exec app php bin/console app:chains:sync   # мережі з App\Enum\Currency, запускається й при старті
docker compose exec app php bin/console app:white-list:add 172.18.0.0/16 --type=web   # дозволити IP/діапазон (порожній білий список нікого не пускає)
docker compose exec app php bin/console doctrine:fixtures:load --append --group=UserFixtures

# Пошук транзакцій (у dev і prod їх виконують сервіси worker і socket; вручну — для перевірки)
docker compose logs -f worker socket
docker compose exec app php bin/console debug:scheduler                 # розклад transactions
docker compose exec app php bin/console app:price:collect               # курс BTC → таблиця price (--cleanup: курси й логи проксі старше тижня, системні логи — 30 днів)
docker compose exec app php bin/console app:transactions:poll           # blockchain.info/multiaddr по 17 адрес
docker compose exec app php bin/console app:transactions:check-status   # статус pending за хешем (20·2^(n-1) хв, 14 днів)
docker compose exec app php bin/console app:transactions:enrich         # курси, комісія, відправник
docker compose exec app php bin/console app:cryptoapis:sync             # підписки Crypto APIs (потрібен CRYPTO_APIS_TOKEN)
docker compose exec app php bin/console app:blockchain:socket --time-limit=60   # mempool через websocket
docker compose exec database psql -U app -d app

# Фронт
docker compose exec front npm install <пакет>
docker compose exec front npm run test:unit -- --run
docker compose exec front npm run lint          - `lint` одразу виправляє файли (`--fix`).
docker compose exec front npm run type-check


Для запуску потрібен лише Docker із Compose. Усі команди виконуються з кореня проєкту.
Зміни в коді підхоплюються без перезапуску, `.env` не потрібен.

http://localhost:8080    - Vue
http://localhost:8080/api   - Swagger
http://localhost:8080/_profiler/    - Symfony Profiler
PostgreSQL | `127.0.0.1:5433`, користувач / пароль / база: `app`

Якщо порти зайняті:
HTTP_PORT=8090 DB_PORT=5434 docker compose -f compose.dev.yaml up -d

```


## prod
```bash
cp .env.docker.example .env.docker   # заповнити секрети та домен
docker compose --env-file .env.docker -f compose.prod.yaml up -d --build

Секрети генеруються командою `openssl rand -hex 32`. Файл `.env.docker` не комітити (він у `.gitignore`).

Стек слухає HTTP на `127.0.0.1:8081`; HTTPS має забезпечувати зовнішній проксі на сервері.
Адресу й порт змінюють `HTTP_BIND` і `HTTP_PORT` в `.env.docker`.

Оновлення: отримати новий код і повторити команду запуску, міграції застосуються автоматично.

docker compose --env-file .env.docker -f compose.prod.yaml logs -f app   # логи
docker compose --env-file .env.docker -f compose.prod.yaml down          # зупинити

- **`init` зі статусом `Exited (0)` — це норма.** Одноразовий контейнер готує JWT-ключі й міграції (у dev ще й `composer install`) перед стартом `app`. Якщо `app` не запускається, дивись `logs init`.
- **`down -v` видаляє томи разом із даними БД**, а в проді ще й JWT-ключі.
- **`JWT_PASSPHRASE` у проді не змінювати після першого запуску:** ним зашифровано наявний ключ.
- **Білий список IP вмикає й вимикає `IP_WHITELIST_ENABLED`** (`true` або `false`; у dev — `back/.env.local`, у проді — `.env.docker`, потім перезапустити `app`). Коли він увімкнений, а записів немає, не зайде ніхто: спершу додай свій IP командою `app:white-list:add`.
- **Пошук транзакцій:** `worker` виконує розклад (курс, опитування, статуси, курси транзакцій, підписки), `socket` слухає mempool. Обидва перезапускаються щогодини самі. Запити до blockchain.info/blockchair ідуть через активні проксі зі сторінки «Проксі», без них — напряму.
- **Crypto APIs** вмикає `CRYPTO_APIS_TOKEN` у `.env.docker`. Вебхук — `${DEFAULT_URI}/api/webhooks/cryptoapis`, він має бути доступний з інтернету; задай `CRYPTO_APIS_CALLBACK_SECRET`, щоб перевірявся підпис.
- **AI-пояснення транзакцій** (кнопка «Пояснити» в картці) робить локальна модель в Ollama: адреса — `OLLAMA_URL` (у dev за замовчуванням `http://host.docker.internal:11434`, у проді — `.env.docker`), модель — `OLLAMA_MODEL` (`gemma4:e4b`, спершу `ollama pull gemma4:e4b`). Порожній `OLLAMA_URL` вимикає функцію. Перший запит після простою довгий: Ollama завантажує модель. Пояснення кешується на добу, поки дані транзакції не зміняться.
- **Системні логи** (сторінка «Системні логи», таблиця `system_log`): входи, зміни через API адмінки, нові транзакції й зміни статусу, збої провайдерів, 5xx і команди з помилкою. Читання (GET) і вдалі запуски за розкладом не пишуться. Зберігаються 30 днів (чистить `app:price:collect --cleanup`).
- **`POSTGRES_PASSWORD` діє лише при створенні тому БД.** Пізніша зміна в `.env.docker` не змінить пароль у самій базі.
```

