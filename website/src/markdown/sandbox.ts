import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { basename, join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';
import type { Code } from 'mdast';
import { defineMdastPlugin } from 'satteri';

// The sandbox of the docs. The code blocks of one doc with the same `sandbox` name are an example:
// ```php title="src/Ui/Counter.phem" sandbox="counter". After the last block of an example, the
// plugin adds a sandbox block: the .phem files of the example in tabs, and its result
// (src/sandbox/sandbox.ts). The files of sandbox/app/src/ complete the example, and a block with
// the same path replaces the file. website/sandbox/build.php compiles the same files, and the
// plugin checks its output: a missing or old example stops the build (a warning in dev).
interface Example {
    last: Code;
    files: Map<string, string>;
}

const defaults = phemFiles(fileURLToPath(new URL('../../sandbox/app/src/', import.meta.url)));
const built = fileURLToPath(new URL('../../public/sandbox/build/examples/', import.meta.url));

export const sandbox = defineMdastPlugin({
    name: 'sandbox',
    before(_root, ctx) {
        ctx.data.sandboxExamples = new Map<string, Example>();
    },
    code(node, ctx) {
        const name = /\bsandbox="([a-z0-9-]+)"/.exec(node.meta ?? '')?.[1];
        const path = /\btitle="(src\/[^"]+\.phem)"/.exec(node.meta ?? '')?.[1];

        // The docs mark the .phem code as `php` (see phem-fences.ts).
        if (!name || !path || !['php', 'phem'].includes(node.lang ?? '')) {
            return;
        }

        const examples = ctx.data.sandboxExamples as Map<string, Example>;
        const example = examples.get(name) ?? { last: node, files: new Map() };
        example.last = node;
        example.files.set(path, node.value);
        examples.set(name, example);
    },
    after(_root, ctx) {
        const doc = basename(fileURLToPath(ctx.fileURL!), '.md');

        for (const [name, example] of ctx.data.sandboxExamples as Map<string, Example>) {
            const id = `${doc}-${name}`;
            const files = new Map([...example.files, ...[...defaults].filter(([path]) => !example.files.has(path))]);
            check(id, files);

            ctx.insertAfter(example.last, {
                type: 'blockquote',
                data: { hName: 'div', hProperties: { className: ['ph-sandbox'], dataExample: id } },
                children: [...files].map(([path, value]): Code => ({ type: 'code', lang: 'phem', meta: `title="${path}"`, value })),
            });
        }
    },
});

// The output of `make sandbox` for an example: it must exist and come from the same files.
function check(id: string, files: Map<string, string>): void {
    const file = `${built}${id}.json`;
    const sources = existsSync(file) ? ((JSON.parse(readFileSync(file, 'utf8')) as { sources?: Record<string, string> }).sources ?? {}) : null;
    const same = null !== sources && Object.keys(sources).length === files.size && [...files].every(([path, code]) => sources[path] === code.replace(/\n+$/, ''));

    if (same) {
        return;
    }

    const message = `The sandbox example "${id}" is ${null === sources ? 'not built' : 'out of date'}. Run \`make sandbox\`.`;

    if ('production' === process.env.NODE_ENV) {
        throw new Error(message);
    }

    console.warn(`[sandbox] ${message}`);
}

// The .phem files of a directory, by their path from the project dir (src/...).
function phemFiles(dir: string): Map<string, string> {
    const files = new Map<string, string>();
    for (const entry of readdirSync(dir, { recursive: true, withFileTypes: true })) {
        if (entry.isFile() && entry.name.endsWith('.phem')) {
            const file = join(entry.parentPath, entry.name);
            files.set(`src/${relative(dir, file)}`, readFileSync(file, 'utf8').replace(/\n$/, ''));
        }
    }

    return files;
}
