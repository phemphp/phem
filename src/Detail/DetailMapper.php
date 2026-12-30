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

use Phem\Argument\InputMapper;
use Phem\Argument\RejectedInput;
use Phem\Attribute\MapDetail;
use Phem\Event;
use Phem\Form\ArgumentMapper;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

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

    public function __construct(private readonly InputMapper $input = new InputMapper())
    {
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
        $groups = [] !== $attribute->validationGroups ? $attribute->validationGroups : null;

        try {
            // The `json` format keeps the JSON types: "0" for an int property is an error, not a cast.
            return $this->input->map($event, $argument, 'MapDetail', fn (): array => $this->data($event, $argument->getName()), 'json', $attribute->serializationContext, $groups);
        } catch (RejectedInput $e) {
            throw new InvalidDetail($e->errors, $e->getPrevious());
        }
    }

    /**
     * @return array<mixed>
     *
     * @throws InvalidDetail when the detail is not a JSON object
     */
    private function data(Event $event, string $parameter): array
    {
        if ('call' !== $event->type) {
            throw new \LogicException(\sprintf('The #[MapDetail] parameter $%s maps the detail of a `phem:call` event, but the event is "%s": use it in an onCall handler.', $parameter, $event->type));
        }

        // The browser builds the detail: a value that is not a JSON object is a bad request. An
        // empty JSON object decodes to [].
        if (!\is_array($event->detail) || ([] !== $event->detail && array_is_list($event->detail))) {
            throw new InvalidDetail(['' => self::NOT_AN_OBJECT]);
        }

        return $event->detail;
    }
}
