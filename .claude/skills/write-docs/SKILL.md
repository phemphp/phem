---
name: write-docs
description: Write, rewrite, and review developer documentation using a concise, conversational, behavior-first, example-driven approach. Use for getting-started guides, tutorials, concepts, component documentation, API references, and migration guides.
---

# Write Documentation

Write for a capable developer who is unfamiliar with this particular API. Help them understand what it does, how to use it, and what happens when they do.

## Editorial Principles

- Start with the reader's goal, not the product's architecture or marketing claims.
- Teach through concrete behavior and small working examples.
- Introduce concepts only when they become necessary.
- Prefer progressive disclosure: basic usage first, variations and edge cases later.
- Explain what the API handles for the developer and what remains their responsibility.
- Make every paragraph earn its place. Be concise without omitting information needed to use the API correctly.

## Before Writing

1. Read the relevant source code, public types, tests, and existing documentation.
2. Identify the reader's task, assumed knowledge, and prerequisites.
3. Read neighboring pages to understand what has already been taught and where this page fits.
4. Identify the smallest useful example and the behavior it demonstrates.
5. Choose the page structure that fits the task. Do not apply a universal template.

Treat the implementation and tests as evidence of behavior. Resolve contradictions before documenting them. Do not invent APIs, defaults, guarantees, compatibility, or examples. Clearly distinguish shipped behavior from proposed behavior.

## Voice and Tone

Write in plain, natural English, as one developer explaining something to another.

- Use active voice, familiar words, concrete verbs, and short paragraphs.
- Address the reader directly: “Use”, “Pass”, “Add”, “Call”, “Open”.
- Use contractions naturally. Use “we” or “let's” primarily in hands-on walkthroughs.
- Prefer precise technical terminology to vague simplifications. Introduce unfamiliar terms through their purpose and behavior.
- Avoid marketing adjectives, rhetorical questions, exaggerated claims, filler transitions, and generic introductions or conclusions.
- Avoid habitual em dashes, excessive bold text, and unnecessary callouts.
- Use lists for genuinely parallel items, tables for comparisons or reference data, and prose for explanations.

### Example of the Desired Voice

Avoid:

> The framework provides a powerful and seamless mechanism for managing interactive component state.

Prefer:

> A component keeps its state between interactions. When an action changes that state, the component renders again.

The second version explains observable behavior. Verify that such a claim is true of the actual framework before using it.

## Titles and Introductions

Use short, specific headings in Title Case. Prefer task-oriented headings for guides and precise API names for reference pages.

When the documentation system supports frontmatter, use a short title and a one-sentence description:

```yaml
---
title: Component State
description: Keep values between interactions and update them from actions.
---
```

Begin the description with an action verb when natural. The opening paragraph should add context, not repeat the description. Get to useful information or the first example quickly. Do not duplicate the H1 if the site generates it from frontmatter.

## Explain Through Examples

Use this rhythm throughout a page:

1. Introduce the action or problem in one or two sentences.
2. Show the smallest code example that demonstrates it.
3. Explain the result and any important behavior that is not obvious from the code.
4. Extend the example only when teaching something new.

Do not narrate every line of code. Explain why a choice matters, what the runtime does, and what the reader will observe.

Keep examples realistic and focused. Use recognizable names such as `BookmarkButton`, `SearchInput`, or `ProductList`, rather than arbitrary placeholders when a concrete name helps.

- Include required imports and setup in standalone examples.
- Label filenames when the example spans files.
- Make partial snippets explicit about their surrounding context.
- Use language-tagged code fences and the project's formatting conventions.
- Explain ordinary code in prose instead of filling examples with comments.
- Keep unrelated infrastructure, styling, and error handling out of the example unless necessary for correctness or safety.
- Carry the same example through a tutorial rather than resetting it at each step.
- Use live examples when supported and useful. Ensure the source remains understandable without the live preview.
- Test examples against the actual API whenever possible.

## Document Behavior, Not Just Syntax

After showing how to use a feature, explain the relevant observable consequences. Consider defaults, state transitions, lifecycle, return values, events, errors, timing, persistence, cleanup, accessibility, and server/client boundaries when they affect usage.

For UI APIs, describe the person's interaction before the implementation detail: clicking, typing, pressing Escape, moving focus, selecting an item, or submitting a form. For backend APIs, describe inputs, effects, outputs, and failure conditions.

Do not mechanically enumerate every concern on every page. Include only those relevant to the task. Explain surprising behavior near the example where it matters.

## Choose the Right Page Shape

These outlines are starting points, not required headings. Omit irrelevant sections and add meaningful ones when needed.

### Getting Started

- State what the reader can build or use.
- Specify essential prerequisites and supported versions.
- Show installation and minimal setup.
- Build the smallest working example or link to the next walkthrough.
- Explain how to verify it works.

### Tutorial or Walkthrough

- State the outcome and starting point.
- Build one realistic example incrementally.
- Give each step a heading that names the action.
- Introduce new concepts where the example needs them.
- Explain the observable result after each meaningful step.
- End with a relevant next task or continuation.

### Concept or Behavior Guide

- Start with the problem the concept solves.
- Show a concrete use case early.
- Explain the mental model through the example.
- Introduce relevant rules, boundaries, and alternatives.
- Link to deeper concepts or reference material instead of duplicating them.

### Component Documentation

A typical sequence is:

1. Purpose and common use case.
2. Minimal usage or live example.
3. Installation, if component-specific.
4. Composition, if the component has multiple parts.
5. Behavior-specific examples, from simple to advanced.
6. State, events, styling, or custom rendering, where relevant.
7. API reference and accessibility details.

Use a plain-text tree for composition when it makes nesting easier to understand. Keep it free of unrelated props or explanations. Give each meaningful behavior its own heading rather than grouping everything under a generic Examples section.

### Helper or API Reference

- Describe the operation and when it is useful.
- Show a minimal invocation.
- Explain inputs, outputs, defaults, and side effects.
- Cover important variations, errors, and limitations.
- Include signatures or structured reference tables where useful.

Keep authored prose focused on usage. Prefer generated reference data derived from source when available. Do not duplicate exhaustive API tables in prose.

### Migration Guide

- Identify the versions and affected behavior.
- Show what changes and why it matters.
- Use before/after examples for each actionable change.
- Explain compatibility constraints and how to verify the migration.

### Agent-Facing Guide

- State the concrete outcome.
- Provide the exact context, files, or documentation the agent needs.
- Describe expected behavior and constraints.
- Start with the smallest implementation.
- Provide actionable verification steps.

## Navigation and Consistency

Treat documentation as a connected learning path.

- Do not reteach concepts already covered on prerequisite pages.
- Place contextual links where the reader needs them, using descriptive link text.
- Give each concept one primary home; link to it from other pages.
- Preserve meaningful navigation order and existing heading anchors where possible.
- Keep terminology, example names, file paths, and API identifiers consistent.
- When documenting several frameworks, preserve equivalent behavior while making each example idiomatic to its framework.
- Follow existing Markdown or MDX conventions. Use custom documentation components only where they improve comprehension.
- Ensure exported plain Markdown remains useful to readers and agents without the rendered site's visual elements.

## Review and Verification

Before finishing, read the page from the perspective of a first-time user.

Check that:

- The purpose is clear before architectural details appear.
- The first useful example is easy to find.
- Each heading names a distinct task or concept.
- Every example teaches something meaningful and uses real APIs.
- Prose explains observable behavior rather than repeating syntax.
- Required setup, defaults, limitations, and error conditions are accurate.
- Links, imports, identifiers, filenames, and version requirements are correct.
- No section exists merely to satisfy a template.
- No paragraph repeats another page without a good reason.
- Both the rendered documentation and its source are understandable.

Run the project's applicable documentation build, link checks, formatting checks, example tests, and generated-reference checks. Match verification effort to the scope of the change. Never claim to have run a check that was not run.

When reviewing rather than writing, prioritize incorrect behavior, broken examples, and missing prerequisites before editorial improvements. When delivering changes, summarize what changed, what was verified, and any remaining uncertainty outside the documentation itself.

## Style References

This standalone skill is inspired by the editorial approach documented in:

- https://ui-sdk.dev/docs
- https://github.com/vercel-labs/ui/blob/main/contributing/docs-writing.md
- https://github.com/vercel-labs/ui/blob/main/.agents/skills/ui-sdk-write-docs/SKILL.md

Use these as style references, not as sources of API facts for unrelated projects. Follow the target project's actual implementation and documentation conventions.

## Phem Conventions

These rules apply to the docs in `docs/` of this repository. They win over the general rules above.

- Docs prose doesn't follow ASD-STE100. Write natural English: contractions, "you", possessives ("the user's text", not "the text of the user"), and sentences of any length that read well.
- The docs are plain Markdown. GitHub, the website and LLMs read the same files. Don't add frontmatter or MDX. The H1 is the page title, and the first paragraph is the lead.
- Headings use Title Case. Keep the slug of an existing heading when you can, so links and anchors keep working. Search `docs/` and `website/` for `#old-slug` when a slug changes.
- Keep a rule in a guide only if a reader needs it to use the API correctly. Browser quirks, internal steps and rare edge cases belong to the tests, not to the guide.
- Put full property, method and option tables at the end of a page, in a section named "... Reference". Show the one or two values the example needs in the prose.
- Use the same example names across pages (`Counter`, `TodoList`, `LikeButton`).
- Mark `.phem` code as `php`. The website colors it with the phem grammar.

The website gives you these tools:

| Tool | Markdown | Use it for |
|---|---|---|
| Lead paragraph | the first paragraph after the H1 | one or two sentences of context |
| Callouts | `> [!NOTE]`, `> [!TIP]`, `> [!WARNING]` | a real trap, not general information |
| Live sandbox | ```` ```php title="src/Ui/X.phem" sandbox="name" ```` | an example the reader can run (see `docs/contributing.md`) |
| File titles | ```` ```php title="src/Ui/X.phem" ```` | an example that spans files |
| Tables | GitHub tables | reference data and comparisons |

Run `make docs-build` after a change, and `make docs-test` after a change of a sandbox example.
