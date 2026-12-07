<?php

declare(strict_types=1);

namespace Workshop\Portal\Infrastructure\Http\V1;

use Illuminate\Http\Response;
use Workshop\Portal\Application\PortalAccess;
use Workshop\Portal\Infrastructure\Http\RequirePortalLink;

/**
 * `POST /portal/session`: el portal cambia el token del link por una sesión.
 *
 * El link que recibe el cliente es `/portal#{token}`: lo que va después de
 * `#` el navegador nunca lo manda al servidor, así que el token no queda en
 * los logs del hosting, ni en la URL que Laravel recuerda en la sesión, y la
 * vista previa de WhatsApp no "abre" el link. El portal lo lee, lo borra de
 * la barra de direcciones y lo manda aquí en el cuerpo.
 */
final readonly class PortalSessionController
{
    public function store(PortalSessionRequest $request, PortalAccess $access): Response
    {
        $token = $request->string('token')->toString();
        $link = $request->hasSession() ? $access->open($token) : null;

        if ($link === null) {
            // Quien abre un link que no sirve no debe seguir viendo el trabajo de otro.
            if ($request->hasSession()) {
                $request->session()->forget(RequirePortalLink::SESSION_KEY);
            }

            // Igual si no existe que si se revocó o venció: no se dice cuál.
            throw RequirePortalLink::invalid();
        }

        // Sesión nueva al entrar: nadie puede fijarle al cliente una conocida.
        $request->session()->regenerate();
        $request->session()->put(RequirePortalLink::SESSION_KEY, $link->toString());

        return response()->noContent();
    }
}
