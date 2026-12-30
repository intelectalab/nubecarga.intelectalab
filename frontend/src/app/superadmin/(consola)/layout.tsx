import { MarcoDeSuperadmin } from "@/modulos/superadmin/MarcoDeSuperadmin";

export default function LayoutConsola({ children }: LayoutProps<"/superadmin">) {
  return <MarcoDeSuperadmin>{children}</MarcoDeSuperadmin>;
}
