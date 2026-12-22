<?php

namespace Modules\UniOpsCommunicationNotification\Services;

use Modules\UniOpsCommunicationNotification\Exceptions\MergeFieldValidationException;

class PlaceholderResolver
{
    private const REDACTED_KEYS = [
        'password',
        'secret',
        'token',
        'api_key',
        'access_token',
        'private_key',
        'authorization',
        'auth',
        'cookie',
    ];

    /**
     * @param  array<string, mixed>  $schema  ['student_name' => 'string', 'amount_due' => 'decimal']
     * @param  array<string, mixed>  $data
     *
     * @throws MergeFieldValidationException
     */
    public function validateSchema(?array $schema, array $data): void
    {
        if (empty($schema)) {
            return;
        }

        $missing = [];

        foreach ($schema as $field => $rules) {
            $isRequired = true;
            if (is_array($rules) && isset($rules['required'])) {
                $isRequired = (bool) $rules['required'];
            } elseif (is_string($rules) && str_contains($rules, 'nullable')) {
                $isRequired = false;
            }

            if ($isRequired && (! array_key_exists($field, $data) || $data[$field] === null || $data[$field] === '')) {
                $missing[] = $field;
            }
        }

        if (! empty($missing)) {
            throw new MergeFieldValidationException(
                'Missing required merge fields: '.implode(', ', $missing),
                $missing
            );
        }
    }

    /**
     * Safely replaces {{key}} placeholders in text with provided values.
     */
    public function resolve(?string $template, array $data): string
    {
        if (empty($template)) {
            return '';
        }

        return preg_replace_callback('/\{\{\s*([a-zA-Z0-9_\.\-]+)\s*\}\}/', function ($matches) use ($data) {
            $key = $matches[1];
            $value = data_get($data, $key);

            if ($value === null) {
                return $matches[0]; // Retain untouched if not provided
            }

            if (is_bool($value)) {
                return $value ? 'Yes' : 'No';
            }

            if (is_scalar($value) || (is_object($value) && method_exists($value, '__toString'))) {
                return (string) $value;
            }

            return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }, $template);
    }

    /**
     * Recursively redacts sensitive keys from payload arrays.
     */
    public function redactSensitiveData(array $payload): array
    {
        $redacted = [];

        foreach ($payload as $key => $value) {
            $lowerKey = strtolower((string) $key);
            $isSecret = false;

            foreach (self::REDACTED_KEYS as $secretPattern) {
                if (str_contains($lowerKey, $secretPattern)) {
                    $isSecret = true;
                    break;
                }
            }

            if ($isSecret) {
                $redacted[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $redacted[$key] = $this->redactSensitiveData($value);
            } else {
                $redacted[$key] = $value;
            }
        }

        return $redacted;
    }
}
