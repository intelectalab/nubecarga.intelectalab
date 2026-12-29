"use client";

import { useState } from "react";
import { Campo } from "@/components/ui";

/** Código de la app o, si no tiene el celular a mano, uno de respaldo. */
export function CampoDeCodigo({ valor, alCambiar, error, soloApp = false }: {
  valor: string;
  alCambiar: (valor: string) => void;
  error?: string;
  /** Al activarlo todavía no hay códigos de respaldo. */
  soloApp?: boolean;
}) {
  const [conRespaldo, setConRespaldo] = useState(false);
  return (
    <div>
      <Campo
        key={String(conRespaldo)}
        autoFocus
        etiqueta={conRespaldo ? "Código de respaldo" : "Código de 6 dígitos"}
        name="codigo"
        inputMode={conRespaldo ? "text" : "numeric"}
        autoComplete={conRespaldo ? "off" : "one-time-code"}
        autoCapitalize="characters"
        spellCheck={false}
        maxLength={conRespaldo ? 20 : 7}
        value={valor}
        onChange={(e) => alCambiar(e.target.value)}
        error={error}
        ayuda={conRespaldo ? "Cada código de respaldo sirve una sola vez." : "Ábralo en su app autenticadora. Cambia cada 30 segundos."}
      />
      {!soloApp && (
        <button type="button" onClick={() => { alCambiar(""); setConRespaldo(!conRespaldo); }} className="mt-2 min-h-10 font-medium text-azul underline underline-offset-4">
          {conRespaldo ? "Usar el código de la app" : "No tengo mi celular"}
        </button>
      )}
    </div>
  );
}
