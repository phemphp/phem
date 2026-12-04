import type { APIRoute } from 'astro';
import { docs } from '../docs';
import { allPages } from '../navigation';
import { families, headings } from '../ui';

// The items of the search dialog: the pages, and their h2 and h3 headings. The Components pages
// (src/ui.ts) come after the docs.
export const GET: APIRoute = async () => {
    const all = await docs();
    const label = (slug: string) => allPages.find((page) => page.slug === slug)!.label;

    return Response.json({
        pages: [
            ...all.map((doc) => ({ title: label(doc.slug), path: doc.title, href: `/${doc.slug}/` })),
            ...families().map((family) => ({ title: family.name, path: `Components › ${family.name}`, href: `/ui/${family.slug}/` })),
        ],
        sections: [
            ...all.flatMap((doc) =>
                doc.headings.map((heading) => ({
                    title: heading.text,
                    path: `${label(doc.slug)} › ${heading.text}`,
                    href: `/${doc.slug}/#${heading.slug}`,
                })),
            ),
            ...families().flatMap((family) =>
                headings(family).map((heading) => ({
                    title: heading.text,
                    path: `${family.name} › ${heading.text}`,
                    href: `/ui/${family.slug}/#${heading.slug}`,
                })),
            ),
        ],
    });
};
