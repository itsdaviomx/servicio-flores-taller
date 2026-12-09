/**
 * Base local de la captura en campo (docs/arquitectura.md, "Captura en
 * campo"): lo capturado sin conexión hasta que se sube, y una copia del
 * catálogo para cotizar sin señal. IndexedDB porque sobrevive a cerrar la
 * app y guarda las fotos.
 *
 * Cada operación es una transacción con callbacks, sin `await` adentro:
 * Safari cierra la transacción si se espera otra promesa a la mitad.
 */

const NAME = 'taller-campo';
const VERSION = 1;

export type StoreName = 'captures' | 'photos' | 'catalog';

let opening: Promise<IDBDatabase> | null = null;

function openDatabase(): Promise<IDBDatabase> {
    opening ??= new Promise<IDBDatabase>((resolve, reject) => {
        const request = indexedDB.open(NAME, VERSION);

        request.onupgradeneeded = () => {
            const db = request.result;
            db.createObjectStore('captures', { keyPath: 'id' });
            db.createObjectStore('photos', { keyPath: 'id' }).createIndex('captureId', 'captureId');
            db.createObjectStore('catalog');
        };
        request.onsuccess = () => {
            const db = request.result;
            // Otra pestaña abrió una versión nueva de la base: esta se cierra para no bloquearla.
            db.onversionchange = () => {
                db.close();
                opening = null;
            };
            resolve(db);
        };
        request.onerror = () => {
            opening = null;
            reject(request.error ?? new Error('No se pudo abrir la base del iPad.'));
        };
    });

    return opening;
}

/**
 * Una transacción: `run` hace las peticiones y su resultado se entrega
 * cuando la transacción termina (si falla o se aborta, nada se guarda).
 */
export async function transaction<T>(
    stores: StoreName | StoreName[],
    mode: IDBTransactionMode,
    run: (tx: IDBTransaction, finish: (value: T) => void) => void,
): Promise<T> {
    const db = await openDatabase();

    return new Promise<T>((resolve, reject) => {
        const tx = db.transaction(stores, mode);
        let result: T | undefined;
        let finished = false;

        tx.oncomplete = () => (finished ? resolve(result as T) : reject(new Error('La transacción terminó sin resultado.')));
        tx.onerror = () => reject(tx.error ?? new Error('No se pudo guardar en el iPad.'));
        tx.onabort = () => reject(tx.error ?? new Error('No se pudo guardar en el iPad.'));

        run(tx, (value) => {
            result = value;
            finished = true;
        });
    });
}

/** Un registro por llave, o undefined. */
export function getRecord<T>(store: StoreName, key: IDBValidKey): Promise<T | undefined> {
    return transaction<T | undefined>(store, 'readonly', (tx, finish) => {
        const request = tx.objectStore(store).get(key);
        request.onsuccess = () => finish(request.result as T | undefined);
    });
}

/** Todos los registros del almacén (o los de un índice con ese valor). */
export function getAll<T>(store: StoreName, index?: { name: string; value: IDBValidKey }): Promise<T[]> {
    return transaction<T[]>(store, 'readonly', (tx, finish) => {
        const source = index === undefined ? tx.objectStore(store) : tx.objectStore(store).index(index.name);
        const request = index === undefined ? source.getAll() : source.getAll(index.value);
        request.onsuccess = () => finish(request.result as T[]);
    });
}

export function putRecord(store: StoreName, value: unknown, key?: IDBValidKey): Promise<void> {
    return transaction<void>(store, 'readwrite', (tx, finish) => {
        tx.objectStore(store).put(value, key);
        finish(undefined);
    });
}

/**
 * Lee, cambia y guarda en la misma transacción: dos cambios a la vez (la
 * sincronización y el formulario) no se pisan. `change` devuelve el registro
 * nuevo, o undefined para dejarlo como estaba.
 */
export function updateRecord<T>(store: StoreName, key: IDBValidKey, change: (current: T) => T | undefined): Promise<T | undefined> {
    return transaction<T | undefined>(store, 'readwrite', (tx, finish) => {
        const objects = tx.objectStore(store);
        const request = objects.get(key);

        request.onsuccess = () => {
            const current = request.result as T | undefined;
            const next = current === undefined ? undefined : change(current);

            if (next !== undefined) {
                objects.put(next);
            }

            finish(next ?? current);
        };
    });
}
