type Option = { value: string; label: string };

/** ISO 3166-1 alfa-2. */
const COUNTRIES = "AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW".split(" ");

/** ISO 4217 en circulación. Faltan las de tres decimales, que la API no admite. */
const CURRENCIES = "AED AFN ALL AMD AOA ARS AUD AWG AZN BAM BBD BDT BGN BIF BMD BND BOB BRL BSD BTN BWP BYN BZD CAD CDF CHF CLP CNY COP CRC CUP CVE CZK DJF DKK DOP DZD EGP ERN ETB EUR FJD FKP GBP GEL GHS GIP GMD GNF GTQ GYD HKD HNL HTG HUF IDR ILS INR IRR ISK JMD JPY KES KGS KHR KMF KPW KRW KYD KZT LAK LBP LKR LRD LSL MAD MDL MGA MKD MMK MNT MOP MRU MUR MVR MWK MXN MYR MZN NAD NGN NIO NOK NPR NZD PAB PEN PGK PHP PKR PLN PYG QAR RON RSD RUB RWF SAR SBD SCR SDG SEK SGD SHP SLE SOS SRD SSP STN SVC SYP SZL THB TJS TMT TOP TRY TTD TWD TZS UAH UGX USD UYU UZS VES VND VUV WST XAF XCD XOF XPF YER ZAR ZMW".split(" ");

const WITHOUT_DECIMALS = new Set("BIF CLP DJF GNF ISK JPY KMF KRW MGA PYG RWF UGX VND VUV XAF XOF XPF".split(" "));

const names = (type: "region" | "currency") => new Intl.DisplayNames(["es"], { type, fallback: "code" });
const sorted = (options: Option[]) => options.sort((left, right) => left.label.localeCompare(right.label, "es"));
/** Un valor guardado que no esté en la lista se conserva en vez de cambiarse sin avisar. */
const including = (options: Option[], current?: string | null) =>
  current && !options.some((option) => option.value === current) ? [{ value: current, label: current }, ...options] : options;

let countries: Option[] | undefined;
let currencies: Option[] | undefined;
let timezones: Option[] | undefined;

export function countryOptions(current?: string | null) {
  const display = names("region");
  countries ??= sorted(COUNTRIES.map((value) => ({ value, label: display.of(value) ?? value })));
  return including(countries, current);
}

export function currencyOptions(current?: string | null) {
  const display = names("currency");
  currencies ??= CURRENCIES.map((value) => ({ value, label: `${value}, ${display.of(value) ?? value}` }));
  return including(currencies, current);
}

export function timezoneOptions(current?: string | null) {
  timezones ??= ["UTC", ...Intl.supportedValuesOf("timeZone").filter((value) => value !== "UTC")]
    .map((value) => ({ value, label: value.replaceAll("_", " ") }));
  return including(timezones, current);
}

/** Paso de los campos de importe: hay monedas sin céntimos. */
export const amountStep = (currency: string) => (WITHOUT_DECIMALS.has(currency) ? "1" : "0.01");
