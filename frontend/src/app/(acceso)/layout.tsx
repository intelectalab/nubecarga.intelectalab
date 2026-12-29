import Image from "next/image";
import { CarreteraDelViaje } from "@/modulos/acceso/CarreteraDelViaje";

export default function LayoutDeAcceso({ children }: LayoutProps<"/">) {
  return (
    <div className="grid min-h-dvh bg-superficie lg:grid-cols-[minmax(0,1fr)_minmax(0,46%)]">
      <div className="flex flex-col px-5 py-7 sm:px-10 lg:px-14">
        <Image src="/logo.png" alt="NubeCarga" width={900} height={300} className="-ml-1 h-auto w-40" priority />
        <main className="mx-auto flex w-full max-w-[25rem] flex-1 flex-col justify-start pt-12 pb-10 sm:justify-center sm:pt-6">
          {children}
        </main>
      </div>
      <aside className="sticky top-0 hidden h-dvh overflow-hidden bg-azul p-10 lg:block">
        <CarreteraDelViaje />
      </aside>
    </div>
  );
}
