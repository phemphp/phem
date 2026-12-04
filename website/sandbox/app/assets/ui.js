// The entrypoint of the previews of the Base UI examples: their Tailwind CSS, and Stimulus with
// the controllers of controllers.json (lazy: a controller loads when the page uses it).
import { startStimulusApp } from '@symfony/stimulus-bundle'
import './styles/ui.css'

startStimulusApp()
