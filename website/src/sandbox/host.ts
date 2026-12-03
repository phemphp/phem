// The page side of the sandbox: one PHP worker and one service worker for all the sandboxes of
// the page. The service worker sends each request of an iframe to this page, and this page gives
// it to the PHP worker.
import type { BootOptions, SandboxRequest, SandboxResponse } from './messages';

const base = import.meta.env.BASE_URL.replace(/\/?$/, '/');

export interface Host {
    // The URL of the app of an example: the iframe opens it.
    url(example: string): string;
}

let started: Promise<Host> | undefined;

export function startHost(): Promise<Host> {
    // A failed start can go again: the next click on "Run" tries again.
    started ??= start().catch((error: unknown) => {
        started = undefined;

        throw error;
    });

    return started;
}

async function start(): Promise<Host> {
    // The id of this page in the URLs of its iframes: the service worker sends their requests here.
    const id = crypto.randomUUID().slice(0, 8);
    const worker = new Worker(new URL('./php-worker.ts', import.meta.url), { type: 'module' });
    const call = rpc(worker);

    const answer = async (event: MessageEvent) => {
        if ('phem-sandbox:request' !== event.data?.type || id !== event.data.host) {
            return;
        }

        const [port] = event.ports;

        try {
            const response = (await call('request', event.data.request)) as SandboxResponse;
            port.postMessage(response, [response.body]);
        } catch (error) {
            port.postMessage({ error: String(error) });
        }
    };

    navigator.serviceWorker.addEventListener('message', answer);
    navigator.serviceWorker.startMessages();

    const options: BootOptions = { app: `${base}sandbox/build/app.tar.gz`, examples: `${base}sandbox/build/examples/` };

    // A failed start leaves no PHP runtime behind: the next try starts a new one.
    try {
        await Promise.all([serviceWorker(), call('boot', options)]);
    } catch (error) {
        worker.terminate();
        navigator.serviceWorker.removeEventListener('message', answer);

        throw error;
    }

    return { url: (example) => `${base}sandbox/run/${id}/${example}/` };
}

// The service worker controls only the iframes (sandbox/run/), not this page: wait for it to be
// active, not for navigator.serviceWorker.ready.
async function serviceWorker(): Promise<void> {
    const registration = await navigator.serviceWorker.register(`${base}sandbox/sw.js`, { scope: `${base}sandbox/run/` });

    // A changed sw.js installs after register() resolves: the iframe must not open with the old one.
    await registration.update().catch(() => undefined);
    const worker = registration.installing ?? registration.waiting ?? registration.active;

    if (!worker || 'activated' === worker.state) {
        return;
    }

    // A worker that fails to install becomes redundant: it never gets active.
    await new Promise<void>((resolve, reject) =>
        worker.addEventListener('statechange', () => {
            if ('activated' === worker.state) {
                resolve();
            } else if ('redundant' === worker.state) {
                reject(new Error('The service worker of the sandbox did not install.'));
            }
        }),
    );
}

function rpc(worker: Worker): (type: 'boot' | 'request', payload: BootOptions | SandboxRequest) => Promise<unknown> {
    let next = 0;
    const pending = new Map<number, { resolve: (value: unknown) => void; reject: (error: Error) => void }>();

    worker.onmessage = ({ data }) => {
        const job = pending.get(data.id)!;
        pending.delete(data.id);
        'error' in data ? job.reject(new Error(data.error)) : job.resolve(data.value);
    };

    return (type, payload) =>
        new Promise((resolve, reject) => {
            const id = ++next;
            pending.set(id, { resolve, reject });
            worker.postMessage({ id, type, payload }, 'body' in payload && payload.body ? [payload.body] : []);
        });
}
