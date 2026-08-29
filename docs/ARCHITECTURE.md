# Rentora — arquitectura de referencia

## 1. Objetivo y alcance

Rentora es una plataforma SaaS multiempresa para propietarios, administradores e inquilinos. Centraliza cartera inmobiliaria, contratos, generación de rentas, cobros, gastos, mantenimiento, documentos, comunicaciones, reportes y auditoría.

La aplicación visual de este repositorio es un front-end funcional de referencia construido con React, Vinext y Bootstrap 5. Para producción se recomienda la arquitectura modular de Laravel descrita aquí, con PostgreSQL, Redis y almacenamiento de objetos compatible con S3.

## 2. Arquitectura lógica

```text
Web Bootstrap / App Flutter
          │ HTTPS + JWT
          ▼
Laravel API / BFF
 ├─ Identidad y RBAC
 ├─ Propiedades
 ├─ Inquilinos
 ├─ Contratos y rentas
 ├─ Cobros y conciliación
 ├─ Gastos y mantenimiento
 ├─ Tickets y mensajería
 ├─ Documentos y plantillas
 ├─ Reportes
 └─ Configuración / auditoría
          │
   ┌──────┼───────────┐
   ▼      ▼           ▼
PostgreSQL Redis   Object Storage
 transaccional  colas/cache  fotos/PDF
          │
          ▼
Workers: rentas, alertas, PDFs, emails, WhatsApp y webhooks
```

## 3. Decisiones estructurales

- Monolito modular en Laravel para la primera fase: límites de dominio claros sin complejidad operativa de microservicios.
- Multi-tenancy por `organization_id` en todas las entidades de negocio. Las Policies y un global scope impiden acceso cruzado.
- Dinero almacenado como entero en unidad menor (`amount_minor`) y moneda ISO 4217; nunca como `float`.
- Fechas financieras en `date`; eventos y auditoría en `timestamptz` y UTC. La presentación usa la zona horaria de la organización.
- Contratos, facturas y pagos son registros contables inmutables una vez emitidos; las correcciones usan anulación o reverso.
- Archivos en S3/R2/MinIO y solo metadatos en base de datos; descargas mediante URL firmada.
- Operaciones sensibles y webhooks idempotentes mediante `idempotency_key` y restricción única.
- Eventos de dominio transaccionales mediante patrón outbox para notificaciones y pasarelas.

## 4. Módulos de backend

```text
app/Domains/
├── Identity       Users, roles, permisos, sesiones y JWT
├── Portfolio      Properties, features, media y documentos
├── Tenancy        TenantProfile, comunicación y portal
├── Leasing        Lease, condiciones, firmas y renovaciones
├── Billing        Invoice, InvoiceLine y generación mensual
├── Payments       Payment, gateway, webhook, reembolso y conciliación
├── Accounting     Expense, cash flow, impuestos y reportes
├── Maintenance    Ticket, TicketMessage, proveedor y orden de trabajo
├── Communication  Template, Notification y preferencias
├── Configuration  Organization, marca, moneda, fiscalidad y formatos
└── Audit           AuditLog, exportaciones y retención
```

Cada módulo contiene `Models`, `Actions`, `DTOs`, `Policies`, `Events`, `Listeners`, `Jobs`, `Queries` y `Http`. Los controladores son delgados y delegan reglas a Actions.

## 5. Seguridad

- Laravel Sanctum con access tokens JWT de 15 minutos y refresh tokens rotativos de 30 días para la app móvil.
- Roles base: `admin`, `owner`, `tenant`; permisos granulares con `properties.read`, `payments.manage`, `reports.export`, etc.
- MFA obligatorio para administradores y opcional para propietarios.
- Cifrado de identificaciones fiscales, cuentas bancarias y secretos de pasarela mediante envelope encryption.
- URLs firmadas y con expiración para documentos; análisis antivirus asíncrono antes de publicar.
- Rate limits diferenciados: login, exportaciones, mensajería, webhooks y API general.
- Registro de actor, IP, agente, entidad y valores anterior/posterior en `audit_logs`.
- Backups PostgreSQL diarios, PITR, copia remota cifrada y simulacro trimestral de restauración.

## 6. Flujos críticos

### Alta y alquiler

1. El propietario crea la propiedad y carga fotografías/documentos.
2. Invita al inquilino; el sistema crea usuario y perfil con estado `invited`.
3. Se crea el contrato en borrador, se validan solapamientos y se genera el PDF desde la plantilla activa.
4. Tras la firma, el contrato pasa a `active`, la propiedad a `rented` y se agenda la generación mensual.
5. Un job idempotente crea la factura del periodo y encola la notificación.

### Cobro automático

1. El scheduler genera facturas por zona horaria y día de cobro.
2. `PaymentIntentRequested` crea la intención en la pasarela.
3. El webhook se valida criptográficamente y se persiste una sola vez.
4. El pago confirmado actualiza el saldo de la factura dentro de una transacción.
5. Al quedar saldo cero, la factura pasa a `paid` y se genera el recibo PDF.
6. Fallos y atrasos activan reintentos y escalado según límites configurables.

### Incidencia de mantenimiento

1. El inquilino abre ticket y adjunta evidencias.
2. Las reglas calculan prioridad; urgente notifica inmediatamente al propietario.
3. El administrador asigna responsable y registra actualizaciones en la conversación.
4. La resolución puede originar un gasto enlazado a propiedad y ticket.
5. El inquilino confirma y el ticket pasa a `closed`; el SLA queda disponible en reportes.

### Vencimiento contractual

Jobs diarios crean alertas a 90, 60, 30 y 7 días. El propietario elige renovar, finalizar o sustituir contrato. La renovación mantiene el historial y crea un nuevo contrato enlazado al anterior.

## 7. Configuración global

`organizations` almacena país, moneda, idioma y zona horaria. `system_settings` guarda valores tipados y versionados para:

- marca, logo, paleta y tema predeterminado;
- IVA/GST y reglas fiscales por tipo de inmueble;
- numeración y plantillas de recibos/contratos;
- métodos y pasarelas de pago habilitados;
- ventanas, frecuencia y máximo de notificaciones;
- plantillas versionadas de email y WhatsApp;
- datos legales, teléfono, dirección y pie de documentos.

Los cambios que afectan documentos solo aplican a nuevas emisiones; cada documento conserva `template_version` y snapshot fiscal.

## 8. Reportes

- Flujo de caja por propiedad y consolidado.
- Rentabilidad bruta/neta, cap rate y cash-on-cash.
- Ocupación, vacancia y rotación.
- Morosidad por antigüedad: 1–30, 31–60, 61–90 y más de 90 días.
- Gastos por categoría, propiedad y proveedor.
- SLA de mantenimiento y satisfacción.

Reportes pequeños se generan en línea; exportaciones grandes usan cola, almacenan el archivo y notifican cuando está listo.

## 9. Infraestructura y despliegue

- VPS administrado con EasyPanel: contenedores separados para Nginx, Laravel/PHP-FPM, Horizon, scheduler, PostgreSQL y Redis.
- SSL automático, health checks, rolling deployment y secretos fuera de la imagen.
- Horizon escala workers por colas `critical`, `payments`, `documents`, `notifications` y `exports`.
- Observabilidad: logs JSON correlacionados, métricas RED, trazas OpenTelemetry y alertas por SLO.
- CI: análisis estático, PHPUnit/Pest, pruebas de contrato OpenAPI, build front-end y migración de prueba.

## 10. Estrategia de pruebas

- Unitarias para cálculo de renta, impuestos, mora, prorrateo y permisos.
- Integración para jobs, webhooks, conciliación y generación de facturas.
- Feature tests por endpoint y rol.
- End-to-end para alta → contrato → factura → pago → recibo.
- Pruebas de aislamiento multiempresa y autorización como requisito de release.

## 11. Evolución recomendada

1. Firma electrónica, open banking y conciliación bancaria automática.
2. Portal de proveedores con presupuestos y órdenes de trabajo.
3. OCR para facturas de gasto y extracción asistida de contratos.
4. Índice de riesgo de mora explicable y con revisión humana.
5. Contabilidad de doble partida e integraciones con ERP.
6. IoT para consumos, cerraduras y mantenimiento predictivo.
7. Multi-moneda con tipo de cambio histórico y consolidación contable.
