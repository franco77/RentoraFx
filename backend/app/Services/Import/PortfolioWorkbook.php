<?php

namespace App\Services\Import;

use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Options as ReaderOptions;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Options as WriterOptions;
use OpenSpout\Writer\XLSX\Writer;
use Throwable;
use ZipArchive;

/** Genera la plantilla de Excel y convierte el archivo recibido en datos con su número de fila. */
class PortfolioWorkbook
{
    public const MAX_ROWS = 500;

    private const MAX_SHEET_ROWS = 5000;

    private const MAX_UNZIPPED_BYTES = 100 * 1024 * 1024;

    public function writeTemplate(string $path, bool $isAdmin): void
    {
        $sheets = PortfolioSheets::all($isAdmin);
        $options = new WriterOptions;
        $options->setColumnWidthForRange(26, 1, 20);
        $writer = new Writer($options);
        $writer->openToFile($path);
        $bold = (new Style)->setFontBold();

        $writer->getCurrentSheet()->setName('Instrucciones');
        foreach ([
            'Rellena las hojas Propiedades, Inquilinos y Contratos. Puedes dejar vacías las que no necesites.',
            'Las columnas con * son obligatorias. No cambies los títulos de las columnas.',
            'Lo que ya exista en Rentora, con el mismo código o correo, no se modifica.',
            'Máximo '.self::MAX_ROWS.' filas por hoja.',
            '',
        ] as $line) {
            $writer->addRow(Row::fromValues([$line]));
        }
        $writer->addRow(Row::fromValues(['Hoja', 'Columna', 'Obligatoria', 'Ejemplo', 'Valores admitidos', 'Qué escribir'], $bold));
        foreach ($sheets as $sheet) {
            foreach ($sheet['columns'] as $column) {
                $writer->addRow(Row::fromValues([
                    $sheet['label'], $column['title'], $column['required'] ? 'Sí' : 'No',
                    $column['example'], $this->optionNames($column['options']), $column['help'],
                ]));
            }
        }

        foreach ($sheets as $sheet) {
            $writer->addNewSheetAndMakeItCurrent()->setName($sheet['label']);
            $writer->addRow(Row::fromValues(array_map(fn (array $column) => $column['title'].($column['required'] ? ' *' : ''), $sheet['columns']), $bold));
        }
        $writer->close();
    }

    /**
     * @return array{rows: array<string, list<array{row: int, data: array<string, mixed>}>>, errors: list<array{sheet: string, row: int|null, message: string}>, warnings: list<string>}
     */
    public function read(string $path, bool $isAdmin): array
    {
        $this->ensureReasonableSize($path);
        $specs = PortfolioSheets::all($isAdmin);
        $result = ['rows' => array_fill_keys(array_keys($specs), []), 'errors' => [], 'warnings' => []];
        $found = [];

        $options = new ReaderOptions;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);
        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($specs as $key => $spec) {
                    if (! isset($found[$key]) && $this->normalize($sheet->getName()) === $this->normalize($spec['label'])) {
                        $found[$key] = true;
                        $this->readSheet($sheet->getRowIterator(), $key, $spec, $result);
                    }
                }
            }
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages(['file' => 'No se pudo leer el archivo. Guárdalo en Excel como «Libro de Excel (.xlsx)» e inténtalo otra vez.']);
        } finally {
            $reader->close();
        }
        if ($found === []) {
            throw ValidationException::withMessages(['file' => 'El archivo no tiene las hojas Propiedades, Inquilinos o Contratos. Usa la plantilla.']);
        }

        return $result;
    }

    private function readSheet(iterable $rows, string $key, array $spec, array &$result): void
    {
        $columns = null;
        $number = 0;
        foreach ($rows as $row) {
            $number++;
            // Excel puede declarar miles de filas con formato y sin datos.
            if ($number > self::MAX_SHEET_ROWS) {
                break;
            }
            $values = array_map($this->cellValue(...), $row->getCells());
            if (array_filter($values, fn (mixed $value) => $value !== null) === []) {
                continue;
            }
            if ($columns === null) {
                $columns = $this->matchColumns($values, $spec, $result);
                if ($columns === null) {
                    return;
                }

                continue;
            }
            if (count($result['rows'][$key]) >= self::MAX_ROWS) {
                $result['errors'][] = ['sheet' => $spec['label'], 'row' => null, 'message' => 'La hoja supera las '.self::MAX_ROWS.' filas. Divide los datos en varios archivos.'];

                return;
            }

            $data = ['_failed' => []];
            foreach ($columns as $index => $column) {
                try {
                    $data[$column['key']] = $this->convert($values[$index] ?? null, $column);
                } catch (InvalidArgumentException $exception) {
                    $data[$column['key']] = null;
                    $data['_failed'][] = $column['key'];
                    $result['errors'][] = ['sheet' => $spec['label'], 'row' => $number, 'message' => "{$column['title']}: {$exception->getMessage()}"];
                }
            }
            $result['rows'][$key][] = ['row' => $number, 'data' => $data];
        }
    }

    /** @return array<int, array>|null */
    private function matchColumns(array $titles, array $spec, array &$result): ?array
    {
        $byTitle = collect($spec['columns'])->keyBy(fn (array $column) => $this->normalize($column['title']));
        $columns = [];
        foreach ($titles as $index => $title) {
            if ($title === null) {
                continue;
            }
            $text = $this->text($title);
            $column = $byTitle->get($this->normalize($text));
            if (! $column) {
                $result['warnings'][] = "{$spec['label']}: la columna «".Str::limit($text, 40).'» no se reconoce y se ignora.';
            } elseif (in_array($column, $columns, true)) {
                $result['errors'][] = ['sheet' => $spec['label'], 'row' => null, 'message' => "La columna «{$column['title']}» está repetida."];

                return null;
            } else {
                $columns[$index] = $column;
            }
        }
        $missing = collect($spec['columns'])->where('required', true)->reject(fn (array $column) => in_array($column, $columns, true))->pluck('title');
        if ($missing->isNotEmpty()) {
            $result['errors'][] = ['sheet' => $spec['label'], 'row' => null, 'message' => 'Faltan columnas obligatorias: '.$missing->join(', ').'.'];

            return null;
        }

        return $columns;
    }

    private function cellValue(Cell $cell): mixed
    {
        $value = $cell instanceof FormulaCell ? $cell->getComputedValue() : $cell->getValue();
        if (is_string($value)) {
            // Incluye los espacios duros que aparecen al copiar desde una web.
            $value = preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', $value);
        }

        return $value === '' ? null : $value;
    }

    private function convert(mixed $value, array $column): mixed
    {
        if ($value === null) {
            return null;
        }

        return match ($column['type']) {
            'money' => (int) round($this->number($value) * 100),
            'number' => $this->number($value),
            'percent' => $this->percent($value),
            'integer' => $this->integer($value),
            'date' => $this->date($value),
            'choice' => $this->choice($value, $column['options']),
            'email' => mb_strtolower($this->text($value)),
            'list' => array_values(array_filter(array_map('trim', explode(',', $this->text($value))), fn (string $item) => $item !== '')),
            default => $this->text($value),
        };
    }

    /** Excel guarda como número los códigos y teléfonos hechos solo de cifras. */
    private function text(mixed $value): string
    {
        return match (true) {
            $value instanceof DateTimeInterface => $value->format('d/m/Y'),
            is_float($value) => floor($value) === $value && abs($value) < 1e15 ? number_format($value, 0, '', '') : (string) $value,
            is_bool($value) => $value ? 'Sí' : 'No',
            is_scalar($value) => (string) $value,
            default => throw new InvalidArgumentException('el valor no es válido.'),
        };
    }

    private function number(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        $text = (string) preg_replace('/[\s\x{00A0}€$%]|EUR|USD/u', '', $this->text($value));
        // «1.150» o «1,150» pueden ser mil ciento cincuenta o poco más de uno: mejor preguntar que equivocarse.
        if (preg_match('/^-?[1-9]\d{0,2}[.,]\d{3}$/', $text)) {
            throw new InvalidArgumentException("«{$text}» es ambiguo. Escribe la cantidad sin separador de miles.");
        }
        $plain = match (true) {
            // 1.150,50
            (bool) preg_match('/^-?\d{1,3}(\.\d{3})+,\d+$/', $text) => str_replace(['.', ','], ['', '.'], $text),
            // 1,150.50
            (bool) preg_match('/^-?\d{1,3}(,\d{3})+\.\d+$/', $text) => str_replace(',', '', $text),
            // 1.150.000 o 1,150,000
            (bool) preg_match('/^-?\d{1,3}([.,])\d{3}(\1\d{3})+$/', $text) => str_replace(['.', ','], '', $text),
            default => str_replace(',', '.', $text),
        };
        if (! preg_match('/^-?\d{1,12}(\.\d+)?$/', $plain)) {
            throw new InvalidArgumentException('«'.Str::limit($text, 30).'» no es un número válido.');
        }

        return (float) $plain;
    }

    private function percent(mixed $value): float
    {
        $number = $this->number($value);
        // Una celda con formato de porcentaje guarda 21 % como 0,21.
        if ($number > 0 && $number < 1 && ! is_string($value)) {
            throw new InvalidArgumentException('escribe solo el número, sin formato de porcentaje. Por ejemplo, 21.');
        }

        return $number;
    }

    private function integer(mixed $value): int
    {
        $number = $this->number($value);
        if (floor($number) !== $number) {
            throw new InvalidArgumentException('debe ser un número entero.');
        }

        return (int) $number;
    }

    private function date(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        // Una fecha en una celda con formato General llega como número de días desde 1900.
        if ((is_int($value) || is_float($value)) && $value >= 20000 && $value < 80000) {
            return (new DateTimeImmutable('1899-12-30'))->modify('+'.(int) $value.' days')->format('Y-m-d');
        }
        $text = $this->text($value);
        foreach (['!d/m/Y', '!d-m-Y', '!Y-m-d'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $text);
            $problems = DateTimeImmutable::getLastErrors();
            // Sin esto, 31/02/2026 se convertiría en marzo y 1/3/24 en el año 24.
            if ($date && (! $problems || $problems['warning_count'] + $problems['error_count'] === 0) && (int) $date->format('Y') >= 1900) {
                return $date->format('Y-m-d');
            }
        }
        throw new InvalidArgumentException('«'.Str::limit($text, 30).'» no es una fecha válida. Escribe día/mes/año, con el año completo.');
    }

    private function choice(mixed $value, array $options): mixed
    {
        $text = $this->text($value);
        foreach ($options as $label => $option) {
            if ($this->normalize($label) === $this->normalize($text)) {
                return $option;
            }
        }
        throw new InvalidArgumentException('«'.Str::limit($text, 30).'» no se admite. Usa: '.$this->optionNames($options).'.');
    }

    /** Los sinónimos que también se aceptan no se listan: basta un nombre por valor. */
    private function optionNames(array $options): string
    {
        return collect($options)->uniqueStrict()->keys()->join(', ');
    }

    private function normalize(string $text): string
    {
        return (string) preg_replace('/[^a-z0-9%]+/', '', Str::lower(Str::ascii($text)));
    }

    private function ensureReasonableSize(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['file' => 'El archivo no es un libro de Excel (.xlsx) válido.']);
        }
        $bytes = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $bytes += $zip->statIndex($index)['size'] ?? 0;
        }
        $zip->close();
        if ($bytes > self::MAX_UNZIPPED_BYTES) {
            throw ValidationException::withMessages(['file' => 'El archivo contiene demasiados datos.']);
        }
    }
}
