"use client";

import { X } from "lucide-react";
import type { HandoverCondition, HandoverPhoto, HandoverReport } from "./api";
import { formatDate } from "./billingLabels";

export const conditionLabels: Record<HandoverCondition, string> = {
  new: "Nuevo",
  good: "Bueno",
  fair: "Con desgaste",
  damaged: "Dañado",
  missing: "Falta",
};

type PhotoStripProps = {
  photos: HandoverPhoto[];
  label: string;
  caption?: string;
  onOpen: (photo: HandoverPhoto) => void;
  onRemove?: (photo: HandoverPhoto) => void;
};

export function PhotoStrip({ photos, label, caption, onOpen, onRemove }: PhotoStripProps) {
  if (photos.length === 0) return null;
  return (
    <div className="handover-photos">
      {caption && <span>{caption}</span>}
      {photos.map((photo, index) => (
        <div key={photo.id}>
          <button type="button" onClick={() => onOpen(photo)} aria-label={`Ampliar: ${label} ${index + 1}`}><img src={photo.thumbnail_url} alt="" loading="lazy" /></button>
          {onRemove && <button type="button" className="handover-photo-remove" aria-label={`Eliminar: ${label} ${index + 1}`} onClick={() => onRemove(photo)}><X size={12} /></button>}
        </div>
      ))}
    </div>
  );
}

/** Acta cerrada: lo mismo que lleva el PDF, con las fotos junto a cada elemento. */
export default function HandoverDetails({ report, entry, onOpenPhoto }: { report: HandoverReport; entry?: HandoverReport; onOpenPhoto: (photo: HandoverPhoto) => void }) {
  const isExit = report.type === "check_out";
  const areas = [...new Set(report.items.map((item) => item.area))];
  const general = report.photos.filter((photo) => !photo.handover_item_id);

  return (
    <>
      <dl className="billing-figures">
        <div><dt>{isExit ? "Devolución" : "Entrega"}</dt><dd>{formatDate(report.occurred_on)}</dd></div>
        <div><dt>Llaves</dt><dd className="handover-text">{report.keys || "Sin indicar"}</dd></div>
        <div><dt>Contadores</dt><dd className="handover-text">{report.readings?.length ? report.readings.map((reading) => <span key={reading.name}>{reading.name}: {reading.value || "sin lectura"}</span>) : "Sin lecturas"}</dd></div>
      </dl>
      {areas.map((area) => (
        <section className="billing-section" key={area}>
          <h3>{area}</h3>
          <ul className="billing-list handover-list">
            {report.items.filter((item) => item.area === area).map((item) => {
              const initial = item.initial;
              const changed = initial && (initial.condition !== item.condition || initial.quantity !== item.quantity);
              const before = (entry?.photos ?? []).filter((photo) => initial && photo.handover_item_id === initial.item_id);
              const photos = report.photos.filter((photo) => photo.handover_item_id === item.id);
              return (
                <li key={item.id}>
                  <div>
                    {item.quantity > 1 && `${item.quantity} × `}{item.name}
                    {item.notes && <small>{item.notes}</small>}
                    {isExit && <small>{initial ? `En la entrega: ${initial.quantity}, ${conditionLabels[initial.condition].toLowerCase()}` : "No figuraba en la entrega"}</small>}
                    <PhotoStrip photos={before} label={`Foto de ${item.name} en la entrega`} caption="Entrega" onOpen={onOpenPhoto} />
                    <PhotoStrip photos={photos} label={`Foto de ${item.name}`} caption={before.length && photos.length ? "Salida" : undefined} onOpen={onOpenPhoto} />
                  </div>
                  <strong className={changed ? "amount-negative" : ""}>{conditionLabels[item.condition]}</strong>
                </li>
              );
            })}
          </ul>
        </section>
      ))}
      {(report.observations || general.length > 0) && (
        <section className="billing-section">
          <h3>Observaciones generales</h3>
          {report.observations && <p className="handover-observations">{report.observations}</p>}
          <PhotoStrip photos={general} label="Foto general" onOpen={onOpenPhoto} />
        </section>
      )}
    </>
  );
}
