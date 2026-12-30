"use client";

import Link from "next/link";
import { Building2 } from "lucide-react";
import { useEffect, useState } from "react";
import { AreaDeTexto, Aviso, Boton, Confirmacion, Dialogo, EncabezadoDeFicha, Etiqueta, Tarjeta, TarjetaDeDatos } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { fechaCompleta } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { Historial } from "../Historial";
import { PlanDeLaEmpresa } from "../plan/PlanDeLaEmpresa";
import { ESTADOS, type Administrador, type FichaCompleta } from "./tipos";

export function FichaDeEmpresa({ id }: { id: string }) {
  const [empresa, setEmpresa] = useState<FichaCompleta>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);
  const [cambiando, setCambiando] = useState(false);

  useEffect(() => {
    let vigente = true;
    pedir<FichaCompleta>(`/superadmin/empresas/${encodeURIComponent(id)}`)
      .then((e) => { if (vigente) { setEmpresa(e); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [id, vuelta]);

  function terminar(mensaje: string) {
    setCambiando(false);
    avisar(mensaje);
    setVuelta((v) => v + 1);
  }

  const activa = empresa?.estado === "ACTIVO";
  return (
    <div className="grid gap-5">
      <Link href="/superadmin/empresas" className="w-fit text-sm font-medium text-azul hover:underline">← Volver a empresas</Link>
      {falla && (
        <div>
          <AvisoDeError error={falla} />
          {falla.codigo !== "NO_ENCONTRADO" && <Boton tono="linea" tamano="chico" onClick={() => setVuelta((v) => v + 1)}>Volver a intentar</Boton>}
        </div>
      )}
      {!empresa && !falla && <p role="status" className="text-gris">Cargando…</p>}
      {empresa && (
        <>
          <EncabezadoDeFicha
            icono={Building2}
            nombre={empresa.razon_social}
            detalle={`RUC ${empresa.ruc}`}
            estado={<Etiqueta tono={ESTADOS[empresa.estado].tono}>{ESTADOS[empresa.estado].nombre}</Etiqueta>}
            acciones={<Boton tono={activa ? "linea" : "principal"} tamano="chico" onClick={() => setCambiando(true)}>{activa ? "Suspender" : "Reactivar"}</Boton>}
          />
          {!activa && <Aviso tono="critico" titulo="Empresa suspendida">Nadie de la empresa puede ingresar. Sus datos se conservan.</Aviso>}
          <TarjetaDeDatos grupos={[{ titulo: "Datos de la empresa", filas: [
            ["Fecha de alta", fechaCompleta(empresa.alta)],
            ["Usuarios", empresa.usuarios],
            ["Unidades", empresa.unidades],
            ["Origen", empresa.solicitud_id ? <Link key="s" href={`/superadmin/solicitudes/${empresa.solicitud_id}`} className="text-azul hover:underline">Solicitud de demostración</Link> : "Creada directamente"],
          ] }]} />
          <PlanDeLaEmpresa empresa={empresa} alTerminar={terminar} />
          <Tarjeta className="p-4">
            <h3 className="font-bold text-azul">{empresa.administradores.length === 1 ? "Administrador" : "Administradores"}</h3>
            {empresa.administradores.length === 0 && <p className="mt-3 text-gris">La empresa no tiene administradores.</p>}
            <ul className="mt-1 divide-y divide-linea">
              {empresa.administradores.map((a) => <FilaDeAdministrador key={a.id} empresa={empresa} persona={a} alTerminar={terminar} />)}
            </ul>
          </Tarjeta>
          <Historial hechos={empresa.historial} vacio="El equipo todavía no hizo cambios en esta empresa." />
          {cambiando && <CambioDeEstado empresa={empresa} alCerrar={() => setCambiando(false)} alTerminar={terminar} />}
        </>
      )}
    </div>
  );
}

const SITUACION = {
  INVITADO: { nombre: "Invitación pendiente", tono: "alerta" },
  ACTIVO: { nombre: "Activo", tono: "ok" },
  SUSPENDIDO: { nombre: "Suspendido", tono: "critico" },
} as const;

function FilaDeAdministrador({ empresa, persona, alTerminar }: { empresa: FichaCompleta; persona: Administrador; alTerminar: (mensaje: string) => void }) {
  const [enviando, setEnviando] = useState(false);
  const [falla, setFalla] = useState<ErrorDeApi>();
  const suspendida = empresa.estado === "SUSPENDIDO";

  async function reenviar() {
    setEnviando(true);
    setFalla(undefined);
    try {
      await pedir(`/superadmin/empresas/${empresa.id}/invitaciones/${persona.id}`, { metodo: "POST" });
      alTerminar(`Se envió otra invitación a ${persona.correo}. La anterior ya no sirve.`);
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
    }
    setEnviando(false);
  }

  return (
    <li className="py-3 last:pb-0">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="min-w-0">
          <p className="flex flex-wrap items-center gap-x-3 gap-y-1 font-medium">{persona.nombre} <Etiqueta tono={SITUACION[persona.estado].tono}>{SITUACION[persona.estado].nombre}</Etiqueta></p>
          <p className="wrap-anywhere">{persona.correo}</p>
          <p className="text-sm text-gris">{persona.ultimo_acceso ? `Último ingreso: ${fechaCompleta(persona.ultimo_acceso)}` : "Todavía no ingresó"}</p>
        </div>
        {persona.estado === "INVITADO" && <Boton tono="linea" tamano="chico" onClick={reenviar} disabled={suspendida} cargando={enviando && "Enviando…"}>Reenviar invitación</Boton>}
      </div>
      {persona.estado === "INVITADO" && suspendida && <p className="mt-1 text-sm text-gris">Reactive la empresa para reenviar la invitación.</p>}
      {falla && <Aviso tono="critico" className="mt-3" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
    </li>
  );
}

function CambioDeEstado({ empresa, alCerrar, alTerminar }: { empresa: FichaCompleta; alCerrar: () => void; alTerminar: (mensaje: string) => void }) {
  const [motivo, setMotivo] = useState("");
  const [error, setError] = useState<string>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [procesando, setProcesando] = useState(false);
  const activa = empresa.estado === "ACTIVO";
  const accion = activa ? "Suspender" : "Reactivar";

  async function confirmar() {
    if (motivo.trim().length < 5) return setError("Explique el motivo: queda en el historial.");
    setProcesando(true);
    setError(undefined);
    setFalla(undefined);
    try {
      await pedir(`/superadmin/empresas/${empresa.id}/suspension`, { metodo: activa ? "POST" : "DELETE", datos: { motivo } });
      alTerminar(activa ? `${empresa.razon_social} quedó suspendida.` : `${empresa.razon_social} puede ingresar otra vez.`);
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      if (nueva.campo === "motivo") setError(nueva.message);
      else setFalla(nueva);
      setProcesando(false);
    }
  }

  return (
    <Dialogo titulo={`${accion} empresa`} alCerrar={alCerrar} bloqueado={procesando}>
      {falla && <AvisoDeError error={falla} />}
      <Confirmacion peligro={activa} accion={accion} enCurso={activa ? "Suspendiendo…" : "Reactivando…"} procesando={procesando} alCancelar={alCerrar} alConfirmar={confirmar}>
        <p className="font-semibold">¿{accion} a {empresa.razon_social}?</p>
        <p>{activa
          ? `${empresa.usuarios === 1 ? "Su único usuario saldrá" : `Sus ${empresa.usuarios} usuarios saldrán`} del sistema al momento y nadie podrá ingresar. Los datos se conservan y puede reactivarla cuando quiera.`
          : "Sus usuarios podrán ingresar otra vez, con los mismos datos y permisos."}</p>
        <AreaDeTexto etiqueta="Motivo" maxLength={300} value={motivo} onChange={(e) => setMotivo(e.target.value)} error={error} />
      </Confirmacion>
    </Dialogo>
  );
}
