"use client";

import { useEffect, useRef, useState, type FormEvent, type ReactNode } from "react";
import { AreaDeTexto, Aviso, Boton, Campo, Casilla, Selector, Tarjeta } from "@/components/ui";
import { comoErrorDeApi, pedirSinSesion, type ErrorDeApi } from "@/lib/api";
import { aCentimos, dinero } from "@/lib/dinero";
import { fechaCompleta, fechaCorta } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { errorDeCorreo } from "@/modulos/acceso/validar";

type Negocio = { razon_social: string; ruc: string; direccion: string | null };
type Registrada = { numero: string; codigo: string; fecha: string; vence: string };
type Fila = [string, string];

const TIPOS = [
  ["RECLAMO", "Reclamo", "No está conforme con el producto o el servicio."],
  ["QUEJA", "Queja", "Su malestar no es por el producto o el servicio, sino, por ejemplo, por cómo lo atendieron."],
] as const;
const DOCUMENTOS = [["DNI", "DNI"], ["CE", "Carné de extranjería"], ["PASAPORTE", "Pasaporte"], ["RUC", "RUC"]] as const;
const TEXTOS = ["nombre", "documento_numero", "domicilio", "telefono", "email", "apoderado_nombre", "apoderado_domicilio", "apoderado_telefono", "apoderado_email", "descripcion", "detalle", "pedido", "sitio_web"];
const NOTA = "La formulación del reclamo no impide acudir a otras vías de solución de controversias ni es requisito previo para interponer una denuncia ante el Indecopi.";

const Parte = ({ numero, titulo, children }: { numero: number; titulo: string; children: ReactNode }) => (
  <fieldset className="min-w-0 border-t border-linea pt-6">
    <legend className="float-left mb-4 w-full font-titulo text-lg font-bold text-azul">{numero}. {titulo}</legend>
    <div className="clear-both grid gap-4 sm:grid-cols-2">{children}</div>
  </fieldset>
);

export function FormularioDeReclamacion({ negocio, privacidad = false }: { negocio?: Negocio; privacidad?: boolean }) {
  const [tipo, setTipo] = useState("");
  const [documento, setDocumento] = useState("DNI");
  const [bien, setBien] = useState("SERVICIO");
  const [menor, setMenor] = useState(false);
  const [errores, setErrores] = useState<Record<string, string | undefined>>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [enviando, setEnviando] = useState(false);
  const [hoja, setHoja] = useState<{ registrada: Registrada; filas: Fila[]; correo: string }>();

  async function enviar(evento: FormEvent<HTMLFormElement>) {
    evento.preventDefault();
    const formulario = evento.currentTarget;
    const leido = new FormData(formulario);
    const dato = (nombre: string) => String(leido.get(nombre) ?? "").trim();
    const centimos = dato("monto") ? aCentimos(dato("monto")) : null;
    const acepta = leido.get("acepta") === "on";
    const mostrar = (nuevos: typeof errores) => {
      setErrores(nuevos);
      requestAnimationFrame(() => formulario.querySelector<HTMLElement>("[aria-invalid=true]")?.focus());
    };
    const nuevos: typeof errores = {
      nombre: dato("nombre") ? undefined : "Escriba su nombre y apellidos.",
      documento_numero: !dato("documento_numero") ? "Escriba el número de su documento." : documento === "DNI" && !/^\d{8}$/.test(dato("documento_numero")) ? "El DNI tiene 8 dígitos." : undefined,
      domicilio: dato("domicilio") ? undefined : "Escriba su domicilio.",
      email: errorDeCorreo(dato("email")),
      apoderado_nombre: menor && !dato("apoderado_nombre") ? "Escriba el nombre de la madre, el padre o el apoderado." : undefined,
      descripcion: dato("descripcion") ? undefined : "Diga qué servicio o producto contrató.",
      monto_centimos: dato("monto") && !centimos ? "Escriba solo el importe, por ejemplo 220 o 220.50." : undefined,
      tipo: tipo ? undefined : "Elija si es un reclamo o una queja.",
      detalle: dato("detalle") ? undefined : "Cuente qué pasó.",
      pedido: dato("pedido") ? undefined : "Diga qué solución pide.",
      acepta: acepta ? undefined : "Marque la casilla para registrar la hoja: reemplaza a su firma.",
    };
    setFalla(undefined);
    if (Object.values(nuevos).some(Boolean)) return mostrar(nuevos);
    setErrores({});

    setEnviando(true);
    try {
      const textos = Object.fromEntries(TEXTOS.map((c) => [c, dato(c) || null]));
      const registrada = await pedirSinSesion<Registrada>("/reclamaciones", { metodo: "POST", datos: { ...textos, tipo, documento_tipo: documento, bien, menor, monto_centimos: centimos, acepta } });
      const filas: [string, string | undefined][] = [
        ["Tipo", TIPOS.find(([v]) => v === tipo)?.[1]],
        ["Nombre", dato("nombre")],
        ["Documento", `${DOCUMENTOS.find(([v]) => v === documento)?.[1]} ${dato("documento_numero")}`],
        ["Domicilio", dato("domicilio")],
        ["Teléfono", dato("telefono")],
        ["Correo", dato("email")],
        ["Madre, padre o apoderado", menor ? ["apoderado_nombre", "apoderado_domicilio", "apoderado_telefono", "apoderado_email"].map(dato).filter(Boolean).join(", ") : ""],
        [bien === "SERVICIO" ? "Servicio" : "Producto", dato("descripcion")],
        ["Monto reclamado", centimos ? dinero({ centimos, moneda: "PEN" }) : ""],
        ["Detalle", dato("detalle")],
        ["Pedido", dato("pedido")],
      ];
      if (registrada.numero) setHoja({ registrada, filas: filas.filter((f): f is Fila => Boolean(f[1])), correo: dato("email") });
    } catch (causa) {
      const error = comoErrorDeApi(causa);
      if (error.campo && error.campo !== "sitio_web") mostrar({ [error.campo]: error.message });
      else setFalla(error);
    } finally {
      setEnviando(false);
    }
  }

  if (hoja) return <Constancia {...hoja} negocio={negocio} alTerminar={() => { setHoja(undefined); setTipo(""); setMenor(false); }} />;

  const elegir = (nombre: string) => ({ "aria-invalid": Boolean(errores[nombre]), "aria-describedby": errores[nombre] ? `error-${nombre}` : undefined });
  const error = (nombre: string) => errores[nombre] && <p id={`error-${nombre}`} className="mt-1 text-sm text-critico sm:col-span-2">{errores[nombre]}</p>;
  return (
    <>
      <p className="mt-3 text-lg text-gris">Conforme al Código de Protección y Defensa del Consumidor, NubeCarga tiene este libro virtual a su disposición. Registre aquí su reclamo o queja y le responderemos en un máximo de 15 días hábiles.</p>
      {negocio && <p className="mt-3 text-sm text-gris">{negocio.razon_social}, RUC {negocio.ruc}{negocio.direccion && `. ${negocio.direccion}`}</p>}
      <Tarjeta className="relative mt-7 overflow-hidden p-5 sm:p-7">
        <form method="post" noValidate onSubmit={enviar} className="grid gap-7">
          {falla && <AvisoDeError error={falla} />}
          <div className="[&>fieldset]:border-0 [&>fieldset]:pt-0">
            <Parte numero={1} titulo="Sus datos">
              <Campo etiqueta="Nombre y apellidos" name="nombre" autoComplete="name" maxLength={120} className="sm:col-span-2" error={errores.nombre} />
              <Selector etiqueta="Tipo de documento" className="min-w-0" value={documento} onChange={(e) => setDocumento(e.target.value)}>{DOCUMENTOS.map(([v, n]) => <option key={v} value={v}>{n}</option>)}</Selector>
              <Campo etiqueta="Número de documento" name="documento_numero" inputMode={documento === "DNI" || documento === "RUC" ? "numeric" : "text"} maxLength={15} error={errores.documento_numero} />
              <Campo etiqueta="Domicilio" name="domicilio" autoComplete="street-address" maxLength={250} className="sm:col-span-2" error={errores.domicilio} />
              <Campo etiqueta="Correo" name="email" type="email" autoComplete="email" autoCapitalize="none" spellCheck={false} maxLength={254} error={errores.email} ayuda="Ahí le llegan la copia y la respuesta." />
              <Campo etiqueta="Teléfono (opcional)" name="telefono" type="tel" autoComplete="tel" maxLength={20} error={errores.telefono} />
              <Casilla checked={menor} onChange={(e) => setMenor(e.target.checked)} className="sm:col-span-2">Quien reclama es menor de edad</Casilla>
              {menor && <>
                <Campo etiqueta="Nombre de la madre, el padre o el apoderado" name="apoderado_nombre" maxLength={120} className="sm:col-span-2" error={errores.apoderado_nombre} />
                <Campo etiqueta="Domicilio del apoderado (opcional)" name="apoderado_domicilio" maxLength={250} className="sm:col-span-2" error={errores.apoderado_domicilio} />
                <Campo etiqueta="Correo del apoderado (opcional)" name="apoderado_email" type="email" maxLength={254} error={errores.apoderado_email} />
                <Campo etiqueta="Teléfono del apoderado (opcional)" name="apoderado_telefono" type="tel" maxLength={20} error={errores.apoderado_telefono} />
              </>}
            </Parte>
          </div>
          <Parte numero={2} titulo="Qué contrató">
            <Selector etiqueta="Producto o servicio" className="min-w-0" value={bien} onChange={(e) => setBien(e.target.value)}><option value="SERVICIO">Servicio</option><option value="PRODUCTO">Producto</option></Selector>
            <Campo etiqueta="Monto reclamado en soles (opcional)" name="monto" inputMode="decimal" maxLength={12} error={errores.monto_centimos} />
            <Campo etiqueta="Descripción" name="descripcion" maxLength={500} placeholder="Por ejemplo: plan Operación, desde marzo" className="sm:col-span-2" error={errores.descripcion} />
          </Parte>
          <Parte numero={3} titulo="Qué pasó y qué pide">
            <div role="radiogroup" aria-label="Tipo de hoja" className="grid gap-3 sm:col-span-2 sm:grid-cols-2">
              {TIPOS.map(([valor, nombre, que]) => (
                <label key={valor} className={`flex cursor-pointer items-start gap-3 rounded border p-4 has-checked:border-azul has-checked:bg-azul-tinte ${errores.tipo ? "border-critico" : "border-control"}`}>
                  <input type="radio" name="tipo" value={valor} checked={tipo === valor} onChange={() => setTipo(valor)} className="mt-0.5 size-5 shrink-0 accent-azul" {...elegir("tipo")} />
                  <span><span className="block font-semibold">{nombre}</span><span className="text-sm text-gris">{que}</span></span>
                </label>
              ))}
              {error("tipo")}
            </div>
            <AreaDeTexto etiqueta="Detalle" name="detalle" rows={5} maxLength={3000} className="sm:col-span-2" error={errores.detalle} />
            <AreaDeTexto etiqueta="Pedido" name="pedido" rows={3} maxLength={1500} className="sm:col-span-2" error={errores.pedido} ayuda="Qué solución espera." />
          </Parte>
          {/* Trampa para robots: una persona no la ve ni llega a ella con el teclado. */}
          <div aria-hidden className="absolute left-[-9999px]"><label>No llene este campo<input name="sitio_web" tabIndex={-1} autoComplete="off" /></label></div>
          <div className="border-t border-linea pt-6">
            <Casilla name="acepta" {...elegir("acepta")}>Declaro que los datos son verdaderos y acepto recibir la copia de esta hoja y su respuesta en el correo que escribí.</Casilla>
            {error("acepta")}
            <Boton type="submit" className="mt-5 max-sm:w-full" cargando={enviando && "Registrando…"}>Registrar hoja</Boton>
            <p className="mt-5 text-sm leading-relaxed text-gris">{NOTA}{privacidad && <> Usamos estos datos solo para atender su caso. <a href="/privacidad" target="_blank" className="text-azul underline underline-offset-4">Leer la política de privacidad</a></>}</p>
          </div>
        </form>
      </Tarjeta>
    </>
  );
}

function Constancia({ registrada, filas, correo, negocio, alTerminar }: { registrada: Registrada; filas: Fila[]; correo: string; negocio?: Negocio; alTerminar: () => void }) {
  const ref = useRef<HTMLDivElement>(null);
  useEffect(() => { ref.current?.focus(); ref.current?.scrollIntoView({ block: "center" }); }, []);
  return (
    <div className="mt-6 grid gap-6">
      <div ref={ref} tabIndex={-1} className="outline-none print:hidden">
        <Aviso tono="ok" titulo={`Registramos su hoja N.° ${registrada.numero}`}>Le enviamos una copia a {correo}. Le responderemos a ese correo a más tardar el {fechaCorta(registrada.vence)}. Si no la encuentra, revise la carpeta de correo no deseado o imprímala aquí.</Aviso>
      </div>
      <Tarjeta className="p-5 sm:p-7 print:border-0 print:p-0">
        <h2 className="text-xl font-extrabold text-azul">Hoja de reclamación N.° {registrada.numero}</h2>
        <p className="mt-1 text-sm text-gris">Código de identificación {registrada.codigo}. Registrada el {fechaCompleta(registrada.fecha)}</p>
        {negocio && <p className="mt-1 text-sm text-gris">Proveedor: {negocio.razon_social}, RUC {negocio.ruc}{negocio.direccion && `, ${negocio.direccion}`}.</p>}
        <dl className="mt-5 divide-y divide-linea border-t border-linea">
          {filas.map(([nombre, valor]) => <div key={nombre} className="grid gap-1 py-2.5 sm:grid-cols-[12rem_1fr] print:grid-cols-[12rem_1fr]"><dt className="text-gris">{nombre}</dt><dd className="wrap-anywhere whitespace-pre-line">{valor}</dd></div>)}
        </dl>
        <p className="mt-4 text-sm leading-relaxed text-gris">El proveedor debe responder en un plazo no mayor de 15 días hábiles. {NOTA}</p>
      </Tarjeta>
      <div className="flex flex-wrap gap-3 print:hidden">
        <Boton onClick={() => window.print()}>Imprimir o guardar en PDF</Boton>
        <Boton tono="linea" onClick={alTerminar}>Registrar otra hoja</Boton>
      </div>
    </div>
  );
}
