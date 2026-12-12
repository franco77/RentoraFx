"use client";

import { FormEvent, useState } from "react";
import { LoaderCircle, Save, UserRound, X } from "lucide-react";
import { ApiError } from "./api";
import { countryOptions } from "./regions";
import type { ApiTenant, TenantPayload } from "./api";

/** Solo son sugerencias: cada país tiene los suyos y se puede escribir cualquiera. */
const documentTypes = ["DNI", "Pasaporte", "Cédula", "NIE", "NIF", "RFC", "CURP", "NIT", "RUT", "RUC", "CUIT", "CPF", "SSN"];
/** Códigos que guardaba la lista cerrada anterior. */
const documentTypeLabels: Record<string, string> = { PASSPORT: "Pasaporte", TAX_ID: "Identificación fiscal" };

type TenantFormModalProps = {
  tenant: ApiTenant | null;
  onClose: () => void;
  onSubmit: (payload: TenantPayload) => Promise<void>;
};

export default function TenantFormModal({
  tenant,
  onClose,
  onSubmit,
}: TenantFormModalProps) {
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState("");

  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setSubmitting(true);
    setError("");

    const form = new FormData(event.currentTarget);
    const text = (key: string) => String(form.get(key) ?? "").trim();
    const password = text("password");
    const documentNumber = text("document_number");
    const emergencyName = text("emergency_name");
    const emergencyPhone = text("emergency_phone");

    const payload: TenantPayload = {
      name: text("name"),
      email: text("email").toLowerCase(),
      phone: text("phone") || null,
      status: text("status") as TenantPayload["status"],
      preferred_channel: text(
        "preferred_channel",
      ) as TenantPayload["preferred_channel"],
      document_type: text("document_type") || null,
      emergency_contact:
        emergencyName || emergencyPhone
          ? { name: emergencyName, phone: emergencyPhone }
          : null,
      notes: text("notes") || null,
      legal_name: text("legal_name") || null,
      billing_address: text("billing_address") || null,
      billing_country: text("billing_country") || null,
      electronic_address: text("electronic_address").toUpperCase() || null,
      ...(password ? { password } : {}),
      ...(documentNumber ? { document_number: documentNumber } : {}),
    };

    try {
      await onSubmit(payload);
    } catch (caught) {
      if (caught instanceof ApiError) {
        const validation = caught.body.errors
          ? Object.values(caught.body.errors).flat()[0]
          : null;
        setError(validation ?? caught.message);
      } else {
        setError("No se pudo guardar el inquilino. Inténtalo de nuevo.");
      }
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div
      className="modal-shell"
      role="dialog"
      aria-modal="true"
      aria-labelledby="tenant-modal-title"
    >
      <button
        className="app-modal-backdrop"
        onClick={onClose}
        aria-label="Cerrar formulario"
      />
      <form className="property-modal tenant-modal" onSubmit={submit}>
        <div className="property-modal-head">
          <div className="property-modal-icon">
            <UserRound size={21} />
          </div>
          <div>
            <span>{tenant ? "EDITAR PERFIL" : "NUEVO INQUILINO"}</span>
            <h2 id="tenant-modal-title">
              {tenant ? tenant.name : "Registrar un inquilino"}
            </h2>
            <p>Contacto, acceso al portal y documentación personal.</p>
          </div>
          <button type="button" onClick={onClose} aria-label="Cerrar">
            <X size={19} />
          </button>
        </div>

        {error && <div className="auth-error property-form-error">{error}</div>}

        <div className="property-form-grid">
          <div className="field-group field-span-2">
            <label htmlFor="tenant-name">Nombre completo</label>
            <input
              id="tenant-name"
              name="name"
              defaultValue={tenant?.name}
              placeholder="Lucía Pérez"
              maxLength={160}
              required
            />
          </div>
          <div className="field-group">
            <label htmlFor="tenant-status">Estado</label>
            <select
              id="tenant-status"
              name="status"
              defaultValue={tenant?.status ?? "active"}
            >
              <option value="active">Activo</option>
              <option value="inactive">Archivado</option>
            </select>
          </div>
          <div className="field-group">
            <label htmlFor="tenant-email">Correo electrónico</label>
            <input
              id="tenant-email"
              name="email"
              type="email"
              defaultValue={tenant?.email}
              placeholder="inquilino@email.com"
              maxLength={255}
              required
            />
          </div>
          <div className="field-group">
            <label htmlFor="tenant-phone">Teléfono</label>
            <input
              id="tenant-phone"
              name="phone"
              type="tel"
              defaultValue={tenant?.phone ?? ""}
              placeholder="+34 600 000 000"
              maxLength={40}
            />
          </div>
          <div className="field-group">
            <label htmlFor="tenant-channel">Canal preferido</label>
            <select
              id="tenant-channel"
              name="preferred_channel"
              defaultValue={tenant?.profile.preferred_channel ?? "email"}
            >
              <option value="email">Email</option>
              <option value="whatsapp">WhatsApp</option>
              <option value="phone">Teléfono</option>
            </select>
          </div>
          <div className="field-group">
            <label htmlFor="tenant-document-type">Tipo de documento</label>
            <input
              id="tenant-document-type"
              name="document_type"
              list="tenant-document-types"
              defaultValue={documentTypeLabels[tenant?.profile.document_type ?? ""] ?? tenant?.profile.document_type ?? ""}
              placeholder="DNI, cédula, pasaporte…"
              maxLength={40}
            />
            <datalist id="tenant-document-types">{documentTypes.map((type) => <option key={type} value={type} />)}</datalist>
          </div>
          <div className="field-group">
            <label htmlFor="tenant-document">Número de documento</label>
            <input
              id="tenant-document"
              name="document_number"
              placeholder={
                tenant?.profile.document_number_masked ?? "12345678X"
              }
              maxLength={120}
            />
            {tenant && <small>Déjalo vacío para conservar el actual.</small>}
          </div>
          <div className="field-group">
            <label htmlFor="tenant-legal-name">Razón social</label>
            <input id="tenant-legal-name" name="legal_name" defaultValue={tenant?.legal_name ?? ""} maxLength={160} />
            <small>Solo si los recibos van a nombre de una empresa.</small>
          </div>
          <div className="field-group field-span-2">
            <label htmlFor="tenant-billing-address">Domicilio fiscal</label>
            <input id="tenant-billing-address" name="billing_address" defaultValue={tenant?.billing_address ?? ""} maxLength={500} />
            <small>Si lo dejas vacío no aparecerá en los documentos.</small>
          </div>
          <div className="field-group">
            <label htmlFor="tenant-billing-country">País fiscal</label>
            <select id="tenant-billing-country" name="billing_country" defaultValue={tenant?.billing_country ?? ""}>
              <option value="">El de la propiedad</option>
              {countryOptions(tenant?.billing_country).map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
            </select>
          </div>
          <div className="field-group">
            <label htmlFor="tenant-electronic-address">Dirección electrónica</label>
            <input id="tenant-electronic-address" name="electronic_address" defaultValue={tenant?.electronic_address ?? ""} maxLength={80} pattern="[A-Za-z0-9]{2,4}:\S+" title="Esquema, dos puntos e identificador" placeholder="0088:5790000436101" />
            <small>Solo para factura electrónica, si se exige.</small>
          </div>
          <div className="field-group">
            <label htmlFor="tenant-password">
              {tenant ? "Nueva contraseña" : "Contraseña inicial"}
            </label>
            <input
              id="tenant-password"
              name="password"
              type="password"
              autoComplete="new-password"
              minLength={8}
              required={!tenant}
            />
            <small>
              {tenant
                ? "Déjala vacía para mantener la contraseña."
                : "Mínimo 8 caracteres, con letras y números."}
            </small>
          </div>
          <div className="field-group">
            <label htmlFor="tenant-emergency-name">Contacto de emergencia</label>
            <input
              id="tenant-emergency-name"
              name="emergency_name"
              defaultValue={tenant?.profile.emergency_contact?.name ?? ""}
              placeholder="Nombre completo"
              maxLength={160}
            />
          </div>
          <div className="field-group">
            <label htmlFor="tenant-emergency-phone">Teléfono de emergencia</label>
            <input
              id="tenant-emergency-phone"
              name="emergency_phone"
              type="tel"
              defaultValue={tenant?.profile.emergency_contact?.phone ?? ""}
              placeholder="+34 600 000 000"
              maxLength={40}
            />
          </div>
          <div className="field-group field-span-3">
            <label htmlFor="tenant-notes">Notas internas</label>
            <textarea
              id="tenant-notes"
              name="notes"
              defaultValue={tenant?.profile.notes ?? ""}
              placeholder="Preferencias de contacto, observaciones o información útil..."
              maxLength={2000}
              rows={3}
            />
          </div>
        </div>

        <div className="property-modal-actions">
          <button type="button" className="btn-cancel" onClick={onClose}>
            Cancelar
          </button>
          <button
            type="submit"
            className="btn-save-property"
            disabled={submitting}
          >
            {submitting ? (
              <LoaderCircle className="spin" size={17} />
            ) : (
              <Save size={17} />
            )}
            {submitting
              ? "Guardando…"
              : tenant
                ? "Guardar cambios"
                : "Crear inquilino"}
          </button>
        </div>
      </form>
    </div>
  );
}
