import { Head, Link } from '@inertiajs/react';
import { ArrowUpRight, Bell, Kanban, Layers3, ShieldCheck } from 'lucide-react';
import { Button } from '@/components/ui/button';

export default function Welcome() {
    return <main className="min-h-screen bg-[#111120] text-white"><Head title="TaskFlow | Project management"/>
        <div className="mx-auto max-w-6xl px-5 py-5 sm:px-8">
            <header className="flex flex-wrap items-center justify-between gap-3 border-b border-white/15 pb-5"><Link href="/" className="flex items-center gap-2 text-lg font-semibold"><Layers3 size={25} className="text-violet-300"/>TaskFlow</Link><div className="flex items-center gap-3"><Link href="/login" className="text-sm hover:underline">Sign in</Link><Button asChild className="bg-violet-300 text-violet-950 hover:bg-violet-200"><Link href="/register">Create account</Link></Button></div></header>
            <section className="grid gap-8 py-16 sm:py-24 lg:grid-cols-[1.05fr_1fr] lg:items-center">
                <div><p className="mb-4 text-xs font-semibold uppercase tracking-[.25em] text-violet-300">Project management for teams</p><h1 className="max-w-xl text-5xl font-semibold tracking-tight sm:text-7xl">Make the next step clear.</h1><p className="my-6 max-w-lg text-base leading-relaxed text-slate-300">Plan work on a shared board, give each task an owner, and see what’s ready for review without chasing status updates.</p><Button asChild className="bg-violet-300 text-violet-950 hover:bg-violet-200"><Link href="/dashboard">Open workspace <ArrowUpRight size={17}/></Link></Button></div>
                <div aria-label="Illustration of a project board" className="rounded-3xl border border-violet-300/25 bg-[#19192e] p-5 shadow-2xl"><div className="mb-4 flex items-center gap-2 text-sm font-semibold"><Kanban className="text-violet-300" size={18}/>Product launch</div><div className="grid grid-cols-2 gap-2 sm:grid-cols-3">{[['To do','Write onboarding copy'],['In progress','Review mobile layouts'],['Done','Set up project access']].map(([name,task]) => <div key={name} className="min-w-0 rounded-xl border border-white/10 bg-[#111120] p-3"><p className="mb-2 text-xs text-violet-300">{name}</p><p className="rounded-md bg-white/10 p-2 text-sm">{task}</p></div>)}</div></div>
            </section>
            <div className="grid gap-4 border-t border-white/15 pt-6 pb-8 sm:grid-cols-3">{[[ShieldCheck,'Private by default','Give members access to just the projects they need.'],[Kanban,'Shared Kanban','Move tasks and refresh without losing their order.'],[Bell,'Assignment inbox','See new assignments in one place.']].map(([Icon,title,copy]) => {
                const Symbol = Icon as typeof ShieldCheck;
                return <div key={String(title)} className="rounded-xl bg-white/5 p-4"><Symbol size={20} className="mb-2 text-violet-300"/><p className="font-semibold">{String(title)}</p><p className="mt-1 text-sm text-slate-300">{String(copy)}</p></div>;
            })}</div>
        </div>
    </main>;
}
