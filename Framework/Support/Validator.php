<?php

namespace Framework\Support;

/**
 * Class Validator
 *
 * Checks the values of a form and collects the error messages for each field, so the form can show them next to the
 * fields. Each rule is a method; the rules of one field are checked in the order they are called, and after the first
 * error of a field its other rules are skipped (the user sees one, the most important message per field).
 *
 *     $validator = new Validator($request->post(), ['title' => 'Nadpis', 'price' => 'Cena']);
 *     $validator->required('title')->maxLength('title', 100)
 *               ->required('price')->number('price', min: 0);
 *     if ($validator->fails()) {
 *         return $this->html(['post' => $post, 'errors' => $validator->errors()], 'form');
 *     }
 *
 * In the view: <?php foreach ($errors['title'] ?? [] as $error) : ?><div class="invalid-feedback d-block"><?= e($error) ?></div><?php endforeach ?>
 *
 * The values are checked as they came from the form (texts). The validator does not change them, convert them yourself
 * (e.g. by Model::fill()). Rules other than required() pass for an empty value, so an optional field can be empty;
 * add required() if it must be filled in.
 *
 * @package Framework\Support
 */
class Validator
{
    /** @var array The checked data, e.g. $request->post(). */
    private array $data;

    /** @var array<string, string> Names of the fields for the messages, e.g. ['title' => 'Nadpis']. */
    private array $labels;

    /** @var array<string, string[]> Error messages for each field. */
    private array $errors = [];

    /**
     * @param array $data The data to check, typically $request->post().
     * @param array<string, string> $labels Names of the fields shown in the messages (the name of the field if
     *                                      missing), e.g. ['title' => 'Nadpis'].
     */
    public function __construct(array $data, array $labels = [])
    {
        $this->data = $data;
        $this->labels = $labels;
    }

    /**
     * The field must be filled in (not missing, not empty and not only spaces).
     */
    public function required(string $field, ?string $message = null): static
    {
        return $this->rule($field, true, fn($value) => is_string($value) ? trim($value) !== '' : $value !== null,
            $message ?? 'Pole „%s“ je povinné.');
    }

    /**
     * The text must have at least $min characters (counted correctly also for letters with diacritics).
     */
    public function minLength(string $field, int $min, ?string $message = null): static
    {
        return $this->rule($field, false, fn($value) => mb_strlen($value) >= $min,
            $message ?? "Pole „%s“ musí mať aspoň " . self::characters($min) . '.');
    }

    /**
     * The text must have at most $max characters (e.g. the length of the column in the database).
     */
    public function maxLength(string $field, int $max, ?string $message = null): static
    {
        return $this->rule($field, false, fn($value) => mb_strlen($value) <= $max,
            $message ?? "Pole „%s“ môže mať najviac " . self::characters($max) . '.');
    }

    /**
     * The value must be a whole number, optionally in the range $min..$max.
     */
    public function integer(string $field, ?int $min = null, ?int $max = null, ?string $message = null): static
    {
        $options = array_filter(['min_range' => $min, 'max_range' => $max], fn($limit) => $limit !== null);
        return $this->rule($field, false,
            fn($value) => filter_var($value, FILTER_VALIDATE_INT, ['options' => $options]) !== false,
            $message ?? 'Pole „%s“ musí byť celé číslo' . self::range($min, $max) . '.');
    }

    /**
     * The value must be a number (a decimal point or a comma), optionally in the range $min..$max.
     */
    public function number(string $field, int|float|null $min = null, int|float|null $max = null,
                           ?string $message = null): static
    {
        return $this->rule($field, false, function ($value) use ($min, $max) {
            $number = filter_var(str_replace(',', '.', $value), FILTER_VALIDATE_FLOAT);
            return $number !== false && ($min === null || $number >= $min) && ($max === null || $number <= $max);
        }, $message ?? 'Pole „%s“ musí byť číslo' . self::range($min, $max) . '.');
    }

    /**
     * The value must be an e-mail address.
     */
    public function email(string $field, ?string $message = null): static
    {
        return $this->rule($field, false, fn($value) => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            $message ?? 'Pole „%s“ musí byť platná e-mailová adresa.');
    }

    /**
     * The value must be a web address starting with http:// or https:// (other schemes, e.g. javascript:, are not
     * allowed, such a link could run a script).
     */
    public function url(string $field, ?string $message = null): static
    {
        return $this->rule($field, false,
            fn($value) => filter_var($value, FILTER_VALIDATE_URL) !== false && preg_match('~^https?://~i', $value),
            $message ?? 'Pole „%s“ musí byť webová adresa začínajúca http:// alebo https://.');
    }

    /**
     * The value must be a date in the format of <input type="date"> (YYYY-MM-DD), or the given format.
     */
    public function date(string $field, string $format = 'Y-m-d', ?string $message = null): static
    {
        return $this->rule($field, false, function ($value) use ($format) {
            // createFromFormat() throws ValueError for a value with a null byte (e.g. "2026-12-05%00" in a form),
            // which would end with the error 500 instead of a failed rule
            if (str_contains($value, "\0")) {
                return false;
            }
            $date = \DateTimeImmutable::createFromFormat('!' . $format, $value);
            return $date !== false && $date->format($format) === $value;
        }, $message ?? 'Pole „%s“ musí byť platný dátum.');
    }

    /**
     * The value must be one of the allowed values (e.g. the options of a <select>). The user can send any value, not
     * only the options of the form.
     *
     * @param array $allowed The allowed values (compared as texts).
     */
    public function in(string $field, array $allowed, ?string $message = null): static
    {
        $allowed = array_map('strval', $allowed);
        return $this->rule($field, false, fn($value) => in_array($value, $allowed, true),
            $message ?? 'Pole „%s“ obsahuje nepovolenú hodnotu.');
    }

    /**
     * The value must match the regular expression, e.g. '/^[a-z0-9_]+$/' for a login.
     */
    public function pattern(string $field, string $regex, ?string $message = null): static
    {
        return $this->rule($field, false, fn($value) => preg_match($regex, $value) === 1,
            $message ?? 'Pole „%s“ nemá správny formát.');
    }

    /**
     * The value must be the same as the value of another field (e.g. the confirmation of a password).
     */
    public function same(string $field, string $otherField, ?string $message = null): static
    {
        return $this->rule($field, false, fn($value) => $value === ($this->data[$otherField] ?? null),
            $message ?? 'Pole „%s“ sa musí zhodovať s poľom „' . $this->label($otherField) . '“.');
    }

    /**
     * Adds an error to the field if the condition does not hold. Use it for any other rule, e.g. a rule that needs the
     * database:
     *
     *     $validator->check('login', User::getCount('`login` = ?', [$login]) === 0, 'Toto meno už niekto používa.');
     *
     * The condition is evaluated before the call, so it is evaluated even if the field already has an error.
     */
    public function check(string $field, bool $condition, string $message): static
    {
        // Works for any value, also for an array field (e.g. tags[]), the condition is checked by the caller
        if (!isset($this->errors[$field]) && !$condition) {
            $this->addError($field, $message);
        }
        return $this;
    }

    /**
     * Adds an error message to the field (e.g. an error found when saving).
     */
    public function addError(string $field, string $message): static
    {
        $this->errors[$field][] = str_replace('%s', $this->label($field), $message);
        return $this;
    }

    /**
     * Adds an error to each field whose value did not fit the type of the model property, i.e. the list returned by
     * Model::fill() (e.g. published=abc for a bool, price=5abc for an int). Such a field is not set in the model, so
     * without the error the form would be saved with the old value and reported as successful:
     *
     *     $validator->addInvalid($post->fill($request->post(), ['title', 'text', 'published']));
     *
     * A field that already has an error gets no second one.
     *
     * @param string[] $fields Names of the fields, e.g. the return value of Model::fill().
     */
    public function addInvalid(array $fields, ?string $message = null): static
    {
        foreach ($fields as $field) {
            if (!isset($this->errors[$field])) {
                $this->addError($field, $message ?? 'Pole „%s“ má neplatnú hodnotu.');
            }
        }
        return $this;
    }

    /**
     * Tells whether some rule failed.
     */
    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /**
     * Tells whether all rules passed.
     */
    public function passes(): bool
    {
        return $this->errors === [];
    }

    /**
     * Returns the error messages for each field, e.g. ['title' => ['Pole „Nadpis“ je povinné.']].
     *
     * @return array<string, string[]>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * Checks one rule of the field.
     *
     * @param string $field Name of the field.
     * @param bool $checkEmpty Whether the rule is checked also for an empty value (only required() and check()).
     * @param callable $test The test of the value, returns true if it is valid.
     * @param string $message The message, %s is replaced by the name of the field.
     */
    private function rule(string $field, bool $checkEmpty, callable $test, string $message): static
    {
        if (isset($this->errors[$field])) {
            return $this; // only the first error of each field
        }
        $value = $this->data[$field] ?? null;
        if (is_array($value)) {
            // e.g. title[]=x instead of a text: an error (check() does not get here, it accepts arrays)
            return $this->addError($field, 'Pole „%s“ má neplatnú hodnotu.');
        }
        if (!$checkEmpty && ($value === null || trim((string)$value) === '')) {
            return $this; // an empty optional field is valid, add required() if it must be filled in
        }
        if (!$test(is_string($value) ? $value : (string)$value)) {
            $this->addError($field, $message);
        }
        return $this;
    }

    /**
     * Returns the name of the field for the messages.
     */
    private function label(string $field): string
    {
        return $this->labels[$field] ?? $field;
    }

    /**
     * Returns the number of characters with the right Slovak form: 1 znak, 2–4 znaky, 5 znakov.
     */
    private static function characters(int $count): string
    {
        return $count . match (true) {
            $count === 1 => ' znak',
            $count >= 2 && $count <= 4 => ' znaky',
            default => ' znakov',
        };
    }

    /**
     * Returns the description of the range for the messages, e.g. " od 1 do 10".
     */
    private static function range(int|float|null $min, int|float|null $max): string
    {
        return match (true) {
            $min !== null && $max !== null => " od $min do $max",
            $min !== null => " aspoň $min",
            $max !== null => " najviac $max",
            default => '',
        };
    }
}
