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

    // The content of the preview at the place of the box, in the iframe that covers the window.
    const place = () => {
        const box = spacer.getBoundingClientRect()

        Object.assign(document.body.style, { position: 'absolute', margin: '0', top: `${box.top}px`, left: `${box.left}px`, width: `${box.width}px` })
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

        // The anchored popups take their place again in the larger window.
        window.dispatchEvent(new Event('resize'))
    }

    const uncover = () => {
        if (null === spacer || isOpen() || hasToasts()) {
            return
        }

        page.defaultView.removeEventListener('resize', place)
        page.removeEventListener('scroll', place)
        frame.style.removeProperty('pointer-events')
        frame.classList.remove('ui-demo__frame--overlay')
        spacer.remove()
        spacer = null
        document.body.removeAttribute('style')
    }

    // A dialog or a popup takes the pointer in the whole window: a press outside closes it.
    const open = () => {
        cover()
        frame.style.removeProperty('pointer-events')
    }

    // A popover: before it shows, so it takes its place in the larger window.
    document.addEventListener('beforetoggle', (event) => ('open' === event.newState ? open() : null), true)
    document.addEventListener('toggle', (event) => ('closed' === event.newState ? uncover() : null), true)

    // A dialog: its `open` attribute.
    new MutationObserver(() => (isOpen() ? open() : uncover())).observe(document.documentElement, { subtree: true, attributeFilter: ['open'] })

    // A toast: it comes and goes in its `phem-toast` element.
    const isToast = (node) => node instanceof Element && node.matches('[data-phem-toast]')

    new MutationObserver((records) => {
        if (records.some((record) => [...record.addedNodes, ...record.removedNodes].some(isToast))) {
            hasToasts() ? cover() : uncover()
        }
    }).observe(document.body, { subtree: true, childList: true })

    // The toasts do not block the website page: while there is no dialog and no popup, the pointer
    // goes through the iframe out of the box and of the toasts. The iframe covers the window from
    // its corner, so the point of an event is the same in the two documents. A margin around a toast
    // covers the gap between two toasts of an expanded stack.
    const inside = (event, box, margin = 0) => event.clientX >= box.left - margin && event.clientX <= box.right + margin && event.clientY >= box.top - margin && event.clientY <= box.bottom + margin
    const reaches = (event) => inside(event, spacer.getBoundingClientRect()) || [...document.querySelectorAll('[data-phem-toast]')].some((el) => inside(event, el.getBoundingClientRect(), 16))

    const through = (event) => {
        if (null === spacer) {
            return
        }

        if (isOpen() || reaches(event)) {
            frame.style.removeProperty('pointer-events')
        } else {
            frame.style.pointerEvents = 'none'
        }
    }

    page.addEventListener('pointermove', through)
    document.addEventListener('pointermove', through)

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

        requestAnimationFrame(uncover)
    }, true)
}
