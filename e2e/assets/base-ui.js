// The entrypoint of the pages of the Phem\Ui examples (src/BaseUi/): the Tailwind CSS of the
// components, and Stimulus. window.Stimulus lets the tests wait until the lazy controllers connect.
import { startStimulusApp } from '@symfony/stimulus-bundle'
import './styles/base-ui.css'

window.Stimulus = startStimulusApp()
