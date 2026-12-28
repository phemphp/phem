// What an event sends of a form: its fields, its touched fields and its files, and the files of a
// drop or a paste.

import { UPLOAD_MODES } from "./phem_upload.js"

const TEXT_INPUTS = new Set(["text", "search", "email", "url", "tel", "password", "number", "date", "time", "datetime-local", "month", "week", "color", "range"])

export function isTextLike(el) {
  return el instanceof HTMLTextAreaElement || (el instanceof HTMLInputElement && TEXT_INPUTS.has(el.type))
}

// The form of an element: the form itself, the form of a control (also with a `form` attribute),
// or the form around it.
export function formOf(el) {
  return el instanceof HTMLFormElement ? el : (el.form ?? el.closest("form"))
}

// The fields of a form as [name, value] pairs, so a name can have more than one value
// (`<select multiple>`, checkboxes). The button that submits the form is a field too. The files
// are [name, File] pairs: a file input with no file gives an empty File, which is left out.
export function formFields(form, submitter) {
  const fields = []
  const files = []

  for (const [name, value] of new FormData(form, submitter ?? null)) {
    if (typeof value === "string") fields.push([name, value])
    else if (value.name !== "" || value.size > 0) files.push([name, value])
  }

  return { fields, files }
}

// Whether a submit sends the files of a file input: it has a name and a form. A disabled input
// sends nothing, but a submit locks its form while its files upload.
export function isFormFileInput(field) {
  return field instanceof HTMLInputElement && field.type === "file" && field.name !== "" && field.form !== null
}

// The file inputs of a form whose files a submit sends (see formFields()), with a copy of their
// files: the morph does not change them, so the controller empties them when the handler took the
// files (see clearFiles()). A copy, because a browser can change the same FileList when the user
// selects other files.
export function sentFileInputs(form) {
  return [...form.elements].filter((f) => isFormFileInput(f) && !f.matches(":disabled") && f.files.length).map((f) => [f, [...f.files]])
}

// After the morph of a handler that took the files of its submit (`$reply->clearFiles()`): empties
// the file inputs that sent them (see sentFileInputs()), as a full page POST does. An input whose
// files the user changed after the request left keeps its new files.
export function clearFiles(inputs) {
  for (const [input, files] of inputs) {
    if (input.files.length !== files.length || files.some((file, i) => input.files[i] !== file)) continue

    input.value = ""
    // The `phem-upload` controller removes its previews.
    input.dispatchEvent(new CustomEvent("phem:clear-files", { bubbles: true }))
  }
}

// The mark of a field of a form that the user touched: the server renders it (see
// Phem\Form\TouchedFieldsExtension), and the controller sets it on each change (see MorphRules).
export const TOUCHED = "data-phem-touched"

// The names of the touched fields of a form: an event of the form sends them, so the server shows
// the errors of these fields only.
export function touchedNames(form) {
  return [...new Set([...form.elements].filter((f) => f.name && f.hasAttribute(TOUCHED)).map((f) => f.name))]
}

// The name of the multipart parts of the files of a drop or a paste (Phem\Event::FILES).
const TRANSFERRED_FILES = "_phem_files[]"

// The data of a drop or a paste, or null for another event.
export function transferOf(event) {
  return event.type === "drop" ? (event.dataTransfer ?? null) : event.type === "paste" ? (event.clipboardData ?? null) : null
}

// The files of a drop or a paste, as multipart parts (see EventRequest). The server gives
// them to the handler as a list. A copy: the browser empties the FileList after the event.
export function transferredFiles(event) {
  return [...(transferOf(event)?.files ?? [])].map((file) => [TRANSFERRED_FILES, file])
}

// The multipart parts of the files, with the mode of the `data-phem-upload` of their input (or of
// the element of a drop or a paste): [name, file, mode], with null for a file that goes with the
// event. The files that go up before the event come first, so the progress of the event follows
// their order (see LoadingState).
export function withUploadModes(files, inputOf) {
  const parts = files.map(([name, file]) => {
    const mode = inputOf(name)?.dataset?.phemUpload ?? null
    return [name, file, UPLOAD_MODES.has(mode) ? mode : null]
  })

  return [...parts.filter(([, , mode]) => mode), ...parts.filter(([, , mode]) => !mode)]
}
