# Desarrollo con Laravel Sail

El entorno usa Laravel Sail con PHP 8.3 y MySQL 8.4. Requiere Docker Desktop
con integración WSL activa. Ejecuta los comandos desde la raíz de tqido-api.

## Arranque

```bash
./vendor/bin/sail up -d
./vendor/bin/sail artisan migrate
```

La comprobación del backend está en http://localhost:8000/up.
phpMyAdmin está en http://localhost:8081; inicia sesión con `DB_USERNAME` y
`DB_PASSWORD` del `.env` de la API. El puerto se puede cambiar mediante
`PHPMYADMIN_PORT` y solo escucha en localhost.
La primera construcción puede tardar varios minutos.
Para una copia nueva, instala las dependencias con `composer install`, copia
`.env.example` a `.env` si no existe y genera la clave con
`./vendor/bin/sail artisan key:generate` una vez arrancado el contenedor.

## Comandos

```bash
./vendor/bin/sail artisan test
./vendor/bin/sail artisan migrate
./vendor/bin/sail composer install
./vendor/bin/sail logs -f laravel.test
./vendor/bin/sail down
```

Alias opcional para la sesión actual:

```bash
alias sail='./vendor/bin/sail'
sail up -d
```

MySQL no expone puertos al host y conserva los datos en el volumen sail-mysql.
`down -v` elimina los volúmenes y sus datos. Las credenciales de ejemplo son
solo para desarrollo. Ajusta WWWUSER y WWWGROUP en `.env` si tus valores de
`id -u` e `id -g` son distintos de 1000.

La configuración Docker anterior se conserva como referencia en Dockerfile
 y docker/compose.custom.yaml.backup. Sail usa su Dockerfile dentro de vendor.
Los datos del volumen anterior no se migran automáticamente a Sail.
Este entorno es de desarrollo; producción requiere su propio despliegue.
