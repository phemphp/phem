import { existsSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import type { MarkdownHeading } from 'astro';
import type { NavGroup } from './navigation';

// The Base UI components of phem/phem, for the Components pages (pages/ui/[slug].astro).
// website/sandbox/build.php writes them to public/sandbox/build/ui.json with phemc, and renders a
// static preview of each example to public/sandbox/build/ui/<example>.html.
export interface Prop {
    name: string;
    type: string;
    default: string | null;
    required: boolean;
    values?: string[];
    rest?: boolean;
    // The first sentence of the docblock of the property, when it has one.
    doc?: string;
}

export interface Part {
    name: string;
    doc: string[];
    props: Prop[];
}

export interface Example {
    name: string;
    slug: string;
    hero: boolean;
    title: string;
    doc: string[];
    code: string;
    // The example sends events: php-wasm runs it (the sandbox example `ui`).
    events: boolean;
}

export interface Family {
    slug: string;
    name: string;
    description: string;
    import: string;
    doc: string[];
    // A recipe (Date Picker) has no parts: it combines the components of other families.
    parts: Part[];
    uses: { name: string; slug: string }[];
    examples: Example[];
}

// From the directory of the website, as docs.ts: the pages run from a bundled chunk in dist/.
const file = resolve('public/sandbox/build/ui.json');

let loaded: Family[] | undefined;

export function families(): Family[] {
    if (!existsSync(file)) {
        throw new Error('public/sandbox/build/ui.json is missing: run `make sandbox` first.');
    }

    loaded ??= (JSON.parse(readFileSync(file, 'utf8')) as { families: Family[] }).families;

    return loaded;
}

// The navigation of the Components pages: the guide (docs/ui.md), then each family.
export function navigation(): NavGroup[] {
    return [
        { title: 'Base UI', pages: [{ slug: 'ui', label: 'Overview' }] },
        { title: 'Components', pages: families().map((family) => ({ slug: `ui/${family.slug}`, label: family.name })) },
    ];
}

// The URL of the static preview of an example.
export function preview(example: Example): string {
    return `/sandbox/build/ui/${example.slug}.html`;
}

// The id of a heading: `Open from a menu` gives `open-from-a-menu`.
export function anchor(text: string): string {
    return text
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-|-$/g, '');
}

// The headings of a page, for "On this page". Two headings with the same id stop the build: a link
// of "On this page" would go to the first one.
export function headings(family: Family): MarkdownHeading[] {
    const examples = family.examples.filter((example) => !example.hero);
    const list = [
        ...(examples.length ? [{ depth: 2, slug: 'examples', text: 'Examples' }] : []),
        ...examples.map((example) => ({ depth: 3, slug: anchor(example.title), text: example.title })),
        { depth: 2, slug: 'api-reference', text: 'API reference' },
        ...family.parts.map((part) => ({ depth: 3, slug: anchor(part.name), text: part.name })),
    ];
    const duplicates = list.filter((heading, index) => list.findIndex((other) => other.slug === heading.slug) !== index);

    if (duplicates.length) {
        throw new Error(`The page of ${family.name} has two headings with the id "${duplicates[0].slug}": give the example another title.`);
    }

    return list;
}

// The `use` statements of a family, one on each line. A group that is longer than the code block
// gets its names on lines of their own, so the reader sees all of them with no scroll.
export function imports(code: string, width = 56): string {
    return code
        .split('; ')
        .map((statement, index, all) => (index < all.length - 1 ? `${statement};` : statement))
        .map((statement) => {
            const group = /^(.+\{)(.+)\};$/.exec(statement);

            if (statement.length <= width || null === group) {
                return statement;
            }

            const lines: string[] = [];

            for (const name of group[2].split(', ')) {
                const last = lines.length - 1;

                if (last >= 0 && `${lines[last]} ${name},`.length <= width) {
                    lines[last] += ` ${name},`;
                } else {
                    lines.push(`    ${name},`);
                }
            }

            return [group[1], ...lines, '};'].join('\n');
        })
        .join('\n');
}

// A paragraph of a docblock as HTML: the text is escaped, and `code` becomes <code>.
export function inline(text: string): string {
    return text
        .split(/(`[^`]+`)/)
        .map((part) => (part.startsWith('`') && part.endsWith('`') && part.length > 1 ? `<code>${escape(part.slice(1, -1))}</code>` : escape(part)))
        .join('');
}

function escape(text: string): string {
    return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}
