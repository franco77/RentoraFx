"use client";

import { ChangeEvent, FormEvent, useRef, useState } from "react";
import { KeyRound, LoaderCircle, Save, UserRound, X } from "lucide-react";
import { ApiError } from "./api";
import ProfileAvatar from "./ProfileAvatar";
import type { AccountProfilePayload, AuthUser } from "./api";

type AccountProfileModalProps = {
  user: AuthUser;
  onClose: () => void;
  onSubmit: (payload: AccountProfilePayload) => Promise<void>;
  onChangePassword: () => void;
  onOpenTwoFactor: () => void;
};

export default function AccountProfileModal({ user, onClose, onSubmit, onChangePassword, onOpenTwoFactor }: AccountProfileModalProps) {
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");
  const [avatarDataUrl, setAvatarDataUrl] = useState<string | null>(user.avatar_data_url ?? null);
  const avatarInput = useRef<HTMLInputElement>(null);
  const selectAvatar = (event: ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0];
    if (!file) return;
    if (file.size > 2 * 1024 * 1024) { setError("La foto no puede superar 2 MB."); return; }
    const reader = new FileReader();
    reader.onload = () => { setAvatarDataUrl(String(reader.result)); setError(""); };
    reader.onerror = () => setError("No se pudo leer la imagen seleccionada.");
    reader.readAsDataURL(file);
  };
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
        avatar_data_url: avatarDataUrl,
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
        <div className="profile-avatar-editor field-span-3"><ProfileAvatar name={user.name} avatarDataUrl={avatarDataUrl} className="profile-avatar-large" /><div><strong>Foto de perfil</strong><small>PNG, JPG o WebP · Máximo 2 MB</small><div><input ref={avatarInput} type="file" accept="image/png,image/jpeg,image/webp" hidden onChange={selectAvatar} /><button type="button" onClick={() => avatarInput.current?.click()}>Subir foto</button>{avatarDataUrl && <button type="button" className="profile-avatar-remove" onClick={() => setAvatarDataUrl(null)}>Usar avatar</button>}</div></div></div>
        <div className="field-group field-span-2"><label htmlFor="account-name">Nombre completo</label><input id="account-name" name="name" maxLength={160} defaultValue={user.name} required /></div>
        <div className="field-group field-span-2"><label htmlFor="account-email">Correo electrónico</label><input id="account-email" name="email" type="email" maxLength={160} defaultValue={user.email} required autoComplete="email" /></div>
        <div className="field-group field-span-2"><label htmlFor="account-phone">Teléfono</label><input id="account-phone" name="phone" maxLength={50} defaultValue={user.phone ?? ""} placeholder="Opcional" autoComplete="tel" /></div>
      </div>
      <div className="account-security-callout"><KeyRound size={17} /><div><strong>Seguridad de la cuenta</strong><small>Verificación en dos pasos: {user.two_factor_enabled ? "activa" : "sin activar"}.</small></div><div className="account-security-actions"><button type="button" onClick={onChangePassword}>Cambiar contraseña</button><button type="button" onClick={onOpenTwoFactor}>Verificación en dos pasos</button></div></div>
      <div className="property-modal-actions"><button className="btn-cancel" type="button" onClick={onClose}>Cancelar</button><button className="btn-save-property" disabled={saving}>{saving ? <LoaderCircle className="spin" size={17} /> : <Save size={17} />}{saving ? "Guardando…" : "Guardar perfil"}</button></div>
    </form>
  </div>;
}
