/**
 * Portal del cliente: pensado primero para celular, que es donde abrirá el
 * link de WhatsApp. En pantallas grandes se centra con un ancho máximo.
 */
export function PortalApp() {
    return (
        <main className="mx-auto min-h-dvh max-w-xl bg-white px-4 py-6 text-slate-900">
            <h1 className="text-xl font-semibold">Estado de tu vehículo</h1>
            <p className="mt-2 text-slate-600">
                Aquí verás la etapa del trabajo, la fecha estimada de entrega y tu cotización.
            </p>
        </main>
    );
}
