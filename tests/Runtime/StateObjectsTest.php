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

use Phem\Attribute\State;
use Phem\Handler\ObjectIdentifier;
use Phem\Metadata\ComponentMetadata;
use Phem\State\StateAccessor;
use Phem\State\StateObjects;
use Phem\State\StateRoundTrip;
use Phem\State\StateTypes;
use Phem\State\StateValidator;
use Phem\State\Type\BackedEnumType;
use Phem\State\Type\ObjectType;
use Phem\State\Type\StateValueType;
use Phem\Tests\Fixtures\PetDraft;
use Phem\Tests\Fixtures\PetHome;
use Phem\Tests\Fixtures\PetToy;
use Phem\Tests\Fixtures\Size;
use Phem\Validation;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PropertyInfo\Extractor\PhpStanExtractor;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\PropertyInfo\PropertyInfoExtractor;
use Symfony\Component\PropertyInfo\PropertyTypeExtractorInterface;
use Symfony\Component\Serializer\Normalizer\ArrayDenormalizer;
use Symfony\Component\Serializer\Normalizer\BackedEnumNormalizer;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validation as SymfonyValidation;

final class StateObjectsTest extends TestCase
{
    public function testAnObjectOfAClassIsAStateObject(): void
    {
        $types = new \ReflectionClass(TypedState::class);

        self::assertSame(PetDraft::class, StateObjects::classOf($types->getProperty('draft')->getType()));
        self::assertSame(\DateTimeInterface::class, StateObjects::classOf($types->getProperty('date')->getType()), 'an interface');
        self::assertNull(StateObjects::classOf($types->getProperty('size')->getType()), 'an enum');
        self::assertNull(StateObjects::classOf($types->getProperty('validation')->getType()), 'a StateValue');
        self::assertNull(StateObjects::classOf($types->getProperty('name')->getType()));
        self::assertNull(StateObjects::classOf($types->getProperty('any')->getType()));
        self::assertSame(['draft', 'date'], array_map(static fn (array $o): string => $o[0]->getName(), new ComponentMetadata()->stateObjects(TypedState::class)));
    }

    public function testTheStateRestoresAnObject(): void
    {
        $state = self::accessor();
        $component = new TypedState();
        $component->draft->name = 'Bella';
        $component->draft->size = Size::Large;
        $component->draft->born = new \DateTimeImmutable('2022-01-31T00:00:00+00:00');
        $component->draft->home->city = 'Bergen';

        $exported = $state->export($component);
        self::assertSame(['name' => 'Bella', 'age' => null, 'size' => 'l', 'born' => '2022-01-31T00:00:00+00:00', 'home' => ['city' => 'Bergen'], 'toys' => [], 'kind' => 'dog'], $exported['draft']);
        self::assertSame('2026-11-08T10:00:00+00:00', $exported['date']);

        $copy = new TypedState();
        $copy->date = null;
        $state->restore($copy, json_decode(json_encode($exported, \JSON_THROW_ON_ERROR), true, 512, \JSON_THROW_ON_ERROR));

        self::assertEquals($component->draft, $copy->draft);
        self::assertNotSame($component->draft, $copy->draft);
        self::assertEquals($component->date, $copy->date);
    }

    public function testTheStateRestoresAListOfObjects(): void
    {
        $state = self::accessor();
        $component = new TypedState();
        $ball = new PetToy();
        $ball->name = 'Ball';
        $bone = new PetToy();
        $bone->name = 'Bone';
        $bone->count = 3;
        $bone->bought = new \DateTimeImmutable('2022-01-31T00:00:00+00:00');
        $component->draft->toys = [$ball, $bone];

        $exported = $state->export($component);
        self::assertSame([['name' => 'Ball', 'count' => 1, 'bought' => null], ['name' => 'Bone', 'count' => 3, 'bought' => '2022-01-31T00:00:00+00:00']], $exported['draft']['toys']);

        $copy = new TypedState();
        $state->restore($copy, json_decode(json_encode($exported, \JSON_THROW_ON_ERROR), true, 512, \JSON_THROW_ON_ERROR));

        self::assertContainsOnlyInstancesOf(PetToy::class, $copy->draft->toys);
        self::assertEquals($component->draft, $copy->draft);
    }

    public function testAListOfObjectsNeedsTheTypeOfItsItems(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('<TypedState> keeps a PetToy object in #[State] $draft.toys.0, but the next event gets an array: the Serializer does not know its type. Give UntypedToys::$toys a "@var list<PetToy>" tag (or another list or map of PetToy), and install symfony/property-info, phpstan/phpdoc-parser and phpdocumentor/type-resolver with composer require (not --dev).');

        self::objects()->toState(new UntypedToys(), TypedState::class, 'draft');
    }

    public function testAListOfObjectsNeedsTheExtractorOfTheDocblock(): void
    {
        $draft = new PetDraft();
        $draft->toys = [new PetToy()];
        $objects = new StateObjects(self::serializer(new ReflectionExtractor()));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('<TypedState> keeps a PetToy object in #[State] $draft.toys.0, but the next event gets an array: the Serializer does not know its type. Give PetDraft::$toys a "@var list<PetToy>" tag');

        $objects->toState($draft, TypedState::class, 'draft');
    }

    public function testAListOfObjectsNeedsTheTypeOfItsItemsAtAnyDepth(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('<TypedState> keeps a PetToy object in #[State] $draft.boxes.red.0, but the next event gets an array: the Serializer does not know its type. Give UntypedBoxes::$boxes a "@var list<PetToy>" tag');

        self::objects()->toState(new UntypedBoxes(), TypedState::class, 'draft');
    }

    public function testAListOfEnumsNeedsTheTypeOfItsItems(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('<TypedState> keeps a Size object in #[State] $draft.sizes.0, but the next event gets a value of type string: the Serializer does not know its type. Give UntypedSizes::$sizes a "@var list<Size>" tag');

        self::objects()->toState(new UntypedSizes(), TypedState::class, 'draft');
    }

    public function testTheStateRestoresAMapOfListsOfObjects(): void
    {
        $objects = self::objects();
        $boxes = new ToyBoxes();
        $boxes->boxes['red'][0]->name = 'Ball';

        $state = $objects->toState($boxes, TypedState::class, 'draft');
        self::assertSame(['boxes' => ['red' => [['name' => 'Ball', 'count' => 1, 'bought' => null]], 'blue' => []]], $state);

        $copy = $objects->fromState(ToyBoxes::class, json_decode(json_encode($state, \JSON_THROW_ON_ERROR), true, 512, \JSON_THROW_ON_ERROR));

        self::assertContainsOnlyInstancesOf(PetToy::class, $copy->boxes['red']);
        self::assertEquals($boxes, $copy);
    }

    public function testTheStateRestoresAListOfAUnionOfAnEnumAndAClass(): void
    {
        $objects = self::objects();
        $things = new EnumOrToys();

        $copy = $objects->fromState(EnumOrToys::class, $objects->toState($things, TypedState::class, 'draft'));

        self::assertEquals($things, $copy, 'the enum is not the class of the items');
    }

    public function testTheStateRestoresAListOfAUnionOfADateAndAClass(): void
    {
        $objects = self::objects();
        $things = new DateOrToys();

        $copy = $objects->fromState(DateOrToys::class, $objects->toState($things, TypedState::class, 'draft'));

        self::assertEquals($things, $copy, 'the date is not the class of the items');
    }

    public function testTheStateRestoresAListInAUnionType(): void
    {
        $objects = self::objects();
        $toys = new ToysOrName();

        $copy = $objects->fromState(ToysOrName::class, $objects->toState($toys, TypedState::class, 'draft'));

        self::assertEquals($toys, $copy);
    }

    public function testAListOfObjectsKeepsOnlyObjectsOfTheTypeOfItsItems(): void
    {
        $draft = new PetDraft();
        // @phpstan-ignore assign.propertyType (an item of another class)
        $draft->toys = [new PetToy(), new PetHome()];

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('<TypedState> keeps a PetHome object in #[State] $draft.toys.1, but the next event gets a PetToy: the Serializer gives the items of PetDraft::$toys the class of its type. Keep only PetToy objects in it, or map the classes with #[DiscriminatorMap].');

        self::objects()->toState($draft, TypedState::class, 'draft');
    }

    public function testAListOfObjectsKeepsNoSubclassOfTheTypeOfItsItems(): void
    {
        $lines = new Lines();
        $lines->lines = [new Line(), new SpecialLine()];

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('<TypedState> keeps a SpecialLine object in #[State] $draft.lines.1, but the next event gets a Line: the Serializer gives the items of Lines::$lines the class of its type.');

        self::objects()->toState($lines, TypedState::class, 'draft');
    }

    public function testAListOfAnInterfaceNeedsADiscriminatorMap(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('<TypedState> keeps Circle objects in arrays of #[State] $draft, but the Serializer cannot restore them on the next event (');

        self::objects()->toState(new Shapes(), TypedState::class, 'draft');
    }

    public function testAnObjectInAnArrayShapeIsNotRestored(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('<TypedState> keeps a PetToy object in #[State] $draft.rows.0.toy, but the next event gets an array: the Serializer does not know its type. Give ToyRows::$rows a "@var list<PetToy>" tag');

        self::objects()->toState(new ToyRows(), TypedState::class, 'draft');
    }

    public function testAListOfObjectsKeepsItsObjectsAtTheDepthOfItsType(): void
    {
        $draft = new PetDraft();
        // @phpstan-ignore assign.propertyType (a list in a list)
        $draft->toys = [[new PetToy()]];

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('<TypedState> keeps a PetToy object in #[State] $draft.toys.0.0, but the next event gets null');

        self::objects()->toState($draft, TypedState::class, 'draft');
    }

    public function testAListInALostObjectIsChecked(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('<TypedState> keeps a PetToy object in #[State] $draft.box.items.0, but the next event gets an array: the Serializer does not know its type. Give TypedBox::$items a "@var list<PetToy>" tag');

        self::objects()->toState(new BoxHolder(new TypedBox()), TypedState::class, 'draft');
    }

    public function testANewClassOfAnObjectOutOfAnArrayIsCheckedAgain(): void
    {
        $roundTrip = new StateRoundTrip();
        $typed = new BoxHolder(new TypedBox());
        $roundTrip->check($typed, [], static fn (): object => $typed, TypedState::class, 'draft');

        $untyped = new BoxHolder(new UntypedBox());
        $lost = new BoxHolder(new UntypedBox());
        $lost->box->items = [['name' => '']];

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('<TypedState> keeps a PetToy object in #[State] $draft.box.items.0, but the next event gets an array');

        $roundTrip->check($untyped, [], static fn (): object => $lost, TypedState::class, 'draft');
    }

    public function testAValueWithNoObjectInAnArrayIsNotRestored(): void
    {
        $restores = new \ArrayObject();
        $restore = static function () use ($restores): object {
            $restores->append(true);

            return new Names();
        };

        new StateRoundTrip()->check(new Names(), [], $restore, TypedState::class, 'draft');
        new StateRoundTrip()->check(new PetDraft(), [], $restore, TypedState::class, 'draft');

        self::assertCount(0, $restores, 'a list of strings, an empty list, and objects out of arrays');
    }

    public function testALayoutOfObjectsIsRestoredOnce(): void
    {
        $objects = self::objects();
        $roundTrip = new StateRoundTrip();
        $restores = new \ArrayObject();
        $check = static function (ToyBoxes $boxes) use ($objects, $roundTrip, $restores): void {
            $restore = static function (mixed $state) use ($objects, $restores): object {
                $restores->append(true);

                return $objects->fromState(ToyBoxes::class, $state);
            };

            $roundTrip->check($boxes, $objects->toState($boxes, TypedState::class, 'draft'), $restore, TypedState::class, 'draft');
        };

        $boxes = new ToyBoxes();
        $check($boxes);
        self::assertCount(1, $restores);

        $boxes->boxes['red'][] = new PetToy();
        $boxes->boxes['red'][1]->name = 'Ball';
        $check($boxes);
        self::assertCount(1, $restores, 'the count and the values of the items do not make a new layout');

        $boxes->boxes['green'] = [new PetToy()];
        $check($boxes);
        self::assertCount(2, $restores, 'a new key of a map makes a new layout');
    }

    public function testTheStateKeepsOnlyThePublicProperties(): void
    {
        $state = new StateObjects(self::serializer())->toState(new PetDraft(), TypedState::class, 'draft');

        self::assertIsArray($state);
        self::assertArrayNotHasKey('label', $state, 'a getter');
        self::assertArrayNotHasKey('adult', $state, 'an isser');
        self::assertSame(['city' => 'Oslo'], $state['home']);
    }

    public function testAnObjectInAPropertyWithNoClassTypeIsKeptAsItIs(): void
    {
        $component = new UnionState();

        self::assertSame($component->draft, self::accessor()->export($component)['draft'], 'json_encode() writes it, as before: the restore gives the array');
    }

    public function testANestedEntityIsNotAStateObject(): void
    {
        $objects = new StateObjects(self::serializer(), new class implements ObjectIdentifier {
            public function identify(object $value): ?array
            {
                return $value instanceof PetHome ? ['id' => 3] : null;
            }
        });

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('<TypedState> keeps the Doctrine entity Phem\Tests\Fixtures\PetHome in #[State] $draft.home.');

        $objects->toState(new PetDraft(), TypedState::class, 'draft');
    }

    public function testAnEntityIsNotAStateObject(): void
    {
        $objects = new StateObjects(self::serializer(), new class implements ObjectIdentifier {
            public function identify(object $value): array
            {
                return ['id' => 3];
            }
        });

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('<TypedState> keeps the Doctrine entity Phem\Tests\Fixtures\PetDraft in #[State] $draft. Keep a draft class in the state, and the id of the entity.');

        $objects->toState(new PetDraft(), TypedState::class, 'draft');
    }

    public function testAStateObjectNeedsTheSerializer(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('A #[State] object needs the Symfony Serializer: install symfony/serializer.');

        new StateAccessor()->export(new TypedState());
    }

    public function testAChangeInPlaceValidatesAgain(): void
    {
        $state = self::accessor();
        $validator = new StateValidator(SymfonyValidation::createValidatorBuilder()->enableAttributeMapping()->getValidator(), new ComponentMetadata(), $state);
        $form = new DraftForm();
        $state->initialize($form);

        $validator->touch($form, ['draft.name' => true]);
        $validator->settle($form);
        self::assertSame([], $form->validation->errors());

        $form->draft->name = '';
        $validator->settle($form);
        self::assertSame(['draft.name' => 'Give a name.'], $form->validation->errors(), 'the same object, with another JSON value');
    }

    private static function accessor(): StateAccessor
    {
        return new StateAccessor(new ComponentMetadata(), new StateTypes([new StateValueType(), new BackedEnumType(), new ObjectType(self::objects())]));
    }

    private static function objects(): StateObjects
    {
        return new StateObjects(self::serializer());
    }

    private static function serializer(?PropertyTypeExtractorInterface $types = null): Serializer
    {
        return new Serializer([new BackedEnumNormalizer(), new DateTimeNormalizer(), new ArrayDenormalizer(), new ObjectNormalizer(propertyTypeExtractor: $types ?? self::types())]);
    }

    /**
     * The types of the properties: the docblock (`@var list<PetToy>`), then the native type.
     */
    private static function types(): PropertyInfoExtractor
    {
        return new PropertyInfoExtractor([], [new PhpStanExtractor(), new ReflectionExtractor()]);
    }
}

final class TypedState
{
    #[State] public PetDraft $draft;
    #[State] public ?\DateTimeInterface $date;
    #[State] public Size $size = Size::Small;
    #[State] public Validation $validation;
    #[State] public string $name = '';
    #[State] public mixed $any = null;
    public function __construct()
    {
        $this->draft = new PetDraft();
        $this->date = new \DateTimeImmutable('2026-11-08T10:00:00+00:00');
        $this->validation = new Validation();
    }
}

final class DraftForm
{
    #[State, Assert\Valid] public PetDraft $draft;
    #[State] public Validation $validation;
    public function __construct()
    {
        $this->draft = new PetDraft();
    }
}

final class UnionState
{
    #[State] public PetDraft|PetHome $draft;
    public function __construct()
    {
        $this->draft = new PetHome();
    }
}

/** A list of objects with no `@var` tag: the Serializer does not know the type of its items. */
final class UntypedToys
{
    /** @phpstan-ignore missingType.iterableValue (no item type: the Serializer gives arrays) */
    public array $toys;

    public function __construct()
    {
        $this->toys = [new PetToy()];
    }
}

/** A map of lists of objects with no `@var` tag. */
final class UntypedBoxes
{
    /** @phpstan-ignore missingType.iterableValue (no item type: the Serializer gives arrays) */
    public array $boxes;

    public function __construct()
    {
        $this->boxes = ['red' => [new PetToy()]];
    }
}

/** A map of lists of objects. */
final class ToyBoxes
{
    /** @var array<string, list<PetToy>> */
    public array $boxes;

    public function __construct()
    {
        $this->boxes = ['red' => [new PetToy()], 'blue' => []];
    }
}

/** A list of strings. */
final class Names
{
    /** @var list<string> */
    public array $names = ['Rex', 'Max'];
}

/** A list of enums with no `@var` tag: the Serializer gives strings. */
final class UntypedSizes
{
    /** @phpstan-ignore missingType.iterableValue (no item type: the Serializer gives strings) */
    public array $sizes = [Size::Small];
}

/** A list of a union of an enum and a class. */
final class EnumOrToys
{
    /** @var list<Size|PetToy> */
    public array $things;

    public function __construct()
    {
        $this->things = [new PetToy(), Size::Large];
    }
}

/** A list of a union of a date and a class. */
final class DateOrToys
{
    /** @var list<\DateTimeImmutable|PetToy> */
    public array $things;

    public function __construct()
    {
        $this->things = [new PetToy(), new \DateTimeImmutable('2022-01-31T00:00:00+00:00')];
    }
}

/** A list in a union type. */
final class ToysOrName
{
    /** @var PetToy[]|string */
    public array|string $toys;

    public function __construct()
    {
        $this->toys = [new PetToy()];
    }
}

/** A list of array shapes: the Serializer does not restore the objects of a shape. */
final class ToyRows
{
    /** @var list<array{toy: PetToy, n: int}> */
    public array $rows;

    public function __construct()
    {
        $this->rows = [['toy' => new PetToy(), 'n' => 1]];
    }
}

class Line
{
    public string $product = '';
}

final class SpecialLine extends Line
{
    public string $note = '';
}

final class Lines
{
    /** @var list<Line> */
    public array $lines = [];
}

interface Shape
{
}

final class Circle implements Shape
{
    public int $radius = 1;
}

/** A list of an interface with no #[DiscriminatorMap]. */
final class Shapes
{
    /** @var list<Shape> */
    public array $shapes;

    public function __construct()
    {
        $this->shapes = [new Circle()];
    }
}

/** A box with a list of objects. */
final class TypedBox
{
    /** @var list<PetToy> */
    public array $items;

    public function __construct()
    {
        $this->items = [new PetToy()];
    }
}

/** A box with a list of objects and no `@var` tag. */
final class UntypedBox
{
    /** @phpstan-ignore missingType.iterableValue (no item type: the Serializer gives arrays) */
    public array $items;

    public function __construct()
    {
        $this->items = [new PetToy()];
    }
}

/** A box in a property with no class type: the Serializer gives an array for it. */
final class BoxHolder
{
    public function __construct(
        public mixed $box,
    ) {
    }
}
