"use client";

import { FormEvent, useEffect, useState } from "react";
import { LoaderCircle, PiggyBank, Save, Undo2, X } from "lucide-react";
import type { ApiContract, ApiDeposit, DepositMovementPayload } from "./api";
import { formatDate, formatMoney, methodLabels, todayKey } from "./billingLabels";

type DepositModalProps = {
  contract: ApiContract;
  canManage: boolean;
  onLoad: (contractId: string) => Promise<ApiDeposit>;
  onRecord: (contractId: string, payload: DepositMovementPayload) => Promise<ApiDeposit>;
  onVoid: (contractId: string, movementId: string) => Promise<ApiDeposit>;
  onClose: () => void;
};

const movementLabels: Record<ApiDeposit["movements"][number]["type"], string> = {
  received: "Cobro del depósito",
  deduction: "Deducción",
  returned: "Devolución al inquilino",
  transfer_in: "Traspaso desde el contrato anterior",
  transfer_out: "Traspaso a la renovación",
};

export default function DepositModal({ contract, canManage, onLoad, onRecord, onVoid, onClose }: DepositModalProps) {
  const [deposit, setDeposit] = useState<ApiDeposit | null>(null);
  const [type, setType] = useState<DepositMovementPayload["type"]>("received");
  const [working, setWorking] = useState<string | null>(null);
  const [error, setError] = useState("");
  const money = (minor: number) => formatMoney(minor, contract.currency);
  const limit = deposit ? (type === "received" ? deposit.pending_minor : deposit.held_minor) : 0;

  useEffect(() => {
    let active = true;
    onLoad(contract.id)
      .then((data) => {
        if (!active) return;
        setDeposit(data);
        setType(data.pending_minor > 0 ? "received" : "returned");
      })
      .catch((caught) => active && setError(caught instanceof Error ? caught.message : "No se pudo consultar el depósito."));
    return () => { active = false; };
    // Solo se carga al abrir: las operaciones ya devuelven el depósito actualizado.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [contract.id]);

  const run = async (key: string, action: () => Promise<ApiDeposit>) => {
    setWorking(key);
    setError("");
    try {
      setDeposit(await action());
      return true;
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "No se pudo completar la operación.");
      return false;
    } finally {
      setWorking(null);
    }
  };

  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const target = event.currentTarget;
    const form = new FormData(target);
    const saved = await run("record", () => onRecord(contract.id, {
      type,
      amount_minor: Math.round(Number(form.get("amount")) * 100),
      occurred_at: String(form.get("occurred_at")),
      method: type === "deduction" ? undefined : String(form.get("method")) as DepositMovementPayload["method"],
      notes: String(form.get("notes") ?? "").trim() || undefined,
    }));
    if (saved) target.reset();
  };

  return (
    <div className="modal-shell" role="dialog" aria-modal="true" aria-labelledby="deposit-title">
      <button className="app-modal-backdrop" onClick={onClose} aria-label="Cerrar depósito" />
      <section className="property-modal billing-modal">
        <div className="property-modal-head">
          <div className="property-modal-icon"><PiggyBank size={21} /></div>
          <div>
            <span>{contract.code}</span>
            <h2 id="deposit-title">Depósito del contrato</h2>
            <p>{contract.tenant.name}, {contract.property.name}</p>
          </div>
          <button type="button" onClick={onClose} aria-label="Cerrar"><X size={19} /></button>
        </div>
        {error && <div className="auth-error property-form-error" role="alert">{error}</div>}
        {!deposit ? (!error && <p className="billing-section billing-empty"><LoaderCircle className="spin" size={16} /> Consultando depósito…</p>) : (
          <>
            <dl className="billing-figures">
              <div><dt>Retenido ahora</dt><dd>{money(deposit.held_minor)}</dd></div>
              <div><dt>Pactado</dt><dd>{money(deposit.agreed_minor)}</dd></div>
              <div><dt>Pendiente de cobrar</dt><dd>{money(deposit.pending_minor)}</dd></div>
            </dl>
            {canManage && (
              <form className="billing-section billing-form" onSubmit={submit}>
                <h3>Registrar un movimiento</h3>
                <div className="field-group">
                  <label htmlFor="deposit-type">Movimiento</label>
                  <select id="deposit-type" value={type} onChange={(event) => setType(event.target.value as DepositMovementPayload["type"])}>
                    <option value="received">Cobro</option>
                    <option value="deduction">Deducción</option>
                    <option value="returned">Devolución</option>
                  </select>
                </div>
                <div className="field-group">
                  <label htmlFor="deposit-amount">Importe ({contract.currency})</label>
                  <input id="deposit-amount" name="amount" type="number" min="0.01" step="0.01" max={limit / 100} required disabled={limit === 0} />
                  <small>Máximo: {money(limit)}</small>
                </div>
                <div className="field-group">
                  <label htmlFor="deposit-date">Fecha</label>
                  <input id="deposit-date" name="occurred_at" type="date" defaultValue={todayKey()} max={todayKey()} required />
                </div>
                {type !== "deduction" && (
                  <div className="field-group">
                    <label htmlFor="deposit-method">Método</label>
                    <select id="deposit-method" name="method" defaultValue="bank_transfer">
                      {Object.entries(methodLabels).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                    </select>
                  </div>
                )}
                <div className="field-group billing-wide">
                  <label htmlFor="deposit-notes">{type === "deduction" ? "Motivo de la deducción" : "Notas"}</label>
                  <input id="deposit-notes" name="notes" maxLength={1000} required={type === "deduction"} />
                  <small>El inquilino podrá verlo en su contrato.</small>
                </div>
                <button className="btn-save-property" disabled={working !== null || limit === 0}>{working === "record" ? <LoaderCircle className="spin" size={16} /> : <Save size={16} />} Registrar movimiento</button>
              </form>
            )}
            <div className="billing-section">
              <h3>Movimientos</h3>
              {deposit.movements.length === 0 ? <p className="billing-empty">Aún no se ha registrado el cobro del depósito.</p> : (
                <ul className="billing-list">
                  {deposit.movements.map((movement) => {
                    const incoming = movement.type === "received" || movement.type === "transfer_in";
                    return (
                      <li key={movement.id} className={movement.voided_at ? "is-reversed" : ""}>
                        <span>
                          {movementLabels[movement.type]}, {formatDate(movement.occurred_at)}
                          {movement.voided_at && <small>Anulado</small>}
                          {movement.notes && <small>{movement.notes}</small>}
                        </span>
                        <strong>{incoming ? "" : "−"}{money(movement.amount_minor)}</strong>
                        {canManage && !movement.voided_at && !movement.type.startsWith("transfer") ? (
                          <button className="icon-action danger" disabled={working !== null} title="Anular movimiento" aria-label={`Anular ${movementLabels[movement.type]} de ${money(movement.amount_minor)}`} onClick={() => { if (window.confirm(`¿Anular este movimiento de ${money(movement.amount_minor)}?`)) void run(movement.id, () => onVoid(contract.id, movement.id)); }}>
                            {working === movement.id ? <LoaderCircle className="spin" size={15} /> : <Undo2 size={15} />}
                          </button>
                        ) : <i aria-hidden="true" />}
                      </li>
                    );
                  })}
                </ul>
              )}
            </div>
          </>
        )}
      </section>
    </div>
  );
}
