import genieConfig from '@genie/eslint-config';

// The UI tests' own output: Playwright's report and results, and the saved sign-in.
export default genieConfig({ ignores: ['tests/ui/.report', 'tests/ui/.results', 'tests/ui/.auth'] });
