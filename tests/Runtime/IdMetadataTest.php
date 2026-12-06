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

use Phem\Attribute\Id;
use Phem\Attribute\Prop;
use Phem\Attribute\State;
use Phem\Binding\PropError;
use Phem\Manifest\Manifest;
use Phem\Metadata\IdMetadata;
use Phem\Rendering\Fiber;
use Phem\Rendering\FunctionPageRenderer;
use Phem\Rendering\StableIds;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IdMetadataTest extends TestCase
{
    public function testItReadsTheIdPropertiesAndParameters(): void
    {
        $metadata = new IdMetadata();

        self::assertSame([['id', false], ['named', true]], array_map(static fn (array $p): array => [$p[0]->getName(), $p[1]], $metadata->properties(IdComponent::class)));
        self::assertSame(['id'], $metadata->parameters(__NAMESPACE__.'\id_hint'));
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('wrongProperties')]
    public function testAWrongPropertyFails(string $class, string $message): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage($message);

        new IdMetadata()->properties($class);
    }

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function wrongProperties(): iterable
    {
        yield 'not a string' => [IdInt::class, 'must have the type string'];
        yield 'a prop that cannot be null' => [IdRequiredProp::class, 'is a prop, so its type must be ?string'];
        yield 'state' => [IdState::class, 'must not be static, readonly, promoted, state'];
    }

    public function testAWrongParameterFails(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The #[Id] parameter "id" of <id_int_hint> must have the type string');

        new IdMetadata()->parameters(__NAMESPACE__.'\id_int_hint');
    }

    public function testAParentIdThatIsNotAnIdFails(): void
    {
        $this->expectException(PropError::class);
        $this->expectExceptionMessage('gets the id "id" from its parent, but the value is a array');

        new StableIds()->arguments(__NAMESPACE__.'\id_hint', new Fiber('phem1', '/A#0', 'A'), ['id' => []]);
    }

    public function testAFunctionPageHasNoStableId(): void
    {
        $page = __NAMESPACE__.'\id_page';

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('has an #[Id] parameter, but a page gets no stable id');

        new FunctionPageRenderer(new Manifest(sys_get_temp_dir()))->render(new Fiber('phem1', '/'.$page.'#0', $page), []);
    }
}

final class IdComponent
{
    #[Id] public string $id;
    #[Prop, Id] public ?string $named = null;
    public string $other = '';
}

final class IdInt
{
    #[Id] public int $id;
}

final class IdRequiredProp
{
    #[Prop, Id] public string $id;
}

final class IdState
{
    #[State, Id] public string $id = '';
}

function id_hint(string $text, #[Id] string $id): string
{
    return $text.$id;
}

function id_int_hint(#[Id] int $id): string
{
    return (string) $id;
}

function id_page(#[Id] string $id): string
{
    return $id;
}
