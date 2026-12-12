"use client";

import { FormEvent, useState } from "react";
import { KeyRound, LoaderCircle, Save, X } from "lucide-react";
import { ApiError } from "./api";

export default function ChangePasswordModal({ onClose, onSubmit }: { onClose: () => void; onSubmit: (payload: { current_password: string; password: string; password_confirmation: string }) => Promise<void> }) {
  const [saving, setSaving] = useState(false); const [error, setError] = useState("");
  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault(); const form = new FormData(event.currentTarget); setSaving(true); setError("");
    try { await onSubmit({ current_password: String(form.get("current_password")), password: String(form.get("password")), password_confirmation: String(form.get("password_confirmation")) }); onClose(); }
    catch (caught) { const validation = caught instanceof ApiError && caught.body.errors ? Object.values(caught.body.errors).flat()[0] : null; setError(validation ?? (caught instanceof Error ? caught.message : "No se pudo actualizar la contraseña.")); }
    finally { setSaving(false); }
  };
  return <div className="modal-shell" role="dialog" aria-modal="true" aria-labelledby="password-title"><button className="app-modal-backdrop" type="button" onClick={onClose} aria-label="Cerrar" /><form className="property-modal" onSubmit={submit}><div className="property-modal-head"><div className="property-modal-icon"><KeyRound size={21} /></div><div><span>SEGURIDAD</span><h2 id="password-title">Cambiar contraseña</h2><p>Usa al menos 12 caracteres y no reutilices una contraseña anterior.</p></div><button type="button" onClick={onClose} aria-label="Cerrar"><X size={19} /></button></div>{error && <div className="auth-error property-form-error">{error}</div>}<div className="property-form-grid"><div className="field-group field-span-2"><label htmlFor="current-password">Contraseña actual</label><input id="current-password" name="current_password" type="password" required autoComplete="current-password" /></div><div className="field-group field-span-2"><label htmlFor="new-password">Nueva contraseña</label><input id="new-password" name="password" type="password" minLength={12} required autoComplete="new-password" /></div><div className="field-group field-span-2"><label htmlFor="new-password-confirmation">Confirmar nueva contraseña</label><input id="new-password-confirmation" name="password_confirmation" type="password" minLength={12} required autoComplete="new-password" /></div></div><div className="property-modal-actions"><button className="btn-cancel" type="button" onClick={onClose}>Cancelar</button><button className="btn-save-property" disabled={saving}>{saving ? <LoaderCircle className="spin" size={17} /> : <Save size={17} />}{saving ? "Guardando…" : "Actualizar contraseña"}</button></div></form></div>;
}
