"use client";

import { FormEvent, useCallback, useEffect, useMemo, useRef, useState } from "react";
import {
  Building2,
  Eye,
  EyeOff,
  KeyRound,
  LoaderCircle,
  ShieldCheck,
} from "lucide-react";
import RentalDashboard from "./RentalDashboard";
import {
  ApiError,
  ApiContract,
  DepositMovementPayload,
  ElectronicInvoicingPayload,
  InvoiceChargePayload,
  ApiAuditLog,
  AccountProfilePayload,
  ApiCalendarEvent,
  ApiDocument,
  ApiExpense,
  ApiSupplier,
  ApiNotification,
  ApiTicket,
  AuthSession,
  DashboardSummary,
  GlobalSettings,
  ApiProperty,
  PortfolioImportActions,
  PropertyPhotoActions,
  ApiTenant,
  PropertyPayload,
  DocumentPayload,
  SettingsPayload,
  ContractPayload,
  CalendarEventPayload,
  ExpensePayload,
  SupplierPayload,
  FinancialReportFilters,
  PaymentPayload,
  CheckoutSession,
  TicketPayload,
  TicketUpdatePayload,
  TenantSelfProfilePayload,
  TenantPayload,
  createProperty,
  activateRenewal,
  createRenewalDraft,
  createPayment,
  createPaymentCheckout,
  createExpense,
  createSupplier,
  createTicket,
  createContract,
  createCalendarEvent,
  createTenant,
  deleteProperty,
  deletePropertyPhoto,
  downloadImportTemplate,
  importPortfolio,
  reorderPropertyPhotos,
  uploadPropertyPhoto,
  deleteDocument,
  deleteContract,
  deleteTenant,
  getDashboard,
  getCalendarEvents,
  getAuditLogs,
  getDocuments,
  getSettings,
  getExpenses,
  getSuppliers,
  getNotifications,
  markAllNotificationsRead,
  markNotificationRead,
  retryNotification,
  sendTestNotification,
  getContracts,
  getTickets,
  generateContractRents,
  getMe,
  getProperties,
  getTenants,
  login,
  downloadDocument,
  downloadContractPdf,
  downloadReceiptPdf,
  downloadFinancialReport,
  refreshSession,
  saveSettings,
  uploadDocument,
  updateProperty,
  updateExpense,
  updateSupplier,
  updateContract,
  updateCalendarEvent,
  updateTenant,
  updateTicket,
  updateMyProfile,
  updateMyAccount,
  changePassword,
  createInvitation,
  getInvitations,
  deleteInvitation,
  ApiInvitation,
  ApiKey,
  createTicketMessage,
  deleteExpense,
  deleteSupplier,
  deleteCalendarEvent,
  reversePayment,
  reportPayment,
  confirmPayment,
  rejectPayment,
  previewTermination,
  terminateContract,
  addRentAdjustment,
  removeRentAdjustment,
  getOwnerStatement,
  downloadOwnerStatement,
  handoverActions,
  recordOwnerPayout,
  voidOwnerPayout,
  type OwnerPayoutPayload,
  type PaymentReportPayload,
  type RentAdjustmentPayload,
  addInvoiceCharge,
  removeInvoiceCharge,
  getDeposit,
  recordDepositMovement,
  voidDepositMovement,
  getApiKeys,
  createApiKey,
  deleteApiKey,
  completeTwoFactor,
  getTwoFactorStatus,
  startTwoFactor,
  confirmTwoFactor,
  regenerateRecoveryCodes,
  disableTwoFactor,
  getProtectedAccounts,
  resetAccountTwoFactor,
  createFiscalActions,
  type TwoFactorActions,
} from "./api";

const STORAGE_KEY = "rentora_session";
const AUTH_FAILURE_EVENT = "rentora:unauthenticated";

export default function RentoraApp() {
  const [session, setSession] = useState<AuthSession | null>(null);
  const [properties, setProperties] = useState<ApiProperty[] | null>(null);
  const [tenants, setTenants] = useState<ApiTenant[] | null>(null);
  const [contracts, setContracts] = useState<ApiContract[] | null>(null);
  const [documents, setDocuments] = useState<ApiDocument[] | null>(null);
  const [tickets, setTickets] = useState<ApiTicket[] | null>(null);
  const [calendarEvents, setCalendarEvents] = useState<ApiCalendarEvent[] | null>(null);
  const [expenses, setExpenses] = useState<ApiExpense[] | null>(null);
  const [suppliers, setSuppliers] = useState<ApiSupplier[] | null>(null);
  const [auditLogs, setAuditLogs] = useState<ApiAuditLog[] | null>(null);
  const [notifications, setNotifications] = useState<ApiNotification[] | null>(null);
  const [invitations, setInvitations] = useState<ApiInvitation[] | null>(null);
  const [apiKeys, setApiKeys] = useState<ApiKey[] | null>(null);
  const [summary, setSummary] = useState<DashboardSummary | null>(null);
  const [dashboardError, setDashboardError] = useState<string | null>(null);
  const [globalSettings, setGlobalSettings] = useState<GlobalSettings>({});
  const [electronicInvoicing, setElectronicInvoicing] = useState(false);
  const [booting, setBooting] = useState(true);
  const authRecoveryInProgress = useRef(false);

  const persist = useCallback((next: AuthSession | null) => {
    setSession(next);
    if (next) sessionStorage.setItem(STORAGE_KEY, JSON.stringify(next));
    else sessionStorage.removeItem(STORAGE_KEY);
  }, []);

  const loadPortfolio = useCallback(async (token: string) => {
    const now = new Date();
    const dateKey = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;
    const from = dateKey(new Date(now.getFullYear(), now.getMonth(), 1));
    const to = dateKey(new Date(now.getFullYear(), now.getMonth() + 1, 0));
    const [properties, tenants, contracts, documents, tickets, expenses, suppliers, dashboard, settings, audits, notifications, calendar, apiKeys] =
      await Promise.allSettled([
        getProperties(token),
        getTenants(token),
        getContracts(token),
        getDocuments(token),
        getTickets(token),
        getExpenses(token),
        getSuppliers(token),
        getDashboard(token),
        getSettings(token),
        getAuditLogs(token),
        getNotifications(token),
        getCalendarEvents(token, { from, to }),
        getApiKeys(token),
      ]);
    setProperties(properties.status === "fulfilled" ? properties.value.data : []);
    setTenants(tenants.status === "fulfilled" ? tenants.value.data : []);
    setContracts(contracts.status === "fulfilled" ? contracts.value.data : []);
    setDocuments(documents.status === "fulfilled" ? documents.value.data : []);
    setTickets(tickets.status === "fulfilled" ? tickets.value.data : []);
    setExpenses(expenses.status === "fulfilled" ? expenses.value.data : []);
    setSuppliers(suppliers.status === "fulfilled" ? suppliers.value.data : []);
    setSummary(dashboard.status === "fulfilled" ? dashboard.value.data : null);
    setDashboardError(dashboard.status === "fulfilled" ? null : "No se pudo actualizar el resumen del dashboard. Inténtalo de nuevo en unos segundos.");
    setGlobalSettings(settings.status === "fulfilled" ? settings.value.data.settings : {});
    setElectronicInvoicing(settings.status === "fulfilled" && Boolean(settings.value.data.settings.e_invoicing?.enabled));
    setAuditLogs(audits.status === "fulfilled" ? audits.value.data : []);
    setNotifications(notifications.status === "fulfilled" ? notifications.value.data : []);
    setCalendarEvents(calendar.status === "fulfilled" ? calendar.value.data : []);
    setApiKeys(apiKeys.status === "fulfilled" ? apiKeys.value.data : []);
  }, []);

  useEffect(() => {
    const recoverSession = async () => {
      if (!session || authRecoveryInProgress.current) return;
      authRecoveryInProgress.current = true;
      try {
        persist(await refreshSession(session.refresh_token));
      } catch {
        persist(null);
      } finally {
        authRecoveryInProgress.current = false;
      }
    };
    window.addEventListener(AUTH_FAILURE_EVENT, recoverSession);
    return () => window.removeEventListener(AUTH_FAILURE_EVENT, recoverSession);
  }, [persist, session]);

  useEffect(() => {
    const restore = async () => {
      const stored = sessionStorage.getItem(STORAGE_KEY);
      if (!stored) return setBooting(false);

      try {
        const parsed = JSON.parse(stored) as AuthSession;
        const me = await getMe(parsed.access_token);
        persist({ ...parsed, user: me.data });
      } catch {
        try {
          const parsed = JSON.parse(stored) as AuthSession;
          persist(await refreshSession(parsed.refresh_token));
        } catch {
          persist(null);
        }
      } finally {
        setBooting(false);
      }
    };
    void restore();
  }, []);

  useEffect(() => {
    if (!session) return;

    void loadPortfolio(session.access_token).catch(() => persist(null));
  }, [session, loadPortfolio, persist]);

  const token = session?.access_token ?? "";
  const twoFactor = useMemo<TwoFactorActions>(() => ({
    load: () => getTwoFactorStatus(token),
    start: (password) => startTwoFactor(token, password),
    confirm: async (code) => {
      // Activarla cierra las demás sesiones; esta continúa con credenciales nuevas.
      const { recovery_codes, ...next } = await confirmTwoFactor(token, code);
      persist(next);
      return recovery_codes;
    },
    regenerate: (password, code) => regenerateRecoveryCodes(token, password, code),
    disable: async (password, code) => {
      await disableTwoFactor(token, password, code);
      if (session) persist({ ...session, user: { ...session.user, two_factor_enabled: false } });
    },
  }), [persist, session, token]);
  const fiscal = useMemo(() => {
    const actions = createFiscalActions(token);
    return {
      ...actions,
      // Se guarda aparte: cambiar globalSettings descartaría lo que se esté editando en Configuración.
      saveElectronicInvoicing: async (payload: ElectronicInvoicingPayload) => {
        const saved = await actions.saveElectronicInvoicing(payload);
        setElectronicInvoicing(saved.enabled);
        return saved;
      },
    };
  }, [token]);
  const handleLoadProtectedAccounts = useCallback(() => getProtectedAccounts(token), [token]);
  const handleResetTwoFactor = useCallback((userId: string, password: string) => resetAccountTwoFactor(token, userId, password), [token]);

  const handleLoadCalendarEvents = useCallback(async (range: { from: string; to: string }) => {
    if (!session) return;
    try {
      const result = await getCalendarEvents(session.access_token, range);
      setCalendarEvents(result.data);
    } catch (caught) {
      if (caught instanceof ApiError && caught.status === 401) return;
      throw caught;
    }
  }, [session]);

  if (booting) {
    return (
      <div className="auth-loading">
        <LoaderCircle className="spin" size={28} />
        <span>Conectando con Rentora…</span>
      </div>
    );
  }

  if (!session) return <LoginScreen onAuthenticated={persist} />;

  const handleCreateProperty = async (payload: PropertyPayload) => {
    await createProperty(session.access_token, payload);
    await loadPortfolio(session.access_token);
  };

  const handleUpdateProperty = async (
    propertyId: string,
    payload: PropertyPayload,
  ) => {
    await updateProperty(session.access_token, propertyId, payload);
    await loadPortfolio(session.access_token);
  };

  const handleDeleteProperty = async (propertyId: string) => {
    await deleteProperty(session.access_token, propertyId);
    await loadPortfolio(session.access_token);
  };

  // Solo cambian las propiedades: no hace falta recargar toda la cartera por cada foto.
  const refreshProperties = async () => setProperties((await getProperties(session.access_token)).data);
  const propertyPhotos: PropertyPhotoActions = {
    refresh: refreshProperties,
    upload: (propertyId, photo) => uploadPropertyPhoto(session.access_token, propertyId, photo),
    reorder: async (propertyId, photoIds) => {
      await reorderPropertyPhotos(session.access_token, propertyId, photoIds);
      await refreshProperties();
    },
    remove: async (propertyId, photoId) => {
      await deletePropertyPhoto(session.access_token, propertyId, photoId);
      await refreshProperties();
    },
  };
  const portfolioImport: PortfolioImportActions = {
    downloadTemplate: () => downloadImportTemplate(session.access_token),
    review: (file) => importPortfolio(session.access_token, file, false),
    confirm: async (file) => {
      const report = await importPortfolio(session.access_token, file, true);
      await loadPortfolio(session.access_token);
      return report;
    },
  };

  const handleCreateTenant = async (payload: TenantPayload) => {
    await createTenant(session.access_token, payload);
    await loadPortfolio(session.access_token);
  };

  const handleUpdateTenant = async (
    tenantId: string,
    payload: TenantPayload,
  ) => {
    await updateTenant(session.access_token, tenantId, payload);
    await loadPortfolio(session.access_token);
  };

  const handleDeleteTenant = async (tenantId: string) => {
    await deleteTenant(session.access_token, tenantId);
    await loadPortfolio(session.access_token);
  };

  const handleCreateContract = async (payload: ContractPayload) => {
    await createContract(session.access_token, payload);
    await loadPortfolio(session.access_token);
  };

  const handleUpdateContract = async (
    contractId: string,
    payload: ContractPayload,
  ) => {
    await updateContract(session.access_token, contractId, payload);
    await loadPortfolio(session.access_token);
  };

  const handleDeleteContract = async (contractId: string) => {
    await deleteContract(session.access_token, contractId);
    await loadPortfolio(session.access_token);
  };

  const handleCreateRenewalDraft = async (contractId: string) => {
    await createRenewalDraft(session.access_token, contractId);
    await loadPortfolio(session.access_token);
  };

  const handleActivateRenewal = async (contractId: string) => {
    await activateRenewal(session.access_token, contractId);
    await loadPortfolio(session.access_token);
  };

  const handleUploadDocument = async (payload: DocumentPayload) => {
    await uploadDocument(session.access_token, payload);
    await loadPortfolio(session.access_token);
  };

  const handleDeleteDocument = async (documentId: string) => {
    await deleteDocument(session.access_token, documentId);
    await loadPortfolio(session.access_token);
  };

  const handleDownloadDocument = async (document: ApiDocument) => {
    await downloadDocument(session.access_token, document.id, document.name);
  };

  const handleGenerateContractRents = async (contractId: string) => {
    const result = await generateContractRents(session.access_token, contractId);
    await loadPortfolio(session.access_token);
    return result.message;
  };

  const handleDownloadContract = async (contract: ApiContract) => {
    await downloadContractPdf(session.access_token, contract.id, contract.code);
  };

  const handleDownloadReceipt = async (invoiceId: string, code: string) => {
    await downloadReceiptPdf(session.access_token, invoiceId, code);
  };

  const handleCreatePayment = async (payload: PaymentPayload) => {
    await createPayment(session.access_token, payload);
    await loadPortfolio(session.access_token);
  };

  const handleReversePayment = async (paymentId: string, reason: string) => {
    await reversePayment(session.access_token, paymentId, reason);
    await loadPortfolio(session.access_token);
  };

  const handleReportPayment = async (payload: PaymentReportPayload) => {
    await reportPayment(session.access_token, payload);
    await loadPortfolio(session.access_token);
  };

  const handleConfirmPayment = async (paymentId: string) => {
    await confirmPayment(session.access_token, paymentId);
    await loadPortfolio(session.access_token);
  };

  const handleRejectPayment = async (paymentId: string, reason: string) => {
    await rejectPayment(session.access_token, paymentId, reason);
    await loadPortfolio(session.access_token);
  };

  const handlePreviewTermination = async (contractId: string, lastDay: string) => (await previewTermination(session.access_token, contractId, lastDay)).data;

  const handleTerminateContract = async (contractId: string, lastDay: string, reason: string) => {
    await terminateContract(session.access_token, contractId, lastDay, reason);
    await loadPortfolio(session.access_token);
  };

  const handleAddRentAdjustment = async (contractId: string, payload: RentAdjustmentPayload) => {
    await addRentAdjustment(session.access_token, contractId, payload);
    await loadPortfolio(session.access_token);
  };

  const handleRemoveRentAdjustment = async (contractId: string, adjustmentId: string) => {
    await removeRentAdjustment(session.access_token, contractId, adjustmentId);
    await loadPortfolio(session.access_token);
  };

  const handleLoadOwnerStatement = async (month: string, ownerId?: string) => (await getOwnerStatement(session.access_token, month, ownerId)).data;
  const handleDownloadOwnerStatement = (month: string, ownerId?: string) => downloadOwnerStatement(session.access_token, month, ownerId);

  const handleRecordOwnerPayout = async (payload: OwnerPayoutPayload) => (await recordOwnerPayout(session.access_token, payload)).data;
  const handleVoidOwnerPayout = async (payoutId: string) => (await voidOwnerPayout(session.access_token, payoutId)).data;

  const handleAddInvoiceCharge = async (invoiceId: string, payload: InvoiceChargePayload) => {
    await addInvoiceCharge(session.access_token, invoiceId, payload);
    await loadPortfolio(session.access_token);
  };

  const handleFiscalChange = () => loadPortfolio(session.access_token);

  const handleRemoveInvoiceCharge = async (invoiceId: string, lineId: string) => {
    await removeInvoiceCharge(session.access_token, invoiceId, lineId);
    await loadPortfolio(session.access_token);
  };

  const handleLoadDeposit = async (contractId: string) => (await getDeposit(session.access_token, contractId)).data;
  const handleRecordDeposit = async (contractId: string, payload: DepositMovementPayload) => (await recordDepositMovement(session.access_token, contractId, payload)).data;
  const handleVoidDeposit = async (contractId: string, movementId: string) => (await voidDepositMovement(session.access_token, contractId, movementId)).data;

  const handleCreatePaymentCheckout = async (invoiceId: string, gateway: "stripe" | "mercado_pago"): Promise<CheckoutSession> => {
    return (await createPaymentCheckout(session.access_token, { invoice_id: invoiceId, gateway })).data;
  };

  const handleSaveSettings = async (payload: SettingsPayload) => {
    const result = await saveSettings(session.access_token, payload);
    persist({
      ...session,
      user: { ...session.user, organization: result.data.organization },
    });
    setGlobalSettings(result.data.settings);
    try {
      const audits = await getAuditLogs(session.access_token);
      setAuditLogs(audits.data);
    } catch {
      // La configuración ya se guardó; una actualización secundaria no debe reportarla como fallida.
    }
  };

  const handleCreateExpense = async (payload: ExpensePayload) => {
    await createExpense(session.access_token, payload);
    await loadPortfolio(session.access_token);
  };

  const handleUpdateExpense = async (
    expenseId: string,
    payload: ExpensePayload,
  ) => {
    await updateExpense(session.access_token, expenseId, payload);
    await loadPortfolio(session.access_token);
  };

  const handleDeleteExpense = async (expenseId: string) => {
    await deleteExpense(session.access_token, expenseId);
    await loadPortfolio(session.access_token);
  };

  const handleCreateSupplier = async (payload: SupplierPayload) => {
    await createSupplier(session.access_token, payload);
    await loadPortfolio(session.access_token);
  };

  const handleUpdateSupplier = async (supplierId: string, payload: SupplierPayload) => {
    await updateSupplier(session.access_token, supplierId, payload);
    await loadPortfolio(session.access_token);
  };

  const handleDeleteSupplier = async (supplierId: string) => {
    await deleteSupplier(session.access_token, supplierId);
    await loadPortfolio(session.access_token);
  };

  const handleCreateTicket = async (payload: TicketPayload) => {
    await createTicket(session.access_token, payload);
    await loadPortfolio(session.access_token);
  };

  const handleUpdateTicket = async (
    ticketId: string,
    payload: TicketUpdatePayload,
  ) => {
    await updateTicket(session.access_token, ticketId, payload);
    await loadPortfolio(session.access_token);
  };

  const handleUploadTicketEvidence = async (ticketId: string, file: File) => {
    await uploadDocument(session.access_token, { file, type: "maintenance", ticket_id: ticketId });
    await loadPortfolio(session.access_token);
  };

  const handleDownloadTicketEvidence = async (documentId: string, name: string) => {
    await downloadDocument(session.access_token, documentId, name);
  };

  const handleCreateTicketMessage = async (
    ticketId: string,
    body: string,
    internal: boolean,
  ) => {
    await createTicketMessage(session.access_token, ticketId, { body, internal });
    await loadPortfolio(session.access_token);
  };

  const handleCreateCalendarEvent = async (payload: CalendarEventPayload) => {
    const result = await createCalendarEvent(session.access_token, payload);
    setCalendarEvents((current) => [...(current ?? []), result.data].sort((a, b) => a.starts_at.localeCompare(b.starts_at)));
  };

  const handleUpdateCalendarEvent = async (eventId: string, payload: CalendarEventPayload) => {
    const result = await updateCalendarEvent(session.access_token, eventId, payload);
    setCalendarEvents((current) => current?.map((event) => event.id === eventId ? result.data : event) ?? current);
  };

  const handleDeleteCalendarEvent = async (eventId: string) => {
    await deleteCalendarEvent(session.access_token, eventId);
    setCalendarEvents((current) => current?.filter((event) => event.id !== eventId) ?? current);
  };

  const handleUpdateMyProfile = async (payload: TenantSelfProfilePayload) => {
    const result = await updateMyProfile(session.access_token, payload);
    persist({ ...session, user: result.data });
  };

  const handleUpdateMyAccount = async (payload: AccountProfilePayload) => {
    const result = await updateMyAccount(session.access_token, payload);
    persist({ ...session, user: result.data });
  };

  const handleChangePassword = async (payload: { current_password: string; password: string; password_confirmation: string }) => {
    // La API cierra las demás sesiones y devuelve credenciales nuevas para esta.
    const { access_token, refresh_token, token_type, expires_in, user } = await changePassword(session.access_token, payload);
    persist({ access_token, refresh_token, token_type, expires_in, user });
  };
  const handleCreateInvitation = async (payload: { name: string; email: string; role: "owner" | "tenant" }) => createInvitation(session.access_token, payload);
  const handleLoadInvitations = async () => {
    try {
      const result = await getInvitations(session.access_token);
      setInvitations(result.data);
    } catch (caught) {
      if (caught instanceof ApiError && caught.status === 401) return;
      throw caught;
    }
  };
  const handleRevokeInvitation = async (id: string) => { await deleteInvitation(session.access_token, id); await handleLoadInvitations(); };
  const handleCreateApiKey = async (payload: { name: string; scope: "read" | "read_write" }) => {
    const result = await createApiKey(session.access_token, payload);
    const keys = await getApiKeys(session.access_token);
    setApiKeys(keys.data);
    return result;
  };
  const handleRevokeApiKey = async (id: string) => {
    await deleteApiKey(session.access_token, id);
    const keys = await getApiKeys(session.access_token);
    setApiKeys(keys.data);
  };

  const handleMarkNotificationRead = async (notificationId: string) => {
    const result = await markNotificationRead(session.access_token, notificationId);
    setNotifications((current) => current?.map((notification) =>
      notification.id === notificationId ? result.data : notification,
    ) ?? current);
  };

  const handleMarkAllNotificationsRead = async () => {
    await markAllNotificationsRead(session.access_token);
    await loadPortfolio(session.access_token);
  };

  const handleRetryNotification = async (notificationId: string) => {
    const result = await retryNotification(session.access_token, notificationId);
    setNotifications((current) => current?.map((notification) =>
      notification.id === notificationId ? result.data : notification,
    ) ?? current);
  };

  const handleSendTestNotification = async (channel: "email" | "whatsapp") => {
    const result = await sendTestNotification(session.access_token, channel);
    setNotifications((current) => current ? [result.data, ...current.filter((notification) => notification.id !== result.data.id)] : [result.data]);
  };

  const handleExportFinancialReport = async (filters: FinancialReportFilters = {}) => {
    await downloadFinancialReport(session.access_token, filters);
  };

  return (
    <RentalDashboard
      user={session.user}
      properties={properties}
      tenants={tenants}
      contracts={contracts}
      documents={documents}
      tickets={tickets}
      calendarEvents={calendarEvents}
      expenses={expenses}
      suppliers={suppliers}
      auditLogs={auditLogs}
      notifications={notifications}
      summary={summary}
      dashboardError={dashboardError}
      globalSettings={globalSettings}
      onCreateProperty={handleCreateProperty}
      onUpdateProperty={handleUpdateProperty}
      onDeleteProperty={handleDeleteProperty}
      propertyPhotos={propertyPhotos}
      portfolioImport={portfolioImport}
      fiscal={fiscal}
      electronicInvoicing={electronicInvoicing}
      onFiscalChange={handleFiscalChange}
      onCreateTenant={handleCreateTenant}
      onUpdateTenant={handleUpdateTenant}
      onDeleteTenant={handleDeleteTenant}
      onCreateContract={handleCreateContract}
      onUpdateContract={handleUpdateContract}
      onDeleteContract={handleDeleteContract}
      onCreateRenewalDraft={handleCreateRenewalDraft}
      onActivateRenewal={handleActivateRenewal}
      onGenerateContractRents={handleGenerateContractRents}
      onDownloadContract={handleDownloadContract}
      onDownloadReceipt={handleDownloadReceipt}
      onUploadDocument={handleUploadDocument}
      onDeleteDocument={handleDeleteDocument}
      onDownloadDocument={handleDownloadDocument}
      onCreatePayment={handleCreatePayment}
      onReversePayment={handleReversePayment}
      onReportPayment={handleReportPayment}
      onConfirmPayment={handleConfirmPayment}
      onRejectPayment={handleRejectPayment}
      onPreviewTermination={handlePreviewTermination}
      onTerminateContract={handleTerminateContract}
      onAddRentAdjustment={handleAddRentAdjustment}
      onRemoveRentAdjustment={handleRemoveRentAdjustment}
      onLoadOwnerStatement={handleLoadOwnerStatement}
      onDownloadOwnerStatement={handleDownloadOwnerStatement}
      onRecordOwnerPayout={handleRecordOwnerPayout}
      onVoidOwnerPayout={handleVoidOwnerPayout}
      handovers={handoverActions(session.access_token)}
      onAddInvoiceCharge={handleAddInvoiceCharge}
      onRemoveInvoiceCharge={handleRemoveInvoiceCharge}
      onLoadDeposit={handleLoadDeposit}
      onRecordDeposit={handleRecordDeposit}
      onVoidDeposit={handleVoidDeposit}
      onCreatePaymentCheckout={handleCreatePaymentCheckout}
      onSaveSettings={handleSaveSettings}
      onCreateExpense={handleCreateExpense}
      onUpdateExpense={handleUpdateExpense}
      onDeleteExpense={handleDeleteExpense}
      onCreateSupplier={handleCreateSupplier}
      onUpdateSupplier={handleUpdateSupplier}
      onDeleteSupplier={handleDeleteSupplier}
      onCreateTicket={handleCreateTicket}
      onUpdateTicket={handleUpdateTicket}
      onUploadTicketEvidence={handleUploadTicketEvidence}
      onDownloadTicketEvidence={handleDownloadTicketEvidence}
      onMarkNotificationRead={handleMarkNotificationRead}
      onMarkAllNotificationsRead={handleMarkAllNotificationsRead}
      onRetryNotification={handleRetryNotification}
      onSendTestNotification={handleSendTestNotification}
      onExportFinancialReport={handleExportFinancialReport}
      onCreateTicketMessage={handleCreateTicketMessage}
      onCreateCalendarEvent={handleCreateCalendarEvent}
      onUpdateCalendarEvent={handleUpdateCalendarEvent}
      onDeleteCalendarEvent={handleDeleteCalendarEvent}
      onLoadCalendarEvents={handleLoadCalendarEvents}
      onUpdateMyProfile={handleUpdateMyProfile}
      onUpdateMyAccount={handleUpdateMyAccount}
      onChangePassword={handleChangePassword}
      twoFactor={twoFactor}
      onLoadProtectedAccounts={handleLoadProtectedAccounts}
      onResetTwoFactor={handleResetTwoFactor}
      onCreateInvitation={handleCreateInvitation}
      invitations={invitations}
      onLoadInvitations={handleLoadInvitations}
      onRevokeInvitation={handleRevokeInvitation}
      apiKeys={apiKeys}
      onCreateApiKey={handleCreateApiKey}
      onRevokeApiKey={handleRevokeApiKey}
      onLogout={() => persist(null)}
    />
  );
}

function LoginScreen({
  onAuthenticated,
}: {
  onAuthenticated: (session: AuthSession) => void;
}) {
  const [email, setEmail] = useState("admin@rentora.local");
  const [password, setPassword] = useState("");
  const [showPassword, setShowPassword] = useState(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");
  const [challenge, setChallenge] = useState<string | null>(null);
  const [code, setCode] = useState("");
  const [useRecovery, setUseRecovery] = useState(false);

  const restart = () => {
    setChallenge(null);
    setCode("");
    setPassword("");
    setUseRecovery(false);
  };

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    setLoading(true);
    setError("");
    try {
      if (challenge) {
        const { access_token, refresh_token, token_type, expires_in, user } = await completeTwoFactor(challenge, code);
        onAuthenticated({ access_token, refresh_token, token_type, expires_in, user });
        return;
      }
      const result = await login(email, password);
      if ("two_factor_required" in result) setChallenge(result.challenge_token);
      else onAuthenticated(result);
    } catch (caught) {
      setCode("");
      if (challenge && caught instanceof ApiError && caught.status === 401) restart();
      if (caught instanceof ApiError) {
        const validation = caught.body.errors
          ? Object.values(caught.body.errors).flat()[0]
          : null;
        setError(validation ?? caught.message);
      } else {
        setError(
          "No se pudo conectar con la API. Comprueba que Laravel esté ejecutándose en el puerto 8000.",
        );
      }
    } finally {
      setLoading(false);
    }
  };

  return (
    <main className="auth-shell">
      <section className="auth-aside">
        <div className="auth-brand">
          <span>R</span>
          <div>
            <strong>Rentora</strong>
            <small>GESTIÓN PATRIMONIAL</small>
          </div>
        </div>
        <div className="auth-copy">
          <span>ADMINISTRACIÓN INMOBILIARIA</span>
          <h1>Tu cartera, tus rentas y tus inquilinos en un solo lugar.</h1>
          <p>
            Control financiero, contratos, incidencias y documentación con
            seguridad por roles.
          </p>
        </div>
        <div className="auth-security">
          <ShieldCheck size={20} />
          <div>
            <strong>Acceso protegido</strong>
            <small>Sesiones JWT y aislamiento por organización</small>
          </div>
        </div>
      </section>
      <section className="auth-panel">
        {challenge ? <form className="auth-card" onSubmit={submit}>
          <div className="auth-card-icon"><ShieldCheck size={24} /></div>
          <span>VERIFICACIÓN EN DOS PASOS</span>
          <h2>{useRecovery ? "Usa un código de recuperación" : "Escribe el código de tu móvil"}</h2>
          <p>{useRecovery ? "Cada código guardado sirve una sola vez." : "Abre tu aplicación de autenticación y copia el código de 6 dígitos de Rentora."}</p>
          {error && <div className="auth-error" role="alert">{error}</div>}
          <label className="form-label" htmlFor="two-factor-login-code">{useRecovery ? "Código de recuperación" : "Código de 6 dígitos"}</label>
          <input
            key={useRecovery ? "recovery" : "totp"}
            id="two-factor-login-code"
            className="form-control auth-code"
            value={code}
            onChange={(event) => setCode(event.target.value)}
            inputMode={useRecovery ? "text" : "numeric"}
            maxLength={useRecovery ? 20 : 7}
            autoComplete="one-time-code"
            autoFocus
            required
          />
          <button className="auth-submit" disabled={loading}>{loading ? <><LoaderCircle className="spin" size={18} /> Verificando…</> : "Verificar y entrar"}</button>
          <button type="button" className="link-button" onClick={() => { setUseRecovery(!useRecovery); setCode(""); setError(""); }}>{useRecovery ? "Usar el código del móvil" : "No tengo el móvil"}</button>
          <button type="button" className="link-button" onClick={() => { restart(); setError(""); }}>Volver</button>
          {useRecovery && <small className="auth-help">Si tampoco tienes los códigos, pide a un administrador que quite la verificación de tu cuenta.</small>}
        </form> : <form className="auth-card" onSubmit={submit}>
          <div className="auth-card-icon">
            <Building2 size={24} />
          </div>
          <span>BIENVENIDO DE NUEVO</span>
          <h2>Inicia sesión en Rentora</h2>
          <p>
            Introduce las credenciales del administrador que acabas de
            configurar.
          </p>
          {error && (
            <div className="auth-error" role="alert">
              {error}
            </div>
          )}
          <label className="form-label" htmlFor="email">
            Correo electrónico
          </label>
          <input
            id="email"
            className="form-control"
            type="email"
            value={email}
            onChange={(event) => setEmail(event.target.value)}
            autoComplete="username"
            required
          />
          <label className="form-label" htmlFor="password">
            Contraseña
          </label>
          <div className="password-field">
            <KeyRound size={17} />
            <input
              id="password"
              type={showPassword ? "text" : "password"}
              value={password}
              onChange={(event) => setPassword(event.target.value)}
              autoComplete="current-password"
              required
            />
            <button
              type="button"
              onClick={() => setShowPassword(!showPassword)}
              aria-label={
                showPassword ? "Ocultar contraseña" : "Mostrar contraseña"
              }
            >
              {showPassword ? <EyeOff size={17} /> : <Eye size={17} />}
            </button>
          </div>
          <button className="auth-submit" disabled={loading}>
            {loading ? (
              <>
                <LoaderCircle className="spin" size={18} /> Verificando…
              </>
            ) : (
              "Entrar al panel"
            )}
          </button>
          <a className="link-button" href="/forgot-password">Olvidé mi contraseña</a>
          <small className="auth-help">API local: Laravel + PostgreSQL</small>
        </form>}
      </section>
    </main>
  );
}
