"use client";

import { FormEvent, useEffect, useState } from "react";
import Link from "next/link";
import { CheckCircle2, KeyRound, LoaderCircle } from "lucide-react";
import { acceptInvitation, ApiError } from "../api";

export default function ActivateInvitationPage() {
  const [token, setToken] = useState("");
  const [error, setError] = useState("");
  const [saving, setSaving] = useState(false);
  const [completed, setCompleted] = useState(false);
  useEffect(() => setToken(new URLSearchParams(window.location.search).get("token") ?? ""), []);
  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setSaving(true); setError("");
    try {
      await acceptInvitation({ token, password: String(form.get("password")), password_confirmation: String(form.get("password_confirmation")) });
      setCompleted(true);
    } catch (caught) {
      const validation = caught instanceof ApiError && caught.body.errors ? Object.values(caught.body.errors).flat()[0] : null;
      setError(validation ?? "La invitación no es válida, ya fue utilizada o ha vencido.");
    } finally { setSaving(false); }
  };
  return <main className="auth-shell"><section className="auth-card"><div className="auth-brand"><span>R</span><div><strong>Rentora</strong><small>GESTIÓN PATRIMONIAL</small></div></div>{completed ? <div className="text-center py-4"><CheckCircle2 size={44} className="text-success mb-3" /><h1>Cuenta activada</h1><p>Tu contraseña se guardó correctamente. Ya puedes iniciar sesión.</p><Link className="btn-save-property d-inline-flex mt-2" href="/">Ir al inicio de sesión</Link></div> : <form onSubmit={submit}><span className="auth-kicker">INVITACIÓN</span><h1>Activa tu cuenta</h1><p>Define una contraseña segura para acceder a Rentora.</p>{error && <div className="auth-error">{error}</div>}<label>Contraseña nueva<input type="password" name="password" minLength={12} required autoComplete="new-password" /></label><label>Confirmar contraseña<input type="password" name="password_confirmation" minLength={12} required autoComplete="new-password" /></label><button className="auth-submit" disabled={saving || !token}>{saving ? <LoaderCircle className="spin" size={17} /> : <KeyRound size={17} />}{saving ? "Activando…" : "Activar cuenta"}</button>{!token && <div className="auth-error mt-3">Falta el token de invitación.</div>}</form>}</section></main>;
}
