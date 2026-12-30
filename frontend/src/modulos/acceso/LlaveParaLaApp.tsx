/** El código QR para agregar la cuenta a una app autenticadora, con la clave para escribirla a mano. */
export function LlaveParaLaApp({ secreto, imagen }: { secreto: string; imagen: string }) {
  return (
    <>
      <p className="leading-relaxed">Abra su app autenticadora, elija agregar una cuenta y escanee este código.</p>
      {/* eslint-disable-next-line @next/next/no-img-element -- es una imagen secreta que llega dentro de la respuesta, no un archivo */}
      <img src={imagen} alt="Código QR para su app autenticadora" width={220} height={220} className="mx-auto rounded border border-linea" />
      <details className="text-sm">
        <summary className="min-h-10 cursor-pointer py-2 font-medium text-azul">No puedo escanearlo</summary>
        <p className="text-gris">Escriba esta clave en su app, en la opción de ingresar una clave:</p>
        <p className="mt-1 font-semibold tracking-wide break-all select-all">{secreto.match(/.{1,4}/g)?.join(" ")}</p>
      </details>
    </>
  );
}
