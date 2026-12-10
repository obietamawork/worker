import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { badgeBase, formatDate, inputClass, statusBadgeClass, type ApplicationRow, type StatusOption, type StatusValue } from '../../applications';
import AppLayout from '../../layouts/AppLayout';

type Props = {
    applications: ApplicationRow[];
    counts: Record<string, number>;
    filters: { status: StatusValue | null; q: string | null };
    statuses: StatusOption[];
};

function visit(status: StatusValue | null, q: string) {
    const query: Record<string, string> = {};
    if (status) query.status = status;
    if (q.trim() !== '') query.q = q.trim();

    router.get('/lamaran', query, { preserveState: true, preserveScroll: true, replace: true });
}

export default function Index({ applications, counts, filters, statuses }: Props) {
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
                                    <span className="sr-only">Surat</span>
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
                                    <td className="px-4 py-2">
                                        {a.has_letter && (
                                            <span title="Ada surat tersimpan" aria-label="Ada surat tersimpan">
                                                📄
                                            </span>
                                        )}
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
