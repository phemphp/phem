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

namespace Phem\Argument;

use Phem\Event;
use Phem\State\Violations;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\Serializer\Exception\ExtraAttributesException;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Exception\PartialDenormalizationException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Makes the object of a mapped parameter from the input of an event, and validates it. The
 * mappers of the attributes (Phem\Form\FormMapper, Phem\Detail\DetailMapper) give the input and
 * the options.
 *
 * @internal
 */
final class InputMapper
{
    /**
     * The objects of each event: the middleware and the value resolver get the same one.
     *
     * @var \WeakMap<Event, array<string, object>>
     */
    private \WeakMap $mapped;

    public function __construct(
        private readonly ?DenormalizerInterface $serializer = null,
        private readonly ?ValidatorInterface $validator = null,
    ) {
        $this->mapped = new \WeakMap();
    }

    /**
     * @param string                   $attribute       the short name of the attribute, for the messages
     * @param \Closure(): array<mixed> $data            the input. It can throw when the event has no valid input
     * @param array<string, mixed>     $context         the context of the Serializer
     * @param list<string>|null        $groups          the validation groups
     * @param bool                     $validatePartial whether an object with type errors is validated too: a
     *                                                  form shows all its errors, but the constraints of a
     *                                                  partial object only add noise to a message
     *
     * @throws RejectedInput when the object is not valid
     */
    public function map(Event $event, ArgumentMetadata $argument, string $attribute, \Closure $data, string $format, array $context = [], ?array $groups = null, bool $validatePartial = false): object
    {
        $parameter = $argument->getName();
        $class = (string) $argument->getType();

        $key = $attribute.' '.$parameter.'@'.$class;
        if (isset($this->mapped[$event][$key])) {
            return $this->mapped[$event][$key];
        }

        if (!class_exists($class)) {
            throw new \LogicException(\sprintf('The #[%s] parameter $%s needs the type of a class, "%s" given.', $attribute, $parameter, $class));
        }

        $serializer = $this->serializer ?? throw new \LogicException(\sprintf('#[%s] needs the Symfony Serializer: install symfony/serializer.', $attribute));

        [$object, $errors] = $this->denormalize($serializer, $data(), $class, $format, $context);
        if ([] !== $errors && !$validatePartial) {
            throw new RejectedInput($errors);
        }

        if (!$object instanceof $class) {
            throw new \LogicException(\sprintf('The Serializer gives "%s" for the #[%s] parameter $%s, not "%s".', get_debug_type($object), $attribute, $parameter, $class));
        }

        foreach ($this->validator?->validate($object, null, $groups) ?? [] as $violation) {
            $errors[Violations::field($violation->getPropertyPath())] ??= (string) $violation->getMessage();
        }

        if ([] !== $errors) {
            throw new RejectedInput($errors);
        }

        $this->mapped[$event] = [$key => $object] + ($this->mapped[$event] ?? []);

        return $object;
    }

    /**
     * The object, and the errors of the values that do not fit their types.
     *
     * @param array<mixed>         $data
     * @param class-string         $class
     * @param array<string, mixed> $context
     *
     * @return array{mixed, array<string, string>}
     *
     * @throws RejectedInput when the errors leave no object
     */
    private function denormalize(DenormalizerInterface $serializer, array $data, string $class, string $format, array $context): array
    {
        try {
            // The context of the attribute can't turn off the errors.
            return [$serializer->denormalize($data, $class, $format, ['collect_denormalization_errors' => true] + $context), []];
        } catch (PartialDenormalizationException $e) {
            $paths = array_map(static fn (NotNormalizableValueException $error): string => (string) $error->getPath(), $e->getNotNormalizableValueErrors());

            return [$e->getData(), $this->rejected([...$paths, ...$e->getExtraAttributesError()?->getExtraAttributes() ?? []])];
        } catch (ExtraAttributesException $e) {
            // An extra field with `allow_extra_attributes: false`.
            $errors = $this->rejected($e->getExtraAttributes());

            throw [] !== $errors ? new RejectedInput($errors, $e) : $e;
        } catch (NotNormalizableValueException $e) {
            // An error that the Serializer does not collect: the missing or unknown type of a
            // #[DiscriminatorMap], for example.
            throw new RejectedInput($this->rejected([(string) $e->getPath()]), $e);
        }
    }

    /**
     * @template T of array<array-key, string>
     *
     * @param T $paths
     *
     * @return (T is non-empty-array ? non-empty-array<string, string> : array<string, string>)
     */
    private function rejected(array $paths): array
    {
        return [] === $paths ? [] : array_fill_keys(array_map(Violations::field(...), $paths), Violations::rejected($this->validator));
    }
}
