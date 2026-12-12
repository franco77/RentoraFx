"use client";

import { useEffect, useState } from "react";
import { Download, LoaderCircle, ReceiptText } from "lucide-react";
import { apiErrorMessage } from "./api";
import type { ApiProperty, AuthUser, FiscalActions, TaxReport } from "./api";
import { formatMoney, todayKey } from "./billingLabels";

const kinds = { added: "Cobrado en los recibos", withheld: "Retención del inquilino", none: "Conceptos exentos" };

/** Trimestre natural en curso. Las fechas se pueden cambiar: no todos los países declaran igual. */
function currentQuarter() {
  const [year, month] = todayKey().split("-").map(Number);
  const first = Math.floor((month - 1) / 3) * 3;
  const key = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;
  return { from: key(new Date(year, first, 1)), to: key(new Date(year, first + 3, 0)) };
}

type TaxReportPanelProps = {
  user: AuthUser;
  properties: ApiProperty[] | null;
  fiscal: FiscalActions;
};

export default function TaxReportPanel({ user, properties, fiscal }: TaxReportPanelProps) {
  const isAdmin = user.role === "admin";
  const owners = [...new Map((properties ?? []).flatMap((property) => property.owner ? [[property.owner.id, property.owner] as const] : [])).values()]
    .sort((left, right) => left.name.localeCompare(right.name, "es"));
  const [period, setPeriod] = useState(currentQuarter);
  const [ownerId, setOwnerId] = useState("");
  const valid = Boolean(period.from && period.to && period.from <= period.to);
  const key = `${period.from}:${period.to}:${ownerId}`;
  const [result, setResult] = useState<{ key: string; report?: TaxReport; error?: string } | null>(null);
  const [downloading, setDownloading] = useState(false);
  const [downloadError, setDownloadError] = useState("");
  const current = result?.key === key ? result : null;
  const report = current?.report;

  useEffect(() => {
    if (!valid) return;
    let active = true;
    const [from, to, owner] = key.split(":");
    fiscal.taxReport({ from, to, owner_id: owner || undefined })
      .then((loaded) => active && setResult({ key, report: loaded }))
      .catch((caught) => active && setResult({ key, error: apiErrorMessage(caught, "No se pudo calcular el resumen de impuestos.") }));
    return () => { active = false; };
  }, [fiscal, key, valid]);

  const download = async () => {
    setDownloading(true);
    setDownloadError("");
    try {
      await fiscal.downloadTaxBook({ ...period, owner_id: ownerId || undefined });
    } catch (caught) {
      setDownloadError(apiErrorMessage(caught, "No se pudo generar el libro."));
    } finally {
      setDownloading(false);
    }
  };

  return (
    <article className="content-card report-property-analysis">
      <div className="section-head">
        <div><h3>Impuestos y retenciones</h3><small className="statement-hint">Según la fecha de emisión. Las notas de crédito restan en la suya.</small></div>
        <div className="statement-controls">
          <label>Desde<input type="date" value={period.from} onChange={(event) => setPeriod((value) => ({ ...value, from: event.target.value }))} /></label>
          <label>Hasta<input type="date" value={period.to} onChange={(event) => setPeriod((value) => ({ ...value, to: event.target.value }))} /></label>
          {isAdmin && <label>Propietario<select value={ownerId} onChange={(event) => setOwnerId(event.target.value)}><option value="">Todos</option>{owners.map((owner) => <option key={owner.id} value={owner.id}>{owner.name}</option>)}</select></label>}
          <button type="button" className="btn-outline-finance" disabled={!report || downloading} onClick={() => void download()}>{downloading ? <LoaderCircle className="spin" size={15} /> : <Download size={15} />} Descargar libro CSV</button>
        </div>
      </div>
      {(!valid || current?.error || downloadError) && <div className="table-action-error">{!valid ? "Indica un periodo válido." : current?.error || downloadError}</div>}
      {!report ? (valid && !current?.error && <div className="table-empty compact"><LoaderCircle className="spin" size={20} /></div>) : report.totals.length === 0 ? <div className="table-empty compact"><ReceiptText size={24} /><strong>No hay documentos emitidos en este periodo</strong></div> : report.totals.map((total) => (
        <div className="report-property-table-wrap" key={total.currency}>
          <table className="report-property-table overdue-table" aria-label={`Impuestos en ${total.currency}`}>
            <thead><tr><th scope="col">Impuesto en {total.currency}</th><th scope="col">Porcentaje</th><th scope="col">Base</th><th scope="col">Cuota</th></tr></thead>
            <tbody>
              {report.taxes.filter((tax) => tax.currency === total.currency).map((tax) => (
                <tr key={`${tax.kind}:${tax.name}:${tax.rate}`}>
                  <td className="report-property-name"><strong>{tax.name}</strong><small>{kinds[tax.kind]}</small></td>
                  <td>{tax.kind === "none" ? "–" : `${tax.rate.toLocaleString("es-ES", { maximumFractionDigits: 4 })} %`}</td>
                  <td>{formatMoney(tax.base_minor, tax.currency)}</td>
                  <td>{tax.kind === "none" ? "–" : formatMoney(tax.amount_minor, tax.currency)}</td>
                </tr>
              ))}
              <tr><td className="report-property-name"><strong>Gastos deducibles</strong><small>Impuesto soportado</small></td><td>–</td><td>–</td><td>{formatMoney(total.deductible_minor, total.currency)}</td></tr>
            </tbody>
            <tfoot><tr><th scope="row">{total.documents} {total.documents === 1 ? "documento emitido" : "documentos emitidos"}</th><td /><td>{formatMoney(total.base_minor, total.currency)}</td><td>{formatMoney(total.added_minor, total.currency)}{total.withheld_minor > 0 && <small className="tax-withheld">Retenido: {formatMoney(total.withheld_minor, total.currency)}</small>}</td></tr></tfoot>
          </table>
        </div>
      ))}
    </article>
  );
}
