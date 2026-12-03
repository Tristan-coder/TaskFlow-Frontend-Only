import tseslint from 'typescript-eslint';
import reactHooks from 'eslint-plugin-react-hooks';

export default tseslint.config(
    ...tseslint.configs.recommended,
    { ignores: ['resources/js/routes/**', 'resources/js/actions/**', 'node_modules/**', 'public/build/**'] },
    {
        files: ['resources/js/**/*.tsx'],
        plugins: { 'react-hooks': reactHooks },
        rules: {
            'react-hooks/rules-of-hooks': 'error',
            'react-hooks/exhaustive-deps': 'error',
        },
    },
);
