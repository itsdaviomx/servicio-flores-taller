import '../../css/app.css';

import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';

import { App } from './App';

const root = document.getElementById('app');

if (root === null) {
    throw new Error('No se encontró el contenedor #app.');
}

createRoot(root).render(
    <StrictMode>
        <App />
    </StrictMode>,
);
