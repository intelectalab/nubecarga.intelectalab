"use client";

import { Check, ChevronDown, Search } from "lucide-react";
import { Children, Fragment, isValidElement, useEffect, useId, useLayoutEffect, useRef, useState, type KeyboardEvent, type MouseEvent, type OptionHTMLAttributes, type ReactNode } from "react";
import { llano } from "@/lib/textos";

/** Con más opciones que estas, la lista trae buscador. */
const SIN_BUSCADOR = 10;

type Opcion = { valor: string; nombre: string; bloqueada: boolean };

type Props = {
  etiqueta: string;
  /** Para barras de filtros: la etiqueta solo la oyen los lectores de pantalla. */
  etiquetaOculta?: boolean;
  error?: string;
  ayuda?: string;
  value: string | number;
  onChange: (evento: { target: { value: string } }) => void;
  disabled?: boolean;
  className?: string;
  /** Las opciones, como <option>. */
  children: ReactNode;
};

function leerOpciones(hijos: ReactNode): Opcion[] {
  return Children.toArray(hijos).flatMap((hijo) => {
    if (!isValidElement<OptionHTMLAttributes<HTMLOptionElement>>(hijo)) return [];
    if (hijo.type === Fragment) return leerOpciones(hijo.props.children);
    const nombre = Children.toArray(hijo.props.children).join("");
    return [{ valor: String(hijo.props.value ?? nombre), nombre, bloqueada: Boolean(hijo.props.disabled) }];
  });
}

/** Desplegable único del sistema. Se maneja con el cursor, el dedo o el teclado. */
export function Selector({ etiqueta, etiquetaOculta, error, ayuda, value, onChange, disabled, className = "", children }: Props) {
  const id = useId();
  const boton = useRef<HTMLButtonElement>(null);
  const [apertura, setApertura] = useState<{ texto: string }>();
  const opciones = leerOpciones(children);
  const elegida = opciones.find((o) => o.valor === String(value));
  const masLargo = opciones.reduce((largo, o) => (o.nombre.length > largo.length ? o.nombre : largo), "");
  const nota = error ?? ayuda;

  function cerrar(conTeclado = false) {
    setApertura(undefined);
    boton.current?.focus({ preventScroll: true, focusVisible: conTeclado } as FocusOptions);
  }

  function alTeclear(e: KeyboardEvent) {
    if (apertura) return; // Con la lista abierta, las teclas las atiende la lista.
    const letra = e.key.length === 1 && e.key !== " " && !e.ctrlKey && !e.metaKey && !e.altKey;
    if (!letra && !["ArrowDown", "ArrowUp", "Enter", " "].includes(e.key)) return;
    e.preventDefault();
    setApertura({ texto: letra ? e.key : "" });
  }

  return (
    <div className={className}>
      <label id={`${id}-etiqueta`} htmlFor={id} onClick={(e) => { e.preventDefault(); boton.current?.focus(); }} className={etiquetaOculta ? "sr-only" : "mb-1.5 block text-sm font-semibold"}>{etiqueta}</label>
      <button
        ref={boton}
        id={id}
        type="button"
        role="combobox"
        aria-haspopup="listbox"
        aria-expanded={Boolean(apertura)}
        aria-controls={apertura ? `${id}-lista` : undefined}
        aria-labelledby={`${id}-etiqueta`}
        aria-invalid={Boolean(error)}
        aria-describedby={nota ? `${id}-nota` : undefined}
        disabled={disabled}
        onClick={() => setApertura({ texto: "" })}
        onKeyDown={alTeclear}
        className={`flex w-full items-center justify-between gap-2 rounded border bg-superficie pr-2.5 pl-3 text-left text-tinta transition-colors not-disabled:hover:border-azul disabled:cursor-not-allowed disabled:bg-papel disabled:text-gris ${etiquetaOculta ? "h-10 text-sm" : "h-11 text-base"} ${error ? "border-critico" : apertura ? "border-azul ring-3 ring-azul-borde" : "border-control"}`}
      >
        {/* La opción más larga, invisible, fija el ancho: el filtro no se mueve al elegir otra. */}
        <span data-largo={masLargo} className="min-w-0 flex-1 after:invisible after:block after:h-0 after:overflow-hidden after:whitespace-nowrap after:content-[attr(data-largo)]">
          <span className="block truncate">{elegida?.nombre ?? "Sin elegir"}</span>
        </span>
        <ChevronDown aria-hidden size={16} className={`shrink-0 text-gris transition-transform motion-reduce:transition-none ${apertura ? "rotate-180" : ""}`} />
      </button>
      {nota && <p id={`${id}-nota`} className={`mt-1.5 text-sm ${error ? "text-critico" : "text-gris"}`}>{nota}</p>}
      {apertura && (
        <Lista
          id={`${id}-lista`}
          etiqueta={etiqueta}
          boton={boton}
          opciones={opciones}
          valor={String(value)}
          textoInicial={apertura.texto}
          alCerrar={cerrar}
          alElegir={(valor, conTeclado) => {
            cerrar(conTeclado);
            if (valor !== String(value)) onChange({ target: { value: valor } });
          }}
        />
      )}
    </div>
  );
}

function Lista({ id, etiqueta, boton, opciones, valor, textoInicial, alCerrar, alElegir }: {
  id: string;
  etiqueta: string;
  boton: { current: HTMLButtonElement | null };
  opciones: Opcion[];
  valor: string;
  textoInicial: string;
  alCerrar: (conTeclado?: boolean) => void;
  alElegir: (valor: string, conTeclado: boolean) => void;
}) {
  const conBuscador = opciones.length > SIN_BUSCADOR;
  const capa = useRef<HTMLDivElement>(null);
  const panel = useRef<HTMLDivElement>(null);
  const buscador = useRef<HTMLInputElement>(null);
  const [texto, setTexto] = useState(conBuscador ? textoInicial : "");
  const visibles = texto.trim() ? opciones.filter((o) => llano(o.nombre).includes(llano(texto.trim()))) : opciones;
  const queEmpiezaCon = (letra: string, desde: number) => {
    const orden = visibles.map((_, i) => (desde + 1 + i) % visibles.length);
    return orden.find((i) => !visibles[i].bloqueada && llano(visibles[i].nombre).startsWith(llano(letra)));
  };
  const [marcada, setMarcada] = useState(() => {
    const actual = visibles.findIndex((o) => o.valor === valor);
    const porLetra = textoInicial && !conBuscador ? queEmpiezaCon(textoInicial, actual) : undefined;
    return porLetra ?? (actual >= 0 ? actual : visibles.findIndex((o) => !o.bloqueada));
  });

  // «popover» la dibuja encima de todo, también de las ventanas, sin que nada la recorte.
  useLayoutEffect(() => {
    const [c, p, b] = [capa.current, panel.current, boton.current];
    if (!c || !p || !b) return;
    c.showPopover?.();
    const acomodar = () => {
      const caja = b.getBoundingClientRect();
      const alto = window.visualViewport?.height ?? window.innerHeight; // Sin el teclado del celular.
      const [arriba, abajo] = [caja.top - 12, alto - caja.bottom - 12];
      const vaArriba = abajo < 260 && arriba > abajo;
      p.style.minWidth = `${Math.max(caja.width, p.offsetWidth)}px`; // No se angosta al buscar.
      p.style.maxHeight = `${Math.max(160, Math.min(360, vaArriba ? arriba : abajo))}px`;
      p.style.left = `${Math.max(8, Math.min(caja.left, document.documentElement.clientWidth - p.offsetWidth - 8))}px`;
      p.style.top = vaArriba ? "auto" : `${caja.bottom + 4}px`;
      p.style.bottom = vaArriba ? `${c.clientHeight - caja.top + 4}px` : "auto";
    };
    acomodar();
    // Con el dedo no se enfoca solo: el teclado del celular taparía la lista.
    if (window.matchMedia("(pointer: fine)").matches) buscador.current?.focus({ preventScroll: true });
    window.addEventListener("resize", acomodar);
    window.addEventListener("scroll", acomodar, true);
    window.visualViewport?.addEventListener("resize", acomodar);
    return () => {
      window.removeEventListener("resize", acomodar);
      window.removeEventListener("scroll", acomodar, true);
      window.visualViewport?.removeEventListener("resize", acomodar);
    };
  }, [boton]);

  useEffect(() => {
    const opcion = panel.current?.querySelector('[data-marcada="true"]');
    opcion?.scrollIntoView({ block: "nearest" });
    // Sin buscador, el foco sigue en el botón: así el lector de pantalla dice la opción marcada.
    const b = boton.current;
    if (opcion) b?.setAttribute("aria-activedescendant", opcion.id);
    return () => b?.removeAttribute("aria-activedescendant");
  }, [marcada, texto, boton]);

  // Las teclas llegan desde el botón o desde el buscador, según cuál tenga el foco.
  useEffect(() => {
    const mover = (paso: 1 | -1, desde: number) => {
      for (let i = desde + paso; i >= 0 && i < visibles.length; i += paso) if (!visibles[i].bloqueada) return setMarcada(i);
    };
    const alTeclear = (e: globalThis.KeyboardEvent) => {
      const enBuscador = e.target === buscador.current;
      if (e.key === "Tab") return alCerrar(true); // El foco vuelve al botón y desde ahí sigue su camino.
      if (e.key === "Escape") alCerrar(true);
      else if (e.key === "ArrowDown") mover(1, marcada);
      else if (e.key === "ArrowUp") mover(-1, marcada);
      else if (e.key === "Home" && !enBuscador) mover(1, -1);
      else if (e.key === "End" && !enBuscador) mover(-1, visibles.length);
      else if (e.key === "Enter" || (e.key === " " && !enBuscador)) {
        const o = visibles[marcada];
        if (o && !o.bloqueada) alElegir(o.valor, true);
      } else if (!enBuscador && !conBuscador && e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) setMarcada(queEmpiezaCon(e.key, marcada) ?? marcada);
      else return;
      // Que Escape no cierre además la ventana, ni Enter envíe el formulario.
      e.preventDefault();
      e.stopPropagation();
    };
    window.addEventListener("keydown", alTeclear, true);
    return () => window.removeEventListener("keydown", alTeclear, true);
  });

  /** La capa recibe el clic de afuera: cierra la lista sin cerrar la ventana de atrás. Si cayó en otro desplegable, lo abre. */
  function tocarAfuera(e: MouseEvent<HTMLDivElement>) {
    if (e.target !== e.currentTarget) return;
    const debajo = document.elementsFromPoint(e.clientX, e.clientY).map((x) => x.closest<HTMLButtonElement>("button[role=combobox]")).find(Boolean);
    alCerrar();
    if (debajo && debajo !== boton.current) debajo.click();
  }

  return (
    <div ref={capa} popover="manual" onClick={tocarAfuera} className="fixed inset-0 z-50 m-0 size-full max-h-none max-w-none overflow-hidden border-0 bg-transparent p-0 text-tinta">
      <div ref={panel} className="absolute flex w-max max-w-[min(24rem,calc(100vw-1rem))] flex-col overflow-hidden rounded-lg border border-linea bg-superficie text-sm font-normal shadow-lg">
        {conBuscador && (
          <div className="relative shrink-0 border-b border-linea p-2">
            <Search aria-hidden size={16} className="pointer-events-none absolute top-1/2 left-5 -translate-y-1/2 text-gris" />
            <input
              ref={buscador}
              type="text"
              role="combobox"
              aria-expanded
              aria-controls={id}
              aria-activedescendant={visibles[marcada] ? `${id}-${marcada}` : undefined}
              aria-label={`Buscar en ${etiqueta}`}
              placeholder="Buscar…"
              autoComplete="off"
              maxLength={60}
              value={texto}
              onChange={(e) => {
                const nuevo = e.target.value;
                setTexto(nuevo);
                setMarcada(opciones.filter((o) => llano(o.nombre).includes(llano(nuevo.trim()))).findIndex((o) => !o.bloqueada));
              }}
              className="h-10 w-full rounded border border-control bg-superficie pr-3 pl-9 text-base outline-none! focus:border-azul sm:text-sm"
            />
          </div>
        )}
        <ul id={id} role="listbox" aria-label={etiqueta} className="min-h-0 overflow-y-auto overscroll-contain p-1.5">
          {visibles.map((o, i) => (
            <li
              key={o.valor}
              id={`${id}-${i}`}
              role="option"
              aria-selected={o.valor === valor}
              aria-disabled={o.bloqueada || undefined}
              data-marcada={i === marcada}
              onMouseDown={(e) => e.preventDefault()}
              onMouseMove={() => { if (!o.bloqueada && i !== marcada) setMarcada(i); }}
              onClick={() => { if (!o.bloqueada) alElegir(o.valor, false); }}
              className={`flex min-h-11 items-center justify-between gap-4 rounded px-3 py-1.5 sm:min-h-9 ${o.bloqueada ? "cursor-not-allowed text-gris" : "cursor-pointer"} ${i === marcada && !o.bloqueada ? "bg-azul-tinte text-azul" : ""} ${o.valor === valor ? "font-semibold text-azul" : ""}`}
            >
              <span className="min-w-0 wrap-break-word">{o.nombre}</span>
              <Check aria-hidden size={16} className={`shrink-0 ${o.valor === valor ? "" : "invisible"}`} />
            </li>
          ))}
        </ul>
        {visibles.length === 0 && <p role="status" className="px-4 pt-1 pb-4 text-gris">Ninguna opción coincide con «{texto.trim()}».</p>}
      </div>
    </div>
  );
}
