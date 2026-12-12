"use client";

import { FormEvent, ReactNode, useEffect, useRef, useState } from "react";
import { createPortal } from "react-dom";
import { ArrowDown, ArrowUp, FileSignature, LoaderCircle, Pencil, Percent, Plus, Save, Trash2, UserRound, X } from "lucide-react";
import { apiErrorMessage } from "./api";
import type { ContractTemplate, ContractTemplateMeta, ContractTemplatePayload, FiscalActions, Landlord, LandlordPayload, TaxComponent, TaxProfile, TaxProfilePayload, ExemptionCode } from "./api";
import { describeTaxes } from "./billingLabels";
import { ElectronicInvoicingSection } from "./ElectronicInvoicing";
import { countryOptions } from "./regions";

type Editor =
  | { kind: "profile"; record: TaxProfile | null }
  | { kind: "template"; record: ContractTemplate | null }
  | { kind: "landlord"; record: Landlord };

type FiscalSettingsProps = {
  actions: FiscalActions;
  idLabel: string;
  notify: (message: string) => void;
};

/** Impuestos, textos legales y emisores. Cada organización define los de su país. */
export default function FiscalSettings({ actions, idLabel, notify }: FiscalSettingsProps) {
  const [profiles, setProfiles] = useState<TaxProfile[] | null>(null);
  const [templates, setTemplates] = useState<ContractTemplate[] | null>(null);
  const [meta, setMeta] = useState<ContractTemplateMeta | null>(null);
  const [landlords, setLandlords] = useState<Landlord[] | null>(null);
  const [failed, setFailed] = useState(false);
  const [editor, setEditor] = useState<Editor | null>(null);

  useEffect(() => {
    let active = true;
    Promise.all([actions.taxProfiles(), actions.contractTemplates(), actions.landlords()])
      .then(([loadedProfiles, loadedTemplates, loadedLandlords]) => {
        if (!active) return;
        setProfiles(loadedProfiles);
        setTemplates(loadedTemplates.data);
        setMeta(loadedTemplates.meta);
        setLandlords(loadedLandlords);
        setFailed(false);
      })
      .catch(() => active && setFailed(true));
    return () => { active = false; };
  }, [actions]);

  const reloadProfiles = async () => setProfiles(await actions.taxProfiles());
  const reloadTemplates = async () => setTemplates((await actions.contractTemplates()).data);
  const close = () => setEditor(null);

  if (failed) return <div className="table-action-error">No se pudo cargar la configuración fiscal. Vuelve a abrir esta página para reintentarlo.</div>;
  if (!profiles || !templates || !meta || !landlords) return <div className="audit-log-empty"><LoaderCircle className="spin" size={16} /> Cargando la configuración fiscal…</div>;

  return (
    <>
      <ElectronicInvoicingSection actions={actions} notify={notify} />
      <FiscalList
        title="Perfiles de impuestos"
        hint="Cada perfil reúne los impuestos que se suman a la renta y las retenciones que descuenta el inquilino. Se elige en el contrato."
        action="Nuevo perfil"
        empty="Crea tu primer perfil, por ejemplo «Vivienda exenta» o «Local comercial»."
        onAdd={() => setEditor({ kind: "profile", record: null })}
      >
        {profiles.map((profile) => (
          <FiscalRow key={profile.id} icon={<Percent size={15} />} title={profile.name} detail={describeTaxes(profile.components)} badge={!profile.is_active ? "Archivado" : profile.is_default ? "Predeterminado" : null} onEdit={() => setEditor({ kind: "profile", record: profile })} />
        ))}
      </FiscalList>
      <FiscalList
        title="Plantillas de contrato"
        hint="Escribe las cláusulas que exige la ley de cada país. Sin plantilla se usa el texto general de Rentora."
        action="Nueva plantilla"
        empty="Todavía no hay plantillas propias. Los contratos usan el texto general."
        onAdd={() => setEditor({ kind: "template", record: null })}
      >
        {templates.map((template) => (
          <FiscalRow key={template.id} icon={<FileSignature size={15} />} title={template.name} detail={`${template.clauses.length} ${template.clauses.length === 1 ? "cláusula" : "cláusulas"}`} badge={template.is_default ? "Predeterminada" : null} onEdit={() => setEditor({ kind: "template", record: template })} />
        ))}
      </FiscalList>
      <FiscalList
        title="Datos fiscales de los propietarios"
        hint="Aparecen en los contratos y, si los recibos se emiten en su nombre, también en ellos."
        empty="Aún no hay propietarios con propiedades."
      >
        {landlords.map((landlord) => (
          <FiscalRow key={landlord.id} icon={<UserRound size={15} />} title={landlord.legal_name || landlord.name} detail={landlord.tax_id ? `${idLabel} ${landlord.tax_id}` : `Falta: ${idLabel}`} badge={landlord.invoice_series ? `Serie ${landlord.invoice_series}` : null} onEdit={() => setEditor({ kind: "landlord", record: landlord })} />
        ))}
      </FiscalList>

      {editor?.kind === "profile" && (
        <TaxProfileModal
          profile={editor.record}
          first={profiles.length === 0}
          onClose={close}
          onSave={async (payload) => { await actions.saveTaxProfile(editor.record?.id ?? null, payload); await reloadProfiles(); close(); notify("Perfil de impuestos guardado"); }}
          onDelete={async (id) => { await actions.deleteTaxProfile(id); await reloadProfiles(); close(); notify("Perfil de impuestos eliminado o archivado"); }}
        />
      )}
      {editor?.kind === "template" && (
        <ContractTemplateModal
          template={editor.record}
          meta={meta}
          onClose={close}
          onSave={async (payload) => { await actions.saveContractTemplate(editor.record?.id ?? null, payload); await reloadTemplates(); close(); notify("Plantilla de contrato guardada"); }}
          onDelete={async (id) => { await actions.deleteContractTemplate(id); await reloadTemplates(); close(); notify("Plantilla de contrato eliminada"); }}
        />
      )}
      {editor?.kind === "landlord" && (
        <LandlordModal
          landlord={editor.record}
          idLabel={idLabel}
          onClose={close}
          onSave={async (payload) => {
            const saved = await actions.saveLandlord(editor.record.id, payload);
            setLandlords((current) => current?.map((item) => item.id === saved.id ? saved : item) ?? null);
            close();
            notify("Datos fiscales guardados");
          }}
        />
      )}
    </>
  );
}

export function FiscalList({ title, hint, action, empty, onAdd, children }: { title: string; hint: string; action?: string; empty: string; onAdd?: () => void; children: ReactNode[] }) {
  return (
    <section className="fiscal-list">
      <div className="fiscal-list-head">
        <div><h4>{title}</h4><p>{hint}</p></div>
        {onAdd && <button type="button" className="btn-cancel" onClick={onAdd}><Plus size={15} /> {action}</button>}
      </div>
      <div className="audit-log-list">{children.length ? children : <div className="audit-log-empty">{empty}</div>}</div>
    </section>
  );
}

export function FiscalRow({ icon, title, detail, badge, onEdit }: { icon: ReactNode; title: string; detail: string; badge: string | null; onEdit: () => void }) {
  return (
    <div className="audit-log-row">
      <span>{icon}</span>
      <div><strong>{title}</strong><small>{detail}</small></div>
      <div className="fiscal-row-actions">
        {badge && <small>{badge}</small>}
        <button type="button" className="icon-action" onClick={onEdit} aria-label={`Editar ${title}`} title="Editar"><Pencil size={15} /></button>
      </div>
    </div>
  );
}

type FiscalModalProps = {
  eyebrow: string;
  title: string;
  hint: string;
  icon: ReactNode;
  wide?: boolean;
  onClose: () => void;
  onSave: (form: FormData) => Promise<void>;
  onDelete?: () => Promise<void>;
  deleteHint?: string;
  children: ReactNode;
};

export function FiscalModal({ eyebrow, title, hint, icon, wide = false, onClose, onSave, onDelete, deleteHint, children }: FiscalModalProps) {
  const [working, setWorking] = useState(false);
  const [confirming, setConfirming] = useState(false);
  const [error, setError] = useState("");
  const errorBox = useRef<HTMLDivElement>(null);
  useEffect(() => { if (error) errorBox.current?.scrollIntoView({ block: "nearest" }); }, [error]);

  const run = async (action: () => Promise<void>) => {
    setWorking(true);
    setError("");
    try {
      await action();
    } catch (caught) {
      setError(apiErrorMessage(caught, "No se pudieron guardar los cambios."));
      setWorking(false);
    }
  };
  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    // El portal sigue dentro del formulario de ajustes para React: no debe guardarlo.
    event.stopPropagation();
    const form = new FormData(event.currentTarget);
    void run(() => onSave(form));
  };

  return createPortal(
    <div className="modal-shell" role="dialog" aria-modal="true" aria-labelledby="fiscal-modal-title">
      <button className="app-modal-backdrop" type="button" onClick={onClose} aria-label="Cerrar" />
      <form className={`property-modal ${wide ? "fiscal-modal-wide" : "billing-modal"}`} onSubmit={submit}>
        <div className="property-modal-head">
          <div className="property-modal-icon">{icon}</div>
          <div><span>{eyebrow}</span><h2 id="fiscal-modal-title">{title}</h2><p>{hint}</p></div>
          <button type="button" onClick={onClose} aria-label="Cerrar"><X size={19} /></button>
        </div>
        {error && <div ref={errorBox} className="auth-error property-form-error" role="alert">{error}</div>}
        {children}
        {confirming && onDelete ? (
          <div className="billing-section">
            <div className="billing-confirm">
              <p>{deleteHint}</p>
              <div className="billing-confirm-actions">
                <button type="button" className="btn-cancel" onClick={() => setConfirming(false)}>Volver</button>
                <button type="button" className="btn-save-property billing-danger" disabled={working} onClick={() => void run(onDelete)}>{working ? <LoaderCircle className="spin" size={16} /> : <Trash2 size={16} />} Eliminar</button>
              </div>
            </div>
          </div>
        ) : (
          <div className="property-modal-actions">
            {onDelete && <button type="button" className="btn-cancel fiscal-delete" onClick={() => setConfirming(true)}><Trash2 size={15} /> Eliminar</button>}
            <button type="button" className="btn-cancel" onClick={onClose}>Cancelar</button>
            <button className="btn-save-property" disabled={working}>{working ? <LoaderCircle className="spin" size={17} /> : <Save size={17} />}{working ? "Guardando…" : "Guardar"}</button>
          </div>
        )}
      </form>
    </div>,
    // Dentro de la aplicación, para conservar el color y el tema elegidos.
    document.querySelector(".rental-app") ?? document.body,
  );
}

export const value = (form: FormData, key: string) => String(form.get(key) ?? "").trim();
let nextKey = 0;
const keyed = <T,>(item: T) => ({ ...item, key: ++nextKey });

type TaxRow = { key: number; name: string; rate: string; kind: TaxComponent["kind"] };

function TaxProfileModal({ profile, first, onClose, onSave, onDelete }: { profile: TaxProfile | null; first: boolean; onClose: () => void; onSave: (payload: TaxProfilePayload) => Promise<void>; onDelete: (id: string) => Promise<void> }) {
  const [rows, setRows] = useState<TaxRow[]>(() => (profile?.components ?? []).map((tax) => keyed({ ...tax, rate: String(tax.rate) })));
  const change = (key: number, changes: Partial<TaxRow>) => setRows((current) => current.map((row) => row.key === key ? { ...row, ...changes } : row));
  const add = (kind: TaxComponent["kind"]) => setRows((current) => [...current, keyed({ name: "", rate: "", kind })]);
  const rate = (kind: TaxComponent["kind"]) => rows.filter((row) => row.kind === kind).reduce((sum, row) => sum + (Number(row.rate) || 0), 0);
  const payable = 100 + rate("added") - rate("withheld");

  return (
    <FiscalModal
      eyebrow="IMPUESTOS"
      title={profile ? profile.name : "Nuevo perfil de impuestos"}
      hint="Los cambios se aplican a los próximos recibos. Los emitidos no cambian."
      icon={<Percent size={21} />}
      onClose={onClose}
      onSave={(form) => onSave({
        name: value(form, "name"),
        legal_note: value(form, "legal_note") || null,
        exemption_code: rows.some((row) => row.kind === "added") ? null : value(form, "exemption_code") as ExemptionCode,
        is_default: form.get("is_default") === "on",
        is_active: profile ? form.get("is_active") === "on" : true,
        components: rows.map((row) => ({ name: row.name.trim(), rate: Number(row.rate), kind: row.kind })),
      })}
      onDelete={profile ? () => onDelete(profile.id) : undefined}
      deleteHint="Si algún contrato usa este perfil se archivará, para que siga facturando igual. Si no, se eliminará."
    >
      <div className="billing-section billing-form">
        <div className="field-group billing-wide">
          <label htmlFor="tax-profile-name">Nombre</label>
          <input id="tax-profile-name" name="name" defaultValue={profile?.name} maxLength={80} placeholder="Local comercial" required />
        </div>
        <div className="billing-wide">
          {rows.length === 0 ? <p className="billing-empty">Sin impuestos: los recibos saldrán exentos. Añade los que correspondan.</p> : (
            <div className="tax-rows">
              {rows.map((row, index) => (
                <div className="tax-row" key={row.key}>
                  <div className="field-group"><label htmlFor={`tax-name-${row.key}`}>Impuesto {index + 1}</label><input id={`tax-name-${row.key}`} value={row.name} maxLength={40} placeholder="Nombre" required onChange={(event) => change(row.key, { name: event.target.value })} /></div>
                  <div className="field-group"><label htmlFor={`tax-rate-${row.key}`}>Porcentaje</label><input id={`tax-rate-${row.key}`} type="number" min="0.0001" max="100" step="any" value={row.rate} required onChange={(event) => change(row.key, { rate: event.target.value })} /></div>
                  <div className="field-group"><label htmlFor={`tax-kind-${row.key}`}>Efecto</label><select id={`tax-kind-${row.key}`} value={row.kind} onChange={(event) => change(row.key, { kind: event.target.value as TaxComponent["kind"] })}><option value="added">Se suma</option><option value="withheld">Se retiene</option></select></div>
                  <button type="button" className="icon-action danger" aria-label={`Quitar ${row.name || `impuesto ${index + 1}`}`} title="Quitar" onClick={() => setRows((current) => current.filter((item) => item.key !== row.key))}><Trash2 size={15} /></button>
                </div>
              ))}
            </div>
          )}
          {rows.length < 6 && <div className="two-factor-actions fiscal-add"><button type="button" className="btn-cancel" onClick={() => add("added")}><Plus size={15} /> Impuesto</button><button type="button" className="btn-cancel" onClick={() => add("withheld")}><Plus size={15} /> Retención</button></div>}
          {rows.length > 0 && <p className="fiscal-example">Por cada 100 de renta, el inquilino paga {payable.toLocaleString("es-ES", { maximumFractionDigits: 4 })}.</p>}
        </div>
        {!rows.some((row) => row.kind === "added") && (
          <div className="field-group billing-wide">
            <label htmlFor="tax-profile-exemption">Por qué no lleva impuestos</label>
            <select id="tax-profile-exemption" name="exemption_code" defaultValue={profile?.exemption_code ?? "E"}>
              <option value="E">Operación exenta</option>
              <option value="O">Operación no sujeta</option>
              <option value="Z">Tipo cero</option>
              <option value="AE">Inversión del sujeto pasivo</option>
            </select>
            <small>Se indica en la factura electrónica, junto con la nota legal.</small>
          </div>
        )}
        <div className="field-group billing-wide">
          <label htmlFor="tax-profile-note">Nota legal del recibo</label>
          <textarea id="tax-profile-note" name="legal_note" rows={2} maxLength={500} defaultValue={profile?.legal_note ?? ""} placeholder="Artículo de exención o mención obligatoria, si la hay" />
        </div>
        <label className="fiscal-check billing-wide"><input type="checkbox" name="is_default" defaultChecked={profile ? profile.is_default : first} /> Usarlo en los contratos nuevos</label>
        {profile && <label className="fiscal-check billing-wide"><input type="checkbox" name="is_active" defaultChecked={profile.is_active} /> Disponible para elegir</label>}
      </div>
    </FiscalModal>
  );
}

function ContractTemplateModal({ template, meta, onClose, onSave, onDelete }: { template: ContractTemplate | null; meta: ContractTemplateMeta; onClose: () => void; onSave: (payload: ContractTemplatePayload) => Promise<void>; onDelete: (id: string) => Promise<void> }) {
  const [clauses, setClauses] = useState(() => (template?.clauses ?? meta.starter.clauses).map(keyed));
  const focused = useRef<{ key: number; element: HTMLTextAreaElement } | null>(null);
  const change = (key: number, changes: { title?: string; body?: string }) => setClauses((current) => current.map((clause) => clause.key === key ? { ...clause, ...changes } : clause));
  const move = (index: number, offset: number) => setClauses((current) => {
    const next = [...current];
    [next[index], next[index + offset]] = [next[index + offset], next[index]];
    return next;
  });
  /** Escribe la variable donde estaba el cursor. */
  const insert = (name: string) => {
    const target = focused.current && clauses.some((clause) => clause.key === focused.current?.key) ? focused.current : null;
    if (!target) return;
    const { element, key } = target;
    const text = `{{${name}}}`;
    const start = element.selectionStart;
    change(key, { body: element.value.slice(0, start) + text + element.value.slice(element.selectionEnd) });
    requestAnimationFrame(() => { element.focus(); element.setSelectionRange(start + text.length, start + text.length); });
  };

  return (
    <FiscalModal
      wide
      eyebrow="TEXTO LEGAL"
      title={template ? template.name : "Nueva plantilla de contrato"}
      hint="Un contrato activo conserva el texto con el que se activó. Revisa el tuyo con un asesor legal."
      icon={<FileSignature size={21} />}
      onClose={onClose}
      onSave={(form) => onSave({
        name: value(form, "name"),
        title: value(form, "title"),
        is_default: form.get("is_default") === "on",
        clauses: clauses.map(({ title, body }) => ({ title: title.trim(), body: body.trim() })),
      })}
      onDelete={template ? () => onDelete(template.id) : undefined}
      deleteHint="Los borradores que la usan pasarán a la plantilla predeterminada o al texto general. Los contratos activos no cambian."
    >
      <div className="billing-section billing-form">
        <div className="field-group"><label htmlFor="template-name">Nombre de la plantilla</label><input id="template-name" name="name" maxLength={80} defaultValue={template?.name} placeholder="Vivienda habitual" required /></div>
        <div className="field-group"><label htmlFor="template-title">Título del documento</label><input id="template-title" name="title" maxLength={120} defaultValue={template?.title ?? meta.starter.title} required /></div>
        <label className="fiscal-check billing-wide"><input type="checkbox" name="is_default" defaultChecked={template?.is_default ?? false} /> Usarla en los contratos que no indiquen otra</label>
      </div>
      <div className="billing-section">
        <details className="fiscal-variables">
          <summary>Datos que se rellenan solos</summary>
          <p className="billing-empty">Coloca el cursor en una cláusula y pulsa el dato que quieras insertar.</p>
          <div>{Object.entries(meta.variables).map(([name, description]) => <button type="button" key={name} title={description} onMouseDown={(event) => event.preventDefault()} onClick={() => insert(name)}><strong>{description}</strong><code>{`{{${name}}}`}</code></button>)}</div>
        </details>
        <ol className="clause-list">
          {clauses.map((clause, index) => (
            <li key={clause.key}>
              <div className="clause-head">
                <div className="field-group"><label htmlFor={`clause-title-${clause.key}`}>Cláusula {index + 1}</label><input id={`clause-title-${clause.key}`} value={clause.title} maxLength={160} placeholder="Título" required onChange={(event) => change(clause.key, { title: event.target.value })} /></div>
                <button type="button" className="icon-action" disabled={index === 0} aria-label={`Subir la cláusula ${index + 1}`} title="Subir" onClick={() => move(index, -1)}><ArrowUp size={15} /></button>
                <button type="button" className="icon-action" disabled={index === clauses.length - 1} aria-label={`Bajar la cláusula ${index + 1}`} title="Bajar" onClick={() => move(index, 1)}><ArrowDown size={15} /></button>
                <button type="button" className="icon-action danger" disabled={clauses.length === 1} aria-label={`Quitar la cláusula ${index + 1}`} title="Quitar" onClick={() => setClauses((current) => current.filter((item) => item.key !== clause.key))}><Trash2 size={15} /></button>
              </div>
              <div className="field-group"><textarea aria-label={`Texto de la cláusula ${index + 1}`} rows={4} value={clause.body} maxLength={10000} required onFocus={(event) => { focused.current = { key: clause.key, element: event.currentTarget }; }} onChange={(event) => change(clause.key, { body: event.target.value })} /></div>
            </li>
          ))}
        </ol>
        {clauses.length < 60 && <button type="button" className="btn-cancel" onClick={() => setClauses((current) => [...current, keyed({ title: "", body: "" })])}><Plus size={15} /> Añadir cláusula</button>}
      </div>
    </FiscalModal>
  );
}

function LandlordModal({ landlord, idLabel, onClose, onSave }: { landlord: Landlord; idLabel: string; onClose: () => void; onSave: (payload: LandlordPayload) => Promise<void> }) {
  return (
    <FiscalModal
      eyebrow="PROPIETARIO"
      title={landlord.name}
      hint="Los recibos ya emitidos conservan los datos que tenían."
      icon={<UserRound size={21} />}
      onClose={onClose}
      onSave={(form) => onSave({
        legal_name: value(form, "legal_name") || null,
        tax_id: value(form, "tax_id") || null,
        billing_address: value(form, "billing_address") || null,
        billing_country: value(form, "billing_country") || null,
        electronic_address: value(form, "electronic_address").toUpperCase() || null,
        invoice_series: value(form, "invoice_series").toUpperCase() || null,
      })}
    >
      <div className="billing-section billing-form">
        <div className="field-group"><label htmlFor="landlord-legal-name">Razón social</label><input id="landlord-legal-name" name="legal_name" maxLength={160} defaultValue={landlord.legal_name ?? ""} placeholder={landlord.name} /></div>
        <div className="field-group"><label htmlFor="landlord-tax-id">{idLabel}</label><input id="landlord-tax-id" name="tax_id" maxLength={80} defaultValue={landlord.tax_id ?? ""} autoComplete="off" /></div>
        <div className="field-group billing-wide"><label htmlFor="landlord-address">Domicilio fiscal</label><input id="landlord-address" name="billing_address" maxLength={500} defaultValue={landlord.billing_address ?? ""} /></div>
        <div className="field-group"><label htmlFor="landlord-country">País fiscal</label><select id="landlord-country" name="billing_country" defaultValue={landlord.billing_country ?? ""}><option value="">El de la organización</option>{countryOptions(landlord.billing_country).map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}</select></div>
        <div className="field-group"><label htmlFor="landlord-electronic-address">Dirección electrónica</label><input id="landlord-electronic-address" name="electronic_address" maxLength={80} pattern="[A-Za-z0-9]{2,4}:\S+" title="Esquema, dos puntos e identificador" defaultValue={landlord.electronic_address ?? ""} placeholder="0088:5790000436101" /><small>Solo para factura electrónica, si se exige.</small></div>
        <div className="field-group"><label htmlFor="landlord-series">Serie propia</label><input id="landlord-series" name="invoice_series" maxLength={12} pattern="[A-Za-z0-9]+" title="Solo letras y números" defaultValue={landlord.invoice_series ?? ""} /><small>Se usa cuando los recibos se emiten en nombre del propietario.</small></div>
      </div>
    </FiscalModal>
  );
}
