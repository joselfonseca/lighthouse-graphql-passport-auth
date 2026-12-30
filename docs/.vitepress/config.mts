import { defineConfig } from 'vitepress'

const repository = 'https://github.com/joselfonseca/lighthouse-graphql-passport-auth'

export default defineConfig({
    title: 'Lighthouse GraphQL Passport Auth',
    description: 'GraphQL mutations for Laravel Passport using Lighthouse PHP',
    lang: 'en-US',

    // The deploy workflow sets this, because GitHub Pages serves the site from
    // a subdirectory until the custom domain is configured.
    base: (process.env.DOCS_BASE ?? '/') as `/${string}/` | '/',

    // Keeps the addresses of the previous site, with and without the final slash.
    rewrites: {
        'tutorial.md': 'tutorials/getting-started/index.md',
        ':page(getting-started|installation|default-schema|usage|customization|upgrade).md': 'docs/:page/index.md',
    },

    sitemap: { hostname: 'https://lighthouse-php-auth.com' },

    head: [
        ['link', { rel: 'icon', href: `${process.env.DOCS_BASE ?? '/'}favicon.ico` }],
        ['script', { src: 'https://cdn.usefathom.com/script.js', 'data-site': 'HHUVZOQQ', 'data-spa': 'auto', defer: '' }],
    ],

    themeConfig: {
        siteTitle: 'GraphQL Passport Auth',
        nav: [
            { text: 'Documentation', link: '/docs/getting-started/' },
            { text: 'Tutorial', link: '/tutorials/getting-started/' },
            { text: 'Releases', link: `${repository}/releases` },
        ],
        sidebar: [
            {
                text: 'Documentation',
                items: [
                    { text: 'Getting started', link: '/docs/getting-started/' },
                    { text: 'Installation', link: '/docs/installation/' },
                    { text: 'Default schema', link: '/docs/default-schema/' },
                    { text: 'Usage', link: '/docs/usage/' },
                    { text: 'Customization', link: '/docs/customization/' },
                    { text: 'Upgrade guide', link: '/docs/upgrade/' },
                ],
            },
            {
                text: 'Tutorials',
                items: [
                    { text: 'GraphQL authentication', link: '/tutorials/getting-started/' },
                ],
            },
        ],
        outline: [2, 3],
        search: { provider: 'local' },
        socialLinks: [{ icon: 'github', link: repository }],
        editLink: { pattern: `${repository}/edit/master/docs/:path` },
        footer: {
            message: 'Released under the MIT License. Icon by <a href="https://www.flaticon.com/authors/pixelmeetup">Pixelmeetup</a> from <a href="https://www.flaticon.com/">Flaticon</a>.',
            copyright: 'Copyright © <a href="https://joselfonseca.dev">Jose Fonseca</a>',
        },
    },
})
