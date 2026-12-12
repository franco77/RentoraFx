export const methodLabels: Record<string, string> = {
  cash: "Efectivo",
  bank_transfer: "Transferencia",
  card: "Tarjeta",
  direct_debit: "Domiciliación",
  other: "Otro",
};

/** Muestra los céntimos solo cuando el importe los tiene. */
export function formatMoney(minor: number, currency = "EUR") {
  const digits = minor % 100 === 0 ? 0 : 2;
  return new Intl.NumberFormat("es-ES", {
    style: "currency",
    currency,
    minimumFractionDigits: digits,
    maximumFractionDigits: digits,
    useGrouping: "always",
  } as unknown as Intl.NumberFormatOptions).format(minor / 100);
}

export function formatDate(value: string) {
  return new Intl.DateTimeFormat("es-ES").format(new Date(`${value.slice(0, 10)}T00:00:00`));
}

export function todayKey() {
  const now = new Date();
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, "0")}-${String(now.getDate()).padStart(2, "0")}`;
}
