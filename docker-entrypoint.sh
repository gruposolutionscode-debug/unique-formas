#!/bin/bash
set -e

# Gera /var/www/html/config.php a partir das variaveis de ambiente do
# docker-compose. Fica somente dentro do container (volume anonimo config_php),
# portanto nunca sobrescreve o config.php local de producao e nao commita senhas.
cat > /var/www/html/config.php <<PHP
<?php
// Gerado automaticamente pelo docker-entrypoint (docker-compose).
// Valores de desenvolvimento local - NAO usar em producao.
define('DB_HOST', '${DB_HOST:-db}');
define('DB_NAME', '${DB_NAME:-custos}');
define('DB_USER', '${DB_USER:-custos}');
define('DB_PASS', '${DB_PASS:-custos}');

define('ADMIN_SENHA', '${ADMIN_SENHA:-admin}');
PHP

# Aguarda o banco ficar disponivel antes de iniciar o Apache (defensivo;
# o depends_on do compose ja trata a ordem, mas isso evita erros de inicio)
for i in $(seq 1 30); do
  if php -r "new PDO('mysql:host=${DB_HOST:-db};dbname=${DB_NAME:-custos}', '${DB_USER:-custos}', '${DB_PASS:-custos}');" 2>/dev/null; then
    break
  fi
  sleep 1
done

exec apache2-foreground "$@"
