# Rentora

**Plataforma web para administrar propiedades en alquiler: contratos, cobros, gastos, mantenimiento e inquilinos en un solo lugar.**

[![Pruebas](https://github.com/franco77/RentoraFx/actions/workflows/ci.yml/badge.svg)](https://github.com/franco77/RentoraFx/actions/workflows/ci.yml)
![Laravel 12](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white)
![PHP 8.2+](https://img.shields.io/badge/PHP-8.2+-777BB4?logo=php&logoColor=white)
![React 19](https://img.shields.io/badge/React-19-149ECA?logo=react&logoColor=white)
![TypeScript](https://img.shields.io/badge/TypeScript-5.9-3178C6?logo=typescript&logoColor=white)
![PostgreSQL 14+](https://img.shields.io/badge/PostgreSQL-14+-4169E1?logo=postgresql&logoColor=white)

Rentora responde cada día a las preguntas de quien administra alquileres: qué rentas se han cobrado, quién debe, qué contrato vence y qué avería está sin resolver. Está formada por un panel web en React y una API REST en Laravel que también puede dar servicio a una aplicación móvil u otras integraciones.

![Panel de Rentora con la renta del mes, los avisos y el flujo de caja](docs/screenshots/panel.png)

<sub>Todas las capturas usan datos ficticios.</sub>

## Contenido

- [Funcionalidades](#funcionalidades)
- [Capturas](#capturas)
- [Tecnología](#tecnología)
- [Instalación local](#instalación-local)
- [Datos de demostración](#datos-de-demostración)
- [Configuración](#configuración)
- [API](#api)
- [Pruebas](#pruebas)
- [Estructura del proyecto](#estructura-del-proyecto)
- [Despliegue](#despliegue)
- [Limitaciones conocidas](#limitaciones-conocidas)
- [Licencia](#licencia)

## Funcionalidades

**Cartera y contratos**
- Casas, apartamentos y locales con su estado de ocupación, características y valor.
- Fotos de cada propiedad con portada; se reducen y pierden la ubicación y demás metadatos al subirlas.
- Importación de propiedades, inquilinos y contratos desde Excel, con plantilla y revisión previa.
- Contratos con renta, impuestos y recargo por mora; renovación en borrador y descarga en PDF.
- Actualización de la renta por porcentaje o importe, con historial y aviso al inquilino.
- Finalización anticipada con liquidación previa: saldo, importe a favor y depósito retenido.
- Control del depósito: cobro, deducciones, devolución y traspaso a la renovación.
- Fiadores en el contrato, con sus datos y su firma en el PDF.
- Actas de entrega y de salida con inventario, contadores, llaves y fotos. La de salida se compara con la de entrega, y el inquilino las acepta u objeta desde su portal.
- Documentos privados vinculados a contratos, propiedades, inquilinos e incidencias.

**Cobros y gastos**
- Recibos mensuales automáticos, con prorrateo por días del primer y el último mes.
- Detección de atrasos y recargo por mora, que se aplica una sola vez por recibo y se puede condonar.
- Cargos adicionales en el recibo, como suministros, comunidad o reparaciones.
- Pagos totales o parciales, recibos en PDF y pago en línea con Stripe o Mercado Pago.
- Anulación de pagos manuales y reembolso de pagos en línea, con motivo y registro en la auditoría.
- Pagos comunicados por el inquilino con justificante, que el gestor confirma o rechaza.
- Liquidación mensual al propietario en PDF, con comisión de gestión y gastos.
- Registro de los pagos al propietario, con el saldo pendiente de meses anteriores.
- Deuda por antigüedad e inquilino.
- Gastos por propiedad y proveedor, flujo de caja, rentabilidad y exportación a CSV.

**Fiscalidad y textos legales para cualquier país**
- Perfiles de impuestos definidos por cada organización: varios impuestos que se suman y retenciones que se descuentan.
- Emisor, identificación fiscal, título, textos legales y numeración correlativa de los recibos configurables; lo emitido no cambia al modificar la configuración.
- Plantillas de contrato con cláusulas propias y datos que se rellenan solos. El texto queda fijado al activar el contrato.
- Resumen de impuestos y retenciones por periodo y propietario, y libro de documentos emitidos en CSV.
- Factura electrónica en UBL 2.1 (EN 16931, Peppol BIS 3.0 o general), con notas de crédito totales y parciales. Se descarga o se envía a un proveedor autorizado mediante una [conexión documentada](docs/ELECTRONIC_INVOICING.md).

**Documentos en PDF**
- Contratos, recibos, actas, liquidaciones al propietario, facturas electrónicas y notas de crédito con un diseño común, el logotipo y el color de la organización.
- Contrato en dos formatos: detallado o compacto. Con las cláusulas iniciales, el compacto cabe en una hoja.
- Los recibos muestran impuestos, pagos, saldo pendiente y, si lo hay, el importe pagado de más.

**Operación diaria**
- Incidencias con prioridad, proveedor, presupuesto, coste final, conversación, notas internas y fotos del inquilino.
- Calendario con rentas, vencimientos de contrato, visitas e inspecciones.
- Recordatorios por correo y WhatsApp Cloud API con plantillas editables.
- Avisos por correo de incidencias, pagos y cambios de contrato.

**Administración**
- Tres roles: administrador, propietario e inquilino, cada uno con su propia vista.
- País, moneda y zona horaria de cualquier parte del mundo, logotipo, color corporativo y tema claro u oscuro.
- Verificación en dos pasos opcional con aplicación de autenticación y códigos de recuperación.
- Claves API con permisos de lectura o escritura, y auditoría de acciones.

## Capturas

| Cobros y pagos | Calendario |
| --- | --- |
| ![Lista de recibos con su estado](docs/screenshots/cobros.png) | ![Calendario mensual con rentas y visitas](docs/screenshots/calendario.png) |
| **Mantenimiento** | **Tema oscuro** |
| ![Tablero de incidencias por estado](docs/screenshots/mantenimiento.png) | ![Panel en tema oscuro](docs/screenshots/panel-oscuro.png) |

**Documentos en PDF**

| Contrato compacto | Recibo | Factura electrónica |
| --- | --- | --- |
| ![Contrato de arrendamiento en una hoja con las firmas al final](docs/screenshots/pdf-contrato.png) | ![Recibo de renta pagado con el detalle de importes](docs/screenshots/pdf-recibo.png) | ![Factura electrónica aceptada con su código QR](docs/screenshots/pdf-factura.png) |

<details>
<summary>Vista en móvil</summary>

<img src="docs/screenshots/movil.png" alt="Panel de Rentora en un teléfono" width="300">

</details>

## Tecnología

| Capa | Herramientas |
| --- | --- |
| Panel web | React 19, TypeScript, Vinext (Vite), Bootstrap 5, Chart.js |
| API | Laravel 12, JWT, DomPDF |
| Base de datos | PostgreSQL 14 o superior |
| Integraciones | SMTP, WhatsApp Cloud API, Stripe, Mercado Pago |

```mermaid
flowchart LR
    Web["Panel web (React)"] -->|REST + JWT| API["API Laravel /api/v1"]
    Ext["App móvil o integraciones"] -->|JWT o clave API| API
    API --> DB[(PostgreSQL)]
    API --> Files["Archivos privados"]
    Cron["Programador de Laravel"] --> API
    API --> Servicios["SMTP, WhatsApp, Stripe, Mercado Pago"]
```

## Instalación local

### Requisitos

- PHP 8.2 o superior con `pdo_pgsql`, `mbstring`, `xml`, `curl`, `gd` (con JPEG, PNG y WebP), `exif`, `zip` y `fileinfo`
- Composer 2
- PostgreSQL 14 o superior
- Node.js 22.13 o superior

### 1. Clonar el proyecto

```bash
git clone https://github.com/franco77/RentoraFx.git
cd RentoraFx
```

### 2. Preparar la API

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

El último comando muestra una clave aleatoria. Edita `backend/.env` y completa estos valores:

```dotenv
JWT_SECRET=la_clave_que_acabas_de_generar

DB_PASSWORD=tu_contraseña_de_postgresql

RENTORA_ADMIN_EMAIL=admin@rentora.local
RENTORA_ADMIN_PASSWORD=una_contraseña_segura
```

> `RENTORA_ADMIN_PASSWORD` es imprescindible: sin ella no se crea el administrador. `JWT_SECRET` firma las sesiones; si la dejas vacía se usa `APP_KEY`, pero conviene tener una clave propia.

Crea la base de datos, las tablas y el administrador, e inicia la API:

```bash
php scripts/create-database.php
php artisan migrate --seed
php artisan serve --host=127.0.0.1 --port=8000
```

### 3. Iniciar el panel

En otra terminal, desde la raíz del proyecto:

```bash
npm install
npm run dev
```

Abre <http://localhost:3000> e inicia sesión con el correo y la contraseña que pusiste en `backend/.env`.

### 4. Activar las tareas automáticas (opcional)

En una tercera terminal, desde `backend`:

```bash
php artisan schedule:work
```

| Tarea | Frecuencia | Qué hace |
| --- | --- | --- |
| `rentora:process-rents` | Cada día a la 01:10 | Genera recibos, marca atrasos, aplica recargos y prepara recordatorios |
| `rentora:dispatch-notifications` | Cada 5 minutos | Envía los avisos en cola |
| `rentora:send-electronic-documents` | Cada 5 minutos | Entrega las facturas electrónicas en cola al proveedor |

También puedes ejecutarlas a mano con `php artisan <tarea>`.

## Datos de demostración

Para explorar el sistema con una cartera ficticia de 8 propiedades, 7 contratos, recibos, gastos e incidencias:

```bash
cd backend
php artisan db:seed --class=DemoDataSeeder
```

Estas cuentas comparten la contraseña `Demo12345`:

| Cuenta | Rol |
| --- | --- |
| `propietaria@rentora.test` | Propietaria de tres inmuebles |
| `carlos@rentora.test` | Inquilino al corriente de pago |
| `diego@rentora.test` | Inquilino con rentas atrasadas |

El seeder no se ejecuta con `APP_ENV=production`. No cargues estos datos en un servidor accesible desde internet: la contraseña es pública.

## Configuración

| Variable | Dónde | Para qué sirve |
| --- | --- | --- |
| `NEXT_PUBLIC_API_URL` | `.env.local` (raíz) | URL de la API. Por defecto, `http://127.0.0.1:8000/api/v1` |
| `JWT_SECRET` | `backend/.env` | Firma de las sesiones |
| `FRONTEND_URL` | `backend/.env` | URL del panel en invitaciones, recuperación de contraseña y pagos |
| `CORS_ALLOWED_ORIGINS` | `backend/.env` | Orígenes autorizados, separados por comas |
| `MAIL_*` | `backend/.env` | Servidor de correo. Con `MAIL_MAILER=log` los mensajes se guardan en el log |
| `WHATSAPP_*` | `backend/.env` | Credenciales de WhatsApp Cloud API |

El correo, WhatsApp, Stripe y Mercado Pago también se configuran desde **Configuración** en el panel. Sus claves secretas se guardan cifradas y no se vuelven a mostrar.

## API

Todas las rutas cuelgan de `/api/v1`. La especificación OpenAPI está en [docs/openapi.yaml](docs/openapi.yaml) y puede importarse en Postman, Insomnia o Swagger Editor.

```bash
# Iniciar sesión
curl -X POST http://127.0.0.1:8000/api/v1/auth/login \
  -H "Accept: application/json" \
  -d "email=admin@rentora.local" \
  -d "password=tu_contraseña"

# Consultar propiedades con el access_token recibido
curl http://127.0.0.1:8000/api/v1/properties \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <access_token>"
```

Para integraciones entre sistemas, crea una clave en **Configuración → Seguridad y auditoría** y envíala en la cabecera `X-API-Key`. Las claves de solo lectura únicamente admiten peticiones `GET` y `HEAD`.

Los importes se expresan en la unidad mínima de la moneda: `115000` equivale a 1.150,00 €.

## Pruebas

```bash
# API (usa SQLite en memoria; no toca tu base de datos)
cd backend
php artisan test

# Panel (compila y prueba), desde la raíz
npm test
npm run typecheck
npm run lint
```

GitHub Actions ejecuta todo esto en cada subida a `main` y en cada pull request, con PHP 8.2 y 8.5 sobre SQLite y PostgreSQL. Otro flujo semanal revisa si alguna dependencia tiene vulnerabilidades conocidas.

## Estructura del proyecto

```text
app/                  Panel web: vistas, formularios y cliente de la API
backend/
  app/                Controladores, modelos y servicios de Laravel
  database/           Migraciones y seeders
  resources/views/    Plantillas PDF; el estilo común está en pdf/partials
  routes/             Rutas de la API y tareas programadas
  tests/              Pruebas de la API
docs/                 OpenAPI, factura electrónica, arquitectura, despliegue y capturas
tests/                Pruebas del panel
```

## Despliegue

La [guía de despliegue](docs/DEPLOYMENT.md) explica la instalación en un VPS con Ubuntu, Nginx, PostgreSQL y HTTPS, además de las recomendaciones de seguridad y copias de respaldo.

[docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) describe la arquitectura de referencia hacia la que evoluciona el proyecto; no todo lo que recoge está implementado.

## Limitaciones conocidas

- Los reembolsos en línea son siempre por el importe completo del pago.
- Un contrato que llega a su vencimiento deja de generar recibos, y el inmueble sigue como alquilado hasta que se finaliza o se renueva.
- La liquidación al propietario se calcula al consultarla. Registrar o confirmar después un cobro o un gasto con fecha de un mes anterior cambia la liquidación de ese mes; si ya se pagó, la diferencia pasa al saldo del mes siguiente.
- El saldo con el propietario se arrastra desde el primer mes con un pago registrado. Los meses anteriores se consideran liquidados fuera de Rentora. Rentora anota el pago, no hace la transferencia.
- La comisión de gestión se aplica sobre todo lo cobrado, incluidos impuestos y cargos. Se usa el porcentaje vigente hasta que se paga la liquidación; entonces queda fijado.
- Aceptar un acta en el portal deja constancia de quién y cuándo, pero no es una firma electrónica. El PDF incluye espacio para firmarla a mano.
- Rentora aplica los impuestos y textos que se configuran, pero no trae las normas de ningún país ni las comprueba. Conviene revisarlos con un asesor local.
- Rentora no firma ni presenta facturas ante ninguna administración: lo hace un proveedor autorizado de cada país, que normalmente necesita un adaptador a su API. No genera formatos nacionales propios, como CFDI en México o Facturae en España.
- Los XML cumplen el esquema de UBL 2.1, pero no se han validado con las reglas de negocio de EN 16931 y Peppol. Compruébalos en el entorno de pruebas del proveedor antes de emitir facturas reales.
- El recargo por mora queda fuera de la factura electrónica y solo aparece en el recibo.
- Cada organización trabaja con una moneda. Para países con monedas distintas, crea una organización por país.
- No admite monedas de tres decimales, como el dinar kuwaití. El panel y los documentos están en español.

## Licencia

Este repositorio no incluye una licencia de código abierto. El código puede consultarse, pero su uso, modificación o distribución requiere autorización de su autor.
