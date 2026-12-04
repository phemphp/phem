// The previews of the Base UI examples (components/UiExample.astro). Each iframe takes the height
// of its page, also when the page changes (an accordion opens). The preview page is on the same
// origin, so the script reads its size. The height of the <html> element is the height of its
// content: scrollHeight is never less than the iframe, so the iframe could only grow.
//
// An example that sends events runs with php-wasm (src/sandbox/host.ts) after a click on "Run the
// example": the sandbox example `ui` has the phemc output of all the previews, and the iframe
// opens the page /ui/<example> of the sandbox app.
export function setUpPreviews(): void {
    for (const frame of document.querySelectorAll<HTMLIFrameElement>('iframe[data-ui-preview]')) {
        frame.addEventListener('load', () => fit(frame));

        // A lazy iframe can load before this script runs.
        if ('complete' === frame.contentDocument?.readyState && 'about:blank' !== frame.contentWindow?.location.href) {
            fit(frame);
        }
    }

    for (const button of document.querySelectorAll<HTMLButtonElement>('button[data-ui-run]')) {
        button.addEventListener('click', () => run(button));
    }
}

async function run(button: HTMLButtonElement): Promise<void> {
    const panel = button.closest<HTMLElement>('.ui-demo__preview')!;
    const frame = panel.querySelector<HTMLIFrameElement>('iframe[data-ui-preview]')!;
    const status = panel.querySelector<HTMLElement>('.ui-demo__status')!;

    // A second click reloads the example: a reset of its state.
    if (undefined !== frame.dataset.running) {
        frame.contentWindow?.location.reload();

        return;
    }

    button.disabled = true;
    status.textContent = 'Starting PHP in your browser…';

    try {
        const { startHost } = await import('../sandbox/host');
        const host = await startHost();

        // The static page stays inert until the page of PHP replaces it.
        frame.dataset.running = '';
        frame.addEventListener('load', () => (frame.inert = false), { once: true });
        frame.src = `${host.url('ui')}ui/${button.dataset.uiRun}`;
        button.textContent = 'Reset';
        status.textContent = '';
    } catch (error) {
        console.error(error);
        status.textContent = 'The example cannot start in this browser.';
    } finally {
        button.disabled = false;
    }
}

function fit(frame: HTMLIFrameElement): void {
    const root = frame.contentDocument?.documentElement;

    if (!root) {
        return;
    }

    const resize = () => (frame.style.height = `${Math.ceil(root.getBoundingClientRect().height)}px`);
    new ResizeObserver(resize).observe(root);
    resize();
}
