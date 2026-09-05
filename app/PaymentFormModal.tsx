"use client";

import { FormEvent, useMemo, useState } from "react";
import { CircleDollarSign, LoaderCircle, Save, X } from "lucide-react";
import { ApiError } from "./api";
import type { ApiContract, PaymentPayload } from "./api";

type OpenInvoice = {
  id: string;
  code: string;
  dueAt: string;
  balanceMinor: number;
  currency: string;
  tenant: string;
  property: string;
};

type PaymentFormModalProps = {
  contracts: ApiContract[];
  methods: Array<"cash" | "bank_transfer" | "card" | "direct_debit">;
  onClose: () => void;
  onSubmit: (payload: PaymentPayload) => Promise<void>;
};

const money = (minor: number, currency: string) =>
  new Intl.NumberFormat("es-ES", {
    style: "currency",
    currency,
    maximumFractionDigits: 2,
  }).format(minor / 100);

export default function PaymentFormModal({
  contracts,
  methods,
  onClose,
  onSubmit,
}: PaymentFormModalProps) {
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState("");
  const [invoiceId, setInvoiceId] = useState("");
  const invoices = useMemo<OpenInvoice[]>(
    () =>
      contracts.flatMap((contract) =>
        contract.invoices
          .filter((invoice) => invoice.balance_minor > 0)
          .map((invoice) => ({
            id: invoice.id,
            code: invoice.code,
            dueAt: invoice.due_at,
            balanceMinor: invoice.balance_minor,
            currency: invoice.currency,
            tenant: contract.tenant.name,
            property: contract.property.name,
          })),
      ),
    [contracts],
  );
  const selected = invoices.find((invoice) => invoice.id === invoiceId);

  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setSubmitting(true);
    setError("");
    const form = new FormData(event.currentTarget);
    const amount = Number(String(form.get("amount") ?? ""));
    const payload: PaymentPayload = {
      invoice_id: String(form.get("invoice_id") ?? ""),
      amount_minor: Math.round(amount * 100),
      method: String(form.get("method")) as PaymentPayload["method"],
      paid_at: String(form.get("paid_at") ?? "") || undefined,
      provider_reference:
        String(form.get("provider_reference") ?? "").trim() || undefined,
      notes: String(form.get("notes") ?? "").trim() || undefined,
      idempotency_key: crypto.randomUUID(),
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
        setError("No se pudo registrar el pago. Inténtalo de nuevo.");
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
      aria-labelledby="payment-modal-title"
    >
      <button
        className="app-modal-backdrop"
        onClick={onClose}
        aria-label="Cerrar formulario"
      />
      <form className="property-modal payment-modal" onSubmit={submit}>
        <div className="property-modal-head">
          <div className="property-modal-icon">
            <CircleDollarSign size={21} />
          </div>
          <div>
            <span>REGISTRAR COBRO</span>
            <h2 id="payment-modal-title">Aplicar un pago</h2>
            <p>El saldo del recibo se actualizará de forma inmediata.</p>
          </div>
          <button type="button" onClick={onClose} aria-label="Cerrar">
            <X size={19} />
          </button>
        </div>
        {error && <div className="auth-error property-form-error">{error}</div>}
        {!invoices.length && (
          <div className="table-action-error">
            No hay recibos pendientes de cobro.
          </div>
        )}
        <div className="property-form-grid">
          <div className="field-group field-span-3">
            <label htmlFor="payment-invoice">Recibo pendiente</label>
            <select
              id="payment-invoice"
              name="invoice_id"
              value={invoiceId}
              onChange={(event) => setInvoiceId(event.target.value)}
              required
              disabled={!invoices.length}
            >
              <option value="">Selecciona un recibo</option>
              {invoices.map((invoice) => (
                <option value={invoice.id} key={invoice.id}>
                  {invoice.code} · {invoice.tenant} · {invoice.property} · {money(invoice.balanceMinor, invoice.currency)}
                </option>
              ))}
            </select>
            {selected && (
              <small>
                Saldo actual: {money(selected.balanceMinor, selected.currency)} · vence {new Intl.DateTimeFormat("es-ES").format(new Date(`${selected.dueAt.slice(0, 10)}T00:00:00`))}
              </small>
            )}
          </div>
          <div className="field-group">
            <label htmlFor="payment-amount">Importe</label>
            <input
              id="payment-amount"
              name="amount"
              type="number"
              min="0.01"
              max={selected ? selected.balanceMinor / 100 : undefined}
              step="0.01"
              defaultValue={selected ? selected.balanceMinor / 100 : ""}
              key={selected?.id ?? "empty"}
              required
              disabled={!invoices.length}
            />
          </div>
          <div className="field-group">
            <label htmlFor="payment-method">Método</label>
            <select id="payment-method" name="method" defaultValue={methods[0]} disabled={!methods.length}>
              {{
                bank_transfer: "Transferencia",
                card: "Tarjeta",
                direct_debit: "Domiciliación",
                cash: "Efectivo",
              } && methods.map((method) => (
                <option value={method} key={method}>{{
                  bank_transfer: "Transferencia",
                  card: "Tarjeta",
                  direct_debit: "Domiciliación",
                  cash: "Efectivo",
                }[method]}</option>
              ))}
            </select>
          </div>
          <div className="field-group">
            <label htmlFor="payment-date">Fecha de pago</label>
            <input id="payment-date" name="paid_at" type="datetime-local" />
          </div>
          <div className="field-group field-span-2">
            <label htmlFor="payment-reference">Referencia bancaria</label>
            <input id="payment-reference" name="provider_reference" placeholder="TRX-2026-0001" maxLength={160} />
          </div>
          <div className="field-group field-span-3">
            <label htmlFor="payment-notes">Notas</label>
            <textarea id="payment-notes" name="notes" rows={3} placeholder="Observaciones internas del cobro." maxLength={2000} />
          </div>
        </div>
        <div className="property-modal-actions">
          <button type="button" className="btn-cancel" onClick={onClose}>Cancelar</button>
          <button type="submit" className="btn-save-property" disabled={submitting || !invoices.length}>
            {submitting ? <LoaderCircle className="spin" size={17} /> : <Save size={17} />}
            {submitting ? "Registrando…" : "Registrar pago"}
          </button>
        </div>
      </form>
    </div>
  );
}
