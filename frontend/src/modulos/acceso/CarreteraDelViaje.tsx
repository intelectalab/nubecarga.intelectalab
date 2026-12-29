const CARRETERA = "M110 -900 L110 110 C110 200 370 180 370 270 C370 360 110 340 110 430 C110 520 370 500 370 590 L370 1600";

const PARADAS = [
  { x: 110, y: 110, nombre: "Programado", detalle: "Unidad, conductor y guía" },
  { x: 370, y: 270, nombre: "En ruta", detalle: "Hitos y gastos" },
  { x: 110, y: 430, nombre: "Descargado", detalle: "Evidencia de entrega" },
  { x: 370, y: 590, nombre: "Cerrado", detalle: "Liquidación y margen" },
];

/** El recorrido de un viaje, de la programación a la liquidación. Solo acompaña: no lleva datos. */
export function CarreteraDelViaje() {
  return (
    <svg
      viewBox="0 0 480 700"
      role="img"
      aria-label="Recorrido de un viaje: programado, en ruta, descargado y cerrado."
      className="h-full w-full overflow-visible"
    >
      <path d={CARRETERA} fill="none" strokeWidth="50" className="stroke-azul-700" />
      <path d={CARRETERA} fill="none" strokeWidth="2.5" strokeDasharray="16 14" className="stroke-azul-borde" />

      {PARADAS.map(({ x, y, nombre, detalle }) => {
        const aLaDerecha = x < 240;
        const textoX = aLaDerecha ? x + 46 : x - 46;

        return (
          <g key={nombre} textAnchor={aLaDerecha ? "start" : "end"}>
            {nombre !== "En ruta" && <circle cx={x} cy={y} r="10" strokeWidth="5" className="fill-azul stroke-superficie" />}
            <text x={textoX} y={y - 1} className="fill-superficie font-titulo text-[23px] font-bold">{nombre}</text>
            <text x={textoX} y={y + 22} className="fill-azul-borde text-[15px]">{detalle}</text>
          </g>
        );
      })}

      <g className="camion">
        <rect x="-40" y="-12" width="52" height="24" rx="2" className="fill-superficie" />
        <rect x="15" y="-11" width="20" height="22" rx="4" className="fill-rojo" />
        <rect x="25" y="-8" width="5" height="16" rx="1.5" className="fill-azul" />
      </g>
    </svg>
  );
}
