"use client";

import { useEffect, useMemo, useRef, useState } from "react";
import Chart from "chart.js/auto";
import {
  AlertTriangle, BarChart3, Bell, Building2, Check, ChevronDown, ChevronRight,
  CircleDollarSign, Clock3, Download, FileSignature, FileText, Gauge, Headphones,
  Home, KeyRound, LayoutDashboard, Menu, MessageSquareText, Moon, MoreHorizontal,
  Plus, ReceiptText, Search, Settings, Sun, TicketCheck, TrendingDown, TrendingUp,
  UserRound, UsersRound, WalletCards, Wrench, X,
} from "lucide-react";

type PageKey = "panel" | "propiedades" | "inquilinos" | "contratos" | "pagos" | "tickets" | "reportes" | "configuracion";

const properties = [
  { name: "Ático Gran Vía", type: "Apartamento", address: "Gran Vía 48, Madrid", tenant: "Carlos Mendoza", rent: "€1.250", status: "Alquilado", code: "GV-048" },
  { name: "Piso Retiro", type: "Apartamento", address: "C. Ibiza 21, Madrid", tenant: "Lucía Torres", rent: "€1.080", status: "Alquilado", code: "RT-021" },
  { name: "Local Malasaña", type: "Local", address: "C. Pez 14, Madrid", tenant: "Estudio Norte SL", rent: "€1.800", status: "Alquilado", code: "ML-014" },
  { name: "Casa El Olivar", type: "Casa", address: "P.º del Olivar 7, Toledo", tenant: "Sin inquilino", rent: "€1.450", status: "Disponible", code: "OL-007" },
  { name: "Loft Arganzuela", type: "Apartamento", address: "P.º Delicias 86, Madrid", tenant: "Javier Santos", rent: "€990", status: "Mantenimiento", code: "AR-086" },
];

const tenants = [
  { initials: "CM", name: "Carlos Mendoza", email: "carlos.mendoza@email.com", property: "Ático Gran Vía", since: "01/02/2025", balance: "€1.250", status: "Atrasado" },
  { initials: "LT", name: "Lucía Torres", email: "lucia.torres@email.com", property: "Piso Retiro", since: "15/09/2024", balance: "€0", status: "Al día" },
  { initials: "EN", name: "Estudio Norte SL", email: "admin@estudionorte.es", property: "Local Malasaña", since: "01/06/2023", balance: "€0", status: "Al día" },
  { initials: "JS", name: "Javier Santos", email: "javier.santos@email.com", property: "Loft Arganzuela", since: "01/03/2026", balance: "€0", status: "Al día" },
];

const contracts = [
  { code: "CTR-2025-018", property: "Ático Gran Vía", tenant: "Carlos Mendoza", period: "01/02/2025 — 31/01/2027", rent: "€1.250", status: "Activo" },
  { code: "CTR-2024-011", property: "Piso Retiro", tenant: "Lucía Torres", period: "15/09/2024 — 14/09/2026", rent: "€1.080", status: "Vence pronto" },
  { code: "CTR-2023-006", property: "Local Malasaña", tenant: "Estudio Norte SL", period: "01/06/2023 — 31/08/2026", rent: "€1.800", status: "Vence pronto" },
  { code: "CTR-2026-021", property: "Loft Arganzuela", tenant: "Javier Santos", period: "01/03/2026 — 28/02/2028", rent: "€990", status: "Activo" },
];

const payments = [
  { code: "REC-2608-084", tenant: "Carlos Mendoza", property: "Ático Gran Vía", due: "05 ago 2026", amount: "€1.250", method: "Transferencia", status: "Atrasado" },
  { code: "REC-2608-083", tenant: "Lucía Torres", property: "Piso Retiro", due: "03 ago 2026", amount: "€1.080", method: "Domiciliación", status: "Pagado" },
  { code: "REC-2608-082", tenant: "Estudio Norte SL", property: "Local Malasaña", due: "01 ago 2026", amount: "€1.800", method: "Transferencia", status: "Pagado" },
  { code: "REC-2608-081", tenant: "Javier Santos", property: "Loft Arganzuela", due: "01 ago 2026", amount: "€990", method: "Tarjeta", status: "Pagado" },
  { code: "REC-2609-088", tenant: "Lucía Torres", property: "Piso Retiro", due: "03 sep 2026", amount: "€1.080", method: "Domiciliación", status: "Pendiente" },
];

const tickets = [
  { code: "TK-1048", subject: "Fuga de agua bajo el fregadero", property: "Loft Arganzuela", tenant: "Javier Santos", updated: "Hace 18 min", priority: "Alta", status: "Abierto" },
  { code: "TK-1045", subject: "Revisión del aire acondicionado", property: "Piso Retiro", tenant: "Lucía Torres", updated: "Ayer, 17:40", priority: "Media", status: "En proceso" },
  { code: "TK-1041", subject: "Cambio de bombín del portal", property: "Ático Gran Vía", tenant: "Carlos Mendoza", updated: "26 ago", priority: "Baja", status: "Resuelto" },
];

const navigation: { key: PageKey; label: string; icon: typeof Home; badge?: string }[] = [
  { key: "panel", label: "Panel", icon: LayoutDashboard },
  { key: "propiedades", label: "Propiedades", icon: Building2, badge: "24" },
  { key: "inquilinos", label: "Inquilinos", icon: UsersRound },
  { key: "contratos", label: "Contratos", icon: FileSignature },
  { key: "pagos", label: "Cobros y pagos", icon: WalletCards, badge: "4" },
  { key: "tickets", label: "Mantenimiento", icon: Wrench, badge: "3" },
  { key: "reportes", label: "Reportes", icon: BarChart3 },
];

const pageTitles: Record<PageKey, { eyebrow: string; title: string; description: string; action: string }> = {
  panel: { eyebrow: "Viernes, 29 de agosto", title: "Buenos días, María", description: "Aquí tienes el estado de tu cartera hoy.", action: "Nueva operación" },
  propiedades: { eyebrow: "Cartera inmobiliaria", title: "Propiedades", description: "Administra unidades, ocupación, documentos e historial.", action: "Nueva propiedad" },
  inquilinos: { eyebrow: "Relaciones", title: "Inquilinos", description: "Perfiles, contratos, saldos y comunicación centralizada.", action: "Nuevo inquilino" },
  contratos: { eyebrow: "Rentas", title: "Contratos", description: "Vigencia, condiciones, renovaciones y rentas automáticas.", action: "Nuevo contrato" },
  pagos: { eyebrow: "Tesorería", title: "Cobros y pagos", description: "Controla recibos, vencimientos y conciliación de pagos.", action: "Registrar pago" },
  tickets: { eyebrow: "Atención", title: "Mantenimiento", description: "Incidencias, prioridades, proveedores y seguimiento.", action: "Nuevo ticket" },
  reportes: { eyebrow: "Inteligencia financiera", title: "Reportes", description: "Analiza rentabilidad, flujo de caja y morosidad.", action: "Exportar reporte" },
  configuracion: { eyebrow: "Administración", title: "Configuración global", description: "Localización, marca, fiscalidad y comunicaciones.", action: "Guardar cambios" },
};

function Status({ value }: { value: string }) {
  const tone = /Pagado|Activo|Alquilado|Al día|Resuelto/.test(value) ? "success" : /Atrasado|Alta/.test(value) ? "danger" : /Pendiente|Vence|Media|proceso/.test(value) ? "warning" : "neutral";
  return <span className={`status-badge ${tone}`}><i />{value}</span>;
}

function CashflowChart() {
  const canvas = useRef<HTMLCanvasElement>(null);
  useEffect(() => {
    if (!canvas.current) return;
    const chart = new Chart(canvas.current, {
      type: "bar",
      data: {
        labels: ["Mar", "Abr", "May", "Jun", "Jul", "Ago"],
        datasets: [
          { label: "Ingresos", data: [14800, 16540, 15300, 19200, 19440, 18460], backgroundColor: "#2d7157", borderRadius: 5, barPercentage: .72, categoryPercentage: .62 },
          { label: "Gastos", data: [3100, 4200, 3600, 5100, 3750, 4370], backgroundColor: "#d5b47b", borderRadius: 5, barPercentage: .72, categoryPercentage: .62 },
        ],
      },
      options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false }, tooltip: { backgroundColor: "#14273d", padding: 12, cornerRadius: 8, callbacks: { label: (ctx) => ` ${ctx.dataset.label}: €${Number(ctx.raw).toLocaleString("es-ES")}` } } },
        scales: { x: { grid: { display: false }, border: { display: false }, ticks: { color: "#8a929d", font: { size: 10 } } }, y: { beginAtZero: true, grid: { color: "rgba(120,130,140,.12)" }, border: { display: false }, ticks: { color: "#8a929d", font: { size: 10 }, callback: (value) => `${Number(value) / 1000}k` } } },
      },
    });
    return () => chart.destroy();
  }, []);
  return <canvas ref={canvas} aria-label="Ingresos y gastos de los últimos seis meses" />;
}

function Kpi({ icon: Icon, label, value, trend, tone }: { icon: typeof Home; label: string; value: string; trend: string; tone: string }) {
  return <article className="metric-card card border-0"><div className={`metric-icon ${tone}`}><Icon size={18} /></div><span>{label}</span><strong>{value}</strong><small className={tone === "red" ? "negative" : "positive"}>{trend}</small></article>;
}

function DashboardView({ go }: { go: (page: PageKey) => void }) {
  return <>
    <section className="portfolio-hero">
      <div><span>RESUMEN DE CARTERA</span><h2>Tu patrimonio, bajo control.</h2><p>Todos los cobros, contratos e incidencias de agosto en un solo lugar.</p></div>
      <div className="yield-stat"><span>Rentabilidad neta</span><strong>6,8%</strong><small><TrendingUp size={13} /> +0,6 pts este año</small></div>
    </section>
    <section className="row g-3 mt-1">
      <div className="col-6 col-xl-3"><Kpi icon={CircleDollarSign} label="Ingresos este mes" value="€18.460" trend="↗ 8,4% vs. julio" tone="green" /></div>
      <div className="col-6 col-xl-3"><Kpi icon={KeyRound} label="Ocupación" value="91,7%" trend="22 de 24 unidades" tone="blue" /></div>
      <div className="col-6 col-xl-3"><Kpi icon={ReceiptText} label="Cobros pendientes" value="€2.850" trend="4 recibos por cobrar" tone="amber" /></div>
      <div className="col-6 col-xl-3"><Kpi icon={Wrench} label="Mantenimiento" value="3" trend="1 ticket urgente" tone="red" /></div>
    </section>
    <section className="row g-3 mt-1">
      <div className="col-12 col-xl-8"><article className="content-card chart-card h-100"><div className="section-head"><div><span>FLUJO DE CAJA</span><h3>Ingresos y gastos</h3></div><select className="form-select form-select-sm"><option>Últimos 6 meses</option><option>Este año</option></select></div><div className="chart-summary"><span><i className="legend-green" />Ingresos <b>€103.740</b></span><span><i className="legend-gold" />Gastos <b>€24.120</b></span><span className="ms-auto net-result">Neto <b>€79.620</b></span></div><div className="chart-area"><CashflowChart /></div></article></div>
      <div className="col-12 col-xl-4"><article className="content-card h-100"><div className="section-head"><div><span>REQUIEREN ATENCIÓN</span><h3>Alertas recientes</h3></div><button className="link-button">Ver todas</button></div><button className="attention-row" onClick={() => go("pagos")}><span className="attention-icon red"><AlertTriangle size={16} /></span><div><strong>Pago atrasado · 8 días</strong><small>Ático Gran Vía · Carlos M.</small></div><b>€1.250</b><ChevronRight size={15} /></button><button className="attention-row" onClick={() => go("contratos")}><span className="attention-icon amber"><Clock3 size={16} /></span><div><strong>Contrato por vencer</strong><small>Local Malasaña · 14 días</small></div><b>Revisar</b><ChevronRight size={15} /></button><button className="attention-row" onClick={() => go("tickets")}><span className="attention-icon blue"><Wrench size={16} /></span><div><strong>Nueva incidencia</strong><small>Fuga de agua · Prioridad alta</small></div><b>Abrir</b><ChevronRight size={15} /></button></article></div>
    </section>
    <section className="row g-3 mt-1">
      <div className="col-12 col-xl-7"><article className="content-card"><div className="section-head"><div><span>ÚLTIMOS MOVIMIENTOS</span><h3>Actividad financiera</h3></div><button className="link-button" onClick={() => go("pagos")}>Ver movimientos</button></div><div className="activity-row"><span className="activity-icon income"><TrendingUp size={16} /></span><div><strong>Renta · Piso Retiro</strong><small>Lucía Torres · Domiciliación</small></div><span><b>+ €1.080</b><small>Hoy, 09:14</small></span></div><div className="activity-row"><span className="activity-icon expense"><TrendingDown size={16} /></span><div><strong>Reparación de caldera</strong><small>Ático Gran Vía · Fontanería Ruiz</small></div><span><b>− €340</b><small>Ayer, 16:22</small></span></div><div className="activity-row"><span className="activity-icon income"><TrendingUp size={16} /></span><div><strong>Renta · Local Malasaña</strong><small>Estudio Norte SL · Transferencia</small></div><span><b>+ €1.800</b><small>27 ago, 11:03</small></span></div></article></div>
      <div className="col-12 col-xl-5"><article className="content-card occupancy-card"><div className="section-head"><div><span>DISTRIBUCIÓN</span><h3>Estado de ocupación</h3></div></div><div className="occupancy-body"><div className="donut"><strong>24</strong><span>unidades</span></div><div className="occupancy-list"><div><i className="green" /><span>Alquiladas</span><b>22</b></div><div><i className="gold" /><span>Disponibles</span><b>1</b></div><div><i className="slate" /><span>Mantenimiento</span><b>1</b></div></div></div></article></div>
    </section>
  </>;
}

function Toolbar({ placeholder, tabs }: { placeholder: string; tabs: string[] }) {
  return <div className="module-toolbar"><div className="module-tabs">{tabs.map((tab, i) => <button key={tab} className={i === 0 ? "active" : ""}>{tab}</button>)}</div><div className="toolbar-actions"><label className="table-search"><Search size={15} /><input placeholder={placeholder} /></label><button className="filter-btn">Filtros <ChevronDown size={14} /></button></div></div>;
}

function PropertiesView() {
  return <><section className="mini-stats"><div><span>Total propiedades</span><strong>24</strong><small>€4,26 M en activos</small></div><div><span>Alquiladas</span><strong>22</strong><small>91,7% ocupación</small></div><div><span>Disponibles</span><strong>1</strong><small>Casa El Olivar</small></div><div><span>En mantenimiento</span><strong>1</strong><small>Loft Arganzuela</small></div></section><article className="content-card table-card"><Toolbar placeholder="Buscar propiedad..." tabs={["Todas 24", "Alquiladas 22", "Disponibles 1", "Mantenimiento 1"]} /><div className="table-responsive"><table className="table align-middle"><thead><tr><th>PROPIEDAD</th><th>INQUILINO</th><th>RENTA MENSUAL</th><th>ESTADO</th><th /></tr></thead><tbody>{properties.map((p) => <tr key={p.code}><td><div className="entity-cell"><span className="property-thumb"><Building2 size={18} /></span><div><strong>{p.name}</strong><small>{p.address} · {p.code}</small></div></div></td><td><strong className="body-strong">{p.tenant}</strong><small className="d-block">{p.type}</small></td><td><strong>{p.rent}</strong><small className="d-block">/ mes</small></td><td><Status value={p.status} /></td><td><button className="icon-action" aria-label={`Opciones de ${p.name}`}><MoreHorizontal size={17} /></button></td></tr>)}</tbody></table></div><div className="table-foot"><span>Mostrando 5 de 24 propiedades</span><div><button disabled>Anterior</button><button>Siguiente</button></div></div></article></>;
}

function TenantsView() {
  return <><section className="info-banner"><div className="banner-icon"><MessageSquareText size={19} /></div><div><strong>Comunicación centralizada</strong><p>Todos los mensajes, avisos de cobro e incidencias quedan asociados al perfil del inquilino.</p></div><button>Ver bandeja <ChevronRight size={14} /></button></section><article className="content-card table-card"><Toolbar placeholder="Buscar inquilino..." tabs={["Activos 22", "Con saldo 1", "Archivados 8"]} /><div className="table-responsive"><table className="table align-middle"><thead><tr><th>INQUILINO</th><th>PROPIEDAD</th><th>DESDE</th><th>SALDO</th><th>ESTADO</th><th /></tr></thead><tbody>{tenants.map((t) => <tr key={t.email}><td><div className="entity-cell"><span className="avatar">{t.initials}</span><div><strong>{t.name}</strong><small>{t.email}</small></div></div></td><td><strong className="body-strong">{t.property}</strong></td><td>{t.since}</td><td><strong className={t.balance !== "€0" ? "text-danger" : ""}>{t.balance}</strong></td><td><Status value={t.status} /></td><td><button className="icon-action"><ChevronRight size={17} /></button></td></tr>)}</tbody></table></div></article></>;
}

function ContractsView() {
  return <><section className="contract-summary"><div><span className="summary-icon green"><FileSignature size={20} /></span><div><strong>22</strong><small>Contratos activos</small></div></div><div><span className="summary-icon amber"><Clock3 size={20} /></span><div><strong>2</strong><small>Vencen en 30 días</small></div></div><div><span className="summary-icon blue"><ReceiptText size={20} /></span><div><strong>€18.460</strong><small>Renta mensual generada</small></div></div></section><article className="content-card table-card"><Toolbar placeholder="Buscar contrato..." tabs={["Todos", "Activos 22", "Por vencer 2", "Vencidos 8"]} /><div className="table-responsive"><table className="table align-middle"><thead><tr><th>CONTRATO</th><th>PROPIEDAD / INQUILINO</th><th>VIGENCIA</th><th>RENTA</th><th>ESTADO</th><th /></tr></thead><tbody>{contracts.map((c) => <tr key={c.code}><td><div className="document-cell"><FileText size={17} /><strong>{c.code}</strong></div></td><td><strong className="body-strong">{c.property}</strong><small className="d-block">{c.tenant}</small></td><td>{c.period}</td><td><strong>{c.rent}</strong></td><td><Status value={c.status} /></td><td><button className="icon-action"><Download size={16} /></button></td></tr>)}</tbody></table></div></article></>;
}

function PaymentsView() {
  return <><section className="finance-overview"><div className="finance-main"><span>COBRADO EN AGOSTO</span><strong>€17.210</strong><small><TrendingUp size={14} /> 93,2% de la renta emitida</small></div><div><span>PENDIENTE</span><strong>€1.600</strong><small>3 recibos</small></div><div><span>ATRASADO</span><strong className="text-danger">€1.250</strong><small>1 recibo · 8 días</small></div><div><span>PRÓXIMO COBRO</span><strong>€18.460</strong><small>1 sep 2026</small></div></section><article className="content-card table-card"><Toolbar placeholder="Buscar recibo o inquilino..." tabs={["Todos", "Pendientes 3", "Pagados 21", "Atrasados 1"]} /><div className="table-responsive"><table className="table align-middle"><thead><tr><th>RECIBO</th><th>INQUILINO / PROPIEDAD</th><th>VENCIMIENTO</th><th>MÉTODO</th><th>IMPORTE</th><th>ESTADO</th><th /></tr></thead><tbody>{payments.map((p) => <tr key={p.code}><td><strong className="receipt-code">{p.code}</strong></td><td><strong className="body-strong">{p.tenant}</strong><small className="d-block">{p.property}</small></td><td>{p.due}</td><td>{p.method}</td><td><strong>{p.amount}</strong></td><td><Status value={p.status} /></td><td><button className="icon-action"><Download size={16} /></button></td></tr>)}</tbody></table></div></article></>;
}

function TicketsView() {
  return <div className="ticket-layout"><section className="ticket-board"><div className="ticket-column"><div className="ticket-column-head"><span>ABIERTOS</span><b>1</b></div>{tickets.filter(t => t.status === "Abierto").map(t => <TicketCard key={t.code} ticket={t} />)}</div><div className="ticket-column"><div className="ticket-column-head"><span>EN PROCESO</span><b>1</b></div>{tickets.filter(t => t.status === "En proceso").map(t => <TicketCard key={t.code} ticket={t} />)}</div><div className="ticket-column"><div className="ticket-column-head"><span>RESUELTOS</span><b>1</b></div>{tickets.filter(t => t.status === "Resuelto").map(t => <TicketCard key={t.code} ticket={t} />)}</div></section><aside className="support-card"><span className="support-icon"><Headphones size={22} /></span><h3>Centro de atención</h3><p>Tiempo medio de primera respuesta</p><strong>1 h 24 min</strong><div><span>Satisfacción</span><b>4,8 / 5</b></div><div><span>Resueltos este mes</span><b>12</b></div></aside></div>;
}

function TicketCard({ ticket }: { ticket: typeof tickets[number] }) {
  return <article className="ticket-card"><div className="ticket-meta"><span>{ticket.code}</span><Status value={ticket.priority} /></div><h4>{ticket.subject}</h4><p><Building2 size={13} /> {ticket.property}</p><div className="ticket-footer"><span className="mini-avatar">{ticket.tenant.split(" ").map(n => n[0]).slice(0,2).join("")}</span><div><strong>{ticket.tenant}</strong><small>{ticket.updated}</small></div><ChevronRight size={16} /></div></article>;
}

function ReportsView() {
  const reportCards = [
    { icon: CircleDollarSign, title: "Ingresos y gastos", desc: "Flujo de caja consolidado por propiedad y periodo.", updated: "Actualizado hoy" },
    { icon: Gauge, title: "Rentabilidad", desc: "ROI bruto y neto, cap rate y evolución patrimonial.", updated: "Actualizado hoy" },
    { icon: KeyRound, title: "Ocupación", desc: "Ocupación, vacancia y rotación de cada unidad.", updated: "Actualizado ayer" },
    { icon: AlertTriangle, title: "Morosidad", desc: "Saldos pendientes, antigüedad y tasa de recuperación.", updated: "Actualizado hoy" },
    { icon: Wrench, title: "Mantenimiento", desc: "Costes, frecuencia, proveedores y tiempos de resolución.", updated: "Actualizado ayer" },
    { icon: FileSignature, title: "Contratos", desc: "Vencimientos, renovaciones e incrementos de renta.", updated: "Actualizado hoy" },
  ];
  return <><section className="report-highlight"><div><span>RENDIMIENTO ANUAL</span><h2>€79.620</h2><p>Flujo de caja neto · Ene–Ago 2026</p></div><div className="report-highlight-metrics"><div><span>Ingresos</span><strong>€103.740</strong></div><div><span>Gastos</span><strong>€24.120</strong></div><div><span>Margen</span><strong>76,7%</strong></div></div></section><div className="report-grid">{reportCards.map(({ icon: Icon, title, desc, updated }) => <article className="report-card" key={title}><span className="report-icon"><Icon size={20} /></span><div><h3>{title}</h3><p>{desc}</p><small>{updated}</small></div><button><Download size={16} /> Exportar</button></article>)}</div></>;
}

function SettingsView({ notify }: { notify: (message: string) => void }) {
  const [accent, setAccent] = useState("#2d7157");
  return <div className="settings-layout"><aside className="settings-nav"><button className="active">General</button><button>Marca y apariencia</button><button>Fiscalidad</button><button>Pagos</button><button>Notificaciones</button><button>Plantillas</button><button>Seguridad y auditoría</button></aside><section className="settings-content"><article className="settings-section"><div className="settings-heading"><div><h3>Empresa y localización</h3><p>Datos que aparecerán en contratos, recibos y comunicaciones.</p></div></div><div className="row g-3"><div className="col-md-6"><label className="form-label">Nombre comercial</label><input className="form-control" defaultValue="Rentora Gestión Patrimonial" /></div><div className="col-md-6"><label className="form-label">País</label><select className="form-select" defaultValue="ES"><option value="ES">España</option><option value="MX">México</option><option value="CO">Colombia</option><option value="US">Estados Unidos</option></select></div><div className="col-md-6"><label className="form-label">Moneda</label><select className="form-select"><option>EUR — Euro (€)</option><option>USD — Dólar ($)</option><option>MXN — Peso mexicano</option><option>COP — Peso colombiano</option></select></div><div className="col-md-6"><label className="form-label">Zona horaria</label><select className="form-select"><option>Europe/Madrid (UTC+2)</option><option>America/Mexico_City</option><option>America/Bogota</option></select></div><div className="col-md-6"><label className="form-label">Teléfono</label><input className="form-control" defaultValue="+34 910 245 862" /></div><div className="col-md-6"><label className="form-label">Dirección fiscal</label><input className="form-control" defaultValue="C. Serrano 55, 28006 Madrid" /></div></div></article><article className="settings-section"><div className="settings-heading"><div><h3>Apariencia del sistema</h3><p>Personaliza la experiencia de tu equipo e inquilinos.</p></div></div><div className="appearance-row"><div className="logo-upload"><span>R</span><div><strong>Logo de empresa</strong><small>PNG o JPG · Máximo 2 MB</small></div><button>Cambiar</button></div><div className="color-setting"><label>Color principal</label><div><input type="color" value={accent} onChange={e => setAccent(e.target.value)} /><code>{accent.toUpperCase()}</code></div></div></div></article><article className="settings-section"><div className="settings-heading"><div><h3>Fiscalidad y documentos</h3><p>Impuestos y formatos predeterminados para operaciones.</p></div></div><div className="row g-3"><div className="col-md-4"><label className="form-label">Impuesto</label><select className="form-select"><option>IVA</option><option>GST</option><option>Sin impuesto</option></select></div><div className="col-md-4"><label className="form-label">Porcentaje</label><div className="input-group"><input className="form-control" defaultValue="21" /><span className="input-group-text">%</span></div></div><div className="col-md-4"><label className="form-label">Formato de recibo</label><select className="form-select"><option>Clásico profesional</option><option>Compacto</option></select></div></div></article><div className="settings-actions"><span>Último guardado: hoy, 10:32</span><button className="btn-save" onClick={() => notify("Configuración guardada correctamente")}>Guardar cambios</button></div></section></div>;
}

export default function RentalDashboard() {
  const [page, setPage] = useState<PageKey>("panel");
  const [dark, setDark] = useState(false);
  const [sidebarOpen, setSidebarOpen] = useState(false);
  const [modalOpen, setModalOpen] = useState(false);
  const [toast, setToast] = useState("");
  const [query, setQuery] = useState("");
  const meta = pageTitles[page];
  const results = useMemo(() => query.length > 1 ? [...properties.map(x => ({ name: x.name, type: "Propiedad", target: "propiedades" as PageKey })), ...tenants.map(x => ({ name: x.name, type: "Inquilino", target: "inquilinos" as PageKey })), ...contracts.map(x => ({ name: x.code, type: "Contrato", target: "contratos" as PageKey }))].filter(x => x.name.toLowerCase().includes(query.toLowerCase())).slice(0, 5) : [], [query]);
  const notify = (message: string) => { setToast(message); window.setTimeout(() => setToast(""), 3000); };
  const go = (target: PageKey) => { setPage(target); setSidebarOpen(false); window.scrollTo({ top: 0, behavior: "smooth" }); };
  return <div className={`rental-app ${dark ? "dark-theme" : ""}`}>
    <aside className={`app-sidebar ${sidebarOpen ? "open" : ""}`}>
      <div className="brand-mark"><span>R</span><div><strong>Rentora</strong><small>GESTIÓN PATRIMONIAL</small></div><button className="mobile-close" onClick={() => setSidebarOpen(false)}><X size={20} /></button></div>
      <nav className="app-nav" aria-label="Navegación principal"><span className="nav-label">GESTIÓN</span>{navigation.map(({ key, label, icon: Icon, badge }) => <button className={page === key ? "active" : ""} key={key} onClick={() => go(key)}><Icon size={18} /><span>{label}</span>{badge && <b>{badge}</b>}</button>)}</nav>
      <div className="sidebar-footer"><button className={page === "configuracion" ? "active" : ""} onClick={() => go("configuracion")}><Settings size={18} /><span>Configuración</span></button><div className="owner-profile"><span>ML</span><div><strong>María López</strong><small>Propietaria</small></div><ChevronRight size={15} /></div></div>
    </aside>
    {sidebarOpen && <button className="sidebar-backdrop" aria-label="Cerrar menú" onClick={() => setSidebarOpen(false)} />}

    <main className="app-main">
      <header className="app-header"><button className="mobile-menu" onClick={() => setSidebarOpen(true)}><Menu size={21} /></button><div className="page-heading"><span>{meta.eyebrow}</span><h1>{meta.title}</h1><p>{meta.description}</p></div><div className="header-tools"><div className="global-search"><Search size={16} /><input value={query} onChange={e => setQuery(e.target.value)} placeholder="Buscar en Rentora..." />{results.length > 0 && <div className="search-results">{results.map((r, i) => <button key={`${r.name}-${i}`} onClick={() => { go(r.target); setQuery(""); }}><Search size={14} /><span><strong>{r.name}</strong><small>{r.type}</small></span></button>)}</div>}</div><button className="header-icon" onClick={() => setDark(!dark)} aria-label="Cambiar tema">{dark ? <Sun size={18} /> : <Moon size={18} />}</button><button className="header-icon notification" aria-label="Notificaciones"><Bell size={18} /><i /></button><button className="primary-action" onClick={() => page === "reportes" ? notify("Reporte financiero exportado") : page === "configuracion" ? notify("Configuración guardada correctamente") : setModalOpen(true)}>{page === "reportes" ? <Download size={16} /> : page === "configuracion" ? <Check size={16} /> : <Plus size={16} />}{meta.action}</button></div></header>
      <div className="mobile-pagebar"><div><span>{meta.eyebrow}</span><h1>{meta.title}</h1></div><button onClick={() => setModalOpen(true)}><Plus size={18} /></button></div>
      <div className="page-content">
        {page === "panel" && <DashboardView go={go} />}
        {page === "propiedades" && <PropertiesView />}
        {page === "inquilinos" && <TenantsView />}
        {page === "contratos" && <ContractsView />}
        {page === "pagos" && <PaymentsView />}
        {page === "tickets" && <TicketsView />}
        {page === "reportes" && <ReportsView />}
        {page === "configuracion" && <SettingsView notify={notify} />}
      </div>
    </main>

    {modalOpen && <div className="modal-shell" role="dialog" aria-modal="true" aria-labelledby="modal-title"><button className="modal-backdrop" onClick={() => setModalOpen(false)} aria-label="Cerrar" /><div className="quick-modal"><div className="modal-top"><div><span>ACCIÓN RÁPIDA</span><h2 id="modal-title">¿Qué quieres registrar?</h2></div><button onClick={() => setModalOpen(false)}><X size={19} /></button></div><div className="quick-grid"><button onClick={() => { go("propiedades"); setModalOpen(false); }}><span><Building2 size={20} /></span><strong>Propiedad</strong><small>Nueva unidad inmobiliaria</small></button><button onClick={() => { go("inquilinos"); setModalOpen(false); }}><span><UserRound size={20} /></span><strong>Inquilino</strong><small>Perfil y documentación</small></button><button onClick={() => { go("contratos"); setModalOpen(false); }}><span><FileSignature size={20} /></span><strong>Contrato</strong><small>Condiciones y rentas</small></button><button onClick={() => { go("pagos"); setModalOpen(false); }}><span><CircleDollarSign size={20} /></span><strong>Pago</strong><small>Ingreso o gasto manual</small></button><button onClick={() => { go("tickets"); setModalOpen(false); }}><span><TicketCheck size={20} /></span><strong>Ticket</strong><small>Incidencia o sugerencia</small></button><button onClick={() => { notify("Recibo PDF generado"); setModalOpen(false); }}><span><ReceiptText size={20} /></span><strong>Recibo</strong><small>Generar PDF al instante</small></button></div></div></div>}
    {toast && <div className="app-toast"><span><Check size={15} /></span>{toast}</div>}
  </div>;
}
