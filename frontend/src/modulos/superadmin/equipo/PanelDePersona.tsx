"use client";

import { useState } from "react";
import { Aviso, Boton, Confirmacion, Dialogo, Etiqueta } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { fechaCompleta } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { ESTADOS, ROLES, type Persona, type Rol } from "./tipos";

type Paso = {
  accion: string; enCurso: string; peligro?: boolean; pregunta: string; consecuencia: string; hecho: string;
  ruta: string; metodo: "POST" | "PUT" | "DELETE"; datos?: { rol: Rol };
};

function pasosDe(p: Persona): Paso[] {
  const enviar = { ruta: "/invitacion", metodo: "POST", enCurso: "Enviando…" } as const;
  if (p.estado === "RETIRADO") {
    return [{ ...enviar, accion: "Volver a invitar", pregunta: `¿Volver a invitar a ${p.nombre}?`, consecuencia: `Le llegará un correo para activar su acceso como ${p.rol.nombre.toLowerCase()}. Vence en 24 horas.`, hecho: `Se envió la invitación a ${p.correo}.` }];
  }
  const [nuevo, nombre] = ROLES.find(([codigo]) => codigo !== p.rol.codigo)!;
  const cambio: Paso = {
    accion: `Hacer ${nombre.toLowerCase()}`, enCurso: "Cambiando…", ruta: "/rol", metodo: "PUT", datos: { rol: nuevo }, pregunta: `¿Hacer ${nombre.toLowerCase()} a ${p.nombre}?`,
    consecuencia: nuevo === "ADMINISTRADOR" ? "Podrá invitar y retirar a cualquier persona del equipo, también a usted." : "Ya no podrá ver ni cambiar a las personas del equipo. Lo demás sigue igual.",
    hecho: `${p.nombre} ahora es ${nombre.toLowerCase()}.`,
  };
  const retiro: Paso = {
    accion: "Retirar del equipo", enCurso: "Retirando…", peligro: true, ruta: "", metodo: "DELETE", pregunta: `¿Retirar a ${p.nombre} del equipo?`,
    consecuencia: `${p.estado === "ACTIVO" ? "Saldrá al momento y no podrá volver a ingresar" : "Su invitación dejará de servir"}. Lo que hizo se conserva en la auditoría.`, hecho: `${p.nombre} ya no tiene acceso.`,
  };
  if (p.estado === "INVITADO") {
    return [{ ...enviar, accion: "Reenviar invitación", pregunta: `¿Reenviar la invitación a ${p.nombre}?`, consecuencia: `Llegará otra a ${p.correo} y la anterior dejará de servir.`, hecho: `Se envió otra invitación a ${p.correo}.` }, cambio, retiro];
  }
  return [
    { ...enviar, accion: "Restablecer acceso", peligro: true, pregunta: `¿Restablecer el acceso de ${p.nombre}?`, consecuencia: `Úselo si perdió el celular o la contraseña. Los actuales dejan de servir ahora mismo y le llegará un correo a ${p.correo} para crear otros.`, hecho: `Se envió el correo a ${p.correo}.` },
    cambio, retiro,
  ];
}

/** Lo que se puede hacer con una persona. La confirmación reemplaza el contenido: no abre otra ventana encima. */
export function PanelDePersona({ persona: p, alCerrar, alTerminar }: { persona: Persona; alCerrar: () => void; alTerminar: (mensaje: string) => void }) {
  const [paso, setPaso] = useState<Paso>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [procesando, setProcesando] = useState(false);
  const pasos = p.soy_yo ? [] : pasosDe(p);
  const cierre: Paso = {
    accion: "Cerrar sesiones", enCurso: "Cerrando…", ruta: "/sesiones", metodo: "DELETE", pregunta: p.soy_yo ? "¿Cerrar sus otras sesiones?" : `¿Cerrar las sesiones de ${p.nombre}?`,
    consecuencia: p.soy_yo ? "Se cerrarán en los demás equipos. Aquí seguirá dentro." : "Tendrá que ingresar otra vez con su contraseña y su código.", hecho: p.soy_yo ? "Se cerraron sus otras sesiones." : `Se cerraron las sesiones de ${p.nombre}.`,
  };
  if (p.sesiones > (p.soy_yo ? 1 : 0)) pasos.unshift(cierre);

  async function confirmar(elegido: Paso) {
    setProcesando(true);
    setFalla(undefined);
    try {
      await pedir(`/superadmin/equipo/${p.id}${elegido.ruta}`, { metodo: elegido.metodo, datos: elegido.datos });
      alTerminar(elegido.hecho);
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
      setProcesando(false);
    }
  }

  return (
    <Dialogo titulo={paso?.accion ?? p.nombre} alCerrar={alCerrar} bloqueado={procesando}>
      {falla && <AvisoDeError error={falla} />}
      {paso ? (
        <Confirmacion peligro={paso.peligro} accion={paso.accion} enCurso={paso.enCurso} procesando={procesando} alCancelar={() => { setPaso(undefined); setFalla(undefined); }} alConfirmar={() => confirmar(paso)}>
          <p className="font-semibold">{paso.pregunta}</p>
          <p>{paso.consecuencia}</p>
        </Confirmacion>
      ) : (
        <>
          <p className="wrap-anywhere">{p.correo}</p>
          <p className="mt-2 flex flex-wrap gap-2"><Etiqueta tono={ESTADOS[p.estado].tono}>{ESTADOS[p.estado].nombre}</Etiqueta><Etiqueta tono="info">{p.rol.nombre}</Etiqueta></p>
          <p className="mt-3 text-sm text-gris">{p.ultimo_acceso ? `Último ingreso: ${fechaCompleta(p.ultimo_acceso)}` : "Todavía no ingresó"}<span className="block">{p.sesiones === 1 ? "1 sesión abierta" : `${p.sesiones} sesiones abiertas`}</span></p>
          {p.enlace_vencido && <Aviso tono="alerta" className="mt-4" titulo="Su invitación venció">Reenvíela para que pueda activar su acceso.</Aviso>}
          {p.soy_yo && <p className="mt-4 text-sm text-gris">Es su cuenta. Para cambiar su rol, restablecerla o retirarla, pídalo a otro administrador.</p>}
          {pasos.length > 0 && <div className="mt-5 grid gap-2">{pasos.map((x) => <Boton key={x.accion} tono="linea" onClick={() => setPaso(x)}>{x.accion}</Boton>)}</div>}
        </>
      )}
    </Dialogo>
  );
}
