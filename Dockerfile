FROM php:8.2-apache

# Extensoes usadas pelo api.php (PDO + mysqli) e suporte a .htaccess
RUN docker-php-ext-install pdo_mysql mysqli && \
    a2enmod rewrite

# Entrypoint gera o config.php a partir das variaveis de ambiente do compose
COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

# Copia o codigo do projeto para o DocumentRoot do Apache
COPY . /var/www/html/

# O php:apache ja aponta o DocumentRoot para /var/www/html. index.html sera
# servido em http://localhost:8080
ENTRYPOINT ["docker-entrypoint.sh"]
CMD ["apache2-foreground"]
