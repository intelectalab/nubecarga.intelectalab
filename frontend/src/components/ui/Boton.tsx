import Link from "next/link";
import type { ButtonHTMLAttributes, ComponentProps } from "react";

const BASE = "inline-flex min-h-11 items-center justify-center rounded px-5 font-titulo text-[15px] font-bold transition-colors";

const TONOS = {
  principal: "bg-azul text-superficie not-disabled:hover:bg-azul-700",
  linea: "border border-linea bg-superficie text-tinta not-disabled:hover:border-azul not-disabled:hover:text-azul",
};

type Props = ButtonHTMLAttributes<HTMLButtonElement> & {
  tono?: keyof typeof TONOS;
  /** Texto mientras se espera la respuesta. Con él, el botón queda bloqueado para no enviar dos veces. */
  cargando?: string | false;
};

export function Boton({ tono = "principal", cargando, className = "", type = "button", disabled, children, ...resto }: Props) {
  return (
    <button
      type={type}
      disabled={disabled || Boolean(cargando)}
      aria-busy={Boolean(cargando)}
      className={`${BASE} disabled:cursor-not-allowed disabled:opacity-55 ${TONOS[tono]} ${className}`}
      {...resto}
    >
      {cargando || children}
    </button>
  );
}

/** Un enlace a otra pantalla con aspecto de botón. */
export function EnlaceBoton({ tono = "principal", className = "", ...resto }: ComponentProps<typeof Link> & { tono?: keyof typeof TONOS }) {
  return <Link className={`${BASE} ${TONOS[tono]} ${className}`} {...resto} />;
}
