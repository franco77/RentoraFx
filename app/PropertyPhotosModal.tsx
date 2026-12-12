"use client";

import { ChangeEvent, useEffect, useRef, useState } from "react";
import { ChevronLeft, ChevronRight, ImagePlus, Images, LoaderCircle, Star, Trash2, X } from "lucide-react";
import type { ApiProperty, PropertyPhotoActions } from "./api";
import { MAX_PROPERTY_PHOTOS, preparePhoto } from "./photoFile";

type PropertyPhotosModalProps = {
  property: ApiProperty;
  actions: PropertyPhotoActions;
  onClose: () => void;
};

export default function PropertyPhotosModal({ property, actions, onClose }: PropertyPhotosModalProps) {
  const [busy, setBusy] = useState("");
  const [errors, setErrors] = useState<string[]>([]);
  const [openId, setOpenId] = useState<string | null>(null);
  const input = useRef<HTMLInputElement>(null);
  const photos = property.photos ?? [];
  const open = photos.find((photo) => photo.id === openId);
  const openIndex = open ? photos.indexOf(open) : -1;
  const free = MAX_PROPERTY_PHOTOS - photos.length;

  useEffect(() => {
    // Los enlaces de las fotos caducan: se renuevan por si el panel lleva horas abierto.
    actions.refresh().catch(() => undefined);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [property.id]);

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

  const upload = async (event: ChangeEvent<HTMLInputElement>) => {
    const files = Array.from(event.target.files ?? []);
    event.target.value = "";
    if (files.length === 0) return;
    const problems = files.length > free ? [`Solo se suben las primeras ${free}: el máximo es ${MAX_PROPERTY_PHOTOS} fotos por propiedad.`] : [];
    const accepted = files.slice(0, free);
    setErrors([]);
    // De una en una para conservar el orden elegido; un fallo no detiene las demás.
    for (const [index, file] of accepted.entries()) {
      setBusy(accepted.length === 1 ? "Subiendo la foto…" : `Subiendo ${index + 1} de ${accepted.length}…`);
      try {
        await actions.upload(property.id, await preparePhoto(file));
      } catch (caught) {
        problems.push(`${file.name}: ${caught instanceof Error ? caught.message : "no se pudo subir."}`);
      }
    }
    await actions.refresh().catch(() => undefined);
    setErrors(problems);
    setBusy("");
  };

  const move = (from: number, to: number) => run("Guardando el orden…", async () => {
    const ids = photos.map((photo) => photo.id);
    ids.splice(to, 0, ...ids.splice(from, 1));
    await actions.reorder(property.id, ids);
  });

  const remove = (id: string) => {
    if (!window.confirm("¿Eliminar esta foto? No se puede recuperar.")) return;
    void run("Eliminando la foto…", async () => {
      await actions.remove(property.id, id);
      setOpenId(null);
    });
  };

  return (
    <div className="modal-shell" role="dialog" aria-modal="true" aria-labelledby="photos-title">
      <button className="app-modal-backdrop" onClick={onClose} aria-label="Cerrar fotos" />
      <section className="property-modal photos-modal">
        <div className="property-modal-head">
          <div className="property-modal-icon"><Images size={21} /></div>
          <div>
            <span>FOTOS</span>
            <h2 id="photos-title">{property.name}</h2>
            <p>{photos.length} de {MAX_PROPERTY_PHOTOS} fotos. La primera es la portada.</p>
          </div>
          <button type="button" onClick={onClose} aria-label="Cerrar"><X size={19} /></button>
        </div>

        {errors.length > 0 && <div className="auth-error property-form-error" role="alert">{errors.map((message) => <div key={message}>{message}</div>)}</div>}

        {open ? (
          <div className="photo-viewer">
            <img src={open.url} alt={`Foto ${openIndex + 1} de ${property.name}`} width={open.width} height={open.height} />
            <div className="photo-viewer-bar">
              <button type="button" className="btn-cancel" onClick={() => setOpenId(null)}>Ver todas</button>
              <div>
                <button type="button" className="icon-action" aria-label="Foto anterior" disabled={openIndex === 0} onClick={() => setOpenId(photos[openIndex - 1].id)}><ChevronLeft size={16} /></button>
                <span>{openIndex + 1} de {photos.length}</span>
                <button type="button" className="icon-action" aria-label="Foto siguiente" disabled={openIndex === photos.length - 1} onClick={() => setOpenId(photos[openIndex + 1].id)}><ChevronRight size={16} /></button>
              </div>
            </div>
          </div>
        ) : (
          <div className="billing-section">
            {photos.length === 0 ? (
              <p className="billing-empty">Esta propiedad aún no tiene fotos. Añade varias a la vez en JPG, PNG o WebP.</p>
            ) : (
              <ul className="photo-grid">
                {photos.map((photo, index) => (
                  <li key={photo.id}>
                    <button type="button" className="photo-open" onClick={() => setOpenId(photo.id)} aria-label={`Ampliar la foto ${index + 1}`}>
                      <img src={photo.thumbnail_url} alt="" loading="lazy" />
                      {index === 0 && <span>Portada</span>}
                    </button>
                    <div>
                      <button type="button" className="icon-action" title="Mover antes" aria-label={`Mover antes la foto ${index + 1}`} disabled={busy !== "" || index === 0} onClick={() => void move(index, index - 1)}><ChevronLeft size={15} /></button>
                      <button type="button" className="icon-action" title="Mover después" aria-label={`Mover después la foto ${index + 1}`} disabled={busy !== "" || index === photos.length - 1} onClick={() => void move(index, index + 1)}><ChevronRight size={15} /></button>
                      <button type="button" className="icon-action" title="Usar como portada" aria-label={`Usar como portada la foto ${index + 1}`} disabled={busy !== "" || index === 0} onClick={() => void move(index, 0)}><Star size={14} /></button>
                      <button type="button" className="icon-action danger" title="Eliminar" aria-label={`Eliminar la foto ${index + 1}`} disabled={busy !== ""} onClick={() => remove(photo.id)}><Trash2 size={14} /></button>
                    </div>
                  </li>
                ))}
              </ul>
            )}
          </div>
        )}

        <div className="property-modal-actions">
          <span className="photo-status" role="status">{busy && <><LoaderCircle className="spin" size={15} /> {busy}</>}</span>
          <button type="button" className="btn-cancel" onClick={onClose}>Cerrar</button>
          <input ref={input} type="file" accept="image/jpeg,image/png,image/webp" multiple hidden onChange={(event) => void upload(event)} />
          <button type="button" className="btn-save-property" disabled={busy !== "" || free <= 0} onClick={() => input.current?.click()}>
            <ImagePlus size={17} /> {free <= 0 ? "Límite alcanzado" : "Añadir fotos"}
          </button>
        </div>
      </section>
    </div>
  );
}
