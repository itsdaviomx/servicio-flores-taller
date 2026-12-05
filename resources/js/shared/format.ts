/** Formatos para mostrar datos en la interfaz (es-MX). */

/** "2221234567" → "222 123 4567". */
export function formatPhone(digits: string): string {
    return /^\d{10}$/.test(digits) ? `${digits.slice(0, 3)} ${digits.slice(3, 6)} ${digits.slice(6)}` : digits;
}

/** Link de WhatsApp (wa.me) para un teléfono mexicano de 10 dígitos. */
export function whatsappUrl(digits: string): string {
    return `https://wa.me/52${digits}`;
}

const dateFormat = new Intl.DateTimeFormat('es-MX', { dateStyle: 'medium' });

export function formatDate(iso: string): string {
    return dateFormat.format(new Date(iso));
}

const dateTimeFormat = new Intl.DateTimeFormat('es-MX', { dateStyle: 'medium', timeStyle: 'short' });

/** Un instante de la API (ISO 8601 en UTC) en la hora del dispositivo: "5 dic 2026, 10:30 a.m.". */
export function formatDateTime(iso: string): string {
    return dateTimeFormat.format(new Date(iso));
}

// Una fecha sin hora ("2026-12-04") se interpreta en UTC: en México, `new
// Date('2026-12-04')` es el 3 por la noche.
const calendarFormat = new Intl.DateTimeFormat('es-MX', { dateStyle: 'medium', timeZone: 'UTC' });

/** "2026-12-04" → "4 dic 2026". */
export function formatCalendarDate(date: string): string {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(date);

    if (match === null) {
        return date;
    }

    const [, year, month, day] = match.map(Number);

    return calendarFormat.format(new Date(Date.UTC(year ?? 0, (month ?? 1) - 1, day ?? 1)));
}

/** Hoy en el dispositivo, como "AAAA-MM-DD" (el valor de un `<input type="date">`). */
export function todayIso(now: Date = new Date()): string {
    const pad = (value: number) => String(value).padStart(2, '0');

    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}

/** "1 vehículo", "3 vehículos". */
export function plural(count: number, singular: string, pluralForm = `${singular}s`): string {
    return `${count} ${count === 1 ? singular : pluralForm}`;
}

/**
 * Importe decimal de la API ("1250.00") → "$1,250.00". Se agrupa el texto,
 * sin pasar por float: el dinero nunca se redondea en el navegador.
 */
export function formatMoney(amount: string): string {
    const match = /^(-?)(\d+)(?:\.(\d{1,2}))?$/.exec(amount);

    if (match === null) {
        return amount;
    }

    const [, sign = '', whole = '', cents = ''] = match;

    return `${sign}$${whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',')}.${cents.padEnd(2, '0')}`;
}

/** Lo capturado ("$1,250.50") → importe para la API ("1250.50"); el servidor lo valida. */
export function moneyInput(text: string): string {
    return text.replace(/[\s$,]/g, '');
}
