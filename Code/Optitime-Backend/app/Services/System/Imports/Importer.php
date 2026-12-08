<?php

namespace App\Services\System\Imports;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * One kind of import (plan: `ImportHandler` and the `*Importer` classes).
 *
 * An importer names its columns, checks one row at a time, and creates or
 * updates one record per row. Row problems are reported as codes the
 * interface translates (`imports.errors.<code>`), never as text.
 *
 * The checks mirror the screen that creates the same record by hand, so an
 * imported row is held to exactly the rules a typed one is.
 */
abstract class Importer
{
    abstract public function type(): string;

    /** The permission needed to run this import. */
    abstract public function permission(): string;

    /**
     * The columns, in template order.
     *
     * @return array<string, array{required?: bool, synonyms?: list<string>, example?: string, options?: list<string>}>
     */
    abstract public function fields(): array;

    /** Loads what the checks look up (codes, existing keys), once per run. */
    public function prepare(ImportContext $context): void {}

    /**
     * Checks one row. Returns the cleaned values, and the problems as
     * [column => code] (a code may carry parameters as "code:param").
     *
     * @param  array<string, string>  $values  column => text as read from the file
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    abstract public function check(array $values, ImportContext $context): array;

    /** The record this row is about, when it already exists. */
    abstract public function existing(array $data, ImportContext $context): ?Model;

    abstract public function create(array $data, ImportContext $context, User $actor): Model;

    /** Updates an existing record with the columns the file maps; never a password. */
    abstract public function update(Model $record, array $data, ImportContext $context, User $actor): void;

    /** Whether a row may update what already exists (some kinds are create-only). */
    public function supportsUpdate(): bool
    {
        return true;
    }

    /** @return list<string> */
    public function requiredFields(): array
    {
        return array_keys(array_filter($this->fields(), fn (array $f) => (bool) ($f['required'] ?? false)));
    }

    /**
     * Suggests which file column feeds each field, by comparing header text
     * with the field key, its synonyms and its translated labels.
     *
     * @param  list<string>  $headers
     * @param  array<string, string>  $labels  field => translated labels joined, for matching
     * @return array<string, int|null> field => column index
     */
    public function suggestMapping(array $headers, array $labels = []): array
    {
        $normalized = array_map(fn ($h) => self::normalize((string) $h), $headers);
        $mapping = [];
        $taken = [];
        foreach ($this->fields() as $field => $definition) {
            $candidates = array_merge(
                [$field, str_replace('_', ' ', $field)],
                $definition['synonyms'] ?? [],
                isset($labels[$field]) ? explode('|', $labels[$field]) : [],
            );
            $candidates = array_map(fn ($c) => self::normalize((string) $c), $candidates);
            $mapping[$field] = null;
            foreach ($normalized as $index => $header) {
                if ($header !== '' && ! isset($taken[$index]) && in_array($header, $candidates, true)) {
                    $mapping[$field] = $index;
                    $taken[$index] = true;
                    break;
                }
            }
        }

        return $mapping;
    }

    /** Lower-case, no punctuation, no Arabic diacritics or tatweel, hamza forms folded. */
    public static function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $text) ?? $text;
        $text = strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي']);
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /** "yes", "نعم", "1", "true", "active", "نشط" … as a boolean; null when unclear. */
    protected static function bool(string $value): ?bool
    {
        $v = self::normalize($value);
        if ($v === '') {
            return null;
        }
        if (in_array($v, ['1', 'yes', 'y', 'true', 'active', 'نعم', 'صح', 'نشط', 'فعال', 'مفعل'], true)) {
            return true;
        }
        if (in_array($v, ['0', 'no', 'n', 'false', 'inactive', 'لا', 'خطا', 'غير نشط', 'معطل', 'موقوف'], true)) {
            return false;
        }

        return null;
    }

    /** An integer inside [min, max], or the error code. */
    protected static function integer(string $value, int $min, int $max, bool $required, array &$errors, string $field): ?int
    {
        if ($value === '') {
            if ($required) {
                $errors[$field] = 'required';
            }

            return null;
        }
        $digits = strtr($value, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
        if (! preg_match('/^-?\d+$/', $digits)) {
            $errors[$field] = 'integer';

            return null;
        }
        $number = (int) $digits;
        if ($number < $min) {
            $errors[$field] = 'min:'.$min;
        } elseif ($number > $max) {
            $errors[$field] = 'max:'.$max;
        }

        return $number;
    }

    /** Text no longer than $max, or the error code. */
    protected static function text(string $value, int $max, bool $required, array &$errors, string $field): ?string
    {
        if ($value === '') {
            if ($required) {
                $errors[$field] = 'required';
            }

            return null;
        }
        if (mb_strlen($value) > $max) {
            $errors[$field] = 'too_long:'.$max;
        }

        return $value;
    }

    /** One of the allowed values (compared loosely, also by translated label), or the error code. */
    protected static function option(string $value, array $options, bool $required, array &$errors, string $field, array $aliases = []): ?string
    {
        if ($value === '') {
            if ($required) {
                $errors[$field] = 'required';
            }

            return null;
        }
        $key = self::normalize($value);
        foreach ($options as $option) {
            if ($key === self::normalize($option)) {
                return $option;
            }
        }
        foreach ($aliases as $alias => $option) {
            if ($key === self::normalize((string) $alias)) {
                return $option;
            }
        }
        $errors[$field] = 'not_allowed';

        return null;
    }

    protected static function randomPassword(): string
    {
        // Letters and digits, so it meets the password rule; nobody is told it.
        return Str::password(20, symbols: false);
    }
}
