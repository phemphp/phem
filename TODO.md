# TODO

Work that we plan to do later. Analyze one item at a time: confirm the gap, write a plan, then
implement it with its tests, docs and changelog.

## Features from Inertia

Features of Inertia v3 (core v3.11, inertia-laravel v3.8) that Phem does not have yet, from the
comparison of 2026-12-04. Phem already covers most Inertia data features in its own way:
`<Suspense>` for deferred props, the changed-component render for partial reloads, `onVisible`
and `Phem\Feed` for infinite scroll, `onPoll` for polling, `#[Broadcast]` for live props, the
validation while the user types for Precognition, and `phem-optimistic` for optimistic forms, and `phem:prefetch` for the prefetch modes.
Do not take the core of Inertia: client rendering, JSON props, `only` / `except` and a Node SSR
server conflict with "the server owns the UI". The items are in the order of their value. The
syntax is a proposal, not an existing API.

### 1. Persistent layouts (Inertia persistent layouts)

- **Gap:** a Turbo visit renders the full document on the server and swaps the `<body>`. The
  layout renders again, and its client state (the scroll of a sidebar, an open menu, an audio
  player, the `#[State]` of the layout) is lost, except with `data-turbo-permanent`. In Inertia,
  the layout stays mounted between visits.
- **Example:** two pages that use the same `AppLayout`. A visit from one to the other renders
  only the page part, and the morph keeps the sidebar with its state.
- **To analyze:** a large change. The layout and the page share one signed state in the
  `<Root>`, so a visit that renders only the page must merge the state. Compare with a Turbo
  Frame that advances the URL. Write a design before the code.
