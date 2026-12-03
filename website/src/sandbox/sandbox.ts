// The sandbox blocks of the docs (src/markdown/sandbox.ts): the .phem files of an example in tabs,
// and the result in an iframe. The PHP runtime loads only when the reader clicks "Run".
export function setUpSandboxes(): void {
    document.querySelectorAll<HTMLElement>('.ph-sandbox[data-example]').forEach(setUp);
}

function setUp(sandbox: HTMLElement): void {
    const example = sandbox.dataset.example!;
    const files = [...sandbox.querySelectorAll<HTMLElement>(':scope > figure.ph-code')];

    // The files: one tab for each code block.
    const code = element('div', 'ph-sandbox__code');
    const tabs = element('div', 'ph-tabs__list ph-sandbox__tabs');
    tabs.setAttribute('role', 'tablist');
    tabs.setAttribute('aria-label', 'Files of the example');
    code.append(tabs);

    files.forEach((file, index) => {
        const path = file.querySelector('.ph-code__bar > span')?.textContent ?? `File ${index + 1}`;
        const tab = element('button', 'ph-tabs__tab');
        tab.type = 'button';
        tab.id = `${example}-tab-${index}`;
        tab.title = path;
        tab.textContent = path.split('/').pop()!;
        tab.setAttribute('role', 'tab');
        tab.setAttribute('aria-controls', `${example}-file-${index}`);
        tab.addEventListener('click', () => select(index));
        tabs.append(tab);

        file.id = `${example}-file-${index}`;
        file.setAttribute('role', 'tabpanel');
        file.setAttribute('aria-labelledby', tab.id);
        code.append(file);
    });

    tabs.addEventListener('keydown', (event) => {
        const current = files.findIndex((file) => !file.hidden);
        const next = { ArrowRight: current + 1, ArrowLeft: current - 1, Home: 0, End: files.length - 1 }[event.key];

        if (undefined !== next) {
            event.preventDefault();
            select((next + files.length) % files.length);
            (tabs.children[(next + files.length) % files.length] as HTMLElement).focus();
        }
    });

    function select(index: number): void {
        files.forEach((file, i) => {
            file.hidden = i !== index;
            tabs.children[i].setAttribute('aria-selected', String(i === index));
            (tabs.children[i] as HTMLElement).tabIndex = i === index ? 0 : -1;
        });
    }

    select(0);

    // The result: a "Run" button, then the app in an iframe.
    const result = element('div', 'ph-sandbox__result');
    const bar = element('div', 'ph-sandbox__bar');
    const label = element('span', 'ph-sandbox__label');
    label.textContent = 'Result';
    const reload = element('button', 'ph-btn ph-btn--ghost ph-sandbox__reload');
    reload.type = 'button';
    reload.textContent = 'Reset';
    reload.hidden = true;
    bar.append(label, reload);

    const stage = element('div', 'ph-sandbox__stage');
    const run = element('button', 'ph-btn ph-btn--primary');
    run.type = 'button';
    run.textContent = 'Run the example';
    const status = element('p', 'ph-sandbox__status');
    status.setAttribute('role', 'status');
    stage.append(run, status);
    result.append(bar, stage);
    sandbox.append(code, result);

    run.addEventListener('click', async () => {
        run.hidden = true;
        status.textContent = 'Starting PHP in your browser…';

        try {
            const { startHost } = await import('./host');
            const host = await startHost();
            const frame = element('iframe', 'ph-sandbox__frame');
            frame.title = 'Result of the example';
            frame.addEventListener('load', () => fit(frame));
            frame.src = host.url(example);
            stage.replaceChildren(frame);
            reload.hidden = false;
            reload.addEventListener('click', () => (frame.src = host.url(example)));
        } catch (error) {
            console.error(error);
            run.hidden = false;
            status.textContent = 'The example cannot start in this browser.';
        }
    });
}

// The iframe takes the height of its page, also when the page changes. The height of the <html>
// element is the height of its content: scrollHeight is never less than the iframe, so the iframe
// could only grow.
function fit(frame: HTMLIFrameElement): void {
    const root = frame.contentDocument?.documentElement;

    if (!root) {
        return;
    }

    const resize = () => (frame.style.height = `${Math.max(160, Math.ceil(root.getBoundingClientRect().height))}px`);
    new ResizeObserver(resize).observe(root);
    resize();
}

function element<K extends keyof HTMLElementTagNameMap>(tag: K, className: string): HTMLElementTagNameMap[K] {
    const node = document.createElement(tag);
    node.className = className;

    return node;
}
