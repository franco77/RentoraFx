"use client";

import { FormEvent, useState } from "react";
import { LoaderCircle, Plus, ReceiptText, Trash2, Undo2, X } from "lucide-react";
import type { ApiContract, ApiInvoice, InvoiceChargePayload } from "./api";
import { formatDate, formatMoney, methodLabels } from "./billingLabels";

type InvoicePayment = NonNullable<ApiInvoice["payments"]>[number];

type InvoiceDetailModalProps = {
  invoice: ApiInvoice;
  contract: ApiContract;
  canManage: boolean;
  onAddCharge: (invoiceId: string, payload: InvoiceChargePayload) => Promise<void>;
  onRemoveCharge: (invoiceId: string, lineId: string) => Promise<void>;
  onReversePayment: (paymentId: string, reason: string) => Promise<void>;
  onClose: () => void;
};

const paymentStatus: Record<InvoicePayment["status"], string> = {
  succeeded: "Confirmado",
  pending: "Pendiente",
  failed: "Fallido",
  refunded: "Reembolsado",
  voided: "Anulado",
};

export default function InvoiceDetailModal({ invoice, contract, canManage, onAddCharge, onRemoveCharge, onReversePayment, onClose }: InvoiceDetailModalProps) {
  const [working, setWorking] = useState<string | null>(null);
  const [error, setError] = useState("");
  const [reversing, setReversing] = useState<InvoicePayment | null>(null);
  const money = (minor: number) => formatMoney(minor, invoice.currency);
  const lines = invoice.lines ?? [];
  const payments = invoice.payments ?? [];
  const isOpen = invoice.status === "pending" || invoice.status === "overdue";
  const isOnline = (payment: InvoicePayment) => payment.provider === "stripe" || payment.provider === "mercado_pago";

  const run = async (key: string, action: () => Promise<void>) => {
    setWorking(key);
    setError("");
    try {
      await action();
      return true;
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "No se pudo completar la operación.");
      return false;
    } finally {
      setWorking(null);
    }
  };

  const addCharge = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const target = event.currentTarget;
    const form = new FormData(target);
    const saved = await run("charge", () => onAddCharge(invoice.id, {
      type: String(form.get("type")) as InvoiceChargePayload["type"],
      description: String(form.get("description")).trim(),
      amount_minor: Math.round(Number(form.get("amount")) * 100),
      tax_rate: Number(form.get("tax_rate") || 0),
    }));
    if (saved) target.reset();
  };

  const reverse = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!reversing) return;
    const reason = String(new FormData(event.currentTarget).get("reason")).trim();
    if (await run("reverse", () => onReversePayment(reversing.id, reason))) setReversing(null);
  };

  return (
    <div className="modal-shell" role="dialog" aria-modal="true" aria-labelledby="invoice-detail-title">
      <button className="app-modal-backdrop" onClick={onClose} aria-label="Cerrar detalle del recibo" />
      <section className="property-modal billing-modal">
        <div className="property-modal-head">
          <div className="property-modal-icon"><ReceiptText size={21} /></div>
          <div>
            <span>{invoice.code}</span>
            <h2 id="invoice-detail-title">Detalle del recibo</h2>
            <p>{contract.tenant.name}, {contract.property.name}. Vence el {formatDate(invoice.due_at)}.</p>
          </div>
          <button type="button" onClick={onClose} aria-label="Cerrar"><X size={19} /></button>
        </div>
        {error && <div className="auth-error property-form-error" role="alert">{error}</div>}

        <div className="billing-section">
          <h3>Conceptos</h3>
          <ul className="billing-list">
            {lines.map((line) => (
              <li key={line.id}>
                <span>{line.description}{Number(line.tax_rate) > 0 && <small>Incluye {Number(line.tax_rate)} % de impuesto</small>}</span>
                <strong>{money(line.total_minor)}</strong>
                {canManage && isOpen && line.type !== "rent" ? (
                  <button className="icon-action danger" disabled={working !== null} title={line.type === "late_fee" ? "Condonar el recargo" : "Quitar el cargo"} aria-label={`${line.type === "late_fee" ? "Condonar" : "Quitar"} ${line.description}`} onClick={() => void run(line.id, () => onRemoveCharge(invoice.id, line.id))}>
                    {working === line.id ? <LoaderCircle className="spin" size={15} /> : <Trash2 size={15} />}
                  </button>
                ) : <i aria-hidden="true" />}
              </li>
            ))}
          </ul>
          <dl className="billing-totals">
            <div><dt>Total</dt><dd>{money(invoice.total_minor)}</dd></div>
            <div><dt>Saldo pendiente</dt><dd className={invoice.balance_minor > 0 ? "text-danger" : ""}>{money(invoice.balance_minor)}</dd></div>
          </dl>
        </div>

        {canManage && isOpen && (
          <form className="billing-section billing-form" onSubmit={addCharge}>
            <h3>Añadir un cargo</h3>
            <div className="field-group billing-wide">
              <label htmlFor="charge-description">Concepto</label>
              <input id="charge-description" name="description" maxLength={220} placeholder="Agua de junio" required />
            </div>
            <div className="field-group">
              <label htmlFor="charge-type">Tipo</label>
              <select id="charge-type" name="type" defaultValue="utilities">
                <option value="utilities">Suministros</option>
                <option value="community">Comunidad</option>
                <option value="repair">Reparación</option>
                <option value="other">Otro</option>
              </select>
            </div>
            <div className="field-group">
              <label htmlFor="charge-amount">Importe ({invoice.currency})</label>
              <input id="charge-amount" name="amount" type="number" min="0.01" step="0.01" required />
            </div>
            <div className="field-group">
              <label htmlFor="charge-tax">Impuesto (%)</label>
              <input id="charge-tax" name="tax_rate" type="number" min="0" max="100" step="0.01" defaultValue="0" />
            </div>
            <button className="btn-save-property" disabled={working !== null}>{working === "charge" ? <LoaderCircle className="spin" size={16} /> : <Plus size={16} />} Añadir cargo</button>
          </form>
        )}

        <div className="billing-section">
          <h3>Pagos</h3>
          {payments.length === 0 ? <p className="billing-empty">Este recibo aún no tiene pagos.</p> : (
            <ul className="billing-list">
              {payments.map((payment) => (
                <li key={payment.id} className={payment.status === "succeeded" ? "" : "is-reversed"}>
                  <span>
                    {methodLabels[payment.method] ?? payment.method}, {formatDate(payment.paid_at)}
                    <small>{paymentStatus[payment.status]}{payment.reversal_reason ? `: ${payment.reversal_reason}` : ""}</small>
                    {payment.notes && <small>{payment.notes}</small>}
                  </span>
                  <strong>{money(payment.amount_minor)}</strong>
                  {canManage && payment.status === "succeeded" ? (
                    <button className="icon-action danger" disabled={working !== null} title={isOnline(payment) ? "Reembolsar pago" : "Anular pago"} aria-label={`${isOnline(payment) ? "Reembolsar" : "Anular"} el pago de ${money(payment.amount_minor)}`} onClick={() => { setError(""); setReversing(payment); }}><Undo2 size={15} /></button>
                  ) : <i aria-hidden="true" />}
                </li>
              ))}
            </ul>
          )}
          {reversing && (
            <form className="billing-confirm" onSubmit={reverse}>
              <p>
                {isOnline(reversing)
                  ? `Se devolverán ${money(reversing.amount_minor)} al inquilino a través de la pasarela. No se puede deshacer.`
                  : `El pago de ${money(reversing.amount_minor)} quedará anulado y el saldo del recibo volverá a estar pendiente.`}
              </p>
              <div className="field-group">
                <label htmlFor="reversal-reason">Motivo</label>
                <input id="reversal-reason" name="reason" minLength={3} maxLength={500} required />
                <small>El inquilino podrá verlo en su recibo.</small>
              </div>
              <div className="billing-confirm-actions">
                <button type="button" className="btn-cancel" onClick={() => setReversing(null)}>Volver</button>
                <button className="btn-save-property billing-danger" disabled={working !== null}>{working === "reverse" ? <LoaderCircle className="spin" size={16} /> : <Undo2 size={16} />} {isOnline(reversing) ? "Reembolsar pago" : "Anular pago"}</button>
              </div>
            </form>
          )}
        </div>
      </section>
    </div>
  );
}
