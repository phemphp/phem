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

namespace Phem\State;

use Phem\Binding\ComponentName;
use Phem\Metadata\ComponentMetadata;
use Phem\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Validates the #[Assert] constraints of a component with a Validation property (see
 * Phem\Validation), and keeps the first error of each touched field in it.
 */
final class StateValidator
{
    public function __construct(
        private readonly ?ValidatorInterface $validator = null,
        private readonly ComponentMetadata $metadata = new ComponentMetadata(),
        private readonly StateAccessor $state = new StateAccessor(),
    ) {
    }

    /**
     * Touches the bound fields that the user changed, and removes the errors that a handler added
     * to them (see Validation::withError()).
     *
     * @param array<string, bool> $fields field => whether its value fit the type: a property, or a path (`address.city`)
     */
    public function touch(object $component, array $fields): void
    {
        $property = $this->metadata->validationProperty($component::class);
        if (null === $property || [] === $fields) {
            return;
        }

        $accepted = array_keys(array_filter($fields));
        $rejected = array_keys(array_filter($fields, static fn (bool $fits): bool => !$fits));
        $property->setValue($component, self::of($property, $component)->touch(...$accepted)->reject(...$rejected)->changed(...array_keys($fields)));
    }

    /**
     * Validates a component after the handlers of an event, when its errors are not for its
     * current values.
     */
    public function settle(object $component): void
    {
        $property = $this->metadata->validationProperty($component::class);
        if (null === $property) {
            return;
        }

        $validation = self::of($property, $component);
        if ($validation->needsValidation($this->fields($component, $property))) {
            $this->validate($component, $property, $validation);
        }
    }

    /**
     * Touches all the fields, and validates the component (see Phem\Attribute\Validated).
     *
     * @param list<string> $groups no group is the default group
     *
     * @return bool whether the component has no error
     */
    public function submit(object $component, array $groups): bool
    {
        $property = $this->metadata->validationProperty($component::class) ?? throw new \LogicException(\sprintf('A #[Validated] handler needs a #[State] property of the type Phem\Validation in <%s>.', ComponentName::short($component::class)));

        // The errors of a form do not stop the handler: its map runs after (see MappedArgumentsMiddleware).
        return $this->validate($component, $property, self::of($property, $component)->touchAll($groups))->fieldsValid();
    }

    /**
     * Removes the errors that the handlers added before a submit of a handler with no
     * #[Validated]: the handler finds them again.
     */
    public function submitted(object $component): void
    {
        $property = $this->metadata->validationProperty($component::class);
        if (null === $property) {
            return;
        }

        $property->setValue($component, self::of($property, $component)->submitted());
    }

    /**
     * Keeps the errors of the mapped parameters (#[MapForm], #[MapUploadedFile]) in the Validation
     * of the component. They replace the errors of the last map: no error removes them.
     *
     * @param array<string, string> $errors the first error of each field
     *
     * @return bool whether the component has a Validation property that keeps them
     */
    public function mapped(?object $component, array $errors): bool
    {
        $property = null !== $component ? $this->metadata->validationProperty($component::class) : null;
        if (null === $property) {
            return false;
        }

        $property->setValue($component, self::of($property, $component)->mapped($errors));

        return true;
    }

    private function validate(object $component, \ReflectionProperty $property, Validation $validation): Validation
    {
        $validator = $this->validator ?? throw new \LogicException('Live validation needs the Symfony Validator: install symfony/validator.');

        $errors = [];
        foreach ($validator->validate($component, null, $validation->groups()) as $violation) {
            $errors[Violations::field($violation->getPropertyPath())] ??= (string) $violation->getMessage();
        }

        // The translated message, as the other errors.
        if ([] !== $validation->rejected()) {
            $message = Violations::rejected($validator);
            foreach ($validation->rejected() as $field) {
                $errors[$field] = $message;
            }
        }

        $validation = $validation->validated($errors, $this->fields($component, $property));
        $property->setValue($component, $validation);

        return $validation;
    }

    /**
     * The JSON values of the #[State] properties, but the Validation: the errors are for them.
     *
     * @return array<string, mixed>
     */
    private function fields(object $component, \ReflectionProperty $validation): array
    {
        $fields = $this->state->export($component);
        unset($fields[$validation->getName()]);

        return $fields;
    }

    private static function of(\ReflectionProperty $property, object $component): Validation
    {
        $validation = $property->isInitialized($component) ? $property->getValue($component) : null;

        return $validation instanceof Validation ? $validation : new Validation();
    }
}
