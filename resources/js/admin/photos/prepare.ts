/** Lado mayor con que se sube: el servidor guarda hasta 2048 y la miniatura sale de ahí. */
const MAX_SIDE = 2048;
const QUALITY = 0.85;

/**
 * Reduce la foto en el iPad antes de subirla: de ~4 MB a ~400 KB, así sube
 * rápido aun con mala señal. El navegador ya la endereza según la cámara
 * (`imageOrientation: 'from-image'`). Si algo falla, se sube como está y el
 * servidor dice si no la puede usar.
 */
export async function preparePhoto(file: File): Promise<Blob> {
    try {
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(bitmap.width * scale));
        canvas.height = Math.max(1, Math.round(bitmap.height * scale));

        const context = canvas.getContext('2d');

        if (context === null) {
            bitmap.close();

            return file;
        }

        // Fondo blanco: un PNG transparente no queda negro en JPEG.
        context.fillStyle = '#fff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close();

        const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/jpeg', QUALITY));

        return blob ?? file;
    } catch {
        return file;
    }
}

/** Cuándo se tomó, según el archivo; nada si el dato no es creíble (el servidor usa "ahora"). */
export function takenAtOf(file: File, now: number = Date.now()): string | null {
    return file.lastModified > 0 && file.lastModified <= now ? new Date(file.lastModified).toISOString() : null;
}
