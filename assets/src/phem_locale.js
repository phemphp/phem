// The language tag of a locale for Intl: a Symfony locale (`pt_BR`) is a tag (`pt-BR`). An empty
// locale, and a locale that Intl refuses, give undefined: the language of the browser. A widget
// with a bad locale works in the language of the browser, and does not fail.
export function languageTag(locale) {
  const tag = locale?.replaceAll("_", "-")
  if (!tag) return undefined

  try {
    return Intl.getCanonicalLocales(tag)[0]
  } catch {
    console.error(`[phem] "${locale}" is not a locale: the language of the browser applies`)

    return undefined
  }
}
