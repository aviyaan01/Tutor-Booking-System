<?php
/**
 * Server-side input validation helper.
 */

namespace App\Core;

use DateTimeImmutable;

class Validator
{
    /** @var array<string, string> */
    private array $errors = [];

    public function required(array $data, array $fields): self
    {
        foreach ($fields as $field => $label) {
            if (is_int($field)) {
                $field = $label;
                $label = ucfirst(str_replace('_', ' ', $field));
            }
            $val = $data[$field] ?? null;
            if ($val === null || (is_string($val) && trim($val) === '') || (is_array($val) && count($val) === 0)) {
                $this->addError($field, "{$label} is required.");
            }
        }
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

    public function minLength(string $field, mixed $value, int $min, ?string $label = null): self
    {
        $label = $label ?? ucfirst(str_replace('_', ' ', $field));
        $str = (string) $value;
        if ($str !== '' && mb_strlen($str) < $min) {
            $this->addError($field, "{$label} must be at least {$min} characters.");
        }
        return $this;
    }

    public function maxLength(string $field, mixed $value, int $max, ?string $label = null): self
    {
        $label = $label ?? ucfirst(str_replace('_', ' ', $field));
        $str = (string) $value;
        if ($str !== '' && mb_strlen($str) > $max) {
            $this->addError($field, "{$label} must not exceed {$max} characters.");
        }
        return $this;
    }

    public function numericRange(string $field, mixed $value, float $min, float $max, ?string $label = null): self
    {
        $label = $label ?? ucfirst(str_replace('_', ' ', $field));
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

    public function intRange(string $field, mixed $value, int $min, int $max, ?string $label = null): self
    {
        $label = $label ?? ucfirst(str_replace('_', ' ', $field));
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
        $label = $label ?? ucfirst(str_replace('_', ' ', $field));
        if (!in_array($value, $allowed, true)) {
            $this->addError($field, "{$label} has an invalid value.");
        }
        return $this;
    }

    public function dateFormat(string $field, mixed $value, string $format = 'Y-m-d', ?string $label = null): self
    {
        $label = $label ?? ucfirst(str_replace('_', ' ', $field));
        $str = trim((string) $value);
        $dt = DateTimeImmutable::createFromFormat($format, $str);
        if (!$dt || $dt->format($format) !== $str) {
            $this->addError($field, "{$label} must be a valid date ({$format}).");
        }
        return $this;
    }

    public function timeFormat(string $field, mixed $value, string $format = 'H:i', ?string $label = null): self
    {
        $label = $label ?? ucfirst(str_replace('_', ' ', $field));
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
}
