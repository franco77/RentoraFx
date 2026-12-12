"use client";

import { ChangeEvent, FormEvent, useState } from "react";
import { Download, FileUp, LoaderCircle, MessageSquareText, Save, Send, X } from "lucide-react";
import { ApiError } from "./api";
import type { ApiSupplier, ApiTicket, TicketUpdatePayload } from "./api";

type TicketDetailModalProps = {
  ticket: ApiTicket;
  suppliers: ApiSupplier[];
  isManager: boolean;
  currency: string;
  onClose: () => void;
  onUpdate: (payload: TicketUpdatePayload) => Promise<void>;
  onMessage: (body: string, internal: boolean) => Promise<void>;
  onUploadEvidence: (file: File) => Promise<void>;
  onDownloadEvidence: (document: NonNullable<ApiTicket["documents"]>[number]) => Promise<void>;
};

const statusLabel = { open: "Abierto", in_progress: "En proceso", resolved: "Resuelto", closed: "Cerrado" };
const priorityLabel = { low: "Baja", medium: "Media", high: "Alta", urgent: "Urgente" };

export default function TicketDetailModal({ ticket, suppliers, isManager, currency, onClose, onUpdate, onMessage, onUploadEvidence, onDownloadEvidence }: TicketDetailModalProps) {
  const [saving, setSaving] = useState(false);
  const [sending, setSending] = useState(false);
  const [error, setError] = useState("");
  const [status, setStatus] = useState(ticket.status);
  const [type, setType] = useState(ticket.type);
  const [priority, setPriority] = useState(ticket.priority);
  const [internal, setInternal] = useState(false);
  const [providerName, setProviderName] = useState(ticket.provider_name ?? "");
  const [supplierId, setSupplierId] = useState(ticket.supplier?.id ?? "");
  const [providerPhone, setProviderPhone] = useState(ticket.provider_phone ?? "");
  const [providerEmail, setProviderEmail] = useState(ticket.provider_email ?? "");
  const [budget, setBudget] = useState(ticket.budget_minor ? String(ticket.budget_minor / 100) : "");
  const [actualCost, setActualCost] = useState(ticket.actual_cost_minor ? String(ticket.actual_cost_minor / 100) : "");
  const [resolutionNotes, setResolutionNotes] = useState(ticket.resolution_notes ?? "");
  const [createExpense, setCreateExpense] = useState(false);
  const [uploading, setUploading] = useState(false);

  const selectSupplier = (nextSupplierId: string) => {
    setSupplierId(nextSupplierId);
    const supplier = suppliers.find((candidate) => candidate.id === nextSupplierId);
    if (!supplier) return;
    setProviderName(supplier.name);
    setProviderPhone(supplier.phone ?? "");
    setProviderEmail(supplier.email ?? "");
  };

  const update = async () => {
    setSaving(true); setError("");
    const toMinor = (value: string) => value.trim() ? Math.round(Number(value.replace(",", ".")) * 100) : undefined;
    try {
      await onUpdate({
        type,
        status,
        priority,
        supplier_id: supplierId || null,
        provider_name: providerName.trim() || undefined,
        provider_phone: providerPhone.trim() || undefined,
        provider_email: providerEmail.trim() || undefined,
        budget_minor: toMinor(budget),
        actual_cost_minor: toMinor(actualCost),
        resolution_notes: resolutionNotes.trim() || undefined,
        create_expense: createExpense,
      });
    } catch (caught) { setError(caught instanceof Error ? caught.message : "No se pudo actualizar el ticket."); } finally { setSaving(false); }
  };
  const send = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const formData = new FormData(event.currentTarget);
    const body = String(formData.get("body") ?? "").trim();
    if (!body) return;
    setSending(true); setError("");
    const replyForm = event.currentTarget;
    try { await onMessage(body, internal); replyForm.reset(); setInternal(false); } catch (caught) { setError(caught instanceof ApiError ? caught.message : "No se pudo enviar el mensaje."); } finally { setSending(false); }
  };
  const uploadEvidence = async (event: ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0];
    if (!file) return;
    setUploading(true); setError("");
    try { await onUploadEvidence(file); onClose(); } catch (caught) { setError(caught instanceof Error ? caught.message : "No se pudo cargar la evidencia."); } finally { setUploading(false); }
  };
  const formatMoney = (amount?: number | null) => new Intl.NumberFormat("es-ES", { style: "currency", currency }).format((amount ?? 0) / 100);

  return (
    <div className="modal-shell" role="dialog" aria-modal="true" aria-labelledby="ticket-detail-title">
      <button className="app-modal-backdrop" onClick={onClose} aria-label="Cerrar ticket" />
      <section className="property-modal ticket-detail-modal">
        <div className="property-modal-head"><div className="property-modal-icon"><MessageSquareText size={21} /></div><div><span>{ticket.code} · {ticket.type}</span><h2 id="ticket-detail-title">{ticket.subject}</h2><p>{ticket.property.name} · {ticket.tenant.name}</p></div><button type="button" onClick={onClose} aria-label="Cerrar"><X size={19} /></button></div>
        {error && <div className="auth-error property-form-error">{error}</div>}
        <div className="ticket-detail-body">
          <div className="ticket-description"><strong>Descripción</strong><p>{ticket.description}</p></div>
          {isManager && <div className="ticket-controls"><label>Tipo<select value={type} onChange={(event) => setType(event.target.value as ApiTicket["type"])}><option value="maintenance">Mantenimiento</option><option value="complaint">Queja</option><option value="suggestion">Sugerencia</option><option value="general">Consulta general</option></select></label><label>Estado<select value={status} onChange={(event) => setStatus(event.target.value as ApiTicket["status"])}>{Object.entries(statusLabel).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></label><label>Prioridad<select value={priority} onChange={(event) => setPriority(event.target.value as ApiTicket["priority"])}>{Object.entries(priorityLabel).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></label>{type === "maintenance" && <><label>Proveedor registrado<select value={supplierId} onChange={(event) => selectSupplier(event.target.value)}><option value="">Proveedor no registrado</option>{suppliers.filter((supplier) => supplier.active || supplier.id === ticket.supplier?.id).map((supplier) => <option value={supplier.id} key={supplier.id}>{supplier.name}{supplier.category ? ` · ${supplier.category}` : ""}</option>)}</select></label><label>Proveedor<input value={providerName} onChange={(event) => { setProviderName(event.target.value); setSupplierId(""); }} maxLength={160} placeholder="Empresa o profesional" /></label><label>Teléfono proveedor<input value={providerPhone} onChange={(event) => { setProviderPhone(event.target.value); setSupplierId(""); }} maxLength={50} /></label><label>Email proveedor<input value={providerEmail} onChange={(event) => { setProviderEmail(event.target.value); setSupplierId(""); }} type="email" maxLength={160} /></label><label>Presupuesto ({currency})<input value={budget} onChange={(event) => setBudget(event.target.value)} type="number" min="0" step="0.01" /></label><label>Coste final ({currency})<input value={actualCost} onChange={(event) => setActualCost(event.target.value)} type="number" min="0" step="0.01" /></label><label className="field-span-2">Resolución<textarea value={resolutionNotes} onChange={(event) => setResolutionNotes(event.target.value)} rows={3} maxLength={5000} placeholder="Trabajo realizado y observaciones" /></label>{status === "closed" && <label className="ticket-internal field-span-2"><input type="checkbox" checked={createExpense} onChange={(event) => setCreateExpense(event.target.checked)} /> Registrar o actualizar el gasto de mantenimiento al cerrar</label>}</>}<button className="btn-save-property" onClick={() => void update()} disabled={saving}>{saving ? <LoaderCircle className="spin" size={16} /> : <Save size={16} />}Guardar</button></div>}
          {isManager && type !== "maintenance" && <p className="ticket-maintenance-hint">Cambia el tipo a “Mantenimiento” para registrar proveedor, presupuesto, evidencias y gasto.</p>}
          {(type === "maintenance" || !isManager) && <div className="ticket-evidence"><div><strong>{isManager ? "Proveedor y coste" : "Fotos y documentos"}</strong><p>{!isManager ? "Adjunta fotos o PDF para explicar mejor el problema." : ticket.expense ? `Gasto registrado: ${formatMoney(ticket.expense.amount_minor)}` : ticket.budget_minor ? `Presupuesto: ${formatMoney(ticket.budget_minor)}` : "Aún no se ha registrado un presupuesto."}</p></div>{(isManager || ticket.status !== "closed") && <label className="btn-outline-finance evidence-upload">{uploading ? <LoaderCircle className="spin" size={15} /> : <FileUp size={15} />} {isManager ? "Adjuntar evidencia" : "Adjuntar archivo"}<input type="file" accept={isManager ? ".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx" : ".pdf,.jpg,.jpeg,.png,.webp"} onChange={uploadEvidence} disabled={uploading} /></label>}{ticket.documents && ticket.documents.length > 0 && <div className="ticket-evidence-files">{ticket.documents.map((document) => <button type="button" key={document.id} onClick={() => void onDownloadEvidence(document)}><Download size={14} />{document.name}</button>)}</div>}</div>}
          <div className="ticket-thread"><strong>Conversación</strong>{ticket.messages.length === 0 ? <p className="ticket-thread-empty">Aún no hay mensajes en esta incidencia.</p> : ticket.messages.map((message) => <article className={`ticket-message ${message.internal ? "internal" : ""}`} key={message.id}><div><b>{message.author.name}</b>{message.internal && <span>Nota interna</span>}<small>{new Intl.DateTimeFormat("es-ES", { dateStyle: "medium", timeStyle: "short" }).format(new Date(message.created_at))}</small></div><p>{message.body}</p></article>)}</div>
          <form className="ticket-reply" onSubmit={send}><textarea name="body" rows={3} placeholder="Escribe una respuesta…" maxLength={5000} required />{isManager && <label className="ticket-internal"><input type="checkbox" checked={internal} onChange={(event) => setInternal(event.target.checked)} /> Nota interna</label>}<button className="btn-save-property" disabled={sending}>{sending ? <LoaderCircle className="spin" size={16} /> : <Send size={16} />}Enviar mensaje</button></form>
        </div>
      </section>
    </div>
  );
}
