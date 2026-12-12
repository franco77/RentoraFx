"use client";

import { FormEvent, useState } from "react";
import { LoaderCircle, Save, Trash2, TrendingUp, X } from "lucide-react";
import type { ApiContract, RentAdjustmentPayload } from "./api";
import { formatDate, formatMoney } from "./billingLabels";

type RentAdjustmentModalProps = {
  contract: ApiContract;
  onAdd: (contractId: string, payload: RentAdjustmentPayload) => Promise<void>;
  onRemove: (contractId: string, adjustmentId: string) => Promise<void>;
  onClose: () => void;
};

const nextMonth = (value: string) => {
  const [year, month] = value.slice(0, 7).split("-").map(Number);
  return month === 12 ? `${year + 1}-01-01` : `${year}-${String(month + 1).padStart(2, "0")}-01`;
};
const monthLabel = (value: string) => new Intl.DateTimeFormat("es-ES", { month: "long", year: "numeric" }).format(new Date(`${value}T00:00:00`));

/** Meses en los que puede empezar una renta nueva: sin recibos y posteriores a la última actualización. */
function availableMonths(contract: ApiContract) {
  const used = [
    contract.start_date,
    ...contract.invoices.filter((invoice) => invoice.status !== "cancelled").map((invoice) => invoice.period),
    ...contract.rent_adjustments.map((adjustment) => adjustment.effective_from),
  ].map((value) => value.slice(0, 10)).sort();
  const months: string[] = [];
  for (let month = nextMonth(used[used.length - 1]); month <= contract.end_date.slice(0, 10); month = nextMonth(month)) months.push(month);
  return months;
}

export default function RentAdjustmentModal({ contract, onAdd, onRemove, onClose }: RentAdjustmentModalProps) {
  const [mode, setMode] = useState<"percentage" | "amount">("percentage");
  const [value, setValue] = useState("");
  const [working, setWorking] = useState<string | null>(null);
  const [error, setError] = useState("");
  const money = (minor: number) => formatMoney(minor, contract.currency);
  const months = availableMonths(contract);
  const adjustments = contract.rent_adjustments;
  const last = adjustments[adjustments.length - 1];
  const base = last?.new_rent_minor ?? contract.monthly_rent_minor;
  const numeric = Number(value);
  const nextRent = mode === "percentage" ? Math.round(base * (1 + numeric / 100)) : Math.round(numeric * 100);
  const isBilled = (from: string) => contract.invoices.some((invoice) => invoice.status !== "cancelled" && invoice.period.slice(0, 10) >= from.slice(0, 10));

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

  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const target = event.currentTarget;
    const form = new FormData(target);
    const saved = await run("add", () => onAdd(contract.id, {
      effective_from: String(form.get("effective_from")),
      ...(mode === "percentage" ? { percentage: numeric } : { new_rent_minor: nextRent }),
      notes: String(form.get("notes") ?? "").trim() || undefined,
    }));
    if (saved) {
      target.reset();
      setValue("");
    }
  };

  return (
    <div className="modal-shell" role="dialog" aria-modal="true" aria-labelledby="rent-title">
      <button className="app-modal-backdrop" onClick={onClose} aria-label="Cerrar actualización de renta" />
      <section className="property-modal billing-modal">
        <div className="property-modal-head">
          <div className="property-modal-icon"><TrendingUp size={21} /></div>
          <div>
            <span>{contract.code}</span>
            <h2 id="rent-title">Actualizar la renta</h2>
            <p>{contract.tenant.name}, {contract.property.name}. Renta actual: {money(contract.monthly_rent_minor)}.</p>
          </div>
          <button type="button" onClick={onClose} aria-label="Cerrar"><X size={19} /></button>
        </div>
        {error && <div className="auth-error property-form-error" role="alert">{error}</div>}
        {months.length === 0 ? (
          <p className="billing-section billing-empty">No quedan meses sin recibos en este contrato. Crea una renovación para fijar la renta nueva.</p>
        ) : (
          <form className="billing-section billing-form" onSubmit={submit}>
            <div className="field-group">
              <label htmlFor="rent-from">Primer mes con la renta nueva</label>
              <select id="rent-from" name="effective_from" key={months[0]} defaultValue={months[0]}>
                {months.map((month) => <option key={month} value={month}>{monthLabel(month)}</option>)}
              </select>
            </div>
            <div className="field-group">
              <label htmlFor="rent-mode">Calcular por</label>
              <select id="rent-mode" value={mode} onChange={(event) => { setMode(event.target.value as typeof mode); setValue(""); }}>
                <option value="percentage">Porcentaje</option>
                <option value="amount">Importe final</option>
              </select>
            </div>
            <div className="field-group">
              <label htmlFor="rent-value">{mode === "percentage" ? "Variación (%)" : `Renta nueva (${contract.currency})`}</label>
              <input id="rent-value" type="number" step={mode === "percentage" ? "0.001" : "0.01"} min={mode === "percentage" ? "-50" : "0.01"} max={mode === "percentage" ? "100" : undefined} value={value} onChange={(event) => setValue(event.target.value)} required />
              <small aria-live="polite">{value && nextRent > 0 ? `De ${money(base)} a ${money(nextRent)} al mes` : "Usa un valor negativo para bajarla."}</small>
            </div>
            <div className="field-group">
              <label htmlFor="rent-notes">Índice o nota interna</label>
              <input id="rent-notes" name="notes" maxLength={500} placeholder="IPC de noviembre" />
            </div>
            <button className="btn-save-property" disabled={working !== null || !value || nextRent < 1 || nextRent === base}>{working === "add" ? <LoaderCircle className="spin" size={16} /> : <Save size={16} />} Programar y avisar al inquilino</button>
          </form>
        )}
        <div className="billing-section">
          <h3>Historial</h3>
          {adjustments.length === 0 ? <p className="billing-empty">La renta no ha cambiado desde el inicio del contrato.</p> : (
            <ul className="billing-list">
              {[...adjustments].reverse().map((item) => (
                <li key={item.id}>
                  <span>
                    Desde el {formatDate(item.effective_from)}
                    <small>Antes {money(item.previous_rent_minor)}{item.percentage ? `, ${Number(item.percentage).toLocaleString("es-ES")} %` : ""}</small>
                    {item.notes && <small>{item.notes}</small>}
                  </span>
                  <strong>{money(item.new_rent_minor)}</strong>
                  {item.id === last.id && !isBilled(item.effective_from) ? (
                    <button className="icon-action danger" disabled={working !== null} title="Quitar esta actualización" aria-label={`Quitar la actualización del ${formatDate(item.effective_from)}`} onClick={() => { if (window.confirm("¿Quitar esta actualización de renta?")) void run(item.id, () => onRemove(contract.id, item.id)); }}>
                      {working === item.id ? <LoaderCircle className="spin" size={15} /> : <Trash2 size={15} />}
                    </button>
                  ) : <i aria-hidden="true" />}
                </li>
              ))}
            </ul>
          )}
        </div>
      </section>
    </div>
  );
}
