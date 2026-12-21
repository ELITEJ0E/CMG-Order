import genieConfig from '@genie/eslint-config';

export default genieConfig(
    { ignores: ['tailwind.config.js', 'resources/js/archive/**', 'resources/js/types/generated/**'] },
    {
        rules: {
            'no-restricted-imports': [
                'error',
                {
                    patterns: [
                        {
                            group: ['**/lang/*.json'],
                            message: 'Resolve copy with __() from @/i18n.',
                        },
                    ],
                },
            ],
        },
    },
    {
        files: ['resources/js/i18n/**'],
        rules: {
            'no-restricted-imports': 'off',
        },
    },
);
