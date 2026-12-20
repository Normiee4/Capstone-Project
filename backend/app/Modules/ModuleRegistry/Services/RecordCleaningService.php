<?php

namespace App\Modules\ModuleRegistry\Services;

use App\Models\Module;
use Illuminate\Support\Str;

/**
 * Repairs the format of imported values. A value that cannot be repaired with
 * certainty is returned as it was, so validation rejects it with a reason.
 */
class RecordCleaningService
{
    private const BLANKS = ['', 'n/a', 'na', 'null', 'none', 'nan', '-', '--'];

    /** Slash dates are read day first. */
    private const DATE_FORMATS = ['Y-m-d', 'd/m/Y', 'M d, Y', 'd-M-y', 'd-M-Y'];

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function clean(Module $module, array $payload): array
    {
        $fields = $module->fields->keyBy('field_name');

        foreach ($payload as $name => $value) {
            if (! is_string($value)) {
                continue;
            }

            $value = $this->tidy($value);
            $field = $fields->get($name);
            $options = $field?->field_type === 'status' ? array_map('strval', $field->enum_options ?? []) : [];

            $payload[$name] = match (true) {
                in_array($value, $options, true) => $value,
                in_array(Str::lower($value), self::BLANKS, true) => null,
                default => match ($field?->field_type) {
                    'int' => $this->integer($value),
                    'amount' => $this->amount($value),
                    'date' => $this->date($value),
                    'status' => $this->option($value, $options),
                    'items' => ItemList::parse($value) ?? $value,
                    default => $value,
                },
            };
        }

        return $payload;
    }

    private function tidy(string $value): string
    {
        // Excel's plain "CSV" format saves as Windows-1252, not UTF-8.
        if (! mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
        }

        return trim(preg_replace('/[^\S\r\n]+/u', ' ', $value));
    }

    private function integer(string $value): int|string
    {
        $number = $this->withoutThousands($value);

        return preg_match('/^([+-]?\d{1,18})(\.0+)?$/', $number, $match) ? (int) $match[1] : $value;
    }

    private function amount(string $value): float|string
    {
        $number = $this->withoutThousands(preg_replace('/^(-?)\s*(?:₱|PHP|P)\s*/iu', '$1', $value));

        return is_numeric($number) ? (float) $number : $value;
    }

    /** Only removes commas that group thousands, so "1,50" is not read as 150. */
    private function withoutThousands(string $value): string
    {
        return preg_match('/^[+-]?\d{1,3}(,\d{3})+(\.\d+)?$/', $value) ? str_replace(',', '', $value) : $value;
    }

    private function date(string $value): string
    {
        foreach (self::DATE_FORMATS as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $value);

            // PHP rolls 31/02 over to March with a warning, and reads "26" as the year 26.
            if ($date && ! \DateTimeImmutable::getLastErrors() && (int) $date->format('Y') >= 1000) {
                return $date->format('Y-m-d');
            }
        }

        return $value;
    }

    /**
     * Fixes casing, spacing, one wrong letter or swapped letters. Looser matching
     * would turn "Unpaid" into "Paid".
     *
     * @param  list<string>  $options
     */
    private function option(string $value, array $options): string
    {
        $key = fn (string $text): string => preg_replace('/\s+/u', '', Str::lower($text));
        $letters = fn (string $text): string => json_encode(count_chars($text, 1));
        $typed = $key($value);

        $exact = array_values(array_filter($options, fn (string $option) => $key($option) === $typed));

        if ($exact !== []) {
            return count($exact) === 1 ? $exact[0] : $value;
        }

        if (strlen($typed) < 4 || preg_match('/\d/', $typed)) {
            return $value;
        }

        $close = array_values(array_filter(
            $options,
            fn (string $option) => levenshtein($key($option), $typed) <= 1 || $letters($key($option)) === $letters($typed),
        ));

        return count($close) === 1 ? $close[0] : $value;
    }
}
