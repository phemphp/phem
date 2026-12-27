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

namespace Phem\Tests\Ui;

use Phem\Test\InteractsWithPhem;

final class QuestionnaireTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string DEMO = 'Phem\Tests\Ui\App\QuestionnaireDemo';

    public function testTheQuestionsAreFieldsetsOfOneForm(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('form#setup[data-slot="questionnaire"][data-controller="phem-questionnaire"][class~="gap-8"]:not([class~="gap-4"], [data-phem-questionnaire-item-value], [data-phem-questionnaire-shortcuts-value])')
            ->assertSelectorExists('#setup > fieldset#plan[name="plan"][tabindex="-1"][data-phem-questionnaire-target="item"][data-phem-questionnaire-required]:not([disabled], [data-active], [data-invalid])')
            ->assertSelectorExists('#plan > legend[data-phem-questionnaire-target="title"]')
            ->assertSelectorExists('#plan > p[data-phem-questionnaire-target="description"]')
            ->assertSelectorExists('#plan > p#error[role="alert"][hidden][data-phem-questionnaire-target="error"]')
            ->assertSelectorExists('#extras:not([data-phem-questionnaire-required]) > h2[data-phem-questionnaire-target="title"]:not([class~="mb-4"])');
    }

    public function testAQuestionWithOneAnswerHasRadios(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('label[class~="px-6"]:not([class~="px-3"], [id]) input#plus[type="radio"][name="plan"][value="plus"][data-phem-questionnaire-target="choice"]:not([checked], [disabled])')
            ->assertSelectorExists('input#pro[type="radio"][checked]')
            ->assertSelectorExists('input#team[disabled]')
            ->assertSelectorExists('input#other[type="text"][name="plan"][data-phem-questionnaire-target="input"]:not([value])')
            ->assertSelectorNotExists('[data-phem-questionnaire-target="shortcut"]');
    }

    public function testAQuestionWithMultipleHasCheckboxesThatSendAList(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('input#mail[type="checkbox"][name="extras[]"][checked] + svg')
            ->assertSelectorExists('input#phone[type="checkbox"]:not([checked])')
            ->assertSelectorExists('input#extra[name="extras[]"][value="Fax"]');
    }

    public function testTheValuesOfTheController(): void
    {
        $this->mount(self::DEMO, ['item' => 'extras', 'shortcuts' => 'numbers', 'invalid' => true])
            ->assertSelectorExists('#setup[data-phem-questionnaire-item-value="extras"][data-phem-questionnaire-shortcuts-value="numbers"]')
            ->assertSelectorExists('#extras[data-active]')
            ->assertSelectorExists('#plan[data-phem-questionnaire-invalid][data-invalid]:not([data-active])')
            ->assertSelectorExists('label > kbd[aria-hidden="true"][data-phem-questionnaire-target="shortcut"]');

        $this->mount(self::DEMO, ['disabled' => true])->assertSelectorExists('fieldset#extras[disabled]');

        // The first question shows before the script runs, not the disabled one.
        $this->mount(self::DEMO, ['disabled' => true, 'item' => 'extras'])
            ->assertSelectorExists('fieldset#extras[disabled]:not([data-active])');
    }

    public function testTheProgressAndTheButtons(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('#progress[role="progressbar"][aria-label="Progress"][data-phem-questionnaire-target="progress"] > [data-phem-questionnaire-target="current"] + [data-phem-questionnaire-target="count"]')
            ->assertSelectorExists('#text[aria-label="Pasos"] > [data-phem-questionnaire-target="count"]')
            ->assertSelectorExists('button[type="button"][data-phem-questionnaire-target="previous"]')
            ->assertSelectorExists('button[type="button"][data-phem-questionnaire-target="skip"]')
            ->assertSelectorExists('button[type="button"][data-phem-questionnaire-target="next"][class~="bg-primary"]')
            ->assertSelectorExists('button[type="submit"][data-phem-questionnaire-target="submit"]')
            ->assertSee('Continue')
            ->assertSee('Submit');
    }

    public function testTheChoicesBindTheStateOfTheQuestion(): void
    {
        $page = $this->mount('Phem\Tests\Ui\App\QuestionnaireBound')
            ->assertSelectorExists('input#pro[name="plan"][data-phem-bind][checked]')
            ->assertSelectorExists('input#plus[data-phem-bind]:not([checked])')
            ->assertSelectorExists('input#mail[name="extras[]"][data-phem-bind-list][checked]')
            ->assertSelectorExists('input#phone[data-phem-bind-list]:not([checked])')
            ->assertSelectorExists('input#other[data-phem-bind][value="Fax"]')
            ->assertSelectorNotExists('.full');

        // The error of the server is in the question of its choices.
        $page->submit('form')
            ->assertSelectorExists('input#pro[aria-invalid="true"][aria-describedby]')
            ->assertSelectorExists('.full[id][data-phem-questionnaire-target="error"]')
            ->assertSee('Pro is full.');
    }
}
