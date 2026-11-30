<?php

namespace App\Modules\ModuleRegistry\Services;

use App\Models\Module;
use App\Models\ModuleField;
use App\Models\ModulePipelineRule;
use Illuminate\Http\UploadedFile;

class PipelineValidationService
{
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
     * Validate a batch of rows against the module's field schema and active pipeline rules.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{valid_count: int, invalid_count: int, errors: array<int, list<string>>}
     */
    public function validateBatch(Module $module, array $rows): array
    {
        $module->loadMissing(['fields', 'pipelineRules']);

        $validCount = 0;
        $invalidCount = 0;
        $errors = [];

        foreach ($rows as $index => $row) {
            $payload = isset($row['payload']) && is_array($row['payload']) ? $row['payload'] : $row;
            $rowErrors = $this->validateRow($module, $payload);

            if ($rowErrors === []) {
                $validCount++;
            } else {
                $invalidCount++;
                $errors[$index] = $rowErrors;
            }
        }

        return [
            'valid_count' => $validCount,
            'invalid_count' => $invalidCount,
            'errors' => $errors,
        ];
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
            $isEmpty = $value === null || $value === '';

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
            default => is_scalar($value)
                ? null
                : "Field '{$field->field_name}' must be text.",
        };
    }

    private function validateRule(ModulePipelineRule $rule, mixed $value): ?string
    {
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
