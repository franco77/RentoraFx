"use client";

import { FormEvent, useState } from "react";
import { LoaderCircle, Save, Wrench, X } from "lucide-react";
import { ApiError } from "./api";
import type { ApiSupplier, SupplierPayload } from "./api";

type SupplierFormModalProps = {
  supplier?: ApiSupplier | null;
  onClose: () => void;
  onSubmit: (payload: SupplierPayload) => Promise<void>;
};

const categories = ["Mantenimiento", "Reparaciones", "Limpieza", "Suministros", "Seguros", "Administración", "Otro"];

export default function SupplierFormModal({ supplier, onClose, onSubmit }: SupplierFormModalProps) {
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState("");

  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setSubmitting(true);
    setError("");
    const form = new FormData(event.currentTarget);
    const value = (key: string) => String(form.get(key) ?? "").trim() || undefined;
    try {
      await onSubmit({
        name: String(form.get("name") ?? "").trim(),
        category: value("category"), contact_name: value("contact_name"), email: value("email"),
        phone: value("phone"), tax_id: value("tax_id"), notes: value("notes"), active: form.get("active") === "on",
      });
    } catch (caught) {
      if (caught instanceof ApiError) {
        const validation = caught.body.errors ? Object.values(caught.body.errors).flat()[0] : null;
        setError(validation ?? caught.message);
      } else setError("No se pudo guardar el proveedor. Inténtalo de nuevo.");
    } finally { setSubmitting(false); }
  };

  return (
    <div className="modal-shell" role="dialog" aria-modal="true" aria-labelledby="supplier-modal-title">
      <button className="app-modal-backdrop" onClick={onClose} aria-label="Cerrar formulario" />
      <form className="property-modal payment-modal" onSubmit={submit}>
        <div className="property-modal-head">
          <div className="property-modal-icon expense-modal-icon"><Wrench size={21} /></div>
          <div><span>{supplier ? "EDITAR PROVEEDOR" : "DIRECTORIO DE PROVEEDORES"}</span><h2 id="supplier-modal-title">{supplier ? "Actualizar proveedor" : "Nuevo proveedor"}</h2><p>Centraliza los contactos para gastos e incidencias.</p></div>
          <button type="button" onClick={onClose} aria-label="Cerrar"><X size={19} /></button>
        </div>
        {error && <div className="auth-error property-form-error">{error}</div>}
        <div className="property-form-grid">
          <div className="field-group field-span-2"><label htmlFor="supplier-name">Empresa o profesional</label><input id="supplier-name" name="name" maxLength={160} defaultValue={supplier?.name ?? ""} required autoFocus /></div>
          <div className="field-group"><label htmlFor="supplier-category">Especialidad</label><select id="supplier-category" name="category" defaultValue={supplier?.category ?? ""}><option value="">Sin especificar</option>{categories.map((category) => <option value={category} key={category}>{category}</option>)}</select></div>
          <div className="field-group"><label htmlFor="supplier-contact">Persona de contacto</label><input id="supplier-contact" name="contact_name" maxLength={160} defaultValue={supplier?.contact_name ?? ""} /></div>
          <div className="field-group"><label htmlFor="supplier-email">Email</label><input id="supplier-email" name="email" type="email" maxLength={255} defaultValue={supplier?.email ?? ""} /></div>
          <div className="field-group"><label htmlFor="supplier-phone">Teléfono</label><input id="supplier-phone" name="phone" maxLength={40} defaultValue={supplier?.phone ?? ""} /></div>
          <div className="field-group field-span-2"><label htmlFor="supplier-tax-id">Identificación fiscal</label><input id="supplier-tax-id" name="tax_id" maxLength={80} defaultValue={supplier?.tax_id ?? ""} placeholder="NIF, CIF, RFC u otro" /></div>
          <div className="field-group field-span-3"><label htmlFor="supplier-notes">Notas internas</label><textarea id="supplier-notes" name="notes" maxLength={2000} defaultValue={supplier?.notes ?? ""} placeholder="Horario, condiciones, servicios contratados..." /></div>
          <label className="expense-deductible field-span-3"><input name="active" type="checkbox" defaultChecked={supplier?.active ?? true} /><span>Proveedor activo y disponible para nuevos gastos</span></label>
        </div>
        <div className="property-modal-actions"><button type="button" className="btn-cancel" onClick={onClose}>Cancelar</button><button type="submit" className="btn-save-property" disabled={submitting}>{submitting ? <LoaderCircle className="spin" size={17} /> : <Save size={17} />}{submitting ? "Guardando…" : "Guardar proveedor"}</button></div>
      </form>
    </div>
  );
}
