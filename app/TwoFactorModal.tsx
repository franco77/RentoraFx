"use client";

import { FormEvent, useEffect, useState } from "react";
import { Check, Copy, Download, LoaderCircle, ShieldCheck, X } from "lucide-react";
import type { TwoFactorActions, TwoFactorSetup, TwoFactorStatus } from "./api";

type TwoFactorModalProps = {
  actions: TwoFactorActions;
  onClose: () => void;
  notify: (message: string) => void;
};

function RecoveryCodes({ codes, notify }: { codes: string[]; notify: (message: string) => void }) {
  const text = codes.join("\n");
  const copy = async () => {
    try {
      await navigator.clipboard.writeText(text);
      notify("Códigos copiados");
    } catch {
      notify("No se pudo copiar. Selecciónalos o descárgalos.");
    }
  };
  const download = () => {
    const url = URL.createObjectURL(new Blob([`Códigos de recuperación de Rentora\nCada código sirve una sola vez.\n\n${text}\n`], { type: "text/plain" }));
    const link = document.createElement("a");
    link.href = url;
    link.download = "rentora-codigos-recuperacion.txt";
    link.click();
    URL.revokeObjectURL(url);
  };

  return (
    <section className="billing-section">
      <h3>Guarda tus códigos de recuperación</h3>
      <p className="two-factor-text">Si pierdes el móvil, cada código te deja entrar una vez. No volverán a mostrarse: guárdalos fuera del teléfono.</p>
      <ul className="recovery-codes">{codes.map((code) => <li key={code}><code>{code}</code></li>)}</ul>
      <div className="two-factor-actions">
        <button type="button" className="btn-cancel" onClick={() => void copy()}><Copy size={15} /> Copiar</button>
        <button type="button" className="btn-cancel" onClick={download}><Download size={15} /> Descargar</button>
      </div>
    </section>
  );
}

export default function TwoFactorModal({ actions, onClose, notify }: TwoFactorModalProps) {
  const [status, setStatus] = useState<TwoFactorStatus | null>(null);
  const [setup, setSetup] = useState<TwoFactorSetup | null>(null);
  const [codes, setCodes] = useState<string[] | null>(null);
  const [task, setTask] = useState<"codes" | "disable">("codes");
  const [working, setWorking] = useState(false);
  const [error, setError] = useState("");

  useEffect(() => {
    let active = true;
    actions.load()
      .then((loaded) => { if (active) setStatus(loaded); })
      .catch((caught: unknown) => { if (active) setError(caught instanceof Error ? caught.message : "No se pudo consultar la verificación."); });
    return () => { active = false; };
    // Solo al abrir: confirmar cambia la sesión y no debe reiniciar el asistente.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const run = async (event: FormEvent<HTMLFormElement>, action: (password: string, code: string) => Promise<void>) => {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setWorking(true);
    setError("");
    try {
      await action(String(form.get("current_password") ?? ""), String(form.get("code") ?? "").trim());
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "No se pudo completar la operación.");
    } finally {
      setWorking(false);
    }
  };

  const start = (event: FormEvent<HTMLFormElement>) => run(event, async (password) => setSetup(await actions.start(password)));
  const confirm = (event: FormEvent<HTMLFormElement>) => run(event, async (_password, code) => {
    setCodes(await actions.confirm(code));
    setSetup(null);
    notify("Verificación en dos pasos activada");
  });
  const manage = (event: FormEvent<HTMLFormElement>) => run(event, async (password, code) => {
    if (task === "codes") {
      setCodes(await actions.regenerate(password, code));
      notify("Códigos de recuperación renovados");
    } else {
      await actions.disable(password, code);
      notify("Verificación en dos pasos desactivada");
      onClose();
    }
  });

  const submitLabel = (label: string) => <>{working ? <LoaderCircle className="spin" size={17} /> : <Check size={17} />}{working ? "Comprobando…" : label}</>;
  const password = <div className="field-group"><label htmlFor="two-factor-password">Contraseña actual</label><input id="two-factor-password" name="current_password" type="password" required autoComplete="current-password" /></div>;

  return (
    <div className="modal-shell" role="dialog" aria-modal="true" aria-labelledby="two-factor-title">
      <button className="app-modal-backdrop" type="button" onClick={codes ? undefined : onClose} aria-label="Cerrar" />
      <div className="property-modal two-factor-modal">
        <div className="property-modal-head">
          <div className="property-modal-icon"><ShieldCheck size={21} /></div>
          <div><span>SEGURIDAD</span><h2 id="two-factor-title">Verificación en dos pasos</h2><p>Además de la contraseña, se pide un código de tu móvil al iniciar sesión.</p></div>
          <button type="button" onClick={onClose} aria-label="Cerrar"><X size={19} /></button>
        </div>
        {error && <div className="auth-error property-form-error" role="alert">{error}</div>}

        {codes ? (
          <>
            <RecoveryCodes codes={codes} notify={notify} />
            <div className="property-modal-actions"><button type="button" className="btn-save-property" onClick={onClose}><Check size={17} />Ya los he guardado</button></div>
          </>
        ) : setup ? (
          <form onSubmit={confirm}>
            <section className="billing-section two-factor-setup">
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img src={setup.qr_data_url} alt="Código QR para tu aplicación de autenticación" width={190} height={190} />
              <div>
                <h3>Escanea el código</h3>
                <p className="two-factor-text">Usa Google Authenticator, Microsoft Authenticator, 1Password u otra aplicación similar. Si no puedes escanearlo, escribe esta clave:</p>
                <code className="two-factor-secret">{setup.secret.match(/.{1,4}/g)?.join(" ")}</code>
                <div className="field-group"><label htmlFor="two-factor-code">Código de 6 dígitos</label><input id="two-factor-code" name="code" inputMode="numeric" pattern="[0-9 ]{6,7}" maxLength={7} required autoFocus autoComplete="one-time-code" /></div>
              </div>
            </section>
            <div className="property-modal-actions"><button type="button" className="btn-cancel" onClick={onClose}>Cancelar</button><button className="btn-save-property" disabled={working}>{submitLabel("Activar")}</button></div>
          </form>
        ) : status === null ? (
          !error && <section className="billing-section"><p className="billing-empty"><LoaderCircle className="spin" size={15} /> Consultando tu cuenta…</p></section>
        ) : status.enabled ? (
          <form onSubmit={manage}>
            <section className="billing-section">
              <p className="two-factor-text"><strong>Está activa.</strong> {status.recovery_codes_left === 0 ? "No te quedan códigos de recuperación: genera otros ahora." : `Te quedan ${status.recovery_codes_left} códigos de recuperación.`}</p>
              <div className="billing-form">
                <div className="field-group billing-wide"><label htmlFor="two-factor-task">Qué quieres hacer</label><select id="two-factor-task" value={task} onChange={(event) => setTask(event.target.value as typeof task)}><option value="codes">Generar códigos de recuperación nuevos</option><option value="disable">Desactivar la verificación</option></select></div>
                {password}
                <div className="field-group"><label htmlFor="two-factor-code">Código del móvil o de recuperación</label><input id="two-factor-code" name="code" maxLength={20} required autoComplete="one-time-code" /></div>
              </div>
              <p className="two-factor-text two-factor-note">{task === "codes" ? "Los códigos anteriores dejarán de funcionar." : "Tu cuenta quedará protegida solo por la contraseña."}</p>
            </section>
            <div className="property-modal-actions"><button type="button" className="btn-cancel" onClick={onClose}>Cancelar</button><button className={`btn-save-property${task === "disable" ? " billing-danger" : ""}`} disabled={working}>{submitLabel(task === "codes" ? "Generar códigos" : "Desactivar")}</button></div>
          </form>
        ) : (
          <form onSubmit={start}>
            <section className="billing-section">
              <p className="two-factor-text">Necesitas una aplicación de autenticación en el móvil. Al activarla se cerrarán tus sesiones en otros dispositivos.</p>
              {password}
            </section>
            <div className="property-modal-actions"><button type="button" className="btn-cancel" onClick={onClose}>Cancelar</button><button className="btn-save-property" disabled={working}>{submitLabel("Continuar")}</button></div>
          </form>
        )}
      </div>
    </div>
  );
}
