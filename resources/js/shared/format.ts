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

/** "1 vehículo", "3 vehículos". */
export function plural(count: number, singular: string, pluralForm = `${singular}s`): string {
    return `${count} ${count === 1 ? singular : pluralForm}`;
}
