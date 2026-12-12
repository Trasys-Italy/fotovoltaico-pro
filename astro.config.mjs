import { defineConfig } from 'astro/config';
import tpsTheme from '@edomea/tps-theme/integration';
export default defineConfig({site:'https://fotovoltaicopro.it',output:'static',integrations:[tpsTheme()],trailingSlash:'always',build:{inlineStylesheets:'always'}});
