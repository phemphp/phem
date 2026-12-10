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

use Phem\Attribute\MapUploadedFile;
use Phem\Event;
use Phem\State\Violations;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Gives the uploaded files of an event to a #[MapUploadedFile] parameter, and validates each
 * file (see Phem\Attribute\MapUploadedFile).
 */
final class UploadedFileMapper implements ArgumentMapper
{
    private const NO_FILE = 'This value should not be blank.';

    private const TOO_MANY = 'This collection should contain 1 element or less.';

    /**
     * @var \WeakMap<Event, array<string, mixed>>
     */
    private \WeakMap $mapped;

    public function __construct(private readonly ?ValidatorInterface $validator = null)
    {
        $this->mapped = new \WeakMap();
    }

    public function attribute(): string
    {
        return MapUploadedFile::class;
    }

    /**
     * @return list<UploadedFile>|UploadedFile|null the list for an `array` parameter, else one file
     *
     * @throws InvalidInput when a file is not valid
     */
    public function map(Event $event, ArgumentMetadata $argument): mixed
    {
        $attribute = $argument->getAttributesOfType(MapUploadedFile::class)[0] ?? new MapUploadedFile();
        $key = $argument->getName().'@'.$attribute->name;
        if (\array_key_exists($key, $this->mapped[$event] ?? [])) {
            return $this->mapped[$event][$key];
        }

        $constraints = \is_array($attribute->constraints) ? $attribute->constraints : array_filter([$attribute->constraints]);
        $validator = [] !== $constraints ? $this->validator ?? throw new \LogicException('#[MapUploadedFile] constraints need the Symfony Validator: install symfony/validator.') : null;

        $field = $this->field($attribute->name ?? $argument->getName());
        $files = $this->files($event, $field);
        [$value, $error] = $this->value($argument, $files);

        $error ??= null !== $validator ? $this->error($validator, $files, $constraints) : null;
        if (null !== $error) {
            throw new InvalidInput([$field => $error]);
        }

        $this->mapped[$event] = [$key => $value] + ($this->mapped[$event] ?? []);

        return $value;
    }

    /**
     * All the files under the name, in order. The files of a `drop` or a `paste` have no name: the
     * parameter gets all of them.
     *
     * @return list<UploadedFile>
     */
    private function files(Event $event, string $field): array
    {
        $tree = $event->files;
        if (!$event->isDataTransfer()) {
            foreach (explode('.', $field) as $key) {
                $tree = \is_array($tree) ? $tree[$key] ?? null : null;
            }
        }

        // An empty file input gives null.
        $tree = \is_array($tree) ? $tree : [$tree];

        $files = [];
        array_walk_recursive($tree, static function (mixed $file) use (&$files): void {
            if ($file instanceof UploadedFile) {
                $files[] = $file;
            }
        });

        return $files;
    }

    /**
     * The value of the parameter, or the error of a missing file or of too many files.
     *
     * @param list<UploadedFile> $files
     *
     * @return array{mixed, string|null}
     */
    private function value(ArgumentMetadata $argument, array $files): array
    {
        if ($argument->isVariadic()) {
            throw new \LogicException(\sprintf('The #[MapUploadedFile] parameter $%1$s can\'t be variadic: use the type array, `array $%1$s`.', $argument->getName()));
        }

        // The type must accept an UploadedFile: an array, UploadedFile, or a parent class of it.
        $type = $argument->getType();
        if ('array' !== $type && (null === $type || !is_a(UploadedFile::class, $type, true))) {
            throw new \LogicException(\sprintf('The #[MapUploadedFile] parameter $%s needs the type array or UploadedFile, "%s" given.', $argument->getName(), $type ?? 'no type'));
        }

        if ('array' === $type) {
            return [$files, null];
        }

        if (\count($files) > 1) {
            return [null, $this->message(self::TOO_MANY, $files, new Count(max: 1))];
        }

        if ([] !== $files) {
            return [$files[0], null];
        }

        if ($argument->hasDefaultValue()) {
            return [$argument->getDefaultValue(), null];
        }

        if ($argument->isNullable()) {
            return [null, null];
        }

        return [null, $this->message(self::NO_FILE, null, new NotBlank())];
    }

    /**
     * The first error of the files, with the constraints of the attribute.
     *
     * @param list<UploadedFile> $files
     * @param list<Constraint>   $constraints
     */
    private function error(ValidatorInterface $validator, array $files, array $constraints): ?string
    {
        foreach ($files as $file) {
            $violations = $validator->validate($file, $constraints);
            if (\count($violations) > 0) {
                return (string) $violations->get(0)->getMessage();
            }
        }

        return null;
    }

    /**
     * The message of a constraint, translated as the other errors when there is a validator.
     */
    private function message(string $default, mixed $value, Constraint $constraint): string
    {
        if (null === $this->validator) {
            return $default;
        }

        $violations = $this->validator->validate($value, $constraint);

        return \count($violations) > 0 ? (string) $violations->get(0)->getMessage() : $default;
    }

    /**
     * The field of the name, as the Validation of the component keeps it: `doc[file]` is
     * `doc.file`, `photos[]` is `photos`.
     */
    private function field(string $name): string
    {
        return implode('.', array_filter(explode('.', Violations::field($name)), static fn (string $key): bool => '' !== $key));
    }
}
