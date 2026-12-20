<?php

namespace App\Modules\ModuleRegistry\Services;

use App\Models\Module;
use App\Models\ModuleField;
use App\Models\ModulePipelineRule;
use Illuminate\Http\UploadedFile;

class PipelineValidationService
{
    public function __construct(private RecordCleaningService $cleaner) {}

    /**
     * Parse a CSV file into an array of associative row payloads.
     *
     * @return list<array<string, mixed>>
     */
    public function parseCsv(UploadedFile $file): array
    {
        $handle = fopen($file->getRealPath(), 'rb');
        if ($handle === false) {
            return [];
        }

        $headers = fgetcsv($handle);
        if ($headers === false) {
            fclose($handle);

            return [];
        }

        // Excel's "CSV UTF-8" format starts with an invisible marker that would break the first column name.
        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
        $headers = array_map(static fn ($h) => trim((string) $h), $headers);
        $rows = [];

        while (($line = fgetcsv($handle)) !== false) {
            if ($line === [null] || count($line) === 0) {
                continue;
            }

            $row = [];
            foreach ($headers as $index => $header) {
                if ($header === '') {
                    continue;
                }
                $row[$header] = $line[$index] ?? null;
            }
            $rows[] = $row;
        }

        fclose($handle);

        return $rows;
    }

    /**
     * Clean every row, drop exact duplicates, then validate against the module's
     * field schema and active pipeline rules. Nothing is saved.
     *
     * Row numbers count from 1 and do not include the CSV header.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{
     *     valid_count: int,
     *     invalid_count: int,
     *     duplicate_count: int,
     *     valid_rows: list<array<string, mixed>>,
     *     errors: list<array{row: int, errors: list<string>, data: array<string, mixed>}>
     * }
     */
    public function validateBatch(Module $module, array $rows): array
    {
        $module->loadMissing(['fields', 'pipelineRules']);

        $validRows = [];
        $errors = [];
        $seen = [];
        $duplicates = 0;
        $dealRows = [];
        $archivedDeals = $module->creates_deals
            ? $module->records()->where('status', 'archived')->whereNotNull('external_id')->pluck('external_id')->flip()
            : collect();

        foreach (array_values($rows) as $index => $row) {
            $isWrapped = isset($row['payload']) && is_array($row['payload']);
            $original = $isWrapped ? $row['payload'] : $row;
            $payload = $this->cleaner->clean($module, $original);
            $cleaned = $isWrapped ? ['payload' => $payload] + $row : $payload;

            $isBlank = array_filter($payload, static fn ($value) => $value !== null && $value !== '') === [];
            $rowErrors = $isBlank
                ? ['The row is empty.']
                : [...$this->validateRow($module, $payload), ...$this->unclearDates($module, $payload)];

            if ($rowErrors !== []) {
                $errors[] = ['row' => $index + 1, 'errors' => $rowErrors, 'data' => $original];

                continue;
            }

            $fingerprint = hash('xxh128', serialize($cleaned));

            if (isset($seen[$fingerprint])) {
                $duplicates++;

                continue;
            }

            $seen[$fingerprint] = true;

            $dealId = $module->dealId($payload);
            if ($dealId !== null) {
                $repeated = match (true) {
                    isset($dealRows[$dealId]) => "Deal id {$dealId} is already on row {$dealRows[$dealId]}.",
                    $archivedDeals->has($dealId) => "Deal id {$dealId} is archived in this module.",
                    default => null,
                };
                if ($repeated !== null) {
                    $errors[] = ['row' => $index + 1, 'errors' => [$repeated], 'data' => $original];

                    continue;
                }
                $dealRows[$dealId] = $index + 1;
            }

            $validRows[] = $cleaned;
        }

        return [
            'valid_count' => count($validRows),
            'invalid_count' => count($errors),
            'duplicate_count' => $duplicates,
            'valid_rows' => $validRows,
            'errors' => $errors,
        ];
    }

    /**
     * Dates PHP can read but the cleaner could not, such as 12/25/2026. Guessing
     * would mix day-first and month-first dates in one file.
     *
     * @param  array<string, mixed>  $payload
     * @return list<string>
     */
    private function unclearDates(Module $module, array $payload): array
    {
        return $module->fields
            ->where('field_type', 'date')
            ->pluck('field_name')
            ->filter(fn (string $name) => is_string($payload[$name] ?? null)
                && strtotime($payload[$name]) !== false
                && ! preg_match('/^\d{4}-\d{2}-\d{2}/', $payload[$name]))
            ->map(fn (string $name) => "Field '{$name}' has an unclear date. Use YYYY-MM-DD or DD/MM/YYYY.")
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<string>
     */
    public function validateRow(Module $module, array $payload): array
    {
        $errors = [];

        foreach ($module->fields as $field) {
            $value = $payload[$field->field_name] ?? null;
            $isEmpty = $value === null || $value === '' || $value === [];

            if ($field->is_required && $isEmpty) {
                $errors[] = "Field '{$field->field_name}' is required.";

                continue;
            }

            if ($isEmpty) {
                continue;
            }

            $typeError = $this->validateFieldType($field, $value);
            if ($typeError !== null) {
                $errors[] = $typeError;
            }
        }

        if (mb_strlen((string) $module->dealId($payload)) > 50) {
            $errors[] = 'The deal id is longer than 50 characters.';
        }

        foreach ($module->pipelineRules->where('is_active', true) as $rule) {
            $ruleError = $this->validateRule($rule, $payload[$rule->field_name] ?? null);
            if ($ruleError !== null) {
                $errors[] = $ruleError;
            }
        }

        return $errors;
    }

    private function validateFieldType(ModuleField $field, mixed $value): ?string
    {
        return match ($field->field_type) {
            'int' => filter_var($value, FILTER_VALIDATE_INT) !== false
                ? null
                : "Field '{$field->field_name}' must be an integer.",
            'amount' => is_numeric($value)
                ? null
                : "Field '{$field->field_name}' must be a numeric amount.",
            'date' => strtotime((string) $value) !== false
                ? null
                : "Field '{$field->field_name}' must be a valid date.",
            'status' => in_array((string) $value, array_map('strval', $field->enum_options ?? []), true)
                ? null
                : "Field '{$field->field_name}' must be one of: ".implode(', ', $field->enum_options ?? []).'.',
            'items' => ItemList::isValid($value)
                ? null
                : "Field '{$field->field_name}' must list items like: 2 x Product name @ 150.25; 1 x Other product @ 10",
            default => is_scalar($value)
                ? null
                : "Field '{$field->field_name}' must be text.",
        };
    }

    private function validateRule(ModulePipelineRule $rule, mixed $value): ?string
    {
        // Rules on an item list check it as text, the way a CSV shows it.
        if (is_array($value)) {
            $value = ItemList::isValid($value) ? ItemList::text($value) : json_encode($value);
        }
        $isEmpty = $value === null || $value === '';

        if ($rule->rule_type === 'required') {
            return $isEmpty ? ($rule->error_message ?: "Field '{$rule->field_name}' is required by pipeline rule.") : null;
        }

        if ($isEmpty) {
            return null;
        }

        $passed = match ($rule->rule_type) {
            'min' => is_numeric($value) && (float) $value >= (float) $rule->rule_value,
            'max' => is_numeric($value) && (float) $value <= (float) $rule->rule_value,
            'regex' => @preg_match((string) $rule->rule_value, (string) $value) === 1,
            'in' => in_array(
                (string) $value,
                array_map('trim', explode(',', (string) $rule->rule_value)),
                true
            ),
            default => true,
        };

        return $passed
            ? null
            : ($rule->error_message ?: "Field '{$rule->field_name}' failed '{$rule->rule_type}' pipeline rule.");
    }
}
