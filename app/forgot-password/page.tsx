"use client";

import { FormEvent, useState } from "react";
import Link from "next/link";
import { ArrowLeft, LoaderCircle, Mail } from "lucide-react";
import { forgotPassword } from "../api";

export default function ForgotPasswordPage() {
  const [email, setEmail] = useState("");
  const [loading, setLoading] = useState(false);
  const [sent, setSent] = useState(false);
  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault(); setLoading(true);
    try { await forgotPassword(email); setSent(true); } finally { setLoading(false); }
  };
  return <main className="auth-shell"><section className="auth-card"><Link className="link-button" href="/"><ArrowLeft size={15} /> Volver al acceso</Link><div className="auth-brand mt-3"><span>R</span><div><strong>Rentora</strong><small>GESTIÓN PATRIMONIAL</small></div></div>{sent ? <div className="text-center py-4"><Mail size={42} className="text-success mb-3" /><h1>Revisa tu correo</h1><p>Si existe una cuenta con ese email, recibirás un enlace de recuperación.</p></div> : <form onSubmit={submit}><span className="auth-kicker">RECUPERACIÓN</span><h1>¿Olvidaste tu contraseña?</h1><p>Introduce tu correo y te enviaremos un enlace seguro para crear una nueva contraseña.</p><label className="form-label" htmlFor="recovery-email">Correo electrónico</label><input id="recovery-email" className="form-control" type="email" value={email} onChange={(event) => setEmail(event.target.value)} autoComplete="email" required /><button className="auth-submit" disabled={loading}>{loading ? <LoaderCircle className="spin" size={17} /> : <Mail size={17} />}{loading ? "Enviando…" : "Enviar enlace"}</button></form>}</section></main>;
}
