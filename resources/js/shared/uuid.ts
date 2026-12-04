/**
 * UUID v7 (RFC 9562): 48 bits de tiempo en milisegundos + aleatorio. Los
 * genera el iPad para dar de alta con PUT: si la red repite la petición, no
 * se duplica el registro, y en la base quedan ordenados por fecha como los
 * que genera el servidor.
 */
export function uuidv7(now: number = Date.now()): string {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    let time = BigInt(now);

    for (let index = 5; index >= 0; index--) {
        bytes[index] = Number(time & 0xffn);
        time >>= 8n;
    }

    bytes[6] = ((bytes[6] ?? 0) & 0x0f) | 0x70; // versión 7
    bytes[8] = ((bytes[8] ?? 0) & 0x3f) | 0x80; // variante RFC 9562

    const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');

    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}
