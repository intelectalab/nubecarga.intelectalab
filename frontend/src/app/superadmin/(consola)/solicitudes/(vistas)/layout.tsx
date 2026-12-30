import { PestanasDeSolicitudes } from "@/modulos/superadmin/solicitudes/PestanasDeSolicitudes";

export default function LayoutSolicitudes({ children }: LayoutProps<"/superadmin/solicitudes">) {
  return (
    <>
      <PestanasDeSolicitudes />
      {children}
    </>
  );
}
