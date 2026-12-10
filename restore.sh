#!/bin/zsh
# Восстановление сайта из репозитория: БД + плагины + тема + медиатека
set -e
cd "$(dirname "$0")"
docker compose up -d
sleep 8
gunzip -c db/candybar.sql.gz > import/candybar.sql
./wp.sh db import /import/candybar.sql
rm import/candybar.sql
./wp.sh plugin install woocommerce --activate
./wp.sh language core install ru_RU --activate
./wp.sh language plugin install woocommerce ru_RU
./wp.sh rewrite flush
echo "Готово: http://localhost:8090 (admin / admin)"
