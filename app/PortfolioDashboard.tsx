"use client";

import { useEffect, useMemo, useRef, useState } from "react";
import Chart from "chart.js/auto";
import {
  AlertTriangle,
  ArrowDownLeft,
  ArrowUpRight,
  CheckCircle2,
  ChevronRight,
  Clock3,
  LoaderCircle,
  Wrench,
} from "lucide-react";
import type { ApiContract, ApiInvoice, ApiProperty, DashboardSummary } from "./api";

type Target = "propiedades" | "pagos" | "contratos" | "tickets";
type RentState = "overdue" | "partial" | "pending" | "paid" | "none" | "available" | "maintenance";

type RentRow = {
  id: string;
  property: string;
  place: string;
  tenant: string | null;
  invoice: ApiInvoice | null;
  openBalance: number;
  state: RentState;
};

const MAX_ROWS = 8;
const stateOrder: RentState[] = ["overdue", "partial", "pending", "none", "paid", "available", "maintenance"];
const seriesColors = {
  light: { income: "#257de0", expenses: "#f47230", grid: "#e6e9f0", text: "#59647a" },
  dark: { income: "#338ced", expenses: "#e76624", grid: "#2a3347", text: "#a3aec0" },
};

function money(minor: number, currency: string) {
  return new Intl.NumberFormat("es-ES", {
    style: "currency",
    currency,
    maximumFractionDigits: 0,
    useGrouping: "always",
  } as unknown as Intl.NumberFormatOptions).format(minor / 100);
}

function plural(count: number, one: string, many: string) {
  return `${count} ${count === 1 ? one : many}`;
}

function shortDate(value: string) {
  return new Date(`${value.slice(0, 10)}T12:00:00`).toLocaleDateString("es-ES", { day: "numeric", month: "short" });
}

function monthKey(date: Date) {
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}`;
}

function monthLabel(value: string, length: "short" | "long") {
  const label = new Date(`${value.slice(0, 10)}T12:00:00`).toLocaleDateString("es-ES", { month: length }).replace(".", "");
  return label.charAt(0).toUpperCase() + label.slice(1);
}

/** La API devuelve códigos internos («bank_transfer», «Urgent») dentro del detalle. */
function activityDetail(detail: string) {
  const labels: Record<string, string> = {
    cash: "Efectivo",
    bank_transfer: "Transferencia",
    card: "Tarjeta",
    direct_debit: "Domiciliación",
    other: "Otro método",
    Low: "Prioridad baja",
    Medium: "Prioridad media",
    High: "Prioridad alta",
    Urgent: "Urgente",
  };
  return detail.split(" · ").map((part) => labels[part] ?? part).join(", ");
}

function invoiceState(invoice: ApiInvoice): RentState {
  if (invoice.balance_minor <= 0) return "paid";
  if (invoice.balance_minor < invoice.total_minor) return "partial";
  return invoice.status === "overdue" ? "overdue" : "pending";
}

function buildRentRoll(properties: ApiProperty[], contracts: ApiContract[], period: string) {
  const rows: RentRow[] = properties.map((property) => {
    const contract = contracts.find((item) => item.property.id === property.id && item.status === "active");
    const invoice = contract?.invoices.find((item) => item.period.slice(0, 7) === period && item.status !== "cancelled") ?? null;
    const vacant: RentState = property.status === "maintenance" ? "maintenance" : "available";
    return {
      id: property.id,
      property: property.name,
      place: property.city,
      tenant: contract?.tenant.name ?? null,
      invoice,
      openBalance: contract?.balance_minor ?? 0,
      state: !contract ? vacant : invoice ? invoiceState(invoice) : "none",
    };
  });
  rows.sort((a, b) => stateOrder.indexOf(a.state) - stateOrder.indexOf(b.state) || b.openBalance - a.openBalance);

  const current = contracts
    .flatMap((contract) => contract.invoices)
    .filter((invoice) => invoice.status !== "cancelled" && invoice.period.slice(0, 7) === period);
  const sum = (items: ApiInvoice[], value: (invoice: ApiInvoice) => number) => items.reduce((total, invoice) => total + value(invoice), 0);

  return {
    rows,
    billed: sum(current, (invoice) => invoice.total_minor),
    collected: sum(current, (invoice) => invoice.total_minor - invoice.balance_minor),
    overdue: sum(current.filter((invoice) => invoice.status === "overdue"), (invoice) => invoice.balance_minor),
    upcoming: sum(current.filter((invoice) => invoice.status === "pending"), (invoice) => invoice.balance_minor),
  };
}

/** Porcentajes enteros que siempre suman 100 (reparte el redondeo a los restos mayores). */
function wholeShares(amounts: number[]) {
  const total = amounts.reduce((sum, amount) => sum + amount, 0);
  if (total <= 0) return amounts.map(() => 0);
  const exact = amounts.map((amount) => (amount / total) * 100);
  const shares = exact.map(Math.floor);
  const missing = 100 - shares.reduce((sum, share) => sum + share, 0);
  exact
    .map((value, index) => ({ index, rest: value - shares[index] }))
    .sort((a, b) => b.rest - a.rest)
    .slice(0, missing)
    .forEach(({ index }) => { shares[index] += 1; });
  return shares;
}

function RentStateLabel({ row }: { row: RentRow }) {
  const labels: Record<RentState, string> = {
    overdue: "Atrasada",
    partial: "Pago parcial",
    pending: row.invoice ? `Vence el ${shortDate(row.invoice.due_at)}` : "Pendiente",
    paid: "Cobrada",
    none: "Sin recibo este mes",
    available: "Disponible",
    maintenance: "En mantenimiento",
  };
  return <span className={`pd-state ${row.state}`}><i aria-hidden="true" />{labels[row.state]}</span>;
}

function Loading({ failed, what }: { failed: boolean; what: string }) {
  return (
    <p className="pd-empty">
      {failed
        ? <><AlertTriangle size={16} /> No se pudo cargar {what}. Recarga la página para reintentar.</>
        : <><LoaderCircle className="spin" size={16} /> Cargando {what}…</>}
    </p>
  );
}

function RentRoll({ properties, contracts, currency, failed, go }: {
  properties: ApiProperty[] | null;
  contracts: ApiContract[] | null;
  currency: string;
  failed: boolean;
  go: (page: Target) => void;
}) {
  const today = new Date();
  const period = monthKey(today);
  const title = `Renta de ${today.toLocaleDateString("es-ES", { month: "long" })}`;
  const roll = useMemo(
    () => (properties && contracts ? buildRentRoll(properties, contracts, period) : null),
    [properties, contracts, period],
  );

  if (!roll) {
    return <section className="pd-panel"><h2>{title}</h2><Loading failed={failed} what="la renta del mes" /></section>;
  }
  if (roll.rows.length === 0) {
    return (
      <section className="pd-panel">
        <h2>{title}</h2>
        <div className="pd-start">
          <p>Aún no hay propiedades. Añade la primera y, cuando tenga contrato, aquí verás qué rentas se han cobrado cada mes.</p>
          <button type="button" className="primary-action" onClick={() => go("propiedades")}>Ir a Propiedades</button>
        </div>
      </section>
    );
  }

  const shares = wholeShares([roll.collected, roll.upcoming, roll.overdue]);
  const segments = [
    { key: "paid", label: "Cobrado", amount: roll.collected },
    { key: "pending", label: "Por vencer", amount: roll.upcoming },
    { key: "overdue", label: "Atrasado", amount: roll.overdue },
  ].map((segment, index) => {
    const share = shares[index];
    return { ...segment, share, description: `${segment.label}: ${money(segment.amount, currency)} (${share} %)` };
  });
  const hidden = roll.rows.length - MAX_ROWS;

  return (
    <section className="pd-panel">
      <header className="pd-head">
        <div>
          <h2>{title}</h2>
          <p className="pd-figure">
            <strong>{money(roll.collected, currency)}</strong>
            <span>{roll.billed ? `cobrados de ${money(roll.billed, currency)}` : "Todavía no hay recibos de este mes"}</span>
          </p>
        </div>
        <button type="button" className="pd-link" onClick={() => go("pagos")}>Ver cobros</button>
      </header>

      {roll.billed > 0 && (
        <>
          <div className="pd-collect" role="img" aria-label={segments.map((segment) => segment.description).join(". ")}>
            {segments.filter((segment) => segment.amount > 0).map((segment) => (
              <span key={segment.key} className={segment.key} style={{ flexGrow: segment.amount }} title={segment.description}>
                {segment.share >= 12 ? `${segment.share} %` : ""}
              </span>
            ))}
          </div>
          <ul className="pd-legend">
            {segments.map((segment) => (
              <li key={segment.key}><i className={segment.key} aria-hidden="true" />{segment.label} <b>{money(segment.amount, currency)}</b></li>
            ))}
          </ul>
        </>
      )}

      <table className="pd-roll">
        <thead>
          <tr>
            <th scope="col">Propiedad</th>
            <th scope="col">Inquilino</th>
            <th scope="col">Estado</th>
            <th scope="col" className="num">Renta</th>
            <th scope="col" className="num">Saldo pendiente</th>
          </tr>
        </thead>
        <tbody>
          {roll.rows.slice(0, MAX_ROWS).map((row) => (
            <tr key={row.id} className={row.tenant ? "" : "vacant"}>
              <th scope="row">{row.property}<small>{row.place}</small></th>
              <td className="tenant">{row.tenant ?? "Sin inquilino"}</td>
              <td className="state"><RentStateLabel row={row} /></td>
              <td className="num rent">{row.invoice ? money(row.invoice.total_minor, row.invoice.currency) : "–"}</td>
              <td className={`num debt ${row.openBalance > 0 ? "owed" : ""}`}>{row.openBalance > 0 ? money(row.openBalance, currency) : "–"}</td>
            </tr>
          ))}
        </tbody>
      </table>
      {hidden > 0 && (
        <button type="button" className="pd-link pd-more" onClick={() => go("propiedades")}>
          Ver {plural(hidden, "propiedad más", "propiedades más")}
        </button>
      )}
    </section>
  );
}

function CashflowChart({ cashflow, currency, dark }: { cashflow: DashboardSummary["cashflow"]; currency: string; dark: boolean }) {
  const canvas = useRef<HTMLCanvasElement>(null);
  useEffect(() => {
    if (!canvas.current) return;
    const colors = seriesColors[dark ? "dark" : "light"];
    const font = { family: "'Hanken Grotesk Variable', 'Segoe UI', sans-serif", size: 12 };
    const bar = { maxBarThickness: 22, borderRadius: 4, barPercentage: 0.9, categoryPercentage: 0.56 };
    const chart = new Chart(canvas.current, {
      type: "bar",
      data: {
        labels: cashflow.map((month) => monthLabel(month.month, "short")),
        datasets: [
          { ...bar, label: "Ingresos", data: cashflow.map((month) => month.income_minor / 100), backgroundColor: colors.income },
          { ...bar, label: "Gastos", data: cashflow.map((month) => month.expenses_minor / 100), backgroundColor: colors.expenses },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: "index", intersect: false },
        animation: window.matchMedia("(prefers-reduced-motion: reduce)").matches ? false : { duration: 350 },
        plugins: {
          legend: { display: false },
          tooltip: {
            backgroundColor: dark ? "#263047" : "#1b2233",
            padding: 12,
            cornerRadius: 6,
            boxPadding: 5,
            titleFont: { ...font, weight: 600 },
            bodyFont: font,
            footerFont: { ...font, weight: 600 },
            callbacks: {
              title: (items) => monthLabel(cashflow[items[0].dataIndex].month, "long"),
              label: (item) => ` ${item.dataset.label}: ${money(Number(item.raw) * 100, currency)}`,
              footer: (items) => {
                const month = cashflow[items[0].dataIndex];
                return `Neto: ${money(month.income_minor - month.expenses_minor, currency)}`;
              },
            },
          },
        },
        scales: {
          x: { grid: { display: false }, border: { color: colors.grid }, ticks: { color: colors.text, font } },
          y: {
            beginAtZero: true,
            grid: { color: colors.grid },
            border: { display: false },
            ticks: { color: colors.text, font, maxTicksLimit: 6, callback: (value) => money(Number(value) * 100, currency) },
          },
        },
      },
    });
    return () => chart.destroy();
  }, [cashflow, currency, dark]);
  return <canvas ref={canvas} role="img" aria-label="Ingresos y gastos de los últimos seis meses. Usa «Ver tabla» para leer los importes." />;
}

export default function PortfolioDashboard({ go, summary, error, properties, contracts, dark }: {
  go: (page: Target) => void;
  summary: DashboardSummary | null;
  error: string | null;
  properties: ApiProperty[] | null;
  contracts: ApiContract[] | null;
  dark: boolean;
}) {
  const [showTable, setShowTable] = useState(false);
  const failed = Boolean(error);
  const currency = summary?.finance.currency ?? "EUR";
  const income = summary?.cashflow.reduce((total, month) => total + month.income_minor, 0) ?? 0;
  const expenses = summary?.cashflow.reduce((total, month) => total + month.expenses_minor, 0) ?? 0;
  const net = income - expenses;
  const units = summary?.properties;
  const occupancy = units?.total ? (units.rented / units.total) * 100 : 0;
  const currentPeriod = monthKey(new Date());
  const previousDebt = (contracts ?? [])
    .flatMap((contract) => contract.invoices)
    .filter((invoice) => invoice.status !== "cancelled" && invoice.period.slice(0, 7) < currentPeriod)
    .reduce((total, invoice) => total + invoice.balance_minor, 0);
  const urgent = summary?.alerts.filter((alert) => alert.type === "ticket" && alert.severity === "danger").length ?? 0;

  const metrics: { label: string; value: string; note: string; target: Target }[] = [
    {
      label: "Pendiente de cobro",
      value: summary ? money(summary.finance.receivable_minor, currency) : "–",
      note: !contracts ? "" : previousDebt > 0 ? `${money(previousDebt, currency)} de meses anteriores` : "Sin deuda de meses anteriores",
      target: "pagos",
    },
    {
      label: "Ocupación",
      value: units ? `${Math.round(occupancy)} %` : "–",
      note: units ? `${units.rented} de ${plural(units.total, "propiedad", "propiedades")}` : "",
      target: "propiedades",
    },
    {
      label: "Neto en 6 meses",
      value: summary ? money(net, currency) : "–",
      note: !summary ? "" : income > 0 ? `${Math.round((net / income) * 100)} % de los ingresos` : "Sin ingresos en el periodo",
      target: "pagos",
    },
    {
      label: "Incidencias abiertas",
      value: summary ? String(summary.open_tickets) : "–",
      note: !summary ? "" : urgent > 0 ? plural(urgent, "urgente", "urgentes") : "Ninguna urgente",
      target: "tickets",
    },
  ];

  return (
    <div className="pd">
      {error && <div className="dashboard-error"><AlertTriangle size={17} /> {error}</div>}

      <div className="pd-main">
        <div className="pd-column">
          <RentRoll properties={properties} contracts={contracts} currency={currency} failed={failed} go={go} />
          <section className="pd-metrics" aria-label="Indicadores de la cartera">
            {metrics.map((metric) => (
              <button type="button" key={metric.label} onClick={() => go(metric.target)}>
                <span>{metric.label}</span>
                <strong>{metric.value}</strong>
                <small>{metric.note}</small>
              </button>
            ))}
          </section>
        </div>

        <div className="pd-column">
          <section className="pd-panel pd-list">
            <h2>Requiere tu atención</h2>
            {!summary ? (
              <Loading failed={failed} what="los avisos" />
            ) : summary.alerts.length === 0 ? (
              <p className="pd-empty"><CheckCircle2 size={16} /> Todo al día: no hay avisos pendientes.</p>
            ) : (
              <ul>
                {summary.alerts.map((alert) => (
                  <li key={alert.id}>
                    <button type="button" onClick={() => go(alert.target)}>
                      <span className={`pd-icon ${alert.severity}`} aria-hidden="true">
                        {alert.type === "overdue_payment" ? <AlertTriangle size={16} /> : alert.type === "lease_expiry" ? <Clock3 size={16} /> : <Wrench size={16} />}
                      </span>
                      <span className="pd-item-text">
                        <strong>{alert.title.replace(" · ", ", ")}</strong>
                        <small>{alert.detail.split(" · ").join(", ")}</small>
                      </span>
                      {alert.amount_minor !== null ? <b>{money(alert.amount_minor, currency)}</b> : <ChevronRight size={16} aria-hidden="true" />}
                    </button>
                  </li>
                ))}
              </ul>
            )}
          </section>

          <section className="pd-panel pd-list">
            <header className="pd-head">
              <h2>Actividad reciente</h2>
              <button type="button" className="pd-link" onClick={() => go("pagos")}>Ver movimientos</button>
            </header>
            {!summary ? (
              <Loading failed={failed} what="la actividad" />
            ) : summary.activity.length === 0 ? (
              <p className="pd-empty">Aquí aparecerán los cobros, gastos e incidencias que registres.</p>
            ) : (
              <ul>
                {summary.activity.map((item) => (
                  <li key={item.id}>
                    <button type="button" onClick={() => go(item.target)}>
                      <span className="pd-icon" aria-hidden="true">
                        {item.type === "income" ? <ArrowDownLeft size={16} /> : item.type === "expense" ? <ArrowUpRight size={16} /> : <Wrench size={15} />}
                      </span>
                      <span className="pd-item-text">
                        <strong>{item.title.replace("Renta · ", "Renta de ")}</strong>
                        <small>{activityDetail(item.detail)}</small>
                      </span>
                      <span className="pd-item-end">
                        <b>{item.amount_minor === null ? "Incidencia" : `${item.type === "expense" ? "−" : "+"}${money(item.amount_minor, currency)}`}</b>
                        <small>{shortDate(item.occurred_at)}</small>
                      </span>
                    </button>
                  </li>
                ))}
              </ul>
            )}
          </section>
        </div>
      </div>

      <section className="pd-panel">
        <header className="pd-head">
          <div>
            <h2>Ingresos y gastos</h2>
            <p>Últimos seis meses</p>
          </div>
          <button type="button" className="pd-link" onClick={() => setShowTable((value) => !value)}>{showTable ? "Ver gráfico" : "Ver tabla"}</button>
        </header>
        <ul className="pd-legend">
          <li><i className="income" aria-hidden="true" />Ingresos <b>{summary ? money(income, currency) : "–"}</b></li>
          <li><i className="expenses" aria-hidden="true" />Gastos <b>{summary ? money(expenses, currency) : "–"}</b></li>
        </ul>
        {!summary ? (
          <Loading failed={failed} what="el flujo de caja" />
        ) : showTable ? (
          <table className="pd-cash-table">
            <thead>
              <tr><th scope="col">Mes</th><th scope="col" className="num">Ingresos</th><th scope="col" className="num">Gastos</th><th scope="col" className="num">Neto</th></tr>
            </thead>
            <tbody>
              {summary.cashflow.map((month) => (
                <tr key={month.month}>
                  <th scope="row">{monthLabel(month.month, "long")}</th>
                  <td className="num">{money(month.income_minor, currency)}</td>
                  <td className="num">{money(month.expenses_minor, currency)}</td>
                  <td className="num">{money(month.income_minor - month.expenses_minor, currency)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        ) : (
          <div className="pd-chart"><CashflowChart cashflow={summary.cashflow} currency={currency} dark={dark} /></div>
        )}
      </section>
    </div>
  );
}
