import type { ReactNode } from 'react';
import { Link } from 'react-router';

interface PageHeaderProps {
    title: string;
    subtitle?: ReactNode;
    back?: { to: string; label: string };
    actions?: ReactNode;
}

export function PageHeader({ title, subtitle, back, actions }: PageHeaderProps) {
    return (
        <header className="mb-6">
            {back !== undefined && (
                <Link
                    to={back.to}
                    className="mb-2 inline-flex min-h-11 items-center gap-1 text-blue-700 hover:underline"
                >
                    <span aria-hidden="true">‹</span> {back.label}
                </Link>
            )}
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <h1 className="text-2xl font-semibold break-words text-slate-900">{title}</h1>
                    {subtitle !== undefined && <div className="mt-1 text-slate-600">{subtitle}</div>}
                </div>
                {actions !== undefined && <div className="flex flex-wrap gap-2">{actions}</div>}
            </div>
        </header>
    );
}
