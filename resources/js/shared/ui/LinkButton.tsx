import { Link, type LinkProps } from 'react-router';

import { buttonClass, type Variant } from './Button';

// Aparte de Button.tsx: el portal usa los botones pero no el router, y así
// no lo descarga.

type LinkButtonProps = LinkProps & { variant?: Variant };

/** Link con apariencia de botón (navegación, no acciones). */
export function LinkButton({ variant = 'secondary', className = '', ...props }: LinkButtonProps) {
    return <Link className={buttonClass(variant, typeof className === 'string' ? className : '')} {...props} />;
}
