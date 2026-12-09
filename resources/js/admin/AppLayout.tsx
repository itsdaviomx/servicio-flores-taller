import { useState } from 'react';
import { Link, Outlet, ScrollRestoration, useLocation, useNavigate } from 'react-router';

import { plural } from '@/shared/format';
import { buttonClass } from '@/shared/ui/Button';
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog';

import { AppNotices } from './AppNotices';
import { useCaptures } from './field/captures';
import { useFieldSync } from './field/sync';
import { useLogout, useSession } from './session';

// shortLabel: el menú inferior del celular tiene ~75 px por sección y caben
// cinco; lo que no va ahí (mobile: false) se abre desde Inicio.
const sections = [
    { to: '/', label: 'Inicio', shortLabel: 'Inicio', matches: [], mobile: true },
    { to: '/cotizaciones', label: 'Cotizaciones', shortLabel: 'Cotizar', matches: [], mobile: true },
    { to: '/ordenes', label: 'Órdenes', shortLabel: 'Órdenes', matches: [], mobile: true },
    { to: '/clientes', label: 'Clientes', shortLabel: 'Clientes', matches: ['/vehiculos'], mobile: true },
    { to: '/campo', label: 'Captura en campo', shortLabel: 'Campo', matches: [], mobile: false },
    { to: '/pagos', label: 'Pagos', shortLabel: 'Pagos', matches: [], mobile: false },
    { to: '/colaboradores', label: 'Colaboradores', shortLabel: 'Maestros', matches: [], mobile: true },
    { to: '/catalogo', label: 'Catálogo', shortLabel: 'Catálogo', matches: [], mobile: false },
    { to: '/bitacora', label: 'Bitácora', shortLabel: 'Bitácora', matches: [], mobile: false },
] as const;

const mobileSections = sections.filter((section) => section.mobile);

// Márgenes laterales del contenido. Con el celular en horizontal, la muesca
// queda a un lado: el contenido no se mete debajo (`viewport-fit=cover`).
const gutter =
    'pl-[max(1rem,env(safe-area-inset-left))] pr-[max(1rem,env(safe-area-inset-right))] md:pl-8 md:pr-[max(2rem,env(safe-area-inset-right))]';

function isActive(section: (typeof sections)[number], pathname: string): boolean {
    if (section.to === '/') {
        return pathname === '/';
    }

    return [section.to, ...section.matches].some((prefix) => pathname === prefix || pathname.startsWith(`${prefix}/`));
}

/**
 * Armazón responsivo de la app interna:
 * - celular: barra superior, contenido a todo el ancho y menú fijo abajo;
 * - iPad y computadora (≥ 768 px): barra lateral a la izquierda.
 */
export function AppLayout() {
    const { pathname } = useLocation();
    const navigate = useNavigate();
    const session = useSession();
    const logout = useLogout();
    const captures = useCaptures();
    const [confirmingSignOut, setConfirmingSignOut] = useState(false);
    // Lo capturado en campo que sigue en este iPad (sin subir).
    const pending = captures.data?.length ?? 0;

    useFieldSync(session.data !== null && session.data !== undefined);

    function signOut() {
        setConfirmingSignOut(false);
        logout.mutate(undefined, { onSettled: () => void navigate('/login', { replace: true }) });
    }

    function requestSignOut() {
        if (pending > 0) {
            setConfirmingSignOut(true);

            return;
        }

        signOut();
    }

    return (
        <div className="min-h-dvh bg-slate-50 text-slate-900 md:flex">
            <aside className="sticky top-0 hidden h-dvh w-[calc(14rem+env(safe-area-inset-left))] shrink-0 flex-col border-r border-slate-200 bg-white pl-[env(safe-area-inset-left)] md:flex">
                <p className="px-5 py-4 text-lg font-semibold">Taller</p>
                <nav aria-label="Secciones" className="flex-1">
                    <ul>
                        {sections.map((section) => {
                            const active = isActive(section, pathname);

                            return (
                                <li key={section.to}>
                                    <Link
                                        to={section.to}
                                        aria-current={active ? 'page' : undefined}
                                        className={`block px-5 py-3 text-base ${
                                            active
                                                ? 'border-l-4 border-blue-700 bg-blue-50 pl-4 font-semibold text-blue-800'
                                                : 'hover:bg-slate-100'
                                        }`}
                                    >
                                        {section.label}
                                        {section.to === '/campo' && pending > 0 && (
                                            <span className="ml-2 rounded-full bg-amber-100 px-2 py-0.5 text-sm font-medium text-amber-950">
                                                {pending}
                                                <span className="sr-only"> sin subir</span>
                                            </span>
                                        )}
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                </nav>
                <div className="border-t border-slate-200 p-4 pb-[max(1rem,env(safe-area-inset-bottom))]">
                    <p className="truncate text-sm text-slate-600">{session.data?.name}</p>
                    <button
                        type="button"
                        onClick={requestSignOut}
                        disabled={logout.isPending}
                        className={buttonClass('ghost', 'mt-1 -ml-4 px-4')}
                    >
                        Cerrar sesión
                    </button>
                </div>
            </aside>

            <div className="flex min-w-0 flex-1 flex-col">
                <header
                    className={`flex items-center justify-between border-b border-slate-200 bg-white pt-[env(safe-area-inset-top)] md:hidden ${gutter}`}
                >
                    <p className="py-3 text-lg font-semibold">Taller</p>
                    <button type="button" onClick={requestSignOut} disabled={logout.isPending} className={buttonClass('ghost')}>
                        Salir
                    </button>
                </header>

                <AppNotices gutter={gutter} />

                <main className={`mx-auto w-full max-w-5xl flex-1 pt-4 pb-28 md:pt-8 md:pb-10 ${gutter}`}>
                    <Outlet />
                </main>
            </div>

            <nav
                aria-label="Secciones"
                className="fixed inset-x-0 bottom-0 z-10 border-t border-slate-200 bg-white pr-[env(safe-area-inset-right)] pb-[env(safe-area-inset-bottom)] pl-[env(safe-area-inset-left)] md:hidden"
            >
                <ul className="grid grid-cols-5">
                    {mobileSections.map((section) => {
                        const active = isActive(section, pathname);

                        return (
                            <li key={section.to}>
                                <Link
                                    to={section.to}
                                    aria-label={section.label}
                                    aria-current={active ? 'page' : undefined}
                                    className={`flex min-h-14 items-center justify-center px-1 text-center text-xs ${
                                        active ? 'font-semibold text-blue-800' : 'text-slate-700'
                                    }`}
                                >
                                    <span className="truncate">{section.shortLabel}</span>
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            </nav>

            <ScrollRestoration />

            <ConfirmDialog
                open={confirmingSignOut}
                title="¿Cerrar sesión?"
                confirmLabel="Cerrar sesión"
                confirmVariant="primary"
                pending={logout.isPending}
                onConfirm={signOut}
                onCancel={() => setConfirmingSignOut(false)}
            >
                En este iPad {pending === 1 ? 'hay 1 captura en campo que no se ha' : `hay ${plural(pending, 'captura')} en campo que no se han`}{' '}
                subido. Se quedan guardadas aquí y se suben cuando alguien vuelva a iniciar sesión con internet.
            </ConfirmDialog>
        </div>
    );
}
