import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";

async function render() {
  const workerUrl = new URL("../dist/server/index.js", import.meta.url);
  workerUrl.searchParams.set("test", `${process.pid}-${Date.now()}`);
  const { default: worker } = await import(workerUrl.href);
  return worker.fetch(
    new Request("http://localhost/", { headers: { accept: "text/html" } }),
    { ASSETS: { fetch: async () => new Response("Not found", { status: 404 }) } },
    { waitUntil() {}, passThroughOnException() {} },
  );
}

test("renderiza el panel de Rentora", async () => {
  const response = await render();
  assert.equal(response.status, 200);
  assert.match(response.headers.get("content-type") ?? "", /^text\/html\b/i);
  const html = await response.text();
  assert.match(html, /<title>Rentora \| Gestión patrimonial<\/title>/i);
  assert.match(html, /Tu patrimonio, bajo control/);
  assert.match(html, /Conectando con Rentora/);
  assert.doesNotMatch(html, /codex-preview|Your site is taking shape|Building your site/i);
});

test("incluye metadatos sociales y retira el starter", async () => {
  const [layout, packageJson] = await Promise.all([
    readFile(new URL("../app/layout.tsx", import.meta.url), "utf8"),
    readFile(new URL("../package.json", import.meta.url), "utf8"),
  ]);
  assert.match(layout, /Rentora \| Gestión patrimonial/);
  assert.match(layout, /\/og\.png/);
  assert.doesNotMatch(packageJson, /react-loading-skeleton/);
  await access(new URL("../public/og.png", import.meta.url));
  await assert.rejects(access(new URL("../app/_sites-preview/SkeletonPreview.tsx", import.meta.url)));
});

test("incluye los módulos operativos de propiedades, inquilinos, contratos, documentos, cobros y tickets", async () => {
  const [dashboard, tenantForm, contractForm, paymentForm, ticketForm, ticketDetail, api] = await Promise.all([
    readFile(new URL("../app/RentalDashboard.tsx", import.meta.url), "utf8"),
    readFile(new URL("../app/TenantFormModal.tsx", import.meta.url), "utf8"),
    readFile(new URL("../app/ContractFormModal.tsx", import.meta.url), "utf8"),
    readFile(new URL("../app/PaymentFormModal.tsx", import.meta.url), "utf8"),
    readFile(new URL("../app/TicketFormModal.tsx", import.meta.url), "utf8"),
    readFile(new URL("../app/TicketDetailModal.tsx", import.meta.url), "utf8"),
    readFile(new URL("../app/api.ts", import.meta.url), "utf8"),
  ]);
  assert.match(dashboard, /Nuevo inquilino/);
  assert.match(dashboard, /Configuración global/);
  assert.match(dashboard, /Documentos/);
  assert.match(dashboard, /Descargar contrato PDF/);
  assert.match(tenantForm, /Registrar un inquilino/);
  assert.match(contractForm, /Formalizar un contrato/);
  assert.match(paymentForm, /Aplicar un pago/);
  assert.match(ticketForm, /Abrir un ticket/);
  assert.match(ticketDetail, /Conversación/);
  assert.match(api, /\/tenants\?per_page=100/);
  assert.match(api, /\/contracts\?per_page=100/);
  assert.match(api, /"\/payments"/);
  assert.match(api, /\/tickets\?per_page=100/);
  assert.match(api, /\/documents/);
  assert.match(api, /\/contracts\/\$\{contractId\}\/pdf/);
});
