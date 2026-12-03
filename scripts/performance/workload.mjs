import { Agent, request } from 'node:http';
import { performance } from 'node:perf_hooks';

// Intentionally loopback-only; do not run benchmark traffic against a live app.
const root = new URL(process.argv[2] ?? 'http://127.0.0.1:8501');
if (root.protocol !== 'http:' || root.hostname !== '127.0.0.1' || !root.port ||
    root.username || root.password || root.pathname !== '/' || root.search || root.hash) {
    throw new Error('Pass an isolated http://127.0.0.1:PORT origin.');
}
const assetVersion = process.env.TASKFLOW_BENCH_ASSET_VERSION;
if (!assetVersion) throw new Error('Set TASKFLOW_BENCH_ASSET_VERSION to the current Inertia manifest hash.');
const validate = (condition, message) => { if (!condition) throw new Error(message); };

// Explicit direct loopback agent. No environment proxy, no idle keepalive sockets.
const agent = new Agent({ keepAlive: false, maxSockets: 128 });

class Session {
    constructor(id) {
        this.id = id;
        this.cookies = new Map();
        this.workspace = id <= 400 ? 1 : 2 + Math.floor((id - 401) / 30);
        this.project = id <= 400 ? 1 + id % 24 : 25 + (this.workspace - 2) * 8 + id % 8;
        this.home = '/w/' + this.workspace;
        this.board = this.home + '/projects/' + this.project;
    }

    async call(path, method = 'GET', data, inertia = true) {
        const target = new URL(path, root);
        validate(target.origin === root.origin, 'Benchmark escaped loopback scope.');
        const headers = {
            Accept: 'application/json',
            Cookie: [...this.cookies].map(([k,v]) => k + '=' + v).join('; '),
        };
        if (inertia) Object.assign(headers, {
            'X-Inertia': 'true',
            'X-Inertia-Version': assetVersion,
        });
        if (method !== 'GET') Object.assign(headers, {
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(this.cookies.get('XSRF-TOKEN') ?? ''),
            Origin: root.origin,
        });
        return new Promise((resolve, reject) => {
            const payload = data === undefined ? '' : JSON.stringify(data);
            if (payload) headers['Content-Length'] = Buffer.byteLength(payload);
            const req = request(target, {
                method, headers, agent, signal: AbortSignal.timeout(20000),
            }, response => {
                const chunks = [];
                response.on('data', chunk => chunks.push(chunk));
                response.on('error', reject);
                response.on('end', () => {
                    for (const entry of response.headers['set-cookie'] ?? []) {
                        const [first] = entry.split(';');
                        const split = first.indexOf('=');
                        this.cookies.set(first.slice(0, split), first.slice(split + 1));
                    }
                    const body = Buffer.concat(chunks);
                    resolve({ status: response.statusCode ?? 0, bytes: body.length, text: body.toString() });
                });
            });
            req.on('error', reject);
            req.end(payload);
        });
    }

    async login() {
        validate((await this.call('/login', 'GET', undefined, false)).status === 200, 'Login form did not load.');
        const logged = await this.call('/login', 'POST', {
            email: `bench-${this.id}@example.test`,
            password: 'Local-TaskFlow-Bench-Only!',
        }, false);
        validate([200, 204, 302, 303].includes(logged.status), `Synthetic login failed: ${logged.status}`);
    }
}

function percentile(sorted, n) {
    return +sorted[Math.max(0, Math.ceil(n * sorted.length) - 1)].toFixed(2);
}
function metrics(samples) {
    const sorted = samples.map(s => s.ms).sort((a,b)=>a-b);
    return {
        count: samples.length,
        errors: samples.filter(s => !s.ok).length,
        p50_ms: percentile(sorted, .5),
        p95_ms: percentile(sorted, .95),
        p99_ms: percentile(sorted, .99),
        median_bytes: percentile(samples.map(s=>s.bytes).sort((a,b)=>a-b),.5),
    };
}

async function runPhase(name, sessions, operations, action) {
    const batchStart = performance.now();
    const samples = [];
    await Promise.all(sessions.map(async session => {
        for (let i=0;i<operations;i++) {
            const begin = performance.now();
            let result;
            try {
                result = await action(session, i);
            } catch (error) {
                result = { kind:'transport', status:0, bytes:0, ok:false, reason:String(error) };
            }
            samples.push({ ...result, ms: performance.now()-begin });
        }
    }));
    const seconds = (performance.now()-batchStart)/1000;
    const byKind = Object.fromEntries([...new Set(samples.map(s=>s.kind))].map(kind=>[
        kind,metrics(samples.filter(s=>s.kind===kind)),
    ]));
    return {
        name, clients: sessions.length, seconds: +seconds.toFixed(2),
        requests_per_second: +(samples.length/seconds).toFixed(1),
        ...metrics(samples),
        byKind,
        unexpectedStatuses: Object.fromEntries([...new Set(samples.filter(s=>!s.ok).map(s=>s.status))].map(status=>[
            status, samples.filter(s=>!s.ok&&s.status===status).length,
        ])),
    };
}

const ids = [
    ...Array.from({length:60}, (_,i)=>i+1),
    ...Array.from({length:20},(_,i)=>[401+i*30,402+i*30]).flat(),
];
const sessions = ids.map(id => new Session(id));
for (let i=0;i<sessions.length;i+=8) {
    await Promise.all(sessions.slice(i,i+8).map(async s=>{
        await s.login();
        const board = await s.call(s.board);
        validate(board.status === 200, 'Board lookup failed during setup.');
        s.task = s.board + '/tasks/' + JSON.parse(board.text).props.columns.TODO.data[0].id;
    }));
}

async function read(session, i) {
    const routes = [
        ['dashboard',session.home,'workspaces/show'],
        ['board',session.board,'projects/show'],
        ['my_tasks',session.home+'/my-tasks','workspaces/show'],
        ['inbox','/notifications','notifications/index'],
        ['task_detail',session.task,'tasks/show'],
    ];
    const [kind,path,component] = routes[i % routes.length];
    const result = await session.call(path);
    const ok = result.status === 200 && JSON.parse(result.text).component === component;
    return { kind, status:result.status, bytes:result.bytes, ok };
}
async function write(session) {
    const result = await session.call(session.board+'/tasks','POST',{
        title: `Capacity fixture ${session.id}`, priority:'MEDIUM',
    }, false);
    return {kind:'create_task',status:result.status,bytes:result.bytes,ok:[302,303].includes(result.status)};
}

const negative = {
    readOtherWorkspace: (await sessions[0].call('/w/2')).status,
    writeOtherWorkspace: (await sessions[0].call('/w/2/projects/25/tasks','POST',{title:'Must not be created',priority:'LOW'},false)).status,
};
validate(negative.readOtherWorkspace===404 && negative.writeOtherWorkspace===404, 'Tenant boundary smoke test failed.');
await runPhase('warmup',sessions.slice(0,16),4,read);
const phases = [
    await runPhase('hot-workspace reads',sessions.slice(0,36),15,read),
    await runPhase('mixed across workspaces',sessions,8,(s,i)=>i===5||i===7?write(s):read(s,i)),
    await runPhase('same workspace, different project writes',sessions.slice(0,48),8,write),
];
const owner = sessions[0];
const peer = sessions[24]; // Same board, independent authenticated session.
const search = await owner.call('/w/1/member-options?project_id=2&scope=project&search=Benchmark%20user%20400', 'GET', undefined, false);
const searchOk = search.status === 200 && JSON.parse(search.text).data[0]?.id === 400;
const board = JSON.parse((await owner.call(owner.board)).text).props;
const task = board.columns.TODO.data[0];
const base = owner.board + '/tasks/' + task.id + '/move';
const competingMoves = (await Promise.all([
    owner.call(base,'PATCH',{status:'IN_PROGRESS',version:task.version,board_version:board.project.board_version},false),
    peer.call(base,'PATCH',{status:'IN_REVIEW',version:task.version,board_version:board.project.board_version},false),
])).map(r=>r.status).sort((a,b)=>a-b);
const matched = competingMoves.join(',') === '200,409';
const output = { syntheticAccounts:1000, authenticatedClients:sessions.length, negative, competingMoves, largeRosterLookup:searchOk, phases };
console.log(JSON.stringify(output,null,2));
if (!matched || !searchOk || phases.some(phase=>phase.errors>0)) process.exitCode = 1;
