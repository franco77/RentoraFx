<?php

namespace App\Services\Import;

/** Columnas de cada hoja. La plantilla, las instrucciones y la lectura salen de aquí. */
class PortfolioSheets
{
    private const YES_NO = ['Sí' => true, 'No' => false];

    /**
     * Cada columna: [clave, título, tipo, obligatoria, ayuda, ejemplo, opciones].
     *
     * @return array<string, array{label: string, columns: list<array{key: string, title: string, type: string, required: bool, help: string, example: string, options: array<string, mixed>}>}>
     */
    public static function all(bool $isAdmin): array
    {
        $properties = [
            ['code', 'Código', 'text', true, 'Identificador único que eliges tú.', 'MAD-001'],
            ['name', 'Nombre', 'text', true, 'Cómo reconoces el inmueble.', 'Apartamento Centro'],
            ['type', 'Tipo', 'choice', true, '', 'Apartamento', ['Apartamento' => 'apartment', 'Casa' => 'house', 'Local comercial' => 'commercial', 'Piso' => 'apartment', 'Local' => 'commercial']],
            ['status', 'Estado', 'choice', false, 'Si lo dejas vacío, Disponible. Con un contrato activo pasa a Alquilado.', 'Disponible', ['Disponible' => 'available', 'Alquilado' => 'rented', 'Mantenimiento' => 'maintenance', 'Alquilada' => 'rented']],
            ['address_line', 'Dirección', 'text', true, '', 'Calle Mayor 1, 2.º B'],
            ['city', 'Ciudad', 'text', true, '', 'Madrid'],
            ['region', 'Provincia', 'text', false, '', 'Madrid'],
            ['postal_code', 'Código postal', 'text', false, '', '28001'],
            ['country', 'País', 'text', false, 'Dos letras. Si lo dejas vacío, el de tu empresa.', 'ES'],
            ['bedrooms', 'Habitaciones', 'integer', false, '', '2'],
            ['bathrooms', 'Baños', 'number', false, '', '1'],
            ['area_m2', 'Superficie (m²)', 'number', false, '', '75,5'],
            ['acquisition_cost_minor', 'Coste de adquisición', 'money', false, '', '180000'],
            ['market_value_minor', 'Valor de mercado', 'money', false, '', '210000'],
            ['features', 'Características', 'list', false, 'Separadas por comas.', 'Ascensor, terraza'],
        ];
        if ($isAdmin) {
            $properties[] = ['management_fee_percent', 'Comisión de gestión (%)', 'percent', false, 'Solo el número: 8 significa 8 %.', '8'];
            $properties[] = ['owner_email', 'Correo del propietario', 'email', false, 'Debe tener cuenta en Rentora. Si lo dejas vacío, se asigna a ti.', 'propietario@ejemplo.com'];
        }

        $sheets = [
            'properties' => ['Propiedades', $properties],
            'tenants' => ['Inquilinos', [
                ['name', 'Nombre', 'text', true, '', 'Lucía Pérez'],
                ['email', 'Correo', 'email', true, 'Identifica a la persona y le servirá para entrar.', 'lucia@ejemplo.com'],
                ['phone', 'Teléfono', 'text', false, '', '+34 600 000 000'],
                ['legal_name', 'Razón social', 'text', false, 'Si alquila una empresa.', ''],
                ['billing_address', 'Domicilio fiscal', 'text', false, '', 'Calle Mayor 1, Madrid'],
                ['document_type', 'Tipo de documento', 'text', false, 'El que se use en tu país: DNI, INE, cédula, pasaporte…', 'DNI'],
                ['document_number', 'Número de documento', 'text', false, 'Se guarda cifrado.', '12345678X'],
                ['preferred_channel', 'Canal preferido', 'choice', false, 'Si lo dejas vacío, Email.', 'Email', ['Email' => 'email', 'WhatsApp' => 'whatsapp', 'Teléfono' => 'phone', 'Correo' => 'email']],
                ['emergency_name', 'Contacto de emergencia', 'text', false, '', 'Ana Pérez'],
                ['emergency_phone', 'Teléfono de emergencia', 'text', false, '', '+34 600 000 001'],
                ['notes', 'Notas', 'text', false, '', ''],
            ]],
            'leases' => ['Contratos', [
                ['code', 'Código', 'text', true, 'Identificador único que eliges tú.', 'CTR-001'],
                ['property_code', 'Código de la propiedad', 'text', true, 'El de la hoja Propiedades o el de una que ya exista.', 'MAD-001'],
                ['tenant_email', 'Correo del inquilino', 'email', true, 'El de la hoja Inquilinos o el de uno que ya exista.', 'lucia@ejemplo.com'],
                ['start_date', 'Inicio', 'date', true, 'Día/mes/año.', '01/03/2024'],
                ['end_date', 'Fin', 'date', true, 'Día/mes/año.', '28/02/2027'],
                ['monthly_rent_minor', 'Renta mensual', 'money', true, 'La renta vigente hoy, sin impuestos.', '950'],
                ['deposit_minor', 'Depósito', 'money', false, '', '1900'],
                ['deposit_received', 'Depósito cobrado', 'choice', false, 'Sí, si ya lo tienes. Se registra con la fecha de inicio.', 'Sí', self::YES_NO],
                ['billing_day', 'Día de cobro', 'integer', false, 'Del 1 al 31. Si lo dejas vacío, el 1.', '5'],
                ['tax_rate', 'Impuesto (%)', 'percent', false, 'Solo el número: 21 significa 21 %.', '0'],
                ['tax_profile', 'Perfil de impuestos', 'text', false, 'Nombre de un perfil de Configuración, Fiscalidad. Sustituye al porcentaje.', ''],
                ['late_fee_type', 'Tipo de mora', 'choice', false, 'Si lo dejas vacío, Sin mora.', 'Sin mora', ['Sin mora' => 'none', 'Importe fijo' => 'fixed', 'Porcentaje' => 'percentage']],
                ['late_fee_value', 'Valor de mora', 'number', false, '', ''],
                ['status', 'Estado', 'choice', false, 'Si lo dejas vacío, Activo. Un borrador no genera recibos.', 'Activo', ['Activo' => 'active', 'Borrador' => 'draft']],
                ['billing_starts_on', 'Cobrar desde', 'date', false, 'Primer mes que se cobra en Rentora. Si lo dejas vacío en un contrato ya empezado, el mes actual: los anteriores no generan recibos.', '01/12/2026'],
            ]],
        ];

        return array_map(fn (array $sheet) => [
            'label' => $sheet[0],
            'columns' => array_map(fn (array $column) => array_combine(
                ['key', 'title', 'type', 'required', 'help', 'example', 'options'],
                array_pad($column, 7, []),
            ), $sheet[1]),
        ], $sheets);
    }
}
