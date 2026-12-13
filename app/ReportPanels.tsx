"use client";

import { useEffect, useState } from "react";
import { Download, LoaderCircle, ShieldCheck } from "lucide-react";
import type { ApiContract, ApiProperty, AuthUser, OwnerPayoutPayload, OwnerStatement } from "./api";
import { formatMoney, todayKey } from "./billingLabels";
import OwnerPayouts from "./OwnerPayouts";

function recentMonths(count: number) {
  const [year, month] = todayKey().split("-").map(Number);
  return Array.from({ length: count }, (_, offset) => {
    const date = new Date(year, month - 1 - offset, 1);
    return {
      value: `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}`,
      label: new Intl.DateTimeFormat("es-ES", { month: "long", year: "numeric" }).format(date),
    };
  });
}

type OwnerStatementPanelProps = {
  user: AuthUser;
  properties: ApiProperty[] | null;
  onLoad: (month: string, ownerId?: string) => Promise<OwnerStatement>;
  onDownload: (month: string, ownerId?: string) => Promise<void>;
  onRecordPayout: (payload: OwnerPayoutPayload) => Promise<OwnerStatement>;
  onVoidPayout: (payoutId: string) => Promise<OwnerStatement>;
};

export function OwnerStatementPanel({ user, properties, onLoad, onDownload, onRecordPayout, onVoidPayout }: OwnerStatementPanelProps) {
  const isAdmin = user.role === "admin";
  const months = recentMonths(12);
  const owners = [...new Map((properties ?? []).flatMap((property) => property.owner ? [[property.owner.id, property.owner] as const] : [])).values()]
    .sort((left, right) => left.name.localeCompare(right.name, "es"));
  const [month, setMonth] = useState(months[0].value);
  const [selectedOwner, setSelectedOwner] = useState("");
  const ownerId = isAdmin ? selectedOwner || owners[0]?.id : user.id;
  const key = `${month}:${ownerId}`;
  const [result, setResult] = useState<{ key: string; statement?: OwnerStatement; error?: string } | null>(null);
  const [downloading, setDownloading] = useState(false);
  const [downloadError, setDownloadError] = useState("");
  const current = result?.key === key ? result : null;
  const statement = current?.statement;
  const money = (minor: number) => formatMoney(minor, statement?.currency);

  useEffect(() => {
    if (!ownerId) return;
    let active = true;
    onLoad(month, isAdmin ? ownerId : undefined)
      .then((loaded) => active && setResult({ key, statement: loaded }))
      .catch((caught) => active && setResult({ key, error: caught instanceof Error ? caught.message : "No se pudo calcular la liquidación." }));
    return () => { active = false; };
    // Se recalcula al cambiar de mes, de propietario o los datos de la cartera.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [key, properties]);

  const download = async () => {
    setDownloading(true);
    setDownloadError("");
    try {
      await onDownload(month, isAdmin ? ownerId : undefined);
    } catch (caught) {
      setDownloadError(caught instanceof Error ? caught.message : "No se pudo generar el PDF.");
    } finally {
      setDownloading(false);
    }
  };

  return (
    <article className="content-card report-property-analysis">
      <div className="section-head">
        <div><h3>Liquidación al propietario</h3><small className="statement-hint">Cobros del mes menos comisión de gestión y gastos. Los depósitos no cuentan como ingreso.</small></div>
        <div className="statement-controls">
          <label>Mes<select value={month} onChange={(event) => setMonth(event.target.value)}>{months.map((item) => <option key={item.value} value={item.value}>{item.label}</option>)}</select></label>
          {isAdmin && <label>Propietario<select value={ownerId ?? ""} onChange={(event) => setSelectedOwner(event.target.value)}>{owners.map((owner) => <option key={owner.id} value={owner.id}>{owner.name}</option>)}</select></label>}
          <button type="button" className="btn-outline-finance" disabled={!statement || downloading} onClick={() => void download()}>{downloading ? <LoaderCircle className="spin" size={15} /> : <Download size={15} />} Descargar PDF</button>
        </div>
      </div>
      {(current?.error || downloadError) && <div className="table-action-error">{current?.error || downloadError}</div>}
      {properties !== null && !ownerId ? <div className="table-empty compact"><strong>Registra una propiedad para ver su liquidación</strong></div> : !statement ? (!current?.error && <div className="table-empty compact"><LoaderCircle className="spin" size={20} /></div>) : (
        <div className="report-property-table-wrap">
          <table className="report-property-table" aria-label="Liquidación al propietario">
            <thead><tr><th scope="col">Propiedad</th><th scope="col">Cobrado</th><th scope="col">Comisión</th><th scope="col">Gastos</th><th scope="col">A liquidar</th></tr></thead>
            <tbody>
              {statement.properties.map((row) => (
                <tr key={row.id}>
                  <td className="report-property-name"><strong>{row.name}</strong><small>{row.code}, {row.fee_percent === null ? "comisión variable" : `comisión del ${row.fee_percent.toLocaleString("es-ES")} %`}</small></td>
                  <td>{money(row.income_minor)}</td><td>{money(row.fee_minor)}</td><td>{money(row.expenses_minor)}</td>
                  <td className={row.net_minor < 0 ? "amount-negative" : ""}>{money(row.net_minor)}</td>
                </tr>
              ))}
            </tbody>
            <tfoot><tr><th scope="row">Total</th><td>{money(statement.totals.income_minor)}</td><td>{money(statement.totals.fee_minor)}</td><td>{money(statement.totals.expenses_minor)}</td><td>{money(statement.totals.net_minor)}</td></tr></tfoot>
          </table>
        </div>
      )}
      {statement && (isAdmin || statement.payouts.length > 0 || statement.settlement.previous_minor !== 0) && (
        <OwnerPayouts
          key={key}
          statement={statement}
          canManage={isAdmin}
          onRecord={async (payload) => setResult({ key, statement: await onRecordPayout(payload) })}
          onVoid={async (payoutId) => setResult({ key, statement: await onVoidPayout(payoutId) })}
        />
      )}
    </article>
  );
}

const buckets = ["1 a 30 días", "31 a 60 días", "61 a 90 días", "Más de 90 días"];

export function OverduePanel({ contracts, currency }: { contracts: ApiContract[] | null; currency: string }) {
  const today = new Date(`${todayKey()}T00:00:00`).getTime();
  const rows = (contracts ?? []).map((contract) => {
    const amounts = [0, 0, 0, 0];
    contract.invoices.filter((invoice) => invoice.balance_minor > 0).forEach((invoice) => {
      const days = Math.round((today - new Date(`${invoice.due_at.slice(0, 10)}T00:00:00`).getTime()) / 86400000);
      if (days > 0) amounts[Math.min(3, Math.floor((days - 1) / 30))] += invoice.balance_minor;
    });
    return { contract, amounts, total: amounts.reduce((sum, amount) => sum + amount, 0) };
  }).filter((row) => row.total > 0).sort((left, right) => right.total - left.total);
  const totals = buckets.map((_, index) => rows.reduce((sum, row) => sum + row.amounts[index], 0));

  return (
    <article className="content-card report-property-analysis">
      <div className="section-head"><div><h3>Deuda por antigüedad</h3></div><small>Saldo vencido a día de hoy</small></div>
      {contracts === null ? <div className="table-empty compact"><LoaderCircle className="spin" size={20} /></div> : rows.length === 0 ? <div className="table-empty compact"><ShieldCheck size={24} /><strong>Ningún inquilino tiene recibos vencidos</strong></div> : (
        <div className="report-property-table-wrap">
          <table className="report-property-table overdue-table" aria-label="Deuda por antigüedad">
            <thead><tr><th scope="col">Inquilino</th>{buckets.map((bucket) => <th scope="col" key={bucket}>{bucket}</th>)}<th scope="col">Total</th></tr></thead>
            <tbody>
              {rows.map(({ contract, amounts, total }) => (
                <tr key={contract.id}>
                  <td className="report-property-name"><strong>{contract.tenant.name}</strong><small>{contract.property.name}</small></td>
                  {amounts.map((amount, index) => <td key={buckets[index]}>{amount ? formatMoney(amount, contract.currency) : "–"}</td>)}
                  <td className="amount-negative">{formatMoney(total, contract.currency)}</td>
                </tr>
              ))}
            </tbody>
            <tfoot><tr><th scope="row">Total</th>{totals.map((amount, index) => <td key={buckets[index]}>{amount ? formatMoney(amount, currency) : "–"}</td>)}<td>{formatMoney(totals.reduce((sum, amount) => sum + amount, 0), currency)}</td></tr></tfoot>
          </table>
        </div>
      )}
    </article>
  );
}
