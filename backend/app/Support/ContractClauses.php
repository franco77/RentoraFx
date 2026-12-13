<?php

namespace App\Support;

/** Texto inicial del contrato y variables que admite cualquier plantilla. */
class ContractClauses
{
    public const TITLE = 'Contrato de arrendamiento';

    public const VARIABLES = [
        'arrendador' => 'Nombre o razón social del arrendador',
        'id_arrendador' => 'Identificación fiscal del arrendador',
        'domicilio_arrendador' => 'Domicilio del arrendador',
        'inquilino' => 'Nombre o razón social del inquilino',
        'id_inquilino' => 'Documento del inquilino',
        'domicilio_inquilino' => 'Domicilio del inquilino',
        'fiadores' => 'Nombre e identificación de los fiadores',
        'propiedad' => 'Nombre de la propiedad',
        'direccion' => 'Dirección completa de la propiedad',
        'ciudad' => 'Ciudad de la propiedad',
        'pais' => 'País de la propiedad',
        'inicio' => 'Fecha de inicio',
        'fin' => 'Fecha de fin',
        'renta' => 'Renta mensual inicial',
        'deposito' => 'Depósito',
        'moneda' => 'Moneda',
        'dia_cobro' => 'Día de cobro',
        'impuestos' => 'Impuestos y retenciones del contrato',
        'mora' => 'Recargo por mora',
        'preaviso' => 'Días de preaviso',
    ];

    /** @return list<array{title: string, body: string}> */
    public static function defaults(): array
    {
        return [
            ['title' => 'Objeto y destino', 'body' => 'El arrendador entrega al inquilino el uso de la propiedad identificada en este contrato. Su destino será residencial o el expresamente autorizado por escrito, quedando prohibida la cesión o el subarriendo sin consentimiento previo.'],
            ['title' => 'Duración', 'body' => 'El contrato tendrá vigencia desde el {{inicio}} hasta el {{fin}}. Cualquier prórroga, renovación o terminación anticipada deberá formalizarse conforme al plazo de aviso y la normativa aplicable.'],
            ['title' => 'Renta y forma de pago', 'body' => 'La renta mensual es de {{renta}} y deberá abonarse antes o durante el día {{dia_cobro}} de cada mes mediante uno de los métodos habilitados por la organización. El sistema emitirá el recibo correspondiente.'],
            ['title' => 'Depósito y garantías', 'body' => 'El depósito registrado asciende a {{deposito}}. Su devolución se realizará al finalizar la relación contractual, una vez comprobado el estado de la propiedad y descontadas, cuando proceda, las obligaciones pendientes debidamente justificadas.'],
            ['title' => 'Conservación y mantenimiento', 'body' => 'El inquilino se compromete a conservar la propiedad con diligencia y comunicar cualquier incidencia mediante los canales del sistema. El arrendador atenderá las reparaciones que legal o contractualmente le correspondan.'],
            ['title' => 'Servicios, gastos e impuestos', 'body' => 'Los consumos individualizables y servicios contratados por el inquilino serán de su responsabilidad. Impuestos y retenciones aplicables a la renta: {{impuestos}}.'],
            ['title' => 'Incumplimiento y mora', 'body' => 'El impago o incumplimiento de obligaciones podrá dar lugar a las acciones previstas en este contrato y en la legislación aplicable. Penalización configurada: {{mora}}.'],
            ['title' => 'Comunicaciones', 'body' => 'Las partes aceptan como válidas las comunicaciones enviadas a los datos registrados y el historial del portal, sin perjuicio de los requisitos formales exigidos por la normativa para determinadas notificaciones.'],
        ];
    }

    /** Se añade al texto inicial cuando el contrato tiene fiadores. Las plantillas propias escriben la suya. */
    public static function guarantee(): array
    {
        return ['title' => 'Fianza personal', 'body' => 'Responde ante el arrendador del cumplimiento de las obligaciones de pago del inquilino derivadas de este contrato, con el alcance y los límites que establezca la legislación aplicable: {{fiadores}}.'];
    }

    /** @return list<string> Variables escritas en el texto que no existen. */
    public static function unknownVariables(string $text): array
    {
        preg_match_all('/\{\{\s*(.*?)\s*\}\}/su', $text, $matches);

        return array_values(array_unique(array_filter($matches[1], fn (string $name) => ! isset(self::VARIABLES[$name]))));
    }

    public static function fill(string $text, array $values): string
    {
        return (string) preg_replace_callback('/\{\{\s*(\w+)\s*\}\}/u', fn (array $match) => $values[$match[1]] ?? $match[0], $text);
    }
}
