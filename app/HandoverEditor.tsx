"use client";

import { FormEvent, Ref, useImperativeHandle, useRef, useState } from "react";
import { ImagePlus, Plus, Trash2, X } from "lucide-react";
import type { HandoverPayload, HandoverPhoto, HandoverReport } from "./api";
import { conditionLabels, PhotoStrip } from "./HandoverDetails";
import { todayKey } from "./billingLabels";

type Item = HandoverPayload["items"][number] & { key: string; initial?: HandoverReport["items"][number]["initial"] };
type Area = { key: string; name: string; items: Item[] };
type Reading = { key: string; name: string; value: string };

export type HandoverEditorHandle = { payload: () => HandoverPayload | null };

type HandoverEditorProps = {
  ref: Ref<HandoverEditorHandle>;
  report: HandoverReport;
  entry?: HandoverReport;
  busy: boolean;
  onDirty: () => void;
  /** Guarda el acta si hace falta y sube las fotos al elemento que ocupa esa posición. */
  onPhotos: (files: File[], itemIndex: number | null) => void;
  onRemovePhoto: (photo: HandoverPhoto) => void;
  onOpenPhoto: (photo: HandoverPhoto) => void;
};

const basicList: [string, string[]][] = [
  ["Salón", ["Paredes y pintura", "Suelo", "Ventanas y persianas", "Puerta y cerradura"]],
  ["Cocina", ["Muebles y encimera", "Fregadero y grifería", "Frigorífico", "Placa y horno"]],
  ["Baño", ["Sanitarios", "Ducha y grifería", "Espejo"]],
  ["Dormitorio", ["Paredes y pintura", "Suelo", "Armario"]],
];

let lastKey = 0;
const newKey = () => `nuevo-${++lastKey}`;
const newItem = (name = ""): Item => ({ key: newKey(), area: "", name, quantity: 1, condition: "good", notes: null });

function areasOf(report: HandoverReport): Area[] {
  const areas = new Map<string, Area>();
  for (const item of report.items) {
    if (!areas.has(item.area)) areas.set(item.area, { key: item.id, name: item.area, items: [] });
    areas.get(item.area)!.items.push({ ...item, key: item.id });
  }
  return [...areas.values()];
}

/** Borrador de un acta. Se vuelve a montar con cada versión guardada, así que su estado parte siempre del servidor. */
export default function HandoverEditor({ ref, report, entry, busy, onDirty, onPhotos, onRemovePhoto, onOpenPhoto }: HandoverEditorProps) {
  const [areas, setAreas] = useState(() => areasOf(report));
  const [readings, setReadings] = useState<Reading[]>(() => (report.readings ?? []).map((reading) => ({ key: newKey(), name: reading.name, value: reading.value ?? "" })));
  const form = useRef<HTMLFormElement>(null);
  const picker = useRef<HTMLInputElement>(null);
  const target = useRef<number | null>(null);
  const isExit = report.type === "check_out";

  useImperativeHandle(ref, () => ({
    payload: () => {
      if (!form.current?.reportValidity()) return null;
      const data = new FormData(form.current);
      const text = (name: string) => String(data.get(name) ?? "").trim() || null;
      return {
        occurred_on: String(data.get("occurred_on")),
        keys: text("keys"),
        observations: text("observations"),
        readings: readings.map(({ name, value }) => ({ name: name.trim(), value: value.trim() || null })),
        items: areas.flatMap((area) => area.items.map(({ id, name, quantity, condition, notes }) => ({
          ...(id ? { id } : {}), area: area.name.trim(), name: name.trim(), quantity, condition, notes: notes?.trim() || null,
        }))),
      };
    },
  }), [areas, readings]);

  const changeAreas = (next: Area[]) => { setAreas(next); onDirty(); };
  const changeArea = (key: string, values: Partial<Area>) => changeAreas(areas.map((area) => area.key === key ? { ...area, ...values } : area));
  const changeItem = (areaKey: string, key: string, values: Partial<Item>) => changeAreas(areas.map((area) => area.key === areaKey
    ? { ...area, items: area.items.map((item) => item.key === key ? { ...item, ...values } : item) } : area));
  const removeItem = (area: Area, item: Item) => {
    if (report.photos.some((photo) => photo.handover_item_id === item.id) && !window.confirm(`¿Quitar ${item.name || "este elemento"} y sus fotos?`)) return;
    const items = area.items.filter((other) => other.key !== item.key);
    changeAreas(items.length ? areas.map((other) => other.key === area.key ? { ...area, items } : other) : areas.filter((other) => other.key !== area.key));
  };
  const changeReadings = (next: Reading[]) => { setReadings(next); onDirty(); };
  const pick = (index: number | null) => { target.current = index; picker.current?.click(); };
  const photosOf = (id?: string) => report.photos.filter((photo) => id && photo.handover_item_id === id);
  const order = areas.flatMap((area) => area.items.map((item) => item.key));

  return (
    <form ref={form} onChange={onDirty} onSubmit={(event: FormEvent) => event.preventDefault()}>
      <fieldset className="handover-fields" disabled={busy}>
        <input ref={picker} type="file" accept="image/jpeg,image/png,image/webp" multiple hidden onChange={(event) => {
          const files = Array.from(event.target.files ?? []);
          event.target.value = "";
          if (files.length) onPhotos(files, target.current);
        }} />
        <div className="billing-section billing-form">
          <div className="field-group">
            <label htmlFor="handover-date">{isExit ? "Fecha de devolución" : "Fecha de entrega"}</label>
            <input id="handover-date" name="occurred_on" type="date" defaultValue={report.occurred_on} max={todayKey()} required />
          </div>
          <div className="field-group">
            <label htmlFor="handover-keys">{isExit ? "Llaves devueltas" : "Llaves entregadas"}</label>
            <input id="handover-keys" name="keys" defaultValue={report.keys ?? ""} maxLength={500} placeholder="2 juegos y 1 mando del garaje" />
            {isExit && entry?.keys && <small>En la entrega: {entry.keys}</small>}
          </div>
          <div className="billing-wide">
            <h3>Contadores</h3>
            {readings.map((reading) => {
              const before = entry?.readings?.find((other) => other.name === reading.name)?.value;
              const change = (values: Partial<Reading>) => changeReadings(readings.map((other) => other.key === reading.key ? { ...other, ...values } : other));
              return (
                <div className="handover-reading" key={reading.key}>
                  <input aria-label="Contador" value={reading.name} maxLength={60} required placeholder="Electricidad" onChange={(event) => change({ name: event.target.value })} />
                  <input aria-label={`Lectura de ${reading.name || "contador"}`} value={reading.value} maxLength={60} placeholder={isExit && before ? `Entrega: ${before}` : "Lectura"} onChange={(event) => change({ value: event.target.value })} />
                  <button type="button" className="icon-action danger" aria-label={`Quitar el contador ${reading.name}`} onClick={() => changeReadings(readings.filter((other) => other.key !== reading.key))}><X size={14} /></button>
                </div>
              );
            })}
            {readings.length < 10 && <button type="button" className="link-button handover-add" onClick={() => changeReadings([...readings, { key: newKey(), name: "", value: "" }])}><Plus size={14} /> Añadir contador</button>}
          </div>
        </div>

        <div className="billing-section">
          <h3>Inventario</h3>
          {areas.length === 0 && (
            <div className="handover-empty">
              <p>Apunta cada elemento y su estado, estancia por estancia. Puedes empezar por una lista básica y ajustarla.</p>
              <button type="button" className="btn-outline-finance" onClick={() => changeAreas(basicList.map(([name, items]) => ({ key: newKey(), name, items: items.map(newItem) })))}><Plus size={15} /> Usar la lista básica</button>
            </div>
          )}
          {areas.map((area) => (
            <section className="handover-area" key={area.key}>
              <input className="handover-area-name" aria-label="Estancia" value={area.name} maxLength={80} required placeholder="Nombre de la estancia" onChange={(event) => changeArea(area.key, { name: event.target.value })} />
              <ul>
                {area.items.map((item) => {
                  const label = item.name || "elemento";
                  const photos = photosOf(item.id);
                  const before = (entry?.photos ?? []).filter((photo) => item.initial && photo.handover_item_id === item.initial.item_id);
                  return (
                    <li key={item.key}>
                      <div className="handover-item">
                        <input aria-label="Elemento" value={item.name} maxLength={120} required placeholder="Elemento" onChange={(event) => changeItem(area.key, item.key, { name: event.target.value })} />
                        <input aria-label={`Cantidad de ${label}`} type="number" min={1} max={999} required value={item.quantity || ""} onChange={(event) => changeItem(area.key, item.key, { quantity: Number(event.target.value) })} />
                        <select aria-label={`Estado de ${label}`} value={item.condition} onChange={(event) => changeItem(area.key, item.key, { condition: event.target.value as Item["condition"] })}>
                          {Object.entries(conditionLabels).map(([value, text]) => <option key={value} value={value}>{text}</option>)}
                        </select>
                        <input className="handover-notes" aria-label={`Observaciones de ${label}`} value={item.notes ?? ""} maxLength={500} placeholder="Observaciones" onChange={(event) => changeItem(area.key, item.key, { notes: event.target.value })} />
                        <button type="button" className="icon-action" title="Añadir fotos" aria-label={`Añadir fotos de ${label}`} onClick={() => pick(order.indexOf(item.key))}><ImagePlus size={15} /></button>
                        <button type="button" className="icon-action danger" title="Quitar" aria-label={`Quitar ${label}`} onClick={() => removeItem(area, item)}><Trash2 size={14} /></button>
                      </div>
                      {item.initial && <small>En la entrega: {item.initial.quantity}, {conditionLabels[item.initial.condition].toLowerCase()}{item.initial.notes ? `. ${item.initial.notes}` : ""}</small>}
                      <PhotoStrip photos={before} label={`Foto de ${label} en la entrega`} caption="Entrega" onOpen={onOpenPhoto} />
                      <PhotoStrip photos={photos} label={`Foto de ${label}`} caption={before.length && photos.length ? "Salida" : undefined} onOpen={onOpenPhoto} onRemove={onRemovePhoto} />
                    </li>
                  );
                })}
              </ul>
              <button type="button" className="link-button handover-add" onClick={() => changeArea(area.key, { items: [...area.items, newItem()] })}><Plus size={14} /> Añadir elemento</button>
            </section>
          ))}
          <button type="button" className="link-button handover-add" onClick={() => changeAreas([...areas, { key: newKey(), name: "", items: [newItem()] }])}><Plus size={14} /> Añadir estancia</button>
        </div>

        <div className="billing-section">
          <div className="field-group">
            <label htmlFor="handover-observations">Observaciones generales</label>
            <textarea id="handover-observations" name="observations" rows={3} maxLength={5000} defaultValue={report.observations ?? ""} />
          </div>
          <div className="handover-general">
            <PhotoStrip photos={report.photos.filter((photo) => !photo.handover_item_id)} label="Foto general" onOpen={onOpenPhoto} onRemove={onRemovePhoto} />
            <button type="button" className="link-button handover-add" onClick={() => pick(null)}><ImagePlus size={14} /> Añadir fotos generales</button>
          </div>
        </div>
      </fieldset>
    </form>
  );
}
