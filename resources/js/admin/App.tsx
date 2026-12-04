// shortLabel: el menú inferior del celular tiene ~75 px por sección.
const sections = [
    { id: 'home', label: 'Inicio', shortLabel: 'Inicio' },
    { id: 'quotes', label: 'Cotizaciones', shortLabel: 'Cotizar' },
    { id: 'work-orders', label: 'Órdenes', shortLabel: 'Órdenes' },
    { id: 'customers', label: 'Clientes', shortLabel: 'Clientes' },
    { id: 'collaborators', label: 'Colaboradores', shortLabel: 'Maestros' },
] as const;

/**
 * Armazón responsivo de la app interna:
 * - celular: contenido a todo el ancho y menú fijo abajo;
 * - iPad y computadora (≥ 768 px): barra lateral a la izquierda.
 */
export function App() {
    return (
        <div className="min-h-dvh bg-slate-50 text-slate-900 md:flex">
            <aside className="hidden w-56 shrink-0 border-r border-slate-200 bg-white md:block">
                <p className="px-5 py-4 text-lg font-semibold">Taller</p>
                <nav aria-label="Secciones">
                    <ul>
                        {sections.map((section) => (
                            <li key={section.id}>
                                <a
                                    href={`#${section.id}`}
                                    className="block px-5 py-3 text-base hover:bg-slate-100"
                                >
                                    {section.label}
                                </a>
                            </li>
                        ))}
                    </ul>
                </nav>
            </aside>

            <main className="flex-1 px-4 pt-4 pb-24 md:px-8 md:pt-8 md:pb-8">
                <h1 className="text-2xl font-semibold">Inicio</h1>
                <p className="mt-2 text-slate-600">
                    Aquí irán los carros en proceso, las entregas próximas y los saldos pendientes.
                </p>
            </main>

            <nav
                aria-label="Secciones"
                className="fixed inset-x-0 bottom-0 border-t border-slate-200 bg-white pb-[env(safe-area-inset-bottom)] md:hidden"
            >
                <ul className="grid grid-cols-5">
                    {sections.map((section) => (
                        <li key={section.id}>
                            <a
                                href={`#${section.id}`}
                                className="flex min-h-14 items-center justify-center px-1 text-center text-xs"
                                aria-label={section.label}
                            >
                                <span className="truncate">{section.shortLabel}</span>
                            </a>
                        </li>
                    ))}
                </ul>
            </nav>
        </div>
    );
}
