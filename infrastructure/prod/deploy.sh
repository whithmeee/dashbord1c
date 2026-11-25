#!/bin/sh
set -eu

cd "$(dirname "$0")/../.."

git fetch --quiet origin main
git reset --hard origin/main

docker compose -f infrastructure/prod/docker-compose.yml --env-file infrastructure/prod/.env up -d --build --remove-orphans
docker compose -f infrastructure/prod/docker-compose.yml --env-file infrastructure/prod/.env restart caddy
docker image prune -f
