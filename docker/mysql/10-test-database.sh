#!/bin/bash
# MySQL ilk kez açılırken bir kez çalışır: PHPUnit için ayrı, boş bir veritabanı oluşturur.
# Testler tabloları silip yeniden kurduğu için uygulama veritabanını kullanmamalıdır.
mysql --user=root --password="$MYSQL_ROOT_PASSWORD" <<SQL
CREATE DATABASE IF NOT EXISTS \`${MYSQL_DATABASE}_test\`;
GRANT ALL PRIVILEGES ON \`${MYSQL_DATABASE}_test\`.* TO '${MYSQL_USER}'@'%';
SQL
