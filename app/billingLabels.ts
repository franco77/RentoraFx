import type { TaxComponent } from "./api";

export const methodLabels: Record<string, string> = {
  cash: "Efectivo",
  bank_transfer: "Transferencia",
  card: "Tarjeta",
  direct_debit: "Domiciliación",
  other: "Otro",
};

/** Monedas que se escriben 1,234.56; el resto, 1.234,56. Igual que en los PDF. */
const DECIMAL_POINT = new Set("AUD CAD CNY DOP GBP GTQ HKD HNL ILS INR JPY KRW MXN MYR NIO NZD PAB PEN PHP SGD SVC THB TWD USD".split(" "));

/** Muestra los céntimos solo cuando el importe los tiene. */
export function formatMoney(minor: number, currency = "EUR") {
  const digits = minor % 100 === 0 ? 0 : 2;
  return new Intl.NumberFormat(DECIMAL_POINT.has(currency) ? "es-MX" : "es-ES", {
    style: "currency",
    currency,
    minimumFractionDigits: digits,
    maximumFractionDigits: digits,
    useGrouping: "always",
  } as unknown as Intl.NumberFormatOptions).format(minor / 100);
}

/** «IVA 21 %, menos IRPF 19 %» */
export function describeTaxes(taxes: TaxComponent[]) {
  return taxes.map((tax) => `${tax.kind === "withheld" ? "menos " : ""}${tax.name} ${tax.rate.toLocaleString("es-ES", { maximumFractionDigits: 4 })} %`).join(", ") || "Exento";
}

export function formatDate(value: string) {
  return new Intl.DateTimeFormat("es-ES").format(new Date(`${value.slice(0, 10)}T00:00:00`));
}

export function todayKey() {
  const now = new Date();
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, "0")}-${String(now.getDate()).padStart(2, "0")}`;
}
