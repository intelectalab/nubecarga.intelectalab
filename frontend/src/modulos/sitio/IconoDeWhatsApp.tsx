/** Un teléfono dentro de un globo: lucide no trae marcas. */
export function IconoDeWhatsApp({ className }: { className?: string }) {
  return (
    <svg aria-hidden viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" className={className}>
      <path d="M3 21l1.7-4.6A9 9 0 1 1 8 19.6L3 21z" />
      <path d="M9 8.3c0 3.6 3.1 6.7 6.7 6.7l1-1.9-2.3-1.1-1 1c-1.2-.5-2.1-1.4-2.6-2.6l1-1L10.7 7.3z" />
    </svg>
  );
}
