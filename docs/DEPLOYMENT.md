# Despliegue en un VPS

Para el conjunto completo (API Laravel, PostgreSQL, tareas programadas y panel Node.js) se recomienda un **VPS de Hostinger con Ubuntu 24.04**. El template Laravel de Hostinger incluye CloudPanel, PHP y Composer; tambien es posible instalar la pila manualmente. Hostinger documenta soporte para PostgreSQL, Node.js y acceso root en sus planes VPS. Consulte su guia vigente antes de elegir el plan: [Laravel VPS](https://www.hostinger.com/vps/laravel-hosting) y [Node.js en Hostinger](https://www.hostinger.com/support/how-to-deploy-a-nodejs-website-in-hostinger/).

> No suba archivos `.env`, claves SMTP, llaves privadas, `vendor`, `node_modules` ni copias de seguridad a GitHub. Configurelos solamente en el servidor.

## 1. Preparar dominios y servidor

1. Cree un VPS Ubuntu 24.04 y acceda mediante SSH.
2. Apunte los DNS a la IP del VPS, por ejemplo `app.tu-dominio.com` para el panel y `api.tu-dominio.com` para Laravel.
3. Instale PHP 8.2+ con las extensiones `pgsql`, `mbstring`, `xml`, `curl`, `gd`, `exif`, `zip` y `fileinfo`, Composer, Node.js 22, Nginx, PostgreSQL, Redis y Git. Si usa el template Laravel de Hostinger, valide las versiones antes de continuar.
4. Cree una base de datos y usuario PostgreSQL dedicados. No exponga el puerto 5432 a internet.

## 2. Obtener el codigo y preparar dependencias

```bash
sudo mkdir -p /var/www/rentora
sudo chown -R $USER:$USER /var/www/rentora
git clone https://github.com/franco77/RentoraFx.git /var/www/rentora

cd /var/www/rentora
npm ci
npm run build:node

cd backend
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate --force
```

Configure `backend/.env` con valores de produccion. Ejemplo orientativo:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.tu-dominio.com
FRONTEND_URL=https://app.tu-dominio.com

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=rentora
DB_USERNAME=rentora_app
DB_PASSWORD=una_clave_larga_y_unica

CORS_ALLOWED_ORIGINS=https://app.tu-dominio.com
JWT_SECRET=una_clave_aleatoria_de_64_caracteres
CACHE_STORE=redis
QUEUE_CONNECTION=redis
```

En la raiz, cree `.env.local` para el panel:

```dotenv
NEXT_PUBLIC_API_URL=https://api.tu-dominio.com/api/v1
```

Vuelva a ejecutar `npm run build:node` despues de definir esa variable, ya que se incorpora a la compilacion del frontend.

## 3. Migraciones, cache y permisos

```bash
cd /var/www/rentora/backend
php artisan migrate --force
php artisan storage:link
php artisan route:cache
php artisan view:cache
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R ug+rwx storage bootstrap/cache
```

> **No ejecute `php artisan config:cache` ni `php artisan optimize` por ahora.** `FRONTEND_URL` se lee directamente con `env()`, y con la configuracion en cache los enlaces de invitacion, recuperacion de contrasena y pago apuntarian a una direccion incorrecta.

Ejecute `php artisan db:seed --force` solo en una instalacion nueva y despues de revisar los datos que crea el seeder.

La conexion con PostgreSQL usa siempre UTC. Si actualiza una instalacion anterior a diciembre de 2026 cuyo servidor PostgreSQL tenga otra zona horaria (`SHOW timezone;`), las fechas ya guardadas quedaran desplazadas esa diferencia: haga una copia y corrija las columnas `timestamptz` antes de reanudar el servicio.

## 4. Publicar API y frontend con Nginx

Configure Nginx con dos virtual hosts:

- `api.tu-dominio.com` debe tener como `root` `/var/www/rentora/backend/public` y reenviar las rutas no existentes a `index.php` mediante PHP-FPM.
- `app.tu-dominio.com` debe hacer proxy a `http://127.0.0.1:3000`, donde se ejecutara `npm run start`.

Ejemplo resumido para el panel:

```nginx
server {
    listen 80;
    server_name app.tu-dominio.com;

    location / {
        proxy_pass http://127.0.0.1:3000;
        proxy_http_version 1.1;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
```

El bloque de la API depende de la version de PHP-FPM instalada. Debe incluir `try_files $uri $uri/ /index.php?$query_string` y apuntar al socket PHP-FPM correcto, por ejemplo `/run/php/php8.3-fpm.sock`.

Las fotos de propiedades admiten hasta 10 MB. Los valores por defecto de Nginx (1 MB) y PHP (2 MB) las rechazarian, asi que anada al bloque de la API:

```nginx
client_max_body_size 12m;
```

Y en el `php.ini` de PHP-FPM:

```ini
upload_max_filesize = 12M
post_max_size = 12M
memory_limit = 256M
```

## 5. Mantener el frontend y tareas activos

Use `systemd`, Supervisor o el administrador de procesos de CloudPanel para mantener el proceso Node.js. Ejemplo de servicio `rentora-web.service`:

```ini
[Unit]
Description=Rentora web
After=network.target

[Service]
Type=simple
User=www-data
WorkingDirectory=/var/www/rentora
Environment=NODE_ENV=production
ExecStart=/usr/bin/npm run start
Restart=always

[Install]
WantedBy=multi-user.target
```

Actualice la ruta de `npm` si `which npm` devuelve otra ubicacion. Active el servicio:

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now rentora-web
```

Agregue el programador Laravel al crontab del usuario de despliegue:

```cron
* * * * * cd /var/www/rentora/backend && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

Si habilita colas con Redis, ejecute tambien un worker persistente con Supervisor, por ejemplo `php artisan queue:work --sleep=3 --tries=3 --max-time=3600`.

## 6. HTTPS, correo y validacion final

1. Obtenga certificados TLS para ambos subdominios antes de habilitar usuarios. Hostinger publica una [guia actual para Certbot en VPS](https://www.hostinger.com/support/6865487-how-to-install-ssl-on-vps-using-certbot-at-hostinger/).
2. Configure SMTP y realice una prueba de invitacion y recuperacion de contrasena.
3. Compruebe que `CORS_ALLOWED_ORIGINS`, `FRONTEND_URL`, `APP_URL` y `NEXT_PUBLIC_API_URL` usen los dominios HTTPS definitivos.
4. Verifique login, creacion de contrato, pago, PDF, ticket, exportacion CSV y restauracion de base de datos antes de abrir el sistema a usuarios.

Para actualizar una version publicada:

```bash
cd /var/www/rentora
git pull --ff-only origin main
npm ci
npm run build:node

cd backend
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan route:cache
php artisan view:cache
sudo systemctl restart rentora-web
```

## 7. Seguridad y operacion

- Mantenga `APP_DEBUG=false` en produccion y genere un `APP_KEY` unico.
- Active la verificacion en dos pasos en las cuentas administrativas, desde **Mi perfil**.
- No cambie `APP_KEY` sin mas: cifra documentos de identidad y claves de verificacion. Para rotarla, ponga la anterior en `APP_PREVIOUS_KEYS`; los codigos de recuperacion dejaran de valer y habra que generarlos de nuevo.
- Si el unico administrador pierde el movil y los codigos, ejecute `php artisan rentora:reset-two-factor correo@dominio.com` en `backend`.
- La verificacion depende de la hora del servidor: mantenga activo NTP.
- Use contrasenas largas para PostgreSQL, SMTP y cuentas administrativas; no las copie al repositorio.
- Restrinja PostgreSQL y Redis a la red privada/local y active firewall para exponer solo SSH, HTTP y HTTPS.
- Realice copias diarias verificadas de PostgreSQL (por ejemplo con `pg_dump`) y de `storage/app`; pruebe restauraciones periodicamente.
- Configure monitorizacion de disponibilidad, espacio en disco, logs de Laravel, proceso Node.js, cron y certificados.
- Antes de conectar una pasarela de pago o WhatsApp, guarde sus credenciales en variables de entorno y valide los webhooks con firma.
