"use client";

import { FormEvent, useEffect, useState } from "react";
import { FileSignature, LoaderCircle, Save, X } from "lucide-react";
import { ApiError } from "./api";
import type {
  ApiContract,
  ApiProperty,
  ApiTenant,
  ContractPayload,
  ContractTemplate,
  FiscalActions,
  Organization,
  TaxProfile,
} from "./api";
import { describeTaxes } from "./billingLabels";
import { amountStep } from "./regions";
import { GuarantorFields, readGuarantors } from "./GuarantorFields";

type ContractFormModalProps = {
  contract: ApiContract | null;
  properties: ApiProperty[];
  tenants: ApiTenant[];
  organization: Organization;
  fiscal: FiscalActions;
  onClose: () => void;
  onSubmit: (payload: ContractPayload) => Promise<void>;
};

const dateValue = (value?: string) => value?.slice(0, 10) ?? "";
const toMajor = (minor?: number) =>
  minor === undefined || minor === null ? "" : String(minor / 100);

export default function ContractFormModal({
  contract,
  properties,
  tenants,
  organization,
  fiscal,
  onClose,
  onSubmit,
}: ContractFormModalProps) {
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState("");
  const [profiles, setProfiles] = useState<TaxProfile[] | null>(null);
  const [templates, setTemplates] = useState<ContractTemplate[]>([]);
  const [fiscalFailed, setFiscalFailed] = useState(false);
  // null: sin elegir todavía, se propone el perfil predeterminado.
  const [chosenProfile, setChosenProfile] = useState<string | null>(contract ? contract.tax_profile_id ?? "" : null);
  const [templateId, setTemplateId] = useState(contract?.contract_template_id ?? "");
  const profileId = chosenProfile ?? profiles?.find((profile) => profile.is_default)?.id ?? "";
  const profile = profiles?.find((item) => item.id === profileId);
  const fiscalLoading = profiles === null && !fiscalFailed;
  const currency = contract?.currency ?? organization.currency;
  const isDraft = !contract || contract.status === "draft";

  useEffect(() => {
    let active = true;
    Promise.all([fiscal.taxProfiles(), fiscal.contractTemplates()])
      .then(([loadedProfiles, loadedTemplates]) => {
        if (!active) return;
        setProfiles(loadedProfiles);
        setTemplates(loadedTemplates.data);
      })
      .catch(() => active && setFiscalFailed(true));
    return () => { active = false; };
  }, [fiscal]);

  const eligibleProperties = properties.filter(
    (property) =>
      property.status === "available" || property.id === contract?.property.id,
  );
  const eligibleTenants = tenants.filter(
    (tenant) =>
      tenant.status === "active" || tenant.id === contract?.tenant.id,
  );

  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setSubmitting(true);
    setError("");
    const form = new FormData(event.currentTarget);
    const text = (key: string) => String(form.get(key) ?? "").trim();
    const number = (key: string, fallback = 0) => {
      const value = Number(text(key));
      return Number.isFinite(value) ? value : fallback;
    };
    const conditions = text("conditions");
    const noticeDays = number("notice_days");
    const status = text("status") as ContractPayload["status"];
    const payload: ContractPayload = {
      code: text("code").toUpperCase(),
      property_id: text("property_id"),
      tenant_id: text("tenant_id"),
      start_date: text("start_date"),
      end_date: text("end_date"),
      billing_starts_on: text("billing_starts_on") || null,
      monthly_rent_minor: Math.round(number("monthly_rent") * 100),
      deposit_minor: Math.round(number("deposit") * 100),
      billing_day: number("billing_day", 1),
      late_fee_type: text("late_fee_type") as ContractPayload["late_fee_type"],
      late_fee_value: number("late_fee_value"),
      tax_rate: profileId ? Number(contract?.tax_rate ?? 0) : number("tax_rate"),
      tax_profile_id: profileId || null,
      ...(isDraft ? { contract_template_id: templateId || null } : {}),
      currency,
      terms:
        conditions || noticeDays
          ? { ...(noticeDays ? { notice_days: noticeDays } : {}), ...(conditions ? { conditions } : {}) }
          : undefined,
      guarantors: readGuarantors(form),
      status,
    };

    try {
      await onSubmit(payload);
    } catch (caught) {
      if (caught instanceof ApiError) {
        const validation = caught.body.errors
          ? Object.values(caught.body.errors).flat()[0]
          : null;
        setError(validation ?? caught.message);
      } else {
        setError("No se pudo guardar el contrato. Inténtalo de nuevo.");
      }
    } finally {
      setSubmitting(false);
    }
  };

  // Un contrato vencido sigue activo hasta que se renueva o se finaliza.
  const defaultStatus = contract?.status === "expired" ? "active" : contract?.status ?? "draft";

  return (
    <div
      className="modal-shell"
      role="dialog"
      aria-modal="true"
      aria-labelledby="contract-modal-title"
    >
      <button
        className="app-modal-backdrop"
        onClick={onClose}
        aria-label="Cerrar formulario"
      />
      <form className="property-modal contract-modal" onSubmit={submit}>
        <div className="property-modal-head">
          <div className="property-modal-icon">
            <FileSignature size={21} />
          </div>
          <div>
            <span>{contract ? "EDITAR CONTRATO" : "NUEVO CONTRATO"}</span>
            <h2 id="contract-modal-title">
              {contract ? contract.code : "Formalizar un contrato"}
            </h2>
            <p>Vigencia, renta, depósito, cobro y condiciones del alquiler.</p>
          </div>
          <button type="button" onClick={onClose} aria-label="Cerrar">
            <X size={19} />
          </button>
        </div>

        {error && <div className="auth-error property-form-error">{error}</div>}
        {!contract && (!eligibleProperties.length || !eligibleTenants.length) && (
          <div className="table-action-error">
            Necesitas al menos una propiedad disponible y un inquilino activo para crear un contrato.
          </div>
        )}

        <div className="property-form-grid">
          <div className="field-group">
            <label htmlFor="contract-code">Código</label>
            <input
              id="contract-code"
              name="code"
              defaultValue={contract?.code}
              placeholder="CTR-2026-001"
              maxLength={40}
              required
            />
          </div>
          <div className="field-group field-span-2">
            <label htmlFor="contract-property">Propiedad</label>
            <select
              id="contract-property"
              name="property_id"
              defaultValue={contract?.property.id}
              required
            >
              <option value="">Selecciona una propiedad</option>
              {eligibleProperties.map((property) => (
                <option value={property.id} key={property.id}>
                  {property.code} · {property.name}
                </option>
              ))}
            </select>
          </div>
          <div className="field-group field-span-2">
            <label htmlFor="contract-tenant">Inquilino</label>
            <select
              id="contract-tenant"
              name="tenant_id"
              defaultValue={contract?.tenant.id}
              required
            >
              <option value="">Selecciona un inquilino</option>
              {eligibleTenants.map((tenant) => (
                <option value={tenant.id} key={tenant.id}>
                  {tenant.name} · {tenant.email}
                </option>
              ))}
            </select>
          </div>
          <div className="field-group">
            <label htmlFor="contract-status">Estado</label>
            <select id="contract-status" name="status" defaultValue={defaultStatus}>
              {defaultStatus === "terminated" ? <option value="terminated">Finalizado</option> : (
                <>
                  {(defaultStatus === "draft" || !contract?.invoices.length) && <option value="draft">Borrador</option>}
                  <option value="active">Activo</option>
                </>
              )}
            </select>
          </div>
          <div className="field-group">
            <label htmlFor="contract-start">Inicio</label>
            <input id="contract-start" name="start_date" type="date" defaultValue={dateValue(contract?.start_date)} required />
          </div>
          <div className="field-group">
            <label htmlFor="contract-end">Fin</label>
            <input id="contract-end" name="end_date" type="date" defaultValue={dateValue(contract?.end_date)} required />
          </div>
          <div className="field-group">
            <label htmlFor="contract-billing-start">Generar recibos desde</label>
            <input id="contract-billing-start" name="billing_starts_on" type="date" defaultValue={dateValue(contract?.billing_starts_on ?? undefined)} aria-describedby="contract-billing-start-hint" />
            <small id="contract-billing-start-hint">Solo si el contrato ya había empezado: evita crear recibos de meses ya cobrados.</small>
          </div>
          <div className="field-group">
            <label htmlFor="contract-billing-day">Día de cobro</label>
            <input id="contract-billing-day" name="billing_day" type="number" min="1" max="31" defaultValue={contract?.billing_day ?? 1} required />
          </div>
          <div className="field-group">
            <label htmlFor="contract-rent">Renta mensual ({currency}), sin impuestos</label>
            <input id="contract-rent" name="monthly_rent" type="number" min={amountStep(currency)} step={amountStep(currency)} defaultValue={toMajor(contract?.monthly_rent_minor)} required />
          </div>
          <div className="field-group">
            <label htmlFor="contract-deposit">Depósito ({currency})</label>
            <input id="contract-deposit" name="deposit" type="number" min="0" step={amountStep(currency)} defaultValue={toMajor(contract?.deposit_minor)} />
          </div>
          <div className="field-group">
            <label htmlFor="contract-tax-profile">Impuestos</label>
            <select id="contract-tax-profile" value={profileId} disabled={fiscalLoading} onChange={(event) => setChosenProfile(event.target.value)}>
              <option value="">Un solo porcentaje</option>
              {profileId && !profile && <option value={profileId}>Perfil actual</option>}
              {(profiles ?? []).filter((item) => item.is_active || item.id === contract?.tax_profile_id).map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
            </select>
            {fiscalFailed ? <small>No se pudieron cargar los perfiles de impuestos.</small> : profile && <small>{describeTaxes(profile.components)}</small>}
          </div>
          {!profileId && (
            <div className="field-group">
              <label htmlFor="contract-tax">Impuesto (%)</label>
              <input id="contract-tax" name="tax_rate" type="number" min="0" max="100" step="0.01" defaultValue={contract?.tax_rate ?? 0} />
            </div>
          )}
          <div className="field-group">
            <label htmlFor="contract-late-type">Mora</label>
            <select id="contract-late-type" name="late_fee_type" defaultValue={contract?.late_fee_type ?? "none"}>
              <option value="none">Sin mora</option>
              <option value="fixed">Importe fijo</option>
              <option value="percentage">Porcentaje</option>
            </select>
          </div>
          <div className="field-group">
            <label htmlFor="contract-late-value">Valor de mora</label>
            <input id="contract-late-value" name="late_fee_value" type="number" min="0" step="0.01" defaultValue={contract?.late_fee_value ?? 0} />
          </div>
          <div className="field-group">
            <label htmlFor="contract-notice">Preaviso (días)</label>
            <input id="contract-notice" name="notice_days" type="number" min="0" max="365" defaultValue={contract?.terms?.notice_days ?? 30} />
          </div>
          <div className="field-group">
            <label htmlFor="contract-template">Texto del contrato</label>
            <select id="contract-template" value={templateId} disabled={!isDraft || fiscalLoading} onChange={(event) => setTemplateId(event.target.value)}>
              <option value="">{!isDraft ? "Texto del contrato activo" : templates.some((item) => item.is_default) ? "Plantilla predeterminada" : "Texto general"}</option>
              {templates.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
            </select>
            {!isDraft && <small>Quedó fijado al activar el contrato.</small>}
          </div>
          <GuarantorFields initial={contract?.guarantors ?? []} />
          <div className="field-group field-span-3">
            <label htmlFor="contract-conditions">Condiciones</label>
            <textarea id="contract-conditions" name="conditions" rows={3} defaultValue={contract?.terms?.conditions ?? ""} placeholder="Condiciones especiales, inventario, renovación o cláusulas acordadas." />
          </div>
        </div>

        <div className="property-modal-actions">
          <button type="button" className="btn-cancel" onClick={onClose}>Cancelar</button>
          <button type="submit" className="btn-save-property" disabled={submitting || fiscalLoading || (!contract && (!eligibleProperties.length || !eligibleTenants.length))}>
            {submitting ? <LoaderCircle className="spin" size={17} /> : <Save size={17} />}
            {submitting ? "Guardando…" : contract ? "Guardar cambios" : "Crear contrato"}
          </button>
        </div>
      </form>
    </div>
  );
}
