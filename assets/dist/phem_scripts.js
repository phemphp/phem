// Copies of the scripts of a fragment: a script of a `<template>`, or of a document of DOMParser,
// does not run when it goes in the page, but a copy does, as in the page.
//
//     activateScripts(template.content)
export function activateScripts(fragment) {
  for (const script of fragment.querySelectorAll("script")) {
    const copy = document.createElement("script")
    for (const { name, value } of script.attributes) copy.setAttribute(name, value)
    copy.nonce = script.nonce
    copy.textContent = script.textContent
    script.replaceWith(copy)
  }
}
