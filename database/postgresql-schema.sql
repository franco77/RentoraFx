-- Rentora · PostgreSQL 16 reference schema
CREATE EXTENSION IF NOT EXISTS pgcrypto;
CREATE EXTENSION IF NOT EXISTS citext;
CREATE TYPE user_role AS ENUM ('admin','owner','tenant');
CREATE TYPE property_type AS ENUM ('house','apartment','commercial');
CREATE TYPE property_status AS ENUM ('available','rented','maintenance');
CREATE TYPE lease_status AS ENUM ('draft','active','expired','terminated');
CREATE TYPE invoice_status AS ENUM ('pending','paid','overdue','void');
CREATE TYPE payment_status AS ENUM ('pending','confirmed','failed','refunded');
CREATE TYPE ticket_status AS ENUM ('open','in_progress','waiting','resolved','closed');
CREATE TYPE ticket_priority AS ENUM ('low','medium','high','urgent');

CREATE TABLE organizations (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(), name varchar(160) NOT NULL, tax_id varchar(80),
  country char(2) NOT NULL DEFAULT 'ES', currency char(3) NOT NULL DEFAULT 'EUR', locale varchar(12) NOT NULL DEFAULT 'es-ES',
  timezone varchar(80) NOT NULL DEFAULT 'Europe/Madrid', phone varchar(40), address text, logo_key text,
  created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE users (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(), organization_id uuid NOT NULL REFERENCES organizations(id),
  name varchar(160) NOT NULL, email citext NOT NULL, password_hash text, role user_role NOT NULL, phone varchar(40),
  status varchar(20) NOT NULL DEFAULT 'active', email_verified_at timestamptz, last_login_at timestamptz,
  created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(), deleted_at timestamptz,
  UNIQUE (organization_id, email)
);

CREATE TABLE tenant_profiles (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(), user_id uuid NOT NULL UNIQUE REFERENCES users(id),
  document_type varchar(30), document_number_encrypted text, emergency_contact jsonb, preferred_channel varchar(20) DEFAULT 'email',
  notes text, created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE properties (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(), organization_id uuid NOT NULL REFERENCES organizations(id), owner_id uuid NOT NULL REFERENCES users(id),
  code varchar(40) NOT NULL, name varchar(160) NOT NULL, type property_type NOT NULL, status property_status NOT NULL DEFAULT 'available',
  address_line varchar(220) NOT NULL, city varchar(100) NOT NULL, region varchar(100), postal_code varchar(20), country char(2) NOT NULL,
  bedrooms smallint, bathrooms numeric(4,1), area_m2 numeric(10,2), acquisition_cost_minor bigint, market_value_minor bigint,
  features jsonb NOT NULL DEFAULT '[]', created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(), deleted_at timestamptz,
  UNIQUE (organization_id, code)
);

CREATE TABLE leases (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(), organization_id uuid NOT NULL REFERENCES organizations(id), property_id uuid NOT NULL REFERENCES properties(id),
  tenant_id uuid NOT NULL REFERENCES users(id), previous_lease_id uuid REFERENCES leases(id), code varchar(40) NOT NULL,
  start_date date NOT NULL, end_date date NOT NULL, monthly_rent_minor bigint NOT NULL CHECK (monthly_rent_minor >= 0),
  deposit_minor bigint NOT NULL DEFAULT 0, billing_day smallint NOT NULL DEFAULT 1 CHECK (billing_day BETWEEN 1 AND 28),
  late_fee_type varchar(20) NOT NULL DEFAULT 'none', late_fee_value numeric(12,4) NOT NULL DEFAULT 0,
  tax_rate numeric(7,4) NOT NULL DEFAULT 0, currency char(3) NOT NULL, terms jsonb NOT NULL DEFAULT '{}',
  status lease_status NOT NULL DEFAULT 'draft', signed_at timestamptz, created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
  CHECK (end_date > start_date), UNIQUE (organization_id, code)
);

CREATE TABLE invoices (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(), organization_id uuid NOT NULL REFERENCES organizations(id), lease_id uuid NOT NULL REFERENCES leases(id),
  code varchar(40) NOT NULL, period date NOT NULL, issued_at date NOT NULL, due_at date NOT NULL,
  subtotal_minor bigint NOT NULL, tax_minor bigint NOT NULL DEFAULT 0, late_fee_minor bigint NOT NULL DEFAULT 0,
  total_minor bigint NOT NULL, balance_minor bigint NOT NULL, currency char(3) NOT NULL, status invoice_status NOT NULL DEFAULT 'pending',
  fiscal_snapshot jsonb NOT NULL DEFAULT '{}', receipt_key text, created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
  UNIQUE (organization_id, code), UNIQUE (lease_id, period)
);

CREATE TABLE invoice_lines (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(), invoice_id uuid NOT NULL REFERENCES invoices(id) ON DELETE CASCADE,
  type varchar(30) NOT NULL, description varchar(220) NOT NULL, quantity numeric(12,3) NOT NULL DEFAULT 1,
  unit_amount_minor bigint NOT NULL, tax_rate numeric(7,4) NOT NULL DEFAULT 0, total_minor bigint NOT NULL, metadata jsonb NOT NULL DEFAULT '{}'
);

CREATE TABLE payments (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(), organization_id uuid NOT NULL REFERENCES organizations(id), invoice_id uuid NOT NULL REFERENCES invoices(id),
  amount_minor bigint NOT NULL CHECK (amount_minor > 0), currency char(3) NOT NULL, paid_at timestamptz NOT NULL,
  method varchar(30) NOT NULL, provider varchar(40), provider_reference varchar(160), idempotency_key varchar(160),
  status payment_status NOT NULL DEFAULT 'pending', notes text, created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
  UNIQUE (provider, provider_reference), UNIQUE (organization_id, idempotency_key)
);

CREATE TABLE payment_webhooks (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(), provider varchar(40) NOT NULL, event_id varchar(180) NOT NULL,
  signature_valid boolean NOT NULL, payload jsonb NOT NULL, processed_at timestamptz, error text, created_at timestamptz NOT NULL DEFAULT now(),
  UNIQUE (provider, event_id)
);

CREATE TABLE expenses (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(), organization_id uuid NOT NULL REFERENCES organizations(id), property_id uuid NOT NULL REFERENCES properties(id),
  category varchar(60) NOT NULL, description varchar(220) NOT NULL, amount_minor bigint NOT NULL, tax_minor bigint NOT NULL DEFAULT 0,
  currency char(3) NOT NULL, incurred_at date NOT NULL, vendor varchar(160), document_key text, deductible boolean NOT NULL DEFAULT true,
  created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE tickets (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(), organization_id uuid NOT NULL REFERENCES organizations(id), property_id uuid NOT NULL REFERENCES properties(id),
  tenant_id uuid NOT NULL REFERENCES users(id), assigned_to uuid REFERENCES users(id), code varchar(40) NOT NULL,
  type varchar(30) NOT NULL, subject varchar(220) NOT NULL, description text NOT NULL, priority ticket_priority NOT NULL DEFAULT 'medium',
  status ticket_status NOT NULL DEFAULT 'open', first_response_at timestamptz, resolved_at timestamptz, closed_at timestamptz,
  created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(), UNIQUE (organization_id, code)
);

CREATE TABLE ticket_messages (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(), ticket_id uuid NOT NULL REFERENCES tickets(id) ON DELETE CASCADE,
  author_id uuid NOT NULL REFERENCES users(id), body text NOT NULL, internal boolean NOT NULL DEFAULT false,
  attachment_key text, created_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE documents (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(), organization_id uuid NOT NULL REFERENCES organizations(id), property_id uuid REFERENCES properties(id),
  lease_id uuid REFERENCES leases(id), tenant_id uuid REFERENCES users(id), type varchar(40) NOT NULL, name varchar(220) NOT NULL,
  storage_key text NOT NULL, mime_type varchar(120) NOT NULL, size_bytes bigint NOT NULL, checksum_sha256 char(64),
  template_version varchar(40), uploaded_by uuid NOT NULL REFERENCES users(id), scan_status varchar(20) NOT NULL DEFAULT 'pending',
  created_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE communication_templates (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(), organization_id uuid NOT NULL REFERENCES organizations(id),
  channel varchar(20) NOT NULL, event varchar(60) NOT NULL, locale varchar(12) NOT NULL, version integer NOT NULL DEFAULT 1,
  subject varchar(220), body text NOT NULL, active boolean NOT NULL DEFAULT true, created_at timestamptz NOT NULL DEFAULT now(),
  UNIQUE (organization_id, channel, event, locale, version)
);

CREATE TABLE notifications (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(), organization_id uuid NOT NULL REFERENCES organizations(id), user_id uuid NOT NULL REFERENCES users(id),
  channel varchar(20) NOT NULL, template_id uuid REFERENCES communication_templates(id), payload jsonb NOT NULL DEFAULT '{}',
  status varchar(20) NOT NULL DEFAULT 'queued', scheduled_at timestamptz, sent_at timestamptz, failed_at timestamptz, provider_reference text,
  created_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE system_settings (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(), organization_id uuid NOT NULL REFERENCES organizations(id),
  key varchar(120) NOT NULL, value jsonb NOT NULL, version integer NOT NULL DEFAULT 1,
  created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(), UNIQUE (organization_id, key)
);

CREATE TABLE audit_logs (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(), organization_id uuid NOT NULL REFERENCES organizations(id), actor_id uuid REFERENCES users(id),
  action varchar(100) NOT NULL, entity_type varchar(100) NOT NULL, entity_id uuid, ip_address inet, user_agent text,
  before_data jsonb, after_data jsonb, correlation_id uuid, created_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE outbox_events (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(), aggregate_type varchar(80) NOT NULL, aggregate_id uuid NOT NULL,
  event_type varchar(120) NOT NULL, payload jsonb NOT NULL, available_at timestamptz NOT NULL DEFAULT now(), processed_at timestamptz,
  attempts smallint NOT NULL DEFAULT 0, created_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX idx_properties_org_status ON properties (organization_id, status) WHERE deleted_at IS NULL;
CREATE INDEX idx_users_org_role ON users (organization_id, role) WHERE deleted_at IS NULL;
CREATE INDEX idx_leases_property_status ON leases (property_id, status);
CREATE INDEX idx_leases_tenant_status ON leases (tenant_id, status);
CREATE INDEX idx_leases_end_date_active ON leases (end_date) WHERE status = 'active';
CREATE INDEX idx_invoices_org_status_due ON invoices (organization_id, status, due_at);
CREATE INDEX idx_payments_invoice_paid ON payments (invoice_id, paid_at);
CREATE INDEX idx_expenses_property_date ON expenses (property_id, incurred_at);
CREATE INDEX idx_tickets_org_status_priority ON tickets (organization_id, status, priority);
CREATE INDEX idx_ticket_messages_ticket_created ON ticket_messages (ticket_id, created_at);
CREATE INDEX idx_documents_property ON documents (property_id) WHERE property_id IS NOT NULL;
CREATE INDEX idx_notifications_status_schedule ON notifications (status, scheduled_at) WHERE status = 'queued';
CREATE INDEX idx_audit_org_created ON audit_logs (organization_id, created_at DESC);
CREATE INDEX idx_audit_entity ON audit_logs (entity_type, entity_id);
CREATE INDEX idx_outbox_pending ON outbox_events (available_at) WHERE processed_at IS NULL;
