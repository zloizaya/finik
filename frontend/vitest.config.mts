import { defineConfig } from 'vitest/config';
import react from '@vitejs/plugin-react';
import tsconfigPaths from 'vite-tsconfig-paths';

export default defineConfig({
  plugins: [tsconfigPaths(), react()],
  // в тестах стили не нужны: свой postcss.config.mjs (Tailwind v4) несовместим
  // с Vite, а CSS-модули возвращают прокси с именами классов
  css: { postcss: {} },
  test: {
    environment: 'jsdom',
    setupFiles: ['./src/test/setup.ts'],
    globals: true,
    include: [
      'src/**/*.{test,spec}.{ts,tsx}',
      'packages/**/*.{test,spec}.{ts,tsx}',
    ],
    // Gravity UI тянет .css из ESM-сборки: в Node-инлайне такой импорт падает
    // «Unknown file extension ".css"» — прогоняем пакеты через Vite
    server: { deps: { inline: [/@gravity-ui/] } },
    coverage: {
      provider: 'v8',
      include: ['src/finik/**', 'packages/*/src/**'],
      reporter: ['text-summary', 'html'],
      reportsDirectory: './coverage',
    },
  },
});
