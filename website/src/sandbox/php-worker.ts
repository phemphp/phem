// The PHP of the sandbox: php-wasm in a web worker. It runs the sandbox app (website/sandbox/app)
// with the phemc output of one example at a time, and answers the requests of the iframe.
import { loadPHPRuntime, PHP, PHPResponse, type PHPRunOptions } from '@php-wasm/universal';
import { getPHPLoaderModule, jspi } from '@php-wasm/web-8-5';
import type { BootOptions, SandboxRequest, SandboxResponse } from './messages';
import { untar } from './tar';

const APP = '/app';

let php: PHP;
let examples: string;
let current: string | undefined;
const cookies = new Map<string, string>();

// One job at a time: a request must not run while the files of another example are written.
let queue: Promise<unknown> = Promise.resolve();

async function boot(options: BootOptions): Promise<void> {
    examples = options.examples;

    // php-wasm calls setImmediate, which the browsers do not have.
    const scope = globalThis as unknown as { setImmediate?: (callback: () => void) => unknown };
    scope.setImmediate ??= (callback) => setTimeout(callback, 0);

    const [runtime, archive] = await Promise.all([
        loadPHPRuntime(await getPHPLoaderModule(), { phpWasmAsyncMode: (await jspi()) ? 'jspi' : 'asyncify' }),
        download(options.app),
    ]);
    php = new PHP(runtime);

    for (const file of untar(archive)) {
        write(`${APP}/${file.path}`, file.data);
    }
}

// Writes the phemc output of an example into var/phem/. The cache of the old example goes: the
// container registers the components of the manifest.
async function load(example: string): Promise<void> {
    if (example === current) {
        return;
    }

    const response = await fetch(`${examples}${example}.json`);

    if (!response.ok) {
        throw new Error(`The example "${example}" does not exist.`);
    }

    const { files } = (await response.json()) as { files: Record<string, string> };

    for (const dir of [`${APP}/var/phem`, `${APP}/var/cache`]) {
        if (php.fileExists(dir)) {
            php.rmdir(dir, { recursive: true });
        }
    }

    for (const [path, content] of Object.entries(files)) {
        write(`${APP}/var/phem/${path}`, content);
    }

    // The compiled classes of two examples can have the same file name.
    await run({ code: '<?php if (function_exists("opcache_reset")) { opcache_reset(); }' });
    cookies.clear();
    current = example;
}

async function request(input: SandboxRequest): Promise<SandboxResponse> {
    await load(input.example);

    const url = new URL(input.url);
    const base = new URL(input.base).pathname;
    const headers = { ...input.headers };
    delete headers.cookie;

    if (cookies.size) {
        headers.cookie = [...cookies].map(([name, value]) => `${name}=${value}`).join('; ');
    }

    // The app is at the URL of the example: Symfony takes the base path from SCRIPT_NAME.
    const response = await run({
        scriptPath: `${APP}/index.php`,
        relativeUri: url.pathname + url.search,
        method: input.method as 'GET',
        headers,
        body: input.body ? new Uint8Array(input.body) : undefined,
        $_SERVER: {
            SCRIPT_NAME: `${base}index.php`,
            SCRIPT_FILENAME: `${APP}/index.php`,
            PHP_SELF: `${base}index.php`,
            REQUEST_URI: url.pathname + url.search,
            QUERY_STRING: url.search.slice(1),
            HTTP_HOST: url.host,
            SERVER_NAME: url.hostname,
            SERVER_PORT: url.port || ('https:' === url.protocol ? '443' : '80'),
            HTTPS: 'https:' === url.protocol ? 'on' : '',
            APP_ENV: 'prod',
            APP_DEBUG: '0',
        },
    });

    const out: Record<string, string> = {};
    for (const [name, values] of Object.entries(response.headers)) {
        if ('set-cookie' === name) {
            values.forEach(remember);
        } else {
            out[name] = values.join(', ');
        }
    }

    return { status: response.httpStatusCode, headers: out, body: response.bytes.slice().buffer };
}

// The browser drops the cookies of a response that a service worker makes: the worker keeps them.
function remember(header: string): void {
    const [pair, ...attributes] = header.split(';');
    const index = pair.indexOf('=');
    const name = pair.slice(0, index).trim();
    const value = pair.slice(index + 1).trim();
    const expired = attributes.some((attribute) => /^\s*max-age\s*=\s*(0|-)/i.test(attribute) || (/^\s*expires\s*=/i.test(attribute) && Date.parse(attribute.split('=')[1]) < Date.now()));

    if (expired || '' === value) {
        cookies.delete(name);
    } else {
        cookies.set(name, value);
    }
}

async function download(url: string): Promise<Uint8Array> {
    const response = await fetch(url);

    if (!response.ok) {
        throw new Error(`Cannot download ${url} (${response.status}).`);
    }

    const bytes = new Uint8Array(await response.arrayBuffer());

    // A server that sends the file with "Content-Encoding: gzip" gives it already decompressed.
    if (0x1f !== bytes[0] || 0x8b !== bytes[1]) {
        return bytes;
    }

    return new Uint8Array(await new Response(new Blob([bytes]).stream().pipeThrough(new DecompressionStream('gzip'))).arrayBuffer());
}

async function run(options: PHPRunOptions): Promise<PHPResponse> {
    return PHPResponse.fromStreamedResponse(await php.runStream(options));
}

function write(path: string, data: Uint8Array | string): void {
    php.mkdir(path.slice(0, path.lastIndexOf('/')));
    php.writeFile(path, data);
}

// A dedicated worker: the DOM types of the website have no DedicatedWorkerGlobalScope.
const worker = self as unknown as { postMessage(message: unknown, transfer: Transferable[]): void };

self.onmessage = ({ data }: MessageEvent<{ id: number; type: 'boot' | 'request'; payload: unknown }>) => {
    const job: () => Promise<SandboxResponse | void> = 'boot' === data.type ? () => boot(data.payload as BootOptions) : () => request(data.payload as SandboxRequest);
    const result = queue.then(job);
    queue = result.catch(() => undefined);

    result.then(
        (value) => worker.postMessage({ id: data.id, value }, value ? [value.body] : []),
        (error: unknown) => worker.postMessage({ id: data.id, error: String(error instanceof Error ? (error.stack ?? error.message) : error) }, []),
    );
};
