// The entrypoint of the page of the agent bridge test (src/Ui/Agent/): the bridge in
// window.createAgent, so the test can call it, and the page tools for the model of the server.
// window.pageChanges gets the changes of agent.subscribe() from the load of the page, before the
// lazy controllers join.
import { createAgent, serveTools } from '@phem/phem/agent'

window.createAgent = createAgent
window.pageChanges = []
createAgent().subscribe((changes) => window.pageChanges.push(...changes))
serveTools(createAgent())
