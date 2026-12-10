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

namespace Phem\Detail;

use Phem\Attribute\MapDetail;
use Phem\Event;
use Phem\Form\ArgumentMapper;
use Phem\State\Violations;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\Serializer\Exception\ExtraAttributesException;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Exception\PartialDenormalizationException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Maps the detail of an event to the object of a #[MapDetail] parameter, and validates it (see
 * Phem\Attribute\MapDetail). Its InvalidDetail is a 400, not an InvalidInput: no field shows the
 * errors of a detail, so Phem\Handler\MappedArgumentsMiddleware does not catch it.
 */
final class DetailMapper implements ArgumentMapper
{
    /**
     * The error of a detail that is not a JSON object.
     */
    private const NOT_AN_OBJECT = 'The detail is not an object.';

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
        return MapDetail::class;
    }

    /**
     * @throws InvalidDetail when the object is not valid
     */
    public function map(Event $event, ArgumentMetadata $argument): object
    {
        $attribute = $argument->getAttributesOfType(MapDetail::class)[0] ?? new MapDetail();
        $parameter = $argument->getName();
        $class = (string) $argument->getType();

        $key = $parameter.'@'.$class;
        if (isset($this->mapped[$event][$key])) {
            return $this->mapped[$event][$key];
        }

        if (!class_exists($class)) {
            throw new \LogicException(\sprintf('The #[MapDetail] parameter $%s needs the type of a class, "%s" given.', $parameter, $class));
        }

        $serializer = $this->serializer ?? throw new \LogicException('#[MapDetail] needs the Symfony Serializer: install symfony/serializer.');

        if ('call' !== $event->type) {
            throw new \LogicException(\sprintf('The #[MapDetail] parameter $%s maps the detail of a `phem:call` event, but the event is "%s": use it in an onCall handler.', $parameter, $event->type));
        }

        // The browser builds the detail: a value that is not a JSON object is a bad request. An
        // empty JSON object decodes to [].
        if (!\is_array($event->detail) || ([] !== $event->detail && array_is_list($event->detail))) {
            throw new InvalidDetail(['' => self::NOT_AN_OBJECT]);
        }

        // The context of the attribute can't turn off the errors. The `json` format keeps the
        // JSON types: "0" for an int property is an error, not a cast.
        $context = ['collect_denormalization_errors' => true] + $attribute->serializationContext;

        $errors = [];
        try {
            $object = $serializer->denormalize($event->detail, $class, 'json', $context);
        } catch (PartialDenormalizationException $e) {
            $object = $e->getData();
            $rejected = Violations::rejected($this->validator);

            foreach ($e->getNotNormalizableValueErrors() as $error) {
                $errors[Violations::field((string) $error->getPath())] = $rejected;
            }

            foreach ($e->getExtraAttributesError()?->getExtraAttributes() ?? [] as $extra) {
                $errors[Violations::field((string) $extra)] = $rejected;
            }

            // No field shows the errors: the constraints of a partial object only add noise to
            // the message (a readonly property that the constructor did not set is blank).
            if ([] !== $errors) {
                throw new InvalidDetail($errors);
            }
        } catch (ExtraAttributesException $e) {
            // An extra key with `allow_extra_attributes: false`: there is no object to validate.
            $rejected = Violations::rejected($this->validator);

            foreach ($e->getExtraAttributes() as $extra) {
                $errors[Violations::field((string) $extra)] = $rejected;
            }

            throw [] !== $errors ? new InvalidDetail($errors) : $e;
        } catch (NotNormalizableValueException $e) {
            // An error that the Serializer does not collect: the missing or unknown type of a
            // #[DiscriminatorMap], for example.
            throw new InvalidDetail([Violations::field((string) $e->getPath()) => Violations::rejected($this->validator)], $e);
        }

        if (!$object instanceof $class) {
            throw new \LogicException(\sprintf('The Serializer gives "%s" for the #[MapDetail] parameter $%s, not "%s".', get_debug_type($object), $parameter, $class));
        }

        foreach ($this->validator?->validate($object, null, [] !== $attribute->validationGroups ? $attribute->validationGroups : null) ?? [] as $violation) {
            $errors[Violations::field($violation->getPropertyPath())] ??= (string) $violation->getMessage();
        }

        if ([] !== $errors) {
            throw new InvalidDetail($errors);
        }

        $this->mapped[$event] = [$key => $object] + ($this->mapped[$event] ?? []);

        return $object;
    }
}
