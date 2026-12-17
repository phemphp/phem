import { afterEach, describe, expect, it } from "vitest"
import { headKey, syncHead } from "../dist/phem_head.js"

const tag = (html) => {
  const template = document.createElement("template")
  template.innerHTML = html

  return template.content.firstElementChild
}

const head = (depth, tags) => `<template data-phem-head="${depth}">${tags}</template>`

describe("phem_head", () => {
  afterEach(() => {
    document.head.innerHTML = ""
    document.body.innerHTML = ""
    document.title = ""
  })

  it("gives the key of the duplicates of a tag", () => {
    expect(headKey(tag("<title>Home</title>"))).toBe("title")
    expect(headKey(tag(`<meta name="Description" content="x">`))).toBe("meta:name:description")
    expect(headKey(tag(`<meta property="og:title" content="x">`))).toBe("meta:property:og:title")
    expect(headKey(tag(`<meta http-equiv="refresh" content="30">`))).toBe("meta:http-equiv:refresh")
    expect(headKey(tag(`<meta charset="utf-8">`))).toBe("meta:charset")
    expect(headKey(tag(`<meta content="x">`))).toBeNull()
    expect(headKey(tag(`<link rel="icon" href="/a.png">`))).toBeNull()
  })

  it("puts the deepest tag of each key in the head", () => {
    document.head.innerHTML = `<meta charset="utf-8"><title data-phem-head>My app</title><script></script>`
    document.body.innerHTML = head(2, `<title>My app</title><meta name="description" content="App">`) + `<main>${head(4, `<title>Inbox</title>`)}</main>`

    syncHead()

    expect(document.title).toBe("Inbox")
    expect(document.head.innerHTML).toBe(`<meta charset="utf-8"><title data-phem-head="">Inbox</title><meta name="description" content="App" data-phem-head=""><script></script>`)
  })

  it("gives the last tag the win when two tags have the same depth", () => {
    document.body.innerHTML = head(3, `<meta name="Description" content="first">`) + head(3, `<meta name="description" content="last">`)

    syncHead()

    const metas = document.head.querySelectorAll("meta")
    expect(metas).toHaveLength(1)
    expect(metas[0].getAttribute("content")).toBe("last")
  })

  it("removes the tags of a template that went away", () => {
    document.head.innerHTML = `<title data-phem-head>Hello</title><link rel="stylesheet" href="/reader.css" data-phem-head>`
    document.body.innerHTML = head(3, `<title>Inbox</title>`)

    syncHead()

    expect(document.title).toBe("Inbox")
    expect(document.head.querySelector("link")).toBeNull()
  })

  it("keeps a tag that did not change", () => {
    document.head.innerHTML = `<link rel="stylesheet" href="/app.css" data-phem-head="">`
    const link = document.head.firstElementChild
    document.body.innerHTML = head(3, `<link rel="stylesheet" href="/app.css">`) + head(4, `<link rel="stylesheet" href="/app.css"><link rel="icon" href="/a.png">`)

    syncHead()

    expect(document.head.firstElementChild).toBe(link)
    expect(document.head.querySelectorAll("link")).toHaveLength(2)
  })

  it("keeps the <Head> of the document in the head for the next sync", () => {
    document.head.innerHTML = head(4, `<title>My app</title><meta name="description" content="App">`) + `<title data-phem-head="">Inbox</title><meta name="description" content="App" data-phem-head="">`
    document.body.innerHTML = `<main>${head(8, `<title>Inbox</title>`)}</main>`

    syncHead()
    document.querySelector("main").innerHTML = ""
    syncHead()

    expect(document.head.querySelector("template[data-phem-head]")).not.toBeNull()
    expect(document.title).toBe("My app")
    expect(document.head.querySelector("meta[name=description]").getAttribute("content")).toBe("App")
  })

  it("does not count the tags of a modal that fades out after its close", () => {
    document.head.innerHTML = head(4, `<title>List</title>`) + `<title data-phem-head="">Item</title>`
    document.body.innerHTML = `<dialog data-phem-modal-route data-phem-modal-closing>${head(4, `<title>Item</title>`)}</dialog>`

    syncHead()

    expect(document.title).toBe("List")
  })

  it("does not count the meta and link tags of a modal that fades out after its close", () => {
    document.head.innerHTML = head(4, `<meta name="description" content="List">`) + `<meta name="description" content="Item" data-phem-head=""><link rel="stylesheet" href="/item.css" data-phem-head="">`
    document.body.innerHTML = `<dialog data-phem-modal-route data-phem-modal-closing>${head(8, `<meta name="description" content="Item"><link rel="stylesheet" href="/item.css">`)}</dialog>`

    syncHead()

    expect(document.head.querySelector("meta[name=description]").getAttribute("content")).toBe("List")
    expect(document.head.querySelector("link")).toBeNull()
  })

  it("leaves the tags of the document alone", () => {
    document.head.innerHTML = `<meta name="viewport" content="width=device-width">`

    syncHead()

    expect(document.head.innerHTML).toBe(`<meta name="viewport" content="width=device-width">`)
  })
})
