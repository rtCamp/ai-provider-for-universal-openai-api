const wpPlugin = require('@wordpress/eslint-plugin');

module.exports = [
	{
		ignores: [
			'**/*.min.js',
			'**/node_modules/**',
			'**/vendor/**',
			'**/build/**',
		],
	},
	{
		files: ['**/*.jsx', '**/*.ts', '**/*.tsx', '**/*.mts', '**/*.cts'],
	},
	...wpPlugin.configs.recommended,
	...wpPlugin.configs['test-unit'].map((config) => ({
		...config,
		files: [
			'**/@(test|__tests__)/**/*.{js,jsx,ts,tsx,mjs,cjs,mts,cts}',
			'**/*.@(test|spec).{js,jsx,ts,tsx,mjs,cjs,mts,cts}',
		],
	})),
	{
		languageOptions: {
			globals: {
				_: 'readonly',
				ScreenOptionsSettings: 'readonly',
			},
		},
		rules: {
			'@wordpress/no-unsafe-wp-apis': 'warn',
			'jsdoc/check-indentation': 'error',
			'no-shadow': 'warn',
			/* WordPress surfaces snake_case keys and globals; allow them */
			camelcase: 'off',
		},
	},
	{
		files: ['**/*.ts', '**/*.tsx'],
		languageOptions: {
			parserOptions: {
				project: './tsconfig.json',
			},
		},
		rules: {
			'no-undef': 'off',
			'no-unused-vars': 'off',
			'no-shadow': 'off',
			'@typescript-eslint/consistent-type-imports': 'error',
			'@typescript-eslint/no-explicit-any': 'error',
			'@typescript-eslint/no-shadow': 'warn',
			'@typescript-eslint/no-unnecessary-type-assertion': 'warn',
			'@typescript-eslint/no-unused-vars': 'error',
		},
	},
	{
		files: ['**/*.d.ts'],
		rules: {
			'no-undef': 'off',
			'import/no-unresolved': 'off',
			'@typescript-eslint/triple-slash-reference': 'off',
		},
	},
];
