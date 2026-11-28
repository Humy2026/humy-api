# TQIDO API

API Laravel para la plataforma TQIDO. El frontend independiente se encuentra en
`../tqido-web` y la aplicación anterior se conserva en `../TQIDO` como referencia.
Esta guía es para **desarrollo local**.

## Requisitos

- Docker Engine o Docker Desktop en ejecución, con Docker Compose v2. En Windows
  con WSL, habilita la integración de Docker para tu distribución.
- PHP 8.3 o superior y Composer 2 para instalar las dependencias la primera vez.
  Después, Laravel Sail ejecuta PHP 8.3 y MySQL 8.4 dentro de Docker.
- Puertos locales disponibles: `8000` para la API y `8081` para phpMyAdmin.
- La web React, para usar la interfaz. Consulta [`../tqido-web/README.md`](../tqido-web/README.md).

MySQL escucha en el puerto 3306 dentro de la red de Docker; no se publica en el
host. Los datos persisten en el volumen `sail-mysql`.

## Primera instalación

Desde la carpeta `tqido-api`:

```bash
# Crear la configuración solo si aún no existe.
[ -f .env ] || cp .env.example .env

# Instalar las dependencias PHP y arrancar los contenedores.
composer install
./vendor/bin/sail up -d

# Solo en una instalación nueva sin APP_KEY: generar la clave.
./vendor/bin/sail artisan key:generate

# Crear las tablas.
./vendor/bin/sail artisan migrate
```

No ejecutes `key:generate` sobre una instalación existente con datos cifrados:
conserva su `APP_KEY`. Antes del primer arranque, revisa las variables `DB_*`
en `.env`. Si usas Linux o WSL y tu usuario tiene identificadores distintos de
1000, ajusta `WWWUSER` y `WWWGROUP` con los valores de `id -u` e `id -g`.
Cambiar las credenciales en `.env` después de crear el volumen de MySQL no
actualiza automáticamente los usuarios de la base de datos.

## Ejecución habitual

```bash
cd /home/usuario/TQIDO/tqido-api
./vendor/bin/sail up -d
```

La API está en `http://localhost:8000`, con rutas bajo `/api/v1`. Comprueba que
responde en `http://localhost:8000/up`. phpMyAdmin está en
`http://localhost:8081`: usa `DB_USERNAME` y `DB_PASSWORD` del `.env` de la API.
Los puertos pueden cambiarse con `APP_PORT` y `PHPMYADMIN_PORT` en `.env`.

Si ya configuraste el alias de Sail en tu terminal, puedes escribir `sail up -d`
en lugar de `./vendor/bin/sail up -d`.

```bash
./vendor/bin/sail ps
./vendor/bin/sail logs -f laravel.test
./vendor/bin/sail artisan migrate
./vendor/bin/sail artisan test
./vendor/bin/sail down
```

`down` detiene los contenedores y conserva el volumen. `down -v` elimina los
volúmenes, incluida la base de datos. Las pruebas usan la base `testing` y
pueden recrear sus tablas; no la uses para datos que quieras conservar.

Para ejecutar la limpieza programada de documentos privados en desarrollo,
mantén este comando en otra terminal:

```bash
./vendor/bin/sail artisan schedule:work
```

## Configuración de la web y autenticación

Los valores locales de ejemplo son:

```dotenv
APP_URL=http://localhost:8000
FRONTEND_URL=http://localhost:5173
SANCTUM_STATEFUL_DOMAINS=localhost:5173,localhost:8000
```

Usa `localhost` tanto en web como en API; no lo mezcles con `127.0.0.1`, porque
la autenticación web depende de cookies y CSRF. La web solicita
`/sanctum/csrf-cookie` antes de las mutaciones. El cliente móvil puede usar
tokens Sanctum.

### Google, opcional

Para iniciar sesión o registrarse con Google, configura en `.env`
`GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` y
`GOOGLE_REDIRECT_URI=http://localhost:8000/auth/google/callback`. Registra esa
misma URI en el cliente OAuth web de Google y añade la cuenta a los usuarios de
prueba si corresponde. Sin estas credenciales, el registro y el acceso con
correo y contraseña siguen disponibles. Las cuentas creadas con contraseña no
se vinculan posteriormente a Google.

### Stripe, opcional y solo de prueba

Para abrir Checkout en pruebas, configura en `.env` una clave `sk_test_` en
`STRIPE_SECRET` y establece `STRIPE_PAYMENTS_REQUIRED=true`. Solo las reservas
creadas después de activar esa opción requieren pago. La API rechaza claves
reales; no guardes secretos en el frontend ni los subas al repositorio.

El webhook recibe solicitudes en `/api/v1/stripe/webhook`. Para probarlo en
local, reenvía los eventos con Stripe CLI u otra herramienta y configura en
`STRIPE_WEBHOOK_SECRET` el secreto `whsec_` de ese endpoint. Tras cambiar
variables, ejecuta `./vendor/bin/sail artisan config:clear`. Sin webhook, el
cliente puede sincronizar el pago al regresar de Stripe o desde **Mis reservas**.

Los reembolsos y la expiración anticipada aún no están implementados: las
reservas con un pago abierto o confirmado no se pueden cancelar o rechazar desde
la aplicación. El checkout requiere al menos 31 minutos antes del inicio y un
importe entre 0,50 y 999.999,99 EUR. No es una configuración de producción.

## Estado de desarrollo

La restricción que impide iniciar una reserva fuera de su intervalo está
**comentada temporalmente para pruebas** en `app/Services/BookingManager.php` y
se debe restaurar antes de producción. Las comprobaciones de estado, rol y pago
siguen activas. La revisión de antecedentes y la administración aún están
pendientes. Encontrarás más detalles en [`../README.md`](../README.md) y en
[`docker/README.md`](docker/README.md).
