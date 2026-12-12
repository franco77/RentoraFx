import type { Metadata } from "next";
import "bootstrap/dist/css/bootstrap.min.css";
import "@fontsource-variable/hanken-grotesk";
import "./globals.css";
import "./dashboard.css";
import "./billing.css";

export const metadata: Metadata = {
  metadataBase: new URL("https://rentora.site"),
  title: "Rentora | Gestión patrimonial",
  description: "Plataforma integral para administrar propiedades, contratos, cobros, mantenimiento y rentabilidad.",
  icons: {
    icon: "/favicon.svg",
    shortcut: "/favicon.svg",
  },
  openGraph: {
    title: "Rentora | Gestión patrimonial",
    description: "Tu patrimonio, bajo control.",
    images: [{ url: "/og.png", width: 1200, height: 630, alt: "Rentora — Tu patrimonio, bajo control." }],
  },
  twitter: {
    card: "summary_large_image",
    title: "Rentora | Gestión patrimonial",
    description: "Tu patrimonio, bajo control.",
    images: ["/og.png"],
  },
};

export default function RootLayout({
  children,
}: Readonly<{
  children: React.ReactNode;
}>) {
  return (
    <html lang="es">
      <body>{children}</body>
    </html>
  );
}
