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

use Phem\Attribute\MapForm;
use Phem\Event;
use Phem\Http\FormFields;
use Phem\State\Violations;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\Serializer\Exception\ExtraAttributesException;
use Symfony\Component\Serializer\Exception\PartialDenormalizationException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Maps the form fields of an event to the object of a #[MapForm] parameter, and validates it
 * (see Phem\Attribute\MapForm).
 */
final class FormMapper implements ArgumentMapper
{
    /**
     * @var \WeakMap<Event, array<string, object>>
     */
    private \WeakMap $mapped;

    public function __construct(
        private readonly ?DenormalizerInterface $serializer = null,
        private readonly ?ValidatorInterface $validator = null,
    ) {
        $this->mapped = new \WeakMap();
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

        return $this->object($event, $argument->getName(), (string) $argument->getType(), $attribute);
    }

    /**
     * @param string $parameter the name of the parameter of the handler
     * @param string $class     the type of the parameter
     *
     * @throws InvalidInput when the object is not valid
     */
    private function object(Event $event, string $parameter, string $class, MapForm $attribute): object
    {
        $key = $parameter.'@'.$class;
        if (isset($this->mapped[$event][$key])) {
            return $this->mapped[$event][$key];
        }

        if (!class_exists($class)) {
            throw new \LogicException(\sprintf('The #[MapForm] parameter $%s needs the type of a class, "%s" given.', $parameter, $class));
        }

        $serializer = $this->serializer ?? throw new \LogicException('#[MapForm] needs the Symfony Serializer: install symfony/serializer.');

        // The context of the attribute can't turn off the errors: they are the errors of the form.
        // A date field has the format of its input type (`Y-m-d` for `date`): the loose parser of
        // the Serializer reads all of them, after the default format.
        $context = ['collect_denormalization_errors' => true] + $attribute->serializationContext + ['filter_bool' => true, 'datetime_format' => null];

        $errors = [];
        try {
            $object = $serializer->denormalize($this->data($event, $attribute->name), $class, 'csv', $context);
        } catch (PartialDenormalizationException $e) {
            $object = $e->getData();
            $rejected = Violations::rejected($this->validator);
            foreach ($e->getNotNormalizableValueErrors() as $error) {
                $errors[$this->field($attribute->name, (string) $error->getPath())] = $rejected;
            }

            foreach ($e->getExtraAttributesError()?->getExtraAttributes() ?? [] as $extra) {
                $errors[$this->field($attribute->name, (string) $extra)] = $rejected;
            }
        } catch (ExtraAttributesException $e) {
            // An extra field with `allow_extra_attributes: false`: there is no object to validate.
            $rejected = Violations::rejected($this->validator);
            foreach ($e->getExtraAttributes() as $extra) {
                $errors[$this->field($attribute->name, (string) $extra)] = $rejected;
            }

            throw [] !== $errors ? new InvalidInput($errors) : $e;
        }

        if (!$object instanceof $class) {
            throw new \LogicException(\sprintf('The Serializer gives "%s" for the #[MapForm] parameter $%s, not "%s".', get_debug_type($object), $parameter, $class));
        }

        // The constraints of the other fields too: a submit shows all the errors.
        foreach ($this->validator?->validate($object, null, [] !== $attribute->validationGroups ? $attribute->validationGroups : null) ?? [] as $violation) {
            $errors[$this->field($attribute->name, $violation->getPropertyPath())] ??= (string) $violation->getMessage();
        }

        if ([] !== $errors) {
            throw new InvalidInput($errors);
        }

        $this->mapped[$event] = [$key => $object] + ($this->mapped[$event] ?? []);

        return $object;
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
    private function field(?string $name, string $path): string
    {
        $field = Violations::field($path);
        if (null === $name) {
            return $field;
        }

        return '' === $field ? $name : $name.'.'.$field;
    }
}
