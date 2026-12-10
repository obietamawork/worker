import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { badgeBase, formatDate, inputClass, statusBadgeClass, type ApplicationRow, type StatusOption, type StatusValue } from '../../applications';
import AppLayout from '../../layouts/AppLayout';

type Props = {
    applications: ApplicationRow[];
    counts: Record<string, number>;
    filters: { status: StatusValue | null; q: string | null };
    statuses: StatusOption[];
    today: string;
};

const iconClass = 'rounded px-1.5 py-0.5 text-slate-700 hover:bg-slate-100';

function visit(status: StatusValue | null, q: string) {
    const query: Record<string, string> = {};
    if (status) query.status = status;
    if (q.trim() !== '') query.q = q.trim();

    router.get('/lamaran', query, { preserveState: true, preserveScroll: true, replace: true });
}

export default function Index({ applications, counts, filters, statuses, today }: Props) {
    const [q, setQ] = useState(filters.q ?? '');

    // Cari setelah berhenti mengetik 300 ms.
    useEffect(() => {
        if (q.trim() === (filters.q ?? '')) return;
        const timer = setTimeout(() => visit(filters.status, q), 300);

        return () => clearTimeout(timer);
    }, [q, filters.q, filters.status]);

    const tabs: { value: StatusValue | null; label: string; count: number }[] = [
        { value: null, label: 'Semua', count: counts.semua ?? 0 },
        ...statuses.map((s) => ({ value: s.value, label: s.label, count: counts[s.value] ?? 0 })),
    ];

    return (
        <AppLayout>
            <Head title="Lamaran" />
            <div className="flex flex-wrap items-center gap-3">
                <h1 className="text-2xl font-semibold">Lamaran</h1>
                <Link
                    href="/lamaran/baru"
                    className="ml-auto rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800"
                >
                    Tambah lamaran
                </Link>
            </div>

            <div className="mt-4 flex flex-wrap gap-1 border-b border-slate-200">
                {tabs.map((tab) => {
                    const active = tab.value === filters.status;

                    return (
                        <button
                            key={tab.label}
                            type="button"
                            onClick={() => visit(tab.value, q)}
                            className={`-mb-px border-b-2 px-3 py-2 text-sm font-medium ${
                                active ? 'border-teal-700 text-teal-800' : 'border-transparent text-slate-600 hover:text-slate-900'
                            }`}
                        >
                            {tab.label} <span className="text-xs text-slate-500">{tab.count}</span>
                        </button>
                    );
                })}
            </div>

            <input
                type="search"
                className={`${inputClass} mt-4 max-w-md`}
                value={q}
                onChange={(e) => setQ(e.target.value)}
                placeholder="Cari perusahaan atau posisi"
                aria-label="Cari perusahaan atau posisi"
            />

            {counts.semua === 0 && !filters.q ? (
                <p className="mt-6 rounded-md border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-600">
                    Belum ada lamaran. Surat yang diunduh dari Buat Cover Letter akan muncul di sini.
                </p>
            ) : applications.length === 0 ? (
                <p className="mt-6 text-sm text-slate-600">Tidak ada lamaran yang cocok.</p>
            ) : (
                <div className="mt-4 overflow-x-auto rounded-lg border border-slate-200 bg-white">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th className="px-4 py-2 font-medium">Perusahaan</th>
                                <th className="px-4 py-2 font-medium">Posisi</th>
                                <th className="px-4 py-2 font-medium">Status</th>
                                <th className="px-4 py-2 font-medium">Tanggal dilamar</th>
                                <th className="px-4 py-2 font-medium">Diperbarui</th>
                                <th className="px-4 py-2 font-medium">
                                    <span className="sr-only">Aksi</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {applications.map((a) => (
                                <tr
                                    key={a.id}
                                    onClick={() => router.visit(`/lamaran/${a.id}`)}
                                    className="cursor-pointer border-b border-slate-100 last:border-0 hover:bg-slate-50"
                                >
                                    <td className="px-4 py-2 font-medium text-slate-900">
                                        <Link href={`/lamaran/${a.id}`} onClick={(e) => e.stopPropagation()} className="hover:underline">
                                            {a.company}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-2 text-slate-700">{a.position}</td>
                                    <td className="px-4 py-2">
                                        <span className={`${badgeBase} ${statusBadgeClass[a.status]}`}>{a.status_label}</span>
                                    </td>
                                    <td className="px-4 py-2 text-slate-700">{a.applied_on ? formatDate(a.applied_on) : '–'}</td>
                                    <td className="px-4 py-2 text-slate-700">{formatDate(a.updated_on)}</td>
                                    <td className="whitespace-nowrap px-4 py-2" onClick={(e) => e.stopPropagation()}>
                                        <div className="flex items-center gap-1">
                                            {a.job_url && (
                                                <a href={a.job_url} target="_blank" rel="noopener noreferrer" title="Buka link lowongan" className={iconClass}>
                                                    ↗
                                                </a>
                                            )}
                                            {a.has_pdf ? (
                                                <a href={`/lamaran/${a.id}/surat`} title="Unduh surat PDF" aria-label="Unduh surat PDF" className={iconClass}>
                                                    📄
                                                </a>
                                            ) : (
                                                a.has_letter && (
                                                    <span title="Ada versi teks tersimpan" aria-label="Ada versi teks tersimpan" className="px-1.5">
                                                        📝
                                                    </span>
                                                )
                                            )}
                                            {a.status === 'disiapkan' && (
                                                <button
                                                    type="button"
                                                    title="Tandai Dilamar hari ini"
                                                    onClick={() =>
                                                        router.post(`/lamaran/${a.id}/status`, { status: 'dilamar', happened_on: today }, { preserveScroll: true })
                                                    }
                                                    className={`${iconClass} text-sky-800`}
                                                >
                                                    ✓ Dilamar
                                                </button>
                                            )}
                                            <Link href={`/cover-letter?lamaran=${a.id}`} title="Buka form surat dengan isian dari lamaran ini" className={iconClass}>
                                                ✎
                                            </Link>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </AppLayout>
    );
}
