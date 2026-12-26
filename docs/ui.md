# Base UI Components

Phem comes with ready-to-use components styled with Tailwind CSS v4. Import them from `Phem\Ui` in your `.phem` files.

## Component Index

Each page shows live examples, the PHP imports you need, and the available props.

| Category | Components |
|---|---|
| Buttons | [Button](https://phem.dev/ui/button/), [Button Group](https://phem.dev/ui/button-group/), [Toggle](https://phem.dev/ui/toggle/), [Toggle Group](https://phem.dev/ui/toggle-group/), [Toolbar](https://phem.dev/ui/toolbar/) |
| Forms | [Field](https://phem.dev/ui/field/), [Fieldset](https://phem.dev/ui/fieldset/), [Form](https://phem.dev/ui/form/), [Label](https://phem.dev/ui/label/) |
| Inputs | [Calendar](https://phem.dev/ui/calendar/), [Date Picker](https://phem.dev/ui/date-picker/), [Input](https://phem.dev/ui/input/), [Input Group](https://phem.dev/ui/input-group/), [Number Field](https://phem.dev/ui/number-field/), [OTP Field](https://phem.dev/ui/otp-field/), [Slider](https://phem.dev/ui/slider/), [Textarea](https://phem.dev/ui/textarea/) |
| Selection | [Autocomplete](https://phem.dev/ui/autocomplete/), [Checkbox](https://phem.dev/ui/checkbox/), [Checkbox Group](https://phem.dev/ui/checkbox-group/), [Combobox](https://phem.dev/ui/combobox/), [Native Select](https://phem.dev/ui/native-select/), [Radio Group](https://phem.dev/ui/radio-group/), [Select](https://phem.dev/ui/select/), [Switch](https://phem.dev/ui/switch/) |
| Navigation | [Breadcrumb](https://phem.dev/ui/breadcrumb/), [Navigation Menu](https://phem.dev/ui/navigation-menu/), [Pagination](https://phem.dev/ui/pagination/), [Tabs](https://phem.dev/ui/tabs/) |
| Menus | [Command](https://phem.dev/ui/command/), [Context Menu](https://phem.dev/ui/context-menu/), [Menu](https://phem.dev/ui/menu/), [Menubar](https://phem.dev/ui/menubar/) |
| Overlays | [Alert Dialog](https://phem.dev/ui/alert-dialog/), [Dialog](https://phem.dev/ui/dialog/), [Drawer](https://phem.dev/ui/drawer/), [Popover](https://phem.dev/ui/popover/), [Preview Card](https://phem.dev/ui/preview-card/), [Tooltip](https://phem.dev/ui/tooltip/) |
| Layout | [Accordion](https://phem.dev/ui/accordion/), [Aspect Ratio](https://phem.dev/ui/aspect-ratio/), [Card](https://phem.dev/ui/card/), [Carousel](https://phem.dev/ui/carousel/), [Collapsible](https://phem.dev/ui/collapsible/), [Resizable](https://phem.dev/ui/resizable/), [Scroll Area](https://phem.dev/ui/scroll-area/), [Separator](https://phem.dev/ui/separator/), [Sidebar](https://phem.dev/ui/sidebar/) |
| Data display | [Avatar](https://phem.dev/ui/avatar/), [Badge](https://phem.dev/ui/badge/), [Empty](https://phem.dev/ui/empty/), [Item](https://phem.dev/ui/item/), [Kbd](https://phem.dev/ui/kbd/), [Marker](https://phem.dev/ui/marker/), [Meter](https://phem.dev/ui/meter/), [Table](https://phem.dev/ui/table/) |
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
