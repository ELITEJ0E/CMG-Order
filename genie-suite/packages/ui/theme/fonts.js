import { google } from 'laravel-vite-plugin/fonts';

/**
 * The Genie web font, named by the designer tokens (`--midfi-typography-font-family-base`). Each app self-hosts it
 * from its own build: pass these to `laravel({ fonts })` in vite.config.ts and put `@fonts` in app.blade.php.
 */
export const genieFonts = [google('Urbanist', { weights: [400, 500, 600, 700, 800] })];
