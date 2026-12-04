import { useEffect, useState, type ReactNode } from 'react';
import { Link, useLocation, useSearchParams } from 'react-router';

/**
 * Búsqueda ligada a `?q=` en la URL: "atrás" regresa a la misma búsqueda.
 * Espera 300 ms sin teclear antes de consultar.
 */
export function useUrlSearch() {
    const [params, setParams] = useSearchParams();
    const q = params.get('q') ?? '';
    const [text, setText] = useState(q);

    // Si la URL cambia por navegación (atrás/adelante), el cuadro la sigue.
    useEffect(() => {
        setText((current) => (current.trim() === q ? current : q));
    }, [q]);

    useEffect(() => {
        const wanted = text.trim();

        if (wanted === q) {
            return;
        }

        const timer = setTimeout(() => {
            setParams(
                (previous) => {
                    const next = new URLSearchParams(previous);

                    if (wanted === '') {
                        next.delete('q');
                    } else {
                        next.set('q', wanted);
                    }

                    return next;
                },
                { replace: true },
            );
        }, 300);

        return () => clearTimeout(timer);
    }, [text, q, setParams]);

    return { text, setText, q };
}

/** `?sort=` con un valor de la lista blanca; cualquier otro usa el primero. */
export function useUrlSort<T extends string>(allowed: readonly T[]): [T, (value: T) => void] {
    const [params, setParams] = useSearchParams();
    const raw = params.get('sort');
    const value = allowed.find((option) => option === raw) ?? (allowed[0] as T);

    function set(next: T) {
        setParams(
            (previous) => {
                const updated = new URLSearchParams(previous);
                updated.set('sort', next);

                return updated;
            },
            { replace: true },
        );
    }

    return [value, set];
}

const DIRECTORY_TABS = [
    { id: 'customers', to: '/clientes', label: 'Clientes' },
    { id: 'vehicles', to: '/vehiculos', label: 'Vehículos' },
] as const;

/**
 * La última lista del directorio que se vio, con su búsqueda y orden. La ficha
 * del cliente regresa ahí: en el iPad como app instalada no hay botón "atrás".
 */
let lastDirectory: { to: string; label: string } = DIRECTORY_TABS[0];

export function directoryBackLink(): { to: string; label: string } {
    return lastDirectory;
}

/** Pestañas Clientes | Vehículos: la misma sección, dos formas de buscar. */
export function DirectoryTabs({ current }: { current: 'customers' | 'vehicles' }) {
    const { pathname, search } = useLocation();
    const label = current === 'customers' ? 'Clientes' : 'Vehículos';

    useEffect(() => {
        lastDirectory = { to: pathname + search, label };
    }, [pathname, search, label]);

    return (
        <nav aria-label="Buscar en" className="mb-4 inline-flex rounded-lg bg-slate-200/70 p-1">
            {DIRECTORY_TABS.map((tab) => (
                <Link
                    key={tab.id}
                    to={tab.to}
                    aria-current={tab.id === current ? 'page' : undefined}
                    className={`min-h-10 rounded-md px-5 py-2 text-base ${
                        tab.id === current ? 'bg-white font-semibold text-slate-900 shadow-sm' : 'text-slate-700'
                    }`}
                >
                    {tab.label}
                </Link>
            ))}
        </nav>
    );
}

interface SearchBarProps {
    label: string;
    placeholder: string;
    text: string;
    onText: (value: string) => void;
    sort: ReactNode;
}

export function SearchBar({ label, placeholder, text, onText, sort }: SearchBarProps) {
    return (
        <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-end">
            <div className="flex-1">
                <label htmlFor="search" className="sr-only">
                    {label}
                </label>
                <input
                    id="search"
                    type="search"
                    enterKeyHint="search"
                    autoComplete="off"
                    placeholder={placeholder}
                    value={text}
                    onChange={(event) => onText(event.target.value)}
                    className="block w-full rounded-lg border border-slate-300 bg-white px-4 py-3 text-base shadow-xs focus:border-blue-600 focus:outline-2 focus:outline-blue-600/30"
                />
            </div>
            {sort}
        </div>
    );
}

interface SortSelectProps<T extends string> {
    value: T;
    onChange: (value: T) => void;
    options: readonly { value: T; label: string }[];
}

export function SortSelect<T extends string>({ value, onChange, options }: SortSelectProps<T>) {
    return (
        <div>
            <label htmlFor="sort" className="block text-sm text-slate-600">
                Ordenar por
            </label>
            <select
                id="sort"
                value={value}
                onChange={(event) => {
                    const option = options.find((item) => item.value === event.target.value);

                    if (option !== undefined) {
                        onChange(option.value);
                    }
                }}
                className="mt-1 block min-h-12 w-full rounded-lg border border-slate-300 bg-white px-3 text-base sm:w-auto"
            >
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </div>
    );
}
