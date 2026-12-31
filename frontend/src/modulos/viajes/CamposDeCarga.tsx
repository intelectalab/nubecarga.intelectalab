"use client";

import { useState, type ReactNode } from "react";
import { Aviso, Boton, Campo, Selector, SelectorDeDistrito } from "@/components/ui";
import { numero } from "../tarifario/Resultado";
import { esDePeso, type DatosDeCarga, type ErroresDeCarga } from "./carga";
import type { Opciones } from "./tipos";

type Props = {
  datos: DatosDeCarga;
  errores: ErroresDeCarga;
  opciones: Opciones;
  ocupado: boolean;
  /** De dónde salen el cliente, la ruta y el tipo de carga: ahí no se cambian. */
  fijadoPor?: string;
  /** Al programar hacen falta el peso y las direcciones. */
  exigente?: boolean;
  /** En vez del cliente, si la carga es de la empresa. */
  enVezDelCliente?: ReactNode;
  cambiar: (cambio: Partial<DatosDeCarga>) => void;
  children?: ReactNode;
};

export function CamposDeCarga({ datos, errores, opciones, ocupado, fijadoPor, exigente = false, enVezDelCliente, cambiar, children }: Props) {
  const campo = (clave: keyof DatosDeCarga) => ({ value: datos[clave], error: errores[clave], disabled: ocupado, onChange: (e: { target: { value: string } }) => cambiar({ [clave]: e.target.value }) });
  const fijo = (clave: keyof DatosDeCarga) => ({ ...campo(clave), disabled: ocupado || Boolean(fijadoPor) });
  const ruta = opciones.rutas.find((r) => r.id === datos.ruta_id);
  const opcional = exigente ? "" : " (opcional)";

  /** Los distritos salen de la ruta. Las direcciones de otra ruta ya no sirven. */
  function elegirRuta(id: string) {
    const r = opciones.rutas.find((x) => x.id === id);
    cambiar({ ruta_id: id, origen_ubigeo: r?.origen_ubigeo ?? "", destino_ubigeo: r?.destino_ubigeo ?? "", origen_direccion: "", destino_direccion: "" });
  }

  return (
    <>
      {fijadoPor && <Aviso>El cliente, la ruta y el tipo de carga vienen de {fijadoPor} y no se cambian aquí.</Aviso>}
      {enVezDelCliente ?? <Selector etiqueta="Cliente" {...fijo("cliente_id")} ayuda={opciones.clientes.length ? undefined : "Todavía no hay clientes activos. Regístrelos en «Clientes»."}>
        <option value="" disabled>Elija el cliente</option>
        {opciones.clientes.map((c) => <option key={c.id} value={c.id}>{c.razon_social}</option>)}
      </Selector>}
      <Selector etiqueta="Ruta" {...fijo("ruta_id")} onChange={(e) => elegirRuta(e.target.value)} ayuda={opciones.rutas.length ? undefined : "Todavía no hay rutas activas. Regístrelas en el Tarifario, pestaña «Rutas»."}>
        <option value="" disabled>Elija la ruta</option>
        {opciones.rutas.map((r) => <option key={r.id} value={r.id}>{r.km_reales ? `${r.nombre} (${numero(r.km_reales)} km)` : r.nombre}</option>)}
      </Selector>
      {ruta && (
        <div className="grid grid-cols-1 items-start gap-5 sm:grid-cols-2">
          <Lugar key={`o${ruta.id}`} titulo="Se recoge en" etiqueta={`Dirección de recojo${opcional}`} codigo={datos.origen_ubigeo} deLaRuta={ruta.origen_ubigeo} nombre={ruta.origen} direccion={campo("origen_direccion")} error={errores.origen_ubigeo} ocupado={ocupado} alElegir={(origen_ubigeo) => cambiar({ origen_ubigeo })} />
          <Lugar key={`d${ruta.id}`} titulo="Se entrega en" etiqueta={`Dirección de entrega${opcional}`} codigo={datos.destino_ubigeo} deLaRuta={ruta.destino_ubigeo} nombre={ruta.destino} direccion={campo("destino_direccion")} error={errores.destino_ubigeo} ocupado={ocupado} alElegir={(destino_ubigeo) => cambiar({ destino_ubigeo })} />
        </div>
      )}
      <div className="grid grid-cols-1 items-start gap-5 border-t border-linea pt-5 sm:grid-cols-2">
        <Selector etiqueta="Tipo de carga" {...fijo("tipo_carga")}>
          {opciones.cargas.map((c) => <option key={c.codigo} value={c.codigo}>{c.nombre}</option>)}
        </Selector>
        <Campo etiqueta="Qué se lleva (opcional)" maxLength={300} autoComplete="off" placeholder="Cemento en bolsas" {...campo("descripcion_carga")} />
        <Selector etiqueta="Se declara en" {...campo("medida")}>
          {opciones.medidas.map((m) => <option key={m.codigo} value={m.codigo}>{m.nombre}</option>)}
        </Selector>
        <Campo etiqueta={`Cantidad${exigente && esDePeso(opciones, datos.medida) ? "" : " (opcional)"}`} inputMode="decimal" maxLength={11} autoComplete="off" placeholder={datos.medida === "TM" ? "28.5" : undefined} {...campo("cantidad")} />
        {!esDePeso(opciones, datos.medida) && <Campo etiqueta={`Peso total en toneladas${opcional}`} inputMode="decimal" maxLength={8} autoComplete="off" placeholder="18.5" {...campo("peso")} ayuda="Hace falta para saber si la carga entra en la unidad." />}
        {children}
        {opciones.sucursales.length > (opciones.sucursal_obligatoria ? 1 : 0) && (
          <Selector etiqueta="Sucursal" {...campo("sucursal_id")} ayuda="Quien está limitado a sucursales solo ve lo de las suyas.">
            {opciones.sucursal_obligatoria ? <option value="" disabled>Elija la sucursal</option> : <option value="">Toda la empresa</option>}
            {opciones.sucursales.map((s) => <option key={s.id} value={s.id}>{s.nombre}</option>)}
          </Selector>
        )}
      </div>
    </>
  );
}

function Lugar({ titulo, etiqueta, codigo, deLaRuta, nombre, direccion, error, ocupado, alElegir }: {
  titulo: string; etiqueta: string; codigo: string; deLaRuta: string; nombre: string; direccion: object; error?: string; ocupado: boolean; alElegir: (codigo: string) => void;
}) {
  // Casi siempre es el distrito de la ruta: los tres desplegables solo se abren si es otro.
  const [abierto, setAbierto] = useState(codigo !== deLaRuta);
  return (
    <fieldset className="min-w-0">
      <legend className="float-left w-full font-titulo font-bold text-azul">{titulo}</legend>
      <div className="clear-both grid gap-4 pt-2">
        {abierto ? <SelectorDeDistrito valor={codigo} alCambiar={alElegir} error={error} /> : <p className="min-h-6">{nombre}</p>}
        <Boton tono="linea" tamano="chico" className="w-fit" disabled={ocupado} onClick={() => { if (abierto) alElegir(deLaRuta); setAbierto(!abierto); }}>{abierto ? "Usar el distrito de la ruta" : "Es otro distrito"}</Boton>
        <Campo etiqueta={etiqueta} maxLength={250} autoComplete="off" placeholder="Calle, número y referencia" {...direccion} />
      </div>
    </fieldset>
  );
}
