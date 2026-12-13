"use client";

import { useState } from "react";
import { Plus, Trash2 } from "lucide-react";
import type { Guarantor } from "./api";

const MAX_GUARANTORS = 4;

/** Los campos se leen del formulario con `readGuarantors`, como el resto del contrato. */
export function GuarantorFields({ initial }: { initial: Guarantor[] }) {
  const [rows, setRows] = useState(() => initial.map((guarantor, index) => ({ key: index, guarantor })));
  const add = () => setRows([...rows, { key: (rows.at(-1)?.key ?? -1) + 1, guarantor: { name: "" } }]);

  return (
    <fieldset className="field-span-3 guarantors">
      <legend>Fiadores</legend>
      <p>Personas que responden si el inquilino no paga. Aparecen en el contrato y lo firman.</p>
      {rows.map(({ key, guarantor }, index) => {
        const field = (name: keyof Guarantor, label: string, attributes: React.InputHTMLAttributes<HTMLInputElement>) => (
          <div className="field-group">
            <label htmlFor={`guarantor-${key}-${name}`}>{label}</label>
            <input id={`guarantor-${key}-${name}`} name={`guarantor_${name}`} defaultValue={guarantor[name] ?? ""} {...attributes} />
          </div>
        );
        return (
          <div className="guarantor" role="group" aria-label={`Fiador ${index + 1}`} key={key}>
            {field("name", "Nombre completo", { required: true, maxLength: 160 })}
            {field("document_number", "Documento de identidad", { maxLength: 60 })}
            {field("email", "Correo", { type: "email", maxLength: 160 })}
            {field("phone", "Teléfono", { type: "tel", maxLength: 40 })}
            {field("address", "Domicilio", { maxLength: 255 })}
            <button type="button" className="icon-action danger" title="Quitar fiador" aria-label={`Quitar el fiador ${index + 1}`} onClick={() => setRows(rows.filter((row) => row.key !== key))}><Trash2 size={14} /></button>
          </div>
        );
      })}
      {rows.length < MAX_GUARANTORS && <button type="button" className="link-button handover-add" onClick={add}><Plus size={14} /> Añadir fiador</button>}
    </fieldset>
  );
}

export function readGuarantors(form: FormData): Guarantor[] {
  const column = (name: string) => form.getAll(`guarantor_${name}`).map((value) => String(value).trim());
  const [documents, emails, phones, addresses] = ["document_number", "email", "phone", "address"].map(column);
  return column("name").map((name, index) => ({
    name,
    document_number: documents[index] || null,
    email: emails[index] || null,
    phone: phones[index] || null,
    address: addresses[index] || null,
  }));
}
