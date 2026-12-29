import Image from "next/image";
import { connection } from "next/server";
import { Suspense } from "react";
import { Etiqueta, Tarjeta } from "@/components/ui";
import { leerEstado } from "@/lib/estado";

// Pantalla provisional: comprueba que las piezas locales se hablan. La reemplaza la página pública (doc 25).
const SERVICIOS = [
  { clave: "api", nombre: "API", detalle: "Laravel" },
  { clave: "redis", nombre: "Colas y caché", detalle: "Redis" },
  { clave: "almacenamiento", nombre: "Archivos", detalle: "Compatible con S3" },
] as const;

async function Servicios() {
  await connection();
  const estado = await leerEstado();

  return SERVICIOS.map(({ clave, nombre, detalle }) => (
    <Fila key={clave} nombre={nombre} detalle={detalle}>
      <Etiqueta tono={estado[clave] ? "ok" : "critico"}>{estado[clave] ? "Responde" : "No responde"}</Etiqueta>
    </Fila>
  ));
}

function Fila({ nombre, detalle, children }: { nombre: string; detalle: string; children: React.ReactNode }) {
  return (
    <li className="flex items-center justify-between gap-4 px-5 py-3.5">
      <span>
        <span className="block font-medium">{nombre}</span>
        <span className="block text-sm text-gris">{detalle}</span>
      </span>
      {children}
    </li>
  );
}

export default function Inicio() {
  return (
    <main className="mx-auto max-w-xl px-4 py-12">
      <Image src="/logo.png" alt="NubeCarga" width={900} height={300} className="h-auto w-44" priority />
      <h1 className="mt-8 text-2xl font-bold text-azul">Entorno de desarrollo</h1>
      <p className="mt-1 text-gris">Estado de los servicios en esta computadora.</p>
      <Tarjeta className="mt-6">
        <ul className="divide-y divide-linea">
          <Suspense fallback={<li className="px-5 py-3.5 text-gris">Revisando los servicios…</li>}>
            <Servicios />
          </Suspense>
          <Fila nombre="Base de datos" detalle="MySQL o MariaDB">
            <Etiqueta>Por definir</Etiqueta>
          </Fila>
        </ul>
      </Tarjeta>
    </main>
  );
}
