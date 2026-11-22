import nextCoreWebVitals from "eslint-config-next/core-web-vitals";
import nextTypescript from "eslint-config-next/typescript";
import { dirname } from "path";
import { fileURLToPath } from "url";

const __filename = fileURLToPath(import.meta.url);
const __dirname = dirname(__filename);

const eslintConfig = [...nextCoreWebVitals, ...nextTypescript, {
  rules: {
    // TypeScript rules
    "@typescript-eslint/no-explicit-any": "error",
    // Legacy cleanup: surfaced as warnings until unused imports are removed in a dedicated PR.
    "@typescript-eslint/no-unused-vars": ["warn", { argsIgnorePattern: "^_", varsIgnorePattern: "^_" }],
    // Style-only rule: no runtime value, leave for a dedicated cleanup PR.
    "@typescript-eslint/prefer-as-const": "off",
    "@typescript-eslint/no-non-null-assertion": "warn",
    "@typescript-eslint/ban-ts-comment": "error",

    // React rules
    "react-hooks/exhaustive-deps": "warn",
    // React Compiler не включён: мемоизация ручная, правила purity/compiler отключены осознанно.
    "react-hooks/purity": "off",
    "react-compiler/react-compiler": "off",
    // Русские кавычки/текст в JSX — не ошибка.
    "react/no-unescaped-entities": "off",
    // React 19 automatic JSX runtime + TypeScript prop contracts.
    "react/display-name": "off",
    "react/prop-types": "off",

    // Next.js rules
    // Легаси-компоненты вне finik/app не используются; Next Image не нужен.
    "@next/next/no-img-element": "off",
    // Hash-SPA намеренно использует <a href="#/...">, file-based routes не используются.
    "@next/next/no-html-link-for-pages": "off",

    // General JavaScript rules
    "prefer-const": "error",
    "no-unused-vars": "off", // TypeScript rule выше покрывает это точнее.
    "no-console": ["error", { allow: ["warn", "error"] }],
    "no-debugger": "error",
    "no-empty": "warn",
    // Русская типографика может использовать NBSP намеренно.
    "no-irregular-whitespace": "off",
    "no-case-declarations": "error",
    "no-fallthrough": "error",
    "no-mixed-spaces-and-tabs": "error",
    "no-redeclare": "error",
    "no-undef": "off", // TypeScript проверяет глобальные имена.
    "no-unreachable": "error",
    "no-useless-escape": "error",
  },
}, {
  // Легаси Tailwind-конфиг не используется приложением (Gravity UI); не тратим
  // отдельный PR на форматирование мёртвого файла.
  files: ["tailwind.config.ts"],
  rules: {
    "no-mixed-spaces-and-tabs": "off",
  },
}, {
  // `.next*` (а не `.next/**`): прерванная сборка в Docker оставляет
  // `.next.stale-rootfiles/**` с файлами, созданными от root, — их не удалить
  // без sudo, и линтер не должен по ним ругаться.
  ignores: ["node_modules/**", ".next*/**", "out/**", "build/**", "next-env.d.ts", "examples/**", "skills"]
}];

export default eslintConfig;
