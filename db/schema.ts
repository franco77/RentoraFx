import { sql } from "drizzle-orm";
import { index, integer, real, sqliteTable, text, uniqueIndex } from "drizzle-orm/sqlite-core";

const timestamps = {
  createdAt: text("created_at").notNull().default(sql`CURRENT_TIMESTAMP`),
  updatedAt: text("updated_at").notNull().default(sql`CURRENT_TIMESTAMP`),
};

export const organizations = sqliteTable("organizations", {
  id: text("id").primaryKey(), name: text("name").notNull(), taxId: text("tax_id"),
  country: text("country").notNull().default("ES"), currency: text("currency").notNull().default("EUR"),
  timezone: text("timezone").notNull().default("Europe/Madrid"), locale: text("locale").notNull().default("es-ES"),
  phone: text("phone"), address: text("address"), logoKey: text("logo_key"), ...timestamps,
});

export const users = sqliteTable("users", {
  id: text("id").primaryKey(), organizationId: text("organization_id").notNull().references(() => organizations.id),
  name: text("name").notNull(), email: text("email").notNull(), passwordHash: text("password_hash"),
  role: text("role", { enum: ["admin", "owner", "tenant"] }).notNull(), phone: text("phone"),
  status: text("status", { enum: ["active", "invited", "disabled"] }).notNull().default("active"),
  lastLoginAt: text("last_login_at"), ...timestamps,
}, t => [uniqueIndex("ux_users_org_email").on(t.organizationId, t.email), index("idx_users_org_role").on(t.organizationId, t.role)]);

export const properties = sqliteTable("properties", {
  id: text("id").primaryKey(), organizationId: text("organization_id").notNull().references(() => organizations.id),
  ownerId: text("owner_id").notNull().references(() => users.id), code: text("code").notNull(), name: text("name").notNull(),
  type: text("type", { enum: ["house", "apartment", "commercial"] }).notNull(),
  status: text("status", { enum: ["available", "rented", "maintenance"] }).notNull().default("available"),
  addressLine: text("address_line").notNull(), city: text("city").notNull(), region: text("region"), postalCode: text("postal_code"),
  country: text("country").notNull(), bedrooms: integer("bedrooms"), bathrooms: real("bathrooms"), areaM2: real("area_m2"),
  acquisitionCost: integer("acquisition_cost_minor"), marketValue: integer("market_value_minor"), featuresJson: text("features_json").notNull().default("[]"), ...timestamps,
}, t => [uniqueIndex("ux_properties_org_code").on(t.organizationId, t.code), index("idx_properties_org_status").on(t.organizationId, t.status)]);

export const tenantProfiles = sqliteTable("tenant_profiles", {
  id: text("id").primaryKey(), userId: text("user_id").notNull().references(() => users.id),
  documentType: text("document_type"), documentNumber: text("document_number"), emergencyContact: text("emergency_contact"),
  preferredChannel: text("preferred_channel", { enum: ["email", "whatsapp", "sms"] }).notNull().default("email"), ...timestamps,
}, t => [uniqueIndex("ux_tenant_profiles_user").on(t.userId)]);

export const leases = sqliteTable("leases", {
  id: text("id").primaryKey(), organizationId: text("organization_id").notNull().references(() => organizations.id),
  propertyId: text("property_id").notNull().references(() => properties.id), tenantId: text("tenant_id").notNull().references(() => users.id),
  code: text("code").notNull(), startDate: text("start_date").notNull(), endDate: text("end_date").notNull(),
  monthlyRentMinor: integer("monthly_rent_minor").notNull(), depositMinor: integer("deposit_minor").notNull().default(0),
  billingDay: integer("billing_day").notNull().default(1), lateFeeType: text("late_fee_type", { enum: ["none", "fixed", "percentage"] }).notNull().default("none"),
  lateFeeValue: real("late_fee_value").notNull().default(0), taxRate: real("tax_rate").notNull().default(0),
  status: text("status", { enum: ["draft", "active", "expired", "terminated"] }).notNull().default("draft"),
  termsJson: text("terms_json").notNull().default("{}"), signedAt: text("signed_at"), ...timestamps,
}, t => [uniqueIndex("ux_leases_org_code").on(t.organizationId, t.code), index("idx_leases_property_status").on(t.propertyId, t.status), index("idx_leases_tenant_status").on(t.tenantId, t.status), index("idx_leases_end_date").on(t.endDate)]);

export const invoices = sqliteTable("invoices", {
  id: text("id").primaryKey(), organizationId: text("organization_id").notNull().references(() => organizations.id),
  leaseId: text("lease_id").notNull().references(() => leases.id), code: text("code").notNull(), period: text("period").notNull(),
  issuedAt: text("issued_at").notNull(), dueAt: text("due_at").notNull(), subtotalMinor: integer("subtotal_minor").notNull(),
  taxMinor: integer("tax_minor").notNull().default(0), totalMinor: integer("total_minor").notNull(), balanceMinor: integer("balance_minor").notNull(),
  status: text("status", { enum: ["pending", "paid", "overdue", "void"] }).notNull().default("pending"), receiptKey: text("receipt_key"), ...timestamps,
}, t => [uniqueIndex("ux_invoices_org_code").on(t.organizationId, t.code), uniqueIndex("ux_invoices_lease_period").on(t.leaseId, t.period), index("idx_invoices_org_status_due").on(t.organizationId, t.status, t.dueAt)]);

export const payments = sqliteTable("payments", {
  id: text("id").primaryKey(), organizationId: text("organization_id").notNull().references(() => organizations.id),
  invoiceId: text("invoice_id").notNull().references(() => invoices.id), amountMinor: integer("amount_minor").notNull(), paidAt: text("paid_at").notNull(),
  method: text("method", { enum: ["cash", "bank_transfer", "card", "direct_debit", "gateway"] }).notNull(),
  provider: text("provider"), providerReference: text("provider_reference"), status: text("status", { enum: ["pending", "confirmed", "failed", "refunded"] }).notNull(),
  notes: text("notes"), ...timestamps,
}, t => [index("idx_payments_invoice").on(t.invoiceId), uniqueIndex("ux_payments_provider_ref").on(t.provider, t.providerReference)]);

export const expenses = sqliteTable("expenses", {
  id: text("id").primaryKey(), organizationId: text("organization_id").notNull().references(() => organizations.id),
  propertyId: text("property_id").notNull().references(() => properties.id), category: text("category").notNull(),
  description: text("description").notNull(), amountMinor: integer("amount_minor").notNull(), taxMinor: integer("tax_minor").notNull().default(0),
  incurredAt: text("incurred_at").notNull(), vendor: text("vendor"), documentKey: text("document_key"), ...timestamps,
}, t => [index("idx_expenses_property_date").on(t.propertyId, t.incurredAt)]);

export const tickets = sqliteTable("tickets", {
  id: text("id").primaryKey(), organizationId: text("organization_id").notNull().references(() => organizations.id),
  propertyId: text("property_id").notNull().references(() => properties.id), tenantId: text("tenant_id").notNull().references(() => users.id),
  assignedTo: text("assigned_to").references(() => users.id), code: text("code").notNull(), type: text("type", { enum: ["complaint", "suggestion", "maintenance"] }).notNull(),
  subject: text("subject").notNull(), description: text("description").notNull(), priority: text("priority", { enum: ["low", "medium", "high", "urgent"] }).notNull().default("medium"),
  status: text("status", { enum: ["open", "in_progress", "waiting", "resolved", "closed"] }).notNull().default("open"), resolvedAt: text("resolved_at"), ...timestamps,
}, t => [uniqueIndex("ux_tickets_org_code").on(t.organizationId, t.code), index("idx_tickets_org_status_priority").on(t.organizationId, t.status, t.priority)]);

export const ticketMessages = sqliteTable("ticket_messages", {
  id: text("id").primaryKey(), ticketId: text("ticket_id").notNull().references(() => tickets.id),
  authorId: text("author_id").notNull().references(() => users.id), body: text("body").notNull(), attachmentKey: text("attachment_key"), ...timestamps,
}, t => [index("idx_ticket_messages_ticket_created").on(t.ticketId, t.createdAt)]);

export const documents = sqliteTable("documents", {
  id: text("id").primaryKey(), organizationId: text("organization_id").notNull().references(() => organizations.id),
  propertyId: text("property_id").references(() => properties.id), leaseId: text("lease_id").references(() => leases.id),
  tenantId: text("tenant_id").references(() => users.id), type: text("type").notNull(), name: text("name").notNull(),
  storageKey: text("storage_key").notNull(), mimeType: text("mime_type").notNull(), sizeBytes: integer("size_bytes").notNull(), uploadedBy: text("uploaded_by").notNull().references(() => users.id), ...timestamps,
}, t => [index("idx_documents_property").on(t.propertyId), index("idx_documents_lease").on(t.leaseId), index("idx_documents_tenant").on(t.tenantId)]);

export const systemSettings = sqliteTable("system_settings", {
  id: text("id").primaryKey(), organizationId: text("organization_id").notNull().references(() => organizations.id),
  key: text("key").notNull(), valueJson: text("value_json").notNull(), ...timestamps,
}, t => [uniqueIndex("ux_settings_org_key").on(t.organizationId, t.key)]);

export const auditLogs = sqliteTable("audit_logs", {
  id: text("id").primaryKey(), organizationId: text("organization_id").notNull().references(() => organizations.id),
  actorId: text("actor_id").references(() => users.id), action: text("action").notNull(), entityType: text("entity_type").notNull(),
  entityId: text("entity_id"), ipAddress: text("ip_address"), userAgent: text("user_agent"), beforeJson: text("before_json"), afterJson: text("after_json"), createdAt: text("created_at").notNull().default(sql`CURRENT_TIMESTAMP`),
}, t => [index("idx_audit_org_created").on(t.organizationId, t.createdAt), index("idx_audit_entity").on(t.entityType, t.entityId)]);
