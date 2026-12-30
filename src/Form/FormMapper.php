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

namespace Phem\Form;

use Phem\Argument\InputMapper;
use Phem\Argument\RejectedInput;
use Phem\Attribute\MapForm;
use Phem\Event;
use Phem\Http\FormFields;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * Maps the form fields of an event to the object of a #[MapForm] parameter, and validates it
 * (see Phem\Attribute\MapForm).
 */
final class FormMapper implements ArgumentMapper
{
    public function __construct(private readonly InputMapper $input = new InputMapper())
    {
    }

    public function attribute(): string
    {
        return MapForm::class;
    }

    /**
     * @throws InvalidInput when the object is not valid
     */
    public function map(Event $event, ArgumentMetadata $argument): object
    {
        $attribute = $argument->getAttributesOfType(MapForm::class)[0] ?? new MapForm();

        // A date field has the format of its input type (`Y-m-d` for `date`): the loose parser of
        // the Serializer reads all of them, after the default format.
        $context = $attribute->serializationContext + ['filter_bool' => true, 'datetime_format' => null];
        $groups = [] !== $attribute->validationGroups ? $attribute->validationGroups : null;

        try {
            return $this->input->map($event, $argument, 'MapForm', fn (): array => $this->data($event, $attribute->name), 'csv', $context, $groups, validatePartial: true);
        } catch (RejectedInput $e) {
            $errors = [];
            foreach ($e->errors as $path => $error) {
                $errors[$this->field($attribute->name, (string) $path)] = $error;
            }

            throw new InvalidInput($errors, $e->getPrevious());
        }
    }

    /**
     * The fields of the event in nested arrays, or the fields with the prefix of the name.
     *
     * @return array<array-key, mixed>
     */
    private function data(Event $event, ?string $name): array
    {
        $fields = [];
        foreach ($event->form as $field => $values) {
            foreach ((array) $values as $value) {
                $fields[] = [(string) $field, (string) $value];
            }
        }

        $data = FormFields::nested($fields);
        if (null === $name) {
            return $data;
        }

        return \is_array($data[$name] ?? null) ? $data[$name] : [];
    }

    /**
     * The field of an error, as the Validation of the component keeps it: `dates.from`.
     */
    private function field(?string $name, string $field): string
    {
        if (null === $name) {
            return $field;
        }

        return '' === $field ? $name : $name.'.'.$field;
    }
}
