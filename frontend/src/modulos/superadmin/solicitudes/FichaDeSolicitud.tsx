"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { Check, UserRound } from "lucide-react";
import { useEffect, useState, type FormEvent } from "react";
import { AreaDeTexto, Aviso, Boton, Confirmacion, Dialogo, EncabezadoDeFicha, EnlaceBoton, Etiqueta, Tarjeta, TarjetaDeDatos } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { fechaCompleta } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { IconoDeWhatsApp } from "@/modulos/sitio/IconoDeWhatsApp";
import { PanelDeEmpresa } from "../empresas/PanelDeEmpresa";
import { Historial } from "../Historial";
import { ETAPAS, TONO_DE_ETAPA, whatsappDe, type SolicitudCompleta } from "./tipos";

export function FichaDeSolicitud({ id }: { id: string }) {
  const router = useRouter();
  const [solicitud, setSolicitud] = useState<SolicitudCompleta>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);
  const [ventana, setVentana] = useState<"archivar" | "empresa">();
  const [procesando, setProcesando] = useState(false);
  const direccion = `/superadmin/solicitudes/${encodeURIComponent(id)}`;

  useEffect(() => {
    let vigente = true;
    pedir<SolicitudCompleta>(direccion)
      .then((s) => { if (vigente) { setSolicitud(s); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [direccion, vuelta]);

  async function hacer(ruta: string, metodo: "PUT" | "POST" | "DELETE", mensaje: string, datos?: unknown) {
    setProcesando(true);
    setFalla(undefined);
    try {
      await pedir(`${direccion}/${ruta}`, { metodo, datos });
      avisar(mensaje);
      setVuelta((v) => v + 1);
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
    }
    setVentana(undefined);
    setProcesando(false);
  }

  const s = solicitud;
  const vacio = <span className="font-normal text-gris">Sin registrar</span>;
  const chat = s && whatsappDe(s);
  return (
    <div className="grid gap-5">
      <Link href="/superadmin/solicitudes" className="w-fit text-sm font-medium text-azul hover:underline">← Volver a solicitudes</Link>
      {falla && (
        <div>
          <AvisoDeError error={falla} />
          {falla.codigo !== "NO_ENCONTRADO" && !s && <Boton tono="linea" tamano="chico" onClick={() => setVuelta((v) => v + 1)}>Volver a intentar</Boton>}
        </div>
      )}
      {!s && !falla && <p role="status" className="text-gris">Cargando…</p>}
      {s && (
        <>
          <EncabezadoDeFicha
            icono={UserRound}
            nombre={s.empresa}
            detalle={s.nombre}
            estado={s.archivada ? <Etiqueta>Archivada</Etiqueta> : <Etiqueta tono={TONO_DE_ETAPA[s.etapa.codigo]}>{s.etapa.nombre}</Etiqueta>}
            acciones={<>
              {s.archivada
                ? <Boton tono="linea" tamano="chico" onClick={() => hacer("archivo", "DELETE", "La solicitud volvió al tablero.")} cargando={procesando && "Restaurando…"}>Restaurar</Boton>
                : <Boton tono="linea" tamano="chico" onClick={() => setVentana("archivar")} disabled={procesando}>Archivar</Boton>}
              {chat && <a href={chat} target="_blank" rel="noopener noreferrer" className="inline-flex min-h-10 items-center gap-2 rounded bg-whatsapp px-3.5 font-titulo text-sm font-bold text-superficie"><IconoDeWhatsApp className="size-4.5" />WhatsApp</a>}
            </>}
          />

          {!s.archivada && (
            <Tarjeta className="p-4">
              <h3 className="font-bold text-azul">Etapa</h3>
              <div role="group" aria-label="Cambiar la etapa" className="mt-3 flex flex-wrap gap-2">
                {ETAPAS.map(([codigo, nombre]) => {
                  const actual = s.etapa.codigo === codigo;
                  return (
                    <Boton key={codigo} tamano="chico" tono={actual ? "principal" : "linea"} aria-pressed={actual} disabled={procesando || Boolean(s.empresa_id)} onClick={() => { if (!actual) hacer("etapa", "PUT", `La solicitud pasó a «${nombre}».`, { etapa: codigo }); }}>
                      {actual && <Check aria-hidden size={16} className="mr-1.5" />}{nombre}
                    </Boton>
                  );
                })}
              </div>
              <div className="mt-4 flex flex-wrap items-center gap-3 border-t border-linea pt-4">
                {s.empresa_id
                  ? <><p className="flex-1">Su empresa ya está creada, por eso la etapa no cambia.</p><EnlaceBoton tamano="chico" href={`/superadmin/empresas/${s.empresa_id}`}>Ver la empresa</EnlaceBoton></>
                  : <><p className="flex-1 text-gris">{s.etapa.codigo === "CERRADO" ? "Ya puede crear su empresa con estos mismos datos." : "Para crear su empresa, pase la solicitud a «Cerrado»."}</p><Boton tamano="chico" disabled={procesando || s.etapa.codigo !== "CERRADO"} onClick={() => setVentana("empresa")}>Crear empresa</Boton></>}
              </div>
            </Tarjeta>
          )}

          <TarjetaDeDatos grupos={[
            { titulo: "Contacto", filas: [
              ["Persona", s.nombre],
              ["Correo", <a key="c" className="text-azul hover:underline" href={`mailto:${s.correo}`}>{s.correo}</a>],
              ["WhatsApp", s.telefono ?? vacio],
              ["RUC", s.ruc ?? vacio],
            ] },
            { titulo: "Lo que busca", filas: [
              ["Unidades en flota", s.flota],
              ["Plan de interés", s.plan],
              ["Recibida", fechaCompleta(s.fecha)],
              ["Llegó por", s.origen === "WEB" ? "La página" : "Registro del equipo"],
            ] },
          ]} />
          {s.mensaje && <Tarjeta className="p-4"><h3 className="font-bold text-azul">Qué necesita resolver</h3><p className="mt-2 max-w-prose leading-relaxed wrap-anywhere whitespace-pre-line">{s.mensaje}</p></Tarjeta>}

          <Notas solicitud={s} direccion={direccion} alTerminar={() => { avisar("Se guardó la nota."); setVuelta((v) => v + 1); }} />
          <Historial hechos={s.historial} vacio="Todavía no hay cambios en esta solicitud." />
          <p className="max-w-prose text-sm leading-relaxed text-gris">Consentimiento del {fechaCompleta(s.consentimiento.fecha)}: «{s.consentimiento.texto}»</p>

          {ventana === "archivar" && (
            <Dialogo titulo="Archivar solicitud" alCerrar={() => setVentana(undefined)} bloqueado={procesando}>
              <Confirmacion accion="Archivar" enCurso="Archivando…" procesando={procesando} alCancelar={() => setVentana(undefined)} alConfirmar={() => hacer("archivo", "POST", "La solicitud quedó archivada.")}>
                <p className="font-semibold">¿Archivar la solicitud de {s.empresa}?</p>
                <p>Saldrá del tablero y del valor estimado. No se borra: la encuentra en la lista con el filtro «Archivadas» y puede restaurarla.</p>
              </Confirmacion>
            </Dialogo>
          )}
          {ventana === "empresa" && (
            <PanelDeEmpresa
              desde={{ solicitud: s.id, datos: { ruc: s.ruc ?? "", razon_social: s.empresa, administrador: s.nombre, correo: s.correo } }}
              alCerrar={() => setVentana(undefined)}
              alTerminar={(empresa, mensaje) => { avisar(mensaje); router.push(`/superadmin/empresas/${empresa}`); }}
            />
          )}
        </>
      )}
    </div>
  );
}

function Notas({ solicitud, direccion, alTerminar }: { solicitud: SolicitudCompleta; direccion: string; alTerminar: () => void }) {
  const [texto, setTexto] = useState("");
  const [guardando, setGuardando] = useState(false);
  const [falla, setFalla] = useState<ErrorDeApi>();

  async function guardar(evento: FormEvent) {
    evento.preventDefault();
    setGuardando(true);
    setFalla(undefined);
    try {
      await pedir(`${direccion}/notas`, { metodo: "POST", datos: { texto } });
      setTexto("");
      alTerminar();
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
    }
    setGuardando(false);
  }

  return (
    <Tarjeta className="p-4">
      <h3 className="font-bold text-azul">Notas de seguimiento</h3>
      {falla && <Aviso tono="critico" className="mt-3" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
      <form onSubmit={guardar} className="mt-3 grid gap-3">
        <AreaDeTexto etiqueta="Nota nueva" maxLength={1000} value={texto} onChange={(e) => setTexto(e.target.value)} ayuda="Queda con su nombre y no se puede cambiar después." />
        <Boton type="submit" tamano="chico" className="justify-self-start" disabled={!texto.trim()} cargando={guardando && "Guardando…"}>Guardar nota</Boton>
      </form>
      <ol className="mt-3 divide-y divide-linea">
        {solicitud.notas.map((n) => (
          <li key={n.id} className="py-3 last:pb-0">
            <p className="max-w-prose leading-relaxed wrap-anywhere whitespace-pre-line">{n.texto}</p>
            <p className="mt-0.5 text-sm text-gris">{n.persona}, <time dateTime={n.fecha}>{fechaCompleta(n.fecha)}</time></p>
          </li>
        ))}
      </ol>
    </Tarjeta>
  );
}
