// What an event sends of its DOM event: the value of the element, the form, the files, the key.

import { textValue } from "./phem_fields.js"
import { formFields, formOf, sentFileInputs, touchedNames, transferOf, transferredFiles, withUploadModes } from "./phem_form_data.js"

// The DOM events that send the fields of the form of their element.
const FORM_EVENTS = new Set(["submit", "change", "input", "click"])

// The payload of the DOM event of a handler element. `type` is the type of the handler
// event (see eventType() in phem_event_types.js), and `detail` the detail of a call.
export function payloadOf(root, el, event, type, detail) {
  // A submit, a change or a click of an element in a form sends the fields of the form, so its
  // handler can submit a Symfony form with them. The change and the click send the touched
  // fields too. The files go with the submit only.
  const submit = event.type === "submit"
  const form = FORM_EVENTS.has(event.type) ? formOf(el) : null
  const { fields, files } = form && root.contains(form) ? formFields(form, submit ? event.submitter : null) : { fields: null, files: [] }
  const payload = {
    type,
    // The text of the user: a controller can show another text (see phem_fields.js).
    value: "value" in el ? textValue(el) : null,
    checked: "checked" in el ? el.checked : null,
    key: event.key ?? null,
    form: fields,
  }

  if (fields && !submit) payload.touched = touchedNames(form)

  // An element in an item of a feed: the server loads the item again, so its handler is in the
  // render (see Phem\Rendering\FeedBinder). Not in the event data: EventRequests sends it.
  const item = el.closest("[data-phem-item]")
  const feed = item?.parentElement
  if (item && feed?.hasAttribute("data-phem-feed") && root.contains(feed)) {
    payload.item = { feed: feed.id, token: item.getAttribute("data-phem-item") }
  }

  // Not in the JSON: EventRequests sends the files as parts of a multipart body. The handler
  // can take them: then the controller empties their inputs (see clearFiles()).
  if (submit && files.length) {
    payload.fileInputs = sentFileInputs(form)
    payload.files = withUploadModes(files, (name) => payload.fileInputs.find(([input]) => input.name === name)?.[0])
  }

  // The text of a drop or a paste: the paste fires before the browser inserts it in the field.
  const transfer = transferOf(event)
  if (transfer) payload.text = transfer.getData?.("text/plain") ?? ""

  const transferred = transferredFiles(event)
  if (transferred.length) payload.files = withUploadModes(transferred, () => el)

  // The data of the JS code that calls the handler: it goes as JSON.
  if (type === "call") payload.detail = detail

  return payload
}
