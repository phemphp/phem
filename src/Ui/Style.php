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

namespace Phem\Ui;

/**
 * The classes that several components share, copied from the Tailwind demos of Base UI.
 *
 * The values are full class names in the source, so the Tailwind build of the app finds them.
 */
final class Style
{
    /** A popup: the box of a popover, a menu, a select… */
    public const string POPUP = 'border border-border bg-popover text-popover-foreground rounded-popup shadow-popup';

    /**
     * The box of a dialog, centered in the viewport. The `<dialog>` resets come first. `z-50` puts a
     * dialog that is not modal (not in the top layer) above the page.
     */
    public const string DIALOG = 'm-0 inset-auto max-h-none fixed z-50 top-1/2 left-1/2 -mt-8 open:flex w-96 max-w-[calc(100vw-3rem)] -translate-x-1/2 -translate-y-1/2 flex-col gap-4 bg-popover p-4 text-popover-foreground border border-border rounded-popup shadow-popup transition-[scale,opacity] duration-100 ease-out data-ending-style:scale-[0.98] data-ending-style:opacity-0 data-starting-style:scale-[0.98] data-starting-style:opacity-0 backdrop:bg-overlay backdrop:transition-opacity backdrop:duration-150 data-starting-style:backdrop:opacity-0 data-ending-style:backdrop:opacity-0';

    /** The arrow of a popover or a tooltip: a square turned 45 degrees, on the side of the anchor. */
    public const string ARROW = "absolute block w-3 h-1.5 overflow-clip data-[side=bottom]:top-[-6px] data-[side=left]:right-[-9px] data-[side=left]:rotate-90 data-[side=right]:left-[-9px] data-[side=right]:-rotate-90 data-[side=top]:bottom-[-6px] data-[side=top]:rotate-180 before:content-[''] before:absolute before:bottom-0 before:left-1/2 before:w-[calc(6px*sqrt(2))] before:h-[calc(6px*sqrt(2))] before:bg-popover before:border before:border-border before:[transform:translate(-50%,50%)_rotate(45deg)]";

    /** The popup of a menu or a context menu. */
    public const string MENU_POPUP = 'm-0 inset-auto overflow-visible relative origin-[var(--transform-origin)] border border-border bg-popover py-1 text-popover-foreground rounded-popup shadow-popup outline-hidden transition-[scale,opacity] duration-100 ease-out data-ending-style:scale-[0.98] data-ending-style:opacity-0 data-starting-style:scale-[0.98] data-starting-style:opacity-0 [&[hidden]]:hidden';

    /** The popup of a menu in a Menubar: only the Menubar demo of Base UI stops the animation of an instant open or close. */
    public const string MENUBAR_POPUP = self::MENU_POPUP.' data-instant:transition-none';

    /** An item of a menu: the highlight is a bar inside the popup. */
    public const string MENU_ITEM = "flex w-full cursor-default py-2 ps-4 pe-8 text-start text-sm leading-4 outline-hidden select-none data-highlighted:relative data-highlighted:z-0 data-highlighted:text-highlight-foreground data-highlighted:before:absolute data-highlighted:before:inset-x-1 data-highlighted:before:inset-y-0 data-highlighted:before:z-[-1] data-highlighted:before:bg-highlight data-highlighted:before:content-[''] data-disabled:text-disabled-foreground data-disabled:opacity-(--disabled-opacity)";

    /** An item of a menu in a Menubar: Base UI gives it less space on the right. */
    public const string MENUBAR_ITEM = "flex w-full cursor-default items-center justify-between gap-4 py-2 ps-4 pe-4 text-start text-sm leading-4 font-normal outline-hidden select-none data-highlighted:relative data-highlighted:z-0 data-highlighted:text-highlight-foreground data-highlighted:before:absolute data-highlighted:before:inset-x-1 data-highlighted:before:inset-y-0 data-highlighted:before:z-[-1] data-highlighted:before:bg-highlight data-highlighted:before:content-[''] data-disabled:text-disabled-foreground data-disabled:opacity-(--disabled-opacity)";

    /** A checkbox item or a radio item of a menu: a column for the indicator, and a column for the label. */
    public const string MENU_CHECK_ITEM = "grid w-full cursor-default grid-cols-[1rem_1fr] items-center gap-2 py-2 ps-2.5 pe-8 text-start text-sm leading-4 outline-hidden select-none data-highlighted:relative data-highlighted:z-0 data-highlighted:text-highlight-foreground data-highlighted:before:absolute data-highlighted:before:inset-x-1 data-highlighted:before:inset-y-0 data-highlighted:before:z-[-1] data-highlighted:before:bg-highlight data-highlighted:before:content-[''] data-disabled:text-disabled-foreground data-disabled:opacity-(--disabled-opacity)";

    /** A checkbox item or a radio item of a menu in a Menubar. */
    public const string MENUBAR_CHECK_ITEM = "grid w-full cursor-default grid-cols-[1rem_1fr] items-center gap-2 py-2 ps-2.5 pe-4 text-start text-sm leading-4 outline-hidden select-none data-highlighted:relative data-highlighted:z-0 data-highlighted:text-highlight-foreground data-highlighted:before:absolute data-highlighted:before:inset-x-1 data-highlighted:before:inset-y-0 data-highlighted:before:z-[-1] data-highlighted:before:bg-highlight data-highlighted:before:content-[''] data-disabled:text-disabled-foreground data-disabled:opacity-(--disabled-opacity)";

    /** The item that opens a submenu. */
    public const string MENU_SUBMENU_TRIGGER = "flex w-full cursor-default items-center justify-between gap-4 py-2 ps-4 pe-2 text-start text-sm leading-4 font-normal outline-hidden select-none data-popup-open:relative data-popup-open:z-0 data-popup-open:before:absolute data-popup-open:before:inset-x-1 data-popup-open:before:inset-y-0 data-popup-open:before:z-[-1] data-popup-open:before:bg-accent data-popup-open:before:content-[''] data-highlighted:relative data-highlighted:z-0 data-highlighted:text-highlight-foreground data-highlighted:before:absolute data-highlighted:before:inset-x-1 data-highlighted:before:inset-y-0 data-highlighted:before:z-[-1] data-highlighted:before:bg-highlight data-highlighted:before:content-[''] data-highlighted:data-popup-open:before:bg-highlight data-disabled:text-disabled-foreground data-disabled:opacity-(--disabled-opacity)";

    /** A checkbox box: a 16 px square, filled when it is checked. */
    public const string CHECKBOX = 'flex size-4 shrink-0 items-center justify-center border rounded-control p-0 border-input bg-background text-background data-checked:bg-primary data-checked:text-primary-foreground data-indeterminate:bg-primary data-indeterminate:text-primary-foreground data-disabled:opacity-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

    /** A toggle button in a toggle group or a toolbar: filled when it is pressed. */
    public const string GROUP_TOGGLE = 'flex size-control items-center justify-center border-none rounded-control bg-transparent text-foreground select-none hover:bg-accent active:not-data-disabled:not-data-pressed:bg-accent-active data-pressed:bg-primary data-pressed:text-primary-foreground data-pressed:hover:bg-primary data-pressed:hover:text-primary-foreground focus-visible:relative focus-visible:z-1 focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring data-disabled:text-disabled-foreground data-disabled:opacity-(--disabled-opacity) data-disabled:pointer-events-none';

    /** A button of a toolbar. */
    public const string TOOLBAR_BUTTON = 'flex h-control min-w-control items-center justify-center gap-2 rounded-control border-0 bg-transparent px-3 font-[inherit] text-sm leading-none whitespace-nowrap font-normal text-foreground select-none hover:bg-accent active:not-data-disabled:not-data-pressed:bg-accent-active data-pressed:bg-primary data-pressed:text-primary-foreground data-pressed:hover:bg-primary data-pressed:hover:text-primary-foreground focus-visible:bg-transparent focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring data-disabled:text-disabled-foreground data-disabled:opacity-(--disabled-opacity) data-disabled:pointer-events-none';

    /** A link or a trigger of a navigation menu in a content: a card with a title and a description. */
    public const string NAVIGATION_CARD = 'relative block h-full w-full border-0 bg-transparent p-2 text-start text-sm font-normal text-inherit no-underline hover:bg-accent focus-visible:outline-2 focus-visible:-outline-offset-1 focus-visible:outline-ring';

    /** The button of a Questionnaire that goes on: the main action. */
    public const string QUESTIONNAIRE_ACTION = 'border-primary bg-primary text-primary-foreground hover:bg-primary/90 active:not-data-disabled:not-aria-disabled:bg-primary/80 focus-visible:outline-offset-2 [&[hidden]]:hidden';

    /** The text of a label: a Label or a FieldLabel. */
    public const string LABEL = 'text-sm font-bold text-foreground data-disabled:text-disabled-foreground data-disabled:opacity-(--disabled-opacity)';

    /** The title and the description of a dialog or a popover. */
    public const string TITLE = 'text-base font-bold';
    public const string DESCRIPTION = 'text-sm text-muted-foreground';
}
