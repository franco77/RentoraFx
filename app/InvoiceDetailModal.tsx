"use client";

import { FormEvent, useEffect, useState } from "react";
import { Ban, Check, Download, LoaderCircle, Plus, ReceiptText, Send, Trash2, Undo2, X } from "lucide-react";
import type { ApiContract, ApiInvoice, FiscalActions, InvoiceChargePayload, PaymentReportPayload, TaxProfile } from "./api";
import { InvoiceElectronicSection } from "./ElectronicInvoicing";
import { amountStep } from "./regions";
import { describeTaxes, formatDate, formatMoney, methodLabels, todayKey } from "./billingLabels";

type InvoicePayment = NonNullable<ApiInvoice["payments"]>[number];

type InvoiceDetailModalProps = {
  invoice: ApiInvoice;
  contract: ApiContract;
  canManage: boolean;
  fiscal: FiscalActions;
  electronicInvoicing: { enabled: boolean; canIssue: boolean };
  onFiscalChange: () => Promise<void>;
  onAddCharge: (invoiceId: string, payload: InvoiceChargePayload) => Promise<void>;
  onRemoveCharge: (invoiceId: string, lineId: string) => Promise<void>;
  onReversePayment: (paymentId: string, reason: string) => Promise<void>;
  onReportPayment: (payload: PaymentReportPayload) => Promise<void>;
  onConfirmPayment: (paymentId: string) => Promise<void>;
  onRejectPayment: (paymentId: string, reason: string) => Promise<void>;
  onDownloadDocument: (documentId: string, name: string) => Promise<void>;
  onClose: () => void;
};

const paymentStatus: Record<InvoicePayment["status"], string> = {
  succeeded: "Confirmado",
  pending: "Por confirmar",
  failed: "No confirmado",
  refunded: "Reembolsado",
  voided: "Anulado",
};

export default function InvoiceDetailModal({ invoice, contract, canManage, fiscal, electronicInvoicing, onFiscalChange, onAddCharge, onRemoveCharge, onReversePayment, onReportPayment, onConfirmPayment, onRejectPayment, onDownloadDocument, onClose }: InvoiceDetailModalProps) {
  const [working, setWorking] = useState<string | null>(null);
  const [error, setError] = useState("");
  const [reversing, setReversing] = useState<InvoicePayment | null>(null);
  const [rejecting, setRejecting] = useState<InvoicePayment | null>(null);
  const [profiles, setProfiles] = useState<TaxProfile[]>([]);
  const [chargeTax, setChargeTax] = useState("");
  const money = (minor: number) => formatMoney(minor, invoice.currency);
  const lines = invoice.lines ?? [];
  const payments = invoice.payments ?? [];
  const overpaid = payments.filter((payment) => payment.status === "succeeded").reduce((sum, payment) => sum + payment.amount_minor, 0) - invoice.total_minor;
  const isOpen = invoice.status === "pending" || invoice.status === "overdue";
  const canCharge = canManage && isOpen;

  useEffect(() => {
    if (!canCharge) return;
    let active = true;
    // Si falla, el cargo se puede añadir igualmente con un porcentaje.
    fiscal.taxProfiles().then((loaded) => active && setProfiles(loaded.filter((profile) => profile.is_active))).catch(() => undefined);
    return () => { active = false; };
  }, [canCharge, fiscal]);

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
      ...(chargeTax ? { tax_profile_id: chargeTax } : { tax_rate: Number(form.get("tax_rate") || 0) }),
    }));
    if (saved) { target.reset(); setChargeTax(""); }
  };

  const report = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const file = form.get("file");
    await run("report", () => onReportPayment({
      invoice_id: invoice.id,
      amount_minor: Math.round(Number(form.get("amount")) * 100),
      paid_at: String(form.get("paid_at")),
      reference: String(form.get("reference") ?? "").trim() || undefined,
      file: file instanceof File && file.size > 0 ? file : undefined,
    }));
  };

  const reject = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!rejecting) return;
    const reason = String(new FormData(event.currentTarget).get("reason")).trim();
    if (await run("reject", () => onRejectPayment(rejecting.id, reason))) setRejecting(null);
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
                <span>{line.description}{line.taxes?.length ? <small>{money(line.unit_amount_minor)}{line.taxes.map((tax) => `, ${tax.kind === "withheld" ? "menos" : "más"} ${money(tax.amount_minor)} de ${describeTaxes([{ ...tax, kind: "added" }])}`)}</small> : Number(line.tax_rate) > 0 && <small>Incluye {Number(line.tax_rate)} % de impuesto</small>}</span>
                <strong>{money(line.total_minor)}</strong>
                {canManage && isOpen && line.type !== "rent" && !line.electronic_document_id ? (
                  <button className="icon-action danger" disabled={working !== null} title={line.type === "late_fee" ? "Condonar el recargo" : "Quitar el cargo"} aria-label={`${line.type === "late_fee" ? "Condonar" : "Quitar"} ${line.description}`} onClick={() => void run(line.id, () => onRemoveCharge(invoice.id, line.id))}>
                    {working === line.id ? <LoaderCircle className="spin" size={15} /> : <Trash2 size={15} />}
                  </button>
                ) : <i aria-hidden="true" />}
              </li>
            ))}
          </ul>
          <dl className="billing-totals">
            {(invoice.withheld_minor ?? 0) > 0 && <div><dt>Retenciones aplicadas</dt><dd>{money(-(invoice.withheld_minor ?? 0))}</dd></div>}
            <div><dt>{(invoice.withheld_minor ?? 0) > 0 ? "Total a pagar" : "Total"}</dt><dd>{money(invoice.total_minor)}</dd></div>
            <div><dt>Saldo pendiente</dt><dd className={invoice.balance_minor > 0 ? "text-danger" : ""}>{money(invoice.balance_minor)}</dd></div>
            {overpaid > 0 && <div><dt>Pagado de más, a devolver</dt><dd className="text-danger">{money(overpaid)}</dd></div>}
          </dl>
        </div>

        <InvoiceElectronicSection invoice={invoice} enabled={electronicInvoicing.enabled} canIssue={electronicInvoicing.canIssue} fiscal={fiscal} onChanged={onFiscalChange} />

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
              <input id="charge-amount" name="amount" type="number" min={amountStep(invoice.currency)} step={amountStep(invoice.currency)} required />
            </div>
            {profiles.length > 0 && (
              <div className="field-group">
                <label htmlFor="charge-tax-profile">Impuestos</label>
                <select id="charge-tax-profile" value={chargeTax} onChange={(event) => setChargeTax(event.target.value)}>
                  <option value="">Un solo porcentaje</option>
                  {profiles.map((profile) => <option key={profile.id} value={profile.id}>{profile.name}</option>)}
                </select>
              </div>
            )}
            {!chargeTax && (
              <div className="field-group">
                <label htmlFor="charge-tax">Impuesto (%)</label>
                <input id="charge-tax" name="tax_rate" type="number" min="0" max="100" step="0.01" defaultValue="0" />
              </div>
            )}
            <button className="btn-save-property" disabled={working !== null}>{working === "charge" ? <LoaderCircle className="spin" size={16} /> : <Plus size={16} />} Añadir cargo</button>
          </form>
        )}

        {!canManage && isOpen && !payments.some((payment) => payment.status === "pending") && (
          <form className="billing-section billing-form" onSubmit={report}>
            <h3>Comunicar un pago</h3>
            <p className="billing-empty billing-wide">Si ya pagaste por transferencia, avísalo aquí. El saldo se actualiza cuando lo confirmen.</p>
            <div className="field-group">
              <label htmlFor="report-amount">Importe ({invoice.currency})</label>
              <input id="report-amount" name="amount" type="number" min="0.01" step="0.01" max={invoice.balance_minor / 100} defaultValue={invoice.balance_minor / 100} required />
            </div>
            <div className="field-group">
              <label htmlFor="report-date">Fecha del pago</label>
              <input id="report-date" name="paid_at" type="date" defaultValue={todayKey()} max={todayKey()} required />
            </div>
            <div className="field-group">
              <label htmlFor="report-reference">Referencia</label>
              <input id="report-reference" name="reference" maxLength={160} />
            </div>
            <div className="field-group">
              <label htmlFor="report-file">Justificante (foto o PDF)</label>
              <input id="report-file" name="file" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" />
            </div>
            <button className="btn-save-property" disabled={working !== null}>{working === "report" ? <LoaderCircle className="spin" size={16} /> : <Send size={16} />} Comunicar pago</button>
          </form>
        )}

        <div className="billing-section">
          <h3>Pagos</h3>
          {payments.length === 0 ? <p className="billing-empty">Este recibo aún no tiene pagos.</p> : (
            <ul className="billing-list">
              {payments.map((payment) => (
                <li key={payment.id} className={payment.status === "succeeded" || payment.status === "pending" ? "" : "is-reversed"}>
                  <span>
                    {methodLabels[payment.method] ?? payment.method}, {formatDate(payment.paid_at)}
                    <small>{paymentStatus[payment.status]}{payment.reversal_reason ? `: ${payment.reversal_reason}` : ""}</small>
                    {payment.notes && <small>{payment.notes}</small>}
                    {payment.status === "pending" && payment.provider_reference && <small>Referencia: {payment.provider_reference}</small>}
                    {payment.documents?.map((document) => <button type="button" className="link-button billing-file" key={document.id} onClick={() => void run(document.id, () => onDownloadDocument(document.id, document.name))}><Download size={13} /> {document.name}</button>)}
                    {canManage && payment.status === "pending" && (
                      <span className="billing-review">
                        <button type="button" className="btn-save-property" disabled={working !== null} onClick={() => void run("confirm", () => onConfirmPayment(payment.id))}>{working === "confirm" ? <LoaderCircle className="spin" size={16} /> : <Check size={16} />} Confirmar pago</button>
                        <button type="button" className="btn-cancel" disabled={working !== null} onClick={() => { setError(""); setRejecting(payment); }}>Rechazar</button>
                      </span>
                    )}
                  </span>
                  <strong>{money(payment.amount_minor)}</strong>
                  {canManage && payment.status === "succeeded" ? (
                    <button className="icon-action danger" disabled={working !== null} title={isOnline(payment) ? "Reembolsar pago" : "Anular pago"} aria-label={`${isOnline(payment) ? "Reembolsar" : "Anular"} el pago de ${money(payment.amount_minor)}`} onClick={() => { setError(""); setReversing(payment); }}><Undo2 size={15} /></button>
                  ) : <i aria-hidden="true" />}
                </li>
              ))}
            </ul>
          )}
          {rejecting && (
            <form className="billing-confirm" onSubmit={reject}>
              <p>El saldo del recibo no cambia. El inquilino recibirá el motivo y podrá comunicar otro pago.</p>
              <div className="field-group">
                <label htmlFor="reject-reason">Motivo</label>
                <input id="reject-reason" name="reason" minLength={3} maxLength={500} placeholder="No aparece en el banco" required />
              </div>
              <div className="billing-confirm-actions">
                <button type="button" className="btn-cancel" onClick={() => setRejecting(null)}>Volver</button>
                <button className="btn-save-property billing-danger" disabled={working !== null}>{working === "reject" ? <LoaderCircle className="spin" size={16} /> : <Ban size={16} />} Rechazar pago</button>
              </div>
            </form>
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
