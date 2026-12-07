import { todayIso } from './format';

/**
 * ¿Ya pasó la vigencia ("2026-12-05" vale todo ese día)? El servidor lo
 * decide con la fecha del taller (409 QUOTE_LOCKED); aquí se usa la del
 * dispositivo solo para no ofrecer lo que el servidor va a rechazar.
 */
export function isPastValidity(validUntil: string | null, today: string = todayIso()): boolean {
    return validUntil !== null && validUntil < today;
}
