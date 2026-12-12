"use client";

import { ChangeEvent, useRef, useState } from "react";
import { AlertTriangle, Check, Download, FileSpreadsheet, LoaderCircle, Upload, X } from "lucide-react";
import type { ImportReport, PortfolioImportActions } from "./api";

const MAX_BYTES = 5 * 1024 * 1024;
const VISIBLE_ERRORS = 50;

export default function PortfolioImportModal({ actions, onClose }: { actions: PortfolioImportActions; onClose: () => void }) {
  const [file, setFile] = useState<File | null>(null);
  const [report, setReport] = useState<ImportReport | null>(null);
  const [working, setWorking] = useState<"template" | "review" | "save" | null>(null);
  const [error, setError] = useState("");
  const input = useRef<HTMLInputElement>(null);
  const total = report?.sheets.reduce((sum, sheet) => sum + sheet.new, 0) ?? 0;
  const newTenants = report?.sheets.find((sheet) => sheet.key === "tenants")?.new ?? 0;

  const run = async (step: NonNullable<typeof working>, action: () => Promise<void>) => {
    setWorking(step);
    setError("");
    try {
      await action();
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "No se pudo completar la operación.");
    } finally {
      setWorking(null);
    }
  };

  const choose = async (event: ChangeEvent<HTMLInputElement>) => {
    const selected = event.target.files?.[0];
    event.target.value = "";
    if (!selected) return;
    setReport(null);
    setFile(null);
    if (!selected.name.toLowerCase().endsWith(".xlsx")) {
      setError("Elige un libro de Excel (.xlsx). Si tienes un .xls o .csv, ábrelo en Excel y guárdalo como .xlsx.");
      return;
    }
    if (selected.size > MAX_BYTES) {
      setError("El archivo supera los 5 MB.");
      return;
    }
    await run("review", async () => {
      // Se guarda una copia en memoria: lo que se importa es exactamente lo que se ha revisado.
      const copy = new File([await selected.arrayBuffer()], selected.name, { type: selected.type });
      setReport(await actions.review(copy));
      setFile(copy);
    });
  };

  const save = () => run("save", async () => {
    if (file) setReport(await actions.confirm(file));
  });

  return (
    <div className="modal-shell" role="dialog" aria-modal="true" aria-labelledby="import-title">
      <button className="app-modal-backdrop" onClick={onClose} aria-label="Cerrar importación" />
      <section className="property-modal billing-modal">
        <div className="property-modal-head">
          <div className="property-modal-icon"><FileSpreadsheet size={21} /></div>
          <div>
            <span>IMPORTAR</span>
            <h2 id="import-title">Importar desde Excel</h2>
            <p>Propiedades, inquilinos y contratos en un solo archivo.</p>
          </div>
          <button type="button" onClick={onClose} aria-label="Cerrar"><X size={19} /></button>
        </div>

        {error && <div className="auth-error property-form-error" role="alert">{error}</div>}

        {!report && (
          <div className="billing-section">
            <ol className="import-steps">
              <li>Descarga la plantilla y rellena las hojas que necesites.</li>
              <li>Elige el archivo. Primero verás un resumen, sin guardar nada.</li>
              <li>Confirma la importación cuando no queden errores.</li>
            </ol>
            <p className="two-factor-text">Lo que ya exista con el mismo código o correo no se modifica.</p>
            <button type="button" className="btn-cancel" disabled={working !== null} onClick={() => void run("template", actions.downloadTemplate)}>
              {working === "template" ? <LoaderCircle className="spin" size={16} /> : <Download size={16} />} Descargar plantilla
            </button>
          </div>
        )}

        {report && (
          <div className="billing-section" aria-live="polite">
            <h3>{report.committed ? "Importación terminada" : `Revisión de ${file?.name ?? "tu archivo"}`}</h3>
            <div className="table-responsive">
              <table className="import-table">
                <thead><tr><th>Hoja</th><th>{report.committed ? "Creados" : "Nuevos"}</th><th>Ya existían</th><th>Con errores</th></tr></thead>
                <tbody>
                  {report.sheets.map((sheet) => (
                    <tr key={sheet.key}><th scope="row">{sheet.label}</th><td>{sheet.new}</td><td>{sheet.existing}</td><td className={sheet.failed ? "is-failed" : undefined}>{sheet.failed}</td></tr>
                  ))}
                </tbody>
              </table>
            </div>

            {report.errors.length > 0 && (
              <div className="import-messages is-error">
                <strong><AlertTriangle size={15} /> Corrige {report.errors.length === 1 ? "este error" : `estos ${report.errors.length} errores`} y vuelve a elegir el archivo</strong>
                <ul>
                  {report.errors.slice(0, VISIBLE_ERRORS).map((item, index) => (
                    <li key={index}><b>{item.sheet}{item.row ? `, fila ${item.row}` : ""}</b> {item.message}</li>
                  ))}
                </ul>
                {report.errors.length > VISIBLE_ERRORS && <small>Se muestran los primeros {VISIBLE_ERRORS}.</small>}
              </div>
            )}
            {!report.committed && report.warnings.length > 0 && (
              <div className="import-messages">
                <strong>Ten en cuenta</strong>
                <ul>{report.warnings.map((message) => <li key={message}>{message}</li>)}</ul>
              </div>
            )}
            {!report.committed && report.errors.length === 0 && !report.can_import && <p className="billing-empty import-note">No hay nada nuevo que importar.</p>}
            {report.committed && newTenants > 0 && (
              <p className="billing-empty import-note">No se ha enviado ningún correo. Para entrar, cada inquilino crea su contraseña con «Olvidé mi contraseña» en la pantalla de acceso.</p>
            )}
          </div>
        )}

        <div className="property-modal-actions">
          <input ref={input} type="file" accept=".xlsx" hidden onChange={(event) => void choose(event)} />
          {report?.committed ? (
            <button type="button" className="btn-save-property" onClick={onClose}><Check size={17} /> Listo</button>
          ) : (
            <>
              <button type="button" className="btn-cancel" onClick={onClose}>Cancelar</button>
              <button type="button" className={report?.can_import ? "btn-cancel" : "btn-save-property"} disabled={working !== null} onClick={() => input.current?.click()}>
                {working === "review" ? <LoaderCircle className="spin" size={17} /> : <Upload size={17} />}
                {working === "review" ? "Revisando…" : report ? "Elegir otro archivo" : "Elegir archivo"}
              </button>
              {report?.can_import && (
                <button type="button" className="btn-save-property" disabled={working !== null} onClick={() => void save()}>
                  {working === "save" ? <LoaderCircle className="spin" size={17} /> : <Check size={17} />}
                  {working === "save" ? "Importando…" : `Importar ${total} ${total === 1 ? "registro" : "registros"}`}
                </button>
              )}
            </>
          )}
        </div>
      </section>
    </div>
  );
}
