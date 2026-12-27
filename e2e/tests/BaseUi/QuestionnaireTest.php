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

namespace App\Tests\BaseUi;

use Playwright\Locator\LocatorInterface;

use function Playwright\Testing\expect;

/**
 * A form that asks one question at a time: the keys, the focus, the answers that the server gets, and the
 * errors of the server.
 */
final class QuestionnaireTest extends BaseUiTestCase
{
    public function testTheKeyboardAnswersAllTheQuestions(): void
    {
        $page = $this->visitComponent('questionnaire');
        $demo = $page->getByRole('region', ['name' => 'Demo']);

        self::expectQuestion($demo, 'What should we build first?', 'Question 1 of 3');
        expect($demo->getByRole('button', ['name' => 'Previous']))->toHaveCount(0);

        // No answer: the error shows, and the first choice gets the focus.
        $demo->getByRole('button', ['name' => 'Next'])->click();
        expect($demo->getByRole('alert'))->toHaveText('Choose an answer, or write one.');
        expect($demo->locator('input[value="search"]'))->toBeFocused();

        // The arrow keys go through the radios and the text. A text unchecks the radio.
        $page->keyboard()->press('ArrowDown');
        expect($demo->locator('input[value="wishlist"]'))->toBeChecked();
        expect($demo->getByRole('alert'))->toHaveCount(0);
        $page->keyboard()->press('ArrowDown');
        $page->keyboard()->press('ArrowDown');
        $page->keyboard()->type('Gift cards');
        expect($demo->locator('input[type="radio"]:checked'))->toHaveCount(0);

        // Enter goes on, and the question gets the focus.
        $page->keyboard()->press('Enter');
        self::expectQuestion($demo, 'What should each update include?', 'Question 2 of 3');
        expect($demo->locator('fieldset[name="updates"]'))->toBeFocused();
        $page->keyboard()->press('Tab');
        $page->keyboard()->press('Space');
        $page->keyboard()->press('ArrowDown');
        $page->keyboard()->press('ArrowDown');
        $page->keyboard()->press('Space');
        $page->keyboard()->press('Enter');

        self::expectQuestion($demo, 'When do you want to review it?', 'Question 3 of 3');
        expect($demo->getByRole('button', ['name' => 'Next']))->toHaveCount(0);
        $demo->getByRole('button', ['name' => 'Skip'])->click();

        expect($demo->locator('output'))->toHaveText('Build: Gift cards. Updates: progress, risks. Review: not decided.');
        self::expectQuestion($demo, 'When do you want to review it?', 'Question 3 of 3');

        // The event keeps the answers, and a choice takes the place of the text.
        $demo->getByRole('button', ['name' => 'Previous'])->click();
        $demo->getByRole('button', ['name' => 'Previous'])->click();
        expect($demo->getByRole('textbox', ['name' => 'Something else']))->toHaveValue('Gift cards');
        $demo->getByText('Reviews', ['exact' => true])->click();
        expect($demo->getByRole('textbox', ['name' => 'Something else']))->toHaveValue('');
        $demo->getByRole('button', ['name' => 'Next'])->click();
        $demo->getByRole('button', ['name' => 'Next'])->click();
        $demo->getByText('Next week', ['exact' => true])->click();
        $demo->getByRole('button', ['name' => 'Send answers'])->click();
        expect($demo->locator('output'))->toHaveText('Build: reviews. Updates: progress, risks. Review: next week.');
    }

    public function testAKeyChoosesAnAnswer(): void
    {
        $page = $this->visitComponent('questionnaire');
        $demo = $page->getByRole('region', ['name' => 'Choose with a key']);
        self::assertSame(['A', 'B', 'C'], $demo->locator('fieldset[name="size"] kbd')->evaluateAll('(keys) => keys.map((key) => key.textContent)'));

        $demo->locator('fieldset[name="size"]')->focus();
        $page->keyboard()->press('b');
        expect($demo->locator('input[value="2 to 10 people"]'))->toBeChecked();
        $page->keyboard()->press('Enter');
        $page->keyboard()->press('d');
        expect($demo->locator('input[name="role"][value="Something else"]'))->toBeChecked();
    }

    public function testAnErrorOfTheServerOpensItsQuestion(): void
    {
        $page = $this->visitComponent('questionnaire');
        $demo = $page->getByRole('region', ['name' => 'Bind the answers to the state']);
        $next = $demo->getByRole('button', ['name' => 'Next']);

        $demo->getByText('Pottery', ['exact' => true])->click();
        $next->click();
        $demo->getByText('Monday', ['exact' => true])->click();
        $next->click();
        $demo->getByRole('button', ['name' => 'Book'])->click();

        self::expectQuestion($demo, 'Which day?', 'Question 2 of 3');
        expect($demo->getByRole('alert'))->toHaveText('Monday is full. Choose another day.');
        expect($demo->locator('input[value="monday"]'))->toBeFocused();

        $demo->getByText('Friday', ['exact' => true])->click();
        expect($demo->getByRole('alert'))->toHaveCount(0);
        $next->click();
        $demo->getByRole('button', ['name' => 'Book'])->click();
        expect($demo->locator('output'))->toHaveText('Booked: Pottery, on friday');
    }

    public function testADraftOpensAtItsQuestionBeforeTheScriptsRun(): void
    {
        $page = $this->visitComponent('questionnaire');
        $demo = $page->getByRole('region', ['name' => 'Continue a saved draft']);
        self::expectQuestion($demo, 'Which parts can it change?', 'Question 2 of 3');
        expect($demo->locator('input[value="cart"]'))->toBeChecked();

        // The state before the controller connects: the same question and the same place of the buttons.
        $height = $demo->locator('form')->evaluate('(el) => el.offsetHeight');
        $before = $demo->locator('form')->evaluate(<<<'JS'
            (el) => {
                const copy = el.cloneNode(true)
                copy.removeAttribute('data-controller')
                copy.removeAttribute('data-current')
                for (const part of copy.querySelectorAll('fieldset, button')) part.hidden = false
                el.after(copy)
                const result = {
                    height: copy.offsetHeight,
                    questions: [...copy.elements].filter((part) => part.matches('fieldset') && part.offsetHeight > 0).map((part) => part.name),
                    buttons: [...copy.querySelectorAll('button')].filter((part) => part.checkVisibility({ visibilityProperty: true })).map((part) => part.textContent.trim()),
                }
                copy.remove()

                return result
            }
            JS);
        self::assertSame(['height' => $height, 'questions' => ['files'], 'buttons' => ['Next']], $before);
    }

    public function testAQuestionFollowsAnotherAnswer(): void
    {
        $page = $this->visitComponent('questionnaire');
        $demo = $page->getByRole('region', ['name' => 'A question that depends on an answer']);
        $next = $demo->getByRole('button', ['name' => 'Next']);
        self::expectQuestion($demo, 'Where does the app run?', 'Question 1 of 2');

        $demo->getByText('In the cloud', ['exact' => true])->click();
        self::expectQuestion($demo, 'Where does the app run?', 'Question 1 of 3');
        $next->click();
        self::expectQuestion($demo, 'In which region?', 'Question 2 of 3');
        $next->click();
        expect($demo->getByRole('alert'))->toHaveText('Select a region.');
        expect($demo->getByRole('combobox', ['name' => 'Region']))->toBeFocused();

        $demo->getByRole('button', ['name' => 'Previous'])->click();
        $demo->getByText('On your computer', ['exact' => true])->click();
        $next->click();
        self::expectQuestion($demo, 'How long do you keep the logs?', 'Question 2 of 2');
    }

    public function testTheTitleOfACardNamesTheQuestion(): void
    {
        $page = $this->visitComponent('questionnaire');
        $demo = $page->getByRole('region', ['name' => 'In a Card']);

        $question = $demo->getByRole('group', ['name' => 'Which plan do you want?']);
        expect($question)->toBeVisible();

        $description = $question->evaluate('(el) => el.ariaDescribedByElements.map((part) => part.textContent.trim()).join(" ")');
        self::assertSame('You can change it later.', $description);
    }

    public function testTheDialogClosesWithTheAnswers(): void
    {
        $page = $this->visitComponent('questionnaire');
        $demo = $page->getByRole('region', ['name' => 'In a Dialog']);
        $demo->getByRole('button', ['name' => 'Answer the assistant'])->click();
        $dialog = $demo->getByRole('dialog');

        $dialog->getByText('Only this file', ['exact' => true])->click();
        $dialog->getByRole('button', ['name' => 'Next'])->click();
        $dialog->getByText('No, save it', ['exact' => true])->click();
        $dialog->getByRole('button', ['name' => 'Send'])->click();

        expect($dialog)->toHaveCount(0);
        expect($demo->locator('output'))->toHaveText('Sent: one file');
    }

    private static function expectQuestion(LocatorInterface $demo, string $title, string $progress): void
    {
        expect($demo->getByRole('group'))->toHaveCount(1);
        expect($demo->getByRole('group', ['name' => $title]))->toBeVisible();
        expect($demo->getByRole('progressbar'))->toHaveText($progress);
    }
}
