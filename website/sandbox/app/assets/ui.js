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
