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


namespace Phem\Tests\Test;

use Phem\Test\ComponentTester;
use Phem\Test\InteractsWithPhem;
use Phem\Tests\Fixtures\TestKernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The stable ids of the /ids page (see Phem\Attribute\Id and Phem\Rendering\StableIds).
 */
final class StableIdsTest extends KernelTestCase
{
    use InteractsWithPhem;

    private const string ID = '/^phem-[0-9a-f]{12}$/';

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    public function testEachInstanceGetsItsOwnStableId(): void
    {
        $tester = $this->visit('/ids');
        $ids = self::ids($tester);

        self::assertCount(4, $ids);
        self::assertCount(4, array_unique($ids), 'two instances get different ids');

        foreach ($ids as $label => $id) {
            self::assertMatchesRegularExpression(self::ID, $id);
            $tester->assertSelectorExists(\sprintf('[data-label="%1$s"][data-mounted="%2$s"] label[for="%2$s"] + input[aria-describedby="%2$s-hint"]', $label, $id));
        }
    }

    public function testTheIdIsTheSameInEachRequestAndAfterAnEvent(): void
    {
        $ids = self::ids($this->visit('/ids'));

        self::assertSame($ids, self::ids($this->visit('/ids')));

        $tester = $this->visit('/ids')->click('[data-label="Email"] button');
        $tester->assertSelectorTextContains('[data-label="Email"] button', '1');
        self::assertSame($ids, self::ids($tester));
    }

    public function testAKeyKeepsTheIdWhenTheListChanges(): void
    {
        $ids = self::ids($this->visit('/ids'));

        $after = self::ids($this->visit('/ids')->click('#prepend'));

        self::assertSame($ids['work'], $after['work']);
        self::assertSame($ids['home'], $after['home']);
        self::assertNotContains($after['school'], $ids);
    }

    public function testAFunctionComponentGetsTheIdAsAnArgument(): void
    {
        $id = (string) $this->visit('/ids')->document()->querySelector('.hint')?->getAttribute('id');

        self::assertMatchesRegularExpression(self::ID, $id);
    }

    public function testAnIdThatTheParentGivesToTheRestPropsWins(): void
    {
        $tips = $this->visit('/ids')->document()->querySelectorAll('.tip');

        self::assertMatchesRegularExpression(self::ID, (string) $tips->item(0)?->getAttribute('id'));
        self::assertSame('given-tip', $tips->item(1)?->getAttribute('id'));
        self::assertSame('7', $tips->item(2)?->getAttribute('id'), 'an int is an id');
    }

    public function testARestPropWithTheNameOfAContextGivesWayToTheContext(): void
    {
        $this->visit('/ids')->assertSelectorExists('.themed[data-theme="none"]');
    }

    public function testAnIdFromTheParentWins(): void
    {
        $named = $this->visit('/ids')->document()->querySelectorAll('.named');

        self::assertSame('named', $named->item(0)?->getAttribute('id'));
        self::assertMatchesRegularExpression(self::ID, (string) $named->item(1)?->getAttribute('id'));
    }

    /**
     * @return array<string, string> label => the id of the input
     */
    private static function ids(ComponentTester $tester): array
    {
        $ids = [];
        foreach ($tester->document()->querySelectorAll('.field') as $field) {
            $ids[(string) $field->getAttribute('data-label')] = (string) $field->querySelector('input')?->getAttribute('id');
        }

        return $ids;
    }
}
