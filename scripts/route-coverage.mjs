import { readFileSync } from 'node:fs';

const [inventory, trace, outputArg] = process.argv.slice(2);
if (!inventory || !trace || (outputArg && outputArg !== '--markdown')) {
    throw new Error('Usage: node scripts/route-coverage.mjs inventory.json observed.jsonl [--markdown]');
}

function group(uri, action) {
    if (uri === 'up' || uri.startsWith('storage/') || uri === 'settings') return 'Platform';
    if (
        action.startsWith('App\\Http\\Controllers\\Settings') ||
        action.startsWith('Laravel\\Fortify') ||
        action.startsWith('Laravel\\Passkeys') ||
        uri === 'settings/appearance' ||
        uri === '.well-known/passkey-endpoints'
    ) return 'Account';
    return 'TaskFlow';
}

const registered = JSON.parse(readFileSync(inventory, 'utf8'));
const requests = readFileSync(trace, 'utf8').split('\n').filter(Boolean).map(line => JSON.parse(line));
const observed = new Map();
for (const {method, route, status} of requests) {
    if (typeof method !== 'string' || typeof route !== 'string' || !Number.isInteger(status)) {
        throw new Error('Invalid route trace record');
    }
    const key = method + ' ' + route;
    if (!observed.has(key)) observed.set(key, new Set());
    observed.get(key).add(status);
}
const routes = registered.flatMap(({method, uri, action}) =>
    method.split('|').filter(verb => verb !== 'HEAD').map(verb => ({
        method: verb, uri, area: group(uri, action), statuses: [...(observed.get(verb + ' ' + uri) ?? [])].sort(),
    })),
);
const succeeded = ({statuses}) => statuses.some(status => status >= 200 && status < 400);
const key = ({method,uri}) => method + ' ' + (uri === '/' ? '/' : '/' + uri);
const counts = ['TaskFlow','Account','Platform'].map(area => {
    const selection = routes.filter(route => route.area === area);
    return [area, selection.filter(succeeded).length, selection.length];
});
const missing = routes.filter(route => !succeeded(route));

if (outputArg === '--markdown') {
    const escape = str => String(str).replaceAll('|','\\|');
    console.log('# TaskFlow HTTP endpoint audit');
    console.log('\n| Area | Successful request observed | Registered combinations |\n| --- | ---: | ---: |');
    for (const [area, success, total] of counts) console.log(`| ${area} | ${success} | ${total} |`);
    console.log(`| **Total** | **${routes.length-missing.length}** | **${routes.length}** |`);
    console.log('\nThe inventory uses the production route table with development-only tools disabled. Each entry is one explicit HTTP method and route template. Automatic HEAD aliases are not counted. A successful request means the tests observed a 2xx response or an expected redirect; it does not imply every input, response status, role, or branch was tested.');
    console.log('\n| Route | Area | Observed HTTP statuses |\n| --- | --- | --- |');
    for (const route of routes) {
        console.log(`| \`${escape(key(route))}\` | ${route.area} | ${route.statuses.join(', ') || 'Not exercised'} |`);
    }
} else {
    console.log('TaskFlow endpoint coverage:');
    for (const [area, success, total] of counts) console.log(`${area}: ${success}/${total}`);
    console.log(`Total: ${routes.length-missing.length}/${routes.length} route-method combinations with a successful response`);
}

if (missing.length) {
    console.error('Missing successful responses for: '+missing.map(key).join(', '));
    process.exitCode = 1;
}
