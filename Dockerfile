FROM php:8.2-apache

# Extensoes usadas pelo api.php (PDO + mysqli) e suporte a .htaccess
RUN docker-php-ext-install pdo_mysql mysqli && \
    a2enmod rewrite

# O codigo do projeto vem via bind mount do docker-compose (.:/var/www/html),
# assim alteracoes na maquina sao refletidas imediatamente no container.
# O config.docker.php eh montado sobre /var/www/html/config.php,
# protegendo o seu config.php local de producao.
# O php:apache ja aponta o DocumentRoot para /var/www/html.
