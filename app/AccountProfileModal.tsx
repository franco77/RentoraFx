"use client";

import { FormEvent, useState } from "react";
import { KeyRound, LoaderCircle, Save, UserRound, X } from "lucide-react";
import { ApiError } from "./api";
import type { AccountProfilePayload, AuthUser } from "./api";

type AccountProfileModalProps = {
  user: AuthUser;
  onClose: () => void;
  onSubmit: (payload: AccountProfilePayload) => Promise<void>;
  onChangePassword: () => void;
};

export default function AccountProfileModal({ user, onClose, onSubmit, onChangePassword }: AccountProfileModalProps) {
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");
  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setSaving(true);
    setError("");
    try {
      await onSubmit({
        name: String(form.get("name") ?? "").trim(),
        email: String(form.get("email") ?? "").trim(),
        phone: String(form.get("phone") ?? "").trim() || undefined,
      });
      onClose();
    } catch (caught) {
      const validation = caught instanceof ApiError && caught.body.errors ? Object.values(caught.body.errors).flat()[0] : null;
      setError(validation ?? (caught instanceof Error ? caught.message : "No se pudo actualizar tu perfil."));
    } finally {
      setSaving(false);
    }
  };

  return <div className="modal-shell" role="dialog" aria-modal="true" aria-labelledby="account-profile-title">
    <button className="app-modal-backdrop" type="button" onClick={onClose} aria-label="Cerrar" />
    <form className="property-modal account-profile-modal" onSubmit={submit}>
      <div className="property-modal-head">
        <div className="property-modal-icon"><UserRound size={21} /></div>
        <div><span>MI CUENTA</span><h2 id="account-profile-title">Editar mi perfil</h2><p>Estos datos pertenecen a tu cuenta personal, no a la empresa.</p></div>
        <button type="button" onClick={onClose} aria-label="Cerrar"><X size={19} /></button>
      </div>
      {error && <div className="auth-error property-form-error">{error}</div>}
      <div className="property-form-grid">
        <div className="field-group field-span-2"><label htmlFor="account-name">Nombre completo</label><input id="account-name" name="name" maxLength={160} defaultValue={user.name} required /></div>
        <div className="field-group field-span-2"><label htmlFor="account-email">Correo electrónico</label><input id="account-email" name="email" type="email" maxLength={160} defaultValue={user.email} required autoComplete="email" /></div>
        <div className="field-group field-span-2"><label htmlFor="account-phone">Teléfono</label><input id="account-phone" name="phone" maxLength={50} defaultValue={user.phone ?? ""} placeholder="Opcional" autoComplete="tel" /></div>
      </div>
      <div className="account-security-callout"><KeyRound size={17} /><div><strong>Seguridad de la cuenta</strong><small>La contraseña se gestiona por separado y requiere confirmar la contraseña actual.</small></div><button type="button" onClick={onChangePassword}>Cambiar contraseña</button></div>
      <div className="property-modal-actions"><button className="btn-cancel" type="button" onClick={onClose}>Cancelar</button><button className="btn-save-property" disabled={saving}>{saving ? <LoaderCircle className="spin" size={17} /> : <Save size={17} />}{saving ? "Guardando…" : "Guardar perfil"}</button></div>
    </form>
  </div>;
}
