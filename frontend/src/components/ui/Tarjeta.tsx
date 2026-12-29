import type { ReactNode } from "react";

export function Tarjeta({ className = "", children }: { className?: string; children: ReactNode }) {
  return <section className={`rounded-lg border border-linea bg-superficie ${className}`}>{children}</section>;
}
