import stylistic from '@stylistic/eslint-plugin';
import { defineConfigWithVueTs, vueTsConfigs } from '@vue/eslint-config-typescript';
import prettier from 'eslint-config-prettier/flat';
import importPlugin from 'eslint-plugin-import';
import vue from 'eslint-plugin-vue';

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
const useInertiaInstead =
    'Use Inertia: usePoll or router.reload to refresh, useForm or <Form> to submit, useHttp for JSON requests.';
const bannedRequestGlobals = ['fetch', 'XMLHttpRequest'];
const bannedRequestName = `/^(${bannedRequestGlobals.join('|')})$/`;
// The two rules below only see `<script>`, so template expressions need their own.
const bannedInTemplates = [
    `CallExpression > Identifier.callee[name=${bannedRequestName}]`,
    `NewExpression > Identifier.callee[name=${bannedRequestName}]`,
    `VExpressionContainer > Identifier[name=${bannedRequestName}]`,
    `MemberExpression[object.name=/^(window|globalThis|self)$/][property.name=${bannedRequestName}]`,
];

export default defineConfigWithVueTs(
    vue.configs['flat/essential'],
    vueTsConfigs.recommended,
    {
        plugins: {
            import: importPlugin,
        },
        settings: {
            'import/resolver': {
                typescript: {
                    alwaysTryTypes: true,
                    project: './tsconfig.json',
                },
                node: true,
            },
        },
        rules: {
            'vue/multi-word-component-names': 'off',
            'no-restricted-globals': [
                'error',
                ...bannedRequestGlobals.map((name) => ({
                    name,
                    message: useInertiaInstead,
                })),
            ],
            'no-restricted-properties': [
                'error',
                ...['window', 'globalThis', 'self'].flatMap((object) =>
                    bannedRequestGlobals.map((property) => ({
                        object,
                        property,
                        message: useInertiaInstead,
                    })),
                ),
            ],
            'vue/no-restricted-syntax': [
                'error',
                ...bannedInTemplates.map((selector) => ({
                    selector,
                    message: useInertiaInstead,
                })),
            ],
            '@typescript-eslint/no-explicit-any': 'off',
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
                    alphabetize: { order: 'asc', caseInsensitive: true },
                    // `@/routes` and `@/actions` are generated: without this their
                    // group, and so the expected order, depends on a build.
                    pathGroups: [{ pattern: '@/**', group: 'internal' }],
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
            '@stylistic/brace-style': ['error', '1tbs', { allowSingleLine: false }],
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
            'tailwind.config.js',
            'vite.config.ts',
            'resources/js/actions/**',
            'resources/js/components/ui/*',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
        ],
    },
    prettier,
    {
        plugins: {
            '@stylistic': stylistic,
        },
        rules: {
            curly: ['error', 'all'],
            '@stylistic/brace-style': ['error', '1tbs', { allowSingleLine: false }],
        },
    },
);
