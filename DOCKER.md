# Ручная установка за Nginx

Для Linux-сервера с уже установленным Nginx нужны Git, OpenSSL, Docker Engine и Docker Compose v2 с поддержкой `up --wait`. PHP и Node.js устанавливаются внутри сборки. Nginx работает на хосте. Контейнер обслуживает HTTP через Apache и PHP. База SQLite создаётся в отдельном томе. Установка начинает работу с пустой базой, без аккаунтов с компьютера разработчика.

## 1. Выбор порта и запуск

Здесь используется 8127. Замените его на любой свободный TCP-порт от 1024 до 65535. Команда ss должна вернуть пустой результат.

```sh
git clone https://github.com/Willson0/TradingSimulator.git
cd TradingSimulator
ss -ltn 'sport = :8127'
sh docker/init.sh 8127
docker compose --env-file .env.docker config --quiet
docker compose --env-file .env.docker up -d --build --wait
docker compose --env-file .env.docker ps
curl -fsS -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8127/up
```

Ожидается HTTP 200 и состояние healthy. При ошибке смотрите `docker compose --env-file .env.docker logs --tail=100 app`. На первом запуске Docker скачивает образы, собирает Vue и Pyodide, устанавливает PHP-зависимости. Миграции Laravel выполняются при старте контейнера.

Файл .env.docker содержит постоянный APP_KEY. Сохраните его защищённую копию. Скрипт init.sh запускается один раз. Для нескольких установок на одном сервере задайте каждой свой порт, SESSION_COOKIE и уникальное имя проекта через параметр `docker compose -p имя` во всех командах, чтобы разделить тома. Файл .env для обычной разработки не нужен. Если переменные APP_PORT, APP_URL или APP_KEY экспортированы в оболочке, они имеют приоритет над файлом.

## 2. Существующий Nginx

Порт приложения доступен только на сервере. Публичные порты 80 и 443 остаются у Nginx. Для проверки без домена выполните на своём компьютере `ssh -N -L 18127:127.0.0.1:8127 user@server` и откройте http://127.0.0.1:18127.

Для публикации используйте отдельный домен или поддомен. Направьте его DNS на сервер. В .env.docker укажите реальный адрес и для HTTPS включите защищённые cookies.

```dotenv
APP_URL=https://simulator.example.org
SESSION_SECURE_COOKIE=true
```

В существующий HTTPS-блок server этого домена добавьте содержимое [docker/nginx.conf.example](docker/nginx.conf.example). Подставьте в proxy_pass тот же порт, что и в APP_PORT. Если в блоке уже есть location / другого приложения, создайте отдельный виртуальный хост с собственным доменом и сертификатом. Не дублируйте location / и не заменяйте конфигурацию остальных сайтов. Пример рассчитан на корень домена. При TRUST_NGINX=true Nginx должен перезаписывать входящие заголовки X-Forwarded-For и X-Forwarded-Proto, как в примере. Не открывайте порт контейнера в Интернет.

```sh
docker compose --env-file .env.docker up -d --wait
sudo nginx -t && sudo systemctl reload nginx
curl -fsS -o /dev/null -w '%{http_code}\n' https://simulator.example.org/up
```

## 3. Изменение порта

Измените APP_PORT в .env.docker и порт proxy_pass в конфигурации Nginx. Например, для 9128 выполните

```sh
docker compose --env-file .env.docker up -d --wait
curl -fsS -o /dev/null -w '%{http_code}\n' http://127.0.0.1:9128/up
sudo nginx -t && sudo systemctl reload nginx
```

Домен в APP_URL при этом остаётся прежним. Простой restart не применяет изменённое сопоставление портов.

## 4. Обновление и данные

Перед обновлением сделайте копию обоих томов. Команды ниже ненадолго останавливают приложение и копируют данные из остановленного контейнера. Храните резервные копии вне репозитория в защищённом месте.

```sh
umask 077
backup="$HOME/simulator-backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$backup/data" "$backup/files"
cp .env.docker "$backup/"
docker compose --env-file .env.docker stop app
docker compose --env-file .env.docker cp app:/data/. "$backup/data/"
docker compose --env-file .env.docker cp app:/var/www/html/storage/app/. "$backup/files/"
docker compose --env-file .env.docker start app
test -s "$backup/data/database.sqlite"
```

После проверки копии обновите код и пересоберите приложение.

```sh
git pull --ff-only origin main
docker compose --env-file .env.docker up -d --build --wait
```

Для остановки используйте `docker compose --env-file .env.docker down`. Флаг -v удаляет тома вместе с базой и файлами.

## 5. Дополнительные сервисы

По умолчанию используется [внешний API FAST](FAST.md). Укажите `FAST_URL` в `.env.docker`. Локальный симулятор включается только через `FAST_START=true`. В контейнере localhost означает сам контейнер. Для сервиса на хосте предусмотрен адрес http://host.docker.internal:8000. API должен быть доступен через адрес Docker-шлюза. Привязка только к 127.0.0.1 хоста не обеспечивает такой доступ. Для удалённого API используйте HTTPS. Для внешнего API задайте `FAST_RESET_URL` и `FAST_YANDEX_URL`, если сервис предоставляет соответствующие страницы. В локальном режиме для восстановления пароля настройте MAIL_* и APP_URL, для Яндекса добавьте YANDEX_CLIENT_ID и YANDEX_CLIENT_SECRET. После правок выполните `docker compose --env-file .env.docker up -d --wait`.
