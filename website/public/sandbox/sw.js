// The service worker of the sandbox of the docs (src/sandbox/). It controls the iframes of the
// examples: <scope><page>/<example>/<path>. The compiled assets come from sandbox/build/assets/,
// and the page that owns the iframe answers the other requests with php-wasm.
const scope = new URL(self.registration.scope);
const assets = new URL('../build/assets/', scope);

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);

    if (url.origin !== scope.origin || !url.pathname.startsWith(scope.pathname)) {
        return;
    }

    const [host, example, ...path] = url.pathname.slice(scope.pathname.length).split('/');

    if (!host || !example) {
        return;
    }

    event.respondWith('assets' === path[0] ? asset(path.slice(1).join('/')) : forward(event.request, host, example));
});

// A new response: it keeps the URL of the request. A module resolves its relative imports from
// the URL of its response, and the importmap of the app uses the URLs of the iframe.
async function asset(path) {
    const response = await fetch(new URL(path, assets));

    return new Response(response.body, { status: response.status, headers: response.headers });
}

async function forward(request, host, example) {
    const body = ['GET', 'HEAD'].includes(request.method) ? null : await request.arrayBuffer();
    const pages = (await self.clients.matchAll({ type: 'window', includeUncontrolled: true })).filter((client) => !new URL(client.url).pathname.startsWith(scope.pathname));
    const message = {
        type: 'phem-sandbox:request',
        host,
        request: {
            example,
            base: new URL(`${host}/${example}/`, scope).href,
            method: request.method,
            url: request.url,
            headers: Object.fromEntries(request.headers),
            body,
        },
    };

    // Each page gets its own reply port and checks the host id: only the page that owns the
    // iframe answers, and the first answer wins.
    const reply = new Promise((resolve) => {
        for (const page of pages) {
            const channel = new MessageChannel();
            channel.port1.onmessage = (event) => resolve(event.data);
            page.postMessage(message, [channel.port2]);
        }

        setTimeout(() => resolve({ error: 'The page of this example is closed. Open the example again from the docs.' }), 60000);
    });

    const response = await reply;

    if (response.error) {
        return new Response(response.error, { status: 502, headers: { 'content-type': 'text/plain; charset=utf-8' } });
    }

    return new Response([101, 204, 205, 304].includes(response.status) ? null : response.body, { status: response.status, headers: response.headers });
}
