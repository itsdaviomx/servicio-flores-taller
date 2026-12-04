import type { Option } from '@/shared/ui/fields';

/** Catálogo c_RegimenFiscal del SAT (CFDI 4.0). */
export const TAX_REGIMES: readonly Option[] = [
    ['601', 'General de Ley Personas Morales'],
    ['603', 'Personas Morales con Fines no Lucrativos'],
    ['605', 'Sueldos y Salarios e Ingresos Asimilados a Salarios'],
    ['606', 'Arrendamiento'],
    ['607', 'Régimen de Enajenación o Adquisición de Bienes'],
    ['608', 'Demás ingresos'],
    ['610', 'Residentes en el Extranjero sin Establecimiento Permanente en México'],
    ['611', 'Ingresos por Dividendos (socios y accionistas)'],
    ['612', 'Personas Físicas con Actividades Empresariales y Profesionales'],
    ['614', 'Ingresos por intereses'],
    ['615', 'Régimen de los ingresos por obtención de premios'],
    ['616', 'Sin obligaciones fiscales'],
    ['620', 'Sociedades Cooperativas de Producción que optan por diferir sus ingresos'],
    ['621', 'Incorporación Fiscal'],
    ['622', 'Actividades Agrícolas, Ganaderas, Silvícolas y Pesqueras'],
    ['623', 'Opcional para Grupos de Sociedades'],
    ['624', 'Coordinados'],
    ['625', 'Actividades Empresariales con ingresos a través de Plataformas Tecnológicas'],
    ['626', 'Régimen Simplificado de Confianza'],
].map(([value, label]) => ({ value: value ?? '', label: `${value} · ${label}` }));

/** Usos de CFDI más comunes para servicios a vehículos (catálogo c_UsoCFDI). */
export const CFDI_USES: readonly Option[] = [
    ['G03', 'Gastos en general'],
    ['G01', 'Adquisición de mercancías'],
    ['G02', 'Devoluciones, descuentos o bonificaciones'],
    ['I03', 'Equipo de transporte'],
    ['S01', 'Sin efectos fiscales'],
].map(([value, label]) => ({ value: value ?? '', label: `${value} · ${label}` }));

/** Sugerencias de marca: se puede escribir cualquier otra. */
export const CAR_MAKES = [
    'Audi', 'BMW', 'BYD', 'Chevrolet', 'Chirey', 'Dodge', 'Fiat', 'Ford', 'GMC', 'Honda', 'Hyundai',
    'JAC', 'Jeep', 'Kia', 'Mazda', 'Mercedes-Benz', 'MG', 'Mitsubishi', 'Nissan', 'Peugeot', 'RAM',
    'Renault', 'Seat', 'Suzuki', 'Toyota', 'Volkswagen', 'Volvo',
] as const;
