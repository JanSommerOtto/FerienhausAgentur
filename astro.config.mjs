import { defineConfig } from 'astro/config';
import sitemap from '@astrojs/sitemap';

export default defineConfig({
  site: 'https://www.schleiagentur.de',
  integrations: [sitemap({ filter: (page) => !page.includes('/danke') })],
  build: { format: 'directory' },
});
