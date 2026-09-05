"use client";

import { FormEvent, useState } from "react";
import { KeyRound, LoaderCircle, Save, UsersRound, X } from "lucide-react";

type AccessFormModalProps = {
  mode: "invitation" | "api_key";
  onClose: () => void;
  onSubmit: (payload: { name: string; email?: string; role?: "owner" | "tenant"; scope?: "read" | "read_write" }) => Promise<void>;
};

export default function AccessFormModal({ mode, onClose, onSubmit }: AccessFormModalProps) {
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState("");
  const isApiKey = mode === "api_key";

  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setSubmitting(true);
    setError("");
    try {
      await onSubmit({
        name: String(form.get("name") ?? "").trim(),
        ...(isApiKey
          ? { scope: String(form.get("scope")) as "read" | "read_write" }
          : { email: String(form.get("email") ?? "").trim(), role: String(form.get("role")) as "owner" | "tenant" }),
      });
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "No se pudo completar la operación. Inténtalo de nuevo.");
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="modal-shell" role="dialog" aria-modal="true" aria-labelledby="access-form-title">
      <button className="app-modal-backdrop" onClick={onClose} aria-label="Cerrar formulario" />
      <form className="property-modal" onSubmit={submit}>
        <div className="property-modal-head">
          <div className="property-modal-icon">{isApiKey ? <KeyRound size={21} /> : <UsersRound size={21} />}</div>
          <div>
            <span>{isApiKey ? "INTEGRACIÓN EXTERNA" : "NUEVO ACCESO"}</span>
            <h2 id="access-form-title">{isApiKey ? "Crear clave API" : "Invitar usuario"}</h2>
            <p>{isApiKey ? "La clave se mostrará una única vez al finalizar." : "La persona recibirá un enlace para activar su cuenta."}</p>
          </div>
          <button type="button" onClick={onClose} aria-label="Cerrar"><X size={19} /></button>
        </div>
        <div className="property-form-grid">
          {error && <div className="auth-error property-form-error field-span-3">{error}</div>}
          <div className="field-group field-span-3">
            <label htmlFor="access-name">{isApiKey ? "Nombre de la integración" : "Nombre completo"}</label>
            <input id="access-name" name="name" required maxLength={isApiKey ? 100 : 160} autoFocus placeholder={isApiKey ? "Ej.: App móvil Rentora" : "Nombre de la persona"} />
          </div>
          {isApiKey ? (
            <div className="field-group field-span-3">
              <label htmlFor="access-scope">Permisos</label>
              <select id="access-scope" name="scope" defaultValue="read">
                <option value="read">Solo lectura — consultar información</option>
                <option value="read_write">Lectura y escritura — crear y actualizar información</option>
              </select>
              <small>Usa solo lectura siempre que la integración no necesite modificar registros.</small>
            </div>
          ) : <>
            <div className="field-group field-span-2">
              <label htmlFor="access-email">Correo electrónico</label>
              <input id="access-email" name="email" type="email" required maxLength={160} placeholder="persona@empresa.com" />
            </div>
            <div className="field-group">
              <label htmlFor="access-role">Rol</label>
              <select id="access-role" name="role" defaultValue="tenant">
                <option value="tenant">Inquilino</option>
                <option value="owner">Propietario</option>
              </select>
            </div>
          </>}
        </div>
        <div className="property-modal-actions">
          <button type="button" className="btn-cancel" onClick={onClose}>Cancelar</button>
          <button type="submit" className="btn-save-property" disabled={submitting}>
            {submitting ? <LoaderCircle className="spin" size={17} /> : <Save size={17} />}
            {submitting ? "Guardando…" : isApiKey ? "Crear clave" : "Enviar invitación"}
          </button>
        </div>
      </form>
    </div>
  );
}
