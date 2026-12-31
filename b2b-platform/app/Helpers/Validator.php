<?php
declare(strict_types=1);

namespace App\Helpers;

/**
 * Input Validation Helper
 */
final class Validator
{
    private array $errors = [];
    private array $validated = [];

    public static function make(array $data, array $rules): self
    {
        $instance = new self();
        $instance->validate($data, $rules);
        return $instance;
    }

    public function validate(array $data, array $rules): bool
    {
        $this->errors = [];
        $this->validated = [];

        foreach ($rules as $field => $ruleSpec) {
            $ruleList = is_string($ruleSpec) ? explode('|', $ruleSpec) : (array) $ruleSpec;
            $value = $data[$field] ?? null;
            $isRequired = in_array('required', $ruleList, true);
            $isNullable = in_array('nullable', $ruleList, true);

            $isEmpty = $value === null || $value === '' || (is_array($value) && $value === []);

            if ($isEmpty) {
                if ($isRequired) {
                    $this->addError($field, "{$field} is required.");
                } elseif ($isNullable || array_key_exists($field, $data)) {
                    $this->validated[$field] = $value;
                }
                continue;
            }

            $fieldValid = true;
            foreach ($ruleList as $rule) {
                if ($rule === 'required' || $rule === 'nullable') {
                    continue;
                }

                if (!$this->applyRule($field, $value, (string) $rule)) {
                    $fieldValid = false;
                }
            }

            if ($fieldValid) {
                $this->validated[$field] = is_string($value) ? trim($value) : $value;
            }
        }

        return $this->errors === [];
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function validated(): array
    {
        return $this->validated;
    }

    private function applyRule(string $field, mixed $value, string $rule): bool
    {
        $param = null;
        if (str_contains($rule, ':')) {
            [$rule, $param] = explode(':', $rule, 2);
        }

        switch ($rule) {
            case 'string':
                if (!is_string($value)) {
                    $this->addError($field, "{$field} must be a string.");
                    return false;
                }
                return true;

            case 'integer':
                if (filter_var($value, FILTER_VALIDATE_INT) === false) {
                    $this->addError($field, "{$field} must be an integer.");
                    return false;
                }
                return true;

            case 'numeric':
                if (!is_numeric($value)) {
                    $this->addError($field, "{$field} must be numeric.");
                    return false;
                }
                return true;

            case 'array':
                if (!is_array($value)) {
                    $this->addError($field, "{$field} must be an array.");
                    return false;
                }
                return true;

            case 'boolean':
                if (!is_bool($value) && !in_array($value, [0, 1, '0', '1', 'true', 'false'], true)) {
                    $this->addError($field, "{$field} must be a boolean.");
                    return false;
                }
                return true;

            case 'email':
                if (!is_string($value) || filter_var(trim($value), FILTER_VALIDATE_EMAIL) === false) {
                    $this->addError($field, "{$field} must be a valid email address.");
                    return false;
                }
                return true;

            case 'phone':
                $digits = preg_replace('/[\s\-\+]/', '', (string) $value);
                if (!preg_match('/^(91)?[6-9]\d{9}$/', (string) $digits)) {
                    $this->addError($field, "{$field} must be a valid 10-digit Indian mobile number.");
                    return false;
                }
                return true;

            case 'gstin':
                $gstin = strtoupper(trim((string) $value));
                if (!preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/', $gstin)) {
                    $this->addError($field, "{$field} must be a valid 15-character GSTIN.");
                    return false;
                }
                return true;

            case 'pan':
                $pan = strtoupper(trim((string) $value));
                if (!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]{1}$/', $pan)) {
                    $this->addError($field, "{$field} must be a valid 10-character PAN.");
                    return false;
                }
                return true;

            case 'min':
                $min = (float) $param;
                if (is_numeric($value)) {
                    if ((float) $value < $min) {
                        $this->addError($field, "{$field} must be at least {$param}.");
                        return false;
                    }
                } elseif (is_string($value) && mb_strlen(trim($value)) < (int) $min) {
                    $this->addError($field, "{$field} must be at least {$param} characters.");
                    return false;
                }
                return true;

            case 'max':
                $max = (float) $param;
                if (is_numeric($value) && !is_string($value)) {
                    if ((float) $value > $max) {
                        $this->addError($field, "{$field} must not exceed {$param}.");
                        return false;
                    }
                } elseif (is_string($value) && mb_strlen(trim($value)) > (int) $max) {
                    $this->addError($field, "{$field} must not exceed {$param} characters.");
                    return false;
                }
                return true;

            case 'in':
                $allowed = explode(',', (string) $param);
                if (!in_array((string) $value, $allowed, true)) {
                    $this->addError($field, "{$field} must be one of: " . implode(', ', $allowed) . '.');
                    return false;
                }
                return true;

            default:
                return true;
        }
    }

    private function addError(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
    }
}
