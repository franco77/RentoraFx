"use client";

import { FormEvent, useState } from "react";
import { LoaderCircle, Save, Wrench, X } from "lucide-react";
import { ApiError } from "./api";
import type { ApiProperty, ApiTenant, TicketPayload } from "./api";

type TicketFormModalProps = {
  properties: ApiProperty[];
  tenants: ApiTenant[];
  isTenant: boolean;
  onClose: () => void;
  onSubmit: (payload: TicketPayload) => Promise<void>;
};

export default function TicketFormModal({
  properties,
  tenants,
  isTenant,
  onClose,
  onSubmit,
}: TicketFormModalProps) {
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState("");
  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setSubmitting(true);
    setError("");
    const form = new FormData(event.currentTarget);
    const payload: TicketPayload = {
      property_id: String(form.get("property_id") ?? ""),
      ...(isTenant ? {} : { tenant_id: String(form.get("tenant_id") ?? "") }),
      type: String(form.get("type")) as TicketPayload["type"],
      subject: String(form.get("subject") ?? "").trim(),
      description: String(form.get("description") ?? "").trim(),
      priority: String(form.get("priority")) as TicketPayload["priority"],
    };
    try {
      await onSubmit(payload);
    } catch (caught) {
      if (caught instanceof ApiError) {
        const validation = caught.body.errors ? Object.values(caught.body.errors).flat()[0] : null;
        setError(validation ?? caught.message);
      } else setError("No se pudo crear el ticket. Inténtalo de nuevo.");
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="modal-shell" role="dialog" aria-modal="true" aria-labelledby="ticket-modal-title">
      <button className="app-modal-backdrop" onClick={onClose} aria-label="Cerrar formulario" />
      <form className="property-modal ticket-modal" onSubmit={submit}>
        <div className="property-modal-head">
          <div className="property-modal-icon"><Wrench size={21} /></div>
          <div><span>NUEVA INCIDENCIA</span><h2 id="ticket-modal-title">Abrir un ticket</h2><p>Describe la incidencia para que el equipo pueda darle seguimiento.</p></div>
          <button type="button" onClick={onClose} aria-label="Cerrar"><X size={19} /></button>
        </div>
        {error && <div className="auth-error property-form-error">{error}</div>}
        <div className="property-form-grid">
          <div className="field-group field-span-2"><label htmlFor="ticket-property">Propiedad</label><select id="ticket-property" name="property_id" required><option value="">Selecciona una propiedad</option>{properties.map((property) => <option key={property.id} value={property.id}>{property.code} · {property.name}</option>)}</select></div>
          {!isTenant && <div className="field-group"><label htmlFor="ticket-tenant">Inquilino</label><select id="ticket-tenant" name="tenant_id" required><option value="">Selecciona un inquilino</option>{tenants.filter((tenant) => tenant.status === "active").map((tenant) => <option key={tenant.id} value={tenant.id}>{tenant.name}</option>)}</select></div>}
          <div className="field-group"><label htmlFor="ticket-type">Tipo</label><select id="ticket-type" name="type" defaultValue="maintenance"><option value="maintenance">Mantenimiento</option><option value="complaint">Queja</option><option value="suggestion">Sugerencia</option><option value="general">Consulta general</option></select></div>
          <div className="field-group"><label htmlFor="ticket-priority">Prioridad</label><select id="ticket-priority" name="priority" defaultValue="medium"><option value="low">Baja</option><option value="medium">Media</option><option value="high">Alta</option><option value="urgent">Urgente</option></select></div>
          <div className="field-group field-span-3"><label htmlFor="ticket-subject">Asunto</label><input id="ticket-subject" name="subject" maxLength={220} placeholder="Ej. Fuga de agua bajo el fregadero" required /></div>
          <div className="field-group field-span-3"><label htmlFor="ticket-description">Descripción</label><textarea id="ticket-description" name="description" rows={5} maxLength={5000} placeholder="Incluye los detalles que puedan ayudar a resolverlo." required /></div>
        </div>
        <div className="property-modal-actions"><button type="button" className="btn-cancel" onClick={onClose}>Cancelar</button><button type="submit" className="btn-save-property" disabled={submitting}>{submitting ? <LoaderCircle className="spin" size={17} /> : <Save size={17} />}{submitting ? "Creando…" : "Crear ticket"}</button></div>
      </form>
    </div>
  );
}
