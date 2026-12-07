// The entrypoint of the page of the agent bridge test (src/Ui/Agent/): the bridge in
// window.createAgent, so the test can call it, and the page tools for the model of the server.
import { createAgent, serveTools } from '@phem/phem/agent'

window.createAgent = createAgent
serveTools(createAgent())
