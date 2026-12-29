import type { Metadata } from "next";
import { MarcoDelPanel } from "@/components/marco/MarcoDelPanel";

export const metadata: Metadata = { robots: { index: false } };

export default function LayoutPanel({ children }: LayoutProps<"/panel">) {
  return <MarcoDelPanel>{children}</MarcoDelPanel>;
}
