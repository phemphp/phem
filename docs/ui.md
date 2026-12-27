# Base UI Components

Phem comes with ready-to-use components styled with Tailwind CSS v4. Import them from `Phem\Ui` in your `.phem` files.

## Component Index

Each page shows live examples, the PHP imports you need, and the available props.

| Category | Components |
|---|---|
| Buttons | [Button](https://phem.dev/ui/button/), [Button Group](https://phem.dev/ui/button-group/), [Toggle](https://phem.dev/ui/toggle/), [Toggle Group](https://phem.dev/ui/toggle-group/), [Toolbar](https://phem.dev/ui/toolbar/) |
| Forms | [Field](https://phem.dev/ui/field/), [Fieldset](https://phem.dev/ui/fieldset/), [Form](https://phem.dev/ui/form/), [Label](https://phem.dev/ui/label/), [Questionnaire](https://phem.dev/ui/questionnaire/) |
| Inputs | [Calendar](https://phem.dev/ui/calendar/), [Date Picker](https://phem.dev/ui/date-picker/), [Input](https://phem.dev/ui/input/), [Input Group](https://phem.dev/ui/input-group/), [Number Field](https://phem.dev/ui/number-field/), [OTP Field](https://phem.dev/ui/otp-field/), [Slider](https://phem.dev/ui/slider/), [Textarea](https://phem.dev/ui/textarea/) |
| Selection | [Autocomplete](https://phem.dev/ui/autocomplete/), [Checkbox](https://phem.dev/ui/checkbox/), [Checkbox Group](https://phem.dev/ui/checkbox-group/), [Combobox](https://phem.dev/ui/combobox/), [Native Select](https://phem.dev/ui/native-select/), [Radio Group](https://phem.dev/ui/radio-group/), [Select](https://phem.dev/ui/select/), [Switch](https://phem.dev/ui/switch/) |
| Navigation | [Breadcrumb](https://phem.dev/ui/breadcrumb/), [Navigation Menu](https://phem.dev/ui/navigation-menu/), [Pagination](https://phem.dev/ui/pagination/), [Tabs](https://phem.dev/ui/tabs/) |
| Menus | [Command](https://phem.dev/ui/command/), [Context Menu](https://phem.dev/ui/context-menu/), [Menu](https://phem.dev/ui/menu/), [Menubar](https://phem.dev/ui/menubar/) |
| Overlays | [Alert Dialog](https://phem.dev/ui/alert-dialog/), [Dialog](https://phem.dev/ui/dialog/), [Drawer](https://phem.dev/ui/drawer/) (also the Sheet), [Popover](https://phem.dev/ui/popover/), [Preview Card](https://phem.dev/ui/preview-card/), [Tooltip](https://phem.dev/ui/tooltip/) |
| Layout | [Accordion](https://phem.dev/ui/accordion/), [Aspect Ratio](https://phem.dev/ui/aspect-ratio/), [Card](https://phem.dev/ui/card/), [Carousel](https://phem.dev/ui/carousel/), [Collapsible](https://phem.dev/ui/collapsible/), [Resizable](https://phem.dev/ui/resizable/), [Scroll Area](https://phem.dev/ui/scroll-area/), [Separator](https://phem.dev/ui/separator/), [Sidebar](https://phem.dev/ui/sidebar/) |
| Data display | [Attachment](https://phem.dev/ui/attachment/), [Avatar](https://phem.dev/ui/avatar/), [Badge](https://phem.dev/ui/badge/), [Bubble](https://phem.dev/ui/bubble/), [Chart](https://phem.dev/ui/chart/), [Code Block](https://phem.dev/ui/code-block/), [Empty](https://phem.dev/ui/empty/), [Item](https://phem.dev/ui/item/), [Kbd](https://phem.dev/ui/kbd/), [Marker](https://phem.dev/ui/marker/), [Message](https://phem.dev/ui/message/), [Message Scroller](https://phem.dev/ui/message-scroller/), [Meter](https://phem.dev/ui/meter/), [Table](https://phem.dev/ui/table/), [Trace](https://phem.dev/ui/trace/) |
| Feedback | [Alert](https://phem.dev/ui/alert/), [Progress](https://phem.dev/ui/progress/), [Skeleton](https://phem.dev/ui/skeleton/), [Spinner](https://phem.dev/ui/spinner/), [Toast](https://phem.dev/ui/toast/) |

## Set Up the Components

Import the theme after Tailwind in `assets/styles/app.css`. The theme tells Tailwind where to find the components, so you don't need an extra `@source` rule.

```css
@import "tailwindcss";
@import "../../vendor/phem/phem/assets/ui/theme.css";
```

For interactive components, [enable the Stimulus controllers you need](controllers.md#enable-the-controllers) in `assets/controllers.json`.

## Customize

To change the default colors and border radius, override the [theme variables](../assets/ui/theme.css) after the imports.

```css
:root {
    --primary: var(--color-blue-700);
    --primary-foreground: white;
    --radius: 0.5rem;
}
```

Dark mode follows the system setting by default. You can also [let users choose a theme](controllers.md#switch-between-a-light-and-a-dark-theme).

To style a single instance, pass [Tailwind classes](styling.md#merge-tailwind-classes) in `className`. To style the same part everywhere, use its `data-slot` selector in your CSS, such as `[data-slot="dialog-popup"]`.

## Style Your Text

Tailwind removes the browser's styles from headings, lists and quotes. There's no component to bring them back: put the classes on the elements.

```php
<article>
    <h1 className="text-4xl font-extrabold tracking-tight text-balance">Moving to a new city</h1>
    <p className="mt-4 text-xl text-muted-foreground">What we learned from three moves in two years.</p>
    <h2 className="mt-10 border-b border-border pb-2 text-3xl font-semibold tracking-tight">Before you go</h2>
    <p className="leading-7 not-first:mt-6">Visit in winter, and take the bus to work.</p>
    <blockquote className="mt-6 border-s-2 border-border ps-6 italic">A city is its Tuesdays, not its Saturdays.</blockquote>
</article>
```

These classes follow the Typography page of shadcn/ui. The colors come from the theme, so they also work in dark mode:

| Text | Element | Classes |
|---|---|---|
| Title of the page | `<h1>` | `text-4xl font-extrabold tracking-tight text-balance` |
| Section | `<h2>` | `mt-10 border-b border-border pb-2 text-3xl font-semibold tracking-tight first:mt-0` |
| Subsection | `<h3>` | `mt-8 text-2xl font-semibold tracking-tight` |
| Smaller heading | `<h4>` | `mt-8 text-xl font-semibold tracking-tight` |
| Paragraph | `<p>` | `leading-7 not-first:mt-6` |
| Introduction | `<p>` | `mt-4 text-xl text-muted-foreground` |
| Link | `<a>` | `font-medium text-link underline underline-offset-4` |
| Quote | `<blockquote>` | `mt-6 border-s-2 border-border ps-6 italic` |
| List | `<ul>` | `my-6 ms-6 list-disc [&>li]:mt-2` |
| Numbered list | `<ol>` | `my-6 ms-6 list-decimal [&>li]:mt-2` |
| Code in a sentence | `<code>` | `rounded bg-muted px-[0.3rem] py-[0.2rem] font-mono text-sm font-semibold` |
| Large text | `<p>` | `text-lg font-semibold` |
| Small text | `<small>` | `text-sm leading-none font-medium` |
| Secondary text | `<p>` | `text-sm text-muted-foreground` |

If a fixed header covers a heading that a link goes to, add `scroll-mt-20` to the heading. For tabular data, use a [Table](https://phem.dev/ui/table/), and for a block of code, a [Code Block](https://phem.dev/ui/code-block/).

If you use the same text style in many places, move the element and its classes to a [component of your app](components.md).

## Open a Sheet From a Side

A sheet is a panel at an edge of the screen, for a form, a cart or a menu that goes with the page behind it. Use a [Drawer](https://phem.dev/ui/drawer/), and choose the edge with `swipeDirection`. It needs the `dialog` controller in `assets/controllers.json`:

```php
<Drawer swipeDirection="right">
    <DrawerTrigger>Edit profile</DrawerTrigger>
    <DrawerPopup>
        <DrawerContent>
            <DrawerTitle>Edit profile</DrawerTitle>
            <DrawerDescription>Change your profile here.</DrawerDescription>
            <DrawerClose>Close</DrawerClose>
        </DrawerContent>
    </DrawerPopup>
</Drawer>
```

The sheet slides in from that edge. A swipe back toward the edge closes it, and so do Escape and a click outside.

| Side | `swipeDirection` | Size |
|---|---|---|
| Top | `up` | Full width, as high as its content |
| Right | `right` | Full height, `20rem` wide |
| Bottom | `down` (default) | Full width, as high as its content |
| Left | `left` | Full height, `20rem` wide |

To change the width, set it on the `DrawerPopup` and add `3rem`: that part stays hidden past the edge, so a swipe the other way shows no gap. For a sheet of `30rem`, use `className="w-[33rem]"`.

See [a sheet on each side](https://phem.dev/ui/drawer/#sides), with a form and its buttons at the bottom.

If you're coming from shadcn/ui, note these differences:

- `side` is the `swipeDirection` of the `Drawer`, not a prop of the content, and the default is the bottom instead of the right.
- `SheetContent` is a `DrawerPopup` with a `DrawerContent` in it.
- There's no `SheetHeader` or `SheetFooter`: use a `<div>`.
- There's no close button in the corner. Add a `DrawerClose` where you want it.

## Color the Code of a Code Block

The [Code Block](https://phem.dev/ui/code-block/) colors its code on the server, so the page loads no highlighter. Install the package that finds the keywords, strings and comments:

```bash
composer require tempest/highlight
```

Then set the `language` of the code:

```php
<CodeBlock>
    <CodeBlockContent code={{ source }} language="php" />
</CodeBlock>
```

Without a `language`, the code has no colors and you don't need the package. A language that the package doesn't know also shows without colors.

The colors come from the `--syntax-keyword`, `--syntax-string`, `--syntax-number`, `--syntax-type`, `--syntax-property` and `--syntax-comment` variables of the theme. Override them like the other colors.

To add a language, register the highlighter as a service. Code blocks use it instead of the default one:

```yaml
# config/services.yaml
services:
    App\Highlight\RobotsTxtLanguage: ~

    Tempest\Highlight\Highlighter:
        calls:
            - addLanguage: ['@App\Highlight\RobotsTxtLanguage']
```

See the [tempest/highlight docs](https://github.com/tempestphp/highlight) for its languages and how to write one. Its markers for emphasis and diffs, such as `{+ added +}`, have no effect here: a code block always shows your code as it is. To mark lines, use `lineVariants`.

## Support Right-to-Left Languages

For a language such as Arabic or Hebrew, set the native `dir` attribute on `<html>`. There's no provider component:

```php
<html lang="ar" dir="rtl">
```

The components mirror their layout, icons, popups and arrow keys. For example, ArrowLeft opens a submenu, and a slider starts on the right. You can also set `dir` on one part of a page: `<Carousel dir="rtl">` in an English page, or `<div dir="ltr">` in an Arabic one.

Some parts don't mirror:

- `left` and `right` always mean that side of the screen. A sidebar stays on the left until you set `side="right"`, and the same goes for the `swipeDirection` of a drawer and the `side` of a popup. For a popup, use `inline-start` or `inline-end` to follow the text.
- Toasts stay at the bottom right.
- Code blocks, one-time codes and keyboard shortcuts read from left to right. Set `dir` on an `OTPField` to change its order.

If your app has both directions, choose the side from the locale:

```php
<Drawer swipeDirection={{ rtl ? 'left' : 'right' }}>...</Drawer>
```

In your own `className`, use the logical Tailwind classes, such as `ps-4`, `me-2`, `end-0` and `text-start`, in place of `pl-4`, `mr-2`, `right-0` and `text-left`. Flip an icon that points to a side with `rtl:rotate-180`.

## Draw a Chart

The [Chart](https://phem.dev/ui/chart/) is drawn on the server, so the page loads no chart library and the chart shows before any script runs. Give it your rows, the key that names each row, and the keys of the numbers:

```php
$visitors = [
    ['month' => 'January', 'desktop' => 186, 'mobile' => 80],
    ['month' => 'February', 'desktop' => 305, 'mobile' => 200],
];

<Chart label="Visitors by month" data={{ visitors }} category="month"
       series={{ {desktop: 'Desktop', mobile: 'Mobile'} }} className="h-64">
    <ChartGrid />
    <ChartYAxis />
    <ChartXAxis />
    <ChartTooltip />
    <ChartLegend />
</Chart>
```

This draws two bars for each month. Set `type` to `line`, `area`, `pie`, `radar` or `radial` to draw the same rows another way, and leave out the parts you don't need. When an event changes the rows, the chart updates with the rest of the page.

The tooltip needs the `chart` controller in `assets/controllers.json`. It also works with the arrow keys once the chart has the focus. Screen readers get a table with every number, titled with the `label`.

### Choose the Colors

Series take the `--chart-1` to `--chart-8` colors of the theme in order. The order keeps neighboring series distinct for people with color blindness, so check your own colors for that when you override them. After the eighth series, the color is gray: group the smallest ones in an "Other" row or series.

To keep a color on the same series when others come and go, set it yourself:

```php
series={{ {desktop: {label: 'Desktop', color: 'var(--chart-3)'}} }}
```

In a pie, and in a radial chart with one series, the colors belong to the rows. Set them by name with `colors={{ {Chrome: 'var(--chart-2)'} }}`.

### Set the Axis

The axis starts at zero and ends at a round number. To look closely at a line whose values are far from zero, pass `min` and `max`. Keep zero for bars and areas, because their length shows the value.

When the chart is too narrow for every name on the axis, it shows every second one, then every fourth. Point `field` at a shorter name in your rows to fit more of them, as in `<ChartXAxis field="short" />`. For long names, use `orientation="horizontal"`.

### Compare Scores in a Radar

A radar has a corner for each row and a shape for each series. It suits a few items that share the same scale, such as the scores of two laptops:

```php
$laptops = [
    ['feature' => 'Battery', 'air' => 92, 'pro' => 74],
    ['feature' => 'Speed', 'air' => 68, 'pro' => 95],
    ['feature' => 'Screen', 'air' => 75, 'pro' => 90],
];

<Chart type="radar" max={{ 100 }} label="Scores of two laptops" data={{ laptops }} category="feature"
       series={{ {air: 'Air', pro: 'Pro'} }} className="h-72">
    <ChartGrid />
    <ChartXAxis />
    <ChartTooltip />
    <ChartLegend />
</Chart>
```

`ChartXAxis` puts the names around the web, and `ChartYAxis` adds the numbers from the center to the top. For a round web, use `<ChartGrid shape="circle" />`. To draw a series as a line with no fill, give it the `line` type: `{air: {label: 'Air', type: 'line'}}`.

### Draw Rings or a Gauge

A radial chart bends the bars around a center, with one ring for each row and the first row on the outside. `startAngle` and `endAngle` set where the rings start and end, in degrees clockwise from the top. With one row and an open circle, you get a gauge:

```php
$storage = [['disk' => 'Storage', 'used' => 128]];

<Chart type="radial" startAngle={{ -90 }} endAngle={{ 90 }} innerRadius={{ 75 }} max={{ 200 }}
       label="Storage in GB" data={{ storage }} category="disk" series={{ {used: 'Used'} }} className="h-64">
    <ChartOverlay>128 GB</ChartOverlay>
</Chart>
```

`max` is the value of a full ring. Without it, the ring ends at a round number, as an axis does. With several rings, `endAngle={{ 270 }}` leaves a free quarter where `ChartYAxis` can write their names.

With more than one series, the bars share the ring of their row side by side. Set `stack="normal"` to put them end to end.

## Show the Files of a Form

An [Attachment](https://phem.dev/ui/attachment/) shows a file, but it doesn't upload it. [Your form uploads the files](forms.md#accept-file-uploads), and you render one attachment for each file that the server has:

```php
<form onSubmit={{ add }}>
    <input type="file" name="documents[]" multiple aria-label="Files" />
    <Button type="submit">Attach</Button>
    {% for index, file in files %}
        <Attachment key={{ index }}>
            <AttachmentMedia><FileIcon /></AttachmentMedia>
            <AttachmentContent>
                <AttachmentTitle>{{ file.name }}</AttachmentTitle>
                <AttachmentDescription>{{ file.size }}</AttachmentDescription>
            </AttachmentContent>
        </Attachment>
    {% endfor %}
    <div phem:loading={{ add }}>
        <Attachment state="uploading">
            <AttachmentContent>
                <AttachmentTitle>New files</AttachmentTitle>
                <AttachmentDescription role="status">Uploading</AttachmentDescription>
            </AttachmentContent>
        </Attachment>
    </div>
</form>
```

The last attachment shows only while the files upload. The `state` changes the look, so also write it in the description: screen readers don't announce the `state`.

The title of a file that uploads has a moving light, and an `AttachmentGroup` fades at the side with more files. Both come from classes of the theme that you can use on your own elements: `shimmer` on a text, and `scroll-fade-x` on a row with `overflow-x-auto`. Set `--scroll-fade-size` to change the width of the fade (`2.5rem` by default).

## Ask One Question at a Time

A [Questionnaire](https://phem.dev/ui/questionnaire/) is a form that shows one question at a time, for a survey, a setup in steps, or the questions of an assistant. It needs the `questionnaire` controller in `assets/controllers.json`:

```php
<Questionnaire onSubmit={{ save }}>
    <QuestionnaireProgress />
    <QuestionnaireItem name="plan" required>
        <QuestionnaireTitle>Which plan do you want?</QuestionnaireTitle>
        <QuestionnaireChoices>
            <QuestionnaireChoice value="plus">Plus</QuestionnaireChoice>
            <QuestionnaireChoice value="pro">Pro</QuestionnaireChoice>
            <QuestionnaireInput aria-label="Another plan" placeholder="Another plan..." />
        </QuestionnaireChoices>
        <QuestionnaireError>Choose a plan.</QuestionnaireError>
    </QuestionnaireItem>
    <QuestionnaireItem name="extras" multiple>...</QuestionnaireItem>
    <QuestionnaireActions>
        <QuestionnairePrevious />
        <QuestionnaireSkip />
        <QuestionnaireNext />
        <QuestionnaireSubmit />
    </QuestionnaireActions>
</Questionnaire>
```

Moving between the questions sends no request. The submit sends all the answers, so `save` can read them with [`#[MapForm]`](forms.md): `plan` is a string, and `extras` is a list because of `multiple`. A skipped question sends nothing.

To keep the answers in the state instead, put `phem:bind` on the `QuestionnaireItem`. If the server finds an error, its question opens again. Add a second `QuestionnaireError` for the message:

```php
<QuestionnaireItem name="day" phem:bind={{ day }} required>
    <QuestionnaireTitle>Which day?</QuestionnaireTitle>
    <QuestionnaireChoices>...</QuestionnaireChoices>
    <QuestionnaireError>Choose a day.</QuestionnaireError>
    <QuestionnaireError phem:error={{ day }} />
</QuestionnaireItem>
```

A question doesn't need choices. Put a `Textarea`, a `NativeSelect` or another control in it. For the keys, the errors and the events, see the [`phem-questionnaire` controller](controllers.md#ask-one-question-at-a-time).

If you're coming from shadcn/ui, note these differences:

- There's no `items` list: the questions are the `QuestionnaireItem` parts, and `item` opens one by its name.
- The checked answers go in the `defaultValue` of the `QuestionnaireItem`, not on each choice.
- **Next** goes on from an optional question without an answer. Set `required` to demand one.
- In a question with one answer, a text in the `QuestionnaireInput` replaces the choice.
- For a title outside the top of the question, like in a `CardHeader`, set a `tag` such as `h3`.

## Build a Conversation

A [Message](https://phem.dev/ui/message/) lays out one message: the avatar at the side, a [Bubble](https://phem.dev/ui/bubble/) with the text, and a footer below it. Set `align="end"` for the messages of the current user:

```php
{% for message in messages %}
    <Message key={{ message.id }} align={{ message.mine ? 'end' : 'start' }}>
        <MessageAvatar>
            <Avatar><AvatarImage src={{ message.avatar }} alt={{ message.sender }} /></Avatar>
        </MessageAvatar>
        <MessageContent>
            <Bubble variant={{ message.mine ? 'default' : 'secondary' }}>
                <BubbleContent>{{ message.text }}</BubbleContent>
            </Bubble>
        </MessageContent>
        <MessageFooter>{{ message.time }}</MessageFooter>
    </Message>
{% endfor %}
```

The bubble, the attachments and the footer follow the side of the message, so you set `align` once. Put the `MessageFooter` after the `MessageContent`, not inside it: that keeps the avatar next to the bubble instead of the footer.

Screen readers don't announce the side or the color, so name the sender in the avatar's `alt` or in a `MessageHeader`.

If you're coming from shadcn/ui, note that its footer goes inside the content.

### Scroll the Messages

Put the messages in a [Message Scroller](https://phem.dev/ui/message-scroller/), and give it a height. It needs the `message-scroller` controller in `assets/controllers.json`:

```php
<MessageScroller className="h-96">
    <MessageScrollerViewport>
        <MessageScrollerContent>
            {% for message in messages %}
                <MessageScrollerItem key={{ message.id }} scrollAnchor={{ message.mine }}>
                    <Message align={{ message.mine ? 'end' : 'start' }}>...</Message>
                </MessageScrollerItem>
            {% endfor %}
        </MessageScrollerContent>
    </MessageScrollerViewport>
    <MessageScrollerButton />
</MessageScroller>
```

New messages stay in view while the user is at the end. If they scroll up to read, their place doesn't change, and the button takes them back. With `scrollAnchor`, a new message of the user moves to the top and the answer appears below it, which suits a chat with an assistant. Leave it out for a chat between people.

To load older messages, put the button in the first `MessageScrollerItem`. The messages in view stay in place when the older ones appear above.

In a [feed](feeds.md), the items go in the rows:

```php
<ul phem:feed={{ messages }} className="flex flex-col gap-6">
    {% for message in messages %}
        <li><MessageScrollerItem>...</MessageScrollerItem></li>
    {% endfor %}
</ul>
```

To [stream an answer](events.md#stream-a-handlers-output), add `phem:stream` to the `BubbleContent` that shows it. The `className` hides the row until the text starts to arrive:

```php
<MessageScrollerItem key={{ 'answer-' ~ answers|length }} className="not-has-aria-busy:hidden">
    <Bubble variant="ghost"><BubbleContent phem:stream="answer" /></Bubble>
</MessageScrollerItem>
```

See the streamed example on the [Message Scroller page](https://phem.dev/ui/message-scroller/).

If you're coming from shadcn/ui, there's no provider, and `autoScroll` is on by default. Use the item's `id` instead of `messageId`, `scroll-mt-*` instead of `scrollPreviousItemPeek`, and links instead of `scrollToMessage()`.

### Show the Steps of an Agent

A [Trace](https://phem.dev/ui/trace/) lists what an assistant did before it answered: its reasoning, tool calls and sources. Each step is one line, and a step can open to show its details:

```php
<Trace>
    <TraceLine>
        <TraceIcon><FileIcon /></TraceIcon>
        <TraceTitle>Read OrderController.php</TraceTitle>
        <TraceDescription>84 lines</TraceDescription>
    </TraceLine>
    <TraceCollapsible defaultOpen={{ running }}>
        <TraceCollapsibleTrigger status={{ running ? 'running' : 'done' }}>
            <TraceTitle>{{ running ? 'Running the tests' : 'Ran the tests' }}</TraceTitle>
        </TraceCollapsibleTrigger>
        <TraceCollapsibleContent>{{ output }}</TraceCollapsibleContent>
    </TraceCollapsible>
</Trace>
```

With `defaultOpen={{ running }}`, the output shows while the tests run and closes when they end. If the user closes it earlier, it stays closed. Opening and closing needs the `collapsible` controller in `assets/controllers.json`; a trace with only `TraceLine` needs no controller.

To [stream the reasoning](events.md#stream-a-handlers-output) of an assistant into a step, add `phem:stream` to the details. The `className` hides the step until the text starts to arrive:

```php
<TraceCollapsible key={{ 'thought-' ~ thoughts|length }} defaultOpen className="not-has-aria-busy:hidden">
    <TraceCollapsibleTrigger status="running"><TraceTitle>Thinking</TraceTitle></TraceCollapsibleTrigger>
    <TraceCollapsibleContent phem:stream="thought" />
</TraceCollapsible>
```

When the handler ends, render the finished thought with the same `key` and without `defaultOpen`: the step stays in place and closes. See the reasoning example on the [Trace page](https://phem.dev/ui/trace/).

The `status` is `done`, `running`, `pending` or `error`. It only changes the look, so also say it in the title, as in "Failed to run the tests": screen readers don't announce the `status`.

Set `tag="a"` with an `href` to make a line a link, for example to a source. For a list of steps inside a step, put another `Trace` in the `TraceCollapsibleContent`.

If you're coming from shadcn/ui, don't wrap a `TraceLine` in a link or a trigger. The line takes the `tag`, and the `TraceCollapsibleTrigger` is already a line with its own `status`.
