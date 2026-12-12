"use client";

import { FormEvent, useState } from "react";
import { Building2, LoaderCircle, Save, X } from "lucide-react";
import type { ApiProperty, Organization, PropertyPayload } from "./api";
import { ApiError } from "./api";
import { countryOptions } from "./regions";

type PropertyFormModalProps = {
  property: ApiProperty | null;
  organization: Organization;
  isAdmin: boolean;
  onClose: () => void;
  onSubmit: (payload: PropertyPayload) => Promise<void>;
};

const toMajor = (minor?: number | null) =>
  minor === null || minor === undefined ? "" : String(minor / 100);

export default function PropertyFormModal({
  property,
  organization,
  isAdmin,
  onClose,
  onSubmit,
}: PropertyFormModalProps) {
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState("");

  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setSubmitting(true);
    setError("");

    const form = new FormData(event.currentTarget);
    const numberOrNull = (key: string) => {
      const value = String(form.get(key) ?? "").trim();
      return value === "" ? null : Number(value);
    };
    const moneyOrNull = (key: string) => {
      const value = numberOrNull(key);
      return value === null ? null : Math.round(value * 100);
    };

    const payload: PropertyPayload = {
      code: String(form.get("code") ?? "")
        .trim()
        .toUpperCase(),
      name: String(form.get("name") ?? "").trim(),
      type: String(form.get("type")) as PropertyPayload["type"],
      status: String(form.get("status")) as PropertyPayload["status"],
      address_line: String(form.get("address_line") ?? "").trim(),
      city: String(form.get("city") ?? "").trim(),
      region: String(form.get("region") ?? "").trim() || null,
      postal_code: String(form.get("postal_code") ?? "").trim() || null,
      country: String(
        form.get("country") ?? organization.country,
      ).toUpperCase(),
      bedrooms: numberOrNull("bedrooms"),
      bathrooms: numberOrNull("bathrooms"),
      area_m2: numberOrNull("area_m2"),
      acquisition_cost_minor: moneyOrNull("acquisition_cost"),
      market_value_minor: moneyOrNull("market_value"),
      ...(isAdmin ? { management_fee_percent: numberOrNull("management_fee") ?? 0 } : {}),
      features: String(form.get("features") ?? "")
        .split(",")
        .map((feature) => feature.trim())
        .filter(Boolean),
    };

    try {
      await onSubmit(payload);
    } catch (caught) {
      if (caught instanceof ApiError) {
        const validation = caught.body.errors
          ? Object.values(caught.body.errors).flat()[0]
          : null;
        setError(validation ?? caught.message);
      } else {
        setError("No se pudo guardar la propiedad. Inténtalo de nuevo.");
      }
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div
      className="modal-shell"
      role="dialog"
      aria-modal="true"
      aria-labelledby="property-modal-title"
    >
      <button
        className="app-modal-backdrop"
        onClick={onClose}
        aria-label="Cerrar formulario"
      />
      <form className="property-modal" onSubmit={submit}>
        <div className="property-modal-head">
          <div className="property-modal-icon">
            <Building2 size={21} />
          </div>
          <div>
            <span>{property ? "EDITAR INMUEBLE" : "NUEVA PROPIEDAD"}</span>
            <h2 id="property-modal-title">
              {property ? property.name : "Registrar una propiedad"}
            </h2>
            <p>Datos generales, ubicación y valoración de la unidad.</p>
          </div>
          <button type="button" onClick={onClose} aria-label="Cerrar">
            <X size={19} />
          </button>
        </div>

        {error && <div className="auth-error property-form-error">{error}</div>}

        <div className="property-form-grid">
          <div className="field-group">
            <label htmlFor="property-code">Código</label>
            <input
              id="property-code"
              name="code"
              defaultValue={property?.code}
              placeholder="MAD-001"
              maxLength={40}
              required
            />
          </div>
          <div className="field-group field-span-2">
            <label htmlFor="property-name">Nombre de la propiedad</label>
            <input
              id="property-name"
              name="name"
              defaultValue={property?.name}
              placeholder="Apartamento Centro"
              maxLength={160}
              required
            />
          </div>
          <div className="field-group">
            <label htmlFor="property-type">Tipo</label>
            <select
              id="property-type"
              name="type"
              defaultValue={property?.type ?? "apartment"}
            >
              <option value="apartment">Apartamento</option>
              <option value="house">Casa</option>
              <option value="commercial">Local comercial</option>
            </select>
          </div>
          <div className="field-group">
            <label htmlFor="property-status">Estado</label>
            <select
              id="property-status"
              name="status"
              defaultValue={property?.status ?? "available"}
            >
              <option value="available">Disponible</option>
              <option value="rented">Alquilado</option>
              <option value="maintenance">Mantenimiento</option>
            </select>
          </div>
          <div className="field-group field-span-2">
            <label htmlFor="property-address">Dirección</label>
            <input
              id="property-address"
              name="address_line"
              defaultValue={property?.address_line}
              placeholder="Calle Mayor 1"
              maxLength={220}
              required
            />
          </div>
          <div className="field-group">
            <label htmlFor="property-city">Ciudad</label>
            <input
              id="property-city"
              name="city"
              defaultValue={property?.city}
              placeholder="Madrid"
              maxLength={100}
              required
            />
          </div>
          <div className="field-group">
            <label htmlFor="property-region">Provincia / región</label>
            <input
              id="property-region"
              name="region"
              defaultValue={property?.region ?? ""}
              placeholder="Madrid"
              maxLength={100}
            />
          </div>
          <div className="field-group">
            <label htmlFor="property-postal">Código postal</label>
            <input
              id="property-postal"
              name="postal_code"
              defaultValue={property?.postal_code ?? ""}
              placeholder="28001"
              maxLength={20}
            />
          </div>
          <div className="field-group">
            <label htmlFor="property-country">País</label>
            <select
              id="property-country"
              name="country"
              defaultValue={property?.country ?? organization.country}
              required
            >
              {countryOptions(property?.country ?? organization.country).map((country) => <option key={country.value} value={country.value}>{country.label}</option>)}
            </select>
          </div>
          <div className="field-group">
            <label htmlFor="property-bedrooms">Habitaciones</label>
            <input
              id="property-bedrooms"
              name="bedrooms"
              type="number"
              min="0"
              max="100"
              defaultValue={property?.bedrooms ?? ""}
            />
          </div>
          <div className="field-group">
            <label htmlFor="property-bathrooms">Baños</label>
            <input
              id="property-bathrooms"
              name="bathrooms"
              type="number"
              min="0"
              step="0.5"
              defaultValue={property?.bathrooms ?? ""}
            />
          </div>
          <div className="field-group">
            <label htmlFor="property-area">Superficie (m²)</label>
            <input
              id="property-area"
              name="area_m2"
              type="number"
              min="0"
              step="0.01"
              defaultValue={property?.area_m2 ?? ""}
            />
          </div>
          <div className="field-group">
            <label htmlFor="property-cost">
              Coste de adquisición ({organization.currency})
            </label>
            <input
              id="property-cost"
              name="acquisition_cost"
              type="number"
              min="0"
              step="0.01"
              defaultValue={toMajor(property?.acquisition_cost_minor)}
            />
          </div>
          <div className="field-group">
            <label htmlFor="property-value">
              Valor de mercado ({organization.currency})
            </label>
            <input
              id="property-value"
              name="market_value"
              type="number"
              min="0"
              step="0.01"
              defaultValue={toMajor(property?.market_value_minor)}
            />
          </div>
          {isAdmin && (
            <div className="field-group">
              <label htmlFor="property-fee">Comisión de gestión (%)</label>
              <input id="property-fee" name="management_fee" type="number" min="0" max="100" step="0.01" defaultValue={Number(property?.management_fee_percent ?? 0)} />
              <small>Se descuenta de lo cobrado en la liquidación al propietario.</small>
            </div>
          )}
          <div className="field-group field-span-3">
            <label htmlFor="property-features">Características</label>
            <input
              id="property-features"
              name="features"
              defaultValue={property?.features?.join(", ") ?? ""}
              placeholder="Ascensor, terraza, garaje"
            />
            <small>Separa cada característica con una coma.</small>
          </div>
        </div>

        <div className="property-modal-actions">
          <button type="button" className="btn-cancel" onClick={onClose}>
            Cancelar
          </button>
          <button
            type="submit"
            className="btn-save-property"
            disabled={submitting}
          >
            {submitting ? (
              <LoaderCircle className="spin" size={17} />
            ) : (
              <Save size={17} />
            )}
            {submitting
              ? "Guardando…"
              : property
                ? "Guardar cambios"
                : "Crear propiedad"}
          </button>
        </div>
      </form>
    </div>
  );
}
