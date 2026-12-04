import { createHighlighter, type Highlighter } from 'shiki';
import { codeBlock } from './code-block';
import { phem } from './phem';
import { phemCode } from './phem-code';

// The .phem code of the pages that are not Markdown (the Components pages), with the same theme,
// languages and code window as the code blocks of the docs (astro.config.ts).
let highlighter: Promise<Highlighter> | undefined;

export async function highlight(code: string): Promise<string> {
    highlighter ??= createHighlighter({ themes: [phemCode], langs: ['php', 'css', 'javascript', phem] });

    return (await highlighter).codeToHtml(code, { lang: 'phem', theme: phemCode, transformers: [codeBlock] });
}
