# Factura electrónica

Rentora genera cada factura y nota de crédito en UBL 2.1 y la entrega a un proveedor autorizado, que la firma y la presenta ante la administración de su país. Este documento describe esa entrega para quien tenga que conectar un proveedor.

Si el proveedor no puede recibir este formato, hace falta un adaptador: un servicio pequeño que traduzca entre Rentora y su API.

## Formatos

| Valor | Uso |
| --- | --- |
| `en16931` | Norma europea EN 16931. Admite un impuesto por concepto |
| `peppol` | Peppol BIS Billing 3.0. Exige la dirección electrónica de ambas partes |
| `ubl` | UBL 2.1 general. Admite varios impuestos por concepto y retenciones en `WithholdingTaxTotal` |

En los formatos europeos la retención no se resta de `PayableAmount`: se informa en `PaymentTerms`. En las notas de crédito, que no tienen un elemento para las retenciones, consulta los importes del JSON.

Los XML se han comprobado con el esquema oficial de UBL 2.1. Las reglas de negocio de EN 16931 y Peppol (Schematron) no se han ejecutado todavía: valida una factura y una nota de crédito en el entorno de pruebas del proveedor antes de usarlo en producción.

## Envío

Rentora hace un `POST` a la dirección configurada. Debe ser `https` y pública. No se siguen redirecciones y la respuesta debe llegar en 20 segundos.

| Cabecera | Contenido |
| --- | --- |
| `Authorization` | `Bearer` y la clave de acceso, si se ha configurado |
| `Idempotency-Key` | `{id}-{revision}`. Si se repite, devuelve el mismo resultado sin presentar el documento otra vez |
| `X-Rentora-Signature` | `t={segundos},v1={firma}` |

```json
{
  "id": "0198c1de-0000-7000-8000-000000000001",
  "revision": 1,
  "format": "en16931",
  "document": {
    "type": "invoice",
    "code": "REC-2026-00001",
    "issued_at": "2026-03-01",
    "due_at": "2026-03-05",
    "period": { "from": "2026-03-01", "to": "2026-03-31" },
    "currency": "EUR",
    "issuer": { "name": "Gestora S.L.", "tax_id": "B12345674", "address": "Gran Vía 1, Madrid", "email": null, "phone": null, "country": "ES", "electronic_address": null },
    "customer": { "name": "Cliente", "tax_id": "12345678Z", "address": null, "email": "cliente@example.com", "phone": null, "country": "ES", "electronic_address": null },
    "contract_code": "CTR-001",
    "property": { "name": "Local 1", "address_line": "Calle Mayor 1", "city": "Madrid", "region": null, "postal_code": null, "country": "ES" },
    "texts": { "title": null, "legal_text": null, "id_label": "NIF" },
    "note": null,
    "reason": null,
    "references": null,
    "lines": [
      {
        "line_id": "0198c1de-0000-7000-8000-000000000002",
        "type": "rent",
        "description": "Renta mensual",
        "base_minor": 100000,
        "taxes": [
          { "name": "IVA", "rate": 21, "kind": "added", "amount_minor": 21000 },
          { "name": "IRPF", "rate": 19, "kind": "withheld", "amount_minor": 19000 }
        ],
        "total_minor": 102000,
        "exemption": null
      }
    ],
    "totals": { "subtotal_minor": 100000, "tax_minor": 21000, "withheld_minor": 19000, "total_minor": 102000 }
  },
  "xml": "PD94bWwg…",
  "xml_sha256": "…"
}
```

- Los importes `*_minor` están multiplicados por 100 en todas las monedas, también en las que no usan decimales.
- `xml` es el documento UBL en base64 y `xml_sha256` su huella.
- Los impuestos `added` se suman a la base; los `withheld` son retenciones que se restan del total.
- Un concepto sin impuestos lleva `exemption` con `code` (`E` exento, `O` no sujeto, `Z` tipo cero, `AE` inversión del sujeto pasivo) y `reason`.
- En una nota de crédito (`credit_note`) los importes van en positivo, `reason` indica el motivo y `references` trae `code`, `issued_at`, `official_id` y `provider_reference` de la factura rectificada.

## Respuesta

```json
{ "status": "accepted", "reference": "P-1", "official_id": "CUFE…", "verification_url": "https://…", "message": null }
```

| Respuesta | Resultado en Rentora |
| --- | --- |
| 2xx con `status: accepted` | Aceptada. Es definitivo |
| 2xx con `status: rejected` | Rechazada. El documento se puede corregir y reenviar con el mismo número y otra `revision` |
| 2xx con otro `status` | Entregada, en espera de respuesta |
| 400 o 422 | Rechazada, con el texto de `message` |
| 408, 409, 425, 429, 5xx o sin conexión | Se reintenta a los 5 y 15 minutos, 1, 4, 12 y 24 horas. Después hay que reintentar a mano |
| Otro código | No se pudo enviar. Suele indicar una dirección o una clave incorrecta |

Una nota de crédito no se envía hasta que se acepta la factura que rectifica.

## Respuesta posterior

Si el proveedor no conoce el resultado al momento, lo comunica después con un `POST` a la dirección que aparece en los ajustes:

```
POST /api/v1/electronic-invoicing/callbacks/{organización}
X-Rentora-Signature: t=1772359200,v1=…

{ "id": "0198c1de-…", "revision": 1, "status": "accepted", "official_id": "…", "verification_url": "https://…" }
```

`status` puede ser `sent`, `accepted` o `rejected`. El primer resultado definitivo prevalece, y las respuestas a una revisión anterior se ignoran.

## Firma

Las dos direcciones usan la misma clave, que se crea en **Configuración → Fiscalidad → Factura electrónica** y se muestra una sola vez:

```
firma = HMAC-SHA256(clave, "{t}.{cuerpo tal como se envía}")   en hexadecimal
```

Comprueba la firma antes de interpretar el cuerpo. Rentora rechaza las que tienen más de 5 minutos de diferencia con su reloj; conviene que el proveedor haga lo mismo.

## Pruebas en local

Con `E_INVOICING_ALLOW_PRIVATE_HOSTS=true` la API acepta direcciones `http` y de la propia red. No lo actives en un servidor público.
