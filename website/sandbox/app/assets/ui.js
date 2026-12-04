// The entrypoint of the previews of the Base UI examples: their Tailwind CSS, and Stimulus with
// the controllers of controllers.json (lazy: a controller loads when the page uses it).
import { startStimulusApp } from '@symfony/stimulus-bundle'
import './styles/ui.css'

startStimulusApp()

// The links of the examples go to pages that the website does not have (/components/dialog): a
// click does nothing, also with a modifier key or the middle button. A link to an anchor of the
// page stays.
const leaves = (event) => {
    const link = event.target instanceof Element ? event.target.closest('a[href]') : null

    if (null !== link && !link.getAttribute('href').startsWith('#')) {
        event.preventDefault()
    }
}

document.addEventListener('click', leaves)
document.addEventListener('auxclick', leaves)

// The full-page popups. A dialog or a popup of an example (a menu, a select, a tooltip) shows in
// the top layer of the preview. While one is open, the iframe covers the window of the website
// page (the `ui-demo__frame--overlay` class of its site.css), with a transparent background, and
// the content of the preview stays at the place of the box: the backdrop of a dialog covers the
// page, and a menu goes past the box. A spacer keeps the place of the box in the page. Only a popup
// that opens after the load turns the overlay on. The toasts of an example (`data-phem-toast`) have
// a `fixed` place in the window, so the iframe also covers the window while there is a toast.
const frame = window.frameElement

if (null !== frame) {
    const page = frame.ownerDocument
    const isOpen = () => null !== document.querySelector('dialog[open], :popover-open')
    const hasToasts = () => null !== document.querySelector('[data-phem-toast]')
    let spacer = null
    let following = 0

    // The content of the preview at the place of the box, in the iframe that covers the window. The
    // anchored popups and toasts (phem_position.js) follow the resize of the window of the preview,
    // so they take their place again next to their anchor.
    const place = () => {
        const box = spacer.getBoundingClientRect()

        Object.assign(document.body.style, { position: 'absolute', margin: '0', top: `${box.top}px`, left: `${box.left}px`, width: `${box.width}px` })
        window.dispatchEvent(new Event('resize'))
    }

    // With no dialog and no popup, the toasts do not block the website page: the iframe goes under
    // the header of the website (the `ui-demo__frame--passive` class), and a clip path keeps only
    // the box and the toasts. The browser sends the pointer of the rest of the window to the page, for
    // a mouse and for a touch. The margin covers the shadow of a toast and the gap between two
    // toasts of an expanded stack. The iframe covers the window from its corner, so a box of the page
    // and a box of the preview have the same coordinates.
    const outline = (box, margin = 0) => `M${box.left - margin} ${box.top - margin}H${box.right + margin}V${box.bottom + margin}H${box.left - margin}Z`

    const fit = () => {
        if (isOpen()) {
            frame.classList.remove('ui-demo__frame--passive')
            frame.style.removeProperty('clip-path')

            return
        }

        const toasts = [...document.querySelectorAll('[data-phem-toast]')].map((el) => outline(el.getBoundingClientRect(), 16))

        frame.classList.add('ui-demo__frame--passive')
        frame.style.clipPath = `path('${[outline(spacer.getBoundingClientRect()), ...toasts].join(' ')}')`
    }

    // Each frame follows the moves of the toasts.
    const follow = () => {
        fit()
        following = requestAnimationFrame(follow)
    }

    const cover = () => {
        if (null !== spacer) {
            return
        }

        spacer = page.createElement('div')
        spacer.style.height = `${frame.getBoundingClientRect().height}px`
        frame.after(spacer)
        frame.classList.add('ui-demo__frame--overlay')
        place()
        page.defaultView.addEventListener('resize', place)
        page.addEventListener('scroll', place, { passive: true })
        follow()
    }

    // `force` puts the iframe back in its box also with an open popup: the page of the preview goes.
    const uncover = (force = false) => {
        if (null === spacer || (!force && (isOpen() || hasToasts()))) {
            return
        }

        cancelAnimationFrame(following)
        page.defaultView.removeEventListener('resize', place)
        page.removeEventListener('scroll', place)
        frame.style.removeProperty('clip-path')
        frame.classList.remove('ui-demo__frame--overlay', 'ui-demo__frame--passive')
        spacer.remove()
        spacer = null
        document.body.removeAttribute('style')
    }

    // The website page does not scroll while a dialog is open, or a popup that a press or a key
    // opened: the iframe covers the window, so a scroll of the page would move the example and leave
    // the popup at its place. A popup that the pointer opened (a tooltip, a preview card) does not
    // lock the page: a scroll moves it with its trigger. The gutter of the scrollbar stays, so the
    // page does not move to the side. A popup keeps its own scroll (a long list of options). A toast
    // does not lock the page.
    const PRESS = 1000
    let pressedAt = -Infinity
    let locked = null

    const press = (event) => {
        if (event.isTrusted) {
            pressedAt = performance.now()
        }
    }

    document.addEventListener('pointerdown', press, true)
    document.addEventListener('keydown', press, true)

    const lock = () => {
        if (null !== locked || (null === document.querySelector('dialog[open]') && performance.now() - pressedAt > PRESS)) {
            return
        }

        const root = page.documentElement
        locked = { overflow: root.style.overflow, gutter: root.style.scrollbarGutter }

        if (page.defaultView.innerWidth > root.clientWidth) {
            root.style.scrollbarGutter = 'stable'
        }

        root.style.overflow = 'hidden'
    }

    const unlock = (force = false) => {
        if (null === locked || (!force && isOpen())) {
            return
        }

        const root = page.documentElement
        root.style.overflow = locked.overflow
        root.style.scrollbarGutter = locked.gutter
        locked = null
    }

    // A dialog or a popup takes the pointer in the whole window: a press outside closes it.
    const open = () => {
        cover()
        frame.classList.remove('ui-demo__frame--passive')
        frame.style.removeProperty('clip-path')
        lock()
    }

    const close = () => {
        unlock()
        uncover()
    }

    // A popup can go with no event: a cancelled open, a popup or a dialog that leaves the page.
    const settle = () => (isOpen() ? null : close())

    // A popover: before it shows, so it takes its place in the larger window.
    document.addEventListener('beforetoggle', (event) => {
        if ('open' === event.newState) {
            open()
            requestAnimationFrame(settle)
        }
    }, true)
    document.addEventListener('toggle', (event) => ('closed' === event.newState ? close() : null), true)

    // A dialog: its `open` attribute.
    new MutationObserver(() => (isOpen() ? open() : close())).observe(document.documentElement, { subtree: true, attributeFilter: ['open'] })

    // A toast comes and goes in its `phem-toast` element. A popup or a dialog that leaves the page
    // (a morph) has no `toggle` event.
    const isToast = (node) => node instanceof Element && node.matches('[data-phem-toast]')
    const hasPopup = (node) => node instanceof Element && null !== (node.matches('[popover], dialog') ? node : node.querySelector('[popover], dialog'))

    new MutationObserver((records) => {
        const added = records.flatMap((record) => [...record.addedNodes])
        const removed = records.flatMap((record) => [...record.removedNodes])

        if ([...added, ...removed].some(isToast)) {
            hasToasts() ? cover() : uncover()
        }

        if (removed.some(hasPopup)) {
            settle()
        }
    }).observe(document.body, { subtree: true, childList: true })

    // The page of the preview goes (a run of the example, a reload): the website page gets its scroll
    // and its box again.
    window.addEventListener('pagehide', () => {
        unlock(true)
        uncover(true)
    })

    // A context menu opens at the point of its `contextmenu` event (or at the focused element for
    // the keyboard), and keeps that point. The cover moves the content in the window of the
    // iframe, so the cover comes first: the event goes again to its target with the point in the
    // larger window, before a controller reads it. The point (0, 0) of the keyboard stays. With no
    // popup in the next frame, the iframe goes back in its box.
    window.addEventListener('contextmenu', (event) => {
        if (!event.isTrusted || null !== spacer) {
            return
        }

        event.stopImmediatePropagation()
        cover()

        const box = spacer.getBoundingClientRect()
        const keyboard = 0 === event.clientX && 0 === event.clientY
        const copy = new MouseEvent('contextmenu', {
            bubbles: true,
            cancelable: true,
            composed: true,
            button: event.button,
            buttons: event.buttons,
            clientX: keyboard ? 0 : event.clientX + box.left,
            clientY: keyboard ? 0 : event.clientY + box.top,
            screenX: event.screenX,
            screenY: event.screenY,
            ctrlKey: event.ctrlKey,
            shiftKey: event.shiftKey,
            altKey: event.altKey,
            metaKey: event.metaKey,
        })

        if (!event.target.dispatchEvent(copy)) {
            event.preventDefault()
        }

        requestAnimationFrame(() => uncover())
    }, true)
}
