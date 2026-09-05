# Rentora

Plataforma integral para la administracion de propiedades en alquiler. Centraliza propiedades, inquilinos, contratos, cobros, gastos, mantenimiento, comunicacion y reportes financieros en una experiencia SaaS moderna.

Rentora esta compuesta por un panel web React y una API REST en Laravel. La separacion permite usar el mismo backend desde el panel administrativo, el portal del inquilino y una futura aplicacion movil.

## Indice

- [Caracteristicas](#caracteristicas)
- [Arquitectura](#arquitectura)
- [Requisitos](#requisitos)
- [Inicio rapido en local](#inicio-rapido-en-local)
- [Configuracion](#configuracion)
- [API REST](#api-rest)
- [Despliegue en Hostinger VPS](#despliegue-en-hostinger-vps)
- [Seguridad y operacion](#seguridad-y-operacion)
- [Estado y siguientes pasos](#estado-y-siguientes-pasos)

## Caracteristicas

### Operacion inmobiliaria

- Registro y administracion de casas, apartamentos y locales.
- Estados de ocupacion: disponible, alquilada y en mantenimiento.
- Ficha de propiedad con caracteristicas, documentos, historial y seguimiento de alquileres.
- Perfiles de inquilinos con informacion de contacto, contratos y pagos relacionados.
- Contratos con fechas, renta mensual, deposito, condiciones, renovacion y descarga en PDF.
- Generacion de rentas mensuales, facturas pendientes y control de atrasos.
- Registro de pagos manuales, recibos descargables y estados pendiente, pagado y atrasado.
- Registro de gastos y flujo de caja por propiedad y consolidado.
- Directorio de proveedores con contacto, especialidad, datos fiscales, estado y enlace opcional a cada gasto.
- Tickets de mantenimiento, quejas y sugerencias con prioridad, responsables, mensajes, presupuesto, evidencia y costo final.
- Calendario mensual por rol con rentas y vencimientos de contrato automáticos, además de visitas, inspecciones, mantenimientos y recordatorios manuales.
- Gestion de documentos asociados a contratos, propiedades e inquilinos.

### Paneles y experiencia de usuario

- Dashboard del propietario con KPIs, flujo de caja real de los últimos seis meses, resultado neto, alertas priorizadas y actividad reciente.
- Portal del inquilino para consultar contrato, documentos, pagos y tickets.
- Panel responsivo inspirado en patrones visuales SaaS, construido con Bootstrap 5, Chart.js y componentes reutilizables.
- Tema claro, oscuro o del sistema; color corporativo y logo configurables.
- Formularios modales, tablas, filtros, estados visuales, notificaciones y exportacion CSV de reportes.

### Administracion, seguridad y comunicacion

- Roles de administrador, propietario e inquilino con permisos aplicados en la API.
- Autenticacion JWT, renovacion de token, perfil personal y cambio de contrasena.
- Recuperacion de contrasena mediante enlace temporal por correo.
- Invitaciones de usuarios por enlace y envio automatico de email cuando SMTP esta configurado.
- Auditoria de acciones, centro de notificaciones y recordatorios programados.
- Configuracion global de organizacion: moneda, pais, zona horaria, impuestos, metodos de pago, documentos, apariencia y plantillas de email/WhatsApp.

## Arquitectura

```text
Navegador / futura app movil
            |
            v
Frontend React + Vinext + Bootstrap 5 + Chart.js
            |  JWT / REST
            v
Laravel 12 API (/api/v1)
            |
    +-------+-------------------+
    |                           |
    v                           v
PostgreSQL                 Redis (cache/colas opcional)
    |
    +--> contratos, facturas, pagos, gastos, tickets, auditoria

Servicios externos: SMTP, pasarela de pago, WhatsApp (configurables)
```

| Capa | Tecnologia |
| --- | --- |
| Frontend | React 19, Vinext, TypeScript, Bootstrap 5, Chart.js, Lucide |
| Backend | PHP 8.2+, Laravel 12, JWT, DomPDF |
| Datos | PostgreSQL 14+ |
| Cache y procesos | Redis (recomendado para produccion) |
| Desarrollo | Laragon, Composer y Node.js 22+ |

## Requisitos

- PHP 8.2 o superior, Composer 2 y extensiones `pgsql`, `mbstring`, `xml`, `curl`, `gd` y `zip`.
- PostgreSQL 14 o superior.
- Node.js 22.13 o superior y npm.
- Un servidor SMTP para las invitaciones y recuperacion de contrasena en entornos reales.

## Inicio rapido en local

### 1. Preparar el backend

Desde la raiz del proyecto:

```powershell
cd backend
composer install
Copy-Item .env.example .env
php artisan key:generate
```

Edite `backend/.env` y configure PostgreSQL. Ejemplo para Laragon/pgAdmin:

```dotenv
APP_URL=http://127.0.0.1:8000
FRONTEND_URL=http://localhost:3000

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=rentora
DB_USERNAME=postgres
DB_PASSWORD=tu_contrasena

CORS_ALLOWED_ORIGINS=http://localhost:3000
```

Luego cree las tablas y los datos iniciales:

```powershell
php artisan migrate --seed
php artisan storage:link
```

### 2. Iniciar la API

Abra una primera terminal:

```powershell
cd C:\laragon\www\erp-rental-house\backend
php artisan serve --host=127.0.0.1 --port=8000
```

La API quedara disponible en `http://127.0.0.1:8000/api/v1`.

### 3. Iniciar el panel web

Abra una segunda terminal:

```powershell
cd C:\laragon\www\erp-rental-house
npm install
npm run dev
```

Abra `http://localhost:3000` en el navegador. Si prefiere utilizar el runtime incluido en el entorno de desarrollo de Windows, ejecute:

```powershell
.\.node-runtime\node_modules\node\bin\node.exe .\node_modules\vinext\dist\cli.js dev
```

> La carpeta `.node-runtime` no se versiona. En una clonacion normal se recomienda instalar Node.js 22 y usar `npm run dev`.

### 4. Procesos programados (recomendado)

Abra una tercera terminal para procesar recordatorios y tareas calendarizadas:

```powershell
cd C:\laragon\www\erp-rental-house\backend
php artisan schedule:work
```

## Configuracion

### Variables del frontend

El panel usa `NEXT_PUBLIC_API_URL`. En desarrollo se conecta por defecto a `http://127.0.0.1:8000/api/v1`. Para otro entorno cree `.env.local` en la raiz:

```dotenv
NEXT_PUBLIC_API_URL=https://api.tu-dominio.com/api/v1
```

### Correo, invitaciones y recuperacion de contrasena

En `backend/.env`, configure un SMTP real antes de habilitar estas funciones para usuarios finales:

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=smtp.tu-proveedor.com
MAIL_PORT=587
MAIL_USERNAME=notificaciones@tu-dominio.com
MAIL_PASSWORD=tu_clave_smtp
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=notificaciones@tu-dominio.com
MAIL_FROM_NAME="Rentora"

FRONTEND_URL=https://app.tu-dominio.com
```

Con `MAIL_MAILER=log`, Laravel no entrega correos: los guarda en el log para pruebas locales.

### Ajustes desde el panel

El modulo **Ajustes** guarda en la base de datos la informacion de organizacion, moneda, pais, zona horaria, apariencia, logo, impuestos, formatos de contrato/recibo, metodos de pago, limites de notificacion y plantillas de comunicacion.

En **Ajustes → Pagos** se pueden preparar y activar Stripe y Mercado Pago por separado. Una pasarela solo puede activarse con el método Tarjeta habilitado, sus credenciales y el secreto de su webhook. Las claves privadas se cifran antes de persistirse, no vuelven a la interfaz y tampoco se guardan en la auditoría; el panel únicamente indica si ya están configuradas. Los inquilinos verán el acceso de pago correspondiente junto a cada recibo pendiente; una confirmación firmada actualiza el recibo una sola vez, incluso si el proveedor reintenta el aviso.

### Claves API para integraciones

En **Ajustes → Seguridad y auditoría**, un administrador puede crear credenciales dinámicas para una app móvil, tienda o integración externa. Cada clave tiene permisos de `read` o `read_write`, puede revocarse en cualquier momento y su secreto solo se muestra una vez. Para usarla, la integración debe enviar `Authorization: Bearer rnt_live_...` o el encabezado `X-API-Key`. Las claves de lectura solo permiten solicitudes `GET` y `HEAD`.

## API REST

Base URL: `/api/v1`  
Autenticacion: `Authorization: Bearer <jwt>` en los endpoints protegidos.

| Area | Endpoints principales |
| --- | --- |
| Autenticacion | `POST /auth/login`, `POST /auth/refresh`, `GET /auth/me`, `PATCH /auth/me/profile` (inquilino), `PATCH /auth/me/account` (administrador/propietario), `POST /auth/forgot-password`, `POST /auth/reset-password` |
| Propiedades | `GET|POST /properties`, `GET|PUT|DELETE /properties/{id}` |
| Inquilinos | `GET|POST /tenants`, `GET|PUT|DELETE /tenants/{id}` |
| Contratos | `GET|POST /contracts`, `GET|PUT|DELETE /contracts/{id}`, `POST /contracts/{id}/generate-rents`, `POST /contracts/{id}/renewal-draft`, `POST /contracts/{id}/activate-renewal`, `GET /contracts/{id}/pdf` |
| Cobros | `GET|POST /payments` |
| Gastos | `GET|POST /expenses`, `PUT|DELETE /expenses/{id}` |
| Proveedores | `GET|POST /suppliers`, `GET|PUT|DELETE /suppliers/{id}` |
| Tickets | `GET|POST /tickets`, `GET|PATCH /tickets/{id}`, `POST /tickets/{id}/messages` |
| Documentos | `GET|POST /documents`, `GET /documents/{id}/download`, `DELETE /documents/{id}` |
| Reportes | `GET /dashboard`, `GET /reports/financial.csv` |
| Calendario | `GET /calendar-events`, `POST /calendar-events`, `PATCH|DELETE /calendar-events/{id}` |
| Sistema | `GET|PUT /settings`, `GET /notifications`, `PATCH /notifications/{id}/read`, `GET /audit-logs` |
| Invitaciones | `GET|POST /invitations`, `DELETE /invitations/{id}`, `POST /invitations/accept` |

Las respuestas JSON siguen una estructura consistente y la API aplica controles de rol y validacion del lado del servidor. Para probarla, importe la URL base en Postman, Insomnia o en la aplicacion movil.

La especificación para clientes móviles y herramientas compatibles con Swagger/OpenAPI está disponible en [docs/openapi.yaml](docs/openapi.yaml). Puede importarse directamente en Postman, Insomnia o Swagger Editor.

## Calidad y verificaciones

Desde la raiz del proyecto:

```powershell
npm run lint
npm run build
npm test
```

Para el backend:

```powershell
cd backend
php artisan test
php artisan config:clear
```

## Despliegue en Hostinger VPS

Para el conjunto completo (API Laravel, PostgreSQL, tareas programadas y panel Node.js) se recomienda un **VPS de Hostinger con Ubuntu 24.04**. El template Laravel de Hostinger incluye CloudPanel, PHP y Composer; tambien es posible instalar la pila manualmente. Hostinger documenta soporte para PostgreSQL, Node.js y acceso root en sus planes VPS. Consulte su guia vigente antes de elegir el plan: [Laravel VPS](https://www.hostinger.com/vps/laravel-hosting) y [Node.js en Hostinger](https://www.hostinger.com/support/how-to-deploy-a-nodejs-website-in-hostinger/).

> No suba archivos `.env`, claves SMTP, llaves privadas, `vendor`, `node_modules` ni copias de seguridad a GitHub. Configurelos solamente en el servidor.

### 1. Preparar dominios y servidor

1. Cree un VPS Ubuntu 24.04 y acceda mediante SSH.
2. Apunte los DNS a la IP del VPS, por ejemplo `app.tu-dominio.com` para el panel y `api.tu-dominio.com` para Laravel.
3. Instale PHP 8.2+, extensiones PostgreSQL, Composer, Node.js 22, Nginx, PostgreSQL, Redis y Git. Si usa el template Laravel de Hostinger, valide las versiones antes de continuar.
4. Cree una base de datos y usuario PostgreSQL dedicados. No exponga el puerto 5432 a internet.

### 2. Obtener el codigo y preparar dependencias

```bash
sudo mkdir -p /var/www/rentora
sudo chown -R $USER:$USER /var/www/rentora
git clone https://github.com/franco77/rentora.git /var/www/rentora

cd /var/www/rentora
npm ci
npm run build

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
CACHE_STORE=redis
QUEUE_CONNECTION=redis
```

En la raiz, cree `.env.local` para el panel:

```dotenv
NEXT_PUBLIC_API_URL=https://api.tu-dominio.com/api/v1
```

Vuelva a ejecutar `npm run build` despues de definir esa variable, ya que se incorpora a la compilacion del frontend.

### 3. Migraciones, cache y permisos

```bash
cd /var/www/rentora/backend
php artisan migrate --force
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R ug+rwx storage bootstrap/cache
```

Ejecute `php artisan db:seed --force` solo en una instalacion nueva y despues de revisar los datos que crea el seeder.

### 4. Publicar API y frontend con Nginx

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

### 5. Mantener el frontend y tareas activos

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

### 6. HTTPS, correo y validacion final

1. Obtenga certificados TLS para ambos subdominios antes de habilitar usuarios. Hostinger publica una [guia actual para Certbot en VPS](https://www.hostinger.com/support/6865487-how-to-install-ssl-on-vps-using-certbot-at-hostinger/).
2. Configure SMTP y realice una prueba de invitacion y recuperacion de contrasena.
3. Compruebe que `CORS_ALLOWED_ORIGINS`, `FRONTEND_URL`, `APP_URL` y `NEXT_PUBLIC_API_URL` usen los dominios HTTPS definitivos.
4. Verifique login, creacion de contrato, pago, PDF, ticket, exportacion CSV y restauracion de base de datos antes de abrir el sistema a usuarios.

Para actualizar una version publicada:

```bash
cd /var/www/rentora
git pull --ff-only origin main
npm ci
npm run build

cd backend
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize
sudo systemctl restart rentora-web
```

## Seguridad y operacion

- Mantenga `APP_DEBUG=false` en produccion y genere un `APP_KEY` unico.
- Use contrasenas largas para PostgreSQL, SMTP y cuentas administrativas; no las copie al repositorio.
- Restrinja PostgreSQL y Redis a la red privada/local y active firewall para exponer solo SSH, HTTP y HTTPS.
- Realice copias diarias verificadas de PostgreSQL (por ejemplo con `pg_dump`) y de `storage/app`; pruebe restauraciones periodicamente.
- Configure monitorizacion de disponibilidad, espacio en disco, logs de Laravel, proceso Node.js, cron y certificados.
- Antes de conectar una pasarela de pago o WhatsApp, guarde sus credenciales en variables de entorno y valide los webhooks con firma.

## Estado y siguientes pasos

La base funcional cubre la gestion operativa, financiera y de comunicacion del sistema. Para una salida comercial se recomiendan estas mejoras:

- Integracion certificada con Stripe, Mercado Pago, PayPal o la pasarela del pais objetivo.
- Integracion oficial de WhatsApp Business y plantillas aprobadas.
- Pruebas automatizadas de API, flujos de permisos y pruebas end-to-end del panel.
- Almacenamiento de archivos en S3 compatible, CDN, antivirus y limites de carga.
- Multiempresa/multitenancy avanzado, facturacion electronica local y conciliacion bancaria.
- Observabilidad centralizada, backups fuera del VPS y plan de recuperacion ante desastres.

---

Proyecto privado de administracion inmobiliaria. Antes de reutilizarlo o distribuirlo, defina la licencia y las politicas de tratamiento de datos aplicables a su pais.
