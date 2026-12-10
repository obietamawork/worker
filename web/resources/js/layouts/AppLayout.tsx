import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { SharedProps } from '../types';

function NavLink({ href, children }: { href: string; children: ReactNode }) {
    const { url } = usePage();
    const active = href === '/' ? url === '/' : url.startsWith(href);

    return (
        <Link
            href={href}
            className={`rounded-md px-3 py-2 text-sm font-medium ${
                active ? 'bg-slate-100 text-slate-900' : 'text-slate-600 hover:text-slate-900'
            }`}
        >
            {children}
        </Link>
    );
}

export default function AppLayout({ children }: { children: ReactNode }) {
    const { flash } = usePage<SharedProps>().props;

    return (
        <div className="min-h-screen">
            <header className="border-b border-slate-200 bg-white">
                <div className="mx-auto flex max-w-6xl items-center gap-2 px-4 py-3">
                    <Link href="/" className="mr-4 text-base font-semibold text-teal-700">
                        Asisten Lamaran
                    </Link>
                    <nav className="flex items-center gap-1">
                        <NavLink href="/">Beranda</NavLink>
                        <NavLink href="/lowongan">Lowongan</NavLink>
                        <NavLink href="/bank-jawaban">Bank Jawaban</NavLink>
                        <NavLink href="/lamaran">Lamaran</NavLink>
                        <NavLink href="/pengaturan">Pengaturan</NavLink>
                    </nav>
                    <Link
                        href="/cover-letter"
                        className="ml-auto rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800"
                    >
                        Buat Cover Letter
                    </Link>
                </div>
            </header>

            <main className="mx-auto max-w-6xl px-4 py-6">
                {flash?.success && (
                    <div className="mb-4 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                        {flash.success}
                    </div>
                )}
                {flash?.error && (
                    <div className="mb-4 whitespace-pre-line rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                        {flash.error}
                    </div>
                )}
                {children}
            </main>
        </div>
    );
}
