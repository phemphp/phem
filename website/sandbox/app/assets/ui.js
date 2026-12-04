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
// that opens after the load turns the overlay on.
const frame = window.frameElement

if (null !== frame) {
    const page = frame.ownerDocument
    const isOpen = () => null !== document.querySelector('dialog[open], :popover-open')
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

        // The anchored popups take their place again in the larger window.
        window.dispatchEvent(new Event('resize'))
    }

    const uncover = () => {
        if (null === spacer || isOpen()) {
            return
        }

        page.defaultView.removeEventListener('resize', place)
        frame.classList.remove('ui-demo__frame--overlay')
        spacer.remove()
        spacer = null
        document.body.removeAttribute('style')
    }

    // A popover: before it shows, so it takes its place in the larger window.
    document.addEventListener('beforetoggle', (event) => ('open' === event.newState ? cover() : null), true)
    document.addEventListener('toggle', (event) => ('closed' === event.newState ? uncover() : null), true)

    // A dialog: its `open` attribute.
    new MutationObserver(() => (isOpen() ? cover() : uncover())).observe(document.documentElement, { subtree: true, attributeFilter: ['open'] })
}
