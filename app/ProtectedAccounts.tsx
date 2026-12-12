"use client";

import { FormEvent, useEffect, useState } from "react";
import { createPortal } from "react-dom";
import { LoaderCircle, ShieldCheck, ShieldOff, X } from "lucide-react";
import type { ProtectedAccount } from "./api";

type ProtectedAccountsProps = {
  currentUserId: string;
  onLoad: () => Promise<ProtectedAccount[]>;
  onReset: (userId: string, password: string) => Promise<void>;
  notify: (message: string) => void;
};

const roles = { admin: "Administrador", owner: "Propietario", tenant: "Inquilino" };

/** Cuentas con verificación en dos pasos, para desbloquear a quien pierde el móvil. */
export default function ProtectedAccounts({ currentUserId, onLoad, onReset, notify }: ProtectedAccountsProps) {
  const [accounts, setAccounts] = useState<ProtectedAccount[] | null>(null);
  const [selected, setSelected] = useState<ProtectedAccount | null>(null);
  const [working, setWorking] = useState(false);
  const [error, setError] = useState("");
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    let active = true;
    onLoad().then((loaded) => { if (active) { setAccounts(loaded); setFailed(false); } }).catch(() => { if (active) setFailed(true); });
    return () => { active = false; };
  }, [onLoad]);

  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    // El portal sigue dentro del formulario de ajustes para React: no debe guardarlo.
    event.stopPropagation();
    if (!selected) return;
    const password = String(new FormData(event.currentTarget).get("current_password"));
    setWorking(true);
    setError("");
    try {
      await onReset(selected.id, password);
      setAccounts((current) => current?.filter((account) => account.id !== selected.id) ?? null);
      setSelected(null);
      notify("Verificación en dos pasos quitada");
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "No se pudo completar la operación.");
    } finally {
      setWorking(false);
    }
  };

  return (
    <>
      <div className="info-banner mt-3"><span className="banner-icon"><ShieldCheck size={18} /></span><div><strong>Verificación en dos pasos</strong><p>Cada persona la activa desde su perfil. Si alguien pierde el móvil y sus códigos, puedes quitársela aquí.</p></div></div>
      <div className="audit-log-list mb-3">
        {failed ? <div className="audit-log-empty">No se pudieron cargar las cuentas protegidas.</div>
          : accounts === null ? <div className="audit-log-empty"><LoaderCircle className="spin" size={16} /> Cargando cuentas…</div>
            : accounts.length === 0 ? <div className="audit-log-empty">Nadie la ha activado todavía.</div>
              : accounts.map((account) => (
                <div className="audit-log-row" key={account.id}>
                  <span><ShieldCheck size={15} /></span>
                  <div><strong>{account.name} · {roles[account.role]}</strong><small>{account.email}</small></div>
                  {account.id !== currentUserId && <button type="button" className="btn-cancel" onClick={() => { setError(""); setSelected(account); }}>Quitar</button>}
                </div>
              ))}
      </div>
      {selected && createPortal(
        <div className="modal-shell" role="dialog" aria-modal="true" aria-labelledby="reset-two-factor-title">
          <button className="app-modal-backdrop" type="button" onClick={() => setSelected(null)} aria-label="Cerrar" />
          <form className="property-modal two-factor-modal" onSubmit={submit}>
            <div className="property-modal-head"><div className="property-modal-icon"><ShieldOff size={21} /></div><div><span>SEGURIDAD</span><h2 id="reset-two-factor-title">Quitar la verificación de {selected.name}</h2><p>Podrá entrar solo con su contraseña hasta que vuelva a activarla.</p></div><button type="button" onClick={() => setSelected(null)} aria-label="Cerrar"><X size={19} /></button></div>
            {error && <div className="auth-error property-form-error" role="alert">{error}</div>}
            <section className="billing-section">
              <p className="two-factor-text">Comprueba antes que la petición viene de verdad de esta persona. Se cerrarán sus sesiones y recibirá un aviso por correo.</p>
              <div className="field-group"><label htmlFor="reset-two-factor-password">Tu contraseña</label><input id="reset-two-factor-password" name="current_password" type="password" required autoFocus autoComplete="current-password" /></div>
            </section>
            <div className="property-modal-actions"><button type="button" className="btn-cancel" onClick={() => setSelected(null)}>Cancelar</button><button className="btn-save-property billing-danger" disabled={working}>{working ? <LoaderCircle className="spin" size={17} /> : <ShieldOff size={17} />}Quitar verificación</button></div>
          </form>
        </div>,
        document.querySelector(".rental-app") ?? document.body,
      )}
    </>
  );
}
