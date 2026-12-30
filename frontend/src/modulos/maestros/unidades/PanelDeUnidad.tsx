"use client";

import { useState, type FormEvent } from "react";
import { Aviso, Boton, Campo, Dialogo, Selector } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { TIPOS, type TipoDeUnidad, type Unidad } from "./tipos";
import { useCatalogos } from "./useCatalogos";

type Datos = {
  tipo: TipoDeUnidad;
  placa: string;
  configuracion: string;
  carroceria: string;
  carga_util_kg: string;
  marca: string;
  modelo: string;
  anio: string;
  propio: string;
};
type Errores = Partial<Record<keyof Datos, string>>;

const AYUDA: Record<TipoDeUnidad, string> = {
  TRACTO: "Solo la parte del tracto. En cada viaje se une con la de su carreta: T3 y S3 forman T3S3.",
  CARRETA: "Solo la parte de la carreta. En cada viaje se une con la de su tracto: T3 y S3 forman T3S3.",
  CAMION: "La del camión completo.",
};

/** Registra una unidad o cambia los datos de una. */
export function PanelDeUnidad({ unidad, alCerrar, alTerminar }: { unidad?: Unidad; alCerrar: () => void; alTerminar: (mensaje: string) => void }) {
  const { catalogos, error: sinCatalogos, reintentar } = useCatalogos();
  const [datos, setDatos] = useState<Datos>(() => ({
    tipo: unidad?.tipo ?? "TRACTO",
    placa: unidad?.placa ?? "",
    configuracion: unidad?.configuracion ?? "",
    carroceria: unidad?.carroceria?.codigo ?? "",
    carga_util_kg: unidad?.carga_util_kg?.toString() ?? "",
    marca: unidad?.marca ?? "",
    modelo: unidad?.modelo ?? "",
    anio: unidad?.anio?.toString() ?? "",
    propio: unidad && !unidad.propio ? "no" : "si",
  }));
  const [errores, setErrores] = useState<Errores>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [guardando, setGuardando] = useState(false);
  const esCarreta = datos.tipo === "CARRETA";
  const esTracto = datos.tipo === "TRACTO";
  // Una carreta no se convierte en vehículo ni al revés.
  const tipos = (Object.keys(TIPOS) as TipoDeUnidad[]).filter((t) => !unidad || (t === "CARRETA") === (unidad.tipo === "CARRETA"));

  const cambiar = (cambio: Partial<Datos>) => setDatos((antes) => ({ ...antes, ...cambio }));
  const campo = (clave: keyof Datos) => ({
    value: datos[clave],
    error: errores[clave],
    onChange: (e: { target: { value: string } }) => cambiar({ [clave]: e.target.value }),
  });

  async function guardar(evento: FormEvent) {
    evento.preventDefault();
    const placa = datos.placa.replace(/[\s\-–—]/g, "").toUpperCase();
    const carga = datos.carga_util_kg.replace(/[\s,]/g, "");
    const anio = datos.anio.trim();
    const nuevos: Errores = {
      placa: placa.length === 6 ? undefined : placa ? `La placa tiene 6 letras y números, y escribió ${placa.length}.` : "Escriba la placa.",
      configuracion: datos.configuracion ? undefined : "Elija la configuración.",
      carroceria: !esCarreta || datos.carroceria ? undefined : "Elija la carrocería.",
      carga_util_kg: carga === "" ? (esTracto ? undefined : "Escriba la carga útil en kilos.") : /^\d{1,6}$/.test(carga) && Number(carga) > 0 ? undefined : "Escriba los kilos sin decimales, por ejemplo 30000.",
      anio: anio === "" || /^\d{4}$/.test(anio) ? undefined : "Escriba el año con 4 cifras.",
    };
    setErrores(nuevos);
    setFalla(undefined);
    if (Object.values(nuevos).some(Boolean)) return;

    setGuardando(true);
    try {
      await pedir(unidad ? `/unidades/${unidad.id}` : "/unidades", {
        metodo: unidad ? "PUT" : "POST",
        datos: { ...datos, placa, carroceria: esCarreta ? datos.carroceria : null, carga_util_kg: carga ? Number(carga) : null, anio: anio ? Number(anio) : null, propio: datos.propio === "si" },
      });
      const visible = `${placa.slice(0, 3)}-${placa.slice(3)}`;
      alTerminar(unidad ? `Se guardaron los cambios de ${visible}.` : `Se registró la unidad ${visible}.`);
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      if (nueva.campo && nueva.campo in datos) setErrores({ [nueva.campo]: nueva.message });
      else setFalla(nueva);
      setGuardando(false);
    }
  }

  return (
    <Dialogo titulo={unidad ? "Editar unidad" : "Registrar unidad"} lateral alCerrar={alCerrar} bloqueado={guardando}>
      {falla && <AvisoDeError error={falla} />}
      {sinCatalogos && (
        <div className="mb-5">
          <Aviso tono="critico" className="mb-3" titulo="No se pudieron cargar las configuraciones">{sinCatalogos.message}</Aviso>
          <Boton tono="linea" tamano="chico" onClick={reintentar}>Volver a intentar</Boton>
        </div>
      )}
      <form noValidate onSubmit={guardar} className="grid gap-5">
        <div className="grid items-start gap-5 sm:grid-cols-2">
          <Selector etiqueta="Tipo de unidad" {...campo("tipo")} disabled={tipos.length === 1} onChange={(e) => cambiar({ tipo: e.target.value as TipoDeUnidad, configuracion: "", carroceria: "" })}>
            {tipos.map((t) => <option key={t} value={t}>{TIPOS[t]}</option>)}
          </Selector>
          <Campo autoFocus etiqueta="Placa" autoComplete="off" autoCapitalize="characters" spellCheck={false} maxLength={10} placeholder="V2J-841" {...campo("placa")} />
        </div>
        <Selector etiqueta="Configuración" {...campo("configuracion")} disabled={!catalogos} ayuda={AYUDA[datos.tipo]}>
          <option value="">{catalogos || sinCatalogos ? "Sin elegir" : "Cargando…"}</option>
          {catalogos?.configuraciones.filter((c) => c.tipo === datos.tipo).map((c) => <option key={c.codigo} value={c.codigo}>{c.codigo}</option>)}
        </Selector>
        {esCarreta && (
          <Selector etiqueta="Carrocería" {...campo("carroceria")} disabled={!catalogos}>
            <option value="">Sin elegir</option>
            {catalogos?.carrocerias.map((c) => <option key={c.codigo} value={c.codigo}>{c.nombre}</option>)}
          </Selector>
        )}
        <Campo
          etiqueta={`Carga útil real, en kilos${esTracto ? " (opcional)" : ""}`}
          inputMode="numeric" autoComplete="off" maxLength={9} {...campo("carga_util_kg")}
          ayuda={esTracto ? "El tracto jala la carga: la capacidad la pone la carreta." : "Lo que esta unidad puede cargar. La carga útil de la norma, para la detracción, va aparte."}
        />

        <div className="grid items-start gap-5 border-t border-linea pt-5 sm:grid-cols-2">
          <Campo etiqueta="Marca (opcional)" autoComplete="off" maxLength={60} {...campo("marca")} />
          <Campo etiqueta="Modelo (opcional)" autoComplete="off" maxLength={60} {...campo("modelo")} />
          <Campo etiqueta="Año (opcional)" inputMode="numeric" autoComplete="off" maxLength={4} {...campo("anio")} />
          <Selector etiqueta="Propiedad" {...campo("propio")}>
            <option value="si">Propia</option>
            <option value="no">De terceros</option>
          </Selector>
        </div>
        <div className="flex flex-wrap justify-end gap-3">
          <Boton tono="linea" disabled={guardando} onClick={alCerrar}>Cancelar</Boton>
          <Boton type="submit" cargando={guardando && "Guardando…"}>{unidad ? "Guardar cambios" : "Registrar unidad"}</Boton>
        </div>
      </form>
    </Dialogo>
  );
}
