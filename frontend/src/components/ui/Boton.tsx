import Link from "next/link";
import type { ButtonHTMLAttributes, ComponentProps } from "react";

const BASE = "inline-flex items-center justify-center rounded font-titulo font-bold transition-colors";

const TAMANOS = {
  normal: "min-h-11 px-5 text-[15px]",
  chico: "min-h-10 px-3.5 text-sm",
};

const TONOS = {
  principal: "bg-azul text-superficie not-disabled:hover:bg-azul-700",
  /** Solo en la página pública: el rojo de la marca llama a pedir la demostración. */
  marca: "bg-rojo text-superficie not-disabled:hover:bg-critico",
  linea: "border border-linea bg-superficie text-tinta not-disabled:hover:border-azul not-disabled:hover:text-azul",
  peligro: "bg-critico text-superficie not-disabled:hover:bg-rojo",
};

type Props = ButtonHTMLAttributes<HTMLButtonElement> & {
  tono?: keyof typeof TONOS;
  tamano?: keyof typeof TAMANOS;
  /** Texto mientras se espera la respuesta. Con él, el botón queda bloqueado para no enviar dos veces. */
  cargando?: string | false;
};

export function Boton({ tono = "principal", tamano = "normal", cargando, className = "", type = "button", disabled, children, ...resto }: Props) {
  return (
    <button
      type={type}
      disabled={disabled || Boolean(cargando)}
      aria-busy={Boolean(cargando)}
      className={`${BASE} ${TAMANOS[tamano]} disabled:cursor-not-allowed disabled:opacity-55 ${TONOS[tono]} ${className}`}
      {...resto}
    >
      {cargando || children}
    </button>
  );
}

/** Un enlace a otra pantalla con aspecto de botón. */
export function EnlaceBoton({ tono = "principal", tamano = "normal", className = "", ...resto }: ComponentProps<typeof Link> & { tono?: keyof typeof TONOS; tamano?: keyof typeof TAMANOS }) {
  return <Link className={`${BASE} ${TAMANOS[tamano]} ${TONOS[tono]} ${className}`} {...resto} />;
}
