import { createRequire } from 'node:module';
import stylistic from '@stylistic/eslint-plugin';
import { defineConfigWithVueTs, vueTsConfigs } from '@vue/eslint-config-typescript';
import prettier from 'eslint-config-prettier/flat';
import importPlugin from 'eslint-plugin-import';
import vue from 'eslint-plugin-vue';

// eslint-plugin-import loads resolvers by name from the linted file's directory, which under pnpm
// cannot see this package's dependencies. Absolute paths work from every workspace.
const require = createRequire(import.meta.url);
const typescriptResolver = require.resolve('eslint-import-resolver-typescript');
const nodeResolver = require.resolve('eslint-import-resolver-node');

const controlStatements = [
    'if',
    'return',
    'for',
    'while',
    'do',
    'switch',
    'try',
    'throw',
];
const paddingAroundControl = [
    ...controlStatements.flatMap((stmt) => [
        { blankLine: 'always', prev: '*', next: stmt },
        { blankLine: 'always', prev: stmt, next: '*' },
    ]),
];

/**
 * The ESLint config shared by every Genie app and package.
 *
 *   export default genieConfig({ ignores: ['generated/**'] }, { rules: { ... } });
 *
 * @param {object} [options]
 * @param {string} [options.tsconfig] The tsconfig the import resolver reads, relative to where ESLint runs.
 * @param {string[]} [options.ignores] Paths to skip, on top of the Laravel app defaults.
 * @param {...object} configs The workspace's own config blocks, applied after the shared rules.
 */
export default function genieConfig({ tsconfig = './tsconfig.json', ignores = [] } = {}, ...configs) {
    return defineConfigWithVueTs(
        vue.configs['flat/essential'],
        vueTsConfigs.recommended,
        {
            plugins: {
                import: importPlugin,
            },
            settings: {
                'import/resolver': {
                    [typescriptResolver]: {
                        alwaysTryTypes: true,
                        project: tsconfig,
                    },
                    [nodeResolver]: {},
                },
            },
            rules: {
                'vue/multi-word-component-names': 'off',
                '@typescript-eslint/no-explicit-any': 'off',
                '@typescript-eslint/no-unused-vars': [
                    'error',
                    { argsIgnorePattern: '^_' },
                ],
                '@typescript-eslint/consistent-type-imports': [
                    'error',
                    {
                        prefer: 'type-imports',
                        fixStyle: 'separate-type-imports',
                    },
                ],
                'import/order': [
                    'error',
                    {
                        groups: ['builtin', 'external', 'internal', 'parent', 'sibling', 'index'],
                        alphabetize: {
                            order: 'asc',
                            caseInsensitive: true,
                        },
                    },
                ],
                'import/consistent-type-specifier-style': [
                    'error',
                    'prefer-top-level',
                ],
            },
        },
        {
            plugins: {
                '@stylistic': stylistic,
            },
            rules: {
                '@stylistic/padding-line-between-statements': [
                    'error',
                    ...paddingAroundControl,
                ],
            },
        },
        {
            ignores: [
                'vendor',
                'node_modules',
                'public',
                'bootstrap/ssr',
                'vite.config.ts',
                'vitest.config.ts',
                'resources/js/actions/**',
                'resources/js/routes/**',
                'resources/js/wayfinder/**',
                ...ignores,
            ],
        },
        ...configs,
        prettier, // Turn off all rules that might conflict with Prettier
        {
            plugins: {
                '@stylistic': stylistic,
            },
            rules: {
                // eslint-config-prettier turns these off; the codebase wants them anyway.
                curly: ['error', 'all'],
                '@stylistic/brace-style': ['error', '1tbs', { allowSingleLine: false }],
            },
        },
    );
}
