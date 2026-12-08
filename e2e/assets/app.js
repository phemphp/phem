// Starts Stimulus with the controllers of controllers.json: the phem controller. window.Stimulus
// lets the tests wait until the lazy controllers connect.
import { startStimulusApp } from '@symfony/stimulus-bundle'

window.Stimulus = startStimulusApp()
