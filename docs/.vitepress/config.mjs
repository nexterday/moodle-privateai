// This file is part of Moodle - https://moodle.org/
//
// Website of the guides. The menu, the page titles and the start page come from the Markdown files, so a new page needs no
// change here. Links are written for GitHub, as relative paths, and turned into addresses of the site. A link to a file or
// a heading that does not exist stops the build.
//
// @copyright  2026 Nexterday {@link https://github.com/Nexterday}
// @author     Nexterday
// @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

import {existsSync, readdirSync, readFileSync} from 'node:fs';
import {dirname, join, posix, relative, resolve, sep} from 'node:path';
import {fileURLToPath} from 'node:url';
import {createRequire} from 'node:module';
import {defineConfig} from 'vitepress';

const require = createRequire(import.meta.url);
const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const repository = 'https://github.com/nexterday/moodle-privateai';
const base = '/moodle-privateai/';

// Files outside docs that are pages of the site too.
const extras = {
    'local/privateai/SDK.md': 'developers/sdk.md',
    'local/privateai/UPGRADING.md': 'developers/api-changes.md',
    'CONTRIBUTING.md': 'developers/contributing.md',
    'UPGRADING.md': 'reference/upgrading.md',
    'CHANGELOG.md': 'reference/changelog.md',
    'SUPPORT.md': 'reference/support.md',
    'SECURITY.md': 'reference/security.md',
};

const markdownFiles = (folder) => readdirSync(join(root, folder), {withFileTypes: true}).flatMap((entry) => {
    const path = posix.join(folder, entry.name);
    if (entry.isDirectory()) {
        return entry.name.startsWith('.') || ['node_modules', 'vendor', 'dist'].includes(entry.name) ? [] : markdownFiles(path);
    }
    return entry.name.endsWith('.md') ? [path] : [];
});

const all = markdownFiles('');
const pages = {...extras};
all.filter((file) => file.startsWith('docs/')).forEach((file) => {
    pages[file] = file.slice('docs/'.length).replace(/README\.md$/, 'index.md');
});

const read = (file) => readFileSync(join(root, file), 'utf8').replace(/<!--[\s\S]*?-->/g, '');
const address = (file) => '/' + pages[file].replace(/(^|\/)index\.md$/, '$1').replace(/\.md$/, '');
const heading = (file) => {
    const found = read(file).match(/^# (.+)$/m);
    if (!found) {
        throw new Error(`${file} has no heading of the first level.`);
    }
    return found[1].replace(/`/g, '');
};

// Pages a folder's README links to with a list, in that order, then the pages it forgot.
const listed = (index) => {
    const links = [...read(index).matchAll(/^- \[[^\]]+\]\(([^)#]+)\)(?:: (.*))?$/gm)]
        .map(([, target, text]) => ({file: posix.join(posix.dirname(index), target), text}));
    return links.filter(({file}) => file in pages);
};
const children = (index) => {
    const folder = posix.dirname(index);
    const own = Object.keys(pages).filter((file) => file !== index && (posix.dirname(file) === folder
        || (posix.basename(file) === 'README.md' && posix.dirname(posix.dirname(file)) === folder)));
    // Pages of another folder stay in the menu of that folder.
    const chosen = listed(index).map(({file}) => file).filter((file) => own.includes(file) || file in extras);
    return [...new Set([...chosen, ...own.sort()])];
};
const menu = (index, depth = 0) => children(index).map((file) => posix.basename(file) === 'README.md'
    ? {text: heading(file), link: address(file), collapsed: depth > 0, items: menu(file, depth + 1)}
    : {text: heading(file), link: address(file)});

const start = 'docs/README.md';
const sidebar = menu(start);

// The start page opens with the bold sentence of its file, the text behind it and the line in italics below.
const intro = read(start).match(/^\*\*(.+?)\*\* (.+)\n\n\*([^*\n]+)\*$/m);
if (!intro) {
    throw new Error(`${start} has no introduction.`);
}

// Turns the links of GitHub into links of the site.
const links = (md) => {
    const headings = {};
    const anchors = (file) => {
        headings[file] ??= new Set([...md.render(readFileSync(join(root, file), 'utf8'), {path: '', relativePath: '', checking: true})
            .matchAll(/<h[1-6][^>]* id="([^"]+)"/g)].map(([, id]) => id));
        return headings[file];
    };
    md.core.ruler.push('repository_links', (state) => {
        if (state.env.checking) {
            return;
        }
        const source = state.env.realPath ?? state.env.path;
        const from = relative(root, source).split(sep).join('/');
        const tokens = state.tokens.flatMap((token) => token.children ?? []).filter((token) => token.type === 'link_open');
        for (const token of tokens) {
            let href = token.attrGet('href');
            const prefix = `${repository}/blob/main/`;
            const own = href.startsWith(prefix);
            if (!own && /^[a-z]+:/i.test(href)) {
                continue;
            }
            const [path, hash] = decodeURI(own ? href.slice(prefix.length) : href).split('#');
            const file = path === '' ? from : posix.join(own ? '' : posix.dirname(from), path);
            if (file.startsWith('..') || !existsSync(join(root, file))) {
                throw new Error(`${from}: the link ${href} leads nowhere.`);
            }
            if (hash && file.endsWith('.md') && !anchors(file).has(hash)) {
                throw new Error(`${from}: ${file} has no heading for #${hash}.`);
            }
            token.attrSet('href', file in pages
                ? address(file) + (hash ? `#${hash}` : '')
                : `${prefix}${file}${hash ? `#${hash}` : ''}`);
        }
        // The start page shows cards made from this list instead of the list.
        if (from === start) {
            state.tokens = [];
        }
    });
};

export default defineConfig({
    title: 'Private AI for Moodle',
    description: 'Guides for course-grounded AI on your own hardware',
    lang: 'en',
    base,
    srcDir: '..',
    srcExclude: all.filter((file) => !(file in pages)),
    rewrites: pages,
    cleanUrls: true,
    markdown: {
        // Headings get the same anchors as on GitHub.
        anchor: {slugify: (text) => text.trim().toLowerCase().replace(/[^\p{L}\p{M}\p{N}\p{Pc}\- ]/gu, '').replace(/ /g, '-')},
        config: links,
    },
    vite: {
        // Pages outside docs do not find Vue in docs/node_modules by themselves.
        resolve: {alias: [
            {find: /^vue\/server-renderer$/, replacement: require.resolve('vue/server-renderer')},
            {find: /^vue$/, replacement: join(dirname(require.resolve('vue/package.json')), 'dist/vue.runtime.esm-bundler.js')},
        ]},
    },
    transformPageData(page) {
        if (page.relativePath !== 'index.md') {
            return;
        }
        page.frontmatter = {
            layout: 'home',
            hero: {
                name: 'Private AI',
                text: intro[1],
                tagline: `${intro[2]}<br><small>${intro[3]}</small>`,
                actions: [
                    {theme: 'brand', text: 'Install', link: address('docs/start/install.md')},
                    {theme: 'alt', text: 'Known limitations', link: address('docs/reference/limitations.md')},
                ],
            },
            features: listed(start).map(({file, text}) => ({
                title: heading(file),
                details: text.charAt(0).toUpperCase() + text.slice(1),
                link: address(file),
            })),
        };
    },
    themeConfig: {
        nav: sidebar.map(({text, link}) => ({text, link, activeMatch: `^${link}`})),
        sidebar,
        outline: [2, 3],
        search: {provider: 'local'},
        socialLinks: [{icon: 'github', link: repository}],
        footer: {message: 'GNU GPL v3 or later. Use at your own risk.'},
    },
});
