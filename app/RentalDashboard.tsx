"use client";

import { useEffect, useMemo, useRef, useState, type ReactNode } from "react";
import {
  AlertTriangle,
  Activity,
  BarChart3,
  Bell,
  Building2,
  CalendarDays,
  CalendarX2,
  ChevronLeft,
  Check,
  ChevronRight,
  CircleDollarSign,
  ClipboardCheck,
  Clock3,
  Download,
  Eye,
  FileSignature,
  FileSpreadsheet,
  FilePlus2,
  FileText,
  Handshake,
  Headphones,
  Home,
  ImagePlus,
  KeyRound,
  LayoutDashboard,
  LoaderCircle,
  LogOut,
  Menu,
  MessageSquareText,
  Moon,
  Pencil,
  PiggyBank,
  Plus,
  ReceiptText,
  RefreshCw,
  Search,
  ShieldCheck,
  Settings,
  Sun,
  TicketCheck,
  TrendingDown,
  TrendingUp,
  Trash2,
  UserRound,
  UsersRound,
  WalletCards,
  Wrench,
  X,
} from "lucide-react";
import PortfolioImportModal from "./PortfolioImportModal";
import PropertyFormModal from "./PropertyFormModal";
import PropertyPhotosModal from "./PropertyPhotosModal";
import TenantFormModal from "./TenantFormModal";
import ContractFormModal from "./ContractFormModal";
import DepositModal from "./DepositModal";
import HandoverModal from "./HandoverModal";
import InvoiceDetailModal from "./InvoiceDetailModal";
import RentAdjustmentModal from "./RentAdjustmentModal";
import { OverduePanel, OwnerStatementPanel } from "./ReportPanels";
import FiscalSettings from "./FiscalSettings";
import TaxReportPanel from "./TaxReportPanel";
import { ElectronicDocumentsPanel } from "./ElectronicInvoicing";
import { countryOptions, currencyOptions, timezoneOptions } from "./regions";
import TerminateContractModal from "./TerminateContractModal";
import PaymentFormModal from "./PaymentFormModal";
import { formatMoney, todayKey } from "./billingLabels";
import ExpenseFormModal from "./ExpenseFormModal";
import SupplierFormModal from "./SupplierFormModal";
import TicketFormModal from "./TicketFormModal";
import TicketDetailModal from "./TicketDetailModal";
import TenantSelfProfileModal from "./TenantSelfProfileModal";
import ChangePasswordModal from "./ChangePasswordModal";
import TwoFactorModal from "./TwoFactorModal";
import ProtectedAccounts from "./ProtectedAccounts";
import type { ProtectedAccount, TwoFactorActions } from "./api";
import AccountProfileModal from "./AccountProfileModal";
import AccessFormModal from "./AccessFormModal";
import CalendarEventModal from "./CalendarEventModal";
import ProfileAvatar from "./ProfileAvatar";
import PortfolioDashboard from "./PortfolioDashboard";
import { ApiError } from "./api";
import type {
  ApiAuditLog,
  FiscalActions,
  ApiContract,
  ApiDeposit,
  OwnerPayoutPayload,
  OwnerStatement,
  PaymentReportPayload,
  RentAdjustmentPayload,
  TerminationSettlement,
  DepositMovementPayload,
  InvoiceChargePayload,
  ApiDocument,
  ApiExpense,
  ApiSupplier,
  ApiNotification,
  ApiProperty,
  PortfolioImportActions,
  HandoverActions,
  PropertyPhotoActions,
  ApiTenant,
  ApiTicket,
  ApiInvitation,
  ApiKey,
  AccountProfilePayload,
  ApiCalendarEvent,
  CalendarEventPayload,
  PaymentPayload,
  CheckoutSession,
  TicketPayload,
  TicketUpdatePayload,
  TenantSelfProfilePayload,
  AuthUser,
  DashboardSummary,
  PropertyPayload,
  ContractPayload,
  DocumentPayload,
  ExpensePayload,
  SupplierPayload,
  FinancialReportFilters,
  GlobalSettings,
  SettingsPayload,
  TenantPayload,
} from "./api";

type PageKey =
  | "panel"
  | "propiedades"
  | "inquilinos"
  | "contratos"
  | "documentos"
  | "pagos"
  | "proveedores"
  | "tickets"
  | "calendario"
  | "reportes"
  | "configuracion";

type RentalDashboardProps = {
  user: AuthUser;
  properties: ApiProperty[] | null;
  tenants: ApiTenant[] | null;
  contracts: ApiContract[] | null;
  documents: ApiDocument[] | null;
  tickets: ApiTicket[] | null;
  calendarEvents: ApiCalendarEvent[] | null;
  expenses: ApiExpense[] | null;
  suppliers: ApiSupplier[] | null;
  auditLogs: ApiAuditLog[] | null;
  notifications: ApiNotification[] | null;
  summary: DashboardSummary | null;
  dashboardError: string | null;
  globalSettings: GlobalSettings;
  onCreateProperty: (payload: PropertyPayload) => Promise<void>;
  onUpdateProperty: (
    propertyId: string,
    payload: PropertyPayload,
  ) => Promise<void>;
  onDeleteProperty: (propertyId: string) => Promise<void>;
  propertyPhotos: PropertyPhotoActions;
  portfolioImport: PortfolioImportActions;
  fiscal: FiscalActions;
  electronicInvoicing: boolean;
  onFiscalChange: () => Promise<void>;
  onCreateTenant: (payload: TenantPayload) => Promise<void>;
  onUpdateTenant: (tenantId: string, payload: TenantPayload) => Promise<void>;
  onDeleteTenant: (tenantId: string) => Promise<void>;
  onCreateContract: (payload: ContractPayload) => Promise<void>;
  onUpdateContract: (
    contractId: string,
    payload: ContractPayload,
  ) => Promise<void>;
  onDeleteContract: (contractId: string) => Promise<void>;
  onCreateRenewalDraft: (contractId: string) => Promise<void>;
  onActivateRenewal: (contractId: string) => Promise<void>;
  onGenerateContractRents: (contractId: string) => Promise<string>;
  onDownloadContract: (contract: ApiContract) => Promise<void>;
  onDownloadReceipt: (invoiceId: string, code: string) => Promise<void>;
  onUploadDocument: (payload: DocumentPayload) => Promise<void>;
  onDeleteDocument: (documentId: string) => Promise<void>;
  onDownloadDocument: (document: ApiDocument) => Promise<void>;
  onCreatePayment: (payload: PaymentPayload) => Promise<void>;
  onReversePayment: (paymentId: string, reason: string) => Promise<void>;
  onReportPayment: (payload: PaymentReportPayload) => Promise<void>;
  onConfirmPayment: (paymentId: string) => Promise<void>;
  onRejectPayment: (paymentId: string, reason: string) => Promise<void>;
  onPreviewTermination: (contractId: string, lastDay: string) => Promise<TerminationSettlement>;
  onTerminateContract: (contractId: string, lastDay: string, reason: string) => Promise<void>;
  onAddRentAdjustment: (contractId: string, payload: RentAdjustmentPayload) => Promise<void>;
  onRemoveRentAdjustment: (contractId: string, adjustmentId: string) => Promise<void>;
  onLoadOwnerStatement: (month: string, ownerId?: string) => Promise<OwnerStatement>;
  onDownloadOwnerStatement: (month: string, ownerId?: string) => Promise<void>;
  onRecordOwnerPayout: (payload: OwnerPayoutPayload) => Promise<OwnerStatement>;
  onVoidOwnerPayout: (payoutId: string) => Promise<OwnerStatement>;
  handovers: HandoverActions;
  onAddInvoiceCharge: (invoiceId: string, payload: InvoiceChargePayload) => Promise<void>;
  onRemoveInvoiceCharge: (invoiceId: string, lineId: string) => Promise<void>;
  onLoadDeposit: (contractId: string) => Promise<ApiDeposit>;
  onRecordDeposit: (contractId: string, payload: DepositMovementPayload) => Promise<ApiDeposit>;
  onVoidDeposit: (contractId: string, movementId: string) => Promise<ApiDeposit>;
  onCreatePaymentCheckout: (invoiceId: string, gateway: "stripe" | "mercado_pago") => Promise<CheckoutSession>;
  onSaveSettings: (payload: SettingsPayload) => Promise<void>;
  onCreateExpense: (payload: ExpensePayload) => Promise<void>;
  onUpdateExpense: (
    expenseId: string,
    payload: ExpensePayload,
  ) => Promise<void>;
  onDeleteExpense: (expenseId: string) => Promise<void>;
  onCreateSupplier: (payload: SupplierPayload) => Promise<void>;
  onUpdateSupplier: (supplierId: string, payload: SupplierPayload) => Promise<void>;
  onDeleteSupplier: (supplierId: string) => Promise<void>;
  onCreateTicket: (payload: TicketPayload) => Promise<void>;
  onUpdateTicket: (
    ticketId: string,
    payload: TicketUpdatePayload,
  ) => Promise<void>;
  onUploadTicketEvidence: (ticketId: string, file: File) => Promise<void>;
  onDownloadTicketEvidence: (documentId: string, name: string) => Promise<void>;
  onCreateTicketMessage: (
    ticketId: string,
    body: string,
    internal: boolean,
  ) => Promise<void>;
  onCreateCalendarEvent: (payload: CalendarEventPayload) => Promise<void>;
  onUpdateCalendarEvent: (eventId: string, payload: CalendarEventPayload) => Promise<void>;
  onDeleteCalendarEvent: (eventId: string) => Promise<void>;
  onLoadCalendarEvents: (range: { from: string; to: string }) => Promise<void>;
  onUpdateMyProfile: (payload: TenantSelfProfilePayload) => Promise<void>;
  onUpdateMyAccount: (payload: AccountProfilePayload) => Promise<void>;
  twoFactor: TwoFactorActions;
  onLoadProtectedAccounts: () => Promise<ProtectedAccount[]>;
  onResetTwoFactor: (userId: string, password: string) => Promise<void>;
  onChangePassword: (payload: { current_password: string; password: string; password_confirmation: string }) => Promise<void>;
  onCreateInvitation: (payload: { name: string; email: string; role: "owner" | "tenant" }) => Promise<{ data: { id: string; expires_at: string; email_delivered: boolean; activation_url?: string | null } }>;
  invitations: ApiInvitation[] | null;
  onLoadInvitations: () => Promise<void>;
  onRevokeInvitation: (id: string) => Promise<void>;
  apiKeys: ApiKey[] | null;
  onCreateApiKey: (payload: { name: string; scope: "read" | "read_write" }) => Promise<{ data: ApiKey & { token: string } }>;
  onRevokeApiKey: (id: string) => Promise<void>;
  onMarkNotificationRead: (notificationId: string) => Promise<void>;
  onMarkAllNotificationsRead: () => Promise<void>;
  onRetryNotification: (notificationId: string) => Promise<void>;
  onSendTestNotification: (channel: "email" | "whatsapp") => Promise<void>;
  onExportFinancialReport: (filters?: FinancialReportFilters) => Promise<void>;
  onLogout: () => void;
};

const navigation: {
  key: PageKey;
  label: string;
  icon: typeof Home;
}[] = [
  { key: "panel", label: "Panel", icon: LayoutDashboard },
  { key: "propiedades", label: "Propiedades", icon: Building2 },
  { key: "inquilinos", label: "Inquilinos", icon: UsersRound },
  { key: "contratos", label: "Contratos", icon: FileSignature },
  { key: "documentos", label: "Documentos", icon: FileText },
  { key: "pagos", label: "Cobros y pagos", icon: WalletCards },
  { key: "proveedores", label: "Proveedores", icon: Handshake },
  { key: "tickets", label: "Mantenimiento", icon: Wrench },
  { key: "calendario", label: "Calendario", icon: CalendarDays },
  { key: "reportes", label: "Reportes", icon: BarChart3 },
];

const pageTitles: Record<
  PageKey,
  { eyebrow: string; title: string; description: string; action: string }
> = {
  panel: {
    eyebrow: "",
    title: "Resumen de la cartera",
    description: "",
    action: "Nueva operación",
  },
  propiedades: {
    eyebrow: "Cartera inmobiliaria",
    title: "Propiedades",
    description: "Administra unidades, ocupación, documentos e historial.",
    action: "Nueva propiedad",
  },
  inquilinos: {
    eyebrow: "Relaciones",
    title: "Inquilinos",
    description: "Perfiles, contratos, saldos y comunicación centralizada.",
    action: "Nuevo inquilino",
  },
  contratos: {
    eyebrow: "Rentas",
    title: "Contratos",
    description: "Vigencia, condiciones, renovaciones y rentas automáticas.",
    action: "Nuevo contrato",
  },
  documentos: {
    eyebrow: "Archivo seguro",
    title: "Documentos",
    description: "Contratos firmados, identificaciones y archivos del alquiler.",
    action: "Subir documento",
  },
  pagos: {
    eyebrow: "Tesorería",
    title: "Cobros y pagos",
    description: "Controla recibos, vencimientos y conciliación de pagos.",
    action: "Registrar pago",
  },
  proveedores: {
    eyebrow: "Red de servicios",
    title: "Proveedores",
    description: "Contactos, especialidades y datos fiscales para gastos e incidencias.",
    action: "Nuevo proveedor",
  },
  tickets: {
    eyebrow: "Atención",
    title: "Mantenimiento",
    description: "Incidencias, prioridades, proveedores y seguimiento.",
    action: "Nuevo ticket",
  },
  calendario: {
    eyebrow: "Planificación",
    title: "Calendario",
    description: "Rentas, vencimientos, visitas y mantenimientos en una sola agenda.",
    action: "Nuevo evento",
  },
  reportes: {
    eyebrow: "Inteligencia financiera",
    title: "Reportes",
    description: "Analiza rentabilidad, flujo de caja y morosidad.",
    action: "Exportar reporte",
  },
  configuracion: {
    eyebrow: "Administración",
    title: "Configuración global",
    description: "Localización, marca, fiscalidad y comunicaciones.",
    action: "Guardar cambios",
  },
};

function Status({ value }: { value: string }) {
  const tone = /Pagado|Activo|Alquilado|Al día|Resuelto/.test(value)
    ? "success"
    : /Atrasado|Alta/.test(value)
      ? "danger"
      : /Pendiente|Vence|Media|proceso|Por confirmar|Fin programado/.test(value)
        ? "warning"
        : "neutral";
  return (
    <span className={`status-badge ${tone}`}>
      <i />
      {value}
    </span>
  );
}

function todayLabel() {
  const label = new Date().toLocaleDateString("es-ES", { weekday: "long", day: "numeric", month: "long", year: "numeric" });
  return label.charAt(0).toUpperCase() + label.slice(1);
}

function Kpi({
  icon: Icon,
  label,
  value,
  trend,
  tone,
}: {
  icon: typeof Home;
  label: string;
  value: string;
  trend: string;
  tone: string;
}) {
  return (
    <article className="metric-card card border-0">
      <div className={`metric-icon ${tone}`}>
        <Icon size={18} />
      </div>
      <span>{label}</span>
      <strong>{value}</strong>
      <small className={tone === "red" ? "negative" : "positive"}>
        {trend}
      </small>
    </article>
  );
}

function TenantPortalView({
  user,
  contracts,
  documents,
  onDownloadContract,
  onOpenHandovers,
  tickets,
  currency,
  go,
  onEditProfile,
}: {
  user: AuthUser;
  contracts: ApiContract[] | null;
  documents: ApiDocument[] | null;
  onDownloadContract: (contract: ApiContract) => Promise<void>;
  onOpenHandovers: (contract: ApiContract) => void;
  tickets: ApiTicket[] | null;
  currency: string;
  go: (page: PageKey) => void;
  onEditProfile: () => void;
}) {
  const [downloadingContract, setDownloadingContract] = useState(false);
  const [contractDownloadError, setContractDownloadError] = useState("");
  const activeContract = (contracts ?? []).find((contract) => contract.status === "active") ?? (contracts ?? [])[0];
  const upcomingRent = activeContract?.rent_adjustments.find((adjustment) => adjustment.effective_from.slice(0, 10) > todayKey());
  const invoices = (contracts ?? []).flatMap((contract) => contract.invoices);
  const openInvoices = invoices.filter((invoice) => invoice.balance_minor > 0);
  const overdueInvoices = openInvoices.filter((invoice) => invoice.status === "overdue");
  const paidInvoices = invoices.filter((invoice) => invoice.status === "paid");
  const pendingTotal = openInvoices.reduce((sum, invoice) => sum + invoice.balance_minor, 0);
  const openTickets = (tickets ?? []).filter((ticket) => !["resolved", "closed"].includes(ticket.status));
  const formatDate = (value?: string) => value
    ? new Intl.DateTimeFormat("es-ES", { dateStyle: "medium" }).format(new Date(`${value.slice(0, 10)}T00:00:00`))
    : "—";

  return (
    <div className="tenant-portal">
      <section className="tenant-welcome">
        <div><span>PORTAL DEL INQUILINO</span><h2>Hola, {user.name.split(" ")[0]}</h2><p>Consulta tu renta, contrato y solicitudes desde un solo lugar.</p></div>
        <button onClick={() => go("pagos")}><WalletCards size={17} /> Ver mis pagos</button>
      </section>
      <section className="row g-3 mt-1">
        <div className="col-6 col-xl-3"><Kpi icon={ReceiptText} label="Saldo pendiente" value={contracts ? formatMoney(pendingTotal, currency) : "—"} trend={`${openInvoices.length} recibos abiertos`} tone={overdueInvoices.length ? "red" : "green"} /></div>
        <div className="col-6 col-xl-3"><Kpi icon={AlertTriangle} label="Pagos atrasados" value={contracts ? String(overdueInvoices.length) : "—"} trend={overdueInvoices.length ? "Requieren atención" : "Todo al día"} tone={overdueInvoices.length ? "red" : "green"} /></div>
        <div className="col-6 col-xl-3"><Kpi icon={ReceiptText} label="Recibos pagados" value={contracts ? String(paidInvoices.length) : "—"} trend="Disponibles para descargar" tone="blue" /></div>
        <div className="col-6 col-xl-3"><Kpi icon={MessageSquareText} label="Solicitudes abiertas" value={tickets ? String(openTickets.length) : "—"} trend="Mantenimiento y consultas" tone="amber" /></div>
      </section>
      <section className="row g-3 mt-1">
        <div className="col-12 col-xl-7">
          <article className="content-card tenant-contract-card h-100">
            <div className="section-head"><div><span>MI CONTRATO</span><h3>{activeContract?.code ?? "Sin contrato activo"}</h3></div>{activeContract && <div className="tenant-contract-head-actions"><Status value={{ active: "Activo", expired: "Vencido", terminated: "Finalizado", draft: "Borrador" }[activeContract.status]} /><button className="btn-outline-finance" type="button" onClick={() => onOpenHandovers(activeContract)}><ClipboardCheck size={15} /> Actas</button><button className="btn-outline-finance" type="button" disabled={downloadingContract} onClick={async () => { setDownloadingContract(true); setContractDownloadError(""); try { await onDownloadContract(activeContract); } catch { setContractDownloadError("No se pudo generar el contrato. Inténtalo de nuevo."); } finally { setDownloadingContract(false); } }}>{downloadingContract ? <LoaderCircle className="spin" size={15} /> : <Download size={15} />} Descargar PDF</button></div>}</div>
            {contractDownloadError && <div className="table-action-error mt-2">{contractDownloadError}</div>}
            {activeContract ? <div className="tenant-contract-grid"><div><span>Propiedad</span><strong>{activeContract.property.name}</strong><small>{activeContract.property.code}</small></div><div><span>Renta mensual</span><strong>{formatMoney(activeContract.monthly_rent_minor, activeContract.currency)}</strong><small>{upcomingRent ? `Desde el ${formatDate(upcomingRent.effective_from)}: ${formatMoney(upcomingRent.new_rent_minor, activeContract.currency)}` : `Día ${activeContract.billing_day} de cada mes`}</small></div><div><span>Vigencia</span><strong>{formatDate(activeContract.end_date)}</strong><small>Inicio: {formatDate(activeContract.start_date)}</small></div><div><span>Depósito</span><strong>{formatMoney(activeContract.deposit_minor, activeContract.currency)}</strong><small>Registrado en el contrato</small></div></div> : <div className="table-empty"><FileSignature size={25} /><strong>No hay un contrato asociado</strong><small>Contacta al propietario o administrador.</small></div>}
          </article>
        </div>
        <div className="col-12 col-xl-5">
          <article className="content-card tenant-actions-card h-100"><div className="section-head"><div><span>ACCESOS RÁPIDOS</span><h3>¿Qué necesitas?</h3></div></div><button onClick={onEditProfile}><span><UserRound size={17} /></span><div><strong>Actualizar mi perfil</strong><small>Teléfono, contacto de emergencia y avisos</small></div><ChevronRight size={16} /></button><button onClick={() => go("pagos")}><span><Download size={17} /></span><div><strong>Descargar recibos</strong><small>Consulta pagos pendientes y pagados</small></div><ChevronRight size={16} /></button><button onClick={() => go("documentos")}><span><FileText size={17} /></span><div><strong>Contrato y documentos</strong><small>{documents === null ? "Cargando archivo" : `${documents.length} archivos disponibles`}</small></div><ChevronRight size={16} /></button><button onClick={() => go("tickets")}><span><Wrench size={17} /></span><div><strong>Reportar una incidencia</strong><small>Envía una queja o solicitud</small></div><ChevronRight size={16} /></button></article>
        </div>
      </section>
      <article className="content-card tenant-ticket-summary mt-3"><div className="section-head"><div><span>SEGUIMIENTO</span><h3>Solicitudes recientes</h3></div><button className="link-button" onClick={() => go("tickets")}>Ver todas</button></div>{tickets === null ? <div className="table-empty compact"><LoaderCircle className="spin" size={20} /></div> : openTickets.length ? openTickets.slice(0, 3).map((ticket) => <button key={ticket.id} onClick={() => go("tickets")}><span className="attention-icon blue"><Wrench size={15} /></span><div><strong>{ticket.subject}</strong><small>{ticket.property.name} · {ticket.code}</small></div><Status value={ticket.status === "open" ? "Pendiente" : "En proceso"} /><ChevronRight size={15} /></button>) : <div className="table-empty compact"><TicketCheck size={24} /><strong>No tienes solicitudes abiertas</strong></div>}</article>
    </div>
  );
}

const calendarTypeMeta: Record<ApiCalendarEvent["type"], { label: string; color: string }> = {
  inspection: { label: "Inspección", color: "#7c5ce0" },
  visit: { label: "Visita", color: "#169a8f" },
  maintenance: { label: "Mantenimiento", color: "#e77738" },
  reminder: { label: "Recordatorio", color: "#3874ff" },
  other: { label: "Otro", color: "#6d7785" },
  rent_due: { label: "Renta", color: "#3874ff" },
  lease_expiry: { label: "Contrato", color: "#f0a43a" },
};

const calendarMonths = ["Enero", "Febrero", "Marzo", "Abril", "Mayo", "Junio", "Julio", "Agosto", "Septiembre", "Octubre", "Noviembre", "Diciembre"];
const calendarWeekdays = ["Lun", "Mar", "Mié", "Jue", "Vie", "Sáb", "Dom"];

function calendarDateKey(value: string | Date) {
  const date = typeof value === "string" ? new Date(value) : value;
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;
}

function monthRange(cursor: Date) {
  const start = new Date(cursor.getFullYear(), cursor.getMonth(), 1);
  const end = new Date(cursor.getFullYear(), cursor.getMonth() + 1, 0);
  const toKey = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;
  return { from: toKey(start), to: toKey(end) };
}

function CalendarView({
  user,
  events,
  onEdit,
  onLoad,
}: {
  user: AuthUser;
  events: ApiCalendarEvent[] | null;
  onEdit: (event: ApiCalendarEvent) => void;
  onLoad: (range: { from: string; to: string }) => Promise<void>;
}) {
  const [cursor, setCursor] = useState(() => new Date());
  const [selected, setSelected] = useState<ApiCalendarEvent | null>(null);
  const range = useMemo(() => monthRange(cursor), [cursor]);
  const canManage = user.role === "admin" || user.role === "owner";
  const today = calendarDateKey(new Date());

  useEffect(() => { void onLoad(range).catch(() => undefined); }, [onLoad, range]);

  const eventsByDay = useMemo(() => (events ?? []).reduce<Record<string, ApiCalendarEvent[]>>((grouped, event) => {
    const key = calendarDateKey(event.starts_at);
    (grouped[key] ??= []).push(event);
    return grouped;
  }, {}), [events]);
  const days = useMemo(() => {
    const first = new Date(cursor.getFullYear(), cursor.getMonth(), 1);
    const offset = (first.getDay() + 6) % 7;
    const lastDay = new Date(cursor.getFullYear(), cursor.getMonth() + 1, 0).getDate();
    return Array.from({ length: Math.ceil((offset + lastDay) / 7) * 7 }, (_, index) => {
      const number = index - offset + 1;
      return number >= 1 && number <= lastDay ? new Date(cursor.getFullYear(), cursor.getMonth(), number) : null;
    });
  }, [cursor]);
  const upcoming = [...(events ?? [])]
    .filter((event) => event.starts_at >= new Date().toISOString())
    .sort((a, b) => a.starts_at.localeCompare(b.starts_at))
    .slice(0, 5);

  const changeMonth = (delta: number) => setCursor((current) => new Date(current.getFullYear(), current.getMonth() + delta, 1));

  return <section className="calendar-layout">
    <div className="calendar-card">
      <div className="calendar-toolbar">
        <div><span>AGENDA OPERATIVA</span><h2>{calendarMonths[cursor.getMonth()]} {cursor.getFullYear()}</h2></div>
        <div className="calendar-toolbar-actions"><button type="button" onClick={() => setCursor(new Date())}>Hoy</button><div><button type="button" aria-label="Mes anterior" onClick={() => changeMonth(-1)}><ChevronLeft size={17} /></button><button type="button" aria-label="Mes siguiente" onClick={() => changeMonth(1)}><ChevronRight size={17} /></button></div></div>
      </div>
      <div className="calendar-weekdays">{calendarWeekdays.map((day) => <span key={day}>{day}</span>)}</div>
      <div className="calendar-grid">
        {days.map((day, index) => {
          if (!day) return <div className="calendar-day muted" key={`blank-${index}`} />;
          const key = calendarDateKey(day);
          const dayEvents = eventsByDay[key] ?? [];
          return <div className={`calendar-day ${key === today ? "today" : ""}`} key={key}>
            <span className="calendar-day-number">{day.getDate()}</span>
            <div className="calendar-day-events">
              {dayEvents.slice(0, 3).map((event) => {
                const meta = calendarTypeMeta[event.type];
                return <button key={event.id} type="button" className="calendar-event-chip" style={{ "--event-color": event.color || meta.color } as React.CSSProperties} onClick={() => {
                  setSelected(event);
                  if (canManage && event.editable) onEdit(event);
                }} title={event.title} aria-label={event.title}><i /><span>{event.type === "rent_due" && event.property ? `Renta ${event.property.name}` : event.title}</span></button>;
              })}
              {dayEvents.length > 3 && <small>+{dayEvents.length - 3} más</small>}
            </div>
          </div>;
        })}
      </div>
    </div>
    <aside className="calendar-side">
      <div className="calendar-side-card">
        <div className="section-head compact"><div><span>PRÓXIMAMENTE</span><h2>Tu agenda</h2></div></div>
        {events === null ? <p className="calendar-empty"><LoaderCircle className="spin" size={16} /> Cargando agenda…</p> : upcoming.length === 0 ? <p className="calendar-empty">No hay eventos próximos en este periodo.</p> : <div className="calendar-upcoming">{upcoming.map((event) => {
          const meta = calendarTypeMeta[event.type];
          return <button type="button" key={event.id} onClick={() => { setSelected(event); if (canManage && event.editable) onEdit(event); }}><span style={{ backgroundColor: event.color || meta.color }}>{new Date(event.starts_at).getDate()}<small>{new Date(event.starts_at).toLocaleDateString("es-ES", { month: "short" }).replace(".", "")}</small></span><div><strong>{event.title}</strong><small>{meta.label}{event.property ? ` · ${event.property.name}` : ""}</small></div></button>;
        })}</div>}
      </div>
      <div className="calendar-side-card calendar-legend"><span>TIPOS DE EVENTO</span>{Object.entries(calendarTypeMeta).slice(0, 6).map(([key, item]) => <small key={key}><i style={{ backgroundColor: item.color }} />{item.label}</small>)}</div>
      {selected && !selected.editable && <div className="calendar-side-card calendar-detail"><span>EVENTO AUTOMÁTICO</span><strong>{selected.title}</strong><p>{selected.description}</p><small>Este evento se actualiza desde los contratos o cobros; no requiere edición manual.</small></div>}
      {user.role === "tenant" && <div className="calendar-note"><CalendarDays size={17} /><p>Solo ves eventos vinculados a tu alquiler. Para reprogramar una visita, abre un ticket.</p></div>}
    </aside>
  </section>;
}

/** Portada de la propiedad. Abre la galería. */
function PropertyCover({ property, onOpen }: { property: ApiProperty; onOpen: () => void }) {
  const cover = property.photos?.[0];
  // Se recuerda el enlace que falló para volver a intentarlo cuando se renueve.
  const [failedUrl, setFailedUrl] = useState("");
  const count = property.photos?.length ?? 0;
  const label = count ? `Ver las fotos de ${property.name}` : `Añadir fotos a ${property.name}`;
  return (
    <button type="button" className="property-thumb property-cover" onClick={onOpen} aria-label={label} title={count ? `${count} ${count === 1 ? "foto" : "fotos"}` : "Añadir fotos"}>
      {cover && cover.thumbnail_url !== failedUrl
        ? <img src={cover.thumbnail_url} alt="" loading="lazy" onError={() => setFailedUrl(cover.thumbnail_url)} />
        : cover ? <Building2 size={18} /> : <ImagePlus size={18} />}
    </button>
  );
}

function PropertiesView({
  data,
  onPhotos,
  onImport,
  onEdit,
  onDelete,
}: {
  data: ApiProperty[] | null;
  onPhotos: (property: ApiProperty) => void;
  onImport: () => void;
  onEdit: (property: ApiProperty) => void;
  onDelete: (property: ApiProperty) => Promise<void>;
}) {
  const [search, setSearch] = useState("");
  const [statusFilter, setStatusFilter] = useState<
    "all" | ApiProperty["status"]
  >("all");
  const [deletingId, setDeletingId] = useState<string | null>(null);
  const [actionError, setActionError] = useState("");
  const rows = data ?? [];
  const rented = rows.filter((property) => property.status === "rented").length;
  const available = rows.filter(
    (property) => property.status === "available",
  ).length;
  const maintenance = rows.filter(
    (property) => property.status === "maintenance",
  ).length;
  const statusLabel = {
    rented: "Alquilado",
    available: "Disponible",
    maintenance: "Mantenimiento",
  } as const;
  const typeLabel = {
    house: "Casa",
    apartment: "Apartamento",
    commercial: "Local",
  } as const;
  const filteredRows = rows.filter((property) => {
    const matchesStatus =
      statusFilter === "all" || property.status === statusFilter;
    const term = search.trim().toLocaleLowerCase("es");
    const matchesSearch =
      term === "" ||
      [property.name, property.code, property.city, property.address_line].some(
        (value) => value.toLocaleLowerCase("es").includes(term),
      );
    return matchesStatus && matchesSearch;
  });

  const tabs: { key: typeof statusFilter; label: string; count: number }[] = [
    { key: "all", label: "Todas", count: rows.length },
    { key: "rented", label: "Alquiladas", count: rented },
    { key: "available", label: "Disponibles", count: available },
    { key: "maintenance", label: "Mantenimiento", count: maintenance },
  ];

  const remove = async (property: ApiProperty) => {
    if (
      !window.confirm(
        `¿Eliminar ${property.name}? Esta acción retirará la propiedad del panel.`,
      )
    )
      return;

    setDeletingId(property.id);
    setActionError("");
    try {
      await onDelete(property);
    } catch {
      setActionError(
        "No se pudo eliminar la propiedad. Comprueba que no tenga contratos asociados.",
      );
    } finally {
      setDeletingId(null);
    }
  };

  return (
    <>
      <section className="mini-stats">
        <div>
          <span>Total propiedades</span>
          <strong>{data ? rows.length : "—"}</strong>
          <small>Registradas en PostgreSQL</small>
        </div>
        <div>
          <span>Alquiladas</span>
          <strong>{data ? rented : "—"}</strong>
          <small>Ocupación actual</small>
        </div>
        <div>
          <span>Disponibles</span>
          <strong>{data ? available : "—"}</strong>
          <small>Listas para alquilar</small>
        </div>
        <div>
          <span>En mantenimiento</span>
          <strong>{data ? maintenance : "—"}</strong>
          <small>Fuera de disponibilidad</small>
        </div>
      </section>
      <article className="content-card table-card">
        <div className="module-toolbar">
          <div className="module-tabs">
            {tabs.map((tab) => (
              <button
                key={tab.key}
                className={statusFilter === tab.key ? "active" : ""}
                onClick={() => setStatusFilter(tab.key)}
              >
                {tab.label} {tab.count}
              </button>
            ))}
          </div>
          <div className="toolbar-actions">
            <label className="table-search">
              <Search size={15} />
              <input
                value={search}
                onChange={(event) => setSearch(event.target.value)}
                placeholder="Buscar propiedad..."
              />
            </label>
            <button type="button" className="filter-btn" onClick={onImport}><FileSpreadsheet size={15} /> Importar</button>
          </div>
        </div>
        {actionError && <div className="table-action-error">{actionError}</div>}
        <div className="table-responsive">
          <table className="table align-middle">
            <thead>
              <tr>
                <th>PROPIEDAD</th>
                <th>PROPIETARIO</th>
                <th>CARACTERÍSTICAS</th>
                <th>ESTADO</th>
                <th />
              </tr>
            </thead>
            <tbody>
              {data === null ? (
                <tr>
                  <td colSpan={5}>
                    <div className="table-empty">
                      <LoaderCircle className="spin" size={22} />
                      <strong>Cargando propiedades…</strong>
                    </div>
                  </td>
                </tr>
              ) : rows.length === 0 ? (
                <tr>
                  <td colSpan={5}>
                    <div className="table-empty">
                      <Building2 size={25} />
                      <strong>Aún no hay propiedades registradas</strong>
                      <small>
                        Usa “Nueva propiedad” para crear la primera o “Importar” para traerlas desde Excel.
                      </small>
                    </div>
                  </td>
                </tr>
              ) : filteredRows.length === 0 ? (
                <tr>
                  <td colSpan={5}>
                    <div className="table-empty compact">
                      <Search size={23} />
                      <strong>No hay resultados para esta búsqueda</strong>
                      <small>
                        Prueba con otro nombre, código, ciudad o estado.
                      </small>
                    </div>
                  </td>
                </tr>
              ) : (
                filteredRows.map((property) => (
                  <tr key={property.id}>
                    <td>
                      <div className="entity-cell">
                        <PropertyCover property={property} onOpen={() => onPhotos(property)} />
                        <div>
                          <strong>{property.name}</strong>
                          <small>
                            {property.address_line}, {property.city} ·{" "}
                            {property.code}
                          </small>
                        </div>
                      </div>
                    </td>
                    <td>
                      <strong className="body-strong">
                        {property.owner?.name ?? "Sin asignar"}
                      </strong>
                      <small className="d-block">
                        {property.owner?.email ?? typeLabel[property.type]}
                      </small>
                    </td>
                    <td>
                      <strong>
                        {property.bedrooms ?? 0} hab. ·{" "}
                        {property.bathrooms ?? 0} baños
                      </strong>
                      <small className="d-block">
                        {property.area_m2
                          ? `${property.area_m2} m²`
                          : typeLabel[property.type]}
                      </small>
                    </td>
                    <td>
                      <Status value={statusLabel[property.status]} />
                    </td>
                    <td>
                      <div className="row-actions">
                        <button
                          className="icon-action"
                          aria-label={`Editar ${property.name}`}
                          title="Editar"
                          onClick={() => onEdit(property)}
                        >
                          <Pencil size={15} />
                        </button>
                        <button
                          className="icon-action danger"
                          aria-label={`Eliminar ${property.name}`}
                          title="Eliminar"
                          disabled={deletingId === property.id}
                          onClick={() => void remove(property)}
                        >
                          {deletingId === property.id ? (
                            <LoaderCircle className="spin" size={15} />
                          ) : (
                            <Trash2 size={15} />
                          )}
                        </button>
                      </div>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
        <div className="table-foot">
          <span>
            Mostrando {filteredRows.length} de {rows.length} propiedades
          </span>
          <div>
            <button disabled>Anterior</button>
            <button disabled>Siguiente</button>
          </div>
        </div>
      </article>
    </>
  );
}

function TenantsView({
  data,
  currency,
  onImport,
  onEdit,
  onDelete,
}: {
  data: ApiTenant[] | null;
  currency: string;
  onImport: () => void;
  onEdit: (tenant: ApiTenant) => void;
  onDelete: (tenant: ApiTenant) => Promise<void>;
}) {
  const [search, setSearch] = useState("");
  const [filter, setFilter] = useState<"all" | "active" | "balance" | "inactive">(
    "all",
  );
  const [deletingId, setDeletingId] = useState<string | null>(null);
  const [actionError, setActionError] = useState("");
  const rows = data ?? [];
  const active = rows.filter((tenant) => tenant.status === "active").length;
  const withBalance = rows.filter((tenant) => tenant.balance_minor > 0).length;
  const inactive = rows.filter((tenant) => tenant.status === "inactive").length;
  const filteredRows = rows.filter((tenant) => {
    const matchesFilter =
      filter === "all" ||
      (filter === "balance"
        ? tenant.balance_minor > 0
        : tenant.status === filter);
    const term = search.trim().toLocaleLowerCase("es");
    const matchesSearch =
      term === "" ||
      [
        tenant.name,
        tenant.email,
        tenant.phone ?? "",
        tenant.active_lease?.property?.name ?? "",
      ].some((value) => value.toLocaleLowerCase("es").includes(term));
    return matchesFilter && matchesSearch;
  });
  const tabs = [
    { key: "all" as const, label: "Todos", count: rows.length },
    { key: "active" as const, label: "Activos", count: active },
    { key: "balance" as const, label: "Con saldo", count: withBalance },
    { key: "inactive" as const, label: "Archivados", count: inactive },
  ];

  const remove = async (tenant: ApiTenant) => {
    if (!window.confirm(`¿Archivar a ${tenant.name}?`)) return;
    setDeletingId(tenant.id);
    setActionError("");
    try {
      await onDelete(tenant);
    } catch (caught) {
      setActionError(
        caught instanceof Error
          ? caught.message
          : "No se pudo archivar el inquilino.",
      );
    } finally {
      setDeletingId(null);
    }
  };

  const initials = (name: string) =>
    name
      .split(" ")
      .filter(Boolean)
      .map((part) => part[0])
      .slice(0, 2)
      .join("")
      .toUpperCase();
  const date = (value?: string | null) =>
    value
      ? new Intl.DateTimeFormat("es-ES").format(
          new Date(`${value.slice(0, 10)}T00:00:00`),
        )
      : "—";

  return (
    <>
      <section className="info-banner">
        <div className="banner-icon">
          <MessageSquareText size={19} />
        </div>
        <div>
          <strong>Comunicación centralizada</strong>
          <p>
            Todos los mensajes, avisos de cobro e incidencias quedan asociados
            al perfil del inquilino.
          </p>
        </div>
        <button>
          Ver bandeja <ChevronRight size={14} />
        </button>
      </section>
      <article className="content-card table-card">
        <div className="module-toolbar">
          <div className="module-tabs">
            {tabs.map((tab) => (
              <button
                key={tab.key}
                className={filter === tab.key ? "active" : ""}
                onClick={() => setFilter(tab.key)}
              >
                {tab.label} {tab.count}
              </button>
            ))}
          </div>
          <div className="toolbar-actions">
            <label className="table-search">
              <Search size={15} />
              <input
                value={search}
                onChange={(event) => setSearch(event.target.value)}
                placeholder="Buscar inquilino..."
              />
            </label>
            <button type="button" className="filter-btn" onClick={onImport}><FileSpreadsheet size={15} /> Importar</button>
          </div>
        </div>
        {actionError && <div className="table-action-error">{actionError}</div>}
        <div className="table-responsive">
          <table className="table align-middle">
            <thead>
              <tr>
                <th>INQUILINO</th>
                <th>PROPIEDAD</th>
                <th>DESDE</th>
                <th>SALDO</th>
                <th>ESTADO</th>
                <th />
              </tr>
            </thead>
            <tbody>
              {data === null ? (
                <tr>
                  <td colSpan={6}>
                    <div className="table-empty">
                      <LoaderCircle className="spin" size={22} />
                      <strong>Cargando inquilinos…</strong>
                    </div>
                  </td>
                </tr>
              ) : rows.length === 0 ? (
                <tr>
                  <td colSpan={6}>
                    <div className="table-empty">
                      <UsersRound size={25} />
                      <strong>Aún no hay inquilinos registrados</strong>
                      <small>Usa “Nuevo inquilino” para crear el primero.</small>
                    </div>
                  </td>
                </tr>
              ) : filteredRows.length === 0 ? (
                <tr>
                  <td colSpan={6}>
                    <div className="table-empty compact">
                      <Search size={23} />
                      <strong>No hay resultados para esta búsqueda</strong>
                      <small>Prueba con otro nombre, correo o propiedad.</small>
                    </div>
                  </td>
                </tr>
              ) : (
                filteredRows.map((tenant) => (
                  <tr key={tenant.id}>
                    <td>
                      <div className="entity-cell">
                        <span className="avatar">{initials(tenant.name)}</span>
                        <div>
                          <strong>{tenant.name}</strong>
                          <small>{tenant.email}</small>
                        </div>
                      </div>
                    </td>
                    <td>
                      <strong className="body-strong">
                        {tenant.active_lease?.property?.name ??
                          "Sin contrato activo"}
                      </strong>
                      <small className="d-block">
                        {tenant.active_lease?.code ??
                          tenant.phone ??
                          "Sin teléfono"}
                      </small>
                    </td>
                    <td>{date(tenant.active_lease?.start_date)}</td>
                    <td>
                      <strong
                        className={
                          tenant.balance_minor > 0 ? "text-danger" : ""
                        }
                      >
                        {formatMoney(tenant.balance_minor, currency)}
                      </strong>
                    </td>
                    <td>
                      <Status
                        value={
                          tenant.status === "inactive"
                            ? "Archivado"
                            : tenant.balance_minor > 0
                              ? "Atrasado"
                              : "Al día"
                        }
                      />
                    </td>
                    <td>
                      <div className="row-actions">
                        <button
                          className="icon-action"
                          aria-label={`Editar ${tenant.name}`}
                          title="Editar"
                          onClick={() => onEdit(tenant)}
                        >
                          <Pencil size={15} />
                        </button>
                        <button
                          className="icon-action danger"
                          aria-label={`Archivar ${tenant.name}`}
                          title="Archivar"
                          disabled={deletingId === tenant.id}
                          onClick={() => void remove(tenant)}
                        >
                          {deletingId === tenant.id ? (
                            <LoaderCircle className="spin" size={15} />
                          ) : (
                            <Trash2 size={15} />
                          )}
                        </button>
                      </div>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
        <div className="table-foot">
          <span>
            Mostrando {filteredRows.length} de {rows.length} inquilinos
          </span>
          <div>
            <button disabled>Anterior</button>
            <button disabled>Siguiente</button>
          </div>
        </div>
      </article>
    </>
  );
}

function ContractsView({
  data,
  currency,
  onImport,
  onEdit,
  onDelete,
  onRenew,
  onActivateRenewal,
  onGenerate,
  onDownloadPdf,
  onDeposit,
  onHandovers,
  onAdjustRent,
  onTerminate,
}: {
  data: ApiContract[] | null;
  currency: string;
  onImport: () => void;
  onEdit: (contract: ApiContract) => void;
  onDelete: (contract: ApiContract) => Promise<void>;
  onRenew: (contract: ApiContract) => Promise<void>;
  onActivateRenewal: (contract: ApiContract) => Promise<void>;
  onGenerate: (contract: ApiContract) => Promise<void>;
  onDownloadPdf: (contract: ApiContract) => Promise<void>;
  onDeposit: (contract: ApiContract) => void;
  onHandovers: (contract: ApiContract) => void;
  onAdjustRent: (contract: ApiContract) => void;
  onTerminate: (contract: ApiContract) => void;
}) {
  const [search, setSearch] = useState("");
  const [filter, setFilter] = useState<"all" | "active" | "draft" | "expired" | "terminated">("all");
  const [workingId, setWorkingId] = useState<string | null>(null);
  const [actionError, setActionError] = useState("");
  const [actionSuccess, setActionSuccess] = useState("");
  const [today] = useState(() => new Date());
  const rows = data ?? [];
  const active = rows.filter((contract) => contract.status === "active").length;
  const draft = rows.filter((contract) => contract.status === "draft").length;
  const expiring = rows.filter((contract) => {
    const days = (new Date(`${contract.end_date.slice(0, 10)}T00:00:00`).getTime() - today.getTime()) / 86400000;
    return contract.status === "active" && days >= 0 && days <= 30;
  }).length;
  const filteredRows = rows.filter((contract) => {
    const matchesFilter = filter === "all" || contract.status === filter;
    const term = search.trim().toLocaleLowerCase("es");
    return matchesFilter && (term === "" || [contract.code, contract.property.name, contract.tenant.name].some((value) => value.toLocaleLowerCase("es").includes(term)));
  });
  const statusLabel = (contract: ApiContract) => {
    if (contract.status === "active" && contract.terminated_on) return "Fin programado";
    if (contract.status === "active") return contract.end_date <= new Date(today.getTime() + 30 * 86400000).toISOString().slice(0, 10) ? "Vence pronto" : "Activo";
    return { draft: "Borrador", expired: "Vencido", terminated: "Finalizado" }[contract.status];
  };
  const date = (value: string) => new Intl.DateTimeFormat("es-ES").format(new Date(`${value.slice(0, 10)}T00:00:00`));
  const execute = async (contract: ApiContract, action: "generate" | "delete" | "pdf" | "renew" | "activate") => {
    if (action === "delete" && !window.confirm(`¿Eliminar el borrador ${contract.code}?`)) return;
    setWorkingId(contract.id);
    setActionError("");
    setActionSuccess("");
    try {
      if (action === "generate") await onGenerate(contract);
      else if (action === "pdf") await onDownloadPdf(contract);
      else if (action === "renew") {
        await onRenew(contract);
        setActionSuccess(`Se creó el borrador de renovación de ${contract.code}.`);
      }
      else if (action === "activate") {
        await onActivateRenewal(contract);
        setActionSuccess(`La renovación ${contract.code} está activa y el contrato anterior se cerró.`);
      }
      else await onDelete(contract);
    } catch (caught) {
      setActionError(caught instanceof Error ? caught.message : "No se pudo completar la operación.");
    } finally {
      setWorkingId(null);
    }
  };

  return (
    <>
      <section className="contract-summary">
        <div>
          <span className="summary-icon green">
            <FileSignature size={20} />
          </span>
          <div>
            <strong>{data ? active : "—"}</strong>
            <small>Contratos activos</small>
          </div>
        </div>
        <div>
          <span className="summary-icon amber">
            <Clock3 size={20} />
          </span>
          <div>
            <strong>{data ? expiring : "—"}</strong>
            <small>Vencen en 30 días</small>
          </div>
        </div>
        <div>
          <span className="summary-icon blue">
            <ReceiptText size={20} />
          </span>
          <div>
            <strong>{data ? formatMoney(rows.filter((contract) => contract.status === "active").reduce((sum, contract) => sum + contract.monthly_rent_minor, 0), currency) : "—"}</strong>
            <small>Renta mensual generada</small>
          </div>
        </div>
      </section>
      <article className="content-card table-card">
        <div className="module-toolbar">
          <div className="module-tabs">
            {[
              { key: "all" as const, label: "Todos", count: rows.length },
              { key: "active" as const, label: "Activos", count: active },
              { key: "draft" as const, label: "Borradores", count: draft },
              { key: "expired" as const, label: "Vencidos", count: rows.filter((contract) => contract.status === "expired").length },
              { key: "terminated" as const, label: "Finalizados", count: rows.filter((contract) => contract.status === "terminated").length },
            ].map((tab) => (
              <button key={tab.key} className={filter === tab.key ? "active" : ""} onClick={() => setFilter(tab.key)}>{tab.label} {tab.count}</button>
            ))}
          </div>
          <div className="toolbar-actions">
            <label className="table-search"><Search size={15} /><input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Buscar contrato..." /></label>
            <button type="button" className="filter-btn" onClick={onImport}><FileSpreadsheet size={15} /> Importar</button>
          </div>
        </div>
        {actionError && <div className="table-action-error">{actionError}</div>}
        {actionSuccess && <div className="table-action-success">{actionSuccess}</div>}
        <div className="table-responsive">
          <table className="table align-middle">
            <thead>
              <tr>
                <th>CONTRATO</th>
                <th>PROPIEDAD / INQUILINO</th>
                <th>VIGENCIA</th>
                <th>RENTA</th>
                <th>ESTADO</th>
                <th />
              </tr>
            </thead>
            <tbody>
              {data === null ? <tr><td colSpan={6}><div className="table-empty"><LoaderCircle className="spin" size={22} /><strong>Cargando contratos…</strong></div></td></tr> : rows.length === 0 ? <tr><td colSpan={6}><div className="table-empty"><FileSignature size={25} /><strong>Aún no hay contratos registrados</strong><small>Usa “Nuevo contrato” para formalizar el primero.</small></div></td></tr> : filteredRows.length === 0 ? <tr><td colSpan={6}><div className="table-empty compact"><Search size={23} /><strong>No hay resultados para esta búsqueda</strong></div></td></tr> : filteredRows.map((contract) => (
                <tr key={contract.id}>
                  <td>
                    <div className="document-cell">
                      <FileText size={17} />
                      <strong>{contract.code}</strong>
                    </div>
                  </td>
                  <td>
                    <strong className="body-strong">{contract.property.name}</strong>
                    <small className="d-block">{contract.tenant.name}</small>
                  </td>
                  <td>{date(contract.start_date)} — {date(contract.end_date)}</td>
                  <td>
                    <strong>{formatMoney(contract.monthly_rent_minor, contract.currency)}</strong>
                  </td>
                  <td>
                    <Status value={statusLabel(contract)} />
                  </td>
                  <td>
                    <div className="row-actions">
                      <button className="icon-action" aria-label={`Descargar contrato ${contract.code}`} title="Descargar contrato PDF" disabled={workingId === contract.id} onClick={() => void execute(contract, "pdf")}>{workingId === contract.id ? <LoaderCircle className="spin" size={15} /> : <Download size={15} />}</button>
                      {contract.deposit_minor > 0 && <button className="icon-action" aria-label={`Ver el depósito de ${contract.code}`} title="Depósito" onClick={() => onDeposit(contract)}><PiggyBank size={15} /></button>}
                      {contract.status !== "draft" && <button className="icon-action" aria-label={`Actas de entrega y salida de ${contract.code}`} title="Actas de entrega y salida" onClick={() => onHandovers(contract)}><ClipboardCheck size={15} /></button>}
                      {contract.status === "active" && <button className="icon-action" aria-label={`Actualizar la renta de ${contract.code}`} title="Actualizar la renta" onClick={() => onAdjustRent(contract)}><TrendingUp size={15} /></button>}
                      <button className="icon-action" aria-label={`Editar ${contract.code}`} title="Editar" onClick={() => onEdit(contract)}><Pencil size={15} /></button>
                      {contract.status === "active" && <button className="icon-action" aria-label={`Generar recibos de ${contract.code}`} title="Generar recibos" disabled={workingId === contract.id} onClick={() => void execute(contract, "generate")}>{workingId === contract.id ? <LoaderCircle className="spin" size={15} /> : <ReceiptText size={15} />}</button>}
                      {contract.status !== "draft" && <button className="icon-action" aria-label={`Crear renovación de ${contract.code}`} title="Crear borrador de renovación" disabled={workingId === contract.id} onClick={() => void execute(contract, "renew")}>{workingId === contract.id ? <LoaderCircle className="spin" size={15} /> : <FilePlus2 size={15} />}</button>}
                      {(contract.status === "active" || contract.status === "expired") && <button className="icon-action danger" aria-label={`Finalizar ${contract.code}`} title="Finalizar contrato" onClick={() => onTerminate(contract)}><CalendarX2 size={15} /></button>}
                      {contract.status === "draft" && contract.previous_lease_id && <button className="icon-action" aria-label={`Activar renovación ${contract.code}`} title="Activar renovación" disabled={workingId === contract.id} onClick={() => void execute(contract, "activate")}>{workingId === contract.id ? <LoaderCircle className="spin" size={15} /> : <Check size={15} />}</button>}
                      {contract.status === "draft" && <button className="icon-action danger" aria-label={`Eliminar ${contract.code}`} title="Eliminar borrador" disabled={workingId === contract.id} onClick={() => void execute(contract, "delete")}>{workingId === contract.id ? <LoaderCircle className="spin" size={15} /> : <Trash2 size={15} />}</button>}
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <div className="table-foot"><span>Mostrando {filteredRows.length} de {rows.length} contratos</span><div><button disabled>Anterior</button><button disabled>Siguiente</button></div></div>
      </article>
    </>
  );
}

function DocumentsView({
  user,
  data,
  contracts,
  onUpload,
  onDownload,
  onDelete,
}: {
  user: AuthUser;
  data: ApiDocument[] | null;
  contracts: ApiContract[] | null;
  onUpload: (payload: DocumentPayload) => Promise<void>;
  onDownload: (document: ApiDocument) => Promise<void>;
  onDelete: (documentId: string) => Promise<void>;
}) {
  const [leaseId, setLeaseId] = useState("");
  const [type, setType] = useState<ApiDocument["type"]>("contract");
  const [file, setFile] = useState<File | null>(null);
  const [uploading, setUploading] = useState(false);
  const [downloadingId, setDownloadingId] = useState<string | null>(null);
  const [deletingId, setDeletingId] = useState<string | null>(null);
  const [error, setError] = useState("");
  const manager = user.role !== "tenant";
  const labels: Record<ApiDocument["type"], string> = {
    contract: "Contrato",
    identity: "Identificación",
    property: "Propiedad",
    receipt: "Recibo",
    maintenance: "Mantenimiento",
    other: "Otro",
  };
  const rows = data ?? [];

  const submit = async (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const form = event.currentTarget;
    if (!file || !leaseId) {
      setError("Selecciona un contrato y un archivo.");
      return;
    }
    setUploading(true);
    setError("");
    try {
      await onUpload({ file, type, lease_id: leaseId });
      setFile(null);
      setType("contract");
      form.reset();
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "No se pudo subir el documento.");
    } finally {
      setUploading(false);
    }
  };

  const download = async (document: ApiDocument) => {
    setDownloadingId(document.id);
    setError("");
    try {
      await onDownload(document);
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "No se pudo descargar el documento.");
    } finally {
      setDownloadingId(null);
    }
  };

  const remove = async (document: ApiDocument) => {
    if (!window.confirm(`¿Eliminar ${document.name}?`)) return;
    setDeletingId(document.id);
    setError("");
    try {
      await onDelete(document.id);
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "No se pudo eliminar el documento.");
    } finally {
      setDeletingId(null);
    }
  };

  return (
    <section className="documents-view">
      {manager && (
        <form className="content-card document-upload-card" onSubmit={submit}>
          <div className="section-head">
            <div><span>ARCHIVO PRIVADO</span><h3>Subir un documento</h3></div>
            <ShieldCheck size={21} />
          </div>
          <p className="document-helper">El archivo queda protegido y solo será visible para el equipo autorizado y el inquilino del contrato.</p>
          <div className="row g-3 align-items-end">
            <div className="col-12 col-lg-4">
              <label className="form-label" htmlFor="document-lease">Contrato</label>
              <select id="document-lease" className="form-select" value={leaseId} onChange={(event) => setLeaseId(event.target.value)} required>
                <option value="">Seleccionar contrato</option>
                {(contracts ?? []).map((contract) => <option key={contract.id} value={contract.id}>{contract.code} · {contract.tenant.name} · {contract.property.name}</option>)}
              </select>
            </div>
            <div className="col-6 col-lg-2">
              <label className="form-label" htmlFor="document-type">Tipo</label>
              <select id="document-type" className="form-select" value={type} onChange={(event) => setType(event.target.value as ApiDocument["type"])}>
                {Object.entries(labels).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
              </select>
            </div>
            <div className="col-12 col-lg-4">
              <label className="form-label" htmlFor="document-file">Archivo</label>
              <input id="document-file" className="form-control" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx" onChange={(event) => setFile(event.target.files?.[0] ?? null)} required />
            </div>
            <div className="col-6 col-lg-2 d-grid">
              <button className="btn-save" type="submit" disabled={uploading || (contracts ?? []).length === 0}>
                {uploading ? <LoaderCircle className="spin" size={17} /> : <Plus size={17} />}
                {uploading ? "Subiendo" : "Subir"}
              </button>
            </div>
          </div>
          <small className="document-limit">PDF, imágenes o Word · máximo 10 MB</small>
        </form>
      )}

      {error && <div className="alert alert-danger mt-3" role="alert">{error}</div>}

      <article className="content-card document-list-card mt-3">
        <div className="section-head">
          <div><span>{manager ? "REPOSITORIO" : "MI ARCHIVO"}</span><h3>{manager ? "Documentos registrados" : "Contrato y documentos"}</h3></div>
          <span className="document-count">{data === null ? "…" : `${rows.length} archivo${rows.length === 1 ? "" : "s"}`}</span>
        </div>
        {data === null ? (
          <div className="table-empty"><LoaderCircle className="spin" size={24} /><strong>Cargando documentos…</strong></div>
        ) : rows.length === 0 ? (
          <div className="table-empty"><FileText size={26} /><strong>Aún no hay documentos disponibles</strong><small>{manager ? "Sube el contrato firmado u otro archivo asociado." : "El propietario todavía no ha compartido archivos de tu alquiler."}</small></div>
        ) : (
          <div className="document-grid">
            {rows.map((document) => (
              <div className="document-item" key={document.id}>
                <span className="document-file-icon"><FileText size={21} /></span>
                <div className="document-info">
                  <div><Status value={labels[document.type]} /><small>{new Intl.DateTimeFormat("es-ES", { dateStyle: "medium" }).format(new Date(document.created_at))}</small></div>
                  <strong title={document.name}>{document.name}</strong>
                  <p>{document.lease?.code ?? "Sin contrato"} · {document.property?.name ?? document.tenant?.name ?? "Documento general"}</p>
                  <small>{document.mime_type} · {document.size_bytes < 1048576 ? `${Math.max(1, Math.round(document.size_bytes / 1024))} KB` : `${(document.size_bytes / 1048576).toFixed(1)} MB`}</small>
                </div>
                <div className="document-actions">
                  <button className="icon-action" type="button" onClick={() => void download(document)} disabled={downloadingId === document.id} title="Descargar documento" aria-label={`Descargar ${document.name}`}>
                    {downloadingId === document.id ? <LoaderCircle className="spin" size={16} /> : <Download size={16} />}
                  </button>
                  {manager && <button className="icon-action danger" type="button" onClick={() => void remove(document)} disabled={deletingId === document.id} title="Eliminar documento" aria-label={`Eliminar ${document.name}`}>
                    {deletingId === document.id ? <LoaderCircle className="spin" size={16} /> : <Trash2 size={16} />}
                  </button>}
                </div>
              </div>
            ))}
          </div>
        )}
      </article>
    </section>
  );
}

function PaymentsView({
  contracts,
  currency,
  isTenant,
  onlineGateways,
  onCheckout,
  onDownloadReceipt,
  onOpenInvoice,
}: {
  contracts: ApiContract[] | null;
  currency: string;
  isTenant: boolean;
  onlineGateways: Array<"stripe" | "mercado_pago">;
  onCheckout: (invoiceId: string, gateway: "stripe" | "mercado_pago") => Promise<CheckoutSession>;
  onDownloadReceipt: (invoiceId: string, code: string) => Promise<void>;
  onOpenInvoice: (invoiceId: string) => void;
}) {
  const [search, setSearch] = useState("");
  const [filter, setFilter] = useState<"all" | "pending" | "paid" | "overdue" | "review">("all");
  const [checkingOut, setCheckingOut] = useState<string | null>(null);
  const [checkoutError, setCheckoutError] = useState("");
  const [downloadingReceipt, setDownloadingReceipt] = useState<string | null>(null);
  const [receiptError, setReceiptError] = useState("");
  const rows = (contracts ?? []).flatMap((contract) =>
    contract.invoices.map((invoice) => ({ ...invoice, contract })),
  );
  const pending = rows.filter((invoice) => invoice.status === "pending");
  const overdue = rows.filter((invoice) => invoice.status === "overdue");
  const paid = rows.filter((invoice) => invoice.status === "paid");
  const inReview = (invoice: (typeof rows)[number]) => invoice.payments?.some((payment) => payment.status === "pending") ?? false;
  const review = rows.filter(inReview);
  const filteredRows = rows.filter((invoice) => {
    const matchesFilter = filter === "all" || (filter === "review" ? inReview(invoice) : invoice.status === filter);
    const term = search.trim().toLocaleLowerCase("es");
    return matchesFilter && (term === "" || [invoice.code, invoice.contract.tenant.name, invoice.contract.property.name].some((value) => value.toLocaleLowerCase("es").includes(term)));
  });
  const paymentMethod = (method?: string) =>
    ({ cash: "Efectivo", bank_transfer: "Transferencia", card: "Tarjeta", direct_debit: "Domiciliación", other: "Otro" })[method ?? ""] ?? "—";
  const statusLabel = (status: string) =>
    ({ pending: "Pendiente", overdue: "Atrasado", paid: "Pagado", cancelled: "Anulado" })[status] ?? status;
  const date = (value: string) => new Intl.DateTimeFormat("es-ES").format(new Date(`${value.slice(0, 10)}T00:00:00`));
  const collected = rows.reduce((sum, invoice) => sum + invoice.total_minor - invoice.balance_minor, 0);
  const downloadReceipt = async (invoice: (typeof rows)[number]) => {
    setDownloadingReceipt(invoice.id);
    setReceiptError("");
    try {
      await onDownloadReceipt(invoice.id, invoice.code);
    } catch (caught) {
      setReceiptError(caught instanceof Error ? caught.message : "No se pudo generar el recibo PDF.");
    } finally {
      setDownloadingReceipt(null);
    }
  };
  const startCheckout = async (invoiceId: string, gateway: "stripe" | "mercado_pago") => {
    setCheckingOut(`${invoiceId}:${gateway}`);
    setCheckoutError("");
    try {
      const checkout = await onCheckout(invoiceId, gateway);
      window.location.assign(checkout.checkout_url);
    } catch (caught) {
      setCheckoutError(caught instanceof Error ? caught.message : "No se pudo iniciar el pago en línea.");
    } finally {
      setCheckingOut(null);
    }
  };

  return (
    <>
      <section className="finance-overview">
        <div className="finance-main">
          <span>COBRADO ACUMULADO</span>
          <strong>{contracts ? formatMoney(collected, currency) : "—"}</strong>
          <small>
            <TrendingUp size={14} /> Recibos conciliados
          </small>
        </div>
        <div>
          <span>PENDIENTE</span>
          <strong>{contracts ? formatMoney(pending.reduce((sum, invoice) => sum + invoice.balance_minor, 0), currency) : "—"}</strong>
          <small>{pending.length} recibos</small>
        </div>
        <div>
          <span>ATRASADO</span>
          <strong className="text-danger">{contracts ? formatMoney(overdue.reduce((sum, invoice) => sum + invoice.balance_minor, 0), currency) : "—"}</strong>
          <small>{overdue.length} recibos</small>
        </div>
        <div>
          <span>PAGADOS</span>
          <strong>{contracts ? formatMoney(paid.reduce((sum, invoice) => sum + invoice.total_minor, 0), currency) : "—"}</strong>
          <small>{paid.length} recibos</small>
        </div>
      </section>
      <article className="content-card table-card">
        {(checkoutError || receiptError) && <div className="alert alert-danger m-3 mb-0" role="alert">{checkoutError || receiptError}</div>}
        <div className="module-toolbar">
          <div className="module-tabs">
            {[
              { key: "all" as const, label: "Todos", count: rows.length },
              { key: "pending" as const, label: "Pendientes", count: pending.length },
              { key: "paid" as const, label: "Pagados", count: paid.length },
              { key: "overdue" as const, label: "Atrasados", count: overdue.length },
              ...(review.length > 0 ? [{ key: "review" as const, label: "Por confirmar", count: review.length }] : []),
            ].map((tab) => <button key={tab.key} className={filter === tab.key ? "active" : ""} onClick={() => setFilter(tab.key)}>{tab.label} {tab.count}</button>)}
          </div>
          <div className="toolbar-actions"><label className="table-search"><Search size={15} /><input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Buscar recibo o inquilino..." /></label></div>
        </div>
        <div className="table-responsive">
          <table className="table align-middle">
            <thead>
              <tr>
                <th>RECIBO</th>
                <th>INQUILINO / PROPIEDAD</th>
                <th>VENCIMIENTO</th>
                <th>MÉTODO</th>
                <th>IMPORTE</th>
                <th>ESTADO</th>
                <th />
              </tr>
            </thead>
            <tbody>
              {contracts === null ? <tr><td colSpan={7}><div className="table-empty"><LoaderCircle className="spin" size={22} /><strong>Cargando cobros…</strong></div></td></tr> : rows.length === 0 ? <tr><td colSpan={7}><div className="table-empty"><ReceiptText size={25} /><strong>Aún no hay recibos generados</strong><small>Activa un contrato y genera sus rentas para comenzar.</small></div></td></tr> : filteredRows.length === 0 ? <tr><td colSpan={7}><div className="table-empty compact"><Search size={23} /><strong>No hay resultados para esta búsqueda</strong></div></td></tr> : filteredRows.map((invoice) => (
                <tr key={invoice.id}>
                  <td>
                    <strong className="receipt-code">{invoice.code}</strong>
                  </td>
                  <td>
                    <strong className="body-strong">{invoice.contract.tenant.name}</strong>
                    <small className="d-block">{invoice.contract.property.name}</small>
                  </td>
                  <td>{date(invoice.due_at)}</td>
                  <td>{paymentMethod(invoice.payments?.filter((payment) => payment.status === "succeeded").at(-1)?.method)}</td>
                  <td>
                    <strong className={invoice.balance_minor > 0 ? "text-danger" : ""}>{formatMoney(invoice.balance_minor || invoice.total_minor, invoice.currency)}</strong>
                  </td>
                  <td>
                    <Status value={inReview(invoice) ? "Por confirmar" : statusLabel(invoice.status)} />
                  </td>
                  <td>
                    <div className="row-actions justify-content-end">
                      {isTenant && invoice.balance_minor > 0 && onlineGateways.map((gateway) => (
                        <button key={gateway} className="icon-action" onClick={() => void startCheckout(invoice.id, gateway)} disabled={checkingOut !== null} title={`Pagar con ${gateway === "stripe" ? "Stripe" : "Mercado Pago"}`} aria-label={`Pagar el recibo ${invoice.code} con ${gateway === "stripe" ? "Stripe" : "Mercado Pago"}`}>
                          {checkingOut === `${invoice.id}:${gateway}` ? <LoaderCircle className="spin" size={16} /> : <CircleDollarSign size={16} />}
                        </button>
                      ))}
                      {isTenant && invoice.balance_minor > 0 && !inReview(invoice) && <button className="icon-action" onClick={() => onOpenInvoice(invoice.id)} title="Comunicar un pago" aria-label={`Comunicar un pago del recibo ${invoice.code}`}><WalletCards size={16} /></button>}
                      <button className="icon-action" onClick={() => onOpenInvoice(invoice.id)} title="Ver cargos y pagos" aria-label={`Ver cargos y pagos del recibo ${invoice.code}`}><Eye size={16} /></button>
                      <button className="icon-action" onClick={() => void downloadReceipt(invoice)} disabled={downloadingReceipt !== null} title="Descargar recibo PDF" aria-label={`Descargar recibo ${invoice.code} en PDF`}>{downloadingReceipt === invoice.id ? <LoaderCircle className="spin" size={16} /> : <Download size={16} />}</button>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <div className="table-foot"><span>Mostrando {filteredRows.length} de {rows.length} recibos</span><div><button disabled>Anterior</button><button disabled>Siguiente</button></div></div>
      </article>
    </>
  );
}

function ExpensesView({
  data,
  currency,
  onEdit,
  onDelete,
}: {
  data: ApiExpense[] | null;
  currency: string;
  onEdit: (expense: ApiExpense) => void;
  onDelete: (expense: ApiExpense) => Promise<void>;
}) {
  const [search, setSearch] = useState("");
  const [deletingId, setDeletingId] = useState<string | null>(null);
  const rows = data ?? [];
  const total = rows.reduce((sum, expense) => sum + expense.amount_minor, 0);
  const term = search.trim().toLocaleLowerCase("es");
  const filtered = rows.filter((expense) =>
    term === "" || [expense.description, expense.category, expense.vendor ?? "", expense.property.name]
      .some((value) => value.toLocaleLowerCase("es").includes(term)),
  );
  const categoryLabel: Record<string, string> = {
    maintenance: "Mantenimiento",
    repair: "Reparación",
    utilities: "Suministros",
    insurance: "Seguro",
    taxes: "Impuestos",
    management: "Administración",
    other: "Otro",
  };
  const remove = async (expense: ApiExpense) => {
    if (!window.confirm(`¿Eliminar el gasto “${expense.description}”?`)) return;
    setDeletingId(expense.id);
    try {
      await onDelete(expense);
    } finally {
      setDeletingId(null);
    }
  };

  return (
    <article className="content-card table-card expenses-card">
      <div className="section-head">
        <div>
          <span>GASTOS POR PROPIEDAD</span>
          <h3>Registro de gastos</h3>
        </div>
        <strong className="expense-total">{data ? formatMoney(total, currency) : "—"}</strong>
      </div>
      <div className="module-toolbar">
        <p className="toolbar-caption">Mantenimiento, suministros, impuestos y proveedores.</p>
        <div className="toolbar-actions"><label className="table-search"><Search size={15} /><input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Buscar gasto o propiedad..." /></label></div>
      </div>
      <div className="table-responsive">
        <table className="table align-middle">
          <thead><tr><th>FECHA / CATEGORÍA</th><th>CONCEPTO</th><th>PROPIEDAD</th><th>PROVEEDOR</th><th>IMPORTE</th><th>FISCAL</th><th /></tr></thead>
          <tbody>
            {data === null ? <tr><td colSpan={7}><div className="table-empty"><LoaderCircle className="spin" size={22} /><strong>Cargando gastos…</strong></div></td></tr> : rows.length === 0 ? <tr><td colSpan={7}><div className="table-empty"><TrendingDown size={25} /><strong>Aún no hay gastos registrados</strong><small>Registra el primer gasto para calcular el flujo de caja real.</small></div></td></tr> : filtered.length === 0 ? <tr><td colSpan={7}><div className="table-empty compact"><Search size={23} /><strong>No hay resultados para esta búsqueda</strong></div></td></tr> : filtered.map((expense) => <tr key={expense.id}>
              <td><strong className="body-strong">{new Intl.DateTimeFormat("es-ES").format(new Date(`${expense.incurred_at.slice(0, 10)}T00:00:00`))}</strong><small className="d-block">{categoryLabel[expense.category] ?? expense.category}</small></td>
              <td><strong className="body-strong">{expense.description}</strong>{expense.document_key && <small className="d-block">{expense.document_key}</small>}</td>
              <td><strong className="body-strong">{expense.property.name}</strong><small className="d-block">{expense.property.code}</small></td>
              <td>{expense.vendor ?? "—"}</td>
              <td><strong className="text-danger">− {formatMoney(expense.amount_minor, expense.currency)}</strong></td>
              <td><Status value={expense.deductible ? "Deducible" : "No deducible"} /></td>
              <td><div className="row-actions"><button className="icon-action" onClick={() => onEdit(expense)} aria-label={`Editar ${expense.description}`} title="Editar"><Pencil size={15} /></button><button className="icon-action danger" onClick={() => void remove(expense)} disabled={deletingId === expense.id} aria-label={`Eliminar ${expense.description}`} title="Eliminar">{deletingId === expense.id ? <LoaderCircle className="spin" size={15} /> : <Trash2 size={15} />}</button></div></td>
            </tr>)}
          </tbody>
        </table>
      </div>
      <div className="table-foot"><span>Mostrando {filtered.length} de {rows.length} gastos</span></div>
    </article>
  );
}

function SuppliersView({
  data,
  onEdit,
  onDelete,
}: {
  data: ApiSupplier[] | null;
  onEdit: (supplier: ApiSupplier) => void;
  onDelete: (supplier: ApiSupplier) => Promise<void>;
}) {
  const [search, setSearch] = useState("");
  const [deletingId, setDeletingId] = useState<string | null>(null);
  const rows = data ?? [];
  const term = search.trim().toLocaleLowerCase("es");
  const filtered = rows.filter((supplier) => term === "" || [supplier.name, supplier.category ?? "", supplier.contact_name ?? "", supplier.email ?? "", supplier.phone ?? ""]
    .some((value) => value.toLocaleLowerCase("es").includes(term)));
  const remove = async (supplier: ApiSupplier) => {
    if (!window.confirm(`¿Eliminar el proveedor “${supplier.name}”? Los gastos anteriores conservarán su nombre.`)) return;
    setDeletingId(supplier.id);
    try { await onDelete(supplier); } finally { setDeletingId(null); }
  };

  return (
    <article className="content-card table-card expenses-card">
      <div className="section-head">
        <div><span>DIRECTORIO DE SERVICIOS</span><h3>Proveedores registrados</h3></div>
        <strong className="expense-total">{data ? rows.filter((supplier) => supplier.active).length : "—"} activos</strong>
      </div>
      <div className="module-toolbar">
        <p className="toolbar-caption">Úsalos al registrar gastos y asignar mantenimiento.</p>
        <div className="toolbar-actions"><label className="table-search"><Search size={15} /><input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Buscar proveedor..." /></label></div>
      </div>
      <div className="table-responsive">
        <table className="table align-middle">
          <thead><tr><th>PROVEEDOR</th><th>ESPECIALIDAD</th><th>CONTACTO</th><th>DATOS FISCALES</th><th>ESTADO</th><th /></tr></thead>
          <tbody>
            {data === null ? <tr><td colSpan={6}><div className="table-empty"><LoaderCircle className="spin" size={22} /><strong>Cargando proveedores…</strong></div></td></tr> : rows.length === 0 ? <tr><td colSpan={6}><div className="table-empty"><Wrench size={25} /><strong>Aún no hay proveedores registrados</strong><small>Crea tu directorio para agilizar gastos y mantenimientos.</small></div></td></tr> : filtered.length === 0 ? <tr><td colSpan={6}><div className="table-empty compact"><Search size={23} /><strong>No hay resultados para esta búsqueda</strong></div></td></tr> : filtered.map((supplier) => <tr key={supplier.id}>
              <td><strong className="body-strong">{supplier.name}</strong><small className="d-block">{supplier.email ?? supplier.phone ?? "Sin datos de contacto"}</small></td>
              <td>{supplier.category ?? "—"}</td>
              <td><strong className="body-strong">{supplier.contact_name ?? "—"}</strong>{supplier.phone && <small className="d-block">{supplier.phone}</small>}</td>
              <td>{supplier.tax_id ?? "—"}</td>
              <td><Status value={supplier.active ? "Activo" : "Inactivo"} /></td>
              <td><div className="row-actions"><button className="icon-action" onClick={() => onEdit(supplier)} aria-label={`Editar ${supplier.name}`} title="Editar"><Pencil size={15} /></button><button className="icon-action danger" onClick={() => void remove(supplier)} disabled={deletingId === supplier.id} aria-label={`Eliminar ${supplier.name}`} title="Eliminar">{deletingId === supplier.id ? <LoaderCircle className="spin" size={15} /> : <Trash2 size={15} />}</button></div></td>
            </tr>)}
          </tbody>
        </table>
      </div>
      <div className="table-foot"><span>Mostrando {filtered.length} de {rows.length} proveedores</span></div>
    </article>
  );
}

function TicketsView({
  data,
  onOpen,
}: {
  data: ApiTicket[] | null;
  onOpen: (ticket: ApiTicket) => void;
}) {
  const rows = data ?? [];
  const columns: { status: ApiTicket["status"]; label: string }[] = [
    { status: "open", label: "ABIERTOS" },
    { status: "in_progress", label: "EN PROCESO" },
    { status: "resolved", label: "RESUELTOS" },
  ];
  const open = rows.filter((ticket) => ticket.status === "open").length;
  const inProgress = rows.filter((ticket) => ticket.status === "in_progress").length;
  const resolved = rows.filter((ticket) => ticket.status === "resolved").length;

  return (
    <div className="ticket-layout">
      <section className="ticket-board">
        {data === null ? <div className="table-empty"><LoaderCircle className="spin" size={22} /><strong>Cargando incidencias…</strong></div> : columns.map((column) => {
          const tickets = rows.filter((ticket) => ticket.status === column.status);
          return <div className="ticket-column" key={column.status}><div className="ticket-column-head"><span>{column.label}</span><b>{tickets.length}</b></div>{tickets.length ? tickets.map((ticket) => <TicketCard key={ticket.id} ticket={ticket} onOpen={onOpen} />) : <p className="ticket-thread-empty">Sin incidencias</p>}</div>;
        })}
      </section>
      <aside className="support-card">
        <span className="support-icon">
          <Headphones size={22} />
        </span>
        <h3>Centro de atención</h3>
        <p>Incidencias activas</p>
        <strong>{data ? open + inProgress : "—"}</strong>
        <div>
          <span>Abiertas</span>
          <b>{data ? open : "—"}</b>
        </div>
        <div>
          <span>Resueltas</span>
          <b>{data ? resolved : "—"}</b>
        </div>
      </aside>
    </div>
  );
}

function TicketCard({
  ticket,
  onOpen,
}: {
  ticket: ApiTicket;
  onOpen: (ticket: ApiTicket) => void;
}) {
  const priority = { low: "Baja", medium: "Media", high: "Alta", urgent: "Urgente" }[ticket.priority];
  const date = new Intl.DateTimeFormat("es-ES", { dateStyle: "medium" }).format(new Date(ticket.updated_at));
  return (
    <button className="ticket-card" onClick={() => onOpen(ticket)}>
      <div className="ticket-meta">
        <span>{ticket.code}</span>
        <Status value={priority} />
      </div>
      <h4>{ticket.subject}</h4>
      <p>
        <Building2 size={13} /> {ticket.property.name}
      </p>
      {ticket.type === "maintenance" && <span className="ticket-maintenance-link"><Wrench size={13} /> Gestionar proveedor y coste</span>}
      <div className="ticket-footer">
        <span className="mini-avatar">
          {ticket.tenant.name
            .split(" ")
            .map((n) => n[0])
            .slice(0, 2)
            .join("")}
        </span>
        <div>
          <strong>{ticket.tenant.name}</strong>
          <small>{date}</small>
        </div>
        <ChevronRight size={16} />
      </div>
    </button>
  );
}

function ReportsView({
  user,
  fiscal,
  electronicInvoicing,
  onFiscalChange,
  onLoadOwnerStatement,
  onRecordOwnerPayout,
  onVoidOwnerPayout,
  onDownloadOwnerStatement,
  summary,
  expenses,
  properties,
  contracts,
  suppliers,
  onExport,
}: {
  user: AuthUser;
  fiscal: FiscalActions;
  electronicInvoicing: boolean;
  onFiscalChange: () => Promise<void>;
  onLoadOwnerStatement: (month: string, ownerId?: string) => Promise<OwnerStatement>;
  onRecordOwnerPayout: (payload: OwnerPayoutPayload) => Promise<OwnerStatement>;
  onVoidOwnerPayout: (payoutId: string) => Promise<OwnerStatement>;
  onDownloadOwnerStatement: (month: string, ownerId?: string) => Promise<void>;
  summary: DashboardSummary | null;
  expenses: ApiExpense[] | null;
  properties: ApiProperty[] | null;
  contracts: ApiContract[] | null;
  suppliers: ApiSupplier[] | null;
  onExport: (filters?: FinancialReportFilters) => Promise<void>;
}) {
  const [filters, setFilters] = useState<FinancialReportFilters>({});
  const [exporting, setExporting] = useState(false);
  const currency = summary?.finance.currency ?? "EUR";
  const income = summary?.finance.income_minor ?? 0;
  const expenseTotal = summary?.finance.expenses_minor ?? 0;
  const periodIsValid = !filters.from || !filters.to || filters.from <= filters.to;
  const expenseRows = (expenses ?? []).filter((expense) =>
    (!filters.from || expense.incurred_at.slice(0, 10) >= filters.from)
    && (!filters.to || expense.incurred_at.slice(0, 10) <= filters.to)
    && (!filters.property_id || expense.property.id === filters.property_id)
    && (!filters.expense_category || expense.category === filters.expense_category)
    && (!filters.supplier_id || expense.supplier?.id === filters.supplier_id),
  );
  const paymentRows = (contracts ?? []).flatMap((contract) => contract.invoices.flatMap((invoice) =>
    (invoice.payments ?? []).filter((payment) => payment.status === "succeeded"
      && (!filters.from || payment.paid_at.slice(0, 10) >= filters.from)
      && (!filters.to || payment.paid_at.slice(0, 10) <= filters.to)
      && (!filters.property_id || contract.property.id === filters.property_id))
      .map((payment) => ({ propertyId: contract.property.id, payment })),
  ));
  const reportIncome = paymentRows.reduce((total, { payment }) => total + payment.amount_minor, 0);
  const reportExpenses = expenseRows.reduce((total, expense) => total + expense.amount_minor, 0);
  const hasLoadedReportData = expenses !== null && contracts !== null;
  const displayedIncome = hasLoadedReportData ? reportIncome : income;
  const displayedExpenses = hasLoadedReportData ? reportExpenses : expenseTotal;
  const net = displayedIncome - displayedExpenses;
  const margin = displayedIncome > 0 ? (net / displayedIncome) * 100 : 0;
  const categories = [...new Set((expenses ?? []).map((expense) => expense.category))].sort();
  const propertyFinancials = (properties ?? []).map((property) => {
    const propertyIncome = paymentRows.filter((row) => row.propertyId === property.id)
      .reduce((total, { payment }) => total + payment.amount_minor, 0);
    const propertyExpenses = expenseRows.filter((expense) => expense.property.id === property.id)
      .reduce((total, expense) => total + expense.amount_minor, 0);
    const propertyNet = propertyIncome - propertyExpenses;
    const roi = property.acquisition_cost_minor && property.acquisition_cost_minor > 0
      ? (propertyNet / property.acquisition_cost_minor) * 100
      : null;
    return { property, income: propertyIncome, expenses: propertyExpenses, net: propertyNet, roi };
  }).sort((left, right) => right.net - left.net);
  const exportReport = async () => {
    if (!periodIsValid || exporting) return;
    setExporting(true);
    try {
      await onExport(filters);
    } finally {
      setExporting(false);
    }
  };
  return (
    <>
      <section className="report-highlight">
        <div>
          <span>FLUJO DE CAJA ACTUAL</span>
          <h2>{summary && hasLoadedReportData ? formatMoney(net, currency) : "—"}</h2>
          <p>Ingresos cobrados menos gastos registrados</p>
        </div>
        <div className="report-highlight-metrics">
          <div><span>Ingresos</span><strong>{summary && hasLoadedReportData ? formatMoney(displayedIncome, currency) : "—"}</strong></div>
          <div><span>Gastos</span><strong>{summary && hasLoadedReportData ? formatMoney(displayedExpenses, currency) : "—"}</strong></div>
          <div><span>Margen</span><strong>{summary && hasLoadedReportData ? `${margin.toLocaleString("es-ES", { maximumFractionDigits: 1 })}%` : "—"}</strong></div>
          <div><span>Movimientos</span><strong>{hasLoadedReportData ? paymentRows.length + expenseRows.length : "—"}</strong></div>
        </div>
      </section>
      <section className="report-export-panel">
        <div>
          <span>EXPORTACIÓN FINANCIERA</span>
          <h3>Personaliza el periodo, propiedad y gasto</h3>
          <p>El archivo incluye resumen, flujo por propiedad y detalle de movimientos confirmados.</p>
        </div>
        <div className="report-export-controls">
          <label>Desde<input type="date" value={filters.from ?? ""} onChange={(event) => setFilters((current) => ({ ...current, from: event.target.value || undefined }))} /></label>
          <label>Hasta<input type="date" value={filters.to ?? ""} onChange={(event) => setFilters((current) => ({ ...current, to: event.target.value || undefined }))} /></label>
          <label>Propiedad<select value={filters.property_id ?? ""} onChange={(event) => setFilters((current) => ({ ...current, property_id: event.target.value || undefined }))}><option value="">Todas las propiedades</option>{(properties ?? []).map((property) => <option key={property.id} value={property.id}>{property.code} · {property.name}</option>)}</select></label>
          <label>Categoría<select value={filters.expense_category ?? ""} onChange={(event) => setFilters((current) => ({ ...current, expense_category: event.target.value || undefined }))}><option value="">Todas las categorías</option>{categories.map((category) => <option key={category} value={category}>{category}</option>)}</select></label>
          <label>Proveedor<select value={filters.supplier_id ?? ""} onChange={(event) => setFilters((current) => ({ ...current, supplier_id: event.target.value || undefined }))}><option value="">Todos los proveedores</option>{(suppliers ?? []).map((supplier) => <option key={supplier.id} value={supplier.id}>{supplier.name}</option>)}</select></label>
          <button type="button" className="btn-save-property" disabled={!periodIsValid || exporting} onClick={() => void exportReport()}><Download size={16} />{exporting ? "Generando…" : "Exportar CSV"}</button>
        </div>
        {!periodIsValid && <p className="report-filter-error">La fecha “Desde” no puede ser posterior a “Hasta”.</p>}
      </section>
      <OwnerStatementPanel user={user} properties={properties} onLoad={onLoadOwnerStatement} onDownload={onDownloadOwnerStatement} onRecordPayout={onRecordOwnerPayout} onVoidPayout={onVoidOwnerPayout} />
      <TaxReportPanel user={user} properties={properties} fiscal={fiscal} />
      <ElectronicDocumentsPanel user={user} enabled={electronicInvoicing} fiscal={fiscal} onChanged={onFiscalChange} />
      <OverduePanel contracts={contracts} currency={currency} />
      <article className="content-card report-property-analysis">
        <div className="section-head"><div><span>RENTABILIDAD POR PROPIEDAD</span><h3>Flujo neto y retorno registrado</h3></div><small>Basado en cobros confirmados y gastos contabilizados</small></div>
        {properties === null || contracts === null || expenses === null ? <div className="table-empty compact"><LoaderCircle className="spin" size={20} /></div> : propertyFinancials.length === 0 ? <div className="table-empty compact"><BarChart3 size={24} /><strong>Aún no hay propiedades para analizar</strong></div> : <div className="report-property-table-wrap"><table className="report-property-table" aria-label="Rentabilidad por propiedad"><thead><tr><th scope="col">Propiedad</th><th scope="col">Ingresos</th><th scope="col">Gastos</th><th scope="col">Flujo neto</th><th scope="col">ROI sobre compra</th></tr></thead><tbody>{propertyFinancials.map(({ property, income: propertyIncome, expenses: propertyExpenses, net: propertyNet, roi }) => <tr key={property.id}><td className="report-property-name"><strong>{property.name}</strong><small>{property.code}</small></td><td className="amount-positive">{formatMoney(propertyIncome, currency)}</td><td className="amount-negative">{formatMoney(propertyExpenses, currency)}</td><td className={propertyNet >= 0 ? "amount-positive" : "amount-negative"}>{formatMoney(propertyNet, currency)}</td><td className="report-property-roi">{roi === null ? "Sin coste de compra" : `${roi.toLocaleString("es-ES", { maximumFractionDigits: 2 })}%`}</td></tr>)}</tbody></table></div>}
      </article>
    </>
  );
}

/* eslint-disable jsx-a11y/label-has-associated-control -- Los rótulos preceden inmediatamente a su control Bootstrap. */
function buildSettingsDraft(settings: GlobalSettings): Record<string, string | boolean> {
  const methods = settings.payments?.methods ?? ["bank_transfer", "card"];
  return {
    tax_name: settings.tax?.name ?? "",
    tax_id_label: settings.tax?.id_label ?? "",
    invoice_series: settings.invoicing?.series ?? "",
    invoice_digits: String(settings.invoicing?.digits ?? 5),
    invoice_yearly: settings.invoicing?.yearly ?? true,
    invoice_issuer: settings.invoicing?.issuer ?? "organization",
    invoice_title: settings.invoicing?.title ?? "",
    invoice_legal_text: settings.invoicing?.legal_text ?? "",
    invoice_next_number: "",
    receipt_format: settings.tax?.receipt_format ?? "Clásico profesional",
    contract_format: settings.documents?.contract_format ?? "professional",
    contract_footer: settings.documents?.footer_text ?? "Documento generado por Rentora",
    payment_bank_transfer: methods.includes("bank_transfer"),
    payment_card: methods.includes("card"),
    payment_direct_debit: methods.includes("direct_debit"),
    payment_cash: methods.includes("cash"),
    automatic_payments: settings.payments?.automatic_payments ?? false,
    due_reminders: settings.payments?.due_reminders ?? true,
    stripe_enabled: settings.payments?.gateways?.stripe?.enabled ?? false,
    stripe_publishable_key: settings.payments?.gateways?.stripe?.publishable_key ?? "",
    stripe_secret_key: "",
    stripe_webhook_secret: "",
    mercado_pago_enabled: settings.payments?.gateways?.mercado_pago?.enabled ?? false,
    mercado_pago_public_key: settings.payments?.gateways?.mercado_pago?.public_key ?? "",
    mercado_pago_access_token: "",
    mercado_pago_webhook_secret: "",
    email_smtp_host: settings.communication?.email?.host ?? "",
    email_smtp_port: String(settings.communication?.email?.port ?? 587),
    email_smtp_encryption: settings.communication?.email?.encryption ?? "tls",
    email_smtp_username: settings.communication?.email?.username ?? "",
    email_smtp_password: "",
    email_from_address: settings.communication?.email?.from_address ?? "",
    email_from_name: settings.communication?.email?.from_name ?? "",
    whatsapp_phone_number_id: settings.communication?.whatsapp?.phone_number_id ?? "",
    whatsapp_access_token: "",
    whatsapp_api_version: settings.communication?.whatsapp?.api_version ?? "v21.0",
    whatsapp_use_templates: settings.communication?.whatsapp?.use_templates ?? false,
    whatsapp_due_template_name: settings.communication?.whatsapp?.due_template_name ?? "",
    whatsapp_overdue_template_name: settings.communication?.whatsapp?.overdue_template_name ?? "",
    whatsapp_template_language: settings.communication?.whatsapp?.template_language ?? "es",
    whatsapp_template_parameters: settings.communication?.whatsapp?.template_parameters?.join(", ") ?? "inquilino, propiedad, importe, fecha_vencimiento, dias_atraso",
    notification_email: settings.notifications?.email_enabled ?? true,
    notification_whatsapp: settings.notifications?.whatsapp_enabled ?? false,
    notification_limit: String(settings.notifications?.monthly_limit ?? 500),
    rent_overdue_reminder_days: String(settings.notifications?.rent_overdue_reminder_days ?? 3),
    overdue_notice_days: String(settings.notifications?.overdue_notice_days ?? 3),
    lease_expiry_enabled: settings.notifications?.lease_expiry_enabled ?? true,
    lease_expiry_notice_days: String(settings.notifications?.lease_expiry_notice_days ?? 30),
    rent_reminder_subject: settings.templates?.rent_reminder_subject ?? "Recordatorio de renta",
    rent_reminder_email: settings.templates?.rent_reminder_email ?? "Hola {{inquilino}}, tu renta de {{importe}} vence el {{fecha_vencimiento}}.",
    rent_reminder_whatsapp: settings.templates?.rent_reminder_whatsapp ?? "Hola {{inquilino}}, te recordamos que tu renta vence el {{fecha_vencimiento}}.",
    rent_overdue_subject: settings.templates?.rent_overdue_subject ?? "Renta pendiente de pago",
    rent_overdue_email: settings.templates?.rent_overdue_email ?? "Hola {{inquilino}}, tu renta de {{importe}} permanece pendiente desde el {{fecha_vencimiento}}.",
    rent_overdue_whatsapp: settings.templates?.rent_overdue_whatsapp ?? "Hola {{inquilino}}, tienes una renta pendiente de {{importe}} desde el {{fecha_vencimiento}}.",
    lease_expiry_subject: settings.templates?.lease_expiry_subject ?? "Contrato próximo a vencer",
    lease_expiry_email: settings.templates?.lease_expiry_email ?? "Hola {{destinatario}}, el contrato de {{propiedad}} vence el {{fecha_vencimiento}}. Quedan {{dias_restantes}} días para gestionarlo.",
    lease_expiry_whatsapp: settings.templates?.lease_expiry_whatsapp ?? "Hola {{destinatario}}, el contrato de {{propiedad}} vence el {{fecha_vencimiento}}.",
  };
}

function SettingsView({
  organization,
  settings,
  auditLogs,
  notifications,
  onRetryNotification,
  onSendTestNotification,
  onSave,
  notify,
  isAdmin,
  onCreateInvitation,
  invitations,
  onLoadInvitations,
  onRevokeInvitation,
  apiKeys,
  onCreateApiKey,
  onRevokeApiKey,
  protectedAccounts,
  fiscalSettings,
}: {
  organization: AuthUser["organization"];
  settings: GlobalSettings;
  auditLogs: ApiAuditLog[] | null;
  notifications: ApiNotification[] | null;
  onRetryNotification: (notificationId: string) => Promise<void>;
  onSendTestNotification: (channel: "email" | "whatsapp") => Promise<void>;
  onSave: (payload: SettingsPayload) => Promise<void>;
  notify: (message: string) => void;
  isAdmin: boolean;
  onCreateInvitation: (payload: { name: string; email: string; role: "owner" | "tenant" }) => Promise<{ data: { id: string; expires_at: string; email_delivered: boolean; activation_url?: string | null } }>;
  invitations: ApiInvitation[] | null;
  onLoadInvitations: () => Promise<void>;
  onRevokeInvitation: (id: string) => Promise<void>;
  apiKeys?: ApiKey[] | null;
  onCreateApiKey?: (payload: { name: string; scope: "read" | "read_write" }) => Promise<{ data: ApiKey & { token: string } }>;
  onRevokeApiKey?: (id: string) => Promise<void>;
  protectedAccounts: ReactNode;
  fiscalSettings: ReactNode;
}) {
  const [accent, setAccent] = useState(settings.appearance?.accent ?? "#3874ff");
  const [logoDataUrl, setLogoDataUrl] = useState<string | null>(settings.appearance?.logo_data_url ?? null);
  const [theme, setTheme] = useState<"light" | "dark" | "system">(settings.appearance?.theme ?? "light");
  const [settingsDraft, setSettingsDraft] = useState(() => buildSettingsDraft(settings));
  const logoInput = useRef<HTMLInputElement>(null);
  const [saving, setSaving] = useState(false);
  const [retryingNotificationId, setRetryingNotificationId] = useState<string | null>(null);
  const [testingChannel, setTestingChannel] = useState<"email" | "whatsapp" | null>(null);
  const [saveError, setSaveError] = useState<string | null>(null);
  const [activeSection, setActiveSection] = useState("settings-general");
  const [lastSavedAt, setLastSavedAt] = useState<string | null>(null);
  const [, setInvitationLink] = useState("");
  const [newApiToken, setNewApiToken] = useState<string | null>(null);
  const [accessForm, setAccessForm] = useState<"invitation" | "api_key" | null>(null);
  const listedApiKeys = apiKeys ?? [];
  const activeApiKeys = listedApiKeys.filter((key) => !key.revoked_at);
  const channelStatuses = settings.notifications?.channel_status;
  useEffect(() => {
    setAccent(settings.appearance?.accent ?? "#3874ff");
    setLogoDataUrl(settings.appearance?.logo_data_url ?? null);
    setTheme(settings.appearance?.theme ?? "light");
  }, [settings.appearance?.accent, settings.appearance?.logo_data_url, settings.appearance?.theme]);
  useEffect(() => setSettingsDraft(buildSettingsDraft(settings)), [settings]);
  useEffect(() => { if (isAdmin && invitations === null) void onLoadInvitations().catch(() => undefined); }, [isAdmin, invitations, onLoadInvitations]);
  const setDraftValue = (field: string, value: string | boolean) => {
    setSettingsDraft((current) => ({ ...current, [field]: value }));
  };
  const invite = async (payload: { name: string; email: string; role: "owner" | "tenant" }) => {
    try {
      const result = await onCreateInvitation(payload);
      if (result.data.email_delivered) notify("Invitación enviada por email.");
      else if (result.data.activation_url) { setInvitationLink(result.data.activation_url); await navigator.clipboard?.writeText(result.data.activation_url); notify("El email falló; se copió el enlace de respaldo."); }
      setAccessForm(null);
    } catch { notify("No se pudo crear la invitación."); }
  };
  const openSection = (section: string) => {
    setActiveSection(section);
    document.getElementById(section)?.scrollIntoView({ behavior: "smooth", block: "start" });
  };
  const retryFailedNotification = async (notificationId: string) => {
    setRetryingNotificationId(notificationId);
    try {
      await onRetryNotification(notificationId);
      notify("Aviso puesto nuevamente en cola.");
    } catch {
      notify("No se pudo reintentar el aviso.");
    } finally {
      setRetryingNotificationId(null);
    }
  };
  const sendChannelTest = async (channel: "email" | "whatsapp") => {
    setTestingChannel(channel);
    try {
      await onSendTestNotification(channel);
      notify(`Prueba de ${channel === "email" ? "email" : "WhatsApp"} enviada a tu perfil.`);
    } catch (caught) {
      notify(caught instanceof Error ? caught.message : "No se pudo enviar la prueba.");
    } finally {
      setTestingChannel(null);
    }
  };
  const createApiCredential = async (payload: { name: string; scope: "read" | "read_write" }) => {
    try {
      if (!onCreateApiKey) return;
      const result = await onCreateApiKey(payload);
      setNewApiToken(result.data.token);
      await navigator.clipboard?.writeText(result.data.token);
      notify("Clave API creada y copiada. Guárdala ahora: solo se muestra una vez.");
      setAccessForm(null);
    } catch { notify("No se pudo crear la clave API."); }
  };
  const invoiceSeries = String(settingsDraft.invoice_series).trim().toUpperCase() || "REC";
  // Cada serie lleva su cuenta, y la anual también: al cambiarlas se empieza de nuevo.
  const keepsCounter = invoiceSeries === (settings.invoicing?.series || "REC") && settingsDraft.invoice_yearly === (settings.invoicing?.yearly ?? true);
  const continuingNumber = keepsCounter ? settings.invoicing?.next_number ?? 1 : 1;
  const invoiceExample = [
    invoiceSeries,
    ...(settingsDraft.invoice_yearly === true ? [todayKey().slice(0, 4)] : []),
    String(settingsDraft.invoice_next_number || continuingNumber).padStart(Math.min(10, Number(settingsDraft.invoice_digits) || 1), "0"),
  ].join("-");
  const save = async (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setSaveError(null);
    const form = new FormData(event.currentTarget);
    const paymentMethods = (["bank_transfer", "card", "direct_debit", "cash"] as const)
      .filter((method) => settingsDraft[`payment_${method}`] === true);
    if (paymentMethods.length === 0) {
      notify("Activa al menos un método de pago.");
      openSection("settings-payments");
      return;
    }
    setSaving(true);
    try {
      await onSave({
        organization: {
          name: String(form.get("name")),
          legal_name: String(form.get("legal_name")).trim() || null, tax_id: String(form.get("tax_id")).trim() || null,
          country: String(form.get("country")),
          currency: String(form.get("currency")), timezone: String(form.get("timezone")),
          phone: String(form.get("phone")) || undefined, address: String(form.get("address")) || undefined,
        },
        settings: {
          tax: {
            name: String(settingsDraft.tax_name).trim() || null,
            id_label: String(settingsDraft.tax_id_label).trim() || null,
            receipt_format: String(settingsDraft.receipt_format),
          },
          invoicing: {
            series: String(settingsDraft.invoice_series).trim().toUpperCase() || null,
            digits: Number(settingsDraft.invoice_digits),
            yearly: settingsDraft.invoice_yearly === true,
            issuer: settingsDraft.invoice_issuer as "organization" | "owner",
            title: String(settingsDraft.invoice_title).trim() || null,
            legal_text: String(settingsDraft.invoice_legal_text).trim() || null,
            ...(settingsDraft.invoice_next_number ? { next_number: Number(settingsDraft.invoice_next_number) } : {}),
          },
          appearance: {
            accent,
            logo_data_url: logoDataUrl,
            theme,
          },
          documents: {
            contract_format: String(settingsDraft.contract_format) as "professional" | "compact",
            footer_text: String(settingsDraft.contract_footer) || undefined,
          },
          communication: {
            email: {
              host: String(settingsDraft.email_smtp_host).trim() || undefined,
              port: Number(settingsDraft.email_smtp_port),
              encryption: String(settingsDraft.email_smtp_encryption) as "tls" | "ssl" | "none",
              username: String(settingsDraft.email_smtp_username).trim() || undefined,
              password: String(settingsDraft.email_smtp_password).trim() || undefined,
              from_address: String(settingsDraft.email_from_address).trim() || undefined,
              from_name: String(settingsDraft.email_from_name).trim() || undefined,
            },
            whatsapp: {
              phone_number_id: String(settingsDraft.whatsapp_phone_number_id).trim() || undefined,
              access_token: String(settingsDraft.whatsapp_access_token).trim() || undefined,
              api_version: String(settingsDraft.whatsapp_api_version).trim() || undefined,
              use_templates: settingsDraft.whatsapp_use_templates === true,
              due_template_name: String(settingsDraft.whatsapp_due_template_name).trim() || undefined,
              overdue_template_name: String(settingsDraft.whatsapp_overdue_template_name).trim() || undefined,
              template_language: String(settingsDraft.whatsapp_template_language).trim() || undefined,
              template_parameters: String(settingsDraft.whatsapp_template_parameters).split(",").map((value) => value.trim()).filter(Boolean) as Array<"inquilino" | "propiedad" | "importe" | "fecha_vencimiento" | "dias_atraso">,
            },
          },
          payments: {
            methods: paymentMethods,
            automatic_payments: settingsDraft.automatic_payments === true,
            due_reminders: settingsDraft.due_reminders === true,
            gateways: {
              stripe: {
                enabled: settingsDraft.stripe_enabled === true,
                publishable_key: String(settingsDraft.stripe_publishable_key).trim() || undefined,
                secret_key: String(settingsDraft.stripe_secret_key).trim() || undefined,
                webhook_secret: String(settingsDraft.stripe_webhook_secret).trim() || undefined,
              },
              mercado_pago: {
                enabled: settingsDraft.mercado_pago_enabled === true,
                public_key: String(settingsDraft.mercado_pago_public_key).trim() || undefined,
                access_token: String(settingsDraft.mercado_pago_access_token).trim() || undefined,
                webhook_secret: String(settingsDraft.mercado_pago_webhook_secret).trim() || undefined,
              },
            },
          },
          notifications: {
            email_enabled: settingsDraft.notification_email === true,
            whatsapp_enabled: settingsDraft.notification_whatsapp === true,
            monthly_limit: Number(settingsDraft.notification_limit),
            rent_overdue_reminder_days: Number(settingsDraft.rent_overdue_reminder_days),
            overdue_notice_days: Number(settingsDraft.overdue_notice_days),
            lease_expiry_enabled: settingsDraft.lease_expiry_enabled === true,
            lease_expiry_notice_days: Number(settingsDraft.lease_expiry_notice_days),
          },
          templates: {
            rent_reminder_subject: String(settingsDraft.rent_reminder_subject),
            rent_reminder_email: String(settingsDraft.rent_reminder_email),
            rent_reminder_whatsapp: String(settingsDraft.rent_reminder_whatsapp),
            rent_overdue_subject: String(settingsDraft.rent_overdue_subject),
            rent_overdue_email: String(settingsDraft.rent_overdue_email),
            rent_overdue_whatsapp: String(settingsDraft.rent_overdue_whatsapp),
            lease_expiry_subject: String(settingsDraft.lease_expiry_subject),
            lease_expiry_email: String(settingsDraft.lease_expiry_email),
            lease_expiry_whatsapp: String(settingsDraft.lease_expiry_whatsapp),
          },
        },
      });
      setLastSavedAt(new Intl.DateTimeFormat("es-ES", { hour: "2-digit", minute: "2-digit" }).format(new Date()));
      notify("Configuración guardada correctamente");
    } catch (caught) {
      const validationError = caught instanceof ApiError && caught.body.errors
        ? Object.values(caught.body.errors).flat()[0]
        : null;
      const message = validationError ?? (caught instanceof Error ? caught.message : "No se pudo guardar la configuración.");
      setSaveError(message);
      notify("No se guardaron los cambios de configuración.");
    } finally { setSaving(false); }
  };
  return <>
    <form id="system-settings-form" className="settings-layout" onSubmit={save}>
      {saveError && <div className="auth-error settings-save-error" role="alert">{saveError}</div>}
      <aside className="settings-nav">
        <button type="button" className={activeSection === "settings-general" ? "active" : ""} onClick={() => openSection("settings-general")}>General</button>
        <button type="button" className={activeSection === "settings-appearance" ? "active" : ""} onClick={() => openSection("settings-appearance")}>Marca y apariencia</button>
        <button type="button" className={activeSection === "settings-tax" ? "active" : ""} onClick={() => openSection("settings-tax")}>Fiscalidad</button>
        <button type="button" className={activeSection === "settings-payments" ? "active" : ""} onClick={() => openSection("settings-payments")}>Pagos</button>
        <button type="button" className={activeSection === "settings-communication" ? "active" : ""} onClick={() => openSection("settings-communication")}>Canales de envío</button>
        <button type="button" className={activeSection === "settings-notifications" ? "active" : ""} onClick={() => openSection("settings-notifications")}>Notificaciones</button>
        <button type="button" className={activeSection === "settings-automation" ? "active" : ""} onClick={() => openSection("settings-automation")}>Automatizaciones</button>
        <button type="button" className={activeSection === "settings-templates" ? "active" : ""} onClick={() => openSection("settings-templates")}>Plantillas</button>
        <button type="button" className={activeSection === "settings-security" ? "active" : ""} onClick={() => openSection("settings-security")}>Seguridad y auditoría</button>
      </aside>
      <section className="settings-content">
        <article className="settings-section" id="settings-general">
          <div className="settings-heading">
            <div>
              <h3>Empresa y localización</h3>
              <p>
                Datos que aparecerán en contratos, recibos y comunicaciones.
              </p>
            </div>
          </div>
          <div className="row g-3">
            <div className="col-md-6">
              <label className="form-label">Nombre comercial</label>
              <input
                className="form-control"
                name="name"
                defaultValue={organization.name}
              />
            </div>
            <div className="col-md-6">
              <label className="form-label" htmlFor="organization-legal-name">Razón social</label>
              <input id="organization-legal-name" className="form-control" name="legal_name" maxLength={160} defaultValue={organization.legal_name ?? ""} placeholder={organization.name} />
            </div>
            <div className="col-md-6">
              <label className="form-label" htmlFor="organization-tax-id">{settings.tax?.id_label || "Identificación fiscal"}</label>
              <input id="organization-tax-id" className="form-control" name="tax_id" maxLength={80} defaultValue={organization.tax_id ?? ""} autoComplete="off" />
            </div>
            <div className="col-md-6">
              <label className="form-label">País</label>
              <select className="form-select" name="country" defaultValue={organization.country}>
                {countryOptions(organization.country).map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
              </select>
            </div>
            <div className="col-md-6">
              <label className="form-label">Moneda</label>
              <select className="form-select" name="currency" defaultValue={organization.currency}>
                {currencyOptions(organization.currency).map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
              </select>
              <small className="settings-help">Se usa en los contratos nuevos. Los existentes conservan la suya.</small>
            </div>
            <div className="col-md-6">
              <label className="form-label">Zona horaria</label>
              <select className="form-select" name="timezone" defaultValue={organization.timezone ?? "Europe/Madrid"}>
                {timezoneOptions(organization.timezone ?? "Europe/Madrid").map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
              </select>
            </div>
            <div className="col-md-6">
              <label className="form-label">Teléfono</label>
              <input className="form-control" name="phone" defaultValue={organization.phone ?? ""} />
            </div>
            <div className="col-md-6">
              <label className="form-label">Dirección fiscal</label>
              <input
                className="form-control"
                name="address"
                defaultValue={organization.address ?? ""}
              />
            </div>
          </div>
        </article>
        <article className="settings-section" id="settings-appearance">
          <div className="settings-heading">
            <div>
              <h3>Apariencia del sistema</h3>
              <p>Personaliza la experiencia de tu equipo e inquilinos.</p>
            </div>
          </div>
          <div className="appearance-row">
            <div className="logo-upload">
              <span>{logoDataUrl ? <img src={logoDataUrl} alt="Logo de empresa" /> : "R"}</span>
              <div>
                <strong>Logo de empresa</strong>
                <small>PNG o JPG · Máximo 2 MB</small>
              </div>
              <input ref={logoInput} type="file" accept="image/png,image/jpeg,image/webp" hidden onChange={(event) => {
                const file = event.target.files?.[0];
                if (!file) return;
                if (file.size > 2 * 1024 * 1024) { notify("El logo no puede superar 2 MB"); return; }
                const reader = new FileReader();
                reader.onload = () => {
                  setLogoDataUrl(String(reader.result));
                  setSaveError(null);
                };
                reader.onerror = () => setSaveError("No se pudo leer el archivo del logo. Prueba con otra imagen.");
                reader.readAsDataURL(file);
              }} />
              <button type="button" onClick={() => logoInput.current?.click()}>Cambiar</button>
            </div>
            <div className="color-setting">
              <label>Color principal</label>
              <div>
                <input
                  type="color"
                  value={accent}
                  onChange={(e) => {
                    setAccent(e.target.value);
                    document.querySelector<HTMLElement>(".rental-app")?.style.setProperty("--green", e.target.value);
                  }}
                />
                <code>{accent.toUpperCase()}</code>
              </div>
            </div>
            <div className="color-setting">
              <label htmlFor="theme">Tema predeterminado</label>
              <select
                className="form-select"
                id="theme"
                name="theme"
                value={theme}
                onChange={(event) => setTheme(event.target.value as "light" | "dark" | "system")}
              >
                <option value="system">Seguir el dispositivo</option>
                <option value="light">Claro</option>
                <option value="dark">Oscuro</option>
              </select>
            </div>
          </div>
        </article>
        <article className="settings-section" id="settings-tax">
          <div className="settings-heading">
            <div>
              <h3>Fiscalidad y documentos</h3>
              <p>Adáptalos a tu país. Confirma tipos, numeración y textos con tu asesor: Rentora aplica lo que configures.</p>
            </div>
          </div>
          <div className="row g-3">
            <div className="col-md-6">
              <label className="form-label" htmlFor="tax_id_label">Nombre de la identificación fiscal</label>
              <input id="tax_id_label" className="form-control" value={String(settingsDraft.tax_id_label)} onChange={(event) => setDraftValue("tax_id_label", event.target.value)} maxLength={40} placeholder="NIF, RFC, NIT, RUT…" />
              <small className="settings-help">Así aparecerá en recibos y contratos.</small>
            </div>
            <div className="col-md-6">
              <label className="form-label" htmlFor="tax_name">Nombre del impuesto general</label>
              <input id="tax_name" className="form-control" value={String(settingsDraft.tax_name)} onChange={(event) => setDraftValue("tax_name", event.target.value)} maxLength={40} placeholder="Impuesto" />
              <small className="settings-help">Para contratos con un solo porcentaje, sin perfil.</small>
            </div>
            <div className="col-md-6">
              <label className="form-label" htmlFor="invoice_issuer">Los recibos se emiten en nombre de</label>
              <select id="invoice_issuer" className="form-select" value={String(settingsDraft.invoice_issuer)} onChange={(event) => setDraftValue("invoice_issuer", event.target.value)}><option value="organization">La organización</option><option value="owner">El propietario de la propiedad</option></select>
            </div>
            <div className="col-md-6">
              <label className="form-label" htmlFor="invoice_title">Título del documento</label>
              <input id="invoice_title" className="form-control" value={String(settingsDraft.invoice_title)} onChange={(event) => setDraftValue("invoice_title", event.target.value)} maxLength={80} placeholder="Recibo de renta" />
            </div>
            <div className="col-md-3">
              <label className="form-label" htmlFor="invoice_series">Serie</label>
              <input id="invoice_series" className="form-control" value={String(settingsDraft.invoice_series)} onChange={(event) => setDraftValue("invoice_series", event.target.value)} maxLength={12} pattern="[A-Za-z0-9]+" title="Solo letras y números" placeholder="REC" />
            </div>
            <div className="col-md-3">
              <label className="form-label" htmlFor="invoice_digits">Cifras</label>
              <input id="invoice_digits" className="form-control" value={String(settingsDraft.invoice_digits)} onChange={(event) => setDraftValue("invoice_digits", event.target.value)} type="number" min="1" max="10" required />
            </div>
            <div className="col-md-3">
              <label className="form-label" htmlFor="invoice_next_number">Próximo número</label>
              <input id="invoice_next_number" className="form-control" value={String(settingsDraft.invoice_next_number)} onChange={(event) => setDraftValue("invoice_next_number", event.target.value)} type="number" min="1" max="999999999" placeholder={String(continuingNumber)} aria-describedby="invoice-number-hint" />
              <small id="invoice-number-hint" className="settings-help">Rellénalo solo para continuar la de otro sistema.</small>
            </div>
            <div className="col-md-3 fiscal-preview"><span>Próximo recibo</span><strong>{invoiceExample}</strong></div>
            <div className="col-12 settings-check"><label><input type="checkbox" checked={settingsDraft.invoice_yearly === true} onChange={(event) => setDraftValue("invoice_yearly", event.target.checked)} /> Reiniciar la numeración cada año</label></div>
            <div className="col-12">
              <label className="form-label" htmlFor="invoice_legal_text">Texto legal de los recibos</label>
              <textarea id="invoice_legal_text" className="form-control" rows={2} maxLength={1000} value={String(settingsDraft.invoice_legal_text)} onChange={(event) => setDraftValue("invoice_legal_text", event.target.value)} />
            </div>
            <div className="col-md-3">
              <label className="form-label">Formato de recibo</label>
              <select className="form-select" name="receipt_format" value={String(settingsDraft.receipt_format)} onChange={(event) => setDraftValue("receipt_format", event.target.value)}>
                <option>Clásico profesional</option>
                <option>Compacto</option>
              </select>
            </div>
            <div className="col-md-3">
              <label className="form-label">Formato de contrato</label>
              <select className="form-select" name="contract_format" value={String(settingsDraft.contract_format)} onChange={(event) => setDraftValue("contract_format", event.target.value)}>
                <option value="professional">Profesional detallado</option>
                <option value="compact">Compacto</option>
              </select>
            </div>
            <div className="col-12">
              <label className="form-label">Pie de página del contrato</label>
              <input className="form-control" name="contract_footer" value={String(settingsDraft.contract_footer)} onChange={(event) => setDraftValue("contract_footer", event.target.value)} maxLength={160} />
            </div>
          </div>
          {fiscalSettings}
        </article>
        <article className="settings-section" id="settings-payments">
          <div className="settings-heading"><div><h3>Pagos y cobros</h3><p>Activa los métodos disponibles para tus inquilinos.</p></div></div>
          <div className="settings-choice-grid">
            <fieldset>
              <legend>Métodos de pago</legend>
              <label><input name="payment_bank_transfer" type="checkbox" checked={settingsDraft.payment_bank_transfer === true} onChange={(event) => setDraftValue("payment_bank_transfer", event.target.checked)} /> Transferencia bancaria</label>
              <label><input name="payment_card" type="checkbox" checked={settingsDraft.payment_card === true} onChange={(event) => setDraftValue("payment_card", event.target.checked)} /> Tarjeta</label>
              <label><input name="payment_direct_debit" type="checkbox" checked={settingsDraft.payment_direct_debit === true} onChange={(event) => setDraftValue("payment_direct_debit", event.target.checked)} /> Domiciliación</label>
              <label><input name="payment_cash" type="checkbox" checked={settingsDraft.payment_cash === true} onChange={(event) => setDraftValue("payment_cash", event.target.checked)} /> Efectivo</label>
            </fieldset>
            <fieldset>
              <legend>Automatización</legend>
              <label><input name="automatic_payments" type="checkbox" checked={settingsDraft.automatic_payments === true} onChange={(event) => setDraftValue("automatic_payments", event.target.checked)} /> Permitir cobros automáticos</label>
              <label><input name="due_reminders" type="checkbox" checked={settingsDraft.due_reminders === true} onChange={(event) => setDraftValue("due_reminders", event.target.checked)} /> Recordatorios de vencimiento</label>
            </fieldset>
          </div>
          <div className="row g-3 mt-1">
            <div className="col-lg-6">
              <fieldset className="h-100">
                <legend>Stripe</legend>
                <label><input name="stripe_enabled" type="checkbox" checked={settingsDraft.stripe_enabled === true} onChange={(event) => setDraftValue("stripe_enabled", event.target.checked)} /> Activar Stripe para pagos en línea</label>
                <p className="settings-help mb-3">Requiere que el método Tarjeta esté activo. Las claves privadas se guardan cifradas.</p>
                <label className="form-label">Clave publicable</label>
                <input className="form-control mb-2" name="stripe_publishable_key" autoComplete="off" value={String(settingsDraft.stripe_publishable_key)} onChange={(event) => setDraftValue("stripe_publishable_key", event.target.value)} placeholder="pk_test_… o pk_live_…" />
                <label className="form-label">Clave secreta</label>
                <input className="form-control mb-2" name="stripe_secret_key" type="password" autoComplete="new-password" value={String(settingsDraft.stripe_secret_key)} onChange={(event) => setDraftValue("stripe_secret_key", event.target.value)} placeholder={settings.payments?.gateways?.stripe?.secret_key_configured ? "Configurada · escribe una nueva para reemplazarla" : "sk_test_… o sk_live_…"} />
                <label className="form-label">Secreto del webhook</label>
                <input className="form-control" name="stripe_webhook_secret" type="password" autoComplete="new-password" value={String(settingsDraft.stripe_webhook_secret)} onChange={(event) => setDraftValue("stripe_webhook_secret", event.target.value)} placeholder={settings.payments?.gateways?.stripe?.webhook_secret_configured ? "Configurado · escribe uno nuevo para reemplazarlo" : "whsec_…"} />
              </fieldset>
            </div>
            <div className="col-lg-6">
              <fieldset className="h-100">
                <legend>Mercado Pago</legend>
                <label><input name="mercado_pago_enabled" type="checkbox" checked={settingsDraft.mercado_pago_enabled === true} onChange={(event) => setDraftValue("mercado_pago_enabled", event.target.checked)} /> Activar Mercado Pago para pagos en línea</label>
                <p className="settings-help mb-3">Requiere que el método Tarjeta esté activo. Compatible con cuentas de prueba y producción.</p>
                <label className="form-label">Public key</label>
                <input className="form-control mb-2" name="mercado_pago_public_key" autoComplete="off" value={String(settingsDraft.mercado_pago_public_key)} onChange={(event) => setDraftValue("mercado_pago_public_key", event.target.value)} placeholder="TEST-… o APP_USR-…" />
                <label className="form-label">Access token</label>
                <input className="form-control mb-2" name="mercado_pago_access_token" type="password" autoComplete="new-password" value={String(settingsDraft.mercado_pago_access_token)} onChange={(event) => setDraftValue("mercado_pago_access_token", event.target.value)} placeholder={settings.payments?.gateways?.mercado_pago?.access_token_configured ? "Configurado · escribe uno nuevo para reemplazarlo" : "TEST-… o APP_USR-…"} />
                <label className="form-label">Secreto del webhook</label>
                <input className="form-control" name="mercado_pago_webhook_secret" type="password" autoComplete="new-password" value={String(settingsDraft.mercado_pago_webhook_secret)} onChange={(event) => setDraftValue("mercado_pago_webhook_secret", event.target.value)} placeholder={settings.payments?.gateways?.mercado_pago?.webhook_secret_configured ? "Configurado · escribe uno nuevo para reemplazarlo" : "Secreto de firma"} />
              </fieldset>
            </div>
          </div>
        </article>
        <article className="settings-section" id="settings-communication">
          <div className="settings-heading"><div><h3>Canales de envío</h3><p>Configura credenciales propias por organización. Los secretos se cifran y no vuelven a mostrarse.</p></div></div>
          <div className="settings-choice-grid">
            <fieldset>
              <legend>Servidor SMTP</legend>
              <div className="row g-3">
                <div className="col-md-8"><label className="form-label">Servidor</label><input className="form-control" name="email_smtp_host" value={String(settingsDraft.email_smtp_host)} onChange={(event) => setDraftValue("email_smtp_host", event.target.value)} placeholder="smtp.tudominio.com" /></div>
                <div className="col-md-4"><label className="form-label">Puerto</label><input className="form-control" name="email_smtp_port" type="number" min="1" max="65535" value={String(settingsDraft.email_smtp_port)} onChange={(event) => setDraftValue("email_smtp_port", event.target.value)} /></div>
                <div className="col-md-6"><label className="form-label">Seguridad</label><select className="form-select" name="email_smtp_encryption" value={String(settingsDraft.email_smtp_encryption)} onChange={(event) => setDraftValue("email_smtp_encryption", event.target.value)}><option value="tls">TLS</option><option value="ssl">SSL</option><option value="none">Sin cifrado</option></select></div>
                <div className="col-md-6"><label className="form-label">Usuario SMTP</label><input className="form-control" name="email_smtp_username" value={String(settingsDraft.email_smtp_username)} onChange={(event) => setDraftValue("email_smtp_username", event.target.value)} autoComplete="off" /></div>
                <div className="col-12"><label className="form-label">Contraseña SMTP</label><input className="form-control" name="email_smtp_password" type="password" value={String(settingsDraft.email_smtp_password)} onChange={(event) => setDraftValue("email_smtp_password", event.target.value)} autoComplete="new-password" placeholder={settings.communication?.email?.password_configured ? "Configurada · escribe una nueva para reemplazarla" : "Contraseña o clave de aplicación"} /></div>
                <div className="col-md-7"><label className="form-label">Email remitente</label><input className="form-control" name="email_from_address" type="email" value={String(settingsDraft.email_from_address)} onChange={(event) => setDraftValue("email_from_address", event.target.value)} placeholder="avisos@tudominio.com" /></div>
                <div className="col-md-5"><label className="form-label">Nombre remitente</label><input className="form-control" name="email_from_name" value={String(settingsDraft.email_from_name)} onChange={(event) => setDraftValue("email_from_name", event.target.value)} placeholder={organization.name} /></div>
              </div>
            </fieldset>
            <fieldset>
              <legend>WhatsApp Cloud API</legend>
              <div className="row g-3">
                <div className="col-12"><label className="form-label">Phone Number ID</label><input className="form-control" name="whatsapp_phone_number_id" value={String(settingsDraft.whatsapp_phone_number_id)} onChange={(event) => setDraftValue("whatsapp_phone_number_id", event.target.value)} autoComplete="off" placeholder="Identificador del número en Meta" /></div>
                <div className="col-md-5"><label className="form-label">Versión API</label><input className="form-control" name="whatsapp_api_version" value={String(settingsDraft.whatsapp_api_version)} onChange={(event) => setDraftValue("whatsapp_api_version", event.target.value)} placeholder="v21.0" /></div>
                <div className="col-12"><label className="form-label">Access token</label><input className="form-control" name="whatsapp_access_token" type="password" value={String(settingsDraft.whatsapp_access_token)} onChange={(event) => setDraftValue("whatsapp_access_token", event.target.value)} autoComplete="new-password" placeholder={settings.communication?.whatsapp?.access_token_configured ? "Configurado · escribe uno nuevo para reemplazarlo" : "Token permanente de Meta"} /></div>
                <div className="col-12 settings-check"><label><input name="whatsapp_use_templates" type="checkbox" checked={settingsDraft.whatsapp_use_templates === true} onChange={(event) => setDraftValue("whatsapp_use_templates", event.target.checked)} /> Usar plantillas aprobadas de Meta para recordatorios automáticos</label></div>
                {settingsDraft.whatsapp_use_templates === true && <>
                  <div className="col-md-6"><label className="form-label">Plantilla: renta próxima</label><input className="form-control" name="whatsapp_due_template_name" value={String(settingsDraft.whatsapp_due_template_name)} onChange={(event) => setDraftValue("whatsapp_due_template_name", event.target.value)} placeholder="rent_due_reminder" /></div>
                  <div className="col-md-6"><label className="form-label">Plantilla: renta vencida</label><input className="form-control" name="whatsapp_overdue_template_name" value={String(settingsDraft.whatsapp_overdue_template_name)} onChange={(event) => setDraftValue("whatsapp_overdue_template_name", event.target.value)} placeholder="rent_overdue_reminder" /></div>
                  <div className="col-md-4"><label className="form-label">Idioma de plantilla</label><input className="form-control" name="whatsapp_template_language" value={String(settingsDraft.whatsapp_template_language)} onChange={(event) => setDraftValue("whatsapp_template_language", event.target.value)} placeholder="es" /></div>
                  <div className="col-md-8"><label className="form-label">Parámetros en orden</label><input className="form-control" name="whatsapp_template_parameters" value={String(settingsDraft.whatsapp_template_parameters)} onChange={(event) => setDraftValue("whatsapp_template_parameters", event.target.value)} placeholder="inquilino, propiedad, importe, fecha_vencimiento, dias_atraso" /></div>
                </>}
                <div className="col-12"><small className="settings-help">Crea y aprueba las plantillas de WhatsApp en Meta antes de enviar recordatorios fuera de la ventana de conversación.</small></div>
              </div>
            </fieldset>
          </div>
        </article>
        <article className="settings-section" id="settings-notifications">
          <div className="settings-heading"><div><h3>Notificaciones</h3><p>Controla los canales de comunicación y sus límites.</p></div></div>
          <div className="settings-channel-grid" aria-label="Estado de los canales de notificación">
            {(["email", "whatsapp"] as const).map((channel) => {
              const status = channelStatuses?.[channel];
              const ready = status?.ready === true;
              return <div className={`settings-channel-status ${ready ? "ready" : "needs-setup"}`} key={channel}>
                <span>{ready ? <Check size={15} /> : <AlertTriangle size={15} />}</span>
                <div><strong>{channel === "email" ? "Email" : "WhatsApp"}</strong><small>{status?.message ?? "Comprobando la configuración del canal…"}</small>{ready && <button type="button" className="notification-test" disabled={testingChannel !== null} onClick={() => void sendChannelTest(channel)}>{testingChannel === channel ? <LoaderCircle className="spin" size={12} /> : <MessageSquareText size={12} />} Enviar prueba</button>}</div>
              </div>;
            })}
          </div>
          <div className="row g-3 align-items-end">
            <div className="col-md-3 settings-check"><label><input name="notification_email" type="checkbox" checked={settingsDraft.notification_email === true} onChange={(event) => setDraftValue("notification_email", event.target.checked)} /> Email</label></div>
            <div className="col-md-3 settings-check"><label><input name="notification_whatsapp" type="checkbox" checked={settingsDraft.notification_whatsapp === true} onChange={(event) => setDraftValue("notification_whatsapp", event.target.checked)} /> WhatsApp</label></div>
            <div className="col-md-3"><label className="form-label">Límite mensual</label><input className="form-control" name="notification_limit" type="number" min="0" max="1000000" value={String(settingsDraft.notification_limit)} onChange={(event) => setDraftValue("notification_limit", event.target.value)} /></div>
            <div className="col-md-3"><label className="form-label">Renta: avisar antes</label><div className="input-group"><input className="form-control" name="overdue_notice_days" type="number" min="0" max="90" value={String(settingsDraft.overdue_notice_days)} onChange={(event) => setDraftValue("overdue_notice_days", event.target.value)} /><span className="input-group-text">días</span></div></div>
            <div className="col-md-3"><label className="form-label">Renta: avisar después</label><div className="input-group"><input className="form-control" name="rent_overdue_reminder_days" type="number" min="1" max="90" value={String(settingsDraft.rent_overdue_reminder_days)} onChange={(event) => setDraftValue("rent_overdue_reminder_days", event.target.value)} /><span className="input-group-text">días</span></div></div>
            <div className="col-md-6 settings-check"><label><input name="lease_expiry_enabled" type="checkbox" checked={settingsDraft.lease_expiry_enabled === true} onChange={(event) => setDraftValue("lease_expiry_enabled", event.target.checked)} /> Avisar vencimiento de contrato al propietario y al inquilino</label></div>
            <div className="col-md-3"><label className="form-label">Contrato: avisar antes</label><div className="input-group"><input className="form-control" name="lease_expiry_notice_days" type="number" min="0" max="365" value={String(settingsDraft.lease_expiry_notice_days)} onChange={(event) => setDraftValue("lease_expiry_notice_days", event.target.value)} /><span className="input-group-text">días</span></div></div>
          </div>
          <div className="audit-log-head"><strong>Historial de envíos</strong><small>Últimos recordatorios y avisos programados por el sistema.</small></div>
          <div className="audit-log-list">
            {notifications === null ? (
              <div className="audit-log-empty"><LoaderCircle className="spin" size={16} /> Cargando historial…</div>
            ) : notifications.length === 0 ? (
              <div className="audit-log-empty"><Bell size={16} /> Aún no hay recordatorios registrados.</div>
            ) : notifications.slice(0, 12).map((notification) => {
              const isOverdue = notification.payload?.reminder_stage === "overdue" || notification.payload?.event === "rent_overdue_reminder";
              const label = isOverdue ? "Renta vencida" : notification.payload?.event === "rent_due_reminder" ? "Recordatorio de renta" : notification.payload?.event === "lease_expiry_reminder" ? "Vencimiento de contrato" : "Comunicación automática";
              const delivery = notification.status === "sent" ? "Enviado" : notification.status === "failed" ? "Requiere atención" : notification.channel === "whatsapp" ? "En espera de WhatsApp" : "En cola";
              const timestamp = notification.sent_at ?? notification.failed_at ?? notification.scheduled_at ?? notification.created_at;
              return <div className="audit-log-row" key={notification.id}>
                <span><Bell size={15} /></span>
                <div><strong>{label} · {notification.user.name}</strong><small>{notification.channel === "whatsapp" ? "WhatsApp" : "Email"} · {new Intl.DateTimeFormat("es-ES", { dateStyle: "short", timeStyle: "short" }).format(new Date(timestamp))}</small></div>
                <div className="audit-log-meta"><code>{delivery}</code>{notification.provider_reference && <small>Confirmado</small>}{notification.status === "failed" && <button type="button" className="notification-retry" disabled={retryingNotificationId !== null} onClick={() => void retryFailedNotification(notification.id)}>{retryingNotificationId === notification.id ? <LoaderCircle className="spin" size={12} /> : <RefreshCw size={12} />} Reintentar</button>}</div>
              </div>;
            })}
          </div>
        </article>
        <article className="settings-section" id="settings-automation">
          <div className="settings-heading"><div><h3>Automatizaciones</h3><p>Supervisa los procesos programados. Esta pantalla no ejecuta cobros ni envíos manualmente.</p></div></div>
          <div className="automation-status-grid">
            {([
              ["rent_processing", "Procesamiento de rentas", "Genera recibos, actualiza atrasos y prepara avisos."],
              ["notification_dispatch", "Entrega de notificaciones", "Procesa los recordatorios que están en cola."],
              ["electronic_invoicing", "Facturas electrónicas", "Entrega al proveedor los documentos en cola."],
            ] as const).map(([task, title, description]) => {
              const run = settings.automation?.[task];
              const completed = run?.status === "completed";
              const date = run?.finished_at ?? run?.started_at;
              return <div className={`automation-status ${completed ? "completed" : run?.status === "failed" ? "failed" : "pending"}`} key={task}>
                <span>{completed ? <Check size={16} /> : run?.status === "failed" ? <AlertTriangle size={16} /> : <Clock3 size={16} />}</span>
                <div><strong>{title}</strong><p>{description}</p><small>{date ? `Última ejecución: ${new Intl.DateTimeFormat("es-ES", { dateStyle: "medium", timeStyle: "short" }).format(new Date(date))}` : "Aún no hay una ejecución registrada."}</small></div>
                <code>{completed ? "Correcta" : run?.status === "failed" ? "Revisar" : "Pendiente"}</code>
              </div>;
            })}
          </div>
          <div className="settings-help automation-help"><Activity size={13} /> La generación de rentas se programa diariamente y los avisos se procesan cada cinco minutos cuando el programador del servidor está activo.</div>
        </article>
        <article className="settings-section" id="settings-templates">
          <div className="settings-heading"><div><h3>Plantillas de comunicación</h3><p>Personaliza los mensajes de renta y vencimiento de contrato.</p></div></div>
          <div className="row g-3">
            <div className="col-12"><label className="form-label">Asunto del email</label><input className="form-control" name="rent_reminder_subject" maxLength={160} value={String(settingsDraft.rent_reminder_subject)} onChange={(event) => setDraftValue("rent_reminder_subject", event.target.value)} /></div>
            <div className="col-md-6"><label className="form-label">Mensaje de email</label><textarea className="form-control settings-template" name="rent_reminder_email" maxLength={4000} value={String(settingsDraft.rent_reminder_email)} onChange={(event) => setDraftValue("rent_reminder_email", event.target.value)} /></div>
            <div className="col-md-6"><label className="form-label">Mensaje de WhatsApp</label><textarea className="form-control settings-template" name="rent_reminder_whatsapp" maxLength={1600} value={String(settingsDraft.rent_reminder_whatsapp)} onChange={(event) => setDraftValue("rent_reminder_whatsapp", event.target.value)} /></div>
            <div className="col-12"><hr /><strong className="settings-template-title">Renta vencida</strong></div>
            <div className="col-12"><label className="form-label">Asunto del email</label><input className="form-control" name="rent_overdue_subject" maxLength={160} value={String(settingsDraft.rent_overdue_subject)} onChange={(event) => setDraftValue("rent_overdue_subject", event.target.value)} /></div>
            <div className="col-md-6"><label className="form-label">Mensaje de email</label><textarea className="form-control settings-template" name="rent_overdue_email" maxLength={4000} value={String(settingsDraft.rent_overdue_email)} onChange={(event) => setDraftValue("rent_overdue_email", event.target.value)} /></div>
            <div className="col-md-6"><label className="form-label">Mensaje de WhatsApp</label><textarea className="form-control settings-template" name="rent_overdue_whatsapp" maxLength={1600} value={String(settingsDraft.rent_overdue_whatsapp)} onChange={(event) => setDraftValue("rent_overdue_whatsapp", event.target.value)} /></div>
            <div className="col-12"><hr /><strong className="settings-template-title">Vencimiento de contrato</strong></div>
            <div className="col-12"><label className="form-label">Asunto del email</label><input className="form-control" name="lease_expiry_subject" maxLength={160} value={String(settingsDraft.lease_expiry_subject)} onChange={(event) => setDraftValue("lease_expiry_subject", event.target.value)} /></div>
            <div className="col-md-6"><label className="form-label">Mensaje de email</label><textarea className="form-control settings-template" name="lease_expiry_email" maxLength={4000} value={String(settingsDraft.lease_expiry_email)} onChange={(event) => setDraftValue("lease_expiry_email", event.target.value)} /></div>
            <div className="col-md-6"><label className="form-label">Mensaje de WhatsApp</label><textarea className="form-control settings-template" name="lease_expiry_whatsapp" maxLength={1600} value={String(settingsDraft.lease_expiry_whatsapp)} onChange={(event) => setDraftValue("lease_expiry_whatsapp", event.target.value)} /></div>
            <div className="col-12"><small className="settings-help">Variables disponibles: {"{{destinatario}}"}, {"{{inquilino}}"}, {"{{importe}}"}, {"{{propiedad}}"}, {"{{fecha_vencimiento}}"}, {"{{dias_restantes}}"} y {"{{dias_atraso}}"}.</small></div>
          </div>
        </article>
        <article className="settings-section" id="settings-security">
          <div className="settings-heading"><div><h3>Seguridad y auditoría</h3><p>Las acciones relevantes de la organización quedan registradas.</p></div></div>
          <div className="info-banner"><span className="banner-icon"><ShieldCheck size={18} /></span><div><strong>Auditoría activa</strong><p>Se registran cambios de propiedades, contratos, cobros, gastos y configuración.</p></div></div>
          {isAdmin && <div className="info-banner mt-3"><span className="banner-icon"><UsersRound size={18} /></span><div><strong>Invitar usuarios</strong><p>Crea accesos de propietario o inquilino. El enlace de activación se copiará automáticamente.</p></div><button type="button" className="btn-save-property" onClick={() => setAccessForm("invitation")}><Plus size={15} /> Nueva invitación</button></div>}
          {isAdmin && <div className="info-banner mt-3"><span className="banner-icon"><KeyRound size={18} /></span><div><strong>Claves API</strong><p>Conecta una app o integración externa sin compartir contraseñas. Las claves de lectura no pueden modificar datos.</p></div><button type="button" className="btn-save-property" onClick={() => setAccessForm("api_key")}><Plus size={15} /> Crear clave</button></div>}
          {isAdmin && newApiToken && <div className="alert alert-warning mt-3 mb-0" role="alert"><strong>Guarda esta clave ahora.</strong> No volverá a mostrarse.<code className="d-block text-break mt-2">{newApiToken}</code></div>}
          {isAdmin && <div className="audit-log-list api-key-list mb-3">{apiKeys === null ? <div className="audit-log-empty"><LoaderCircle className="spin" size={16} /> Cargando claves API…</div> : activeApiKeys.length === 0 ? <div className="audit-log-empty">Aún no hay integraciones activas.</div> : activeApiKeys.map((key) => <div className="api-key-row" key={key.id}><span className="api-key-icon"><KeyRound size={16} /></span><div className="api-key-details"><div className="api-key-title"><strong>{key.name}</strong><span className={key.scope === "read" ? "api-key-scope read" : "api-key-scope write"}>{key.scope === "read" ? "Solo lectura" : "Lectura y escritura"}</span></div><div className="api-key-meta"><code title={key.prefix}>{key.prefix}…</code><span aria-hidden="true">·</span><small>{key.last_used_at ? `Último uso ${new Intl.DateTimeFormat("es-ES", { dateStyle: "short", timeStyle: "short" }).format(new Date(key.last_used_at))}` : "Sin uso todavía"}</small></div></div><button type="button" className="btn-revoke-api" onClick={() => { if (onRevokeApiKey) void onRevokeApiKey(key.id); }}>Revocar</button></div>)}</div>}
          {isAdmin && protectedAccounts}
          <div className="audit-log-head"><strong>Actividad reciente</strong><small>Solo administradores y propietarios pueden consultar este historial.</small></div>
          {isAdmin && <div className="audit-log-list mb-3">{invitations === null ? <div className="audit-log-empty"><LoaderCircle className="spin" size={16} /> Cargando invitaciones…</div> : invitations.filter((invite) => !invite.accepted_at).length === 0 ? <div className="audit-log-empty">No hay invitaciones pendientes.</div> : invitations.filter((invite) => !invite.accepted_at).map((invite) => <div className="audit-log-row" key={invite.id}><div><strong>{invite.name} · {invite.role === "owner" ? "Propietario" : "Inquilino"}</strong><small>{invite.email} · vence {new Intl.DateTimeFormat("es-ES", { dateStyle: "medium" }).format(new Date(invite.expires_at))}</small></div><button type="button" className="btn-cancel" onClick={() => void onRevokeInvitation(invite.id)}>Revocar</button></div>)}</div>}
          <div className="audit-log-list">
            {auditLogs === null ? (
              <div className="audit-log-empty"><LoaderCircle className="spin" size={18} /> Cargando actividad…</div>
            ) : auditLogs.length === 0 ? (
              <div className="audit-log-empty"><ShieldCheck size={18} /> Todavía no hay acciones registradas.</div>
            ) : auditLogs.slice(0, 8).map((log) => {
              const actionLabels: Record<string, string> = {
                "property.created": "Propiedad creada", "property.updated": "Propiedad actualizada", "property.deleted": "Propiedad archivada",
                "tenant.created": "Inquilino creado", "tenant.updated": "Inquilino actualizado", "tenant.deleted": "Inquilino archivado",
                "handover.created": "Acta creada", "handover.updated": "Acta actualizada", "handover.deleted": "Borrador de acta eliminado", "handover.finalized": "Acta cerrada", "handover.reopened": "Acta reabierta", "handover.accepted": "Acta aceptada por el inquilino", "handover.objected": "Objeciones a un acta", "handover.photo_deleted": "Foto de acta eliminada", "handover.pdf_downloaded": "Acta descargada",
                "owner_payout.created": "Pago al propietario registrado", "owner_payout.voided": "Pago al propietario anulado",
                "lease.created": "Contrato creado", "lease.updated": "Contrato actualizado", "lease.deleted": "Contrato eliminado", "lease.rents_generated": "Rentas generadas", "lease.pdf_downloaded": "Contrato descargado",
                "lease.renewal_draft_created": "Borrador de renovación creado",
                "lease.renewal_activated": "Renovación activada", "lease.renewal_replaced": "Contrato sustituido por renovación",
                "billing.rents_generated": "Rentas generadas automáticamente", "billing.invoices_overdue": "Recibos marcados como atrasados",
                "notification.reminders_queued": "Recordatorios de renta en cola", "notification.lease_expiry_queued": "Avisos de vencimiento de contrato en cola", "notification.read": "Notificación marcada como leída", "notification.read_all": "Notificaciones marcadas como leídas",
                "report.financial_exported": "Reporte financiero exportado", "report.owner_statement_downloaded": "Liquidación al propietario descargada",
                "report.tax_book_exported": "Libro de impuestos descargado", "tax_profile.saved": "Perfil de impuestos guardado", "tax_profile.deleted": "Perfil de impuestos eliminado",
                "contract_template.saved": "Plantilla de contrato guardada", "contract_template.deleted": "Plantilla de contrato eliminada", "landlord.fiscal_updated": "Datos fiscales de propietario actualizados",
                "property.photo_added": "Foto de propiedad añadida", "property.photos_reordered": "Fotos de propiedad ordenadas", "property.photo_deleted": "Foto de propiedad eliminada", "portfolio.imported": "Cartera importada desde Excel",
                "lease.terminated": "Contrato finalizado", "lease.closed": "Contrato cerrado en su fecha", "lease.rent_adjusted": "Renta actualizada", "lease.rent_adjustment_removed": "Actualización de renta quitada",
                "payment.reported": "Pago comunicado por el inquilino", "payment.confirmed": "Pago comunicado confirmado", "payment.rejected": "Pago comunicado rechazado",
                "payment.created": "Pago registrado", "payment.voided": "Pago anulado", "payment.refunded": "Pago reembolsado", "payment.online_confirmed": "Pago en línea confirmado", "invoice.charge_added": "Cargo añadido a un recibo", "invoice.charge_removed": "Cargo quitado de un recibo", "billing.late_fee_applied": "Recargo por mora aplicado", "deposit.received": "Depósito cobrado", "deposit.deduction": "Deducción del depósito", "deposit.returned": "Depósito devuelto", "deposit.voided": "Movimiento de depósito anulado", "expense.created": "Gasto registrado", "expense.updated": "Gasto actualizado", "expense.deleted": "Gasto eliminado",
                "auth.password_changed": "Contraseña cambiada", "auth.profile_updated": "Perfil actualizado", "auth.two_factor_enabled": "Verificación en dos pasos activada", "auth.two_factor_disabled": "Verificación en dos pasos desactivada", "auth.two_factor_reset": "Verificación en dos pasos quitada por un administrador", "auth.recovery_codes_regenerated": "Códigos de recuperación renovados", "auth.recovery_code_used": "Acceso con código de recuperación",
                "ticket.created": "Ticket creado", "ticket.updated": "Ticket actualizado", "ticket.message_created": "Mensaje de ticket enviado",
                "document.created": "Documento subido", "document.downloaded": "Documento descargado", "document.deleted": "Documento eliminado", "settings.updated": "Configuración actualizada",
              };
              return (
                <div className="audit-log-row" key={log.id}>
                  <span><Clock3 size={15} /></span>
                  <div><strong>{actionLabels[log.action] ?? log.action.replaceAll(".", " · ")}</strong><small>{log.actor?.name ?? "Sistema"} · {new Intl.DateTimeFormat("es-ES", { dateStyle: "short", timeStyle: "short" }).format(new Date(log.created_at))}</small></div>
                  <div className="audit-log-meta"><code>{log.entity_type}</code>{log.changed_fields.length > 0 && <small>{log.changed_fields.length} campos</small>}</div>
                </div>
              );
            })}
          </div>
        </article>
        <div className="settings-actions">
          <span>{lastSavedAt ? `Último guardado: hoy, ${lastSavedAt}` : "Los cambios se aplicarán al guardar"}</span>
          <button
            className="btn-save"
            type="submit"
            disabled={saving}
          >
            {saving ? "Guardando…" : "Guardar cambios"}
          </button>
        </div>
      </section>
    </form>
    {accessForm && <AccessFormModal mode={accessForm} onClose={() => setAccessForm(null)} onSubmit={async (payload) => {
      if (accessForm === "invitation") await invite({ name: payload.name, email: payload.email ?? "", role: payload.role ?? "tenant" });
      else await createApiCredential({ name: payload.name, scope: payload.scope ?? "read" });
    }} />}
  </>;
}

/* eslint-enable jsx-a11y/label-has-associated-control */
export default function RentalDashboard({
  user,
  properties: liveProperties,
  tenants: liveTenants,
  contracts: liveContracts,
  documents: liveDocuments,
  tickets: liveTickets,
  calendarEvents,
  expenses: liveExpenses,
  suppliers: liveSuppliers,
  auditLogs,
  notifications,
  summary,
  dashboardError,
  globalSettings,
  onCreateProperty,
  onUpdateProperty,
  onDeleteProperty,
  propertyPhotos,
  portfolioImport,
  fiscal,
  electronicInvoicing,
  onFiscalChange,
  onCreateTenant,
  onUpdateTenant,
  onDeleteTenant,
  onCreateContract,
  onUpdateContract,
  onDeleteContract,
  onCreateRenewalDraft,
  onActivateRenewal,
  onGenerateContractRents,
  onDownloadContract,
  onDownloadReceipt,
  onUploadDocument,
  onDeleteDocument,
  onDownloadDocument,
  onCreatePayment,
  onReversePayment,
  onReportPayment,
  onConfirmPayment,
  onRejectPayment,
  onPreviewTermination,
  onTerminateContract,
  onAddRentAdjustment,
  onRemoveRentAdjustment,
  onLoadOwnerStatement,
  onDownloadOwnerStatement,
  onRecordOwnerPayout,
  onVoidOwnerPayout,
  handovers,
  onAddInvoiceCharge,
  onRemoveInvoiceCharge,
  onLoadDeposit,
  onRecordDeposit,
  onVoidDeposit,
  onCreatePaymentCheckout,
  onSaveSettings,
  onCreateExpense,
  onUpdateExpense,
  onDeleteExpense,
  onCreateSupplier,
  onUpdateSupplier,
  onDeleteSupplier,
  onCreateTicket,
  onUpdateTicket,
  onUploadTicketEvidence,
  onDownloadTicketEvidence,
  onCreateTicketMessage,
  onCreateCalendarEvent,
  onUpdateCalendarEvent,
  onDeleteCalendarEvent,
  onLoadCalendarEvents,
  onUpdateMyProfile,
  onUpdateMyAccount,
  onChangePassword,
  twoFactor,
  onLoadProtectedAccounts,
  onResetTwoFactor,
  onCreateInvitation,
  invitations,
  onLoadInvitations,
  onRevokeInvitation,
  apiKeys,
  onCreateApiKey,
  onRevokeApiKey,
  onMarkNotificationRead,
  onMarkAllNotificationsRead,
  onRetryNotification,
  onSendTestNotification,
  onExportFinancialReport,
  onLogout,
}: RentalDashboardProps) {
  const [invoiceDetailId, setInvoiceDetailId] = useState<string | null>(null);
  const [depositContract, setDepositContract] = useState<ApiContract | null>(null);
  const [handoverContract, setHandoverContract] = useState<ApiContract | null>(null);
  const [terminatingContract, setTerminatingContract] = useState<ApiContract | null>(null);
  const [rentContractId, setRentContractId] = useState<string | null>(null);
  const [importOpen, setImportOpen] = useState(false);
  const [photosPropertyId, setPhotosPropertyId] = useState<string | null>(null);
  const photosProperty = liveProperties?.find((property) => property.id === photosPropertyId);
  const rentContract = liveContracts?.find((contract) => contract.id === rentContractId);
  // Se busca en los datos vivos para que el detalle refleje cada cambio.
  const invoiceContract = liveContracts?.find((contract) => contract.invoices.some((invoice) => invoice.id === invoiceDetailId));
  const invoiceDetail = invoiceContract?.invoices.find((invoice) => invoice.id === invoiceDetailId);
  const pageStorageKey = `rentora_active_page:${user.id}`;
  const [page, setPage] = useState<PageKey>(() => {
    const saved = typeof window === "undefined" ? null : sessionStorage.getItem(pageStorageKey);
    return saved && Object.hasOwn(pageTitles, saved) ? saved as PageKey : "panel";
  });
  const [dark, setDark] = useState(false);
  const [sidebarOpen, setSidebarOpen] = useState(false);
  const [modalOpen, setModalOpen] = useState(false);
  const [propertyEditor, setPropertyEditor] = useState<
    ApiProperty | "new" | null
  >(null);
  const [tenantEditor, setTenantEditor] = useState<ApiTenant | "new" | null>(
    null,
  );
  const [contractEditor, setContractEditor] = useState<
    ApiContract | "new" | null
  >(null);
  const [paymentEditor, setPaymentEditor] = useState(false);
  const [expenseEditor, setExpenseEditor] = useState<ApiExpense | "new" | null>(null);
  const [supplierEditor, setSupplierEditor] = useState<ApiSupplier | "new" | null>(null);
  const [ticketEditor, setTicketEditor] = useState(false);
  const [ticketDetail, setTicketDetail] = useState<ApiTicket | null>(null);
  const [calendarEditor, setCalendarEditor] = useState<ApiCalendarEvent | "new" | null>(null);
  const [tenantProfileOpen, setTenantProfileOpen] = useState(false);
  const [accountProfileOpen, setAccountProfileOpen] = useState(false);
  const [passwordEditorOpen, setPasswordEditorOpen] = useState(false);
  const [twoFactorOpen, setTwoFactorOpen] = useState(false);
  const [notificationsOpen, setNotificationsOpen] = useState(false);
  const [toast, setToast] = useState("");
  const [query, setQuery] = useState("");
  useEffect(() => {
    const preferredTheme = globalSettings.appearance?.theme ?? "light";
    const media = window.matchMedia("(prefers-color-scheme: dark)");
    const applyTheme = () => setDark(preferredTheme === "dark" || (preferredTheme === "system" && media.matches));
    const frame = window.requestAnimationFrame(applyTheme);
    if (preferredTheme === "system") media.addEventListener("change", applyTheme);
    return () => {
      window.cancelAnimationFrame(frame);
      media.removeEventListener("change", applyTheme);
    };
  }, [globalSettings.appearance?.theme]);
  useEffect(() => {
    if (user.role === "tenant" && !["panel", "pagos", "documentos", "tickets", "calendario"].includes(page) || (user.role !== "admin" && page === "configuracion")) {
      setPage("panel");
      return;
    }
    sessionStorage.setItem(pageStorageKey, page);
  }, [page, pageStorageKey, user.role]);
  const meta =
    page === "panel"
      ? {
          ...pageTitles.panel,
          eyebrow: user.role === "tenant" ? "Mi alquiler" : pageTitles.panel.eyebrow,
          title: user.role === "tenant" ? `Hola, ${user.name.split(" ")[0]}` : pageTitles.panel.title,
          description: user.role === "tenant" ? "Consulta tu contrato, pagos y solicitudes." : todayLabel(),
        }
      : pageTitles[page];
  const results = useMemo(
    () => {
      if (query.length <= 1) return [];
      const availableResults = user.role === "tenant"
        ? [
            ...(liveContracts ?? []).map((x) => ({
              name: x.code,
              type: "Contrato",
              target: "documentos" as PageKey,
            })),
            ...(liveDocuments ?? []).map((x) => ({
              name: x.name,
              type: "Documento",
              target: "documentos" as PageKey,
            })),
          ]
        : [
            ...(liveProperties ?? []).map((x) => ({
              name: x.name,
              type: "Propiedad",
              target: "propiedades" as PageKey,
            })),
            ...(liveTenants ?? []).map((x) => ({
              name: x.name,
              type: "Inquilino",
              target: "inquilinos" as PageKey,
            })),
            ...(liveContracts ?? []).map((x) => ({
              name: x.code,
              type: "Contrato",
              target: "contratos" as PageKey,
            })),
            ...(liveDocuments ?? []).map((x) => ({
              name: x.name,
              type: "Documento",
              target: "documentos" as PageKey,
            })),
            ...(liveSuppliers ?? []).map((x) => ({
              name: x.name,
              type: "Proveedor",
              target: "proveedores" as PageKey,
            })),
          ];
      return availableResults
        .filter((x) => x.name.toLowerCase().includes(query.toLowerCase()))
        .slice(0, 5);
    },
    [query, user.role, liveProperties, liveTenants, liveContracts, liveDocuments, liveSuppliers],
  );
  const notify = (message: string) => {
    setToast(message);
    window.setTimeout(() => setToast(""), 3000);
  };
  const go = (target: PageKey) => {
    setPage(target);
    setSidebarOpen(false);
    window.scrollTo({ top: 0, behavior: "smooth" });
  };
  const saveProperty = async (payload: PropertyPayload) => {
    if (propertyEditor === "new") {
      await onCreateProperty(payload);
      notify("Propiedad creada correctamente");
    } else if (propertyEditor) {
      await onUpdateProperty(propertyEditor.id, payload);
      notify("Propiedad actualizada correctamente");
    }
    setPropertyEditor(null);
  };
  const removeProperty = async (property: ApiProperty) => {
    await onDeleteProperty(property.id);
    notify("Propiedad eliminada correctamente");
  };
  const saveTenant = async (payload: TenantPayload) => {
    if (tenantEditor === "new") {
      await onCreateTenant(payload);
      notify("Inquilino creado correctamente");
    } else if (tenantEditor) {
      await onUpdateTenant(tenantEditor.id, payload);
      notify("Inquilino actualizado correctamente");
    }
    setTenantEditor(null);
  };
  const removeTenant = async (tenant: ApiTenant) => {
    await onDeleteTenant(tenant.id);
    notify("Inquilino archivado correctamente");
  };
  const saveContract = async (payload: ContractPayload) => {
    if (contractEditor === "new") {
      await onCreateContract(payload);
      notify("Contrato creado correctamente");
    } else if (contractEditor) {
      await onUpdateContract(contractEditor.id, payload);
      notify("Contrato actualizado correctamente");
    }
    setContractEditor(null);
  };
  const removeContract = async (contract: ApiContract) => {
    await onDeleteContract(contract.id);
    notify("Borrador eliminado correctamente");
  };
  const createRenewalDraft = async (contract: ApiContract) => {
    await onCreateRenewalDraft(contract.id);
  };
  const activateRenewalDraft = async (contract: ApiContract) => {
    await onActivateRenewal(contract.id);
  };
  const generateContractRents = async (contract: ApiContract) => {
    notify(await onGenerateContractRents(contract.id));
  };
  const savePayment = async (payload: PaymentPayload) => {
    await onCreatePayment(payload);
    setPaymentEditor(false);
    notify("Pago registrado y saldo actualizado correctamente");
  };
  const saveExpense = async (payload: ExpensePayload) => {
    if (expenseEditor === "new") {
      await onCreateExpense(payload);
      notify("Gasto registrado correctamente");
    } else if (expenseEditor) {
      await onUpdateExpense(expenseEditor.id, payload);
      notify("Gasto actualizado correctamente");
    }
    setExpenseEditor(null);
  };
  const removeExpense = async (expense: ApiExpense) => {
    await onDeleteExpense(expense.id);
    notify("Gasto eliminado correctamente");
  };
  const saveSupplier = async (payload: SupplierPayload) => {
    if (supplierEditor === "new") {
      await onCreateSupplier(payload);
      notify("Proveedor creado correctamente");
    } else if (supplierEditor) {
      await onUpdateSupplier(supplierEditor.id, payload);
      notify("Proveedor actualizado correctamente");
    }
    setSupplierEditor(null);
  };
  const removeSupplier = async (supplier: ApiSupplier) => {
    await onDeleteSupplier(supplier.id);
    notify("Proveedor eliminado correctamente");
  };
  const exportFinancialReport = async () => {
    await onExportFinancialReport();
    notify("Reporte financiero exportado en CSV");
  };
  const saveTicket = async (payload: TicketPayload) => {
    await onCreateTicket(payload);
    setTicketEditor(false);
    notify("Ticket creado correctamente");
  };
  const saveCalendarEvent = async (payload: CalendarEventPayload) => {
    if (calendarEditor === "new") {
      await onCreateCalendarEvent(payload);
      notify("Evento programado correctamente");
    } else if (calendarEditor) {
      await onUpdateCalendarEvent(calendarEditor.id, payload);
      notify("Evento actualizado correctamente");
    }
    setCalendarEditor(null);
  };
  const removeCalendarEvent = async () => {
    if (!calendarEditor || calendarEditor === "new") return;
    await onDeleteCalendarEvent(calendarEditor.id);
    setCalendarEditor(null);
    notify("Evento eliminado del calendario");
  };
  const updateTicketDetail = async (
    payload: TicketUpdatePayload,
  ) => {
    if (!ticketDetail) return;
    await onUpdateTicket(ticketDetail.id, payload);
    setTicketDetail(null);
    notify("Ticket actualizado correctamente");
  };
  const uploadTicketEvidence = async (file: File) => {
    if (!ticketDetail) return;
    await onUploadTicketEvidence(ticketDetail.id, file);
    notify("Evidencia adjuntada correctamente");
  };
  const downloadTicketEvidence = async (document: NonNullable<ApiTicket["documents"]>[number]) => {
    await onDownloadTicketEvidence(document.id, document.name);
  };
  const sendTicketMessage = async (body: string, internal: boolean) => {
    if (!ticketDetail) return;
    await onCreateTicketMessage(ticketDetail.id, body, internal);
    setTicketDetail(null);
    notify("Mensaje enviado correctamente");
  };
  const saveMyProfile = async (payload: TenantSelfProfilePayload) => {
    await onUpdateMyProfile(payload);
    notify("Perfil actualizado correctamente");
  };
  const corporateColor = globalSettings.appearance?.accent ?? "#3874ff";
  const corporateLogo = globalSettings.appearance?.logo_data_url ?? null;
  const queuedNotifications = (notifications ?? []).filter((notification) => notification.status === "queued");
  const unreadNotifications = (notifications ?? []).filter((notification) => notification.read_at === null || notification.read_at === undefined);
  const markNotificationRead = async (notification: ApiNotification) => {
    if (notification.read_at) return;
    await onMarkNotificationRead(notification.id);
  };
  const markAllNotificationsRead = async () => {
    if (unreadNotifications.length === 0) return;
    await onMarkAllNotificationsRead();
    notify("Notificaciones marcadas como leídas");
  };
  const visibleNavigation = user.role === "tenant"
    ? navigation.filter((item) => ["panel", "pagos", "documentos", "tickets", "calendario"].includes(item.key))
    : navigation;
  const menuBadges: Partial<Record<PageKey, number | null>> = {
    propiedades: liveProperties?.length ?? null,
    inquilinos: liveTenants?.length ?? null,
    pagos: liveContracts === null ? null : liveContracts.flatMap((contract) => contract.invoices).filter((invoice) => invoice.balance_minor > 0).length,
    proveedores: liveSuppliers?.filter((supplier) => supplier.active).length ?? null,
    tickets: liveTickets === null ? null : liveTickets.filter((ticket) => !["resolved", "closed"].includes(ticket.status)).length,
  };
  return (
    <div className={`rental-app ${dark ? "dark-theme" : ""}`} style={{ "--green": corporateColor, "--green-soft": `${corporateColor}1a` } as React.CSSProperties}>
      <aside className={`app-sidebar ${sidebarOpen ? "open" : ""}`}>
        <div className="brand-mark">
          <span>{corporateLogo ? <img src={corporateLogo} alt="Logo de empresa" /> : "R"}</span>
          <div>
            <strong>Rentora</strong>
            <small>Gestión patrimonial</small>
          </div>
          <button
            className="mobile-close"
            onClick={() => setSidebarOpen(false)}
          >
            <X size={20} />
          </button>
        </div>
        <nav className="app-nav" aria-label="Navegación principal">
          {visibleNavigation.map(({ key, label, icon: Icon }) => (
            <button
              className={page === key ? "active" : ""}
              key={key}
              onClick={() => go(key)}
            >
              <Icon size={18} />
              <span>{label}</span>
              {menuBadges[key] !== null && menuBadges[key] !== undefined && <b>{menuBadges[key]}</b>}
            </button>
          ))}
        </nav>
        <div className="sidebar-footer">
          {user.role === "admin" && (
            <button className={page === "configuracion" ? "active" : ""} onClick={() => go("configuracion")}>
              <Settings size={18} /><span>Configuración</span>
            </button>
          )}
          <button
            className="owner-profile"
            onClick={() => user.role === "tenant" ? setTenantProfileOpen(true) : setAccountProfileOpen(true)}
            title="Gestionar perfil"
          >
            <ProfileAvatar name={user.name} avatarDataUrl={user.avatar_data_url} />
            <div>
              <strong>{user.name}</strong>
              <small>
                {user.role === "admin"
                  ? "Administrador"
                  : user.role === "owner"
                    ? "Propietario"
                    : "Inquilino"}
              </small>
            </div>
            <ChevronRight size={15} />
          </button>
          <button className="sidebar-signout" onClick={onLogout} title="Cerrar sesión">
            <LogOut size={16} />
            <span>Cerrar sesión</span>
          </button>
        </div>
      </aside>
      {sidebarOpen && (
        <button
          className="sidebar-backdrop"
          aria-label="Cerrar menú"
          onClick={() => setSidebarOpen(false)}
        />
      )}

      <main className="app-main">
        <header className="app-header">
          <button className="mobile-menu" onClick={() => setSidebarOpen(true)}>
            <Menu size={21} />
          </button>
          <div className="page-heading">
            {meta.eyebrow && <span>{meta.eyebrow}</span>}
            <h1>{meta.title}</h1>
            <p>{meta.description}</p>
          </div>
          <div className="header-tools">
            <div className="global-search">
              <Search size={16} />
              <input
                value={query}
                onChange={(e) => setQuery(e.target.value)}
                placeholder="Buscar en Rentora..."
              />
              {results.length > 0 && (
                <div className="search-results">
                  {results.map((r, i) => (
                    <button
                      key={`${r.name}-${i}`}
                      onClick={() => {
                        go(r.target);
                        setQuery("");
                      }}
                    >
                      <Search size={14} />
                      <span>
                        <strong>{r.name}</strong>
                        <small>{r.type}</small>
                      </span>
                    </button>
                  ))}
                </div>
              )}
            </div>
            <button
              className="header-icon"
              onClick={() => setDark(!dark)}
              aria-label="Cambiar tema"
            >
              {dark ? <Sun size={18} /> : <Moon size={18} />}
            </button>
            <div className="notification-wrap">
              <button
                className="header-icon notification"
                aria-label="Ver notificaciones"
                aria-expanded={notificationsOpen}
                onClick={() => setNotificationsOpen((open) => !open)}
              >
                <Bell size={18} />
                {unreadNotifications.length > 0 && <i />}
              </button>
              {notificationsOpen && (
                <div className="notification-popover" role="dialog" aria-label="Notificaciones">
                  <div className="notification-popover-head">
                    <span><strong>Notificaciones</strong><small>{unreadNotifications.length} sin leer · {queuedNotifications.length} en cola</small></span>
                    {unreadNotifications.length > 0 && <button type="button" onClick={() => void markAllNotificationsRead()}>Marcar leídas</button>}
                  </div>
                  {notifications === null ? (
                    <p className="notification-empty"><LoaderCircle className="spin" size={16} /> Cargando…</p>
                  ) : notifications.length === 0 ? (
                    <p className="notification-empty">No hay notificaciones recientes.</p>
                  ) : notifications.slice(0, 5).map((notification) => (
                    <button key={notification.id} type="button" className={`notification-item ${notification.read_at ? "" : "unread"}`} onClick={() => void markNotificationRead(notification)}>
                      <span className={`notification-channel ${notification.channel}`}>{notification.channel === "whatsapp" ? "WA" : "@"}</span>
                      <div><strong>{notification.payload?.subject ?? "Recordatorio de renta"}</strong><small>{user.role === "tenant" ? "" : `${notification.user.name} · `}{notification.status === "queued" ? "En cola" : notification.status === "sent" ? "Enviado" : "Requiere atención"}</small><p>{notification.payload?.body ?? "Comunicación programada"}</p></div>
                    </button>
                  ))}
                </div>
              )}
            </div>
            {page !== "documentos" && !(user.role === "tenant" && !["tickets"].includes(page)) && <button
              className="primary-action"
              type={page === "configuracion" ? "submit" : "button"}
              form={page === "configuracion" ? "system-settings-form" : undefined}
              onClick={() => {
                if (page === "configuracion") return;
                if (page === "propiedades") setPropertyEditor("new");
                else if (page === "inquilinos") setTenantEditor("new");
                else if (page === "contratos") setContractEditor("new");
                else if (page === "pagos") setPaymentEditor(true);
                else if (page === "proveedores") setSupplierEditor("new");
                else if (page === "tickets") setTicketEditor(true);
                else if (page === "calendario") setCalendarEditor("new");
                else if (page === "reportes") void exportFinancialReport();
                else setModalOpen(true);
              }}
            >
              {page === "reportes" ? (
                <Download size={16} />
              ) : page === "configuracion" ? (
                <Check size={16} />
              ) : (
                <Plus size={16} />
              )}
              {meta.action}
            </button>}
          </div>
        </header>
        <div className="mobile-pagebar">
          <div>
            {meta.eyebrow && <span>{meta.eyebrow}</span>}
            <h1>{meta.title}</h1>
          </div>
          {page !== "documentos" && page !== "configuracion" && !(user.role === "tenant" && !["tickets"].includes(page)) && <button
            onClick={() =>
              page === "propiedades"
                ? setPropertyEditor("new")
                : page === "inquilinos"
                  ? setTenantEditor("new")
                  : page === "contratos"
                    ? setContractEditor("new")
                    : page === "pagos"
                      ? setPaymentEditor(true)
                      : page === "proveedores"
                        ? setSupplierEditor("new")
                      : page === "tickets"
                        ? setTicketEditor(true)
                        : page === "calendario"
                          ? setCalendarEditor("new")
                          : setModalOpen(true)
            }
          >
            <Plus size={18} />
          </button>}
        </div>
        <div className="page-content">
          {page === "panel" && (user.role === "tenant"
            ? <TenantPortalView user={user} contracts={liveContracts} documents={liveDocuments} tickets={liveTickets} currency={user.organization.currency} go={go} onDownloadContract={onDownloadContract} onOpenHandovers={setHandoverContract} onEditProfile={() => setTenantProfileOpen(true)} />
            : <PortfolioDashboard go={go} summary={summary} error={dashboardError} properties={liveProperties} contracts={liveContracts} dark={dark} />)}
          {page === "propiedades" && (
            <PropertiesView
              data={liveProperties}
              onPhotos={(property) => setPhotosPropertyId(property.id)}
              onImport={() => setImportOpen(true)}
              onEdit={setPropertyEditor}
              onDelete={removeProperty}
            />
          )}
          {page === "inquilinos" && (
            <TenantsView
              data={liveTenants}
              currency={user.organization.currency}
              onImport={() => setImportOpen(true)}
              onEdit={setTenantEditor}
              onDelete={removeTenant}
            />
          )}
          {page === "contratos" && (
            <ContractsView
              data={liveContracts}
              currency={user.organization.currency}
              onImport={() => setImportOpen(true)}
              onEdit={setContractEditor}
              onDelete={removeContract}
              onRenew={createRenewalDraft}
              onActivateRenewal={activateRenewalDraft}
              onGenerate={generateContractRents}
              onDownloadPdf={onDownloadContract}
              onDeposit={setDepositContract}
              onHandovers={setHandoverContract}
              onAdjustRent={(contract) => setRentContractId(contract.id)}
              onTerminate={setTerminatingContract}
            />
          )}
          {page === "documentos" && (
            <DocumentsView
              user={user}
              data={liveDocuments}
              contracts={liveContracts}
              onUpload={onUploadDocument}
              onDownload={onDownloadDocument}
              onDelete={onDeleteDocument}
            />
          )}
          {page === "pagos" && (
            <>
              {user.role !== "tenant" && <div className="finance-page-actions">
                <button className="btn-outline-finance" onClick={() => setExpenseEditor("new")}><TrendingDown size={16} /> Registrar gasto</button>
              </div>}
              <PaymentsView
                contracts={liveContracts}
                currency={user.organization.currency}
                isTenant={user.role === "tenant"}
                onlineGateways={(["stripe", "mercado_pago"] as const).filter((gateway) => globalSettings.payments?.gateways?.[gateway]?.enabled)}
                onCheckout={onCreatePaymentCheckout}
                onDownloadReceipt={onDownloadReceipt}
                onOpenInvoice={setInvoiceDetailId}
              />
              {user.role !== "tenant" && <ExpensesView data={liveExpenses} currency={user.organization.currency} onEdit={setExpenseEditor} onDelete={removeExpense} />}
            </>
          )}
          {page === "proveedores" && <SuppliersView data={liveSuppliers} onEdit={setSupplierEditor} onDelete={removeSupplier} />}
          {page === "tickets" && (
            <TicketsView data={liveTickets} onOpen={setTicketDetail} />
          )}
          {page === "calendario" && <CalendarView user={user} events={calendarEvents} onEdit={setCalendarEditor} onLoad={onLoadCalendarEvents} />}
          {page === "reportes" && <ReportsView user={user} fiscal={fiscal} electronicInvoicing={electronicInvoicing} onFiscalChange={onFiscalChange} onLoadOwnerStatement={onLoadOwnerStatement} onDownloadOwnerStatement={onDownloadOwnerStatement} onRecordOwnerPayout={onRecordOwnerPayout} onVoidOwnerPayout={onVoidOwnerPayout} summary={summary} expenses={liveExpenses} properties={liveProperties} contracts={liveContracts} suppliers={liveSuppliers} onExport={exportFinancialReport} />}
          {page === "configuracion" && <SettingsView organization={user.organization} settings={globalSettings} auditLogs={auditLogs} notifications={notifications} onRetryNotification={onRetryNotification} onSendTestNotification={onSendTestNotification} onSave={onSaveSettings} notify={notify} isAdmin={user.role === "admin"} onCreateInvitation={onCreateInvitation} invitations={invitations} onLoadInvitations={onLoadInvitations} onRevokeInvitation={onRevokeInvitation} apiKeys={apiKeys} onCreateApiKey={onCreateApiKey} onRevokeApiKey={onRevokeApiKey} protectedAccounts={user.role === "admin" ? <ProtectedAccounts currentUserId={user.id} onLoad={onLoadProtectedAccounts} onReset={onResetTwoFactor} notify={notify} /> : null} fiscalSettings={user.role === "admin" ? <FiscalSettings actions={fiscal} idLabel={globalSettings.tax?.id_label || "Identificación fiscal"} notify={notify} /> : null} />}
        </div>
      </main>

      {modalOpen && (
        <div
          className="modal-shell"
          role="dialog"
          aria-modal="true"
          aria-labelledby="modal-title"
        >
          <button
            className="app-modal-backdrop"
            onClick={() => setModalOpen(false)}
            aria-label="Cerrar"
          />
          <div className="quick-modal">
            <div className="modal-top">
              <div>
                <span>ACCIÓN RÁPIDA</span>
                <h2 id="modal-title">¿Qué quieres registrar?</h2>
              </div>
              <button onClick={() => setModalOpen(false)}>
                <X size={19} />
              </button>
            </div>
            <div className="quick-grid">
              <button
                onClick={() => {
                  go("propiedades");
                  setModalOpen(false);
                  setPropertyEditor("new");
                }}
              >
                <span>
                  <Building2 size={20} />
                </span>
                <strong>Propiedad</strong>
                <small>Nueva unidad inmobiliaria</small>
              </button>
              <button
                onClick={() => {
                  go("inquilinos");
                  setModalOpen(false);
                  setTenantEditor("new");
                }}
              >
                <span>
                  <UserRound size={20} />
                </span>
                <strong>Inquilino</strong>
                <small>Perfil y documentación</small>
              </button>
              <button
                onClick={() => {
                  go("contratos");
                  setModalOpen(false);
                  setContractEditor("new");
                }}
              >
                <span>
                  <FileSignature size={20} />
                </span>
                <strong>Contrato</strong>
                <small>Condiciones y rentas</small>
              </button>
              <button
                onClick={() => {
                  go("pagos");
                  setModalOpen(false);
                  setPaymentEditor(true);
                }}
              >
                <span>
                  <CircleDollarSign size={20} />
                </span>
                <strong>Pago</strong>
                <small>Ingreso o gasto manual</small>
              </button>
              <button
                onClick={() => {
                  go("tickets");
                  setModalOpen(false);
                  setTicketEditor(true);
                }}
              >
                <span>
                  <TicketCheck size={20} />
                </span>
                <strong>Ticket</strong>
                <small>Incidencia o sugerencia</small>
              </button>
              <button
                onClick={() => {
                  go("calendario");
                  setModalOpen(false);
                  setCalendarEditor("new");
                }}
              >
                <span>
                  <CalendarDays size={20} />
                </span>
                <strong>Evento</strong>
                <small>Visita, inspección o recordatorio</small>
              </button>
              <button
                onClick={() => {
                  go("pagos");
                  setModalOpen(false);
                }}
              >
                <span>
                  <ReceiptText size={20} />
                </span>
                <strong>Recibo</strong>
                <small>Consultar y descargar en PDF</small>
              </button>
            </div>
          </div>
        </div>
      )}
      {importOpen && <PortfolioImportModal actions={portfolioImport} onClose={() => setImportOpen(false)} />}
      {photosProperty && <PropertyPhotosModal property={photosProperty} actions={propertyPhotos} onClose={() => setPhotosPropertyId(null)} />}
      {propertyEditor && (
        <PropertyFormModal
          property={propertyEditor === "new" ? null : propertyEditor}
          organization={user.organization}
          isAdmin={user.role === "admin"}
          onClose={() => setPropertyEditor(null)}
          onSubmit={saveProperty}
        />
      )}
      {tenantEditor && (
        <TenantFormModal
          tenant={tenantEditor === "new" ? null : tenantEditor}
          onClose={() => setTenantEditor(null)}
          onSubmit={saveTenant}
        />
      )}
      {contractEditor && (
        <ContractFormModal
          contract={contractEditor === "new" ? null : contractEditor}
          properties={liveProperties ?? []}
          tenants={liveTenants ?? []}
          organization={user.organization}
          fiscal={fiscal}
          onClose={() => setContractEditor(null)}
          onSubmit={saveContract}
        />
      )}
      {invoiceDetail && invoiceContract && (
        <InvoiceDetailModal
          invoice={invoiceDetail}
          contract={invoiceContract}
          canManage={user.role !== "tenant"}
          fiscal={fiscal}
          electronicInvoicing={{ enabled: electronicInvoicing, canIssue: user.role === "admin" || (user.role === "owner" && globalSettings.invoicing?.issuer === "owner") }}
          onFiscalChange={onFiscalChange}
          onAddCharge={onAddInvoiceCharge}
          onRemoveCharge={onRemoveInvoiceCharge}
          onReversePayment={onReversePayment}
          onReportPayment={async (payload) => { await onReportPayment(payload); notify("Pago comunicado. Te avisaremos cuando lo confirmen"); }}
          onConfirmPayment={async (paymentId) => { await onConfirmPayment(paymentId); notify("Pago confirmado y saldo actualizado"); }}
          onRejectPayment={async (paymentId, reason) => { await onRejectPayment(paymentId, reason); notify("Pago rechazado. Avisamos al inquilino"); }}
          onDownloadDocument={onDownloadTicketEvidence}
          onClose={() => setInvoiceDetailId(null)}
        />
      )}
      {depositContract && (
        <DepositModal
          contract={depositContract}
          canManage={user.role !== "tenant"}
          onLoad={onLoadDeposit}
          onRecord={onRecordDeposit}
          onVoid={onVoidDeposit}
          onClose={() => setDepositContract(null)}
        />
      )}
      {handoverContract && <HandoverModal contract={handoverContract} isTenant={user.role === "tenant"} actions={handovers} notify={notify} onClose={() => setHandoverContract(null)} />}
      {terminatingContract && (
        <TerminateContractModal
          contract={terminatingContract}
          onPreview={onPreviewTermination}
          onTerminate={async (contractId, lastDay, reason) => { await onTerminateContract(contractId, lastDay, reason); notify(lastDay > todayKey() ? "Finalización programada" : "Contrato finalizado"); }}
          onClose={() => setTerminatingContract(null)}
        />
      )}
      {rentContract && (
        <RentAdjustmentModal
          contract={rentContract}
          onAdd={async (contractId, payload) => { await onAddRentAdjustment(contractId, payload); notify("Actualización de renta programada"); }}
          onRemove={onRemoveRentAdjustment}
          onClose={() => setRentContractId(null)}
        />
      )}
      {paymentEditor && (
        <PaymentFormModal
          contracts={liveContracts ?? []}
          methods={globalSettings.payments?.methods ?? ["bank_transfer", "card", "direct_debit", "cash"]}
          onClose={() => setPaymentEditor(false)}
          onSubmit={savePayment}
        />
      )}
      {expenseEditor && (
        <ExpenseFormModal
          properties={liveProperties ?? []}
          suppliers={liveSuppliers ?? []}
          currency={user.organization.currency}
          expense={expenseEditor === "new" ? null : expenseEditor}
          onClose={() => setExpenseEditor(null)}
          onSubmit={saveExpense}
        />
      )}
      {supplierEditor && <SupplierFormModal supplier={supplierEditor === "new" ? null : supplierEditor} onClose={() => setSupplierEditor(null)} onSubmit={saveSupplier} />}
      {ticketEditor && (
        <TicketFormModal
          properties={liveProperties ?? []}
          tenants={liveTenants ?? []}
          isTenant={user.role === "tenant"}
          onClose={() => setTicketEditor(false)}
          onSubmit={saveTicket}
        />
      )}
      {calendarEditor && (
        <CalendarEventModal
          event={calendarEditor === "new" ? null : calendarEditor}
          properties={liveProperties ?? []}
          tenants={liveTenants ?? []}
          onClose={() => setCalendarEditor(null)}
          onSubmit={saveCalendarEvent}
          onDelete={calendarEditor === "new" ? undefined : removeCalendarEvent}
        />
      )}
      {ticketDetail && (
        <TicketDetailModal
          ticket={ticketDetail}
          suppliers={liveSuppliers ?? []}
          isManager={user.role === "admin" || user.role === "owner"}
          currency={user.organization.currency}
          onClose={() => setTicketDetail(null)}
          onUpdate={updateTicketDetail}
          onMessage={sendTicketMessage}
          onUploadEvidence={uploadTicketEvidence}
          onDownloadEvidence={downloadTicketEvidence}
        />
      )}
      {tenantProfileOpen && user.role === "tenant" && (
        <TenantSelfProfileModal
          user={user}
          onClose={() => setTenantProfileOpen(false)}
          onSubmit={saveMyProfile}
          onChangePassword={() => { setTenantProfileOpen(false); setPasswordEditorOpen(true); }}
          onOpenTwoFactor={() => { setTenantProfileOpen(false); setTwoFactorOpen(true); }}
        />
      )}
      {accountProfileOpen && user.role !== "tenant" && <AccountProfileModal user={user} onClose={() => setAccountProfileOpen(false)} onSubmit={async (payload) => { await onUpdateMyAccount(payload); notify("Perfil actualizado correctamente"); }} onChangePassword={() => { setAccountProfileOpen(false); setPasswordEditorOpen(true); }} onOpenTwoFactor={() => { setAccountProfileOpen(false); setTwoFactorOpen(true); }} />}
      {twoFactorOpen && <TwoFactorModal actions={twoFactor} onClose={() => setTwoFactorOpen(false)} notify={notify} />}
      {passwordEditorOpen && <ChangePasswordModal onClose={() => setPasswordEditorOpen(false)} onSubmit={async (payload) => { await onChangePassword(payload); notify("Contraseña actualizada correctamente"); }} />}
      {toast && (
        <div className="app-toast">
          <span>
            <Check size={15} />
          </span>
          {toast}
        </div>
      )}
    </div>
  );
}
