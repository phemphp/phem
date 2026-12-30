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

namespace Phem\Tests\Runtime;

use Phem\Argument\CallableArguments;
use Phem\Argument\InputMapper;
use Phem\Argument\MappedArgumentValueResolver;
use Phem\Attribute\MapDetail;
use Phem\Attribute\State;
use Phem\Attribute\Transactional;
use Phem\Detail\DetailMapper;
use Phem\Detail\InvalidDetail;
use Phem\Event;
use Phem\Handler\HandlerCall;
use Phem\Handler\HandlerInvoker;
use Phem\Handler\HandlerMiddleware;
use Phem\Handler\MappedArgumentsMiddleware;
use Phem\Handler\TransactionalMiddleware;
use Phem\Tests\Fixtures\MoveCard;
use Phem\Tests\Fixtures\Replies;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\PropertyInfo\PropertyInfoExtractor;
use Symfony\Component\Serializer\Attribute\DiscriminatorMap;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Mapping\ClassDiscriminatorFromClassMetadata;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\Normalizer\ArrayDenormalizer;
use Symfony\Component\Serializer\Normalizer\BackedEnumNormalizer;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Validator\Validation as SymfonyValidation;

/** The map of the detail of an event to a #[MapDetail] parameter (see Phem\Attribute\MapDetail). */
final class MapDetailTest extends TestCase
{
    public function testTheDetailGetsTheTypesOfTheProperties(): void
    {
        $move = self::mapper()->map(self::call(['id' => 'b', 'index' => 0, 'list' => 'done']), self::argument());

        self::assertEquals(new MoveCard('b', 0, 'done'), $move);
    }

    public function testAValueOfTheWrongTypeIsAnError(): void
    {
        try {
            self::mapper()->map(self::call(['id' => 'b', 'index' => '0', 'list' => 'done']), self::argument());
            self::fail('The detail is valid.');
        } catch (InvalidDetail $e) {
            // The JSON types: no cast of "0" to 0.
            self::assertSame(['index' => 'This value is not valid.'], $e->errors);
        }
    }

    public function testTheViolationsAreTheErrors(): void
    {
        try {
            self::mapper()->map(self::call(['id' => 'b', 'index' => -1, 'list' => 'done']), self::argument());
            self::fail('The detail is valid.');
        } catch (InvalidDetail $e) {
            self::assertSame(['index' => 'This value should be either positive or zero.'], $e->errors);
            // An HttpExceptionInterface: the kernel gives a 400 response.
            self::assertSame(400, $e->getStatusCode());
        }
    }

    public function testADetailThatIsNotAnObjectIsAnError(): void
    {
        foreach ([null, 'text', 3, ['b', 0]] as $detail) {
            try {
                self::mapper()->map(self::call($detail), self::argument());
                self::fail(\sprintf('The detail %s is valid.', json_encode($detail)));
            } catch (InvalidDetail $e) {
                self::assertSame(['' => 'The detail is not an object.'], $e->errors);
                self::assertSame('The detail of the call is not valid: The detail is not an object.', $e->getMessage());
            }
        }
    }

    public function testAnEmptyObjectIsAnObject(): void
    {
        try {
            self::mapper()->map(self::call([]), self::argument());
            self::fail('The empty detail is valid.');
        } catch (InvalidDetail $e) {
            self::assertSame(['id', 'index'], array_keys($e->errors));
        }
    }

    public function testAMissingKeyIsAnError(): void
    {
        try {
            self::mapper()->map(self::call(['index' => 0]), self::argument());
            self::fail('The detail without "id" is valid.');
        } catch (InvalidDetail $e) {
            self::assertSame(['id'], array_keys($e->errors));
            self::assertSame(400, $e->getStatusCode());
        }
    }

    public function testAMapNeedsACallEvent(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The #[MapDetail] parameter $move maps the detail of a `phem:call` event, but the event is "click": use it in an onCall handler.');

        self::mapper()->map(new Event('click'), self::argument());
    }

    public function testAMissingOrUnknownTypeOfADiscriminatorMapIsAnError(): void
    {
        foreach ([['radius' => 2], ['type' => 'square', 'radius' => 2]] as $detail) {
            try {
                self::mapper()->map(self::call($detail), self::argument(type: DetailShape::class));
                self::fail(\sprintf('The detail %s is valid.', json_encode($detail)));
            } catch (InvalidDetail $e) {
                self::assertSame(400, $e->getStatusCode());
                self::assertInstanceOf(NotNormalizableValueException::class, $e->getPrevious());
            }
        }

        self::assertInstanceOf(DetailCircle::class, self::mapper()->map(self::call(['type' => 'circle', 'radius' => 2]), self::argument(type: DetailShape::class)));
    }

    public function testTheValidationGroups(): void
    {
        $mapper = self::mapper();
        self::assertInstanceOf(MoveCard::class, $mapper->map(self::call(['id' => 'b', 'index' => 0]), self::argument()));

        try {
            $mapper->map(self::call(['id' => 'b', 'index' => -1]), self::argument(new MapDetail(validationGroups: ['strict'])));
            self::fail('The detail is valid.');
        } catch (InvalidDetail $e) {
            // Only the constraints of the group.
            self::assertSame(['note' => 'This value should not be blank.'], $e->errors);
        }
    }

    public function testTheSerializationContext(): void
    {
        $mapper = self::mapper();
        $detail = ['id' => 'b', 'index' => 0, 'admin' => true];
        self::assertInstanceOf(MoveCard::class, $mapper->map(self::call($detail), self::argument()));

        try {
            $mapper->map(self::call($detail), self::argument(new MapDetail(serializationContext: ['allow_extra_attributes' => false])));
            self::fail('The detail is valid.');
        } catch (InvalidDetail $e) {
            self::assertSame(['admin' => 'This value is not valid.'], $e->errors);
        }

        try {
            // The context can't turn off the errors.
            $mapper->map(self::call(['id' => 'b', 'index' => 'first']), self::argument(new MapDetail(serializationContext: ['collect_denormalization_errors' => false])));
            self::fail('The detail is valid.');
        } catch (InvalidDetail $e) {
            self::assertSame(['index' => 'This value is not valid.'], $e->errors);
        }
    }

    public function testTheMessageListsTheViolations(): void
    {
        $this->expectException(InvalidDetail::class);
        $this->expectExceptionMessage('The detail of the call is not valid: "id": This value should not be blank. "index": This value should be either positive or zero.');

        self::mapper()->map(self::call(['id' => '', 'index' => -1]), self::argument());
    }

    public function testTheResolverGivesTheObjectThatTheMiddlewareMapped(): void
    {
        $mapper = self::mapper();
        $event = self::call(['id' => 'b', 'index' => 0]);
        $mapped = $mapper->map($event, self::argument());

        $request = new Request(attributes: [CallableArguments::EVENT => $event]);

        self::assertSame([$mapped], [...new MappedArgumentValueResolver([$mapper])->resolve($request, self::argument())]);
        self::assertSame([], [...new MappedArgumentValueResolver([$mapper])->resolve($request, new ArgumentMetadata('move', MoveCard::class, false, false, null))]);
    }

    public function testTheResolverNeedsAnEvent(): void
    {
        $this->expectExceptionMessage('The #[MapDetail] parameter $move maps the input of an event: use it in an event handler.');

        [...new MappedArgumentValueResolver([self::mapper()])->resolve(new Request(), self::argument())];
    }

    public function testAMapNeedsTheSerializer(): void
    {
        $this->expectExceptionMessage('#[MapDetail] needs the Symfony Serializer: install symfony/serializer.');

        new DetailMapper()->map(self::call([]), self::argument());
    }

    public function testAMapNeedsAClass(): void
    {
        $this->expectExceptionMessage('The #[MapDetail] parameter $move needs the type of a class, "array" given.');

        self::mapper()->map(self::call([]), self::argument(new MapDetail(), 'array'));
    }

    public function testAValidDetailRunsTheHandlerWithTheObject(): void
    {
        $component = new DetailComponent();

        self::invoker()->invoke($component->move(...), self::call(['id' => 'b', 'index' => 0, 'list' => 'done']), Replies::make());

        self::assertSame('b to done at 0', $component->moved);
    }

    public function testAnInvalidDetailStopsTheHandlerBeforeTheTransaction(): void
    {
        $component = new DetailComponent();
        $transactions = new CountingTransactions();

        try {
            self::invoker(new TransactionalMiddleware($transactions))->invoke($component->move(...), self::call(['id' => 'b', 'index' => -1]), Replies::make());
            self::fail('The detail is valid.');
        } catch (InvalidDetail $e) {
            self::assertSame(['index' => 'This value should be either positive or zero.'], $e->errors);
        }

        self::assertSame('', $component->moved);
        self::assertSame(0, $transactions->runs);
    }

    public function testACallInTheMarkupCanNotGiveAMapDetailParameter(): void
    {
        $component = new DetailComponent();

        // A call of the other parameters is fine.
        self::assertInstanceOf(\Closure::class, HandlerCall::bind($component->moveTo(...), ['done']));

        $this->expectExceptionMessage('The parameter $move of the handler "move()" has #[MapDetail]: the event gives its value, so the call in the markup can\'t give it an argument.');

        HandlerCall::bind($component->move(...), [new MoveCard('b', 0)]);
    }

    private static function argument(MapDetail $attribute = new MapDetail(), string $type = MoveCard::class): ArgumentMetadata
    {
        return new ArgumentMetadata('move', $type, false, false, null, attributes: [$attribute]);
    }

    private static function call(mixed $detail): Event
    {
        return new Event('call', detail: $detail);
    }

    private static function mapper(): DetailMapper
    {
        $types = new PropertyInfoExtractor([], [new ReflectionExtractor()]);
        $metadata = new ClassMetadataFactory(new AttributeLoader());
        $serializer = new Serializer([new BackedEnumNormalizer(), new DateTimeNormalizer(), new ArrayDenormalizer(), new ObjectNormalizer($metadata, propertyTypeExtractor: $types, classDiscriminatorResolver: new ClassDiscriminatorFromClassMetadata($metadata))]);

        return new DetailMapper(new InputMapper($serializer, SymfonyValidation::createValidatorBuilder()->enableAttributeMapping()->getValidator()));
    }

    /** The mapped_arguments middleware and the resolver with the same mapper, as the services. */
    private static function invoker(?HandlerMiddleware $inner = null): HandlerInvoker
    {
        $mapper = self::mapper();
        $resolver = new ArgumentResolver(null, [new MappedArgumentValueResolver([$mapper]), ...ArgumentResolver::getDefaultArgumentValueResolvers()]);

        return new HandlerInvoker(array_filter([new MappedArgumentsMiddleware([$mapper]), $inner]), new CallableArguments($resolver));
    }
}

#[Transactional]
final class DetailComponent
{
    #[State] public string $moved = '';
    public function move(#[MapDetail] MoveCard $move): void
    {
        $this->moved = \sprintf('%s to %s at %d', $move->id, $move->list, $move->index);
    }

    public function moveTo(string $list, #[MapDetail] MoveCard $move): void
    {
        $this->moved = \sprintf('%s to %s at %d', $move->id, $list, $move->index);
    }
}

#[DiscriminatorMap(typeProperty: 'type', mapping: ['circle' => DetailCircle::class])]
abstract class DetailShape
{
}

final class DetailCircle extends DetailShape
{
    public int $radius = 0;
}
