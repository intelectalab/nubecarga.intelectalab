import { BadgeCheck, ChartNoAxesColumn, ChartSpline, Clock, FileText, Route, type LucideIcon } from "lucide-react";

// Textos de la página pública (doc 25 y prototipo). Lo que el sistema aún no hace va con `pronto`: la página no promete lo que no existe.
// Al terminar un módulo, quitar su `pronto`.

export const MENU = [
  ["/#modulos", "Producto"],
  ["/#planes", "Planes"],
  ["/#valoraciones", "Clientes"],
  ["/#blog", "Blog"],
  ["/#preguntas", "Preguntas"],
] as const;

export const VENTAJAS = [
  "GRE Remitente y Transportista emitidas desde el mismo viaje",
  "Detracción al 4 % con valor referencial, piso del 70 % y factor 1.4",
  "Margen real por viaje, por ruta, por cliente y por unidad",
];

export const DESPACHO = [
  { placa: "V2J-841", extra: "+ carreta", ruta: "Lima → Arequipa", guia: "Aceptada", tono: "ok", estado: "En ruta" },
  { placa: "B7K-220", ruta: "Callao → Trujillo", guia: "Aceptada", tono: "ok", estado: "Cargando" },
  { placa: "D1M-509", ruta: "Lima → Pisco", guia: "Sin emitir", tono: "critico", estado: "Sale 14:30" },
  { placa: "F4P-173", ruta: "Arequipa → Lima", guia: "Aceptada", tono: "ok", estado: "Descargado" },
  { placa: "C8R-664", ruta: "Chimbote → Lima", guia: "En cola", tono: "neutro", estado: "Programado" },
] as const;

export const RECORRIDO = [
  ["0:00", "Programar el viaje y asignar tracto, carreta y conductor"],
  ["1:10", "Emitir la GRE Transportista sin volver a escribir datos"],
  ["2:05", "Calcular la detracción con el valor referencial de la ruta"],
  ["3:20", "Cerrar la liquidación y ver el margen del viaje"],
] as const;

export const BENEFICIOS: { icono: LucideIcon; titulo: string; texto: string; pronto?: boolean }[] = [
  { icono: FileText, pronto: true, titulo: "La guía sale antes que el camión", texto: "La GRE Remitente y la Transportista se arman desde el viaje ya programado y se envían a SUNAT. Si SUNAT no responde, el viaje no se bloquea: la guía queda en cola y usted recibe la alerta." },
  { icono: ChartNoAxesColumn, pronto: true, titulo: "La detracción deja de calcularse a mano", texto: "4 % sobre el mayor entre el importe y el valor referencial, con el piso del 70 % de la carga útil y el factor 1.4 donde corresponde. Se guardan las tres cifras para poder explicar el cálculo." },
  { icono: Clock, titulo: "Los vencimientos, en una sola pantalla", texto: "SOAT, revisión técnica, habilitación del MTC, licencia y SCTR de cada conductor, con los días que faltan. Muy pronto, también con aviso por correo a 30, 15 y 3 días." },
  { icono: ChartSpline, pronto: true, titulo: "El margen real de cada viaje", texto: "Combustible, peajes, viáticos, comisión del conductor, depreciación y mantenimiento prorrateados contra el flete. Cada línea se abre hasta el comprobante que la originó." },
  { icono: Route, pronto: true, titulo: "Las rutas que pierden plata", texto: "Margen por ruta, por cliente y por unidad, más el porcentaje de kilómetros en retorno vacío. La conversación con el cliente que no deja margen deja de ser una sospecha." },
  { icono: BadgeCheck, pronto: true, titulo: "Un solo proveedor, no una cadena", texto: "La emisión electrónica es nuestra, no de un tercero. Cuando cambia una resolución de SUNAT, actualizamos el sistema nosotros y usted no queda esperando a que otro priorice el Perú." },
];

type Punto = string | { texto: string; pronto: true };
export const MODULOS: { id: string; titulo: string; texto: string; pronto?: boolean; puntos: Punto[] }[] = [
  {
    id: "viajes", pronto: true, titulo: "Programación y viajes",
    texto: "El viaje es la unidad de todo: tracto, carreta, conductor, ruta, carga, documentos, gastos e ingreso cuelgan de él.",
    puntos: ["Validación de doble asignación de unidad y conductor", "Bloqueo cuando la carga declarada supera la carga útil de la combinación", "Hitos de salida, carga, descarga e incidencias", "Cambio de conductor en ruta con aviso de GRE por evento", "Viajes tercerizados con el costo del tercero"],
  },
  {
    id: "detraccion", pronto: true, titulo: "Detracción con valor referencial",
    texto: "El cálculo que hoy se hace en una hoja aparte, resuelto en una pantalla y guardado con las tres cifras que exige una fiscalización.",
    puntos: ["4 % sobre el mayor entre importe de la operación y valor referencial", "Piso del 70 % de la carga útil nominal del vehículo", "Factor 1.4 sobre 200 kilómetros virtuales en los supuestos que corresponde", "Dos o más usuarios en el mismo vehículo: se usa el importe de la operación", "Control de constancias de depósito y conciliación"],
  },
  {
    id: "liquidacion", pronto: true, titulo: "Costeo y liquidación",
    texto: "Cuánto se ganó o se perdió en ese viaje, con cada línea abierta hasta el comprobante que la originó.",
    puntos: ["Costos directos: combustible, peajes, viáticos, comisión, estiba", "Costos indirectos imputados por kilómetro y por día", "Parámetros con vigencia: un viaje de marzo se recalcula con los valores de marzo", "Margen por viaje, ruta, cliente y unidad", "Porcentaje de kilómetros en retorno vacío"],
  },
  {
    id: "flota", titulo: "Flota y documentos",
    texto: "Cada unidad y cada conductor con sus papeles al día, y a la vista lo que está por vencer.",
    puntos: ["Tracto y carreta como unidades separadas, con placa y carga útil propias", "SOAT, revisión técnica, habilitación, licencias y SCTR con sus vencimientos", { texto: "Mantenimiento preventivo por kilometraje y por fecha", pronto: true }, { texto: "Rendimiento de combustible por unidad, con alerta ante caídas", pronto: true }, { texto: "Costo por kilómetro de cada unidad", pronto: true }],
  },
];

export const TESTIMONIOS = [
  { estrellas: 5, nombre: "Mariela Rojas", iniciales: "MR", cargo: "Gerente de operaciones · 14 unidades", texto: "Lo que nos vendieron otros era un mapa con camiones. Lo que necesitábamos era saber por qué la ruta a Pisco nos dejaba menos que la de Arequipa teniendo la mitad de kilómetros." },
  { estrellas: 5, nombre: "César Alvarado", iniciales: "CA", cargo: "Dueño · 9 unidades", texto: "La detracción la calculaba mi contadora en una hoja aparte y siempre discutíamos el valor referencial. Ahora sale con el desglose y nadie vuelve a discutirlo." },
  { estrellas: 4, nombre: "Jorge Quispe", iniciales: "JQ", cargo: "Jefe de flota · 22 unidades", texto: "La app del conductor nos costó al inicio porque la señal se cae en la sierra. Pero guarda todo y lo manda cuando agarra señal, así que las rendiciones dejaron de llegar en sobres." },
];

export const PREGUNTAS: { pregunta: string; respuesta: string[] }[] = [
  { pregunta: "¿Qué pasa exactamente el 28 de febrero de 2027?", respuesta: ["Vence la facultad discrecional de SUNAT de no sancionar la GRE Transportista, prorrogada por la Resolución N.º 000031-2026-SUNAT/700000. Para la GRE Remitente ese plazo ya venció: SUNAT sanciona desde el 1 de setiembre de 2026.", "En la práctica, desde el 1 de marzo de 2027 una empresa de transporte que mueva carga sin su guía electrónica se expone a multa y a la retención de los bienes en un control."] },
  { pregunta: "¿Qué puedo usar hoy y qué viene después?", respuesta: ["Hoy: clientes, unidades, conductores, rutas con el tramo oficial del MTC, documentos con sus vencimientos, usuarios con permisos y auditoría.", "La guía electrónica, los viajes, la detracción y la liquidación están en construcción. En la página los marcamos con «Próximamente», y en la demostración le decimos en qué va cada uno."] },
  { pregunta: "¿Necesito contratar un facturador electrónico aparte?", respuesta: ["No. La emisión a SUNAT será con infraestructura propia. No hay un tercero en el medio que cobre aparte, que priorice otro país o que caiga sin que nadie le responda a usted."] },
  { pregunta: "¿Cómo calculan la detracción?", respuesta: ["4 % sobre el mayor entre el importe de la operación y el valor referencial. El valor referencial sale del valor por tonelada métrica de la ruta por la carga efectiva, y nunca por debajo del 70 % de la carga útil nominal del vehículo. Sobre 200 kilómetros virtuales, en los supuestos que la norma indica, se aplica el factor 1.4.", "Se guardan las tres cifras (importe, valor referencial y base aplicada) y las filas normativas que se usaron, para que usted pueda explicar el cálculo si se lo piden."] },
  { pregunta: "Mi flota es de 6 unidades. ¿Me sirve?", respuesta: ["Sí, aunque el producto está pensado desde las 5 unidades hacia arriba. Por debajo de eso, el plan Cumplimiento resuelve la obligación de la guía, pero el costeo de viaje rinde poco si no hay suficiente operación que comparar."] },
  { pregunta: "¿Qué pasa con mis datos si dejo de usar el sistema?", respuesta: ["Los datos son suyos. El contrato incluye la exportación completa a la salida, con formato y plazo escritos. No cobramos por devolverle su información."] },
  { pregunta: "¿Y si SUNAT se cae justo cuando tengo que emitir?", respuesta: ["El viaje no se bloquea. La guía queda en cola, el sistema reintenta y usted recibe una alerta con los viajes que salieron sin guía aceptada. La pantalla se lo dice de frente, porque es la situación que termina en mercadería inmovilizada."] },
  { pregunta: "¿Hacen desarrollos a medida?", respuesta: ["Sí, pero cotizados aparte y sobre el mismo núcleo del producto. No hacemos una versión distinta por cliente: eso termina en sistemas que nadie puede mantener."] },
  { pregunta: "¿Optimizan rutas con inteligencia artificial?", respuesta: ["No, y no pensamos hacerlo. Hay productos dedicados a eso. Lo nuestro es su guía, su detracción con el valor referencial peruano y su margen, que es donde usted pierde dinero o se expone a multas."] },
];

export const ENTRADAS = [
  { tema: "Normativa", color: "bg-rojo", titulo: "GRE Transportista: qué cambia el 1 de marzo de 2027", texto: "La última tolerancia de no sanción vence el 28 de febrero. Qué tiene que estar listo antes y qué pasa si no lo está." },
  { tema: "Tributario", color: "bg-azul", titulo: "Los dos puntos donde falla la detracción de transporte", texto: "El piso del 70 % de la carga útil y el factor 1.4: cuándo se aplican y cómo cambian el depósito." },
  { tema: "Operación", color: "bg-lateral", titulo: "El retorno vacío se come el margen que usted cree tener", texto: "Cómo medir qué porcentaje de sus kilómetros va sin carga, y qué rutas lo están subsidiando." },
];

export const FLOTAS = [["1_4", "1 a 4"], ["5_10", "5 a 10"], ["11_25", "11 a 25"], ["26_50", "26 a 50"], ["MAS_50", "Más de 50"]] as const;
export const PLANES_DE_INTERES = [["CUMPLIMIENTO", "Cumplimiento"], ["OPERACION", "Operación"], ["GESTION", "Gestión"], ["NO_SABE", "Aún no lo sé"]] as const;

/** Respuestas preparadas del chat. Cada una se reconoce por sus palabras, sin tildes. */
export const RESPUESTAS: { palabras: string[]; texto: string }[] = [
  { palabras: ["precio", "cuesta", "cuanto", "plan", "costo", "pago", "cobr"], texto: "Puede comparar los planes en la sección «Planes» de esta página. La implementación va aparte. Para una cotización según su flota, deje sus datos en el formulario y se la enviamos." },
  { palabras: ["gre", "guia", "remision", "sunat"], texto: "La tolerancia de SUNAT para no sancionar la GRE Transportista vence el 28 de febrero de 2027. La emisión desde NubeCarga está en construcción: en la demostración le decimos en qué va y desde cuándo podrá usarla." },
  { palabras: ["detraccion", "spot", "referencial"], texto: "Se calcula el 4 % sobre el mayor entre el importe y el valor referencial, con el piso del 70 % de la carga útil y el factor 1.4 donde corresponde. La calculadora está en construcción. Las rutas ya guardan su tramo oficial del MTC." },
  { palabras: ["demo", "reunion", "contact", "whatsapp"], texto: "Con gusto. Deje sus datos en el formulario «Pedir una demostración» y le respondemos el mismo día hábil." },
  { palabras: ["flota", "camion", "unidad", "soat", "vencimiento", "conductor", "licencia"], texto: "Hoy puede registrar tractos y carretas por separado, sus conductores, y controlar los vencimientos de SOAT, revisión técnica, habilitación del MTC, licencias y SCTR. El mantenimiento y el combustible vienen después." },
  { palabras: ["dato", "privacidad", "exportar", "29733"], texto: "Sus datos son suyos. El contrato incluye la exportación completa a la salida, sin costo, y el tratamiento se hace conforme a la Ley N.º 29733." },
];
export const SIN_RESPUESTA = "No tengo esa respuesta a la mano. Deje sus datos en el formulario y le responde una persona el mismo día hábil.";
export const SUGERENCIAS = ["¿Cuánto cuesta?", "La GRE transportista", "La detracción", "Quiero una demo"];
