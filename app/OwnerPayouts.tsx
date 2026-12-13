"use client";

import { FormEvent, useState } from "react";
import { HandCoins, LoaderCircle, Save, Undo2 } from "lucide-react";
import type { OwnerPayoutPayload, OwnerStatement } from "./api";
import { formatDate, formatMoney, methodLabels, todayKey } from "./billingLabels";

type OwnerPayoutsProps = {
  statement: OwnerStatement;
  canManage: boolean;
  onRecord: (payload: OwnerPayoutPayload) => Promise<void>;
  onVoid: (payoutId: string) => Promise<void>;
};

/** Lo pagado al propietario por una liquidación y lo que falta, con el saldo de meses anteriores. */
export default function OwnerPayouts({ statement, canManage, onRecord, onVoid }: OwnerPayoutsProps) {
  const [formOpen, setFormOpen] = useState(false);
  const [working, setWorking] = useState("");
  const [error, setError] = useState("");
  const money = (minor: number) => formatMoney(minor, statement.currency);
  const { previous_minor: previous, paid_minor: paid, settled_later_minor: later, pending_minor: pending } = statement.settlement;

  const run = async (key: string, action: () => Promise<void>) => {
    setWorking(key);
    setError("");
    try {
      await action();
      setFormOpen(false);
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "No se pudo completar la operación.");
    } finally {
      setWorking("");
    }
  };

  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const text = (name: string) => String(form.get(name) ?? "").trim();
    void run("record", () => onRecord({
      month: statement.month,
      owner_id: statement.owner.id,
      amount_minor: Math.round(Number(text("amount")) * 100),
      paid_at: text("paid_at"),
      method: text("method") as OwnerPayoutPayload["method"],
      reference: text("reference") || null,
      notes: text("notes") || null,
    }));
  };

  return (
    <div className="billing-section owner-payouts">
      <dl className="billing-figures billing-figures-inline">
        {previous !== 0 && <div><dt>Saldo de meses anteriores</dt><dd>{money(previous)}</dd></div>}
        <div><dt>Pagado</dt><dd>{money(paid)}</dd></div>
        <div><dt>{pending < 0 ? "El propietario debe" : "Pendiente de pagar"}</dt><dd>{money(Math.abs(pending))}</dd></div>
      </dl>
      {later > 0 && <p className="billing-empty">Además, {money(later)} se incluyeron en pagos de meses posteriores.</p>}
      {error && <div className="table-action-error" role="alert">{error}</div>}
      {statement.payouts.length > 0 && (
        <ul className="billing-list">
          {statement.payouts.map((payout) => (
            <li key={payout.id} className={payout.voided_at ? "is-reversed" : ""}>
              <span>
                {methodLabels[payout.method] ?? payout.method}, {formatDate(payout.paid_at)}
                {payout.voided_at && <small>Anulado</small>}
                {payout.reference && <small>Referencia: {payout.reference}</small>}
                {payout.notes && <small>{payout.notes}</small>}
              </span>
              <strong>{money(payout.amount_minor)}</strong>
              {canManage && !payout.voided_at ? (
                <button type="button" className="icon-action danger" title="Anular pago" aria-label={`Anular el pago de ${money(payout.amount_minor)}`} disabled={working !== ""} onClick={() => { if (window.confirm(`¿Anular este pago de ${money(payout.amount_minor)}? El importe volverá a estar pendiente.`)) void run(payout.id, () => onVoid(payout.id)); }}>
                  {working === payout.id ? <LoaderCircle className="spin" size={15} /> : <Undo2 size={15} />}
                </button>
              ) : <i aria-hidden="true" />}
            </li>
          ))}
        </ul>
      )}
      {canManage && pending > 0 && !formOpen && <button type="button" className="btn-outline-finance" onClick={() => setFormOpen(true)}><HandCoins size={15} /> Registrar pago al propietario</button>}
      {canManage && formOpen && (
        <form className="billing-form" onSubmit={submit}>
          <div className="field-group">
            <label htmlFor="payout-amount">Importe ({statement.currency})</label>
            <input id="payout-amount" name="amount" type="number" min="0.01" step="0.01" max={pending / 100} defaultValue={pending / 100} required />
          </div>
          <div className="field-group">
            <label htmlFor="payout-date">Fecha del pago</label>
            <input id="payout-date" name="paid_at" type="date" defaultValue={todayKey()} max={todayKey()} required />
          </div>
          <div className="field-group">
            <label htmlFor="payout-method">Método</label>
            <select id="payout-method" name="method" defaultValue="bank_transfer">{Object.entries(methodLabels).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select>
          </div>
          <div className="field-group">
            <label htmlFor="payout-reference">Referencia</label>
            <input id="payout-reference" name="reference" maxLength={160} />
          </div>
          <div className="field-group billing-wide">
            <label htmlFor="payout-notes">Notas</label>
            <input id="payout-notes" name="notes" maxLength={1000} />
            <small>Rentora anota el pago y avisa al propietario por correo; no mueve el dinero. La comisión de lo liquidado queda fijada.</small>
          </div>
          <div className="billing-wide billing-confirm-actions">
            <button type="button" className="btn-cancel" onClick={() => setFormOpen(false)}>Cancelar</button>
            <button className="btn-save-property" disabled={working !== ""}>{working === "record" ? <LoaderCircle className="spin" size={16} /> : <Save size={16} />} Registrar pago</button>
          </div>
        </form>
      )}
    </div>
  );
}
