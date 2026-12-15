import js from '@eslint/js'
import globals from 'globals'
import pluginVue from 'eslint-plugin-vue'
import prettier from 'eslint-config-prettier'

export default [
  {
    // Vite's pre-bundled dependency cache lives in a dot-directory that the
    // plain node_modules pattern does not catch, so `npm run lint` — and with
    // it `npm run check` — failed on vendored code as soon as anyone had run
    // the dev server once.
    ignores: ['dist/**', 'coverage/**', 'node_modules/**', '**/.vite/**'],
  },
  {
    files: ['**/*.{js,mjs,cjs,vue}'],
    languageOptions: {
      ecmaVersion: 'latest',
      sourceType: 'module',
      globals: {
        ...globals.browser,
        ...globals.node,
      },
    },
  },
  js.configs.recommended,
  ...pluginVue.configs['flat/recommended'],
  {
    rules: {
      'no-console': ['warn', { allow: ['warn', 'error'] }],
      'vue/multi-word-component-names': 'off',
      // A template that asks for something its script does not have fails only when that part shows.
      'vue/no-undef-properties': ['error', { ignores: ['/^[$]/'] }],
    },
  },
  prettier,
]
