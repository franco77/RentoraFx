"use client";

import { FormEvent, useEffect, useState } from "react";
import { Check, FileCheck2, FileCode2, FileText, KeyRound, LoaderCircle, RefreshCw, Send, Undo2 } from "lucide-react";
import { apiErrorMessage } from "./api";
import type { AuthUser, CreditableLine, CreditNotePayload, ElectronicDocument, ElectronicDocumentPage, ElectronicInvoicingPayload, ElectronicInvoicingSettings, FiscalActions, ApiInvoice } from "./api";
import { formatDate, formatMoney } from "./billingLabels";
import { FiscalList, FiscalModal, FiscalRow, value } from "./FiscalSettings";
import { amountStep } from "./regions";

const statuses: Record<ElectronicDocument["status"], { label: string; tone: string }> = {
  issued: { label: "Emitida", tone: "neutral" },
  queued: { label: "En cola", tone: "warning" },
  sent: { label: "Entregada, sin respuesta", tone: "warning" },
  accepted: { label: "Aceptada", tone: "success" },
  rejected: { label: "Rechazada", tone: "danger" },
  failed: { label: "No se pudo enviar", tone: "danger" },
};

const formats: Record<ElectronicInvoicingSettings["format"], string> = {
  en16931: "Norma europea EN 16931 (UBL 2.1)",
  peppol: "Peppol BIS Billing 3.0",
  ubl: "UBL 2.1 general",
};

const documentName = (document: Pick<ElectronicDocument, "type">) => document.type === "credit_note" ? "Nota de crédito" : "Factura";

function StatusBadge({ status }: { status: ElectronicDocument["status"] }) {
  return <span className={`status-badge ${statuses[status].tone}`}>{statuses[status].label}</span>;
}

/** Ajustes: formato, numeración de las notas de crédito y proveedor que presenta los documentos. */
export function ElectronicInvoicingSection({ actions, notify }: { actions: FiscalActions; notify: (message: string) => void }) {
  const [settings, setSettings] = useState<ElectronicInvoicingSettings | null>(null);
  const [failed, setFailed] = useState(false);
  const [editing, setEditing] = useState(false);

  useEffect(() => {
    let active = true;
    actions.electronicInvoicing().then((loaded) => active && setSettings(loaded)).catch(() => active && setFailed(true));
    return () => { active = false; };
  }, [actions]);

  if (failed) return <div className="table-action-error">No se pudieron cargar los ajustes de factura electrónica.</div>;
  if (!settings) return null;
  const detail = !settings.enabled ? "Desactivada. Los recibos se emiten solo en PDF." : settings.delivery === "manual" ? "Descargas cada documento y lo presentas tú." : settings.connected ? `Se envía a ${new URL(settings.endpoint!).host}` : "Falta crear la clave de firma del proveedor.";

  return (
    <>
      <FiscalList title="Factura electrónica" hint="Crea el archivo estructurado de cada recibo y, si conectas un proveedor autorizado de tu país, se lo envía." empty="">
        {[<FiscalRow key="settings" icon={<FileCheck2 size={15} />} title={settings.enabled ? formats[settings.format] : "Factura electrónica"} detail={detail} badge={settings.enabled ? "Activada" : null} onEdit={() => setEditing(true)} />]}
      </FiscalList>
      {editing && (
        <ElectronicInvoicingModal
          settings={settings}
          onClose={() => setEditing(false)}
          onSave={async (payload) => { setSettings(await actions.saveElectronicInvoicing(payload)); setEditing(false); notify("Ajustes de factura electrónica guardados"); }}
          onRotate={async () => {
            const secret = await actions.rotateElectronicInvoicingSecret();
            setSettings(await actions.electronicInvoicing());
            return secret;
          }}
        />
      )}
    </>
  );
}

function ElectronicInvoicingModal({ settings, onClose, onSave, onRotate }: { settings: ElectronicInvoicingSettings; onClose: () => void; onSave: (payload: ElectronicInvoicingPayload) => Promise<void>; onRotate: () => Promise<string> }) {
  const [delivery, setDelivery] = useState(settings.delivery);
  const [secret, setSecret] = useState("");
  const [confirming, setConfirming] = useState(false);
  const [rotating, setRotating] = useState(false);
  const [rotateError, setRotateError] = useState("");

  const rotate = async () => {
    setRotating(true);
    setRotateError("");
    try {
      setSecret(await onRotate());
      setConfirming(false);
    } catch (caught) {
      setRotateError(apiErrorMessage(caught, "No se pudo crear la clave."));
    } finally {
      setRotating(false);
    }
  };

  return (
    <FiscalModal
      eyebrow="FACTURA ELECTRÓNICA"
      title="Emisión y envío"
      hint="Confirma con tu asesor el formato y el proveedor que exige tu país."
      icon={<FileCheck2 size={21} />}
      wide
      onClose={onClose}
      onSave={(form) => onSave({
        enabled: form.get("enabled") === "on",
        format: value(form, "format") as ElectronicInvoicingPayload["format"],
        delivery,
        endpoint: delivery === "api" ? value(form, "endpoint") : null,
        ...(value(form, "token") ? { token: value(form, "token") } : {}),
        auto_issue: form.get("auto_issue") === "on",
        credit_series: value(form, "credit_series"),
        exemption_reason: value(form, "exemption_reason") || null,
        require_customer_id: form.get("require_customer_id") === "on",
        electronic_address: value(form, "electronic_address").toUpperCase() || null,
      })}
    >
      <div className="billing-section billing-form">
        <label className="fiscal-check billing-wide"><input type="checkbox" name="enabled" defaultChecked={settings.enabled} /> Emitir facturas electrónicas</label>
        <div className="field-group">
          <label htmlFor="einv-format">Formato</label>
          <select id="einv-format" name="format" defaultValue={settings.format}>{Object.entries(formats).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select>
          <small>El general admite varios impuestos por concepto.</small>
        </div>
        <div className="field-group">
          <label htmlFor="einv-series">Serie de las notas de crédito</label>
          <input id="einv-series" name="credit_series" defaultValue={settings.credit_series} maxLength={12} pattern="[A-Za-z0-9]+" title="Solo letras y números" required />
        </div>
        <div className="field-group">
          <label htmlFor="einv-address">Dirección electrónica del emisor</label>
          <input id="einv-address" name="electronic_address" defaultValue={settings.electronic_address ?? ""} maxLength={80} pattern="[A-Za-z0-9]{2,4}:\S+" title="Esquema, dos puntos e identificador" placeholder="0088:5790000436101" />
          <small>Solo si tu país o Peppol la exigen.</small>
        </div>
        <div className="field-group">
          <label htmlFor="einv-exemption">Motivo de exención habitual</label>
          <input id="einv-exemption" name="exemption_reason" defaultValue={settings.exemption_reason ?? ""} maxLength={300} />
          <small>Se usa si el perfil de impuestos no tiene nota legal.</small>
        </div>
        <label className="fiscal-check billing-wide"><input type="checkbox" name="require_customer_id" defaultChecked={settings.require_customer_id} /> Exigir la identificación del inquilino</label>
        <label className="fiscal-check billing-wide"><input type="checkbox" name="auto_issue" defaultChecked={settings.auto_issue} /> Emitir cada día la factura de los recibos nuevos</label>
      </div>
      <div className="billing-section billing-form">
        <h3>Presentación</h3>
        <div className="field-group billing-wide">
          <label htmlFor="einv-delivery">Cómo se presentan los documentos</label>
          <select id="einv-delivery" value={delivery} onChange={(event) => setDelivery(event.target.value as ElectronicInvoicingPayload["delivery"])}>
            <option value="manual">Los descargo y los presento yo</option>
            <option value="api">Los envía Rentora a un proveedor</option>
          </select>
          <small>{delivery === "manual" ? "Después podrás anotar el resultado y el número oficial en cada documento." : "El proveedor firma y presenta el documento. Debe aceptar el formato de envío de Rentora, descrito en docs/ELECTRONIC_INVOICING.md."}</small>
        </div>
        {delivery === "api" && (
          <>
            <div className="field-group billing-wide"><label htmlFor="einv-endpoint">Dirección del proveedor</label><input id="einv-endpoint" name="endpoint" type="url" defaultValue={settings.endpoint ?? ""} maxLength={500} placeholder="https://" required /></div>
            <div className="field-group billing-wide"><label htmlFor="einv-token">Clave de acceso del proveedor</label><input id="einv-token" name="token" type="password" maxLength={2000} autoComplete="new-password" placeholder={settings.token_configured ? "Guardada. Escribe otra para cambiarla" : ""} /><small>Si cambias de proveedor, vuelve a escribirla.</small></div>
            <div className="field-group billing-wide"><label htmlFor="einv-callback">Dirección para recibir respuestas</label><input id="einv-callback" value={settings.callback_url} readOnly onFocus={(event) => event.currentTarget.select()} /></div>
            <div className="billing-wide">
              {rotateError && <div className="auth-error" role="alert">{rotateError}</div>}
              {secret ? (
                <><p className="two-factor-text">Copia ahora la clave de firma y entrégala al proveedor. <strong>No se volverá a mostrar.</strong></p><code className="two-factor-secret">{secret}</code></>
              ) : confirming ? (
                <div className="billing-confirm"><p>La clave actual dejará de valer y el proveedor rechazará los envíos hasta que tenga la nueva.</p><div className="billing-confirm-actions"><button type="button" className="btn-cancel" onClick={() => setConfirming(false)}>Volver</button><button type="button" className="btn-save-property billing-danger" disabled={rotating} onClick={() => void rotate()}>Crear otra clave</button></div></div>
              ) : (
                <button type="button" className="btn-cancel" disabled={rotating} onClick={() => settings.secret_configured ? setConfirming(true) : void rotate()}>{rotating ? <LoaderCircle className="spin" size={15} /> : <KeyRound size={15} />} {settings.secret_configured ? "Cambiar la clave de firma" : "Crear la clave de firma"}</button>
              )}
            </div>
          </>
        )}
      </div>
    </FiscalModal>
  );
}

type InvoiceSectionProps = {
  invoice: ApiInvoice;
  enabled: boolean;
  canIssue: boolean;
  fiscal: FiscalActions;
  onChanged: () => Promise<void>;
};

/** Facturas y notas de crédito de un recibo, con las acciones que admite cada una. */
export function InvoiceElectronicSection({ invoice, enabled, canIssue, fiscal, onChanged }: InvoiceSectionProps) {
  const [working, setWorking] = useState<string | null>(null);
  const [error, setError] = useState("");
  const [form, setForm] = useState<{ kind: "credit" | "result"; document: ElectronicDocument; lines?: CreditableLine[] } | null>(null);
  const [mode, setMode] = useState<CreditNotePayload["mode"]>("full");
  const [result, setResult] = useState<"accepted" | "rejected">("accepted");
  const documents = invoice.electronic_documents ?? [];
  const rejected = documents.some((document) => document.type === "invoice" && document.status === "rejected");
  const pending = invoice.status !== "cancelled" && (invoice.lines ?? []).some((line) => !line.electronic_document_id && line.type !== "late_fee");
  if (!enabled && documents.length === 0) return null;

  const run = async (key: string, action: () => Promise<unknown>, reload = true) => {
    setWorking(key);
    setError("");
    try {
      await action();
      if (reload) { await onChanged(); setForm(null); }
    } catch (caught) {
      setError(apiErrorMessage(caught, "No se pudo completar la operación."));
    } finally {
      setWorking(null);
    }
  };
  const openCredit = (document: ElectronicDocument) => run(`open:${document.id}`, async () => {
    const lines = await fiscal.creditableLines(document.id);
    setMode("full");
    setForm({ kind: "credit", document, lines });
  }, false);

  const submitCredit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!form?.lines) return;
    const data = new FormData(event.currentTarget);
    const lines = form.lines.map((line) => ({ line_id: line.line_id, base_minor: Math.round(Number(data.get(`line:${line.line_id}`) || 0) * 100) })).filter((line) => line.base_minor > 0);
    if (mode === "partial" && lines.length === 0) { setError("Indica qué importe rectificas."); return; }
    void run("credit", () => fiscal.creditElectronicDocument(form.document.id, { mode, reason: value(data, "reason"), ...(mode === "partial" ? { lines } : {}) }));
  };
  const submitResult = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!form) return;
    const data = new FormData(event.currentTarget);
    void run("result", () => fiscal.recordElectronicResult(form.document.id, { status: result, official_id: value(data, "official_id") || null, verification_url: value(data, "verification_url") || null, message: value(data, "message") || null }));
  };

  return (
    <div className="billing-section">
      <h3>Factura electrónica</h3>
      {error && <div className="auth-error" role="alert">{error}</div>}
      {documents.length === 0 && <p className="billing-empty">Este recibo aún no tiene factura electrónica.</p>}
      <ul className="einv-list">
        {documents.map((document) => (
          <li key={document.id}>
            <div className="einv-head"><strong>{documentName(document)} {document.code}</strong><StatusBadge status={document.status} /><b>{formatMoney(document.type === "credit_note" ? -document.total_minor : document.total_minor, document.currency)}</b></div>
            <p>{formatDate(document.issued_at)}{document.reason ? `. ${document.reason}` : ""}</p>
            {document.official_id && <p>Número oficial: <span className="einv-code">{document.official_id}</span>{document.verification_url && <>. <a href={document.verification_url} target="_blank" rel="noreferrer">Comprobar</a></>}</p>}
            {document.message && <p className={document.status === "rejected" || document.status === "failed" ? "text-danger" : ""}>{document.message}</p>}
            <div className="einv-actions">
              <button type="button" className="link-button" disabled={working !== null} onClick={() => void run(`pdf:${document.id}`, () => fiscal.downloadElectronicDocument(document, "pdf"), false)}><FileText size={14} /> PDF</button>
              <button type="button" className="link-button" disabled={working !== null} onClick={() => void run(`xml:${document.id}`, () => fiscal.downloadElectronicDocument(document, "xml"), false)}><FileCode2 size={14} /> XML</button>
              {canIssue && ["issued", "sent", "failed"].includes(document.status) && <button type="button" className="link-button" disabled={working !== null} onClick={() => { setError(""); setResult("accepted"); setForm({ kind: "result", document }); }}><Check size={14} /> Anotar resultado</button>}
              {canIssue && (document.status === "rejected" || document.status === "failed") && <button type="button" className="link-button" disabled={working !== null} onClick={() => void run(`retry:${document.id}`, () => fiscal.retryElectronicDocument(document.id))}><RefreshCw size={14} /> {document.status === "rejected" ? "Emitir corregida" : "Reintentar"}</button>}
              {canIssue && document.type === "invoice" && document.status !== "rejected" && <button type="button" className="link-button" disabled={working !== null} onClick={() => void openCredit(document)}>{working === `open:${document.id}` ? <LoaderCircle className="spin" size={14} /> : <Undo2 size={14} />} Rectificar</button>}
            </div>
          </li>
        ))}
      </ul>

      {form?.kind === "credit" && (form.lines?.length ? (
        <form className="billing-confirm" onSubmit={submitCredit}>
          <p>Se emitirá una nota de crédito sobre {form.document.code}. No se puede deshacer.</p>
          <div className="field-group">
            <label htmlFor="credit-mode">Qué quieres hacer</label>
            <select id="credit-mode" value={mode} onChange={(event) => setMode(event.target.value as CreditNotePayload["mode"])}>
              <option value="full">Anular todo lo facturado</option>
              <option value="partial">Descontar una parte</option>
              <option value="replace">Corregir datos: anularla y emitir otra igual</option>
            </select>
            <small>{mode === "replace" ? "La nueva usará los datos actuales del emisor y del inquilino. La deuda no cambia." : "El importe se descuenta también del recibo."}</small>
          </div>
          {mode === "partial" && form.lines.map((line) => (
            <div className="field-group" key={line.line_id}>
              <label htmlFor={`credit-${line.line_id}`}>{line.description}, sin impuestos</label>
              <input id={`credit-${line.line_id}`} name={`line:${line.line_id}`} type="number" min="0" max={line.base_minor / 100} step={amountStep(invoice.currency)} placeholder={`Máximo ${formatMoney(line.base_minor, invoice.currency)}`} />
            </div>
          ))}
          <div className="field-group"><label htmlFor="credit-reason">Motivo</label><input id="credit-reason" name="reason" minLength={3} maxLength={300} required /></div>
          <div className="billing-confirm-actions"><button type="button" className="btn-cancel" onClick={() => setForm(null)}>Volver</button><button className="btn-save-property billing-danger" disabled={working !== null}>{working === "credit" ? <LoaderCircle className="spin" size={16} /> : <Undo2 size={16} />} Emitir nota</button></div>
        </form>
      ) : <p className="billing-empty">La factura {form.document.code} ya está rectificada por completo.</p>)}

      {form?.kind === "result" && (
        <form className="billing-confirm einv-result" onSubmit={submitResult}>
          <p>Anota lo que respondió la administración a {form.document.code}. El resultado no se puede cambiar después.</p>
          <div className="field-group"><label htmlFor="result-status">Resultado</label><select id="result-status" value={result} onChange={(event) => setResult(event.target.value as "accepted" | "rejected")}><option value="accepted">Aceptada</option><option value="rejected">Rechazada</option></select></div>
          {result === "accepted" ? (
            <><div className="field-group"><label htmlFor="result-id">Número o código oficial</label><input id="result-id" name="official_id" maxLength={200} /></div><div className="field-group"><label htmlFor="result-url">Enlace de comprobación</label><input id="result-url" name="verification_url" type="url" maxLength={1000} /></div></>
          ) : <div className="field-group"><label htmlFor="result-message">Motivo del rechazo</label><input id="result-message" name="message" maxLength={1000} required /></div>}
          <div className="billing-confirm-actions"><button type="button" className="btn-cancel" onClick={() => setForm(null)}>Volver</button><button className="btn-save-property" disabled={working !== null}>{working === "result" ? <LoaderCircle className="spin" size={16} /> : <Check size={16} />} Guardar resultado</button></div>
        </form>
      )}

      {enabled && canIssue && pending && !rejected && !form && (
        <button type="button" className="btn-save-property einv-issue" disabled={working !== null} onClick={() => void run("issue", () => fiscal.issueElectronicDocument(invoice.id))}>{working === "issue" ? <LoaderCircle className="spin" size={16} /> : <Send size={16} />} {documents.length ? "Facturar los cargos nuevos" : "Emitir factura electrónica"}</button>
      )}
    </div>
  );
}

/** Reportes: estado de todos los documentos y emisión de los recibos pendientes. */
export function ElectronicDocumentsPanel({ user, enabled, fiscal, onChanged }: { user: AuthUser; enabled: boolean; fiscal: FiscalActions; onChanged: () => Promise<void> }) {
  const [filter, setFilter] = useState<{ status: string; page: number }>({ status: "", page: 1 });
  const [version, setVersion] = useState(0);
  const [loaded, setLoaded] = useState<ElectronicDocumentPage | null>(null);
  const [error, setError] = useState("");
  const [issuing, setIssuing] = useState(false);
  const [outcome, setOutcome] = useState<{ issued: number; blocked: { code: string; reason: string }[] } | null>(null);

  useEffect(() => {
    if (user.role === "tenant") return;
    let active = true;
    fiscal.electronicDocuments(filter.page, filter.status)
      .then((page) => { if (active) { setLoaded(page); setError(""); } })
      .catch((caught) => active && setError(apiErrorMessage(caught, "No se pudieron cargar las facturas electrónicas.")));
    return () => { active = false; };
  }, [fiscal, filter, version, user.role]);

  if (user.role === "tenant" || (!enabled && !loaded?.total && !filter.status)) return null;

  const issue = async () => {
    setIssuing(true);
    setError("");
    try {
      setOutcome(await fiscal.issuePendingDocuments());
      setVersion((current) => current + 1);
      await onChanged();
    } catch (caught) {
      setError(apiErrorMessage(caught, "No se pudieron emitir las facturas."));
    } finally {
      setIssuing(false);
    }
  };

  return (
    <article className="content-card report-property-analysis">
      <div className="section-head">
        <div><h3>Facturas electrónicas</h3><small className="statement-hint">Para rectificar o reenviar una, abre su recibo en Cobros.</small></div>
        <div className="statement-controls">
          <label>Estado<select value={filter.status} onChange={(event) => setFilter({ status: event.target.value, page: 1 })}><option value="">Todos</option>{Object.entries(statuses).map(([key, { label }]) => <option key={key} value={key}>{label}</option>)}</select></label>
          {loaded?.can_issue && <button type="button" className="btn-outline-finance" disabled={issuing || loaded.pending_invoices === 0} onClick={() => void issue()}>{issuing ? <LoaderCircle className="spin" size={15} /> : <Send size={15} />} {loaded.pending_invoices ? `Emitir ${loaded.pending_invoices} ${loaded.pending_invoices === 1 ? "pendiente" : "pendientes"}` : "Sin pendientes"}</button>}
        </div>
      </div>
      {error && <div className="table-action-error">{error}</div>}
      {outcome && outcome.issued > 0 && <div className="table-action-success">{outcome.issued === 1 ? "Se emitió 1 factura." : `Se emitieron ${outcome.issued} facturas.`}</div>}
      {outcome && outcome.blocked.length > 0 && <div className="table-action-error"><strong>{outcome.blocked.length === 1 ? "Un recibo no se pudo facturar:" : `${outcome.blocked.length} recibos no se pudieron facturar:`}</strong><ul className="einv-blocked">{outcome.blocked.map((item) => <li key={item.code}>{item.code}: {item.reason}</li>)}</ul></div>}
      {!loaded ? (!error && <div className="table-empty compact"><LoaderCircle className="spin" size={20} /></div>) : loaded.data.length === 0 ? <div className="table-empty compact"><FileCheck2 size={24} /><strong>{filter.status ? "No hay documentos con este estado" : "Aún no hay facturas electrónicas"}</strong></div> : (
        <div className="report-property-table-wrap">
          <table className="report-property-table overdue-table" aria-label="Facturas electrónicas">
            <thead><tr><th scope="col">Documento</th><th scope="col">Fecha</th><th scope="col">Estado</th><th scope="col">Total</th></tr></thead>
            <tbody>{loaded.data.map((document) => (
              <tr key={document.id}>
                <td className="report-property-name"><strong>{documentName(document)} {document.code}</strong><small>{[document.invoice?.lease?.tenant?.name, document.invoice && document.invoice.code !== document.code ? `recibo ${document.invoice.code}` : null].filter(Boolean).join(", ")}</small></td>
                <td>{formatDate(document.issued_at)}</td>
                <td><StatusBadge status={document.status} />{document.message && <small className="einv-message">{document.message}</small>}</td>
                <td>{formatMoney(document.type === "credit_note" ? -document.total_minor : document.total_minor, document.currency)}</td>
              </tr>
            ))}</tbody>
          </table>
          {loaded.last_page > 1 && <div className="table-foot"><span>Página {loaded.current_page} de {loaded.last_page}</span><div><button type="button" disabled={loaded.current_page === 1} onClick={() => setFilter((current) => ({ ...current, page: current.page - 1 }))}>Anterior</button><button type="button" disabled={loaded.current_page === loaded.last_page} onClick={() => setFilter((current) => ({ ...current, page: current.page + 1 }))}>Siguiente</button></div></div>}
        </div>
      )}
    </article>
  );
}
