<?php

/*
 * This file is part of the Phem package.
 *
 * (c) Yonel Ceruto <open@yceruto.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Phem;

use Phem\State\StateValue;
use Phem\State\Violations;

/**
 * The live validation of a class component: the fields that the user touched, and the first
 * error of each touched field. A #[State] property of this type turns it on:
 * `#[State] public Validation $validation;`. The value is immutable: a change gives a new
 * Validation.
 */
final readonly class Validation implements StateValue
{
    /**
     * @param list<string>                $touched  the fields that the user changed
     * @param non-empty-list<string>|null $groups   the groups of the last #[Validated] handler, or
     *                                              null before it
     * @param array<string, string>       $errors   the first error of each touched field
     * @param array<string, string>       $form     the first error of each field of the last
     *                                              mapped parameters (#[MapForm],
     *                                              #[MapUploadedFile])
     * @param array<string, string>       $added    the error of each field that a handler added
     * @param list<string>                $rejected the fields whose value of the browser did not
     *                                              fit the type, in this request
     * @param array<string, mixed>|null   $fields   the values of the #[State] properties that the
     *                                              errors are for, in this request
     */
    public function __construct(
        private array $touched = [],
        private ?array $groups = null,
        private array $errors = [],
        private array $form = [],
        private array $added = [],
        private array $rejected = [],
        private ?array $fields = null,
    ) {
    }

    /**
     * The error that a handler added to the field, or the first error of a touched field or of a
     * field of the form, or null.
     */
    public function error(string $field): ?string
    {
        return $this->added[$field] ?? $this->errors[$field] ?? $this->form[$field] ?? null;
    }

    /**
     * Whether the field has an error (see error()).
     */
    public function hasError(string $field): bool
    {
        return null !== $this->error($field);
    }

    /**
     * The error of each field: the errors that the handlers added, the first error of each
     * touched field, and of each field of the form.
     *
     * @return array<string, string>
     */
    public function errors(): array
    {
        return $this->added + $this->errors + $this->form;
    }

    /**
     * Whether the user touched a field: the field, a parent of its path (`address` for
     * `address.city`), or a field in it (`tags.0` for `tags`).
     */
    public function touched(string $field): bool
    {
        if (null !== $this->groups) {
            return true;
        }

        return self::related($field, $this->touched);
    }

    /**
     * Whether no field has an error.
     */
    public function valid(): bool
    {
        return [] === $this->errors && [] === $this->form && [] === $this->added;
    }

    /**
     * Adds the error of a handler to a field, for an error that no constraint finds:
     * `$this->validation = $this->validation->withError('name', 'This name is taken.');`. The
     * error goes when the user changes the field, on the next submit of a handler, or with a new
     * Validation.
     */
    public function withError(string $field, string $message): self
    {
        return new self($this->touched, $this->groups, $this->errors, $this->form, [$field => $message] + $this->added, $this->rejected, $this->fields);
    }

    /**
     * Touches fields: their errors show after the next validation. For example, an `onBlur`
     * handler touches a field that the user leaves with no change:
     * `$this->validation = $this->validation->touch('email')`.
     */
    public function touch(string ...$fields): self
    {
        return new self(array_values(array_unique([...$this->touched, ...$fields])), $this->groups, $this->errors, $this->form, $this->added, $this->rejected);
    }

    /**
     * Removes the touched fields and the errors of a field and of all the fields under it, for
     * example after a handler removes an item of a list:
     * `$this->validation = $this->validation->without('draft.lines');`. It removes `draft.lines`,
     * `draft.lines.0.qty`, ..., and keeps `draft.customer`. The path can have the form of the
     * template: `draft.lines[0]` is `draft.lines.0`. It does not move the fields of the other
     * items. The groups of the last #[Validated] handler stay, and so does a touched parent of the
     * path (`draft`): the fields under the path stay touched.
     */
    public function without(string $path): self
    {
        $path = Violations::field($path);
        $keep = static fn (string $field): bool => !self::under($field, $path);

        $touched = array_values(array_filter($this->touched, $keep));
        $errors = array_filter($this->errors, $keep, \ARRAY_FILTER_USE_KEY);
        $form = array_filter($this->form, $keep, \ARRAY_FILTER_USE_KEY);
        $added = array_filter($this->added, $keep, \ARRAY_FILTER_USE_KEY);
        $rejected = array_values(array_filter($this->rejected, $keep));

        if ($touched === $this->touched && $errors === $this->errors && $form === $this->form && $added === $this->added && $rejected === $this->rejected) {
            return $this;
        }

        // No values: the next settle validates the fields again.
        return new self($touched, $this->groups, $errors, $form, $added, $rejected);
    }

    /**
     * Removes the errors of the handlers (see withError()) of the fields that the user changed.
     *
     * @internal
     */
    public function changed(string ...$fields): self
    {
        $added = array_filter($this->added, static fn (string $field): bool => !self::related($field, $fields), \ARRAY_FILTER_USE_KEY);
        if ($added === $this->added) {
            return $this;
        }

        return new self($this->touched, $this->groups, $this->errors, $this->form, $added, $this->rejected, $this->fields);
    }

    /**
     * Removes the errors of the handlers before a submit: the handler finds them again.
     *
     * @internal
     */
    public function submitted(): self
    {
        if ([] === $this->added) {
            return $this;
        }

        return new self($this->touched, $this->groups, $this->errors, $this->form, [], $this->rejected, $this->fields);
    }

    /**
     * Touches fields whose value of the browser did not fit the type: the next validation gives
     * them an error.
     *
     * @internal
     */
    public function reject(string ...$fields): self
    {
        return new self(array_values(array_unique([...$this->touched, ...$fields])), $this->groups, $this->errors, $this->form, $this->added, array_values(array_unique([...$this->rejected, ...$fields])));
    }

    /**
     * Touches all the fields, and keeps the groups for the next validations.
     *
     * @param list<string> $groups no group is the default group
     *
     * @internal
     */
    public function touchAll(array $groups): self
    {
        return new self([], [] !== $groups ? $groups : ['Default'], $this->errors, $this->form, [], $this->rejected);
    }

    /**
     * The errors of a validation of the fields: only the errors of the touched fields stay.
     *
     * @param array<string, string> $errors the first error of each field
     * @param array<string, mixed>  $fields the values that the validation checked
     *
     * @internal
     */
    public function validated(array $errors, array $fields): self
    {
        return new self($this->touched, $this->groups, array_filter($errors, $this->touched(...), \ARRAY_FILTER_USE_KEY), $this->form, $this->added, [], $fields);
    }

    /**
     * The errors of the mapped parameters (#[MapForm], #[MapUploadedFile]): they replace the
     * errors of the last map.
     *
     * @param array<string, string> $errors the first error of each field
     *
     * @internal
     */
    public function mapped(array $errors): self
    {
        if ($errors === $this->form) {
            return $this;
        }

        return new self($this->touched, $this->groups, $this->errors, $errors, $this->added, $this->rejected, $this->fields);
    }

    /**
     * Whether no touched field has an error, and no handler added one. The errors of the form do
     * not count.
     *
     * @internal
     */
    public function fieldsValid(): bool
    {
        return [] === $this->errors && [] === $this->added;
    }

    /**
     * Whether a validation must run for these values: a field is touched, and the errors are not
     * for these values, or a field was rejected.
     *
     * @param array<string, mixed> $fields
     *
     * @internal
     */
    public function needsValidation(array $fields): bool
    {
        if ([] === $this->touched && null === $this->groups) {
            return false;
        }

        return [] !== $this->rejected || $this->fields !== $fields;
    }

    /**
     * The groups of the validation: the groups of the last #[Validated] handler, or null for the
     * default group.
     *
     * @return non-empty-list<string>|null
     *
     * @internal
     */
    public function groups(): ?array
    {
        return $this->groups;
    }

    /**
     * @return list<string>
     *
     * @internal
     */
    public function rejected(): array
    {
        return $this->rejected;
    }

    /**
     * @return array{touched?: list<string>, groups?: non-empty-list<string>, errors?: array<string, string>, form?: array<string, string>, added?: array<string, string>}
     */
    public function toState(): array
    {
        return array_filter(['touched' => $this->touched, 'groups' => $this->groups, 'errors' => $this->errors, 'form' => $this->form, 'added' => $this->added], static fn (?array $v): bool => null !== $v && [] !== $v);
    }

    /**
     * The value of toState() again. A value with another form gives an empty validation.
     */
    public static function fromState(mixed $state): static
    {
        if (!\is_array($state)) {
            return new self();
        }

        $touched = $state['touched'] ?? [];
        $groups = \is_array($state['groups'] ?? null) ? array_values(array_filter($state['groups'], \is_string(...))) : [];
        $errors = $state['errors'] ?? [];
        $form = $state['form'] ?? [];
        $added = $state['added'] ?? [];

        return new self(
            \is_array($touched) ? array_values(array_filter($touched, \is_string(...))) : [],
            [] !== $groups ? $groups : null,
            \is_array($errors) ? array_filter($errors, \is_string(...)) : [],
            \is_array($form) ? array_filter($form, \is_string(...)) : [],
            \is_array($added) ? array_filter($added, \is_string(...)) : [],
        );
    }

    /**
     * Whether a field is one of the fields, a parent of the path of one (`address` for
     * `address.city`), or a field in one (`tags.0` for `tags`).
     *
     * @param array<string> $fields
     */
    private static function related(string $field, array $fields): bool
    {
        foreach ($fields as $other) {
            if ($other === $field || str_starts_with($field, $other.'.') || str_starts_with($other, $field.'.')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a field is the path, or a field under it (`lines.0.qty` for `lines`).
     */
    private static function under(string $field, string $path): bool
    {
        return $field === $path || str_starts_with($field, $path.'.');
    }
}
