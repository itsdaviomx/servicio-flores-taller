import { useEffect, useState, type ReactNode } from 'react';
import { useSearchParams } from 'react-router';

/**
 * Controles de las listas: búsqueda, orden y filtros viven en la URL, así
 * "atrás" (o volver desde una ficha) regresa a la misma vista.
 */

/** Búsqueda ligada a `?q=`. Espera 300 ms sin teclear antes de consultar. */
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

/**
 * Parámetro `?name=` con un valor de la lista blanca; cualquier otro (o
 * ninguno) es el primero, que es el valor por defecto y no se escribe.
 */
export function useUrlChoice<T extends string>(name: string, allowed: readonly T[]): [T, (value: T) => void] {
    const [params, setParams] = useSearchParams();
    const raw = params.get(name);
    const fallback = allowed[0] as T;
    const value = allowed.find((option) => option === raw) ?? fallback;

    function set(next: T) {
        setParams(
            (previous) => {
                const updated = new URLSearchParams(previous);

                if (next === fallback) {
                    updated.delete(name);
                } else {
                    updated.set(name, next);
                }

                return updated;
            },
            { replace: true },
        );
    }

    return [value, set];
}

/** `?sort=`: el primer valor permitido es el orden por defecto. */
export function useUrlSort<T extends string>(allowed: readonly T[]): [T, (value: T) => void] {
    return useUrlChoice('sort', allowed);
}

interface SearchBarProps {
    label: string;
    placeholder: string;
    text: string;
    onText: (value: string) => void;
    /** Orden, filtros…: a la derecha en iPad, debajo en el celular. */
    controls?: ReactNode;
}

export function SearchBar({ label, placeholder, text, onText, controls }: SearchBarProps) {
    return (
        // Por el ancho del contenido, no de la pantalla: en el iPad vertical la
        // barra lateral deja poco espacio y la búsqueda va arriba de los filtros.
        <div className="@container mb-4">
            <div className="flex flex-col gap-3 @2xl:flex-row @2xl:items-end">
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
                {controls}
            </div>
        </div>
    );
}

interface ChoiceSelectProps<T extends string> {
    id: string;
    label: string;
    value: T;
    onChange: (value: T) => void;
    options: readonly { value: T; label: string }[];
}

/** Select pequeño con etiqueta arriba, para orden y filtros. */
export function ChoiceSelect<T extends string>({ id, label, value, onChange, options }: ChoiceSelectProps<T>) {
    return (
        <div>
            <label htmlFor={id} className="block text-sm text-slate-600">
                {label}
            </label>
            <select
                id={id}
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

export function SortSelect<T extends string>(props: Omit<ChoiceSelectProps<T>, 'id' | 'label'>) {
    return <ChoiceSelect id="sort" label="Ordenar por" {...props} />;
}
