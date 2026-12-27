import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from "vitest"
import { Application } from "@hotwired/stimulus"
import PhemController from "../dist/phem_controller.js"
import PhemQuestionnaireController from "../dist/phem_questionnaire_controller.js"
import { click, mount, nextDone, respond, settle } from "./support.js"

let application
let submits

beforeAll(() => {
  application = Application.start()
  application.register("phem", PhemController)
  application.register("phem-questionnaire", PhemQuestionnaireController)
})

const choice = (name, value, type = "radio", attributes = "") =>
  `<label><input type="${type}" id="${name.replace("[]", "")}-${value}" name="${name}" value="${value}" data-phem-questionnaire-target="choice" ${attributes}>${value}<kbd data-phem-questionnaire-target="shortcut"></kbd></label>`

const PLAN = `
  <fieldset id="plan" name="plan" data-phem-questionnaire-target="item" data-phem-questionnaire-required>
    <legend data-phem-questionnaire-target="title">Plan?</legend>
    <p id="help" data-phem-questionnaire-target="description">Help</p>
    ${choice("plan", "plus")}${choice("plan", "team", "radio", "disabled")}${choice("plan", "pro")}
    <input id="plan-other" name="plan" data-phem-questionnaire-target="input">
    <p id="plan-error" data-phem-questionnaire-target="error" hidden>Choose a plan.</p>
  </fieldset>`

const EXTRAS = `
  <fieldset id="extras" name="extras" data-phem-questionnaire-target="item">
    <div><h3 id="extras-title" data-phem-questionnaire-target="title">Extras?</h3></div>
    ${choice("extras[]", "mail", "checkbox")}${choice("extras[]", "chat", "checkbox")}
    <p id="extras-error" data-phem-questionnaire-target="error" hidden></p>
  </fieldset>`

const EMAIL = `
  <fieldset id="contact" name="contact" data-phem-questionnaire-target="item" data-phem-questionnaire-required>
    <legend>Email?</legend>
    <input id="email" type="email" name="contact" data-phem-questionnaire-target="input">
    <p id="contact-error" data-phem-questionnaire-target="error" hidden></p>
  </fieldset>`

const page = (items = PLAN + EXTRAS + EMAIL, attributes = "") => `
  <form id="q" data-controller="phem-questionnaire" ${attributes}>
    <div id="progress" role="progressbar" data-phem-questionnaire-target="progress">
      Question <span data-phem-questionnaire-target="current"></span> of <span data-phem-questionnaire-target="count"></span>
    </div>
    ${items}
    <button id="previous" type="button" data-phem-questionnaire-target="previous">Previous</button>
    <button id="skip" type="button" data-phem-questionnaire-target="skip">Skip</button>
    <button id="next" type="button" data-phem-questionnaire-target="next">Next</button>
    <button id="submit" type="submit" data-phem-questionnaire-target="submit">Send</button>
  </form>
  <button id="outside" type="button" data-phem-on-click="c1.h1">Outside</button>`

const $ = (id) => document.getElementById(id)
const shown = () => [...document.querySelectorAll("fieldset")].filter((el) => !el.hidden).map((el) => el.id)
const buttons = () => ["previous", "skip", "next", "submit"].filter((id) => !$(id).hidden)
const key = (el, name, init = {}) => {
  const event = new KeyboardEvent("keydown", { key: name, bubbles: true, cancelable: true, ...init })
  el.dispatchEvent(event)

  return event
}
const type = (id, text) => {
  $(id).value = text
  $(id).dispatchEvent(new Event("input", { bubbles: true }))
}
const sent = () => {
  const formData = new FormData($("q"))
  // jsdom gives no `formdata` event for the constructor.
  $("q").dispatchEvent(Object.assign(new Event("formdata"), { formData }))

  return [...formData]
}

beforeEach(() => {
  vi.stubGlobal("fetch", vi.fn())
  submits = 0
  document.addEventListener("submit", onSubmit)
})

const onSubmit = (event) => {
  if (!event.defaultPrevented) submits++
  event.preventDefault()
}

afterEach(async () => {
  document.removeEventListener("submit", onSubmit)
  document.body.innerHTML = ""
  await settle()
  vi.unstubAllGlobals()
})

describe("the questions", () => {
  it("shows the first question, its buttons and its place", async () => {
    await mount(page())

    expect(shown()).toEqual(["plan"])
    expect(buttons()).toEqual(["next"])
    expect($("q").dataset).toMatchObject({ current: "1", count: "3" })
    expect($("progress").getAttribute("aria-valuetext")).toBe("Question 1 of 3")
    expect($("progress").getAttribute("aria-valuenow")).toBe("1")
    expect($("progress").getAttribute("aria-valuemax")).toBe("3")
    expect($("progress").style.getPropertyValue("--questionnaire-count")).toBe("3")
    expect($("q").noValidate).toBe(true)
  })

  it("goes on and back, gives the focus to the question and says it", async () => {
    await mount(page())
    const changes = []
    $("q").addEventListener("phem-questionnaire:change", (event) => changes.push(event.detail))
    click("#plan-plus")
    click("#next")

    expect(shown()).toEqual(["extras"])
    expect(buttons()).toEqual(["previous", "skip", "next"])
    expect(document.activeElement).toBe($("extras"))

    click("#previous")
    expect(shown()).toEqual(["plan"])
    expect($("plan-plus").checked).toBe(true)
    expect(changes).toEqual([
      { item: "extras", current: 2, count: 3, source: "programmatic" },
      { item: "plan", current: 1, count: 3, source: "programmatic" },
    ])
  })

  it("opens the question of the server render", async () => {
    await mount(page(undefined, 'data-phem-questionnaire-item-value="contact"'))

    expect(shown()).toEqual(["contact"])
    expect(buttons()).toEqual(["previous", "submit"])
  })

  it("shows the submit button on the only question", async () => {
    await mount(page(PLAN))

    expect(buttons()).toEqual(["submit"])
  })

  it("does not count a disabled question, and follows a change", async () => {
    await mount(page(PLAN + EXTRAS.replace("<fieldset", "<fieldset disabled") + EMAIL))
    expect($("q").dataset.count).toBe("2")

    click("#plan-plus")
    click("#next")
    expect(shown()).toEqual(["contact"])

    $("extras").disabled = false
    await settle()
    expect($("q").dataset).toMatchObject({ current: "3", count: "3" })
  })

  it("opens the question at the same place when the question goes away", async () => {
    await mount(page(undefined, 'data-phem-questionnaire-item-value="extras"'))
    $("extras").focus()
    $("extras").disabled = true
    await settle()

    expect(shown()).toEqual(["contact"])
    expect(document.activeElement).toBe($("contact"))
  })

  it("names a question with a title that is not its legend", async () => {
    await mount(page())
    if (!("ariaLabelledByElements" in Element.prototype)) return

    expect($("plan").hasAttribute("aria-labelledby")).toBe(false)
    expect($("extras").ariaLabelledByElements).toEqual([$("extras-title")])
  })
})

describe("the answers", () => {
  it("keeps one answer in a question with radios", async () => {
    await mount(page())
    click("#plan-pro")
    type("plan-other", "Free")
    expect($("plan-pro").checked).toBe(false)
    expect(sent()).toContainEqual(["plan", "Free"])

    click("#plan-plus")
    expect($("plan-other").value).toBe("")
    expect(sent()).toEqual([["plan", "plus"]])
  })

  it("keeps the choices and the text in a question with checkboxes", async () => {
    await mount(page(EXTRAS.replace("</fieldset>", '<input id="extras-other" name="extras[]" data-phem-questionnaire-target="input"></fieldset>')))
    click("#extras-mail")
    type("extras-other", "Phone")
    expect(sent()).toEqual([["extras[]", "mail"], ["extras[]", "Phone"]])

    type("extras-other", " ")
    expect(sent()).toEqual([["extras[]", "mail"]])
  })

  it("does not go on with no answer, until the answer is there", async () => {
    await mount(page())
    click("#next")

    expect(shown()).toEqual(["plan"])
    expect($("plan-error").hidden).toBe(false)
    expect($("plan").hasAttribute("data-invalid")).toBe(true)
    expect(document.activeElement).toBe($("plan-plus"))

    type("plan-other", "  ")
    expect($("plan-error").hidden).toBe(false)
    type("plan-other", "Free")
    expect($("plan-error").hidden).toBe(true)
    expect($("plan").hasAttribute("data-invalid")).toBe(false)
  })

  it("goes on with no answer to an optional question", async () => {
    await mount(page(undefined, 'data-phem-questionnaire-item-value="extras"'))
    click("#next")

    expect(shown()).toEqual(["contact"])
    expect($("extras").dataset.status).toBe("unanswered")
  })

  it("empties a skipped question", async () => {
    await mount(page(undefined, 'data-phem-questionnaire-item-value="extras"'))
    click("#extras-mail")
    expect($("next").dataset.status).toBe("answered")
    click("#skip")

    expect(shown()).toEqual(["contact"])
    expect($("extras").dataset.status).toBe("skipped")
    expect($("extras-mail").checked).toBe(false)

    click("#extras-chat")
    expect($("extras").dataset.status).toBe("answered")
  })

  it("empties the other controls of a skipped question", async () => {
    await mount(page(`
      <fieldset id="more" name="more" data-phem-questionnaire-target="item">
        <textarea id="notes" name="notes">Hi</textarea>
        <select id="size" name="size"><option value="">None</option><option value="s" selected>S</option></select>
        <select id="unit" name="unit"><option value="cm" selected>cm</option></select>
        <input id="widget" type="hidden" name="widget" value="w">
      </fieldset>${EMAIL}`))

    click("#skip")
    expect($("notes").value).toBe("")
    expect($("size").value).toBe("")
    // A control that always has a value, and the value of a widget.
    expect($("unit").value).toBe("cm")
    expect($("widget").value).toBe("w")
  })

  it("submits the form when the user skips the last question", async () => {
    await mount(page(EXTRAS))
    click("#skip")

    expect(submits).toBe(1)
  })

  it("checks the value of a text field", async () => {
    await mount(page(EMAIL + EXTRAS))
    type("email", "ada")
    click("#next")

    expect(shown()).toEqual(["contact"])
    expect($("contact-error").textContent).not.toBe("")
    type("email", "ada@example.com")
    expect($("contact-error").hidden).toBe(true)
    click("#next")
    expect(shown()).toEqual(["extras"])
  })

  it("gives `required` to a control only when it is the only answer", async () => {
    await mount(page())

    expect($("plan-plus").required).toBe(false)
    expect($("email").required).toBe(true)
    expect($("extras-mail").required).toBe(false)

    await mount(page(PLAN.replace(/<input id="plan-other"[^>]*>/, "")))
    expect($("plan-plus").required).toBe(true)
  })
})

describe("the submit", () => {
  it("opens the first question that is not valid", async () => {
    await mount(page(undefined, 'data-phem-questionnaire-item-value="contact"'))
    type("email", "ada@example.com")
    const invalid = vi.fn()
    $("q").addEventListener("phem-questionnaire:invalid", invalid)
    click("#submit")

    expect(submits).toBe(0)
    expect(shown()).toEqual(["plan"])
    expect($("plan-error").hidden).toBe(false)
    expect(invalid.mock.calls[0][0].detail).toEqual({ item: "plan" })

    click("#plan-pro")
    $("q").requestSubmit()
    expect(submits).toBe(1)
  })

  it("starts again after a reset", async () => {
    await mount(page())
    click("#plan-pro")
    click("#next")
    click("#skip")
    $("q").reset()
    await new Promise((resolve) => setTimeout(resolve))

    expect(shown()).toEqual(["plan"])
    expect($("plan-pro").checked).toBe(false)
    expect($("extras").dataset.status).toBe("unanswered")
  })
})

describe("the keys", () => {
  it("goes on with Enter, and does not submit from the first question", async () => {
    await mount(page())
    expect(key($("plan-plus"), "Enter").defaultPrevented).toBe(true)
    expect(shown()).toEqual(["plan"])

    click("#plan-plus")
    key($("plan-plus"), "Enter")
    expect(shown()).toEqual(["extras"])
    expect(submits).toBe(0)
  })

  it("submits with Enter on the last question", async () => {
    await mount(page(EMAIL))
    type("email", "ada@example.com")
    key($("email"), "Enter")

    expect(submits).toBe(1)
  })

  it("goes on with Ctrl+Enter from a textarea, and Enter stays in it", async () => {
    await mount(page(EXTRAS.replace("</fieldset>", "<textarea id='notes'></textarea></fieldset>") + EMAIL))
    expect(key($("notes"), "Enter").defaultPrevented).toBe(false)
    key($("notes"), "Enter", { ctrlKey: true })

    expect(shown()).toEqual(["contact"])
  })

  it("goes through the answers with the arrow keys", async () => {
    await mount(page())
    $("plan").focus()
    key($("plan"), "ArrowDown")
    expect($("plan-plus").checked).toBe(true)
    expect(document.activeElement).toBe($("plan-plus"))

    // From one radio to the other, the browser does it.
    expect(key($("plan-plus"), "ArrowDown").defaultPrevented).toBe(false)
    key($("plan-pro"), "ArrowDown")
    expect(document.activeElement).toBe($("plan-other"))
    key($("plan-other"), "ArrowUp")
    expect($("plan-pro").checked).toBe(true)

    type("plan-other", "Free")
    expect(key($("plan-other"), "ArrowUp").defaultPrevented).toBe(false)
  })

  it("goes to another question with ArrowLeft and ArrowRight", async () => {
    await mount(page())
    key($("plan"), "ArrowRight")
    expect(shown()).toEqual(["plan"])
    expect($("plan-error").hidden).toBe(true)

    click("#plan-plus")
    expect(key($("plan-plus"), "ArrowRight").defaultPrevented).toBe(false)
    key($("next"), "ArrowRight")
    expect(shown()).toEqual(["extras"])
    key($("extras"), "ArrowLeft")
    expect(shown()).toEqual(["plan"])
    expect(key($("plan-other"), "ArrowRight").defaultPrevented).toBe(false)
  })

  it("chooses an answer with its key", async () => {
    await mount(page(undefined, 'data-phem-questionnaire-shortcuts-value="letters"'))
    expect([...$("plan").querySelectorAll("kbd")].map((el) => (el.hidden ? null : el.textContent))).toEqual(["A", null, "B"])
    expect($("plan-pro").getAttribute("aria-keyshortcuts")).toBe("B")

    key($("plan"), "b")
    expect($("plan-pro").checked).toBe(true)
    expect(document.activeElement).toBe($("plan-pro"))

    expect(key($("plan-other"), "a").defaultPrevented).toBe(false)
    expect(key($("plan"), "a", { ctrlKey: true }).defaultPrevented).toBe(false)
    expect(key($("plan"), "z").defaultPrevented).toBe(false)
    expect($("plan-pro").checked).toBe(true)
  })
})

describe("an event of the page", () => {
  const event = async (markup) => {
    respond(markup)
    const done = nextDone()
    click("#outside")
    await done
    await settle()
  }

  it("keeps the question and the answers", async () => {
    await mount(page())
    type("plan-other", "Free")
    click("#next")
    click("#extras-chat")
    await event(page().replace("Extras?", "More?"))

    expect($("extras-title").textContent).toBe("More?")
    expect(shown()).toEqual(["extras"])
    expect(buttons()).toEqual(["previous", "skip", "next"])
    expect($("progress").textContent.replace(/\s+/g, " ").trim()).toBe("Question 2 of 3")
    expect($("extras-chat").checked).toBe(true)
    expect($("plan-other").value).toBe("Free")
  })

  it("opens the question of a new `item` value", async () => {
    await mount(page())
    await event(page(undefined, 'data-phem-questionnaire-item-value="contact"'))

    expect(shown()).toEqual(["contact"])
  })

  it("counts a question that the server adds", async () => {
    await mount(page(PLAN))
    await event(page(PLAN + EMAIL))

    expect(shown()).toEqual(["plan"])
    expect(buttons()).toEqual(["next"])
    expect($("q").dataset.count).toBe("2")
  })
})

describe("an error of the server", () => {
  const ON_SUBMIT = 'data-phem-on-submit="c1.save"'
  const invalidPlan = PLAN.replace("<fieldset", "<fieldset data-phem-questionnaire-invalid").replace("Choose a plan.", "This plan is full.")
  const send = async (markup) => {
    respond(markup)
    const done = nextDone()
    $("q").requestSubmit($("submit"))
    await done
    await settle()
  }

  it("opens its question after the submit, until the answer changes", async () => {
    await mount(page(PLAN + EXTRAS, ON_SUBMIT))
    click("#plan-plus")
    click("#next")
    await send(page(invalidPlan + EXTRAS, ON_SUBMIT))

    expect(shown()).toEqual(["plan"])
    expect($("plan-error").hidden).toBe(false)
    expect($("plan-error").textContent).toBe("This plan is full.")
    expect(document.activeElement).toBe($("plan-plus"))

    click("#plan-pro")
    expect($("plan-error").hidden).toBe(true)

    // The same answer of the server has the same HTML: there is no morph of the question.
    click("#next")
    await send(page(invalidPlan + EXTRAS, ON_SUBMIT))
    expect(shown()).toEqual(["plan"])
    expect($("plan-error").hidden).toBe(false)
  })

  it("keeps the question and the answers while the submit locks the form", async () => {
    await mount(page(PLAN + EXTRAS, ON_SUBMIT))
    click("#plan-plus")
    click("#next")
    click("#extras-mail")

    let answer
    fetch.mockImplementationOnce(() => new Promise((resolve) => (answer = resolve)))
    $("q").requestSubmit($("submit"))
    await settle()
    expect($("extras-mail").disabled).toBe(true)
    expect($("extras").disabled).toBe(false)
    expect(shown()).toEqual(["extras"])
    expect($("extras").dataset.status).toBe("answered")
    expect($("q").dataset.count).toBe("2")

    const done = nextDone()
    respond(page(PLAN + EXTRAS, ON_SUBMIT))
    answer(await fetch())
    await done
    expect($("extras-mail").disabled).toBe(false)
    expect($("extras").dataset.status).toBe("answered")
  })

  it("opens its question when the `change` event of the text comes after the submit", async () => {
    await mount(page(invalidPlan, ON_SUBMIT))
    type("plan-other", "Free")
    expect($("plan-error").hidden).toBe(true)

    respond(page(invalidPlan, ON_SUBMIT))
    const done = nextDone()
    $("q").requestSubmit($("submit"))
    $("plan-other").dispatchEvent(new Event("change", { bubbles: true }))
    await done
    await settle()

    expect($("plan-error").hidden).toBe(false)
  })

  it("does not come back with an event of another part of the page", async () => {
    await mount(page(invalidPlan + EXTRAS, ON_SUBMIT))
    click("#plan-pro")
    expect($("plan-error").hidden).toBe(true)

    respond(page(invalidPlan.replace("Help", "New help") + EXTRAS, ON_SUBMIT))
    const done = nextDone()
    click("#outside")
    await done
    await settle()

    expect($("help").textContent).toBe("New help")
    expect($("plan-error").hidden).toBe(true)
  })

  it("does not stop the user", async () => {
    await mount(page(invalidPlan + EXTRAS))
    expect(shown()).toEqual(["plan"])
    click("#plan-plus")
    click("#next")

    expect(shown()).toEqual(["extras"])
  })

  it("shows the element of `phem:error` for the error of the server only", async () => {
    const bound = PLAN.replaceAll('type="radio"', 'type="radio" aria-invalid="true" aria-describedby="full"').replace("</fieldset>", '<p id="full" data-phem-questionnaire-target="error" hidden>Full.</p></fieldset>')
    await mount(page(bound + EXTRAS))
    expect($("full").hidden).toBe(false)
    expect($("plan-error").hidden).toBe(true)

    type("plan-other", "x")
    type("plan-other", "")
    click("#next")
    expect($("full").hidden).toBe(true)
    expect($("plan-error").hidden).toBe(false)
  })
})
