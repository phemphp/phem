// Builds the client that a page loads: the minified files of dist/, from the sources in src/.
// `make assets` runs it. dist/ is in git, because Composer installs phem/phem from its tag: commit
// it with each change of src/ (CI fails when it is not up to date).
//
// - Each controller of package.json, and each module that an app imports (PUBLIC_MODULES), is a
//   file with the name of its source.
// - phem_controller.js has the modules that only the `phem` controller needs, and phem_shared.js the
//   ones that the other controllers need too. Each page loads both. A controller must work with no
//   `phem` controller and must not start Turbo, so phem_shared.js does not import Turbo.
// - phem_shared.js also has the small helpers of many controllers (HELPERS): a file for them would be
//   one more request.
// - A module that only an `import()` loads (src/phem_on_demand.js) is a file: a page loads it when it
//   needs it.
// - Another module goes into the file that uses it. A module that many files use is a file: it
//   keeps its state in one place.
import { copyFile, mkdir, readFile, rm, writeFile } from "node:fs/promises"
import { basename, join } from "node:path"
import { transform } from "lightningcss"
import { rollup } from "rollup"
import { minify } from "terser"

const SRC = join(import.meta.dirname, "src")
const DIST = join(import.meta.dirname, "dist")

const CORE = "phem_controller"
const SHARED = "phem_shared"
const TURBO = "@hotwired/turbo"

// The modules that an app imports (docs/agents-in-the-page.md).
const PUBLIC_MODULES = ["phem_agent", "phem_agent_members", "phem_source"]

// The small helpers of many controllers, in phem_shared.js. The `phem` controller does not need them,
// so each page pays for them: only a few lines go here.
const HELPERS = ["phem_layout"]

// AssetMapper before its JavaScriptImportScanner finds an import with a regular expression: a
// space after `import`, no `$` in the names, and no `export … from`. It does not give the final
// URL to an import that it does not find, so the browser gets a 404.
const IMPORT = /import\s*(?:([\w*{][^"';]*?)\s*from\s*)?(["'][^"']+["']);/y
const LETTERS = "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ_"
const DIGITS = "0123456789"

const MINIFY = {
  ecma: 2022,
  compress: { passes: 2 },
  mangle: { nth_identifier: { get: identifier } },
}

// The n-th short name: a, b, … _, aa, ba, …
function identifier(n) {
  let name = LETTERS[n % LETTERS.length]
  n = Math.floor(n / LETTERS.length)

  while (n > 0) {
    n--
    const characters = LETTERS + DIGITS
    name += characters[n % characters.length]
    n = Math.floor(n / characters.length)
  }

  return name
}

// The modules that a module imports, and the modules that they import. Not the ones of `import()`.
function modulesOf(id, getModuleInfo, seen = new Set()) {
  if (!seen.has(id)) {
    seen.add(id)
    for (const imported of getModuleInfo(id).importedIds) {
      if (!getModuleInfo(imported).isExternal) modulesOf(imported, getModuleInfo, seen)
    }
  }

  return seen
}

// The file of each module that the `phem` controller needs: CORE, or SHARED when another entry needs
// the module too. And SHARED for the helpers.
function coreFiles(entries, getModuleInfo) {
  const modules = (name) => modulesOf(join(SRC, `${name}.js`), getModuleInfo)
  const others = new Set(entries.filter((name) => name !== CORE).flatMap((name) => [...modules(name)]))
  const files = new Map([...modules(CORE)].map((id) => [id, others.has(id) ? SHARED : CORE]))
  for (const name of HELPERS) files.set(join(SRC, `${name}.js`), SHARED)

  for (const [id, file] of files) {
    if (file === SHARED && getModuleInfo(id).importedIds.includes(TURBO)) {
      throw new Error(`${basename(id)}: an optional controller needs this module, so it cannot import Turbo.`)
    }
  }

  return files
}

// Writes the imports at the start of a minified file in the form that each AssetMapper finds.
function spaceImports(code, file) {
  let imports = ""
  let end = 0
  IMPORT.lastIndex = 0

  for (let match; (match = IMPORT.exec(code)); end = IMPORT.lastIndex) {
    const [, names, module] = match
    if (names?.includes("$")) throw new Error(`${file}: AssetMapper does not find an import with a "$" in its names: ${match[0]}`)

    imports += names ? `import ${names.replace(/^\*\s*as/, "* as")} from${module};` : `import ${module};`
  }

  const rest = code.slice(end)
  if (/\bexport\s*(?:\*|\{[^}]*\})\s*from\b/.test(rest) || /(?:^|[;}])import\s*[\w*{"']/.test(rest)) {
    throw new Error(`${file}: an import that is not at the start of the file, or an \`export … from\`.`)
  }

  return imports + rest
}

async function buildModules(entries) {
  const bundle = await rollup({
    input: Object.fromEntries(entries.map((name) => [name, join(SRC, `${name}.js`)])),
    external: (id) => !id.startsWith(".") && !id.startsWith("/"),
    // An entry can export more than its source: what the other files need from it.
    preserveEntrySignatures: "allow-extension",
    onwarn: (warning) => {
      throw new Error(warning.message)
    },
  })

  let files = null
  const { output } = await bundle.generate({
    format: "es",
    entryFileNames: "[name].js",
    chunkFileNames: "[name].js",
    // No import of the modules that another import brings: AssetMapper preloads them already.
    hoistTransitiveImports: false,
    minifyInternalExports: false,
    manualChunks: (id, { getModuleInfo }) => {
      files ??= coreFiles(entries, getModuleInfo)

      return files.get(id)
    },
  })
  await bundle.close()

  for (const { fileName, code } of output) {
    const minified = await minify(code, { ...MINIFY, module: true })
    await writeFile(join(DIST, fileName), `${spaceImports(minified.code, fileName)}\n`)
  }
}

// The service worker is a classic script: phem puts `const PHEM_PWA = {…}` before it.
async function buildServiceWorker(file) {
  const { code } = await minify(await readFile(join(SRC, file), "utf8"), MINIFY)
  await writeFile(join(DIST, file), `${code}\n`)
}

async function buildCss(file) {
  const { code } = transform({ filename: file, code: await readFile(join(SRC, file)), minify: true })
  await writeFile(join(DIST, file), `${code}\n`)
}

const { symfony } = JSON.parse(await readFile(join(import.meta.dirname, "package.json"), "utf8"))
const controllers = Object.values(symfony.controllers).map(({ main }) => basename(main, ".js"))

await rm(DIST, { recursive: true, force: true })
await mkdir(DIST)
await buildModules([...controllers, ...PUBLIC_MODULES])
await buildServiceWorker("phem_service_worker.js")
await buildCss("phem.css")
// Phem\Agent\PageTools reads it.
await copyFile(join(SRC, "phem_agent_tools.json"), join(DIST, "phem_agent_tools.json"))
