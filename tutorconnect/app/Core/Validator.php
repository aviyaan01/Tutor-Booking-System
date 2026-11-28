<?php
/**
 * Server-side input validation helper.
 * Supports both fluent rule calls and declarative rule maps, returning field => message errors.
 */

namespace App\Core;

use DateTimeImmutable;

class Validator
{
    /** @var array<string, string> */
    private array $errors = [];

    /**
     * Validate a data array against rule strings like:
     *   ['email' => 'required|email', 'password' => 'required|min:8|matches:password_confirm']
     * Returns an associative array of field => message.
     */
    public function validate(array $data, array $rules): array
    {
        foreach ($rules as $field => $ruleSpec) {
            $ruleList = is_array($ruleSpec) ? $ruleSpec : explode('|', (string) $ruleSpec);
            $value = $data[$field] ?? null;
            $label = $this->humanize($field);

            foreach ($ruleList as $rule) {
                $rule = trim((string) $rule);
                if ($rule === '') {
                    continue;
                }

                [$name, $paramStr] = array_pad(explode(':', $rule, 2), 2, '');

                match ($name) {
                    'required' => $this->required($field, $value, $label),
                    'email' => $this->email($field, $value, $label),
                    'min' => $this->min($field, $value, (int) $paramStr, $label),
                    'max' => $this->max($field, $value, (int) $paramStr, $label),
                    'matches' => $this->matches($field, $value, $data[$paramStr] ?? null, $this->humanize($paramStr), $label),
                    'in' => $this->in($field, $value, array_map('trim', explode(',', $paramStr)), $label),
                    'numeric' => $this->numeric($field, $value, $label),
                    'between' => $this->applyBetweenRule($field, $value, $paramStr, $label),
                    default => null,
                };
            }
        }

        return $this->errors;
    }

    /**
     * Check required field(s).
     * Supports required($dataArray, $fieldsArray) OR required('email', $val, 'Email').
     */
    public function required(array|string $dataOrField, mixed $fieldsOrValue = null, ?string $label = null): self
    {
        if (is_array($dataOrField)) {
            $fields = is_array($fieldsOrValue) ? $fieldsOrValue : [];
            foreach ($fields as $field => $fieldLabel) {
                if (is_int($field)) {
                    $field = $fieldLabel;
                    $fieldLabel = $this->humanize($field);
                }
                $this->checkEmpty($field, $dataOrField[$field] ?? null, (string) $fieldLabel);
            }
            return $this;
        }

        $fieldLabel = $label ?? $this->humanize($dataOrField);
        $this->checkEmpty($dataOrField, $fieldsOrValue, $fieldLabel);
        return $this;
    }

    public function email(string $field, mixed $value, string $label = 'Email'): self
    {
        $str = trim((string) $value);
        if ($str !== '' && filter_var($str, FILTER_VALIDATE_EMAIL) === false) {
            $this->addError($field, "{$label} must be a valid email address.");
        }
        return $this;
    }

    public function min(string $field, mixed $value, int $min, ?string $label = null): self
    {
        $label = $label ?? $this->humanize($field);
        $str = (string) $value;
        if ($str !== '' && mb_strlen($str) < $min) {
            $this->addError($field, "{$label} must be at least {$min} characters.");
        }
        return $this;
    }

    public function max(string $field, mixed $value, int $max, ?string $label = null): self
    {
        $label = $label ?? $this->humanize($field);
        $str = (string) $value;
        if ($str !== '' && mb_strlen($str) > $max) {
            $this->addError($field, "{$label} must not exceed {$max} characters.");
        }
        return $this;
    }

    public function matches(string $field, mixed $value, mixed $otherValue, string $otherLabel = 'Confirmation', ?string $label = null): self
    {
        $label = $label ?? $this->humanize($field);
        if ((string) $value !== (string) $otherValue) {
            $this->addError($field, "{$label} must match {$otherLabel}.");
        }
        return $this;
    }

    public function in(string $field, mixed $value, array $allowed, ?string $label = null): self
    {
        $label = $label ?? $this->humanize($field);
        if ($value !== null && $value !== '' && !in_array((string) $value, array_map('strval', $allowed), true)) {
            $this->addError($field, "{$label} has an invalid value.");
        }
        return $this;
    }

    public function numeric(string $field, mixed $value, ?string $label = null): self
    {
        $label = $label ?? $this->humanize($field);
        if ($value !== null && $value !== '' && !is_numeric($value)) {
            $this->addError($field, "{$label} must be a valid number.");
        }
        return $this;
    }

    public function between(string $field, mixed $value, float $min, float $max, ?string $label = null): self
    {
        $label = $label ?? $this->humanize($field);
        if ($value === null || $value === '') {
            return $this;
        }
        if (!is_numeric($value)) {
            $this->addError($field, "{$label} must be a valid number.");
            return $this;
        }
        $num = (float) $value;
        if ($num < $min || $num > $max) {
            $this->addError($field, "{$label} must be between {$min} and {$max}.");
        }
        return $this;
    }

    public function minLength(string $field, mixed $value, int $min, ?string $label = null): self
    {
        return $this->min($field, $value, $min, $label);
    }

    public function maxLength(string $field, mixed $value, int $max, ?string $label = null): self
    {
        return $this->max($field, $value, $max, $label);
    }

    public function numericRange(string $field, mixed $value, float $min, float $max, ?string $label = null): self
    {
        if (!is_numeric($value)) {
            $label = $label ?? $this->humanize($field);
            $this->addError($field, "{$label} must be a valid number.");
            return $this;
        }
        return $this->between($field, $value, $min, $max, $label);
    }

    public function intRange(string $field, mixed $value, int $min, int $max, ?string $label = null): self
    {
        $label = $label ?? $this->humanize($field);
        if (filter_var($value, FILTER_VALIDATE_INT) === false) {
            $this->addError($field, "{$label} must be a whole number.");
            return $this;
        }
        $num = (int) $value;
        if ($num < $min || $num > $max) {
            $this->addError($field, "{$label} must be between {$min} and {$max}.");
        }
        return $this;
    }

    public function inArray(string $field, mixed $value, array $allowed, ?string $label = null): self
    {
        $label = $label ?? $this->humanize($field);
        if (!in_array($value, $allowed, true)) {
            $this->addError($field, "{$label} has an invalid value.");
        }
        return $this;
    }

    public function dateFormat(string $field, mixed $value, string $format = 'Y-m-d', ?string $label = null): self
    {
        $label = $label ?? $this->humanize($field);
        $str = trim((string) $value);
        $dt = DateTimeImmutable::createFromFormat($format, $str);
        if (!$dt || $dt->format($format) !== $str) {
            $this->addError($field, "{$label} must be a valid date ({$format}).");
        }
        return $this;
    }

    public function timeFormat(string $field, mixed $value, string $format = 'H:i', ?string $label = null): self
    {
        $label = $label ?? $this->humanize($field);
        $str = trim((string) $value);
        $dt = DateTimeImmutable::createFromFormat($format, $str);
        if (!$dt || $dt->format($format) !== $str) {
            $this->addError($field, "{$label} must be a valid time ({$format}).");
        }
        return $this;
    }

    public function addError(string $field, string $message): void
    {
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = $message;
        }
    }

    public function fails(): bool
    {
        return count($this->errors) > 0;
    }

    /**
     * @return array<string, string>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    public function firstError(): ?string
    {
        if (empty($this->errors)) {
            return null;
        }
        return reset($this->errors);
    }

    private function checkEmpty(string $field, mixed $value, string $label): void
    {
        if ($value === null || (is_string($value) && trim($value) === '') || (is_array($value) && count($value) === 0)) {
            $this->addError($field, "{$label} can't be empty.");
        }
    }

    private function applyBetweenRule(string $field, mixed $value, string $paramStr, string $label): void
    {
        [$minRaw, $maxRaw] = array_pad(explode(',', $paramStr, 2), 2, '0');
        $this->between($field, $value, (float) $minRaw, (float) $maxRaw, $label);
    }

    private function humanize(string $field): string
    {
        return ucfirst(str_replace('_', ' ', $field));
    }
}
