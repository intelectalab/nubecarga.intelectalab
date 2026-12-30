"use client";

import { Menu, X } from "lucide-react";
import Image from "next/image";
import Link from "next/link";
import { useState } from "react";
import { EnlaceBoton } from "@/components/ui";
import { MENU } from "./contenido";

export function Cabecera() {
  const [abierto, setAbierto] = useState(false);
  const Icono = abierto ? X : Menu;
  return (
    <header onKeyDown={(e) => { if (e.key === "Escape") setAbierto(false); }} className="sticky top-0 z-40 border-b border-linea bg-superficie">
      <div className="mx-auto flex h-17 max-w-[1180px] items-center gap-3 px-5">
        <Link href="/" aria-label="NubeCarga, inicio" className="shrink-0"><Image src="/logo.png" alt="" width={900} height={300} className="h-auto w-26 sm:w-32" priority /></Link>
        <nav aria-label="Secciones" className="ml-auto hidden gap-6 pr-4 text-[15px] font-medium lg:flex">
          {MENU.map(([ruta, nombre]) => <a key={ruta} href={ruta} className="text-gris hover:text-azul">{nombre}</a>)}
        </nav>
        <div className="flex gap-2 max-lg:ml-auto">
          <EnlaceBoton href="/ingresar" tono="linea" tamano="chico">Ingresar</EnlaceBoton>
          <EnlaceBoton href="/#demo" tono="marca" tamano="chico" className="max-sm:hidden">Pedir demostración</EnlaceBoton>
        </div>
        <button type="button" onClick={() => setAbierto(!abierto)} aria-expanded={abierto} aria-controls="menu-del-sitio" aria-label={abierto ? "Cerrar menú" : "Abrir menú"} className="grid size-11 place-items-center rounded text-azul lg:hidden"><Icono size={22} /></button>
      </div>
      {abierto && (
        <nav id="menu-del-sitio" aria-label="Secciones" className="absolute inset-x-0 top-full border-b border-linea bg-superficie px-5 pb-4 shadow-lg lg:hidden">
          {[...MENU, ["/#demo", "Pedir demostración"] as const].map(([ruta, nombre]) => (
            <a key={ruta} href={ruta} onClick={() => setAbierto(false)} className="block border-b border-linea py-3 font-medium text-tinta last:border-0 last:font-bold last:text-rojo">{nombre}</a>
          ))}
        </nav>
      )}
    </header>
  );
}
