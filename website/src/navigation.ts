// The order of the docs. The sidebar, the drawer, the breadcrumbs, the pager and the search read
// it. Each file of docs/ and CHANGELOG.md must be in it or in `others` once (the build fails on a
// missing or an unknown file).
export interface NavPage {
    slug: string;
    label: string;
}

export interface NavGroup {
    title: string;
    pages: NavPage[];
}

export const navigation: NavGroup[] = [
    {
        title: 'Overview',
        pages: [
            { slug: 'introduction', label: 'Introduction' },
            { slug: 'quickstart', label: 'Quickstart' },
            { slug: 'installation', label: 'Installation' },
            { slug: 'tutorial', label: 'Tutorial' },
            { slug: 'principles', label: 'Principles' },
            { slug: 'architecture', label: 'Architecture' },
        ],
    },
    {
        title: 'Handbook',
        pages: [
            { slug: 'structure', label: 'Structure' },
            { slug: 'components', label: 'Components' },
            { slug: 'pages', label: 'Pages' },
            { slug: 'events', label: 'Events' },
            { slug: 'forms', label: 'Forms' },
            { slug: 'feeds', label: 'Feeds' },
            { slug: 'styling', label: 'Styling' },
            { slug: 'images', label: 'Images' },
            { slug: 'client-side', label: 'Client-Side' },
            { slug: 'controllers', label: 'Controllers' },
            { slug: 'real-time', label: 'Real-Time' },
            { slug: 'caching', label: 'Caching' },
            { slug: 'resilience', label: 'Resilience' },
            { slug: 'pwa', label: 'PWA' },
            { slug: 'security', label: 'Security' },
            { slug: 'error-pages', label: 'Error Pages' },
            { slug: 'testing', label: 'Testing' },
            { slug: 'packages', label: 'Packages' },
            { slug: 'package-authoring', label: 'Package Authoring' },
            { slug: 'hot-reload', label: 'Hot Reload' },
            { slug: 'editors', label: 'Editors' },
            { slug: 'ai-agents', label: 'Coding Agents' },
            { slug: 'agents-in-the-page', label: 'Agents in the Page' },
            { slug: 'mcp-server', label: 'MCP Server' },
            { slug: 'deployment', label: 'Deployment' },
        ],
    },
    {
        title: 'Reference',
        pages: [
            { slug: 'syntax', label: 'Syntax' },
            { slug: 'cheatsheet', label: 'Cheatsheet' },
            { slug: 'compiler', label: 'Compiler' },
            { slug: 'configuration', label: 'Configuration' },
        ],
    },
    {
        title: 'Troubleshooting',
        pages: [
            { slug: 'failed-events', label: 'Failed Events' },
            { slug: 'debugging', label: 'Debugging' },
        ],
    },
    {
        title: 'Project',
        pages: [
            { slug: 'changelog', label: 'Changelog' },
        ],
    },
];

// The docs that are not in the navigation of the docs. The guide of the Base UI components
// (docs/ui.md) is the overview of the Components pages, so it is in their navigation (src/ui.ts).
// The search and the files for LLMs have these docs after the others.
export const others: NavGroup = {
    title: 'Base UI',
    pages: [
        { slug: 'ui', label: 'Base UI Components' },
    ],
};

// The pages of the navigation of the docs: the sidebar and the pager.
export const pages: NavPage[] = navigation.flatMap((group) => group.pages);

// All the docs.
export const allPages: NavPage[] = [...pages, ...others.pages];

export function groupOf(slug: string): NavGroup | undefined {
    return navigation.find((group) => group.pages.some((page) => page.slug === slug));
}
