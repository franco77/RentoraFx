"use client";

import { FormEvent, useEffect, useRef, useState } from "react";
import { Check, ClipboardCheck, Download, LoaderCircle, Save, X } from "lucide-react";
import type { ApiContract, HandoverActions, HandoverPhoto, HandoverReport, HandoverType } from "./api";
import { formatDate } from "./billingLabels";
import HandoverDetails from "./HandoverDetails";
import HandoverEditor, { type HandoverEditorHandle } from "./HandoverEditor";
import { preparePhoto } from "./photoFile";

type HandoverModalProps = {
  contract: ApiContract;
  isTenant: boolean;
  actions: HandoverActions;
  notify: (message: string) => void;
  onClose: () => void;
};

const names: Record<HandoverType, string> = { check_in: "Entrega", check_out: "Salida" };

export default function HandoverModal({ contract, isTenant, actions, notify, onClose }: HandoverModalProps) {
  const [reports, setReports] = useState<HandoverReport[] | null>(null);
  const [type, setType] = useState<HandoverType>("check_in");
  const [version, setVersion] = useState(0);
  const [dirty, setDirty] = useState(false);
  const [busy, setBusy] = useState("");
  const [errors, setErrors] = useState<string[]>([]);
  const [openPhoto, setOpenPhoto] = useState<HandoverPhoto | null>(null);
  const [objecting, setObjecting] = useState(false);
  const editor = useRef<HandoverEditorHandle>(null);
  const report = reports?.find((item) => item.type === type);
  const entry = reports?.find((item) => item.type === "check_in");
  const exit = reports?.find((item) => item.type === "check_out");

  const receive = (next: HandoverReport[]) => {
    setReports(next);
    setVersion((current) => current + 1);
    setDirty(false);
    return next;
  };

  useEffect(() => {
    let active = true;
    actions.load(contract.id)
      .then((loaded) => {
        if (!active) return;
        receive(loaded);
        if (loaded.some((item) => item.type === "check_out")) setType("check_out");
      })
      .catch((caught) => active && setErrors([caught instanceof Error ? caught.message : "No se pudieron consultar las actas."]));
    return () => { active = false; };
    // Solo se cargan al abrir: cada operación ya devuelve las actas actualizadas.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [contract.id]);

  useEffect(() => {
    if (!openPhoto) return;
    const close = (event: KeyboardEvent) => event.key === "Escape" && setOpenPhoto(null);
    window.addEventListener("keydown", close);
    return () => window.removeEventListener("keydown", close);
  }, [openPhoto]);

  const run = async (label: string, action: () => Promise<void>) => {
    setBusy(label);
    setErrors([]);
    try {
      await action();
    } catch (caught) {
      setErrors([caught instanceof Error ? caught.message : "No se pudo completar la operación."]);
    } finally {
      setBusy("");
    }
  };

  /** Devuelve las actas al día, o null si el formulario tiene algo sin completar. */
  const saveDraft = async (current: HandoverReport): Promise<HandoverReport[] | null> => {
    if (!dirty) return reports;
    const payload = editor.current?.payload();
    return payload ? receive(await actions.save(contract.id, current.id, payload)) : null;
  };

  const save = (current: HandoverReport) => run("Guardando…", async () => {
    if (await saveDraft(current)) notify("Borrador guardado");
  });

  const finalize = (current: HandoverReport) => run("Cerrando el acta…", async () => {
    if (!await saveDraft(current)) return;
    if (!window.confirm(`Se avisará a ${contract.tenant.name} para que revise el acta. ¿Cerrarla?`)) return;
    receive(await actions.finalize(contract.id, current.id));
    notify("Acta cerrada. Avisamos al inquilino");
  });

  const addPhotos = (current: HandoverReport, files: File[], itemIndex: number | null) => run("Subiendo fotos…", async () => {
    const saved = (await saveDraft(current))?.find((item) => item.id === current.id);
    if (!saved) return;
    const problems: string[] = [];
    // De una en una para conservar el orden elegido; un fallo no detiene las demás.
    for (const [index, file] of files.entries()) {
      if (files.length > 1) setBusy(`Subiendo ${index + 1} de ${files.length}…`);
      try {
        await actions.uploadPhoto(saved.id, await preparePhoto(file), itemIndex === null ? undefined : saved.items[itemIndex].id);
      } catch (caught) {
        problems.push(`${file.name}: ${caught instanceof Error ? caught.message : "no se pudo subir."}`);
      }
    }
    receive(await actions.load(contract.id));
    setErrors(problems);
  });

  const removePhoto = (current: HandoverReport, photo: HandoverPhoto) => {
    if (!window.confirm("¿Eliminar esta foto? No se puede recuperar.")) return;
    void run("Eliminando la foto…", async () => {
      if (await saveDraft(current)) receive(await actions.removePhoto(contract.id, current.id, photo.id));
    });
  };

  const respond = (current: HandoverReport, accepted: boolean, comments?: string) => run("Enviando tu respuesta…", async () => {
    receive(await actions.respond(contract.id, current.id, accepted, comments));
    setObjecting(false);
    notify(accepted ? "Acta aceptada" : "Objeciones enviadas");
  });

  const object = (event: FormEvent<HTMLFormElement>, current: HandoverReport) => {
    event.preventDefault();
    void respond(current, false, String(new FormData(event.currentTarget).get("comments")).trim());
  };

  const leave = (action: () => void) => {
    if (dirty && !window.confirm("Hay cambios sin guardar en el acta. ¿Descartarlos?")) return;
    action();
  };

  const isDraft = report?.status === "draft";
  const inherited = report !== undefined && report.lease_id !== contract.id;
  const canReopen = !isTenant && report?.status === "final" && report.response !== "accepted" && !(type === "check_in" && exit);

  return (
    <div className="modal-shell" role="dialog" aria-modal="true" aria-labelledby="handover-title">
      <button className="app-modal-backdrop" onClick={() => leave(onClose)} aria-label="Cerrar actas" />
      <section className="property-modal handover-modal">
        <div className="property-modal-head">
          <div className="property-modal-icon"><ClipboardCheck size={21} /></div>
          <div>
            <span>{contract.code}</span>
            <h2 id="handover-title">Actas de entrega y salida</h2>
            <p>{contract.property.name}, {contract.tenant.name}</p>
          </div>
          <button type="button" onClick={() => leave(onClose)} aria-label="Cerrar"><X size={19} /></button>
        </div>
        <div className="handover-tabs" role="group" aria-label="Acta">
          {(Object.keys(names) as HandoverType[]).map((item) => (
            <button type="button" key={item} aria-pressed={type === item} disabled={busy !== ""} onClick={() => type !== item && leave(() => { setType(item); setDirty(false); setObjecting(false); setErrors([]); })}>
              {names[item]}
              {reports?.some((other) => other.type === item && other.status === "draft") && <small>Borrador</small>}
            </button>
          ))}
        </div>

        {errors.length > 0 && <div className="auth-error property-form-error" role="alert">{errors.map((message) => <div key={message}>{message}</div>)}</div>}

        {reports === null ? (errors.length === 0 && <p className="billing-section billing-empty"><LoaderCircle className="spin" size={16} /> Consultando las actas…</p>) : !report ? (
          <div className="billing-section handover-empty">
            {isTenant ? <p>{type === "check_in" ? "Aún no hay acta de entrega. Te avisaremos por correo cuando esté lista." : "Aún no hay acta de salida. Se hace al devolver la propiedad."}</p> : (
              <>
                <p>{type === "check_in"
                  ? "Deja constancia de cómo se entrega la propiedad: inventario, contadores, llaves y fotos. Si ya hubo un acta en esta propiedad, se copia su último inventario."
                  : entry
                    ? "Se copia el inventario de la entrega para que apuntes cómo se devuelve cada elemento."
                    : "No hay acta de entrega con la que comparar: tendrás que escribir el inventario desde cero."}</p>
                <button type="button" className="btn-save-property" disabled={busy !== ""} onClick={() => void run("Creando el acta…", async () => { receive(await actions.create(contract.id, type)); })}>
                  <ClipboardCheck size={16} /> {type === "check_in" ? "Crear acta de entrega" : "Crear acta de salida"}
                </button>
              </>
            )}
          </div>
        ) : isDraft ? (
          <HandoverEditor
            key={`${report.id}-${version}`}
            ref={editor}
            report={report}
            entry={type === "check_out" ? entry : undefined}
            busy={busy !== ""}
            onDirty={() => setDirty(true)}
            onPhotos={(files, itemIndex) => void addPhotos(report, files, itemIndex)}
            onRemovePhoto={(photo) => removePhoto(report, photo)}
            onOpenPhoto={setOpenPhoto}
          />
        ) : (
          <>
            {inherited && <p className="billing-section billing-empty">Esta acta es del contrato original, que después se renovó.</p>}
            {report.response ? (
              <div className={`billing-section handover-response ${report.response === "accepted" ? "" : "is-objected"}`}>
                <strong>{isTenant ? (report.response === "accepted" ? "Aceptaste esta acta" : "Pusiste objeciones a esta acta") : `${contract.tenant.name} ${report.response === "accepted" ? "aceptó el acta" : "puso objeciones"}`} el {formatDate(report.responded_at!)}</strong>
                {report.response_comments && <p>{report.response_comments}</p>}
              </div>
            ) : !isTenant ? <p className="billing-section billing-empty">Pendiente de que {contract.tenant.name} la revise.</p> : (
              <div className="billing-section handover-response">
                <strong>Revisa el acta y responde</strong>
                <p>Comprueba el inventario y las fotos. Si algo no es correcto, indícalo para que lo corrijan.</p>
                {objecting ? (
                  <form className="field-group" onSubmit={(event) => object(event, report)}>
                    <label htmlFor="handover-comments">¿Qué no es correcto?</label>
                    <textarea id="handover-comments" name="comments" rows={3} maxLength={2000} required autoFocus />
                    <div className="billing-confirm-actions">
                      <button type="button" className="btn-cancel" onClick={() => setObjecting(false)}>Volver</button>
                      <button className="btn-save-property" disabled={busy !== ""}>Enviar objeciones</button>
                    </div>
                  </form>
                ) : (
                  <div className="billing-review">
                    <button type="button" className="btn-save-property" disabled={busy !== ""} onClick={() => { if (window.confirm("Después no podrás poner objeciones. ¿Aceptar el acta?")) void respond(report, true); }}><Check size={16} /> Aceptar el acta</button>
                    <button type="button" className="btn-cancel" disabled={busy !== ""} onClick={() => setObjecting(true)}>Poner objeciones</button>
                  </div>
                )}
              </div>
            )}
            <HandoverDetails report={report} entry={type === "check_out" ? entry : undefined} onOpenPhoto={setOpenPhoto} />
          </>
        )}

        <div className="property-modal-actions">
          <span className="photo-status" role="status">{busy ? <><LoaderCircle className="spin" size={15} /> {busy}</> : dirty && "Cambios sin guardar"}</span>
          {isDraft && report && !inherited && <button type="button" className="btn-cancel" disabled={busy !== ""} onClick={() => { if (window.confirm("¿Eliminar este borrador y sus fotos?")) void run("Eliminando…", async () => { receive(await actions.remove(contract.id, report.id)); }); }}>Eliminar</button>}
          {canReopen && report && <button type="button" className="btn-cancel" disabled={busy !== ""} onClick={() => { if (window.confirm("El inquilino dejará de verla hasta que la cierres de nuevo. ¿Reabrir el acta?")) void run("Reabriendo…", async () => { receive(await actions.reopen(contract.id, report.id)); }); }}>Reabrir</button>}
          {report && <button type="button" className="btn-cancel handover-pdf" disabled={busy !== "" || dirty} title={dirty ? "Guarda antes los cambios" : undefined} onClick={() => void run("Generando el PDF…", () => actions.download(report, contract.code))}><Download size={15} /> PDF</button>}
          {isDraft && report ? (
            <>
              <button type="button" className="btn-cancel" disabled={busy !== "" || !dirty} onClick={() => void save(report)}><Save size={15} /> Guardar</button>
              <button type="button" className="btn-save-property" disabled={busy !== ""} onClick={() => void finalize(report)}><Check size={16} /> Cerrar acta</button>
            </>
          ) : <button type="button" className="btn-cancel" onClick={onClose}>Cerrar</button>}
        </div>
      </section>
      {openPhoto && <button type="button" className="handover-viewer" aria-label="Cerrar la foto" autoFocus onClick={() => setOpenPhoto(null)}><img src={openPhoto.url} alt="Foto ampliada" width={openPhoto.width} height={openPhoto.height} /></button>}
    </div>
  );
}
