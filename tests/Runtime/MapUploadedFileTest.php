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
use Phem\Argument\MappedArgumentValueResolver;
use Phem\Attribute\MapUploadedFile;
use Phem\Event;
use Phem\Form\InvalidInput;
use Phem\Form\UploadedFileMapper;
use Phem\Handler\HandlerCall;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** The map of the files of an event to a #[MapUploadedFile] parameter (see Phem\Attribute\MapUploadedFile). */
final class MapUploadedFileTest extends TestCase
{
    public function testAListParameterGetsTheFilesOfTheInput(): void
    {
        [$a, $b, $c] = self::files('a.txt', 'b.txt', 'c.txt');

        self::assertSame([$a, $b], self::mapper()->map(new Event('submit', files: ['files' => [$a, $b], 'other' => $c]), self::list('files')));
        // A nested tree is flattened.
        self::assertSame([$a, $b, $c], self::mapper()->map(new Event('submit', files: ['files' => [[$a], ['x' => $b, 'y' => [$c]]]]), self::list('files')));
    }

    public function testTheNameOfTheAttributeFindsTheFiles(): void
    {
        [$a, $b] = self::files('a.txt', 'b.txt');

        self::assertSame($a, self::mapper()->map(new Event('submit', files: ['avatar' => $a]), self::file('photo', new MapUploadedFile(name: 'avatar'))));
        self::assertSame($b, self::mapper()->map(new Event('submit', files: ['doc' => ['file' => $b]]), self::file('photo', new MapUploadedFile(name: 'doc[file]'))));
        self::assertSame([$a], self::mapper()->map(new Event('submit', files: ['photos' => [$a]]), self::list('files', new MapUploadedFile(name: 'photos[]'))));

        try {
            self::mapper()->map(new Event('submit', files: ['doc' => ['file' => null]]), self::file('photo', new MapUploadedFile(name: 'doc[file]')));
            self::fail('The file is valid.');
        } catch (InvalidInput $e) {
            self::assertSame(['doc.file' => 'This value should not be blank.'], $e->errors);
        }
    }

    public function testAFileParameterGetsOneFile(): void
    {
        [$a] = self::files('a.txt');

        self::assertSame($a, self::mapper()->map(new Event('submit', files: ['photo' => $a]), self::file('photo')));
        self::assertSame($a, self::mapper()->map(new Event('submit', files: ['photo' => [$a]]), self::file('photo')));
    }

    public function testANullableFileParameterGetsNullWithNoFile(): void
    {
        self::assertNull(self::mapper()->map(new Event('submit'), new ArgumentMetadata('photo', UploadedFile::class, false, false, null, true, [new MapUploadedFile()])));
        self::assertNull(self::mapper()->map(new Event('submit', files: ['photo' => null]), new ArgumentMetadata('photo', UploadedFile::class, false, true, null, false, [new MapUploadedFile()])));
    }

    public function testARequiredFileParameterWithNoFileHasAnError(): void
    {
        foreach ([self::mapper(), new UploadedFileMapper()] as $mapper) {
            try {
                $mapper->map(new Event('submit'), self::file('photo'));
                self::fail('The file is valid.');
            } catch (InvalidInput $e) {
                self::assertSame(['photo' => 'This value should not be blank.'], $e->errors);
            }
        }
    }

    public function testMoreThanOneFileForAFileParameterHasAnError(): void
    {
        [$a, $b] = self::files('a.txt', 'b.txt');

        foreach ([self::mapper(), new UploadedFileMapper()] as $mapper) {
            try {
                $mapper->map(new Event('submit', files: ['photo' => [$a, $b]]), self::file('photo'));
                self::fail('The files are valid.');
            } catch (InvalidInput $e) {
                self::assertSame(['photo' => 'This collection should contain 1 element or less.'], $e->errors);
            }
        }
    }

    public function testAnEmptyInputGivesAnEmptyList(): void
    {
        self::assertSame([], self::mapper()->map(new Event('submit', files: ['files' => [null]]), self::list('files')));
        self::assertSame([], self::mapper()->map(new Event('submit'), self::list('files')));
    }

    public function testTheConstraintsValidateEachFile(): void
    {
        [$a] = self::files('a.txt');
        $big = self::upload('big.txt', 'a long text');
        $argument = self::list('files', new MapUploadedFile(new Assert\File(maxSize: 8)));

        self::assertSame([$a], self::mapper()->map(new Event('submit', files: ['files' => [$a]]), $argument));

        try {
            self::mapper()->map(new Event('submit', files: ['files' => [$a, $big]]), $argument);
            self::fail('The files are valid.');
        } catch (InvalidInput $e) {
            self::assertSame(['files' => 'The file is too large (11 bytes). Allowed maximum size is 8 bytes.'], $e->errors);
        }
    }

    public function testADropGivesAllTheFiles(): void
    {
        [$a, $b] = self::files('a.txt', 'b.txt');

        self::assertSame([$a, $b], self::mapper()->map(new Event('drop', files: [$a, $b]), self::list('images')));
        self::assertSame([$a, $b], self::mapper()->map(new Event('paste', files: [$a, $b]), self::list('images')));
    }

    public function testADropGivesAllTheFilesWithAName(): void
    {
        [$a, $b] = self::files('a.txt', 'b.txt');

        self::assertSame([$a, $b], self::mapper()->map(new Event('drop', files: [$a, $b]), self::list('images', new MapUploadedFile(name: 'photos'))));
    }

    public function testTheResolverGivesTheMappedValue(): void
    {
        [$a] = self::files('a.txt');
        $resolver = new MappedArgumentValueResolver([self::mapper()]);

        self::assertSame([[$a]], [...$resolver->resolve(self::request(new Event('submit', files: ['files' => [$a]])), self::list('files'))]);
        self::assertSame([], [...$resolver->resolve(self::request(new Event('submit')), new ArgumentMetadata('files', 'array', false, false, null))]);
    }

    public function testAFailedUploadIsAnErrorOfTheFileConstraint(): void
    {
        $failed = new UploadedFile(__FILE__, 'big.png', null, \UPLOAD_ERR_INI_SIZE);

        try {
            self::mapper()->map(new Event('submit', files: ['photo' => $failed]), self::file('photo', new MapUploadedFile(new Assert\File())));
            self::fail('The file is valid.');
        } catch (InvalidInput $e) {
            self::assertStringStartsWith('The file is too large.', $e->errors['photo']);
        }
    }

    public function testAParentClassOfUploadedFileIsAFileType(): void
    {
        [$a] = self::files('a.txt');

        self::assertSame($a, self::mapper()->map(new Event('submit', files: ['photo' => $a]), new ArgumentMetadata('photo', \SplFileInfo::class, false, false, null, attributes: [new MapUploadedFile()])));
    }

    public function testTheResolverNeedsAnEvent(): void
    {
        $this->expectExceptionMessage('The #[MapUploadedFile] parameter $files maps the input of an event: use it in an event handler.');

        [...new MappedArgumentValueResolver([self::mapper()])->resolve(new Request(), self::list('files'))];
    }

    public function testConstraintsNeedTheValidator(): void
    {
        $this->expectExceptionMessage('#[MapUploadedFile] constraints need the Symfony Validator: install symfony/validator.');

        new UploadedFileMapper()->map(new Event('submit'), self::list('files', new MapUploadedFile(new Assert\File())));
    }

    /**
     * @return iterable<string, array{string|null, string}>
     */
    public static function wrongTypes(): iterable
    {
        yield 'string' => ['string', 'string'];
        yield 'iterable' => ['iterable', 'iterable'];
        yield 'mixed' => ['mixed', 'mixed'];
        yield 'no type' => [null, 'no type'];
        yield 'union' => [UploadedFile::class.'|array', UploadedFile::class.'|array'];
    }

    #[DataProvider('wrongTypes')]
    public function testAParameterNeedsAFileType(?string $type, string $given): void
    {
        $this->expectExceptionMessage(\sprintf('The #[MapUploadedFile] parameter $photo needs the type array or UploadedFile, "%s" given.', $given));

        self::mapper()->map(new Event('submit'), new ArgumentMetadata('photo', $type, false, false, null, attributes: [new MapUploadedFile()]));
    }

    public function testAParameterCanNotBeVariadic(): void
    {
        $this->expectExceptionMessage('The #[MapUploadedFile] parameter $images can\'t be variadic: use the type array, `array $images`.');

        self::mapper()->map(new Event('drop'), new ArgumentMetadata('images', UploadedFile::class, true, false, null, attributes: [new MapUploadedFile()]));
    }

    public function testACallInTheMarkupCanNotGiveAMapUploadedFileParameter(): void
    {
        $this->expectExceptionMessage('has #[MapUploadedFile]: the event gives its value, so the call in the markup can\'t give it an argument.');

        HandlerCall::bind(static function (#[MapUploadedFile] array $files): void {}, [[]]);
    }

    public function testTheMapRunsOncePerEvent(): void
    {
        [$a] = self::files('a.txt');
        $validator = new CountingValidator(Validation::createValidator());
        $mapper = new UploadedFileMapper($validator);
        $argument = self::list('files', new MapUploadedFile(new Assert\File()));
        $event = new Event('submit', files: ['files' => [$a]]);

        $mapper->map($event, $argument);
        $mapper->map($event, $argument);
        self::assertSame(1, $validator->calls);

        $mapper->map(new Event('submit', files: ['files' => [$a]]), $argument);
        self::assertSame(2, $validator->calls);
    }

    private static function mapper(): UploadedFileMapper
    {
        return new UploadedFileMapper(Validation::createValidator());
    }

    private static function list(string $name, MapUploadedFile $attribute = new MapUploadedFile()): ArgumentMetadata
    {
        return new ArgumentMetadata($name, 'array', false, false, null, attributes: [$attribute]);
    }

    private static function file(string $name, MapUploadedFile $attribute = new MapUploadedFile()): ArgumentMetadata
    {
        return new ArgumentMetadata($name, UploadedFile::class, false, false, null, attributes: [$attribute]);
    }

    private static function request(Event $event): Request
    {
        return new Request(attributes: [CallableArguments::EVENT => $event]);
    }

    /**
     * @return list<UploadedFile>
     */
    private static function files(string ...$names): array
    {
        return array_values(array_map(static fn (string $name): UploadedFile => self::upload($name, 'abc'), $names));
    }

    private static function upload(string $name, string $content): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'phem-');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }
}

/** Counts the validations. */
final class CountingValidator implements ValidatorInterface
{
    public int $calls = 0;

    public function __construct(private readonly ValidatorInterface $inner)
    {
    }

    public function getMetadataFor(mixed $value): \Symfony\Component\Validator\Mapping\MetadataInterface
    {
        return $this->inner->getMetadataFor($value);
    }

    public function hasMetadataFor(mixed $value): bool
    {
        return $this->inner->hasMetadataFor($value);
    }

    public function validate(mixed $value, \Symfony\Component\Validator\Constraint|array|null $constraints = null, Assert\GroupSequence|array|string|null $groups = null): ConstraintViolationListInterface
    {
        ++$this->calls;

        return $this->inner->validate($value, $constraints, $groups);
    }

    public function validateProperty(object $object, string $propertyName, Assert\GroupSequence|array|string|null $groups = null): ConstraintViolationListInterface
    {
        return $this->inner->validateProperty($object, $propertyName, $groups);
    }

    public function validatePropertyValue(object|string $objectOrClass, string $propertyName, mixed $value, Assert\GroupSequence|array|string|null $groups = null): ConstraintViolationListInterface
    {
        return $this->inner->validatePropertyValue($objectOrClass, $propertyName, $value, $groups);
    }

    public function startContext(): \Symfony\Component\Validator\Validator\ContextualValidatorInterface
    {
        return $this->inner->startContext();
    }

    public function inContext(\Symfony\Component\Validator\Context\ExecutionContextInterface $context): \Symfony\Component\Validator\Validator\ContextualValidatorInterface
    {
        return $this->inner->inContext($context);
    }
}
