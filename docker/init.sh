#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
port=${1-8127}
case "$port" in
    ''|0*|*[!0-9]*) echo "Expected a port from 1024 to 65535" >&2; exit 1 ;;
esac
if ! [ "$port" -ge 1024 ] || ! [ "$port" -le 65535 ]; then
    echo "Expected a port from 1024 to 65535" >&2
    exit 1
fi
if [ -e .env.docker ]; then
    echo "Already initialized. Edit APP_PORT in .env.docker to change ports." >&2
    exit 1
fi
key=$(openssl rand -base64 32)
umask 077
set -C
{
    sed "s/^APP_PORT=.*/APP_PORT=$port/" .env.docker.example
    printf '\nAPP_KEY=base64:%s\n' "$key"
} > .env.docker
echo "Created .env.docker for 127.0.0.1:$port"
