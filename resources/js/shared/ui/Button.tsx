import type { ButtonHTMLAttributes } from 'react';
import { Link, type LinkProps } from 'react-router';

type Variant = 'primary' | 'secondary' | 'danger' | 'ghost';

const base =
    'inline-flex min-h-11 items-center justify-center gap-2 rounded-lg px-4 text-base font-medium whitespace-nowrap ' +
    'transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 ' +
    'disabled:cursor-not-allowed disabled:opacity-60';

const variants: Record<Variant, string> = {
    primary: 'bg-blue-700 text-white hover:bg-blue-800',
    secondary: 'border border-slate-300 bg-white text-slate-900 hover:bg-slate-100',
    danger: 'bg-red-700 text-white hover:bg-red-800',
    ghost: 'text-blue-700 hover:bg-blue-50',
};

export function buttonClass(variant: Variant = 'secondary', extra = ''): string {
    return `${base} ${variants[variant]} ${extra}`.trim();
}

type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & { variant?: Variant };

export function Button({ variant = 'secondary', className = '', type = 'button', ...props }: ButtonProps) {
    return <button type={type} className={buttonClass(variant, className)} {...props} />;
}

type LinkButtonProps = LinkProps & { variant?: Variant };

/** Link con apariencia de botón (navegación, no acciones). */
export function LinkButton({ variant = 'secondary', className = '', ...props }: LinkButtonProps) {
    return <Link className={buttonClass(variant, typeof className === 'string' ? className : '')} {...props} />;
}
