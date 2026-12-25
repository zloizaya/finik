import { defineConfig } from 'vitest/config';
import react from '@vitejs/plugin-react';
import tsconfigPaths from 'vite-tsconfig-paths';

export default defineConfig({
  plugins: [tsconfigPaths(), react()],
  // В тестах стили не нужны: CSS-модули возвращают прокси с именами классов,
  // а обработка PostCSS только замедляет прогон.
  css: { postcss: {} },
  test: {
    environment: 'jsdom',
    setupFiles: ['./src/test/setup.ts'],
    globals: true,
    // Тяжёлые страницы (crm-automation) под параллельной нагрузкой иногда
    // превышают дефолтные 5 с на один тест; 15 с стабильно для CI.
    testTimeout: 15_000,
    hookTimeout: 15_000,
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
