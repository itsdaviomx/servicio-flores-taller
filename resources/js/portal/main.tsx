import '../../css/app.css';

import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';

import { PortalApp } from './PortalApp';

const root = document.getElementById('app');

if (root === null) {
    throw new Error('No se encontró el contenedor #app.');
}

createRoot(root).render(
    <StrictMode>
        <PortalApp />
    </StrictMode>,
);
