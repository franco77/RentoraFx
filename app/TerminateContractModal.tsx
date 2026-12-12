"use client";

import { FormEvent, useEffect, useState } from "react";
import { CalendarX2, LoaderCircle, X } from "lucide-react";
import type { ApiContract, TerminationSettlement } from "./api";
import { formatDate, formatMoney, todayKey } from "./billingLabels";

type TerminateContractModalProps = {
  contract: ApiContract;
  onPreview: (contractId: string, lastDay: string) => Promise<TerminationSettlement>;
  onTerminate: (contractId: string, lastDay: string, reason: string) => Promise<void>;
  onClose: () => void;
};

type Preview = { day: string; settlement?: TerminationSettlement; error?: string };

export default function TerminateContractModal({ contract, onPreview, onTerminate, onClose }: TerminateContractModalProps) {
  const firstDay = contract.start_date.slice(0, 10);
  const limit = (contract.original_end_date ?? contract.end_date).slice(0, 10);
  const today = todayKey();
  const [lastDay, setLastDay] = useState(contract.terminated_on?.slice(0, 10) ?? (today < firstDay ? firstDay : today > limit ? limit : today));
  const [preview, setPreview] = useState<Preview | null>(null);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");
  const current = preview?.day === lastDay ? preview : null;
  const settlement = current?.settlement;
  const money = (minor: number) => formatMoney(minor, contract.currency);

  useEffect(() => {
    if (!lastDay) return;
    let active = true;
    onPreview(contract.id, lastDay)
      .then((result) => active && setPreview({ day: lastDay, settlement: result }))
      .catch((caught) => active && setPreview({ day: lastDay, error: caught instanceof Error ? caught.message : "No se pudo calcular la liquidación." }));
    return () => { active = false; };
    // El cálculo solo depende de la fecha elegida.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [contract.id, lastDay]);

  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const reason = String(new FormData(event.currentTarget).get("reason")).trim();
    setSaving(true);
    setError("");
    try {
      await onTerminate(contract.id, lastDay, reason);
      onClose();
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "No se pudo finalizar el contrato.");
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="modal-shell" role="dialog" aria-modal="true" aria-labelledby="terminate-title">
      <button className="app-modal-backdrop" onClick={onClose} aria-label="Cerrar finalización" />
      <section className="property-modal billing-modal">
        <div className="property-modal-head">
          <div className="property-modal-icon"><CalendarX2 size={21} /></div>
          <div>
            <span>{contract.code}</span>
            <h2 id="terminate-title">Finalizar contrato</h2>
            <p>{contract.tenant.name}, {contract.property.name}</p>
          </div>
          <button type="button" onClick={onClose} aria-label="Cerrar"><X size={19} /></button>
        </div>
        {(error || current?.error) && <div className="auth-error property-form-error" role="alert">{error || current?.error}</div>}
        <form onSubmit={submit}>
          <div className="billing-section billing-form">
            <div className="field-group">
              <label htmlFor="terminate-day">Último día de alquiler</label>
              <input id="terminate-day" type="date" min={firstDay} max={limit} value={lastDay} onChange={(event) => setLastDay(event.target.value)} required />
            </div>
            <div className="field-group">
              <label htmlFor="terminate-reason">Motivo</label>
              <input id="terminate-reason" name="reason" minLength={3} maxLength={500} defaultValue={contract.termination_reason ?? ""} required />
              <small>El inquilino no lo verá.</small>
            </div>
          </div>
          <div className="billing-section" aria-live="polite">
            <h3>Liquidación</h3>
            {settlement ? (
              <>
                <dl className="billing-figures billing-figures-inline">
                  <div><dt>Debe el inquilino</dt><dd>{money(settlement.pending_minor)}</dd></div>
                  <div><dt>A favor del inquilino</dt><dd>{money(settlement.credit_minor)}</dd></div>
                  <div><dt>Depósito retenido</dt><dd>{money(settlement.deposit_held_minor)}</dd></div>
                </dl>
                <ul className="billing-notes">
                  <li>El último mes se cobra solo por los días hasta el {formatDate(settlement.last_day)}.</li>
                  {settlement.cancelled_invoices > 0 && <li>{settlement.cancelled_invoices === 1 ? "Quedará anulado 1 recibo posterior." : `Quedarán anulados ${settlement.cancelled_invoices} recibos posteriores.`}</li>}
                  {settlement.credit_minor > 0 && <li>Devuelve al inquilino {money(settlement.credit_minor)} que pagó de más.</li>}
                  {settlement.deposit_held_minor > 0 && <li>Registra la devolución o las deducciones desde Depósito.</li>}
                  <li>{settlement.status === "terminated" ? "El contrato se cierra ahora y la propiedad queda disponible. No se puede reactivar." : "El contrato sigue activo hasta ese día y después se cierra solo."}</li>
                </ul>
              </>
            ) : !current?.error && <p className="billing-empty"><LoaderCircle className="spin" size={16} /> Calculando…</p>}
          </div>
          <div className="property-modal-actions">
            <button type="button" className="btn-cancel" onClick={onClose}>Volver</button>
            <button className="btn-save-property billing-danger" disabled={saving || !settlement}>{saving ? <LoaderCircle className="spin" size={16} /> : <CalendarX2 size={16} />} Finalizar contrato</button>
          </div>
        </form>
      </section>
    </div>
  );
}
