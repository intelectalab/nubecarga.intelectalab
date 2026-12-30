import Image from "next/image";

export default function LayoutDeAcceso({ children }: LayoutProps<"/superadmin">) {
  return (
    <div className="grid min-h-dvh items-start justify-items-center bg-papel px-4 py-8 sm:content-center">
      <div className="w-full max-w-md rounded-lg border border-linea bg-superficie p-6 sm:p-8">
        <Image src="/logo.png" alt="NubeCarga" width={900} height={300} className="mb-6 -ml-1 h-auto w-40" priority />
        <main className="flex flex-col">{children}</main>
      </div>
    </div>
  );
}
