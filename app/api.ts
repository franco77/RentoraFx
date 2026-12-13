export const API_BASE_URL =
  process.env.NEXT_PUBLIC_API_URL ?? "http://127.0.0.1:8000/api/v1";

export type Organization = {
  id: string;
  name: string;
  legal_name?: string | null;
  tax_id?: string | null;
  currency: string;
  country: string;
  timezone?: string;
  phone?: string | null;
  address?: string | null;
};

export type SettingsPayload = {
  organization: {
    name: string;
    legal_name?: string | null;
    tax_id?: string | null;
    country: string;
    currency: string;
    timezone: string;
    phone?: string;
    address?: string;
  };
  settings?: {
    tax?: { name?: string | null; id_label?: string | null; receipt_format?: string };
    e_invoicing?: { enabled: boolean };
    invoicing?: {
      series?: string | null;
      digits?: number;
      yearly?: boolean;
      issuer?: "organization" | "owner";
      title?: string | null;
      legal_text?: string | null;
      next_number?: number;
    };
    appearance?: {
      accent: string;
      logo_data_url?: string | null;
      theme?: "light" | "dark" | "system";
    };
    documents?: { contract_format: "professional" | "compact"; footer_text?: string };
    communication?: {
      email?: {
        host?: string | null;
        port?: number;
        encryption?: "tls" | "ssl" | "none";
        username?: string | null;
        password?: string;
        from_address?: string | null;
        from_name?: string | null;
        password_configured?: boolean;
      };
      whatsapp?: {
        phone_number_id?: string | null;
        access_token?: string;
        api_version?: string;
        access_token_configured?: boolean;
        use_templates?: boolean;
        due_template_name?: string | null;
        overdue_template_name?: string | null;
        template_language?: string;
        template_parameters?: Array<"inquilino" | "propiedad" | "importe" | "fecha_vencimiento" | "dias_atraso">;
      };
    };
    payments?: {
      methods: Array<"bank_transfer" | "card" | "direct_debit" | "cash">;
      automatic_payments: boolean;
      due_reminders: boolean;
      gateways?: {
        stripe?: {
          enabled: boolean;
          publishable_key?: string;
          secret_key?: string;
          webhook_secret?: string;
          secret_key_configured?: boolean;
          webhook_secret_configured?: boolean;
        };
        mercado_pago?: {
          enabled: boolean;
          public_key?: string;
          access_token?: string;
          webhook_secret?: string;
          access_token_configured?: boolean;
          webhook_secret_configured?: boolean;
        };
      };
    };
    notifications?: {
      email_enabled: boolean;
      whatsapp_enabled: boolean;
      channel_status?: {
        email: { ready: boolean; message: string };
        whatsapp: { ready: boolean; message: string };
      };
      monthly_limit: number;
      rent_overdue_reminder_days: number;
      overdue_notice_days: number;
      lease_expiry_enabled: boolean;
      lease_expiry_notice_days: number;
    };
    automation?: {
      rent_processing: AutomationRunStatus | null;
      notification_dispatch: AutomationRunStatus | null;
      electronic_invoicing: AutomationRunStatus | null;
    };
    templates?: {
      rent_reminder_subject: string;
      rent_reminder_email: string;
      rent_reminder_whatsapp: string;
      rent_overdue_subject: string;
      rent_overdue_email: string;
      rent_overdue_whatsapp: string;
      lease_expiry_subject: string;
      lease_expiry_email: string;
      lease_expiry_whatsapp: string;
    };
  };
};

export type TaxComponent = { name: string; rate: number; kind: "added" | "withheld" };
export type ExemptionCode = "E" | "Z" | "O" | "AE";
export type TaxProfilePayload = { name: string; components: TaxComponent[]; legal_note: string | null; exemption_code?: ExemptionCode | null; is_default: boolean; is_active: boolean };
export type TaxProfile = TaxProfilePayload & { id: string };
export type ContractClause = { title: string; body: string };
export type ContractTemplatePayload = { name: string; title: string; clauses: ContractClause[]; is_default: boolean };
export type ContractTemplate = ContractTemplatePayload & { id: string };
export type ContractTemplateMeta = { variables: Record<string, string>; starter: { title: string; clauses: ContractClause[] } };
export type LandlordPayload = { legal_name: string | null; tax_id: string | null; billing_address: string | null; billing_country: string | null; electronic_address: string | null; invoice_series: string | null };
export type Landlord = LandlordPayload & { id: string; name: string; email: string };
export type TaxReportFilters = { from: string; to: string; owner_id?: string };
export type TaxReport = {
  from: string;
  to: string;
  taxes: { currency: string; kind: TaxComponent["kind"] | "none"; name: string; rate: number; base_minor: number; amount_minor: number }[];
  totals: { currency: string; documents: number; base_minor: number; added_minor: number; withheld_minor: number; deductible_minor: number }[];
};
export type ElectronicInvoicingPayload = {
  enabled: boolean;
  format: "en16931" | "peppol" | "ubl";
  delivery: "manual" | "api";
  endpoint: string | null;
  token?: string;
  auto_issue: boolean;
  credit_series: string;
  exemption_reason: string | null;
  require_customer_id: boolean;
  electronic_address: string | null;
};
export type ElectronicInvoicingSettings = Omit<ElectronicInvoicingPayload, "token"> & { enabled_on: string | null; token_configured: boolean; secret_configured: boolean; connected: boolean; callback_url: string };
export type ElectronicDocument = {
  id: string;
  invoice_id: string;
  type: "invoice" | "credit_note";
  code: string;
  issued_at: string;
  reason: string | null;
  currency: string;
  total_minor: number;
  status: "issued" | "queued" | "sent" | "accepted" | "rejected" | "failed";
  official_id: string | null;
  verification_url: string | null;
  message: string | null;
  invoice?: { id: string; code: string; lease?: { id: string; code: string; tenant?: { id: string; name: string } | null } | null } | null;
};
export type ElectronicDocumentPage = { data: ElectronicDocument[]; current_page: number; last_page: number; total: number; can_issue: boolean; pending_invoices: number };
export type CreditableLine = { line_id: string; description: string; base_minor: number; total_minor: number };
export type CreditNotePayload = { mode: "full" | "partial" | "replace"; reason: string; lines?: { line_id: string; base_minor: number }[] };
export type ElectronicResultPayload = { status: "accepted" | "rejected"; official_id: string | null; verification_url: string | null; message: string | null };
export type FiscalActions = {
  electronicInvoicing: () => Promise<ElectronicInvoicingSettings>;
  saveElectronicInvoicing: (payload: ElectronicInvoicingPayload) => Promise<ElectronicInvoicingSettings>;
  rotateElectronicInvoicingSecret: () => Promise<string>;
  electronicDocuments: (page: number, status: string) => Promise<ElectronicDocumentPage>;
  issueElectronicDocument: (invoiceId: string) => Promise<void>;
  issuePendingDocuments: () => Promise<{ issued: number; blocked: { invoice_id: string; code: string; reason: string }[] }>;
  creditableLines: (documentId: string) => Promise<CreditableLine[]>;
  creditElectronicDocument: (documentId: string, payload: CreditNotePayload) => Promise<void>;
  retryElectronicDocument: (documentId: string) => Promise<void>;
  recordElectronicResult: (documentId: string, payload: ElectronicResultPayload) => Promise<void>;
  downloadElectronicDocument: (document: ElectronicDocument, file: "xml" | "pdf") => Promise<void>;
  taxProfiles: () => Promise<TaxProfile[]>;
  saveTaxProfile: (id: string | null, payload: TaxProfilePayload) => Promise<void>;
  deleteTaxProfile: (id: string) => Promise<void>;
  contractTemplates: () => Promise<{ data: ContractTemplate[]; meta: ContractTemplateMeta }>;
  saveContractTemplate: (id: string | null, payload: ContractTemplatePayload) => Promise<void>;
  deleteContractTemplate: (id: string) => Promise<void>;
  landlords: () => Promise<Landlord[]>;
  saveLandlord: (id: string, payload: LandlordPayload) => Promise<Landlord>;
  taxReport: (filters: TaxReportFilters) => Promise<TaxReport>;
  downloadTaxBook: (filters: TaxReportFilters) => Promise<void>;
};

export type AutomationRunStatus = {
  status: "completed" | "failed";
  started_at: string;
  finished_at?: string | null;
};

export type GlobalSettings = NonNullable<SettingsPayload["settings"]>;
export type OnlinePaymentGateway = "stripe" | "mercado_pago";
export type CheckoutSession = {
  id: string;
  gateway: OnlinePaymentGateway;
  checkout_url: string;
  expires_at?: string | null;
};
export type ApiKey = {
  id: string;
  name: string;
  prefix: string;
  scope: "read" | "read_write";
  last_used_at?: string | null;
  expires_at?: string | null;
  revoked_at?: string | null;
  created_at: string;
  creator?: { id: string; name: string; email: string } | null;
};
export type SettingsResponse = {
  organization: Organization;
  settings: GlobalSettings;
};

export type ApiAuditLog = {
  id: string;
  action: string;
  entity_type: string;
  entity_id?: string | null;
  actor?: {
    id: string;
    name: string;
    email: string;
    role: "admin" | "owner" | "tenant";
  } | null;
  ip_address?: string | null;
  changed_fields: string[];
  created_at: string;
};

export type ApiNotification = {
  id: string;
  channel: "email" | "whatsapp";
  status: "queued" | "sent" | "failed";
  payload: {
    event?: string;
    reminder_stage?: "due" | "overdue";
    subject?: string;
    body?: string;
    due_at?: string;
    days_offset?: number;
    property_code?: string;
    amount_minor?: number;
    currency?: string;
  } | null;
  scheduled_at?: string | null;
  sent_at?: string | null;
  failed_at?: string | null;
  provider_reference?: string | null;
  read_at?: string | null;
  created_at: string;
  user: { id: string; name: string; email: string; role: AuthUser["role"] };
};

export type CalendarEventType =
  | "inspection"
  | "visit"
  | "maintenance"
  | "reminder"
  | "other"
  | "rent_due"
  | "lease_expiry";

export type ApiCalendarEvent = {
  id: string;
  source: "manual" | "automatic";
  editable: boolean;
  title: string;
  description?: string | null;
  type: CalendarEventType;
  status: "scheduled" | "completed" | "cancelled" | "pending" | "overdue" | "partial" | "active" | "renewal_draft";
  visibility: "managers" | "tenant";
  color?: string | null;
  starts_at: string;
  ends_at?: string | null;
  all_day: boolean;
  property?: { id: string; code: string; name: string } | null;
  tenant?: { id: string; name: string } | null;
};

export type CalendarEventPayload = {
  title: string;
  description?: string;
  type: Exclude<CalendarEventType, "rent_due" | "lease_expiry">;
  status?: "scheduled" | "completed" | "cancelled";
  visibility: "managers" | "tenant";
  color?: string;
  property_id?: string;
  tenant_id?: string;
  starts_at: string;
  ends_at?: string;
  all_day: boolean;
};

export type FinancialReportFilters = {
  from?: string;
  to?: string;
  property_id?: string;
  expense_category?: string;
  supplier_id?: string;
};

export type AuthUser = {
  id: string;
  name: string;
  email: string;
  role: "admin" | "owner" | "tenant";
  phone?: string | null;
  avatar_data_url?: string | null;
  two_factor_enabled?: boolean;
  tenant_profile?: {
    preferred_channel?: "email" | "whatsapp" | "phone" | null;
    emergency_contact?: { name?: string; phone?: string } | null;
  } | null;
  organization: Organization;
};

export type TenantSelfProfilePayload = {
  name: string;
  phone?: string;
  avatar_data_url?: string | null;
  preferred_channel: "email" | "whatsapp" | "phone";
  emergency_contact?: { name?: string; phone?: string } | null;
};

export type AccountProfilePayload = {
  name: string;
  email: string;
  phone?: string;
  avatar_data_url?: string | null;
};

export type AuthSession = {
  access_token: string;
  refresh_token: string;
  token_type: "Bearer";
  expires_in: number;
  user: AuthUser;
};

/** Respuesta del acceso cuando la cuenta pide un segundo paso: todavía no hay sesión. */
export type TwoFactorChallenge = { two_factor_required: true; challenge_token: string; expires_in: number };
export type TwoFactorStatus = { enabled: boolean; confirmed_at: string | null; recovery_codes_left: number };
export type TwoFactorSetup = { secret: string; otpauth_url: string; qr_data_url: string };
export type ProtectedAccount = { id: string; name: string; email: string; role: AuthUser["role"]; confirmed_at: string };
export type TwoFactorActions = {
  load: () => Promise<TwoFactorStatus>;
  start: (password: string) => Promise<TwoFactorSetup>;
  confirm: (code: string) => Promise<string[]>;
  regenerate: (password: string, code: string) => Promise<string[]>;
  disable: (password: string, code: string) => Promise<void>;
};

export type ApiPropertyPhoto = { id: string; url: string; thumbnail_url: string; width: number; height: number };

export type PropertyPhotoActions = {
  refresh: () => Promise<void>;
  upload: (propertyId: string, photo: File) => Promise<void>;
  reorder: (propertyId: string, photoIds: string[]) => Promise<void>;
  remove: (propertyId: string, photoId: string) => Promise<void>;
};

export type ImportReport = {
  committed: boolean;
  can_import: boolean;
  sheets: { key: "properties" | "tenants" | "leases"; label: string; new: number; existing: number; failed: number }[];
  errors: { sheet: string; row: number | null; message: string }[];
  warnings: string[];
};

export type PortfolioImportActions = {
  downloadTemplate: () => Promise<void>;
  review: (file: File) => Promise<ImportReport>;
  confirm: (file: File) => Promise<ImportReport>;
};

export type ApiProperty = {
  id: string;
  code: string;
  name: string;
  type: "house" | "apartment" | "commercial";
  status: "available" | "rented" | "maintenance";
  address_line: string;
  city: string;
  region?: string | null;
  postal_code?: string | null;
  country: string;
  bedrooms?: number | null;
  bathrooms?: string | null;
  area_m2?: string | null;
  market_value_minor?: number | null;
  acquisition_cost_minor?: number | null;
  management_fee_percent?: string | number;
  features?: string[] | null;
  owner?: { id: string; name: string; email: string };
  photos?: ApiPropertyPhoto[];
};

export type PropertyPayload = {
  code: string;
  name: string;
  type: ApiProperty["type"];
  status: ApiProperty["status"];
  address_line: string;
  city: string;
  region?: string | null;
  postal_code?: string | null;
  country: string;
  bedrooms?: number | null;
  bathrooms?: number | null;
  area_m2?: number | null;
  acquisition_cost_minor?: number | null;
  market_value_minor?: number | null;
  management_fee_percent?: number;
  features?: string[];
};

export type ApiTenant = {
  id: string;
  name: string;
  email: string;
  phone?: string | null;
  status: "active" | "inactive";
  created_at: string;
  legal_name?: string | null;
  billing_address?: string | null;
  billing_country?: string | null;
  electronic_address?: string | null;
  profile: {
    document_type?: string | null;
    document_number_masked?: string | null;
    preferred_channel: "email" | "whatsapp" | "phone";
    emergency_contact?: { name?: string; phone?: string } | null;
    notes?: string | null;
  };
  active_lease?: {
    id: string;
    code: string;
    start_date: string;
    end_date: string;
    property?: { id: string; name: string; code: string } | null;
  } | null;
  balance_minor: number;
};

export type TenantPayload = {
  name: string;
  email: string;
  phone?: string | null;
  status: ApiTenant["status"];
  password?: string;
  document_type?: string | null;
  document_number?: string | null;
  legal_name?: string | null;
  billing_address?: string | null;
  billing_country?: string | null;
  electronic_address?: string | null;
  preferred_channel: ApiTenant["profile"]["preferred_channel"];
  emergency_contact?: { name?: string; phone?: string } | null;
  notes?: string | null;
};

export type ApiInvoice = {
  id: string;
  code: string;
  period: string;
  due_at: string;
  electronic_documents?: ElectronicDocument[];
  withheld_minor?: number;
  total_minor: number;
  balance_minor: number;
  currency: string;
  status: "pending" | "overdue" | "paid" | "cancelled";
  payments?: {
    id: string;
    amount_minor: number;
    paid_at: string;
    method: "cash" | "bank_transfer" | "card" | "direct_debit" | "other";
    provider?: string | null;
    provider_reference?: string | null;
    documents?: { id: string; name: string }[];
    status: "succeeded" | "pending" | "failed" | "refunded" | "voided";
    notes?: string | null;
    reversed_at?: string | null;
    reversal_reason?: string | null;
  }[];
  lines?: {
    id: string;
    type: "rent" | "late_fee" | "credit" | InvoiceChargePayload["type"];
    description: string;
    electronic_document_id?: string | null;
    unit_amount_minor: number;
    tax_rate: string | number;
    taxes?: (TaxComponent & { amount_minor: number })[] | null;
    total_minor: number;
  }[];
};

export type InvoiceChargePayload = {
  type: "utilities" | "community" | "repair" | "other";
  description: string;
  amount_minor: number;
  tax_rate?: number;
  tax_profile_id?: string;
};

export type TerminationSettlement = {
  last_day: string;
  status: "active" | "terminated";
  currency: string;
  pending_minor: number;
  credit_minor: number;
  deposit_held_minor: number;
  cancelled_invoices: number;
};

export type RentAdjustmentPayload = {
  effective_from: string;
  percentage?: number;
  new_rent_minor?: number;
  notes?: string;
};

export type PaymentReportPayload = {
  invoice_id: string;
  amount_minor: number;
  paid_at: string;
  reference?: string;
  file?: File;
};

type StatementAmounts = { income_minor: number; fee_minor: number; expenses_minor: number; net_minor: number };

export type OwnerStatement = {
  month: string;
  currency: string;
  owner: { id: string; name: string; email: string };
  /** La comisión es nula cuando el mes reúne cobros con porcentajes distintos. */
  properties: (StatementAmounts & { id: string; code: string; name: string; fee_percent: number | null })[];
  totals: StatementAmounts;
  settlement: { previous_minor: number; paid_minor: number; settled_later_minor: number; pending_minor: number };
  payouts: (Omit<OwnerPayoutPayload, "month" | "owner_id"> & { id: string; voided_at?: string | null })[];
};

export type OwnerPayoutPayload = {
  month: string;
  owner_id: string;
  amount_minor: number;
  paid_at: string;
  method: "cash" | "bank_transfer" | "card" | "direct_debit" | "other";
  reference?: string | null;
  notes?: string | null;
};

export type HandoverType = "check_in" | "check_out";
export type HandoverCondition = "new" | "good" | "fair" | "damaged" | "missing";
export type HandoverPhoto = ApiPropertyPhoto & { handover_item_id: string | null };

export type HandoverPayload = {
  occurred_on: string;
  keys: string | null;
  observations: string | null;
  readings: { name: string; value: string | null }[];
  items: { id?: string; area: string; name: string; quantity: number; condition: HandoverCondition; notes: string | null }[];
};

export type HandoverReport = Omit<HandoverPayload, "items" | "readings"> & {
  id: string;
  lease_id: string;
  type: HandoverType;
  status: "draft" | "final";
  readings: HandoverPayload["readings"] | null;
  items: (HandoverPayload["items"][number] & {
    id: string;
    /** Solo en la salida: cómo estaba en la entrega. */
    initial: { item_id: string; quantity: number; condition: HandoverCondition; notes: string | null } | null;
  })[];
  photos: HandoverPhoto[];
  response: "accepted" | "objected" | null;
  response_comments: string | null;
  responded_at: string | null;
};

/** Las operaciones devuelven todas las actas del contrato, ya actualizadas. */
export type HandoverActions = {
  load: (contractId: string) => Promise<HandoverReport[]>;
  create: (contractId: string, type: HandoverType) => Promise<HandoverReport[]>;
  save: (contractId: string, reportId: string, payload: HandoverPayload) => Promise<HandoverReport[]>;
  remove: (contractId: string, reportId: string) => Promise<HandoverReport[]>;
  finalize: (contractId: string, reportId: string) => Promise<HandoverReport[]>;
  reopen: (contractId: string, reportId: string) => Promise<HandoverReport[]>;
  respond: (contractId: string, reportId: string, accepted: boolean, comments?: string) => Promise<HandoverReport[]>;
  uploadPhoto: (reportId: string, photo: File, itemId?: string) => Promise<void>;
  removePhoto: (contractId: string, reportId: string, photoId: string) => Promise<HandoverReport[]>;
  download: (report: HandoverReport, contractCode: string) => Promise<void>;
};

export type DepositMovementPayload = {
  type: "received" | "deduction" | "returned";
  amount_minor: number;
  occurred_at: string;
  method?: PaymentPayload["method"];
  notes?: string;
};

export type ApiDeposit = {
  lease_id: string;
  currency: string;
  agreed_minor: number;
  received_minor: number;
  pending_minor: number;
  deducted_minor: number;
  returned_minor: number;
  held_minor: number;
  movements: {
    id: string;
    type: DepositMovementPayload["type"] | "transfer_in" | "transfer_out";
    amount_minor: number;
    occurred_at: string;
    method?: string | null;
    notes?: string | null;
    voided_at?: string | null;
  }[];
};

export type PaymentPayload = {
  invoice_id: string;
  amount_minor: number;
  method: "cash" | "bank_transfer" | "card" | "direct_debit" | "other";
  paid_at?: string;
  provider_reference?: string;
  notes?: string;
  idempotency_key?: string;
};

export type ApiExpense = {
  id: string;
  category: string;
  description: string;
  amount_minor: number;
  tax_minor: number;
  currency: string;
  incurred_at: string;
  vendor?: string | null;
  supplier?: { id: string; name: string; phone?: string | null; email?: string | null } | null;
  document_key?: string | null;
  deductible: boolean;
  ticket_id?: string | null;
  property: { id: string; name: string; code: string };
  created_at: string;
  updated_at: string;
};

export type ExpensePayload = {
  property_id: string;
  category: string;
  description: string;
  amount_minor: number;
  tax_minor?: number;
  currency?: string;
  incurred_at: string;
  vendor?: string;
  supplier_id?: string;
  document_key?: string;
  deductible: boolean;
};

export type ApiSupplier = {
  id: string;
  name: string;
  category?: string | null;
  contact_name?: string | null;
  email?: string | null;
  phone?: string | null;
  tax_id?: string | null;
  notes?: string | null;
  active: boolean;
  created_at: string;
  updated_at: string;
};

export type SupplierPayload = {
  name: string;
  category?: string;
  contact_name?: string;
  email?: string;
  phone?: string;
  tax_id?: string;
  notes?: string;
  active: boolean;
};

export type ApiTicketMessage = {
  id: string;
  body: string;
  internal: boolean;
  created_at: string;
  author: { id: string; name: string; role: AuthUser["role"] };
};

export type ApiTicket = {
  id: string;
  code: string;
  type: "maintenance" | "complaint" | "suggestion" | "general";
  subject: string;
  description: string;
  priority: "low" | "medium" | "high" | "urgent";
  status: "open" | "in_progress" | "resolved" | "closed";
  property: { id: string; name: string; code: string };
  tenant: { id: string; name: string; email: string };
  assigned_to?: { id: string; name: string; email: string } | null;
  supplier?: { id: string; name: string; phone?: string | null; email?: string | null } | null;
  provider_name?: string | null;
  provider_phone?: string | null;
  provider_email?: string | null;
  budget_minor?: number | null;
  actual_cost_minor?: number | null;
  resolution_notes?: string | null;
  expense?: {
    id: string;
    amount_minor: number;
    tax_minor: number;
    currency: string;
    incurred_at: string;
    vendor?: string | null;
  } | null;
  documents?: {
    id: string;
    name: string;
    mime_type: string;
    size_bytes: number;
    scan_status: string;
    created_at: string;
  }[];
  first_response_at?: string | null;
  resolved_at?: string | null;
  closed_at?: string | null;
  created_at: string;
  updated_at: string;
  messages: ApiTicketMessage[];
};

export type TicketPayload = {
  property_id: string;
  tenant_id?: string;
  type: ApiTicket["type"];
  subject: string;
  description: string;
  priority?: ApiTicket["priority"];
};

export type TicketUpdatePayload = Pick<TicketPayload, "priority"> & {
  status: ApiTicket["status"];
  type?: ApiTicket["type"];
  supplier_id?: string | null;
  provider_name?: string;
  provider_phone?: string;
  provider_email?: string;
  budget_minor?: number;
  actual_cost_minor?: number;
  resolution_notes?: string;
  create_expense?: boolean;
  expense_tax_minor?: number;
};

export type Guarantor = { name: string; document_number?: string | null; email?: string | null; phone?: string | null; address?: string | null };

export type ApiContract = {
  id: string;
  code: string;
  property: { id: string; name: string; code: string; status?: string };
  tenant: { id: string; name: string; email: string; phone?: string | null };
  start_date: string;
  end_date: string;
  billing_starts_on?: string | null;
  monthly_rent_minor: number;
  deposit_minor: number;
  billing_day: number;
  late_fee_type: "none" | "fixed" | "percentage";
  late_fee_value: string | number;
  tax_rate: string | number;
  tax_profile_id?: string | null;
  contract_template_id?: string | null;
  currency: string;
  terms?: { notice_days?: number; conditions?: string } | null;
  previous_lease_id?: string | null;
  guarantors: Guarantor[];
  original_end_date?: string | null;
  terminated_on?: string | null;
  termination_reason?: string | null;
  rent_adjustments: {
    id: string;
    effective_from: string;
    previous_rent_minor: number;
    new_rent_minor: number;
    percentage?: string | number | null;
    notes?: string | null;
  }[];
  status: "draft" | "active" | "terminated" | "expired";
  invoice_count: number;
  balance_minor: number;
  next_invoice?: ApiInvoice | null;
  invoices: ApiInvoice[];
};

export type ApiDocument = {
  id: string;
  type: "contract" | "identity" | "property" | "receipt" | "maintenance" | "other";
  name: string;
  mime_type: string;
  size_bytes: number;
  scan_status: string;
  property?: { id: string; name: string; code: string } | null;
  lease?: { id: string; code: string; property_id: string; tenant_id: string } | null;
  tenant?: { id: string; name: string; email: string } | null;
  ticket?: { id: string; code: string; property_id: string; tenant_id: string } | null;
  uploaded_by?: { id: string; name: string } | null;
  created_at: string;
};

export type DocumentPayload = {
  file: File;
  type: ApiDocument["type"];
  lease_id?: string;
  property_id?: string;
  tenant_id?: string;
  ticket_id?: string;
};

export type ContractPayload = {
  code: string;
  property_id: string;
  tenant_id: string;
  start_date: string;
  end_date: string;
  billing_starts_on?: string | null;
  monthly_rent_minor: number;
  deposit_minor?: number;
  billing_day: number;
  late_fee_type: "none" | "fixed" | "percentage";
  late_fee_value?: number;
  tax_rate?: number;
  tax_profile_id?: string | null;
  contract_template_id?: string | null;
  currency?: string;
  terms?: { notice_days?: number; conditions?: string };
  guarantors?: Guarantor[];
  status: "draft" | "active" | "terminated";
};

export type DashboardSummary = {
  properties: {
    total: number;
    available: number;
    rented: number;
    maintenance: number;
  };
  finance: {
    income_minor: number;
    expenses_minor: number;
    receivable_minor: number;
    net_minor: number;
    currency: string;
  };
  open_tickets: number;
  cashflow: Array<{
    month: string;
    income_minor: number;
    expenses_minor: number;
  }>;
  alerts: Array<{
    id: string;
    type: "overdue_payment" | "lease_expiry" | "ticket";
    severity: "danger" | "warning" | "info";
    title: string;
    detail: string;
    amount_minor: number | null;
    target: "pagos" | "contratos" | "tickets";
    occurred_at: string;
  }>;
  activity: Array<{
    id: string;
    type: "income" | "expense" | "ticket";
    title: string;
    detail: string;
    amount_minor: number | null;
    occurred_at: string;
    target: "pagos" | "tickets";
  }>;
};

type ApiErrorBody = { message?: string; errors?: Record<string, string[]> };

export class ApiError extends Error {
  constructor(
    public status: number,
    public body: ApiErrorBody,
  ) {
    super(body.message ?? "No se pudo completar la solicitud.");
  }
}

/** Primer error de validación o, si no hay, el mensaje de la respuesta. */
export function apiErrorMessage(caught: unknown, fallback: string) {
  const validation = caught instanceof ApiError && caught.body.errors ? Object.values(caught.body.errors).flat()[0] : null;
  return validation ?? (caught instanceof Error ? caught.message : fallback);
}

const AUTH_FAILURE_EVENT = "rentora:unauthenticated";

async function request<T>(
  path: string,
  options: RequestInit = {},
  token?: string,
): Promise<T> {
  const response = await fetch(`${API_BASE_URL}${path}`, {
    ...options,
    headers: {
      Accept: "application/json",
      // Con un formulario, el navegador pone el tipo y su separador.
      ...(options.body instanceof FormData ? {} : { "Content-Type": "application/json" }),
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
      ...options.headers,
    },
  });

  const body = response.status === 204 ? null : await response.json().catch(() => ({}));
  if (!response.ok) {
    if (response.status === 401 && typeof window !== "undefined") {
      window.dispatchEvent(new CustomEvent(AUTH_FAILURE_EVENT));
    }
    throw new ApiError(response.status, body ?? {});
  }
  return body as T;
}

/** Recorre todas las páginas: las vistas filtran y suman sobre la lista completa. */
async function requestAll<T>(path: string, token: string): Promise<{ data: T[]; total: number }> {
  type Page = { data: T[]; total: number; last_page?: number };
  const first = await request<Page>(path, {}, token);
  const data = [...first.data];
  for (let page = 2; page <= (first.last_page ?? 1); page += 1) {
    data.push(...(await request<Page>(`${path}&page=${page}`, {}, token)).data);
  }
  return { data, total: first.total };
}

export function login(email: string, password: string): Promise<AuthSession | TwoFactorChallenge> {
  return request<AuthSession | TwoFactorChallenge>("/auth/login", {
    method: "POST",
    body: JSON.stringify({ email, password }),
  });
}

export function completeTwoFactor(challengeToken: string, code: string): Promise<AuthSession & { recovery_codes_left: number }> {
  return request("/auth/two-factor/challenge", { method: "POST", body: JSON.stringify({ challenge_token: challengeToken, code }) });
}

export async function getTwoFactorStatus(token: string): Promise<TwoFactorStatus> {
  return (await request<{ data: TwoFactorStatus }>("/auth/me/two-factor", {}, token)).data;
}

export async function startTwoFactor(token: string, password: string): Promise<TwoFactorSetup> {
  return (await request<{ data: TwoFactorSetup }>("/auth/me/two-factor", { method: "POST", body: JSON.stringify({ current_password: password }) }, token)).data;
}

export function confirmTwoFactor(token: string, code: string): Promise<AuthSession & { recovery_codes: string[] }> {
  return request("/auth/me/two-factor/confirm", { method: "POST", body: JSON.stringify({ code }) }, token);
}

export async function regenerateRecoveryCodes(token: string, password: string, code: string): Promise<string[]> {
  return (await request<{ data: { recovery_codes: string[] } }>("/auth/me/two-factor/recovery-codes", { method: "POST", body: JSON.stringify({ current_password: password, code }) }, token)).data.recovery_codes;
}

export async function disableTwoFactor(token: string, password: string, code: string): Promise<void> {
  await request("/auth/me/two-factor/disable", { method: "POST", body: JSON.stringify({ current_password: password, code }) }, token);
}

export async function getProtectedAccounts(token: string): Promise<ProtectedAccount[]> {
  return (await request<{ data: ProtectedAccount[] }>("/users/two-factor", {}, token)).data;
}

export async function resetAccountTwoFactor(token: string, userId: string, password: string): Promise<void> {
  await request(`/users/${userId}/two-factor/reset`, { method: "POST", body: JSON.stringify({ current_password: password }) }, token);
}

export function refreshSession(refreshToken: string): Promise<AuthSession> {
  return request<AuthSession>("/auth/refresh", {
    method: "POST",
    body: JSON.stringify({ refresh_token: refreshToken }),
  });
}

export function getMe(token: string): Promise<{ data: AuthUser }> {
  return request<{ data: AuthUser }>("/auth/me", {}, token);
}

export function updateMyProfile(
  token: string,
  payload: TenantSelfProfilePayload,
): Promise<{ data: AuthUser }> {
  return request<{ data: AuthUser }>(
    "/auth/me/profile",
    { method: "PATCH", body: JSON.stringify(payload) },
    token,
  );
}

export function updateMyAccount(
  token: string,
  payload: AccountProfilePayload,
): Promise<{ data: AuthUser }> {
  return request<{ data: AuthUser }>(
    "/auth/me/account",
    { method: "PATCH", body: JSON.stringify(payload) },
    token,
  );
}

export function changePassword(token: string, payload: { current_password: string; password: string; password_confirmation: string }): Promise<AuthSession & { message: string }> {
  return request<AuthSession & { message: string }>("/auth/me/password", { method: "PATCH", body: JSON.stringify(payload) }, token);
}

export function createInvitation(token: string, payload: { name: string; email: string; role: "owner" | "tenant" }): Promise<{ data: { id: string; expires_at: string; email_delivered: boolean; activation_url?: string | null } }> {
  return request("/invitations", { method: "POST", body: JSON.stringify(payload) }, token);
}

export type ApiInvitation = { id: string; name: string; email: string; role: "owner" | "tenant"; expires_at: string; accepted_at?: string | null };
export function getInvitations(token: string): Promise<{ data: ApiInvitation[] }> { return request("/invitations", {}, token); }
export function deleteInvitation(token: string, invitationId: string): Promise<null> { return request(`/invitations/${invitationId}`, { method: "DELETE" }, token); }

export function acceptInvitation(payload: { token: string; password: string; password_confirmation: string }): Promise<{ data: { id: string; email: string; role: string } }> {
  return request("/invitations/accept", { method: "POST", body: JSON.stringify(payload) });
}

export function forgotPassword(email: string): Promise<{ message: string }> { return request("/auth/forgot-password", { method: "POST", body: JSON.stringify({ email }) }); }
export function resetPassword(payload: { email: string; token: string; password: string; password_confirmation: string }): Promise<{ message: string }> { return request("/auth/reset-password", { method: "POST", body: JSON.stringify(payload) }); }

export function getProperties(
  token: string,
): Promise<{ data: ApiProperty[]; total: number }> {
  return requestAll<ApiProperty>("/properties?per_page=100", token);
}

export function getDashboard(
  token: string,
): Promise<{ data: DashboardSummary }> {
  return request<{ data: DashboardSummary }>("/dashboard", {}, token);
}

export function getCalendarEvents(
  token: string,
  range: { from: string; to: string },
): Promise<{ data: ApiCalendarEvent[] }> {
  const params = new URLSearchParams(range);
  return request<{ data: ApiCalendarEvent[] }>(`/calendar-events?${params}`, {}, token);
}

export function createCalendarEvent(
  token: string,
  payload: CalendarEventPayload,
): Promise<{ data: ApiCalendarEvent }> {
  return request<{ data: ApiCalendarEvent }>(
    "/calendar-events",
    { method: "POST", body: JSON.stringify(payload) },
    token,
  );
}

export function updateCalendarEvent(
  token: string,
  eventId: string,
  payload: Partial<CalendarEventPayload>,
): Promise<{ data: ApiCalendarEvent }> {
  return request<{ data: ApiCalendarEvent }>(
    `/calendar-events/${eventId}`,
    { method: "PATCH", body: JSON.stringify(payload) },
    token,
  );
}

export function deleteCalendarEvent(token: string, eventId: string): Promise<null> {
  return request<null>(`/calendar-events/${eventId}`, { method: "DELETE" }, token);
}

export function saveSettings(
  token: string,
  payload: SettingsPayload,
): Promise<{ data: SettingsResponse }> {
  return request<{ data: SettingsResponse }>(
    "/settings",
    { method: "PUT", body: JSON.stringify(payload) },
    token,
  );
}

export function getSettings(token: string): Promise<{ data: SettingsResponse }> {
  return request<{ data: SettingsResponse }>("/settings", {}, token);
}

export function getAuditLogs(
  token: string,
): Promise<{ data: ApiAuditLog[]; total: number }> {
  return request<{ data: ApiAuditLog[]; total: number }>(
    "/audit-logs?per_page=20",
    {},
    token,
  );
}

export function getNotifications(
  token: string,
): Promise<{ data: ApiNotification[]; total: number }> {
  return request<{ data: ApiNotification[]; total: number }>(
    "/notifications?per_page=20",
    {},
    token,
  );
}

export function markNotificationRead(
  token: string,
  notificationId: string,
): Promise<{ data: ApiNotification }> {
  return request<{ data: ApiNotification }>(
    `/notifications/${notificationId}/read`,
    { method: "PATCH" },
    token,
  );
}

export function markAllNotificationsRead(
  token: string,
): Promise<{ data: { updated: number } }> {
  return request<{ data: { updated: number } }>(
    "/notifications/mark-all-read",
    { method: "POST" },
    token,
  );
}

export function retryNotification(
  token: string,
  notificationId: string,
): Promise<{ data: ApiNotification }> {
  return request<{ data: ApiNotification }>(
    `/notifications/${notificationId}/retry`,
    { method: "POST" },
    token,
  );
}

export function sendTestNotification(
  token: string,
  channel: "email" | "whatsapp",
): Promise<{ data: ApiNotification }> {
  return request<{ data: ApiNotification }>(
    "/notifications/test",
    { method: "POST", body: JSON.stringify({ channel }) },
    token,
  );
}

export async function downloadFinancialReport(
  token: string,
  filters: FinancialReportFilters = {},
): Promise<void> {
  const parameters = new URLSearchParams();
  if (filters.from) parameters.set("from", filters.from);
  if (filters.to) parameters.set("to", filters.to);
  if (filters.property_id) parameters.set("property_id", filters.property_id);
  if (filters.expense_category) parameters.set("expense_category", filters.expense_category);
  if (filters.supplier_id) parameters.set("supplier_id", filters.supplier_id);
  const query = parameters.size > 0 ? `?${parameters.toString()}` : "";
  const response = await fetch(`${API_BASE_URL}/reports/financial.csv${query}`, {
    headers: { Accept: "text/csv", Authorization: `Bearer ${token}` },
  });
  if (!response.ok) {
    const body = await response.json().catch(() => ({}));
    throw new ApiError(response.status, body);
  }

  const url = URL.createObjectURL(await response.blob());
  const link = window.document.createElement("a");
  link.href = url;
  link.download = `reporte-financiero-${new Date().toISOString().slice(0, 10)}.csv`;
  link.click();
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export function getTenants(
  token: string,
): Promise<{ data: ApiTenant[]; total: number }> {
  return requestAll<ApiTenant>("/tenants?per_page=100", token);
}

export function getContracts(
  token: string,
): Promise<{ data: ApiContract[]; total: number }> {
  return requestAll<ApiContract>("/contracts?per_page=100", token);
}

export function getDocuments(
  token: string,
): Promise<{ data: ApiDocument[]; total: number }> {
  return request<{ data: ApiDocument[]; total: number }>(
    "/documents",
    {},
    token,
  );
}

export async function uploadDocument(
  token: string,
  payload: DocumentPayload,
): Promise<{ data: ApiDocument }> {
  const form = new FormData();
  form.append("file", payload.file);
  form.append("type", payload.type);
  if (payload.lease_id) form.append("lease_id", payload.lease_id);
  if (payload.property_id) form.append("property_id", payload.property_id);
  if (payload.tenant_id) form.append("tenant_id", payload.tenant_id);
  if (payload.ticket_id) form.append("ticket_id", payload.ticket_id);

  const response = await fetch(`${API_BASE_URL}/documents`, {
    method: "POST",
    headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
    body: form,
  });
  const body = await response.json();
  if (!response.ok) throw new ApiError(response.status, body ?? {});
  return body as { data: ApiDocument };
}

export function deleteDocument(token: string, documentId: string): Promise<null> {
  return request<null>(`/documents/${documentId}`, { method: "DELETE" }, token);
}

export async function downloadDocument(
  token: string,
  documentId: string,
  filename: string,
): Promise<void> {
  const response = await fetch(`${API_BASE_URL}/documents/${documentId}/download`, {
    headers: { Accept: "application/octet-stream", Authorization: `Bearer ${token}` },
  });
  if (!response.ok) {
    const body = await response.json().catch(() => ({}));
    throw new ApiError(response.status, body);
  }

  const url = URL.createObjectURL(await response.blob());
  const link = window.document.createElement("a");
  link.href = url;
  link.download = filename;
  link.click();
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export async function uploadPropertyPhoto(token: string, propertyId: string, photo: File): Promise<void> {
  const form = new FormData();
  form.append("photo", photo);
  await request(`/properties/${propertyId}/photos`, { method: "POST", body: form }, token);
}

export async function reorderPropertyPhotos(token: string, propertyId: string, photoIds: string[]): Promise<void> {
  await request(`/properties/${propertyId}/photos/order`, { method: "PUT", body: JSON.stringify({ photo_ids: photoIds }) }, token);
}

export async function deletePropertyPhoto(token: string, propertyId: string, photoId: string): Promise<void> {
  await request(`/properties/${propertyId}/photos/${photoId}`, { method: "DELETE" }, token);
}

/** Sin confirmar solo revisa el archivo; no guarda nada. */
export async function importPortfolio(token: string, file: File, confirm: boolean): Promise<ImportReport> {
  const form = new FormData();
  form.append("file", file);
  if (confirm) form.append("confirm", "1");
  return (await request<{ data: ImportReport }>("/imports/portfolio", { method: "POST", body: form }, token)).data;
}

export async function downloadImportTemplate(token: string): Promise<void> {
  const response = await fetch(`${API_BASE_URL}/imports/portfolio/template`, {
    headers: { Accept: "application/octet-stream", Authorization: `Bearer ${token}` },
  });
  if (!response.ok) throw new ApiError(response.status, await response.json().catch(() => ({})));

  const url = URL.createObjectURL(await response.blob());
  const link = window.document.createElement("a");
  link.href = url;
  link.download = "plantilla-rentora.xlsx";
  link.click();
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export function createProperty(
  token: string,
  payload: PropertyPayload,
): Promise<{ data: ApiProperty }> {
  return request<{ data: ApiProperty }>(
    "/properties",
    { method: "POST", body: JSON.stringify(payload) },
    token,
  );
}

export function updateProperty(
  token: string,
  propertyId: string,
  payload: PropertyPayload,
): Promise<{ data: ApiProperty }> {
  return request<{ data: ApiProperty }>(
    `/properties/${propertyId}`,
    { method: "PUT", body: JSON.stringify(payload) },
    token,
  );
}

export function deleteProperty(
  token: string,
  propertyId: string,
): Promise<null> {
  return request<null>(
    `/properties/${propertyId}`,
    { method: "DELETE" },
    token,
  );
}

export function createTenant(
  token: string,
  payload: TenantPayload,
): Promise<{ data: ApiTenant }> {
  return request<{ data: ApiTenant }>(
    "/tenants",
    { method: "POST", body: JSON.stringify(payload) },
    token,
  );
}

export function updateTenant(
  token: string,
  tenantId: string,
  payload: TenantPayload,
): Promise<{ data: ApiTenant }> {
  return request<{ data: ApiTenant }>(
    `/tenants/${tenantId}`,
    { method: "PUT", body: JSON.stringify(payload) },
    token,
  );
}

export function deleteTenant(token: string, tenantId: string): Promise<null> {
  return request<null>(
    `/tenants/${tenantId}`,
    { method: "DELETE" },
    token,
  );
}

export function createContract(
  token: string,
  payload: ContractPayload,
): Promise<{ data: ApiContract }> {
  return request<{ data: ApiContract }>(
    "/contracts",
    { method: "POST", body: JSON.stringify(payload) },
    token,
  );
}

export function updateContract(
  token: string,
  contractId: string,
  payload: ContractPayload,
): Promise<{ data: ApiContract }> {
  return request<{ data: ApiContract }>(
    `/contracts/${contractId}`,
    { method: "PUT", body: JSON.stringify(payload) },
    token,
  );
}

export function deleteContract(
  token: string,
  contractId: string,
): Promise<null> {
  return request<null>(
    `/contracts/${contractId}`,
    { method: "DELETE" },
    token,
  );
}

export function createRenewalDraft(
  token: string,
  contractId: string,
): Promise<{ data: ApiContract; idempotent: boolean }> {
  return request<{ data: ApiContract; idempotent: boolean }>(
    `/contracts/${contractId}/renewal-draft`,
    { method: "POST" },
    token,
  );
}

export function activateRenewal(
  token: string,
  contractId: string,
): Promise<{ data: ApiContract; generated: number }> {
  return request<{ data: ApiContract; generated: number }>(
    `/contracts/${contractId}/activate-renewal`,
    { method: "POST" },
    token,
  );
}

export function generateContractRents(
  token: string,
  contractId: string,
  through?: string,
): Promise<{ message: string; data: ApiContract; generated: number }> {
  return request<{ message: string; data: ApiContract; generated: number }>(
    `/contracts/${contractId}/generate-rents`,
    { method: "POST", body: JSON.stringify(through ? { through } : {}) },
    token,
  );
}

export async function downloadContractPdf(
  token: string,
  contractId: string,
  code: string,
): Promise<void> {
  const response = await fetch(`${API_BASE_URL}/contracts/${contractId}/pdf`, {
    headers: { Accept: "application/pdf", Authorization: `Bearer ${token}` },
  });
  if (!response.ok) {
    const body = await response.json().catch(() => ({}));
    throw new ApiError(response.status, body);
  }

  const url = URL.createObjectURL(await response.blob());
  const link = window.document.createElement("a");
  link.href = url;
  link.download = `contrato-${code.toLowerCase()}.pdf`;
  link.click();
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export async function downloadReceiptPdf(
  token: string,
  invoiceId: string,
  code: string,
): Promise<void> {
  const response = await fetch(`${API_BASE_URL}/invoices/${invoiceId}/receipt.pdf`, {
    headers: { Accept: "application/pdf", Authorization: `Bearer ${token}` },
  });
  if (!response.ok) {
    const body = await response.json().catch(() => ({}));
    throw new ApiError(response.status, body);
  }

  const url = URL.createObjectURL(await response.blob());
  const link = window.document.createElement("a");
  link.href = url;
  link.download = `recibo-${code.toLowerCase()}.pdf`;
  link.click();
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export function createPayment(
  token: string,
  payload: PaymentPayload,
): Promise<{ data: { id: string } }> {
  return request<{ data: { id: string } }>(
    "/payments",
    { method: "POST", body: JSON.stringify(payload) },
    token,
  );
}

export function reversePayment(token: string, paymentId: string, reason: string): Promise<{ data: { id: string; status: string } }> {
  return request(`/payments/${paymentId}/reverse`, { method: "POST", body: JSON.stringify({ reason }) }, token);
}

export async function reportPayment(token: string, payload: PaymentReportPayload): Promise<void> {
  const form = new FormData();
  form.append("invoice_id", payload.invoice_id);
  form.append("amount_minor", String(payload.amount_minor));
  form.append("paid_at", payload.paid_at);
  if (payload.reference) form.append("reference", payload.reference);
  if (payload.file) form.append("file", payload.file);
  const response = await fetch(`${API_BASE_URL}/payments/reports`, {
    method: "POST",
    headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
    body: form,
  });
  if (!response.ok) throw new ApiError(response.status, await response.json().catch(() => ({})));
}

export function confirmPayment(token: string, paymentId: string): Promise<{ data: { id: string; status: string } }> {
  return request(`/payments/${paymentId}/confirm`, { method: "POST" }, token);
}

export function rejectPayment(token: string, paymentId: string, reason: string): Promise<{ data: { id: string; status: string } }> {
  return request(`/payments/${paymentId}/reject`, { method: "POST", body: JSON.stringify({ reason }) }, token);
}

export function previewTermination(token: string, contractId: string, lastDay: string): Promise<{ data: TerminationSettlement }> {
  return request(`/contracts/${contractId}/terminate/preview`, { method: "POST", body: JSON.stringify({ last_day: lastDay }) }, token);
}

export function terminateContract(token: string, contractId: string, lastDay: string, reason: string): Promise<{ data: TerminationSettlement }> {
  return request(`/contracts/${contractId}/terminate`, { method: "POST", body: JSON.stringify({ last_day: lastDay, reason }) }, token);
}

export function addRentAdjustment(token: string, contractId: string, payload: RentAdjustmentPayload): Promise<{ data: { id: string } }> {
  return request(`/contracts/${contractId}/rent-adjustments`, { method: "POST", body: JSON.stringify(payload) }, token);
}

export function removeRentAdjustment(token: string, contractId: string, adjustmentId: string): Promise<null> {
  return request(`/contracts/${contractId}/rent-adjustments/${adjustmentId}`, { method: "DELETE" }, token);
}

const statementQuery = (month: string, ownerId?: string) => `month=${month}${ownerId ? `&owner_id=${ownerId}` : ""}`;

export function getOwnerStatement(token: string, month: string, ownerId?: string): Promise<{ data: OwnerStatement }> {
  return request(`/reports/owner-statement?${statementQuery(month, ownerId)}`, {}, token);
}

export async function downloadOwnerStatement(token: string, month: string, ownerId?: string): Promise<void> {
  const response = await fetch(`${API_BASE_URL}/reports/owner-statement.pdf?${statementQuery(month, ownerId)}`, {
    headers: { Accept: "application/pdf", Authorization: `Bearer ${token}` },
  });
  if (!response.ok) throw new ApiError(response.status, await response.json().catch(() => ({})));
  const url = URL.createObjectURL(await response.blob());
  const link = window.document.createElement("a");
  link.href = url;
  link.download = `liquidacion-${month}.pdf`;
  link.click();
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export function recordOwnerPayout(token: string, payload: OwnerPayoutPayload): Promise<{ data: OwnerStatement }> {
  return request("/owner-payouts", { method: "POST", body: JSON.stringify(payload) }, token);
}

export function voidOwnerPayout(token: string, payoutId: string): Promise<{ data: OwnerStatement }> {
  return request(`/owner-payouts/${payoutId}`, { method: "DELETE" }, token);
}

export function handoverActions(token: string): HandoverActions {
  const load = async (contractId: string) => (await request<{ data: HandoverReport[] }>(`/contracts/${contractId}/handovers`, {}, token)).data;
  // Se vuelve a consultar por contrato: en una renovación, la entrega puede ser de otro.
  const send = async (contractId: string, path: string, method: string, body?: object) => {
    await request(path, { method, ...(body ? { body: JSON.stringify(body) } : {}) }, token);
    return load(contractId);
  };
  return {
    load,
    create: (contractId, type) => send(contractId, `/contracts/${contractId}/handovers`, "POST", { type }),
    save: (contractId, reportId, payload) => send(contractId, `/handovers/${reportId}`, "PUT", payload),
    remove: (contractId, reportId) => send(contractId, `/handovers/${reportId}`, "DELETE"),
    finalize: (contractId, reportId) => send(contractId, `/handovers/${reportId}/finalize`, "POST"),
    reopen: (contractId, reportId) => send(contractId, `/handovers/${reportId}/reopen`, "POST"),
    respond: (contractId, reportId, accepted, comments) => send(contractId, `/handovers/${reportId}/respond`, "POST", { accepted, comments }),
    uploadPhoto: async (reportId, photo, itemId) => {
      const form = new FormData();
      form.append("photo", photo);
      if (itemId) form.append("item_id", itemId);
      await request(`/handovers/${reportId}/photos`, { method: "POST", body: form }, token);
    },
    removePhoto: (contractId, reportId, photoId) => send(contractId, `/handovers/${reportId}/photos/${photoId}`, "DELETE"),
    download: async (report, contractCode) => {
      const response = await fetch(`${API_BASE_URL}/handovers/${report.id}/report.pdf`, {
        headers: { Accept: "application/pdf", Authorization: `Bearer ${token}` },
      });
      if (!response.ok) throw new ApiError(response.status, await response.json().catch(() => ({})));
      const url = URL.createObjectURL(await response.blob());
      const link = window.document.createElement("a");
      link.href = url;
      link.download = `acta-${report.type === "check_out" ? "salida" : "entrega"}-${contractCode.toLowerCase()}.pdf`;
      link.click();
      window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    },
  };
}

const taxQuery = (filters: TaxReportFilters) => new URLSearchParams(Object.entries(filters).filter((entry): entry is [string, string] => Boolean(entry[1]))).toString();

export function createFiscalActions(token: string): FiscalActions {
  const save = <T>(path: string, id: string | null, payload: object) => request<{ data: T }>(id ? `${path}/${id}` : path, { method: id ? "PUT" : "POST", body: JSON.stringify(payload) }, token);
  const remove = async (path: string) => { await request<null>(path, { method: "DELETE" }, token); };
  const send = async <T>(path: string, method: string, payload?: object) => (await request<{ data: T }>(path, { method, ...(payload ? { body: JSON.stringify(payload) } : {}) }, token)).data;
  const download = async (path: string, name: string) => {
    const response = await fetch(`${API_BASE_URL}${path}`, { headers: { Accept: "application/json", Authorization: `Bearer ${token}` } });
    if (!response.ok) throw new ApiError(response.status, await response.json().catch(() => ({})));
    const url = URL.createObjectURL(await response.blob());
    const link = window.document.createElement("a");
    link.href = url;
    link.download = name;
    link.click();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
  };
  return {
    electronicInvoicing: async () => (await request<{ data: ElectronicInvoicingSettings }>("/electronic-invoicing", {}, token)).data,
    saveElectronicInvoicing: (payload) => send("/electronic-invoicing", "PUT", payload),
    rotateElectronicInvoicingSecret: async () => (await send<{ secret: string }>("/electronic-invoicing/secret", "POST")).secret,
    electronicDocuments: (page, status) => request(`/electronic-documents?page=${page}${status ? `&status=${status}` : ""}`, {}, token),
    issueElectronicDocument: async (id) => { await send(`/invoices/${id}/electronic-document`, "POST"); },
    issuePendingDocuments: () => send("/electronic-documents/issue-pending", "POST"),
    creditableLines: async (id) => (await request<{ data: CreditableLine[] }>(`/electronic-documents/${id}/remaining`, {}, token)).data,
    creditElectronicDocument: async (id, payload) => { await send(`/electronic-documents/${id}/credit-note`, "POST", payload); },
    retryElectronicDocument: async (id) => { await send(`/electronic-documents/${id}/retry`, "POST"); },
    recordElectronicResult: async (id, payload) => { await send(`/electronic-documents/${id}/result`, "POST", payload); },
    downloadElectronicDocument: (document, file) => download(`/electronic-documents/${document.id}/document.${file}`, `${document.code.toLowerCase()}.${file}`),
    taxProfiles: async () => (await request<{ data: TaxProfile[] }>("/tax-profiles", {}, token)).data,
    saveTaxProfile: async (id, payload) => { await save("/tax-profiles", id, payload); },
    deleteTaxProfile: (id) => remove(`/tax-profiles/${id}`),
    contractTemplates: () => request("/contract-templates", {}, token),
    saveContractTemplate: async (id, payload) => { await save("/contract-templates", id, payload); },
    deleteContractTemplate: (id) => remove(`/contract-templates/${id}`),
    landlords: async () => (await request<{ data: Landlord[] }>("/landlords", {}, token)).data,
    saveLandlord: async (id, payload) => (await save<Landlord>("/landlords", id, payload)).data,
    taxReport: async (filters) => (await request<{ data: TaxReport }>(`/reports/taxes?${taxQuery(filters)}`, {}, token)).data,
    downloadTaxBook: (filters) => download(`/reports/taxes.csv?${taxQuery(filters)}`, `impuestos-${filters.from}-a-${filters.to}.csv`),
  };
}

export function addInvoiceCharge(token: string, invoiceId: string, payload: InvoiceChargePayload): Promise<{ data: ApiInvoice }> {
  return request(`/invoices/${invoiceId}/charges`, { method: "POST", body: JSON.stringify(payload) }, token);
}

export function removeInvoiceCharge(token: string, invoiceId: string, lineId: string): Promise<{ data: ApiInvoice }> {
  return request(`/invoices/${invoiceId}/charges/${lineId}`, { method: "DELETE" }, token);
}

export function getDeposit(token: string, contractId: string): Promise<{ data: ApiDeposit }> {
  return request(`/contracts/${contractId}/deposit`, {}, token);
}

export function recordDepositMovement(token: string, contractId: string, payload: DepositMovementPayload): Promise<{ data: ApiDeposit }> {
  return request(`/contracts/${contractId}/deposit`, { method: "POST", body: JSON.stringify(payload) }, token);
}

export function voidDepositMovement(token: string, contractId: string, movementId: string): Promise<{ data: ApiDeposit }> {
  return request(`/contracts/${contractId}/deposit/${movementId}`, { method: "DELETE" }, token);
}

export function createPaymentCheckout(
  token: string,
  payload: { invoice_id: string; gateway: OnlinePaymentGateway },
): Promise<{ data: CheckoutSession }> {
  return request<{ data: CheckoutSession }>(
    "/payments/checkout",
    { method: "POST", body: JSON.stringify(payload) },
    token,
  );
}

export function getApiKeys(token: string): Promise<{ data: ApiKey[] }> {
  return request<{ data: ApiKey[] }>("/api-keys", {}, token);
}

export function createApiKey(token: string, payload: { name: string; scope: "read" | "read_write"; expires_at?: string }): Promise<{ data: ApiKey & { token: string } }> {
  return request<{ data: ApiKey & { token: string } }>("/api-keys", { method: "POST", body: JSON.stringify(payload) }, token);
}

export function deleteApiKey(token: string, id: string): Promise<{ message: string }> {
  return request<{ message: string }>(`/api-keys/${id}`, { method: "DELETE" }, token);
}

export function getExpenses(
  token: string,
): Promise<{ data: ApiExpense[]; total: number }> {
  return requestAll<ApiExpense>("/expenses?per_page=100", token);
}

export function createExpense(
  token: string,
  payload: ExpensePayload,
): Promise<{ data: ApiExpense }> {
  return request<{ data: ApiExpense }>(
    "/expenses",
    { method: "POST", body: JSON.stringify(payload) },
    token,
  );
}

export function updateExpense(
  token: string,
  expenseId: string,
  payload: ExpensePayload,
): Promise<{ data: ApiExpense }> {
  return request<{ data: ApiExpense }>(
    `/expenses/${expenseId}`,
    { method: "PUT", body: JSON.stringify(payload) },
    token,
  );
}

export function deleteExpense(token: string, expenseId: string): Promise<null> {
  return request<null>(`/expenses/${expenseId}`, { method: "DELETE" }, token);
}

export function getSuppliers(token: string): Promise<{ data: ApiSupplier[]; total: number }> {
  return requestAll<ApiSupplier>("/suppliers?per_page=100", token);
}

export function createSupplier(token: string, payload: SupplierPayload): Promise<{ data: ApiSupplier }> {
  return request<{ data: ApiSupplier }>("/suppliers", { method: "POST", body: JSON.stringify(payload) }, token);
}

export function updateSupplier(token: string, supplierId: string, payload: SupplierPayload): Promise<{ data: ApiSupplier }> {
  return request<{ data: ApiSupplier }>(`/suppliers/${supplierId}`, { method: "PUT", body: JSON.stringify(payload) }, token);
}

export function deleteSupplier(token: string, supplierId: string): Promise<null> {
  return request<null>(`/suppliers/${supplierId}`, { method: "DELETE" }, token);
}

export function getTickets(
  token: string,
): Promise<{ data: ApiTicket[]; total: number }> {
  return requestAll<ApiTicket>("/tickets?per_page=100", token);
}

export function createTicket(
  token: string,
  payload: TicketPayload,
): Promise<{ data: ApiTicket }> {
  return request<{ data: ApiTicket }>(
    "/tickets",
    { method: "POST", body: JSON.stringify(payload) },
    token,
  );
}

export function updateTicket(
  token: string,
  ticketId: string,
  payload: TicketUpdatePayload,
): Promise<{ data: ApiTicket }> {
  return request<{ data: ApiTicket }>(
    `/tickets/${ticketId}`,
    { method: "PATCH", body: JSON.stringify(payload) },
    token,
  );
}

export function createTicketMessage(
  token: string,
  ticketId: string,
  payload: { body: string; internal?: boolean },
): Promise<{ data: ApiTicketMessage }> {
  return request<{ data: ApiTicketMessage }>(
    `/tickets/${ticketId}/messages`,
    { method: "POST", body: JSON.stringify(payload) },
    token,
  );
}
