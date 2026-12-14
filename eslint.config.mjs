import js from '@eslint/js';
import globals from 'globals';

export default [
    {
        ignores: ['src/Resources/public/**', 'src/Resources/app/*/dist/**', '**/node_modules/**', 'vendor/**'],
    },
    js.configs.recommended,
    {
        files: ['src/Resources/app/**/*.js'],
        languageOptions: {
            ecmaVersion: 'latest',
            sourceType: 'module',
            globals: {
                ...globals.browser,
                Shopware: 'readonly',
            },
        },
        rules: {
            indent: ['error', 4],
            quotes: ['error', 'single'],
            semi: ['error', 'always'],
            'comma-dangle': ['error', 'always-multiline'],
            'no-unused-vars': 'error',
            'no-console': 'error',
            eqeqeq: 'error',
        },
    },
];
