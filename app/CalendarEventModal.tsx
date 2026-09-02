"use client";

import { FormEvent, useState } from "react";
import { CalendarDays, LoaderCircle, Save, Trash2, X } from "lucide-react";
import { ApiError } from "./api";
import type { ApiCalendarEvent, ApiProperty, ApiTenant, CalendarEventPayload } from "./api";

type CalendarEventModalProps = {
  event?: ApiCalendarEvent | null;
  properties: ApiProperty[];
  tenants: ApiTenant[];
  onClose: () => void;
  onSubmit: (payload: CalendarEventPayload) => Promise<void>;
  onDelete?: () => Promise<void>;
};

const typeOptions = [
  ["inspection", "Inspección"],
  ["visit", "Visita"],
  ["maintenance", "Mantenimiento"],
  ["reminder", "Recordatorio"],
  ["other", "Otro"],
] as const;

function dateValue(value?: string | null) {
  return value ? new Date(value).toISOString().slice(0, 10) : new Date().toISOString().slice(0, 10);
}

function timeValue(value?: string | null) {
  return value ? new Date(value).toISOString().slice(11, 16) : "09:00";
}

export default function CalendarEventModal({
  event,
  properties,
  tenants,
  onClose,
  onSubmit,
  onDelete,
}: CalendarEventModalProps) {
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState("");
  const [visibility, setVisibility] = useState<"managers" | "tenant">(event?.visibility ?? "managers");
  const [allDay, setAllDay] = useState(event?.all_day ?? true);

  const submit = async (formEvent: FormEvent<HTMLFormElement>) => {
    formEvent.preventDefault();
    const form = new FormData(formEvent.currentTarget);
    const date = String(form.get("date") ?? "");
    const time = String(form.get("time") ?? "09:00");
    setSubmitting(true);
    setError("");
    try {
      await onSubmit({
        title: String(form.get("title") ?? "").trim(),
        description: String(form.get("description") ?? "").trim() || undefined,
        type: String(form.get("type") ?? "reminder") as CalendarEventPayload["type"],
        status: String(form.get("status") ?? "scheduled") as CalendarEventPayload["status"],
        visibility,
        color: String(form.get("color") ?? "").trim() || undefined,
        property_id: String(form.get("property_id") ?? "") || undefined,
        tenant_id: visibility === "tenant" ? String(form.get("tenant_id") ?? "") || undefined : undefined,
        starts_at: allDay ? `${date}T00:00:00` : `${date}T${time}:00`,
        all_day: allDay,
      });
    } catch (caught) {
      const validation = caught instanceof ApiError && caught.body.errors
        ? Object.values(caught.body.errors).flat()[0]
        : null;
      setError(validation ?? (caught instanceof ApiError ? caught.message : "No se pudo guardar el evento."));
    } finally {
      setSubmitting(false);
    }
  };

  const remove = async () => {
    if (!onDelete || !window.confirm("¿Eliminar este evento del calendario?")) return;
    setSubmitting(true);
    try {
      await onDelete();
    } catch {
      setError("No se pudo eliminar el evento.");
      setSubmitting(false);
    }
  };

  return (
    <div className="modal-shell" role="dialog" aria-modal="true" aria-labelledby="calendar-event-title">
      <button className="app-modal-backdrop" onClick={onClose} aria-label="Cerrar formulario" />
      <form className="property-modal payment-modal calendar-event-modal" onSubmit={submit}>
        <div className="property-modal-head">
          <div className="property-modal-icon calendar-modal-icon"><CalendarDays size={21} /></div>
          <div>
            <span>{event ? "EDITAR EVENTO" : "NUEVO EVENTO"}</span>
            <h2 id="calendar-event-title">{event ? "Actualizar agenda" : "Programar evento"}</h2>
            <p>Organiza visitas, inspecciones, mantenimientos y recordatorios.</p>
          </div>
          <button type="button" onClick={onClose} aria-label="Cerrar"><X size={19} /></button>
        </div>
        {error && <div className="auth-error property-form-error">{error}</div>}
        <div className="property-form-grid">
          <div className="field-group field-span-3">
            <label htmlFor="calendar-title">Título</label>
            <input id="calendar-title" name="title" maxLength={180} defaultValue={event?.title ?? ""} placeholder="Ej. Inspección semestral" required />
          </div>
          <div className="field-group">
            <label htmlFor="calendar-date">Fecha</label>
            <input id="calendar-date" name="date" type="date" defaultValue={dateValue(event?.starts_at)} required />
          </div>
          <div className="field-group">
            <label htmlFor="calendar-time">Hora</label>
            <input id="calendar-time" name="time" type="time" defaultValue={timeValue(event?.starts_at)} disabled={allDay} required={!allDay} />
          </div>
          <div className="field-group">
            <label htmlFor="calendar-type">Tipo</label>
            <select id="calendar-type" name="type" defaultValue={event?.type ?? "reminder"}>
              {typeOptions.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
            </select>
          </div>
          <div className="field-group field-span-2">
            <label htmlFor="calendar-property">Propiedad relacionada</label>
            <select id="calendar-property" name="property_id" defaultValue={event?.property?.id ?? ""}>
              <option value="">Sin propiedad específica</option>
              {properties.map((property) => <option value={property.id} key={property.id}>{property.code} · {property.name}</option>)}
            </select>
          </div>
          <div className="field-group">
            <label htmlFor="calendar-status">Estado</label>
            <select id="calendar-status" name="status" defaultValue={event?.status === "completed" || event?.status === "cancelled" ? event.status : "scheduled"}>
              <option value="scheduled">Programado</option>
              <option value="completed">Completado</option>
              <option value="cancelled">Cancelado</option>
            </select>
          </div>
          <div className="field-group field-span-3">
            <label htmlFor="calendar-description">Notas</label>
            <textarea id="calendar-description" name="description" rows={3} maxLength={3000} defaultValue={event?.description ?? ""} placeholder="Detalles y preparativos para el evento (opcional)" />
          </div>
          <div className="field-group">
            <label htmlFor="calendar-color">Color</label>
            <input id="calendar-color" name="color" type="color" defaultValue={event?.color ?? "#3874ff"} />
          </div>
          <label className="expense-deductible field-span-2">
            <input type="checkbox" checked={allDay} onChange={(input) => setAllDay(input.target.checked)} />
            <span>Evento de todo el día</span>
          </label>
          <div className="field-group field-span-3">
            <label htmlFor="calendar-visibility">Visibilidad</label>
            <select id="calendar-visibility" value={visibility} onChange={(input) => setVisibility(input.target.value as "managers" | "tenant")}>
              <option value="managers">Solo administración y propietarios</option>
              <option value="tenant">Compartir con un inquilino</option>
            </select>
          </div>
          {visibility === "tenant" && <div className="field-group field-span-3">
            <label htmlFor="calendar-tenant">Inquilino</label>
            <select id="calendar-tenant" name="tenant_id" defaultValue={event?.tenant?.id ?? ""} required>
              <option value="">Selecciona el inquilino que verá el evento</option>
              {tenants.map((tenant) => <option value={tenant.id} key={tenant.id}>{tenant.name} · {tenant.email}</option>)}
            </select>
          </div>}
        </div>
        <div className="property-modal-actions calendar-modal-actions">
          {event && onDelete ? <button type="button" className="btn-delete-calendar" onClick={() => void remove()} disabled={submitting}><Trash2 size={16} /> Eliminar</button> : <span />}
          <div><button type="button" className="btn-cancel" onClick={onClose}>Cancelar</button><button type="submit" className="btn-save-property" disabled={submitting}>{submitting ? <LoaderCircle className="spin" size={17} /> : <Save size={17} />}{submitting ? "Guardando…" : "Guardar evento"}</button></div>
        </div>
      </form>
    </div>
  );
}
