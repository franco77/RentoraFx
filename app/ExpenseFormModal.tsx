"use client";

import { FormEvent, useState } from "react";
import { LoaderCircle, Save, TrendingDown, X } from "lucide-react";
import { ApiError } from "./api";
import type { ApiExpense, ApiProperty, ApiSupplier, ExpensePayload } from "./api";

type ExpenseFormModalProps = {
  properties: ApiProperty[];
  suppliers: ApiSupplier[];
  currency: string;
  expense?: ApiExpense | null;
  onClose: () => void;
  onSubmit: (payload: ExpensePayload) => Promise<void>;
};

const categories = [
  ["maintenance", "Mantenimiento"],
  ["repair", "Reparación"],
  ["utilities", "Suministros"],
  ["insurance", "Seguro"],
  ["taxes", "Impuestos"],
  ["management", "Administración"],
  ["other", "Otro"],
];

export default function ExpenseFormModal({
  properties,
  suppliers,
  currency,
  expense,
  onClose,
  onSubmit,
}: ExpenseFormModalProps) {
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState("");
  const today = new Date().toISOString().slice(0, 10);

  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setSubmitting(true);
    setError("");
    const form = new FormData(event.currentTarget);
    const amount = Number(String(form.get("amount") ?? ""));
    const tax = Number(String(form.get("tax") ?? "0"));
    const payload: ExpensePayload = {
      property_id: String(form.get("property_id") ?? ""),
      category: String(form.get("category") ?? "maintenance"),
      description: String(form.get("description") ?? "").trim(),
      amount_minor: Math.round(amount * 100),
      tax_minor: Math.round(tax * 100),
      currency,
      incurred_at: String(form.get("incurred_at") ?? ""),
      vendor: String(form.get("vendor") ?? "").trim() || undefined,
      supplier_id: String(form.get("supplier_id") ?? "") || undefined,
      document_key: String(form.get("document_key") ?? "").trim() || undefined,
      deductible: form.get("deductible") === "on",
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
        setError("No se pudo guardar el gasto. Inténtalo de nuevo.");
      }
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="modal-shell" role="dialog" aria-modal="true" aria-labelledby="expense-modal-title">
      <button className="app-modal-backdrop" onClick={onClose} aria-label="Cerrar formulario" />
      <form className="property-modal payment-modal" onSubmit={submit}>
        <div className="property-modal-head">
          <div className="property-modal-icon expense-modal-icon"><TrendingDown size={21} /></div>
          <div>
            <span>{expense ? "EDITAR GASTO" : "REGISTRAR GASTO"}</span>
            <h2 id="expense-modal-title">{expense ? "Actualizar gasto" : "Nuevo gasto de propiedad"}</h2>
            <p>Se incorporará al flujo de caja de la propiedad.</p>
          </div>
          <button type="button" onClick={onClose} aria-label="Cerrar"><X size={19} /></button>
        </div>
        {error && <div className="auth-error property-form-error">{error}</div>}
        <div className="property-form-grid">
          <div className="field-group field-span-2">
            <label htmlFor="expense-property">Propiedad</label>
            <select id="expense-property" name="property_id" defaultValue={expense?.property.id ?? ""} required>
              <option value="">Selecciona una propiedad</option>
              {properties.map((property) => <option value={property.id} key={property.id}>{property.code} · {property.name}</option>)}
            </select>
          </div>
          <div className="field-group">
            <label htmlFor="expense-date">Fecha</label>
            <input id="expense-date" name="incurred_at" type="date" defaultValue={expense?.incurred_at.slice(0, 10) ?? today} required />
          </div>
          <div className="field-group">
            <label htmlFor="expense-category">Categoría</label>
            <select id="expense-category" name="category" defaultValue={expense?.category ?? "maintenance"}>
              {categories.map(([value, label]) => <option value={value} key={value}>{label}</option>)}
            </select>
          </div>
          <div className="field-group field-span-2">
            <label htmlFor="expense-description">Concepto</label>
            <input id="expense-description" name="description" maxLength={220} defaultValue={expense?.description ?? ""} placeholder="Ej. Reparación de caldera" required />
          </div>
          <div className="field-group">
            <label htmlFor="expense-vendor">Proveedor</label>
            <select id="expense-vendor" name="supplier_id" defaultValue={expense?.supplier?.id ?? ""}>
              <option value="">Proveedor no registrado</option>
              {suppliers.filter((supplier) => supplier.active || supplier.id === expense?.supplier?.id).map((supplier) => <option value={supplier.id} key={supplier.id}>{supplier.name}{supplier.category ? ` · ${supplier.category}` : ""}</option>)}
            </select>
          </div>
          <div className="field-group">
            <label htmlFor="expense-vendor-note">Nombre libre</label>
            <input id="expense-vendor-note" name="vendor" maxLength={160} defaultValue={expense?.vendor ?? ""} placeholder="Solo si no está registrado" />
          </div>
          <div className="field-group">
            <label htmlFor="expense-amount">Importe ({currency})</label>
            <input id="expense-amount" name="amount" type="number" min="0.01" step="0.01" defaultValue={expense ? expense.amount_minor / 100 : ""} required />
          </div>
          <div className="field-group">
            <label htmlFor="expense-tax">Impuestos incluidos</label>
            <input id="expense-tax" name="tax" type="number" min="0" step="0.01" defaultValue={expense ? expense.tax_minor / 100 : "0"} />
          </div>
          <div className="field-group">
            <label htmlFor="expense-document">Referencia de documento</label>
            <input id="expense-document" name="document_key" maxLength={2000} defaultValue={expense?.document_key ?? ""} placeholder="Factura o referencia" />
          </div>
          <label className="expense-deductible field-span-3">
            <input name="deductible" type="checkbox" defaultChecked={expense?.deductible ?? true} />
            <span>Gasto deducible fiscalmente</span>
          </label>
        </div>
        <div className="property-modal-actions">
          <button type="button" className="btn-cancel" onClick={onClose}>Cancelar</button>
          <button type="submit" className="btn-save-property" disabled={submitting || !properties.length}>
            {submitting ? <LoaderCircle className="spin" size={17} /> : <Save size={17} />}
            {submitting ? "Guardando…" : "Guardar gasto"}
          </button>
        </div>
      </form>
    </div>
  );
}
