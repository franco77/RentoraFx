"use client";

import { ChangeEvent, FormEvent, useRef, useState } from "react";
import { KeyRound, LoaderCircle, Save, UserRound, X } from "lucide-react";
import { ApiError } from "./api";
import ProfileAvatar from "./ProfileAvatar";
import type { AuthUser, TenantSelfProfilePayload } from "./api";

type TenantSelfProfileModalProps = {
  user: AuthUser;
  onClose: () => void;
  onSubmit: (payload: TenantSelfProfilePayload) => Promise<void>;
  onChangePassword: () => void;
  onOpenTwoFactor: () => void;
};

export default function TenantSelfProfileModal({ user, onClose, onSubmit, onChangePassword, onOpenTwoFactor }: TenantSelfProfileModalProps) {
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");
  const profile = user.tenant_profile;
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
        phone: String(form.get("phone") ?? "").trim(),
        avatar_data_url: avatarDataUrl,
        preferred_channel: String(form.get("preferred_channel") ?? "email") as TenantSelfProfilePayload["preferred_channel"],
        emergency_contact: {
          name: String(form.get("emergency_name") ?? "").trim(),
          phone: String(form.get("emergency_phone") ?? "").trim(),
        },
      });
      onClose();
    } catch (caught) {
      const validation = caught instanceof ApiError && caught.body.errors
        ? Object.values(caught.body.errors).flat()[0]
        : null;
      setError(validation ?? (caught instanceof Error ? caught.message : "No se pudo actualizar el perfil."));
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="modal-shell" role="dialog" aria-modal="true" aria-labelledby="tenant-profile-title">
      <button className="app-modal-backdrop" type="button" onClick={onClose} aria-label="Cerrar perfil" />
      <form className="property-modal tenant-profile-modal" onSubmit={submit}>
        <div className="property-modal-head">
          <div className="property-modal-icon"><UserRound size={21} /></div>
          <div><span>MI PERFIL</span><h2 id="tenant-profile-title">Datos de contacto</h2><p>Mantén actualizada esta información para recibir avisos importantes.</p></div>
          <button type="button" onClick={onClose} aria-label="Cerrar"><X size={19} /></button>
        </div>
        {error && <div className="auth-error property-form-error">{error}</div>}
        <div className="property-form-grid">
          <div className="profile-avatar-editor field-span-2"><ProfileAvatar name={user.name} avatarDataUrl={avatarDataUrl} className="profile-avatar-large" /><div><strong>Foto de perfil</strong><small>PNG, JPG o WebP · Máximo 2 MB</small><div><input ref={avatarInput} type="file" accept="image/png,image/jpeg,image/webp" hidden onChange={selectAvatar} /><button type="button" onClick={() => avatarInput.current?.click()}>Subir foto</button>{avatarDataUrl && <button type="button" className="profile-avatar-remove" onClick={() => setAvatarDataUrl(null)}>Usar avatar</button>}</div></div></div>
          <div className="field-group field-span-2"><label htmlFor="profile-name">Nombre completo</label><input id="profile-name" name="name" defaultValue={user.name} maxLength={160} required /></div>
          <div className="field-group"><label htmlFor="profile-email">Email</label><input id="profile-email" value={user.email} disabled /></div>
          <div className="field-group"><label htmlFor="profile-phone">Teléfono</label><input id="profile-phone" name="phone" defaultValue={user.phone ?? ""} maxLength={50} /></div>
          <div className="field-group field-span-2"><label htmlFor="profile-channel">Canal preferido</label><select id="profile-channel" name="preferred_channel" defaultValue={profile?.preferred_channel ?? "email"}><option value="email">Email</option><option value="whatsapp">WhatsApp</option><option value="phone">Teléfono</option></select></div>
          <div className="field-group field-span-2"><label htmlFor="emergency-name">Contacto de emergencia</label><input id="emergency-name" name="emergency_name" defaultValue={profile?.emergency_contact?.name ?? ""} maxLength={160} placeholder="Nombre y apellidos" /></div>
          <div className="field-group field-span-2"><label htmlFor="emergency-phone">Teléfono de emergencia</label><input id="emergency-phone" name="emergency_phone" defaultValue={profile?.emergency_contact?.phone ?? ""} maxLength={50} /></div>
        </div>
        <div className="account-security-callout"><KeyRound size={17} /><div><strong>Seguridad de la cuenta</strong><small>Verificación en dos pasos: {user.two_factor_enabled ? "activa" : "sin activar"}.</small></div><div className="account-security-actions"><button type="button" onClick={onChangePassword}>Cambiar contraseña</button><button type="button" onClick={onOpenTwoFactor}>Verificación en dos pasos</button></div></div>
        <div className="property-modal-actions"><button type="button" className="btn-cancel" onClick={onClose}>Cancelar</button><button type="submit" className="btn-save-property" disabled={saving}>{saving ? <LoaderCircle className="spin" size={17} /> : <Save size={17} />}{saving ? "Guardando…" : "Guardar perfil"}</button></div>
      </form>
    </div>
  );
}
