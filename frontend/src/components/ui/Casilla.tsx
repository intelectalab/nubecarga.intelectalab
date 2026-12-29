import type { InputHTMLAttributes, ReactNode } from "react";

export function Casilla({ children, className = "", ...resto }: Omit<InputHTMLAttributes<HTMLInputElement>, "type"> & { children: ReactNode }) {
  return (
    <label className={`flex min-h-10 items-center gap-3 has-disabled:text-gris ${className}`}>
      <input type="checkbox" className="size-5 shrink-0 accent-azul" {...resto} />
      <span>{children}</span>
    </label>
  );
}
