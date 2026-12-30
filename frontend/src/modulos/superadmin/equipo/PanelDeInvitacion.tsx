"use client";

import { useState, type FormEvent } from "react";
import { Boton, Campo, Dialogo, Selector } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { errorDeCorreo } from "@/modulos/acceso/validar";
import { ROLES, type Rol } from "./tipos";

export function PanelDeInvitacion({ alCerrar, alTerminar }: { alCerrar: () => void; alTerminar: (mensaje: string) => void }) {
  const [nombre, setNombre] = useState("");
  const [correo, setCorreo] = useState("");
  const [rol, setRol] = useState<Rol>("COLABORADOR");
  const [errores, setErrores] = useState<{ nombre?: string; correo?: string }>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [enviando, setEnviando] = useState(false);

  async function invitar(evento: FormEvent) {
    evento.preventDefault();
    const nuevos = { nombre: nombre.trim() ? undefined : "Escriba el nombre.", correo: correo.trim() ? errorDeCorreo(correo) : "Escriba el correo." };
    setErrores(nuevos);
    setFalla(undefined);
    if (nuevos.nombre || nuevos.correo) return;
    setEnviando(true);
    try {
      await pedir("/superadmin/equipo", { metodo: "POST", datos: { nombre, correo, rol } });
      alTerminar(`Se envió la invitación a ${correo.trim()}.`);
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      if (nueva.campo === "nombre" || nueva.campo === "correo") setErrores({ [nueva.campo]: nueva.message });
      else setFalla(nueva);
      setEnviando(false);
    }
  }

  return (
    <Dialogo titulo="Invitar persona" lateral alCerrar={alCerrar} bloqueado={enviando}>
      {falla && <AvisoDeError error={falla} />}
      <form noValidate onSubmit={invitar} className="grid gap-5">
        <Campo autoFocus etiqueta="Nombre" maxLength={120} autoComplete="off" value={nombre} onChange={(e) => setNombre(e.target.value)} error={errores.nombre} />
        <Campo etiqueta="Correo" type="email" autoCapitalize="none" spellCheck={false} maxLength={254} autoComplete="off" value={correo} onChange={(e) => setCorreo(e.target.value)} error={errores.correo} ayuda="Revíselo bien: quien abra el enlace que llega ahí tendrá el acceso. Vence en 24 horas." />
        <Selector etiqueta="Rol" value={rol} onChange={(e) => setRol(e.target.value as Rol)} ayuda={ROLES.find(([codigo]) => codigo === rol)?.[2]}>
          {ROLES.map(([codigo, texto]) => <option key={codigo} value={codigo}>{texto}</option>)}
        </Selector>
        <div className="flex flex-wrap justify-end gap-3">
          <Boton tono="linea" disabled={enviando} onClick={alCerrar}>Cancelar</Boton>
          <Boton type="submit" cargando={enviando && "Enviando…"}>Enviar invitación</Boton>
        </div>
      </form>
    </Dialogo>
  );
}
